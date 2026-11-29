<?php

namespace Tests\Feature;

use App\Services\StudentGradeRestrictionService as Restrictions;
use App\Services\StudentGradeVisibility;
use App\Services\StudentResultsVisibility;
use App\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** @runTestsInSeparateProcesses @preserveGlobalState disabled */
class StudentGradeVisibilityFoundationTest extends TestCase
{
    private $service;
    private $migration;

    public function createApplication()
    {
        if (!getenv('ALADHAM_GRADE_VISIBILITY_DB')) return parent::createApplication();
        $name = getenv('ALADHAM_GRADE_VISIBILITY_DB');
        $root = getenv('ALADHAM_TEST_STORAGE');
        if (!preg_match('/^aladham_grade_visibility_test_[a-f0-9]{16}$/D', $name)
            || !preg_match('/^aladham-gradebook-2a-[a-f0-9]{32}$/D', basename($root))
            || !is_file($root.'/visibility-identity.json')) throw new \RuntimeException('Invalid disposable visibility fixture.');
        $app = require getcwd().'/bootstrap/app.php';
        $app->useStoragePath($root);
        $app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
        if (config('database.default') !== 'mysql' || DB::selectOne('SELECT DATABASE() AS db')->db !== $name
            || !in_array(config('database.connections.mysql.host'), ['127.0.0.1','localhost'], true)
            || json_decode(file_get_contents($root.'/visibility-identity.json'), true)['database'] !== $name) throw new \RuntimeException('Disposable database mismatch.');
        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::getDriverName() === 'sqlite') {
            $this->assertSame(':memory:', DB::connection()->getDatabaseName());
            DB::statement('PRAGMA foreign_keys=ON');
        } else {
            $this->assertSame(getenv('ALADHAM_GRADE_VISIBILITY_DB'), DB::connection()->getDatabaseName());
        }
        require_once database_path('migrations/2026_11_26_000001_create_student_grade_visibility_foundation.php');
        // These are tiny owned fixture tables only; operational connections fail the guard above.
        foreach ([Restrictions::EVENTS, Restrictions::STATES, Restrictions::OPERATIONS, 'exam_result2', 'students_marks',
            'student_academic_visit_records', 'invoices', 'room_student', 'migrations', 'users', 'students'] as $table) Schema::dropIfExists($table);
        Schema::create('students', function ($t) { $t->integer('id')->primary(); $t->string('lifecycle_status')->default('active'); });
        Schema::create('users', function ($t) { $t->bigIncrements('id'); $t->string('type'); });
        Schema::create('room_student', function ($t) { $t->integer('student_id'); $t->integer('year_id'); $t->integer('room_id'); });
        foreach (['exam_result2','students_marks','student_academic_visit_records','invoices'] as $table) {
            Schema::create($table, function ($t) { $t->integer('id')->primary(); $t->string('value'); });
            DB::table($table)->insert(['id'=>1,'value'=>'untouched-zero-0']);
        }
        DB::table('students')->insert([['id'=>11],['id'=>12],['id'=>13]]);
        foreach ([1=>2,2=>2,3=>1,4=>0,5=>6,6=>8] as $id=>$type) DB::table('users')->insert(['id'=>$id,'type'=>(string) $type]);
        $this->migration = new \CreateStudentGradeVisibilityFoundation();
        $this->migration->up();
        $this->service = app(Restrictions::class);
        $this->actingAs(User::findOrFail(1), 'web');
        config(['student_results.student_pages_enabled'=>true]);
    }

    private function uuid() { return (string) Str::uuid(); }
    private function decision($id, Request $request = null) { return app(StudentGradeVisibility::class)->decide($id, $request ?: Request::create('/fixture')); }
    private function invalid(callable $operation, $field)
    {
        try { $operation(); $this->fail('Invalid change accepted'); }
        catch (ValidationException $e) { $this->assertArrayHasKey($field, $e->errors()); }
    }

    public function test_transitions_and_noops_preserve_exact_events_and_actors()
    {
        $this->assertSame(['student_id'=>11,'restricted'=>false,'revision'=>0], $this->service->state(11));
        $this->service->restrict(11,0,$this->uuid());
        $this->service->restrict(11,1,$this->uuid());
        $this->actingAs(User::findOrFail(2));
        $this->service->unrestrict(11,1,$this->uuid());
        $this->service->unrestrict(11,2,$this->uuid());
        $events=DB::table(Restrictions::EVENTS)->orderBy('id')->get();
        $this->assertCount(2,$events);
        $this->assertEquals([1,2],$events->pluck('actor_id')->all());
        $this->assertEquals([0,1],$events->pluck('previous_restricted')->all());
        $this->assertEquals([1,0],$events->pluck('new_restricted')->all());
        $this->assertEquals([0,1],$events->pluck('previous_revision')->all());
        $this->assertEquals([1,2],$events->pluck('new_revision')->all());
        $this->assertSame(4,DB::table(Restrictions::OPERATIONS)->count());
        $this->assertEquals(2,DB::table(Restrictions::STATES)->value('updated_by'));
        $this->assertFalse($this->service->state(11)['restricted']);
    }

    public function test_all_four_combinations_absence_and_existing_global_contract()
    {
        $this->service->restrict(11,0,$this->uuid());
        foreach ([false,true] as $global) {
            config(['student_results.student_pages_enabled'=>$global]);
            foreach ([11=>true,12=>false] as $id=>$individual) {
                $decision=$this->decision($id);
                $this->assertSame($global && !$individual,$decision->allowsGrades());
                $this->assertSame(!$global?'global_blocked':($individual?'individual_blocked':'allowed'),$decision->reason());
                $this->assertSame(['allowed','reason'],array_keys($decision->toArray()));
            }
        }
        // Phase A intentionally has no call sites: legacy global publication remains unchanged.
        $this->assertTrue(app(StudentResultsVisibility::class)->published((object)['status'=>1,'show_result'=>1,'result'=>0]));
        $this->assertFalse(app(StudentResultsVisibility::class)->published((object)['status'=>1,'show_result'=>0]));
    }

    public function test_request_cache_query_budget_new_requests_and_global_short_circuit()
    {
        $request=Request::create('/fixture');app()->instance('request',$request);
        DB::enableQueryLog();DB::flushQueryLog();
        foreach(range(1,10)as$i)$this->assertTrue($this->decision(11,$request)->allowsGrades());
        $this->assertCount(1,DB::getQueryLog());
        $this->service->restrict(11,0,$this->uuid());
        $this->assertFalse($this->decision(11,$request)->allowsGrades());
        DB::flushQueryLog();$this->assertFalse($this->decision(11,Request::create('/next'))->allowsGrades());
        $this->assertCount(1,DB::getQueryLog());
        Schema::drop(Restrictions::STATES);
        config(['student_results.student_pages_enabled'=>false]);DB::flushQueryLog();
        foreach(range(1,10)as$i)$this->assertSame('global_blocked',$this->decision(11)->reason());
        $this->assertFalse(app(StudentResultsVisibility::class)->enabled());
        $this->assertCount(0,DB::getQueryLog());DB::disableQueryLog();
    }

    public function test_missing_table_query_error_and_corrupt_state_never_allow()
    {
        Schema::drop(Restrictions::STATES);
        $this->assertSame('unavailable',$this->decision(11)->reason());
        try{$this->service->state(11);$this->fail('Missing table was treated as no row');}catch(\Illuminate\Database\QueryException $e){$this->assertNotNull($e);}
        try{$this->service->restrict(11,0,$this->uuid());$this->fail('Missing table mutation succeeded');}catch(\Illuminate\Database\QueryException $e){$this->assertSame(0,DB::table(Restrictions::OPERATIONS)->count());}
        $mock=\Mockery::mock(Restrictions::class);$mock->shouldReceive('state')->once()->andThrow(new \RuntimeException('private SQL details'));
        $policy=new StudentGradeVisibility(app(StudentResultsVisibility::class),$mock);$request=Request::create('/error');
        $this->assertSame(['allowed'=>false,'reason'=>'unavailable'],$policy->decide(11,$request)->toArray());
        $this->assertFalse($policy->decide(11,$request)->allowsGrades());
    }

    public function test_invalid_targets_and_revisions_are_atomic()
    {
        foreach ([null,0,-1,true,1.2,[], '1e1','011','2147483648',999] as $id) $this->invalid(function()use($id){$this->service->restrict($id,0,$this->uuid());},'student_ids');
        foreach ([[11,11],[],range(1,201),[11,999]] as $ids) $this->invalid(function()use($ids){$this->service->setForStudents($ids,true,array_fill_keys($ids,0),$this->uuid());},'student_ids');
        foreach ([[],[11=>-1],[11=>'x'],[11=>false],[11=>0,12=>0]] as $revs) $this->invalid(function()use($revs){$this->service->setForStudents([11],true,$revs,$this->uuid());},'revision');
        $this->invalid(function(){$this->service->setForStudents([11],'false',[11=>0],$this->uuid());},'restricted');
        $this->invalid(function(){$this->service->restrict(11,0,'invalid');},'operation');
        $this->invalid(function(){$this->service->restrict(11,0,$this->uuid(),'unsafe source');},'operation');
        $this->assertSame(0,DB::table(Restrictions::EVENTS)->count());$this->assertSame(0,DB::table(Restrictions::OPERATIONS)->count());
        $this->assertSame('invalid_student',$this->decision(999)->reason());
    }

    public function test_unauthorized_missing_and_persisted_role_changed_actors_are_rejected()
    {
        foreach ([null,3,4,5,6] as $actor) {
            if($actor)$this->actingAs(User::findOrFail($actor));else Auth::logout();
            try{$this->service->restrict(11,0,$this->uuid());$this->fail('Unauthorized actor accepted');}
            catch(\Illuminate\Auth\Access\AuthorizationException $e){$this->assertNotNull($e);}
        }
        $this->actingAs(User::findOrFail(1));DB::table('users')->where('id',1)->update(['type'=>'1']);
        try{$this->service->restrict(11,0,$this->uuid());$this->fail('Stale Admin role accepted');}
        catch(\Illuminate\Auth\Access\AuthorizationException $e){$this->assertSame(0,DB::table(Restrictions::OPERATIONS)->count());}
        DB::table('users')->where('id',1)->delete();
        try{$this->service->restrict(11,0,$this->uuid());$this->fail('Deleted Admin accepted');}
        catch(\Illuminate\Auth\Access\AuthorizationException $e){$this->assertSame(0,DB::table(Restrictions::EVENTS)->count());}
    }

    public function test_stale_updates_and_retry_after_intervening_action_do_not_overwrite()
    {
        $op=$this->uuid();$first=$this->service->restrict(11,0,$op,'test');
        $this->assertTrue($this->service->restrict(11,0,$op,'test')['replayed']);
        $this->invalid(function(){$this->service->unrestrict(11,0,$this->uuid());},'revision');
        $this->service->unrestrict(11,1,$this->uuid());
        $this->assertSame($first['states'],$this->service->restrict(11,0,$op,'test')['states']);
        $this->assertFalse($this->service->state(11)['restricted']);
        $this->invalid(function()use($op){$this->service->restrict(12,0,$op,'test');},'operation');
        $this->invalid(function()use($op){$this->service->restrict(11,0,$op,'changed');},'operation');
        $this->actingAs(User::findOrFail(2));$this->invalid(function()use($op){$this->service->restrict(11,0,$op,'test');},'operation');
        $noop=$this->uuid();$this->service->unrestrict(12,0,$noop);
        $this->service->restrict(12,0,$this->uuid());$this->service->unrestrict(12,0,$noop);
        $this->assertTrue($this->service->state(12)['restricted']);
        $this->assertSame(3,DB::table(Restrictions::EVENTS)->count());
    }

    public function test_batch_failure_rolls_back_prior_students_state_events_and_receipt()
    {
        $sql=DB::getDriverName()==='mysql'
            ? "CREATE TRIGGER sgv_fixture_fail BEFORE INSERT ON ".Restrictions::EVENTS." FOR EACH ROW BEGIN IF NEW.student_id=12 THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='isolated failure'; END IF; END"
            : "CREATE TRIGGER sgv_fixture_fail BEFORE INSERT ON ".Restrictions::EVENTS." WHEN NEW.student_id=12 BEGIN SELECT RAISE(ABORT,'isolated failure'); END";
        DB::unprepared($sql);$op=$this->uuid();
        try{$this->service->setForStudents([12,11],true,[11=>0,12=>0],$op);$this->fail('Injected failure succeeded');}
        catch(\Illuminate\Database\QueryException $e){foreach([Restrictions::STATES,Restrictions::EVENTS,Restrictions::OPERATIONS]as$t)$this->assertSame(0,DB::table($t)->count());}
        DB::unprepared('DROP TRIGGER sgv_fixture_fail');
        $r=$this->service->setForStudents([12,11],true,[12=>0,11=>0],$op);$this->assertEquals([11,12],array_column($r['states'],'student_id'));
        $this->assertCount(2,DB::table(Restrictions::EVENTS)->get());
    }

    public function test_context_changes_and_earned_data_are_unaffected()
    {
        $before=[];foreach(['exam_result2','students_marks','student_academic_visit_records','invoices']as$t)$before[$t]=DB::table($t)->get()->toJson();
        $this->service->restrict(11,0,$this->uuid());
        foreach([[6,130],[6,131],[6,130],[7,130]]as[$year,$room]){
            DB::table('room_student')->delete();DB::table('room_student')->insert(['student_id'=>11,'year_id'=>$year,'room_id'=>$room]);
            $this->assertFalse($this->decision(11)->allowsGrades());
        }
        DB::table('students')->where('id',11)->update(['lifecycle_status'=>'archived']);
        $this->assertTrue($this->service->state(11)['restricted']);
        DB::table('students')->where('id',11)->update(['lifecycle_status'=>'active']);
        $this->assertTrue($this->service->state(11)['restricted']);
        foreach($before as$t=>$bytes)$this->assertSame($bytes,DB::table($t)->get()->toJson());
        $this->assertSame(1,DB::table(Restrictions::EVENTS)->count());
    }

    public function test_migration_empty_rollback_and_populated_refusal_and_fk_retention()
    {
        $this->migration->down();foreach([Restrictions::STATES,Restrictions::EVENTS,Restrictions::OPERATIONS]as$t)$this->assertFalse(Schema::hasTable($t));
        $this->migration->up();
        try{$this->migration->up();$this->fail('Blind migration rerun accepted');}catch(\RuntimeException $e){$this->assertNotEmpty($e->getMessage());}
        $this->service->restrict(11,0,$this->uuid());$this->service->unrestrict(11,1,$this->uuid());
        try{$this->migration->down();$this->fail('Populated rollback destroyed audit');}catch(\RuntimeException $e){$this->assertSame(2,DB::table(Restrictions::EVENTS)->count());}
        foreach([['users',1],['students',11]]as[$table,$id]){
            try{DB::table($table)->where('id',$id)->delete();$this->fail('Retained actor/student deleted');}
            catch(\Illuminate\Database\QueryException $e){$this->assertTrue(DB::table($table)->where('id',$id)->exists());}
        }
    }

    public function test_corrupted_state_denies_and_uncommitted_reads_are_not_cached()
    {
        DB::table(Restrictions::STATES)->insert(['student_id'=>11,'restricted'=>2,'revision'=>1,'updated_by'=>1,'created_at'=>now(),'updated_at'=>now()]);
        $this->assertSame('unavailable',$this->decision(11)->reason());
        DB::table(Restrictions::STATES)->where('student_id',11)->update(['restricted'=>0]);
        $request=Request::create('/transaction');DB::beginTransaction();
        DB::table(Restrictions::STATES)->where('student_id',11)->update(['restricted'=>1]);
        $this->assertFalse($this->decision(11,$request)->allowsGrades());DB::rollBack();
        $this->assertTrue($this->decision(11,$request)->allowsGrades());
        $this->assertFalse($this->decision('invalid')->allowsGrades());
    }

    public function test_migration_registration_repeat_and_partial_schema_refusal()
    {
        $this->migration->down();
        Schema::create(Restrictions::STATES,function($t){$t->integer('student_id')->primary();});
        try{$this->migration->up();$this->fail('Partial schema accepted');}catch(\RuntimeException $e){$this->assertFalse(Schema::hasTable(Restrictions::OPERATIONS));}
        Schema::drop(Restrictions::STATES);
        $path='database/migrations/2026_11_26_000001_create_student_grade_visibility_foundation.php';
        foreach(range(1,2)as$i)$this->assertSame(0,\Illuminate\Support\Facades\Artisan::call('migrate',['--path'=>$path,'--force'=>true]));
        $this->assertSame(1,DB::table('migrations')->count());
        // No-op receipts are retained history too, even without a state/event row.
        $this->service->unrestrict(11,0,$this->uuid());
        try{$this->migration->down();$this->fail('No-op receipt dropped');}catch(\RuntimeException $e){$this->assertTrue(Schema::hasTable(Restrictions::OPERATIONS));}
    }

    public function test_mariadb_key_types_and_foreign_keys_match_actual_parents()
    {
        if(DB::getDriverName()!=='mysql')$this->markTestSkipped('Real signed/unsigned metadata is verified on disposable MariaDB.');
        $rows=DB::select("SELECT TABLE_NAME,COLUMN_NAME,DATA_TYPE,COLUMN_TYPE FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('students','users','".Restrictions::STATES."','".Restrictions::EVENTS."') AND COLUMN_NAME IN ('id','student_id','updated_by','actor_id')");
        foreach($rows as$row){
            if($row->COLUMN_NAME==='student_id' || ($row->TABLE_NAME==='students' && $row->COLUMN_NAME==='id')){
                $this->assertSame('int',$row->DATA_TYPE);$this->assertStringNotContainsString('unsigned',$row->COLUMN_TYPE);
            }else{$this->assertSame('bigint',$row->DATA_TYPE);$this->assertStringContainsString('unsigned',$row->COLUMN_TYPE);}
        }
        $this->assertCount(6,DB::select("SELECT CONSTRAINT_NAME FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA=DATABASE() AND TABLE_NAME LIKE 'student_grade_visibility_%' AND DELETE_RULE='RESTRICT'"));
        $this->migration->down();DB::statement('ALTER TABLE students MODIFY id INT UNSIGNED NOT NULL');
        try{$this->migration->up();$this->fail('Incompatible parent type accepted');}
        catch(\RuntimeException $e){$this->assertFalse(Schema::hasTable(Restrictions::OPERATIONS));}
    }

    public function test_real_concurrent_admins_and_identical_retries_serialize_safely()
    {
        if(DB::getDriverName()!=='mysql')$this->markTestSkipped('Row-lock concurrency requires disposable MariaDB.');
        foreach([[11,false],[12,true]]as[$student,$sameOperation]){
            $root=storage_path();$barrier=bin2hex(random_bytes(16));$workers=[];$op=$this->uuid();
            DB::beginTransaction();DB::table('students')->where('id',$student)->lockForUpdate()->first();
            try{
                foreach([0,1]as$i){
                    $operation=$sameOperation?$op:$this->uuid();$actor=$sameOperation?1:$i+1;
                    $p=proc_open([PHP_BINARY,base_path('tests/Integration/student-grade-visibility-worker.php'),$root,$barrier.'-'.$i,(string)$actor,(string)$student,$operation],
                        [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,base_path());
                    if(!is_resource($p))throw new \RuntimeException('Cannot start fixture worker.');fclose($pipes[0]);$workers[]=[$p,$pipes];
                }
                $wait=function($suffix)use($root,$barrier){$until=microtime(true)+15;foreach([0,1]as$i){$p=$root.'/'.$barrier.'-'.$i.'.'.$suffix;
                    while(!is_file($p)){if(microtime(true)>$until)throw new \RuntimeException('Fixture barrier timeout: '.$suffix);usleep(20000);clearstatcache(true,$p);}}};
                $wait('ready');file_put_contents($root.'/'.$barrier.'.start','1');$wait('entered');usleep(200000);
                foreach($workers as[$p,$pipes])$this->assertTrue(proc_get_status($p)['running'],'Worker remains blocked by the held student/actor lock.');
                DB::commit();$results=[];
                foreach($workers as[$p,$pipes]){$out=stream_get_contents($pipes[1]);$error=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);
                    $this->assertSame(0,proc_close($p),$error);$this->assertSame('',$error);$results[]=json_decode($out,true);}
                $statuses=array_column($results,'status');sort($statuses);
                $this->assertSame($sameOperation?['ok','ok']:['conflict','ok'],$statuses);
                if($sameOperation){$replayed=array_column($results,'replayed');sort($replayed);$this->assertSame([false,true],$replayed);}
                $this->assertSame(1,DB::table(Restrictions::EVENTS)->where('student_id',$student)->count());
                $this->assertSame(1,$this->service->state($student)['revision']);
            }finally{
                if(DB::transactionLevel())DB::rollBack();
                foreach($workers as[$p,$pipes])if(is_resource($p)){if(proc_get_status($p)['running'])proc_terminate($p);foreach($pipes as$pipe)if(is_resource($pipe))fclose($pipe);proc_close($p);}
            }
        }
    }
}
