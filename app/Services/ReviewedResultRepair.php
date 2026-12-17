<?php

namespace App\Services;

use App\Exam_result2;
use App\Exams2;
use App\StudentAcademicPlacement;
use Illuminate\Support\Facades\DB;

/** One reviewed case only. No HTTP endpoint or automatic application. */
final class ReviewedResultRepair
{
    // original result => [original exam, equivalent, subject, earned, maximum]
    private const PLAN = [
        44210 => [2476,2477,456,40,100],
        44211 => [2520,2521,458,63,300],
        44212 => [2528,2529,514,28,150],
    ];

    public function preview(): array
    {
        return $this->inspect(false);
    }

    public function approve(string $reviewedHash): array
    {
        $actor = auth('web')->user();
        abort_unless($actor && (string)$actor->type === '2' && $actor->can('edit_student')
            && $actor->can('student_marks'),403);
        return DB::transaction(function () use ($reviewedHash,$actor) {
            $plan = $this->inspect(true);
            $this->check(hash_equals($plan['hash'],$reviewedHash));
            if ($plan['linked'] === 3) return $plan;
            $placement = StudentAcademicPlacement::findOrFail(2309);
            foreach (array_keys(self::PLAN) as $id) {
                app(AcademicVisitRecords::class)->bind(Exam_result2::findOrFail($id),$placement,
                    'review:r1:t1066:admin:'.$actor->id.':'.$reviewedHash);
            }
            $after = $this->inspect(true);
            $this->check($after['linked'] === 3 && hash_equals($reviewedHash,$after['hash']));
            return $after;
        });
    }

    private function check($ok): void
    {
        if (!$ok) throw new \RuntimeException('Historical repair evidence changed or ambiguous; review again.');
    }

    private function inspect(bool $lock): array
    {
        $query = function ($builder) use ($lock) {
            return $lock ? $builder->lockForUpdate() : $builder;
        };
        $student = $query(DB::table('students')->where('id',1444))->first();
        $this->check($student && $student->lifecycle_status === 'active'
            && $query(DB::table('users')->where('student_id',1444))->pluck('id')->all() == [1657]);
        $this->check($query(DB::table('years')->where('current_year',1))->pluck('id')->all() == [6]);
        $enrollment = $query(DB::table('room_student')->where('student_id',1444)->where('year_id',6))->get();
        $this->check($enrollment->count() === 1 && $enrollment[0]->id == 2137 && $enrollment[0]->room_id == 176);
        $history = $query(StudentAcademicPlacement::whereStudentId(1444)->whereYearId(6)->orderBy('id'))->get();
        $this->check($history->count() === 3 && $history->where('class_id',57)->count() === 3);
        [$old,$source,$current] = $history->all();
        $this->check($old->id == 2032 && $old->room_id == 176 && $old->status === 'closed'
            && $source->id == 2309 && $source->room_id == 164 && $source->status === 'closed'
            && $source->reason === 'verified_current_observation' && $source->term_id === null
            && $current->id == 2310 && $current->room_id == 176 && $current->status === 'active' && !$current->effective_to);
        $transfer = $query(DB::table('student_transfer_histories')->where('student_id',1444)->where('year_id',6))->get();
        $this->check($transfer->count() === 1);
        $t = $transfer[0];
        $this->check($t->id == 1066 && $t->from_room_id == 164 && $t->to_room_id == 176
            && $t->from_placement_id == 2309 && $t->to_placement_id == 2310 && $t->previous_room_student_id == 2137
            && $t->from_class_id == 57 && $t->to_class_id == 57 && $t->user_id == 1657);
        $audit = $query(DB::table('student_placement_reconciliations')->where('student_id',1444)->where('year_id',6))->get();
        $this->check($audit->count() === 1);
        $a = $audit[0];
        $snapshot = json_decode($a->before_snapshot,true);
        $this->check($a->id == 1 && $a->from_placement_id == 2032 && $a->observed_placement_id == 2309
            && $a->observed_room_id == 164 && ($snapshot['enrollment']['room_id'] ?? null) == 164
            && ($snapshot['enrollment']['student_id'] ?? null) == 1444 && ($snapshot['enrollment']['year_id'] ?? null) == 6
            && ($snapshot['enrollment']['id'] ?? null) == 2137
            && ($snapshot['historical_transition_date'] ?? null) === 'unknown'
            && ($snapshot['verification_evidence']['basis'] ?? null) === 'verified_legacy_current_projection'
            && ($snapshot['verification_evidence']['enrollment_id'] ?? null) == 2137
            && $a->confirmed_at === $old->getRawOriginal('effective_to')
            && $a->confirmed_at === $source->getRawOriginal('effective_from')
            && $a->confirmed_at === $source->getRawOriginal('effective_to')
            && $a->confirmed_at === $current->getRawOriginal('effective_from'));
        $resolver = app(HistoricalResultAttribution::class);
        $evidence = [$enrollment,$history->map->getAttributes(),$t,$a];
        $linked = 0;
        foreach (self::PLAN as $id=>[$from,$to,$lesson,$grade,$max]) {
            $identity = $query(DB::table('assessment_equivalence_members')->where('exam_id',$from))->value('identity');
            $this->check($identity);
            $group = $query(DB::table('assessment_equivalence_members')->where('identity',$identity)->orderBy('id'))->get();
            $resolver->validateGroup($group,6);
            $this->check($group->where('exam_id',$to)->where('room_id',176)->count() === 1);
            $rows = $query(Exam_result2::whereUserId(1444)->whereIn('exam_id',$group->pluck('exam_id')))->get();
            $this->check($rows->count() === 1);
            $row = $rows[0];
            $exam = Exams2::findOrFail($from);
            $this->check($row->id == $id && $row->exam_id == $from && $row->room_id == 164 && $row->lesson_id == $lesson
                && $row->class_id == 57 && $row->term_id == 20 && $row->status == 1 && $row->show_result == 1
                && $row->result == $grade && $exam->mark == $max && $exam->type == 2);
            $link = $query(DB::table(AcademicVisitRecords::TABLE)->where('record_type','modern_result')->where('record_id',$id))->first();
            [$kind] = $resolver->classify($row,$exam,$history,$link);
            $projection = app(AssessmentContinuityService::class)->resolve(Exams2::findOrFail($to),[1444])[1444] ?? [];
            if ($link) {
                $this->check($kind === 'explicit' && $link->placement_id == 2309 && ($projection['state'] ?? '') === 'carried'
                    && $projection['result_id'] == $id && $projection['value'] == $grade);
                $linked++;
            } else {
                $this->check($kind === 'ambiguous' && ($projection['state'] ?? '') === 'conflict' && !isset($projection['reason']));
            }
            $evidence[] = [$group,$row->getAttributes(),$exam->getAttributes(),Exams2::findOrFail($to)->getAttributes()];
        }
        $this->check($linked === 0 || $linked === 3);
        return ['hash'=>hash('sha256',json_encode($evidence,JSON_THROW_ON_ERROR)), 'linked'=>$linked,
            'placement'=>2309,'originals'=>self::PLAN];
    }
}
