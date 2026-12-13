<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Services\FormularySessionService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureFormularyAuthenticated
{
    public function __construct(
        private readonly FormularySessionService $sessionService
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->sessionService->isAuthenticated($request)) {
            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json([
                    'message' => 'Sesi tidak valid. Silakan masukkan passcode terlebih dahulu.',
                ], 401);
            }

            return redirect()->route('auth.gate');
        }

        return $next($request);
    }
}
