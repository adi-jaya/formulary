<?php

declare(strict_types=1);

use App\Models\FormularyPeriod;
use App\Models\PrincipalContact;
use App\Models\PrincipalInvitation;
use App\Models\Proposal;
use App\Models\ProposalItem;
use App\Services\PrincipalPortalService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use OpenSpout\Reader\XLSX\Reader;

uses(RefreshDatabase::class);

function seedPortalScenario(array $periodOverrides = []): array
{
    $now = Carbon::now('Asia/Jakarta');

    $period = FormularyPeriod::factory()->create(array_merge([
        'period_year' => $now->year,
        'open_month' => $now->month,
        'open_starts_at' => $now->copy()->startOfMonth()->toDateString(),
        'open_ends_at' => $now->copy()->endOfMonth()->toDateString(),
        'is_open' => true,
        'principle_open_starts_at' => $now->copy()->subDay()->toDateString(),
        'principle_open_ends_at' => $now->copy()->addDays(7)->toDateString(),
        'is_principle_open' => true,
        'principle_allowed_statuses' => null,
        'principle_show_base_price' => true,
        'principle_show_apol_price' => true,
    ], $periodOverrides));

    $proposal = Proposal::factory()->create([
        'doctor_name' => 'dr. Rahasia KFT',
        'period_year' => $now->year,
        'proposal_date' => $now->toDateString(),
    ]);

    $item = ProposalItem::factory()->create([
        'proposal_id' => $proposal->id,
        'medicine_name' => 'Cefixime 200 Mg Kapsul',
        'active_ingredient' => 'Cefixime',
        'principal_name' => 'Novell',
        'base_price' => 11111.00,
        'purchase_price' => 98765.00,
        'apol_price' => 22222.00,
        'clinical_justification' => 'Alasan Klinis Rahasia',
        'review_status' => ProposalItem::STATUS_PENDING,
        'review_notes' => 'Catatan KFT Rahasia',
        'vendor_notes' => 'Mohon harga terbaik',
    ]);

    $service = app(PrincipalPortalService::class);
    $invitation = $service->createOrRegenerateInvitation($now->year, 'Novell');
    $token = $service->decryptToken($invitation);

    return [$period, $proposal, $item, $invitation, $token, $service];
}

it('returns 404 for invalid tokens and old tokens after regeneration', function (): void {
    [, , , $invitation, $oldToken, $service] = seedPortalScenario();

    $this->get('/penawaran/invalid-token-123')->assertNotFound();
    $this->get("/penawaran/{$oldToken}")->assertOk();

    $service->createOrRegenerateInvitation((int) $invitation->period_year, 'Novell');
    $newToken = $service->decryptToken($invitation->fresh());

    $this->get("/penawaran/{$oldToken}")->assertNotFound();
    $this->get("/penawaran/{$newToken}")->assertOk();
});

it('includes X-Robots-Tag noindex nofollow and works without admin or doctor session', function (): void {
    [, , , , $token] = seedPortalScenario();

    $response = $this->get("/penawaran/{$token}");

    $response->assertOk()
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
        ->assertSee('Portal Penawaran Harga Principle')
        ->assertSee('Cefixime 200 Mg Kapsul');
});

it('strictly isolates vendor-safe data from purchase_price, doctor_name, clinical_justification, and review_notes', function (): void {
    [, , , , $token] = seedPortalScenario();

    $html = $this->get("/penawaran/{$token}")->assertOk()->getContent();

    expect($html)
        ->toContain('Cefixime 200 Mg Kapsul')
        ->toContain('Cefixime')
        ->toContain('Mohon harga terbaik')
        ->not->toContain('98765')
        ->not->toContain('98.765')
        ->not->toContain('dr. Rahasia KFT')
        ->not->toContain('Alasan Klinis Rahasia')
        ->not->toContain('Catatan KFT Rahasia');
});

it('respects base_price and apol_price visibility switches', function (): void {
    [, , , , $token] = seedPortalScenario([
        'principle_show_base_price' => false,
        'principle_show_apol_price' => false,
    ]);

    $html = $this->get("/penawaran/{$token}")->assertOk()->getContent();

    expect($html)
        ->not->toContain('11111')
        ->not->toContain('11.111')
        ->not->toContain('22222')
        ->not->toContain('22.222');
});

it('filters medicines by principle_allowed_statuses', function (): void {
    [$period, $proposal, , , $token] = seedPortalScenario([
        'principle_allowed_statuses' => [ProposalItem::STATUS_PENDING, ProposalItem::STATUS_DIPERTIMBANGKAN],
    ]);

    ProposalItem::factory()->create([
        'proposal_id' => $proposal->id,
        'medicine_name' => 'Obat Ditolak KFT',
        'principal_name' => 'Novell',
        'review_status' => ProposalItem::STATUS_DITOLAK,
    ]);

    $html = $this->get("/penawaran/{$token}")->assertOk()->getContent();

    expect($html)
        ->toContain('Cefixime 200 Mg Kapsul')
        ->not->toContain('Obat Ditolak KFT');
});

it('enforces schedule window and access_override rules', function (): void {
    $now = Carbon::now('Asia/Jakarta');

    // Before start date -> not_open (403 on save)
    [, , , $invitation, $token] = seedPortalScenario([
        'principle_open_starts_at' => $now->copy()->addDays(2)->toDateString(),
        'principle_open_ends_at' => $now->copy()->addDays(10)->toDateString(),
        'is_principle_open' => true,
    ]);

    $this->get("/penawaran/{$token}")->assertOk()->assertDontSee('Cefixime 200 Mg Kapsul');
    $this->postJson("/penawaran/{$token}/save", [
        'action' => 'draft',
        'items' => [['medicine_name' => 'Cefixime 200 Mg Kapsul', 'availability_status' => 'available', 'offer_price' => 15000]],
    ])->assertForbidden();

    // Override open allows saving even when closed
    $invitation->forceFill(['access_override' => PrincipalInvitation::OVERRIDE_OPEN])->save();
    $this->postJson("/penawaran/{$token}/save", [
        'action' => 'draft',
        'items' => [['medicine_name' => 'Cefixime 200 Mg Kapsul', 'availability_status' => 'available', 'offer_price' => 15000]],
    ])->assertOk();

    // Override closed blocks saving
    $invitation->forceFill(['access_override' => PrincipalInvitation::OVERRIDE_CLOSED])->save();
    $this->postJson("/penawaran/{$token}/save", [
        'action' => 'draft',
        'items' => [['medicine_name' => 'Cefixime 200 Mg Kapsul', 'availability_status' => 'available', 'offer_price' => 15000]],
    ])->assertForbidden();
});

it('validates draft vs finalize, rejects javascript URLs, and locks after finalization', function (): void {
    [, , , $invitation, $token] = seedPortalScenario();

    // Draft allows partial submission without PIC
    $this->postJson("/penawaran/{$token}/save", [
        'action' => 'draft',
        'items' => [
            ['medicine_name' => 'Cefixime 200 Mg Kapsul', 'availability_status' => 'available', 'offer_price' => 14500],
        ],
    ])->assertOk()->assertJsonPath('status', 'draft');

    // Finalize rejects missing PIC and javascript: URL
    $this->postJson("/penawaran/{$token}/save", [
        'action' => 'finalize',
        'offer_letter_url' => 'javascript:alert(1)',
        'items' => [
            ['medicine_name' => 'Cefixime 200 Mg Kapsul', 'availability_status' => 'available', 'offer_price' => 14500],
        ],
    ])->assertUnprocessable();

    // Finalize succeeds with complete data
    $this->postJson("/penawaran/{$token}/save", [
        'action' => 'finalize',
        'pic_name' => 'Budi Santoso',
        'pic_phone' => '081234567890',
        'offer_letter_url' => 'https://drive.google.com/file/d/123/view',
        'items' => [
            [
                'medicine_name' => 'Cefixime 200 Mg Kapsul',
                'availability_status' => 'available',
                'offer_price' => 14500,
                'packaging_unit' => 'Box @10',
                'ppn_status' => 'include_ppn',
                'principle_notes' => 'Stok aman',
            ],
        ],
    ])->assertOk()->assertJsonPath('status', 'finalized');

    expect(PrincipalContact::where('principal_key', 'novell')->first()?->pic_name)->toBe('Budi Santoso');

    // Locked after finalization
    $this->postJson("/penawaran/{$token}/save", [
        'action' => 'draft',
        'items' => [['medicine_name' => 'Cefixime 200 Mg Kapsul', 'availability_status' => 'available', 'offer_price' => 14000]],
    ])->assertForbidden();

    $this->get("/penawaran/{$token}")->assertOk()->assertSee('Final — Mode Baca');
});

it('exports vendor-safe XLSX summary readable by OpenSpout and sanitizes formula injection', function (): void {
    [, , , $invitation, $token] = seedPortalScenario();

    $this->postJson("/penawaran/{$token}/save", [
        'action' => 'draft',
        'items' => [
            [
                'medicine_name' => 'Cefixime 200 Mg Kapsul',
                'availability_status' => 'available',
                'offer_price' => 14500,
                'principle_notes' => '=SUM(A1:A5)',
            ],
        ],
    ])->assertOk();

    $response = $this->get("/penawaran/{$token}/export.xlsx");
    $response->assertOk();

    $tempFile = tempnam(sys_get_temp_dir(), 'test_portal_xlsx_');
    file_put_contents($tempFile, $response->streamedContent());

    $reader = new Reader;
    $reader->open($tempFile);

    $allCells = [];
    foreach ($reader->getSheetIterator() as $sheet) {
        foreach ($sheet->getRowIterator() as $row) {
            foreach ($row->getCells() as $cell) {
                $allCells[] = (string) $cell->getValue();
            }
        }
    }
    $reader->close();
    @unlink($tempFile);

    $joined = implode(' | ', $allCells);

    expect($joined)
        ->toContain('Cefixime 200 Mg Kapsul')
        ->toContain("'=SUM(A1:A5)")
        ->not->toContain('98765')
        ->not->toContain('dr. Rahasia KFT')
        ->not->toContain('Alasan Klinis Rahasia')
        ->not->toContain('Catatan KFT Rahasia');
});

it('renders textarea for principle_notes and header info popup for offer price unit hint', function (): void {
    [, , , , $token] = seedPortalScenario();

    $html = $this->get("/penawaran/{$token}")->assertOk()->getContent();

    expect($html)
        ->toContain('<textarea')
        ->toContain('x-model="item.principle_notes"')
        ->toContain('Harga per satuan sesuai kemasan')
        ->toContain('aria-label="Informasi harga penawaran per satuan sesuai kemasan"')
        ->not->toContain('<p class="text-[10px] text-slate-400 mt-0.5">Harga per satuan sesuai kemasan</p>');
});
