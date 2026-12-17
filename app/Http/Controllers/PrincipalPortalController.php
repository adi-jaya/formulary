<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\SubmitPrincipalOfferRequest;
use App\Models\FormularyPeriod;
use App\Models\PrincipalOffer;
use App\Services\PrincipalPortalService;
use App\Services\ProposalExportService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PrincipalPortalController extends Controller
{
    public function show(string $token, PrincipalPortalService $service): Response
    {
        $invitation = $service->resolveInvitationByToken($token);
        if ($invitation === null) {
            abort(404);
        }

        $invitation->forceFill(['last_accessed_at' => now()])->save();

        $period = $this->resolvePeriodForInvitation($invitation->period_year);
        $access = $service->resolvePortalAccess($invitation, $period);
        $rows = $access['can_view_summary']
            ? $service->buildPortalMedicineRows($invitation, $period, includeAdminComparison: false)
            : [];

        return response()
            ->view('portal.principle', [
                'token' => $token,
                'invitation' => $invitation,
                'period' => $period,
                'access' => $access,
                'rows' => $rows,
                'showBasePrice' => $period->showsBasePriceToPrinciple(),
                'showApolPrice' => $period->showsApolPriceToPrinciple(),
            ])
            ->header('X-Robots-Tag', 'noindex, nofollow');
    }

    public function save(
        string $token,
        SubmitPrincipalOfferRequest $request,
        PrincipalPortalService $service
    ): JsonResponse|RedirectResponse {
        $invitation = $service->resolveInvitationByToken($token);
        if ($invitation === null) {
            abort(404);
        }

        $period = $this->resolvePeriodForInvitation($invitation->period_year);
        $access = $service->resolvePortalAccess($invitation, $period);

        if (! $access['can_edit']) {
            if ($request->expectsJson()) {
                return response()
                    ->json([
                        'success' => false,
                        'message' => $access['banner_message'],
                    ], 403)
                    ->header('X-Robots-Tag', 'noindex, nofollow');
            }

            return back()->with('error', $access['banner_message']);
        }

        $validated = $request->validated();

        if (($validated['action'] ?? 'draft') === 'finalize') {
            $expectedRows = $service->buildPortalMedicineRows($invitation, $period, includeAdminComparison: false);
            $submittedByKey = collect($validated['items'] ?? [])
                ->keyBy(fn (array $item): string => $service->normalizeKey((string) ($item['medicine_name'] ?? '')));

            foreach ($expectedRows as $expected) {
                $medKey = (string) $expected['medicine_key'];
                $submitted = $submittedByKey->get($medKey);
                if ($submitted === null || empty($submitted['availability_status'])) {
                    return response()
                        ->json([
                            'success' => false,
                            'message' => "Obat {$expected['medicine_name']}: pilih status ketersediaan terlebih dahulu sebelum finalisasi.",
                        ], 422)
                        ->header('X-Robots-Tag', 'noindex, nofollow');
                }

                if (
                    $submitted['availability_status'] === PrincipalOffer::AVAILABILITY_AVAILABLE
                    && (! isset($submitted['offer_price']) || (float) $submitted['offer_price'] <= 0)
                ) {
                    return response()
                        ->json([
                            'success' => false,
                            'message' => "Obat {$expected['medicine_name']}: Harga Penawaran wajib diisi (> 0) untuk obat yang tersedia.",
                        ], 422)
                        ->header('X-Robots-Tag', 'noindex, nofollow');
                }
            }
        }

        $updated = $service->saveSubmission($invitation, $period, $validated);
        $isFinalized = $updated->isFinalized();

        $message = $isFinalized
            ? 'Penawaran berhasil difinalisasi dan dikunci. Terima kasih atas kerja sama Anda.'
            : 'Draft penawaran berhasil disimpan.';

        return response()
            ->json([
                'success' => true,
                'status' => $updated->status,
                'message' => $message,
                'last_saved_at_label' => $updated->last_saved_at?->copy()->timezone('Asia/Jakarta')->format('d/m/Y H:i').' WIB',
                'finalized_at_label' => $updated->finalized_at !== null
                    ? $updated->finalized_at->copy()->timezone('Asia/Jakarta')->format('d/m/Y H:i').' WIB'
                    : null,
            ])
            ->header('X-Robots-Tag', 'noindex, nofollow');
    }

    public function exportXlsx(
        string $token,
        PrincipalPortalService $service,
        ProposalExportService $exportService
    ): StreamedResponse {
        $invitation = $service->resolveInvitationByToken($token);
        if ($invitation === null) {
            abort(404);
        }

        $period = $this->resolvePeriodForInvitation($invitation->period_year);
        $access = $service->resolvePortalAccess($invitation, $period);

        if (! $access['can_view_summary']) {
            abort(403, $access['banner_message']);
        }

        $rows = $service->buildPortalMedicineRows($invitation, $period, includeAdminComparison: false);
        $tempPath = $exportService->generatePrincipalPortalSummaryXlsx($invitation, $period, $rows);

        $safeName = preg_replace('/[^A-Za-z0-9._-]+/', '_', $invitation->principal_name) ?: 'principle';
        $timestamp = Carbon::now('Asia/Jakarta')->format('Ymd_His');
        $filename = "ringkasan_penawaran_{$safeName}_{$timestamp}.xlsx";

        return response()->streamDownload(function () use ($tempPath): void {
            $stream = fopen($tempPath, 'rb');
            if ($stream !== false) {
                fpassthru($stream);
                fclose($stream);
            }
            @unlink($tempPath);
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'X-Robots-Tag' => 'noindex, nofollow',
        ]);
    }

    private function resolvePeriodForInvitation(int $periodYear): FormularyPeriod
    {
        return FormularyPeriod::query()->where('period_year', $periodYear)->first()
            ?? new FormularyPeriod([
                'period_year' => $periodYear,
                'is_principle_open' => false,
                'principle_show_base_price' => true,
                'principle_show_apol_price' => true,
            ]);
    }
}
