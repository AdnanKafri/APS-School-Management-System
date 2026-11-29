<?php

// Candidate evaluation only. This never migrates or writes to the configured school database.
if (PHP_SAPI !== 'cli' || ($argv[1] ?? '') !== '--create-disposable-database') exit(1);
require __DIR__.'/../../vendor/autoload.php';
$project = realpath(__DIR__.'/../..');
if (is_file($project.'/bootstrap/cache/config.php')) throw new RuntimeException('Review cached configuration first.');
$env = Dotenv\Dotenv::createArrayBacked($project)->load();
if (($env['DB_CONNECTION'] ?? '') !== 'mysql' || !in_array($env['DB_HOST'] ?? '',['127.0.0.1','localhost'],true)
    || !empty($env['DATABASE_URL']) || !empty($env['DB_SOCKET'])) throw new RuntimeException('Known local MariaDB only.');
$name = 'aladham_academic_p2_'.bin2hex(random_bytes(8));
$storage = sys_get_temp_dir().'/aladham-gradebook-2a-'.bin2hex(random_bytes(16));
mkdir($storage,0700);
$p = new PDO('mysql:host='.$env['DB_HOST'].';port='.($env['DB_PORT'] ?? 3306).';charset=utf8mb4',
    $env['DB_USERNAME'],$env['DB_PASSWORD'] ?? '',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
if (strpos($p->query('SELECT VERSION()')->fetchColumn(),'MariaDB') === false) throw new RuntimeException('MariaDB required.');
if ($name === ($env['DB_DATABASE'] ?? '') || !preg_match('/^aladham_academic_p2_[a-f0-9]{16}$/D',$name)) throw new RuntimeException('Unsafe fixture.');
$p->exec("CREATE DATABASE `$name` CHARACTER SET utf8 COLLATE utf8_general_ci");
$p->exec("USE `$name`");
if ($p->query('SELECT DATABASE()')->fetchColumn() !== $name) throw new RuntimeException('Target mismatch.');
file_put_contents($storage.'/academic-index-identity.json',json_encode(['database'=>$name,'project'=>$project]));
echo json_encode(['database'=>$name,'evidence'=>$storage]).PHP_EOL;
foreach (explode(";\n",trim(file_get_contents($project.'/tests/Fixtures/student-academic-index-schema.sql'))) as $ddl) {
    if (trim($ddl) !== '') $p->exec($ddl);
}
$p->beginTransaction();
$q = $p->prepare('INSERT INTO students_marks (id,student_id,year_id,room_id,mark,mark2,result,notes) VALUES (?,?,?,?,?,?,?,?)');
for ($id=1;$id<=2273;++$id) $q->execute([$id,$id%2000+1,$id%3===0?5:6,$id===40?132:100+$id%36,
    '{"409":{"oral":0,"exam":null}}','{"409":{"quize":18}}','{"409":{"year_result":0}}',str_repeat('Synthetic note ',450)]);
$q = $p->prepare('INSERT INTO exam_result2 (id,user_id,exam_id,room_id,class_id,lesson_id,term_id,type,result,status,show_result,user_answers) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)');
for ($id=1;$id<=29903;++$id) $q->execute([$id,$id%107===0?41:$id%2000+1,120+$id%10,
    $id%107===0?132:100+$id%36,2,409,$id%2?20:21,$id%2?1:2,
    $id%7===0?null:($id%5===0?'0':(string)($id%100)),$id%7===0?0:1,$id%3===0?0:1,str_repeat('Synthetic answer ',15)]);
$q = $p->prepare('INSERT INTO student_academic_visit_records (placement_id,student_id,year_id,room_id,record_type,record_id,evidence) VALUES (?,?,?,?,?,?,?)');
for ($id=1;$id<=129;++$id) $q->execute([$id%2?100:101,$id%2000+1,6,100+$id%36,'modern_result',$id,'synthetic_original']);
$p->commit();
$queries = [];
foreach ([41,748,999999] as $student) {
    $queries[$student.'/marks'] = "SELECT * FROM students_marks WHERE student_id=$student AND year_id=6 AND room_id=132 AND (EXISTS (SELECT 1 FROM student_academic_visit_records v WHERE v.record_type='marks' AND v.placement_id=100 AND v.record_id=students_marks.id) OR NOT EXISTS (SELECT 1 FROM student_academic_visit_records u WHERE u.record_type='marks' AND u.record_id=students_marks.id)) ORDER BY id";
    $queries[$student.'/listing'] = "SELECT * FROM exam_result2 WHERE user_id=$student AND exam_id IN (120,121,122,123,124)";
    $queries[$student.'/history'] = "SELECT * FROM exam_result2 WHERE user_id=$student AND room_id=132 AND (EXISTS (SELECT 1 FROM student_academic_visit_records v WHERE v.record_type='modern_result' AND v.placement_id=100 AND v.record_id=exam_result2.id) OR NOT EXISTS (SELECT 1 FROM student_academic_visit_records u WHERE u.record_type='modern_result' AND u.record_id=exam_result2.id)) ORDER BY id";
}
$snapshot = function () use ($p) {
    $out = [];
    foreach (['students_marks','exam_result2','student_academic_visit_records'] as $table) {
        $h = hash_init('sha256'); $q = $p->query("SELECT * FROM `$table` ORDER BY id"); $count = 0;
        while ($row=$q->fetch(PDO::FETCH_ASSOC)) { ++$count; hash_update($h,json_encode($row)."\n"); }
        $out[$table] = ['rows'=>$count,'sha256'=>hash_final($h)];
    }
    return $out;
};
$before = $snapshot(); $reference = []; $results = []; $previous = [];
$variants = [
    'primary_only'=>[],
    'marks_context'=>['p2_marks_context'=>['students_marks','student_id,year_id,room_id']],
    'result_student'=>['p2_result_student'=>['exam_result2','user_id']],
    'result_assessment'=>['p2_result_assessment'=>['exam_result2','user_id,exam_id']],
    'result_room'=>['p2_result_room'=>['exam_result2','user_id,room_id']],
    'combined'=>['p2_marks_context'=>['students_marks','student_id,year_id,room_id'],
        'p2_result_assessment'=>['exam_result2','user_id,exam_id'],'p2_result_room'=>['exam_result2','user_id,room_id']],
];
$checks = 0;
$check = function ($condition,$message) use (&$checks) { ++$checks; if (!$condition) throw new RuntimeException($message); };
$p->exec('SET SESSION lock_wait_timeout=10');
foreach ($variants as $variant=>$indexes) {
    foreach ($previous as $index=>$definition) $p->exec("ALTER TABLE `{$definition[0]}` DROP INDEX `$index`, ALGORITHM=INPLACE, LOCK=NONE");
    foreach ($indexes as $index=>$definition) $p->exec("ALTER TABLE `{$definition[0]}` ADD INDEX `$index` ({$definition[1]}), ALGORITHM=INPLACE, LOCK=NONE");
    $previous = $indexes; $measure = [];
    foreach ($queries as $key=>$sql) {
        $samples = [];
        for ($n=0;$n<3;++$n) {
            $start = hrtime(true); $rows = $p->query($sql)->fetchAll(PDO::FETCH_ASSOC); $samples[] = (hrtime(true)-$start)/1e6;
            $ordered = hash('sha256',json_encode($rows));
            $canonical = $rows; usort($canonical,function ($a,$b) { return $a['id']<=>$b['id']; });
            $digest = hash('sha256',json_encode($canonical));
            // Listing SQL deliberately has no order contract; compare the complete row multiset.
            $signature = strpos($key,'/listing') !== false ? $digest : $ordered;
            if ($variant==='primary_only') $reference[$key]=$signature;
            $check($signature===$reference[$key],'Selected rows/values or defined order changed.');
        }
        $measure[$key] = ['samples_ms'=>$samples,'rows'=>count($rows),'sha256'=>$digest,
            'explain'=>$p->query('EXPLAIN '.$sql)->fetchAll(PDO::FETCH_ASSOC)];
    }
    $check($snapshot()===$before,'Candidate DDL changed stored academic data.');
    $results[$variant] = ['queries'=>$measure,'sizes'=>$p->query("SELECT TABLE_NAME,DATA_LENGTH,INDEX_LENGTH FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() ORDER BY TABLE_NAME")->fetchAll(PDO::FETCH_ASSOC)];
    echo $variant." passed\n";
}
$output = ['PASS'=>true,'assertions'=>$checks,'database'=>$name,'synthetic_rows'=>$before,'variants'=>$results,
    'operational_schema_changed'=>false,'migration_created_or_applied'=>false];
file_put_contents($storage.'/academic-index-benchmark.json',json_encode($output,JSON_PRETTY_PRINT));
echo json_encode(['PASS'=>true,'assertions'=>$checks,'evidence'=>$storage.'/academic-index-benchmark.json']).PHP_EOL;
