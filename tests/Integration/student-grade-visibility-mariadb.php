<?php

// Explicitly disposable: no operational migrations, fixtures or credential output.
if (PHP_SAPI !== 'cli' || ($argv[1] ?? '') !== '--create-disposable-database') exit(1);
require __DIR__.'/../../vendor/autoload.php';
$project = realpath(__DIR__.'/../..');
if (is_file($project.'/bootstrap/cache/config.php')) throw new RuntimeException('Review cached configuration before isolated testing.');
$env = Dotenv\Dotenv::createArrayBacked($project)->load();
if (($env['DB_CONNECTION'] ?? '') !== 'mysql' || !in_array($env['DB_HOST'] ?? '', ['127.0.0.1','localhost'], true)
    || !empty($env['DATABASE_URL']) || !empty($env['DB_SOCKET'])) throw new RuntimeException('Known local MariaDB only.');
$pdo = new PDO('mysql:host='.$env['DB_HOST'].';port='.($env['DB_PORT'] ?? 3306).';dbname='.$env['DB_DATABASE'].';charset=utf8mb4',
    $env['DB_USERNAME'], $env['DB_PASSWORD'] ?? '', [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$pdo->exec('SET TRANSACTION READ ONLY'); $pdo->beginTransaction();
$parents = $pdo->query("SELECT c.TABLE_NAME,c.COLUMN_TYPE,t.ENGINE FROM information_schema.COLUMNS c JOIN information_schema.TABLES t
    ON t.TABLE_SCHEMA=c.TABLE_SCHEMA AND t.TABLE_NAME=c.TABLE_NAME WHERE c.TABLE_SCHEMA=DATABASE()
    AND c.TABLE_NAME IN ('students','users') AND c.COLUMN_NAME='id' ORDER BY c.TABLE_NAME")->fetchAll(PDO::FETCH_ASSOC);
$pdo->rollBack(); $pdo = null;
$database = 'aladham_grade_visibility_test_'.bin2hex(random_bytes(8));
$storage = sys_get_temp_dir().'/aladham-gradebook-2a-'.bin2hex(random_bytes(16));
if ($database === $env['DB_DATABASE']) throw new RuntimeException('Unsafe fixture target.');
$server = new PDO('mysql:host='.$env['DB_HOST'].';port='.($env['DB_PORT'] ?? 3306).';charset=utf8mb4',
    $env['DB_USERNAME'], $env['DB_PASSWORD'] ?? '', [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
// CREATE without IF NOT EXISTS refuses accidental reuse.
$server->exec("CREATE DATABASE `$database` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"); $server = null;
foreach (['','logs','framework/views','framework/cache/data','framework/sessions'] as $dir) mkdir($storage.'/'.$dir, 0700, true);
file_put_contents($storage.'/visibility-identity.json', json_encode(['database'=>$database,'project'=>$project]));
foreach (['ALADHAM_GRADE_VISIBILITY_DB'=>$database,'ALADHAM_TEST_STORAGE'=>$storage,'APP_ENV'=>'testing',
    'DB_CONNECTION'=>'mysql','DB_HOST'=>$env['DB_HOST'],'DB_PORT'=>$env['DB_PORT'] ?? 3306,'DB_DATABASE'=>$database,
    'DB_USERNAME'=>$env['DB_USERNAME'],'DB_PASSWORD'=>$env['DB_PASSWORD'] ?? '', 'SESSION_DRIVER'=>'array',
    'CACHE_DRIVER'=>'array','QUEUE_CONNECTION'=>'sync','VIEW_COMPILED_PATH'=>$storage.'/framework/views'] as $key=>$value) putenv($key.'='.$value);
echo json_encode(['database'=>$database,'storage'=>$storage,'school_parent_types_select_only'=>$parents], JSON_PRETTY_PRINT).PHP_EOL;
$process = proc_open([PHP_BINARY,$project.'/vendor/phpunit/phpunit/phpunit','--no-configuration','--bootstrap',
    $project.'/vendor/autoload.php','--do-not-cache-result','--process-isolation',
    $project.'/tests/Feature/StudentGradeVisibilityFoundationTest.php'], [0=>['pipe','r'],1=>STDOUT,2=>STDERR], $pipes, $project);
if (!is_resource($process)) throw new RuntimeException('Cannot start disposable test process.');
fclose($pipes[0]); exit(proc_close($process));
