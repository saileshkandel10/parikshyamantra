<?php

use App\Http\Middleware\AuthenticateMobile;
use App\Http\Middleware\EnsureDemoAccounts;
use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use App\Services\PortalResolver;
use Inertia\Inertia;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Spatie\Permission\Middleware\RoleMiddleware;
use Spatie\Permission\Middleware\RoleOrPermissionMiddleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Behind Vercel's proxy: honour X-Forwarded-* so generated
        // URLs use https and the real client IP is seen.
        $middleware->trustProxies(at: '*');
        $middleware->web(append: [
            EnsureDemoAccounts::class,
            EnsureUserIsActive::class,
            HandleInertiaRequests::class,
        ]);
        // API too: on a fresh Vercel instance the first request may be
        // a Flutter login, and demo accounts must exist before it.
        $middleware->api(append: [
            EnsureDemoAccounts::class,
        ]);

        // Spatie Laravel Permission middleware aliases + account-status guard.
        $middleware->alias([
            'role' => RoleMiddleware::class,
            'permission' => PermissionMiddleware::class,
            'role_or_permission' => RoleOrPermissionMiddleware::class,
            'active' => EnsureUserIsActive::class,
            'mobile.auth' => AuthenticateMobile::class,
        ]);

        $middleware->redirectGuestsTo(fn () => route('login'));
        $middleware->redirectUsersTo(
            fn (Request $request) => app(PortalResolver::class)->homeUrl($request->user())
        );
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // One-line server-side error log (class/message/location) so
        // production failures are diagnosable from runtime logs
        // without exposing details to users.
        $exceptions->report(function (Throwable $exception): bool {
            error_log('[pm-error] '.get_class($exception).': '
                .$exception->getMessage().' @ '
                .$exception->getFile().':'.$exception->getLine());

            // Local/debug keeps the full framework report; production
            // keeps only the one-line summary above.
            return (bool) config('app.debug');
        });
        // Branded Inertia error page in production (debug off). In local/debug
        // the framework error page is kept so developers see stack traces.
        // API requests always keep JSON error responses.
        $exceptions->respond(function (Response $response, Throwable $exception, Request $request) {
            $status = $response->getStatusCode();

            if (! config('app.debug')
                && ! $request->is('api/*')
                && in_array($status, [403, 404, 419, 429, 500, 503], true)) {
                return Inertia::render('Public/Error', [
                    'status' => $status,
                ])->toResponse($request)->setStatusCode($status);
            }

            return $response;
        });
    })->create();
