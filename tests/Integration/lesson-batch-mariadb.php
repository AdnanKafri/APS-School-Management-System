<?php

if (PHP_SAPI !== 'cli' || ($argv[1] ?? '') !== '--create-disposable-database') exit(1);
require __DIR__.'/../../vendor/autoload.php';
$project = realpath(__DIR__.'/../..');
$env = Dotenv\Dotenv::createArrayBacked($project)->load();
if (($env['DB_CONNECTION'] ?? '') !== 'mysql' || ($env['DB_HOST'] ?? '') !== '127.0.0.1'
    || (string) ($env['DB_PORT'] ?? '3306') !== '3306' || ($env['DB_DATABASE'] ?? '') !== 'aladham_oct'
    || !empty($env['DB_SOCKET']) || !empty($env['DATABASE_URL'])) {
    throw new RuntimeException('Expected known local source for read-only schema inspection.');
}
$name = 'aladham_lesson_batch_test_'.bin2hex(random_bytes(8));
$storage = sys_get_temp_dir().'/aladham-lesson-batch-'.bin2hex(random_bytes(16));
$options = [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION];
$dsn = 'mysql:host=127.0.0.1;port=3306;charset=utf8mb4';
$source = new PDO($dsn.';dbname=aladham_oct', $env['DB_USERNAME'], $env['DB_PASSWORD'] ?? '', $options);
if (stripos($source->query('SELECT VERSION()')->fetchColumn(), 'MariaDB') === false) throw new RuntimeException('MariaDB required.');
$source->exec('SET TRANSACTION READ ONLY');
$source->beginTransaction();
try {
    $ddl = $source->query('SHOW CREATE TABLE lectures')->fetch(PDO::FETCH_NUM)[1];
} finally {
    $source->rollBack();
    $source = null;
}
if (strpos($ddl, 'CREATE TABLE `lectures`') !== 0 || strpos($ddl, 'ENGINE=InnoDB') === false) throw new RuntimeException('Unexpected fixture source schema.');
$server = new PDO($dsn, $env['DB_USERNAME'], $env['DB_PASSWORD'] ?? '', $options);
$server->exec("CREATE DATABASE `$name` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
$server = null;
foreach (['', 'logs', 'framework/views', 'framework/cache/data', 'framework/sessions'] as $dir) mkdir($storage.'/'.$dir, 0700, true);
file_put_contents($storage.'/lesson-batch-identity.json', json_encode(['database'=>$name,'project'=>$project]));
file_put_contents($storage.'/lectures-ddl.sql', preg_replace('/ AUTO_INCREMENT=\d+/', '', $ddl));
$cache = str_replace('\\','/',$storage.'/fixture-config.php');
if (DIRECTORY_SEPARATOR === '\\') $cache = substr($cache, 2);
foreach (['APP_ENV'=>'testing','APP_DEBUG'=>'false','APP_CONFIG_CACHE'=>$cache,'ALADHAM_LESSON_BATCH_TEST_DB'=>$name,
    'ALADHAM_TEST_STORAGE'=>$storage,'DB_CONNECTION'=>'mysql','DB_DATABASE'=>$name,'DB_HOST'=>'127.0.0.1','DB_PORT'=>'3306',
    'DB_USERNAME'=>$env['DB_USERNAME'],'DB_PASSWORD'=>$env['DB_PASSWORD'] ?? '', 'SESSION_DRIVER'=>'array','CACHE_DRIVER'=>'array',
    'QUEUE_CONNECTION'=>'sync','VIEW_COMPILED_PATH'=>$storage.'/framework/views','MULTI_SECTION_LESSONS_ENABLED'=>'false',
    'SCHOOL_AUTH_V2_ENABLED'=>'false','STUDENT_RESULTS_GLOBAL_MODE'=>'legacy','STUDENT_RESULTS_PAGES_ENABLED'=>'false'] as $key=>$value) {
    putenv($key.'='.$value);
}
echo json_encode(['disposable_database'=>$name,'storage'=>$storage]).PHP_EOL;
$process = proc_open([PHP_BINARY,$project.'/vendor/phpunit/phpunit/phpunit','--no-configuration','--bootstrap',$project.'/vendor/autoload.php',
    '--do-not-cache-result','--process-isolation',$project.'/tests/Feature/MultiSectionLessonCreationTest.php'],
    [0=>['pipe','r'],1=>STDOUT,2=>STDERR],$pipes,$project);
if (!is_resource($process)) throw new RuntimeException('Cannot start disposable tests.');
fclose($pipes[0]);
exit(proc_close($process));
