<?php

namespace App\Services;

use App\Exam_result2;
use App\Exams2;
use App\StudentAcademicPlacement;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/** Classify originals, never synthesize a grade or a historical enrollment interval. */
final class HistoricalResultAttribution
{
    public function classify($row, $exam, $placements, $link, $observation = null): array
    {
        $invalid = ['invalid_context', null];
        if (!$exam || (int)$row->exam_id !== (int)$exam->id
            || ($row->type !== null && (int)$row->type !== (int)$exam->type)) return $invalid;
        foreach (['class_id','room_id','term_id','lesson_id'] as $field) {
            if (!$exam->$field || (int)$row->$field !== (int)$exam->$field) return $invalid;
        }
        $earned = trim((string)$row->result) !== '';
        $value = GradebookReadService::number($row->result);
        $max = GradebookReadService::number($exam->mark);
        if ($earned && ($value === null || $max === null || $value > $max)) return $invalid;

        $history = $placements->filter(function ($p) use ($row) {
            return (int)$p->student_id === (int)$row->user_id && (int)$p->room_id === (int)$row->room_id
                && (int)$p->class_id === (int)$row->class_id;
        });
        $possible = $history->filter(function ($p) use ($row) {
            return (!$p->term_id || (int)$p->term_id === (int)$row->term_id)
                && $p->effective_from && (($p->status === 'active' && !$p->effective_to)
                    || (in_array($p->status,['closed','withdrawn'],true) && $p->effective_to && $p->effective_to->gte($p->effective_from)));
        });
        if ($link) {
            $p = $possible->firstWhere('id',$link->placement_id);
            return $p && (int)$link->student_id === (int)$row->user_id && (int)$link->room_id === (int)$row->room_id
                && (int)$link->year_id === (int)$p->year_id ? ['explicit',$p] : $invalid;
        }
        $at = $row->getRawOriginal('created_at') ?: $row->getRawOriginal('Created_at');
        if ($at && !app(AssessmentEntryWindow::class)->date($at)) return ['ambiguous',null];
        $matches = $possible->filter(function ($p) use ($at,$history) {
            if ($p->reason === 'verified_current_observation') return false;
            if (!$at) return $history->count() === 1;
            return $at >= $p->getRawOriginal('effective_from')
                && $at <= ($p->getRawOriginal('effective_to') ?: now()->toDateTimeString());
        });
        if ($matches->count() === 1) return [$at ? 'interval' : 'unique_original', $matches->first()];

        // Only a still-open observation with independent enrollment evidence can
        // anchor an older result. A closed observation needs explicit review.
        $p = $possible->first();
        if ($at && $observation && $history->count() === 1 && $p && $p->status === 'active'
            && $p->reason === 'verified_current_observation' && $observation->observed_placement_id == $p->id
            && $observation->observed_room_id == $p->room_id && $observation->student_id == $p->student_id
            && $observation->year_id == $p->year_id && $observation->confirmed_at === $p->getRawOriginal('effective_from')) {
            $snapshot = json_decode($observation->before_snapshot,true);
            $proof = $snapshot['verification_evidence'] ?? [];
            $context = $proof['context'] ?? [];
            if (($proof['basis'] ?? '') === 'verified_legacy_current_projection'
                && ($snapshot['enrollment']['student_id'] ?? null) == $p->student_id
                && ($snapshot['enrollment']['year_id'] ?? null) == $p->year_id
                && ($snapshot['enrollment']['room_id'] ?? null) == $p->room_id
                && !empty($proof['enrollment_id']) && ($snapshot['enrollment']['id'] ?? null) == $proof['enrollment_id']
                && ($context['legacy_projection'] ?? false) === true
                && ($context['room_id'] ?? null) == $p->room_id
                && ($context['placement_id'] ?? null) == $observation->from_placement_id
                && !empty($context['effective_from']) && $at > $context['effective_from']
                && $at < $observation->confirmed_at) return ['verified_projection',$p];
        }
        return ['ambiguous',null];
    }

    /** Caller owns the student, year and enrollment locks. */
    public function beforeTransfer($source, $target): void
    {
        $visits = app(AcademicVisitRecords::class);
        if (!$visits->enabled()) return;
        if (!DB::transactionLevel()) throw new \LogicException('Transfer transaction required');
        $year = $source->year_id;
        $student = $source->student_id;
        $placements = StudentAcademicPlacement::whereStudentId($student)->whereYearId($year)->lockForUpdate()->get();
        $observation = DB::table('student_placement_reconciliations')->where('observed_placement_id',$source->id)
            ->lockForUpdate()->first();
        $rooms = [$source->room_id,$target->id];
        $terms = DB::table('term_years')->where('year_id',$year)->pluck('id');
        $rows = Exam_result2::whereUserId($student)->where(function ($q) use ($terms,$rooms) {
            $q->whereIn('term_id',$terms)->orWhereIn('room_id',$rooms);
        })->orderBy('id')->lockForUpdate()->get();
        if ($rows->isEmpty()) return;
        $exams = Exams2::whereIn('id',$rows->pluck('exam_id'))->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        $members = collect();
        if (Schema::hasTable('assessment_equivalence_members')) {
            $members = DB::table('assessment_equivalence_members')->whereIn('identity',function ($q) use ($exams) {
                $q->select('identity')->from('assessment_equivalence_members')->whereIn('exam_id',$exams->keys());
            })->orderBy('id')->lockForUpdate()->get()->groupBy('identity');
        }
        $links = DB::table(AcademicVisitRecords::TABLE)->where('record_type','modern_result')
            ->whereIn('record_id',$rows->pluck('id'))->lockForUpdate()->get()->keyBy('record_id');
        $identities = [];
        foreach ($members as $identity=>$group) {
            if (!$group->whereIn('room_id',$rooms)->count()) continue;
            $this->validateGroup($group,$year);
            foreach ($group as $member) $identities[$member->exam_id] = $identity;
        }
        $earned = $seen = [];
        foreach ($rows as $row) {
            $exam = $exams->get($row->exam_id);
            $identity = $identities[$row->exam_id] ?? null;
            if (!$identity && !in_array($row->room_id,$rooms) && (!$exam || !in_array($exam->room_id,$rooms))) continue;
            if (!$exam || !$terms->contains($exam->term_id) || isset($seen[$exam->id])
                || !\App\Room::whereKey($exam->room_id)->whereYearId($year)->whereClassId($exam->class_id)->exists()
                || !\App\Lesson::whereKey($exam->lesson_id)->whereClassId($exam->class_id)->exists()) $this->reject();
            $seen[$exam->id] = true;
            if ($identity && trim((string)$row->result) !== '') {
                if (isset($earned[$identity])) $this->reject('competing_results');
                $earned[$identity] = true;
            }
            [$kind,$placement] = $this->classify($row,$exam,$placements,$links->get($row->id),$observation);
            if ($kind === 'invalid_context') $this->reject();
            if ($kind === 'explicit') continue;
            if (!$placement) {
                // First arrival: an unused roster placeholder has no old visit to bind.
                if ($row->room_id == $target->id && !$placements->contains('room_id',$target->id)
                    && $this->emptyParticipation($row)) continue;
                // Unmapped source-only history stays in the existing legacy bucket.
                if (!$identity && $row->room_id != $target->id) continue;
                if ($this->emptyParticipation($row) && $row->room_id != $target->id) continue;
                $this->reject('historical_ownership');
            }
            $evidence = 'transfer:'.$kind.':admin:'.auth()->id();
            if ($kind === 'verified_projection') $evidence .= ':reconciliation:'.$observation->id;
            $visits->bind($row,$placement,$evidence);
        }
    }

    private function emptyParticipation($row): bool
    {
        foreach (['result','traditional_result','selected_ques','user_answers','start_time','end_time'] as $field) {
            if (trim((string)$row->$field) !== '') return false;
        }
        return !$row->status && !$row->medal;
    }

    public function validateGroup($group, $year): void
    {
        $query = Exams2::whereIn('id',$group->pluck('exam_id'))->orderBy('id');
        if (DB::transactionLevel()) $query->lockForUpdate();
        $definitions = $query->get()->keyBy('id');
        $first = null;
        foreach ($group as $member) {
            $exam = $definitions->get($member->exam_id);
            if (!$exam || $exam->room_id != $member->room_id || $member->year_id != $year) $this->reject();
            try {
                $context = app(AssessmentEquivalenceService::class)->context($exam);
            } catch (ValidationException $e) { $this->reject(); }
            if ($first !== null && $first !== $context) $this->reject();
            foreach ($context as $key=>$value) if ((float)$member->$key !== (float)$value) $this->reject();
            $first = $context;
        }
    }

    private function reject($key = 'invalid_assessment_history')
    {
        throw new \RuntimeException('student_transfer.validation.'.$key);
    }
}
