<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\ProposalItem;
use App\Services\FormularySessionService;
use App\Support\TextNormalizer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ProposalReviewController extends Controller
{
    /**
     * Update review status, notes, APOL price, principle offer price, and optional bulk propagation.
     */
    public function update(Request $request, ProposalItem $item, FormularySessionService $session): JsonResponse
    {
        $validated = $request->validate([
            'review_status' => ['required', 'string', Rule::in(ProposalItem::STATUSES)],
            'review_notes' => ['nullable', 'string', 'max:2000'],
            'vendor_notes' => ['nullable', 'string', 'max:2000'],
            'apol_price' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'principle_offer_price' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'apply_price_to_same_medicine' => ['nullable', 'boolean'],
            'apply_apol_to_same_ingredient' => ['nullable', 'boolean'],
        ]);

        $collapsedReviewNotes = TextNormalizer::collapseWhitespace($validated['review_notes'] ?? null);
        $reviewNotes = $collapsedReviewNotes !== '' ? $collapsedReviewNotes : null;

        $collapsedVendorNotes = TextNormalizer::collapseWhitespace($validated['vendor_notes'] ?? null);
        $vendorNotes = $collapsedVendorNotes !== '' ? $collapsedVendorNotes : null;

        $apolPrice = array_key_exists('apol_price', $validated) && $validated['apol_price'] !== null && $validated['apol_price'] !== ''
            ? round((float) $validated['apol_price'], 2)
            : null;

        $principleOfferPrice = array_key_exists('principle_offer_price', $validated) && $validated['principle_offer_price'] !== null && $validated['principle_offer_price'] !== ''
            ? round((float) $validated['principle_offer_price'], 2)
            : null;

        $applyPriceToSameMedicine = (bool) ($validated['apply_price_to_same_medicine'] ?? false);
        $applyApolToSameIngredient = (bool) ($validated['apply_apol_to_same_ingredient'] ?? false);

        $reviewerName = $session->reviewerName($request);
        $item->loadMissing('proposal');
        $periodYear = $item->proposal?->period_year;

        $propagatedApolCount = 0;
        $propagatedMedicineCount = 0;

        DB::transaction(function () use (
            $item,
            $validated,
            $reviewNotes,
            $vendorNotes,
            $apolPrice,
            $principleOfferPrice,
            $applyPriceToSameMedicine,
            $applyApolToSameIngredient,
            $reviewerName,
            $periodYear,
            &$propagatedApolCount,
            &$propagatedMedicineCount
        ): void {
            $item->update([
                'review_status' => $validated['review_status'],
                'review_notes' => $reviewNotes,
                'vendor_notes' => $vendorNotes,
                'apol_price' => $apolPrice,
                'principle_offer_price' => $principleOfferPrice,
                'reviewed_at' => now(),
                'reviewer_name' => $reviewerName,
            ]);

            if ($periodYear === null) {
                return;
            }

            if ($applyApolToSameIngredient && $apolPrice !== null) {
                $ingredient = TextNormalizer::collapseWhitespace($item->active_ingredient);
                $apolQuery = ProposalItem::query()
                    ->where('proposal_items.id', '!=', $item->id)
                    ->whereHas('proposal', fn ($q) => $q->where('period_year', $periodYear));

                if ($ingredient !== '') {
                    $apolQuery->whereRaw('LOWER(TRIM(active_ingredient)) = ?', [mb_strtolower($ingredient)]);
                } else {
                    $medName = mb_strtolower(TextNormalizer::collapseWhitespace($item->medicine_name));
                    $apolQuery->whereRaw('LOWER(TRIM(medicine_name)) = ?', [$medName]);
                }

                $propagatedApolCount = $apolQuery->update(['apol_price' => $apolPrice]);
            }

            if ($applyPriceToSameMedicine && ($principleOfferPrice !== null || $vendorNotes !== null)) {
                $medName = mb_strtolower(TextNormalizer::collapseWhitespace($item->medicine_name));
                $principalKey = mb_strtolower(TextNormalizer::collapseWhitespace($item->principal_name ?? ''));

                $medicineUpdates = [];
                if ($principleOfferPrice !== null) {
                    $medicineUpdates['principle_offer_price'] = $principleOfferPrice;
                }
                if ($vendorNotes !== null) {
                    $medicineUpdates['vendor_notes'] = $vendorNotes;
                }

                if ($medicineUpdates !== []) {
                    $propagatedMedicineCount = ProposalItem::query()
                        ->where('proposal_items.id', '!=', $item->id)
                        ->whereHas('proposal', fn ($q) => $q->where('period_year', $periodYear))
                        ->whereRaw('LOWER(TRIM(medicine_name)) = ?', [$medName])
                        ->whereRaw("LOWER(COALESCE(TRIM(principal_name), '')) = ?", [$principalKey])
                        ->update($medicineUpdates);
                }
            }
        });

        return response()->json([
            'success' => true,
            'item' => $item->fresh(),
            'propagated_apol_count' => $propagatedApolCount,
            'propagated_medicine_count' => $propagatedMedicineCount,
        ]);
    }
}
