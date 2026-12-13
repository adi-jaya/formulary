<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Medicine;
use App\Support\TextNormalizer;

class MedicineSnapshotResolver
{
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
