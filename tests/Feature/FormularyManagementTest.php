<?php

declare(strict_types=1);

use App\Models\Doctor;
use App\Models\DoctorPasscode;
use App\Models\FormularyPeriod;
use App\Models\Proposal;
use App\Services\PasscodeService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

uses(RefreshDatabase::class);

it('redirects guests to gate and forbids doctors from accessing management routes', function (): void {
    $doctor = Doctor::factory()->create();

    $this->get(route('management.index'))->assertRedirect(route('auth.gate'));

    $this->actingAsDoctor($doctor)
        ->get(route('management.index'))
        ->assertForbidden();

    $this->actingAsDoctor($doctor)
        ->put(route('management.period.update'), [
            'period_year' => 2026,
            'open_starts_at' => '2026-11-01',
            'open_ends_at' => '2026-11-30',
            'is_open' => true,
        ])
        ->assertForbidden();

    $this->actingAsDoctor($doctor)
        ->post(route('management.passcodes.generate-all'), ['period_year' => 2026])
        ->assertForbidden();

    $this->actingAsDoctor($doctor)
        ->post(route('management.passcodes.regenerate', $doctor), ['period_year' => 2026])
        ->assertForbidden();

    $this->actingAsDoctor($doctor)
        ->post(route('management.sync-sik2'))
        ->assertForbidden();
});

it('allows admin to view management page and update formulary period date range without regenerating passcodes', function (): void {
    $doctor = Doctor::factory()->create();
    $passcode = DoctorPasscode::factory()->create([
        'doctor_id' => $doctor->id,
        'period_year' => 2027,
        'open_month' => 1,
        'wa_sent_at' => now(),
        'wa_sent_method' => DoctorPasscode::WA_METHOD_WA_ME,
    ]);
    $originalHash = $passcode->passcode_hash;
    $originalWaSentAt = $passcode->wa_sent_at?->toIso8601String();

    $this->actingAsAdmin('apt. Siti Rahma')
        ->put(route('management.period.update'), [
            'period_year' => 2027,
            'open_starts_at' => '2026-12-15',
            'open_ends_at' => '2026-12-31',
            'is_open' => '1',
        ])
        ->assertRedirect(route('management.index', ['year' => 2027]));

    $period = FormularyPeriod::where('period_year', 2027)->first();
    $freshPasscode = $passcode->fresh();
    expect($period)->not->toBeNull()
        ->and($period->open_month)->toBe(12)
        ->and($period->effectiveStartDate()->toDateString())->toBe('2026-12-15')
        ->and($period->effectiveEndDate()->toDateString())->toBe('2026-12-31')
        ->and($period->is_open)->toBeTrue()
        ->and($period->updated_by)->toBe('apt. Siti Rahma')
        ->and($freshPasscode->open_month)->toBe(12)
        ->and($freshPasscode->passcode_hash)->toBe($originalHash)
        ->and($freshPasscode->wa_sent_at?->toIso8601String())->toBe($originalWaSentAt);
});

it('validates date range bounds when updating formulary period', function (): void {
    $this->actingAsAdmin()
        ->putJson(route('management.period.update'), [
            'period_year' => 2027,
            'open_starts_at' => '2026-12-20',
            'open_ends_at' => '2026-12-15',
            'is_open' => 1,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['open_ends_at']);

    $this->actingAsAdmin()
        ->putJson(route('management.period.update'), [
            'period_year' => 2027,
            'open_starts_at' => '2027-12-01',
            'open_ends_at' => '2028-01-05',
            'is_open' => 1,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['open_ends_at']);
});

it('generates passcodes only for active doctors without one in the target period', function (): void {
    FormularyPeriod::factory()->create([
        'period_year' => 2026,
        'open_month' => 11,
        'is_open' => true,
    ]);

    $docWithExisting = Doctor::factory()->create(['is_active' => true]);
    $docWithout = Doctor::factory()->create(['is_active' => true]);
    $docInactive = Doctor::factory()->create(['is_active' => false]);

    $existingPasscode = DoctorPasscode::factory()->create([
        'doctor_id' => $docWithExisting->id,
        'period_year' => 2026,
        'open_month' => 11,
    ]);
    $oldHash = $existingPasscode->passcode_hash;

    $this->actingAsAdmin()
        ->post(route('management.passcodes.generate-all'), ['period_year' => 2026])
        ->assertRedirect(route('management.index', ['year' => 2026]))
        ->assertSessionHas('status', 'Berhasil membuat 1 passcode baru (1 dokter sudah memiliki passcode).');

    expect($existingPasscode->fresh()->passcode_hash)->toBe($oldHash)
        ->and(DoctorPasscode::where('doctor_id', $docWithout->id)->where('period_year', 2026)->exists())->toBeTrue()
        ->and(DoctorPasscode::where('doctor_id', $docInactive->id)->exists())->toBeFalse();
});

it('regenerates a different passcode for a doctor and invalidates the old passcode', function (): void {
    FormularyPeriod::factory()->create([
        'period_year' => 2026,
        'open_month' => 11,
        'is_open' => true,
    ]);

    $doctor = Doctor::factory()->create(['is_active' => true]);
    $service = app(PasscodeService::class);
    $service->generateForAllActiveDoctors(2026, 11);

    $passcode = DoctorPasscode::where('doctor_id', $doctor->id)->where('period_year', 2026)->firstOrFail();
    $oldCode = $service->decryptCode($passcode);

    $this->actingAsAdmin()
        ->post(route('management.passcodes.regenerate', $doctor), ['period_year' => 2026])
        ->assertRedirect(route('management.index', ['year' => 2026]));

    $newCode = $service->decryptCode($passcode->fresh());
    expect($newCode)->not->toBe($oldCode)
        ->and(strlen($newCode))->toBe(6);

    Carbon::setTestNow(Carbon::create(2026, 11, 10, 10, 0, 0, 'Asia/Jakarta'));
    expect($service->verify($oldCode)['status'])->toBe('invalid')
        ->and($service->verify($newCode)['status'])->toBe('doctor_full');
    Carbon::setTestNow();
});

it('filters doctors by search and passcode/submission status and renders safe wa links', function (): void {
    FormularyPeriod::factory()->create([
        'period_year' => 2026,
        'open_month' => 11,
        'is_open' => true,
    ]);

    $docSubmitted = Doctor::factory()->create([
        'name' => 'dr. Ahmad Nadhir Sp.U',
        'specialty' => 'Urologi',
        'phone' => '085706344433',
    ]);
    $docNoPhone = Doctor::factory()->create([
        'name' => 'dr. Delfia Sp.A',
        'specialty' => 'Anak',
        'phone' => null,
    ]);
    $docNoPasscode = Doctor::factory()->create([
        'name' => 'dr. Belum Passcode',
        'specialty' => 'Bedah',
    ]);

    $service = app(PasscodeService::class);
    $service->regenerateForDoctor($docSubmitted, 2026, 11);
    $service->regenerateForDoctor($docNoPhone, 2026, 11);

    $proposal = Proposal::factory()->create([
        'doctor_id' => $docSubmitted->id,
        'doctor_name' => $docSubmitted->name,
        'period_year' => 2026,
        'period_month' => 11,
    ]);
    $proposal->items()->create(['medicine_name' => 'Paracetamol 500mg']);

    $respSubmitted = $this->actingAsAdmin()
        ->get(route('management.index', ['year' => 2026, 'status' => 'submitted']))
        ->assertOk();

    $respSubmitted->assertSee('dr. Ahmad Nadhir Sp.U')
        ->assertSee('Sudah Mengisi — 1 obat')
        ->assertSee('https://wa.me/6285706344433?text=')
        ->assertDontSee('dr. Delfia Sp.A')
        ->assertDontSee('dr. Belum Passcode');

    $respNoPasscode = $this->actingAsAdmin()
        ->get(route('management.index', ['year' => 2026, 'status' => 'no_passcode']))
        ->assertOk();

    $respNoPasscode->assertSee('dr. Belum Passcode')
        ->assertDontSee('dr. Ahmad Nadhir Sp.U');

    $respSearch = $this->actingAsAdmin()
        ->get(route('management.index', ['year' => 2026, 'search' => 'Anak']))
        ->assertOk();

    $respSearch->assertSee('dr. Delfia Sp.A')
        ->assertSee('Nomor telepon dokter belum tersedia / tidak valid')
        ->assertDontSee('dr. Ahmad Nadhir Sp.U');
});

it('handles manual sik2 sync from management page on success and failure', function (): void {
    config([
        'database.connections.sik2_mgmt_test' => [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
            'foreign_key_constraints' => false,
        ],
        'formulary.sik2_connection' => 'sik2_mgmt_test',
    ]);
    DB::purge('sik2_mgmt_test');

    $schema = Schema::connection('sik2_mgmt_test');
    $schema->create('spesialis', fn ($t) => $t->string('kd_sps')->primary() && $t->string('nm_sps'));
    $schema->create('dokter', function ($t): void {
        $t->string('kd_dokter')->primary();
        $t->string('nm_dokter');
        $t->string('kd_sps')->nullable();
        $t->string('no_telp')->nullable();
        $t->string('status')->default('1');
    });
    $schema->create('industrifarmasi', function ($t): void {
        $t->string('kode_industri')->primary();
        $t->string('nama_industri');
    });
    $schema->create('databarang', function ($t): void {
        $t->string('kode_brng')->primary();
        $t->string('nama_brng');
        $t->string('letak_barang')->nullable();
        $t->string('kode_industri')->nullable();
        $t->string('kdjns')->nullable();
        $t->decimal('dasar', 15, 2)->default(0);
        $t->decimal('h_beli', 15, 2)->default(0);
        $t->string('status')->default('1');
    });

    DB::connection('sik2_mgmt_test')->table('dokter')->insert([
        'kd_dokter' => 'D900',
        'nm_dokter' => 'dr. Sync Mgmt',
        'status' => '1',
    ]);

    $this->actingAsAdmin()
        ->post(route('management.sync-sik2'), ['period_year' => 2026])
        ->assertRedirect(route('management.index', ['year' => 2026]))
        ->assertSessionHas('status', 'Sinkronisasi SIMRS berhasil: 1 dokter, 0 principle, dan 0 obat aktif.');

    // Failure path
    config([
        'database.connections.sik2_broken_mgmt' => [
            'driver' => 'mysql',
            'host' => '127.0.0.1',
            'port' => '33069',
            'database' => 'nonexistent',
            'username' => 'x',
            'password' => 'x',
        ],
        'formulary.sik2_connection' => 'sik2_broken_mgmt',
    ]);
    DB::purge('sik2_broken_mgmt');

    $this->actingAsAdmin()
        ->post(route('management.sync-sik2'), ['period_year' => 2026])
        ->assertRedirect(route('management.index', ['year' => 2026]))
        ->assertSessionHas('error');
});

it('renders switch toggle and schedule save button and updates period via ajax json without page refresh', function (): void {
    $doctor = Doctor::factory()->create();
    $passcode = DoctorPasscode::factory()->create([
        'doctor_id' => $doctor->id,
        'period_year' => 2026,
        'open_month' => 10,
    ]);

    $this->actingAsAdmin('apt. Siti Rahma')
        ->get(route('management.index', ['year' => 2026]))
        ->assertOk()
        ->assertSee('role="switch"', false)
        ->assertSee('Simpan Jadwal')
        ->assertDontSee('Simpan Pengaturan');

    $this->actingAsAdmin('apt. Siti Rahma')
        ->putJson(route('management.period.update'), [
            'period_year' => 2026,
            'open_starts_at' => '2026-12-01',
            'open_ends_at' => '2026-12-31',
            'is_open' => 1,
        ])
        ->assertOk()
        ->assertJsonPath('period.period_year', 2026)
        ->assertJsonPath('period.open_month', 12)
        ->assertJsonPath('period.open_starts_at', '2026-12-01')
        ->assertJsonPath('period.open_ends_at', '2026-12-31')
        ->assertJsonPath('period.is_open', true)
        ->assertJsonPath('period.updated_by', 'apt. Siti Rahma')
        ->assertJsonStructure([
            'message',
            'period' => ['period_year', 'open_month', 'open_starts_at', 'open_ends_at', 'is_open', 'updated_by'],
            'live_status' => ['type', 'label'],
        ]);

    $period = FormularyPeriod::where('period_year', 2026)->first();
    expect($period)->not->toBeNull()
        ->and($period->open_month)->toBe(12)
        ->and($period->effectiveStartDate()->toDateString())->toBe('2026-12-01')
        ->and($period->effectiveEndDate()->toDateString())->toBe('2026-12-31')
        ->and($period->is_open)->toBeTrue()
        ->and($passcode->fresh()->open_month)->toBe(12);
});

it('forbids guests and doctors from updating wa sent status', function (): void {
    $doctor = Doctor::factory()->create();

    $this->patch(route('management.passcodes.wa-status', $doctor), [
        'period_year' => 2026,
        'action' => 'mark',
        'method' => 'copy_wa',
    ])->assertRedirect(route('auth.gate'));

    $this->actingAsDoctor($doctor)
        ->patchJson(route('management.passcodes.wa-status', $doctor), [
            'period_year' => 2026,
            'action' => 'mark',
            'method' => 'copy_wa',
        ])
        ->assertForbidden();
});

it('marks and resets wa sent status for copy_wa, wa_me, and manual methods and resets on regenerate', function (): void {
    FormularyPeriod::factory()->create([
        'period_year' => 2026,
        'open_month' => 11,
        'is_open' => true,
    ]);

    $doctor = Doctor::factory()->create(['is_active' => true]);
    $doctorWithoutPasscode = Doctor::factory()->create(['is_active' => true]);

    $passcode = DoctorPasscode::factory()->create([
        'doctor_id' => $doctor->id,
        'period_year' => 2026,
        'open_month' => 11,
    ]);

    $this->actingAsAdmin()
        ->patchJson(route('management.passcodes.wa-status', $doctorWithoutPasscode), [
            'period_year' => 2026,
            'action' => 'mark',
            'method' => 'copy_wa',
        ])
        ->assertNotFound();

    Carbon::setTestNow(Carbon::create(2026, 12, 14, 15, 45, 0, 'Asia/Jakarta'));

    $this->actingAsAdmin()
        ->patchJson(route('management.passcodes.wa-status', $doctor), [
            'period_year' => 2026,
            'action' => 'mark',
            'method' => 'copy_wa',
        ])
        ->assertOk()
        ->assertJsonPath('wa_status.sent', true)
        ->assertJsonPath('wa_status.method', DoctorPasscode::WA_METHOD_COPY)
        ->assertJsonPath('wa_status.method_label', 'Copy WA')
        ->assertJsonPath('wa_status.sent_at_label', '14/12/2026 15:45 WIB');

    Carbon::setTestNow();

    $this->actingAsAdmin()
        ->patchJson(route('management.passcodes.wa-status', $doctor), [
            'period_year' => 2026,
            'action' => 'mark',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['method']);

    $this->actingAsAdmin()
        ->patchJson(route('management.passcodes.wa-status', $doctor), [
            'period_year' => 2026,
            'action' => 'invalid_action',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['action']);

    expect($passcode->fresh()->wa_sent_at)->not->toBeNull()
        ->and($passcode->fresh()->wa_sent_method)->toBe(DoctorPasscode::WA_METHOD_COPY);

    $this->actingAsAdmin()
        ->patchJson(route('management.passcodes.wa-status', $doctor), [
            'period_year' => 2026,
            'action' => 'mark',
            'method' => 'wa_me',
        ])
        ->assertOk()
        ->assertJsonPath('wa_status.sent', true)
        ->assertJsonPath('wa_status.method', DoctorPasscode::WA_METHOD_WA_ME)
        ->assertJsonPath('wa_status.method_label', 'wa.me');

    $this->actingAsAdmin()
        ->patchJson(route('management.passcodes.wa-status', $doctor), [
            'period_year' => 2026,
            'action' => 'reset',
        ])
        ->assertOk()
        ->assertJsonPath('wa_status.sent', false)
        ->assertJsonPath('wa_status.method', null)
        ->assertJsonPath('wa_status.sent_at', null);

    expect($passcode->fresh()->wa_sent_at)->toBeNull()
        ->and($passcode->fresh()->wa_sent_method)->toBeNull();

    $this->actingAsAdmin()
        ->patchJson(route('management.passcodes.wa-status', $doctor), [
            'period_year' => 2026,
            'action' => 'mark',
            'method' => 'manual',
        ])
        ->assertOk()
        ->assertJsonPath('wa_status.sent', true)
        ->assertJsonPath('wa_status.method', DoctorPasscode::WA_METHOD_MANUAL)
        ->assertJsonPath('wa_status.method_label', 'Manual');

    $this->actingAsAdmin()
        ->post(route('management.passcodes.regenerate', $doctor), ['period_year' => 2026])
        ->assertRedirect(route('management.index', ['year' => 2026]));

    expect($passcode->fresh()->wa_sent_at)->toBeNull()
        ->and($passcode->fresh()->wa_sent_method)->toBeNull();
});

it('filters doctors by wa_not_sent and wa_sent status', function (): void {
    FormularyPeriod::factory()->create([
        'period_year' => 2026,
        'open_month' => 11,
        'is_open' => true,
    ]);

    $docSent = Doctor::factory()->create(['name' => 'dr. Sudah WA', 'is_active' => true]);
    $docNotSent = Doctor::factory()->create(['name' => 'dr. Belum WA', 'is_active' => true]);
    $docNoPasscode = Doctor::factory()->create(['name' => 'dr. Tanpa Passcode', 'is_active' => true]);

    DoctorPasscode::factory()->create([
        'doctor_id' => $docSent->id,
        'period_year' => 2026,
        'open_month' => 11,
        'wa_sent_at' => now(),
        'wa_sent_method' => DoctorPasscode::WA_METHOD_COPY,
    ]);

    DoctorPasscode::factory()->create([
        'doctor_id' => $docNotSent->id,
        'period_year' => 2026,
        'open_month' => 11,
        'wa_sent_at' => null,
        'wa_sent_method' => null,
    ]);

    $this->actingAsAdmin()
        ->get(route('management.index', ['year' => 2026, 'status' => 'wa_not_sent']))
        ->assertOk()
        ->assertSee('dr. Belum WA')
        ->assertDontSee('dr. Sudah WA')
        ->assertDontSee('dr. Tanpa Passcode');

    $this->actingAsAdmin()
        ->get(route('management.index', ['year' => 2026, 'status' => 'wa_sent']))
        ->assertOk()
        ->assertSee('dr. Sudah WA')
        ->assertDontSee('dr. Belum WA')
        ->assertDontSee('dr. Tanpa Passcode');
});

it('summarizes wa delivery and submission counts strictly from active doctors with wa_sent_at', function (): void {
    FormularyPeriod::factory()->create([
        'period_year' => 2026,
        'open_month' => 11,
        'is_open' => true,
    ]);

    // 1. Active, WA sent (copy_wa), submitted
    $docWaSubmitted = Doctor::factory()->create(['name' => 'dr. WA Sudah Isi', 'is_active' => true]);
    DoctorPasscode::factory()->create([
        'doctor_id' => $docWaSubmitted->id,
        'period_year' => 2026,
        'open_month' => 11,
        'wa_sent_at' => now(),
        'wa_sent_method' => DoctorPasscode::WA_METHOD_COPY,
    ]);
    Proposal::factory()->create([
        'doctor_id' => $docWaSubmitted->id,
        'doctor_name' => $docWaSubmitted->name,
        'period_year' => 2026,
        'period_month' => 11,
    ]);

    // 2. Active, WA sent (wa_me), not submitted
    $docWaNotSubmitted1 = Doctor::factory()->create(['name' => 'dr. WA Belum Isi Satu', 'is_active' => true]);
    DoctorPasscode::factory()->create([
        'doctor_id' => $docWaNotSubmitted1->id,
        'period_year' => 2026,
        'open_month' => 11,
        'wa_sent_at' => now(),
        'wa_sent_method' => DoctorPasscode::WA_METHOD_WA_ME,
    ]);

    // 3. Active, WA sent (manual), not submitted
    $docWaNotSubmitted2 = Doctor::factory()->create(['name' => 'dr. WA Belum Isi Dua', 'is_active' => true]);
    DoctorPasscode::factory()->create([
        'doctor_id' => $docWaNotSubmitted2->id,
        'period_year' => 2026,
        'open_month' => 11,
        'wa_sent_at' => now(),
        'wa_sent_method' => DoctorPasscode::WA_METHOD_MANUAL,
    ]);

    // 4. Active, passcode generated but WA NOT sent, yet already submitted (must NOT count in WA summary)
    $docNoWaSubmitted = Doctor::factory()->create(['name' => 'dr. Tanpa WA Sudah Isi', 'is_active' => true]);
    DoctorPasscode::factory()->create([
        'doctor_id' => $docNoWaSubmitted->id,
        'period_year' => 2026,
        'open_month' => 11,
        'wa_sent_at' => null,
        'wa_sent_method' => null,
    ]);
    Proposal::factory()->create([
        'doctor_id' => $docNoWaSubmitted->id,
        'doctor_name' => $docNoWaSubmitted->name,
        'period_year' => 2026,
        'period_month' => 11,
    ]);

    // 5. Inactive doctor with WA sent & submitted (must NOT count)
    $docInactive = Doctor::factory()->create(['name' => 'dr. Nonaktif', 'is_active' => false]);
    DoctorPasscode::factory()->create([
        'doctor_id' => $docInactive->id,
        'period_year' => 2026,
        'open_month' => 11,
        'wa_sent_at' => now(),
        'wa_sent_method' => DoctorPasscode::WA_METHOD_COPY,
    ]);

    // Global summary should reflect 3 WA sent out of 4 active doctors: 1 submitted (33%), 2 not submitted (67%)
    // Even when table is filtered by search/status!
    $response = $this->actingAsAdmin()
        ->get(route('management.index', ['year' => 2026, 'search' => 'Belum Isi Satu', 'status' => 'wa_sent_not_submitted']))
        ->assertOk();

    $response->assertViewHas('waSummary', [
        'active_doctors_count' => 4,
        'wa_sent_count' => 3,
        'wa_sent_submitted_count' => 1,
        'wa_sent_not_submitted_count' => 2,
        'wa_sent_submitted_percent' => 33,
        'wa_sent_not_submitted_percent' => 67,
    ]);

    $response->assertSee('Sudah Menerima WA')
        ->assertSee('Sudah Mengisi Usulan')
        ->assertSee('Belum Mengisi Usulan')
        ->assertSee('dr. WA Belum Isi Satu')
        ->assertDontSee('dr. WA Belum Isi Dua')
        ->assertDontSee('dr. WA Sudah Isi');

    // Filter wa_sent_not_submitted without search shows both WA-sent doctors who haven't submitted
    $this->actingAsAdmin()
        ->get(route('management.index', ['year' => 2026, 'status' => 'wa_sent_not_submitted']))
        ->assertOk()
        ->assertSee('dr. WA Belum Isi Satu')
        ->assertSee('dr. WA Belum Isi Dua')
        ->assertDontSee('dr. WA Sudah Isi')
        ->assertDontSee('dr. Tanpa WA Sudah Isi');

    // Zero-state check on another year
    $this->actingAsAdmin()
        ->get(route('management.index', ['year' => 2027]))
        ->assertOk()
        ->assertViewHas('waSummary', [
            'active_doctors_count' => 4,
            'wa_sent_count' => 0,
            'wa_sent_submitted_count' => 0,
            'wa_sent_not_submitted_count' => 0,
            'wa_sent_submitted_percent' => 0,
            'wa_sent_not_submitted_percent' => 0,
        ]);
});

it('returns updated wa_summary in wa-status endpoint when marking and resetting', function (): void {
    FormularyPeriod::factory()->create([
        'period_year' => 2026,
        'open_month' => 11,
        'is_open' => true,
    ]);

    $doctor1 = Doctor::factory()->create(['is_active' => true]);
    $doctor2 = Doctor::factory()->create(['is_active' => true]);

    DoctorPasscode::factory()->create([
        'doctor_id' => $doctor1->id,
        'period_year' => 2026,
        'open_month' => 11,
    ]);
    DoctorPasscode::factory()->create([
        'doctor_id' => $doctor2->id,
        'period_year' => 2026,
        'open_month' => 11,
    ]);

    Proposal::factory()->create([
        'doctor_id' => $doctor1->id,
        'doctor_name' => $doctor1->name,
        'period_year' => 2026,
        'period_month' => 11,
    ]);

    $this->actingAsAdmin()
        ->patchJson(route('management.passcodes.wa-status', $doctor1), [
            'period_year' => 2026,
            'action' => 'mark',
            'method' => 'copy_wa',
        ])
        ->assertOk()
        ->assertJsonPath('wa_summary', [
            'active_doctors_count' => 2,
            'wa_sent_count' => 1,
            'wa_sent_submitted_count' => 1,
            'wa_sent_not_submitted_count' => 0,
            'wa_sent_submitted_percent' => 100,
            'wa_sent_not_submitted_percent' => 0,
        ]);

    $this->actingAsAdmin()
        ->patchJson(route('management.passcodes.wa-status', $doctor2), [
            'period_year' => 2026,
            'action' => 'mark',
            'method' => 'manual',
        ])
        ->assertOk()
        ->assertJsonPath('wa_summary', [
            'active_doctors_count' => 2,
            'wa_sent_count' => 2,
            'wa_sent_submitted_count' => 1,
            'wa_sent_not_submitted_count' => 1,
            'wa_sent_submitted_percent' => 50,
            'wa_sent_not_submitted_percent' => 50,
        ]);

    $this->actingAsAdmin()
        ->patchJson(route('management.passcodes.wa-status', $doctor1), [
            'period_year' => 2026,
            'action' => 'reset',
        ])
        ->assertOk()
        ->assertJsonPath('wa_summary', [
            'active_doctors_count' => 2,
            'wa_sent_count' => 1,
            'wa_sent_submitted_count' => 0,
            'wa_sent_not_submitted_count' => 1,
            'wa_sent_submitted_percent' => 0,
            'wa_sent_not_submitted_percent' => 100,
        ]);
});

it('orders SIMRS sync first, collapsible schedule second, standalone WA summary third, and renders triple-dot action menus', function (): void {
    FormularyPeriod::factory()->create([
        'period_year' => 2026,
        'open_month' => 11,
        'open_starts_at' => '2026-11-01',
        'open_ends_at' => '2026-11-30',
        'is_open' => true,
    ]);
    Doctor::factory()->create(['name' => 'dr. Tata Letak', 'is_active' => true]);

    $html = $this->actingAsAdmin()
        ->get(route('management.index', ['year' => 2026]))
        ->assertOk()
        ->assertSee('aria-haspopup="menu"', false)
        ->assertSee('role="tooltip"', false)
        ->getContent();

    $simrsPos = strpos($html, 'Sinkronisasi Data SIMRS');
    $schedulePos = strpos($html, 'Jadwal Pembukaan Formulir');
    $waSummaryPos = strpos($html, 'Sudah Menerima WA');
    $doctorListPos = strpos($html, 'Pengelolaan Passcode Dokter');

    expect($simrsPos)->not->toBeFalse()
        ->and($schedulePos)->not->toBeFalse()
        ->and($waSummaryPos)->not->toBeFalse()
        ->and($doctorListPos)->not->toBeFalse()
        ->and($simrsPos)->toBeLessThan($schedulePos)
        ->and($schedulePos)->toBeLessThan($waSummaryPos)
        ->and($waSummaryPos)->toBeLessThan($doctorListPos);
});
