<?php

namespace Tests\Concerns;

use App\Services\GlobalGradeControl;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/** Actual registered Web/API routes in isolated GradebookSafety fixtures. */
trait GlobalGradeVisibilityWebChecks
{
    public function test_g2_registered_admin_actions_drive_existing_mobile_global_gate_without_response_changes()
    {
        $student = $this->studentUiFixture(); $this->scaffold();
        Schema::create('questions', function ($t) { $t->increments('id'); });
        $exam = $this->exam(2, ['mark'=>900, 'selected_ques'=>'[]']);
        $this->result($exam, '817.25', ['selected_ques'=>'[]','user_answers'=>'{}']);
        $service = $this->globalDatabaseFixture();
        $url = '/SMT/admin/student-grade-restrictions/global';
        $api = '/api/dashboard/student/exam/view_quize/'.$exam->id.'/41';
        $this->actingAs($student);
        $allowed = $this->getJson($api)->assertOk()->assertJsonPath('student_result', '817.25')->json();
        $before = DB::table('exam_result2')->get()->toJson();
        foreach ([false,true] as $enabled) {
            $this->actingAs($this->admin)->postJson($url, ['enabled'=>$enabled,'confirmed'=>true,
                'expected_revision'=>$service->state()['revision'],'operation_id'=>(string) Str::uuid()])->assertOk();
            $this->actingAs($student);
            $response = $this->getJson($api)->assertOk();
            if ($enabled) $this->assertSame($allowed, $response->json());
            else $response->assertDontSee('817.25');
        }
        config(['student_results.student_pages_enabled'=>false]);
        $this->getJson($api)->assertOk()->assertDontSee('817.25');
        $this->assertSame($before, DB::table('exam_result2')->get()->toJson());
    }

    private function globalDatabaseFixture()
    {
        require_once database_path('migrations/2026_11_27_000001_create_student_grade_global_foundation.php');
        (new \CreateStudentGradeGlobalFoundation())->up();
        config(['student_results.global_control_mode'=>'legacy','student_results.student_pages_enabled'=>true]);
        $this->actingAs($this->admin);
        $service = app(GlobalGradeControl::class);
        $service->initializeFromCurrentConfig(true,(string)Str::uuid());
        config(['student_results.global_control_mode'=>'database']);
        return $service;
    }

    public function test_g1_web_and_legacy_api_share_global_deny_without_claiming_individual_api_protection()
    {
        $student = $this->studentUiFixture(); $this->scaffold();
        Schema::create('questions',function ($t) { $t->increments('id'); });
        $exam = $this->exam(2,['mark'=>900,'selected_ques'=>'[]']);
        $row = $this->result($exam,'817.25',['selected_ques'=>'[]','user_answers'=>'{}']);
        $this->result($this->exam(2,['mark'=>900,'name'=>'Earned zero']), '0');
        $this->result($this->exam(2,['mark'=>900,'name'=>'Unentered placeholder']), null,['status'=>0]);
        $api = '/api/dashboard/student/exam/view_quize/'.$exam->id.'/41';
        $list = '/api/dashboard/student/main_quize/132/41';
        $this->actingAs($student);
        $legacy = $this->getJson($api)->assertOk()->assertJsonPath('student_result','817.25')->json();
        $legacyList = $this->getJson($list)->assertOk()->json();
        $service = $this->globalDatabaseFixture();
        $snapshot = DB::table('exam_result2')->get()->toJson();
        foreach ([false,true] as $stored) {
            $this->actingAs($this->admin);
            $service->setEnabled($stored,$service->state()['revision'],(string)Str::uuid());
            foreach ([false,true] as $environment) foreach ([false,true] as $restricted) {
                config(['student_results.student_pages_enabled'=>$environment]);
                $this->webRestriction($restricted); $this->actingAs($student);
                $direct = '/SMARMANger/dashboard/student/view/main_exam/'.$exam->id;
                DB::enableQueryLog(); DB::flushQueryLog();
                $cards = $this->get('/SMARMANger/dashboard/student/room/main_quizes/132/41')->assertOk();
                $this->assertCount($environment ? 1 : 0,collect(DB::getQueryLog())->filter(function ($q) {
                    return strpos($q['query'],'student_grade_global_state') !== false;
                }));
                if ($stored && $environment && !$restricted) {
                    $cards->assertSee('817.25 / 900')->assertSee('0 / 900'); $this->get($direct)->assertOk()->assertSee('817.25');
                } else {
                    $cards->assertDontSee('817.25')->assertDontSee('0 / 900'); $this->getJson($direct)->assertOk()->assertJsonPath('blocked',true)->assertDontSee('817.25');
                }
                if ($stored && $environment) {
                    // Existing API contract is GLOBAL-only, even when Web individual restriction denies.
                    $this->assertSame($legacy,$this->getJson($api)->assertOk()->json());
                    $this->assertSame($legacyList,$this->getJson($list)->assertOk()->json());
                } else {
                    $this->getJson($api)->assertOk()->assertJsonPath('blocked',true)->assertJsonPath('student_result',null)->assertDontSee('817.25');
                    $this->getJson($list)->assertOk()->assertJsonPath('exams',[])->assertJsonPath('blocked',true)->assertDontSee('817.25');
                    // Parent endpoints' existing early global-denial shape also follows the same provider.
                    foreach (['quize','exam'] as $kind) $this->getJson('/api/'.$kind.'/41/409/7')->assertOk()->assertJsonPath('blocked',true);
                    // The legacy test endpoint redacts its payload instead of returning a blocked envelope.
                    $this->getJson('/api/test/41/409/7')->assertOk()->assertJsonStructure(['test','test_marks'])->assertDontSee('817.25');
                }
            }
        }
        $this->assertSame($snapshot,DB::table('exam_result2')->get()->toJson());
        DB::table('exam_result2')->where('id',$row->id)->update(['show_result'=>0]);
        $this->getJson($api)->assertOk()->assertJsonPath('blocked',true)->assertDontSee('817.25');
    }

    public function test_g1_historical_zero_null_publication_ownership_and_storage_failure_remain_safe()
    {
        $f = $this->historyFixture(); $service = $this->globalDatabaseFixture();
        $previousYear = DB::table('student_academic_placements')->insertGetId(['student_id'=>41,'class_id'=>2,'year_id'=>5,'room_id'=>93,
            'status'=>'closed','effective_from'=>'2025-09-01 00:00:00','effective_to'=>'2026-06-01 00:00:00']);
        $oldExam = $this->exam(2,['room_id'=>93,'term_id'=>17]); $this->result($oldExam,'817.25');
        $oldUrl = '/SMARMANger/dashboard/student/academic-record/'.$previousYear;
        $this->moveToB(); $this->actingAs($f['student']);
        $url = '/SMARMANger/dashboard/student/academic-record/'.$f['old'];
        $before = $this->historySnapshot();
        $this->assertSame('0',$this->get($url)->assertOk()->viewData('assessmentRows')[0]['result']);
        $this->get($oldUrl)->assertOk()->assertSee('817.25');
        $this->actingAs($this->admin); $service->setEnabled(false,1,(string)Str::uuid()); $this->actingAs($f['student']);
        $r = $this->get($url)->assertOk(); $this->assertSame(__('student_assessments.hidden'),$r->viewData('assessmentRows')[0]['result']);
        $this->assertCount(0,$r->viewData('quizResults')); $this->assertCount(2,$r->viewData('fileRows'));
        $this->get($oldUrl)->assertOk()->assertViewHas('gradesVisible',false)->assertDontSee('817.25');
        $this->get($url.'/submissions/exam/'.$f['submission'])->assertOk();
        $this->actingAs($this->admin); $service->setEnabled(true,2,(string)Str::uuid()); $this->actingAs($f['student']);
        $this->assertSame('0',$this->get($url)->assertOk()->viewData('assessmentRows')[0]['result']);
        $this->get($oldUrl)->assertOk()->assertSee('817.25');
        $this->assertSame($before,$this->historySnapshot());
        Schema::rename(GlobalGradeControl::STATES,GlobalGradeControl::STATES.'_offline');
        try {
            $this->get($url)->assertOk()->assertViewHas('gradesVisible',false);
            $this->getJson('/api/dashboard/student/main_quize/133/41')->assertOk()->assertJsonPath('blocked',true);
        } finally { Schema::rename(GlobalGradeControl::STATES.'_offline',GlobalGradeControl::STATES); }
        $this->actingAs($this->account(0,['student_id'=>42]))->get($url)->assertNotFound();
    }

    public function test_g1_active_database_mode_preserves_automated_participation()
    {
        $this->globalDatabaseFixture();
        $this->test_b1_restricted_student_can_start_resume_and_submit_an_automated_assessment();
    }

    public function test_g1_active_database_mode_preserves_homework_and_uploads()
    {
        $this->globalDatabaseFixture();
        $this->test_b1_restricted_student_keeps_current_lesson_homework_and_upload_access();
    }

    public function test_g1_active_database_mode_preserves_teacher_admin_and_student_ownership()
    {
        $service = $this->globalDatabaseFixture();
        $service->setEnabled(false,1,(string)Str::uuid());
        $this->test_b1_student_restriction_never_changes_teacher_admin_gradebook_or_allows_foreign_identity();
    }
}
