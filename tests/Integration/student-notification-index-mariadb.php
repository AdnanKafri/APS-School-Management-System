<?php

// Opt-in synthetic MariaDB benchmark. Never issues DDL/DML on the configured school database.
if (PHP_SAPI !== 'cli' || ($argv[1] ?? '') !== '--create-disposable-database') exit(1);
require __DIR__.'/../../vendor/autoload.php';
$project = realpath(__DIR__.'/../..');
if (is_file($project.'/bootstrap/cache/config.php')) throw new RuntimeException('Review cached configuration first.');
$env = Dotenv\Dotenv::createArrayBacked($project)->load();
if (($env['DB_CONNECTION'] ?? '') !== 'mysql' || !in_array($env['DB_HOST'] ?? '', ['127.0.0.1','localhost'], true)
    || !empty($env['DATABASE_URL']) || !empty($env['DB_SOCKET'])) throw new RuntimeException('Local MariaDB only.');
$database = 'aladham_notification_p1_'.bin2hex(random_bytes(8));
$storage = sys_get_temp_dir().'/aladham-gradebook-2a-'.bin2hex(random_bytes(16));
if ($database === ($env['DB_DATABASE'] ?? '')) throw new RuntimeException('Unsafe fixture identity.');
mkdir($storage, 0700);
$pdo = new PDO('mysql:host='.$env['DB_HOST'].';port='.($env['DB_PORT'] ?? 3306).';charset=utf8mb4',
    $env['DB_USERNAME'], $env['DB_PASSWORD'] ?? '', [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
if (strpos($pdo->query('SELECT VERSION()')->fetchColumn(), 'MariaDB') === false) throw new RuntimeException('MariaDB required.');
$pdo->exec("CREATE DATABASE `$database` CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci");
$pdo->exec("USE `$database`");
if ($pdo->query('SELECT DATABASE()')->fetchColumn() !== $database
    || !preg_match('/^aladham_notification_p1_[a-f0-9]{16}$/D', $database)) throw new RuntimeException('Fixture guard failed.');
file_put_contents($storage.'/notification-identity.json', json_encode(['database'=>$database,'project'=>$project]));
echo json_encode(['database'=>$database,'storage'=>$storage]).PHP_EOL;
$assertions = 0;
$check = function ($condition, $message) use (&$assertions) {
    ++$assertions;
    if (!$condition) throw new RuntimeException($message);
};
$pdo->exec("CREATE TABLE notifications (
    id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(191) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL,
    body LONGTEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL,
    type INT NULL, user_id INT NULL, student_id INT NULL, room_id INT NULL,
    view INT NULL DEFAULT 0, term_id INT NULL, lesson_id INT NULL, lecture_id INT NULL, teacher_id INT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT '2000-01-01 00:00:00'
) ENGINE=InnoDB DEFAULT CHARSET=latin1");
// All messages are synthetic. The dominant distribution matches the measured near-all-unread population.
$total = 262922;
$pdo->beginTransaction();
for ($start=1; $start<=$total; $start+=1000) {
    $values=[]; $bindings=[];
    for ($id=$start; $id<=min($start+999,$total); ++$id) {
        $student = (($id * 37) % 4946) + 1;
        if ($id % 1000 === 0) $student = 748;
        $values[]='(?,?,?,?,?,?,?)';
        array_push($bindings, $id, 'Synthetic notification', str_repeat('Synthetic message ', 5),
            $id % 181 === 0 ? [3,7,9][($id % 3)] : ($id % 23 === 0 ? null : 1),
            $student, $id % 8764 === 0 ? 1 : 0, 132);
    }
    $q=$pdo->prepare('INSERT INTO notifications (id,title,body,type,student_id,view,room_id) VALUES '.implode(',',$values));
    $q->execute($bindings);
}
// Edge fixtures: NULL identity/state/type, and a student with many read/unread/hidden notifications.
for ($n=0; $n<300; ++$n) {
    $q=$pdo->prepare('INSERT INTO notifications (title,body,type,student_id,view) VALUES (?,?,?,?,?)');
    $q->execute(['Edge fixture','Synthetic edge', [null,3,7,9,1,4,10][$n%7], $n===0 ? null : 6000, [null,0,1,2][$n%4]]);
}
$pdo->commit();
$snapshot = function () use ($pdo) {
    $hash=hash_init('sha256'); $q=$pdo->query('SELECT * FROM notifications ORDER BY id');
    while ($row=$q->fetch(PDO::FETCH_ASSOC)) hash_update($hash,json_encode($row)."\n");
    return hash_final($hash);
};
$original=$snapshot();
$queries=[];
foreach ([748,4946,6000,999999] as $student) {
    $queries[$student.'/unread']="SELECT COUNT(*) FROM notifications WHERE student_id=$student AND view=0";
    $queries[$student.'/feed']="SELECT * FROM notifications WHERE student_id=$student ORDER BY id DESC LIMIT 100";
    $queries[$student.'/blocked']="SELECT * FROM notifications WHERE student_id=$student AND (type IS NULL OR type NOT IN (3,7,9)) ORDER BY id DESC LIMIT 100";
}
$results=[]; $reference=[]; $previous=[];
$variants=[
    'primary_only'=>[],
    'student_view'=>['p1_candidate_unread'=>'student_id,view'],
    'student_only'=>['p1_candidate_feed'=>'student_id'],
    'student_id_explicit'=>['p1_candidate_feed'=>'student_id,id'],
    'pair_implicit'=>['p1_candidate_unread'=>'student_id,view','p1_candidate_feed'=>'student_id'],
    'pair_explicit'=>['p1_candidate_unread'=>'student_id,view','p1_candidate_feed'=>'student_id,id'],
];
$pdo->exec('SET SESSION lock_wait_timeout=10');
foreach ($variants as $variant=>$indexes) {
    $clauses=[];
    foreach ($previous as $name=>$columns) $clauses[]="DROP INDEX `$name`";
    foreach ($indexes as $name=>$columns) $clauses[]="ADD INDEX `$name` ($columns)";
    $ddl=0;
    if ($clauses) {
        $start=microtime(true);
        $pdo->exec('ALTER TABLE notifications '.implode(', ',$clauses).', ALGORITHM=INPLACE, LOCK=NONE');
        $ddl=1000*(microtime(true)-$start);
    }
    $previous=$indexes;
    // Refresh fixture statistics only; never ANALYZE the operational table.
    $pdo->query('ANALYZE TABLE notifications')->fetchAll();
    $entry=['ddl_ms'=>$ddl,'queries'=>[]];
    foreach ($queries as $name=>$sql) {
        $plan=$pdo->query('EXPLAIN '.$sql)->fetchAll(PDO::FETCH_ASSOC);
        $times=[];
        for ($sample=0; $sample<3; ++$sample) {
            $start=microtime(true); $rows=$pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
            $times[]=1000*(microtime(true)-$start);
            $signature=hash('sha256',json_encode($rows));
            if ($variant==='primary_only') $reference[$name]=$signature;
            $check($signature===$reference[$name], 'Query result/order changed: '.$variant.'/'.$name);
        }
        $entry['queries'][$name]=['ms'=>$times,'plan'=>$plan,'signature'=>$signature,'returned_rows'=>count($rows),
            'count'=>strpos($name,'/unread')!==false ? (int)array_values($rows[0])[0] : null];
    }
    $entry['size']=$pdo->query("SELECT TABLE_ROWS,DATA_LENGTH,INDEX_LENGTH FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='notifications'")->fetch(PDO::FETCH_ASSOC);
    // Identical 1,000-row batches, rolled back in every variant: indicative write cost, not a load test.
    $entry['write_1000_ms']=[];
    for ($sample=0;$sample<3;++$sample) {
        $pdo->beginTransaction(); $start=microtime(true);
        $q=$pdo->prepare('INSERT INTO notifications (id,title,body,type,student_id,view) VALUES (?,?,?,?,?,?)');
        for ($n=0;$n<1000;++$n) $q->execute([1000000+$n,'Synthetic write','Synthetic write',1,748,0]);
        $entry['write_1000_ms'][]=1000*(microtime(true)-$start); $pdo->rollBack();
    }
    $check($snapshot()===$original,'Fixture rows changed during index benchmark.');
    $results[$variant]=$entry;
    file_put_contents($storage.'/benchmark.json',json_encode($results,JSON_PRETTY_PRINT));
    echo $variant.' complete'.PHP_EOL;
}

if (!in_array('--benchmark-only',$argv,true)) {
    // Bootstrap Laravel only after process-local isolation and the fixture identity check.
    foreach (['logs','framework/views','framework/cache/data','framework/sessions'] as $dir) mkdir($storage.'/'.$dir,0700,true);
    foreach (['APP_ENV'=>'testing','DB_CONNECTION'=>'mysql','DB_HOST'=>$env['DB_HOST'],'DB_PORT'=>$env['DB_PORT']??3306,
        'DB_DATABASE'=>$database,'DB_USERNAME'=>$env['DB_USERNAME'],'DB_PASSWORD'=>$env['DB_PASSWORD']??'',
        'SESSION_DRIVER'=>'array','CACHE_DRIVER'=>'array','VIEW_COMPILED_PATH'=>$storage.'/framework/views'] as $k=>$v) putenv($k.'='.$v);
    $app=require $project.'/bootstrap/app.php'; $app->useStoragePath($storage);
    $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    $check(Illuminate\Support\Facades\DB::selectOne('SELECT DATABASE() AS db')->db===$database,'Laravel target mismatch.');
    foreach (array_keys($previous) as $name) $pdo->exec("ALTER TABLE notifications DROP INDEX `$name`, ALGORITHM=INPLACE, LOCK=NONE");
    require_once $project.'/database/migrations/2026_11_26_000002_add_student_notification_read_indexes.php';
    $migration=new AddStudentNotificationReadIndexes();
    $start=microtime(true);
    Illuminate\Support\Facades\Artisan::call('migrate',[
        '--path'=>'database/migrations/2026_11_26_000002_add_student_notification_read_indexes.php','--force'=>true]);
    $results['migration_ms']=1000*(microtime(true)-$start);
    $check((int)$pdo->query("SELECT COUNT(*) FROM migrations WHERE migration='2026_11_26_000002_add_student_notification_read_indexes'")->fetchColumn()===1,'Migration not registered.');
    $check($snapshot()===$original,'Migration changed rows.');
    $migration->up(); // Exact matching prior state is an idempotent retry.
    $migration->down();
    $check(count($pdo->query('SHOW INDEX FROM notifications')->fetchAll())===1,'Rollback retained owned indexes.');
    // Mismatched and partial definitions must be refused without changing either index.
    foreach (['student_id','student_id,view'] as $columns) {
        $pdo->exec("ALTER TABLE notifications ADD INDEX notifications_student_view_idx ($columns)");
        try { $migration->up(); $check(false,'Conflicting/partial index state accepted.'); }
        catch (RuntimeException $e) { $check(strpos($e->getMessage(),'index state')!==false,'Unexpected conflict exception.'); }
        $check(count($pdo->query('SHOW INDEX FROM notifications')->fetchAll())===($columns==='student_id'?2:3),'Conflict guard changed indexes.');
        $pdo->exec('ALTER TABLE notifications DROP INDEX notifications_student_view_idx');
    }
    $migration->up();
    foreach ($queries as $name=>$sql) {
        $check(hash('sha256',json_encode($pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC)))===$reference[$name],'Migrated output changed.');
        $results['migrated_plans'][$name]=$pdo->query('EXPLAIN '.$sql)->fetchAll(PDO::FETCH_ASSOC);
    }
    $check($snapshot()===$original,'Migration retries changed rows.');
    $results['migration_indexes']=$pdo->query('SHOW INDEX FROM notifications')->fetchAll(PDO::FETCH_ASSOC);
}
$results['assertions']=$assertions;
$results['row_count']=(int)$pdo->query('SELECT COUNT(*) FROM notifications')->fetchColumn();
$results['row_sha256']=$original;
file_put_contents($storage.'/benchmark.json',json_encode($results,JSON_PRETTY_PRINT));
echo json_encode(['PASS'=>true,'assertions'=>$assertions,'rows'=>$results['row_count'],'evidence'=>$storage.'/benchmark.json']).PHP_EOL;
