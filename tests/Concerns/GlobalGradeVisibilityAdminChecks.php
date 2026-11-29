<?php

namespace Tests\Concerns;

use App\Services\GlobalGradeControl as GlobalControl;
use App\Services\StudentGradeRestrictionService;
use App\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

trait GlobalGradeVisibilityAdminChecks
{
    private function globalUrl($suffix = '') { return $this->url.'/global'.$suffix; }

    private function globalFixture(bool $enabled = false)
    {
        require_once database_path('migrations/2026_11_27_000001_create_student_grade_global_foundation.php');
        (new \CreateStudentGradeGlobalFoundation())->up();
        config(['student_results.global_control_mode'=>'legacy', 'student_results.student_pages_enabled'=>$enabled]);
        app(GlobalControl::class)->initializeFromCurrentConfig($enabled, (string) Str::uuid());
        config(['student_results.global_control_mode'=>'database', 'student_results.student_pages_enabled'=>true]);
    }

    private function globalPayload(bool $enabled = true, int $revision = 1): array
    {
        return ['enabled'=>$enabled, 'expected_revision'=>$revision, 'operation_id'=>(string) Str::uuid(), 'confirmed'=>true];
    }

    public function test_g2_inactive_page_without_tables_preserves_individual_management_and_no_initialization()
    {
        config(['student_results.global_control_mode'=>'legacy']);
        DB::enableQueryLog(); DB::flushQueryLog();
        $page = $this->get($this->url)->assertOk()->assertSee('ggv-control')->assertSee('role="switch"', false)
            ->assertSee(__('global_grade_visibility.inactive'))->assertSee('sgv-student');
        $this->assertFalse($page->viewData('globalStatus')['mutable']);
        $this->getJson($this->globalUrl('/status'))->assertOk()->assertJsonPath('status.mode', 'legacy')
            ->assertJsonPath('status.stored', null)->assertJsonPath('status.mutable', false);
        $this->get($this->globalUrl('/history'))->assertOk()->assertSee(__('global_grade_visibility.inactive'));
        $this->postJson($this->globalUrl(), $this->globalPayload())->assertStatus(409);
        $this->assertCount(0, array_filter(DB::getQueryLog(), function ($q) { return strpos($q['query'], 'student_grade_global_') !== false; }));
        DB::disableQueryLog();
        $this->assertFalse(Schema::hasTable(GlobalControl::STATES));
        $this->postJson($this->url, $this->payload())->assertOk();
        $this->get($this->url.'?search=233-3&class_id=2&room_id=132')->assertOk();
        $this->get($this->url.'/41/history')->assertOk();
    }

    public function test_g2_every_global_endpoint_denies_wrong_or_stale_actors_before_global_queries()
    {
        $this->globalFixture();
        foreach ([null, 0, 1, 3, 4, 5, 6, 7, 8] as $type) {
            Auth::logout();
            if ($type !== null) {
                $id = DB::table('users')->insertGetId(['type'=>(string) $type,'name'=>'Not Admin']);
                $this->actingAs(User::findOrFail($id));
            }
            DB::enableQueryLog(); DB::flushQueryLog();
            foreach (['/status','/history'] as $suffix) $this->getJson($this->globalUrl($suffix))->assertForbidden()->assertDontSee('Fixture actor 1');
            $this->postJson($this->globalUrl(), $this->globalPayload())->assertForbidden();
            $this->assertCount(0, array_filter(DB::getQueryLog(), function ($q) { return strpos($q['query'], 'student_grade_global_') !== false; }));
            DB::disableQueryLog();
        }
        $this->actingAs(User::findOrFail(1)); DB::table('users')->where('id',1)->update(['type'=>'1']);
        $this->getJson($this->globalUrl('/status'))->assertForbidden();
        $this->postJson($this->globalUrl(), $this->globalPayload())->assertForbidden();
        $this->assertSame(1, DB::table(GlobalControl::EVENTS)->count());
    }

    public function test_g2_on_off_emergency_and_individual_independence_use_refreshed_current_state()
    {
        $this->globalFixture();
        $this->postJson($this->url, $this->payload())->assertOk();
        $tables = ['students','users','room_student','student_academic_placements','students_marks','report_cards','exam_result2','invoices',
            StudentGradeRestrictionService::STATES,StudentGradeRestrictionService::EVENTS,StudentGradeRestrictionService::OPERATIONS];
        $before = []; foreach ($tables as $table) $before[$table] = DB::table($table)
            ->orderBy($table === StudentGradeRestrictionService::OPERATIONS ? 'operation_id' :
                ($table === StudentGradeRestrictionService::STATES ? 'student_id' : 'id'))->get()->toJson();
        $payload = $this->globalPayload(); $payload['actor_id'] = 2; $payload['source'] = 'untrusted';
        $this->postJson($this->globalUrl(), $payload)->assertOk()->assertJsonPath('status.effective', true)
            ->assertJsonPath('status.stored.revision', 2)->assertJsonPath('status.actor_name', 'Fixture actor 1');
        $this->actingAs(User::findOrFail(2));
        $this->postJson($this->globalUrl(), $this->globalPayload(false,2))->assertOk()->assertJsonPath('status.effective', false);
        $this->actingAs(User::findOrFail(1));
        $this->postJson($this->globalUrl(), $payload)->assertOk()->assertJsonPath('replayed', true)
            ->assertJsonPath('status.stored.revision', 3)->assertJsonPath('status.stored.enabled', false);
        config(['student_results.student_pages_enabled'=>false]);
        $this->postJson($this->globalUrl(), $this->globalPayload(true,3))->assertOk()
            ->assertJsonPath('status.stored.enabled', true)->assertJsonPath('status.effective', false)
            ->assertJsonFragment(['message'=>__('global_grade_visibility.saved_emergency')]);
        $this->get($this->url)->assertOk()->assertSee(__('global_grade_visibility.emergency'));
        foreach ($before as $table=>$rows) $this->assertSame($rows, DB::table($table)
            ->orderBy($table === StudentGradeRestrictionService::OPERATIONS ? 'operation_id' :
                ($table === StudentGradeRestrictionService::STATES ? 'student_id' : 'id'))->get()->toJson(), $table);
        $this->assertSame('admin.global_grade_visibility', DB::table(GlobalControl::EVENTS)->orderByDesc('id')->value('source'));
    }

    public function test_g2_strict_confirmation_boolean_revision_uuid_and_localized_conflicts()
    {
        $this->globalFixture();
        $payload = $this->globalPayload();
        foreach (['enabled'=>[null,0,1,'true','false','1',[]], 'confirmed'=>[null,false,1,'true'],
            'expected_revision'=>[null,0,-1,1.5,'x'], 'operation_id'=>[null,'not-a-uuid']] as $key=>$values) {
            foreach ($values as $value) {
                $bad = $payload; $bad[$key] = $value;
                $this->postJson($this->globalUrl(), $bad)->assertStatus(422)->assertDontSee('global_grade_visibility.')->assertDontSee('The ');
            }
            $missing = $payload; unset($missing[$key]);
            $this->postJson($this->globalUrl(), $missing)->assertStatus(422);
        }
        $this->postJson($this->globalUrl(), $payload)->assertOk();
        $this->postJson($this->globalUrl(), $this->globalPayload())->assertStatus(409)
            ->assertJsonFragment(['revision'=>[__('global_grade_visibility.stale_revision')]]);
        $bad = $payload; $bad['enabled'] = false;
        $this->postJson($this->globalUrl(), $bad)->assertStatus(409)
            ->assertJsonFragment(['operation'=>[__('global_grade_visibility.operation_conflict')]]);
        $this->assertSame(2, DB::table(GlobalControl::OPERATIONS)->count());
    }

    public function test_g2_csrf_confirmation_is_required_and_no_get_mutation_exists()
    {
        $this->globalFixture();
        $this->app->bind(\App\Http\Middleware\VerifyCsrfToken::class, function ($app) {
            return new class($app,$app['encrypter']) extends \App\Http\Middleware\VerifyCsrfToken {
                protected function runningUnitTests() { return false; }
            };
        });
        $this->postJson($this->globalUrl(), $this->globalPayload())->assertStatus(419);
        $this->withSession(['_token'=>'fixture-token'])->postJson($this->globalUrl(), $this->globalPayload(), ['X-CSRF-TOKEN'=>'fixture-token'])->assertOk();
        $this->getJson($this->globalUrl())->assertStatus(405);
        $this->deleteJson($this->globalUrl())->assertStatus(405);
        $this->assertSame(2, DB::table(GlobalControl::EVENTS)->count());
    }

    public function test_g2_missing_and_broken_active_state_fail_safely_without_breaking_individual_page()
    {
        config(['student_results.global_control_mode'=>'database']);
        $this->getJson($this->globalUrl('/status'))->assertStatus(503)->assertJsonPath('status.effective', false)->assertJsonPath('status.mutable', false);
        $this->get($this->url)->assertOk()->assertSee(__('global_grade_visibility.unavailable'))->assertSee('sgv-student');
        $this->postJson($this->globalUrl(), $this->globalPayload())->assertStatus(503)->assertDontSee('SQLSTATE');
        $this->get($this->globalUrl('/history'))->assertStatus(503)->assertDontSee('SQLSTATE');
        config(['student_results.global_control_mode'=>'legacy']); $this->globalFixture();
        DB::table(GlobalControl::STATES)->where('id',1)->update(['revision'=>9]);
        $this->getJson($this->globalUrl('/status'))->assertStatus(503)->assertJsonPath('status.effective', false);
        $this->postJson($this->globalUrl(), $this->globalPayload())->assertStatus(503);
        $this->assertSame(1, DB::table(GlobalControl::EVENTS)->count());
    }

    public function test_g2_history_is_read_only_bounded_cursor_separate_from_student_audit()
    {
        $this->globalFixture();
        for ($i=1; $i<=28; $i++) $this->postJson($this->globalUrl(), $this->globalPayload($i%2===1,$i))->assertOk();
        $page = $this->get($this->globalUrl('/history'))->assertOk()->assertSee(__('global_grade_visibility.admin_source'))->assertSee('Fixture actor 1');
        $this->assertCount(25,$page->viewData('events'));
        $next = $page->viewData('next');
        $older = $this->get($this->globalUrl('/history?before='.$next))->assertOk();
        $this->assertCount(4, $older->viewData('events'));
        $this->assertEmpty(array_intersect($page->viewData('events')->pluck('id')->all(), $older->viewData('events')->pluck('id')->all()));
        $this->assertNull($older->viewData('next'));
        $this->getJson($this->globalUrl('/history?before=-1'))->assertStatus(422);
        $this->deleteJson($this->globalUrl('/history'))->assertStatus(405);
        $this->assertSame(0, DB::table(StudentGradeRestrictionService::EVENTS)->count());
    }

    public function test_g2_admin_endpoint_drives_student_gate_without_changing_earned_or_published_records()
    {
        \Illuminate\Support\Facades\View::composer('students.layouts.app4', function ($view) {
            $view->setPath(base_path('tests/Fixtures/gradebook-layout.blade.php'));
        });
        $this->globalFixture();
        $admin = User::findOrFail(1); $student = User::findOrFail(3);
        $url = '/SMARMANger/dashboard/student/view/main_exam/501';
        $original = DB::table('exam_result2')->get()->toJson();
        $this->actingAs($student)->getJson($url)->assertOk()->assertJsonPath('blocked', true)->assertDontSee('73.25');
        $this->actingAs($admin)->postJson($this->globalUrl(), $this->globalPayload())->assertOk();
        $this->actingAs($student)->get($url)->assertOk()->assertSee('73.25');
        $this->actingAs($admin)->postJson($this->url, $this->payload())->assertOk();
        $this->actingAs($student)->getJson($url)->assertOk()->assertJsonPath('blocked', true);
        $this->actingAs($admin)->postJson($this->url, $this->payload([41],false,[41=>1]))->assertOk();
        config(['student_results.student_pages_enabled'=>false]);
        $this->actingAs($student)->getJson($url)->assertOk()->assertJsonPath('blocked', true);
        config(['student_results.student_pages_enabled'=>true]);
        DB::table('exam_result2')->where('id',1)->update(['show_result'=>0]);
        $this->getJson($url)->assertOk()->assertJsonPath('blocked', true);
        DB::table('exam_result2')->where('id',1)->update(['show_result'=>1]);
        $this->assertSame($original, DB::table('exam_result2')->get()->toJson());
    }

    public function test_g2_failed_global_transaction_returns_safe_503_and_keeps_all_three_tables_unchanged()
    {
        $this->globalFixture();
        $tables = [GlobalControl::STATES,GlobalControl::EVENTS,GlobalControl::OPERATIONS];
        $before = []; foreach ($tables as $table) $before[$table] = DB::table($table)->get()->toJson();
        if (DB::getDriverName() === 'mysql') DB::unprepared('CREATE TRIGGER g2_fixture_failure BEFORE INSERT ON '.GlobalControl::EVENTS.
            " FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='private fixture failure'");
        else DB::unprepared('CREATE TRIGGER g2_fixture_failure BEFORE INSERT ON '.GlobalControl::EVENTS.
            " BEGIN SELECT RAISE(ABORT, 'private fixture failure'); END;");
        $this->postJson($this->globalUrl(), $this->globalPayload())->assertStatus(503)
            ->assertDontSee('SQLSTATE')->assertDontSee('private fixture failure')->assertDontSee('global_grade_visibility.');
        foreach ($before as $table=>$rows) $this->assertSame($rows, DB::table($table)->get()->toJson());
    }

    public function test_g2_global_control_is_independent_of_current_year_and_schema_presence_never_activates_it()
    {
        $this->globalFixture();
        DB::table('years')->update(['current_year'=>0]);
        $page = $this->get($this->url)->assertStatus(503);
        $this->assertTrue($page->viewData('globalStatus')['mutable']);
        $this->postJson($this->globalUrl().'?class_id=999&room_id=999', $this->globalPayload())->assertOk()
            ->assertJsonPath('status.stored.enabled', true);
        config(['student_results.global_control_mode'=>'legacy']);
        $this->getJson($this->globalUrl('/status'))->assertOk()->assertJsonPath('status.stored', null)
            ->assertJsonPath('status.mutable', false);
        $this->postJson($this->globalUrl(), $this->globalPayload(false,2))->assertStatus(409);
        $this->assertSame(2, DB::table(GlobalControl::EVENTS)->count());
    }
}
