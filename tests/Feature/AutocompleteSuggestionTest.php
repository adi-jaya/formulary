<?php

declare(strict_types=1);

use App\Models\Doctor;
use App\Models\Medicine;
use App\Models\Principal;
use App\Models\Proposal;
use App\Services\AutocompleteService;
use App\Services\FormularySessionService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->actingAsAdmin();
});

it('returns medicines from synced catalog and proposal history with anonymous already_proposed flag', function (): void {
    $doctorA = Doctor::factory()->create(['name' => 'dr. Aisyah Sp.A']);
    $doctorB = Doctor::factory()->create(['name' => 'dr. Budi Sp.PD']);

    Medicine::factory()->create([
        'sik2_code' => 'OB001',
        'name' => 'Diarvit 100 Mg Tab',
        'active_ingredient' => 'Attapulgite',
        'principal_name' => 'Novell',
        'is_active' => true,
    ]);

    $proposal = Proposal::create([
        'doctor_id' => $doctorA->id,
        'doctor_name' => $doctorA->name,
        'proposal_date' => '2026-11-03',
        'period_year' => 2026,
    ]);
    $proposal->items()->createMany([
        ['medicine_name' => 'diarvit 100 mg tab', 'principal_name' => 'Novell'],
        ['medicine_name' => 'Precedex 200 Mcg Inj', 'active_ingredient' => 'Dexmedetomidine', 'principal_name' => 'Pfizer'],
    ]);

    $medResponse = $this->actingAsDoctor($doctorB, 2026)
        ->getJson(route('suggestions.medicines', ['q' => 'diarvit']))
        ->assertOk();

    expect($medResponse->json('data'))->toHaveCount(1)
        ->and($medResponse->json('data.0'))->toBe([
            'medicine_name' => 'Diarvit 100 Mg Tab',
            'active_ingredient' => 'Attapulgite',
            'principal_name' => 'Novell',
            'sik2_medicine_code' => 'OB001',
            'in_simrs' => true,
            'already_proposed' => true,
        ])
        ->and($medResponse->json('data.0'))->not->toHaveKey('doctor_name');

    // Excluding doctorA's own proposal means already_proposed is false for doctorA
    $selfResponse = $this->actingAsDoctor($doctorA, 2026)
        ->getJson(route('suggestions.medicines', ['q' => 'precedex']))
        ->assertOk();

    expect($selfResponse->json('data.0'))->toBe([
        'medicine_name' => 'Precedex 200 Mcg Inj',
        'active_ingredient' => 'Dexmedetomidine',
        'principal_name' => 'Pfizer',
        'sik2_medicine_code' => null,
        'in_simrs' => false,
        'already_proposed' => false,
    ]);
});

it('returns distinct non-empty principals from synced principals and proposals with prefix priority', function (): void {
    Principal::factory()->create(['sik2_code' => 'P001', 'name' => 'Sanbe']);

    $proposal = Proposal::create([
        'doctor_name' => 'dr. Budi Sp.An',
        'proposal_date' => '2026-11-03',
        'period_year' => 2026,
    ]);
    $proposal->items()->createMany([
        ['medicine_name' => 'Obat C', 'principal_name' => 'sanbe'],
        ['medicine_name' => 'Obat D', 'principal_name' => 'Kalbe Farma'],
        ['medicine_name' => 'Obat E', 'principal_name' => null],
    ]);

    $response = $this->getJson(route('suggestions.principals', ['q' => 'sa']))->assertOk();

    expect($response->json('data'))->toBe(['Sanbe']);
});

it('bounds principal suggestions to limit parameter and queries distinct values', function (): void {
    $proposal = Proposal::create([
        'doctor_name' => 'dr. Budi Sp.An',
        'proposal_date' => '2026-11-03',
        'period_year' => 2026,
    ]);

    for ($i = 1; $i <= 25; $i++) {
        $proposal->items()->create([
            'medicine_name' => "Medicine {$i}",
            'principal_name' => 'Principal '.str_pad((string) $i, 2, '0', STR_PAD_LEFT),
        ]);
    }

    $service = app(AutocompleteService::class);
    $suggestions = $service->suggestPrincipals('', limit: 10);

    expect($suggestions)->toHaveCount(10);
});

it('returns active doctors matching query by name or specialty and empty array on blank query', function (): void {
    Doctor::factory()->create(['name' => 'dr. Ahmad Nadhir Sp.U', 'specialty' => 'Urologi', 'is_active' => true]);
    Doctor::factory()->create(['name' => 'dr. Delfia Sp.A', 'specialty' => 'Anak', 'is_active' => true]);
    Doctor::factory()->create(['name' => 'dr. Ahmad Nonaktif', 'specialty' => 'Urologi', 'is_active' => false]);

    $this->getJson(route('suggestions.doctors'))->assertOk()->assertExactJson(['data' => []]);
    $this->getJson(route('suggestions.doctors', ['q' => '   ']))->assertOk()->assertExactJson(['data' => []]);

    $byName = $this->getJson(route('suggestions.doctors', ['q' => 'ahmad']))->assertOk();
    expect($byName->json('data'))->toHaveCount(1)
        ->and($byName->json('data.0.name'))->toBe('dr. Ahmad Nadhir Sp.U');

    $bySpecialty = $this->getJson(route('suggestions.doctors', ['q' => 'anak']))->assertOk();
    expect($bySpecialty->json('data'))->toHaveCount(1)
        ->and($bySpecialty->json('data.0.name'))->toBe('dr. Delfia Sp.A');
});

it('enforces role and period restrictions on suggestion endpoints', function (): void {
    $doctorA = Doctor::factory()->create(['name' => 'dr. Akses Sp.PD', 'is_active' => true]);
    $doctorB = Doctor::factory()->create(['name' => 'dr. Lain Sp.A', 'is_active' => true]);

    Medicine::factory()->create([
        'sik2_code' => 'MED-2025',
        'name' => 'Obat Tahun 2025',
        'is_active' => true,
    ]);

    $proposal2025 = Proposal::create([
        'doctor_id' => $doctorB->id,
        'doctor_name' => $doctorB->name,
        'proposal_date' => '2025-11-01',
        'period_year' => 2025,
    ]);
    $proposal2025->items()->create(['medicine_name' => 'Obat Tahun 2025']);

    // Read-only doctor is forbidden from all suggestion endpoints
    $this->actingAsDoctor($doctorA, 2026, FormularySessionService::ACCESS_READ_ONLY);
    $this->getJson(route('suggestions.doctors', ['q' => 'akses']))->assertForbidden();
    $this->getJson(route('suggestions.medicines', ['q' => 'Obat']))->assertForbidden();
    $this->getJson(route('suggestions.principals', ['q' => 'a']))->assertForbidden();

    // Full-access doctor cannot access doctors endpoint and cannot spoof ?period_year=2025
    $this->actingAsDoctor($doctorA, 2026, FormularySessionService::ACCESS_FULL);
    $this->getJson(route('suggestions.doctors', ['q' => 'akses']))->assertForbidden();

    $medResp = $this->getJson(route('suggestions.medicines', [
        'q' => 'Obat Tahun 2025',
        'period_year' => 2025,
    ]))->assertOk();

    expect($medResp->json('data.0.already_proposed'))->toBeFalse();
});
