<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Principal;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Principal>
 */
class PrincipalFactory extends Factory
{
    protected $model = Principal::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'sik2_code' => 'PR'.fake()->unique()->numerify('#####'),
            'name' => fake()->unique()->randomElement(['Novell', 'Kalbe Farma', 'Sanbe', 'Dexa Medica', 'Kimia Farma', 'Pharos', 'Bernofarm', 'Fahrenheit']).' '.fake()->numerify('##'),
            'synced_at' => now(),
        ];
    }
}
