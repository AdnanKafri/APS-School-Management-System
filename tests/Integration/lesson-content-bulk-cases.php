<?php

if (!isset($database) || !preg_match('/^aladham_lesson_test_[a-f0-9]{16}$/D', $database)
    || DB::selectOne('SELECT DATABASE() AS db')->db !== $database) throw new RuntimeException('Fixture guard failed.');

use App\LessonContentAttachment;
use App\Services\LessonContentBulkPublishing;
use App\Services\LessonContentStorage;
use Illuminate\Support\Str;

$base='/SMARMANger/dashboard/teacher/lesson-content/bulk/90100';
$api=fn ($method,$route,$body=[],$files=[],$user=null) => $http($user ?? $accounts[1],$method,$base.'/'.$route,$body,$files);
$json=fn ($response) => json_decode($response->getContent(), true);
$assertStatus($api('GET','options'),404,'bulk disabled by default');
config(['lesson_content_bulk.enabled'=>true]);
$assertStatus($api('GET','options'),404,'missing bulk schema disables only bulk');
$db::statement('ALTER TABLE lectures MODIFY id INT NOT NULL AUTO_INCREMENT, MODIFY year_id INT, MODIFY term_id INT, MODIFY teacher_id INT, MODIFY lesson_id INT, MODIFY room_id INT, MODIFY lecture_time VARCHAR(40), ADD `key` INT NOT NULL DEFAULT 0');
require_once $project.'/database/migrations/2026_12_05_000001_create_lesson_creation_batches.php';
(new CreateLessonCreationBatches)->up();
$ddl='database/migrations/2026_12_06_000001_create_lesson_content_operations.php';
$check(Illuminate\Support\Facades\Artisan::call('migrate',['--path'=>$ddl,'--force'=>true])===0,'named bulk migration applied only to fixtures');
$check($db::table('migrations')->where('migration','2026_12_06_000001_create_lesson_content_operations')->count()===1,'bulk migration registered once');
foreach(range(9001,9004) as $room){
    $db::table('rooms')->insert(['id'=>$room,'class_id'=>2,'year_id'=>6,'name'=>'الشعبة '.$room]);
    $db::table('lecture_times')->insert(['id'=>$room,'room_id'=>$room,'class_id'=>2,'type'=>1,'start_time'=>'08:00:00','end_time'=>'08:40:00']);
    $db::table('lesson_room_teacher_lecture_time')->insert(['teacher_id'=>166,'room_id'=>$room,'lesson_id'=>409,'lecture_time_id'=>$room,'day_id'=>1,'year_id'=>6,'term_id'=>20]);
}
$makeLesson=function($id,$room,$name,$options=[])use($db){
    $db::table('lectures')->insert(array_replace(['id'=>$id,'teacher_id'=>166,'room_id'=>$room,'class_id'=>2,
        'lesson_id'=>409,'year_id'=>6,'term_id'=>20,'name'=>$name,'lecture_time'=>'2026-01-03','active'=>0,'key'=>0],$options));
};
$makeLesson(90100,132,'موضوع تجريبي');
$makeLesson(90101,9001,'درس الدفعة بعنوان مختلف');
$makeLesson(90102,9002,' موضوع   تجريبي ',['lecture_time'=>'2027-01-01']);
$makeLesson(90103,9003,'موضوع تجريبي');
$makeLesson(90104,9003,'موضوع تجريبي');
$makeLesson(90105,9004,'مخفي',['key'=>1]);
$makeLesson(90106,9004,'موقوف',['active'=>1]);
$makeLesson(90107,9004,'قديم',['term_id'=>21]);
foreach(range(90110,90130) as $i) $makeLesson($i,9003,'عنوان طويل قابل للبحث '.$i.' '.str_repeat('موضوع ',12));
$batch=$db::table('lesson_creation_batches')->insertGetId(['teacher_id'=>166,'operation_id'=>(string)Str::uuid(),
    'payload_hash'=>str_repeat('a',64),'year_id'=>6,'term_id'=>20,'class_id'=>2,'lesson_id'=>409,'source_room_id'=>132,'created_at'=>now()]);
$db::table('lesson_creation_members')->insert([['batch_id'=>$batch,'room_id'=>132,'lecture_id'=>90100],['batch_id'=>$batch,'room_id'=>9001,'lecture_id'=>90101]]);
$db::table('students')->insert(['id'=>91,'lifecycle_status'=>'active','first_name'=>'Fixture','last_name'=>'Peer']);
$db::table('room_student')->insert(['student_id'=>91,'room_id'=>9001,'year_id'=>6]);
$db::table('student_academic_placements')->insert(['student_id'=>91,'year_id'=>6,'room_id'=>9001,'class_id'=>2,'status'=>'active','effective_from'=>'2026-01-01']);
$peerStudent=App\User::create(['name'=>'Fixture student','email'=>'bulk-fixture@example.test','password'=>bcrypt('fixture-only'),'type'=>'0','student_id'=>91]);
$db::table('students')->insert(['id'=>92,'lifecycle_status'=>'active','first_name'=>'Fixture','last_name'=>'Future']);
$db::table('room_student')->insert(['student_id'=>92,'room_id'=>9002,'year_id'=>6]);
$db::table('student_academic_placements')->insert(['student_id'=>92,'year_id'=>6,'room_id'=>9002,'class_id'=>2,'status'=>'active','effective_from'=>'2026-01-01']);
$futureStudent=App\User::create(['name'=>'Future fixture student','email'=>'bulk-future@example.test','password'=>bcrypt('fixture-only'),'type'=>'0','student_id'=>92]);
$catalog=$api('GET','options');$assertStatus($catalog,200,'bulk options use active timetable');
$catalog=$json($catalog);$rooms=array_column($catalog['rooms'],null,'id');
$check(array_keys($rooms)===[132,9001,9002,9003,9004] && $rooms[132]['proposal']===90100,'authorized sections only and source defaults to actual lesson');
$check($rooms[9001]['proposal']===90101 && $rooms[9001]['reason']==='batch' && $rooms[9002]['proposal']===90102,'verified peer outranks title; normalized unique fallback');
$check($rooms[9003]['proposal']===null && $rooms[9003]['reason']==='ambiguous' && $rooms[9004]['lessons']===[],'ambiguous, hidden, inactive and old-term cases');
$check($api('GET','options',[],[],$accounts[4])->getStatusCode()===403,'unassigned teacher denied');
$check($api('GET','options',[],[],$accounts[2])->getStatusCode()!==200,'student cannot see Teacher catalog');
$assertStatus($create([$upload('ordinary.txt')]),200,'ordinary single-section upload unchanged while bulk is enabled');
$app->instance('env','local');
try { $assertStatus($api('POST','review'),419,'bulk review requires Web CSRF token'); }
finally { $app->instance('env','testing'); }

$input=function($changes=[])use($api,$json){
    return array_replace(['upload_token'=>(string)Str::uuid(),'mode'=>'selected','rooms'=>[132,9001],
        'snapshot'=>$json($api('GET','options'))['snapshot'],'name_addition'=>'Bulk fixture','attachment_count'=>0,
        'addition_link'=>'https://example.test/lesson','note'=>'ملاحظات تجريبية'],$changes);
};
$stage=function($payload,$files=[])use($api,$json,$assertStatus){
    $payload['attachment_count']=count($files);
    $response=$api('POST','review',$payload,$files?['attachments'=>$files]:[]);
    $assertStatus($response,200,'server seals reviewed operation');
    return [$json($response),$payload];
};
$confirmation=fn ($review) => ['operation'=>$review['operation'],'confirmation'=>$review['confirmation'],'confirmed'=>true];
$publish=fn ($review) => $api('POST','publish',$confirmation($review));
$status=fn ($review) => $api('GET','status/'.$review['operation']);
$receipt=fn ($review) => $db::table(LessonContentBulkPublishing::TABLE)->where('operation_id',$review['operation'])->first();
require __DIR__.'/lesson-content-reclamation-cases.php';
$assertStatus($api('POST','review',$input(['rooms'=>[132,133]])),403,'unassigned room rejected');
$assertStatus($api('POST','review',$input(['targets'=>[9001=>90102]])),403,'cross-room lesson rejected');
$assertStatus($api('POST','review',$input(['rooms'=>[132,9003]])),422,'ambiguous requires explicit lesson');
$assertStatus($api('POST','review',$input(['mode'=>'all','rooms'=>[],'targets'=>[9003=>90103]])),422,'all does not silently omit empty section');
$assertStatus($api('POST','review',$input(['addition_link'=>null])),422,'notes only remain invalid');
$before=$snapshot();
$lectureCount=$db::table('lectures')->count();
[$review,$data]=$stage($input(['rooms'=>[132,9001,9002,9003],'targets'=>[9003=>90110]]),[$upload('first.txt'),$upload('second.txt')]);
$check($review['attachments']===2 && count($review['targets'])===4 && $review['targets'][3]['reason']==='manual','review binds ordered mixed payload and manual selection');
$afterStage=$snapshot();$check(array_slice($before,0,3)===array_slice($afterStage,0,3) && $afterStage[3]===$before[3]+2,'review stages one incoming copy and publishes nothing');
$assertStatus($api('POST','review',array_replace($data,['note'=>'changed']),['attachments'=>[$upload('first.txt'),$upload('second.txt')]]),409,'operation cannot be reused with changed fields');
$wrong=$confirmation($review);$wrong['confirmation']=str_repeat('f',64);
$assertStatus($api('POST','publish',$wrong),409,'tampered review denied');
$wrong=$confirmation($review);unset($wrong['confirmed']);
$assertStatus($api('POST','publish',$wrong),422,'explicit confirmation required');
$published=$publish($review);$assertStatus($published,200,'publishes all existing destinations atomically');
$check($db::table('lectures')->count()===$lectureCount,'bulk publication creates no lessons');
$saved=$json($published);
$result=json_decode($receipt($review)->result,true);
$check($saved['state']==='published' && count($result['paths'])===8 && count(array_unique(array_column($saved['targets'],'content')))===4,'one receipt, four independent groups, eight physical copies');
$committed=$snapshot();
$check($committed[0]===$before[0]+4 && $committed[1]===$before[1]+8 && $committed[2]===$before[2]+2,'notifications only in published destinations with students');
$check($json($publish($review))===$saved && $json($status($review))===$saved && $snapshot()===$committed,'retries and status never duplicate content, bytes or notices');
config(['lesson_content_bulk.max_teacher_operations'=>1]);
$check((int)$receipt($review)->retained_bytes>0,'legacy publication retains its byte charge');
$slot=$api('POST','review',$input());
$assertStatus($slot,200,'published legacy operation does not occupy an active slot');
$assertStatus($api('POST','review',$input()),422,'an active review enforces the per-teacher budget');
config(['lesson_content_bulk.max_teacher_operations'=>12]);
[$first,$second]=$saved['targets'];
$firstFiles=LessonContentAttachment::where('content_id',$first['content'])->orderBy('position')->get();
$peerFiles=LessonContentAttachment::where('content_id',$second['content'])->orderBy('position')->get();
$check($firstFiles->pluck('original_name')->all()===['first.txt','second.txt'] && $firstFiles[0]->path!==$peerFiles[0]->path
    && hash_file('sha256',$disk->path($peerFiles[0]->path))===$firstFiles[0]->sha256,'private ordering and physical independence');
$downloadFor=fn ($row) => '/SMARMANger/lesson-content/attachments/'.$row->id.'/download';
$assertStatus($http($accounts[2],'GET',$downloadFor($firstFiles[0])),200,'current source student can download own copy');
$assertStatus($http($accounts[2],'GET',$downloadFor($peerFiles[0])),403,'source student cannot download a peer section copy');
$assertStatus($http($peerStudent,'GET',$downloadFor($peerFiles[0])),200,'peer student can download the published peer copy');
$futureFile=LessonContentAttachment::where('content_id',$saved['targets'][2]['content'])->first();
$assertStatus($http($futureStudent,'GET',$downloadFor($futureFile)),403,'eligible destination student cannot download before that lesson date');
$check(App\Lesson_teacher_room_term_exam::find($second['content'])->note===$data['note']
    && App\Lesson_teacher_room_term_exam::find($second['content'])->addition_link===$data['addition_link'],'notes and link are copied without changing the target date');
$controllerBase='/SMARMANger/dashboard/teacher/lesson-content/';
$assertStatus($http($accounts[1],'POST',$controllerBase.$first['content'].'/update',['revision'=>1,'name_addition'=>'Independent edit','addition_link'=>'https://example.test/lesson']),200,'editing one destination works');
$assertStatus($http($accounts[1],'POST',$controllerBase.$first['content'].'/delete',['revision'=>2]),200,'deleting one destination is isolated');
$assertStatus($http($peerStudent,'GET',$downloadFor($peerFiles[0])),200,'peer download survives edit/delete');

[$link]=$stage($input(['rooms'=>[132,9002]]));
$assertStatus($publish($link),200,'link-only multi-section publish');
[$date]=$stage($input());
$db::table('lectures')->where('id',90101)->update(['lecture_time'=>'2026-01-05']);
$assertStatus($publish($date),409,'changed target appearance date invalidates confirmation');
$db::table('lectures')->where('id',90101)->update(['lecture_time'=>'2026-01-03']);
[$expired]=$stage($input());
$db::table(LessonContentBulkPublishing::TABLE)->where('operation_id',$expired['operation'])->update(['expires_unix'=>time()-1]);
$assertStatus($publish($expired),409,'expired approval cannot publish');
$check($json($status($expired))['state']==='expired','expired operation has a readable receipt');
[$assignment]=$stage($input());
$period=$db::table('lesson_room_teacher_lecture_time')->where('room_id',9001)->first();
$db::table('lesson_room_teacher_lecture_time')->where('id',$period->id)->delete();
$assertStatus($publish($assignment),409,'removed destination assignment invalidates confirmation');
$db::table('lesson_room_teacher_lecture_time')->insert((array)$period);
$many=array_map(fn ($n) => $upload('attachment-'.$n.'.txt'),range(1,20));
$tooMany=$input(['attachment_count'=>21]);
$assertStatus($api('POST','review',$tooMany,['attachments'=>array_merge($many,[$upload()])]),422,'21 attachments rejected by unchanged validation');
[$boundary]=$stage($input(['addition_link'=>null,'rooms'=>[132,9001]]),$many);
$assertStatus($publish($boundary),200,'20 file-only attachments accepted, copied to two sections');
$check(count(json_decode($receipt($boundary)->result,true)['paths'])===40,'one 20-file upload generated 40 owned paths');

config(['lesson_content_bulk.reserve_bytes'=>PHP_INT_MAX-1000000]);
$assertStatus($api('POST','review',$input(['attachment_count'=>1]),['attachments'=>[$upload()]]),422,'insufficient storage rejected before staging');
config(['lesson_content_bulk.reserve_bytes'=>524288]);

[$changed]=$stage($input(),[$upload()]);
$phase=json_decode($receipt($changed)->payload,true);
file_put_contents($disk->path($phase['stage_paths'][0]),str_repeat('x',$phase['metadata'][0]['size_bytes']));
$beforeChanged=$snapshot();
$assertStatus($publish($changed),503,'modified staged bytes fail checksum without publication');
$check(array_slice($snapshot(),0,3)===array_slice($beforeChanged,0,3) && $receipt($changed)->state==='publishing','failed copy leaves no committed content or notices');
$assertStatus($status($changed),202,'uncertain copy is recoverable by status');
$assertStatus($publish($changed),409,'uncertain receipt does not copy twice');
$check($api('GET','status/'.$changed['operation'],[],[],$accounts[4])->getStatusCode()===404,'other teacher cannot see the receipt');

$db::table('lectures')->where('id',90105)->update(['key'=>0,'name'=>'درس بديل']);
[$all]=$stage($input(['mode'=>'all','rooms'=>[],'targets'=>[9003=>90103,9004=>90105]]));
$assertStatus($publish($all),200,'all explicit valid destinations succeed');
$check(count(json_decode($receipt($all)->result,true)['targets'])===5,'no valid all-mode section omitted');
$db::table('lectures')->where('id',90105)->update(['key'=>1]);

$startWorker=function($review,$mode,$createMissing=false)use($project,$database,$storage,$confirmation){
    $tag=(string)Str::uuid();
    file_put_contents($storage.'/uploads/'.$tag.'.json',json_encode(['mode'=>$mode,'confirmation'=>$confirmation($review),'create_missing'=>$createMissing]));
    $pipes=[];
    $process=proc_open([PHP_BINARY,__DIR__.'/lesson-content-mariadb.php','--worker',$database,$storage,$tag,'bulk-http'],
        [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,$project);
    if (!is_resource($process)) throw new RuntimeException('Could not start bulk worker.');
    fclose($pipes[0]);
    return [$process,$pipes];
};
$collectWorker=function(array $worker) {
    [$process,$pipes]=$worker;
    $out=stream_get_contents($pipes[1]);$errors=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);
    return [proc_close($process),json_decode($out,true),$errors];
};
[$race]=$stage($input());
$beforeWorkers=$snapshot();
$workers=[$startWorker($race,'normal'),$startWorker($race,'normal')];
$responses=array_map($collectWorker,$workers);
$check($responses[0][0]===0 && $responses[1][0]===0
    && in_array(200,array_column(array_column($responses,1),'status'),true)
    && !array_diff(array_column(array_column($responses,1),'status'),[200,409]),'concurrent workers commit or report pending without duplicate writes');
$a=$snapshot();$check($a[0]===$beforeWorkers[0]+2 && $a[2]===$beforeWorkers[2]+2 && $receipt($race)->state==='published',
    'concurrent requests commit one receipt and one notice per destination member');

foreach(['before-commit'=>91,'after-commit'=>92] as $failure=>$exitCode){
    [$crash]=$stage($input(),[$upload()]);
    $beforeCrash=$snapshot();
    $workerResult=$collectWorker($startWorker($crash,$failure));
    $check($workerResult[0]===$exitCode && $workerResult[1]===null && $workerResult[2]==='', 'real fixture worker exited without an HTTP response: '.$failure);
    $beforeCommit=$failure==='before-commit';
    $assertStatus($status($crash),$beforeCommit ? 202 : 200,'primary receipt after process termination: '.$failure);
    $current=$snapshot();
    $check($current[0]===$beforeCrash[0]+($beforeCommit?0:2) && $current[1]===$beforeCrash[1]+($beforeCommit?0:2)
        && $current[2]===$beforeCrash[2]+($beforeCommit?0:2),'database outcome includes every destination or none: '.$failure);
    $assertStatus($publish($crash),$beforeCommit?409:200,'lost-response retry never repeats a copy: '.$failure);
    $check($snapshot()===$current,'retry leaves all database and file counts as they were');
    $found=0;
    foreach($disk->files('journals') as $journalPath){
        $h=fopen($disk->path($journalPath),'rb');
        if(!$h)continue;
        $journalName=basename($journalPath,'.json');
        try{$journal=App\Services\LessonContentJournal::read($h,$journalName);}finally{fclose($h);}
        if (($journal['receipt'] ?? null)!==(int)$receipt($crash)->id || $journal['scope']!=='publish') continue;
        $found++;
        touch($disk->path($journalPath),time()-7200);
        $inspection=app(App\Services\LessonContentRecovery::class)->run(false,basename($journalPath));
        $check($inspection['uncertain_journals']===($beforeCommit?1:0) && $disk->exists($journalPath),
            'v3 recovery reads multi-parent receipt without deleting files or evidence');
        $check(count($journal['paths'])===2,'both copy intents survive process termination');
    }
    $check($found===1,'exactly one version 3 publish journal for the attempt');
}

// Render the actual authenticated Teacher route with its full production layout for browser fixtures.
Illuminate\Support\Facades\Schema::create('other',function($t){$t->increments('id');});
app('events')->forget('composing: teachers2.layouts.app');
$page='/SMARMANger/dashboard/teacher/teacher_rooms2/2/166/132/90100';
$render=$http($accounts[1],'GET',$page,[],[],['HTTP_ACCEPT'=>'text/html']);
$assertStatus($render,200,'full Teacher Add File page renders');
$html=$render->getContent();
$check(strpos($html,'id="lc-bulk-files"')!==false && strpos($html,'demo_1/showcontent_style.css')!==false
    && strpos($html,'lesson-content-bulk.js')!==false,'active panel uses full production cascade');
file_put_contents($storage.'/bulk-enabled.html',$html);
file_put_contents($storage.'/bulk-catalog.json',json_encode($json($api('GET','options')),JSON_UNESCAPED_UNICODE));
config(['lesson_content_bulk.enabled'=>false]);
$render=$http($accounts[1],'GET',$page,[],[],['HTTP_ACCEPT'=>'text/html']);
$assertStatus($render,200,'existing Add File page works with flag off');
$check(strpos($render->getContent(),'id="lc-bulk-files"')===false && strpos($render->getContent(),'lesson-content-bulk.js')===false
    && strpos($render->getContent(),'name="attachments[]"')!==false,'flag-off markup keeps unmanaged bulk controls out and normal file picker in');
file_put_contents($storage.'/bulk-disabled.html',$render->getContent());
