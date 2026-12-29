<?php

declare(strict_types=1);

use App\Models\Doctor;
use App\Services\FormularySessionService;
use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function enableRealCsrfProtection(): void
{
    app()->bind(
        ValidateCsrfToken::class,
        fn ($app) => new class($app, $app->make(Encrypter::class)) extends ValidateCsrfToken
        {
            protected function runningUnitTests(): bool
            {
                return false;
            }
        }
    );
}

it('returns 200 with csrf token and no-store header on keep-alive for authenticated doctor and admin, and 401 for guests', function (): void {
    $this->getJson(route('auth.keep-alive'))
        ->assertStatus(401)
        ->assertJsonStructure(['message']);

    $doctor = Doctor::factory()->create(['name' => 'dr. Uji Keep Alive']);
    $this->actingAsDoctor($doctor, 2026, FormularySessionService::ACCESS_FULL);

    $doctorResponse = $this->getJson(route('auth.keep-alive'))
        ->assertOk()
        ->assertJson([
            'authenticated' => true,
        ])
        ->assertJsonStructure(['authenticated', 'csrf_token']);

    expect((string) $doctorResponse->headers->get('Cache-Control'))->toContain('no-store')
        ->and($doctorResponse->json('csrf_token'))->toBe(session()->token());

    $this->actingAsAdmin('Petugas Uji');
    $adminResponse = $this->getJson(route('auth.keep-alive'))
        ->assertOk()
        ->assertJson([
            'authenticated' => true,
        ]);

    expect((string) $adminResponse->headers->get('Cache-Control'))->toContain('no-store');
});

it('redirects authenticated doctor back to proposal form with old input on 419 CSRF mismatch', function (): void {
    enableRealCsrfProtection();

    $doctor = Doctor::factory()->create(['name' => 'dr. Uji Token Usang']);
    $this->actingAsDoctor($doctor, 2026, FormularySessionService::ACCESS_FULL);

    $itemsJson = json_encode([
        [
            'medicine_name' => 'Paracetamol 500 Mg Tab',
            'sik2_medicine_code' => '',
            'active_ingredient' => 'Paracetamol',
            'principal_name' => 'Sanbe',
            'clinical_justification' => 'Analgesik lini pertama',
        ],
    ], JSON_THROW_ON_ERROR);

    $this->post(route('proposals.store'), [
        '_token' => 'token-lama-tidak-valid',
        'notes' => 'Catatan dokter saat token usang',
        'items_json' => $itemsJson,
    ])
        ->assertRedirect(route('proposals.create'))
        ->assertSessionHas('info', 'Token keamanan formulir telah diperbarui otomatis. Mohon periksa kembali lalu klik Kirim Usulan.')
        ->assertSessionHasInput('notes', 'Catatan dokter saat token usang')
        ->assertSessionHasInput('items_json', $itemsJson);
});

it('redirects guest with expired session to passcode gate with draft preservation notice on 419 CSRF mismatch', function (): void {
    enableRealCsrfProtection();

    $response = $this->post(route('proposals.store'), [
        '_token' => 'token-lama-expired',
        'notes' => 'Catatan sebelum sesi habis',
    ]);

    $response->assertRedirect(route('auth.gate'))
        ->assertSessionHas('info');

    expect((string) session('info'))->toContain('draf formulir usulan Anda tersimpan otomatis');
});

it('redirects logout with stale CSRF token to passcode gate with info message', function (): void {
    enableRealCsrfProtection();

    $this->post(route('auth.logout'), [
        '_token' => 'token-logout-usang',
    ])
        ->assertRedirect(route('auth.gate'))
        ->assertSessionHas('info', 'Sesi Anda sudah berakhir. Silakan masuk kembali.');
});

it('returns 419 JSON with expired flag on passcode verification with stale CSRF token', function (): void {
    enableRealCsrfProtection();

    $this->postJson(route('auth.passcode.verify'), [
        'passcode' => '123456',
    ], [
        'X-CSRF-TOKEN' => 'token-login-usang',
    ])
        ->assertStatus(419)
        ->assertJson([
            'expired' => true,
            'message' => 'Sesi halaman telah berakhir. Silakan muat ulang halaman dan coba kembali.',
        ]);
});

it('never redirects principal portal to passcode gate on 419 CSRF mismatch', function (): void {
    enableRealCsrfProtection();

    $token = 'contoh-token-principle-123';

    $this->post(route('portal.principle.save', ['token' => $token]), [
        '_token' => 'token-portal-usang',
    ])
        ->assertRedirect(route('portal.principle.show', ['token' => $token]))
        ->assertSessionHas('error');

    $this->postJson(route('portal.principle.save', ['token' => $token]), [], [
        'X-CSRF-TOKEN' => 'token-portal-usang',
    ])
        ->assertStatus(419)
        ->assertJson([
            'expired' => true,
        ]);
});

it('renders session info and error alerts on gate and resilience hooks on proposal form', function (): void {
    $this->withSession([
        'info' => 'Sesi Anda telah berakhir karena tidak aktif.',
        'error' => 'Terjadi kesalahan sesi uji.',
    ])->get(route('auth.gate'))
        ->assertOk()
        ->assertSee('Sesi Anda telah berakhir karena tidak aktif.')
        ->assertSee('Terjadi kesalahan sesi uji.');

    $doctor = Doctor::factory()->create(['name' => 'dr. Uji Tampilan Form']);
    $this->actingAsDoctor($doctor, 2026, FormularySessionService::ACCESS_FULL);

    $this->withSession([
        'info' => 'Token keamanan formulir telah diperbarui otomatis.',
    ])->get(route('proposals.create'))
        ->assertOk()
        ->assertSee('keepAliveUrl')
        ->assertSee('gateUrl')
        ->assertSee('x-show="sessionExpired"', false)
        ->assertSee('Login Ulang &amp; Pulihkan Draf', false)
        ->assertSee('Token keamanan formulir telah diperbarui otomatis.');
});
