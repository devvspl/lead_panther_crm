<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Spatie\Permission\Middleware\RoleMiddleware;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Spatie\Permission\Middleware\RoleOrPermissionMiddleware;
use App\Http\Middleware\SecurityHeadersMiddleware;
use App\Http\Middleware\AuditActivityMiddleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withBroadcasting(__DIR__.'/../routes/channels.php', ['middleware' => ['web', 'auth']])
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->replace(\Illuminate\Http\Middleware\HandleCors::class, \App\Http\Middleware\CustomFormCors::class);
        $middleware->redirectUsersTo(function () {
            $user = auth()->user();
            return $user ? \App\Support\NavigationConfig::getDashboardRouteForUser($user) : route('dashboard');
        });
        $middleware->append(SecurityHeadersMiddleware::class);
        $middleware->web(append: [
            \App\Http\Middleware\EnforceSystemLock::class,
            \App\Http\Middleware\EnsureAccountIsActive::class,
            AuditActivityMiddleware::class,
            \App\Http\Middleware\TeamLeaderAccess::class,
        ]);
        $middleware->api(append: [
            \App\Http\Middleware\EnforceSystemLock::class,
            \App\Http\Middleware\EnsureAccountIsActive::class,
            AuditActivityMiddleware::class,
        ]);
        $middleware->alias([
            'role' => RoleMiddleware::class,
            'permission' => PermissionMiddleware::class,
            'role_or_permission' => RoleOrPermissionMiddleware::class,
        ]);
        $middleware->authenticateSessions();
        $middleware->appendToPriorityList(\Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests::class, \App\Http\Middleware\EnforceSystemLock::class);
        $middleware->appendToPriorityList(\App\Http\Middleware\EnforceSystemLock::class, \App\Http\Middleware\EnsureAccountIsActive::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
