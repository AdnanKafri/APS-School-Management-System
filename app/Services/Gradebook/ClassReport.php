<?php

namespace App\Services\Gradebook;

use App\{Classe, Exam_result, Exam_result2, Exams2, Lesson, Lesson_teacher_room_term_exam, Room, Term_year, Year};
use App\Services\{AcademicVisitReadContext, AssessmentContextReadSnapshot, AssessmentContinuityService, CurrentStudentMembership, GradebookReadService};
use Illuminate\Support\Facades\{DB, Schema};

/** Request-local read model. No stored totals, publication changes or assessment remapping. */
final class ClassReport
{
    public function build(Classe $class): array
    {
        $years = Year::where('current_year',1)->limit(2)->get();
        abort_unless($years->count() === 1,422,__('gradebook_report.context'));
        $year = $years->first();
        $terms = Term_year::where('year_id',$year->id)->where('current_term',1)->limit(2)->get();
        abort_unless($terms->count() === 1,422,__('gradebook_report.context'));
        $term = $terms->first();
        $rooms = Room::where('year_id',$year->id)->where('class_id',$class->id)->orderBy('id')->get()->keyBy('id');
        $subjects = Lesson::where('class_id',$class->id)->orderBy('id')->get(['id','name'])->keyBy('id');
        $membership = app(CurrentStudentMembership::class);
        $continuity = app(AssessmentContinuityService::class);
        $visitsReady = app(\App\Services\AcademicVisitRecords::class)->enabled();
        $rosters = $contexts = $people = [];
        foreach ($rooms as $room) {
            $roster = $membership->studentsQuery($year->id,$room->id)->orderBy('first_name')->orderBy('last_name')->orderBy('students.id')
                ->get(['students.id','students.first_name','students.last_name']);
            foreach ($roster as $student) {
                abort_if(isset($people[$student->id]),422,__('gradebook_report.context'));
                $people[$student->id] = ['id'=>$student->id,'name'=>trim($student->first_name.' '.$student->last_name),'room'=>$room->id];
            }
            $rosters[$room->id] = $roster->pluck('id')->all();
            $contexts[$room->id] = $roster->isEmpty() ? [] : $membership->assessmentEntryContexts($rosters[$room->id],$year->id,$room->id);
        }

        $modern = Exams2::whereIn('room_id',$rooms->keys())->where('class_id',$class->id)
            ->whereIn('lesson_id',$subjects->keys())->where('term_id',$term->id)->orderBy('id')->get();
        $legacyQuery = Lesson_teacher_room_term_exam::whereIn('room_id',$rooms->keys())
            ->whereIn('lesson_id',$subjects->keys())->where('term_id',$term->id)->orderBy('id');
        if (Schema::hasColumn('lesson_teacher_room_term_exam','upload_deleted_at')) $legacyQuery->whereNull('upload_deleted_at');
        $legacy = $legacyQuery->get();
        $members = Schema::hasTable('assessment_equivalence_members') ? DB::table('assessment_equivalence_members')
            ->whereIn('identity',function ($query) use ($modern) {
                $query->select('identity')->from('assessment_equivalence_members')->whereIn('exam_id',$modern->pluck('id'));
            })->get() : collect();
        $groups = $members->groupBy('identity');
        $byExam = $members->keyBy('exam_id');
        $definitions = $modern->keyBy('id')->union(Exams2::whereIn('id',$members->pluck('exam_id')->diff($modern->pluck('id')))->get()->keyBy('id'));
        $meta = new AssessmentContextReadSnapshot($definitions);
        $valid = [];
        foreach ($groups as $identity=>$group) {
            $valid[$identity] = $continuity->validGroup($group,$definitions->toBase()->only($group->pluck('exam_id')->all()),$meta);
        }
        $originals = Exam_result2::whereIn('exam_id',$definitions->keys())->whereIn('user_id',array_keys($people))->get();
        $old = Exam_result::whereIn('exam_id',$legacy->pluck('id'))->whereIn('user_id',array_keys($people))->where('status','1')->get();
        $visits = new AcademicVisitReadContext($originals->concat($old),$rooms->keys()->all());
        $history = DB::table('student_academic_placements')->where('year_id',$year->id)->where('class_id',$class->id)
            ->whereIn('student_id',array_keys($people))->get()->groupBy('student_id');
        $modernRows = $originals->toBase()->groupBy('exam_id');
        $legacyRows = $old->toBase()->groupBy('exam_id');
        $modernById = $originals->keyBy('id');
        $legacyById = $old->keyBy('id');
        $groupRows = $originals->filter(function ($row) use ($byExam) {return isset($byExam[$row->exam_id]);})
            ->groupBy(function ($row) use ($byExam) {return $byExam[$row->exam_id]->identity;});
        $modernRooms = $modern->groupBy('room_id');
        $legacyRooms = $legacy->filter(function ($exam) use ($legacyRows) {return isset($legacyRows[$exam->id]);})->groupBy('room_id');
        $roomNames = $rooms->pluck('name','id');
        $sections = $issues = $allCells = [];
        foreach ($rooms as $room) {
            $id = $room->id;
            $rosterSet = array_fill_keys($rosters[$id],true);
            $inRoster = function ($row) use ($rosterSet) {return isset($rosterSet[$row->user_id]);};
            $context = $contexts[$id];
            $project = function ($exam) use ($continuity,$context,$inRoster,$byExam,$valid,$definitions,$modernRows,$groupRows,$visits,$history,$roomNames,$year,$visitsReady) {
                $member = $byExam->get($exam->id);
                if (!$member) {
                    if (!$visitsReady) return [];
                    return $continuity->projectOriginal($exam,$modernRows->get($exam->id,collect())->filter($inRoster),$visits);
                }
                if ((int)$member->year_id !== (int)$year->id) {
                    return array_map(function () {return ['state'=>'conflict','value'=>null];},$context);
                }
                return $continuity->projectMapped($exam,$member,$valid[$member->identity],$definitions,$context,$history,
                    $groupRows->get($member->identity,collect())->filter($inRoster),$visits,$roomNames);
            };
            $modernSubjects = $modernRooms->get($id,collect())->groupBy('lesson_id');
            $legacySubjects = $legacyRooms->get($id,collect())->groupBy('lesson_id');
            $columns = $gapSubjects = $gaps = $rejected = $seen = [];
            foreach ($modernSubjects->keys()->merge($legacySubjects->keys())->unique()->sort() as $subject) {
                $targets = $modernSubjects->get($subject,collect());
                $older = $legacySubjects->get($subject,collect());
                $current = $modernRows->only($targets->pluck('id')->all())->map->filter($inRoster);
                $previous = $legacyRows->only($older->pluck('id')->all())->map->filter($inRoster)->filter->isNotEmpty();
                [$read,$errors] = app(GradebookReadService::class)->assessmentColumns($targets,$current,$older,$previous,$terms,$project,$visits);
                foreach ($errors as $error) $issues[$id.':'.$error] = true;
                foreach ($read as $column) {
                    $modernSource = $column['table'] === 'exams2';
                    if ($modernSource && $column['source'] === null) $column['type'] = 'other';
                    $member = $modernSource ? $byExam->get($column['id']) : null;
                    $column['identity'] = $member && $valid[$member->identity] ? 'verified:'.$member->identity : $column['key'];
                    // Remove only a redundant, matching term suffix from display labels.
                    if (preg_match('/(?:ال)?فصل\s+(?:ال)?(أول|اول|ثاني|ثالث|رابع)/u',$term->term,$match)) {
                        $ordinal = in_array($match[1],['أول','اول']) ? '[أا]ول' : $match[1];
                        $short = preg_replace('/\s*\(\s*(?:ال)?فصل\s+(?:ال)?'.$ordinal.'\s*\)\s*$/u','',$column['name']);
                        $column['name'] = trim($short) ?: $column['name'];
                    }
                    $column['subject'] = $subjects[$subject]->name;
                    $column['cells'] = [];
                    foreach ($column['results'] as $student=>$result) {
                        $value = $result['value'] ?? null;
                        if (($result['state'] ?? '') === 'conflict' || !empty($column['ambiguous_container'])) {
                            $rejected[$column['key'].':'.$student] = true;
                            continue;
                        }
                        if ($value === null) continue;
                        $original = ($modernSource ? $modernById : $legacyById)->get($result['result_id']);
                        $max = $column['maximum'];
                        if (!$original || ($modernSource && ($max === null || $max <= 0))
                            || ($max !== null && ($max <= 0 || $value > $max))) {
                            $rejected[$column['key'].':'.$student] = true;
                            continue;
                        }
                        $key = $column['table'].':'.$original->id;
                        if (isset($seen[$key])) {
                            $issues[$id.':'.$column['key'].':repeated'] = true;
                            continue;
                        }
                        $seen[$key] = true;
                        $cell = ['value'=>$value,'maximum'=>$max,'subject'=>$subject,'student'=>$student,'original'=>$original->id,
                            'carried'=>($result['state'] ?? '') === 'carried','unpublished'=>(int)$original->show_result !== 1];
                        $column['cells'][$student] = $cell;
                        $allCells[$student][] = $cell;
                    }
                    unset($column['results']);
                    if ($column['cells']) $columns[] = $column;
                    else {
                        $gaps[$column['key']] = $column['subject'].' · '.$column['name'];
                        $gapSubjects[$column['key']] = $subject;
                    }
                }
            }
            // A graded sibling neither satisfies nor proves a second requirement.
            $graded = array_flip(array_column($columns,'lesson_id'));
            $clarify = array_intersect_key($gaps,array_filter($gapSubjects,function ($subject) use ($graded) {
                return isset($graded[$subject]);
            }));
            $sections[$id] = ['clarify'=>$clarify,'ungraded'=>array_diff_key($gaps,$clarify)] + ['id'=>$id,'name'=>$room->name,'roster'=>$rosters[$id],'columns'=>$columns,'empty'=>$gaps,'rejected'=>count($rejected)];
        }
        $report = app(ClassReportStatistics::class)->summarize(
            compact('year','term','class','people','sections','issues'),$allCells);
        $report['excludedNames'] = $subjects->only($report['excluded'])->pluck('name')->all();
        $report['comparisons'] = [];
        foreach ($sections as $room=>$section) {
            foreach ($report['sections'][$room]['columns'] as $column) {
                $key = $column['identity'];
                if (strpos($key,'verified:') === 0 && count($report['assessments'][$key]['rooms']) > 1) {
                    $report['comparisons'][$key][$room] = $column['stats'];
                }
            }
        }
        return $report;
    }
}
