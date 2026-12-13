<?php

declare(strict_types=1);

namespace App\Queries;

use App\Models\ProposalItem;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class ProposalConsensusQuery
{
    /**
     * Membangun query agregasi konsensus dan menghidrasi rincian baris untuk halaman aktif.
     *
     * @param  array<string, mixed>  $filters
     */
    public static function paginate(array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        // Tahap 1: Agregasi Tingkat Obat
        $query = ProposalItem::query()
            ->join('proposals', 'proposals.id', '=', 'proposal_items.proposal_id')
            ->select([
                DB::raw('MIN(proposal_items.medicine_name) as medicine_name'),
                DB::raw('LOWER(TRIM(proposal_items.medicine_name)) as medicine_key'),
                DB::raw('MAX(proposal_items.active_ingredient) as active_ingredient'),
                DB::raw('MAX(CASE WHEN proposal_items.sik2_medicine_code IS NOT NULL THEN 1 ELSE 0 END) as in_simrs'),
                DB::raw('AVG(proposal_items.base_price) as base_price'),
                DB::raw('AVG(proposal_items.purchase_price) as purchase_price'),
                DB::raw('AVG(proposal_items.apol_price) as apol_price'),
                DB::raw('AVG(proposal_items.principle_offer_price) as principle_offer_price'),
                DB::raw('COUNT(DISTINCT proposals.doctor_name) as distinct_doctors_count'),
                DB::raw('COUNT(proposal_items.id) as total_proposals_count'),
            ])
            ->groupBy(DB::raw('LOWER(TRIM(proposal_items.medicine_name))'));

        if (! empty($filters['period_year'])) {
            $query->where('proposals.period_year', (int) $filters['period_year']);
        }

        if (! empty($filters['search'])) {
            $term = addcslashes(trim((string) $filters['search']), '%_');
            $query->where(function (Builder $q) use ($term): void {
                $q->where('proposal_items.medicine_name', 'like', "%{$term}%")
                    ->orWhere('proposal_items.active_ingredient', 'like', "%{$term}%");
            });
        }

        if (! empty($filters['min_doctors']) && (int) $filters['min_doctors'] > 1) {
            $query->having('distinct_doctors_count', '>=', (int) $filters['min_doctors']);
        }

        /** @var \Illuminate\Pagination\LengthAwarePaginator $paginator */
        $paginator = $query
            ->orderByDesc('distinct_doctors_count')
            ->orderByDesc('total_proposals_count')
            ->orderBy('proposal_items.medicine_name')
            ->paginate($perPage)
            ->withQueryString();

        // Tahap 2: Hydrate Rincian Dokter untuk Obat pada Halaman Aktif
        $activeKeys = $paginator->getCollection()
            ->pluck('medicine_key')
            ->map(fn ($key): string => (string) $key)
            ->all();

        if (! empty($activeKeys)) {
            $placeholders = implode(', ', array_fill(0, count($activeKeys), '?'));

            $details = ProposalItem::query()
                ->join('proposals', 'proposals.id', '=', 'proposal_items.proposal_id')
                ->whereRaw("LOWER(TRIM(proposal_items.medicine_name)) IN ({$placeholders})", $activeKeys)
                ->when(! empty($filters['period_year']), function (Builder $q) use ($filters): void {
                    $q->where('proposals.period_year', (int) $filters['period_year']);
                })
                ->select([
                    'proposal_items.id',
                    'proposal_items.medicine_name',
                    'proposal_items.active_ingredient',
                    'proposal_items.principal_name',
                    'proposal_items.clinical_justification',
                    'proposal_items.review_status',
                    'proposal_items.review_notes',
                    'proposal_items.base_price',
                    'proposal_items.purchase_price',
                    'proposal_items.apol_price',
                    'proposal_items.principle_offer_price',
                    'proposals.doctor_name',
                    'proposals.proposal_date',
                    'proposals.period_year',
                    'proposals.notes',
                ])
                ->orderByDesc('proposals.proposal_date')
                ->get()
                ->groupBy(fn ($row): string => mb_strtolower(trim((string) $row->medicine_name)));

            $paginator->getCollection()->transform(function ($item) use ($details) {
                $medicineDetails = $details->get((string) $item->medicine_key, collect());

                $item->proposals = $medicineDetails;
                $item->principals = $medicineDetails->pluck('principal_name')
                    ->filter(fn ($val) => $val !== null && trim((string) $val) !== '')
                    ->unique()
                    ->values()
                    ->all();

                return $item;
            });
        }

        return $paginator;
    }

    /**
     * Menghitung metrik ringkasan konsensus untuk periode tertentu.
     *
     * @return array{total_medicines: int, consensus_medicines: int, top_supported_count: int}
     */
    public static function summaryMetrics(?int $periodYear = null): array
    {
        $query = ProposalItem::query()
            ->join('proposals', 'proposals.id', '=', 'proposal_items.proposal_id')
            ->select([
                DB::raw('LOWER(TRIM(proposal_items.medicine_name)) as medicine_key'),
                DB::raw('COUNT(DISTINCT proposals.doctor_name) as distinct_doctors_count'),
            ])
            ->groupBy(DB::raw('LOWER(TRIM(proposal_items.medicine_name))'));

        if ($periodYear !== null) {
            $query->where('proposals.period_year', $periodYear);
        }

        $results = $query->get();

        $totalMedicines = $results->count();
        $consensusMedicines = $results->where('distinct_doctors_count', '>=', 2)->count();
        $topSupportedCount = (int) ($results->max('distinct_doctors_count') ?? 0);

        return [
            'total_medicines' => $totalMedicines,
            'consensus_medicines' => $consensusMedicines,
            'top_supported_count' => $topSupportedCount,
        ];
    }
}
