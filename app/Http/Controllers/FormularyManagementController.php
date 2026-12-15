<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\UpdateFormularyPeriodRequest;
use App\Models\Doctor;
use App\Models\DoctorPasscode;
use App\Models\FormularyPeriod;
use App\Models\Medicine;
use App\Models\Principal;
use App\Services\FormularySessionService;
use App\Services\PasscodeService;
use App\Services\Sik2SyncService;
use App\Support\TextNormalizer;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Throwable;

class FormularyManagementController extends Controller
{
    public function index(Request $request, PasscodeService $passcodeService): View
    {
        $now = Carbon::now('Asia/Jakarta');
        $yearParam = $request->query('year');

        $selectedYear = (is_numeric($yearParam) && (int) $yearParam >= 2024 && (int) $yearParam <= 2100)
            ? (int) $yearParam
            : ((int) (FormularyPeriod::query()->orderByDesc('period_year')->value('period_year') ?? $now->year));

        $defaults = FormularyPeriod::defaultDatesForYear($selectedYear, $now);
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

        $liveStatus = $this->resolveLiveStatus($period, $now);

        $syncStats = [
            'active_doctors_count' => Doctor::query()->where('is_active', true)->count(),
            'active_medicines_count' => Medicine::query()->where('is_active', true)->count(),
            'principals_count' => Principal::query()->count(),
            'last_synced_at' => $this->resolveLastSyncedAt(),
        ];

        $search = TextNormalizer::collapseWhitespace((string) $request->query('search', ''));
        $statusFilter = (string) $request->query('status', 'all');
        if (! in_array($statusFilter, ['all', 'has_passcode', 'no_passcode', 'wa_not_sent', 'wa_sent', 'wa_sent_not_submitted', 'submitted'], true)) {
            $statusFilter = 'all';
        }

        $doctorQuery = Doctor::query()
            ->where('is_active', true)
            ->with([
                'passcodes' => fn ($q) => $q->where('period_year', $selectedYear),
                'proposals' => fn ($q) => $q->where('period_year', $selectedYear)->withCount('items'),
            ])
            ->orderBy('name');

        if ($search !== '') {
            $escaped = addcslashes($search, '%_');
            $doctorQuery->where(function ($q) use ($escaped): void {
                $q->where('name', 'like', "%{$escaped}%")
                    ->orWhere('specialty', 'like', "%{$escaped}%");
            });
        }

        if ($statusFilter === 'has_passcode') {
            $doctorQuery->whereHas('passcodes', fn ($q) => $q->where('period_year', $selectedYear));
        } elseif ($statusFilter === 'no_passcode') {
            $doctorQuery->whereDoesntHave('passcodes', fn ($q) => $q->where('period_year', $selectedYear));
        } elseif ($statusFilter === 'wa_not_sent') {
            $doctorQuery->whereHas('passcodes', fn ($q) => $q
                ->where('period_year', $selectedYear)
                ->whereNull('wa_sent_at'));
        } elseif ($statusFilter === 'wa_sent') {
            $doctorQuery->whereHas('passcodes', fn ($q) => $q
                ->where('period_year', $selectedYear)
                ->whereNotNull('wa_sent_at'));
        } elseif ($statusFilter === 'wa_sent_not_submitted') {
            $doctorQuery
                ->whereHas('passcodes', fn ($q) => $q
                    ->where('period_year', $selectedYear)
                    ->whereNotNull('wa_sent_at'))
                ->whereDoesntHave('proposals', fn ($q) => $q->where('period_year', $selectedYear));
        } elseif ($statusFilter === 'submitted') {
            $doctorQuery->whereHas('proposals', fn ($q) => $q->where('period_year', $selectedYear));
        }

        $doctors = $doctorQuery->get();

        /** @var array<int, string> $waMessagesMap */
        $waMessagesMap = [];
        /** @var array<int, array<string, mixed>> $waStatusMap */
        $waStatusMap = [];

        $doctorRows = $doctors->map(function (Doctor $doctor) use ($passcodeService, $period, &$waMessagesMap, &$waStatusMap): array {
            $passcode = $doctor->passcodes->first();
            $proposal = $doctor->proposals->first();
            $plainCode = $passcode !== null ? $passcodeService->decryptCode($passcode) : null;
            $waMessage = $passcode !== null ? $passcodeService->buildWhatsappMessage($doctor, $passcode, $period) : null;
            $waUrl = $waMessage !== null ? $passcodeService->buildWhatsappUrl($doctor, $waMessage) : null;

            if ($waMessage !== null) {
                $waMessagesMap[(int) $doctor->id] = $waMessage;
            }

            if ($passcode !== null) {
                $waStatusMap[(int) $doctor->id] = $passcodeService->formatWaStatus(
                    $passcode,
                    route('management.passcodes.wa-status', $doctor)
                );
            }

            return [
                'doctor' => $doctor,
                'passcode' => $passcode,
                'plain_code' => $plainCode,
                'wa_message' => $waMessage,
                'wa_url' => $waUrl,
                'has_submitted' => $proposal !== null,
                'submitted_items_count' => $proposal !== null ? (int) $proposal->items_count : 0,
            ];
        })->all();

        $availableYears = collect(range($now->year - 1, $now->year + 2))
            ->merge(FormularyPeriod::query()->pluck('period_year'))
            ->push($selectedYear)
            ->map(fn ($y) => (int) $y)
            ->unique()
            ->sortDesc()
            ->values()
            ->all();

        return view('management.index', [
            'period' => $period,
            'selectedYear' => $selectedYear,
            'availableYears' => $availableYears,
            'openStartsAt' => $period->effectiveStartDate()->toDateString(),
            'openEndsAt' => $period->effectiveEndDate()->toDateString(),
            'liveStatus' => $liveStatus,
            'syncStats' => $syncStats,
            'waSummary' => $passcodeService->summarizeWaDelivery($selectedYear),
            'doctorRows' => $doctorRows,
            'waMessagesMap' => $waMessagesMap,
            'waStatusMap' => $waStatusMap,
            'filters' => [
                'search' => $search,
                'status' => $statusFilter,
            ],
        ]);
    }

    public function updatePeriod(
        UpdateFormularyPeriodRequest $request,
        FormularySessionService $session
    ): RedirectResponse|JsonResponse {
        $validated = $request->validated();
        $periodYear = (int) $validated['period_year'];
        $openStartsAt = (string) $validated['open_starts_at'];
        $openEndsAt = (string) $validated['open_ends_at'];
        $openMonth = (int) Carbon::createFromFormat('Y-m-d', $openStartsAt, 'Asia/Jakarta')->month;
        $isOpen = (bool) $validated['is_open'];

        $period = DB::transaction(function () use ($periodYear, $openMonth, $openStartsAt, $openEndsAt, $isOpen, $session, $request): FormularyPeriod {
            $updatedPeriod = FormularyPeriod::query()->updateOrCreate(
                ['period_year' => $periodYear],
                [
                    'open_month' => $openMonth,
                    'open_starts_at' => $openStartsAt,
                    'open_ends_at' => $openEndsAt,
                    'is_open' => $isOpen,
                    'updated_by' => $session->reviewerName($request),
                ]
            );

            DoctorPasscode::query()
                ->where('period_year', $periodYear)
                ->update(['open_month' => $openMonth]);

            return $updatedPeriod;
        });

        $dateRange = $period->formatDateRange(shortMonth: true);
        $stateText = $isOpen ? 'Dibuka' : 'Ditutup';
        $message = "Jadwal pembukaan Formularium {$periodYear} ({$dateRange} — {$stateText}) berhasil disimpan.";

        if ($request->expectsJson()) {
            return response()->json([
                'message' => $message,
                'period' => [
                    'period_year' => (int) $period->period_year,
                    'open_month' => (int) $period->open_month,
                    'open_starts_at' => $period->effectiveStartDate()->toDateString(),
                    'open_ends_at' => $period->effectiveEndDate()->toDateString(),
                    'is_open' => (bool) $period->is_open,
                    'updated_by' => $period->updated_by ?? '-',
                ],
                'live_status' => $this->resolveLiveStatus($period, Carbon::now('Asia/Jakarta')),
            ]);
        }

        return redirect()
            ->route('management.index', ['year' => $periodYear])
            ->with('status', $message);
    }

    public function generateAllPasscodes(Request $request, PasscodeService $passcodeService): RedirectResponse
    {
        $validated = $request->validate([
            'period_year' => ['required', 'integer', 'min:2024', 'max:2100'],
        ]);

        $periodYear = (int) $validated['period_year'];
        $now = Carbon::now('Asia/Jakarta');
        $defaults = FormularyPeriod::defaultDatesForYear($periodYear, $now);

        $period = FormularyPeriod::query()->firstOrCreate(
            ['period_year' => $periodYear],
            [
                'open_month' => $defaults['open_month'],
                'open_starts_at' => $defaults['open_starts_at'],
                'open_ends_at' => $defaults['open_ends_at'],
                'is_open' => false,
                'updated_by' => 'Sistem',
            ]
        );

        $result = $passcodeService->generateForAllActiveDoctors($periodYear, (int) $period->open_month);

        return redirect()
            ->route('management.index', ['year' => $periodYear])
            ->with('status', "Berhasil membuat {$result['created']} passcode baru ({$result['skipped']} dokter sudah memiliki passcode).");
    }

    public function regeneratePasscode(
        Request $request,
        Doctor $doctor,
        PasscodeService $passcodeService
    ): RedirectResponse {
        $validated = $request->validate([
            'period_year' => ['required', 'integer', 'min:2024', 'max:2100'],
        ]);

        $periodYear = (int) $validated['period_year'];
        $now = Carbon::now('Asia/Jakarta');
        $defaults = FormularyPeriod::defaultDatesForYear($periodYear, $now);

        $period = FormularyPeriod::query()->firstOrCreate(
            ['period_year' => $periodYear],
            [
                'open_month' => $defaults['open_month'],
                'open_starts_at' => $defaults['open_starts_at'],
                'open_ends_at' => $defaults['open_ends_at'],
                'is_open' => false,
                'updated_by' => 'Sistem',
            ]
        );

        $passcodeService->regenerateForDoctor($doctor, $periodYear, (int) $period->open_month);

        return redirect()
            ->route('management.index', ['year' => $periodYear])
            ->with('status', "Passcode baru untuk {$doctor->name} berhasil dibuat.");
    }

    public function updateWaStatus(
        Request $request,
        Doctor $doctor,
        PasscodeService $passcodeService
    ): JsonResponse {
        $validated = $request->validate([
            'period_year' => ['required', 'integer', 'min:2024', 'max:2100'],
            'action' => ['required', Rule::in(['mark', 'reset'])],
            'method' => ['nullable', 'required_if:action,mark', Rule::in(DoctorPasscode::WA_METHODS)],
        ]);

        $periodYear = (int) $validated['period_year'];
        $passcode = DoctorPasscode::query()
            ->where('doctor_id', $doctor->id)
            ->where('period_year', $periodYear)
            ->first();

        if ($passcode === null) {
            return response()->json([
                'message' => 'Passcode dokter untuk periode ini belum dibuat.',
            ], 404);
        }

        if ($validated['action'] === 'mark') {
            $passcode = $passcodeService->markWaSent($passcode, (string) $validated['method']);
            $message = 'Status undangan WA ditandai sudah dikirim.';
        } else {
            $passcode = $passcodeService->resetWaSent($passcode);
            $message = 'Status undangan WA direset menjadi belum dikirim.';
        }

        return response()->json([
            'message' => $message,
            'wa_status' => $passcodeService->formatWaStatus(
                $passcode,
                route('management.passcodes.wa-status', $doctor)
            ),
            'wa_summary' => $passcodeService->summarizeWaDelivery($periodYear),
        ]);
    }

    public function syncSik2(Request $request, Sik2SyncService $syncService): RedirectResponse
    {
        $yearParam = $request->input('period_year');
        $redirectParams = is_numeric($yearParam) ? ['year' => (int) $yearParam] : [];

        try {
            $result = $syncService->syncAll();

            return redirect()
                ->route('management.index', $redirectParams)
                ->with('status', sprintf(
                    'Sinkronisasi SIMRS berhasil: %d dokter, %d principle, dan %d obat aktif.',
                    $result['doctors'],
                    $result['principals'],
                    $result['medicines']
                ));
        } catch (Throwable $e) {
            return redirect()
                ->route('management.index', $redirectParams)
                ->with('error', "Sinkronisasi SIMRS gagal: {$e->getMessage()}");
        }
    }

    /**
     * @return array{type: string, label: string}
     */
    private function resolveLiveStatus(FormularyPeriod $period, Carbon $now): array
    {
        $today = $now->copy()->timezone('Asia/Jakarta');
        $dateRange = $period->formatDateRange(shortMonth: true);

        if ($today->year > (int) $period->period_year) {
            return [
                'type' => 'ended',
                'label' => "Formularium {$period->period_year} telah berakhir (Passcode tidak lagi berlaku)",
            ];
        }

        if ($period->isWithinOpenWindow($today) && $period->is_open) {
            return [
                'type' => 'active',
                'label' => "AKTIF — Dokter dapat mengisi formulir ({$dateRange})",
            ];
        }

        if ($period->isBeforeOpenWindow($today)) {
            return [
                'type' => 'scheduled',
                'label' => "Terjadwal {$dateRange} — Saat ini belum dibuka bagi dokter",
            ];
        }

        if ($period->isWithinOpenWindow($today) && ! $period->is_open) {
            return [
                'type' => 'closed',
                'label' => "Ditutup Manual — Jadwal {$dateRange} sedang tidak dibuka",
            ];
        }

        return [
            'type' => 'ended',
            'label' => "Jadwal pengisian {$dateRange} telah berakhir (Dokter pengusul hanya mode baca)",
        ];
    }

    private function resolveLastSyncedAt(): ?Carbon
    {
        $timestamps = array_filter([
            Doctor::query()->max('synced_at'),
            Medicine::query()->max('synced_at'),
            Principal::query()->max('synced_at'),
        ]);

        if ($timestamps === []) {
            return null;
        }

        rsort($timestamps);

        return Carbon::parse((string) $timestamps[0])->timezone('Asia/Jakarta');
    }
}
