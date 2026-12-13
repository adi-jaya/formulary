<?php

declare(strict_types=1);

use App\Models\Doctor;
use App\Models\Medicine;
use App\Models\Principal;
use App\Services\Sik2SyncService;
use App\Support\PhoneNormalizer;
use App\Support\TextNormalizer;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

uses(RefreshDatabase::class);

function setupDummySik2Connection(): void
{
    config([
        'database.connections.sik2_testing' => [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
            'foreign_key_constraints' => false,
        ],
        'formulary.sik2_connection' => 'sik2_testing',
    ]);

    DB::purge('sik2_testing');
    $schema = Schema::connection('sik2_testing');

    $schema->create('spesialis', function ($table): void {
        $table->string('kd_sps')->primary();
        $table->string('nm_sps');
    });

    $schema->create('dokter', function ($table): void {
        $table->string('kd_dokter')->primary();
        $table->string('nm_dokter');
        $table->string('kd_sps')->nullable();
        $table->string('no_telp')->nullable();
        $table->string('status')->default('1');
    });

    $schema->create('industrifarmasi', function ($table): void {
        $table->string('kode_industri')->primary();
        $table->string('nama_industri');
    });

    $schema->create('databarang', function ($table): void {
        $table->string('kode_brng')->primary();
        $table->string('nama_brng');
        $table->string('letak_barang')->nullable();
        $table->string('kode_industri')->nullable();
        $table->string('kdjns')->nullable();
        $table->decimal('dasar', 15, 2)->default(0);
        $table->decimal('h_beli', 15, 2)->default(0);
        $table->string('status')->default('1');
    });
}

it('normalizes phone numbers to 628xx format and rejects invalid values', function (): void {
    expect(PhoneNormalizer::normalize('081234567890'))->toBe('6281234567890')
        ->and(PhoneNormalizer::normalize('+62 812-3456-7890'))->toBe('6281234567890')
        ->and(PhoneNormalizer::normalize('81234567890'))->toBe('6281234567890')
        ->and(PhoneNormalizer::normalize('-'))->toBeNull()
        ->and(PhoneNormalizer::normalize('08123'))->toBeNull()
        ->and(PhoneNormalizer::normalize(null))->toBeNull()
        ->and(PhoneNormalizer::isValidWhatsappNumber('085706344433'))->toBeTrue()
        ->and(PhoneNormalizer::isValidWhatsappNumber('invalid'))->toBeFalse();
});

it('normalizes active ingredients while filtering storage locations without false positives', function (): void {
    expect(TextNormalizer::normalizeActiveIngredient('Paracetamol 500 mg'))->toBe('Paracetamol 500 mg')
        ->and(TextNormalizer::normalizeActiveIngredient('Ekstrak Daun Jambu Biji'))->toBe('Ekstrak Daun Jambu Biji')
        ->and(TextNormalizer::normalizeActiveIngredient('-'))->toBeNull()
        ->and(TextNormalizer::normalizeActiveIngredient('Gudang Farmasi'))->toBeNull()
        ->and(TextNormalizer::normalizeActiveIngredient('Rak 2 Atas'))->toBeNull()
        ->and(TextNormalizer::normalizeActiveIngredient('Lemari Es'))->toBeNull()
        ->and(TextNormalizer::normalizeActiveIngredient('Etalase Depan'))->toBeNull()
        ->and(TextNormalizer::normalizeActiveIngredient('Implan Ortopedi'))->toBeNull()
        ->and(TextNormalizer::normalizeActiveIngredient('Ruang OK'))->toBeNull();
});

it('synchronizes doctors, principals, and active non-alkes medicines from sik2 to sqlite', function (): void {
    setupDummySik2Connection();
    $sik2 = DB::connection('sik2_testing');

    $sik2->table('spesialis')->insert([
        ['kd_sps' => 'ANA', 'nm_sps' => 'Spesialis Anak'],
        ['kd_sps' => '-', 'nm_sps' => '-'],
    ]);

    $sik2->table('dokter')->insert([
        ['kd_dokter' => 'D001', 'nm_dokter' => 'dr.  Aisyah   Sp.A', 'kd_sps' => 'ANA', 'no_telp' => '081234567890', 'status' => '1'],
        ['kd_dokter' => 'D002', 'nm_dokter' => 'dr. Umum', 'kd_sps' => '-', 'no_telp' => '-', 'status' => '1'],
        ['kd_dokter' => 'D003', 'nm_dokter' => 'dr. Nonaktif', 'kd_sps' => 'ANA', 'no_telp' => '081111111111', 'status' => '0'],
    ]);

    $sik2->table('industrifarmasi')->insert([
        ['kode_industri' => '-', 'nama_industri' => '-'],
        ['kode_industri' => 'P001', 'nama_industri' => 'PT.  Sanbe Farma'],
        ['kode_industri' => 'P002', 'nama_industri' => 'Kalbe Farma'],
    ]);

    $sik2->table('databarang')->insert([
        [
            'kode_brng' => 'OB001',
            'nama_brng' => 'Paracetamol   500 Mg Tab',
            'letak_barang' => 'Paracetamol',
            'kode_industri' => 'P001',
            'kdjns' => 'OB01',
            'dasar' => 1200.50,
            'h_beli' => 1350.00,
            'status' => '1',
        ],
        [
            'kode_brng' => 'OB002',
            'nama_brng' => 'Ekstrak Herbal Cap',
            'letak_barang' => 'Ekstrak Curcuma',
            'kode_industri' => 'P002',
            'kdjns' => 'OB01',
            'dasar' => 2500.00,
            'h_beli' => 2750.00,
            'status' => '1',
        ],
        [
            'kode_brng' => 'OB003',
            'nama_brng' => 'Amoxicillin 500 Mg',
            'letak_barang' => 'Gudang Farmasi',
            'kode_industri' => 'P002',
            'kdjns' => 'OB01',
            'dasar' => 1500.00,
            'h_beli' => 1650.00,
            'status' => '1',
        ],
        [
            'kode_brng' => 'ALK01',
            'nama_brng' => 'Spuit 3cc',
            'letak_barang' => 'Rak 1',
            'kode_industri' => '-',
            'kdjns' => 'JB03',
            'dasar' => 1000.00,
            'h_beli' => 1100.00,
            'status' => '1',
        ],
        [
            'kode_brng' => 'OB999',
            'nama_brng' => 'Obat Nonaktif',
            'letak_barang' => 'Zat X',
            'kode_industri' => 'P001',
            'kdjns' => 'OB01',
            'dasar' => 500.00,
            'h_beli' => 600.00,
            'status' => '0',
        ],
    ]);

    // Pre-existing SQLite records that are no longer active in sik2
    Doctor::factory()->create(['sik2_code' => 'D_OLD', 'is_active' => true]);
    Medicine::factory()->create(['sik2_code' => 'OB_OLD', 'is_active' => true]);

    $result = app(Sik2SyncService::class)->syncAll();

    expect($result['doctors'])->toBe(2)
        ->and($result['principals'])->toBe(2)
        ->and($result['medicines'])->toBe(3);

    $d1 = Doctor::where('sik2_code', 'D001')->first();
    $d2 = Doctor::where('sik2_code', 'D002')->first();
    expect($d1->name)->toBe('dr. Aisyah Sp.A')
        ->and($d1->specialty)->toBe('Spesialis Anak')
        ->and($d1->phone)->toBe('6281234567890')
        ->and($d2->specialty)->toBeNull()
        ->and($d2->phone)->toBeNull()
        ->and(Doctor::where('sik2_code', 'D_OLD')->value('is_active'))->toBeFalse()
        ->and(Doctor::where('sik2_code', 'D003')->exists())->toBeFalse();

    expect(Principal::pluck('name')->sort()->values()->all())->toBe(['Kalbe Farma', 'Sanbe']);

    $ob1 = Medicine::where('sik2_code', 'OB001')->first();
    $ob2 = Medicine::where('sik2_code', 'OB002')->first();
    $ob3 = Medicine::where('sik2_code', 'OB003')->first();
    expect($ob1->name)->toBe('Paracetamol 500 Mg Tab')
        ->and($ob1->active_ingredient)->toBe('Paracetamol')
        ->and($ob1->principal_name)->toBe('Sanbe')
        ->and((float) $ob1->base_price)->toBe(1200.5)
        ->and((float) $ob1->purchase_price)->toBe(1350.0)
        ->and($ob2->active_ingredient)->toBe('Ekstrak Curcuma')
        ->and($ob3->active_ingredient)->toBeNull()
        ->and(Medicine::where('sik2_code', 'ALK01')->exists())->toBeFalse()
        ->and(Medicine::where('sik2_code', 'OB999')->exists())->toBeFalse()
        ->and(Medicine::where('sik2_code', 'OB_OLD')->value('is_active'))->toBeFalse();
});

it('preserves existing sqlite data and throws RuntimeException when sik2 connection fails', function (): void {
    Doctor::factory()->create(['sik2_code' => 'D_KEEP', 'name' => 'dr. Tetap Ada', 'is_active' => true]);

    config([
        'database.connections.sik2_broken' => [
            'driver' => 'mysql',
            'host' => '127.0.0.1',
            'port' => '33069',
            'database' => 'nonexistent_db',
            'username' => 'invalid',
            'password' => 'invalid',
        ],
        'formulary.sik2_connection' => 'sik2_broken',
    ]);
    DB::purge('sik2_broken');

    expect(fn () => app(Sik2SyncService::class)->syncAll())
        ->toThrow(RuntimeException::class);

    expect(Doctor::where('sik2_code', 'D_KEEP')->where('is_active', true)->exists())->toBeTrue();
});

it('runs formulary:sync-sik2 artisan command with --only and error handling', function (): void {
    setupDummySik2Connection();
    $sik2 = DB::connection('sik2_testing');
    $sik2->table('dokter')->insert([
        ['kd_dokter' => 'D010', 'nm_dokter' => 'dr. Test Command', 'kd_sps' => null, 'no_telp' => '081234567890', 'status' => '1'],
    ]);

    $this->artisan('formulary:sync-sik2', ['--only' => 'doctors'])
        ->expectsOutputToContain('Sinkronisasi dokter berhasil: 1 dokter aktif.')
        ->assertSuccessful();

    $this->artisan('formulary:sync-sik2', ['--only' => 'invalid'])
        ->expectsOutputToContain('Opsi --only tidak valid')
        ->assertFailed();
});

it('registers formulary:backup and formulary:sync-sik2 in console schedule', function (): void {
    $schedule = app(Schedule::class);
    $events = collect($schedule->events());

    $backupEvent = $events->first(fn ($event) => str_contains((string) $event->command, 'formulary:backup'));
    $syncEvent = $events->first(fn ($event) => str_contains((string) $event->command, 'formulary:sync-sik2'));

    expect($backupEvent)->not->toBeNull()
        ->and($backupEvent->expression)->toBe('0 2 * * *')
        ->and($backupEvent->runInBackground)->toBeTrue()
        ->and($syncEvent)->not->toBeNull()
        ->and($syncEvent->expression)->toBe('0 6,18 * * *')
        ->and($syncEvent->runInBackground)->toBeTrue();
});
