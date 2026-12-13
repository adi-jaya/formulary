<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Medicine;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Medicine>
 */
class MedicineFactory extends Factory
{
    protected $model = Medicine::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $basePrice = fake()->randomFloat(2, 1000, 150000);

        return [
            'sik2_code' => 'OB'.fake()->unique()->numerify('#####'),
            'name' => fake()->randomElement(['Paracetamol 500 Mg Tab', 'Amoxicillin 500 Mg Cap', 'Cefixime 100 Mg Cap', 'Omeprazole 20 Mg Cap']).' '.fake()->numerify('##'),
            'active_ingredient' => fake()->optional(0.8)->randomElement(['Paracetamol', 'Amoxicillin', 'Cefixime', 'Omeprazole']),
            'principal_sik2_code' => 'PR'.fake()->numerify('###'),
            'principal_name' => fake()->randomElement(['Novell', 'Kalbe Farma', 'Sanbe', 'Dexa Medica']),
            'base_price' => $basePrice,
            'purchase_price' => round($basePrice * 1.1, 2),
            'is_active' => true,
            'synced_at' => now(),
        ];
    }
}
