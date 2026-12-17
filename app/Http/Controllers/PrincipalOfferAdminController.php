<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\SavePrincipalContactRequest;
use App\Http\Requests\UpdatePrinciplePeriodSettingsRequest;
use App\Models\FormularyPeriod;
use App\Models\PrincipalContact;
use App\Models\PrincipalInvitation;
use App\Models\PrincipalOffer;
use App\Services\FormularySessionService;
use App\Services\PrincipalPortalService;
use App\Support\TextNormalizer;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PrincipalOfferAdminController extends Controller
{
    public function index(Request $request, PrincipalPortalService $service): View
    {
        $now = Carbon::now('Asia/Jakarta');
        $yearParam = $request->query('year');

        $selectedYear = (is_numeric($yearParam) && (int) $yearParam >= 2024 && (int) $yearParam <= 2100)
            ? (int) $yearParam
            : ((int) (FormularyPeriod::query()->orderByDesc('period_year')->value('period_year') ?? $now->year));

        $defaults = FormularyPeriod::defaultDatesForYear($selectedYear, $now);
        $principleDefaults = FormularyPeriod::defaultPrincipleDatesForYear($selectedYear, $now);

        $period = FormularyPeriod::query()->firstOrCreate(
            ['period_year' => $selectedYear],
            [
                'open_month' => $defaults['open_month'],
                'open_starts_at' => $defaults['open_starts_at'],
                'open_ends_at' => $defaults['open_ends_at'],
                'is_open' => false,
                'updated_by' => 'Sistem',
            ]
        );

        $allowedStatuses = $period->allowedPrincipleStatuses();
        $scopedPrincipals = $service->discoverPeriodPrincipals($selectedYear, $allowedStatuses);
        $allPeriodPrincipals = $service->discoverPeriodPrincipals($selectedYear);

        $invitations = PrincipalInvitation::query()
            ->where('period_year', $selectedYear)
            ->with('offers')
            ->get()
            ->keyBy('principal_key');

        $allKeys = array_unique(array_merge(
            array_keys($allPeriodPrincipals),
            $invitations->keys()->all()
        ));

        $contacts = PrincipalContact::query()
            ->whereIn('principal_key', $allKeys)
            ->get()
            ->keyBy('principal_key');

        $search = TextNormalizer::collapseWhitespace((string) $request->query('search', ''));
        $statusFilter = (string) $request->query('status', 'all');
        if (! in_array($statusFilter, ['all', 'no_link', 'wa_not_sent', 'wa_sent', 'draft', 'finalized', 'needs_apply'], true)) {
            $statusFilter = 'all';
        }

        /** @var array<string, string> $waMessagesMap */
        $waMessagesMap = [];
        /** @var array<string, array<string, mixed>> $waStatusMap */
        $waStatusMap = [];
        /** @var array<string, string> $portalUrlsMap */
        $portalUrlsMap = [];

        $allRows = [];
        foreach ($allKeys as $principalKey) {
            /** @var PrincipalInvitation|null $invitation */
            $invitation = $invitations->get($principalKey);
            /** @var PrincipalContact|null $contact */
            $contact = $contacts->get($principalKey);

            $principalName = $invitation?->principal_name
                ?? ($scopedPrincipals[$principalKey]['principal_name'] ?? null)
                ?? ($allPeriodPrincipals[$principalKey]['principal_name'] ?? $principalKey);

            $medicineCount = $scopedPrincipals[$principalKey]['medicine_count'] ?? 0;
            $totalPeriodMedicines = $allPeriodPrincipals[$principalKey]['medicine_count'] ?? 0;

            $picName = $invitation?->pic_name ?: $contact?->pic_name;
            $picPhone = $invitation?->pic_phone ?: $contact?->pic_phone;

            $offers = $invitation !== null ? $invitation->offers : collect();
            $respondedCount = $offers->whereNotNull('availability_status')->count();
            $availableCount = $offers->where('availability_status', PrincipalOffer::AVAILABILITY_AVAILABLE)->count();
            $unappliedCount = $offers->filter(fn (PrincipalOffer $offer): bool => $offer->needsApplyToRecap())->count();
            $appliedCount = $offers->whereNotNull('applied_to_recap_at')->count();

            $portalUrl = $invitation !== null ? $service->buildPortalUrl($invitation) : null;
            $waMessage = $invitation !== null
                ? $service->buildWhatsappMessage(
                    $invitation->replicate()->fill(['pic_name' => $picName]),
                    $period,
                    $medicineCount
                )
                : null;
            $waUrl = $waMessage !== null ? $service->buildWhatsappUrl($picPhone, $waMessage) : null;

            if ($invitation !== null && $portalUrl !== null && $waMessage !== null) {
                $keyId = (string) $invitation->id;
                $portalUrlsMap[$keyId] = $portalUrl;
                $waMessagesMap[$keyId] = $waMessage;
                $waStatusMap[$keyId] = $service->formatWaStatus(
                    $invitation,
                    route('principle-offers.invitations.wa-status', $invitation)
                );
            }

            $allRows[] = [
                'principal_key' => $principalKey,
                'principal_name' => $principalName,
                'medicine_count' => $medicineCount,
                'total_period_medicines' => $totalPeriodMedicines,
                'invitation' => $invitation,
                'pic_name' => $picName,
                'pic_phone' => $picPhone,
                'portal_url' => $portalUrl,
                'wa_url' => $waUrl,
                'responded_count' => $respondedCount,
                'available_count' => $availableCount,
                'unapplied_count' => $unappliedCount,
                'applied_count' => $appliedCount,
            ];
        }

        usort(
            $allRows,
            static fn (array $a, array $b): int => strnatcasecmp((string) $a['principal_name'], (string) $b['principal_name'])
        );

        $summary = [
            'total_principals' => count($allRows),
            'wa_sent_count' => collect($allRows)->filter(fn (array $r): bool => $r['invitation']?->wa_sent_at !== null)->count(),
            'draft_count' => collect($allRows)->filter(fn (array $r): bool => $r['invitation'] !== null && ! $r['invitation']->isFinalized())->count(),
            'finalized_count' => collect($allRows)->filter(fn (array $r): bool => $r['invitation']?->isFinalized() === true)->count(),
            'unapplied_offers_count' => collect($allRows)->sum('unapplied_count'),
        ];

        $filteredRows = array_values(array_filter($allRows, function (array $row) use ($search, $statusFilter): bool {
            if ($search !== '') {
                $needle = mb_strtolower($search);
                $haystack = mb_strtolower($row['principal_name'].' '.($row['pic_name'] ?? '').' '.($row['pic_phone'] ?? ''));
                if (! str_contains($haystack, $needle)) {
                    return false;
                }
            }

            /** @var PrincipalInvitation|null $inv */
            $inv = $row['invitation'];

            return match ($statusFilter) {
                'no_link' => $inv === null,
                'wa_not_sent' => $inv !== null && $inv->wa_sent_at === null,
                'wa_sent' => $inv !== null && $inv->wa_sent_at !== null,
                'draft' => $inv !== null && ! $inv->isFinalized(),
                'finalized' => $inv !== null && $inv->isFinalized(),
                'needs_apply' => $row['unapplied_count'] > 0,
                default => true,
            };
        }));

        $availableYears = collect(range($now->year - 1, $now->year + 2))
            ->merge(FormularyPeriod::query()->pluck('period_year'))
            ->push($selectedYear)
            ->map(fn ($y): int => (int) $y)
            ->unique()
            ->sortDesc()
            ->values()
            ->all();

        $liveStatus = $this->resolvePrincipleLiveStatus($period, $now);

        return view('principle-offers.index', [
            'period' => $period,
            'selectedYear' => $selectedYear,
            'availableYears' => $availableYears,
            'principleStartsAt' => $period->effectivePrincipleStartDate()?->toDateString() ?? $principleDefaults['open_starts_at'],
            'principleEndsAt' => $period->effectivePrincipleEndDate()?->toDateString() ?? $principleDefaults['open_ends_at'],
            'allowedStatuses' => $allowedStatuses,
            'liveStatus' => $liveStatus,
            'summary' => $summary,
            'principalRows' => $filteredRows,
            'waMessagesMap' => $waMessagesMap,
            'waStatusMap' => $waStatusMap,
            'portalUrlsMap' => $portalUrlsMap,
            'filters' => [
                'search' => $search,
                'status' => $statusFilter,
            ],
        ]);
    }

    public function updatePeriodSettings(
        UpdatePrinciplePeriodSettingsRequest $request,
        FormularySessionService $session
    ): RedirectResponse|JsonResponse {
        $validated = $request->validated();
        $periodYear = (int) $validated['period_year'];
        $now = Carbon::now('Asia/Jakarta');
        $defaults = FormularyPeriod::defaultDatesForYear($periodYear, $now);
        $reviewerName = $session->reviewerName($request);

        $period = DB::transaction(function () use ($periodYear, $defaults, $validated, $reviewerName): FormularyPeriod {
            $period = FormularyPeriod::query()->firstOrCreate(
                ['period_year' => $periodYear],
                [
                    'open_month' => $defaults['open_month'],
                    'open_starts_at' => $defaults['open_starts_at'],
                    'open_ends_at' => $defaults['open_ends_at'],
                    'is_open' => false,
                    'updated_by' => $reviewerName,
                ]
            );

            $period->forceFill([
                'principle_open_starts_at' => $validated['principle_open_starts_at'],
                'principle_open_ends_at' => $validated['principle_open_ends_at'],
                'is_principle_open' => (bool) $validated['is_principle_open'],
                'principle_allowed_statuses' => $validated['principle_allowed_statuses'] ?? null,
                'principle_show_base_price' => (bool) $validated['principle_show_base_price'],
                'principle_show_apol_price' => (bool) $validated['principle_show_apol_price'],
                'updated_by' => $reviewerName,
            ])->save();

            return $period->fresh();
        });

        $dateRange = $period->formatPrincipleDateRange(shortMonth: true) ?? '-';
        $stateText = $period->is_principle_open ? 'Dibuka' : 'Ditutup';
        $message = "Pengaturan Portal Principle {$periodYear} ({$dateRange} — {$stateText}) berhasil disimpan.";

        if ($request->expectsJson()) {
            return response()->json([
                'message' => $message,
                'period' => [
                    'period_year' => (int) $period->period_year,
                    'principle_open_starts_at' => $period->effectivePrincipleStartDate()?->toDateString(),
                    'principle_open_ends_at' => $period->effectivePrincipleEndDate()?->toDateString(),
                    'is_principle_open' => (bool) $period->is_principle_open,
                    'principle_allowed_statuses' => $period->allowedPrincipleStatuses(),
                    'principle_show_base_price' => $period->showsBasePriceToPrinciple(),
                    'principle_show_apol_price' => $period->showsApolPriceToPrinciple(),
                    'updated_by' => $period->updated_by ?? '-',
                ],
                'live_status' => $this->resolvePrincipleLiveStatus($period, $now),
            ]);
        }

        return redirect()
            ->route('principle-offers.index', ['year' => $periodYear])
            ->with('status', $message);
    }

    public function generateAllInvitations(Request $request, PrincipalPortalService $service): RedirectResponse
    {
        $validated = $request->validate([
            'period_year' => ['required', 'integer', 'min:2024', 'max:2100'],
        ]);

        $periodYear = (int) $validated['period_year'];
        $result = $service->generateForAllPeriodPrincipals($periodYear);

        return redirect()
            ->route('principle-offers.index', ['year' => $periodYear])
            ->with('status', "Berhasil membuat {$result['created']} Magic Link baru ({$result['skipped']} Principle sudah memiliki tautan).");
    }

    public function regenerateInvitation(Request $request, PrincipalPortalService $service): RedirectResponse
    {
        $validated = $request->validate([
            'period_year' => ['required', 'integer', 'min:2024', 'max:2100'],
            'principal_name' => ['required', 'string', 'max:255'],
        ]);

        $periodYear = (int) $validated['period_year'];
        $invitation = $service->createOrRegenerateInvitation($periodYear, (string) $validated['principal_name']);

        return redirect()
            ->route('principle-offers.index', ['year' => $periodYear])
            ->with('status', "Magic Link baru untuk {$invitation->principal_name} berhasil dibuat.");
    }

    public function updateWaStatus(
        Request $request,
        PrincipalInvitation $invitation,
        PrincipalPortalService $service
    ): JsonResponse {
        $validated = $request->validate([
            'action' => ['required', Rule::in(['mark', 'reset'])],
            'method' => ['nullable', 'required_if:action,mark', Rule::in(PrincipalInvitation::WA_METHODS)],
        ]);

        if ($validated['action'] === 'mark') {
            $invitation = $service->markWaSent($invitation, (string) $validated['method']);
            $message = 'Status undangan WA Principle ditandai sudah dikirim.';
        } else {
            $invitation = $service->resetWaSent($invitation);
            $message = 'Status undangan WA Principle direset menjadi belum dikirim.';
        }

        $waSentCount = PrincipalInvitation::query()
            ->where('period_year', $invitation->period_year)
            ->whereNotNull('wa_sent_at')
            ->count();

        return response()->json([
            'message' => $message,
            'wa_status' => $service->formatWaStatus(
                $invitation,
                route('principle-offers.invitations.wa-status', $invitation)
            ),
            'summary' => [
                'wa_sent_count' => $waSentCount,
            ],
        ]);
    }

    public function updateAccess(Request $request, PrincipalInvitation $invitation): RedirectResponse|JsonResponse
    {
        $validated = $request->validate([
            'action' => ['required', Rule::in(['override_open', 'override_closed', 'override_default', 'reopen'])],
        ]);

        $message = match ($validated['action']) {
            'override_open' => tap('Akses portal dibuka khusus untuk Principle ini.', fn () => $invitation->forceFill(['access_override' => PrincipalInvitation::OVERRIDE_OPEN])->save()),
            'override_closed' => tap('Akses portal ditutup untuk Principle ini.', fn () => $invitation->forceFill(['access_override' => PrincipalInvitation::OVERRIDE_CLOSED])->save()),
            'override_default' => tap('Akses portal dikembalikan mengikuti jadwal periode.', fn () => $invitation->forceFill(['access_override' => null])->save()),
            'reopen' => tap('Kunci finalisasi dibuka kembali. Principle dapat merevisi penawaran.', fn () => $invitation->forceFill([
                'status' => PrincipalInvitation::STATUS_DRAFT,
                'finalized_at' => null,
            ])->save()),
        };

        if ($request->expectsJson()) {
            return response()->json(['message' => $message]);
        }

        return back()->with('status', $message);
    }

    public function saveContact(SavePrincipalContactRequest $request, PrincipalPortalService $service): RedirectResponse|JsonResponse
    {
        $validated = $request->validated();
        $contact = $service->saveContact(
            (string) $validated['principal_name'],
            $validated['pic_name'] ?? null,
            $validated['pic_phone'] ?? null
        );

        $periodYear = isset($validated['period_year']) ? (int) $validated['period_year'] : null;
        if ($periodYear !== null) {
            PrincipalInvitation::query()
                ->where('period_year', $periodYear)
                ->where('principal_key', $contact->principal_key)
                ->update([
                    'pic_name' => $contact->pic_name,
                    'pic_phone' => $contact->pic_phone,
                ]);
        }

        $message = "Kontak PIC untuk {$contact->principal_name} berhasil disimpan.";

        if ($request->expectsJson()) {
            return response()->json([
                'message' => $message,
                'contact' => $contact,
            ]);
        }

        return redirect()
            ->route('principle-offers.index', $periodYear !== null ? ['year' => $periodYear] : [])
            ->with('status', $message);
    }

    public function show(PrincipalInvitation $invitation, PrincipalPortalService $service): View
    {
        $now = Carbon::now('Asia/Jakarta');
        $defaults = FormularyPeriod::defaultDatesForYear((int) $invitation->period_year, $now);

        $period = FormularyPeriod::query()->where('period_year', $invitation->period_year)->first()
            ?? new FormularyPeriod([
                'period_year' => $invitation->period_year,
                'open_month' => $defaults['open_month'],
                'is_principle_open' => false,
                'principle_show_base_price' => true,
                'principle_show_apol_price' => true,
            ]);

        $rows = $service->buildPortalMedicineRows($invitation, $period, includeAdminComparison: true);
        $access = $service->resolvePortalAccess($invitation, $period, $now);

        $stats = [
            'total_medicines' => count($rows),
            'responded_count' => collect($rows)->filter(fn (array $r): bool => $r['availability_status'] !== null)->count(),
            'available_count' => collect($rows)->where('availability_status', PrincipalOffer::AVAILABILITY_AVAILABLE)->count(),
            'unavailable_count' => collect($rows)->whereIn('availability_status', [PrincipalOffer::AVAILABILITY_UNAVAILABLE, PrincipalOffer::AVAILABILITY_DISCONTINUED])->count(),
            'can_apply_count' => collect($rows)->where('can_apply', true)->count(),
            'needs_apply_count' => collect($rows)->where('needs_apply', true)->count(),
            'applied_count' => collect($rows)->filter(fn (array $r): bool => ! empty($r['applied_to_recap_at']))->count(),
        ];

        return view('principle-offers.show', [
            'invitation' => $invitation,
            'period' => $period,
            'rows' => $rows,
            'access' => $access,
            'stats' => $stats,
            'portalUrl' => $service->buildPortalUrl($invitation),
            'recapUrl' => route('proposals.index', [
                'period_year' => $invitation->period_year,
                'principal' => $invitation->principal_name,
            ]),
        ]);
    }

    public function applyToRecap(
        Request $request,
        PrincipalInvitation $invitation,
        PrincipalPortalService $service,
        FormularySessionService $session
    ): RedirectResponse|JsonResponse {
        $validated = $request->validate([
            'mode' => ['required', Rule::in(['single', 'all'])],
            'offer_id' => ['nullable', 'required_if:mode,single', 'integer'],
        ]);

        $reviewerName = $session->reviewerName($request);

        if ($validated['mode'] === 'single') {
            $offer = PrincipalOffer::query()
                ->where('principal_invitation_id', $invitation->id)
                ->where('id', (int) $validated['offer_id'])
                ->first();

            if ($offer === null) {
                abort(404);
            }

            if (! $offer->canApplyToRecap()) {
                $errorMsg = 'Penawaran obat ini tidak memiliki harga tersedia untuk diterapkan ke Rekapitulasi.';
                if ($request->expectsJson()) {
                    return response()->json(['message' => $errorMsg], 422);
                }

                return back()->with('error', $errorMsg);
            }

            $updatedItems = $service->applyOfferToRecap($offer, $reviewerName);
            $message = "Harga penawaran {$offer->medicine_name} berhasil diterapkan ke {$updatedItems} baris usulan di Rekapitulasi.";
        } else {
            $result = $service->applyAllAvailableOffersToRecap($invitation, $reviewerName);
            $message = "Berhasil menerapkan {$result['applied_offers']} penawaran obat ke {$result['updated_items']} baris usulan di Rekapitulasi.";
        }

        if ($request->expectsJson()) {
            return response()->json(['message' => $message]);
        }

        return redirect()
            ->route('principle-offers.invitations.show', $invitation)
            ->with('status', $message);
    }

    /**
     * @return array{type: string, label: string}
     */
    private function resolvePrincipleLiveStatus(FormularyPeriod $period, Carbon $now): array
    {
        $today = $now->copy()->timezone('Asia/Jakarta');
        $dateRange = $period->formatPrincipleDateRange(shortMonth: true);

        if (! $period->hasPrincipleDateRange()) {
            return $period->is_principle_open
                ? ['type' => 'active', 'label' => 'AKTIF — Portal Principle dibuka']
                : ['type' => 'closed', 'label' => 'Belum Diatur — Portal Principle saat ini ditutup'];
        }

        if ($period->isWithinPrincipleOpenWindow($today) && $period->is_principle_open) {
            return [
                'type' => 'active',
                'label' => "AKTIF — Principle dapat mengisi penawaran ({$dateRange})",
            ];
        }

        if ($period->isBeforePrincipleOpenWindow($today)) {
            return [
                'type' => 'scheduled',
                'label' => "Terjadwal {$dateRange} — Saat ini belum dibuka",
            ];
        }

        if ($period->isWithinPrincipleOpenWindow($today) && ! $period->is_principle_open) {
            return [
                'type' => 'closed',
                'label' => "Ditutup Manual — Jadwal {$dateRange} sedang tidak dibuka",
            ];
        }

        return [
            'type' => 'ended',
            'label' => "Jadwal pengisian {$dateRange} telah berakhir (Mode Baca)",
        ];
    }
}
