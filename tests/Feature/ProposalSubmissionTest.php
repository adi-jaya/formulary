<?php

declare(strict_types=1);

use App\Models\Doctor;
use App\Models\Medicine;
use App\Models\Proposal;
use App\Models\ProposalItem;
use App\Services\FormularySessionService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Cache::flush();
});

it('renders the proposal form with readonly doctor identity, server date, active ingredient, and commitment modal', function (): void {
    $doctor = Doctor::factory()->create(['name' => 'dr. Ahmad Nadhir Sp.U']);
    $this->actingAsDoctor($doctor, 2026, FormularySessionService::ACCESS_FULL);

    $todayIso = Carbon::now('Asia/Jakarta')->toDateString();

    $response = $this->get(route('proposals.create'))
        ->assertOk()
        ->assertSee('Formulir Usulan Obat Formularium')
        ->assertSee('dr. Ahmad Nadhir Sp.U')
        ->assertSee('Periode 2026')
        ->assertSee($todayIso)
        ->assertSee('Bahan Aktif / Kandungan')
        ->assertSee('Konfirmasi &amp; Komitmen Usulan Obat', false)
        ->assertSee('Ya, Kirim Usulan')
        ->assertSee('Periksa Kembali');

    $response->assertSee('x-show="isDraftRestored"', false)
        ->assertSee('id="proposal-form"', false)
        ->assertSee('data-medicine-input', false);
});

it('ignores spoofed doctor_name and proposal_date and stores server-derived identity, date, and SIMRS price snapshots', function (): void {
    $doctor = Doctor::factory()->create(['name' => 'dr. Budi Santoso Sp.An']);
    $this->actingAsDoctor($doctor, 2026, FormularySessionService::ACCESS_FULL);

    Medicine::factory()->create([
        'sik2_code' => 'OBT-001',
        'name' => 'Diarvit 100 Mg Tab',
        'active_ingredient' => 'Attapulgite 600 mg',
        'principal_name' => 'Novell',
        'base_price' => 12500.50,
        'purchase_price' => 9800.25,
        'is_active' => true,
    ]);

    $expectedDate = Carbon::now('Asia/Jakarta')->toDateString();
    $expectedMonth = (int) Carbon::now('Asia/Jakarta')->format('n');

    $payload = [
        'doctor_name' => 'dr. Palsu Sp.B',
        'proposal_date' => '2020-01-01',
        'notes' => '  Catatan   khusus ketersediaan distributor  ',
        'items' => [
            [
                'medicine_name' => '  Diarvit   100 Mg Tab ',
                'sik2_medicine_code' => 'OBT-001',
                'active_ingredient' => '',
                'principal_name' => '  Novel  ',
                'clinical_justification' => '  Efikasi   tinggi untuk kasus akut  ',
            ],
            [
                'medicine_name' => 'Obat Baru Mandiri 500mg',
                'sik2_medicine_code' => '',
                'active_ingredient' => 'Zat Aktif Baru',
                'principal_name' => ' - ',
                'clinical_justification' => '   ',
            ],
        ],
    ];

    $this->post(route('proposals.store'), $payload)
        ->assertRedirect(route('proposals.index'))
        ->assertSessionHas('submitted_summary');

    $proposal = Proposal::with('items')->sole();

    expect($proposal->doctor_id)->toBe($doctor->id)
        ->and($proposal->doctor_name)->toBe('dr. Budi Santoso Sp.An')
        ->and($proposal->proposal_date->toDateString())->toBe($expectedDate)
        ->and($proposal->period_year)->toBe(2026)
        ->and($proposal->period_month)->toBe($expectedMonth)
        ->and($proposal->notes)->toBe('Catatan khusus ketersediaan distributor')
        ->and($proposal->items)->toHaveCount(2)
        ->and($proposal->items[0]->sik2_medicine_code)->toBe('OBT-001')
        ->and($proposal->items[0]->medicine_name)->toBe('Diarvit 100 Mg Tab')
        ->and($proposal->items[0]->active_ingredient)->toBe('Attapulgite 600 mg')
        ->and($proposal->items[0]->principal_name)->toBe('Novell')
        ->and((float) $proposal->items[0]->base_price)->toBe(12500.50)
        ->and((float) $proposal->items[0]->purchase_price)->toBe(9800.25)
        ->and($proposal->items[1]->sik2_medicine_code)->toBeNull()
        ->and($proposal->items[1]->active_ingredient)->toBe('Zat Aktif Baru')
        ->and($proposal->items[1]->principal_name)->toBeNull()
        ->and($proposal->items[1]->base_price)->toBeNull()
        ->and($proposal->items[1]->purchase_price)->toBeNull()
        ->and($proposal->items[1]->clinical_justification)->toBeNull();
});

it('rejects duplicate medicine names within the same submission (case-insensitive) while allowing different doctors to propose the same medicine', function (): void {
    $doc1 = Doctor::factory()->create(['name' => 'dr. Pertama Sp.PD']);
    $doc2 = Doctor::factory()->create(['name' => 'dr. Kedua Sp.PD']);

    $this->actingAsDoctor($doc1, 2026, FormularySessionService::ACCESS_FULL);

    $this->from(route('proposals.create'))
        ->post(route('proposals.store'), [
            'items' => [
                ['medicine_name' => 'Paracetamol 500 Mg Tab', 'principal_name' => 'Sanbe'],
                ['medicine_name' => 'paracetamol   500 mg tab', 'principal_name' => 'Kalbe'],
            ],
        ])
        ->assertRedirect(route('proposals.create'))
        ->assertSessionHasErrors(['items.1.medicine_name']);

    expect(Proposal::count())->toBe(0);

    // Doctor 1 submits valid single item
    $this->post(route('proposals.store'), [
        'items' => [
            ['medicine_name' => 'Paracetamol 500 Mg Tab', 'principal_name' => 'Sanbe'],
        ],
    ])->assertRedirect(route('proposals.index'));

    // Doctor 2 submits the same medicine in the same period -> allowed
    $this->actingAsDoctor($doc2, 2026, FormularySessionService::ACCESS_FULL);
    $this->post(route('proposals.store'), [
        'items' => [
            ['medicine_name' => 'Paracetamol 500 Mg Tab', 'principal_name' => 'Sanbe'],
        ],
    ])->assertRedirect(route('proposals.index'));

    expect(Proposal::count())->toBe(2)
        ->and(ProposalItem::count())->toBe(2);
});

it('enforces 1 submission per doctor per period year and redirects second attempt or form access to recap', function (): void {
    $doctor = Doctor::factory()->create(['name' => 'dr. Tunggal Sp.A']);
    $this->actingAsDoctor($doctor, 2026, FormularySessionService::ACCESS_FULL);

    $this->post(route('proposals.store'), [
        'items' => [
            ['medicine_name' => 'Cefixime 100 Mg Cap', 'principal_name' => 'Dexa'],
        ],
    ])->assertRedirect(route('proposals.index'));

    // Visiting GET / after submitting redirects to /recap with info flash
    $this->get(route('proposals.create'))
        ->assertRedirect(route('proposals.index'))
        ->assertSessionHas('info');

    // Attempting a 2nd POST /proposals redirects to /recap without creating a 2nd proposal
    $this->post(route('proposals.store'), [
        'items' => [
            ['medicine_name' => 'Amoxicillin 500 Mg Tab', 'principal_name' => 'Sanbe'],
        ],
    ])->assertRedirect(route('proposals.index'))
        ->assertSessionHas('info');

    expect(Proposal::count())->toBe(1)
        ->and(ProposalItem::count())->toBe(1);
});

it('redirects read-only doctor from form to recap and blocks store', function (): void {
    $doctor = Doctor::factory()->create(['name' => 'dr. Tutup Sp.B']);
    $this->actingAsDoctor($doctor, 2026, FormularySessionService::ACCESS_READ_ONLY);

    $this->get(route('proposals.create'))
        ->assertRedirect(route('proposals.index'))
        ->assertSessionHas('info');

    $this->post(route('proposals.store'), [
        'items' => [['medicine_name' => 'Obat A']],
    ])->assertRedirect(route('proposals.index'))
        ->assertSessionHas('error');

    expect(Proposal::count())->toBe(0);
});

it('redirects admin from proposal form to recap and forbids admin from posting proposals', function (): void {
    $this->actingAsAdmin();

    $this->get(route('proposals.create'))
        ->assertRedirect(route('proposals.index'));

    $this->post(route('proposals.store'), [
        'items' => [['medicine_name' => 'Obat A']],
    ])->assertForbidden();
});

it('preserves submitted repeater rows in session old input when validation fails', function (): void {
    $doctor = Doctor::factory()->create();
    $this->actingAsDoctor($doctor, 2026, FormularySessionService::ACCESS_FULL);

    $response = $this->from(route('proposals.create'))->post(route('proposals.store'), [
        'notes' => 'Catatan penting yang harus tetap ada',
        'items' => [
            [
                'medicine_name' => 'Obat Satu 10 Mg',
                'active_ingredient' => 'Bahan Aktif Satu',
                'principal_name' => 'Sanbe',
                'clinical_justification' => 'Alasan klinis obat satu',
            ],
            [
                'medicine_name' => '',
                'principal_name' => 'Kalbe',
                'clinical_justification' => 'Alasan klinis obat dua',
            ],
        ],
    ]);

    $response->assertRedirect(route('proposals.create'))
        ->assertSessionHasErrors(['items.1.medicine_name']);

    $this->followRedirects($response)
        ->assertSee('Obat Satu 10 Mg')
        ->assertSee('Bahan Aktif Satu')
        ->assertSee('Catatan penting yang harus tetap ada')
        ->assertSee('Alasan klinis obat satu');
});

it('validates maximum 2000 characters on notes and clinical justification', function (): void {
    $doctor = Doctor::factory()->create();
    $this->actingAsDoctor($doctor, 2026, FormularySessionService::ACCESS_FULL);

    $longText = str_repeat('a', 2001);

    $this->post(route('proposals.store'), [
        'notes' => $longText,
        'items' => [
            [
                'medicine_name' => 'Obat 10 Mg',
                'principal_name' => 'Sanbe',
                'clinical_justification' => $longText,
            ],
        ],
    ])->assertSessionHasErrors(['notes', 'items.0.clinical_justification']);
});

it('accepts 250 items submitted via items_json beyond the old 50-item limit', function (): void {
    $doctor = Doctor::factory()->create();
    $this->actingAsDoctor($doctor, 2026, FormularySessionService::ACCESS_FULL);

    $items = [];
    for ($i = 1; $i <= 250; $i++) {
        $items[] = [
            'medicine_name' => "Obat Massal {$i} 10 Mg",
            'sik2_medicine_code' => '',
            'active_ingredient' => "Zat {$i}",
            'principal_name' => 'Sanbe',
            'clinical_justification' => '',
        ];
    }

    $this->post(route('proposals.store'), [
        'items_json' => json_encode($items, JSON_THROW_ON_ERROR),
    ])->assertRedirect(route('proposals.index'))
        ->assertSessionHas('submitted_summary');

    expect(Proposal::count())->toBe(1)
        ->and(ProposalItem::count())->toBe(250);
});

it('preserves rows via old items_json when validation fails', function (): void {
    $doctor = Doctor::factory()->create();
    $this->actingAsDoctor($doctor, 2026, FormularySessionService::ACCESS_FULL);

    $items = [
        ['medicine_name' => 'Obat Satu 10 Mg', 'sik2_medicine_code' => '', 'active_ingredient' => 'Bahan Aktif Satu', 'principal_name' => 'Sanbe', 'clinical_justification' => 'Alasan klinis obat satu'],
        ['medicine_name' => '', 'sik2_medicine_code' => '', 'active_ingredient' => '', 'principal_name' => 'Kalbe', 'clinical_justification' => ''],
    ];

    $response = $this->from(route('proposals.create'))->post(route('proposals.store'), [
        'notes' => 'Catatan penting yang harus tetap ada',
        'items_json' => json_encode($items, JSON_THROW_ON_ERROR),
    ]);

    $response->assertRedirect(route('proposals.create'))
        ->assertSessionHasErrors(['items.1.medicine_name']);

    $this->followRedirects($response)
        ->assertSee('Obat Satu 10 Mg')
        ->assertSee('Bahan Aktif Satu')
        ->assertSee('Catatan penting yang harus tetap ada')
        ->assertSee('Alasan klinis obat satu');
});

it('rejects malformed, non-list, and empty items_json', function (string $payload): void {
    $doctor = Doctor::factory()->create();
    $this->actingAsDoctor($doctor, 2026, FormularySessionService::ACCESS_FULL);

    $this->post(route('proposals.store'), ['items_json' => $payload])
        ->assertSessionHasErrors(['items']);

    expect(Proposal::count())->toBe(0);
})->with(['{invalid', '{"medicine_name":"Obat A"}', '[]']);

it('renders draft storage error banner on form and clears draft key on recap after submit', function (): void {
    $doctor = Doctor::factory()->create();
    $this->actingAsDoctor($doctor, 2026, FormularySessionService::ACCESS_FULL);

    $this->get(route('proposals.create'))
        ->assertOk()
        ->assertSee('x-show="draftSaveError"', false);

    $draftKey = "formulary_draft_v2_{$doctor->id}_2026";

    $response = $this->post(route('proposals.store'), [
        'items_json' => json_encode([
            [
                'medicine_name' => 'Obat Uji Draft Purge',
                'sik2_medicine_code' => '',
                'active_ingredient' => '',
                'principal_name' => 'Sanbe',
                'clinical_justification' => '',
            ],
        ], JSON_THROW_ON_ERROR),
    ]);

    $response->assertRedirect(route('proposals.index'));

    $this->followRedirects($response)
        ->assertOk()
        ->assertSee('localStorage.removeItem('.json_encode($draftKey).')', false);
});

it('uses at most 2 medicines queries when storing 250 items via items_json', function (): void {
    $doctor = Doctor::factory()->create();
    $this->actingAsDoctor($doctor, 2026, FormularySessionService::ACCESS_FULL);

    Medicine::factory()->create([
        'sik2_code' => 'BATCH-1',
        'name' => 'Obat Batch 1 10 Mg',
        'active_ingredient' => 'Batch Active 1',
        'base_price' => 15000,
        'purchase_price' => 12000,
        'is_active' => true,
    ]);

    $items = [];
    for ($i = 1; $i <= 250; $i++) {
        $items[] = [
            'medicine_name' => "Obat Batch {$i} 10 Mg",
            'sik2_medicine_code' => $i === 1 ? 'BATCH-1' : '',
            'active_ingredient' => '',
            'principal_name' => 'Sanbe',
            'clinical_justification' => '',
        ];
    }

    DB::flushQueryLog();
    DB::enableQueryLog();

    $this->post(route('proposals.store'), [
        'items_json' => json_encode($items, JSON_THROW_ON_ERROR),
    ])->assertRedirect(route('proposals.index'));

    $medicineQueries = array_filter(
        DB::getQueryLog(),
        fn (array $q): bool => preg_match('/from\s+["`]?medicines["`]?/i', $q['query']) === 1
    );

    expect(count($medicineQueries))->toBeLessThanOrEqual(2)
        ->and(ProposalItem::count())->toBe(250);

    $first = ProposalItem::where('medicine_name', 'Obat Batch 1 10 Mg')->firstOrFail();
    expect($first->sik2_medicine_code)->toBe('BATCH-1')
        ->and((float) $first->base_price)->toBe(15000.0)
        ->and($first->active_ingredient)->toBe('Batch Active 1');
});
