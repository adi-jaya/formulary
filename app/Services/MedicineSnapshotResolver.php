<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Medicine;
use App\Support\TextNormalizer;

class MedicineSnapshotResolver
{
    private const int LOOKUP_CHUNK_SIZE = 500;

    /**
     * Resolve SIMRS medicine code, base price, purchase price, and default active ingredient.
     *
     * @return array{
     *     sik2_medicine_code: ?string,
     *     base_price: ?float,
     *     purchase_price: ?float,
     *     default_active_ingredient: ?string
     * }
     */
    public function resolve(?string $sik2Code, string $medicineName): array
    {
        $medicine = null;
        $trimmedCode = $sik2Code !== null ? trim($sik2Code) : '';
        $normalizedName = mb_strtolower(TextNormalizer::collapseWhitespace($medicineName));

        if ($trimmedCode !== '') {
            $candidate = Medicine::query()
                ->where('sik2_code', $trimmedCode)
                ->first();

            if (
                $candidate !== null
                && mb_strtolower(TextNormalizer::collapseWhitespace($candidate->name)) === $normalizedName
            ) {
                $medicine = $candidate;
            }
        }

        if ($medicine === null && $normalizedName !== '') {
            $medicine = Medicine::query()
                ->whereRaw('LOWER(name) = ?', [$normalizedName])
                ->orderByDesc('is_active')
                ->first();
        }

        return $this->formatSnapshot($medicine);
    }

    /**
     * Resolve SIMRS snapshots for many items in batched queries (max 2 queries per 500 items).
     *
     * @param  list<array{sik2_medicine_code?: ?string, medicine_name: string}>  $items
     * @return list<array{
     *     sik2_medicine_code: ?string,
     *     base_price: ?float,
     *     purchase_price: ?float,
     *     default_active_ingredient: ?string
     * }>
     */
    public function resolveMany(array $items): array
    {
        if ($items === []) {
            return [];
        }

        $columns = ['id', 'sik2_code', 'name', 'active_ingredient', 'base_price', 'purchase_price', 'is_active'];

        $parsed = [];
        $uniqueCodes = [];
        foreach ($items as $index => $item) {
            $rawCode = $item['sik2_medicine_code'] ?? null;
            $trimmedCode = is_string($rawCode) ? trim($rawCode) : '';
            $normalizedName = mb_strtolower(TextNormalizer::collapseWhitespace((string) $item['medicine_name']));

            $parsed[$index] = [
                'code' => $trimmedCode,
                'name' => $normalizedName,
            ];

            if ($trimmedCode !== '') {
                $uniqueCodes[$trimmedCode] = true;
            }
        }

        /** @var array<string, Medicine> $byCode */
        $byCode = [];
        foreach (array_chunk(array_keys($uniqueCodes), self::LOOKUP_CHUNK_SIZE) as $codeChunk) {
            $found = Medicine::query()
                ->select($columns)
                ->whereIn('sik2_code', $codeChunk)
                ->get();

            foreach ($found as $med) {
                $byCode[$med->sik2_code] = $med;
            }
        }

        /** @var array<int, ?Medicine> $resolvedModels */
        $resolvedModels = [];
        $fallbackNames = [];
        foreach ($parsed as $index => $entry) {
            $matched = null;
            if ($entry['code'] !== '' && isset($byCode[$entry['code']])) {
                $candidate = $byCode[$entry['code']];
                if (mb_strtolower(TextNormalizer::collapseWhitespace($candidate->name)) === $entry['name']) {
                    $matched = $candidate;
                }
            }

            $resolvedModels[$index] = $matched;
            if ($matched === null && $entry['name'] !== '') {
                $fallbackNames[$entry['name']] = true;
            }
        }

        /** @var array<string, Medicine> $byLowerName */
        $byLowerName = [];
        foreach (array_chunk(array_keys($fallbackNames), self::LOOKUP_CHUNK_SIZE) as $nameChunk) {
            $placeholders = implode(', ', array_fill(0, count($nameChunk), '?'));
            $found = Medicine::query()
                ->select($columns)
                ->whereRaw("LOWER(name) IN ({$placeholders})", $nameChunk)
                ->orderByDesc('is_active')
                ->orderBy('id')
                ->get();

            foreach ($found as $med) {
                $key = mb_strtolower($med->name);
                if (! isset($byLowerName[$key])) {
                    $byLowerName[$key] = $med;
                }
            }
        }

        $results = [];
        foreach ($parsed as $index => $entry) {
            $medicine = $resolvedModels[$index] ?? ($entry['name'] !== '' ? ($byLowerName[$entry['name']] ?? null) : null);
            $results[$index] = $this->formatSnapshot($medicine);
        }

        return $results;
    }

    /**
     * @return array{
     *     sik2_medicine_code: ?string,
     *     base_price: ?float,
     *     purchase_price: ?float,
     *     default_active_ingredient: ?string
     * }
     */
    private function formatSnapshot(?Medicine $medicine): array
    {
        if ($medicine === null) {
            return [
                'sik2_medicine_code' => null,
                'base_price' => null,
                'purchase_price' => null,
                'default_active_ingredient' => null,
            ];
        }

        return [
            'sik2_medicine_code' => $medicine->sik2_code,
            'base_price' => $medicine->base_price !== null ? (float) $medicine->base_price : null,
            'purchase_price' => $medicine->purchase_price !== null ? (float) $medicine->purchase_price : null,
            'default_active_ingredient' => TextNormalizer::normalizeActiveIngredient($medicine->active_ingredient),
        ];
    }
}
