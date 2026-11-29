<?php

namespace App\Http\Controllers;

use App\Invoice;
use App\Report_card;
use App\Report_card_details;
use App\Base_subjects;
use App\Classe;
use App\Day;
use App\Exam_result;
use App\Exam_result2;
use App\Exam_file;
use Illuminate\Support\Facades\Session;
use App\Lecture;
use App\Lecture_time;
use App\Lesson;
use App\Studentfcmtoken;
use App\Student_vaccine;
use App\Term_year;
use App\Transport_invoice;
use App\Google_meet;
use App\Lesson_room_teacher_lecture_time;
use App\Lesson_teacher_room_term_exam;
use App\Room;
use App\Room_student;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Foundation\Auth\AuthenticatesUsers;
use App\Message;
use App\Question;
use App\Schedule;
use App\Teacher_event;
use App\About_us;
use App\Student_detail;
use App\Objection;
use App\Student;
use App\StudentAcademicPlacement;
use App\Exams2;
use App\Student_lesson_teacher_room_term_exam;
use App\Student_schedule_tracer;
use App\Students_mark;
use App\Teacher;
use App\Teacher_room_lesson;
use App\User;
use App\Certificate;
use App\Term;
use App\Modification_Request;
use App\Certificate_Fields;
use App\Year;
use App\Image_Invoice;
use App\Medal;
use App\Class_cost;
use App\Notification;
use Carbon\Carbon;
use DateTime;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use RealRashid\SweetAlert\Facades\Alert;
use Cartalyst\Stripe\Laravel\Facades\Stripe;
use Illuminate\Support\Facades\DB;
use App\Exam_result_tester;
//electronic section
use App\Electronic_file;
use App\Electronic_section;
use App\Super_file;
use App\Rewards_and_sanction;
use App\Rewad_and_sanction_student;
use App\Exam_question;
use App\School_data;
class StudentHistoryReaderBeforeP2 extends studentscontroller
{
    public function academic_record_show($placement_id)
    {
        $student = Student::findOrFail(auth()->user()->student_id);
        $currentYear = Year::where('current_year', '1')->first();
        $history = app(\App\Services\StudentAcademicHistory::class);
        $placement = $history->placement($placement_id);
        $yearPlacements = $history->movements($placement);

        abort_unless($currentYear && (int) $placement->year_id <= (int) $currentYear->id, 404);

        $roomId = $placement->room_id;
        $yearId = $placement->year_id;
        $visits = app(\App\Services\AcademicVisitRecords::class);
        $legacyContext = $visits->enabled() && request()->boolean('legacy_context');
        $read = function ($model) use ($visits, $placement, $legacyContext) {
            return $visits->historical($model::withoutGlobalScope('academic_visit'), (new $model)->getTable(), $placement, $legacyContext)
                ->orderBy('id')->get();
        };
        $marks = $read(Students_mark::class);
        $reportCards = $read(Report_card::class);
        $examResults = $read(Exam_result::class);
        $quizResults = $read(Exam_result2::class);
        $submissions = $read(Student_lesson_teacher_room_term_exam::class);
        $examFiles = $read(Exam_file::class);
        $hasLegacyContext = false;
        if ($visits->enabled()) {
            foreach ([Students_mark::class, Report_card::class, Exam_result::class, Exam_result2::class,
                Student_lesson_teacher_room_term_exam::class, Exam_file::class, Certificate::class] as $model) {
                if ($visits->historical($model::withoutGlobalScope('academic_visit'), (new $model)->getTable(), $placement, true)->exists()) {
                    $hasLegacyContext = true;
                }
            }
        }
        $certificates = $read(Certificate::class);

        $decodeAcademicValue = function ($value) {
            if (!is_string($value) || trim($value) === '') {
                return [];
            }

            $decoded = json_decode($value, true);
            return is_array($decoded) ? $decoded : [];
        };
        $readableValue = function ($value) {
            return is_scalar($value) && $value !== '' ? (string) $value : null;
        };

        $markLessonIds = [];
        foreach ($marks as $record) {
            foreach (['mark','mark2','result','result1','result2'] as $field) {
                $markLessonIds = array_merge($markLessonIds,array_keys($decodeAcademicValue($record->$field)));
            }
        }
        $lessonIds = array_unique(array_merge(
            $markLessonIds,
            $examResults->pluck('lesson_id')->filter()->all(),
            $quizResults->pluck('lesson_id')->filter()->all(),
            $submissions->pluck('lesson_id')->filter()->all(),
            $examFiles->pluck('lesson_id')->filter()->all(),
            $certificates->pluck('lesson_id')->filter()->all()
        ));
        $lessonsById = Lesson::whereIn('id', $lessonIds)->get()->keyBy('id');

        $markLabels = [
            'oral' => 'شفهي',
            'homework' => 'وظائف',
            'activities' => 'نشاط',
            'quize' => 'مذاكرة',
            'exam' => 'امتحان',
        ];
        $markRows = [];
        foreach ($marks as $markRecord) {
        $markValues = $decodeAcademicValue($markRecord->mark);
        $secondTermMarkValues = $decodeAcademicValue($markRecord->mark2);
        $resultValues = $decodeAcademicValue($markRecord->result);
        $termOneValues = $decodeAcademicValue($markRecord->result1);
        $termTwoValues = $decodeAcademicValue($markRecord->result2);
        foreach ($lessonIds as $lessonId) {
            $components = [];
            foreach (['term_one' => $markValues, 'term_two' => $secondTermMarkValues] as $termLabel => $values) {
                foreach ($markLabels as $key => $label) {
                    $value = $readableValue(optional((object) ($values[$lessonId] ?? []))->{$key});
                    if ($value !== null) {
                        $components[] = ['label' => __('gradebook.'.$termLabel).' - '.$label, 'value' => $value];
                    }
                }
            }
            $yearValue = $readableValue(optional((object) ($resultValues[$lessonId] ?? []))->year_result);
            $termOneValue = $readableValue(optional((object) ($termOneValues[$lessonId] ?? []))->term1_result);
            $termTwoValue = $readableValue(optional((object) ($termTwoValues[$lessonId] ?? []))->term2_result);
            if ($components || $yearValue !== null || $termOneValue !== null || $termTwoValue !== null) {
                $markRows[] = [
                    'subject' => optional($lessonsById->get($lessonId))->name ?: 'مادة غير محددة',
                    'components' => $components,
                    'term_one' => $termOneValue,
                    'term_two' => $termTwoValue,
                    'year' => $yearValue,
                ];
            }
        }

        }
        $termIds = $examResults->pluck('term_id')
            ->merge($quizResults->pluck('term_id'))
            ->merge($examResults->map(function ($item) {
                return optional($item->exam)->term_id;
            }))
            ->merge($quizResults->map(function ($item) {
                return optional($item->exam)->term_id;
            }))
            ->filter()
            ->unique()
            ->values();
        $termsById = Term_year::where('year_id',$yearId)->whereIn('id', $termIds)->get()->keyBy('id');
        $assessmentType = function ($type, $legacy) {
            if ($legacy) {
                return in_array((string) $type, ['2', '11'], true) ? 'مذاكرة' : (in_array((string) $type, ['3', '6'], true) ? 'امتحان' : 'اختبار');
            }
            return (string) $type === '1' ? 'امتحان' : ((string) $type === '2' ? 'مذاكرة' : 'اختبار');
        };
        $assessmentRows = [];
        foreach ($examResults as $result) {
            $assessment = $result->exam;
            $termId = $result->term_id ?: optional($assessment)->term_id;
            $assessmentRows[] = [
                'subject' => optional(optional($assessment)->lesson)->name ?: optional($lessonsById->get($result->lesson_id))->name ?: 'مادة غير محددة',
                'name' => optional($assessment)->name_exam ?: optional($assessment)->name_quize ?: optional($assessment)->name_quize1 ?: 'تقييم محفوظ',
                'type' => $assessmentType(optional($assessment)->type, true),
                'term' => optional($termsById->get($termId))->term ?: 'فصل غير محدد',
                'result' => $this->studentResultPublished($result) ? ($readableValue($result->result) ?? 'غير مرصودة') : __('student_assessments.hidden'),
                'maximum' => null,
            ];
        }
        foreach ($quizResults as $result) {
            $assessment = $result->exam;
            $termId = $result->term_id ?: optional($assessment)->term_id;
            $assessmentRows[] = [
                'subject' => optional(optional($assessment)->lesson)->name ?: optional($lessonsById->get($result->lesson_id))->name ?: 'مادة غير محددة',
                'name' => optional($assessment)->name ?: 'تقييم محفوظ',
                'type' => $assessmentType(optional($assessment)->type, false),
                'term' => optional($termsById->get($termId))->term ?: 'فصل غير محدد',
                'result' => $this->studentResultPublished($result) ? ($readableValue($result->result) ?? 'غير مرصودة') : __('student_assessments.hidden'),
                'maximum' => $readableValue(optional($assessment)->mark),
            ];
        }

        $fileRows = $submissions->map(function ($item) use ($lessonsById, $placement) {
            return [
                'download' => $item->file ? route('dashboard.student.academic_record.submission', [$placement->id, 'lesson', $item->id]) : null,
                'type' => ((string) $item->type === '1' ? 'اختبار' : ((string) $item->type === '2' ? 'مذاكرة' : 'امتحان')),
                'subject' => optional($lessonsById->get($item->lesson_id))->name ?: 'مادة غير محددة',
                'format' => $item->extension ?: 'ملف مرفوع',
            ];
        });
        $fileRows = $fileRows->concat($examFiles->map(function ($item) use ($lessonsById, $placement) {
            return [
                'download' => $item->file ? route('dashboard.student.academic_record.submission', [$placement->id, 'exam', $item->id]) : null,
                'type' => 'ملف امتحان',
                'subject' => optional($lessonsById->get($item->lesson_id))->name ?: 'مادة غير محددة',
                'format' => $item->extension ?: 'ملف مرفوع',
            ];
        }))->values();
        $reportRows = $reportCards->map(function ($card) use ($readableValue) {
            $final = $readableValue($card->final_result);
            return [
                'status' => $final ?? 'بطاقة نتائج محفوظة',
                'attendance' => $readableValue($card->student_attendance),
            ];
        });
        $certificateRows = $certificates->map(function ($certificate) use ($lessonsById) {
            return [
                'subject' => optional($lessonsById->get($certificate->lesson_id))->name ?: 'شهادة أكاديمية',
                'label' => 'شهادة محفوظة',
            ];
        });

        $room = $placement->room;
        $room_id = optional($room)->id;
        $class = $placement->classRoom ?: optional($room)->classes;
        $school_data = School_data::first();

        $gradesVisible = $this->studentResultsPagesEnabled();
        if (!$gradesVisible) {
            foreach ($markRows as &$row) {
                $row['components'] = [];
                $row['term_one'] = $row['term_two'] = $row['year'] = null;
            }
            unset($row);
            foreach ($assessmentRows as &$row) {
                $row['result'] = __('student_assessments.hidden');
                $row['maximum'] = null;
            }
            unset($row);
            $reportRows = $reportRows->map(function ($row) {
                $row['status'] = __('student_assessments.hidden');
                return $row; // Attendance is not a grade and stays available.
            });
            // Do not leave raw grade-bearing models in view data/embedded JSON.
            $marks = $reportCards = $examResults = $quizResults = collect();
        }

        return view('students.academic_record_show', compact(
            'school_data', 'student', 'placement', 'yearPlacements', 'currentYear', 'room', 'room_id', 'class', 'gradesVisible', 'legacyContext', 'hasLegacyContext',
            'marks', 'reportCards', 'examResults', 'quizResults',
            'submissions', 'examFiles', 'certificates', 'markRows',
            'assessmentRows', 'fileRows', 'reportRows', 'certificateRows'
        ));
    }

    private function studentResultPublished($result)
    {
        return $this->studentResultsPagesEnabled()
            && app(\App\Services\StudentResultsVisibility::class)->published($result);
    }
}
