<?php

declare(strict_types=1);

use App\Models\Doctor;
use App\Models\DoctorPasscode;
use App\Models\FormularyPeriod;
use App\Models\Medicine;
use App\Models\Principal;
use App\Models\Proposal;
use App\Models\ProposalItem;
use App\Models\ReferenceMedicine;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

uses(RefreshDatabase::class);

it('configures sqlite connection defaults for wal, busy_timeout 5000, and foreign keys', function (): void {
    expect(config('database.connections.sqlite.busy_timeout'))->toBe(5000)
        ->and(config('database.connections.sqlite.journal_mode'))->toBe('WAL')
        ->and(config('database.connections.sqlite.synchronous'))->toBe('NORMAL')
        ->and(config('database.connections.sqlite.foreign_key_constraints'))->toBeTrue()
        ->and(config('app.timezone'))->toBe('Asia/Jakarta');
});

it('persists proposals with items and cascades on delete', function (): void {
    $proposal = Proposal::create([
        'doctor_name' => 'dr. Ahmad Nadhir Sp. U. M. Ked. Klin',
        'proposal_date' => '2026-11-03',
        'period_year' => 2026,
        'notes' => 'Catatan dokter pengusul',
    ]);

    $proposal->items()->createMany([
        [
            'medicine_name' => 'Diarvit 100 Mg Tab',
            'principal_name' => 'Novell',
            'clinical_justification' => 'Alasan klinis justifikasi pengusulan',
        ],
        [
            'medicine_name' => 'Paracetamol Drop',
            'principal_name' => null,
            'clinical_justification' => null,
        ],
    ]);

    ReferenceMedicine::create([
        'medicine_name' => 'Diarvit 100 Mg Tab',
        'principal_name' => 'Novell',
    ]);

    expect($proposal->items)->toHaveCount(2)
        ->and($proposal->notes)->toBe('Catatan dokter pengusul')
        ->and($proposal->items->first()->clinical_justification)->toBe('Alasan klinis justifikasi pengusulan')
        ->and($proposal->items->first()->proposal->is($proposal))->toBeTrue();

    $proposal->delete();

    expect(ProposalItem::count())->toBe(0)
        ->and(ReferenceMedicine::count())->toBe(1);
});

it('has indexes on proposals table for doctor_name and composite period_year proposal_date', function (): void {
    $this->artisan('migrate')->assertSuccessful();

    $indices = collect(DB::select("PRAGMA index_list('proposals')"))->pluck('name');

    expect($indices->some(fn ($name) => str_contains((string) $name, 'doctor_name')))->toBeTrue()
        ->and($indices->some(fn ($name) => str_contains((string) $name, 'period_year')))->toBeTrue();
});

it('has review columns on proposal_items table with default pending status', function (): void {
    $proposal = Proposal::create([
        'doctor_name' => 'dr. Fatimah Sp.A',
        'proposal_date' => '2026-11-17',
        'period_year' => 2026,
    ]);

    $item = $proposal->items()->create([
        'medicine_name' => 'Amoxicillin Sirup',
    ]);

    expect($item->fresh()->review_status)->toBe('pending')
        ->and($item->fresh()->review_notes)->toBeNull()
        ->and($item->fresh()->reviewed_at)->toBeNull()
        ->and($item->fresh()->reviewer_name)->toBeNull();
});

it('configures sik2 read-only connection and formulary v2 settings', function (): void {
    expect(config('database.connections.sik2.driver'))->toBe('mysql')
        ->and(config('database.connections.sik2.strict'))->toBeFalse()
        ->and(config('formulary.sik2_connection'))->toBe('sik2')
        ->and(config('formulary.excluded_medicine_type_codes'))
        ->toBe(['JB03', 'JB04', 'J020', 'J019', 'J018', 'JB05'])
        ->and(config('formulary'))->toHaveKey('admin_passcode');
});

it('creates v2 tables, columns, models, and factories cleanly', function (): void {
    foreach (['doctors', 'principals', 'medicines', 'formulary_periods', 'doctor_passcodes'] as $table) {
        expect(Schema::hasTable($table))->toBeTrue();
    }

    expect(Schema::hasColumns('proposals', ['doctor_id', 'period_month']))->toBeTrue()
        ->and(Schema::hasColumns('proposal_items', [
            'sik2_medicine_code',
            'active_ingredient',
            'base_price',
            'purchase_price',
            'apol_price',
            'principle_offer_price',
            'vendor_notes',
        ]))->toBeTrue();

    $doctor = Doctor::factory()->create();
    $principal = Principal::factory()->create();
    $medicine = Medicine::factory()->create();
    $period = FormularyPeriod::factory()->create(['period_year' => 2026, 'open_month' => 11]);
    $passcode = DoctorPasscode::factory()->create([
        'doctor_id' => $doctor->id,
        'period_year' => 2026,
        'open_month' => 11,
    ]);

    $proposal = Proposal::factory()->create([
        'doctor_id' => $doctor->id,
        'doctor_name' => $doctor->name,
        'period_year' => 2026,
        'period_month' => 11,
    ]);

    $item = ProposalItem::factory()->create([
        'proposal_id' => $proposal->id,
        'sik2_medicine_code' => $medicine->sik2_code,
        'medicine_name' => $medicine->name,
        'active_ingredient' => 'Paracetamol',
        'base_price' => 1200.50,
        'purchase_price' => 1350.00,
        'apol_price' => 1400.00,
        'principle_offer_price' => 1250.00,
        'vendor_notes' => 'Mohon diskon volume',
    ]);

    expect($doctor->passcodes)->toHaveCount(1)
        ->and($doctor->proposals)->toHaveCount(1)
        ->and($passcode->doctor->is($doctor))->toBeTrue()
        ->and($proposal->doctor->is($doctor))->toBeTrue()
        ->and($principal->exists)->toBeTrue()
        ->and($period->exists)->toBeTrue()
        ->and($item->fresh()->sik2_medicine_code)->toBe($medicine->sik2_code)
        ->and($item->fresh()->vendor_notes)->toBe('Mohon diskon volume');
});

it('enforces unique proposal per doctor per period_year while allowing multiple null doctor_id rows', function (): void {
    $doctor = Doctor::factory()->create();

    Proposal::factory()->create([
        'doctor_id' => $doctor->id,
        'period_year' => 2026,
    ]);

    expect(fn () => Proposal::factory()->create([
        'doctor_id' => $doctor->id,
        'period_year' => 2026,
    ]))->toThrow(QueryException::class);

    Proposal::factory()->count(2)->create([
        'doctor_id' => null,
        'period_year' => 2026,
    ]);

    expect(Proposal::whereNull('doctor_id')->count())->toBe(2);
});

it('migrates legacy review_status values to v2 Indonesian statuses', function (): void {
    $migration = require database_path('migrations/2026_12_11_000003_add_v2_columns_to_proposals_and_items_tables.php');
    $migration->down();

    $proposalId = DB::table('proposals')->insertGetId([
        'doctor_name' => 'dr. Legacy',
        'proposal_date' => '2026-11-01',
        'period_year' => 2026,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $insertItem = fn (string $status): int => DB::table('proposal_items')->insertGetId([
        'proposal_id' => $proposalId,
        'medicine_name' => 'Obat '.$status,
        'review_status' => $status,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $approvedId = $insertItem('approved');
    $substitutedId = $insertItem('substituted');
    $rejectedId = $insertItem('rejected');
    $pendingId = $insertItem('pending');

    $migration->up();

    expect(ProposalItem::find($approvedId)?->review_status)->toBe(ProposalItem::STATUS_DISETUJUI)
        ->and(ProposalItem::find($substitutedId)?->review_status)->toBe(ProposalItem::STATUS_DIPERTIMBANGKAN)
        ->and(ProposalItem::find($rejectedId)?->review_status)->toBe(ProposalItem::STATUS_DITOLAK)
        ->and(ProposalItem::find($pendingId)?->review_status)->toBe(ProposalItem::STATUS_PENDING);
});
