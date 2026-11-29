<?php

namespace Tests\Feature;

use App\Services\GlobalGradeControl as Control;
use App\Services\GlobalGradeVisibility as GlobalPolicy;
use App\Services\StudentGradeVisibility;
use App\Services\StudentResultsVisibility;
use App\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

/** @runTestsInSeparateProcesses @preserveGlobalState disabled */
class GlobalGradeVisibilityFoundationTest extends TestCase
{
    private $service;
    private $migration;

    public function createApplication()
    {
        if (!getenv('ALADHAM_GRADE_VISIBILITY_DB')) return parent::createApplication();
        $name = getenv('ALADHAM_GRADE_VISIBILITY_DB'); $root = getenv('ALADHAM_TEST_STORAGE');
        if (!preg_match('/^aladham_grade_visibility_test_[a-f0-9]{16}$/D',$name)
            || !preg_match('/^aladham-gradebook-2a-[a-f0-9]{32}$/D',basename($root))
            || json_decode(file_get_contents($root.'/visibility-identity.json'),true) !== ['database'=>$name,'project'=>getcwd()]) throw new \RuntimeException('Unsafe global fixture.');
        $app = require getcwd().'/bootstrap/app.php'; $app->useStoragePath($root);
        $app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
        if (config('database.default') !== 'mysql' || DB::connection()->getDatabaseName() !== $name
            || !in_array(config('database.connections.mysql.host'),['127.0.0.1','localhost'],true)) throw new \RuntimeException('Global fixture target mismatch.');
        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::getDriverName() === 'sqlite') { $this->assertSame(':memory:',DB::connection()->getDatabaseName()); DB::statement('PRAGMA foreign_keys=ON'); }
        else $this->assertSame(getenv('ALADHAM_GRADE_VISIBILITY_DB'),DB::connection()->getDatabaseName());
        Schema::disableForeignKeyConstraints();
        foreach ([Control::STATES,Control::EVENTS,Control::OPERATIONS,'migrations','users'] as $table) Schema::dropIfExists($table);
        Schema::enableForeignKeyConstraints();
        Schema::create('users',function ($t) { $t->bigIncrements('id'); $t->string('type'); });
        foreach ([1=>2,2=>2,3=>0,4=>1,5=>6,6=>8] as $id=>$type) DB::table('users')->insert(['id'=>$id,'type'=>(string)$type]);
        require_once database_path('migrations/2026_11_27_000001_create_student_grade_global_foundation.php');
        $this->migration = new \CreateStudentGradeGlobalFoundation(); $this->migration->up();
        $this->service = app(Control::class);
        config(['student_results.global_control_mode'=>'legacy','student_results.student_pages_enabled'=>false]);
        $this->actingAs(User::findOrFail(1),'web');
    }

    private function uuid() { return (string)Str::uuid(); }
    private function policy(Request $request = null) { return app(GlobalPolicy::class)->decide($request ?: Request::create('/fixture')); }
    private function invalid(callable $call, $field)
    {
        try { $call(); $this->fail('Invalid operation accepted.'); }
        catch (\Illuminate\Validation\ValidationException $e) { $this->assertArrayHasKey($field,$e->errors()); }
    }
    private function initialize($enabled = false)
    {
        config(['student_results.student_pages_enabled'=>$enabled]);
        $result = $this->service->initializeFromCurrentConfig($enabled,$this->uuid());
        config(['student_results.global_control_mode'=>'database']);
        return $result;
    }

    public function test_legacy_mode_and_emergency_deny_do_not_query_new_storage()
    {
        $this->migration->down(); DB::enableQueryLog(); DB::flushQueryLog();
        foreach ([false,true] as $value) {
            config(['student_results.student_pages_enabled'=>$value]);
            $this->assertSame($value,app(StudentResultsVisibility::class)->enabled());
        }
        $this->assertCount(0,DB::getQueryLog());
        config(['student_results.global_control_mode'=>'database','student_results.student_pages_enabled'=>false]);
        $this->assertFalse($this->policy()->allowsGrades()); $this->assertCount(0,DB::getQueryLog());
        config(['student_results.student_pages_enabled'=>true]);
        $this->assertFalse($this->policy()->allowsGrades()); $this->assertSame('unavailable',$this->policy()->toArray()['reason']);
        config(['student_results.global_control_mode'=>'typo']); $this->assertFalse($this->policy()->allowsGrades());
    }

    public function test_initialization_captures_false_without_enabling_and_rollout_is_explicit()
    {
        $this->assertSame(0,DB::table(Control::STATES)->count());
        $this->invalid(function () { $this->service->initializeFromCurrentConfig(true,$this->uuid()); },'initialization');
        $result = $this->initialize(false); $this->assertSame(1,$result['state']['revision']);
        $this->assertFalse($result['state']['enabled']); $this->assertFalse($this->policy()->allowsGrades());
        config(['student_results.student_pages_enabled'=>true]); // Isolated cutover: stored DENY still wins.
        $this->assertFalse($this->policy()->allowsGrades());
        $this->service->setEnabled(true,1,$this->uuid()); $this->assertTrue($this->policy()->allowsGrades());
        config(['student_results.student_pages_enabled'=>false]); $this->assertFalse($this->policy()->allowsGrades());
        $this->assertTrue($this->service->stateForAdmin()['enabled']);
        $this->assertSame(2,DB::table(Control::EVENTS)->count());
    }

    public function test_initial_true_is_preserved_not_hardcoded_and_schema_never_auto_enables()
    {
        config(['student_results.student_pages_enabled'=>true]);
        $this->assertTrue($this->policy()->allowsGrades());
        config(['student_results.global_control_mode'=>'database']); $this->assertFalse($this->policy()->allowsGrades());
        config(['student_results.global_control_mode'=>'legacy']); $this->initialize(true);
        $this->assertTrue($this->policy()->allowsGrades());
        $this->assertTrue($this->service->state()['enabled']);
    }

    public function test_revision_noop_uuid_replay_and_actor_payload_conflicts()
    {
        $first = $this->initialize(true); $uuid = $this->uuid();
        $off = $this->service->setEnabled(false,1,$uuid); $this->assertSame(2,$off['state']['revision']);
        $this->assertTrue($this->service->setEnabled(false,1,strtoupper($uuid))['replayed']);
        $noop = $this->service->setEnabled(false,2,$this->uuid()); $this->assertFalse($noop['changed']);
        $this->assertSame(2,$noop['state']['revision']); $this->assertSame(2,DB::table(Control::EVENTS)->count());
        $this->invalid(function () { $this->service->setEnabled(true,1,$this->uuid()); },'revision');
        $this->invalid(function () use ($uuid) { $this->service->setEnabled(true,1,$uuid); },'operation');
        $this->actingAs(User::findOrFail(2));
        $this->invalid(function () use ($uuid) { $this->service->setEnabled(false,1,$uuid); },'operation');
        $this->service->setEnabled(true,2,$this->uuid()); $this->assertSame(3,$this->service->state()['revision']);
        $this->actingAs(User::findOrFail(1));
        $this->assertFalse($this->service->setEnabled(false,1,$uuid)['state']['enabled']);
        $this->assertTrue($this->service->state()['enabled']); // Replay returns history, not a false current-state claim.
    }

    public function test_authorization_uses_persisted_type_two_not_gate_permissions_or_cached_actor()
    {
        Gate::before(function () { return true; });
        foreach ([null,3,4,5,6] as $id) {
            if ($id) $this->actingAs(User::findOrFail($id)); else Auth::logout();
            try { $this->service->initializeFromCurrentConfig(false,$this->uuid()); $this->fail('Unauthorized actor accepted.'); }
            catch (\Illuminate\Auth\Access\AuthorizationException $e) { $this->assertSame(0,DB::table(Control::OPERATIONS)->count()); }
        }
        $this->actingAs(new User(['id'=>1,'type'=>2]));
        try { $this->service->stateForAdmin(); $this->fail('Transient actor accepted.'); } catch (\Illuminate\Auth\Access\AuthorizationException $e) { $this->assertTrue(true); }
        $this->actingAs(User::findOrFail(1)); DB::table('users')->where('id',1)->update(['type'=>'1']);
        try { $this->service->initializeFromCurrentConfig(false,$this->uuid()); $this->fail('Stale actor accepted.'); } catch (\Illuminate\Auth\Access\AuthorizationException $e) { $this->assertTrue(true); }
        $this->actingAs(User::findOrFail(2)); $this->initialize(false); $this->assertCount(1,$this->service->auditForAdmin());
    }

    public function test_invalid_inputs_and_inactive_backend_do_not_write_receipts()
    {
        $this->invalid(function () { $this->service->setEnabled(true,1,$this->uuid()); },'mode');
        foreach ([1,'false',null,[],new \stdClass()] as $value) $this->invalid(function () use ($value) { $this->service->initializeFromCurrentConfig($value,$this->uuid()); },'enabled');
        foreach ([-1,true,1.5,'01','4294967296'] as $value) $this->invalid(function () use ($value) { $this->service->setEnabled(false,$value,$this->uuid()); },'revision');
        $this->invalid(function () { $this->service->initializeFromCurrentConfig(false,'not-uuid'); },'operation');
        $this->invalid(function () { $this->service->initializeFromCurrentConfig(false,$this->uuid(),'bad source'); },'operation');
        $this->assertSame(0,DB::table(Control::OPERATIONS)->count());
    }

    public function test_request_only_memoization_transaction_bypass_and_write_invalidation()
    {
        $this->initialize(true); $request = Request::create('/'); $this->app->instance('request',$request);
        DB::enableQueryLog(); DB::flushQueryLog();
        foreach (range(1,20) as $i) $this->assertTrue(app(StudentResultsVisibility::class)->enabled());
        $this->assertCount(1,DB::getQueryLog());
        $this->service->setEnabled(false,1,$this->uuid()); $this->assertFalse($this->policy($request)->allowsGrades());
        $this->assertFalse($this->policy(Request::create('/fresh'))->allowsGrades());
        DB::beginTransaction();
        try {
            $this->service->setEnabled(true,2,$this->uuid());
            $tx = Request::create('/transaction'); DB::flushQueryLog();
            $this->assertTrue($this->policy($tx)->allowsGrades()); $this->assertTrue($this->policy($tx)->allowsGrades());
            $this->assertCount(2,DB::getQueryLog());
            $this->assertNull($tx->attributes->get(GlobalPolicy::CACHE_KEY));
        } finally { DB::rollBack(); }
        $this->assertFalse($this->policy($tx)->allowsGrades());
        config(['student_results.student_pages_enabled'=>false]); $this->assertFalse($this->policy($request)->allowsGrades());
    }

    public function test_invalid_storage_and_audit_receipt_anchors_fail_closed()
    {
        $this->initialize(true);
        $original = (array)DB::table(Control::STATES)->first();
        foreach ([['enabled'=>2],['revision'=>0],['updated_by'=>2],['updated_at'=>'2001-01-01 00:00:00']] as $changes) {
            DB::table(Control::STATES)->update($changes); $this->assertFalse($this->policy()->allowsGrades());
            DB::table(Control::STATES)->update($original); $this->assertTrue($this->policy()->allowsGrades());
        }
        DB::table(Control::OPERATIONS)->update(['result'=>'bad-json']); $this->assertFalse($this->policy()->allowsGrades());
        $this->app->bind(Control::class,function () { return new class extends Control { public function state(): array { throw new \RuntimeException('private SQL sentinel'); } }; });
        $this->assertFalse($this->policy()->allowsGrades());
    }

    public function test_failure_rolls_back_state_event_and_receipt_atomically()
    {
        $this->initialize(true); $before = $this->service->state();
        DB::listen(function ($query) { if (stripos($query->sql,'update')===0 && strpos($query->sql,Control::OPERATIONS)!==false) throw new \RuntimeException('Injected fixture failure'); });
        try { $this->service->setEnabled(false,1,$this->uuid()); $this->fail('Injected failure ignored.'); }
        catch (\RuntimeException $e) { $this->assertSame('Injected fixture failure',$e->getMessage()); }
        $this->assertSame($before,$this->service->state()); $this->assertSame(1,DB::table(Control::EVENTS)->count());
        $this->assertSame(1,DB::table(Control::OPERATIONS)->count());
    }

    public function test_old_valid_snapshot_cannot_override_a_newer_audited_deny()
    {
        $this->initialize(true); $old = (array)DB::table(Control::STATES)->first();
        $this->service->setEnabled(false,1,$this->uuid());
        DB::table(Control::STATES)->update($old);
        $this->assertFalse($this->policy()->allowsGrades());
        $this->assertSame('unavailable',$this->policy()->toArray()['reason']);
    }

    public function test_singleton_and_append_only_events_are_database_enforced()
    {
        $this->initialize(false); $state = (array)DB::table(Control::STATES)->first();
        foreach (['update','delete','singleton'] as $op) {
            try {
                if ($op==='update') DB::table(Control::EVENTS)->update(['source'=>'tampered']);
                elseif ($op==='delete') DB::table(Control::EVENTS)->delete();
                else DB::table(Control::STATES)->insert(array_merge($state,['id'=>2]));
                $this->fail('Database guard missing.');
            } catch (\Illuminate\Database\QueryException $e) { $this->assertTrue(true); }
        }
        $this->assertCount(1,$this->service->auditForAdmin());
        $this->assertFalse($this->service->state()['enabled']);
    }

    public function test_migration_empty_down_partial_refusal_registration_and_retained_rollback()
    {
        $this->migration->down();
        Schema::create(Control::STATES,function ($t) { $t->integer('sentinel'); }); DB::table(Control::STATES)->insert(['sentinel'=>42]);
        try { $this->migration->up(); $this->fail('Partial schema accepted.'); } catch (\RuntimeException $e) { $this->assertSame(42,(int)DB::table(Control::STATES)->value('sentinel')); }
        $this->assertFalse(Schema::hasTable(Control::OPERATIONS)); Schema::drop(Control::STATES);
        $path = 'database/migrations/2026_11_27_000001_create_student_grade_global_foundation.php';
        foreach ([1,2] as $i) $this->assertSame(0,\Illuminate\Support\Facades\Artisan::call('migrate',['--path'=>$path,'--force'=>true]));
        $this->assertSame(1,DB::table('migrations')->count());
        $this->assertSame(0,\Illuminate\Support\Facades\Artisan::call('migrate:rollback',['--path'=>$path,'--step'=>1,'--force'=>true]));
        foreach ([Control::STATES,Control::EVENTS,Control::OPERATIONS] as $table) $this->assertFalse(Schema::hasTable($table));
        $this->assertSame(0,\Illuminate\Support\Facades\Artisan::call('migrate',['--path'=>$path,'--force'=>true]));
        $this->initialize(false);
        try { $this->migration->down(); $this->fail('Retained audit destroyed.'); } catch (\RuntimeException $e) { $this->assertSame(1,DB::table(Control::EVENTS)->count()); }
    }

    public function test_mariadb_foreign_keys_legacy_parent_and_concurrent_admins()
    {
        if (DB::getDriverName()!=='mysql') $this->markTestSkipped('Disposable MariaDB verifies actual key types, legacy defaults and row locks.');
        $this->assertCount(5,DB::select("SELECT CONSTRAINT_NAME FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA=DATABASE() AND TABLE_NAME LIKE 'student_grade_global_%' AND DELETE_RULE='RESTRICT'"));
        $this->assertCount(4,DB::select("SELECT TRIGGER_NAME FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE() AND TRIGGER_NAME LIKE 'sgg_%'"));
        $this->migration->down(); $p=DB::connection()->getPdo(); $mode=$p->query('SELECT @@SESSION.sql_mode')->fetchColumn();
        try { $p->exec('SET SESSION sql_mode='.$p->quote(str_replace('NO_ZERO_DATE','',$mode))); $p->exec("ALTER TABLE users ADD legacy_updated_at TIMESTAMP NOT NULL DEFAULT '0000-00-00 00:00:00'"); }
        finally { $p->exec('SET SESSION sql_mode='.$p->quote($mode)); }
        $schema=$p->query('SHOW CREATE TABLE users')->fetch(\PDO::FETCH_NUM)[1]; $this->migration->up();
        $this->assertSame($schema,$p->query('SHOW CREATE TABLE users')->fetch(\PDO::FETCH_NUM)[1]);
        $this->assertSame($mode,$p->query('SELECT @@SESSION.sql_mode')->fetchColumn());
        $this->initialize(false); config(['student_results.student_pages_enabled'=>true]);
        foreach ([false,true] as $sameOperation) $this->concurrentGlobalChanges($sameOperation);
    }

    public function test_cached_rollout_and_emergency_configuration_win_over_changed_process_environment()
    {
        $this->initialize(false);
        $cache = storage_path('framework/cache/global-grade-fixture.php');
        $oldCache = getenv('APP_CONFIG_CACHE'); $oldMode = getenv('STUDENT_RESULTS_GLOBAL_MODE'); $oldFlag = getenv('STUDENT_RESULTS_PAGES_ENABLED');
        try {
            putenv('APP_CONFIG_CACHE='.$cache); $_ENV['APP_CONFIG_CACHE']=$cache; $_SERVER['APP_CONFIG_CACHE']=$cache;
            putenv('STUDENT_RESULTS_GLOBAL_MODE=legacy'); putenv('STUDENT_RESULTS_PAGES_ENABLED=true');
            $settings = config()->all();
            $settings['student_results']['global_control_mode']='database'; $settings['student_results']['student_pages_enabled']=false;
            file_put_contents($cache,'<?php return '.var_export($settings,true).';');
            $app = new \Illuminate\Foundation\Application(base_path()); $app->addAbsoluteCachePathPrefix(substr($cache,0,3));
            (new \Illuminate\Foundation\Bootstrap\LoadConfiguration())->bootstrap($app);
            $this->assertTrue($app->configurationIsCached());
            $this->assertSame('database',$app['config']->get('student_results.global_control_mode'));
            $this->assertFalse($app['config']->get('student_results.student_pages_enabled'));
            config(['student_results'=>$app['config']->get('student_results')]);
            $this->assertFalse($this->policy()->allowsGrades());
            $this->assertSame('emergency_denied',$this->policy()->toArray()['reason']);
        } finally {
            if (is_file($cache)) unlink($cache);
            foreach (['APP_CONFIG_CACHE'=>$oldCache,'STUDENT_RESULTS_GLOBAL_MODE'=>$oldMode,'STUDENT_RESULTS_PAGES_ENABLED'=>$oldFlag] as $key=>$value) putenv($value===false?$key:$key.'='.$value);
            unset($_ENV['APP_CONFIG_CACHE'],$_SERVER['APP_CONFIG_CACHE']);
        }
    }

    private function concurrentGlobalChanges($sameOperation)
    {
        $state=$this->service->state(); $root=storage_path(); $barrier=bin2hex(random_bytes(16)); $workers=[]; $uuid=$this->uuid();
        $events=DB::table(Control::EVENTS)->count(); DB::beginTransaction(); DB::table(Control::STATES)->where('id',1)->lockForUpdate()->first();
        try {
            foreach ([0,1] as $i) {
                $operation=$sameOperation?$uuid:$this->uuid(); $actor=$sameOperation?1:$i+1;
                $p=proc_open([PHP_BINARY,base_path('tests/Integration/global-grade-visibility-worker.php'),$root,$barrier.'-'.$i,(string)$actor,(string)$state['revision'],$state['enabled']?'0':'1',$operation],
                    [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,base_path());
                if(!is_resource($p))throw new \RuntimeException('Worker launch failed.'); fclose($pipes[0]); $workers[]=[$p,$pipes];
            }
            $wait=function($suffix)use($root,$barrier){$until=microtime(true)+20;foreach([0,1]as$i){$file=$root.'/'.$barrier.'-'.$i.'.'.$suffix;
                while(!is_file($file)){if(microtime(true)>$until)throw new \RuntimeException('Global worker barrier timeout');usleep(20000);clearstatcache(true,$file);}}};
            $wait('ready');file_put_contents($root.'/'.$barrier.'.start','1');$wait('entered');usleep(200000);DB::commit();$results=[];
            foreach($workers as[$p,$pipes]){$out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);
                $this->assertSame(0,proc_close($p),$err);$this->assertSame('',$err);$results[]=json_decode($out,true);}
            $statuses=array_column($results,'status');sort($statuses);$this->assertSame($sameOperation?['ok','ok']:['conflict','ok'],$statuses);
            if($sameOperation){$replays=array_column($results,'replayed');sort($replays);$this->assertSame([false,true],$replays);}
            $this->assertSame($events+1,DB::table(Control::EVENTS)->count());$this->assertSame($state['revision']+1,$this->service->state()['revision']);
        }finally{if(DB::transactionLevel())DB::rollBack();foreach($workers as[$p,$pipes])if(is_resource($p)){if(proc_get_status($p)['running'])proc_terminate($p);foreach($pipes as$pipe)if(is_resource($pipe))fclose($pipe);proc_close($p);}}
    }
}
