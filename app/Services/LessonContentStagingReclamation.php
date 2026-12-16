<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use RuntimeException;

class LessonContentStagingReclamation
{
    private const TTL = 300;
    private const MARKER = 'staging_reclamation';
    private $storage;
    private $deadline;

    public function __construct(LessonContentStorage $storage)
    {
        $this->storage = $storage;
    }

    /** Verify the first destination in place. The caller retains the journal lock through commit. */
    public function verifyPromotion($row, array $payload, array &$handles, float $deadline): void
    {
        $plan = json_decode($row->plan,true,32,JSON_THROW_ON_ERROR);
        $input = array_intersect_key($payload,array_flip(['title','note','link','metadata']));
        $this->ensure(hash_equals($row->input_hash,LessonContentDestinationPlan::digest(
            [(int)$row->source_id,$plan['choice'],$plan['snapshot'],$input])), 'Review metadata changed.');
        $this->ensure(DB::transactionLevel() > 0 && $row->state==='publishing'
            && hash_equals(app(LessonContentAutomaticStaging::class)->stageBinding(
                (int)$row->id,$row->operation_id,$row->input_hash,$payload),$payload['stage_binding']),
            'Invalid staging binding.');
        $paths = $payload['stage_paths'];
        $journal = $this->journal($payload['stage_journal'],(int)$row->id,'stage','sealed',$handles);
        $this->ensure($paths && $paths === $journal['paths'] && array_keys($paths)===array_keys($payload['metadata'])
            && !DB::table('lesson_content_attachments')->whereIn('path',$paths)->lockForUpdate()->first(),
            'Staging paths unavailable or already owned.');
        $directory = $this->directoryIdentity('files');
        $ids = [];
        $this->deadline = $deadline;
        try {
            foreach ($paths as $i=>$path) {
                $this->verifiedFile($directory['path'].DIRECTORY_SEPARATOR.basename($path),$payload['metadata'][$i],$ids);
            }
            $this->ensure($this->directoryIdentity('files')===$directory,'Private directory changed.');
        } finally {
            $this->deadline = null;
        }
    }

    public function inspect(int $id, string $stage, ?string $publish): array
    {
        return $this->locked($id, $stage, $publish, function ($row, $payload, $evidence, $files) {
            $expires = time() + self::TTL;
            return ['receipt'=>(int) $row->id, 'state'=>$row->state, 'staged_files'=>count($files),
                'remaining_files'=>count(array_filter($files, fn ($file) => $file['present'])),
                'reserved_bytes'=>(int) $row->retained_bytes,
                'approval'=>$expires.'.'.$this->seal('approval', [$expires,$evidence])];
        });
    }

    public function execute(int $id, string $stage, ?string $publish, string $approval, bool $attested): array
    {
        $this->ensure($attested && preg_match('/^([1-9][0-9]{0,10})\.([a-f0-9]{64})$/D', $approval, $match),
            'Execution requires an inspection approval and a verified database/storage pair.');
        $expires = (int) $match[1];
        $this->ensure($expires >= time() && $expires <= time() + self::TTL, 'Staging approval has expired.');

        return $this->reclaim($id,$stage,$publish,function ($evidence) use ($expires,$match) {
            $this->ensure($expires >= time() && hash_equals($this->seal('approval', [$expires,$evidence]), $match[2]),
                'Staging approval no longer matches the evidence.');
        });
    }

    public function automatic(int $id, string $stage, ?string $publish, float $deadline, int $maxProofBytes): array
    {
        $this->deadline = $deadline;
        try {
            return $this->reclaim($id,$stage,$publish,null,$maxProofBytes);
        } finally {
            $this->deadline = null;
        }
    }

    private function reclaim(int $id, string $stage, ?string $publish, ?callable $approval, ?int $maxProofBytes = null): array
    {
        // Commit the evidence before unlinking, so only an authorized restart can explain absent files.
        $gate = $this->locked($id, $stage, $publish, function ($row, $payload, $evidence) use ($approval) {
            if ($approval) $approval($evidence);
            if (!isset($payload[self::MARKER])) {
                $payload[self::MARKER] = ['files'=>$evidence['stage_facts'], 'seal'=>$this->seal('intent', $evidence)];
                if (!$approval) $payload[self::MARKER]['automatic'] = true;
                $this->save($row, ['state'=>$row->state === 'published' ? 'published' : 'expired', 'payload'=>$this->encode($payload)]);
            }
            return ['continue'=>true];
        },$maxProofBytes);
        if (empty($gate['continue'])) return $gate;

        return $this->locked($id, $stage, $publish, function ($row, $payload, $evidence, $files) {
            $this->ensure(isset($payload[self::MARKER]), 'Staging removal was not authorized.');
            foreach ($files as $path=>$file) {
                if (!$file['present']) continue;
                $this->ensure($this->directoryIdentity('files') === $evidence['directories']['files']
                    && $this->fileFacts($file['absolute']) === $evidence['stage_facts'][$path],
                    'A staging file changed before removal.');
                $this->removeStage($file['absolute']);
            }
            $this->ensure($this->directoryIdentity('files') === $evidence['directories']['files'], 'Staging directory changed.');
            foreach ($files as $file) {
                $this->ensure(!$this->storage->safeFile($file['absolute']), 'Staging removal is incomplete.');
            }
            $payload[self::MARKER]['finished_at'] = time();
            $this->save($row, ['payload'=>$this->encode($payload), 'retained_bytes'=>0]);
            return ['receipt'=>(int) $row->id, 'state'=>$row->state, 'reclaimed'=>true];
        },$maxProofBytes,true);
    }

    private function locked(int $id, string $stage, ?string $publish, callable $action, ?int $maxProofBytes = null,
        bool $resume = false): array
    {
        $db = DB::connection();
        $automatic = $maxProofBytes !== null;
        $this->ensure(($automatic || PHP_SAPI === 'cli') && $id > 0 && config('app.key') && $db->getDriverName() === 'mysql'
            && !$db->transactionLevel() && !$db->getPdo()->inTransaction(), 'Staging reclamation requires a primary transaction.');
        $tables = [LessonContentBulkPublishing::TABLE, 'lesson_teacher_room_term_exam', 'lesson_content_attachments'];
        $this->ensure($db->table('information_schema.TABLES')->useWritePdo()->whereRaw('TABLE_SCHEMA = DATABASE()')
            ->whereIn('TABLE_NAME',$tables)->where('ENGINE','InnoDB')->count() === count($tables), 'Staging ownership requires InnoDB tables.');

        $lock = $automatic ? 'for update nowait' : true;
        return $db->transaction(function () use ($db, $id, $stage, $publish, $action, $automatic, $lock, $maxProofBytes, $resume) {
            $this->checkDeadline();
            $row = $db->table(LessonContentBulkPublishing::TABLE)->where('id',$id)->lock($lock)->first();
            $this->ensure($row !== null, 'Bulk review was not found.');
            $payload = json_decode($row->payload,true,32,JSON_THROW_ON_ERROR);
            $plan = json_decode($row->plan,true,32,JSON_THROW_ON_ERROR);
            $input = array_intersect_key($payload,array_flip(['title','note','link','metadata']));
            $this->ensure(hash_equals($row->input_hash, LessonContentDestinationPlan::digest(
                [(int)$row->source_id,$plan['choice'],$plan['snapshot'],$input]))
                && hash_equals($row->review_hash, LessonContentDestinationPlan::digest([$row->input_hash,$plan])),
                'The recorded review does not match.');
            $marker = $payload[self::MARKER] ?? null;
            $isPublished = $row->state === 'published';
            $isExpired = $row->state === 'ready' && (int) $row->expires_unix < time() && !$marker;
            $isResuming = $row->state === 'expired' && $marker;
            $this->ensure($isPublished || $isExpired || $isResuming, 'Review is live or its outcome is uncertain; no files can be reclaimed.');
            if ((int) $row->retained_bytes === 0) {
                return ['receipt'=>$id,'state'=>$row->state,'reclaimed'=>isset($marker['finished_at']),'reserved_bytes'=>0];
            }
            if ($automatic) {
                $this->ensure(($payload['stage_journal'] ?? null) === $stage && ($payload['publish_journal'] ?? null) === $publish
                    && !isset($payload['staging_automatic_blocked']) && ($resume ? ($marker['automatic'] ?? false) : !$marker),
                    'Legacy, unmatched or interrupted staging requires operator review.');
            }
            $this->ensure($isPublished ? $row->result !== null : ($row->result === null && $publish === null),
                'Publication evidence disagrees with the review state.');
            $paths = $payload['stage_paths'] ?? [];
            $meta = $payload['metadata'] ?? [];
            $this->ensure($paths && count($paths) <= 20 && array_keys($paths) === array_keys($meta),
                'Incomplete staging evidence.');
            $bytes = array_sum(array_column($meta, 'size_bytes'));
            $copies = count($plan['targets'] ?? []);
            $this->ensure($copies >= 1 && $copies <= 20
                && (int) $row->retained_bytes === ($isPublished ? $bytes : $bytes * (1 + $copies)), 'Staging reservation does not match its review.');
            if ($automatic) {
                $this->ensure($bytes <= intdiv($maxProofBytes,$isPublished ? 1 + $copies : 1),
                    'Staging exceeds the online verification budget; use CLI inspection.');
            }

            $handles = [];
            try {
                $directories = ['files'=>$this->directoryIdentity('files'), 'journals'=>$this->directoryIdentity('journals')];
                $staged = $this->journal($stage, $id, 'stage', 'sealed', $handles);
                $this->ensure($staged['paths'] === $paths, 'Stage journal and review paths differ.');
                $this->ensure(!$db->table('lesson_content_attachments')->whereIn('path',$paths)->lock($lock)->first(),
                    'An attachment record owns a staging path.');
                $stageFacts = [];
                $files = [];
                $identities = [];
                foreach ($paths as $index=>$path) {
                    $file = $directories['files']['path'].DIRECTORY_SEPARATOR.basename($path);
                    $present = $this->storage->safeFile($file);
                    $expected = $marker['files'][$path] ?? null;
                    $this->ensure($present || $expected !== null, 'A staging file is missing before authorized reclamation.');
                    $facts = $present ? $this->verifiedFile($file, $meta[$index], $identities) : $expected;
                    $this->ensure(!$marker || $facts === $expected, 'Staging file identity changed.');
                    $stageFacts[$path] = $facts;
                    $files[$path] = ['absolute'=>$file, 'present'=>$present];
                }
                $committed = $isPublished ? $this->publication($row, $plan, $paths, $meta, $publish, $handles, $directories, $identities,$lock) : null;
                $evidence = ['server'=>$db->selectOne('SELECT DATABASE() AS db, @@hostname AS host, @@port AS port, @@datadir AS data', [], false),
                    'receipt'=>$id, 'uuid'=>$row->operation_id, 'owner'=>[(int)$row->teacher_id,(int)$row->actor_id,(int)$row->source_id],
                    'review'=>$row->review_hash, 'scope'=>$isPublished ? 'published' : 'expired', 'expires'=>(int)$row->expires_unix,
                    'retained'=>(int)$row->retained_bytes, 'metadata'=>$meta, 'directories'=>$directories,
                    'stage_journal'=>[$stage,$staged], 'stage_facts'=>$stageFacts, 'publication'=>$committed];
                $this->ensure(!$marker || hash_equals($this->seal('intent',$evidence), $marker['seal'] ?? ''),
                    'The saved staging intent does not match the current evidence.');
                return $action($row,$payload,$evidence,$files);
            } finally {
                foreach ($handles as $handle) fclose($handle);
            }
        });
    }

    private function publication($row, array $plan, array $stagePaths, array $meta, ?string $journal, array &$handles,
        array $directories, array &$identities, $lock): array
    {
        $result = json_decode($row->result,true,32,JSON_THROW_ON_ERROR);
        $paths = $result['paths'] ?? [];
        $targets = $result['targets'] ?? [];
        $proof = $this->journal($journal ?? '',(int)$row->id,'publish','committed',$handles);
        $this->ensure($targets && count($targets) === count($plan['targets'] ?? [])
            && count($paths) === count($targets) * count($meta) && array_keys($paths) === $proof['paths']
            && !array_intersect(array_keys($paths),$stagePaths), 'Committed journal and destination result differ.');
        $parents = DB::table('lesson_teacher_room_term_exam')->whereIn('id',array_column($targets,'content'))
            ->orderBy('id')->lock($lock)->get()->keyBy('id');
        $this->ensure($parents->count() === count($targets), 'A committed content record is missing.');
        $attachments = DB::table('lesson_content_attachments')->whereIn('path',array_keys($paths))
            ->orderBy('path')->lock($lock)->get()->keyBy('path');
        $contentIds = array_values($paths);
        $fileProof = [];
        foreach ($targets as $index=>$target) {
            $parent = $parents[$target['content']];
            $planned = $plan['targets'][$index];
            $this->ensure((int)$parent->teacher_id === (int)$row->teacher_id && (string)$parent->type === '4'
                && !$parent->upload_deleted_at && $parent->upload_payload_hash === $row->review_hash
                && hash_equals(hash_hmac('sha256','bulk-file:'.$row->teacher_id.':'.$row->operation_id.':'.$target['room'],config('app.key')),
                    (string)$parent->upload_request_hash)
                && (int)$parent->room_id === $target['room'] && $target['room'] === $planned['room']
                && (int)$parent->lecture_id === $target['lesson']
                && ($planned['lesson'] === $target['lesson'] || ($planned['reason'] === 'create' && !empty($target['created_lesson']))),
                'Committed content does not match the publication.');
            foreach ($meta as $position=>$expected) {
                $path = $proof['paths'][$index * count($meta) + $position];
                $attachment = $attachments[$path] ?? null;
                $this->ensure($attachment && $contentIds[$index * count($meta) + $position] === $target['content']
                    && (int)$attachment->content_id === $target['content'] && (int)$attachment->position === $position
                    && $attachment->disk === LessonContentStorage::DISK && !$attachment->deleted_at && !$attachment->purged_at
                    && (int)$attachment->size_bytes === $expected['size_bytes'] && $attachment->sha256 === $expected['sha256'],
                    'Committed attachment ownership is incomplete or no longer matches.');
                $file = $directories['files']['path'].DIRECTORY_SEPARATOR.basename($path);
                $fileProof[$path] = [$attachment->id,$this->verifiedFile($file,$expected,$identities)];
            }
        }
        return [$journal,$proof,$result,$fileProof];
    }

    private function journal(string $name, int $id, string $scope, string $state, array &$handles): array
    {
        $this->ensure(preg_match('~^('.LessonContentJournal::ID_PATTERN.')\.json$~D',$name,$match), 'An exact journal filename is required.');
        $file = $this->directoryIdentity('journals')['path'].DIRECTORY_SEPARATOR.$name;
        $this->ensure($this->storage->safeFile($file), 'A required journal is missing.');
        $handle = @fopen($file,'rb');
        $this->ensure($handle !== false, 'The journal could not be read.');
        $handles[] = $handle;
        $this->ensure(flock($handle,LOCK_EX|LOCK_NB), 'The journal is in use.');
        $record = LessonContentJournal::read($handle,$match[1]);
        $this->ensure($record && ($record['receipt'] ?? null) === $id && $record['scope'] === $scope && $record['state'] === $state,
            'The journal does not prove the required staging or publication state.');
        return $record;
    }

    private function verifiedFile(string $file, array $expected, array &$identities): array
    {
        $facts = $this->fileFacts($file);
        $key = $facts['dev'].':'.$facts['ino'];
        $this->ensure(!isset($identities[$key]) && $facts['size'] === $expected['size_bytes']
            && $this->digestFile($file) === $expected['sha256'] && $this->fileFacts($file) === $facts,
            'Private file identity or digest does not match.');
        $identities[$key] = true;
        return $facts;
    }

    private function digestFile(string $file)
    {
        if ($this->deadline === null) return @hash_file('sha256',$file);
        $handle = @fopen($file,'rb');
        $this->ensure($handle !== false,'Private bytes could not be read.');
        $hash = hash_init('sha256');
        try {
            while (!feof($handle)) {
                $this->checkDeadline();
                $bytes = fread($handle,1048576);
                $this->ensure($bytes !== false && ($bytes !== '' || feof($handle)), 'Private bytes could not be read.');
                hash_update($hash,$bytes);
            }
            return hash_final($hash);
        } finally { fclose($handle); }
    }

    private function checkDeadline(): void
    {
        $this->ensure($this->deadline === null || hrtime(true) / 1000000000 < $this->deadline, 'Online staging verification ran out of time.');
    }

    private function fileFacts(string $file): array
    {
        $this->ensure($this->storage->safeFile($file), 'A required private file is missing.');
        $stat = @lstat($file);
        $this->ensure($stat && $stat['nlink'] === 1 && $stat['ino'] > 0 && ($stat['mode'] & 0170000) === 0100000,
            'The filesystem cannot prove independent private file ownership.');
        return array_intersect_key($stat,array_flip(['dev','ino','mode','nlink','size','mtime','ctime']));
    }

    private function directoryIdentity(string $kind): array
    {
        clearstatcache(true);
        $path = $this->storage->directory($kind);
        $root = rtrim(str_replace(['/', '\\'], DIRECTORY_SEPARATOR, (string)config('filesystems.disks.'.LessonContentStorage::DISK.'.root')), DIRECTORY_SEPARATOR);
        $stat = $path !== null ? @stat($path) : null;
        $this->ensure($stat && $stat['ino'] > 0 && dirname($path) === $root, 'The canonical private directory is unavailable.');
        return ['path'=>$path,'dev'=>$stat['dev'],'ino'=>$stat['ino']];
    }

    protected function removeStage(string $file): void
    {
        $this->ensure(@unlink($file), 'A verified staging file could not be removed.');
    }

    private function save($row, array $changes): void
    {
        $this->ensure(DB::table(LessonContentBulkPublishing::TABLE)->where('id',$row->id)
            ->update($changes + ['updated_at'=>now()]) === 1, 'Could not record staging reclamation.');
    }

    private function encode(array $value): string { return json_encode($value, JSON_THROW_ON_ERROR); }

    private function seal(string $scope, array $value): string
    {
        return hash_hmac('sha256',$this->encode(['bulk-staging-reclamation-v1',$scope,$value]),config('app.key'));
    }

    private function ensure(bool $condition, string $message): void
    {
        if (!$condition) throw new RuntimeException($message);
    }
}
