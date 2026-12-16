<?php

namespace App\Services;

use App\Jobs\SendLessonContentNotification;
use App\Lecture;
use App\Notification;
use App\Room;
use App\Student;
use App\Teacher;
use App\Term_year;
use App\User;
use App\Year;
use Carbon\Carbon;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class MultiSectionLessonCreation
{
    const FIELDS = ['bulk_mode', 'bulk_rooms', 'bulk_eligible', 'bulk_operation_id', 'bulk_year', 'bulk_term', 'bulk_confirmation'];
    const CONFIRM_SECONDS = 600;

    public function enabled(): bool
    {
        return config('multi_section_lessons.enabled', false) === true;
    }

    public function ready(): bool
    {
        return $this->enabled() && Schema::hasTable('lesson_creation_batches') && Schema::hasTable('lesson_creation_members');
    }

    public function options($actor, $roomId, $subjectId): array
    {
        if (!$this->ready()) return [];
        try {
            return $this->resolve($actor, (int) $roomId, (int) $subjectId);
        } catch (ValidationException $e) {
            return [];
        }
    }

    private function reject(string $key): void
    {
        throw ValidationException::withMessages([($key === 'conflict' ? 'bulk_operation_id' : 'bulk_mode') => __('lesson_batch.'.$key)]);
    }

    public function resolve($actor, int $roomId, int $subjectId, bool $lock = false): array
    {
        abort_unless($actor && (string) $actor->type === '1' && (int) $actor->teacher_id > 0, 403);
        $years = Year::where('current_year', 1)->orderBy('id')->when($lock, fn ($q) => $q->lockForUpdate())->get();
        if ($years->count() !== 1) $this->reject('context');
        $year = $years->first();
        $terms = Term_year::where('year_id', $year->id)->where('current_term', 1)->orderBy('id')
            ->when($lock, fn ($q) => $q->lockForUpdate())->get();
        if ($terms->count() !== 1) $this->reject('context');
        if ($lock) {
            $user = User::whereKey($actor->id)->lockForUpdate()->first();
            abort_unless($user && (string) $user->type === '1' && (int) $user->teacher_id === (int) $actor->teacher_id, 403);
            abort_unless(Teacher::whereKey($actor->teacher_id)->where('active', 0)->lockForUpdate()->first(), 403);
        }
        $source = Room::whereKey($roomId)->where('year_id', $year->id)
            ->when($lock, fn ($q) => $q->lockForUpdate())->first();
        if (!$source) $this->reject('assignment');

        $periods = app(CurrentTeacherAssignments::class)->schedule($actor->teacher_id, null, $subjectId)
            ->orderBy('id')->when($lock, fn ($q) => $q->lockForUpdate())->get(['id', 'room_id']);
        $rooms = Room::where('year_id', $year->id)->where('class_id', $source->class_id)
            ->whereIn('id', $periods->pluck('room_id')->unique()->all())->orderBy('id')
            ->when($lock, fn ($q) => $q->lockForUpdate())->get(['id', 'name'])->keyBy('id');
        if (!$rooms->has($roomId)) $this->reject('assignment');

        return ['year' => (int) $year->id, 'term' => (int) $terms->first()->id,
            'class' => (int) $source->class_id, 'rooms' => $rooms];
    }

    public function create(Request $request): array
    {
        abort_unless($this->ready() && DB::transactionLevel() === 0, 503, __('lesson_batch.unavailable'));
        $data = $request->validate([
            'name' => 'required|string|max:191', 'lecture_time' => 'required|date_format:Y-m-d',
            'room_id' => 'required|integer|min:1', 'lesson_id' => 'required|integer|min:1',
            'class_id' => 'sometimes|required|integer|min:1', 'teacher_id' => 'sometimes|required|integer|min:1',
            'bulk_year' => 'required|integer|min:1', 'bulk_term' => 'required|integer|min:1',
            'bulk_mode' => 'required|in:current,selected,all',
            'bulk_rooms' => 'nullable|array|max:100', 'bulk_rooms.*' => 'required|integer|min:1|distinct',
            'bulk_eligible' => ['nullable', 'string', 'max:1200', 'regex:/^[1-9][0-9]*(?:,[1-9][0-9]*)*$/D'],
            'bulk_operation_id' => 'required|uuid', 'bulk_confirmation' => 'nullable|string|max:4096',
        ], ['*' => __('lesson_batch.invalid')]);
        $actor = $request->user();
        $source = (int) $data['room_id'];
        $subject = (int) $data['lesson_id'];
        $operation = strtolower($data['bulk_operation_id']);
        $title = $data['name'];
        $date = $data['lecture_time'];
        if ($this->normalizedTitle($title) === '') $this->reject('invalid');

        $result = DB::transaction(function () use ($data, $actor, $source, $subject, $operation, $title, $date) {
            // Admin timetable saves acquire this same current-year lock before changing the schedule.
            $context = $this->resolve($actor, $source, $subject, true);
            if ($context['year'] !== (int) $data['bulk_year'] || $context['term'] !== (int) $data['bulk_term']) $this->reject('context');
            abort_unless((int) ($data['class_id'] ?? $context['class']) === $context['class']
                && (int) ($data['teacher_id'] ?? $actor->teacher_id) === (int) $actor->teacher_id, 403);
            $eligible = $context['rooms']->keys()->map(fn ($id) => (int) $id)->all();
            $selected = array_map('intval', $data['bulk_rooms'] ?? []);
            $mode = $data['bulk_mode'];
            if ($mode !== 'selected' && $selected) $this->reject('invalid');
            if ($mode === 'all' && array_map('intval', explode(',', $data['bulk_eligible'] ?? '')) !== $eligible) $this->reject('changed');
            $targets = $mode === 'all' ? $eligible : ($mode === 'current' ? [$source] : $selected);
            sort($targets, SORT_NUMERIC);
            if (!$targets) $this->reject('empty');
            if (count($targets) !== count(array_unique($targets)) || array_diff($targets, $eligible)) $this->reject('assignment');

            $payload = $this->digest([(int) $actor->id, (int) $actor->teacher_id, $context['year'], $context['term'],
                $context['class'], $subject, $source, $mode, $title, $date, $targets]);
            $previous = DB::table('lesson_creation_batches')->where('teacher_id', $actor->teacher_id)
                ->where('operation_id', $operation)->lockForUpdate()->first();
            if ($previous) {
                if (!hash_equals($previous->payload_hash, $payload)) $this->reject('conflict');
                return ['count' => count($targets), 'notices' => []];
            }

            $similar = $this->similar($context, (int) $actor->teacher_id, $subject, $targets, $title, $date);
            $binding = $this->digest([$operation, $payload, $similar]);
            $confirmation = $data['bulk_confirmation'] ?? null;
            if (($similar || $confirmation) && !$this->confirmed($confirmation, $binding)) {
                if (!$similar) $this->reject('confirmation_changed');
                return ['warning' => [
                    'matches' => array_map(function ($item) use ($context, $date) {
                        return __('lesson_batch.match', ['room' => $context['rooms'][$item['room']]->name,
                            'title' => $item['title'], 'date' => $date]);
                    }, $similar),
                    'token' => Crypt::encryptString(json_encode(['binding' => $binding,
                        'expires' => time() + self::CONFIRM_SECONDS], JSON_THROW_ON_ERROR)),
                ]];
            }

            $batch = DB::table('lesson_creation_batches')->insertGetId([
                'teacher_id' => $actor->teacher_id, 'operation_id' => $operation, 'payload_hash' => $payload,
                'year_id' => $context['year'], 'term_id' => $context['term'], 'class_id' => $context['class'],
                'lesson_id' => $subject, 'source_room_id' => $source, 'created_at' => now(),
            ]);
            $notices = [];
            $published = Carbon::createFromFormat('!Y-m-d', $date, 'Asia/Damascus')->lt(Carbon::now('Asia/Damascus'));
            foreach ($targets as $room) {
                $lecture = new Lecture();
                $lecture->forceFill(['teacher_id' => $actor->teacher_id, 'class_id' => $context['class'], 'room_id' => $room,
                    'lesson_id' => $subject, 'year_id' => $context['year'], 'term_id' => $context['term'],
                    'name' => $title, 'lecture_time' => $date]);
                if (!$lecture->save()) $this->reject('unavailable');
                DB::table('lesson_creation_members')->insert(['batch_id' => $batch, 'room_id' => $room, 'lecture_id' => $lecture->id]);
                if (!$published) continue;
                foreach (Student::currentMembership($context['year'], $room)->distinct()->pluck('students.id') as $student) {
                    $notice = new Notification();
                    $notice->forceFill(['user_id' => $actor->id, 'student_id' => $student, 'room_id' => $room,
                        'lesson_id' => $subject, 'lecture_id' => $lecture->id, 'term_id' => $context['term'],
                        'type' => 1, 'title' => 'تم إضافة درس', 'body' => $title]);
                    if (!$notice->save()) $this->reject('unavailable');
                    $notices[] = $notice->id;
                }
            }
            return ['count' => count($targets), 'notices' => $notices];
        }, 3);

        if (!empty($result['notices'])) {
            try {
                SendLessonContentNotification::dispatch($result['notices']);
            } catch (\Throwable $e) {
                report($e);
            }
        }
        return $result;
    }

    private function similar(array $context, int $teacher, int $subject, array $rooms, string $title, string $date): array
    {
        $next = Carbon::createFromFormat('!Y-m-d', $date)->addDay()->toDateString();
        // Indexed locking range also protects against matching inserts by legacy writers on InnoDB repeatable read.
        return Lecture::where('year_id', $context['year'])->where('term_id', $context['term'])
            ->where('teacher_id', $teacher)->where('lesson_id', $subject)->whereIn('room_id', $rooms)
            ->where('lecture_time', '>=', $date)->where('lecture_time', '<', $next)
            ->where('active', 0)->lockForUpdate()->get(['id', 'room_id', 'name', 'lecture_time'])
            ->filter(fn ($row) => substr($row->lecture_time, 0, 10) === $date
                && $this->normalizedTitle((string) $row->name) === $this->normalizedTitle($title))
            ->sortBy('id')
            ->map(fn ($row) => ['id' => (int) $row->id, 'room' => (int) $row->room_id,
                'title' => $row->name, 'date' => $row->lecture_time])->values()->all();
    }

    private function normalizedTitle(string $title): string
    {
        return mb_strtolower(trim(preg_replace('/[\p{Z}\s]+/u', ' ', $title)), 'UTF-8');
    }

    private function digest(array $value): string
    {
        return hash('sha256', json_encode($value, JSON_THROW_ON_ERROR));
    }

    private function confirmed(?string $token, string $binding): bool
    {
        if (!$token) return false;
        try {
            $claim = json_decode(Crypt::decryptString($token), true);
        } catch (DecryptException $e) {
            return false;
        }
        return is_array($claim) && is_int($claim['expires'] ?? null) && $claim['expires'] >= time()
            && is_string($claim['binding'] ?? null) && hash_equals($binding, $claim['binding']);
    }
}
