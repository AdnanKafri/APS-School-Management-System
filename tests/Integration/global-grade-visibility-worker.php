<?php

if (PHP_SAPI !== 'cli') exit(1);
require __DIR__.'/../../vendor/autoload.php';
[$script,$root,$token,$actor,$revision,$enabled,$operation] = $argv;
$database = getenv('ALADHAM_GRADE_VISIBILITY_DB');
if (!preg_match('/^aladham_grade_visibility_test_[a-f0-9]{16}$/D',$database)
    || !preg_match('/^aladham-gradebook-2a-[a-f0-9]{32}$/D',basename($root))
    || !preg_match('/^[a-f0-9]{32}-[01]$/D',$token) || !in_array($enabled,['0','1'],true)
    || json_decode(file_get_contents($root.'/visibility-identity.json'),true) !== ['database'=>$database,'project'=>realpath(__DIR__.'/../..')]) throw new RuntimeException('Unsafe global worker.');
$app = require __DIR__.'/../../bootstrap/app.php'; $app->useStoragePath($root);
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (config('database.default') !== 'mysql' || Illuminate\Support\Facades\DB::connection()->getDatabaseName() !== $database
    || !in_array(config('database.connections.mysql.host'),['127.0.0.1','localhost'],true)) throw new RuntimeException('Global worker target mismatch.');
config(['student_results.global_control_mode'=>'database','student_results.student_pages_enabled'=>true]);
Illuminate\Support\Facades\Auth::guard('web')->setUser(App\User::findOrFail($actor));
file_put_contents($root.'/'.$token.'.ready','1'); $start=$root.'/'.substr($token,0,32).'.start'; $deadline=microtime(true)+20;
while(!is_file($start)){if(microtime(true)>$deadline)throw new RuntimeException('Global worker timeout.');usleep(20000);clearstatcache(true,$start);}
file_put_contents($root.'/'.$token.'.entered','1');
try {
    $result=app(App\Services\GlobalGradeControl::class)->setEnabled($enabled==='1',$revision,$operation,'concurrency');
    echo json_encode(['status'=>'ok','replayed'=>$result['replayed']]);
} catch (Illuminate\Validation\ValidationException $e) {
    echo json_encode(['status'=>'conflict','fields'=>array_keys($e->errors())]);
}
