<?php

namespace Tests\Concerns;

use App\Services\StudentGradeRestrictionService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Str;

/** Runs only in GradebookSafetyTest's SQLite memory database and temporary storage. */
trait StudentGradeVisibilityWebChecks
{
    private function webRestriction($restricted, $studentId = 41)
    {
        $this->actingAs($this->admin);
        $service = app(StudentGradeRestrictionService::class);
        $revision = $service->state($studentId)['revision'];
        $service->setForStudents([$studentId], $restricted, [$studentId=>$revision], (string) Str::uuid(), 'fixture.web');
    }

    public function test_b1_web_four_combinations_cards_direct_urls_and_request_cache()
    {
        $student = $this->studentUiFixture();
        foreach ([1,2] as $type) {
            $exam = $this->exam($type, ['mark'=>900, 'name'=>'Safe assessment '.$type]);
            $this->result($exam, '817.25');
        }
        foreach ([false,true] as $restricted) {
            $this->webRestriction($restricted);
            foreach ([false,true] as $global) {
                config(['student_results.student_pages_enabled'=>$global]);
                $this->actingAs($student);
                foreach ([1=>'main_exams',2=>'main_quizes'] as $type=>$path) {
                    DB::enableQueryLog(); DB::flushQueryLog();
                    $response = $this->get('/SMARMANger/dashboard/student/room/'.$path.'/132/41')->assertOk()
                        ->assertSee('Safe assessment '.$type)->assertSee('English');
                    $reads = collect(DB::getQueryLog())->filter(function ($q) {
                        return strpos($q['query'], 'student_grade_visibility_restrictions') !== false;
                    })->count();
                    $this->assertSame($global ? 1 : 0, $reads);
                    $card = $response->viewData('exams')->first();
                    $direct = '/SMARMANger/dashboard/student/view/main_exam/'.$card->id;
                    if ($global && !$restricted) {
                        $response->assertSee('817.25 / 900');
                        $this->get($direct)->assertOk()->assertSee('817.25');
                    } else {
                        $response->assertDontSee('817.25')->assertSee(__('student_assessments.hidden'));
                        $this->assertNull($card->result_value);
                        $this->assertNull($card->result_exam_id);
                        $this->assertStringNotContainsString('817.25', json_encode($response->viewData('exams')));
                        $this->get($direct)->assertOk()->assertViewIs('students.results_blocked')->assertDontSee('817.25');
                        $this->getJson($direct)->assertOk()->assertJsonPath('blocked', true)->assertDontSee('817.25');
                    }
                    $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
                }
            }
        }
        $this->assertSame(2, DB::table('exam_result2')->count());
    }

    public function test_b1_denial_covers_marks_history_reports_medals_and_legacy_lists_without_data_changes()
    {
        $f = $this->historyFixture();
        DB::table('exam_result2')->where('id',$f['result']->id)->update(['result'=>'817.25','medal'=>1]);
        DB::table('students_marks')->where('student_id',41)->update(['result1'=>'{"409":817.25}', 'year_result'=>'817.25']);
        DB::table('report_cards')->where('student_id',41)->update(['final_result'=>'817.25','student_attendance'=>'92%']);
        $this->webRestriction(true);
        $this->actingAs($f['student']);
        $before = $this->historySnapshot();
        foreach (['/results/41','/medals/41','/view/report/card','/room/exams/132/41',
            '/academic-record/'.$f['old'], '/academic-record/'.$f['old'].'?legacy_context=1'] as $suffix) {
            foreach ([false,true] as $json) {
                $url = '/SMARMANger/dashboard/student'.$suffix;
                $r = ($json ? $this->getJson($url) : $this->get($url))->assertOk()->assertDontSee('817.25');
                $this->assertStringContainsString('no-store',$r->headers->get('Cache-Control'));
            }
        }
        $detail = $this->get('/SMARMANger/dashboard/student/academic-record/'.$f['old'])->assertOk()->assertSee('92%');
        foreach (['marks','quizResults','examResults','reportCards'] as $key) $this->assertCount(0,$detail->viewData($key));
        $this->assertStringNotContainsString('817.25',json_encode($detail->original->getData()));
        $this->assertCount(2,$detail->viewData('fileRows'));
        $this->get('/SMARMANger/dashboard/student/academic-record')->assertOk()->assertSee('2026/2027');
        $this->get('/SMARMANger/dashboard/student_exam')->assertOk();
        $this->get('/SMARMANger/dashboard/student/academic-record/'.$f['old'].'/submissions/exam/'.$f['submission'])->assertOk();
        $this->assertSame($before,$this->historySnapshot());
    }

    public function test_b1_legacy_completed_review_hides_answers_marks_and_grade_derived_feedback()
    {
        $student = $this->studentUiFixture();
        $legacy = DB::table('lesson_teacher_room_term_exam')->insertGetId(['class_id'=>2,'room_id'=>132,
            'lesson_id'=>409,'term_id'=>20,'type'=>8,'name_quize1'=>'Legacy title']);
        DB::table('exam_result')->insert(['exam_id'=>$legacy,'user_id'=>41,'room_id'=>132,'lesson_id'=>409,
            'term_id'=>20,'result'=>'817.25','status'=>1,'show_result'=>1,
            'user_answers'=>'{"private-feedback":"graded-answer-sentinel"}', 'medal'=>1]);
        $this->webRestriction(true); $this->actingAs($student);
        foreach ([false,true] as $json) {
            $url = '/SMARMANger/dashboard/student/view/exam/'.$legacy;
            $r = ($json ? $this->getJson($url) : $this->get($url))->assertOk()
                ->assertDontSee('817.25')->assertDontSee('graded-answer-sentinel');
            if ($json) $r->assertJsonPath('blocked',true);
            else $r->assertViewIs('students.results_blocked');
        }
        $this->actingAs($this->account(0,['student_id'=>42]))
            ->get('/SMARMANger/dashboard/student/view/exam/'.$legacy)->assertNotFound();
    }

    public function test_b1_missing_or_failed_restriction_lookup_fails_closed_without_disabling_metadata()
    {
        $student = $this->studentUiFixture(); $exam = $this->exam(2); $this->result($exam,'817.25');
        foreach (['exception','missing_table'] as $failure) {
            if ($failure === 'exception') {
                $this->app->bind(StudentGradeRestrictionService::class,function () {
                    return new class extends StudentGradeRestrictionService {
                        public function state($id): array { throw new \RuntimeException('private SQL diagnostic sentinel'); }
                    };
                });
            } else {
                $this->app->forgetInstance(StudentGradeRestrictionService::class);
                $this->app->bind(StudentGradeRestrictionService::class,StudentGradeRestrictionService::class);
                Schema::drop('student_grade_visibility_events');
                Schema::drop('student_grade_visibility_restrictions');
            }
            $this->actingAs($student)->get('/SMARMANger/dashboard/student/room/main_quizes/132/41')->assertOk()
                ->assertSee('English')->assertSee($exam->name)->assertDontSee('817.25')->assertDontSee('private SQL diagnostic sentinel');
            $this->getJson('/SMARMANger/dashboard/student/view/main_exam/'.$exam->id)->assertOk()
                ->assertJsonPath('blocked',true)->assertDontSee('817.25')->assertDontSee('SQL');
        }
    }

    public function test_b1_carried_original_zero_stays_private_then_respects_original_publication()
    {
        $student = $this->studentUiFixture(); $this->activateContinuity(); $this->actingAs($this->admin);
        $a=$this->exam(2); $b=$this->exam(2,['room_id'=>133]); $row=$this->result($a,0,['created_at'=>now()->subHour()]);
        app(\App\Services\AssessmentEquivalenceService::class)->verify([$a->id,$b->id],'Fixture equivalence');
        $this->moveToB(); $this->webRestriction(true); $this->actingAs($student);
        $url='/SMARMANger/dashboard/student/room/main_quizes/133/41';
        $this->get($url)->assertOk()->assertDontSee('0 / 100')->assertSee(__('student_assessments.hidden'));
        $this->getJson('/SMARMANger/dashboard/student/view/main_exam/'.$a->id)->assertOk()->assertJsonPath('blocked',true);
        $this->webRestriction(false); $this->actingAs($student);
        $this->get($url)->assertOk()->assertSee('0 / 100')->assertSee('/view/main_exam/'.$a->id,false);
        DB::table('exam_result2')->where('id',$row->id)->update(['show_result'=>0]);
        $this->get($url)->assertOk()->assertDontSee('0 / 100');
        $this->assertSame(0,DB::table('exam_result2')->where('exam_id',$b->id)->count());
    }

    public function test_b1_restriction_survives_return_visits_and_never_changes_originals_or_submission_access()
    {
        $f=$this->historyFixture(); $this->activateVisits(); $before=$this->historySnapshot();
        $this->webRestriction(true);
        $this->visitMove(133); $this->visitMove(132);
        $this->actingAs($f['student']);
        foreach (DB::table('student_academic_placements')->where('student_id',41)->pluck('id') as $id) {
            $r=$this->get('/SMARMANger/dashboard/student/academic-record/'.$id.'?legacy_context=1')->assertOk();
            $this->assertFalse($r->viewData('gradesVisible'));
            $this->assertCount(0,$r->viewData('quizResults'));
        }
        $this->get('/SMARMANger/dashboard/student/academic-record/'.$f['old'].'/submissions/exam/'.$f['submission'])->assertOk();
        $this->assertTrue(app(StudentGradeRestrictionService::class)->state(41)['restricted']);
        $this->assertSame($before,$this->historySnapshot());
    }

    public function test_b1_certificate_print_routes_deny_after_ownership_without_changing_issuance()
    {
        $student=$this->studentUiFixture();
        $own=DB::table('certificates')->insertGetId(['student_id'=>41,'room_id'=>132]);
        $foreign=DB::table('certificates')->insertGetId(['student_id'=>42,'room_id'=>132]);
        $this->webRestriction(true); $this->actingAs($student);
        foreach (['edit_2','newcertificate','new44','ncertificate12','newcerti12','certificate_22','new22'] as $path) {
            $base='/SMARMANger/dashboard/'.$path.'/';
            $this->get($base.$own)->assertOk()->assertViewIs('students.results_blocked');
            $this->getJson($base.$own)->assertOk()->assertJsonPath('blocked',true);
            $this->get($base.$foreign)->assertNotFound();
        }
        $this->assertSame(2,DB::table('certificates')->count());
    }

    public function test_b1_many_cards_use_one_lookup_and_do_not_hide_incomplete_assessment_actions()
    {
        $student=$this->studentUiFixture(); $this->webRestriction(true);
        for ($i=0;$i<25;$i++) $this->result($this->exam(2),$i % 2 ? 0 : null);
        $auto=$this->exam(2,['is_file'=>0,'name'=>'Continue learning']);
        $this->result($auto,null,['status'=>0]);
        $this->actingAs($student); DB::enableQueryLog(); DB::flushQueryLog();
        $r=$this->get('/SMARMANger/dashboard/student/room/main_quizes/132/41')->assertOk()
            ->assertSee('/student/start_main_exam/'.$auto->id,false);
        $this->assertCount(26,$r->viewData('exams'));
        $this->assertSame(1,collect(DB::getQueryLog())->filter(function ($q) {
            return strpos($q['query'],'student_grade_visibility_restrictions')!==false;
        })->count());
        foreach ($r->viewData('exams') as $card) $this->assertNull($card->result_value);
    }

    private function webQuestionFixture()
    {
        Schema::table('school_data',function ($t) { $t->text('name')->nullable(); });
        DB::table('school_data')->insert(['name'=>'Fixture school']);
        Schema::create('questions',function ($t) {
            $t->increments('id'); $t->integer('section_id')->nullable(); $t->integer('ques_type');
            $t->text('question_form'); $t->text('answer'); $t->integer('mark');
        });
        Schema::create('options',function ($t) { $t->increments('id'); $t->integer('question_id'); $t->text('myOptions'); });
        Schema::create('sections',function ($t) { $t->increments('id'); });
        Schema::table('exam_questions',function ($t) { $t->integer('mark')->nullable(); });
        DB::table('questions')->insert(['id'=>99,'ques_type'=>1,'question_form'=>'Safe question title',
            'answer'=>'["correct-answer-sentinel"]','mark'=>37]);
        DB::table('options')->insert(['question_id'=>99,'myOptions'=>'["correct-answer-sentinel","other-choice"]']);
    }

    public function test_b1_completed_modern_and_legacy_reviews_allow_only_owned_published_feedback()
    {
        $student=$this->studentUiFixture(); $this->webQuestionFixture();
        $exam=$this->exam(2,['is_file'=>0,'selected_ques'=>'[99]']);
        $modern=$this->result($exam,'817.25',['selected_ques'=>'[99]','user_answers'=>'{"99":["correct-answer-sentinel"]}']);
        DB::table('exam_questions')->insert(['exam_id'=>$exam->id,'question_id'=>99,'mark'=>37]);
        $legacy=DB::table('lesson_teacher_room_term_exam')->insertGetId(['class_id'=>2,'room_id'=>132,
            'lesson_id'=>409,'term_id'=>20,'type'=>8,'name_quize1'=>'Legacy review','selected_ques'=>'[99]']);
        DB::table('exam_result')->insert(['exam_id'=>$legacy,'user_id'=>41,'room_id'=>132,'lesson_id'=>409,'term_id'=>20,
            'result'=>'817.25','status'=>1,'show_result'=>1,'selected_ques'=>'[99]', 'user_answers'=>'{"99":["correct-answer-sentinel"]}']);
        $urls=['/SMARMANger/dashboard/student/view/main_exam/'.$exam->id,
            '/SMARMANger/dashboard/student/view/exam/'.$legacy];
        $this->actingAs($student);
        foreach ($urls as $url) {
            $level=ob_get_level();
            try {
                $this->get($url)->assertOk()->assertSee('817.25')->assertSee('correct-answer-sentinel');
            } finally {
                while (ob_get_level()>$level) ob_end_clean();
            }
        }
        $this->webRestriction(true); $this->actingAs($student);
        foreach ($urls as $url) {
            $r=$this->get($url)->assertOk()->assertDontSee('817.25')->assertDontSee('correct-answer-sentinel');
            $this->assertArrayNotHasKey('exam_result',$r->original->getData());
            $this->assertArrayNotHasKey('questions',$r->original->getData());
        }
        $this->webRestriction(false); $this->actingAs($student);
        DB::table('exam_result2')->where('id',$modern->id)->update(['show_result'=>0]);
        $this->get($urls[0])->assertOk()->assertDontSee('817.25')->assertDontSee('correct-answer-sentinel');
    }

    public function test_b1_restricted_student_can_start_resume_and_submit_an_automated_assessment()
    {
        $student=$this->studentUiFixture(); $this->webQuestionFixture();
        Schema::create('exam_result_tester',function ($t) {
            $t->increments('id'); foreach (['user_id','exam_id','class_id','room_id','lesson_id','show_result','type','status'] as $field) $t->integer($field)->nullable();
            foreach (['selected_ques','user_answers','result'] as $field) $t->text($field)->nullable(); $t->timestamps();
        });
        $exam=$this->exam(2,['is_file'=>0,'period'=>40,'selected_ques'=>'[99]']);
        DB::table('exam_questions')->insert(['exam_id'=>$exam->id,'question_id'=>99,'mark'=>37]);
        $row=$this->result($exam,null,['status'=>0]);
        $this->webRestriction(true); $this->actingAs($student);
        foreach ([1,2] as $attempt) {
            // The legacy attempt template leaves a section buffer open. Contain it in this fixture.
            $level=ob_get_level();
            try {
                $this->get('/SMARMANger/dashboard/student/start_main_exam/'.$exam->id)
                    ->assertOk()->assertViewIs('students.new_start_main_exam2')->assertSee('Safe question title');
            } finally {
                while (ob_get_level()>$level) ob_end_clean();
            }
        }
        $this->post('/SMARMANger/dashboard/student/exam/save_main_exam',
            ['content_id'=>$exam->id,'answer'=>[99=>['correct-answer-sentinel']]])
            ->assertRedirect('/SMARMANger/dashboard/student/room/main_quizes/132/41');
        $this->assertEquals(37,$row->fresh()->result); $this->assertEquals(1,$row->fresh()->status);
        $this->get('/SMARMANger/dashboard/student/room/main_quizes/132/41')->assertOk()->assertDontSee('37 / 100');
        $this->get('/SMARMANger/dashboard/student/view/main_exam/'.$exam->id)->assertOk()->assertViewIs('students.results_blocked');
    }

    public function test_b1_restricted_student_keeps_current_lesson_homework_and_upload_access()
    {
        $student=$this->mediaFixture();
        $this->activateVisits();
        Schema::create('super_files',function ($t) { $t->increments('id'); $t->integer('lecture_id'); });
        $homework=DB::table('lesson_teacher_room_term_exam')->insertGetId(['lecture_id'=>8501,'lesson_id'=>409,
            'room_id'=>132,'class_id'=>2,'term_id'=>20,'type'=>1,'namehomework'=>'Keep homework',
            'start_time'=>'2020-01-01 00:00:00','end_time'=>'2099-01-01 00:00:00']);
        DB::table('exam_result')->insert(['exam_id'=>$homework,'user_id'=>41,'room_id'=>132,'lesson_id'=>409,'term_id'=>20,
            'result'=>'817.25','status'=>1,'show_result'=>1]);
        $this->webRestriction(true); $this->actingAs($student);
        $this->get('/SMARMANger/dashboard/student/lesson/lecture/content/409/41/8501')->assertOk()
            ->assertSee('Keep homework')->assertSee('ارفع ملف')->assertDontSee('817.25');
        $this->post('/SMARMANger/dashboard/student/upload_files',[
            'item_id'=>$homework,'file'=>[$this->mediaFile('homework.txt')],
        ])->assertRedirect();
        $this->assertSame(1,DB::table('student_lesson_teacher_room_term_exam')->where('student_id',41)->count());
    }

    public function test_b1_real_student_shell_uses_effective_decision_for_notification_query_and_foreground_payloads()
    {
        $student=$this->studentUiFixture();
        Schema::table('messages',function ($t) { $t->integer('student_id')->nullable(); $t->integer('year_id')->nullable(); $t->integer('admin_id')->nullable(); });
        Schema::table('notifications',function ($t) { $t->integer('view')->nullable(); });
        Schema::create('report_card_details',function ($t) { $t->increments('id'); $t->integer('year_id'); $t->integer('class_id'); });
        View::composer('students.layouts.app4',function ($view) {
            $view->setPath(resource_path('views/students/layouts/app4.blade.php'));
        });
        foreach ([3,7,9] as $type) DB::table('notifications')->insert(['student_id'=>41,'type'=>$type,
            'title'=>'private-grade-sentinel','body'=>'817.25','view'=>0]);
        $this->webRestriction(true); $this->actingAs($student); DB::enableQueryLog(); DB::flushQueryLog();
        $r=$this->get('/SMARMANger/dashboard/student/room/main_quizes/132/41')->assertOk()
            ->assertDontSee('817.25')->assertDontSee('private-grade-sentinel');
        $this->assertStringContainsString('if (!false', $r->getContent());
        $reads=collect(DB::getQueryLog());
        $this->assertSame(1,$reads->filter(function ($q) { return strpos($q['query'],'student_grade_visibility_restrictions')!==false; })->count());
        $feed=$reads->first(function ($q) { return strpos($q['query'],'"notifications"')!==false && strpos($q['query'],'limit 100')!==false; });
        $this->assertNotNull($feed); $this->assertStringContainsString('not in',$feed['query']);
        $this->assertEquals([41,3,7,9],$feed['bindings']);
    }

    public function test_b1_student_restriction_never_changes_teacher_admin_gradebook_or_allows_foreign_identity()
    {
        $student=$this->studentUiFixture(); $exam=$this->exam(2); $row=$this->result($exam,0);
        $before=$this->read([41]); $snapshot=$row->getRawOriginal();
        $this->webRestriction(true);
        $this->assertEquals($before,$this->read([41]));
        $this->actingAs($this->teacher)->get($this->teacherUrl)->assertOk();
        $this->actingAs($this->admin)->get('/SMT/admin/gradebook/view/subject/grid?room_id=132&subject_id=409')->assertOk();
        $this->assertSame($snapshot,$row->fresh()->getRawOriginal());
        $this->actingAs($this->account(0,['student_id'=>42]))->get('/SMARMANger/dashboard/student/view/main_exam/'.$exam->id)->assertNotFound();
        $this->actingAs($student)->get('/SMARMANger/dashboard/student/results/42')->assertRedirect('/SMARMANger');
        $this->assertGuest();
    }

    public function test_b1_subject_controller_omits_raw_official_marks_but_keeps_learning_metadata()
    {
        $student=$this->studentUiFixture(); $this->scaffold();
        DB::table('students_marks')->where('student_id',41)->update(['year_result'=>'817.25']);
        $this->actingAs($student);
        $controller=app(\App\Http\Controllers\studentscontroller::class);
        $before=$controller->lesson_detail(409,41)->getData();
        $this->assertEquals('817.25',$before['student_mark']->year_result);
        $this->webRestriction(true); $this->actingAs($student);
        $data=$controller->lesson_detail(409,41)->getData();
        $this->assertNull($data['student_mark']);
        $this->assertSame($before['lesson']->id,$data['lesson']->id);
        $this->assertSame($before['student']->id,$data['student']->id);
        $this->assertSame($before['room_id'],$data['room_id']);
        $this->assertStringNotContainsString('817.25',json_encode($data));
    }
}
