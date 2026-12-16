<?php

use App\Services\LessonContentAutomaticStaging;
use App\Services\LessonContentBulkPublishing;
use App\Services\LessonContentStagingReclamation;
use Illuminate\Support\Str;

if (!isset($database) || !preg_match('/^aladham_lesson_test_[a-f0-9]{16}$/D',$database)
    || DB::selectOne('SELECT DATABASE() AS db')->db !== $database) throw new RuntimeException('Fixture guard failed.');

config(['lesson_content_bulk.enabled'=>true,'lesson_content_bulk.create_missing_enabled'=>true,
    'lesson_content_bulk.max_teacher_operations'=>4,'lesson_content_bulk.push_enabled'=>false]);
$fixtures = [];
foreach ([266=>410,267=>411] as $teacher=>$subject) {
    $db::table('teachers')->insert(['id'=>$teacher,'active'=>0]);
    $actor = App\User::create(['name'=>'Automatic fixture','email'=>'auto-'.$teacher.'@example.test',
        'password'=>bcrypt('fixture-only'),'type'=>'1','teacher_id'=>$teacher]);
    $db::table('lessons')->insert(['id'=>$subject,'class_id'=>2,'name'=>'Fixture subject','books'=>'[]']);
    $source = 95000 + $teacher;
    foreach ([132,9001] as $i=>$room) {
        $slot = $db::table('lecture_times')->where('room_id',$room)->value('id');
        $db::table('lesson_room_teacher_lecture_time')->insert(['teacher_id'=>$teacher,'room_id'=>$room,'lesson_id'=>$subject,
            'lecture_time_id'=>$slot,'day_id'=>1,'year_id'=>6,'term_id'=>20]);
        $db::table('lectures')->insert(['id'=>$source+$i*1000,'teacher_id'=>$teacher,'room_id'=>$room,'class_id'=>2,
            'lesson_id'=>$subject,'year_id'=>6,'term_id'=>20,'active'=>0,'key'=>0,'name'=>'Automatic fixture lesson','lecture_time'=>'2026-01-03']);
    }
    $fixtures[$teacher] = ['source'=>$source,'actor'=>$actor,'request'=>fn ($method,$route,$body=[],$files=[]) =>
        $http($actor,$method,'/SMARMANger/dashboard/teacher/lesson-content/bulk/'.$source.'/'.$route,$body,$files)];
}
$autoReview = function ($teacher=266,$rooms=[132,9001],$attachments=true) use ($fixtures,$upload,$json,$assertStatus) {
    $request = $fixtures[$teacher]['request'];
    $options = $json($request('GET','options'));
    $files = $attachments ? [$upload('auto-first.txt'),$upload('auto-second.txt')] : [];
    $r = $request('POST','review',['upload_token'=>(string)Str::uuid(),'mode'=>'selected','rooms'=>$rooms,
        'snapshot'=>$options['snapshot'],'name_addition'=>'Automatic fixture','attachment_count'=>count($files),
        'addition_link'=>'https://example.test/lesson'], $files ? ['attachments'=>$files] : []);
    $assertStatus($r,200,'automatic lifecycle review');
    return $json($r);
};
$verifyReleased = function ($review) use ($receipt,$disk,$check) {
    $row = $receipt($review);
    $payload = json_decode($row->payload,true);
    $promoted = !empty($payload['stage_promoted']);
    $check((int)$row->retained_bytes===0 && ($promoted || isset($payload['staging_reclamation']['finished_at'])),
        'no remaining temporary bytes');
    foreach ($payload['stage_paths'] as $i=>$path) {
        $check($disk->exists($path)===$promoted,'only promoted paths remain');
        if ($promoted) $check(hash_file('sha256',$disk->path($path))===$payload['metadata'][$i]['sha256'],'promoted digest');
    }
    $check($disk->exists('journals/'.$payload['stage_journal']),'stage journal remains available');
    foreach ((json_decode($row->result ?? 'null',true)['paths'] ?? []) as $path=>$owner) {
        $check($disk->exists($path) && App\LessonContentAttachment::where('content_id',$owner)->where('path',$path)->exists(),
            'published copies and ownership survive automatic reclamation');
    }
};
$request = $fixtures[266]['request'];
for ($i=0;$i<10;$i++) {
    $r = $autoReview();
    $before = $snapshot();
    $published = $request('POST','publish',$confirmation($r));
    $assertStatus($published,200,'success without a scheduled or manual cleanup');
    $verifyReleased($r);
    $after = $snapshot();
    $check($after[2]===$before[2]+2 && $json($request('POST','publish',$confirmation($r)))===$json($published)
        && $json($request('GET','status/'.$r['operation']))===$json($published) && $snapshot()===$after,
        'reclamation preserves notices, status, and exact publication retry');
    if ($i===0) {
        $attachment = App\LessonContentAttachment::where('content_id',$json($published)['targets'][0]['content'])->firstOrFail();
        $download = '/SMARMANger/lesson-content/attachments/'.$attachment->id.'/download';
        $assertStatus($http($accounts[2],'GET',$download),200,'current Student keeps access after automatic cleanup');
        $assertStatus($http($peerStudent,'GET',$download),403,'automatic cleanup does not widen Student access');
    }
}

$expire = fn ($r) => $db::table(LessonContentBulkPublishing::TABLE)->where('id',$receipt($r)->id)->update(['expires_unix'=>time()-1]);
$beforeChange = $autoReview();
$afterChange = $autoReview(266,[9001]);
$expire($beforeChange);
$expire($afterChange);
$next = $autoReview();
foreach ([$beforeChange,$afterChange] as $expired) {
    $verifyReleased($expired);
    $check($json($request('GET','status/'.$expired['operation']))['state']==='expired','superseded review cannot become ready again');
    $assertStatus($request('POST','publish',$confirmation($expired)),409,'expired reclaimed review cannot publish');
}
$assertStatus($request('POST','publish',$confirmation($next)),200,'new selection is independent');

$sealedBad = $autoReview();
$payload = json_decode($receipt($sealedBad)->payload,true);
file_put_contents($disk->path($payload['stage_paths'][0]),'same path, wrong bytes');
$expire($sealedBad);
$missing = $autoReview();
$missingPath = json_decode($receipt($missing)->payload,true)['stage_paths'][0];
$disk->delete($missingPath);
$expire($missing);
$stillHeld = $autoReview();
$check((int)$receipt($sealedBad)->retained_bytes>0 && $disk->exists($payload['stage_paths'][0])
    && (int)$receipt($missing)->retained_bytes>0
    && isset(json_decode($receipt($missing)->payload,true)['staging_automatic_blocked'])
    && isset(json_decode($receipt($sealedBad)->payload,true)['staging_automatic_blocked']),
    'missing and mismatched staging stay held and no longer starve other candidates');
$assertStatus($request('POST','publish',$confirmation($stillHeld)),200,'unsafe cleanup does not change successful publication feedback');

$oldBudget = config('lesson_content_bulk.reserve_bytes');
$noDisk = $autoReview();
config(['lesson_content_bulk.reserve_bytes'=>PHP_INT_MAX-1000000000]);
try { $assertStatus($request('POST','publish',$confirmation($noDisk)),422,'genuinely insufficient disk remains a hard stop'); }
finally { config(['lesson_content_bulk.reserve_bytes'=>$oldBudget]); }
$check((int)$receipt($noDisk)->retained_bytes>0,'insufficient disk cannot waive a held reservation');
$expire($noDisk);

// Verification must remain safe even if a Web worker stops after making the first unlink.
$app->instance(LessonContentAutomaticStaging::class,$manualOnly);
$interrupted = $autoReview(267);
$app->instance(LessonContentAutomaticStaging::class,$automaticEnabled);
$app->instance(LessonContentStagingReclamation::class,new class(app(App\Services\LessonContentStorage::class)) extends LessonContentStagingReclamation {
    protected function removeStage(string $file): void
    {
        parent::removeStage($file);
        throw new RuntimeException('Fixture interruption after staging removal.');
    }
});
try {
    $assertStatus($fixtures[267]['request']('POST','publish',$confirmation($interrupted)),200,'cleanup failure does not invalidate a committed publication');
} finally {
    $app->forgetInstance(LessonContentStagingReclamation::class);
}
$interruptedBefore = $receipt($interrupted);
$second = $autoReview(267);
$check((int)$interruptedBefore->retained_bytes>0 && $receipt($interrupted)->payload===$interruptedBefore->payload,
    'a subsequent Web request does not resume interrupted cleanup');
$proof = $reclaimer->inspect(...$journalArgs($interrupted));
$check($proof['remaining_files']===1 && $reclaimer->execute(...array_merge($journalArgs($interrupted),[$proof['approval'],true]))['reclaimed'],
    'the operator can still resume after verifying interrupted staging');

$first = $autoReview();
$workers = [];
foreach ([266=>$first,267=>$second] as $teacher=>$review) {
    $key = (string)Str::uuid();
    file_put_contents($storage.'/uploads/'.$key.'.json',json_encode(['mode'=>'normal','confirmation'=>$confirmation($review),
        'create_missing'=>true,'automatic'=>true,'source'=>$fixtures[$teacher]['source'],'actor'=>$fixtures[$teacher]['actor']->id]));
    $process = proc_open([PHP_BINARY,__DIR__.'/lesson-content-mariadb.php','--worker',$database,$storage,$key,'bulk-http'],
        [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,$project);
    if (!is_resource($process)) throw new RuntimeException('Could not launch concurrent automatic fixture.');
    fclose($pipes[0]); $workers[$teacher] = [$process,$pipes];
}
foreach ($workers as $teacher=>$workerResult) {
    [$exit,$body,$error] = $finishReclaimer($workerResult);
    $check($exit===0 && $error==='' && $body['status']===200,'concurrent Teachers publish independently');
    $review = $teacher===266 ? $first : $second;
    if ((int)$receipt($review)->retained_bytes>0) $autoReview($teacher);
    $verifyReleased($review);
}

$legacy = $autoReview(267);
$legacyRow = $receipt($legacy);
$legacyPayload = json_decode($legacyRow->payload,true);
unset($legacyPayload['stage_journal']);
$db::table(LessonContentBulkPublishing::TABLE)->where('id',$legacyRow->id)->update(['payload'=>json_encode($legacyPayload)]);
$expire($legacy);
$autoReview(267);
$check((int)$receipt($legacy)->retained_bytes===(int)$legacyRow->retained_bytes
    && $disk->exists($legacyPayload['stage_paths'][0]),'pre-existing reviews are not adopted by the automatic lifecycle');
$journal = $journalArgs($legacy);
$approval = $reclaimer->inspect(...$journal)['approval'];
$check($reclaimer->execute(...array_merge($journal,[$approval,true]))['reclaimed'],'legacy reviews still support expressly approved manual reclamation');

$options = $json($request('GET','options'));
$retained = DB::table(LessonContentBulkPublishing::TABLE)->sum('retained_bytes');
for ($i=0; $i<10; $i++) {
    $size=(22+$i%3)*1048576;
    $large = $request('POST','review',['upload_token'=>(string)Str::uuid(),'mode'=>'all',
        'snapshot'=>$options['snapshot'],'name_addition'=>'Large fixture '.$i,'attachment_count'=>1],
        ['attachments'=>[$upload('large.txt',str_repeat(chr(65+$i),$size))]]);
    $assertStatus($large,200,'large review');
    $large=$json($large);
    $check(count($large['targets'])===2 && 3*$size>64*1048576,'above legacy proof limit');
    $before=$snapshot();
    $assertStatus($request('POST','publish',$confirmation($large)),200,'large publication without maintenance');
    $verifyReleased($large);
    $row=$receipt($large);
    $paths=json_decode($row->result,true)['paths'];
    $check(count($paths)===2 && $snapshot()[3]===$before[3]+1,'only one additional copy for second section');
    $check(DB::table(LessonContentBulkPublishing::TABLE)->sum('retained_bytes')===$retained,'no retained storage growth');
    foreach ($paths as $path=>$owner) $check(hash_file('sha256',$disk->path($path))===hash('sha256',str_repeat(chr(65+$i),$size)),'destination integrity');
}
$check(Illuminate\Support\Facades\Artisan::call('lesson-content:drain-staging',[
    '--database'=>'other','--attest-pair'=>true,'--execute'=>true])===1,'CLI database mismatch refuses cleanup');
$token = (string)Str::uuid();
$fields = ['upload_token'=>$token,'mode'=>'all','snapshot'=>$options['snapshot'],'name_addition'=>'Retry fixture','attachment_count'=>2];
$remove = ['slot'=>(string)Str::uuid(),'name'=>'remove.txt','attachment_count'=>1]+$fields;
$part = $request('POST','transfer',$remove,['attachments'=>[$upload('remove.txt')]]);
$assertStatus($part,200,'lost response fixture');
$discarded = ['slot'=>$remove['slot'],'name'=>$remove['name'],'key'=>$json($part)['key']];
$assertStatus($fixtures[267]['request']('POST','release',$remove),200,'foreign release cannot discover a ticket');
$check(count($disk->allFiles('transfers'))===1,'foreign release preserves the file');
$assertStatus($request('POST','release',$remove),200,'remove lost acknowledgement by exact slot');
$assertStatus($request('POST','release',$remove),200,'release is idempotent');
$assertStatus($request('POST','review',['tickets'=>[$discarded],'attachment_count'=>1]+$fields),422,'removed transfer unusable');
$check(!$disk->allFiles('transfers'),'removed slot released');
$preview = $json($request('POST','review',$fields+['preview'=>'1']));
$check($preview['state']==='preview' && !DB::table(LessonContentBulkPublishing::TABLE)->where('operation_id',$token)->exists(),'preview creates no reservation');
$parts = [];
foreach (['first.txt','second.txt'] as $name) {
    $slot = (string)Str::uuid();
    $data = ['slot'=>$slot,'attachment_count'=>1]+$fields;
    $send = fn ($filename) => $request('POST','transfer',$data,['attachments'=>[$upload($filename)]]);
    if ($parts) $assertStatus($send('invalid.exe'),422,'invalid part is isolated');
    $response = $send($name);
    $assertStatus($response,200,'individual private transfer');
    $parts[] = ['name'=>$name,'slot'=>$slot,'key'=>$json($response)['key']];
    $check($json($send($name))===$json($response),'lost transfer acknowledgement is idempotent');
}
$assertStatus($fixtures[267]['request']('POST','review',$fields+['tickets'=>$parts]),403,'transfer cannot cross Teacher identity');
$assertStatus($request('POST','review',$fields+['tickets'=>[$parts[0]]]),422,'partial manifest denied');
$assertStatus($request('POST','transfer',$data+['offset'=>1],['attachments'=>[$upload('second.txt')]]),422,'unsupported offset denied');
$badTickets=$parts;
$badTickets[0]['name']='other.txt';
$assertStatus($request('POST','review',$fields+['tickets'=>$badTickets]),403,'name substitution denied');
$assertStatus($request('POST','review',$fields+['tickets'=>[$parts[0],$parts[0]]]),422,'duplicate ticket denied');
$sealed = $request('POST','review',$fields+['tickets'=>$parts]);
$assertStatus($sealed,200,'assembled review');
$check($json($sealed)['targets']===$preview['targets'],'preview matches sealed targets');
$assertStatus($request('POST','publish',$confirmation($json($sealed))),200,'publish after file retry');
$verifyReleased($json($sealed));
$check(!$disk->allFiles('transfers'),'transport bytes released after sealing');
$promoted = json_decode($receipt($json($sealed))->payload,true);
foreach (['stage_journal','publish_journal'] as $journalKey) {
    $name = $promoted[$journalKey];
    touch($disk->path('journals/'.$name),time()-7200);
    $audit = app(App\Services\LessonContentRecovery::class)->run(false,$name);
    $check(!$audit['uncertain_journals'] && !$audit['invalid_journals'] && !$audit['skipped_journals'],
        'recovery accounts for promoted and independently copied paths');
}
foreach (['before-commit'=>91,'after-commit'=>92] as $mode=>$expectedExit) {
    $trial=$autoReview();
    $before=$snapshot();
    $key=(string)Str::uuid();
    file_put_contents($storage.'/uploads/'.$key.'.json',json_encode(['mode'=>$mode,'confirmation'=>$confirmation($trial),
        'create_missing'=>true,'automatic'=>true,'source'=>$fixtures[266]['source'],'actor'=>$fixtures[266]['actor']->id]));
    $process=proc_open([PHP_BINARY,__DIR__.'/lesson-content-mariadb.php','--worker',$database,$storage,$key,'bulk-http'],
        [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,$project);
    fclose($pipes[0]);
    [$exit,,$err]=$finishReclaimer([$process,$pipes]);
    $check($exit===$expectedExit && $err==='','interrupted promotion '.$mode);
    $after=$snapshot();
    if ($mode==='before-commit') {
        $check(array_slice($before,0,3)===array_slice($after,0,3) && (int)$receipt($trial)->retained_bytes>0,
            'interruption before commit preserves reservation and rolls back ownership');
        $assertStatus($request('POST','publish',$confirmation($trial)),409,'cannot replay uncertain publication');
    } else {
        $verifyReleased($trial);
        $assertStatus($request('POST','publish',$confirmation($trial)),200,'committed replay after process exit');
        $check($snapshot()===$after,'no duplicate publication after interruption');
    }
}
