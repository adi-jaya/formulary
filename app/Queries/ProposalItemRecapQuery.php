<?php

declare(strict_types=1);

namespace App\Queries;

use App\Models\ProposalItem;
use App\Support\TextNormalizer;
use Illuminate\Database\Eloquent\Builder;

class ProposalItemRecapQuery
{
    /**
     * Whitelist mapping for user-driven sort columns.
     *
     * @var array<string, string>
     */
    private const SORT_MAP = [
        'date' => 'proposals.proposal_date',
        'period' => 'proposals.period_year',
        'doctor' => 'proposals.doctor_name',
        'medicine' => 'proposal_items.medicine_name',
        'active_ingredient' => 'proposal_items.active_ingredient',
        'principal' => 'proposal_items.principal_name',
        'base_price' => 'proposal_items.base_price',
        'purchase_price' => 'proposal_items.purchase_price',
        'apol_price' => 'proposal_items.apol_price',
        'principle_offer_price' => 'proposal_items.principle_offer_price',
        'status' => 'proposal_items.review_status',
        'created_at' => 'proposal_items.created_at',
    ];

    /**
     * Builds standard recap query joining proposal_items and proposals.
     * Compatible with both SQLite and MariaDB.
     *
     * @param  array<string, mixed>  $filters
     * @return Builder<ProposalItem>
     */
    public static function build(array $filters = []): Builder
    {
        $query = ProposalItem::query()
            ->join('proposals', 'proposals.id', '=', 'proposal_items.proposal_id')
            ->select([
                'proposal_items.id',
                'proposal_items.proposal_id',
                'proposal_items.sik2_medicine_code',
                'proposal_items.medicine_name',
                'proposal_items.active_ingredient',
                'proposal_items.principal_name',
                'proposal_items.base_price',
                'proposal_items.purchase_price',
                'proposal_items.apol_price',
                'proposal_items.principle_offer_price',
                'proposal_items.clinical_justification',
                'proposal_items.review_status',
                'proposal_items.review_notes',
                'proposal_items.vendor_notes',
                'proposal_items.reviewed_at',
                'proposal_items.reviewer_name',
                'proposal_items.created_at',
                'proposals.doctor_id',
                'proposals.doctor_name',
                'proposals.proposal_date',
                'proposals.period_year',
                'proposals.period_month',
                'proposals.notes',
            ]);

        if (! empty($filters['doctor_id'])) {
            $query->where('proposals.doctor_id', (int) $filters['doctor_id']);
        }

        if (! empty($filters['period_year'])) {
            $query->where('proposals.period_year', (int) $filters['period_year']);
        }

        if (! empty($filters['doctor'])) {
            $query->where('proposals.doctor_name', (string) $filters['doctor']);
        }

        if (! empty($filters['principal'])) {
            $query->where('proposal_items.principal_name', (string) $filters['principal']);
        }

        if (! empty($filters['review_status'])) {
            $query->where('proposal_items.review_status', (string) $filters['review_status']);
        }

        if (! empty($filters['availability'])) {
            if ($filters['availability'] === 'available') {
                $query->whereNotNull('proposal_items.sik2_medicine_code');
            } elseif ($filters['availability'] === 'unavailable') {
                $query->whereNull('proposal_items.sik2_medicine_code');
            }
        }

        if (! empty($filters['date_from'])) {
            $query->whereDate('proposals.proposal_date', '>=', (string) $filters['date_from']);
        }

        if (! empty($filters['date_to'])) {
            $query->whereDate('proposals.proposal_date', '<=', (string) $filters['date_to']);
        }

        if (! empty($filters['search'])) {
            $term = addcslashes(trim((string) $filters['search']), '%_');
            $query->where(function (Builder $q) use ($term): void {
                $q->where('proposal_items.medicine_name', 'like', "%{$term}%")
                    ->orWhere('proposal_items.active_ingredient', 'like', "%{$term}%")
                    ->orWhere('proposals.doctor_name', 'like', "%{$term}%")
                    ->orWhere('proposal_items.principal_name', 'like', "%{$term}%");
            });
        }

        $sortBy = $filters['sort_by'] ?? null;
        $sortDir = strtolower((string) ($filters['sort_dir'] ?? '')) === 'asc' ? 'asc' : 'desc';

        if (is_string($sortBy) && isset(self::SORT_MAP[$sortBy])) {
            $query->orderBy(self::SORT_MAP[$sortBy], $sortDir);

            if ($sortBy === 'date') {
                $query->orderBy('proposals.id', $sortDir);
            }

            return $query->orderBy('proposal_items.id');
        }

        return $query
            ->orderByDesc('proposals.proposal_date')
            ->orderByDesc('proposals.id')
            ->orderBy('proposal_items.id');
    }

    /**
     * Count distinct proposing doctors per normalized medicine name (case-insensitive)
     * for the active period (or across all periods if null).
     *
     * @return array<string, int>
     */
    public static function duplicateDoctorCounts(?int $periodYear = null): array
    {
        $query = ProposalItem::query()
            ->join('proposals', 'proposals.id', '=', 'proposal_items.proposal_id')
            ->select([
                'proposal_items.medicine_name',
                'proposals.doctor_id',
                'proposals.doctor_name',
            ]);

        if ($periodYear !== null) {
            $query->where('proposals.period_year', $periodYear);
        }

        /** @var array<string, array<string, true>> $grouped */
        $grouped = [];
        foreach ($query->get() as $row) {
            $medKey = mb_strtolower(TextNormalizer::collapseWhitespace((string) $row->medicine_name));
            if ($medKey === '') {
                continue;
            }

            $doctorKey = $row->doctor_id !== null
                ? 'id:'.$row->doctor_id
                : 'name:'.mb_strtolower(TextNormalizer::collapseWhitespace((string) $row->doctor_name));

            $grouped[$medKey][$doctorKey] = true;
        }

        $counts = [];
        foreach ($grouped as $medKey => $doctors) {
            $counts[$medKey] = count($doctors);
        }

        return $counts;
    }
}
