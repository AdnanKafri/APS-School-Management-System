<?php

namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

/** Private, short-lived transport cache only. Never accepts a path or owns a published file. */
final class LessonFileTransfers
{
    private $storage;

    public function __construct(LessonContentStorage $storage)
    {
        $this->storage = $storage;
    }

    private function mac(string $value): string
    {
        $key = config('app.key');
        abort_unless($key,503);
        return hash_hmac('sha256','lesson-transfer-v1:'.$value,$key);
    }

    private function scope(Request $request, int $source): string
    {
        app(LessonContentAccess::class)->teacherLecture($source);
        $uuid = $request->input('upload_token');
        abort_unless(is_string($uuid) && Str::isUuid($uuid),422);
        abort_if($request->has('offset') || $request->hasHeader('Content-Range'),422);
        return auth()->id().':'.auth()->user()->teacher_id.':'.$source.':'.$uuid;
    }

    private function path(string $dir, string $key): string
    {
        return $dir.DIRECTORY_SEPARATOR.$key.'.'.$this->mac($key);
    }

    public function receive(Request $request, int $source): array
    {
        $scope = $this->scope($request,$source);
        $slot = $request->input('slot');
        abort_unless(is_string($slot) && Str::isUuid($slot) && $request->input('attachment_count') == 1,422);
        $input = app(LessonContentInput::class)->read($request);
        abort_unless(count($input['files']) === 1,422);
        $meta = $input['metadata'][0];
        $id = substr($this->mac($scope.':'.$slot.':'.$meta['original_name']),0,32);
        $teacher = (int)auth()->user()->teacher_id;
        $dir = $this->storage->directory('transfers',true);
        // Share the destination writer's capacity lock, including the reserve check.
        $lockPath = $this->storage->directory('journals',true).DIRECTORY_SEPARATOR.'.fanout.lock';
        $this->storage->safeFile($lockPath);
        $lock = fopen($lockPath,'c+b');
        abort_unless($lock && flock($lock,LOCK_EX|LOCK_NB),429);
        try {
            $bytes = $mine = $count = 0;
            $now = time();
            $ttl = (int)config('lesson_content_bulk.review_seconds');
            foreach (new \DirectoryIterator($dir) as $entry) {
                if ($entry->isDot()) continue;
                $file = $entry->getPathname();
                if (!preg_match('/^(\d+)\.(\d+)\.([a-f0-9]{32})\.([a-f0-9]{64})\.([a-f0-9]{64})$/D',$entry->getFilename(),$m)
                    || $this->path($dir,substr($m[0],0,-65)) !== $file || !$this->storage->safeFile($file)) {
                    LessonContentDestinationPlan::reject('capacity');
                }
                if ((int)$m[2] <= $now && $this->discard($file,$m[4])) continue;
                $bytes += $entry->getSize();
                if ((int)$m[1] === $teacher) {
                    $mine += $entry->getSize();
                    $count++;
                }
                if ($m[3] === $id && (int)$m[2] > $now) {
                    abort_unless($m[4] === $meta['sha256'] && hash_file('sha256',$file) === $m[4],409);
                    return ['key'=>substr($m[0],0,-65)];
                }
            }
            $size = $meta['size_bytes'];
            $limits = app(LessonContentLimits::class)->values(true);
            if ($mine+$size > $limits['max_total_bytes'] || $count >= $limits['max_files'] * 2) {
                LessonContentDestinationPlan::reject('capacity');
            }
            $reserve = app(LessonContentBulkPublishing::class)->diskReserve(null, $bytes + $size);
            if (disk_free_space($dir) < $size + $reserve) LessonContentDestinationPlan::reject('space');
            $key = $teacher.'.'.($now+$ttl).'.'.$id.'.'.$meta['sha256'];
            $path = $this->path($dir,$key);
            $out = fopen($path,'xb');
            abort_unless($out,503);
            $identity = fstat($out);
            $complete = false;
            try {
                $in = fopen($input['files'][0]->getRealPath(),'rb');
                if (!$in || stream_copy_to_stream($in,$out) !== $size || !fflush($out)) abort(503);
                $complete = hash_file('sha256',$path)===$meta['sha256'];
                abort_unless($complete,503);
            } finally {
                fclose($out);
                if (is_resource($in)) fclose($in);
                if (!$complete && $identity && $identity['ino'] && $this->storage->safeFile($path)) {
                    $current = stat($path);
                    if ($current && $current['nlink']===1 && $current['dev']===$identity['dev']
                        && $current['ino']===$identity['ino']) @unlink($path);
                }
            }
            return ['key'=>$key];
        } finally {
            fclose($lock);
        }
    }

    /** A failed response may have lost its ticket. Resolve only this actor's exact temporary slot. */
    public function release(Request $request, int $source): array
    {
        $scope = $this->scope($request,$source);
        $data = $request->validate(['slot'=>'required|uuid','name'=>'required|string|max:255']);
        $id = substr($this->mac($scope.':'.$data['slot'].':'.$data['name']),0,32);
        $dir = $this->storage->directory('transfers');
        if ($dir) {
            foreach (new \DirectoryIterator($dir) as $entry) {
                if (!preg_match('/^(\d+)\.(\d+)\.([a-f0-9]{32})\.([a-f0-9]{64})\.([a-f0-9]{64})$/D',$entry->getFilename(),$m)
                    || (int)$m[1] !== (int)auth()->user()->teacher_id || !hash_equals($id,$m[3])) continue;
                $path = $this->path($dir,substr($m[0],0,-65));
                abort_unless($path === $entry->getPathname() && $this->discard($path,$m[4]),409);
            }
        }
        return ['released'=>true];
    }

    private function discard(string $file, string $sha): bool
    {
        if (!$this->storage->safeFile($file) || stat($file)['nlink'] !== 1) return false;
        $handle = @fopen($file,'rb');
        if (!$handle) return false;
        try {
            if (!flock($handle,LOCK_EX|LOCK_NB)) return false;
            // Windows denies reads through a second handle under LOCK_EX.
            $identity = fstat($handle);
            $hash = hash_init('sha256');
            if (!$identity || $identity['nlink']!==1 || hash_update_stream($hash,$handle)!==$identity['size']
                || !hash_equals($sha,hash_final($hash))) return false;
            if (PHP_OS_FAMILY==='Windows') fclose($handle);
            if (!$this->storage->safeFile($file)) return false;
            $now = stat($file);
            if (!$now || $now['dev']!==$identity['dev'] || $now['ino']!==$identity['ino']
                || $now['nlink']!==1 || $now['size']!==$identity['size']) return false;
            return @unlink($file);
        } finally {
            if (is_resource($handle)) fclose($handle);
        }
    }

    public function assemble(Request $request, int $source, callable $review): array
    {
        $scope = $this->scope($request,$source);
        $tickets = $request->input('tickets');
        abort_if($request->allFiles() || $request->has('preview') || !is_array($tickets) || !$tickets
            || count($tickets)>app(LessonContentLimits::class)->values(true)['max_files']
            || count($tickets)!==(int)$request->input('attachment_count'),422);
        $dir = $this->storage->directory('transfers');
        $handles = $files = $used = [];
        try {
            foreach ($tickets as $i=>$t) {
                abort_unless(is_array($t) && is_string($t['key'] ?? null) && is_string($t['name'] ?? null)
                    && is_string($t['slot'] ?? null) && Str::isUuid($t['slot'])
                    && preg_match('/^(\d+)\.(\d+)\.([a-f0-9]{32})\.([a-f0-9]{64})$/D',$t['key'],$m)
                    && !isset($used[$t['key']]) && $i===count($files),422);
                abort_unless(hash_equals(substr($this->mac($scope.':'.$t['slot'].':'.$t['name']),0,32),$m[3]),403);
                $file = $this->path($dir,$t['key']);
                if (!$dir || $m[2]<=time() || !$this->storage->safeFile($file)
                    || !($handles[$i]=@fopen($file,'rb')) || !flock($handles[$i],LOCK_SH|LOCK_NB)
                    || hash_file('sha256',$file)!==$m[4]) {
                    LessonContentInput::reject(__('lesson_content_bulk.expired'),'tickets.'.$i);
                }
                $used[$t['key']] = [$file,$m[4]];
                $files[] = new UploadedFile($file,$t['name'],null,UPLOAD_ERR_OK,true);
            }
            // Fresh request: Laravel caches converted files. Revalidate MIME, actual lengths and total.
            $assembled = Request::create('/','POST',$request->except('tickets'),[],['attachments'=>$files]);
            $assembled->attributes->set('lesson_verified_transfers', true);
            $result = $review($assembled);
        } finally {
            foreach ($handles as $handle) if (is_resource($handle)) fclose($handle);
        }
        if ($result['state']==='ready') {
            foreach ($used as [$file,$sha]) {
                try { $this->discard($file,$sha); } catch (\Throwable $ignored) { /* expires independently */ }
            }
        }
        return $result;
    }
}
