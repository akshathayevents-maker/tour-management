<?php

use App\Http\Middleware\CleanInput;
use App\Http\Middleware\EnsureCompanyIsActive;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Spatie\Permission\Middleware\RoleMiddleware;
use Spatie\Permission\Middleware\RoleOrPermissionMiddleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->append(SecurityHeaders::class);
        $middleware->prependToGroup('web', CleanInput::class);

        // A new password signs out every other device.
        $middleware->authenticateSessions();

        $middleware->appendToGroup('web', [
            EnsureCompanyIsActive::class,
        ]);

        // A customer may answer long after opening their quotation, when the
        // session has ended. The secret in the address is the key here, no
        // cookie is trusted, so a form token would add nothing.
        $middleware->preventRequestForgery(except: ['q/*/accept', 'q/*/change']);

        $middleware->alias([
            'role' => RoleMiddleware::class,
            'permission' => PermissionMiddleware::class,
            'role_or_permission' => RoleOrPermissionMiddleware::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Traveller document numbers must not sit in the session after a failed save.
        $exceptions->dontFlash(['id_number']);

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
