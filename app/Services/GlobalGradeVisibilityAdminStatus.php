<?php

namespace App\Services;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/** Management projection only; never initializes storage or changes effective policy. */
class GlobalGradeVisibilityAdminStatus
{
    public function snapshot(): array
    {
        $user = Auth::guard('web')->user();
        if (!$user || !$user->exists || (string) $user->type !== '2'
            || !DB::table('users')->where('id', $user->getKey())->where('type', '2')->exists()) {
            throw new AuthorizationException();
        }
        $decision = app(GlobalGradeVisibility::class)->decide()->toArray();
        $result = ['mode'=>$decision['mode'], 'effective'=>$decision['enabled'],
            'emergency_denied'=>$decision['emergency_denied'], 'stored'=>null,
            'actor_name'=>null, 'time_label'=>'', 'available'=>false, 'mutable'=>false];
        // Inactive installations need no global tables, even for management rendering.
        if ($decision['mode'] !== 'database') return $result;
        try {
            $result['stored'] = app(GlobalGradeControl::class)->stateForAdmin();
            $result['actor_name'] = DB::table('users')->where('id', $result['stored']['updated_by'])->value('name');
            $result['time_label'] = \Carbon\Carbon::parse($result['stored']['updated_at'], config('app.timezone'))
                ->setTimezone('Asia/Damascus')->format('Y/m/d H:i:s');
            $result['effective'] = !$result['emergency_denied'] && $result['stored']['enabled'];
            $result['available'] = true;
            $result['mutable'] = true;
        } catch (AuthorizationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            Log::warning('Admin global grade status unavailable.', ['exception_class'=>get_class($e)]);
            $result['effective'] = false;
        }
        return $result;
    }
}
