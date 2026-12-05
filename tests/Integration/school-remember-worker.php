<?php

// No credentials/validators are accepted on a command line or printed to logs.
if(PHP_SAPI!=='cli')exit(1);
require __DIR__.'/../../vendor/autoload.php';
try {
    $name=getenv('ALADHAM_AUTH_TEST_DB');$root=getenv('ALADHAM_TEST_STORAGE');
    if(!preg_match('/^aladham_auth_test_[a-f0-9]{16}$/D',$name)
        || json_decode(file_get_contents($root.'/auth-identity.json'),true)!==['database'=>$name,'project'=>realpath(__DIR__.'/../..')])throw new RuntimeException('Invalid fixture.');
    $app=require __DIR__.'/../../bootstrap/app.php';$app->useStoragePath($root);$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    if(Illuminate\Support\Facades\DB::connection()->getDatabaseName()!==$name
        || !in_array(config('database.connections.mysql.host'),['127.0.0.1','localhost'],true))throw new RuntimeException('Unsafe connection.');
    config(['school_auth.enabled'=>true,'logging.channels.single.path'=>$root.'/logs/worker.log']);
    $input=json_decode(stream_get_contents(STDIN),true);Carbon\Carbon::setTestNow(Carbon\Carbon::createFromTimestampUTC($input['now']));
    $result=app(App\Services\SchoolRememberDevices::class)->consume($input['cookie']);
    echo json_encode(['status'=>$result['status']]);
}catch(Throwable$e){fwrite(STDERR,'Fixture worker failed: '.get_class($e));exit(1);}
