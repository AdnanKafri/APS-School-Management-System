<?php

// Loaded only after the runner verifies the new disposable database and storage identity.
if (!isset($worker) || !$worker || !isset($argv[4]) || !Illuminate\Support\Str::isUuid($argv[4])) throw new RuntimeException('Invalid fixture worker.');
config(['lesson_content.enabled'=>true,'app.debug'=>false,'queue.default'=>'sync']);
if (($argv[5] ?? '') === 'bulk-reclaim') {
    $input = json_decode(file_get_contents($storage.'/uploads/'.$argv[4].'.json'),true);
    $service = new class(app(App\Services\LessonContentStorage::class),$input['stop']) extends App\Services\LessonContentStagingReclamation {
        private $remaining;
        public function __construct($storage, int $remaining) { parent::__construct($storage); $this->remaining = $remaining; }
        protected function removeStage(string $file): void
        {
            parent::removeStage($file);
            if (--$this->remaining === 0) exit(93);
        }
    };
    echo json_encode($service->execute($input['receipt'],$input['stage'],$input['publish'],$input['approval'],true));
    exit;
}
if (($argv[5] ?? '') === 'bulk-http') {
    $job=json_decode(file_get_contents($storage.'/uploads/'.$argv[4].'.json'),true);
    config(['lesson_content_bulk.enabled'=>true,'lesson_content_bulk.create_missing_enabled'=>$job['create_missing'] ?? false]);
    if (empty($job['automatic'])) {
        $app->instance(App\Services\LessonContentAutomaticStaging::class,new class extends App\Services\LessonContentAutomaticStaging {
            public function afterPublish($row): void {}
            public function beforeReview(int $teacher): void {}
        });
    }
    if ($job['mode']==='before-commit') {
        if ($job['create_missing'] ?? false) {
            $notices = 0;
            App\Notification::created(function () use (&$notices) { if (++$notices === 2) exit(91); });
        } else {
            App\LessonContentAttachment::created(function () { exit(91); });
        }
    }
    if ($job['mode']==='after-commit') {
        $app->bind(App\Services\LessonContentStorage::class, fn () => new class extends App\Services\LessonContentStorage {
            public function finish(bool $committed) { if ($committed) exit(92); parent::finish($committed); }
        });
    }
    Illuminate\Support\Facades\Auth::setUser(App\User::findOrFail($job['actor'] ?? 1));
    $request=Illuminate\Http\Request::create('http://localhost/SMARMANger/dashboard/teacher/lesson-content/bulk/'.($job['source'] ?? 90100).'/publish',
        'POST',$job['confirmation'],[],[],['HTTP_ACCEPT'=>'application/json']);
    $response=$app->make(Illuminate\Contracts\Http\Kernel::class)->handle($request);
    echo json_encode(['status'=>$response->getStatusCode(),'body'=>json_decode($response->getContent(),true)]);
    exit;
}
if (($argv[5] ?? '') === 'paired-purge') {
    $job = json_decode(file_get_contents($storage.'/uploads/'.$argv[4].'.json'),true);
    config(['lesson_content.physical_cleanup_enabled'=>true,'lesson_content.physical_cleanup_pair_epoch'=>$job['epoch']]);
    try {
        $status = Illuminate\Support\Facades\Artisan::call('lesson-content:cleanup', ['--execute'=>true,
            '--attachment'=>(string)$job['id'],'--approval'=>$job['approval'],'--attest-pair'=>true]);
        echo json_encode(['purged'=>$status===0, 'output'=>Illuminate\Support\Facades\Artisan::output()]);
    } catch (RuntimeException $error) { echo json_encode(['purged'=>false,'error'=>$error->getMessage()]); }
    exit;
}
if (($argv[5] ?? '') === 'recovery-crash') {
    $mode = $argv[6] ?? '';
    if (!in_array($mode, ['rollback', 'commit', 'inflight'], true)) throw new RuntimeException('Invalid crash fixture mode.');
    $writer = new App\Services\LessonContentStorage();
    $before = $writer->disk()->files('journals');
    $source = $storage.'/uploads/'.$argv[4].'.txt';
    file_put_contents($source, 'Crash fixture bytes');
    $uploaded = new Illuminate\Http\UploadedFile($source, 'crash.txt', null, UPLOAD_ERR_OK, true);
    DB::beginTransaction();
    $parent = DB::table('lesson_teacher_room_term_exam')->insertGetId([
        'type'=>'4', 'teacher_id'=>166, 'room_id'=>132, 'class_id'=>2, 'lesson_id'=>409, 'lecture_id'=>5037,
        'term_id'=>20, 'name_addition'=>'Crash fixture', 'upload_request_hash'=>hash('sha256', $argv[4]),
        'upload_payload_hash'=>hash_file('sha256', $source), 'upload_revision'=>1,
    ]);
    $writer->begin($parent);
    $path = $writer->store($uploaded, 'txt');
    $journal = array_values(array_diff($writer->disk()->files('journals'), $before))[0];
    App\LessonContentAttachment::create([
        'content_id'=>$parent, 'disk'=>App\Services\LessonContentStorage::DISK, 'path'=>$path,
        'original_name'=>'crash.txt','mime_type'=>'text/plain','size_bytes'=>filesize($source),
        'sha256'=>hash_file('sha256',$source),'position'=>0,
    ]);
    if ($mode === 'commit') DB::commit();
    if ($mode === 'inflight') $writer->finish(false);
    touch($writer->disk()->path($journal), time() - 7200);
    file_put_contents($storage.'/uploads/'.$argv[4].'.json', json_encode(['journal'=>basename($journal),'path'=>$path]));
    if ($mode === 'inflight') { usleep(4000000); DB::commit(); }
    // Let process shutdown release the lock/connection. Do not run compensation or journal cleanup.
    exit(0);
}
Illuminate\Support\Facades\Auth::setUser(App\User::findOrFail(1));
$path=$storage.'/uploads/'.bin2hex(random_bytes(8));file_put_contents($path,'Concurrent fixture content');
$upload=new Illuminate\Http\UploadedFile($path,'concurrent.txt',null,UPLOAD_ERR_OK,true);
$request=Illuminate\Http\Request::create('http://localhost/SMARMANger/dashboard/teacher/classes_lessons/store_items','POST',[
    'type'=>'4','teacher_id'=>166,'class_id'=>2,'room_id'=>132,'lesson_id'=>409,'lecture_id'=>5037,
    'name_addition'=>'Concurrent fixture','upload_token'=>$argv[4],'attachment_count'=>1,
],[],['attachments'=>[$upload]],['HTTP_ACCEPT'=>'application/json']);
$response=$app->make(Illuminate\Contracts\Http\Kernel::class)->handle($request);
echo json_encode(['status'=>$response->getStatusCode(),'body'=>json_decode($response->getContent(),true)]);
