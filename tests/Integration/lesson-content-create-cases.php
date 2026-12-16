<?php

use App\LessonContentAttachment;
use Illuminate\Support\Facades\Schema;

if (!isset($database) || !preg_match('/^aladham_lesson_test_[a-f0-9]{16}$/D', $database)
    || DB::selectOne('SELECT DATABASE() AS db')->db !== $database) throw new RuntimeException('Fixture guard failed.');

Schema::table('lectures', function ($t) {
    $t->date('start_date')->nullable();
    $t->date('end_date')->nullable();
    $t->time('start_time')->nullable();
    $t->time('end_time')->nullable();
});
foreach (range(9005, 9014) as $room) {
    $db::table('rooms')->insert(['id'=>$room,'class_id'=>2,'year_id'=>6,'name'=>'الشعبة '.$room]);
    $db::table('lecture_times')->insert(['id'=>$room,'room_id'=>$room,'class_id'=>2,'type'=>1,'start_time'=>'08:00:00','end_time'=>'08:40:00']);
    $db::table('lesson_room_teacher_lecture_time')->insert(['teacher_id'=>166,'room_id'=>$room,'lesson_id'=>409,
        'lecture_time_id'=>$room,'day_id'=>1,'year_id'=>6,'term_id'=>20]);
}
$source = fn () => $db::table('lectures')->find(90100);
$makeLesson(90200, 9005, 'درس بديل', ['lecture_time'=>'2026-01-09']);
$makeLesson(90201, 9004, $source()->name, ['key'=>1]);
$sourceSettings = ['start_date'=>'2026-01-03','end_date'=>'2026-01-31','start_time'=>'08:15:00','end_time'=>'08:45:00'];
$db::table('lectures')->where('id',90100)->update($sourceSettings);
$original = $source();
$existing = $db::table('lectures')->find(90200);
$seedStudent = function ($id, $room) use ($db) {
    $db::table('students')->insert(['id'=>$id,'lifecycle_status'=>'active','first_name'=>'Fixture','last_name'=>'Create '.$id]);
    $db::table('room_student')->insert(['student_id'=>$id,'room_id'=>$room,'year_id'=>6]);
    $db::table('student_academic_placements')->insert(['student_id'=>$id,'year_id'=>6,'room_id'=>$room,
        'class_id'=>2,'status'=>'active','effective_from'=>'2026-01-01']);
    return App\User::create(['name'=>'Fixture student','email'=>'create-'.$id.'@example.test','password'=>bcrypt('fixture-only'),'type'=>'0','student_id'=>$id]);
};
$newStudent = $seedStudent(93, 9006);
$laterStudent = $seedStudent(94, 9008);

config(['lesson_content_bulk.enabled'=>true,'lesson_content_bulk.max_teacher_operations'=>32,
    'lesson_content_bulk.create_missing_enabled'=>false]);
$lectureCount = fn () => $db::table('lectures')->count();
$before = $lectureCount();
$check(!isset($json($api('GET','options'))['new_lesson']), 'disabled Phase 2C preserves Phase 2B catalog');
$assertStatus($api('POST','review',$input(['rooms'=>[9006],'create_rooms'=>[9006]])),422,'Phase 2C cannot be requested with flag off');
config(['lesson_content_bulk.create_missing_enabled'=>true,'lesson_content_bulk.enabled'=>false]);
$assertStatus($api('GET','options'),404,'Phase 2C alone cannot enable Phase 2B');
config(['lesson_content_bulk.enabled'=>true]);
$catalog = $json($api('GET','options'));
$rooms = array_column($catalog['rooms'], null, 'id');
$check($rooms[9005]['can_create'] && $rooms[9005]['lessons'][0]['id']===90200 && $rooms[9006]['can_create']
    && !$rooms[9004]['can_create'] && !$rooms[9003]['can_create'] && !$rooms[9001]['can_create']
    && $catalog['new_lesson']===['title'=>$original->name,'date'=>$original->lecture_time],
    'empty/missing sections can create; alternative available; hidden and duplicate matches not exposed or duplicated');
$assertStatus($api('POST','review',$input(['rooms'=>[9006]])),422,'missing lesson is not created by default');
$assertStatus($api('POST','review',$input(['mode'=>'all','rooms'=>[]])),422,'all mode still requires an explicit decision');
foreach ([132,9001,9003,9004] as $room) {
    $assertStatus($api('POST','review',$input(['rooms'=>[$room],'create_rooms'=>[$room]])),422,'refuses creation in non-missing section '.$room);
}
$assertStatus($api('POST','review',$input(['rooms'=>[9005],'create_rooms'=>[9005],'targets'=>[9005=>90200]])),422,'manual and create choices are mutually exclusive');
$assertStatus($api('POST','review',$input(['rooms'=>[9005],'create_rooms'=>[9006]])),403,'excluded section may not be created');
$assertStatus($api('POST','review',$input(['rooms'=>[133],'create_rooms'=>[133]])),403,'tampered unauthorized room rejected');
$assertStatus($api('POST','review',$input(['rooms'=>[9006],'create_rooms'=>[9006,9006]])),422,'duplicate creation choices rejected');
$check($lectureCount()===$before,'invalid reviews created no lessons');

// Capture real authenticated Teacher markup and catalog for a separate browser layout check.
$render = $http($accounts[1], 'GET', $page, [], [], ['HTTP_ACCEPT'=>'text/html']);
$assertStatus($render,200,'Phase 2C full Teacher Add File page renders');
file_put_contents($storage.'/create-enabled.html',$render->getContent());
file_put_contents($storage.'/create-catalog.json',json_encode($catalog,JSON_UNESCAPED_UNICODE));

[$single,$singleInput] = $stage($input(['rooms'=>[9006],'create_rooms'=>[9006],'name'=>'Forged lesson title','lecture_time'=>'2028-01-01']), [$upload('new-lesson.txt')]);
$assertStatus($api('POST','publish',array_replace($confirmation($single),['confirmed'=>false])),422,'explicit confirmation required before creating lessons');
$check($lectureCount()===$before && $single['targets'][0]['reason']==='create' && $single['targets'][0]['lesson']===null
    && $single['targets'][0]['title']===$original->name && $single['targets'][0]['date']===$original->lecture_time,
    'review reserves no lesson; client title and date are ignored');
config(['lesson_content_bulk.create_missing_enabled'=>false]);
$assertStatus($publish($single),409,'flag-off after review cannot create a lesson');
config(['lesson_content_bulk.create_missing_enabled'=>true]);
$beforePublish = $snapshot();
$queue = Illuminate\Support\Facades\Queue::getFacadeRoot();
Illuminate\Support\Facades\Queue::fake();
config(['lesson_content_bulk.push_enabled'=>false]);
try {
    $response = $publish($single);
    $check(Illuminate\Support\Facades\Queue::pushed(App\Jobs\SendLessonContentNotification::class)->isEmpty(),
        'bulk push disabled keeps the real delivery job out of the queue');
} finally {
    config(['lesson_content_bulk.push_enabled'=>true]);
    Illuminate\Support\Facades\Queue::swap($queue);
}
$assertStatus($response,200,'can create one missing lesson with its files');
$saved = $json($response);
$target = $saved['targets'][0];
$new = $db::table('lectures')->find($target['lesson']);
$check($target['created_lesson']===true && $lectureCount()===$before+1 && $new->id!==90100
    && [$new->name,$new->lecture_time,$new->active,$new->key]===[$original->name,$original->lecture_time,$original->active,$original->key]
    && array_intersect_key((array) $new,$sourceSettings)===$sourceSettings,
    'independent new lesson copies exact title, appearance date and allowed settings');
$check(array_map('intval', [$new->room_id,$new->year_id,$new->term_id,$new->class_id,$new->teacher_id,$new->lesson_id]) === [9006,6,20,2,166,409]
    && !$db::table('lesson_creation_members')->where('lecture_id',$new->id)->exists(), 'new lesson uses exact destination context, not Phase 1 provenance');
$notice = $db::table('notifications')->where('lecture_id',$new->id)->get();
$check($notice->count()===1 && (int) $notice[0]->student_id===93 && $snapshot()[2]===$beforePublish[2]+1,
    'one notice linked to new lesson and destination student');
$singleFile = LessonContentAttachment::where('content_id',$target['content'])->firstOrFail();
$studentRoute = '/SMARMANger/dashboard/student/lesson/lecture/content/409/93/'.$new->id;
$pageResponse = $http($newStudent,'GET',$studentRoute,[],[],['HTTP_ACCEPT'=>'text/html']);
$assertStatus($pageResponse,200,'destination Student sees new lesson');
$check(strpos($pageResponse->getContent(),'new-lesson.txt')!==false,'Student lesson view lists attachment');
$assertStatus($http($newStudent,'GET',$downloadFor($singleFile)),200,'destination Student can download');
$assertStatus($http($accounts[2],'GET',$downloadFor($singleFile)),403,'source Student cannot download destination copy');
$committed = $snapshot();
$check($json($api('POST','review',$singleInput,['attachments'=>[$upload('new-lesson.txt')]]))===$saved
    && $json($publish($single))===$saved && $json($status($single))===$saved
    && $snapshot()===$committed && $lectureCount()===$before+1, 'identical review, confirm, and status retries return stored IDs without duplication');
$assertStatus($api('POST','review',array_replace($singleInput,['note'=>'changed']),['attachments'=>[$upload('new-lesson.txt')]]),409,'new input cannot reuse a committed creation operation');
$creationJournals = $journalArgs($single);
$creationProof = $reclaimer->inspect(...$creationJournals);
$check($reclaimer->execute(...array_merge($creationJournals,[$creationProof['approval'],true]))['reclaimed']
    && $json($publish($single))===$saved && $disk->exists($singleFile->path)
    && $db::table('lectures')->where('id',$new->id)->exists(),
    'reclaiming Phase 2C staging preserves the created lesson, publication receipt and independent attachment');

[$alternate] = $stage($input(['rooms'=>[9005],'targets'=>[9005=>90200]]));
$assertStatus($publish($alternate),200,'another eligible lesson may be chosen without creating');
$check($db::table('lectures')->find(90200)==$existing,'existing alternative keeps all its fields');

[$staleDate] = $stage($input(['rooms'=>[9007],'create_rooms'=>[9007]]));
$futureDate = \Carbon\Carbon::now('Asia/Damascus')->addMonths(2);
$db::table('lectures')->where('id',90100)->update(['lecture_time'=>$futureDate->toDateString()]);
$assertStatus($publish($staleDate),409,'changed source appearance date invalidates confirmation');
[$mixed] = $stage($input(['rooms'=>[132,9005,9007,9008],'create_rooms'=>[9007,9008],'targets'=>[9005=>90200]]),[$upload('mixed.txt')]);
$beforeMixed = $lectureCount();
$mixedResponse = $publish($mixed);
$assertStatus($mixedResponse,200,'several missing and existing lessons publish in one operation');
$mixedTargets = array_column($json($mixedResponse)['targets'],null,'room');
$later = $mixedTargets[9008];
$laterFile = LessonContentAttachment::where('content_id',$later['content'])->firstOrFail();
$check($lectureCount()===$beforeMixed+2 && !isset($mixedTargets[9005]['created_lesson'])
    && $db::table('lectures')->find(90200)==$existing && !$db::table('lectures')->where('room_id',9009)->exists(),
    'multiple independent new lessons; existing date/settings and excluded section unchanged');
$check($db::table('lectures')->find($later['lesson'])->lecture_time===$futureDate->toDateString()
    && !$db::table('notifications')->where('lecture_id',$later['lesson'])->exists(), 'future lesson retains date with no premature notice');
$assertStatus($http($laterStudent,'GET',$downloadFor($laterFile)),403,'future attachment is not visible early');
$db::table('lectures')->where('id',90100)->update(['lecture_time'=>$original->lecture_time]);

[$staleAuth] = $stage($input(['rooms'=>[9009],'create_rooms'=>[9009]]));
$assignment = $db::table('lesson_room_teacher_lecture_time')->where('room_id',9009);
$assignment->update(['teacher_id'=>167]);
$assertStatus($publish($staleAuth),409,'lost timetable assignment blocks a reviewed creation');
$assignment->update(['teacher_id'=>166]);
[$staleSettings] = $stage($input(['rooms'=>[9009],'create_rooms'=>[9009]]));
$db::table('lectures')->where('id',90100)->update(['end_time'=>'09:00:00']);
$assertStatus($publish($staleSettings),409,'changed settings invalidate review even without a timestamp change');
$db::table('lectures')->where('id',90100)->update($sourceSettings);
$check(!$db::table('lectures')->where('room_id',9009)->exists(),'stale reviews created no lessons');

[$badCopy] = $stage($input(['rooms'=>[9009],'create_rooms'=>[9009]]),[$upload()]);
$stagePath = json_decode($receipt($badCopy)->payload,true)['stage_paths'][0];
$priorFile = file_get_contents($disk->path($stagePath));
file_put_contents($disk->path($stagePath),str_repeat('x',strlen($priorFile)));
$beforeCopy = $snapshot();
$assertStatus($publish($badCopy),503,'bad staged checksum aborts before creating a visible lesson');
$check(!$db::table('lectures')->where('room_id',9009)->exists() && array_slice($snapshot(),0,3)===array_slice($beforeCopy,0,3),
    'failed copy left no lesson, content, attachment row or notice');
$assertStatus($status($badCopy),202,'failed copy retains uncertain receipt');

[$raceA] = $stage($input(['rooms'=>[9010],'create_rooms'=>[9010]]));
[$raceB] = $stage($input(['rooms'=>[9010],'create_rooms'=>[9010]]));
$workers = [$startWorker($raceA,'normal',true),$startWorker($raceB,'normal',true)];
$responses = array_map($collectWorker,$workers);
$codes = array_column(array_column($responses,1),'status');
sort($codes);
$check($codes===[200,409] && $db::table('lectures')->where('room_id',9010)->count()===1,
    'concurrent distinct confirmations cannot create duplicate matching lessons');
[$same] = $stage($input(['rooms'=>[9011],'create_rooms'=>[9011]]));
$workers = [$startWorker($same,'normal',true),$startWorker($same,'normal',true)];
$responses = array_map($collectWorker,$workers);
$codes = array_column(array_column($responses,1),'status');
$check(count($codes)===2 && in_array(200,$codes,true) && !array_diff($codes,[200,409])
    && $db::table('lectures')->where('room_id',9011)->count()===1
    && $receipt($same)->state==='published','simultaneous identical confirmations commit just once');

$seedStudent(95, 9012);
$seedStudent(96, 9013);
$seedStudent(97, 9014);
foreach (['before-commit'=>[91,9012,9013], 'after-commit'=>[92,9013,9014]] as $mode=>[$exit,$roomA,$roomB]) {
    [$crash] = $stage($input(['rooms'=>[$roomA,$roomB],'create_rooms'=>[$roomA,$roomB]]),[$upload()]);
    $beforeCrash = $snapshot();
    $worker = $collectWorker($startWorker($crash,$mode,true));
    $check($worker[0]===$exit && $worker[1]===null && $worker[2]==='', 'process really exited: '.$mode);
    $commits = $mode==='after-commit' ? 2 : 0;
    $after = $snapshot();
    $check($db::table('lectures')->whereIn('room_id',[$roomA,$roomB])->count()===$commits
        && $after[0]===$beforeCrash[0]+$commits && $after[1]===$beforeCrash[1]+$commits && $after[2]===$beforeCrash[2]+$commits,
        'lessons, content, attachments and notices all commit or all roll back: '.$mode);
    $assertStatus($status($crash),$commits ? 200 : 202,'status reflects primary receipt after crash');
    $assertStatus($publish($crash),$commits ? 200 : 409,'crashed confirmation cannot duplicate lessons');
    $check($snapshot()===$after,'replay after crash adds no rows or files');
}

// Existing edit/deactivation actions operate on the new local lesson only.
$edit = ['id'=>$later['lesson'],'room_id'=>9008,'lesson_id'=>409,'class_id'=>2,'name'=>'Independent lesson title',
    'lecture_time'=>$futureDate->copy()->addDay()->toDateString()];
$assertStatus($http($accounts[1],'POST','/SMARMANger/teachers2/teacher_lessons/update',$edit),302,'created lesson can be edited independently');
$check($db::table('lectures')->find($later['lesson'])->name===$edit['name'],'edit saved the selected lesson only');
$assertStatus($http($accounts[1],'POST','/SMARMANger/dashboard/teacher/dalete_lecture',['question_id'=>$later['lesson']]),302,'created lesson can be deactivated independently');
$check((int) $db::table('lectures')->find($later['lesson'])->active===1 && $source()==$original
    && $db::table('lectures')->find(90200)==$existing
    && (int) $db::table('lectures')->find($mixedTargets[9007]['lesson'])->active===0
    && $disk->exists($laterFile->path),'no other lesson, file or source record changed on independent editing and deactivation');
