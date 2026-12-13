<?php

declare(strict_types=1);

use App\Models\Doctor;
use App\Models\Proposal;
use App\Models\ProposalItem;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('denies unauthenticated or doctor review update requests with 403', function (): void {
    $proposal = Proposal::create([
        'doctor_name' => 'dr. Budi',
        'proposal_date' => '2026-11-17',
        'period_year' => 2026,
    ]);
    $item = $proposal->items()->create([
        'medicine_name' => 'Paracetamol 500mg',
    ]);

    // Unauthenticated
    $this->patchJson(route('proposals.items.review', $item), [
        'review_status' => ProposalItem::STATUS_DISETUJUI,
    ])->assertUnauthorized();

    // Doctor session
    $doctor = Doctor::factory()->create();
    $this->actingAsDoctor($doctor)->patchJson(route('proposals.items.review', $item), [
        'review_status' => ProposalItem::STATUS_DISETUJUI,
    ])->assertForbidden();
});

it('updates review status (4 v2.0.0 statuses), review_notes, vendor_notes, apol_price, and principle_offer_price when authenticated as admin', function (): void {
    $proposal = Proposal::create([
        'doctor_name' => 'dr. Budi',
        'proposal_date' => '2026-11-17',
        'period_year' => 2026,
    ]);
    $item = $proposal->items()->create([
        'medicine_name' => 'Paracetamol 500mg',
    ]);

    foreach (ProposalItem::STATUSES as $status) {
        $response = $this->actingAsAdmin('apt. Siti Rahma')->patchJson(route('proposals.items.review', $item), [
            'review_status' => $status,
            'review_notes' => "Status diubah menjadi {$status}",
            'vendor_notes' => 'Mohon penawaran harga terbaik',
            'apol_price' => 12500.5,
            'principle_offer_price' => 11200,
        ]);

        $response->assertOk()
            ->assertJson([
                'success' => true,
                'item' => [
                    'id' => $item->id,
                    'review_status' => $status,
                    'review_notes' => "Status diubah menjadi {$status}",
                    'vendor_notes' => 'Mohon penawaran harga terbaik',
                    'reviewer_name' => 'apt. Siti Rahma',
                ],
            ]);

        $fresh = $item->fresh();
        expect($fresh->review_status)->toBe($status)
            ->and((float) $fresh->apol_price)->toBe(12500.50)
            ->and((float) $fresh->principle_offer_price)->toBe(11200.00)
            ->and($fresh->reviewed_at)->not->toBeNull()
            ->and($fresh->reviewer_name)->toBe('apt. Siti Rahma');
    }
});

it('propagates apol_price to same active_ingredient and principle_offer_price/vendor_notes to same medicine and principal in the same period_year', function (): void {
    $p2026a = Proposal::create(['doctor_name' => 'dr. A', 'proposal_date' => '2026-05-01', 'period_year' => 2026]);
    $itemTarget = $p2026a->items()->create([
        'medicine_name' => 'Cefixime 100 Mg',
        'active_ingredient' => 'Cefixime Trihydrate',
        'principal_name' => 'Dexa',
    ]);
    $itemSameIngredientDiffMed = $p2026a->items()->create([
        'medicine_name' => 'Cefspan 100 Mg',
        'active_ingredient' => 'cefixime trihydrate',
        'principal_name' => 'Kalbe',
    ]);

    $p2026b = Proposal::create(['doctor_name' => 'dr. B', 'proposal_date' => '2026-05-02', 'period_year' => 2026]);
    $itemSameMedAndPrincipal = $p2026b->items()->create([
        'medicine_name' => 'cefixime 100 mg',
        'active_ingredient' => 'Cefixime Trihydrate',
        'principal_name' => 'dexa',
    ]);
    $itemSameMedDiffPrincipal = $p2026b->items()->create([
        'medicine_name' => 'Cefixime 100 Mg',
        'active_ingredient' => 'Cefixime Trihydrate',
        'principal_name' => 'Sanbe',
    ]);

    $p2025 = Proposal::create(['doctor_name' => 'dr. C', 'proposal_date' => '2025-05-01', 'period_year' => 2025]);
    $itemPrevYear = $p2025->items()->create([
        'medicine_name' => 'Cefixime 100 Mg',
        'active_ingredient' => 'Cefixime Trihydrate',
        'principal_name' => 'Dexa',
    ]);

    $response = $this->actingAsAdmin()->patchJson(route('proposals.items.review', $itemTarget), [
        'review_status' => ProposalItem::STATUS_DIPERTIMBANGKAN,
        'apol_price' => 15000,
        'principle_offer_price' => 13500,
        'vendor_notes' => 'Diskon 10% untuk pengadaan RS',
        'apply_apol_to_same_ingredient' => true,
        'apply_price_to_same_medicine' => true,
    ]);

    $response->assertOk()
        ->assertJson([
            'success' => true,
            'propagated_apol_count' => 3,
            'propagated_medicine_count' => 1,
        ]);

    // Same active_ingredient in 2026 gets apol_price
    expect((float) $itemSameIngredientDiffMed->fresh()->apol_price)->toBe(15000.0)
        ->and($itemSameIngredientDiffMed->fresh()->principle_offer_price)->toBeNull()
        ->and((float) $itemSameMedAndPrincipal->fresh()->apol_price)->toBe(15000.0)
        ->and((float) $itemSameMedAndPrincipal->fresh()->principle_offer_price)->toBe(13500.0)
        ->and($itemSameMedAndPrincipal->fresh()->vendor_notes)->toBe('Diskon 10% untuk pengadaan RS')
        ->and((float) $itemSameMedDiffPrincipal->fresh()->apol_price)->toBe(15000.0)
        ->and($itemSameMedDiffPrincipal->fresh()->principle_offer_price)->toBeNull()
        // Previous year must NOT be touched
        ->and($itemPrevYear->fresh()->apol_price)->toBeNull()
        ->and($itemPrevYear->fresh()->principle_offer_price)->toBeNull();
});

it('validates review_status values, numeric prices, and max 2000 chars on review_notes', function (): void {
    $proposal = Proposal::create([
        'doctor_name' => 'dr. Budi',
        'proposal_date' => '2026-11-17',
        'period_year' => 2026,
    ]);
    $item = $proposal->items()->create([
        'medicine_name' => 'Paracetamol 500mg',
    ]);

    $this->actingAsAdmin()->patchJson(route('proposals.items.review', $item), [
        'review_status' => 'approved', // legacy status rejected in v2.0.0
    ])->assertStatus(422)->assertJsonValidationErrors(['review_status']);

    $this->actingAsAdmin()->patchJson(route('proposals.items.review', $item), [
        'review_status' => ProposalItem::STATUS_DISETUJUI,
        'apol_price' => -100,
        'review_notes' => str_repeat('A', 2001),
    ])->assertStatus(422)->assertJsonValidationErrors(['apol_price', 'review_notes']);
});
