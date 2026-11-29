<?php

namespace App\Http\Middleware;

use App\Supervisor;
use Closure;
use Illuminate\Support\Facades\DB;

class AuthorizeSupervisorAcademicContext
{
    public function handle($request, Closure $next)
    {
        $user = $request->user();
        abort_unless($user && (string) $user->type === '3' && $user->supervisor_id
            && Supervisor::whereKey($user->supervisor_id)->exists(), 403);

        $route = $request->route();
        if ($route->hasParameter('supervisor_id')) {
            abort_unless((string) $route->parameter('supervisor_id') === (string) $user->supervisor_id, 403);
            return $next($request);
        }

        $roomId = $route->parameter('room_id');
        $yearId = null;
        if ($route->hasParameter('student_id')) {
            // The existing full-student report reads this year's enrollment, not a requested subject.
            // Reject ambiguous enrollment rather than authorizing one room and rendering another.
            $yearId = DB::table('years')->where('current_year', 1)->value('id');
            abort_unless($yearId, 403);
            $rooms = DB::table('room_student')->where('student_id', $route->parameter('student_id'))
                ->where('year_id', $yearId)->distinct()->pluck('room_id');
            abort_unless($rooms->count() === 1, 403);
            $roomId = $rooms->first();
        }

        // Require the exact responsibility used by the Supervisor navigation and Admin assignment flow.
        $responsibility = DB::table('supervisor_class_lesson as responsibility')
            ->join('rooms', 'rooms.id', '=', 'responsibility.room_id')
            ->join('lessons', 'lessons.id', '=', 'responsibility.lesson_id')
            ->where('responsibility.supervisor_id', $user->supervisor_id)
            ->whereColumn('responsibility.class_id', 'rooms.class_id')
            ->whereColumn('lessons.class_id', 'rooms.class_id')
            ->where('rooms.id', $roomId);
        if ($yearId !== null) $responsibility->where('rooms.year_id', $yearId);
        if ($route->hasParameter('lesson_id')) {
            $responsibility->where('lessons.id', $route->parameter('lesson_id'));
        }
        abort_unless($responsibility->exists(), 403);

        foreach (['lecture_id' => 'lectures', 'exam_id' => 'lesson_teacher_room_term_exam',
            'content_id' => 'lesson_teacher_room_term_exam', 'file_id' => 'lesson_teacher_room_term_exam'] as $parameter => $table) {
            if ($route->hasParameter($parameter)) {
                abort_unless(DB::table($table)->where('id', $route->parameter($parameter))
                    ->where('room_id', $route->parameter('room_id'))
                    ->where('lesson_id', $route->parameter('lesson_id'))->exists(), 404);
            }
        }

        // These existing URLs have no callable action / no assessment ID. Never infer a result target.
        $action = $route->getActionMethod();
        abort_if($action === 'lesson_quizes1'
            || ($action === 'quize_marks' && !$route->hasParameter('exam_id')), 404);

        return $next($request);
    }
}
