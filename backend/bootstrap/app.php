<?php

use App\Http\Middleware\EnsureOAuthSessionIsCurrent;
use App\Http\Middleware\EnsurePublicApiJson;
use App\Http\Middleware\PublicApiAuth;
use App\Http\Middleware\PublicApiHost;
use App\Services\PublicApi\ApiErrors;
use App\Services\PublicApi\ApiException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        api: [
            __DIR__.'/../routes/api.php',
            __DIR__.'/../routes/public.php',
        ],
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        apiPrefix: '',
        then: fn () => Route::middleware('web')->group(base_path('routes/oauth.php')),
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Only the pages that connect an AI assistant use browser sessions, so CSRF stays on for them.
        $middleware->web(append: [EnsureOAuthSessionIsCurrent::class]);
        $middleware->prepend(PublicApiHost::class);
        $middleware->alias([
            'public_api' => PublicApiAuth::class,
            'public_api_json' => EnsurePublicApiJson::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontFlash(['code']);
        $exceptions->dontReport(ApiException::class);
        $exceptions->render(fn (Throwable $exception, Request $request) => PublicApiHost::matches($request) ? ApiErrors::render($exception, $request) : null);
        // Everything but the assistant approval page is an API, whatever Accept header the client sends.
        $exceptions->shouldRenderJsonWhen(fn (Request $request): bool => ! $request->is('oauth/*') || $request->expectsJson());
        $exceptions->render(function (AuthenticationException $exception, Request $request) {
            return $request->is('oauth/*')
                ? redirect()->guest(route('login'))
                : response()->json(['message' => $exception->getMessage()], 401);
        });
    })
    ->withSchedule(function (Schedule $schedule): void {
        $schedule->command('auth:clear-resets')->daily();
        // Longer than a refresh token lasts: purging sooner would hide a live assistant from revocation.
        $schedule->command('passport:purge --hours=768')->daily();
        $schedule->command('campaign:dispatch-due --chunk=200')->everyThirtySeconds();
    })
    ->create();
