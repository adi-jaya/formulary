<?php

declare(strict_types=1);

use App\Models\Doctor;
use App\Models\DoctorPasscode;
use App\Models\FormularyPeriod;
use App\Models\Proposal;
use App\Services\FormularySessionService;
use App\Services\PasscodeService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;

uses(RefreshDatabase::class);

function createDoctorWithPasscode(int $periodYear = 2026, int $openMonth = 11, string $code = '654321', bool $isActive = true, ?string $phone = '6281234567890'): array
{
    $doctor = Doctor::factory()->create([
        'name' => 'dr. Ahmad Nadhir Sp.U',
        'is_active' => $isActive,
        'phone' => $phone,
    ]);

    $service = app(PasscodeService::class);
    $passcode = DoctorPasscode::query()->create([
        'doctor_id' => $doctor->id,
        'period_year' => $periodYear,
        'open_month' => $openMonth,
        'passcode_encrypted' => Crypt::encryptString($code),
        'passcode_hash' => $service->hashPasscode($code),
        'generated_at' => now(),
    ]);

    return [$doctor, $passcode];
}

it('redirects guests from protected pages to passcode gate and returns 401 on suggestion api', function (): void {
    $this->get(route('proposals.create'))->assertRedirect(route('auth.gate'));
    $this->get(route('proposals.index'))->assertRedirect(route('auth.gate'));
    $this->get(route('auth.gate'))->assertOk()->assertSee('Masukkan Passcode 6 Digit');
    $this->getJson(route('suggestions.medicines', ['q' => 'para']))->assertStatus(401);
});

it('authenticates admin passcode, redirects to recap, and forbids admin from submitting proposals', function (): void {
    config(['formulary.admin_passcode' => '998877']);

    $response = $this->postJson(route('auth.passcode.verify'), [
        'passcode' => '998877',
    ])->assertOk();

    expect($response->json('success'))->toBeTrue()
        ->and($response->json('role'))->toBe('admin')
        ->and($response->json('welcome_message'))->toBe('Selamat Datang, Admin Farmasi')
        ->and($response->json('redirect_url'))->toBe(route('proposals.index'));

    $this->get(route('proposals.create'))->assertRedirect(route('proposals.index'));
    $this->post(route('proposals.store'), [])->assertForbidden();
});

it('rejects doctor passcode before open month or when period switch is closed', function (): void {
    FormularyPeriod::factory()->create([
        'period_year' => 2026,
        'open_month' => 11,
        'is_open' => true,
    ]);
    createDoctorWithPasscode(2026, 11, '112233');

    Carbon::setTestNow(Carbon::create(2026, 10, 15, 10, 0, 0, 'Asia/Jakarta'));
    $beforeMonth = $this->postJson(route('auth.passcode.verify'), ['passcode' => '112233'])->assertStatus(422);
    expect($beforeMonth->json('status'))->toBe('not_open')
        ->and($beforeMonth->json('message'))->toBe('Formulir Usulan Obat belum dibuka.');

    FormularyPeriod::query()->where('period_year', 2026)->update(['is_open' => false]);
    Carbon::setTestNow(Carbon::create(2026, 11, 5, 10, 0, 0, 'Asia/Jakarta'));
    $closedSwitch = $this->postJson(route('auth.passcode.verify'), ['passcode' => '112233'])->assertStatus(422);
    expect($closedSwitch->json('status'))->toBe('not_open')
        ->and($closedSwitch->json('message'))->toBe('Formulir Usulan Obat belum dibuka.');

    Carbon::setTestNow();
});

it('authenticates doctor during open month and routes to form when not yet submitted or recap when submitted', function (): void {
    FormularyPeriod::factory()->create([
        'period_year' => 2026,
        'open_month' => 11,
        'is_open' => true,
    ]);
    [$doctor, $passcode] = createDoctorWithPasscode(2026, 11, '223344');

    Carbon::setTestNow(Carbon::create(2026, 11, 10, 9, 0, 0, 'Asia/Jakarta'));

    $resp = $this->postJson(route('auth.passcode.verify'), ['passcode' => '223344'])->assertOk();
    expect($resp->json('success'))->toBeTrue()
        ->and($resp->json('role'))->toBe('doctor')
        ->and($resp->json('access_mode'))->toBe('full')
        ->and($resp->json('welcome_message'))->toBe('Selamat Datang, dr. Ahmad Nadhir Sp.U')
        ->and($resp->json('redirect_url'))->toBe(route('proposals.create'))
        ->and($passcode->fresh()->last_used_at)->not->toBeNull();

    // After doctor submits, logging in again routes to recap
    Proposal::factory()->create([
        'doctor_id' => $doctor->id,
        'doctor_name' => $doctor->name,
        'period_year' => 2026,
        'period_month' => 11,
    ]);

    $respAfterSubmit = $this->postJson(route('auth.passcode.verify'), ['passcode' => '223344'])->assertOk();
    expect($respAfterSubmit->json('redirect_url'))->toBe(route('proposals.index'));

    Carbon::setTestNow();
});

it('grants read-only access after open month when doctor already submitted and rejects when not submitted', function (): void {
    FormularyPeriod::factory()->create([
        'period_year' => 2026,
        'open_month' => 11,
        'is_open' => true,
    ]);
    [$doctorSubmitted] = createDoctorWithPasscode(2026, 11, '334455');
    createDoctorWithPasscode(2026, 11, '445566');

    Proposal::factory()->create([
        'doctor_id' => $doctorSubmitted->id,
        'doctor_name' => $doctorSubmitted->name,
        'period_year' => 2026,
        'period_month' => 11,
    ]);

    Carbon::setTestNow(Carbon::create(2026, 12, 1, 9, 0, 0, 'Asia/Jakarta'));

    $readOnlyResp = $this->postJson(route('auth.passcode.verify'), ['passcode' => '334455'])->assertOk();
    expect($readOnlyResp->json('access_mode'))->toBe('read_only')
        ->and($readOnlyResp->json('redirect_url'))->toBe(route('proposals.index'));

    $expiredResp = $this->postJson(route('auth.passcode.verify'), ['passcode' => '445566'])->assertStatus(422);
    expect($expiredResp->json('status'))->toBe('expired');

    Carbon::setTestNow();
});

it('rejects passcode from a past period year', function (): void {
    FormularyPeriod::factory()->create([
        'period_year' => 2025,
        'open_month' => 11,
        'is_open' => true,
    ]);
    [$doctor] = createDoctorWithPasscode(2025, 11, '556677');
    Proposal::factory()->create([
        'doctor_id' => $doctor->id,
        'doctor_name' => $doctor->name,
        'period_year' => 2025,
        'period_month' => 11,
    ]);

    Carbon::setTestNow(Carbon::create(2026, 1, 5, 9, 0, 0, 'Asia/Jakarta'));
    $resp = $this->postJson(route('auth.passcode.verify'), ['passcode' => '556677'])->assertStatus(422);
    expect($resp->json('status'))->toBe('expired');
    Carbon::setTestNow();
});

it('rejects invalid or inactive doctor passcodes and applies rate limiting after 15 attempts', function (): void {
    createDoctorWithPasscode(2026, 11, '778899', isActive: false);

    $this->postJson(route('auth.passcode.verify'), ['passcode' => '778899'])
        ->assertStatus(422)
        ->assertJsonPath('status', 'invalid');

    for ($i = 0; $i < 14; $i++) {
        $this->postJson(route('auth.passcode.verify'), ['passcode' => '000001'])
            ->assertStatus(422);
    }

    $this->postJson(route('auth.passcode.verify'), ['passcode' => '000001'])
        ->assertStatus(429);
});

it('logs out session cleanly and allows admin to update reviewer name', function (): void {
    $this->actingAsAdmin('Tim Farmasi')
        ->postJson(route('auth.reviewer-name.update'), ['reviewer_name' => '  apt. Siti Aminah  '])
        ->assertOk()
        ->assertJsonPath('reviewer_name', 'apt. Siti Aminah');

    $this->actingAsDoctor()
        ->postJson(route('auth.reviewer-name.update'), ['reviewer_name' => 'Hack'])
        ->assertForbidden();

    $this->actingAsAdmin()
        ->post(route('auth.logout'))
        ->assertRedirect(route('auth.gate'));

    expect(session()->has(FormularySessionService::KEY_ROLE))->toBeFalse();
});

it('builds whatsapp message template and wa.me url with normalized phone', function (): void {
    $period = FormularyPeriod::factory()->create(['period_year' => 2026, 'open_month' => 11]);
    [$doctor, $passcode] = createDoctorWithPasscode(2026, 11, '123987', true, '085706344433');

    $service = app(PasscodeService::class);
    $message = $service->buildWhatsappMessage($doctor, $passcode, $period);
    $url = $service->buildWhatsappUrl($doctor, $message);

    expect($message)->toContain('dr. Ahmad Nadhir Sp.U')
        ->and($message)->toContain('November 2026')
        ->and($message)->toContain('*123987*')
        ->and($message)->toContain(rtrim((string) config('app.url'), '/'))
        ->and($url)->toStartWith('https://wa.me/6285706344433?text=');

    $doctorNoPhone = Doctor::factory()->create(['phone' => null]);
    expect($service->buildWhatsappUrl($doctorNoPhone, $message))->toBeNull();
});
