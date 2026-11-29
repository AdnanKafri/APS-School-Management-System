<?php

namespace Tests\Feature;

use App\Services\StudentGradeRestrictionService as Restrictions;
use App\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Str;
use Tests\TestCase;

/** @runTestsInSeparateProcesses @preserveGlobalState disabled */
class StudentGradeRestrictionAdminTest extends TestCase
{
    use \Tests\Concerns\GlobalGradeVisibilityAdminChecks;
    private $url = '/SMT/admin/student-grade-restrictions';

    public function createApplication()
    {
        if (!getenv('ALADHAM_GRADE_VISIBILITY_DB')) return parent::createApplication();
        $name = getenv('ALADHAM_GRADE_VISIBILITY_DB'); $root = getenv('ALADHAM_TEST_STORAGE');
        $identity = json_decode(file_get_contents($root.'/visibility-identity.json'), true);
        if (!preg_match('/^aladham_grade_visibility_test_[a-f0-9]{16}$/D', $name)
            || !preg_match('/^aladham-gradebook-2a-[a-f0-9]{32}$/D', basename($root))
            || ($identity['database'] ?? '') !== $name || realpath($identity['project'] ?? '') !== realpath(getcwd())) throw new \RuntimeException('Invalid disposable Admin fixture.');
        $app = require getcwd().'/bootstrap/app.php'; $app->useStoragePath($root);
        $app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
        if (DB::getDriverName() !== 'mysql' || DB::selectOne('SELECT DATABASE() AS db')->db !== $name
            || !in_array(config('database.connections.mysql.host'), ['127.0.0.1','localhost'], true)) throw new \RuntimeException('Disposable database mismatch.');
        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::getDriverName() === 'sqlite') $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        else {
            $this->assertSame(getenv('ALADHAM_GRADE_VISIBILITY_DB'), DB::connection()->getDatabaseName());
            Schema::disableForeignKeyConstraints();
            foreach (DB::select('SHOW TABLES') as $table) Schema::drop(array_values((array) $table)[0]);
            Schema::enableForeignKeyConstraints();
        }
        config(['app.debug'=>false,'student_results.student_pages_enabled'=>true]);
        foreach (json_decode(file_get_contents(__DIR__.'/../Fixtures/gradebook-schema.json'), true) as $table=>$columns) {
            Schema::create($table, function ($t) use ($table,$columns) {
                foreach ($columns as $column) {
                    if ($column['name'] === 'id') { if ($table === 'users') $t->bigIncrements('id'); else $t->integer('id', true); }
                    elseif (preg_match('/^(tiny|small|medium|big)?int/', $column['type'])) $t->integer($column['name'])->nullable();
                    else $t->text($column['name'])->nullable();
                }
            });
        }
        Schema::create('school_data', function ($t) { $t->increments('id'); $t->text('name'); $t->text('name_en'); });
        Schema::create('invoices', function ($t) { $t->increments('id'); $t->integer('student_id'); $t->decimal('paid',12,2)->default(0); });
        DB::table('school_data')->insert(['name'=>'مدرسة الاختبار','name_en'=>'Fixture School']);
        DB::table('years')->insert([['id'=>5,'name'=>'2025/2026','current_year'=>0],['id'=>6,'name'=>'2026/2027','current_year'=>1],['id'=>7,'name'=>'2027/2028','current_year'=>0]]);
        DB::table('term_years')->insert(['id'=>20,'year_id'=>6,'current_term'=>1,'term'=>'الفصل الأول','type'=>1]);
        DB::table('classes')->insert([['id'=>2,'name'=>'الصف الثاني'],['id'=>3,'name'=>'الصف الثالث'],['id'=>4,'name'=>'بلا شعب']]);
        foreach ([[132,2,6],[133,3,6],[93,2,5],[232,3,7]] as [$id,$class,$year]) DB::table('rooms')->insert(['id'=>$id,'class_id'=>$class,'year_id'=>$year,'name'=>'شعبة '.$id]);
        foreach ([41,42,43,44] as $id) DB::table('students')->insert(['id'=>$id,'first_name'=>$id === 41 ? 'عبداللطيف عبدالله' : 'طالب '.$id,
            'last_name'=>$id === 41 ? 'الحمداني العنزي' : 'اختبار', 'first_name_en'=>'Student '.$id,'last_name_en'=>'Fixture',
            'public_record_number'=>$id === 41 ? '233-3' : 'school-'.$id, 'lifecycle_status'=>$id === 43 ? 'archived' : 'active']);
        foreach ([[41,132,6],[41,132,6],[41,232,7],[42,133,6],[44,93,5]] as [$student,$room,$year]) DB::table('room_student')->insert(['student_id'=>$student,'room_id'=>$room,'year_id'=>$year]);
        DB::table('student_academic_placements')->insert(['id'=>1,'student_id'=>41,'room_id'=>132,'class_id'=>2,'year_id'=>6,'status'=>'active','effective_from'=>'2020-01-01']);
        foreach ([[1,2,null],[2,2,null],[3,0,41],[4,1,null]] as [$id,$type,$student]) DB::table('users')->insert(['id'=>$id,'type'=>(string)$type,'student_id'=>$student,'name'=>'Fixture actor '.$id]);
        DB::table('lessons')->insert(['id'=>409,'class_id'=>2,'name'=>'Fixture subject','max_mark'=>100]);
        DB::table('exams2')->insert(['id'=>501,'class_id'=>2,'room_id'=>132,'lesson_id'=>409,'term_id'=>20,'type'=>2,'name'=>'Fixture assessment','mark'=>100,'is_file'=>1]);
        DB::table('exam_result2')->insert(['id'=>1,'exam_id'=>501,'user_id'=>41,'class_id'=>2,'room_id'=>132,'lesson_id'=>409,'term_id'=>20,'type'=>2,'result'=>'73.25','status'=>1,'show_result'=>1]);
        foreach (['students_marks','report_cards','invoices'] as $table) DB::table($table)->insert(['id'=>1,'student_id'=>41]);
        require_once database_path('migrations/2026_11_26_000001_create_student_grade_visibility_foundation.php');
        (new \CreateStudentGradeVisibilityFoundation())->up();
        $this->actingAs(User::findOrFail(1));
    }

    private function payload(array $ids = [41], $restricted = true, array $revisions = null, $operation = null)
    {
        return ['student_ids'=>$ids,'restricted'=>$restricted,'expected_revisions'=>$revisions ?? array_fill_keys($ids,0),'operation_id'=>$operation ?: (string) Str::uuid()];
    }

    public function test_c_real_v2_layout_search_identity_and_enrollment_filters()
    {
        $page = $this->get($this->url)->assertOk()->assertViewIs('admin.student_grade_restrictions.index')
            ->assertSee('إدارة حجب العلامات')->assertSee('sgv-select-visible')->assertSee('v2-sidebar');
        $this->assertSame(2,$page->viewData('students')->total());
        $page->assertDontSee(__('student_grade_visibility.no_enrollment'));
        foreach (['عبداللطيف الحمداني','233-3','41','Student 41'] as $search) {
            $r = $this->get($this->url.'?'.http_build_query(['search'=>$search]))->assertOk();
            $this->assertEquals([41], $r->viewData('students')->pluck('id')->all());
        }
        foreach (['school-43','school-44','44'] as $search) {
            $this->assertCount(0,$this->get($this->url.'?'.http_build_query(['search'=>$search]))->assertOk()->viewData('students'));
        }
        $this->assertSame(0,$this->get($this->url.'?search=%25')->assertOk()->viewData('students')->total());
        $this->assertEquals([41],$this->get($this->url.'?class_id=2&room_id=132')->assertOk()->viewData('students')->pluck('id')->all());
        $this->assertEquals([41],$this->get($this->url.'?year_id=5&class_id=2')->assertOk()->viewData('students')->pluck('id')->all());
        $this->assertEquals([42],$this->get($this->url.'?class_id=3')->assertOk()->viewData('students')->pluck('id')->all());
        $this->getJson($this->url.'/sections?class_id=2')->assertOk()->assertJsonPath('sections.0.id',132)->assertJsonCount(1,'sections');
        $this->getJson($this->url.'/sections?class_id=4')->assertOk()->assertJsonCount(0,'sections');
        $this->getJson($this->url.'/sections?class_id=2&year_id=5')->assertOk()->assertJsonPath('sections.0.id',132);
        foreach (['class_id=999','class_id=2&room_id=133','class_id=2&room_id=93'] as $query) $this->getJson($this->url.'?'.$query)->assertStatus(422)->assertDontSee('The selected');
    }

    public function test_c_every_endpoint_requires_a_persisted_type_two_admin()
    {
        foreach ([null,0,1,3,4,5,6,7,8] as $type) {
            Auth::logout();
            if ($type !== null) {
                $id = DB::table('users')->insertGetId(['type'=>(string)$type,'name'=>'Wrong role']);
                $this->actingAs(User::find($id));
            }
            foreach ([$this->url,$this->url.'/sections?class_id=2',$this->url.'/41/history'] as $path) {
                $r = $this->getJson($path); $this->assertContains($r->status(),[302,401,403]);
                $r->assertDontSee('sgv-student')->assertDontSee('Fixture actor 1');
            }
            $r = $this->postJson($this->url,$this->payload()); $this->assertContains($r->status(),[302,401,403]);
        }
        $this->assertSame(0,DB::table(Restrictions::OPERATIONS)->count());
        $this->actingAs(User::find(1)); DB::table('users')->where('id',1)->update(['type'=>'1']);
        $this->getJson($this->url)->assertForbidden(); $this->postJson($this->url,$this->payload())->assertForbidden();
        $this->getJson($this->url.'/41/history')->assertForbidden();
        DB::table('users')->where('id',1)->delete();
        $this->getJson($this->url)->assertForbidden();
    }

    public function test_c_atomic_changes_audit_noop_and_preserved_school_records()
    {
        $tables = ['students','users','room_student','student_academic_placements','students_marks','report_cards','exam_result2','invoices'];
        $before=[]; foreach($tables as $t)$before[$t]=DB::table($t)->orderBy('id')->get()->toJson();
        $this->postJson($this->url,$this->payload([41,43]))->assertOk()->assertJsonPath('replayed',false);
        $this->assertTrue(app(Restrictions::class)->state(43)['restricted']);
        $this->assertFalse(app(Restrictions::class)->state(42)['restricted']);
        $this->assertSame(2,DB::table(Restrictions::EVENTS)->count());
        $this->get($this->url.'?search=233-3')->assertOk()->assertSee('Fixture actor 1')->assertSee('محجوب');
        $this->get($this->url.'/41/history')->assertOk()->assertSee('واجهة إدارة حجب العلامات')->assertSee('Fixture actor 1');
        $event = DB::table(Restrictions::EVENTS)->where('student_id',41)->first();
        $this->assertEquals([0,1,0,1,1],[$event->previous_restricted,$event->new_restricted,$event->previous_revision,$event->new_revision,$event->actor_id]);
        $this->postJson($this->url,$this->payload([41],false,[41=>1]))->assertOk();
        $this->postJson($this->url,$this->payload([42],false))->assertOk()->assertJsonFragment(['message'=>__('student_grade_visibility.unchanged')]);
        $this->assertSame(3,DB::table(Restrictions::EVENTS)->count());
        $this->assertSame(3,DB::table(Restrictions::OPERATIONS)->count());
        foreach($tables as$t)$this->assertSame($before[$t],DB::table($t)->orderBy('id')->get()->toJson(),$t);
        $this->patchJson($this->url.'/41/history',[])->assertStatus(405);
        $this->deleteJson($this->url.'/41/history')->assertStatus(405);
    }

    public function test_c_concurrency_conflicts_receipt_replay_and_actor_is_not_client_controlled()
    {
        $payload = $this->payload(); $payload['actor_id']=2;
        $this->postJson($this->url,$payload)->assertOk();
        $this->postJson($this->url,$payload)->assertOk()->assertJsonPath('replayed',true);
        $this->assertEquals(1,DB::table(Restrictions::EVENTS)->value('actor_id'));
        $this->actingAs(User::find(2));
        $this->postJson($this->url,$payload)->assertStatus(409)->assertJsonFragment(['message'=>__('student_grade_visibility.conflict')]);
        $this->postJson($this->url,$this->payload([41,42]))->assertStatus(409)->assertJsonFragment(['revision'=>[__('student_grade_visibility.stale_revision')]]);
        $this->assertFalse(app(Restrictions::class)->state(42)['restricted']);
        $this->assertSame(1,DB::table(Restrictions::EVENTS)->count());
        $this->postJson($this->url,$this->payload([41],false,[41=>1]))->assertOk();
        $this->actingAs(User::find(1));
        $this->postJson($this->url,$payload)->assertOk()->assertJsonPath('replayed',true);
        $this->assertFalse(app(Restrictions::class)->state(41)['restricted']);
        $changed=$payload; $changed['restricted']=false;
        $this->postJson($this->url,$changed)->assertStatus(409);
        $this->assertSame(2,DB::table(Restrictions::EVENTS)->count());
    }

    public function test_c_batch_limit_pagination_and_selection_are_explicit()
    {
        foreach(range(1000,1200)as$id){
            DB::table('students')->insert(['id'=>$id,'first_name'=>'Batch','last_name'=>(string)$id,'lifecycle_status'=>'active']);
            DB::table('room_student')->insert(['student_id'=>$id,'room_id'=>132,'year_id'=>6]);
        }
        $page=$this->get($this->url.'?search=Batch&per_page=200')->assertOk();
        $this->assertCount(200,$page->viewData('students')); $this->assertSame(201,$page->viewData('students')->total());
        $this->assertStringContainsString('search=Batch', $page->getContent());
        $second=$this->get($this->url.'?search=Batch&per_page=200&page=2')->assertOk()->viewData('students');
        $this->assertSame(201,$second->total()); $this->assertCount(1,$second);
        $this->assertCount(0,array_intersect($page->viewData('students')->pluck('id')->all(),$second->pluck('id')->all()));
        $this->postJson($this->url,$this->payload(range(1000,1200)))->assertStatus(422);
        $this->assertSame(0,DB::table(Restrictions::STATES)->count());
        $this->postJson($this->url,$this->payload(range(1000,1199)))->assertOk();
        $this->assertSame(200,DB::table(Restrictions::EVENTS)->count());
        $this->assertFalse(app(Restrictions::class)->state(1200)['restricted']);
        $this->assertFalse(app(Restrictions::class)->state(41)['restricted']);
        foreach ([[],[41,41],[999999]] as $ids) $this->postJson($this->url,$this->payload($ids))->assertStatus(422);
        $this->postJson($this->url,$this->payload([42],true,[]))->assertStatus(422);
    }

    public function test_c_missing_broken_storage_never_becomes_unrestricted_or_success()
    {
        foreach ([Restrictions::EVENTS,Restrictions::OPERATIONS] as $table) {
            $backup = $table.'_fixture'; Schema::rename($table,$backup);
            $this->get($this->url)->assertStatus(503)->assertSee('إدارة الحجب غير متاحة')->assertDontSee('class="sgv-individual"',false);
            $this->postJson($this->url,$this->payload())->assertStatus(503)->assertDontSee('SQLSTATE');
            Schema::rename($backup,$table);
        }
        if (DB::getDriverName() === 'mysql') DB::statement('ALTER TABLE '.Restrictions::STATES.' CHANGE restricted fixture_broken TINYINT(1) NOT NULL');
        else DB::statement('ALTER TABLE '.Restrictions::STATES.' RENAME COLUMN restricted TO fixture_broken');
        $this->get($this->url)->assertStatus(503)->assertDontSee('غير محجوب فردياً');
        $this->postJson($this->url,$this->payload())->assertStatus(503)->assertDontSee('SQLSTATE');
        $this->assertSame(0,DB::table(Restrictions::EVENTS)->count());
        $this->assertSame(0,DB::table(Restrictions::OPERATIONS)->count());
    }

    public function test_c_csrf_is_enforced_and_matching_token_allows_only_authorized_operation()
    {
        $this->app->bind(\App\Http\Middleware\VerifyCsrfToken::class,function($app){
            return new class($app,$app['encrypter']) extends \App\Http\Middleware\VerifyCsrfToken { protected function runningUnitTests(){return false;} };
        });
        $this->postJson($this->url,$this->payload())->assertStatus(419);
        $this->assertSame(0,DB::table(Restrictions::OPERATIONS)->count());
        $this->withSession(['_token'=>'fixture-token'])->postJson($this->url,$this->payload(),['X-CSRF-TOKEN'=>'fixture-token'])->assertOk();
        $this->assertSame(1,DB::table(Restrictions::EVENTS)->count());
    }

    public function test_c_admin_changes_drive_actual_student_web_result_gate_without_grade_writes()
    {
        // Real Student controller/result view; unrelated shared Student shell is covered by B1 regressions.
        View::composer('students.layouts.app4',function($view){$view->setPath(base_path('tests/Fixtures/gradebook-layout.blade.php'));});
        $student=User::find(3); $admin=User::find(1); $url='/SMARMANger/dashboard/student/view/main_exam/501';
        $original=DB::table('exam_result2')->get()->toJson();
        $this->actingAs($student)->get($url)->assertOk()->assertSee('73.25');
        $this->actingAs($admin)->postJson($this->url,$this->payload())->assertOk();
        $this->actingAs($student)->getJson($url)->assertOk()->assertJsonPath('blocked',true)->assertDontSee('73.25');
        $this->actingAs($admin)->postJson($this->url,$this->payload([41],false,[41=>1]))->assertOk();
        $this->actingAs($student)->get($url)->assertOk()->assertSee('73.25');
        config(['student_results.student_pages_enabled'=>false]);
        $this->actingAs($admin)->get($this->url)->assertOk()->assertSee(__('global_grade_visibility.emergency'));
        $this->postJson($this->url,$this->payload([41],true,[41=>2]))->assertOk();
        $this->postJson($this->url,$this->payload([41],false,[41=>3]))->assertOk();
        $this->actingAs($student)->getJson($url)->assertOk()->assertJsonPath('blocked',true);
        config(['student_results.student_pages_enabled'=>true]);
        DB::table('exam_result2')->where('id',1)->update(['show_result'=>0]);
        $this->getJson($url)->assertOk()->assertJsonPath('blocked',true);
        DB::table('exam_result2')->where('id',1)->update(['show_result'=>1]);
        $this->assertSame($original,DB::table('exam_result2')->get()->toJson());
    }

    public function test_d_compact_management_retains_controls_and_global_state_without_technical_copy()
    {
        $page = $this->get($this->url)->assertOk();
        $this->assertSame(1, substr_count($page->getContent(), 'id="sgv-search"'));
        $this->assertSame(1, substr_count($page->getContent(), 'id="sgv-class"'));
        $this->assertSame(1, substr_count($page->getContent(), 'id="sgv-section"'));
        $this->assertSame(0, substr_count($page->getContent(), 'id="sgv-year"'));
        $this->assertSame(1, substr_count($page->getContent(), 'id="sgv-per-page"'));
        $this->assertSame(1, substr_count($page->getContent(), 'id="sgv-confirm-modal"'));
        $this->assertSame(0, substr_count($page->getContent(), 'class="sgv-global-notice"'));
        $page->assertDontSee('.env')->assertDontSee(__('student_grade_visibility.unavailable_hint'))
            ->assertSee('sgv-page-size')->assertSee('sgv-history')->assertSee(__('student_grade_visibility.unrestricted'));
        $dom = new \DOMDocument();
        @$dom->loadHTML('<?xml encoding="UTF-8">'.$page->getContent());
        $xpath = new \DOMXPath($dom);
        $this->assertSame(5, $xpath->query('//table[contains(@class,"sgv-table")]/thead/tr/th')->length);
        $this->assertSame(2, $xpath->query('//button[contains(@class,"sgv-individual")]')->length);
        $this->assertSame(0, $xpath->query('//select[@name="year_id"]')->length);
        $filtered = $this->get($this->url.'?year_id=5&per_page=50')->assertOk();
        $this->assertEquals(6,$filtered->viewData('activeYear')->id);
        $this->assertSame(2,$filtered->viewData('students')->total());
        $this->assertArrayNotHasKey('year_id',$filtered->viewData('filters'));
        config(['student_results.student_pages_enabled'=>false]);
        $blocked = $this->get($this->url)->assertOk()->assertSee(__('global_grade_visibility.emergency'))
            ->assertSee(__('student_grade_visibility.unrestricted'));
        $this->assertSame(1, substr_count($blocked->getContent(), 'id="ggv-emergency"'));
        $this->assertSame(0, DB::table(Restrictions::STATES)->count());
    }

    public function test_current_year_list_preserves_all_distinct_contexts_and_excludes_invalid_or_future_enrollments()
    {
        DB::table('room_student')->insert([
            ['student_id'=>41,'room_id'=>133,'year_id'=>6],
            ['student_id'=>41,'room_id'=>93,'year_id'=>5],
            ['student_id'=>43,'room_id'=>232,'year_id'=>7],
            ['student_id'=>44,'room_id'=>93,'year_id'=>6], // Room belongs to the previous year, not this projection.
        ]);
        $page=$this->get($this->url.'?year_id=7')->assertOk();
        $this->assertEquals([41,42],$page->viewData('students')->pluck('id')->sort()->values()->all());
        $this->assertSame(2,$page->viewData('students')->total());
        $this->assertEquals([132,133],$page->viewData('enrollments')->get(41)->pluck('room_id')->sort()->values()->all());
        $page->assertSee(__('student_grade_visibility.multiple_enrollments'));
        $filtered=$this->get($this->url.'?class_id=3&room_id=133')->assertOk();
        $this->assertEquals([41,42],$filtered->viewData('students')->pluck('id')->sort()->values()->all());
        $this->assertCount(2,$filtered->viewData('enrollments')->get(41));
        foreach(['school-43','school-44']as$search)$this->assertSame(0,$this->get($this->url.'?search='.$search)->assertOk()->viewData('students')->total());
        $this->get($this->url.'?search=school-44')->assertSee(__('student_grade_visibility.empty'));
    }

    public function test_current_year_is_configured_not_latest_and_missing_or_ambiguous_year_is_safe()
    {
        $this->postJson($this->url,$this->payload())->assertOk();
        $before=[];foreach([Restrictions::STATES,Restrictions::EVENTS,Restrictions::OPERATIONS]as$t)$before[$t]=DB::table($t)->get()->toJson();
        foreach(['missing','ambiguous']as$case){
            DB::table('years')->update(['current_year'=>0]);
            if($case==='ambiguous')DB::table('years')->whereIn('id',[5,7])->update(['current_year'=>1]);
            foreach(['','?search=233-3&year_id=6','?class_id=2&room_id=132']as$query){
                $page=$this->get($this->url.$query)->assertStatus(503)->assertSee(__('student_grade_visibility.year_unavailable'));
                $this->assertNull($page->viewData('activeYear'));
                $this->assertSame(0,$page->viewData('students')->total());
                $this->assertFalse($page->viewData('available'));
                $this->assertStringNotContainsString('data-student="41"',$page->getContent());
            }
            $this->getJson($this->url.'/sections?class_id=2&year_id=6')->assertStatus(503)->assertJsonPath('sections',[]);
            $this->get($this->url.'/41/history')->assertOk()->assertSee('Fixture actor 1');
        }
        DB::table('years')->update(['current_year'=>0]);DB::table('years')->where('id',5)->update(['current_year'=>1]);
        $page=$this->get($this->url)->assertOk();
        $this->assertEquals(5,$page->viewData('activeYear')->id);
        $this->assertEquals([44],$page->viewData('students')->pluck('id')->all());
        $this->getJson($this->url.'/sections?class_id=2')->assertOk()->assertJsonPath('sections.0.id',93);
        foreach($before as$t=>$rows)$this->assertSame($rows,DB::table($t)->get()->toJson());
    }

    public function test_identity_restriction_and_history_survive_current_enrollment_transfer_return_and_year_change()
    {
        $this->postJson($this->url,$this->payload())->assertOk();
        $before=[];foreach(['students','users','student_academic_placements','exam_result2',Restrictions::STATES,Restrictions::EVENTS,Restrictions::OPERATIONS]as$t)$before[$t]=DB::table($t)->get()->toJson();
        foreach([133,132]as$room){
            // Read-path fixture for A -> B -> A; history is not used to guess current membership.
            DB::table('room_student')->where('student_id',41)->where('year_id',6)->update(['room_id'=>$room]);
            $page=$this->get($this->url.'?search=233-3')->assertOk();
            $this->assertEquals([41],$page->viewData('students')->pluck('id')->all());
            $this->assertEquals([$room],$page->viewData('enrollments')->get(41)->pluck('room_id')->all());
            $this->assertTrue($page->viewData('states')[41]['restricted']);
            $this->assertSame(1,$page->viewData('states')[41]['revision']);
        }
        DB::table('years')->where('id',6)->update(['current_year'=>0]);DB::table('years')->where('id',7)->update(['current_year'=>1]);
        $next=$this->get($this->url)->assertOk();
        $this->assertEquals([41],$next->viewData('students')->pluck('id')->all());
        $this->assertEquals([232],$next->viewData('enrollments')->get(41)->pluck('room_id')->all());
        $this->assertTrue($next->viewData('states')[41]['restricted']);
        $this->get($this->url.'/41/history')->assertOk()->assertSee('Fixture actor 1');
        foreach($before as$t=>$rows)$this->assertSame($rows,DB::table($t)->get()->toJson());
    }

    public function test_c_batch_reader_query_budget_and_invalid_state_contract()
    {
        DB::enableQueryLog(); DB::flushQueryLog();
        $states=app(Restrictions::class)->managementStates([41,42,43,44]);
        $this->assertCount(1,DB::getQueryLog()); DB::disableQueryLog();
        foreach($states as$state)$this->assertSame(0,$state['revision']);
        $this->postJson($this->url,$this->payload())->assertOk();
        DB::table(Restrictions::STATES)->where('student_id',41)->update(['revision'=>0]);
        $this->get($this->url)->assertStatus(503)->assertDontSee('غير محجوب فردياً');
        $this->postJson($this->url,$this->payload([41],false,[41=>0]))->assertStatus(503);
    }

    public function test_c_failed_transaction_rolls_back_and_never_reports_success()
    {
        if (DB::getDriverName() === 'mysql') DB::unprepared('CREATE TRIGGER c_fixture_failure BEFORE INSERT ON '.Restrictions::STATES.
            " FOR EACH ROW BEGIN IF NEW.student_id=42 THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='fixture interruption'; END IF; END");
        else DB::unprepared('CREATE TRIGGER c_fixture_failure BEFORE INSERT ON '.Restrictions::STATES.
            " WHEN NEW.student_id=42 BEGIN SELECT RAISE(ABORT, 'fixture interruption'); END;");
        $this->postJson($this->url,$this->payload([41,42]))->assertStatus(503)->assertDontSee('SQLSTATE')->assertDontSee('fixture interruption');
        foreach ([Restrictions::STATES,Restrictions::EVENTS,Restrictions::OPERATIONS] as $table) $this->assertSame(0,DB::table($table)->count());
        $this->assertFalse(session()->has('grade_visibility_success'));
    }

    public function test_c_audit_pagination_and_page_queries_are_bounded()
    {
        $service=app(Restrictions::class);
        foreach(range(0,25)as$i)$service->setForStudents([41],$i%2===0,[41=>$i],(string)Str::uuid(),'admin.grade_visibility');
        $first=$this->get($this->url.'/41/history')->assertOk();
        $this->assertCount(25,$first->viewData('events'));
        $this->assertSame(26,$first->viewData('events')->total());
        $this->assertCount(1,$this->get($this->url.'/41/history?page=2')->assertOk()->viewData('events'));
        $this->get($this->url.'/42/history')->assertOk()->assertSee('لا توجد تغييرات فردية');
        foreach(range(1000,1199)as$id){
            DB::table('students')->insert(['id'=>$id,'first_name'=>'Batch','last_name'=>(string)$id]);
            DB::table('room_student')->insert(['student_id'=>$id,'room_id'=>132,'year_id'=>6]);
        }
        $counts=[];
        foreach([25,200]as$size){
            DB::enableQueryLog();DB::flushQueryLog();
            $this->get($this->url.'?search=Batch&per_page='.$size)->assertOk();
            $queries=DB::getQueryLog();$counts[]=count($queries);
            $this->assertSame(1,collect($queries)->filter(function($q){return strpos($q['query'],Restrictions::STATES)!==false;})->count());
            DB::disableQueryLog();
        }
        $this->assertSame($counts[0],$counts[1]);
        file_put_contents(storage_path('admin-query-baseline.json'),json_encode(['25_students'=>$counts[0],'200_students'=>$counts[1]]));
    }
}
