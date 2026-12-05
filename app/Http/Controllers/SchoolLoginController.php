<?php

namespace App\Http\Controllers;

use App\Services\SchoolLoginNavigation;
use App\Services\SchoolRememberDevices;
use App\Services\SchoolSessionPolicy;
use Illuminate\Foundation\Auth\ThrottlesLogins;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

class SchoolLoginController extends Controller
{
    use ThrottlesLogins;
    public function username() { return 'email'; }

    public function login(Request $request)
    {
        $navigation=app(SchoolLoginNavigation::class);
        $locale=$request->input('login_locale');
        if (!in_array($locale,['ar','en'],true)) $locale=$navigation->locale($request);
        app()->setLocale($locale);$request->session()->put('locale',$locale);
        $validation=Validator::make($request->only('email','password'),['email'=>'required|string','password'=>'required|string'],[
            'email.required'=>__('auth.email_required'),'email.string'=>__('auth.email_required'),
            'password.required'=>__('auth.password_required'),'password.string'=>__('auth.password_required'),
        ]);
        if ($validation->fails()) {
            if ($request->expectsJson()) return response()->json(['message'=>$validation->errors()->first(),'errors'=>$validation->errors()],422);
            return redirect()->to($navigation->loginUrl($request))->withInput($this->safeInput($request))->withErrors($validation);
        }
        $issued=null;$switchStarted=false;
        try {
            if ($this->hasTooManyLoginAttempts($request)) {
                $seconds=$this->limiter()->availableIn($this->throttleKey($request));
                return $this->failure($request,__('auth.login_throttle',['seconds'=>$seconds]),429)->header('Retry-After',(string)$seconds);
            }
            $guard=Auth::guard('web');$provider=$guard->getProvider();$credentials=$request->only('email','password');
            $user=$provider->retrieveByCredentials($credentials);
            $devices=app(SchoolRememberDevices::class);$policy=app(SchoolSessionPolicy::class);
            if (!$user || !$provider->validateCredentials($user,$credentials) || !$devices->eligible($user)
                || !$navigation->home($user)) {
                $this->incrementLoginAttempts($request);
                return $this->failure($request,__('auth.login_failed'));
            }
            $remember=$request->boolean('remember') && $devices->canRemember($user);
            if ($remember) $issued=$devices->issue($user);
            $switchStarted=true;
            // End only this browser's previous grant after the new credentials have been validated.
            $old=$guard->user();$meta=$request->session()->get(SchoolSessionPolicy::KEY,[]);
            if ($old && !empty($meta['device_id'])) $devices->revoke($meta['device_id'],$old->id);
            $intended=$request->session()->get('url.intended');
            $request->session()->invalidate();$request->session()->regenerateToken();
            $request->session()->put('locale',$locale);
            if ($intended) $request->session()->put('url.intended',$intended);
            $guard->login($user,false); // Native five-year Remember Me is never issued.
            $policy->begin($request,$user,$issued);
            if ((string)$user->type==='8') $request->session()->put('complaint_auth_version',(int)$user->complaint_auth_version);
            $this->clearLoginAttempts($request);
            if ($request->wantsJson() && $request->is('login','ar/login','en/login')) return response()->json([],204);
            return redirect()->to($navigation->afterLogin($request,$user,$navigation->home($user)));
        } catch (\Throwable $e) {
            if ($issued) {
                try {app(SchoolRememberDevices::class)->revoke($issued['id'],$user->id);} catch (\Throwable $ignored) {}
            }
            if ($switchStarted) {
                try {
                    Auth::guard('web')->logoutCurrentDevice();
                    $request->session()->invalidate();$request->session()->regenerateToken();
                    app(SchoolSessionPolicy::class)->forgetRemember();
                } catch (\Throwable $ignored) {}
                $request->session()->put('locale',$locale);
            }
            // Never log credentials, validators, cookie contents, SQL or exception messages.
            Log::warning('School sign-in temporarily unavailable.', ['exception_class'=>get_class($e)]);
            return $this->failure($request,__('auth.temporary_failure'));
        }
    }

    private function safeInput(Request $request): array
    {
        $email=$request->input('email');
        return is_string($email) ? ['email'=>mb_substr($email,0,255)] : [];
    }

    private function failure(Request $request, string $message, int $status=422)
    {
        if ($request->expectsJson()) return response()->json(['message'=>$message,'errors'=>['email'=>[$message]]],$status);
        return redirect()->to(app(SchoolLoginNavigation::class)->loginUrl($request))
            ->withInput($this->safeInput($request))->withErrors(['email'=>$message]);
    }
}
