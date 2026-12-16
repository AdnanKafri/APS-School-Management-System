<?php

namespace App\Exceptions;

use Illuminate\Foundation\Exceptions\Handler as ExceptionHandler;
use Throwable;

class Handler extends ExceptionHandler
{
    /**
     * A list of the exception types that are not reported.
     *
     * @var array
     */
    protected $dontReport = [
        //
    ];

    /**
     * A list of the inputs that are never flashed for validation exceptions.
     *
     * @var array
     */
    protected $dontFlash = [
        'password',
        'password_confirmation',
    ];

    /**
     * Report or log an exception.
     *
     * @param  \Throwable  $exception
     * @return void
     *
     * @throws \Exception
     */
    public function report(Throwable $exception)
    {
        parent::report($exception);
    }

    /**
     * Render an exception into an HTTP response.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \Throwable  $exception
     * @return \Symfony\Component\HttpFoundation\Response
     *
     * @throws \Throwable
     */
    public function render($request, Throwable $exception)
    {
        if ($exception instanceof \Illuminate\Http\Exceptions\PostTooLargeException
            && $request->isMethod('POST')
            && $request->is('SMARMANger/dashboard/teacher/classes_lessons/store_items',
                'SMARMANger/dashboard/teacher/lesson-content/bulk/*/review',
                'SMARMANger/dashboard/video/update/*','SMARMANger/dashboard/audio/update/*')) {
            $message = __('lesson_content.server_limit', [], 'ar');
            return $request->expectsJson() ? response()->json(['message'=>$message], 413)
                : response(e($message), 413)->header('Content-Type', 'text/html; charset=UTF-8');
        }
        $publicComplaintSubmission = $request->isMethod('POST') && $request->routeIs(
            'website.complaints.store', 'website.staff_feedback.store.ar', 'website.staff_feedback.store.en'
        );
        if ($publicComplaintSubmission) {
            if (in_array($request->segment(1), ['ar', 'en'], true)) {
                app()->setLocale($request->segment(1));
            }
            if ($exception instanceof \Illuminate\Validation\ValidationException) {
                $exception->redirectTo($request->url());
            }
            if ($exception instanceof \Illuminate\Session\TokenMismatchException) {
                return redirect()->to($request->url())
                    ->withInput($request->except(array_merge($this->dontFlash, ['_token'])))
                    ->withErrors(['complaint' => __('complaints.validation.session_expired')]);
            }
        }
        if ($exception instanceof \Illuminate\Session\TokenMismatchException ) {
            if ($request->is('complaint-portal/*')) {
                return redirect()->route('complaint-portal.login')->withErrors(['session' => __('complaint_portal.session_expired')]);
            }
            $navigation = app(\App\Services\SchoolLoginNavigation::class);
            if (config('school_auth.enabled', false) === true && $request->is('login1','login','ar/login','en/login')) {
                $locale=$request->input('login_locale');
                if (!in_array($locale,['ar','en'],true)) $locale=$navigation->locale($request);
                $message=__('auth.form_expired',[],$locale);
                if ($request->expectsJson()) return response()->json(['message'=>$message],419);
                $email=$request->input('email');
                return redirect()->to(url($locale.'/adh-login'))->withInput(is_string($email) ? ['email'=>mb_substr($email,0,255)] : [])
                    ->withErrors(['session'=>$message]);
            }
            $message = __('auth.session_expired', [], $navigation->locale($request));
            if ($request->expectsJson()) return response()->json(['message' => $message], 419);
            return redirect()->to($navigation->loginUrl($request))->withErrors(['session' => $message]);
        }
        return parent::render($request, $exception);
    }
}
