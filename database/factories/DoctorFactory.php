<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Doctor;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Doctor>
 */
class DoctorFactory extends Factory
{
    protected $model = Doctor::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'sik2_code' => 'DR'.fake()->unique()->numerify('#####'),
            'name' => 'dr. '.fake()->name().' Sp.'.fake()->randomElement(['A', 'PD', 'B', 'OG', 'An', 'JP']),
            'specialty' => fake()->randomElement(['Anak', 'Penyakit Dalam', 'Bedah', 'Obsgyn', 'Anestesi', 'Jantung']),
            'phone' => '628'.fake()->numerify('#########'),
            'is_active' => true,
            'synced_at' => now(),
        ];
    }
}
