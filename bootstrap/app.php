<?php

use App\Http\Middleware\BypassViteHotReloadForTunnel;
use App\Http\Middleware\EnsureAdminRole;
use App\Http\Middleware\EnsureDoctorRole;
use App\Http\Middleware\EnsureFormularyAuthenticated;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trustProxies(at: '*');
        $middleware->append(BypassViteHotReloadForTunnel::class);
        $middleware->alias([
            'formulary.auth' => EnsureFormularyAuthenticated::class,
            'formulary.admin' => EnsureAdminRole::class,
            'formulary.doctor' => EnsureDoctorRole::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
