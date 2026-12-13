<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Doctor;
use App\Models\Medicine;
use App\Models\Principal;
use App\Models\ProposalItem;
use App\Support\TextNormalizer;

class AutocompleteService
{
    /**
     * Suggest medicines merging synced SIMRS catalog and historical proposal items.
     *
     * @return list<array{
     *     medicine_name: string,
     *     active_ingredient: ?string,
     *     principal_name: ?string,
     *     sik2_medicine_code: ?string,
     *     in_simrs: bool,
     *     already_proposed: bool
     * }>
     */
    public function suggestMedicines(
        string $query = '',
        int $limit = 15,
        ?int $periodYear = null,
        ?int $excludeDoctorId = null
    ): array {
        $cleanQuery = TextNormalizer::collapseWhitespace($query);
        $escaped = addcslashes($cleanQuery, '%_');

        $catalogQuery = Medicine::query()
            ->select(['sik2_code', 'name', 'active_ingredient', 'principal_name'])
            ->where('is_active', true);

        if ($escaped !== '') {
            $catalogQuery->where(function ($q) use ($escaped): void {
                $q->where('name', 'like', "%{$escaped}%")
                    ->orWhere('active_ingredient', 'like', "%{$escaped}%");
            });
        }
        $catalogMedicines = $catalogQuery->limit(50)->get();

        $itemQuery = ProposalItem::query()
            ->select(['medicine_name', 'active_ingredient', 'principal_name'])
            ->latest('id');

        if ($escaped !== '') {
            $itemQuery->where(function ($q) use ($escaped): void {
                $q->where('medicine_name', 'like', "%{$escaped}%")
                    ->orWhere('active_ingredient', 'like', "%{$escaped}%");
            });
        }
        $proposalItems = $itemQuery->limit(100)->get();

        /**
         * @var array<string, array{
         *     medicine_name: string,
         *     active_ingredient: ?string,
         *     principal_name: ?string,
         *     sik2_medicine_code: ?string,
         *     in_simrs: bool,
         *     already_proposed: bool
         * }> $map
         */
        $map = [];

        foreach ($catalogMedicines as $med) {
            $name = TextNormalizer::collapseWhitespace($med->name);
            if ($name === '') {
                continue;
            }
            $key = mb_strtolower($name);
            $map[$key] = [
                'medicine_name' => $name,
                'active_ingredient' => TextNormalizer::normalizeActiveIngredient($med->active_ingredient),
                'principal_name' => TextNormalizer::normalizePrincipal($med->principal_name),
                'sik2_medicine_code' => $med->sik2_code,
                'in_simrs' => true,
                'already_proposed' => false,
            ];
        }

        foreach ($proposalItems as $item) {
            $name = TextNormalizer::collapseWhitespace($item->medicine_name);
            if ($name === '') {
                continue;
            }
            $key = mb_strtolower($name);
            $itemPrincipal = TextNormalizer::normalizePrincipal($item->principal_name);
            $itemIngredient = TextNormalizer::normalizeActiveIngredient($item->active_ingredient);

            if (isset($map[$key])) {
                if ($map[$key]['principal_name'] === null && $itemPrincipal !== null) {
                    $map[$key]['principal_name'] = $itemPrincipal;
                }
                if ($map[$key]['active_ingredient'] === null && $itemIngredient !== null) {
                    $map[$key]['active_ingredient'] = $itemIngredient;
                }
            } else {
                $map[$key] = [
                    'medicine_name' => $name,
                    'active_ingredient' => $itemIngredient,
                    'principal_name' => $itemPrincipal,
                    'sik2_medicine_code' => null,
                    'in_simrs' => false,
                    'already_proposed' => false,
                ];
            }
        }

        if ($map === []) {
            return [];
        }

        $targetYear = $periodYear ?? (int) now('Asia/Jakarta')->format('Y');
        $proposedQuery = ProposalItem::query()
            ->join('proposals', 'proposals.id', '=', 'proposal_items.proposal_id')
            ->where('proposals.period_year', $targetYear);

        if ($excludeDoctorId !== null) {
            $proposedQuery->where(function ($q) use ($excludeDoctorId): void {
                $q->whereNull('proposals.doctor_id')
                    ->orWhere('proposals.doctor_id', '!=', $excludeDoctorId);
            });
        }

        $proposedNames = $proposedQuery->distinct()->pluck('proposal_items.medicine_name');
        /** @var array<string, true> $proposedMap */
        $proposedMap = [];
        foreach ($proposedNames as $proposedName) {
            $normalizedName = mb_strtolower(TextNormalizer::collapseWhitespace((string) $proposedName));
            if ($normalizedName !== '') {
                $proposedMap[$normalizedName] = true;
            }
        }

        foreach ($map as $key => &$entry) {
            $entry['already_proposed'] = isset($proposedMap[$key]);
        }
        unset($entry);

        $results = array_values($map);
        $qLower = mb_strtolower($cleanQuery);

        usort($results, function (array $a, array $b) use ($qLower): int {
            if ($qLower !== '') {
                $aPrefix = str_starts_with(mb_strtolower($a['medicine_name']), $qLower);
                $bPrefix = str_starts_with(mb_strtolower($b['medicine_name']), $qLower);

                if ($aPrefix !== $bPrefix) {
                    return $aPrefix ? -1 : 1;
                }
            }

            return strcasecmp($a['medicine_name'], $b['medicine_name']);
        });

        return array_slice($results, 0, $limit);
    }

    /**
     * Suggest distinct principals matching query from synced SIMRS principals and proposals.
     *
     * @return list<string>
     */
    public function suggestPrincipals(string $query = '', int $limit = 15): array
    {
        $cleanQuery = TextNormalizer::collapseWhitespace($query);
        $escaped = addcslashes($cleanQuery, '%_');

        $catalogQuery = Principal::query()
            ->select('name')
            ->whereNotNull('name')
            ->where('name', '!=', '');
        if ($escaped !== '') {
            $catalogQuery->where('name', 'like', "%{$escaped}%");
        }
        $catalogPrincipals = $catalogQuery->limit(50)->pluck('name')->all();

        $itemQuery = ProposalItem::query()
            ->select('principal_name')
            ->distinct()
            ->whereNotNull('principal_name')
            ->where('principal_name', '!=', '');
        if ($escaped !== '') {
            $itemQuery->where('principal_name', 'like', "%{$escaped}%");
        }
        $itemPrincipals = $itemQuery->limit(100)->pluck('principal_name')->all();

        /** @var array<string, string> $principalsMap */
        $principalsMap = [];

        foreach (array_merge($catalogPrincipals, $itemPrincipals) as $rawPrincipal) {
            $normalized = TextNormalizer::normalizePrincipal($rawPrincipal);
            if ($normalized === null || $normalized === '') {
                continue;
            }
            $key = mb_strtolower($normalized);
            if (! isset($principalsMap[$key])) {
                $principalsMap[$key] = $normalized;
            }
        }

        $results = array_values($principalsMap);
        $qLower = mb_strtolower($cleanQuery);

        usort($results, function (string $a, string $b) use ($qLower): int {
            if ($qLower !== '') {
                $aPrefix = str_starts_with(mb_strtolower($a), $qLower);
                $bPrefix = str_starts_with(mb_strtolower($b), $qLower);

                if ($aPrefix !== $bPrefix) {
                    return $aPrefix ? -1 : 1;
                }
            }

            return strcasecmp($a, $b);
        });

        return array_slice($results, 0, $limit);
    }

    /**
     * Suggest active doctors matching query by name or specialty.
     *
     * @return list<array{id: int, name: string, specialty: ?string, clinic: ?string}>
     */
    public function suggestDoctors(string $query = '', int $limit = 15): array
    {
        $cleanQuery = TextNormalizer::collapseWhitespace($query);
        $escaped = addcslashes($cleanQuery, '%_');

        $doctorQuery = Doctor::query()
            ->where('is_active', true)
            ->orderBy('name');

        if ($escaped !== '') {
            $doctorQuery->where(function ($q) use ($escaped): void {
                $q->where('name', 'like', "%{$escaped}%")
                    ->orWhere('specialty', 'like', "%{$escaped}%");
            });
        }

        return $doctorQuery->limit($limit)
            ->get(['id', 'name', 'specialty'])
            ->map(fn (Doctor $doc): array => [
                'id' => (int) $doc->id,
                'name' => $doc->name,
                'specialty' => $doc->specialty,
                'clinic' => $doc->specialty,
            ])
            ->values()
            ->all();
    }
}
