<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Services\FormularySessionService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureDoctorRole
{
    public function __construct(
        private readonly FormularySessionService $sessionService
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        if ($this->sessionService->isAdmin($request)) {
            if ($request->isMethod('GET') || $request->isMethod('HEAD')) {
                return redirect()->route('proposals.index');
            }

            abort(403, 'Admin tidak diperkenankan mengisi formulir usulan dokter.');
        }

        if (! $this->sessionService->isDoctor($request)) {
            abort(403, 'Akses khusus Dokter.');
        }

        return $next($request);
    }
}
