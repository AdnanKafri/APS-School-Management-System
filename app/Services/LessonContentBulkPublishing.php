<?php

namespace App\Services;

use App\Jobs\SendLessonContentNotification;
use App\Lecture;
use App\Lesson_teacher_room_term_exam;
use App\Notification;
use App\Student;
use Carbon\Carbon;
use Illuminate\Http\File;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

final class LessonContentBulkPublishing
{
    public const TABLE = 'lesson_content_operations';
    private $planner;

    public function __construct(LessonContentDestinationPlan $planner)
    {
        $this->planner = $planner;
    }

    public function ready(): bool
    {
        return config('lesson_content_bulk.enabled', false) === true && PHP_INT_SIZE >= 8
            && app(LessonContentFeature::class)->enabled() && DB::getDriverName() === 'mysql'
            && Schema::hasTable('lesson_creation_batches') && Schema::hasTable('lesson_creation_members')
            && $this->transactionalTablesReady();
    }

    private function transactionalTablesReady(): bool
    {
        $create = LessonContentDestinationPlan::creationEnabled();
        $key = $create ? '_lesson_content_bulk_create_atomic' : '_lesson_content_bulk_atomic';
        if (!request()->attributes->has($key)) {
            $tables = [self::TABLE, 'lesson_teacher_room_term_exam', 'lesson_content_attachments', 'notifications'];
            if ($create) $tables[] = 'lectures';
            $engines = DB::table('information_schema.TABLES')->useWritePdo()->whereRaw('TABLE_SCHEMA = DATABASE()')
                ->whereIn('TABLE_NAME',$tables)->where('ENGINE','InnoDB')->count();
            request()->attributes->set($key, (int) $engines === count($tables));
        }
        return request()->attributes->get($key) === true;
    }

    public function requireReady(): void
    {
        abort_unless($this->ready(), 404, __('lesson_content_bulk.unavailable'));
        abort_unless(auth()->user() && (string) auth()->user()->type === '1' && (int) auth()->user()->teacher_id > 0, 403);
    }

    public function options(int $source): array
    {
        $this->requireReady();
        $catalog = $this->planner->catalog(app(LessonContentAccess::class)->teacherLecture($source));
        foreach ($catalog['rooms'] as &$room) foreach ($room['lessons'] as &$lesson) unset($lesson['revision']);
        $options = ['rooms'=>$catalog['rooms'],'snapshot'=>$catalog['snapshot'],'source_room'=>$catalog['source_room']];
        if (isset($catalog['new_lesson'])) {
            $options['new_lesson'] = array_intersect_key($catalog['new_lesson'], ['title'=>true,'date'=>true]);
        }
        return $options;
    }

    public function review(Request $request, int $source): array
    {
        $this->requireReady();
        $this->requireTopLevel();
        $fields = $request->validate([
            'upload_token'=>'required|uuid', 'mode'=>'required|in:selected,all',
            'rooms'=>'nullable|array|max:20', 'rooms.*'=>'integer|min:1|distinct',
            'targets'=>'nullable|array|max:20', 'targets.*'=>'required|integer|min:1',
            'create_rooms'=>'nullable|array|max:20', 'create_rooms.*'=>'required|integer|min:1|distinct',
            'snapshot'=>['required','regex:/^[a-f0-9]{64}$/D'],
        ], ['*'=>__('lesson_content_bulk.invalid')]);
        $choice = ['mode'=>$fields['mode'],'rooms'=>array_map('intval', array_values($fields['rooms'] ?? [])), 'targets'=>[]];
        foreach (($fields['targets'] ?? []) as $room=>$lesson) {
            if (!preg_match('/^[1-9][0-9]{0,9}$/D', (string) $room)) LessonContentDestinationPlan::reject('invalid');
            $choice['targets'][(int) $room] = (int) $lesson;
        }
        sort($choice['rooms'], SORT_NUMERIC);
        ksort($choice['targets'], SORT_NUMERIC);
        if ($choice['mode'] === 'all' && $choice['rooms']) LessonContentDestinationPlan::reject('invalid');
        if (!empty($fields['create_rooms'])) {
            $choice['create_rooms'] = array_map('intval', array_values($fields['create_rooms']));
            sort($choice['create_rooms'], SORT_NUMERIC);
        }
        if ($request->input('preview') === '1') {
            abort_if($request->allFiles(),422);
            $catalog = $this->planner->catalog(app(LessonContentAccess::class)->teacherLecture($source));
            $this->assertSnapshot($fields['snapshot'],$catalog);
            $targets = $this->planner->targets($catalog,$choice);
            if ($request->has('preview_bytes')) {
                $limits = app(LessonContentLimits::class)->values(true);
                $request->validate(['preview_bytes'=>'required|integer|min:0|max:'.$limits['max_total_bytes'],
                    'attachment_count'=>'required|integer|min:0|max:'.$limits['max_files']]);
                // Advisory only. Repeat under the year lock with verified sizes at review.
                $this->capacity(app(LessonContentStorage::class), (int)$request->attachment_count,
                    (int)$request->preview_bytes, count($targets), null, true);
            }
            return ['state'=>'preview','targets'=>$targets];
        }
        if (!isset($choice['create_rooms'])) {
            $hint = app(LessonContentAccess::class)->teacherLecture($source);
            $catalog = $this->planner->catalog($hint);
            $this->assertSnapshot($fields['snapshot'], $catalog);
            $this->planner->targets($catalog, $choice);
        }
        $input = app(LessonContentInput::class)->read($request);
        $uuid = strtolower($fields['upload_token']);
        $payload = ['title'=>$input['title'],'note'=>$input['note'],'link'=>$input['link'],'metadata'=>$input['metadata']];
        $inputHash = LessonContentDestinationPlan::digest([$source, $choice, $fields['snapshot'], $payload]);
        if (isset($choice['create_rooms'])) {
            // A committed creation changes the catalog; replay the identical request, not the now-stale plan.
            $previous = $this->owned($uuid, $source);
            if ($previous && $previous->state === 'published') {
                abort_unless(hash_equals($previous->input_hash, $inputHash), 409, __('lesson_content_bulk.conflict'));
                return $this->present($previous);
            }
            if (!LessonContentDestinationPlan::creationEnabled()) LessonContentDestinationPlan::reject('create_unavailable');
            $hint = app(LessonContentAccess::class)->teacherLecture($source);
            $catalog = $this->planner->catalog($hint);
            $this->assertSnapshot($fields['snapshot'], $catalog);
            $this->planner->targets($catalog, $choice);
        }
        $bytes = array_sum(array_column($input['metadata'], 'size_bytes'));
        $actor = auth()->user();
        $storage = app(LessonContentStorage::class);
        if (!$this->owned($uuid,$source)) {
            app(LessonContentAutomaticStaging::class)->beforeReview((int)$actor->teacher_id);
        }
        $reserved = DB::transaction(function () use ($hint, $fields, $choice, $uuid, $inputHash, $payload, $actor, $bytes, $storage) {
            // Same current-year lock order as timetable saves and Phase 1. This also serializes reservations.
            $catalog = $this->planner->catalog($hint, true);
            $previous = $this->owned($uuid, (int) $hint->id, true);
            if (!isset($choice['create_rooms']) || !$previous || $previous->state !== 'published') {
                $this->assertSnapshot($fields['snapshot'], $catalog);
            }
            if ($previous) {
                abort_unless(hash_equals($previous->input_hash, $inputHash), 409, __('lesson_content_bulk.conflict'));
                return ['receipt'=>$previous];
            }
            $targets = $this->planner->targets($catalog, $choice);
            $copies = count($targets);
            $copyBytes = $this->capacity($storage, count($payload['metadata']), $bytes, $copies);
            $now = time();
            // Completed receipts are history, not concurrent work. Unreleased bytes still count.
            $held = DB::table(self::TABLE)->where('state','!=','published')
                ->where(fn ($q) => $q->where('retained_bytes','>',0)->orWhere('expires_unix','>=',$now));
            if ($held->count() >= (int) config('lesson_content_bulk.max_held_operations')
                || (clone $held)->where('teacher_id', $actor->teacher_id)->count() >= (int) config('lesson_content_bulk.max_teacher_operations')) {
                LessonContentDestinationPlan::reject('retention');
            }
            $plan = ['snapshot'=>$catalog['snapshot'],'choice'=>$choice,'targets'=>$targets,'copy_bytes'=>$copyBytes,'year'=>$catalog['year']];
            $id = DB::table(self::TABLE)->insertGetId([
                'teacher_id'=>$actor->teacher_id,'actor_id'=>$actor->id,'source_id'=>$hint->id,'operation_id'=>$uuid,
                'state'=>'staging','input_hash'=>$inputHash,'review_hash'=>LessonContentDestinationPlan::digest([$inputHash,$plan]),
                'plan'=>$this->encode($plan),'payload'=>$this->encode($payload),'retained_bytes'=>$bytes+$copyBytes,
                'expires_unix'=>$now + (int) config('lesson_content_bulk.review_seconds'),'created_at'=>now(),'updated_at'=>now(),
            ]);
            return ['id'=>$id];
        });
        if (isset($reserved['receipt'])) return $this->present($reserved['receipt']);

        $begun = false;
        $id = $reserved['id'];
        try {
            $paths = [];
            if ($input['files']) {
                $begun = true;
                $storage->beginBulk($id, 'stage');
                $started = hrtime(true);
                $paths = $storage->fanOut($input['files'], $input['metadata'], 1, (int) config('lesson_content_bulk.max_copy_bytes'),
                    $this->diskReserve($id), $this->deadline())[0];
                $payload['stage_ms'] = max(1, (int)ceil((hrtime(true)-$started)/1000000));
            }
            $payload['stage_paths'] = $paths;
            if ($begun) {
                $payload['stage_journal'] = $storage->journalName();
                $binding = app(LessonContentAutomaticStaging::class)->stageBinding($id,$uuid,$inputHash,$payload);
                if ($binding !== null) $payload['stage_binding'] = $binding;
            }
            if (DB::table(self::TABLE)->where('id', $id)->where('state', 'staging')
                ->update(['state'=>'ready','payload'=>$this->encode($payload),'updated_at'=>now()]) !== 1) {
                throw new RuntimeException('Staging receipt could not be sealed.');
            }
            if ($begun) $storage->finish(true);
        } catch (\Throwable $error) {
            if ($begun) $storage->finish(false);
            throw $error;
        }
        return $this->present($this->owned($uuid, $source));
    }

    public function status(int $source, string $uuid): array
    {
        $this->requireReady();
        $receipt = $this->owned($uuid, $source);
        abort_unless($receipt, 404);
        if ($receipt->state === 'ready') {
            $this->assertSnapshot($this->decode($receipt->plan)['snapshot'],
                $this->planner->catalog(app(LessonContentAccess::class)->teacherLecture($source)));
        }
        return $this->present($receipt);
    }

    public function publish(Request $request, int $source): array
    {
        $this->requireReady();
        $this->requireTopLevel();
        $input = $request->validate([
            'operation'=>'required|uuid','confirmation'=>['required','regex:/^[a-f0-9]{64}$/D'],'confirmed'=>'accepted',
        ], ['*'=>__('lesson_content_bulk.invalid')]);
        $uuid = strtolower($input['operation']);
        $prior = $this->owned($uuid, $source);
        $this->assertApproval($prior, $input['confirmation']);
        if ($prior->state === 'published') return $this->present($prior);
        abort_if($prior->state === 'expired', 409, __('lesson_content_bulk.expired'));
        abort_unless($prior->state === 'ready', 409, __('lesson_content_bulk.pending'));
        $hint = app(LessonContentAccess::class)->teacherLecture($source);
        $storage = app(LessonContentStorage::class);
        // A durable claim precedes all copy intents. An interrupted or uncertain attempt cannot write twice.
        $claimed = DB::transaction(function () use ($hint, $uuid, $input, $storage) {
            $catalog = $this->planner->catalog($hint, true);
            $row = $this->owned($uuid, (int) $hint->id, true);
            $this->assertApproval($row, $input['confirmation']);
            if ($row->state === 'published') return false;
            abort_if($row->state === 'expired', 409, __('lesson_content_bulk.expired'));
            abort_unless($row->state === 'ready', 409, __('lesson_content_bulk.pending'));
            $this->assertLivePlan($row, $catalog);
            $plan = $this->decode($row->plan);
            $payload = $this->decode($row->payload);
            $this->capacity($storage, count($payload['metadata']), array_sum(array_column($payload['metadata'], 'size_bytes')),
                count($plan['targets']), $row);
            DB::table(self::TABLE)->where('id', $row->id)->update(['state'=>'publishing','updated_at'=>now()]);
            return true;
        });
        if (!$claimed) return $this->present($this->owned($uuid, $source));

        $begun = false;
        try {
            $notices = DB::transaction(function () use ($hint, $uuid, $storage, &$begun, &$stageLocks) {
                $catalog = $this->planner->catalog($hint, true);
                $row = $this->owned($uuid, (int) $hint->id, true);
                abort_unless($row && $row->state === 'publishing', 409, __('lesson_content_bulk.pending'));
                $targets = $this->assertLivePlan($row, $catalog);
                $payload = $this->decode($row->payload);
                $sources = $this->stagedSources($storage, $payload);
                $copies = [];
                $promote = $sources && isset($payload['stage_binding']);
                $deadline = $this->deadline();
                if ($promote) {
                    $stageLocks = [];
                    app(LessonContentStagingReclamation::class)->verifyPromotion($row,$payload,$stageLocks,$deadline);
                }
                $destinations = count($targets) - (int)$promote;
                if ($sources && $destinations) {
                    $begun = true;
                    $storage->beginBulk((int) $row->id, 'publish');
                    $copies = $storage->fanOut($sources, $payload['metadata'], $destinations,
                        (int)$this->decode($row->plan)['copy_bytes'], $this->diskReserve((int)$row->id), $deadline);
                    if (isset($payload['stage_journal'])) $payload['publish_journal'] = $storage->journalName();
                }
                if ($promote) {
                    array_unshift($copies,$payload['stage_paths']);
                    $payload['stage_promoted'] = true;
                }
                $result = ['targets'=>[],'paths'=>[]];
                $notices = [];
                foreach ($targets as $index=>$target) {
                    $created = $target['reason'] === 'create';
                    if ($created) $target['lesson'] = $this->createLesson($row, $catalog, $target);
                    $content = $this->createTarget($row, $catalog, $target, $payload);
                    $result['targets'][] = ['room'=>$target['room'],'lesson'=>$target['lesson'],'content'=>(int) $content->id]
                        + ($created ? ['created_lesson'=>true] : []);
                    foreach ($copies[$index] ?? [] as $position=>$path) {
                        $metadata = $payload['metadata'][$position];
                        unset($metadata['extension']);
                        $content->privateAttachments()->create($metadata + ['disk'=>LessonContentStorage::DISK,'path'=>$path,'position'=>$position]);
                        $result['paths'][$path] = (int) $content->id;
                    }
                    $notices = array_merge($notices, $this->notices($row, $catalog, $target, $payload['title']));
                }
                if (DB::table(self::TABLE)->where('id', $row->id)->where('state','publishing')->update([
                    'state'=>'published','result'=>$this->encode($result),'payload'=>$this->encode($payload),'updated_at'=>now(),
                    'retained_bytes'=>$promote ? 0 : array_sum(array_column($payload['metadata'],'size_bytes')),
                ]) !== 1) throw new RuntimeException('Publication receipt could not be sealed.');
                return $notices;
            });
        } catch (\Throwable $error) {
            if ($begun) $storage->finish(false);
            // If COMMIT was interrupted, only the primary receipt can establish success.
            // Leave the claimed operation and all staged/copy bytes for inspection, not automatic retry.
            throw $error;
        } finally {
            foreach ($stageLocks ?? [] as $handle) fclose($handle);
        }
        if ($begun) $storage->finish(true);
        if ($notices && config('lesson_content_bulk.push_enabled', true) === true) {
            try { SendLessonContentNotification::dispatch($notices); } catch (\Throwable $error) { report($error); }
        }
        $published = $this->owned($uuid,$source);
        if ($begun && (int)$published->retained_bytes > 0) app(LessonContentAutomaticStaging::class)->afterPublish($published);
        return $this->present($published);
    }

    private function createLesson($row, array $catalog, array $target): int
    {
        $lesson = new Lecture();
        $lesson->forceFill([
            'teacher_id'=>$row->teacher_id, 'class_id'=>$catalog['class'], 'room_id'=>$target['room'],
            'lesson_id'=>$catalog['subject'], 'year_id'=>$catalog['year'], 'term_id'=>$catalog['term'],
            'name'=>$target['title'], 'lecture_time'=>$target['date'],
        ] + $catalog['new_lesson']['settings']);
        if (!$lesson->save()) throw new RuntimeException('Destination lesson was not saved.');
        return (int) $lesson->id;
    }

    private function createTarget($row, array $catalog, array $target, array $payload): Lesson_teacher_room_term_exam
    {
        $content = new Lesson_teacher_room_term_exam();
        $content->allowsPrivateMutation = true;
        $content->forceFill(['teacher_id'=>$row->teacher_id,'class_id'=>$catalog['class'],'room_id'=>$target['room'],
            'lesson_id'=>$catalog['subject'],'term_id'=>$catalog['term'],'lecture_id'=>$target['lesson'],'type'=>'4',
            'name_addition'=>$payload['title'],'note'=>$payload['note'],'addition_link'=>$payload['link'],'upload_revision'=>1,
            'upload_request_hash'=>hash_hmac('sha256','bulk-file:'.$row->teacher_id.':'.$row->operation_id.':'.$target['room'],config('app.key')),
            'upload_payload_hash'=>$row->review_hash]);
        if (!$content->save()) throw new RuntimeException('Target content was not saved.');
        return $content;
    }

    private function notices($row, array $catalog, array $target, string $title): array
    {
        if (Carbon::parse($target['date'], 'Asia/Damascus')->gt(Carbon::now('Asia/Damascus'))) return [];
        $notices = [];
        foreach (Student::currentMembership($catalog['year'], $target['room'])->distinct()->pluck('students.id') as $id) {
            $notice = new Notification();
            $notice->forceFill(['student_id'=>$id,'user_id'=>$row->actor_id,'room_id'=>$target['room'],'lecture_id'=>$target['lesson'],
                'lesson_id'=>$catalog['subject'],'term_id'=>$catalog['term'],'type'=>1,'title'=>__('lesson_content_bulk.notification'),'body'=>$title]);
            if (!$notice->save()) throw new RuntimeException('Target notice was not saved.');
            $notices[] = $notice->id;
        }
        return $notices;
    }

    // Keep the original receipt charge for recovery. Only the staged input is temporary;
    // the destination bytes need disk headroom, not a second temporary-storage quota.
    public function diskReserve(?int $except, int $incoming = 0): int
    {
        $reserve = (int)config('lesson_content_bulk.reserve_bytes');
        $temporary = $incoming;
        $rows = DB::table(self::TABLE)->useWritePdo()->where('retained_bytes','>',0)
            ->when($except, fn ($q) => $q->where('id','!=',$except))->get(['state','retained_bytes','plan']);
        foreach ($rows as $held) {
            $charge = (int)$held->retained_bytes;
            if ($held->state === 'published') {
                $temporary += $charge;
                continue;
            }
            $plan = $this->decode($held->plan);
            $copies = count($plan['targets']);
            $stage = intdiv($charge, $copies + 1);
            if ($copies < 1 || $copies > 20 || $stage * $copies !== $plan['copy_bytes']
                || $stage + $plan['copy_bytes'] !== $charge) LessonContentDestinationPlan::reject('retention');
            $temporary += $stage;
            // Ready stages already occupy disk. Reserve conservatively for uncertain writes.
            $reserve += $held->state === 'ready' ? $plan['copy_bytes'] : $charge;
        }
        if ($temporary > (int)config('lesson_content_bulk.max_held_bytes')) LessonContentDestinationPlan::reject('retention');
        return $reserve;
    }

    private function capacity(LessonContentStorage $storage, int $files, int $bytes, int $copies, $row = null, bool $preview = false): int
    {
        if ($copies < 1 || $copies > 20 || $files * $copies > LessonContentJournal::MAX_PATHS
            || $bytes > app(LessonContentLimits::class)->values(true)['max_total_bytes']) {
            LessonContentDestinationPlan::reject('capacity');
        }
        $copyBytes = $bytes * $copies;
        if ($files) {
            $payload = $row ? $this->decode($row->payload) : [];
            $promoted = $row ? isset($payload['stage_binding']) : true;
            // Transfers and PHP temp files already occupy disk during review. At preview,
            // budget for all tickets plus one PHP temp file or the second staging copy.
            $required = $row ? $copyBytes - ($promoted ? $bytes : 0) : $copyBytes;
            if ($preview) $required = max(2 * $bytes, $copyBytes);
            $reserve = $this->diskReserve($row->id ?? null, $bytes);
            $free = $storage->availableForPublication();
            if ($free === false || $required > $free - $reserve) LessonContentDestinationPlan::reject('space');
            // Estimate one verified pass per section, including promotion proof. Leave 25% headroom.
            $ms = $payload['stage_ms'] ?? null;
            if ($this->seconds() <= 0 || ($row && !$ms && $copyBytes > config('lesson_content_bulk.max_copy_bytes'))
                || ($ms && $ms * ($copies + (int)!$promoted) > $this->seconds() * 750)) {
                LessonContentDestinationPlan::reject('duration');
            }
        }
        return $copyBytes;
    }

    private function stagedSources(LessonContentStorage $storage, array $payload): array
    {
        if (count($payload['stage_paths']) !== count($payload['metadata'])) throw new RuntimeException('Staging identity is incomplete.');
        if (!$payload['stage_paths']) return [];
        $directory = $storage->directory('files');
        if ($directory === null) throw new RuntimeException('Staging storage is unavailable.');
        $sources = [];
        foreach ($payload['stage_paths'] as $path) {
            if (!$storage->validPath($path)) throw new RuntimeException('Invalid staging identity.');
            $file = $directory.DIRECTORY_SEPARATOR.basename($path);
            if (!$storage->safeFile($file)) throw new RuntimeException('Staged attachment is missing.');
            $sources[] = new File($file);
        }
        return $sources;
    }

    private function assertLivePlan($row, array $catalog): array
    {
        abort_unless((int) $row->expires_unix >= time(), 409, __('lesson_content_bulk.expired'));
        $plan = $this->decode($row->plan);
        $this->assertSnapshot($plan['snapshot'], $catalog);
        $targets = $this->planner->targets($catalog, $plan['choice']);
        abort_unless($targets === $plan['targets']
            && hash_equals($row->review_hash, LessonContentDestinationPlan::digest([$row->input_hash,$plan])),
            409, __('lesson_content_bulk.stale'));
        return $targets;
    }

    private function assertSnapshot(string $snapshot, array $catalog): void
    {
        abort_unless(hash_equals($snapshot, $catalog['snapshot']), 409, __('lesson_content_bulk.stale'));
    }

    private function assertApproval($row, string $approval): void
    {
        abort_unless($row, 404);
        abort_unless(hash_equals($this->approval($row), $approval), 409, __('lesson_content_bulk.stale'));
    }

    private function owned(string $uuid, int $source, bool $lock = false)
    {
        $actor = auth()->user();
        $row = DB::table(self::TABLE)->useWritePdo()->where('teacher_id', $actor->teacher_id)
            ->where('operation_id', strtolower($uuid))->when($lock, fn ($q) => $q->lockForUpdate())->first();
        if ($row) abort_unless((int) $row->actor_id === (int) $actor->id && (int) $row->source_id === $source, 409, __('lesson_content_bulk.conflict'));
        return $row;
    }

    private function present($row): array
    {
        abort_unless($row, 404);
        $out = ['operation'=>$row->operation_id,'state'=>$row->state];
        if ($row->state === 'published') return $out + ['targets'=>$this->decode($row->result)['targets']];
        if ($row->state !== 'ready') return $out;
        if ((int) $row->expires_unix < time()) return array_replace($out, ['state'=>'expired']);
        $plan = $this->decode($row->plan);
        $payload = $this->decode($row->payload);
        return $out + ['targets'=>$plan['targets'],'copy_bytes'=>$plan['copy_bytes'],'title'=>$payload['title'],
            'attachments'=>count($payload['metadata']), 'confirmation'=>$this->approval($row)];
    }

    private function approval($row): string
    {
        return hash_hmac('sha256', $this->encode(['bulk-file-v1',$row->operation_id,(int) $row->actor_id,(int) $row->source_id,
            $row->review_hash,(int) $row->expires_unix]), config('app.key'));
    }

    private function seconds(): int
    {
        $php = (int)ini_get('max_execution_time');
        return min((int)config('lesson_content_bulk.copy_seconds'), $php > 0 ? $php - 5 : PHP_INT_MAX);
    }

    private function deadline(): float
    {
        return hrtime(true) / 1000000000 + $this->seconds();
    }

    private function requireTopLevel(): void
    {
        if (DB::transactionLevel() !== 0 || DB::connection()->getPdo()->inTransaction()) throw new RuntimeException('Bulk publication requires its own transaction.');
    }

    private function encode(array $data): string { return json_encode($data, JSON_THROW_ON_ERROR); }
    private function decode(string $data): array { return json_decode($data, true, 32, JSON_THROW_ON_ERROR); }
}
