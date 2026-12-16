<?php

if (!isset($database) || !preg_match('/^aladham_lesson_test_[a-f0-9]{16}$/D', $database)
    || DB::selectOne('SELECT DATABASE() AS db')->db !== $database) throw new RuntimeException('Fixture guard failed.');

$cleanup = app(App\Services\LessonContentPhysicalCleanup::class);
$cli = Illuminate\Support\Facades\Artisan::class;
$response = $create([$upload('retire.txt', 'paired fixture bytes'), $upload('retain.txt', 'paired fixture bytes')]);
$assertStatus($response, 200, 'managed upload works with cleanup disabled and no pairing metadata');
$content = json_decode($response->getContent(), true)['content_id'];
$pairFiles = App\LessonContentAttachment::where('content_id',$content)->orderBy('position')->get();
[$target, $peer] = [$pairFiles[0], $pairFiles[1]];
$path = $disk->path($target->path);
$original = file_get_contents($path);
$assertStatus($http($accounts[1], 'POST', '/SMARMANger/dashboard/teacher/lesson-content/'.$content.'/attachments/'.$target->id.'/remove', ['revision'=>1]), 200, 'remove accepts authorized Teacher without cleanup approval');
$check(file_get_contents($path) === $original && $target->fresh()->purged_at === null, 'HTTP removal never purges bytes');
$assertStatus($http($accounts[2], 'GET', '/SMARMANger/lesson-content/attachments/'.$target->id.'/download'), 404, 'removed file cannot be downloaded while retained');
$check($cli::call('lesson-content:cleanup', ['--execute'=>true]) === 1 && is_file($path), 'legacy execute cannot delete journals or attachments');
$reject(fn () => $cleanup->inspect($target->id), 'explicitly approved');

$epoch = (string) Illuminate\Support\Str::uuid();
config(['lesson_content.physical_cleanup_enabled'=>true, 'lesson_content.physical_cleanup_pair_epoch'=>'invalid']);
$reject(fn () => $cleanup->inspect($target->id), 'explicitly approved');
config(['lesson_content.physical_cleanup_pair_epoch'=>$epoch]);
$reject(fn () => $cleanup->inspect($peer->id), 'No verifiable pending');
$check($cli::call('lesson-content:cleanup', ['--attachment'=>(string) $target->id]) === 0, 'paired CLI inspection issues an approval without deleting');
$plan = json_decode($cli::output(), true);
$approval = $plan['approval'];
$check($plan['attachment_id']===$target->id && $plan['sha256']===$target->sha256 && file_get_contents($path)===$original, 'plan binds the exact pending file');
$check($cli::call('lesson-content:cleanup', ['--attachment'=>(string) $target->id,'--approval'=>$approval,'--execute'=>true]) === 1 && is_file($path), 'execution refuses missing pairing attestation');
$reject(fn () => $cleanup->execute($target->id, (time()-1).'.'.str_repeat('0',64)), 'expired');
config(['lesson_content.physical_cleanup_pair_epoch'=>(string) Illuminate\Support\Str::uuid()]);
$reject(fn () => $cleanup->execute($target->id,$approval), 'no longer matches');
config(['lesson_content.physical_cleanup_pair_epoch'=>$epoch]);

// An independently restored database with the exact fixture rows is not the original target.
$copy = 'aladham_lesson_test_'.bin2hex(random_bytes(8));
$default = DB::getDefaultConnection();
$connection = config('database.connections.'.$default);
DB::statement("CREATE DATABASE `$copy` CHARACTER SET utf8mb4");
try {
    foreach (['lesson_teacher_room_term_exam','lesson_content_attachments'] as $table) {
        DB::statement("CREATE TABLE `$copy`.`$table` LIKE `$database`.`$table`");
    }
    DB::statement("INSERT INTO `$copy`.lesson_teacher_room_term_exam SELECT * FROM lesson_teacher_room_term_exam WHERE id = ?", [$content]);
    DB::statement("INSERT INTO `$copy`.lesson_content_attachments SELECT * FROM lesson_content_attachments WHERE id = ?", [$target->id]);
    config(['database.connections.lesson_content_pair_copy'=>array_replace($connection,['database'=>$copy])]);
    DB::setDefaultConnection('lesson_content_pair_copy');
    $check(DB::selectOne('SELECT DATABASE() AS db')->db===$copy, 'secondary fixture connection identity verified');
    $reject(fn () => $cleanup->execute($target->id,$approval), 'no longer matches');
} finally {
    DB::setDefaultConnection($default);
    DB::purge('lesson_content_pair_copy');
    DB::statement("DROP DATABASE `$copy`");
}
$check(file_get_contents($path)===$original && $target->fresh()->purged_at===null, 'independently restored database cannot purge valid bytes');

$diskKey = 'filesystems.disks.'.App\Services\LessonContentStorage::DISK;
$diskConfig = config($diskKey);
$alternate = $storage.'/independent-disk';
mkdir($alternate.'/files',0700,true);
$alternatePath = $alternate.'/'.$target->path;
file_put_contents($alternatePath,$original);
config([$diskKey=>array_replace($diskConfig,['root'=>$alternate])]);
try { $reject(fn () => $cleanup->execute($target->id,$approval), 'no longer matches'); }
finally { config([$diskKey=>$diskConfig]); }
$check(file_get_contents($alternatePath)===$original && file_get_contents($path)===$original, 'copied storage with identical bytes cannot reuse approval');

// Also simulate in-place restoration to a different row state, then invalid path and missing bytes.
$deleted = $target->fresh()->getRawOriginal('deleted_at');
DB::table('lesson_content_attachments')->where('id',$target->id)->update(['deleted_at'=>null]);
$reject(fn () => $cleanup->execute($target->id,$approval), 'No verifiable pending');
DB::table('lesson_content_attachments')->where('id',$target->id)->update(['deleted_at'=>$deleted,'path'=>'../outside.txt']);
$reject(fn () => $cleanup->execute($target->id,$approval), 'No verifiable pending');
DB::table('lesson_content_attachments')->where('id',$target->id)->update(['path'=>$target->path]);
rename($path,$path.'.fixture-keep');
$reject(fn () => $cleanup->execute($target->id,$approval), 'file is missing');
$check($target->fresh()->purged_at===null, 'absence does not mark a row purged');
if (@symlink($path.'.fixture-keep',$path)) {
    try { $reject(fn () => $cleanup->execute($target->id,$approval), 'Unsafe private attachment file'); }
    finally { unlink($path); }
} else {
    DB::table('lesson_content_attachments')->where('id',$target->id)->update(['path'=>$target->path]);
    mkdir($path);
    try { $reject(fn () => $cleanup->execute($target->id,$approval), 'Unsafe private attachment file'); }
    finally { rmdir($path); }
    echo "File symlink fixture unavailable; directory and path guards verified.\n";
}
rename($path.'.fixture-keep',$path);
file_put_contents($path,str_repeat('x',strlen($original)));
$reject(fn () => $cleanup->execute($target->id,$approval), 'bytes do not match');
$check(file_get_contents($path)!==$original && $target->fresh()->purged_at===null, 'replacement bytes are preserved');
file_put_contents($path,$original);
touch($path,time()-60);
$reject(fn () => $cleanup->execute($target->id,$approval), 'no longer matches');

// A lock on the file also blocks approval execution, then two PHP processes race one approval.
$approval = $cleanup->inspect($target->id)['approval'];
$held = fopen($path,'rb'); flock($held,LOCK_EX);
try { $reject(fn () => $cleanup->execute($target->id,$approval), 'busy'); }
finally { fclose($held); }
$job = (string) Illuminate\Support\Str::uuid();
file_put_contents($storage.'/uploads/'.$job.'.json',json_encode(['id'=>$target->id,'epoch'=>$epoch,'approval'=>$approval]));
$workers = [];
for ($i=0;$i<2;$i++) {
    $pipes=[];
    $process=proc_open([PHP_BINARY,__DIR__.'/lesson-content-mariadb.php','--worker',$database,$storage,$job,'paired-purge'],
        [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,$project);
    if(!is_resource($process))throw new RuntimeException('Cannot start paired cleanup fixture worker.');
    fclose($pipes[0]);$workers[]=[$process,$pipes];
}
$count=0;
foreach($workers as [$process,$pipes]){
    $result=json_decode(stream_get_contents($pipes[1]),true);$errors=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);
    $check(proc_close($process)===0 && !$errors && is_array($result),'paired cleanup worker exits normally: '.$errors);
    $count+=(int)$result['purged'];
}
$check($count===1 && !is_file($path) && $target->fresh()->purged_at!==null && $disk->exists($peer->path), 'one worker purges only the approved tombstone; independent peer survives');
$reject(fn () => $cleanup->execute($target->id,$approval), 'No verifiable pending');
config(['lesson_content.physical_cleanup_enabled'=>false,'lesson_content.physical_cleanup_pair_epoch'=>null]);
