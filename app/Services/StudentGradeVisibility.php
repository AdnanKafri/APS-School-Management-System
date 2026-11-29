<?php

namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/** Student Web output decision. Request objects own the cache, never the container. */
class StudentGradeVisibility
{
    public const CACHE_KEY = 'student_grade_visibility.states';
    private $global;
    private $restrictions;

    public function __construct(StudentResultsVisibility $global, StudentGradeRestrictionService $restrictions)
    {
        $this->global = $global;
        $this->restrictions = $restrictions;
    }

    public function decide($studentId, Request $request): StudentGradeVisibilityDecision
    {
        if (!$this->global->enabled()) return new StudentGradeVisibilityDecision(false, 'global_blocked');
        if (!StudentGradeRestrictionService::validStudentId($studentId)) return new StudentGradeVisibilityDecision(false, 'invalid_student');
        $studentId = (int) $studentId;
        // Do not cache uncommitted state, including reads inside an external transaction.
        try {
            $cacheable = DB::transactionLevel() === 0;
        } catch (\Throwable $e) {
            $this->logUnavailable($e);
            return new StudentGradeVisibilityDecision(false, 'unavailable');
        }
        $cache = $cacheable ? $request->attributes->get(self::CACHE_KEY, []) : [];
        if (!array_key_exists($studentId, $cache)) {
            try {
                $state = $this->restrictions->state($studentId);
                $cache[$studentId] = $state['restricted'] ? 'individual_blocked' : 'allowed';
            } catch (\Illuminate\Validation\ValidationException $e) {
                $cache[$studentId] = 'invalid_student';
            } catch (\Throwable $e) {
                // Do not log SQL, bindings, actor details or other student's data.
                $this->logUnavailable($e);
                $cache[$studentId] = 'unavailable';
            }
            if ($cacheable) $request->attributes->set(self::CACHE_KEY, $cache);
        }
        return new StudentGradeVisibilityDecision($cache[$studentId] === 'allowed', $cache[$studentId]);
    }

    private function logUnavailable(\Throwable $exception)
    {
        try {
            Log::warning('Student grade visibility lookup unavailable', ['exception'=>get_class($exception)]);
        } catch (\Throwable $loggingFailure) {
            // A broken logging sink must not turn a denied decision into an allow or expose SQL.
        }
    }
}
