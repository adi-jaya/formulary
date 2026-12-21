<?php

declare(strict_types=1);

use App\Models\Proposal;
use App\Models\ProposalItem;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->actingAsAdmin('apt. Siti Rahma, S.Farm');
});

it('renders v2.0.0 review status badges, prices, duplicate doctor badges, and action buttons for admin', function (): void {
    $proposal1 = Proposal::create([
        'doctor_name' => 'dr. Hasan Sp.PD',
        'proposal_date' => '2026-11-17',
        'period_year' => 2026,
    ]);

    $proposal1->items()->create([
        'sik2_medicine_code' => 'OBT-01',
        'medicine_name' => 'Cefixime 100mg',
        'active_ingredient' => 'Cefixime',
        'base_price' => 12000,
        'purchase_price' => 9500,
        'apol_price' => 11000,
        'principle_offer_price' => 10500,
        'review_status' => ProposalItem::STATUS_DISETUJUI,
        'review_notes' => 'Disetujui untuk rawat jalan',
        'reviewer_name' => 'apt. Siti Rahma',
        'reviewed_at' => now(),
    ]);

    $proposal1->items()->create([
        'medicine_name' => 'Meropenem 1g',
        'review_status' => ProposalItem::STATUS_DITOLAK,
        'review_notes' => 'Ditolak karena belum ada PPAB',
    ]);

    $proposal1->items()->create([
        'medicine_name' => 'Levofloxacin 500mg',
        'review_status' => ProposalItem::STATUS_DIPERTIMBANGKAN,
        'review_notes' => 'Menunggu negosiasi harga principle',
    ]);

    $proposal2 = Proposal::create([
        'doctor_name' => 'dr. Fatimah Sp.A',
        'proposal_date' => '2026-11-18',
        'period_year' => 2026,
    ]);
    $proposal2->items()->create([
        'medicine_name' => 'Cefixime 100mg',
        'review_status' => ProposalItem::STATUS_PENDING,
    ]);

    $response = $this->get(route('proposals.index'));
    $response->assertOk()
        ->assertDontSee('Penelaah:')
        ->assertSee('Daftar Obat Keseluruhan')
        ->assertSee('Sudah Tersedia di SIMRS')
        ->assertSee('Belum Tersedia di SIMRS')
        ->assertSee('Analitik Konsensus')
        ->assertSee('DISETUJUI')
        ->assertSee('Disetujui untuk rawat jalan')
        ->assertSee('DITOLAK')
        ->assertSee('Ditolak karena belum ada PPAB')
        ->assertSee('DIPERTIMBANGKAN')
        ->assertSee('Menunggu negosiasi harga principle')
        ->assertSee('Menunggu Telaah')
        ->assertSee('2 Dokter')
        ->assertSee('Rp 12.000')
        ->assertSee('Rp 9.500')
        ->assertSee('Rp 11.000')
        ->assertSee('Rp 10.500')
        ->assertSee('Telaah');
});

it('filters recap items by v2.0.0 review_status and SIMRS availability tabs', function (): void {
    $p1 = Proposal::create([
        'doctor_name' => 'dr. A Sp.PD',
        'proposal_date' => '2026-11-17',
        'period_year' => 2026,
    ]);
    $p1->items()->create([
        'sik2_medicine_code' => 'SIMRS-1',
        'medicine_name' => 'Obat Disetujui SIMRS',
        'review_status' => ProposalItem::STATUS_DISETUJUI,
    ]);

    $p2 = Proposal::create([
        'doctor_name' => 'dr. B Sp.B',
        'proposal_date' => '2026-11-17',
        'period_year' => 2026,
    ]);
    $p2->items()->create([
        'sik2_medicine_code' => null,
        'medicine_name' => 'Obat Baru Menunggu',
        'review_status' => ProposalItem::STATUS_PENDING,
    ]);

    $this->get(route('proposals.index', ['review_status' => ProposalItem::STATUS_DISETUJUI]))
        ->assertOk()
        ->assertSee('Obat Disetujui SIMRS')
        ->assertDontSee('Obat Baru Menunggu');

    $this->get(route('proposals.index', ['tab' => 'available']))
        ->assertOk()
        ->assertSee('Obat Disetujui SIMRS')
        ->assertDontSee('Obat Baru Menunggu');

    $this->get(route('proposals.index', ['tab' => 'unavailable']))
        ->assertOk()
        ->assertSee('Obat Baru Menunggu')
        ->assertDontSee('Obat Disetujui SIMRS');
});

it('renders export dropdown, collapsible tab and filter controls, metric popovers, and triple-dot action menus on recap', function (): void {
    $proposal = Proposal::create([
        'doctor_name' => 'dr. C Sp.PD',
        'proposal_date' => '2026-11-17',
        'period_year' => 2026,
    ]);
    $proposal->items()->create([
        'medicine_name' => 'Obat Uji Menu',
        'review_status' => ProposalItem::STATUS_PENDING,
    ]);

    $html = $this->actingAsAdmin()
        ->get(route('proposals.index'))
        ->assertOk()
        ->assertSee('Export Batch Periode (XLSX)')
        ->assertSee('Export per Principle')
        ->assertSee('Filter &amp; Pencarian', false)
        ->assertSee('aria-haspopup="menu"', false)
        ->assertSee('role="tooltip"', false)
        ->getContent();

    expect($html)
        ->toContain('x-data="actionMenu()"')
        ->toContain('x-data="metricPopover()"')
        ->toContain('x-data="navScrollFade()"');
});
