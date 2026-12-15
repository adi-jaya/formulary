<?php

declare(strict_types=1);

namespace Tests;

use App\Models\Doctor;
use App\Models\FormularyPeriod;
use App\Services\FormularySessionService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    protected function actingAsAdmin(string $reviewerName = 'Tim Farmasi'): static
    {
        return $this->withSession([
            FormularySessionService::KEY_ROLE => FormularySessionService::ROLE_ADMIN,
            FormularySessionService::KEY_REVIEWER_NAME => $reviewerName,
        ]);
    }

    protected function actingAsDoctor(?Doctor $doctor = null, ?int $periodYear = null, string $accessMode = FormularySessionService::ACCESS_FULL): static
    {
        $doc = $doctor ?? Doctor::factory()->create();
        $now = Carbon::now('Asia/Jakarta');
        $resolvedYear = $periodYear ?? (int) $now->year;

        if ($accessMode === FormularySessionService::ACCESS_FULL) {
            FormularyPeriod::query()->firstOrCreate(
                ['period_year' => $resolvedYear],
                [
                    'open_month' => (int) $now->month,
                    'open_starts_at' => $now->copy()->startOfMonth()->toDateString(),
                    'open_ends_at' => $now->copy()->endOfMonth()->toDateString(),
                    'is_open' => true,
                    'updated_by' => 'Test',
                ]
            );
        }

        return $this->withSession([
            FormularySessionService::KEY_ROLE => FormularySessionService::ROLE_DOCTOR,
            FormularySessionService::KEY_DOCTOR_ID => (int) $doc->id,
            FormularySessionService::KEY_DOCTOR_NAME => $doc->name,
            FormularySessionService::KEY_PERIOD_YEAR => $resolvedYear,
            FormularySessionService::KEY_ACCESS_MODE => $accessMode,
        ]);
    }
}
