<?php

namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/** Shared Web/API global ceiling. The default legacy rollout never queries new tables. */
class GlobalGradeVisibility
{
    public const CACHE_KEY = 'student_grade_global.decision';

    public function decide(Request $request = null): GlobalGradeVisibilityDecision
    {
        $mode = config('student_results.global_control_mode','legacy');
        $raw = config('student_results.student_pages_enabled',false);
        if ($mode === 'legacy') {
            // Preserve the existing Boolean interface until explicit backend activation.
            $allow = is_string($raw) ? filter_var($raw,FILTER_VALIDATE_BOOLEAN) : (bool) $raw;
            return new GlobalGradeVisibilityDecision($allow,$allow ? 'legacy_allowed' : 'emergency_denied','legacy',!$allow);
        }
        if ($mode !== 'database') return new GlobalGradeVisibilityDecision(false,'invalid_mode','invalid',false);
        $allow = (is_bool($raw) || is_int($raw) || is_string($raw))
            && filter_var($raw,FILTER_VALIDATE_BOOLEAN,FILTER_NULL_ON_FAILURE) === true;
        if (!$allow) return new GlobalGradeVisibilityDecision(false,'emergency_denied','database',true);
        $request = $request ?: (app()->bound('request') ? app('request') : null);
        try {
            $cacheable = $request instanceof Request && DB::transactionLevel() === 0;
            if ($cacheable && $request->attributes->get(self::CACHE_KEY) instanceof GlobalGradeVisibilityDecision) {
                return $request->attributes->get(self::CACHE_KEY);
            }
            $state = app(GlobalGradeControl::class)->state();
            $decision = new GlobalGradeVisibilityDecision($state['enabled'],$state['enabled'] ? 'database_allowed' : 'database_denied','database',false,$state);
        } catch (\Throwable $e) {
            try { Log::warning('Global student grade visibility unavailable',['exception'=>get_class($e)]); } catch (\Throwable $ignored) {}
            $decision = new GlobalGradeVisibilityDecision(false,'unavailable','database',false);
        }
        if (!empty($cacheable)) $request->attributes->set(self::CACHE_KEY,$decision);
        return $decision;
    }
}
