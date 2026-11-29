<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\GlobalGradeControl;
use App\Services\GlobalGradeVisibilityAdminStatus;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class GlobalGradeVisibilityController extends Controller
{
    public function __construct()
    {
        $this->middleware(function ($request, $next) {
            app()->setLocale('ar');
            $user = $request->user('web');
            abort_unless($user && $user->exists && (string) $user->type === '2'
                && DB::table('users')->where('id', $user->getKey())->where('type', '2')->exists(),
                403, __('global_grade_visibility.forbidden'));
            $response = $next($request);
            $response->headers->set('Cache-Control', 'private, no-store, max-age=0');
            return $response;
        });
    }

    public function status(GlobalGradeVisibilityAdminStatus $status)
    {
        $snapshot = $status->snapshot();
        return response()->json(['status'=>$snapshot], $this->unavailable($snapshot) ? 503 : 200);
    }

    public function update(Request $request, GlobalGradeControl $control, GlobalGradeVisibilityAdminStatus $status)
    {
        try {
            $data = Validator::make($request->all(), [
                'enabled'=>['required', function ($attribute, $value, $fail) {
                    if (!is_bool($value)) $fail(__('global_grade_visibility.invalid_state'));
                }],
                'confirmed'=>['required', function ($attribute, $value, $fail) {
                    if ($value !== true) $fail(__('global_grade_visibility.confirm_required'));
                }],
                'expected_revision'=>'required|integer|min:1|max:4294967295',
                'operation_id'=>'required|uuid',
            ], ['*'=>__('global_grade_visibility.validation')])->validate();
            if (config('student_results.global_control_mode', 'legacy') !== 'database') {
                return response()->json(['message'=>__('global_grade_visibility.inactive')], 409);
            }
            $receipt = $control->setEnabled($data['enabled'], $data['expected_revision'],
                $data['operation_id'], 'admin.global_grade_visibility');
            // A replay is a historical receipt: always refresh, never render receipt state as current.
            $snapshot = $status->snapshot();
            $message = $this->unavailable($snapshot) ? 'saved_refresh_failed' :
                ($snapshot['emergency_denied'] ? 'saved_emergency' : 'saved');
            return response()->json(['message'=>__('global_grade_visibility.'.$message),
                'committed'=>true, 'replayed'=>$receipt['replayed'], 'status'=>$snapshot], $this->unavailable($snapshot) ? 503 : 200);
        } catch (ValidationException $e) {
            $errors = []; $conflict = false;
            foreach ($e->errors() as $field=>$messages) foreach ($messages as $message) {
                $conflict = $conflict || in_array($message, ['global_grade_visibility.stale_revision',
                    'global_grade_visibility.operation_conflict'], true);
                $translated = __($message);
                $errors[$field][] = $translated === $message && strpos($message, 'global_grade_visibility.') === 0
                    ? __('global_grade_visibility.validation') : $translated;
            }
            return response()->json(['message'=>__('global_grade_visibility.'.($conflict ? 'conflict' : 'validation')),
                'errors'=>$errors], $conflict ? 409 : 422);
        } catch (AuthorizationException $e) {
            return response()->json(['message'=>__('global_grade_visibility.forbidden')], 403);
        } catch (\Throwable $e) {
            Log::warning('Admin global grade operation unavailable.', ['exception_class'=>get_class($e)]);
            return response()->json(['message'=>__('global_grade_visibility.unavailable')], 503);
        }
    }

    public function history(Request $request, GlobalGradeControl $control)
    {
        $data = Validator::make($request->query(), ['before'=>'nullable|integer|min:1|max:9223372036854775807'],
            ['*'=>__('global_grade_visibility.invalid_history')])->validate();
        $events = collect(); $actors = collect(); $available = false; $next = null;
        $inactive = config('student_results.global_control_mode', 'legacy') === 'legacy';
        if (!$inactive) {
            try {
                // Validate the active foundation as well as the cursor read; never disguise broken state as empty history.
                $control->stateForAdmin();
                $events = $control->auditForAdmin($data['before'] ?? null, 26);
                if ($events->count() > 25) { $events = $events->take(25); $next = $events->last()->id; }
                $actors = DB::table('users')->whereIn('id', $events->pluck('actor_id')->unique())->pluck('name', 'id');
                $available = true;
            } catch (AuthorizationException $e) { throw $e; }
            catch (\Throwable $e) { Log::warning('Admin global grade audit unavailable.', ['exception_class'=>get_class($e)]); }
        }
        return response()->view('admin.student_grade_restrictions.global_history',
            compact('events', 'actors', 'available', 'inactive', 'next'), $inactive || $available ? 200 : 503);
    }

    private function unavailable(array $snapshot): bool
    {
        return $snapshot['mode'] !== 'legacy' && !$snapshot['available'];
    }
}
