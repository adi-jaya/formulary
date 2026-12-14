<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Doctor;
use App\Models\DoctorPasscode;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Crypt;

/**
 * @extends Factory<DoctorPasscode>
 */
class DoctorPasscodeFactory extends Factory
{
    protected $model = DoctorPasscode::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $code = str_pad((string) fake()->unique()->numberBetween(100000, 999999), 6, '0', STR_PAD_LEFT);

        return [
            'doctor_id' => Doctor::factory(),
            'period_year' => (int) now()->format('Y'),
            'open_month' => (int) now()->format('n'),
            'passcode_encrypted' => Crypt::encryptString($code),
            'passcode_hash' => hash_hmac('sha256', $code, (string) config('app.key')),
            'generated_at' => now(),
            'last_used_at' => null,
            'wa_sent_at' => null,
            'wa_sent_method' => null,
        ];
    }
}
