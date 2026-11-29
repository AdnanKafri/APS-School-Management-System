<?php

namespace Tests\Concerns;

use App\Exam_result2;
use App\Room;
use App\Student;
use App\Term_year;
use App\Services\AssessmentContextReadSnapshot;
use App\Services\AssessmentEquivalenceService;
use App\Services\StudentAssessmentReadService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;

/** Agreement against frozen pre-P2 readers; all mutations are owned fixtures. */
trait StudentPortalP2Checks
{
    private function p2Baselines()
    {
        require_once base_path('tests/Fixtures/student-assessment-reader-before-p2.php');
        require_once base_path('tests/Fixtures/student-history-reader-before-p2.php');
    }

    private function p2ListingAgreement($room = 132, $type = 2)
    {
        $this->p2Baselines();
        $args = [Student::findOrFail(41), Room::findOrFail($room), Term_year::findOrFail(20), $type];
        DB::enableQueryLog(); DB::flushQueryLog();
        $before = (new \App\Services\StudentAssessmentReaderBeforeP2)->listing(...$args);
        $beforeCount = count(DB::getQueryLog()); DB::flushQueryLog();
        $after = app(StudentAssessmentReadService::class)->listing(...$args);
        $afterCount = count(DB::getQueryLog());
        $this->assertSame(json_encode($before), json_encode($after));
        return [$beforeCount, $afterCount, $after];
    }

    public function test_p2_metadata_snapshot_agrees_with_fresh_validation_including_invalid_contexts()
    {
        $exam = $this->exam(2);
        $cases = collect([$exam]);
        foreach (['room_id'=>999,'term_id'=>999,'lesson_id'=>999,'class_id'=>999,'mark'=>0,'type'=>7,'name'=>'Dynamic_Section_409'] as $field=>$value) {
            $copy = clone $exam; $copy->$field = $value; $cases->push($copy);
        }
        $copy = clone $exam; $copy->term_id = 17; $cases->push($copy);
        $copy = clone $exam; $copy->mark = null; $cases->push($copy);
        $read = new AssessmentContextReadSnapshot($cases);
        foreach ($cases as $case) {
            $outcomes = [];
            foreach ([null,$read] as $snapshot) {
                try { $outcomes[] = app(AssessmentEquivalenceService::class)->context($case,$snapshot); }
                catch (\Illuminate\Validation\ValidationException $e) { $outcomes[] = $e->errors(); }
            }
            $this->assertSame($outcomes[0],$outcomes[1]);
        }
        $this->assertFalse($read->hasLesson(409,null));
    }

    public function test_p2_listing_pending_visits_zero_null_publication_and_both_privacy_states_agree()
    {
        $student = $this->studentUiFixture();
        foreach ([null,'0','18'] as $n=>$value) {
            $exam = $this->exam(2,['name'=>'P2 quiz '.$n,'is_file'=>$n===0 ? 0 : 1]);
            $this->result($exam,$value,['status'=>$n===0 ? 0 : 1,'show_result'=>$n===2 ? 0 : 1]);
        }
        $this->exam(2,['name'=>'Unassigned automated','is_file'=>0]);
        $exam = $this->exam(2,['name'=>'Duplicate rows']);
        $this->result($exam,'0'); $this->result($exam,'12');
        $exam = $this->exam(2,['name'=>'Mismatched context']);
        $this->result($exam,'17',['lesson_id'=>999]);
        $before = DB::table('exam_result2')->orderBy('id')->get()->toJson();
        foreach ([false,true] as $visits) {
            if ($visits) $this->activateVisits();
            foreach ([false,true] as $restricted) {
                $this->webRestriction($restricted);
                foreach ([false,true] as $global) {
                    config(['student_results.student_pages_enabled'=>$global]);
                    $this->actingAs($student); $this->p2ListingAgreement();
                }
            }
        }
        $this->assertSame($before,DB::table('exam_result2')->orderBy('id')->get()->toJson());
    }

    public function test_p2_verified_peers_batch_metadata_without_changing_carried_originals_or_conflicts()
    {
        $student = $this->studentUiFixture(); $this->activateContinuity();
        for ($n=0; $n<8; ++$n) {
            $a = $this->exam(2,['name'=>'Shared '.$n]);
            $b = $this->exam(2,['room_id'=>133,'name'=>'Shared '.$n]);
            $this->result($a,$n===0 ? '0' : (string)$n,['created_at'=>now()->subHour()]);
            $this->actingAs($this->admin);
            app(AssessmentEquivalenceService::class)->verify([$a->id,$b->id],'Explicit fixture identity');
        }
        $this->moveToB(); $this->actingAs($student);
        [$before,$after,$cards] = $this->p2ListingAgreement(133);
        $this->assertLessThan($before-20,$after);
        $this->assertCount(8,$cards);
        $this->assertSame(0.0,$cards->first()->result_value);
        $this->assertSame(8,Exam_result2::count());
        // A preserved-grade conflict remains a conflict, never an arbitrary winner.
        $this->result($b,'30',['created_at'=>now()]);
        $this->p2ListingAgreement(133);
        DB::table('assessment_equivalence_members')->where('exam_id',$b->id)->update(['maximum'=>999]);
        $this->p2ListingAgreement(133);
        $this->webRestriction(true); $this->actingAs($student); $this->p2ListingAgreement(133);
    }

    private function p2Normalize($value)
    {
        // Compare all original attributes and complete projections, not incidental eager-load caches.
        if ($value instanceof \Illuminate\Database\Eloquent\Model) return $value->getAttributes();
        if ($value instanceof \Illuminate\Support\Collection) $value = $value->all();
        if (is_array($value)) foreach ($value as $key=>$item) $value[$key] = $this->p2Normalize($item);
        return $value;
    }

    public function test_p2_pending_return_visit_and_ambiguous_unlinked_participation_agree()
    {
        $f = $this->historyFixture(); $this->activateVisits();
        $this->visitMove(133); $this->visitMove(132); $this->actingAs($f['student']);
        // Isolated legacy fixture: unfinished participation owned by the earlier visit.
        DB::table('exam_result2')->where('id',$f['result']->id)->update(['result'=>null,'status'=>0]);
        [,,$cards] = $this->p2ListingAgreement();
        $this->assertFalse($cards->first()->can_participate);
        DB::table('student_academic_visit_records')->where('record_type','modern_result')->where('record_id',$f['result']->id)->delete();
        [,,$cards] = $this->p2ListingAgreement();
        $this->assertFalse($cards->first()->can_participate);
        $this->assertSame(1,Exam_result2::count());
    }

    public function test_p2_historical_projection_and_original_attributes_agree_across_returns_and_privacy()
    {
        $this->p2Baselines(); $f = $this->historyFixture();
        for ($n=0; $n<16; ++$n) {
            $exam = $this->exam($n%2+1,['name'=>'History '.$n,'term_id'=>$n%2 ? 21 : 20]);
            $this->result($exam,$n===0 ? '0' : ($n===1 ? null : (string)$n),['show_result'=>$n%3 ? 1 : 0]);
            $legacy = DB::table('lesson_teacher_room_term_exam')->insertGetId(['class_id'=>2,'room_id'=>132,
                'lesson_id'=>409,'term_id'=>$n%2 ? 21 : 20,'type'=>8,'name_quize1'=>'Legacy '.$n]);
            DB::table('exam_result')->insert(['exam_id'=>$legacy,'user_id'=>41,'room_id'=>132,'lesson_id'=>409,
                'term_id'=>$n%2 ? 21 : 20,'result'=>$n===0 ? '0' : (string)$n,'status'=>1,'show_result'=>1]);
        }
        $originals = $this->historySnapshot();
        foreach ([false,true] as $visits) {
            if ($visits) { $this->activateVisits(); $this->visitMove(133); $this->visitMove(132); }
            foreach ([false,true] as $restricted) {
                $this->webRestriction($restricted);
                foreach ([false,true] as $global) foreach ([false,true] as $legacy) {
                    config(['student_results.student_pages_enabled'=>$global]); $this->actingAs($f['student']);
                    $this->app->instance('request',\Illuminate\Http\Request::create('/?legacy_context='.(int)$legacy));
                    DB::enableQueryLog(); DB::flushQueryLog();
                    $before = (new \App\Http\Controllers\StudentHistoryReaderBeforeP2)->academic_record_show($f['old'])->getData();
                    $beforeCount = count(DB::getQueryLog()); DB::flushQueryLog();
                    $after = app(\App\Http\Controllers\studentscontroller::class)->academic_record_show($f['old'])->getData();
                    $afterCount = count(DB::getQueryLog());
                    $this->assertEquals($this->p2Normalize($before),$this->p2Normalize($after));
                    $this->assertLessThanOrEqual($beforeCount+4,$afterCount);
                    if (!$visits && !$legacy) $this->assertLessThan($beforeCount-20,$afterCount);
                }
            }
        }
        $this->assertSame($originals,$this->historySnapshot());
    }

    public function test_p2_real_student_shell_has_two_cards_and_no_resource_sidebar_but_routes_remain()
    {
        $student = $this->studentUiFixture();
        Schema::table('messages',function ($t) { $t->integer('student_id')->nullable(); $t->integer('year_id')->nullable(); $t->integer('admin_id')->nullable(); });
        Schema::table('notifications',function ($t) { $t->integer('view')->nullable(); });
        Schema::create('report_card_details',function ($t) { $t->increments('id'); $t->integer('year_id'); $t->integer('class_id'); });
        Schema::create('teacher_events',function ($t) { $t->increments('id'); $t->integer('room_id'); $t->integer('teacher_id')->nullable(); });
        View::composer('students.layouts.app4',function ($view) { $view->setPath(resource_path('views/students/layouts/app4.blade.php')); });
        $this->actingAs($student);
        $r = $this->get('/SMARMANger/dashboard/student/lessons/41')->assertOk();
        $dom = new \DOMDocument(); $previous = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="UTF-8">'.$r->getContent());
        libxml_clear_errors(); libxml_use_internal_errors($previous); $xp = new \DOMXPath($dom);
        $cards = $xp->query('//nav[contains(@class,"sp-quick-grid")]/a'); $this->assertCount(2,$cards);
        $this->assertSame(route('student_exam'),$cards[0]->getAttribute('href'));
        $this->assertSame(route('dashboard.student.academic_record'),$cards[1]->getAttribute('href'));
        $this->assertStringContainsString('الامتحانات والمذاكرات المتاحة',$cards[0]->textContent);
        $this->assertStringContainsString('سنواتك ونتائجك السابقة',$cards[1]->textContent);
        foreach (['الموارد والخدمات','الكتب المدرسية','الملفات الإلكترونية','الرسائل','الحساب المالي','الشهادات','الملف الطبي','المواصلات'] as $label) {
            $this->assertStringNotContainsString($label,$dom->saveHTML($xp->query('//nav[@id="sidebar"]')->item(0)));
        }
        foreach (['student.book','student_electronic_sections','dashboard.student.messages','dashboard.financial_account',
            'certificates','dashboard.student.medical_profile','dashboard.student.transport','dashboard.student.results'] as $name) {
            $this->assertNotNull(app('router')->getRoutes()->getByName($name));
        }
        $this->get(route('student_exam'))->assertOk();
        $this->get(route('dashboard.student.academic_record'))->assertOk();
    }
}
