<?php

namespace App\Http\Middleware;

use App\Services\SchoolRememberDevices;
use App\Services\SchoolSessionPolicy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ApplySchoolSessionPolicy
{
    public function handle(Request $request, \Closure $next)
    {
        $devices=app(SchoolRememberDevices::class);
        if (!$devices->enabled()) return $next($request);
        $policy=app(SchoolSessionPolicy::class);$guard=Auth::guard('web');
        // Never allow Laravel 7's unbounded legacy recaller to authenticate in the new policy.
        if ($request->cookies->has($guard->getRecallerName())) {
            \Illuminate\Support\Facades\Cookie::queue(\Illuminate\Support\Facades\Cookie::forget($guard->getRecallerName(),config('session.path'),config('session.domain')));
            $request->cookies->remove($guard->getRecallerName());
        }
        try {
            $user=$guard->user();$meta=$request->session()->get(SchoolSessionPolicy::KEY,[]);$now=$devices->now();
            $last=$meta['last_activity'] ?? $request->attributes->get('school_auth.file_activity');
            $limit=$meta ? $policy->minutes($user ? $user->type : '') : (int)config('school_auth.legacy_idle_minutes',120);
            $expired=$last !== null && (!is_int($last) || $last>$now || $now-$last >= $limit*60);
            $invalid=$user && (!$devices->eligible($user) || (isset($meta['user_id']) && (($meta['user_id'] ?? null)!=$user->id
                || !hash_equals($meta['security'] ?? '',$devices->securityHash($user)))));
            $deviceId=$meta['device_id'] ?? null;
            if ($user && $deviceId) {
                $grant=$devices->sessionDevice($deviceId,$user);
                if (!$grant) $invalid=true;
                else $request->attributes->set('school_auth.device_expiry',$devices->time($grant->expires_at));
            }
            if ($expired || $invalid) {
                if ($invalid && $deviceId) $devices->revoke($deviceId,$user->id);
                $guard->logoutCurrentDevice();$request->session()->invalidate();$request->session()->regenerateToken();$user=null;
                if ($invalid) {$policy->forgetRemember();$request->cookies->remove($policy->cookieName());}
            }
            if (!$user && $request->cookies->has($policy->cookieName())) {
                $recall=$devices->consume($request->cookie($policy->cookieName()));
                if ($recall['status']==='retry') {
                    $request->attributes->set('school_auth.rotation_retry',true);
                    return response(__('auth.remember_retry'),409)->header('Retry-After','1')->header('Cache-Control','private, no-store');
                }
                if ($recall['status']==='ok') {
                    $user=$recall['user'];$guard->login($user,false);$request->session()->regenerate();
                    $policy->begin($request,$user,$recall);
                } else $policy->forgetRemember();
            }
            if ($user) {
                // A failed persistence read never becomes an unrestricted remembered session.
                $meta=$request->session()->get(SchoolSessionPolicy::KEY,[]);
                if (!isset($meta['user_id'])) $policy->begin($request,$user);
                $request->session()->put(SchoolSessionPolicy::KEY.'.last_activity',$now);
            } else $request->session()->put(SchoolSessionPolicy::KEY,['last_activity'=>$now]);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('School session verification unavailable.', ['exception_class'=>get_class($e)]);
            return response(__('auth.temporary_failure'),503)->header('Cache-Control','private, no-store');
        }
        $response=$next($request);
        $user=$guard->user();$minutes=$policy->minutes($user ? $user->type : '');
        $meta=$request->session()->get(SchoolSessionPolicy::KEY,[]);
        if ($user && !empty($meta['device_id'])) {
            $minutes=min($minutes,max(0,($request->attributes->get('school_auth.device_expiry',0)-$devices->now())/60));
        }
        // StartSession adds the cookie after this middleware returns; its handler keeps the longer retention.
        config(['session.lifetime'=>$minutes]);
        return $response;
    }
}
