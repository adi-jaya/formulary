<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\FormularyPeriod;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FormularyPeriod>
 */
class FormularyPeriodFactory extends Factory
{
    protected $model = FormularyPeriod::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'period_year' => fake()->unique()->numberBetween(2025, 2040),
            'open_month' => fake()->numberBetween(1, 12),
            'is_open' => true,
            'updated_by' => 'Tim Farmasi',
        ];
    }
}
