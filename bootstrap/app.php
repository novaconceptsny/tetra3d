<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
        using: function () {
            Route::middleware('web')
                ->group(base_path('routes/web.php'));

            Route::prefix('api')
                ->middleware('api')
                ->group(base_path('routes/api.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware) {
        // Default web middleware is handled automatically by Laravel 12

        $middleware->alias([
            'auth'           => \App\Http\Middleware\Authenticate::class,
            'auth.basic'     => \Illuminate\Auth\Middleware\AuthenticateWithBasicAuth::class,
            'cache.headers'  => \Illuminate\Http\Middleware\SetCacheHeaders::class,
            'can'            => \Illuminate\Auth\Middleware\Authorize::class,
            'guest'          => \App\Http\Middleware\RedirectIfAuthenticated::class,
            'password.confirm' => \Illuminate\Auth\Middleware\RequirePassword::class,
            'signed'         => \Illuminate\Routing\Middleware\ValidateSignature::class,
            'throttle'       => \Illuminate\Routing\Middleware\ThrottleRequests::class,
            'verified'       => \Illuminate\Auth\Middleware\EnsureEmailIsVerified::class,
            'email.verified' => \App\Http\Middleware\EnsureEmailIsVerified::class,
            'email.strict'   => \App\Http\Middleware\StrictEmailVerification::class,
        ]);
    })
    ->withSchedule(function (Schedule $schedule) {
        $schedule->command('media-library:delete-old-temporary-uploads')->daily();
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // On CSRF token mismatch (419) from a normal form post (e.g. a stale
        // login page), redirect back instead of showing the "Page Expired"
        // page. If the user is already logged in, the guest middleware then
        // forwards them to the dashboard (/tour-360).
        // AJAX/JSON requests keep the real 419 so front-end code can show its
        // own "session expired" message (see pages/tour.blade.php).
        // Note: Laravel converts TokenMismatchException into HttpException(419)
        // before render callbacks run, so we must match the HttpException.
        $exceptions->render(function (\Symfony\Component\HttpKernel\Exception\HttpException $e, $request) {
            if (! $e->getPrevious() instanceof \Illuminate\Session\TokenMismatchException || $request->expectsJson()) {
                return null;
            }

            return redirect()
                ->back()
                ->withInput($request->except('_token', 'password', 'password_confirmation'))
                ->with('status', 'Your session expired — please try again.');
        });
    })->create();
