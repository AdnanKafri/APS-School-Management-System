<?php

namespace Tests\Concerns;

use App\Services\AcademicVisitRecords;
use App\Services\AssessmentContinuityService;
use App\Services\AssessmentEquivalenceService;
use App\Services\GradebookReadService;
use App\Services\ReviewedResultRepair;
use Illuminate\Support\Facades\DB;

trait HistoricalAttributionChecks
{
    private function reviewedFixture()
    {
        $this->activateContinuity();
        $this->activateVisits();
        $this->actingAs($this->admin);
        $this->account(0,['id'=>1657,'student_id'=>1444]);
        DB::table('students')->insert(['id'=>1444,'lifecycle_status'=>'active']);
        DB::table('classes')->insert(['id'=>57,'name'=>'Fixture']);
        foreach ([164,176] as $room) DB::table('rooms')->insert(['id'=>$room,'year_id'=>6,'class_id'=>57,'name'=>'R'.$room]);
        DB::table('room_student')->insert(['id'=>2137,'student_id'=>1444,'room_id'=>176,'year_id'=>6]);
        $at = now()->subHour()->toDateTimeString();
        foreach ([2032=>176,2309=>164,2310=>176] as $id=>$room) {
            DB::table('student_academic_placements')->insert(['id'=>$id,'student_id'=>1444,'room_id'=>$room,'class_id'=>57,
                'year_id'=>6,'status'=>$id===2310?'active':'closed','effective_from'=>$id===2032?now()->subDays(3):$at,
                'effective_to'=>$id===2310?null:$at,'reason'=>$id===2309?'verified_current_observation':'fixture']);
        }
        DB::table('student_transfer_histories')->insert(['id'=>1066,'student_id'=>1444,'user_id'=>1657,'year_id'=>6,
            'from_room_id'=>164,'to_room_id'=>176,'from_class_id'=>57,'to_class_id'=>57,'previous_room_student_id'=>2137,
            'from_placement_id'=>2309,'to_placement_id'=>2310]);
        DB::table('student_placement_reconciliations')->insert(['id'=>1,'student_id'=>1444,'year_id'=>6,'actioned_by'=>$this->admin->id,
            'from_placement_id'=>2032,'observed_placement_id'=>2309,'observed_room_id'=>164,'confirmed_at'=>$at,'reason'=>'fixture',
            'before_snapshot'=>json_encode(['enrollment'=>['room_id'=>164,'student_id'=>1444,'year_id'=>6,'id'=>2137],'historical_transition_date'=>'unknown',
                'verification_evidence'=>['basis'=>'verified_legacy_current_projection','enrollment_id'=>2137]])]);
        foreach ([[44210,2476,456,40,100],[44211,2520,458,63,300],[44212,2528,514,28,150]] as [$id,$from,$subject,$grade,$max]) {
            DB::table('lessons')->insert(['id'=>$subject,'class_id'=>57,'name'=>'Subject '.$subject,'max_mark'=>$max]);
            $fields = ['class_id'=>57,'lesson_id'=>$subject,'mark'=>$max];
            $exam = $this->exam(2,['id'=>$from,'room_id'=>164]+$fields);
            $this->exam(2,['id'=>$from+1,'room_id'=>176]+$fields);
            app(AssessmentEquivalenceService::class)->createdTogether([$from,$from+1]);
            $this->result($exam,$grade,['id'=>$id,'user_id'=>1444,'Created_at'=>now()->subHours(2)]);
        }
        return app(ReviewedResultRepair::class);
    }

    public function test_reviewed_originals_are_atomic_idempotent_and_counted_once()
    {
        $repair = $this->reviewedFixture();
        $original = DB::table('exam_result2')->get()->toJson();
        $plan = $repair->preview();
        $this->assertSame(0,$plan['linked']);
        foreach ($plan['originals'] as [$from,$to]) {
            $this->assertSame('conflict',app(AssessmentContinuityService::class)->resolve(\App\Exams2::find($to),[1444])[1444]['state']);
        }
        $this->actingAs($this->teacher);
        try { $repair->approve($plan['hash']); $this->fail('Teacher approved repair'); }
        catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) { $this->assertSame(403,$e->getStatusCode()); }
        $this->actingAs($this->admin);
        try { $repair->approve('stale'); $this->fail('Stale plan accepted'); }
        catch (\RuntimeException $e) { $this->assertStringContainsString('evidence',$e->getMessage()); }
        DB::statement("CREATE TRIGGER stop_second BEFORE INSERT ON student_academic_visit_records
            WHEN NEW.record_id=44211 BEGIN SELECT RAISE(ABORT,'forced rollback'); END");
        try { $repair->approve($plan['hash']); $this->fail('Trigger did not fire'); }
        catch (\Illuminate\Database\QueryException $e) { $this->assertStringContainsString('forced rollback',$e->getMessage()); }
        $this->assertSame(0,DB::table(AcademicVisitRecords::TABLE)->count());
        DB::statement('DROP TRIGGER stop_second');
        $this->assertSame(3,$repair->approve($plan['hash'])['linked']);
        $this->assertSame(3,$repair->approve($plan['hash'])['linked']);
        $this->assertSame(3,DB::table(AcademicVisitRecords::TABLE)->count());
        $this->assertSame($original,DB::table('exam_result2')->get()->toJson());
        foreach ($plan['originals'] as $id=>[$from,$to,$lesson,$grade]) {
            $read = app(GradebookReadService::class)->read(\App\Room::find(176),\App\Lesson::find($lesson),[1444]);
            $this->assertEquals($grade,$read['marks'][1444][20]['total']);
            $this->assertEquals($id,$read['assessments']->first()['results'][1444]['result_id']);
            try { app(AssessmentContinuityService::class)->assertWritable(\App\Exams2::find($to),1444); $this->fail('Carried grade writable'); }
            catch (\Illuminate\Validation\ValidationException $e) { $this->assertNotEmpty($e->errors()); }
        }
    }

    public function test_reviewed_originals_reject_changed_equivalent()
    {
        $repair = $this->reviewedFixture();
        $plan = $repair->preview();
        $this->result(\App\Exams2::find(2529),0,['user_id'=>1444]);
        try { $repair->approve($plan['hash']); $this->fail('Competing zero ignored'); }
        catch (\RuntimeException $e) { $this->assertStringContainsString('evidence',$e->getMessage()); }
        $this->assertSame(0,DB::table(AcademicVisitRecords::TABLE)->count());
    }

    private function mappedTransferFixture()
    {
        $f = $this->historyFixture();
        $this->activateVisits();
        $this->actingAs($this->admin);
        $peer = $this->exam(2,['room_id'=>133]);
        app(AssessmentEquivalenceService::class)->createdTogether([$f['exam']->id,$peer->id]);
        return [$f,$peer];
    }

    public function test_mapped_transfer_observed_room_needs_independent_evidence()
    {
        [$f,$peer] = $this->mappedTransferFixture();
        $this->transferUxProjection($f['old']);
        $this->transferUxPost()->assertSessionHas('warning',__('student_transfer.validation.historical_ownership'));
        $this->assertSame(0,DB::table('student_placement_reconciliations')->count());
        $this->assertDatabaseHas('room_student',['student_id'=>41,'room_id'=>132]);
        DB::table('exam_result2')->where('id',$f['result']->id)->update(['Created_at'=>now()->subHour()]);
        $this->transferUxPost()->assertSessionHas('success');
        $this->assertSame('carried',app(AssessmentContinuityService::class)->resolve($peer,[41])[41]['state']);
        $this->assertSame(0.0,app(AssessmentContinuityService::class)->resolve($peer,[41])[41]['value']);
    }

    public function test_mapped_transfer_competition_and_invalid_context_roll_back()
    {
        [$f,$peer] = $this->mappedTransferFixture();
        $this->result($peer,14);
        $this->transferUxPost()->assertSessionHas('warning',__('student_transfer.validation.competing_results'));
        $this->assertSame(0,DB::table(AcademicVisitRecords::TABLE)->count());
        DB::table('exam_result2')->where('exam_id',$peer->id)->update(['result'=>null,'lesson_id'=>999]);
        $this->transferUxPost()->assertSessionHas('warning',__('student_transfer.validation.invalid_assessment_history'));
        $this->assertSame(0,DB::table('student_transfer_histories')->count());
    }

    public function test_mapped_transfer_bulk_interval_and_empty_destination_keep_zero()
    {
        [$f,$peer] = $this->mappedTransferFixture();
        $this->result($peer,null,['status'=>0,'show_result'=>0]);
        DB::table('exam_result2')->where('id',$f['result']->id)->update(['Created_at'=>now()->subHour()]);
        $this->post('/SMT/admin/students/bulk-transfer',[
            'student_ids'=>[41],'class_change_id'=>2,'room_change_id'=>133
        ])->assertSessionHas('success');
        $this->assertDatabaseHas(AcademicVisitRecords::TABLE,['record_type'=>'modern_result','placement_id'=>$f['old'],
            'record_id'=>$f['result']->id,'evidence'=>'transfer:interval:admin:'.$this->admin->id]);
        $this->assertSame('carried',app(AssessmentContinuityService::class)->resolve($peer,[41])[41]['state']);
        $this->assertDatabaseHas('room_student',['student_id'=>42,'room_id'=>132]);
    }

    public function test_mapped_transfer_missing_definition_stops_before_closure()
    {
        [$f] = $this->mappedTransferFixture();
        DB::table('exam_result2')->where('id',$f['result']->id)->update(['exam_id'=>99999]);
        $this->transferUxPost()->assertSessionHas('warning',__('student_transfer.validation.invalid_assessment_history'));
        $this->assertDatabaseHas('student_academic_placements',['id'=>$f['old'],'status'=>'active']);
    }

    public function test_mapped_transfer_serialized_grade_then_stale_teacher_retry()
    {
        [$f,$peer] = $this->mappedTransferFixture();
        $this->actingAs($this->teacher);
        $writer = app(\App\Services\TeacherAssessmentService::class);
        $writer->save($f['exam']->id,41,132,409,21,$f['result']->id);
        $this->visitMove(133);
        $this->actingAs($this->teacher);
        try { $writer->save($f['exam']->id,41,132,409,22,$f['result']->id); $this->fail('Stale save accepted'); }
        catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) { $this->assertSame(403,$e->getStatusCode()); }
        $this->assertSame(21.0,app(AssessmentContinuityService::class)->resolve($peer,[41])[41]['value']);
        $this->assertSame(1,DB::table('exam_result2')->where('user_id',41)->count());
    }
}
