<?php

use App\Http\Middleware\BypassViteHotReloadForTunnel;
use App\Http\Middleware\EnsureAdminRole;
use App\Http\Middleware\EnsureDoctorRole;
use App\Http\Middleware\EnsureFormularyAuthenticated;
use App\Services\FormularySessionService;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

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
        $exceptions->respond(function (Response $response, Throwable $e, Request $request): Response {
            if ($response->getStatusCode() !== 419) {
                return $response;
            }

            if ($request->expectsJson()) {
                return response()->json([
                    'message' => 'Sesi halaman telah berakhir. Silakan muat ulang halaman dan coba kembali.',
                    'expired' => true,
                ], 419);
            }

            if ($request->is('penawaran/*')) {
                $token = $request->route('token');
                $message = 'Sesi halaman telah berakhir. Silakan muat ulang halaman dan simpan ulang penawaran Anda.';

                if (is_string($token) && $token !== '') {
                    return redirect()
                        ->route('portal.principle.show', ['token' => $token])
                        ->with('error', $message);
                }

                return redirect()->back()->with('error', $message);
            }

            if ($request->routeIs('auth.logout')) {
                return redirect()
                    ->route('auth.gate')
                    ->with('info', 'Sesi Anda sudah berakhir. Silakan masuk kembali.');
            }

            if ($request->hasSession() && app(FormularySessionService::class)->isAuthenticated($request)) {
                if ($request->routeIs('proposals.store')) {
                    return redirect()
                        ->route('proposals.create')
                        ->withInput($request->except('_token'))
                        ->with('info', 'Token keamanan formulir telah diperbarui otomatis. Mohon periksa kembali lalu klik Kirim Usulan.');
                }

                return redirect()
                    ->back()
                    ->withInput($request->except('_token'))
                    ->with('error', 'Halaman sudah kedaluwarsa. Token keamanan telah diperbarui — silakan ulangi aksi Anda.');
            }

            return redirect()
                ->route('auth.gate')
                ->with('info', 'Sesi Anda telah berakhir karena tidak aktif. Masukkan passcode kembali untuk melanjutkan — draf formulir usulan Anda tersimpan otomatis di perangkat ini.');
        });
    })->create();
