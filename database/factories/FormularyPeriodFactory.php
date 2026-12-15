<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\FormularyPeriod;
use Carbon\Carbon;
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
            'open_starts_at' => null,
            'open_ends_at' => null,
            'is_open' => true,
            'updated_by' => 'Tim Farmasi',
        ];
    }

    public function configure(): static
    {
        return $this->afterMaking(function (FormularyPeriod $period): void {
            $year = (int) $period->period_year;
            $month = max(1, min(12, (int) $period->open_month));
            $monthStart = Carbon::create($year, $month, 1, 0, 0, 0, 'Asia/Jakarta')->startOfMonth();

            if ($period->open_starts_at === null) {
                $period->open_starts_at = $monthStart->toDateString();
            }

            if ($period->open_ends_at === null) {
                $period->open_ends_at = $monthStart->copy()->endOfMonth()->toDateString();
            }
        });
    }
}
