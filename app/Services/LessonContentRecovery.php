<?php

namespace App\Services;

use App\LessonContentAttachment;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class LessonContentRecovery
{
    public const MAX_SCAN = 512;
    private const MAX_PATHS_PER_RUN = 1600;
    private const GRACE_SECONDS = 3600;

    public function run($execute = false, ?string $only = null)
    {
        app(LessonContentFeature::class)->requireEnabled();
        if ($execute) throw new RuntimeException('Journal inspection cannot authorize physical deletion.');
        $pattern = '~^('.LessonContentJournal::ID_PATTERN.')\.json$~D';
        if ($only !== null && !preg_match($pattern, $only)) throw new RuntimeException('Invalid cleanup journal name.');
        $storage = app(LessonContentStorage::class);
        $result = ['unowned_files'=>0, 'purged_files'=>0, 'skipped_journals'=>0, 'removed_attachments'=>0,
            'invalid_journals'=>0, 'uncertain_journals'=>0, 'scan_limited'=>false];
        $directory = $storage->directory('journals');
        if ($directory !== null) {
            $entries = $only !== null ? [$only] : new \FilesystemIterator($directory, \FilesystemIterator::CURRENT_AS_PATHNAME | \FilesystemIterator::SKIP_DOTS);
            $scanned = 0;
            $budget = self::MAX_PATHS_PER_RUN;
            foreach ($entries as $entry) {
                if ($scanned++ >= self::MAX_SCAN) { $result['scan_limited'] = true; break; }
                $name = basename($entry);
                if (preg_match($pattern, $name, $match)) {
                    $this->recover($storage, $directory.DIRECTORY_SEPARATOR.$name, $match[1], $budget, $result);
                    if ($result['scan_limited']) break;
                }
            }
        }
        return $result;
    }

    private function recover(LessonContentStorage $storage, string $journal, string $id, int &$budget, array &$result): void
    {
        try {
            if (!$storage->safeFile($journal) || filemtime($journal) > time() - self::GRACE_SECONDS) return;
        } catch (RuntimeException $error) {
            $result['invalid_journals']++;
            $result['skipped_journals']++;
            return;
        }
        $handle = @fopen($journal, 'rb');
        if (!$handle || !flock($handle, LOCK_EX | LOCK_NB)) {
            if ($handle) fclose($handle);
            $result['skipped_journals']++;
            return;
        }
        $clean = false;
        try {
            $stat = fstat($handle);
            if ($stat === false || $stat['mtime'] > time() - self::GRACE_SECONDS) return;
            $record = LessonContentJournal::read($handle, $id);
            if ($record === null) {
                $result['invalid_journals']++;
            } else {
                if (count($record['paths']) > $budget) { $result['scan_limited'] = true; return; }
                $budget -= count($record['paths']);
                $clean = $this->inspect($record['parent'], $record['paths'], function ($parent, $owned) use ($record, &$result) {
                    if ($record['state'] === 'blocked') return false;
                    if (isset($record['receipt'])) return $this->explainBulk($record, $owned);
                    if ($record['state'] !== 'legacy' && ($parent || $owned || $record['state'] === 'committed')) {
                        // The committed parent must explain every file. Partial ownership is not recoverable automatically.
                        return $parent && count($owned) === count($record['paths'])
                            && !array_filter($owned, fn ($id) => $id !== $record['parent']);
                    }
                    foreach ($record['paths'] as $path) {
                        if (isset($owned[$path])) continue;
                        $result['unowned_files']++;
                    }
                    return $record['state'] === 'legacy' && count($owned) === count($record['paths']);
                });
                if (!$clean) $result['uncertain_journals']++;
            }
        } catch (\Exception $error) {
            // Unavailable database, lock timeout or unsafe filesystem: retain evidence for retry.
            $result['uncertain_journals']++;
        } finally { fclose($handle); }
        if (!$clean) $result['skipped_journals']++;
    }

    private function explainBulk(array $record, array $owned): bool
    {
        $operation = DB::table(LessonContentBulkPublishing::TABLE)->where('id', $record['receipt'])->lockForUpdate()->first();
        if (!$operation) return false;
        $payload = json_decode($operation->payload,true,32,JSON_THROW_ON_ERROR);
        if (!empty($payload['stage_promoted'])) {
            if ($operation->state!=='published' || (int)$operation->retained_bytes!==0 || !$operation->result) return false;
            $result = json_decode($operation->result,true,32,JSON_THROW_ON_ERROR);
            $all = $result['paths'] ?? [];
            $stage = $payload['stage_paths'] ?? [];
            $first = $result['targets'][0]['content'] ?? null;
            if (!$first || !$stage || array_slice($all,0,count($stage),true)!==array_fill_keys($stage,$first)) return false;
            $expected = $record['scope']==='stage' ? array_fill_keys($stage,$first) : array_slice($all,count($stage),null,true);
            return $record['state']===($record['scope']==='stage'?'sealed':'committed')
                && $record['paths']===array_keys($expected) && count($owned)===count($expected)
                && !array_diff_assoc($expected,$owned);
        }
        if ($record['scope'] === 'stage') {
            if ($owned || !in_array($operation->state, ['ready','publishing','published','expired'], true)) return false;
            if ($operation->state === 'expired' && empty($payload['staging_reclamation'])) return false;
            return $record['paths'] === ($payload['stage_paths'] ?? null);
        }
        if ($operation->state !== 'published' || !$operation->result) return false;
        $paths = json_decode($operation->result, true, 32, JSON_THROW_ON_ERROR)['paths'] ?? [];
        return $record['paths'] === array_keys($paths) && count($owned) === count($paths)
            && !array_diff_assoc($paths, $owned);
    }

    private function inspect(?int $parentId, array $paths, callable $action): bool
    {
        if (DB::transactionLevel() !== 0 || count($paths) > LessonContentJournal::MAX_PATHS
            || DB::connection()->getPdo()->inTransaction()) {
            throw new RuntimeException('Private attachment ownership is uncertain.');
        }
        return DB::transaction(function () use ($parentId, $paths, $action) {
            // The writer inserts this parent before journaling the first byte. A primary locking
            // read waits for an in-flight insert/commit instead of seeing a stale snapshot.
            $parent = $parentId !== null && DB::table('lesson_teacher_room_term_exam')->where('id', $parentId)
                ->lockForUpdate()->first(['id']) !== null;
            $owned = [];
            foreach (array_chunk($paths, 100) as $chunk) {
                foreach (LessonContentAttachment::withTrashed()->whereIn('path', $chunk)->orderBy('path')
                    ->lockForUpdate()->get(['content_id', 'path']) as $row) {
                    $key = strtolower($row->path);
                    if (!in_array($key, $chunk, true)) throw new RuntimeException('Unexpected private path ownership.');
                    $owned[$key] = (int) $row->content_id;
                }
            }
            return $action($parent, $owned);
        });
    }
}
