<?php

// Included only after the parent runner verifies the disposable database and private root.
if (!isset($database) || !preg_match('/^aladham_lesson_test_[a-f0-9]{16}$/D', $database)
    || DB::selectOne('SELECT DATABASE() AS db')->db !== $database) throw new RuntimeException('Fixture guard failed.');

$recovery = app(App\Services\LessonContentRecovery::class);
$journal = function (array $paths, bool $old = true) use ($disk) {
    $name = Illuminate\Support\Str::uuid().'.json';
    $disk->put('journals/'.$name, json_encode(['paths'=>$paths]));
    if ($old) touch($disk->path('journals/'.$name), time() - 7200);
    return $name;
};
$orphan = function ($exists = true) use ($disk) {
    $path = 'files/'.Illuminate\Support\Str::uuid().'.txt';
    if ($exists) $disk->put($path, 'Uncommitted fixture bytes');
    return $path;
};
$allPresent = function (array $paths) use ($disk) {
    return count(array_filter($paths, fn ($path) => $disk->exists($path))) === count($paths);
};
$reject = function (callable $attempt, string $contains) use ($check) {
    try { $attempt(); } catch (RuntimeException $error) {
        $check(strpos($error->getMessage(), $contains) !== false, 'expected fixture failure: '.$contains);
        return;
    }
    $check(false, 'expected fixture failure: '.$contains);
};

$oldPaths = array_map(fn () => $orphan(), range(1, 18));
$name = $journal(array_merge($oldPaths, [$file->path, $orphan(false)]));
$dry = $recovery->run(false, $name);
$check($dry['unowned_files'] === 19 && $allPresent($oldPaths), '20-path v1 dry run keeps bytes');
$reject(fn () => $recovery->run(true, $name), 'cannot authorize');
$check($recovery->run(false, $name)===$dry && $disk->exists($file->path) && $disk->exists('journals/'.$name), 'repeated inspection is idempotent and keeps unknown paths');
$legacyPaths = array_map(fn () => $orphan(), range(1, 30));
$name = $journal($legacyPaths);
$check($recovery->run(false, $name)['unowned_files'] === 30 && $allPresent($legacyPaths), 'historical 30-file v1 journals remain inspectable');
$tombstone = $orphan();
$removed = App\LessonContentAttachment::create([
    'content_id'=>$id,'disk'=>App\Services\LessonContentStorage::DISK,'path'=>$tombstone,
    'original_name'=>'removed.txt','mime_type'=>'text/plain','size_bytes'=>$disk->size($tombstone),
    'sha256'=>hash_file('sha256', $disk->path($tombstone)),'position'=>39,
]);
$removed->delete();
$name = $journal([$tombstone]);
$check($recovery->run(false, $name)['unowned_files'] === 0 && $disk->exists($tombstone), 'journal inspection respects soft-deleted ownership');

$safe = $orphan();
foreach ([[$safe, $safe], [$safe, '../legacy.txt'], array_merge([$safe], array_map(fn () => $orphan(false), range(1, 30)))] as $paths) {
    $name = $journal($paths);
    $check($recovery->run(false, $name)['invalid_journals'] === 1 && $disk->exists($safe), 'invalid or duplicate v1 manifest never partially deletes');
}
$fresh = $journal([$safe], false);
$check($recovery->run(false, $fresh)['unowned_files'] === 0 && $disk->exists($safe), 'fresh manifest is not inspected');
$reject(fn () => $recovery->run(false, '../outside.json'), 'Invalid cleanup journal name');

$sources = array_map(fn ($n) => $upload('same.txt', 'Validated source '.$n), range(1, 20));
$meta = array_map(fn ($source) => ['extension'=>'txt', 'size_bytes'=>$source->getSize(), 'sha256'=>hash_file('sha256', $source->getPathname())], $sources);
$inventory = fn () => $disk->files('journals');
$currentName = function (array $before) use ($inventory) {
    $new = array_values(array_diff($inventory(), $before));
    if (count($new) !== 1) throw new RuntimeException('Fixture expected exactly one journal.');
    return basename($new[0]);
};
$oldJournal = function ($name) use ($disk) { touch($disk->path('journals/'.$name), time() - 7200); };
$before = $inventory();
$staging = new App\Services\LessonContentStorage();
$staging->begin();
$name = $currentName($before);
$copies = $staging->fanOut($sources, $meta, 5, 1024 * 1024, 1024);
$paths = array_merge(...$copies);
$check(count($paths) === 100 && count(array_unique($paths)) === 100 && $allPresent($paths), '20 validated sources fan out to 100 unique paths');
foreach ($copies as $copy) foreach ($copy as $i=>$path) {
    if (hash_file('sha256', $disk->path($path)) !== $meta[$i]['sha256'] || $disk->size($path) !== $meta[$i]['size_bytes']) {
        throw new RuntimeException('Fan-out copy differs from validated source.');
    }
}
$check(true, 'all fan-out bytes and checksums match');
$check(unlink($disk->path($copies[0][0])) && $disk->exists($copies[1][0]), 'fixture-only physical deletion of one path cannot affect a peer copy');
$other = new App\Services\LessonContentStorage();
$other->begin();
$reject(fn () => $other->fanOut($sources, $meta, 1, 1024 * 1024, 1024), 'Another private attachment copy');
$check($other->paths() === [], 'concurrent fan-out contender writes nothing');
$other->finish(false);
$staging->finish(false);
$oldJournal($name);
$check($recovery->run(false, $name)['unowned_files'] === 100 && $allPresent(array_slice($paths,1)), 'v2 inspects a 100-copy journal without deleting its bytes');

$capacity = new class extends App\Services\LessonContentStorage {
    protected function availableBytes(string $directory) { return 12; }
};
$capacity->begin();
$reject(fn () => $capacity->fanOut($sources, $meta, 1, 1024 * 1024, 11), 'Insufficient private attachment storage');
$check($capacity->paths() === [], 'capacity rejection creates no destination files');
$capacity->finish(false);
$bounded = new App\Services\LessonContentStorage();
$bounded->begin();
$reject(fn () => $bounded->fanOut($sources, $meta, 21, 1024 * 1024, 1024), 'internal bounds');
$reject(fn () => $bounded->fanOut($sources, $meta, 2, 1, 1024), 'over-budget');
$check(!$bounded->paths(), 'fan-out caps do not permit partial work');
$bounded->finish(false);

$partial = new class extends App\Services\LessonContentStorage {
    protected function copyBytes($input, $output, int $maximum)
    {
        return parent::copyBytes($input, $output, count($this->paths()) === 2 ? 3 : $maximum);
    }
};
$partial->begin();
$reject(fn () => $partial->fanOut($sources, $meta, 2, 1024 * 1024, 1024), 'Unable to store complete');
$partialPaths = $partial->paths();
$check(count($partialPaths) === 2 && $disk->size($partialPaths[1]) === 3, 'short copy remains journaled');
$partial->finish(false);
$check($allPresent($partialPaths) && !App\LessonContentAttachment::withTrashed()->whereIn('path',$partialPaths)->exists(), 'short and completed copies stay private without a download record');
$retryStore = new App\Services\LessonContentStorage();
$retryStore->begin();
$retryCopies = $retryStore->fanOut($sources, $meta, 2, 1024 * 1024, 1024);
$check(count($retryCopies) === 2 && $allPresent(array_merge(...$retryCopies)), 'retry uses a clean operation');
$retryStore->finish(false);

$wrongHash = $meta;
$wrongHash[0]['sha256'] = str_repeat('0', 64);
$corrupt = new App\Services\LessonContentStorage();
$corrupt->begin();
$reject(fn () => $corrupt->fanOut($sources, $wrongHash, 1, 1024 * 1024, 1024), 'checksum mismatch');
$badCopy = $corrupt->paths()[0];
$corrupt->finish(false);
$check($disk->exists($badCopy) && !App\LessonContentAttachment::withTrashed()->where('path',$badCopy)->exists(), 'checksum failure retains an inaccessible, unverified copy');

$before = $inventory();
$torn = new App\Services\LessonContentStorage();
$torn->begin();
$name = $currentName($before);
$tornPath = $torn->store($sources[0], 'txt');
$torn->finish(false);
file_put_contents($disk->path('journals/'.$name), '{"pa', FILE_APPEND);
$oldJournal($name);
$check($recovery->run(false, $name)['invalid_journals'] === 1 && $disk->exists($tornPath), 'torn v2 tail protects earlier bytes');
$oversized = $journal([$safe]);
file_put_contents($disk->path('journals/'.$oversized), str_repeat(' ', App\Services\LessonContentJournal::MAX_BYTES + 1), FILE_APPEND);
$oldJournal($oversized);
$check($recovery->run(false, $oversized)['invalid_journals'] === 1 && $disk->exists($safe), 'oversized journal rejected without processing paths');
$duplicateKey = $journal([$safe]);
file_put_contents($disk->path('journals/'.$duplicateKey), '{"paths":[],"paths":'.json_encode([$safe]).'}');
$oldJournal($duplicateKey);
$check($recovery->run(false, $duplicateKey)['invalid_journals'] === 1 && $disk->exists($safe), 'duplicate JSON key cannot hide journal intents');
$uncertain = $journal([$safe]);
DB::beginTransaction();
try {
    $check($recovery->run(false, $uncertain)['uncertain_journals'] === 1 && $disk->exists($safe), 'transactional snapshot cannot authorize cleanup');
} finally { DB::rollBack(); }

$journalDirectory = $disk->path('journals');
$entries = [];
for ($i = 0; $i <= App\Services\LessonContentRecovery::MAX_SCAN; $i++) {
    $entries[] = $journalDirectory.'/bounded-fixture-'.$i.'.skip';
    touch(end($entries));
}
try {
    $check($recovery->run(false)['scan_limited'], 'scan is bounded even when irrelevant entries dominate');
    $check($recovery->run(false, $uncertain)['unowned_files'] === 1, 'specific recovery works beyond a full default scan');
} finally {
    foreach ($entries as $entry) unlink($entry);
}

// Real independent PHP workers exit with no finish() before or after MariaDB COMMIT.
foreach (['rollback', 'commit', 'inflight'] as $mode) {
    $marker = (string) Illuminate\Support\Str::uuid();
    $ready = $storage.'/uploads/'.$marker.'.json';
    $pipes = [];
    $process = proc_open([PHP_BINARY, __DIR__.'/lesson-content-mariadb.php', '--worker', $database, $storage, $marker, 'recovery-crash', $mode],
        [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']], $pipes, $project);
    if (!is_resource($process)) throw new RuntimeException('Unable to run crash fixture.');
    fclose($pipes[0]);
    $inspectInFlight = null;
    try {
        $receipt = null;
        for ($i = 0; $i < 300 && !$receipt; $i++) {
            $receipt = is_file($ready) ? json_decode(file_get_contents($ready), true) : null;
            if (!$receipt) usleep(20000);
        }
        $check(is_array($receipt), 'worker wrote recoverable '.$mode.' receipt');
        if ($mode === 'inflight') {
            // Temporarily release the file lock in the worker without ending the DB transaction.
            DB::statement('SET SESSION innodb_lock_wait_timeout=1');
            try { $inspectInFlight = $recovery->run(false, $receipt['journal']); }
            finally { DB::statement('SET SESSION innodb_lock_wait_timeout=DEFAULT'); }
            $check($inspectInFlight['uncertain_journals'] === 1 && $disk->exists($receipt['path']), 'primary lock prevents reclaiming an in-flight COMMIT');
        }
    } finally {
        $errors = stream_get_contents($pipes[2]); fclose($pipes[1]); fclose($pipes[2]);
        $check(proc_close($process) === 0 && $errors === '', 'crash fixture worker exited: '.$errors);
    }
    $check($disk->exists($receipt['path']), 'process exit leaves file for recovery');
    $check((bool) DB::table('lesson_content_attachments')->where('path', $receipt['path'])->exists() === ($mode !== 'rollback'), 'MariaDB ownership agrees with '.$mode.' outcome');
    $clean = $recovery->run(false, $receipt['journal']);
    $check($disk->exists('journals/'.$receipt['journal']) && $clean['unowned_files'] === ($mode === 'rollback' ? 1 : 0)
        && $disk->exists($receipt['path']), 'after process exit, inspection preserves all bytes: '.$mode);
}
