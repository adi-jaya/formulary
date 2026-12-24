<?php

declare(strict_types=1);

use App\Models\Medicine;
use App\Services\MedicineSnapshotResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

it('returns empty array with zero queries for empty input', function (): void {
    $resolver = app(MedicineSnapshotResolver::class);

    DB::flushQueryLog();
    DB::enableQueryLog();

    $result = $resolver->resolveMany([]);

    expect($result)->toBe([])
        ->and(DB::getQueryLog())->toHaveCount(0);
});

it('matches resolve() output identically across code, mismatch fallback, active preference, and unknown cases', function (): void {
    Medicine::factory()->create([
        'sik2_code' => 'CODE-001',
        'name' => 'Alpha 100 Mg Tab',
        'active_ingredient' => 'Alpha Acid',
        'base_price' => 10000,
        'purchase_price' => 7500,
        'is_active' => true,
    ]);

    Medicine::factory()->create([
        'sik2_code' => 'CODE-OLD',
        'name' => 'Beta 200 Mg Cap',
        'active_ingredient' => 'Beta Old',
        'base_price' => 5000,
        'purchase_price' => 3000,
        'is_active' => false,
    ]);

    Medicine::factory()->create([
        'sik2_code' => 'CODE-NEW',
        'name' => 'Beta 200 Mg Cap',
        'active_ingredient' => 'Beta Active',
        'base_price' => 8000,
        'purchase_price' => 6000,
        'is_active' => true,
    ]);

    $inputs = [
        // Matching sik2_code + name
        ['sik2_medicine_code' => ' CODE-001 ', 'medicine_name' => 'Alpha   100 Mg Tab'],
        // Mismatched sik2_code -> falls back to name (prefers active)
        ['sik2_medicine_code' => 'CODE-001', 'medicine_name' => 'beta 200 mg cap'],
        // Name only (case-insensitive & extra whitespace) -> prefers active
        ['sik2_medicine_code' => null, 'medicine_name' => '  BETA   200 MG CAP '],
        // Unknown medicine
        ['sik2_medicine_code' => 'NO-SUCH', 'medicine_name' => 'Obat Baru Fiktif'],
    ];

    $resolver = app(MedicineSnapshotResolver::class);
    $batch = $resolver->resolveMany($inputs);

    expect($batch)->toHaveCount(count($inputs));

    foreach ($inputs as $index => $input) {
        $single = $resolver->resolve($input['sik2_medicine_code'], $input['medicine_name']);
        expect($batch[$index])->toBe($single);
    }

    expect($batch[0]['sik2_medicine_code'])->toBe('CODE-001')
        ->and($batch[1]['sik2_medicine_code'])->toBe('CODE-NEW')
        ->and($batch[2]['sik2_medicine_code'])->toBe('CODE-NEW')
        ->and($batch[3]['sik2_medicine_code'])->toBeNull();
});

it('resolves 250 mixed items in at most 2 database queries', function (): void {
    $seeded = [];
    for ($i = 1; $i <= 200; $i++) {
        $seeded[] = Medicine::factory()->create([
            'sik2_code' => "SIM-{$i}",
            'name' => "Simrs Obat {$i} Mg",
            'active_ingredient' => "Zat {$i}",
            'base_price' => 1000 + $i,
            'purchase_price' => 500 + $i,
            'is_active' => true,
        ]);
    }

    $inputs = [];
    // 100 matched by code
    for ($i = 0; $i < 100; $i++) {
        $inputs[] = [
            'sik2_medicine_code' => $seeded[$i]->sik2_code,
            'medicine_name' => $seeded[$i]->name,
        ];
    }
    // 100 matched by name only
    for ($i = 100; $i < 200; $i++) {
        $inputs[] = [
            'sik2_medicine_code' => null,
            'medicine_name' => strtolower($seeded[$i]->name),
        ];
    }
    // 50 unknown
    for ($i = 1; $i <= 50; $i++) {
        $inputs[] = [
            'sik2_medicine_code' => null,
            'medicine_name' => "Obat Tidak Ada {$i}",
        ];
    }

    $resolver = app(MedicineSnapshotResolver::class);

    DB::flushQueryLog();
    DB::enableQueryLog();

    $results = $resolver->resolveMany($inputs);
    $queries = DB::getQueryLog();

    expect($queries)->toHaveCount(2)
        ->and($results)->toHaveCount(250)
        ->and($results[0]['sik2_medicine_code'])->toBe('SIM-1')
        ->and((float) $results[0]['base_price'])->toBe(1001.0)
        ->and($results[100]['sik2_medicine_code'])->toBe('SIM-101')
        ->and((float) $results[100]['purchase_price'])->toBe(601.0)
        ->and($results[249]['sik2_medicine_code'])->toBeNull();
});
