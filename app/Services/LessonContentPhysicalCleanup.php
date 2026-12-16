<?php

namespace App\Services;

use App\LessonContentAttachment;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

final class LessonContentPhysicalCleanup
{
    private const TTL = 300;
    private const MAX_BYTES = 2147483648;

    public function inspect(int $id): array
    {
        return $this->withCandidate($id, function ($row, $file, $facts) {
            $expires = time() + self::TTL;
            return ['attachment_id'=>$row->id, 'relative_path'=>$row->path, 'bytes'=>(int) $row->size_bytes,
                'sha256'=>$row->sha256, 'expires_at_unix'=>$expires, 'approval'=>$expires.'.'.$this->seal($expires, $facts)];
        });
    }

    public function execute(int $id, string $approval): array
    {
        if (!preg_match('/^([1-9][0-9]{0,10})\.([a-f0-9]{64})$/D', $approval, $match)
            || (int) $match[1] < time() || (int) $match[1] > time() + self::TTL) {
            throw new RuntimeException('Missing, invalid or expired cleanup approval.');
        }
        return $this->withCandidate($id, function ($row, $file, $facts) use ($match) {
            if ((int) $match[1] < time() || !hash_equals($this->seal((int) $match[1], $facts), $match[2])) {
                throw new RuntimeException('Cleanup approval no longer matches the database and storage evidence.');
            }
            if ($this->fileFacts($row->path)[1] !== $facts['location'] || !@unlink($file)) {
                throw new RuntimeException('Private file could not be verified and removed.');
            }
            $row->purged_at = now();
            if (!$row->save()) throw new RuntimeException('Physical removal could not be recorded.');
            return ['attachment_id'=>$row->id, 'purged'=>true];
        });
    }

    private function withCandidate(int $id, callable $action): array
    {
        app(LessonContentFeature::class)->requireEnabled();
        $epoch = config('lesson_content.physical_cleanup_pair_epoch');
        if (PHP_SAPI !== 'cli' || config('lesson_content.physical_cleanup_enabled', false) !== true
            || !is_string($epoch) || !Str::isUuid($epoch) || !config('app.key')) {
            throw new RuntimeException('Physical cleanup requires an explicitly approved database/storage epoch.');
        }
        $db = DB::connection();
        if ($id < 1 || $db->getDriverName() !== 'mysql' || $db->transactionLevel() !== 0 || $db->getPdo()->inTransaction()) {
            throw new RuntimeException('Physical cleanup requires a fresh primary database transaction.');
        }
        return $db->transaction(function () use ($db, $id, $epoch, $action) {
            $server = $db->selectOne('SELECT DATABASE() AS db, @@hostname AS host, @@port AS port, @@server_id AS server_id', [], false);
            $row = LessonContentAttachment::onlyTrashed()->whereNull('purged_at')->whereKey($id)->lockForUpdate()->first();
            if (!$row || $row->disk !== LessonContentStorage::DISK || !LessonContentJournal::legacyPath($row->path)
                || (int) $row->size_bytes < 1 || (int) $row->size_bytes > self::MAX_BYTES
                || !is_string($row->sha256) || !preg_match('/^[a-f0-9]{64}$/D', $row->sha256)) {
                throw new RuntimeException('No verifiable pending attachment tombstone.');
            }
            $parent = $db->table('lesson_teacher_room_term_exam')->where('id', $row->content_id)->lockForUpdate()
                ->first(['id','type','upload_request_hash','upload_payload_hash','upload_revision','upload_deleted_at']);
            if (!$parent || (string) $parent->type !== '4' || !$parent->upload_request_hash) {
                throw new RuntimeException('Managed attachment ownership could not be verified.');
            }
            [$file, $location] = $this->fileFacts($row->path);
            $handle = @fopen($file, 'rb');
            if (!$handle) throw new RuntimeException('Approved private file is not readable.');
            try {
                if (!flock($handle, LOCK_EX | LOCK_NB) || $this->statFacts(fstat($handle)) !== $location['file']
                    || $location['file']['size'] !== (int) $row->size_bytes) {
                    throw new RuntimeException('Approved private file is busy or has changed.');
                }
                $hash = hash_init('sha256');
                if (hash_update_stream($hash, $handle, (int) $row->size_bytes + 1) !== (int) $row->size_bytes
                    || !hash_equals($row->sha256, hash_final($hash)) || $this->fileFacts($row->path)[1] !== $location) {
                    throw new RuntimeException('Private bytes do not match the recorded tombstone.');
                }
            } finally { fclose($handle); }
            $attributes = $row->getAttributes();
            ksort($attributes);
            return $action($row, $file, ['epoch'=>$epoch, 'server'=>$server, 'connection_host'=>$db->getConfig('host'),
                'row'=>$attributes, 'parent'=>$parent, 'location'=>$location]);
        });
    }

    private function fileFacts(string $relative): array
    {
        clearstatcache(true);
        $storage = app(LessonContentStorage::class);
        $directory = $storage->directory('files');
        $root = rtrim(str_replace(['/', '\\'], DIRECTORY_SEPARATOR, (string) config('filesystems.disks.'.LessonContentStorage::DISK.'.root')), DIRECTORY_SEPARATOR);
        if ($directory === null || dirname($directory) !== $root) {
            throw new RuntimeException('The canonical private root is missing or redirected.');
        }
        $file = $directory.DIRECTORY_SEPARATOR.basename($relative);
        if (!$storage->safeFile($file)) throw new RuntimeException('Private file is missing; tombstone retained.');
        return [$file, ['path'=>$file, 'root'=>$this->statFacts(@stat($root)),
            'directory'=>$this->statFacts(@stat($directory)), 'file'=>$this->statFacts(@stat($file))]];
    }

    private function statFacts($stat): array
    {
        if (!is_array($stat)) throw new RuntimeException('Private filesystem identity is unavailable.');
        return array_intersect_key($stat, array_flip(['dev','ino','mode','nlink','size','mtime','ctime']));
    }

    private function seal(int $expires, array $facts): string
    {
        return hash_hmac('sha256', json_encode(['lesson-content-purge-v1', $expires, $facts], JSON_THROW_ON_ERROR), config('app.key'));
    }
}
