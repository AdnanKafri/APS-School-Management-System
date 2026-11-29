<?php

namespace App\Http\Controllers\Admin;

use App\Classe;
use App\Http\Controllers\Controller;
use App\Room;
use App\Services\StudentGradeRestrictionService as Restrictions;
use App\Services\StudentResultsVisibility;
use App\Student;
use App\Year;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class StudentGradeRestrictionController extends Controller
{
    public function __construct()
    {
        $this->middleware(function ($request, $next) {
            app()->setLocale('ar');
            $user = $request->user('web');
            abort_unless($user && $user->exists && (string) $user->type === '2'
                && DB::table('users')->where('id', $user->getKey())->where('type', '2')->exists(), 403, __('student_grade_visibility.forbidden'));
            $response = $next($request);
            $response->headers->set('Cache-Control', 'private, no-store, max-age=0');
            return $response;
        });
    }

    public function index(Request $request, Restrictions $service, StudentResultsVisibility $visibility)
    {
        $activeYear = $this->currentYear();
        $yearId = optional($activeYear)->id;
        $filters = $this->filters($request, $yearId);
        $query = Student::query()->select('students.id', 'first_name', 'last_name', 'public_record_number');
        if (!empty($filters['search'])) {
            $search = trim($filters['search']);
            $like = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search).'%';
            $columns = ['first_name','last_name','first_name_en','last_name_en','public_record_number'];
            $query->where(function ($q) use ($search, $like, $columns) {
                foreach ($columns as $column) $q->orWhereRaw($column." LIKE ? ESCAPE '!'", [$like]);
                if (Restrictions::validStudentId($search)) $q->orWhere('students.id', (int) $search);
                $words = preg_split('/\s+/u', $search, -1, PREG_SPLIT_NO_EMPTY);
                if (count($words) > 1) $q->orWhere(function ($name) use ($words) {
                    foreach ($words as $word) $name->where(function ($part) use ($word) {
                        $like = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $word).'%';
                        foreach (['first_name','last_name','first_name_en','last_name_en'] as $column) $part->orWhereRaw($column." LIKE ? ESCAPE '!'", [$like]);
                    });
                });
            });
        }
        // The management list is current-year only; restrictions themselves remain identity-based.
        if ($activeYear) {
            $query->whereExists(function ($enrollment) use ($filters, $yearId) {
                $enrollment->selectRaw('1')->from('room_student as enrollment')
                    ->join('rooms as section', function ($join) {
                        $join->on('section.id', '=', 'enrollment.room_id')->on('section.year_id', '=', 'enrollment.year_id');
                    })->whereColumn('enrollment.student_id', 'students.id')->where('enrollment.year_id', $yearId);
                if (!empty($filters['class_id'])) $enrollment->where('section.class_id', $filters['class_id']);
                if (!empty($filters['room_id'])) $enrollment->where('section.id', $filters['room_id']);
            });
        } else $query->whereRaw('1 = 0');
        $students = $query->orderBy('first_name')->orderBy('last_name')->orderBy('students.id')
            ->paginate($filters['per_page'] ?? 25)->appends($filters);
        $enrollments = DB::table('room_student as enrollment')->join('rooms', function ($join) {
            $join->on('rooms.id', '=', 'enrollment.room_id')->on('rooms.year_id', '=', 'enrollment.year_id');
        })->join('classes', 'classes.id', '=', 'rooms.class_id')->where('enrollment.year_id', $yearId)
            ->whereIn('enrollment.student_id', $students->pluck('id')->all())->select('enrollment.student_id',
                'rooms.id as room_id', 'rooms.name as room_name', 'classes.name as class_name')->distinct()->get()->groupBy('student_id');
        $states = []; $actors = collect(); $available = false;
        try {
            $this->requireStorage();
            $states = $service->managementStates($students->pluck('id')->all());
            $actors = DB::table('users')->whereIn('id', array_filter(array_column($states, 'updated_by')))->pluck('name', 'id');
            $available = $activeYear !== null;
        } catch (\Throwable $e) { $this->storageFailure($e); }
        return response()->view('admin.student_grade_restrictions.index', [
            'students'=>$students, 'filters'=>$filters, 'activeYear'=>$activeYear,
            'classes'=>Classe::orderBy('id')->get(['id','name']),
            'sections'=>$this->sectionQuery($filters['class_id'] ?? null, $yearId)->get(['id','name']),
            'states'=>$states, 'actors'=>$actors, 'enrollments'=>$enrollments, 'available'=>$available,
            'globalEnabled'=>$visibility->enabled(),
            'globalStatus'=>app(\App\Services\GlobalGradeVisibilityAdminStatus::class)->snapshot(),
        ], $available ? 200 : 503);
    }

    public function sections(Request $request)
    {
        $activeYear = $this->currentYear();
        if (!$activeYear) return response()->json(['message'=>__('student_grade_visibility.year_unavailable'), 'sections'=>[]], 503);
        $yearId = $activeYear->id;
        $filters = $this->filters($request, $yearId, true);
        return response()->json(['sections'=>$this->sectionQuery($filters['class_id'], $yearId)->get(['id','name'])]);
    }

    public function history(Request $request, $studentId, Restrictions $service)
    {
        $student = Student::findOrFail($studentId, ['id','first_name','last_name','public_record_number']);
        try {
            $this->requireStorage();
            $state = $service->state($student->id);
            $events = DB::table(Restrictions::EVENTS.' as event')->leftJoin('users as actor', 'actor.id', '=', 'event.actor_id')
                ->where('event.student_id', $student->id)->orderByDesc('event.id')
                ->select('event.previous_restricted','event.new_restricted','event.created_at','event.source','actor.name as actor_name')->paginate(25);
        } catch (\Throwable $e) {
            $this->storageFailure($e);
            return response()->view('admin.student_grade_restrictions.history', compact('student') + ['available'=>false], 503);
        }
        return response()->view('admin.student_grade_restrictions.history', compact('student','state','events') + ['available'=>true]);
    }

    public function update(Request $request, Restrictions $service)
    {
        try {
            $data = Validator::make($request->all(), [
                'student_ids'=>'required|array|min:1|max:200', 'expected_revisions'=>'required|array|max:200',
                'operation_id'=>'required|uuid', 'restricted'=>'required|boolean',
            ], [
                'student_ids.*'=>__('student_grade_visibility.invalid_batch'),
                'expected_revisions.*'=>__('student_grade_visibility.invalid_revision'),
                'operation_id.*'=>__('student_grade_visibility.invalid_operation'),
                'restricted.*'=>__('student_grade_visibility.invalid_state'),
            ])->validate();
            $this->requireStorage();
            $result = $service->setForStudents($data['student_ids'], (bool) $data['restricted'], $data['expected_revisions'],
                $data['operation_id'], 'admin.grade_visibility');
            $changed = count(array_filter($result['states'], function ($state) { return $state['changed']; }));
            $message = $result['replayed'] ? __('student_grade_visibility.replayed') :
                ($changed ? __('student_grade_visibility.success', ['count'=>$changed]) : __('student_grade_visibility.unchanged'));
            $request->session()->flash('grade_visibility_success', $message);
            return response()->json(['message'=>$message, 'replayed'=>$result['replayed']]);
        } catch (ValidationException $e) {
            $errors = []; $conflict = false;
            foreach ($e->errors() as $field=>$messages) foreach ($messages as $message) {
                $conflict = $conflict || in_array($message, ['student_grade_visibility.stale_revision','student_grade_visibility.operation_conflict'], true);
                $errors[$field][] = __($message);
            }
            return response()->json(['message'=>__('student_grade_visibility.'.($conflict ? 'conflict' : 'validation')), 'errors'=>$errors], $conflict ? 409 : 422);
        } catch (AuthorizationException $e) {
            return response()->json(['message'=>__('student_grade_visibility.forbidden')], 403);
        } catch (\Throwable $e) {
            $this->storageFailure($e);
            return response()->json(['message'=>__('student_grade_visibility.unavailable')], 503);
        }
    }

    private function currentYear()
    {
        $years = Year::where('current_year', 1)->limit(2)->get(['id','name']);
        return $years->count() === 1 ? $years->first() : null;
    }

    private function filters(Request $request, $yearId, bool $sections = false): array
    {
        $data = Validator::make($request->query(), [
            'search'=>'nullable|string|max:120',
            'class_id'=>($sections ? 'required' : 'nullable').'|integer|exists:classes,id',
            'room_id'=>'nullable|integer|exists:rooms,id', 'per_page'=>'nullable|integer|in:25,50,100,200',
        ], ['*'=>__('student_grade_visibility.invalid_filters')])->validate();
        if ($yearId && !empty($data['room_id'])) {
            if (empty($data['class_id']) || !$this->sectionQuery($data['class_id'], $yearId)->whereKey($data['room_id'])->exists()) {
                throw ValidationException::withMessages(['room_id'=>__('student_grade_visibility.invalid_filters')]);
            }
        }
        return array_filter($data, function ($value) { return $value !== null && $value !== ''; });
    }

    private function sectionQuery($classId, $yearId)
    {
        return Room::where('class_id', $classId)->where('year_id', $yearId)
            ->when(!$classId || !$yearId, function ($q) { $q->whereRaw('1 = 0'); })->orderBy('name')->orderBy('id');
    }

    private function requireStorage(): void
    {
        foreach ([Restrictions::STATES, Restrictions::EVENTS, Restrictions::OPERATIONS] as $table) {
            if (!Schema::hasTable($table)) throw new \RuntimeException('Grade visibility foundation unavailable.');
        }
    }

    private function storageFailure(\Throwable $e): void
    {
        Log::warning('Admin grade restriction storage unavailable.', ['exception_class'=>get_class($e)]);
    }
}
