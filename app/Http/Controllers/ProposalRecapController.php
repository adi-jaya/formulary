<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Proposal;
use App\Models\ProposalItem;
use App\Queries\ProposalConsensusQuery;
use App\Queries\ProposalItemRecapQuery;
use App\Services\FormularySessionService;
use App\Services\PrincipalPortalService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class ProposalRecapController extends Controller
{
    public function __construct(
        private readonly FormularySessionService $session,
        private readonly PrincipalPortalService $principalPortalService
    ) {}

    /**
     * Display role-based proposal recapitulation.
     */
    public function index(Request $request): View
    {
        if ($this->session->isDoctor($request)) {
            return $this->doctorRecap($request);
        }

        return $this->adminRecap($request);
    }

    /**
     * Isolated recapitulation view for the logged-in doctor (no prices, no other doctors' data).
     */
    private function doctorRecap(Request $request): View
    {
        $doctorId = $this->session->doctorId($request);
        $doctorName = $this->session->doctorName($request) ?? 'Dokter';
        $sessionPeriodYear = $this->session->periodYear($request) ?? (int) now('Asia/Jakarta')->format('Y');
        $canEdit = $this->session->canDoctorEdit($request);

        $requestedYear = $request->query('period_year');
        $filters = [
            'doctor_id' => $doctorId,
            'period_year' => ($requestedYear !== null && $requestedYear !== '') ? $requestedYear : null,
            'sort_by' => 'date',
            'sort_dir' => 'desc',
        ];

        $query = ProposalItemRecapQuery::build($filters);
        $totalItems = (clone $query)->count();
        $items = $query->paginate(25)->withQueryString();

        $availableYears = Proposal::query()
            ->where('doctor_id', $doctorId)
            ->distinct()
            ->orderByDesc('period_year')
            ->pluck('period_year');

        if (! $availableYears->contains($sessionPeriodYear)) {
            $availableYears = $availableYears->prepend($sessionPeriodYear)->unique()->sortDesc()->values();
        }

        $currentPeriodProposal = $doctorId !== null
            ? Proposal::query()
                ->where('doctor_id', $doctorId)
                ->where('period_year', $sessionPeriodYear)
                ->first()
            : null;

        return view('proposals.doctor-recap', [
            'items' => $items,
            'filters' => $filters,
            'totalItems' => $totalItems,
            'availableYears' => $availableYears,
            'doctorName' => $doctorName,
            'canEdit' => $canEdit,
            'sessionPeriodYear' => $sessionPeriodYear,
            'currentPeriodProposal' => $currentPeriodProposal,
            'draftKey' => $doctorId !== null ? "formulary_draft_v2_{$doctorId}_{$sessionPeriodYear}" : null,
        ]);
    }

    /**
     * Full recapitulation & review workbench for Admin / Tim Farmasi.
     */
    private function adminRecap(Request $request): View
    {
        $requestedTab = (string) $request->query('tab', 'items');
        $activeTab = in_array($requestedTab, ['items', 'available', 'unavailable', 'consensus'], true)
            ? $requestedTab
            : 'items';

        $rawSortBy = $request->query('sort_by');
        $sortBy = $rawSortBy !== null && $rawSortBy !== '' ? (string) $rawSortBy : 'date';
        $sortDir = strtolower((string) $request->query('sort_dir', 'desc')) === 'asc' ? 'asc' : 'desc';

        $baseFilters = [
            'period_year' => $request->query('period_year'),
            'doctor' => $request->query('doctor'),
            'principal' => $request->query('principal'),
            'review_status' => $request->query('review_status'),
            'date_from' => $request->query('date_from'),
            'date_to' => $request->query('date_to'),
            'search' => $request->query('search'),
            'sort_by' => $sortBy,
            'sort_dir' => $sortDir,
            'min_doctors' => $request->query('min_doctors'),
        ];

        $tabFilters = $baseFilters;
        if ($activeTab === 'available') {
            $tabFilters['availability'] = 'available';
        } elseif ($activeTab === 'unavailable') {
            $tabFilters['availability'] = 'unavailable';
        }

        $allQuery = ProposalItemRecapQuery::build($baseFilters);
        $activeQuery = ProposalItemRecapQuery::build($tabFilters);

        // Summary metrics across base filters
        $totalItems = (clone $allQuery)->count();
        $totalDoctors = (clone $allQuery)->distinct('proposals.doctor_name')->count('proposals.doctor_name');
        $totalProposals = (clone $allQuery)->distinct('proposals.id')->count('proposals.id');

        // Tab badge counts
        $countAll = $totalItems;
        $countAvailable = (clone $allQuery)->whereNotNull('proposal_items.sik2_medicine_code')->count();
        $countUnavailable = (clone $allQuery)->whereNull('proposal_items.sik2_medicine_code')->count();

        $periodYear = ! empty($baseFilters['period_year']) ? (int) $baseFilters['period_year'] : null;
        $consensusMetrics = ProposalConsensusQuery::summaryMetrics($periodYear);
        $duplicateDoctorCounts = ProposalItemRecapQuery::duplicateDoctorCounts($periodYear);

        $availableYears = Proposal::query()
            ->distinct()
            ->orderByDesc('period_year')
            ->pluck('period_year');

        $availableDoctors = Proposal::query()
            ->distinct()
            ->orderBy('doctor_name')
            ->pluck('doctor_name');

        $availablePrincipals = ProposalItem::query()
            ->whereNotNull('principal_name')
            ->where('principal_name', '!=', '')
            ->distinct()
            ->orderBy('principal_name')
            ->pluck('principal_name');

        $availableReviewStatuses = collect(ProposalItem::statusLabels())
            ->map(fn (string $label, string $value): array => [
                'value' => $value,
                'label' => $label,
            ])
            ->values()
            ->all();

        $currentReviewStatus = (string) $request->query('review_status', '');

        $items = $activeTab !== 'consensus'
            ? $activeQuery->paginate(25)->withQueryString()
            : null;
        $principalOfferLookup = $items !== null
            ? $this->principalPortalService->buildRecapOfferLookup($items->getCollection())
            : ['offers' => [], 'invitations' => []];
        $consensusItems = $activeTab === 'consensus'
            ? ProposalConsensusQuery::paginate($baseFilters, 15)
            : null;

        // Principals available for Export per Principle modal (scoped to period_year if selected)
        $exportPrincipalQuery = ProposalItem::query()
            ->join('proposals', 'proposals.id', '=', 'proposal_items.proposal_id');
        if ($periodYear !== null) {
            $exportPrincipalQuery->where('proposals.period_year', $periodYear);
        }
        $exportPrincipals = (clone $exportPrincipalQuery)
            ->whereNotNull('proposal_items.principal_name')
            ->where('proposal_items.principal_name', '!=', '')
            ->distinct()
            ->orderBy('proposal_items.principal_name')
            ->pluck('proposal_items.principal_name')
            ->all();

        $hasItemsWithoutPrincipal = (clone $exportPrincipalQuery)
            ->where(function ($q): void {
                $q->whereNull('proposal_items.principal_name')
                    ->orWhere('proposal_items.principal_name', '');
            })
            ->exists();

        return view('proposals.index', [
            'items' => $items,
            'filters' => $baseFilters,
            'totalItems' => $totalItems,
            'totalDoctors' => $totalDoctors,
            'totalProposals' => $totalProposals,
            'countAll' => $countAll,
            'countAvailable' => $countAvailable,
            'countUnavailable' => $countUnavailable,
            'availableYears' => $availableYears,
            'availableDoctors' => $availableDoctors,
            'availablePrincipals' => $availablePrincipals,
            'availableReviewStatuses' => $availableReviewStatuses,
            'currentReviewStatus' => $currentReviewStatus,
            'duplicateDoctorCounts' => $duplicateDoctorCounts,
            'exportPrincipals' => $exportPrincipals,
            'hasItemsWithoutPrincipal' => $hasItemsWithoutPrincipal,
            'reviewerName' => $this->session->reviewerName($request),
            'sortBy' => $sortBy,
            'sortDir' => $sortDir,
            'activeTab' => $activeTab,
            'consensusMetrics' => $consensusMetrics,
            'consensusItems' => $consensusItems,
            'principalOfferLookup' => $principalOfferLookup,
        ]);
    }
}
