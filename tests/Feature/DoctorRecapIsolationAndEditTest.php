<?php

declare(strict_types=1);

use App\Models\Doctor;
use App\Models\FormularyPeriod;
use App\Models\Medicine;
use App\Models\Proposal;
use App\Models\ProposalItem;
use App\Services\FormularySessionService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

afterEach(function (): void {
    Carbon::setTestNow();
});

it('isolates doctor recap strictly to own proposals, ignores doctor/tab query params, and leaks zero prices', function (): void {
    $doc1 = Doctor::factory()->create(['name' => 'dr. Pertama Sp.PD']);
    $doc2 = Doctor::factory()->create(['name' => 'dr. Kedua Sp.A']);

    $p1 = Proposal::create([
        'doctor_id' => $doc1->id,
        'doctor_name' => $doc1->name,
        'proposal_date' => '2026-11-10',
        'period_year' => 2026,
    ]);
    $p1->items()->create([
        'sik2_medicine_code' => 'OBT-1',
        'medicine_name' => 'Obat Milik Pertama',
        'active_ingredient' => 'Zat Pertama',
        'base_price' => 123456,
        'purchase_price' => 98765,
        'apol_price' => 111222,
        'principle_offer_price' => 88899,
        'vendor_notes' => 'Catatan Rahasia Vendor',
        'review_notes' => 'Catatan Farmasi Untuk Dokter',
    ]);

    $p2 = Proposal::create([
        'doctor_id' => $doc2->id,
        'doctor_name' => $doc2->name,
        'proposal_date' => '2026-11-11',
        'period_year' => 2026,
    ]);
    $p2->items()->create([
        'medicine_name' => 'Obat Milik Kedua',
        'base_price' => 555666,
    ]);

    $this->actingAsDoctor($doc1, 2026, FormularySessionService::ACCESS_FULL);

    $response = $this->get(route('proposals.index', [
        'doctor' => $doc2->name,
        'tab' => 'consensus',
    ]))->assertOk();

    $response->assertSee('Obat Milik Pertama')
        ->assertSee('Catatan Farmasi Untuk Dokter')
        ->assertDontSee('Obat Milik Kedua')
        ->assertDontSee($doc2->name)
        ->assertDontSee('123.456')
        ->assertDontSee('98.765')
        ->assertDontSee('111.222')
        ->assertDontSee('88.899')
        ->assertDontSee('Harga Dasar')
        ->assertDontSee('Harga Beli')
        ->assertDontSee('Catatan Rahasia Vendor');
});

it('allows doctor with full access to add, edit, and delete pending items without leaking prices in JSON', function (): void {
    $doc = Doctor::factory()->create(['name' => 'dr. Aktif Sp.B']);
    Medicine::factory()->create([
        'sik2_code' => 'SIM-99',
        'name' => 'Amoxicillin 500 Mg',
        'active_ingredient' => 'Amoxicillin Trihydrate',
        'base_price' => 5000,
        'purchase_price' => 3500,
        'is_active' => true,
    ]);

    $proposal = Proposal::create([
        'doctor_id' => $doc->id,
        'doctor_name' => $doc->name,
        'proposal_date' => '2026-11-10',
        'period_year' => 2026,
    ]);
    $item1 = $proposal->items()->create([
        'medicine_name' => 'Obat Awal',
        'review_status' => ProposalItem::STATUS_PENDING,
    ]);

    $this->actingAsDoctor($doc, 2026, FormularySessionService::ACCESS_FULL);

    // Cannot delete last remaining item
    $this->deleteJson(route('proposals.items.destroy', $item1))
        ->assertStatus(422);

    // Add a 2nd item -> resolves SIMRS snapshot in DB, strips prices from JSON
    $addResp = $this->postJson(route('proposals.items.store'), [
        'medicine_name' => 'Amoxicillin 500 Mg',
        'sik2_medicine_code' => 'SIM-99',
        'principal_name' => 'Sanbe',
        'clinical_justification' => 'Terapi lini pertama',
    ])->assertCreated();

    $addJson = $addResp->json();
    expect($addJson['item'])->not->toHaveKeys(['base_price', 'purchase_price', 'apol_price', 'principle_offer_price', 'vendor_notes']);

    $addedItem = ProposalItem::where('medicine_name', 'Amoxicillin 500 Mg')->firstOrFail();
    expect((float) $addedItem->base_price)->toBe(5000.0)
        ->and((float) $addedItem->purchase_price)->toBe(3500.0)
        ->and($addedItem->active_ingredient)->toBe('Amoxicillin Trihydrate');

    // Duplicate medicine rejected
    $this->postJson(route('proposals.items.store'), [
        'medicine_name' => 'amoxicillin 500 mg',
    ])->assertStatus(422);

    // Edit pending item
    $editResp = $this->patchJson(route('proposals.items.update', $item1), [
        'medicine_name' => 'Obat Awal Revisi',
        'active_ingredient' => 'Zat Revisi',
        'principal_name' => 'Kalbe',
        'clinical_justification' => 'Alasan revisi',
    ])->assertOk();

    expect($editResp->json('item'))->not->toHaveKeys(['base_price', 'purchase_price', 'vendor_notes'])
        ->and($item1->fresh()->medicine_name)->toBe('Obat Awal Revisi');

    // Delete pending item when > 1 remains
    $this->deleteJson(route('proposals.items.destroy', $item1))
        ->assertOk()
        ->assertJson(['success' => true, 'proposal_deleted' => false]);

    expect(ProposalItem::find($item1->id))->toBeNull();
});

it('forbids doctor from editing or deleting another doctors item, reviewed item, or when read_only', function (): void {
    $doc1 = Doctor::factory()->create();
    $doc2 = Doctor::factory()->create();

    $p1 = Proposal::create([
        'doctor_id' => $doc1->id,
        'doctor_name' => $doc1->name,
        'proposal_date' => '2026-11-10',
        'period_year' => 2026,
    ]);
    $pendingItem = $p1->items()->create(['medicine_name' => 'Pending Med', 'review_status' => ProposalItem::STATUS_PENDING]);
    $reviewedItem = $p1->items()->create(['medicine_name' => 'Reviewed Med', 'review_status' => ProposalItem::STATUS_DISETUJUI]);

    $p2 = Proposal::create([
        'doctor_id' => $doc2->id,
        'doctor_name' => $doc2->name,
        'proposal_date' => '2026-11-10',
        'period_year' => 2026,
    ]);
    $otherDocItem = $p2->items()->create(['medicine_name' => 'Other Med', 'review_status' => ProposalItem::STATUS_PENDING]);

    // Full mode: cannot touch reviewed item or other doctor's item
    $this->actingAsDoctor($doc1, 2026, FormularySessionService::ACCESS_FULL);
    $this->patchJson(route('proposals.items.update', $reviewedItem), ['medicine_name' => 'Hack'])->assertForbidden();
    $this->deleteJson(route('proposals.items.destroy', $reviewedItem))->assertForbidden();
    $this->patchJson(route('proposals.items.update', $otherDocItem), ['medicine_name' => 'Hack'])->assertForbidden();
    $this->deleteJson(route('proposals.items.destroy', $otherDocItem))->assertForbidden();

    // Read-only mode: cannot add, edit, or delete own pending item
    $this->actingAsDoctor($doc1, 2026, FormularySessionService::ACCESS_READ_ONLY);
    $this->postJson(route('proposals.items.store'), ['medicine_name' => 'New Med'])->assertForbidden();
    $this->patchJson(route('proposals.items.update', $pendingItem), ['medicine_name' => 'Hack'])->assertForbidden();
    $this->deleteJson(route('proposals.items.destroy', $pendingItem))->assertForbidden();
});

it('allows admin to edit any item and delete any item including removing empty parent proposal', function (): void {
    $doc = Doctor::factory()->create();
    $proposal = Proposal::create([
        'doctor_id' => $doc->id,
        'doctor_name' => $doc->name,
        'proposal_date' => '2026-11-10',
        'period_year' => 2026,
    ]);
    $item = $proposal->items()->create([
        'medicine_name' => 'Obat Lama',
        'review_status' => ProposalItem::STATUS_DISETUJUI,
    ]);

    $this->actingAsAdmin();

    $this->patchJson(route('proposals.items.update', $item), [
        'medicine_name' => 'Obat Diperbaiki Admin',
        'active_ingredient' => 'Bahan Aktif Baru',
        'principal_name' => 'Novell',
        'clinical_justification' => 'Direvisi oleh Farmasi',
    ])->assertOk();

    expect($item->fresh()->medicine_name)->toBe('Obat Diperbaiki Admin');

    $this->deleteJson(route('proposals.items.destroy', $item))
        ->assertOk()
        ->assertJson(['success' => true, 'proposal_deleted' => true]);

    expect(ProposalItem::find($item->id))->toBeNull()
        ->and(Proposal::find($proposal->id))->toBeNull();
});

it('forbids doctor from editing or deleting pending items from a previous period year and hides action buttons', function (): void {
    $doc = Doctor::factory()->create(['name' => 'dr. Lama Sp.PD']);
    $pastProposal = Proposal::create([
        'doctor_id' => $doc->id,
        'doctor_name' => $doc->name,
        'proposal_date' => '2025-11-10',
        'period_year' => 2025,
    ]);
    $pastItem = $pastProposal->items()->create([
        'medicine_name' => 'Obat Tahun Lalu',
        'review_status' => ProposalItem::STATUS_PENDING,
    ]);
    $pastProposal->items()->create([
        'medicine_name' => 'Obat Tahun Lalu 2',
        'review_status' => ProposalItem::STATUS_PENDING,
    ]);

    $this->actingAsDoctor($doc, 2026, FormularySessionService::ACCESS_FULL);

    $this->patchJson(route('proposals.items.update', $pastItem), ['medicine_name' => 'Ubah Tahun Lalu'])
        ->assertForbidden();
    $this->deleteJson(route('proposals.items.destroy', $pastItem))
        ->assertForbidden();

    $this->get(route('proposals.index'))
        ->assertOk()
        ->assertSee('Obat Tahun Lalu')
        ->assertSee('Terkunci')
        ->assertDontSee('@click="openEditModal', false);
});

it('revokes doctor edit and submission access immediately when admin closes period, month passes, or doctor becomes inactive', function (): void {
    $now = Carbon::create(2026, 11, 10, 10, 0, 0, 'Asia/Jakarta');
    Carbon::setTestNow($now);

    $doc = Doctor::factory()->create(['is_active' => true]);
    $period = FormularyPeriod::factory()->create([
        'period_year' => 2026,
        'open_month' => 11,
        'is_open' => true,
    ]);

    $proposal = Proposal::create([
        'doctor_id' => $doc->id,
        'doctor_name' => $doc->name,
        'proposal_date' => '2026-11-01',
        'period_year' => 2026,
    ]);
    $item = $proposal->items()->create([
        'medicine_name' => 'Obat Periode Ini',
        'review_status' => ProposalItem::STATUS_PENDING,
    ]);

    $this->actingAsDoctor($doc, 2026, FormularySessionService::ACCESS_FULL);

    // 1. Admin closes period switch -> mutation rejected
    $period->update(['is_open' => false]);
    $this->patchJson(route('proposals.items.update', $item), ['medicine_name' => 'Revisi Tutup'])
        ->assertForbidden();

    // 2. Period reopened, but month changes to December -> mutation rejected
    $period->update(['is_open' => true]);
    Carbon::setTestNow(Carbon::create(2026, 12, 1, 9, 0, 0, 'Asia/Jakarta'));
    $this->postJson(route('proposals.items.store'), ['medicine_name' => 'Obat Desember'])
        ->assertForbidden();

    // 3. Back in open month, but doctor deactivated -> mutation rejected
    Carbon::setTestNow($now);
    $doc->update(['is_active' => false]);
    $this->patchJson(route('proposals.items.update', $item), ['medicine_name' => 'Revisi Nonaktif'])
        ->assertForbidden();

    Carbon::setTestNow();
});

it('allows doctor to edit 2027 formulary items during december 2026 open window and revokes after end date', function (): void {
    Carbon::setTestNow(Carbon::create(2026, 12, 20, 10, 0, 0, 'Asia/Jakarta'));

    $doc = Doctor::factory()->create(['is_active' => true]);
    FormularyPeriod::factory()->create([
        'period_year' => 2027,
        'open_month' => 12,
        'open_starts_at' => '2026-12-15',
        'open_ends_at' => '2026-12-31',
        'is_open' => true,
    ]);

    $proposal = Proposal::create([
        'doctor_id' => $doc->id,
        'doctor_name' => $doc->name,
        'proposal_date' => '2026-12-16',
        'period_year' => 2027,
        'period_month' => 12,
    ]);
    $item = $proposal->items()->create([
        'medicine_name' => 'Obat Formularium 2027',
        'review_status' => ProposalItem::STATUS_PENDING,
    ]);

    $this->actingAsDoctor($doc, 2027, FormularySessionService::ACCESS_FULL);

    $this->patchJson(route('proposals.items.update', $item), ['medicine_name' => 'Obat Formularium 2027 Revisi'])
        ->assertOk();

    Carbon::setTestNow(Carbon::create(2027, 1, 1, 8, 0, 0, 'Asia/Jakarta'));
    $this->postJson(route('proposals.items.store'), ['medicine_name' => 'Obat Terlambat'])
        ->assertForbidden();

    Carbon::setTestNow();
});

it('clears stale sik2_medicine_code and SIMRS prices when admin changes medicine_name to a non-SIMRS or different medicine', function (): void {
    $medOld = Medicine::factory()->create([
        'sik2_code' => 'SIM-OLD',
        'name' => 'Obat SIMRS Lama',
        'base_price' => 10000,
        'purchase_price' => 8000,
    ]);
    $medNew = Medicine::factory()->create([
        'sik2_code' => 'SIM-NEW',
        'name' => 'Obat SIMRS Baru',
        'base_price' => 25000,
        'purchase_price' => 20000,
    ]);

    $proposal = Proposal::create([
        'doctor_name' => 'dr. Uji Snapshot',
        'proposal_date' => '2026-11-10',
        'period_year' => 2026,
    ]);
    $item = $proposal->items()->create([
        'sik2_medicine_code' => $medOld->sik2_code,
        'medicine_name' => $medOld->name,
        'base_price' => $medOld->base_price,
        'purchase_price' => $medOld->purchase_price,
    ]);

    $this->actingAsAdmin();

    // Admin renames to a brand-new non-SIMRS medicine while stale sik2_medicine_code is still in payload
    $this->patchJson(route('proposals.items.update', $item), [
        'medicine_name' => 'Obat Baru Non SIMRS',
        'sik2_medicine_code' => 'SIM-OLD',
    ])->assertOk();

    $item->refresh();
    expect($item->sik2_medicine_code)->toBeNull()
        ->and($item->base_price)->toBeNull()
        ->and($item->purchase_price)->toBeNull();

    // Admin renames to another SIMRS medicine -> resolves new medicine snapshot
    $this->patchJson(route('proposals.items.update', $item), [
        'medicine_name' => $medNew->name,
        'sik2_medicine_code' => 'SIM-OLD',
    ])->assertOk();

    $item->refresh();
    expect($item->sik2_medicine_code)->toBe('SIM-NEW')
        ->and((float) $item->base_price)->toBe(25000.0)
        ->and((float) $item->purchase_price)->toBe(20000.0);
});

it('allows a doctor with 50 items to add a 51st item', function (): void {
    $doc = Doctor::factory()->create();
    $proposal = Proposal::create([
        'doctor_id' => $doc->id,
        'doctor_name' => $doc->name,
        'proposal_date' => '2026-11-10',
        'period_year' => 2026,
    ]);
    for ($i = 1; $i <= 50; $i++) {
        $proposal->items()->create(['medicine_name' => "Obat Lama {$i}", 'review_status' => ProposalItem::STATUS_PENDING]);
    }

    $this->actingAsDoctor($doc, 2026, FormularySessionService::ACCESS_FULL);

    $this->postJson(route('proposals.items.store'), ['medicine_name' => 'Obat Ke-51'])->assertCreated();

    expect(ProposalItem::where('proposal_id', $proposal->id)->count())->toBe(51);
});
