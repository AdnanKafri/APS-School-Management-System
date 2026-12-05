<?php

namespace App\Http\Middleware;

use App\Services\SchoolRememberDevices;
use App\Services\SchoolSessionPolicy;
use Illuminate\Http\Request;

class SchoolStartSession extends \Illuminate\Session\Middleware\StartSession
{
    public function handle($request, \Closure $next)
    {
        if (app(SchoolRememberDevices::class)->enabled()) {
            // Set the retention ceiling before constructing the file handler or running GC.
            config(['session.lifetime'=>app(SchoolSessionPolicy::class)->retention()]);
        }
        try {
            $response=parent::handle($request,$next);
        } catch (\Throwable $e) {
            if (!app(SchoolRememberDevices::class)->enabled()) throw $e;
            $delivery=$request->attributes->get('school_auth.device_delivering');
            if ($delivery) {
                try {app(SchoolRememberDevices::class)->revoke($delivery[0],$delivery[1]);} catch (\Throwable $ignored) {}
                \Illuminate\Support\Facades\Cookie::unqueue(app(SchoolSessionPolicy::class)->cookieName(),config('session.path'));
                app(SchoolSessionPolicy::class)->forgetRemember();
            }
            \Illuminate\Support\Facades\Log::warning('School session persistence unavailable.', ['exception_class'=>get_class($e)]);
            return response(__('auth.temporary_failure'),503)->header('Cache-Control','private, no-store');
        }
        if ($request->attributes->get('school_auth.rotation_retry')) {
            $response->headers->removeCookie(config('session.cookie'),config('session.path'),config('session.domain'));
        }
        return $response;
    }

    public function getSession(Request $request)
    {
        $session=parent::getSession($request);
        if (app(SchoolRememberDevices::class)->enabled()
            && !($session->getHandler() instanceof \Illuminate\Session\FileSessionHandler)
            && !(app()->environment('testing') && $session->getHandler() instanceof \Illuminate\Session\ArraySessionHandler)) {
            throw new \RuntimeException('School authentication policy requires reviewed file-session storage.');
        }
        if (app(SchoolRememberDevices::class)->enabled() && config('session.driver') === 'file') {
            // Trusted storage metadata permits a conservative transition of unmarked legacy sessions.
            $id=$session->getId();
            if (preg_match('/^[a-zA-Z0-9]{40}$/D',$id)) {
                $file=config('session.files').DIRECTORY_SEPARATOR.$id;
                $request->attributes->set('school_auth.file_activity',is_file($file) ? filemtime($file) : null);
            }
        }
        return $session;
    }

    protected function saveSession($request)
    {
        if (!$request->attributes->get('school_auth.rotation_retry')) parent::saveSession($request);
    }
}
