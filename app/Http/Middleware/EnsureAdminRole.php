<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Services\FormularySessionService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureAdminRole
{
    public function __construct(
        private readonly FormularySessionService $sessionService
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->sessionService->isAdmin($request)) {
            abort(403, 'Akses khusus Admin/Farmasi.');
        }

        return $next($request);
    }
}
