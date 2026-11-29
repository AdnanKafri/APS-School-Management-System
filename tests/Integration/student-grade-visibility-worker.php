<?php

if (PHP_SAPI !== 'cli') exit(1);
require __DIR__.'/../../vendor/autoload.php';
[$script,$root,$token,$actor,$student,$operation] = $argv;
$database = getenv('ALADHAM_GRADE_VISIBILITY_DB');
if (!preg_match('/^aladham_grade_visibility_test_[a-f0-9]{16}$/D', $database)
    || !preg_match('/^aladham-gradebook-2a-[a-f0-9]{32}$/D', basename($root))
    || !preg_match('/^[a-f0-9]{32}-[01]$/D', $token)
    || json_decode(file_get_contents($root.'/visibility-identity.json'),true) !== ['database'=>$database,'project'=>realpath(__DIR__.'/../..')]) throw new RuntimeException('Unsafe worker fixture.');
$app = require __DIR__.'/../../bootstrap/app.php'; $app->useStoragePath($root);
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (Illuminate\Support\Facades\DB::selectOne('SELECT DATABASE() AS db')->db !== $database
    || config('database.default') !== 'mysql') throw new RuntimeException('Worker connection mismatch.');
Illuminate\Support\Facades\Auth::guard('web')->setUser(App\User::findOrFail($actor));
file_put_contents($root.'/'.$token.'.ready','1');
$start = $root.'/'.substr($token,0,32).'.start';$deadline=microtime(true)+15;
while(!is_file($start)){if(microtime(true)>$deadline)throw new RuntimeException('Worker barrier timeout.');usleep(20000);clearstatcache(true,$start);}
file_put_contents($root.'/'.$token.'.entered','1');
try {
    $result=app(App\Services\StudentGradeRestrictionService::class)->restrict($student,0,$operation,'concurrency');
    echo json_encode(['status'=>'ok','replayed'=>$result['replayed']]);
} catch (Illuminate\Validation\ValidationException $e) {
    echo json_encode(['status'=>'conflict','fields'=>array_keys($e->errors())]);
}
