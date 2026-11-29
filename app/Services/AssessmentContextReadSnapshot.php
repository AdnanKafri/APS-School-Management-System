<?php

namespace App\Services;

use App\Lesson;
use App\Room;
use App\Term_year;

/** One listing's metadata only. Never shared across requests or supplied by a writer. */
class AssessmentContextReadSnapshot
{
    private $rooms;
    private $terms;
    private $lessons;

    public function __construct($definitions)
    {
        $definitions = collect($definitions);
        $this->rooms = Room::whereIn('id', $definitions->pluck('room_id')->unique())->get()->keyBy('id');
        $this->terms = Term_year::whereIn('id', $definitions->pluck('term_id')->unique())->get()->keyBy('id');
        $this->lessons = Lesson::whereIn('id', $definitions->pluck('lesson_id')->unique())->get()->keyBy('id');
    }

    public function room($id) { return $this->rooms->get($id); }
    public function term($id) { return $this->terms->get($id); }
    public function hasLesson($id, $classId)
    {
        $lesson = $this->lessons->get($id);
        return $lesson && ($classId === null ? $lesson->class_id === null
            : $lesson->class_id !== null && (int) $lesson->class_id === (int) $classId);
    }
}
