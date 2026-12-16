<?php

// Real multipart parsing in a separate loopback-only PHP process and fixture DB.
if (!isset($database) || !preg_match('/^aladham_lesson_test_[a-f0-9]{16}$/D',$database)
    || $db::selectOne('SELECT DATABASE() AS db')->db !== $database) throw new RuntimeException('Fixture identity mismatch.');
$nonce=bin2hex(random_bytes(32));
$router=$storage.'/http-router.php';
$source='<?php '."\n".'$project='.var_export($project,true).'; $fixtureStorage='.var_export($storage,true).'; $fixtureDatabase='.var_export($database,true).';' . "\n";
$source.='if ($_SERVER["REMOTE_ADDR"] !== "127.0.0.1" || !hash_equals('.var_export($nonce,true).', $_SERVER["HTTP_X_FIXTURE_KEY"] ?? "")) { http_response_code(403); exit; }' . "\n";
$source.= <<<'PHP'
require $project.'/vendor/autoload.php';
file_put_contents($fixtureStorage.'/http-progress.log', 'router entered '.microtime(true)."\n",FILE_APPEND);
$app=require $project.'/bootstrap/app.php';$app->useStoragePath($fixtureStorage);
$app->addAbsoluteCachePathPrefix($fixtureStorage);
if ($app->configurationIsCached()) { http_response_code(403); exit; }
$request=Illuminate\Http\Request::capture();$app->instance('request',$request);
$kernel=$app->make(Illuminate\Contracts\Http\Kernel::class);$kernel->bootstrap();
if (!app()->environment('testing') || Illuminate\Support\Facades\DB::selectOne('SELECT DATABASE() AS db')->db !== $fixtureDatabase) { http_response_code(403);exit; }
config(['lesson_content.enabled'=>true,'lesson_content.max_files'=>20,'lesson_content.max_file_bytes'=>104857600,'lesson_content.max_total_bytes'=>157286400,'session.driver'=>'file','session.cookie'=>'fixture_capacity_session','session.secure'=>false,'session.domain'=>null,'queue.default'=>'sync','app.debug'=>false]);
$bulk = preg_match('~^SMARMANger/dashboard/teacher/lesson-content/bulk/95266/(transfer|review|publish)$~D',$request->path());
if ($bulk) config(['lesson_content_bulk.enabled'=>true,'lesson_content_bulk.create_missing_enabled'=>true,
    'lesson_content_bulk.push_enabled'=>false,'lesson_content.max_total_bytes'=>2040*1048576]);
Illuminate\Support\Facades\Auth::setUser($bulk ? App\User::where('teacher_id',266)->firstOrFail() : App\User::findOrFail(1));
Illuminate\Support\Facades\Route::get('/_fixture/csrf',function(){return response()->json(['token'=>csrf_token()]);})->middleware('web');
if (!$bulk && !in_array($request->path(),['SMARMANger/dashboard/teacher/classes_lessons/store_items','_fixture/csrf'],true)) {http_response_code(404);exit;}
file_put_contents($fixtureStorage.'/http-progress.log', 'kernel start '.microtime(true)."\n",FILE_APPEND);
$response=$kernel->handle($request);file_put_contents($fixtureStorage.'/http-progress.log','kernel end '.microtime(true)."\n",FILE_APPEND);$response->send();$kernel->terminate($request,$response);
PHP;
file_put_contents($router,$source);
$socket=stream_socket_server('tcp://127.0.0.1:0',$errno,$error);
if(!$socket)throw new RuntimeException('Cannot reserve fixture port.');
$address=stream_socket_get_name($socket,false);fclose($socket);
$process=proc_open([PHP_BINARY,'-d','upload_max_filesize=100M','-d','post_max_size=160M','-d','max_file_uploads=30',
    '-d','max_execution_time=120','-d','max_input_time=600','-S',$address,$router],
    [0=>['pipe','r'],1=>['file',$storage.'/http-server.log','a'],2=>['file',$storage.'/http-server.log','a']],$pipes,$project);
if(!is_resource($process))throw new RuntimeException('Cannot start isolated HTTP fixture.');fclose($pipes[0]);
try {
    $ready=false;
    for($i=0;$i<50;$i++) {
        $probe=@stream_socket_client('tcp://'.$address,$errno,$error,0.1);
        if($probe){fclose($probe);$ready=true;break;}usleep(100000);
    }
    $check($ready,'isolated HTTP fixture starts with explicit process-only PHP limits');
    $cookieFile=$storage.'/http-cookies.txt';
    $csrfProcess=proc_open([PHP_OS_FAMILY==='Windows'?'curl.exe':'curl','--silent','--show-error','--cookie-jar',$cookieFile,
        '--header','Accept: application/json','--header','X-Fixture-Key: '.$nonce,'http://'.$address.'/_fixture/csrf'],
        [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
    fclose($pipes[0]);$csrfBody=stream_get_contents($pipes[1]);$csrfError=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);
    $check(proc_close($csrfProcess)===0,'fixture CSRF transport succeeds: '.$csrfError);
    $csrf=json_decode($csrfBody,true)['token']??null;$check(is_string($csrf) && strlen($csrf)>20,'real session CSRF token obtained');
    $sendMultipart=function(array $files, $route=null, $fields=null)use($payload,$url,$address,$nonce,$cookieFile,$csrf) {
        $fields=$fields ?? $payload();$fields['attachment_count']=$fields['attachment_count'] ?? count($files);$fields['_token']=$csrf;
        $command=[PHP_OS_FAMILY==='Windows'?'curl.exe':'curl','--silent','--show-error','--max-time','600',
            '--header','Accept: application/json','--header','X-Fixture-Key: '.$nonce,'--header','Expect:',
            '--cookie',$cookieFile,'--cookie-jar',$cookieFile,'--write-out',"\n%{http_code}"];
        foreach($fields as $key=>$value){$command[]='--form-string';$command[]=$key.'='.$value;}
        foreach($files as $index=>$file){$command[]='--form';$command[]='attachments['.$index.']=@'.$file->getRealPath().';filename='.$file->getClientOriginalName();}
        $command[]='http://'.$address.($route ?? $url);
        $curl=proc_open($command,[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
        if(!is_resource($curl))throw new RuntimeException('Cannot start system curl.');fclose($pipes[0]);
        $output=stream_get_contents($pipes[1]);$error=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);
        if(proc_close($curl)!==0)throw new RuntimeException('Fixture HTTP transport failed: '.$error);
        $split=strrpos($output,"\n");$body=substr($output,0,$split);$status=(int)substr($output,$split+1);
        return [$status,json_decode($body,true),substr($body,0,500)];
    };
    if (!empty($bulkCapacity)) {
        $prefix='/SMARMANger/dashboard/teacher/lesson-content/bulk/95266/';
        $base=['upload_token'=>(string)Illuminate\Support\Str::uuid(),'name_addition'=>'HTTP capacity'];
        $manifest=$base+['mode'=>'all','snapshot'=>$json($fixtures[266]['request']('GET','options'))['snapshot'],'attachment_count'=>10];
        [$status,,$text]=$sendMultipart([],$prefix.'review',$manifest+['preview'=>'1','preview_bytes'=>170*1048576]);
        $check($status===200,'bulk preview '.$text);
        foreach (range(0,9) as $i) {
            $slot=(string)Illuminate\Support\Str::uuid();
            $path=$storage.'/uploads/transfer-'.$i;
            $handle=fopen($path,'wb');
            for ($j=0;$j<17;$j++) fwrite($handle,str_repeat(chr(65+$i),1048576));
            fclose($handle);
            $file=new Illuminate\Http\UploadedFile($path,"part$i.txt",null,UPLOAD_ERR_OK,true);
            [$status,$part,$text]=$sendMultipart([$file],$prefix.'transfer',$base+['slot'=>$slot]);
            $check($status===200,'17 MiB ticket '.$status);
            foreach (['name'=>"part$i.txt",'slot'=>$slot,'key'=>$part['key']] as $k=>$v) $manifest["tickets[$i][$k]"]=$v;
        }
        [$status,$ready,$text]=$sendMultipart([],$prefix.'review',$manifest);
        $check($status===200 && $ready['state']==='ready','170 MiB assembled under 160M POST '.$status.' '.$text);
        [$status,$published,$text]=$sendMultipart([],$prefix.'publish',$confirmation($ready));
        $check($status===200 && $published['state']==='published','bulk HTTP publication '.$status.' '.$text);
        $operation=$receipt($ready);
        $paths=json_decode($operation->result,true)['paths'];
        $check(count($paths)===20 && count(array_unique($paths))===2 && !$operation->retained_bytes,'independent copies and released reservation');
        foreach ($paths as $path=>$owner) $check($disk->size($path)===17*1048576,'physical copy size');
        echo "HTTP bulk: 170 MiB input, 340 MiB published, 160M POST.\n";
        return;
    }
    $files=[];for($i=0;$i<20;$i++)$files[]=$upload();
    [$status,$body,$text]=$sendMultipart($files);
    $check($status===200,'real multipart accepts 20 files ['.$status.']: '.$text);
    $check(App\LessonContentAttachment::where('content_id',$body['content_id'])->count()===20,'HTTP count matches 20 stored fixture attachments');
    $files[]=$upload();
    $before=$snapshot();
    [$status,$body,$text]=$sendMultipart($files);
    $check($status===422 && $snapshot()===$before,'real multipart rejects file 21 without writes');
    $sources=[$project.'/login/assets/img/login-bg.mp4'];
    if(getenv('ALADHAM_SMALL_MP4_FIXTURE'))array_unshift($sources,getenv('ALADHAM_SMALL_MP4_FIXTURE'));
    foreach($sources as $source) {
        [$status,$body,$text]=$sendMultipart([new Illuminate\Http\UploadedFile($source,'real-video.mp4',null,UPLOAD_ERR_OK,true)]);
        $check($status===200,'real multipart MP4 upload '.filesize($source).' bytes ['.$status.']: '.$text);
        $check(App\LessonContentAttachment::where('content_id',$body['content_id'])->value('sha256')===hash_file('sha256',$source),'real HTTP MP4 stores unchanged bytes');
    }
    if (getenv('ALADHAM_HTTP_MAXIMUM_GATE') !== '1') {
        echo "150 MiB maximum-body transport gate not requested; set ALADHAM_HTTP_MAXIMUM_GATE=1.\n";
        return;
    }
    $sizedVideo=function($bytes)use($storage,$project) {
        $path=$storage.'/uploads/'.bin2hex(random_bytes(8));copy($project.'/login/assets/img/login-bg.mp4',$path);
        $padding=$bytes-filesize($path);if($padding<8)throw new RuntimeException('MP4 fixture must have space for a free box.');
        $handle=fopen($path,'r+b');fseek($handle,0,SEEK_END);fwrite($handle,pack('N',$padding).'free');ftruncate($handle,$bytes);fclose($handle);
        return new Illuminate\Http\UploadedFile($path,'sized-video.mp4',null,UPLOAD_ERR_OK,true);
    };
    [$status,$body,$text]=$sendMultipart([$sizedVideo(100*1048576),$sizedVideo(50*1048576)]);
    $check($status===200,'real multipart accepts 150 MiB under isolated 160M PHP envelope: '.$text);
    $check((int)App\LessonContentAttachment::where('content_id',$body['content_id'])->sum('size_bytes')===157286400,'HTTP stores exactly 150 MiB');
    [$status,$body,$text]=$sendMultipart([$sizedVideo(100*1048576+1)]);
    $check($status===422 && strpos($text,'server_limit')===false,'real PHP per-file limit returns a localized validation error');
    [$status,$body,$text]=$sendMultipart([$sizedVideo(90*1048576),$sizedVideo(71*1048576)]);
    $check($status===413 && ($body['message']??null)===__('lesson_content.server_limit',[],'ar'),'real PHP post_max_size rejection returns localized 413');
} finally {
    proc_terminate($process);proc_close($process);
}
