<?php

namespace App\Services;

use App\Lecture;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class LessonContentDestinationPlan
{
    private const MAX_CANDIDATES = 3000;
    private const LESSON_SETTINGS = ['active', 'key', 'start_date', 'end_date', 'start_time', 'end_time'];

    public static function creationEnabled(): bool
    {
        return config('lesson_content_bulk.create_missing_enabled', false) === true;
    }

    public function catalog(Lecture $hint, bool $lock = false): array
    {
        $actor = auth()->user();
        $context = app(MultiSectionLessonCreation::class)->resolve($actor, (int) $hint->room_id, (int) $hint->lesson_id, $lock);
        $roomIds = $context['rooms']->keys()->map(fn ($id) => (int) $id)->all();
        $create = self::creationEnabled();
        $columns = ['id','room_id','name','lecture_time','updated_at'];
        $rows = Lecture::where('teacher_id', $actor->teacher_id)->where('lesson_id', $hint->lesson_id)
            ->where('class_id', $context['class'])->where('year_id', $context['year'])->where('term_id', $context['term'])
            ->whereIn('room_id', $roomIds)->when(!$create, fn ($q) => $q->where('active', 0)->where('key', 0))->orderBy('id')
            ->limit(self::MAX_CANDIDATES + 1)->when($lock, fn ($q) => $q->lockForUpdate())
            ->get($create ? array_merge($columns, self::LESSON_SETTINGS) : $columns);
        if ($rows->count() > self::MAX_CANDIDATES) self::reject('capacity');
        $eligible = $rows->filter(fn ($row) => self::validDate($row->lecture_time)
            && (!$create || ((string) $row->active === '0' && (string) $row->key === '0')));
        $source = $eligible->firstWhere('id', $hint->id);
        abort_unless($source && (int) $source->room_id === (int) $hint->room_id, 403);
        $batch = DB::table('lesson_creation_members as member')
            ->join('lesson_creation_batches as batch', 'batch.id', '=', 'member.batch_id')
            ->where('member.lecture_id', $source->id)->where('member.room_id', $source->room_id)
            ->where('batch.teacher_id', $actor->teacher_id)->where('batch.year_id', $context['year'])
            ->where('batch.term_id', $context['term'])->where('batch.class_id', $context['class'])
            ->where('batch.lesson_id', $hint->lesson_id)->when($lock, fn ($q) => $q->lockForUpdate())
            ->first(['batch.id']);
        $peers = $batch ? DB::table('lesson_creation_members')->where('batch_id', $batch->id)->orderBy('room_id')
            ->when($lock, fn ($q) => $q->lockForUpdate())->pluck('lecture_id', 'room_id') : collect();
        $rooms = [];
        $groups = $eligible->groupBy('room_id');
        $title = self::normalize($source->name);
        // Hidden or invalid-date matches cannot be selected, but must not be silently duplicated.
        $matchingRooms = $create && $title !== ''
            ? $rows->filter(fn ($row) => self::normalize($row->name) === $title)->keyBy('room_id') : collect();
        foreach ($context['rooms'] as $room) {
            $options = ($groups[$room->id] ?? collect())->map(fn ($row) => [
                'id'=>(int) $row->id, 'title'=>$row->name, 'date'=>$row->lecture_time, 'revision'=>$row->getRawOriginal('updated_at'),
            ])->values()->all();
            $byId = array_column($options, null, 'id');
            $matches = array_values(array_filter($options, fn ($row) => $title !== '' && self::normalize($row['title']) === $title));
            if ((int) $room->id === (int) $source->room_id) {
                [$proposal, $reason] = [(int) $source->id, 'source'];
            } elseif (isset($byId[$peers[$room->id] ?? 0])) {
                [$proposal, $reason] = [(int) $peers[$room->id], 'batch'];
            } elseif (count($matches) === 1) {
                [$proposal, $reason] = [$matches[0]['id'], 'title'];
            } else {
                [$proposal, $reason] = [null, $matches ? 'ambiguous' : 'missing'];
            }
            $option = ['id'=>(int) $room->id, 'name'=>$room->name, 'proposal'=>$proposal, 'reason'=>$reason, 'lessons'=>$options];
            if ($create) {
                $option['can_create'] = $reason === 'missing' && $title !== '' && !$matchingRooms->has($room->id);
            }
            $rooms[] = $option;
        }
        $value = ['source'=>(int) $source->id, 'source_room'=>(int) $source->room_id,
            'year'=>$context['year'], 'term'=>$context['term'], 'class'=>$context['class'], 'subject'=>(int) $hint->lesson_id,
            'actor'=>(int) $actor->id, 'batch'=>$batch ? (int) $batch->id : null, 'rooms'=>$rooms];
        if ($create) {
            $value['new_lesson'] = [
                'title'=>$source->name, 'date'=>$source->lecture_time,
                'settings'=>array_intersect_key($source->getAttributes(), array_flip(self::LESSON_SETTINGS)),
            ];
        }
        $value['snapshot'] = self::digest($value);
        return $value;
    }

    public function targets(array $catalog, array $choice): array
    {
        $eligible = array_column($catalog['rooms'], null, 'id');
        $selected = $choice['mode'] === 'all' ? array_keys($eligible) : $choice['rooms'];
        if (!$selected) self::reject('select_sections');
        if (count($selected) > min(20, (int) config('lesson_content_bulk.max_destinations'))) self::reject('capacity');
        sort($selected, SORT_NUMERIC);
        $requested = $choice['targets'];
        $create = $choice['create_rooms'] ?? [];
        if (array_diff($selected, array_keys($eligible)) || array_diff(array_keys($requested), $selected)
            || array_diff($create, $selected)) abort(403);
        if (array_intersect($create, array_keys($requested))) self::reject('invalid');
        $targets = [];
        foreach ($selected as $roomId) {
            $room = $eligible[$roomId];
            if (in_array($roomId, $create, true)) {
                if (empty($room['can_create']) || !isset($catalog['new_lesson'])) self::reject('create_unavailable');
                $targets[] = ['room'=>$roomId, 'section'=>$room['name'], 'lesson'=>null, 'title'=>$catalog['new_lesson']['title'],
                    'date'=>$catalog['new_lesson']['date'], 'reason'=>'create'];
                continue;
            }
            $chosen = $requested[$roomId] ?? $room['proposal'];
            if ($chosen === null) self::reject($room['lessons'] ? 'choose' : 'no_lesson');
            $lesson = array_column($room['lessons'], null, 'id')[$chosen] ?? null;
            abort_unless($lesson, 403);
            $targets[] = ['room'=>$roomId, 'section'=>$room['name'], 'lesson'=>$lesson['id'], 'title'=>$lesson['title'],
                'date'=>$lesson['date'], 'reason'=>$chosen === $room['proposal'] ? $room['reason'] : 'manual'];
        }
        return $targets;
    }

    private static function validDate($date): bool
    {
        return is_string($date) && preg_match('/^(\d{4})-(\d{2})-(\d{2})(?: (?:[01]\d|2[0-3]):[0-5]\d:[0-5]\d)?$/D', $date, $m)
            && checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
    }

    private static function normalize($title): string
    {
        return mb_strtolower(trim(preg_replace('/[\p{Z}\s]+/u', ' ', (string) $title)), 'UTF-8');
    }

    public static function digest(array $data): string
    {
        return hash('sha256', json_encode($data, JSON_THROW_ON_ERROR));
    }

    public static function reject(string $message): void
    {
        throw ValidationException::withMessages(['lesson_content_bulk'=>__('lesson_content_bulk.'.$message)]);
    }
}
