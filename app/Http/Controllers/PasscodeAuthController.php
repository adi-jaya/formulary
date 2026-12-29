<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\FormularySessionService;
use App\Services\PasscodeService;
use App\Support\TextNormalizer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PasscodeAuthController extends Controller
{
    public function showGate(Request $request, FormularySessionService $session): View|RedirectResponse
    {
        if ($session->isAdmin($request)) {
            return redirect()->route('proposals.index');
        }

        if ($session->isDoctor($request)) {
            $doctorId = $session->doctorId($request);
            $periodYear = $session->periodYear($request);

            if (
                $session->canDoctorEdit($request)
                && $doctorId !== null
                && $periodYear !== null
                && ! $session->hasDoctorSubmittedInPeriod($doctorId, $periodYear)
            ) {
                return redirect()->route('proposals.create');
            }

            return redirect()->route('proposals.index');
        }

        return view('auth.passcode-gate');
    }

    public function verify(
        Request $request,
        PasscodeService $passcodeService,
        FormularySessionService $session
    ): JsonResponse {
        $validated = $request->validate(
            [
                'passcode' => ['required', 'string', 'regex:/^\d{6}$/'],
            ],
            [
                'passcode.required' => 'Passcode 6 digit wajib diisi.',
                'passcode.regex' => 'Passcode harus berupa 6 digit angka.',
            ]
        );

        $result = $passcodeService->verify((string) $validated['passcode']);

        if ($result['status'] === 'admin') {
            $session->loginAdmin($request);

            return response()->json([
                'success' => true,
                'role' => FormularySessionService::ROLE_ADMIN,
                'welcome_message' => $result['message'],
                'redirect_url' => route('proposals.index'),
            ]);
        }

        if (
            in_array($result['status'], ['doctor_full', 'doctor_read_only'], true)
            && $result['doctor'] !== null
            && $result['passcode'] !== null
            && $result['period_year'] !== null
        ) {
            $accessMode = $result['status'] === 'doctor_full'
                ? FormularySessionService::ACCESS_FULL
                : FormularySessionService::ACCESS_READ_ONLY;

            $result['passcode']->forceFill(['last_used_at' => now()])->save();
            $session->loginDoctor($request, $result['doctor'], $result['period_year'], $accessMode);

            $redirectUrl = ($accessMode === FormularySessionService::ACCESS_FULL && ! $result['has_submitted'])
                ? route('proposals.create')
                : route('proposals.index');

            return response()->json([
                'success' => true,
                'role' => FormularySessionService::ROLE_DOCTOR,
                'access_mode' => $accessMode,
                'welcome_message' => $result['message'],
                'redirect_url' => $redirectUrl,
            ]);
        }

        return response()->json([
            'success' => false,
            'status' => $result['status'],
            'message' => $result['message'],
        ], 422);
    }

    public function logout(Request $request, FormularySessionService $session): RedirectResponse
    {
        $session->logout($request);

        return redirect()->route('auth.gate');
    }

    public function keepAlive(Request $request): JsonResponse
    {
        return response()->json([
            'authenticated' => true,
            'csrf_token' => $request->session()->token(),
        ])->header('Cache-Control', 'no-store, no-cache, must-revalidate, private');
    }

    public function updateReviewerName(Request $request, FormularySessionService $session): JsonResponse|RedirectResponse
    {
        $validated = $request->validate(
            [
                'reviewer_name' => ['required', 'string', 'max:120'],
            ],
            [
                'reviewer_name.required' => 'Nama petugas penelaah wajib diisi.',
                'reviewer_name.max' => 'Nama petugas penelaah maksimal 120 karakter.',
            ]
        );

        $name = TextNormalizer::collapseWhitespace((string) $validated['reviewer_name']);
        $session->setReviewerName($request, $name);

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'reviewer_name' => $session->reviewerName($request),
            ]);
        }

        return back()->with('status', 'Nama petugas penelaah berhasil diperbarui.');
    }
}
