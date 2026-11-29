<?php

// All DDL/DML below is confined to a new disposable database, never the configured school database.
if (PHP_SAPI !== 'cli' || ($argv[1] ?? '') !== '--create-disposable-database') exit(1);
require __DIR__.'/../../vendor/autoload.php';
$project = realpath(__DIR__.'/../..');
if (is_file($project.'/bootstrap/cache/config.php')) throw new RuntimeException('Review cached configuration first.');
$env = Dotenv\Dotenv::createArrayBacked($project)->load();
if (($env['DB_CONNECTION'] ?? '') !== 'mysql' || !in_array($env['DB_HOST'] ?? '', ['127.0.0.1','localhost'], true)
    || !empty($env['DATABASE_URL']) || !empty($env['DB_SOCKET'])) throw new RuntimeException('Known local MariaDB only.');
$database = 'aladham_notification_legacy_'.bin2hex(random_bytes(8));
$storage = sys_get_temp_dir().'/aladham-gradebook-2a-'.bin2hex(random_bytes(16));
if ($database === ($env['DB_DATABASE'] ?? '')) throw new RuntimeException('Unsafe fixture identity.');
$dsn = 'mysql:host='.$env['DB_HOST'].';port='.($env['DB_PORT'] ?? 3306).';charset=utf8mb4';
$server = new PDO($dsn, $env['DB_USERNAME'], $env['DB_PASSWORD'] ?? '', [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
if (strpos($server->query('SELECT VERSION()')->fetchColumn(),'MariaDB') === false) throw new RuntimeException('MariaDB required.');
$server->exec("CREATE DATABASE `$database` CHARACTER SET utf8 COLLATE utf8_general_ci");
$server = null;
foreach (['','logs','framework/views','framework/cache/data','framework/sessions'] as $dir) mkdir($storage.'/'.$dir,0700,true);
file_put_contents($storage.'/notification-identity.json',json_encode(['database'=>$database,'project'=>$project]));
foreach (['APP_ENV'=>'testing','DB_CONNECTION'=>'mysql','DB_HOST'=>$env['DB_HOST'],'DB_PORT'=>$env['DB_PORT'] ?? 3306,
    'DB_DATABASE'=>$database,'DB_USERNAME'=>$env['DB_USERNAME'],'DB_PASSWORD'=>$env['DB_PASSWORD'] ?? '',
    'SESSION_DRIVER'=>'array','CACHE_DRIVER'=>'array','VIEW_COMPILED_PATH'=>$storage.'/framework/views'] as $key=>$value) putenv($key.'='.$value);
$app = require $project.'/bootstrap/app.php';
$app->useStoragePath($storage);
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
set_exception_handler(function (Throwable $e) use ($storage) {
    file_put_contents($storage.'/failure-private.txt',(string) $e);
    fwrite(STDERR,"Legacy notification fixture failed; inspect its private evidence.\n"); exit(1);
});
$pdo = Illuminate\Support\Facades\DB::connection()->getPdo();
if ($pdo->query('SELECT DATABASE()')->fetchColumn() !== $database
    || !preg_match('/^aladham_notification_legacy_[a-f0-9]{16}$/D',$database)) throw new RuntimeException('Fixture target mismatch.');
echo json_encode(['database'=>$database,'storage'=>$storage]).PHP_EOL;
$assertions = 0;
$check = function ($condition,$message) use (&$assertions) {
    ++$assertions; if (!$condition) throw new RuntimeException($message);
};
$mode = $pdo->query('SELECT @@SESSION.sql_mode')->fetchColumn();
$global = $pdo->query('SELECT @@GLOBAL.sql_mode')->fetchColumn();
$timeout = $pdo->query('SELECT @@SESSION.lock_wait_timeout')->fetchColumn();
$check(strpos($mode,'STRICT_TRANS_TABLES') !== false && strpos($mode,'NO_ZERO_DATE') !== false,'Strict reproduction modes missing.');
$relaxed = implode(',',array_filter(explode(',',$mode),function ($value) { return $value !== 'NO_ZERO_DATE'; }));
$fixtureDdl = function ($sql) use ($pdo,$mode,$relaxed) {
    try { $pdo->exec('SET SESSION sql_mode='.$pdo->quote($relaxed)); $pdo->exec($sql); }
    finally { $pdo->exec('SET SESSION sql_mode='.$pdo->quote($mode)); }
};
$fixtureDdl(file_get_contents($project.'/tests/Fixtures/student-notifications-legacy.sql'));
try {
    $pdo->exec('SET SESSION sql_mode='.$pdo->quote($relaxed));
    $pdo->exec("INSERT INTO notifications (id,title,body,type,student_id,view,created_at,updated_at) VALUES
        (1,'Synthetic zero','Synthetic body',1,748,0,'2026-11-27 10:00:00','0000-00-00 00:00:00'),
        (2,'Synthetic valid','Synthetic body',3,748,1,'2026-11-27 10:00:00','2026-11-27 10:00:00'),
        (3,'Synthetic other','Synthetic body',7,1068,0,'2026-11-27 10:00:00','0000-00-00 00:00:00')");
} finally { $pdo->exec('SET SESSION sql_mode='.$pdo->quote($mode)); }
$rows = function () use ($pdo) { return hash('sha256',json_encode($pdo->query('SELECT * FROM notifications ORDER BY id')->fetchAll(PDO::FETCH_ASSOC))); };
$indexes = function () use ($pdo) { return $pdo->query('SHOW INDEX FROM notifications')->fetchAll(PDO::FETCH_ASSOC); };
$sessionUnchanged = function () use ($pdo,$mode,$timeout,$global,$check) {
    $check($pdo->query('SELECT @@SESSION.sql_mode')->fetchColumn() === $mode,'Session SQL mode not restored.');
    $check($pdo->query('SELECT @@SESSION.lock_wait_timeout')->fetchColumn() === $timeout,'Session lock timeout not restored.');
    $check($pdo->query('SELECT @@GLOBAL.sql_mode')->fetchColumn() === $global,'Global SQL mode changed.');
};
$before = $rows();
$ddlModes = [];
Illuminate\Support\Facades\DB::listen(function ($query) use ($pdo,&$ddlModes) {
    if (strpos($query->sql,'ALTER TABLE `notifications`') === 0) {
        $ddlModes[] = $pdo->query('SELECT @@SESSION.sql_mode')->fetchColumn();
    }
});
$error = null;
try { $pdo->exec('ALTER TABLE notifications ADD INDEX fixture_unguarded (student_id,view), ALGORITHM=INPLACE, LOCK=NONE'); }
catch (PDOException $e) { $error = (int) $e->errorInfo[1]; }
$check($error === 1067,'Unguarded exact legacy default must reproduce 1067.');
$check(count($indexes()) === 1 && $rows() === $before,'Failed raw DDL changed the fixture.');

require_once $project.'/database/migrations/2026_11_26_000002_add_student_notification_read_indexes.php';
$migration = new AddStudentNotificationReadIndexes();
$path = 'database/migrations/2026_11_26_000002_add_student_notification_read_indexes.php';
$check(Illuminate\Support\Facades\Artisan::call('migrate',['--database'=>'mysql','--path'=>$path,'--force'=>true]) === 0,'Targeted migration failed.');
$check((int) $pdo->query("SELECT COUNT(*) FROM migrations WHERE migration='2026_11_26_000002_add_student_notification_read_indexes'")->fetchColumn() === 1,'Migration registration missing.');
$check(count($indexes()) === 5,'Expected primary and two two-column indexes.');
foreach ($indexes() as $index) if ($index['Key_name'] !== 'PRIMARY') $check((int)$index['Non_unique'] === 1,'Index became unique.');
$check($rows() === $before,'Index up changed timestamps or notification values.'); $sessionUnchanged();
$migration->up(); $check($rows() === $before && count($indexes()) === 5,'Up retry changed fixture.'); $sessionUnchanged();
$check(Illuminate\Support\Facades\Artisan::call('migrate:rollback',['--database'=>'mysql','--path'=>$path,'--step'=>1,'--force'=>true]) === 0,'Targeted rollback failed.');
$check(count($indexes()) === 1 && $rows() === $before,'Rollback changed rows or left owned indexes.'); $sessionUnchanged();
$check((int)$pdo->query('SELECT COUNT(*) FROM migrations')->fetchColumn() === 0,'Rollback retained registration.');

// Unrelated DDL failure after the compatibility guard must restore both session settings, too.
$fixtureDdl('ALTER TABLE notifications CHANGE view fixture_view INT NULL DEFAULT 0');
$renamed = $rows(); $error = null;
try { $migration->up(); }
catch (Illuminate\Database\QueryException $e) { $error = (int)$e->errorInfo[1]; }
$check($error === 1072,'Missing-column DDL failure not reproduced.');
$check(count($indexes()) === 1 && $rows() === $renamed,'Failed ALTER partially changed indexes/rows.'); $sessionUnchanged();
$fixtureDdl('ALTER TABLE notifications CHANGE fixture_view view INT NULL DEFAULT 0');
$check($rows() === $before,'Fixture rename restoration changed values.');

// Verify timeout failure on the exact legacy schema, then a successful retry without forcing locks.
$holder = new PDO($dsn.';dbname='.$database,$env['DB_USERNAME'],$env['DB_PASSWORD'] ?? '',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$holder->beginTransaction(); $holder->query('SELECT id FROM notifications WHERE id=1')->fetchAll();
$error = null; $start = microtime(true);
try { $migration->up(); }
catch (Illuminate\Database\QueryException $e) { $error = (int)$e->errorInfo[1]; }
finally { $holder->rollBack(); }
$elapsed = microtime(true)-$start;
$check($error === 1205 && $elapsed >= 9 && $elapsed < 25,'Bounded metadata-lock refusal failed.');
$check(count($indexes()) === 1 && $rows() === $before,'Timeout changed indexes/rows.'); $sessionUnchanged();
$migration->up(); $check(count($indexes()) === 5 && $rows() === $before,'Retry after lock release failed.'); $sessionUnchanged();
$migration->down(); $check(count($indexes()) === 1 && $rows() === $before,'Final down changed rows.'); $sessionUnchanged();

// Preserve callers whose session already permits legacy zero dates; never add modes they did not set.
try {
    $pdo->exec('SET SESSION sql_mode='.$pdo->quote($relaxed));
    $migration->up(); $check($pdo->query('SELECT @@SESSION.sql_mode')->fetchColumn() === $relaxed,'Up changed a zero-date-permitting caller.');
    $migration->down(); $check($pdo->query('SELECT @@SESSION.sql_mode')->fetchColumn() === $relaxed,'Down changed a zero-date-permitting caller.');
} finally { $pdo->exec('SET SESSION sql_mode='.$pdo->quote($mode)); }
$check($rows() === $before && count($indexes()) === 1,'Final legacy fixture not preserved.'); $sessionUnchanged();
$check(count($ddlModes) >= 6,'Successful migration DDL modes were not observed.');
foreach ($ddlModes as $observedMode) $check($observedMode === $relaxed,'DDL changed modes beyond NO_ZERO_DATE.');
$result = ['PASS'=>true,'database'=>$database,'storage'=>$storage,'assertions'=>$assertions,'unguarded_legacy_error'=>1067,
    'missing_column_error'=>1072,'lock_timeout_error'=>1205,'lock_wait_seconds'=>$elapsed,
    'zero_and_valid_timestamps_unchanged'=>true,'session_settings_restored'=>true,'global_mode_unchanged'=>true,
    'only_no_zero_date_omitted_during_ddl'=>true,'observed_successful_ddl_operations'=>count($ddlModes)];
file_put_contents($storage.'/verification.json',json_encode($result,JSON_PRETTY_PRINT));
echo json_encode($result,JSON_PRETTY_PRINT).PHP_EOL;
