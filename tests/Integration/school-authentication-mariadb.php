<?php

if (PHP_SAPI!=='cli'||($argv[1]??'')!=='--create-disposable-database') exit(1);
require __DIR__.'/../../vendor/autoload.php';$project=realpath(__DIR__.'/../..');
$env=Dotenv\Dotenv::createArrayBacked($project)->load();
if (($env['DB_CONNECTION']??'')!=='mysql'||!in_array($env['DB_HOST']??'',['127.0.0.1','localhost'],true)
    || !empty($env['DATABASE_URL'])||!empty($env['DB_SOCKET'])) throw new RuntimeException('Local MariaDB fixtures only.');
$database='aladham_auth_test_'.bin2hex(random_bytes(8));$storage=sys_get_temp_dir().'/aladham-gradebook-2a-'.bin2hex(random_bytes(16));
if ($database===($env['DB_DATABASE']??'')) throw new RuntimeException('Unsafe target.');
$pdo=new PDO('mysql:host='.$env['DB_HOST'].';port='.($env['DB_PORT']??3306).';charset=utf8mb4',$env['DB_USERNAME'],$env['DB_PASSWORD']??'', [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
if (stripos($pdo->query('SELECT VERSION()')->fetchColumn(),'MariaDB')===false) throw new RuntimeException('MariaDB required.');
$pdo->exec("CREATE DATABASE `$database` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");$pdo=null;
foreach(['','logs','framework/views','framework/cache/data','framework/sessions']as$dir)mkdir($storage.'/'.$dir,0700,true);
file_put_contents($storage.'/auth-identity.json',json_encode(['database'=>$database,'project'=>$project]));
// Override cache lookup in the fixture process, never clear or rebuild the school's cache.
$cache=str_replace('\\','/',$storage.'/fixture-config.php');if(DIRECTORY_SEPARATOR==='\\')$cache=substr($cache,2);
foreach(['ALADHAM_AUTH_TEST_DB'=>$database,'ALADHAM_TEST_STORAGE'=>$storage,'APP_CONFIG_CACHE'=>$cache,'APP_ENV'=>'testing',
    'DB_CONNECTION'=>'mysql','DB_HOST'=>$env['DB_HOST'],'DB_PORT'=>$env['DB_PORT']??3306,'DB_DATABASE'=>$database,
    'DB_USERNAME'=>$env['DB_USERNAME'],'DB_PASSWORD'=>$env['DB_PASSWORD']??'','SESSION_DRIVER'=>'array','CACHE_DRIVER'=>'array',
    'QUEUE_CONNECTION'=>'sync','VIEW_COMPILED_PATH'=>$storage.'/framework/views','SCHOOL_AUTH_V2_ENABLED'=>'false',
    'STUDENT_RESULTS_GLOBAL_MODE'=>'legacy','STUDENT_RESULTS_PAGES_ENABLED'=>'false']as$k=>$v)putenv($k.'='.$v);
echo json_encode(['disposable_database'=>$database,'isolated_storage'=>$storage]).PHP_EOL;
$process=proc_open([PHP_BINARY,$project.'/vendor/phpunit/phpunit/phpunit','--no-configuration','--bootstrap',$project.'/vendor/autoload.php',
    '--do-not-cache-result','--process-isolation',$project.'/tests/Feature/SchoolAuthenticationPolicyTest.php'],[0=>['pipe','r'],1=>STDOUT,2=>STDERR],$pipes,$project);
if(!is_resource($process))throw new RuntimeException('Cannot start tests.');fclose($pipes[0]);exit(proc_close($process));
