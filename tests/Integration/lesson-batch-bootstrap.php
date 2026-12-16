<?php

$name = getenv('ALADHAM_LESSON_BATCH_TEST_DB');
$storage = getenv('ALADHAM_TEST_STORAGE');
$project = realpath(__DIR__.'/../..');
if (PHP_SAPI !== 'cli' || !preg_match('/^aladham_lesson_batch_test_[a-f0-9]{16}$/D', $name)
    || !preg_match('/^aladham-lesson-batch-[a-f0-9]{32}$/D', basename($storage))
    || json_decode(file_get_contents($storage.'/lesson-batch-identity.json'), true) !== ['database'=>$name,'project'=>$project]) {
    throw new RuntimeException('Unsafe lesson batch fixture identity.');
}
$app = require $project.'/bootstrap/app.php';
$app->useStoragePath($storage);
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$connection = $app['db']->connection();
if ($connection->getDriverName() !== 'mysql' || $connection->getConfig('host') !== '127.0.0.1'
    || (string) $connection->getConfig('port') !== '3306' || $connection->selectOne('SELECT DATABASE() AS db')->db !== $name) {
    throw new RuntimeException('Unsafe lesson batch fixture connection.');
}
return $app;
