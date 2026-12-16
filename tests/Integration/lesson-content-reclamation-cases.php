<?php

use App\LessonContentAttachment;
use App\Services\LessonContentBulkPublishing;
use App\Services\LessonContentJournal;
use App\Services\LessonContentStagingReclamation;
use Illuminate\Support\Str;

if (!isset($database) || !preg_match('/^aladham_lesson_test_[a-f0-9]{16}$/D',$database)
    || DB::selectOne('SELECT DATABASE() AS db')->db !== $database) throw new RuntimeException('Fixture guard failed.');

$reclaimer = app(LessonContentStagingReclamation::class);
$journalArgs = function ($review) use ($receipt,$disk) {
    $row = $receipt($review);
    $journals = [];
    foreach ($disk->files('journals') as $path) {
        $h = fopen($disk->path($path),'rb');
        try { $j = LessonContentJournal::read($h,basename($path,'.json')); } finally { fclose($h); }
        if (($j['receipt'] ?? null) === (int)$row->id) $journals[$j['scope']] = basename($path);
    }
    return [(int)$row->id,$journals['stage'] ?? '',$journals['publish'] ?? null];
};
$fails = function (callable $call, string $message) use ($check) {
    try { $call(); } catch (RuntimeException $error) { $check(true,$message); return; }
    $check(false,$message);
};
$runReclaimer = function (array $args, string $approval, int $stop) use ($project,$storage,$database) {
    [$id,$stage,$publish] = $args;
    $key = (string)Str::uuid();
    file_put_contents($storage.'/uploads/'.$key.'.json',json_encode(['receipt'=>$id,'stage'=>$stage,
        'publish'=>$publish,'approval'=>$approval,'stop'=>$stop]));
    $process = proc_open([PHP_BINARY,__DIR__.'/lesson-content-mariadb.php','--worker',$database,$storage,$key,'bulk-reclaim'],
        [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,$project);
    if (!is_resource($process)) throw new RuntimeException('Could not launch reclaim fixture worker.');
    fclose($pipes[0]);
    return [$process,$pipes];
};
$finishReclaimer = function (array $worker) {
    [$process,$pipes] = $worker;
    $out = stream_get_contents($pipes[1]);
    $err = stream_get_contents($pipes[2]);
    fclose($pipes[1]); fclose($pipes[2]);
    return [proc_close($process),json_decode($out,true),$err];
};
config(['lesson_content_bulk.max_teacher_operations'=>4]);
for ($i = 0; $i < 6; $i++) {
    [$r,$in] = $stage($input(),[$upload('first.txt'),$upload('second.txt')]);
    $answer = $publish($r);
    $assertStatus($answer,200,'consecutive publication with bounded staging maintenance');
    $result = $json($answer);
    $row = $receipt($r);
    $args = $journalArgs($r);
    $durableOutput = json_decode($row->result,true)['paths'];
    $checksums = [];
    foreach ($durableOutput as $path=>$owner) $checksums[$path] = hash_file('sha256',$disk->path($path));
    if ($i === 0) {
        $destination = $disk->path(array_key_first($durableOutput));
        $bytes = file_get_contents($destination);
        file_put_contents($destination,str_repeat('x',strlen($bytes)));
        $fails(fn () => $reclaimer->inspect(...$args),'a same-size but corrupted destination copy blocks reclamation');
        $check((int)$receipt($r)->retained_bytes>0,'corrupt destination cannot release staging');
        file_put_contents($destination,$bytes);
    }
    $proof = $reclaimer->inspect(...$args);
    $before = $snapshot();
    if ($i === 0) {
        $fails(fn () => $reclaimer->execute(...array_merge($args,[$proof['approval'],false])), 'execution without attestation fails closed');
        $empty = Illuminate\Support\Facades\Artisan::call('lesson-content:reclaim-staging', ['receipt'=>$args[0],
            '--stage-journal'=>$args[1],'--publish-journal'=>$args[2]]);
        $check($empty===0 && $snapshot()===$before && $receipt($r)->payload===$row->payload,'CLI inspection is non-destructive');
    }
    if ($i === 1 || $i === 2) {
        $stop = $i === 1 ? 1 : 2;
        [$exit,$body,$error] = $finishReclaimer($runReclaimer($args,$proof['approval'],$stop));
        $check($exit===93 && $error==='' && (int)$receipt($r)->retained_bytes>0,
            'process interruption preserves the reservation after partial or complete removal');
        $proof = $reclaimer->inspect(...$args);
        $check($proof['remaining_files']===2-$stop,'durable intent explains exactly the absent files');
    }
    if ($i === 3) {
        $workers = [$runReclaimer($args,$proof['approval'],0),$runReclaimer($args,$proof['approval'],0)];
        foreach ($workers as $workerResult) {
            [$exit,$body,$error] = $finishReclaimer($workerResult);
            $check($exit===0 && $body['reclaimed']===true && $error==='', 'concurrent reclamation is idempotent');
        }
    } else {
        $check($reclaimer->execute(...array_merge($args,[$proof['approval'],true]))['reclaimed'],
            'approved staging maintenance releases the reservation');
    }
    $after = $receipt($r);
    $check((int)$after->retained_bytes===0 && $after->result===$row->result && $after->state==='published'
        && $after->operation_id===$row->operation_id && $disk->exists('journals/'.$args[1]) && $disk->exists('journals/'.$args[2]),
        'completed cleanup preserves the receipt, published result and journals');
    foreach ($checksums as $path=>$sha) $check(hash_file('sha256',$disk->path($path))===$sha,'committed destination bytes remain unchanged');
    $check($json($publish($r))===$result && $json($status($r))===$result
        && $json($api('POST','review',$in,['attachments'=>[$upload('first.txt'),$upload('second.txt')]]))===$result
        && array_slice($snapshot(),0,3)===array_slice($before,0,3),
        'retry and status preserve all IDs, content, attachments and notifications');
    $check($reclaimer->inspect(...$args)['reclaimed'],'completed receipt has no cleanup left');
    if ($i === 0) {
        $file = LessonContentAttachment::where('content_id',$result['targets'][0]['content'])->firstOrFail();
        $route = '/SMARMANger/lesson-content/attachments/'.$file->id.'/download';
        $assertStatus($http($accounts[2],'GET',$route),200,'authorized Student still sees the published file after reclaim');
        $assertStatus($http($peerStudent,'GET',$route),403,'other section remains unauthorized after reclaim');
    }
}

$priorState = $snapshot();
[$live] = $stage($input(),[$upload()]);
$liveArgs = $journalArgs($live);
$fails(fn () => $reclaimer->inspect(...$liveArgs),'an eligible but live confirmation cannot be reclaimed');
$db::table(LessonContentBulkPublishing::TABLE)->where('id',$liveArgs[0])->update(['expires_unix'=>time()-1]);
$liveProof = $reclaimer->inspect(...$liveArgs);
$reclaimer->execute(...array_merge($liveArgs,[$liveProof['approval'],true]));
config(['lesson_content_bulk.review_seconds'=>2]);
[$expired] = $stage($input(),[$upload()]);
config(['lesson_content_bulk.review_seconds'=>900]);
$expiredArgs = $journalArgs($expired);
while ((int)$receipt($expired)->expires_unix >= time()) usleep(100000);
$ready = $reclaimer->inspect(...$expiredArgs);
$confirmKey = (string)Str::uuid();
file_put_contents($storage.'/uploads/'.$confirmKey.'.json',json_encode(['mode'=>'normal','confirmation'=>$confirmation($expired)]));
$confirmProcess = proc_open([PHP_BINARY,__DIR__.'/lesson-content-mariadb.php','--worker',$database,$storage,$confirmKey,'bulk-http'],
    [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$confirmPipes,$project);
if (!is_resource($confirmProcess)) throw new RuntimeException('Could not launch confirmation fixture worker.');
fclose($confirmPipes[0]);
$check($reclaimer->execute(...array_merge($expiredArgs,[$ready['approval'],true]))['state']==='expired'
    && (int)$receipt($expired)->retained_bytes===0 && $json($status($expired))['state']==='expired',
    'expired unconfirmed review is permanently non-publishable and releases its quota');
[$exit,$body,$err] = $finishReclaimer([$confirmProcess,$confirmPipes]);
$check($exit===0 && $err==='' && $body['status']===409,'concurrent genuine confirmation cannot publish an expired, reclaimed review');
$assertStatus($publish($expired),409,'reclaimed review cannot publish');
$check($snapshot()===$priorState,'expired review never adds content, notices or files');

[$oldSelection] = $stage($input(),[$upload()]);
[$changedSelection] = $stage($input(['rooms'=>[9001]]),[$upload()]);
$check($oldSelection['operation']!==$changedSelection['operation'],'changing the selection starts a separate review');
foreach ([$oldSelection,$changedSelection] as $selection) {
    $args = $journalArgs($selection);
    $db::table(LessonContentBulkPublishing::TABLE)->where('id',$args[0])->update(['expires_unix'=>time()-1]);
    $approval = $reclaimer->inspect(...$args)['approval'];
    $check($reclaimer->execute(...array_merge($args,[$approval,true]))['reclaimed'],'superseded or abandoned reviews can release staging after expiry');
}

[$linkOnly] = $stage($input());
$assertStatus($publish($linkOnly),200,'link-only operation still publishes');
$check((int)$receipt($linkOnly)->retained_bytes===0,'link-only success does not require reclamation');

$blocked = [];
foreach (['missing','wrong-journal','mismatch','uncertain'] as $type) {
    [$r] = $stage($input(),[$upload()]);
    $row = $receipt($r);
    $args = $journalArgs($r);
    $path = json_decode($row->payload,true)['stage_paths'][0];
    $db::table(LessonContentBulkPublishing::TABLE)->where('id',$row->id)->update(['expires_unix'=>time()-1]);
    if ($type === 'missing') $disk->delete($path);
    if ($type === 'wrong-journal') $args[1] = $expiredArgs[1];
    if ($type === 'mismatch') file_put_contents($disk->path($path),'invalid staged bytes');
    if ($type === 'uncertain') $db::table(LessonContentBulkPublishing::TABLE)->where('id',$row->id)->update(['state'=>'publishing']);
    $fails(fn () => $reclaimer->inspect(...$args),'preflight refuses '.$type.' evidence');
    $check((int)$receipt($r)->retained_bytes===(int)$row->retained_bytes, 'no slot released for '.$type.' evidence');
    $blocked[(int)$row->id] = (int)$row->teacher_id;
}
$assertStatus($api('POST','review',$input(),['attachments'=>[$upload()]]),422,'unsafe reviews continue to enforce the four-slot quota');
// Keep unrelated fixture scenarios independent without touching any real data or deleting test evidence.
$db::table(LessonContentBulkPublishing::TABLE)->whereIn('id',array_keys($blocked))->update(['teacher_id'=>9999]);
