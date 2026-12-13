<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\StoreProposalRequest;
use App\Models\Proposal;
use App\Services\FormularySessionService;
use App\Services\MedicineSnapshotResolver;
use Carbon\Carbon;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class ProposalController extends Controller
{
    public function __construct(
        private readonly FormularySessionService $session,
        private readonly MedicineSnapshotResolver $snapshotResolver,
    ) {}

    /**
     * Show the formulary proposal creation form for an eligible doctor.
     */
    public function create(Request $request): View|RedirectResponse
    {
        if (! $this->session->canDoctorEdit($request)) {
            return redirect()->route('proposals.index')->with(
                'info',
                'Periode pengisian usulan sedang ditutup. Anda hanya dapat meninjau riwayat usulan.'
            );
        }

        $doctorId = $this->session->doctorId($request);
        $doctorName = $this->session->doctorName($request);
        $periodYear = $this->session->periodYear($request);

        if ($doctorId === null || $doctorName === null || $periodYear === null) {
            return redirect()->route('auth.gate');
        }

        if ($this->session->hasDoctorSubmittedInPeriod($doctorId, $periodYear)) {
            return redirect()->route('proposals.index')->with(
                'info',
                'Anda sudah mengirimkan usulan pada periode ini. Anda dapat meninjau atau mengubahnya di sini.'
            );
        }

        $now = Carbon::now('Asia/Jakarta');

        return view('proposals.create', [
            'doctorId' => $doctorId,
            'doctorName' => $doctorName,
            'periodYear' => $periodYear,
            'todayIso' => $now->toDateString(),
            'todayFormatted' => $now->translatedFormat('d F Y'),
        ]);
    }

    /**
     * Store submitted proposal and items atomically with 1x/year and idempotency protection.
     */
    public function store(StoreProposalRequest $request): RedirectResponse
    {
        if (! $this->session->canDoctorEdit($request)) {
            return redirect()->route('proposals.index')->with(
                'error',
                'Periode pengisian usulan sedang ditutup. Pengiriman tidak dapat dilakukan.'
            );
        }

        $doctorId = $this->session->doctorId($request);
        $doctorName = $this->session->doctorName($request);
        $periodYear = $this->session->periodYear($request);

        if ($doctorId === null || $doctorName === null || $periodYear === null) {
            return redirect()->route('auth.gate');
        }

        /** @var array{notes: ?string, items: list<array{medicine_name: string, sik2_medicine_code: ?string, active_ingredient: ?string, principal_name: ?string, clinical_justification: ?string}>} $validated */
        $validated = $request->validated();

        $now = Carbon::now('Asia/Jakarta');
        $proposalDate = $now->toDateString();
        $periodMonth = (int) $now->format('n');

        $resolvedItems = [];
        foreach ($validated['items'] as $item) {
            $snapshot = $this->snapshotResolver->resolve(
                $item['sik2_medicine_code'] ?? null,
                $item['medicine_name']
            );

            $activeIngredient = $item['active_ingredient'] ?? null;
            if ($activeIngredient === null || $activeIngredient === '') {
                $activeIngredient = $snapshot['default_active_ingredient'];
            }

            $resolvedItems[] = [
                'sik2_medicine_code' => $snapshot['sik2_medicine_code'],
                'medicine_name' => $item['medicine_name'],
                'active_ingredient' => $activeIngredient,
                'principal_name' => $item['principal_name'] ?? null,
                'base_price' => $snapshot['base_price'],
                'purchase_price' => $snapshot['purchase_price'],
                'clinical_justification' => $item['clinical_justification'] ?? null,
            ];
        }

        $normalizedPayload = [
            'doctor_id' => $doctorId,
            'doctor_name' => $doctorName,
            'proposal_date' => $proposalDate,
            'period_year' => $periodYear,
            'period_month' => $periodMonth,
            'notes' => $validated['notes'] ?? null,
            'items' => $resolvedItems,
        ];

        $fingerprint = hash('sha256', json_encode($normalizedPayload, JSON_THROW_ON_ERROR));
        $acquired = Cache::add("formulary:idempotency:{$fingerprint}", true, now()->addSeconds(15));

        $alreadySubmitted = false;
        if ($acquired) {
            DB::transaction(function () use ($normalizedPayload, $doctorId, $periodYear, &$alreadySubmitted): void {
                if ($this->session->hasDoctorSubmittedInPeriod($doctorId, $periodYear)) {
                    $alreadySubmitted = true;

                    return;
                }

                $proposal = Proposal::create([
                    'doctor_id' => $normalizedPayload['doctor_id'],
                    'doctor_name' => $normalizedPayload['doctor_name'],
                    'proposal_date' => $normalizedPayload['proposal_date'],
                    'period_year' => $normalizedPayload['period_year'],
                    'period_month' => $normalizedPayload['period_month'],
                    'notes' => $normalizedPayload['notes'],
                ]);

                $proposal->items()->createMany($normalizedPayload['items']);
            });
        } elseif ($this->session->hasDoctorSubmittedInPeriod($doctorId, $periodYear)) {
            // If a double-submit happened right after first submit succeeded, keep idempotent UX.
            return redirect()->route('proposals.index')->with('submitted_summary', [
                'doctor_name' => $doctorName,
                'item_count' => count($resolvedItems),
                'proposal_date' => $proposalDate,
            ]);
        }

        if ($alreadySubmitted) {
            return redirect()->route('proposals.index')->with(
                'info',
                'Anda sudah mengirimkan usulan pada periode ini. Anda dapat meninjau atau mengubahnya di sini.'
            );
        }

        return redirect()->route('proposals.index')->with('submitted_summary', [
            'doctor_name' => $doctorName,
            'item_count' => count($resolvedItems),
            'proposal_date' => $proposalDate,
        ]);
    }
}
