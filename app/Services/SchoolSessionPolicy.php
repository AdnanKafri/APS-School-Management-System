<?php

namespace App\Services;

use App\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;

class SchoolSessionPolicy
{
    const KEY = 'school_auth';

    public function minutes($type): int
    {
        return (int)config('school_auth.idle_minutes.'.(string)$type, config('school_auth.default_idle_minutes',120));
    }

    public function retention(): int { return max(120, ...array_values(config('school_auth.idle_minutes', ['0'=>10080]))); }
    public function cookieName(): string { return config('school_auth.cookie','aladham_remember_device'); }

    public function begin(Request $request, User $user, array $device = null): void
    {
        $devices=app(SchoolRememberDevices::class);
        $request->session()->put(self::KEY,['user_id'=>$user->id,'role'=>(string)$user->type,
            'security'=>$devices->securityHash($user),'last_activity'=>$devices->now(),'device_id'=>$device['id'] ?? null]);
        if ($device) {
            $request->attributes->set('school_auth.device_expiry',$device['expires']);
            $request->attributes->set('school_auth.device_delivering',[$device['id'],$user->id]);
            $this->queueRemember($device);
        }
        else $this->forgetRemember();
    }

    public function queueRemember(array $device): void
    {
        $cookie=Cookie::make($this->cookieName(),$device['cookie'],1,config('session.path'),config('session.domain'),
            (bool)config('session.secure'),true,false,config('session.same_site','lax'));
        Cookie::queue($cookie->withExpires($device['expires']));
    }

    public function forgetRemember(): void
    {
        Cookie::queue(Cookie::forget($this->cookieName(),config('session.path'),config('session.domain')));
    }

    public function logout(Request $request): void
    {
        $user=Auth::guard('web')->user(); $meta=$request->session()->get(self::KEY,[]);
        if ($user && !empty($meta['device_id'])) app(SchoolRememberDevices::class)->revoke($meta['device_id'],$user->id);
        // Unlike logout(), this does not rotate the account-wide legacy remember token.
        Auth::guard('web')->logoutCurrentDevice();
        $request->session()->invalidate();$request->session()->regenerateToken();
        $this->forgetRemember();
    }
}
