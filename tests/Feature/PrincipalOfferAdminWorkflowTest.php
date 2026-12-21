<?php

declare(strict_types=1);

use App\Models\Doctor;
use App\Models\FormularyPeriod;
use App\Models\PrincipalContact;
use App\Models\PrincipalInvitation;
use App\Models\PrincipalOffer;
use App\Models\Proposal;
use App\Models\ProposalItem;
use App\Services\PrincipalPortalService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('protects principle-offers routes from guests and doctors', function (): void {
    $doctor = Doctor::factory()->create();

    $this->get('/principle-offers')->assertRedirect('/gate');
    $this->actingAsDoctor($doctor)
        ->get('/principle-offers')
        ->assertForbidden();
});

it('updates principle portal settings without overwriting doctor period dates', function (): void {
    $period = FormularyPeriod::factory()->create([
        'period_year' => 2026,
        'open_month' => 11,
        'open_starts_at' => '2026-11-01',
        'open_ends_at' => '2026-11-30',
        'is_open' => true,
    ]);

    $this->actingAsAdmin()
        ->put('/principle-offers/period-settings', [
            'period_year' => 2026,
            'principle_open_starts_at' => '2026-12-01',
            'principle_open_ends_at' => '2026-12-20',
            'is_principle_open' => '1',
            'principle_allowed_statuses' => ['pending', 'dipertimbangkan'],
            'principle_show_base_price' => '0',
            'principle_show_apol_price' => '1',
        ])
        ->assertRedirect('/principle-offers?year=2026');

    $period->refresh();
    expect($period->open_starts_at->toDateString())->toBe('2026-11-01')
        ->and($period->open_ends_at->toDateString())->toBe('2026-11-30')
        ->and($period->is_open)->toBeTrue()
        ->and($period->is_principle_open)->toBeTrue()
        ->and($period->principle_show_base_price)->toBeFalse()
        ->and($period->principle_show_apol_price)->toBeTrue()
        ->and($period->principle_allowed_statuses)->toBe(['pending', 'dipertimbangkan']);
});

it('discovers principals case-insensitively, generates all links, and preserves offers on regenerate', function (): void {
    $proposal = Proposal::factory()->create(['period_year' => 2026]);
    ProposalItem::factory()->create(['proposal_id' => $proposal->id, 'principal_name' => 'Novell', 'medicine_name' => 'Obat A']);
    ProposalItem::factory()->create(['proposal_id' => $proposal->id, 'principal_name' => 'novell', 'medicine_name' => 'Obat B']);
    ProposalItem::factory()->create(['proposal_id' => $proposal->id, 'principal_name' => null, 'medicine_name' => 'Obat Tanpa Principle']);

    $this->actingAsAdmin()
        ->post('/principle-offers/invitations/generate-all', ['period_year' => 2026])
        ->assertRedirect('/principle-offers?year=2026');

    $invitation = PrincipalInvitation::where('period_year', 2026)->where('principal_key', 'novell')->first();
    expect($invitation)->not->toBeNull();

    $offer = PrincipalOffer::create([
        'principal_invitation_id' => $invitation->id,
        'period_year' => 2026,
        'principal_key' => 'novell',
        'medicine_key' => 'obat a',
        'medicine_name' => 'Obat A',
        'availability_status' => PrincipalOffer::AVAILABILITY_AVAILABLE,
        'offer_price' => 12500,
    ]);

    $oldHash = $invitation->token_hash;

    $this->actingAsAdmin()
        ->post('/principle-offers/invitations/regenerate', [
            'period_year' => 2026,
            'principal_name' => 'Novell',
        ])
        ->assertRedirect('/principle-offers?year=2026');

    expect($invitation->fresh()->token_hash)->not->toBe($oldHash)
        ->and(PrincipalOffer::find($offer->id))->not->toBeNull();
});

it('saves persistent contacts and tracks WA status', function (): void {
    $service = app(PrincipalPortalService::class);
    $invitation = $service->createOrRegenerateInvitation(2026, 'Sanbe');

    $this->actingAsAdmin()
        ->put('/principle-offers/contacts', [
            'period_year' => 2026,
            'principal_name' => 'Sanbe',
            'pic_name' => 'Siti Aminah',
            'pic_phone' => '081234567890',
        ])
        ->assertRedirect('/principle-offers?year=2026');

    expect(PrincipalContact::where('principal_key', 'sanbe')->first()?->pic_phone)->toBe('6281234567890');

    $this->actingAsAdmin()
        ->patchJson("/principle-offers/invitations/{$invitation->id}/wa-status", [
            'action' => 'mark',
            'method' => 'copy_wa',
        ])
        ->assertOk()
        ->assertJsonPath('wa_status.sent', true)
        ->assertJsonPath('wa_status.method', 'copy_wa');
});

it('supports staged apply single and all, preserves archive on review edit, and detects re-apply after reopen', function (): void {
    $now = Carbon::now('Asia/Jakarta');
    FormularyPeriod::factory()->create([
        'period_year' => $now->year,
        'principle_open_starts_at' => $now->copy()->subDay()->toDateString(),
        'principle_open_ends_at' => $now->copy()->addDays(5)->toDateString(),
        'is_principle_open' => true,
    ]);

    $p1 = Proposal::factory()->create(['period_year' => $now->year]);
    $p2 = Proposal::factory()->create(['period_year' => $now->year]);

    $item1 = ProposalItem::factory()->create([
        'proposal_id' => $p1->id,
        'principal_name' => 'Kalbe',
        'medicine_name' => 'Amoxicillin 500 Mg',
        'principle_offer_price' => null,
    ]);
    $item2 = ProposalItem::factory()->create([
        'proposal_id' => $p2->id,
        'principal_name' => 'kalbe',
        'medicine_name' => 'amoxicillin 500 mg',
        'principle_offer_price' => null,
    ]);
    $item3 = ProposalItem::factory()->create([
        'proposal_id' => $p1->id,
        'principal_name' => 'Kalbe',
        'medicine_name' => 'Obat Kosong',
        'principle_offer_price' => 5000,
    ]);

    $service = app(PrincipalPortalService::class);
    $invitation = $service->createOrRegenerateInvitation($now->year, 'Kalbe');
    $token = $service->decryptToken($invitation);

    // Principle submits offers
    $this->postJson("/penawaran/{$token}/save", [
        'action' => 'finalize',
        'pic_name' => 'Andi',
        'pic_phone' => '081234567890',
        'items' => [
            ['medicine_name' => 'Amoxicillin 500 Mg', 'availability_status' => 'available', 'offer_price' => 9500],
            ['medicine_name' => 'Obat Kosong', 'availability_status' => 'unavailable', 'offer_price' => null],
        ],
    ])->assertOk();

    // Not applied automatically
    expect($item1->fresh()->principle_offer_price)->toBeNull();

    // Apply all available
    $this->actingAsAdmin()
        ->post("/principle-offers/invitations/{$invitation->id}/apply", ['mode' => 'all'])
        ->assertRedirect("/principle-offers/invitations/{$invitation->id}");

    expect((float) $item1->fresh()->principle_offer_price)->toBe(9500.0)
        ->and((float) $item2->fresh()->principle_offer_price)->toBe(9500.0)
        ->and((float) $item3->fresh()->principle_offer_price)->toBe(5000.0);

    // Admin negotiates price in review modal; principal_offers keeps original offer_price
    $this->actingAsAdmin()
        ->patchJson("/proposals/items/{$item1->id}/review", [
            'review_status' => ProposalItem::STATUS_DISETUJUI,
            'principle_offer_price' => 9000,
        ])
        ->assertOk();

    $offer = PrincipalOffer::where('principal_invitation_id', $invitation->id)
        ->where('medicine_key', 'amoxicillin 500 mg')
        ->first();
    expect((float) $offer->offer_price)->toBe(9500.0);

    // Reopen & Principle changes price -> needsApplyToRecap becomes true
    $this->actingAsAdmin()
        ->patch("/principle-offers/invitations/{$invitation->id}/access", ['action' => 'reopen'])
        ->assertRedirect();

    $this->postJson("/penawaran/{$token}/save", [
        'action' => 'draft',
        'items' => [
            ['medicine_name' => 'Amoxicillin 500 Mg', 'availability_status' => 'available', 'offer_price' => 8800],
        ],
    ])->assertOk();

    expect($offer->fresh()->needsApplyToRecap())->toBeTrue()
        ->and($service->countUnappliedOffers($now->year))->toBe(1);
});

it('links recap to principle detail for admin while keeping doctor recap isolated', function (): void {
    $doctor = Doctor::factory()->create();
    $proposal = Proposal::factory()->create([
        'doctor_id' => $doctor->id,
        'doctor_name' => $doctor->name,
        'period_year' => 2026,
    ]);
    ProposalItem::factory()->create([
        'proposal_id' => $proposal->id,
        'principal_name' => 'Dexa',
        'medicine_name' => 'Omeprazole 20 Mg',
    ]);

    $service = app(PrincipalPortalService::class);
    $invitation = $service->createOrRegenerateInvitation(2026, 'Dexa');
    PrincipalOffer::create([
        'principal_invitation_id' => $invitation->id,
        'period_year' => 2026,
        'principal_key' => 'dexa',
        'medicine_key' => 'omeprazole 20 mg',
        'medicine_name' => 'Omeprazole 20 Mg',
        'availability_status' => PrincipalOffer::AVAILABILITY_AVAILABLE,
        'offer_price' => 7500,
    ]);

    $this->actingAsAdmin()
        ->get('/recap')
        ->assertOk()
        ->assertSee('Ada penawaran baru')
        ->assertSee(route('principle-offers.invitations.show', $invitation));

    $this->actingAsDoctor($doctor)
        ->get('/recap')
        ->assertOk()
        ->assertDontSee('7.500')
        ->assertDontSee('principle-offers');
});

it('renders switch toggle for is_principle_open and updates portal status via ajax json without altering doctor dates', function (): void {
    $period = FormularyPeriod::factory()->create([
        'period_year' => 2026,
        'open_month' => 11,
        'open_starts_at' => '2026-11-01',
        'open_ends_at' => '2026-11-30',
        'is_open' => true,
        'principle_open_starts_at' => '2026-12-01',
        'principle_open_ends_at' => '2026-12-20',
        'is_principle_open' => false,
    ]);

    $this->actingAsAdmin('apt. Siti Rahma')
        ->get('/principle-offers?year=2026')
        ->assertOk()
        ->assertSee('role="switch"', false)
        ->assertSee('Status Portal Principle Dibuka')
        ->assertSee('Simpan Pengaturan')
        ->assertDontSee('Simpan Pengaturan Portal Principle');

    $this->actingAsAdmin('apt. Siti Rahma')
        ->putJson('/principle-offers/period-settings', [
            'period_year' => 2026,
            'principle_open_starts_at' => '2026-12-01',
            'principle_open_ends_at' => '2026-12-20',
            'is_principle_open' => 1,
            'principle_allowed_statuses' => ['pending'],
            'principle_show_base_price' => 1,
            'principle_show_apol_price' => 1,
        ])
        ->assertOk()
        ->assertJsonPath('period.period_year', 2026)
        ->assertJsonPath('period.is_principle_open', true)
        ->assertJsonPath('period.updated_by', 'apt. Siti Rahma')
        ->assertJsonStructure([
            'message',
            'period' => [
                'period_year',
                'principle_open_starts_at',
                'principle_open_ends_at',
                'is_principle_open',
                'principle_allowed_statuses',
                'principle_show_base_price',
                'principle_show_apol_price',
                'updated_by',
            ],
            'live_status' => ['type', 'label'],
        ]);

    $period->refresh();
    expect($period->is_principle_open)->toBeTrue()
        ->and($period->open_starts_at->toDateString())->toBe('2026-11-01')
        ->and($period->open_ends_at->toDateString())->toBe('2026-11-30');
});

it('renders apply confirmation modal on principle detail and primary nav bar outside header on recap', function (): void {
    $proposal = Proposal::factory()->create(['period_year' => 2026]);
    ProposalItem::factory()->create([
        'proposal_id' => $proposal->id,
        'principal_name' => 'Novell',
        'medicine_name' => 'Cefixime 200 Mg',
    ]);

    $service = app(PrincipalPortalService::class);
    $invitation = $service->createOrRegenerateInvitation(2026, 'Novell');
    PrincipalOffer::create([
        'principal_invitation_id' => $invitation->id,
        'period_year' => 2026,
        'principal_key' => 'novell',
        'medicine_key' => 'cefixime 200 mg',
        'medicine_name' => 'Cefixime 200 Mg',
        'availability_status' => PrincipalOffer::AVAILABILITY_AVAILABLE,
        'offer_price' => 18500,
    ]);

    $this->actingAsAdmin()
        ->get(route('principle-offers.invitations.show', $invitation))
        ->assertOk()
        ->assertSee('Konfirmasi Terapkan ke Rekap')
        ->assertSee('openApplySingleModal', false)
        ->assertSee('openApplyAllModal', false);

    $recapHtml = $this->actingAsAdmin()
        ->get('/recap')
        ->assertOk()
        ->getContent();

    expect($recapHtml)
        ->toContain('aria-label="Navigasi Utama"')
        ->toContain('max-h-[90vh] flex flex-col');

    $headerEndPos = strpos($recapHtml, '</header>');
    $navPos = strpos($recapHtml, 'aria-label="Navigasi Utama"');
    expect($headerEndPos)->not->toBeFalse()
        ->and($navPos)->not->toBeFalse()
        ->and($navPos)->toBeGreaterThan($headerEndPos);

    $offersHtml = $this->actingAsAdmin()
        ->get('/principle-offers?year=2026')
        ->assertOk()
        ->assertSee('Buat Magic Link untuk Semua Principle')
        ->assertSee('aria-haspopup="menu"', false)
        ->assertSee('role="tooltip"', false)
        ->getContent();

    expect($offersHtml)
        ->toContain('x-data="actionMenu()"')
        ->toContain('x-data="metricPopover()"');
});
