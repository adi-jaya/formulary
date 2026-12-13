<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Doctor;
use App\Models\FormularyPeriod;
use App\Models\Proposal;
use Carbon\Carbon;
use Illuminate\Http\Request;

class FormularySessionService
{
    public const string KEY_ROLE = 'formulary_role';

    public const string KEY_DOCTOR_ID = 'formulary_doctor_id';

    public const string KEY_DOCTOR_NAME = 'formulary_doctor_name';

    public const string KEY_PERIOD_YEAR = 'formulary_period_year';

    public const string KEY_ACCESS_MODE = 'formulary_access_mode';

    public const string KEY_REVIEWER_NAME = 'formulary_reviewer_name';

    public const string ROLE_ADMIN = 'admin';

    public const string ROLE_DOCTOR = 'doctor';

    public const string ACCESS_FULL = 'full';

    public const string ACCESS_READ_ONLY = 'read_only';

    public function isAuthenticated(Request $request): bool
    {
        return $this->isAdmin($request) || $this->isDoctor($request);
    }

    public function isAdmin(Request $request): bool
    {
        return $request->session()->get(self::KEY_ROLE) === self::ROLE_ADMIN;
    }

    public function isDoctor(Request $request): bool
    {
        return $request->session()->get(self::KEY_ROLE) === self::ROLE_DOCTOR
            && is_numeric($request->session()->get(self::KEY_DOCTOR_ID));
    }

    public function doctorId(Request $request): ?int
    {
        $id = $request->session()->get(self::KEY_DOCTOR_ID);

        return is_numeric($id) ? (int) $id : null;
    }

    public function doctorName(Request $request): ?string
    {
        $name = $request->session()->get(self::KEY_DOCTOR_NAME);

        return is_string($name) && $name !== '' ? $name : null;
    }

    public function periodYear(Request $request): ?int
    {
        $year = $request->session()->get(self::KEY_PERIOD_YEAR);

        return is_numeric($year) ? (int) $year : null;
    }

    public function accessMode(Request $request): ?string
    {
        $mode = $request->session()->get(self::KEY_ACCESS_MODE);

        return is_string($mode) && $mode !== '' ? $mode : null;
    }

    public function canDoctorEdit(Request $request): bool
    {
        if (! $this->isDoctor($request) || $this->accessMode($request) !== self::ACCESS_FULL) {
            return false;
        }

        $doctorId = $this->doctorId($request);
        $periodYear = $this->periodYear($request);

        if ($doctorId === null || $periodYear === null) {
            return false;
        }

        $isDoctorActive = Doctor::query()
            ->where('id', $doctorId)
            ->where('is_active', true)
            ->exists();

        if (! $isDoctorActive) {
            return false;
        }

        $period = FormularyPeriod::query()
            ->where('period_year', $periodYear)
            ->first();

        if ($period === null || ! (bool) $period->is_open) {
            return false;
        }

        $now = Carbon::now('Asia/Jakarta');

        return $now->year === (int) $period->period_year
            && $now->month === (int) $period->open_month;
    }

    public function reviewerName(Request $request): string
    {
        $name = $request->session()->get(self::KEY_REVIEWER_NAME);

        return is_string($name) && trim($name) !== '' ? trim($name) : 'Tim Farmasi';
    }

    public function setReviewerName(Request $request, string $name): void
    {
        $request->session()->put(self::KEY_REVIEWER_NAME, trim($name) !== '' ? trim($name) : 'Tim Farmasi');
    }

    public function loginAdmin(Request $request, string $reviewerName = 'Tim Farmasi'): void
    {
        $request->session()->forget([
            self::KEY_DOCTOR_ID,
            self::KEY_DOCTOR_NAME,
            self::KEY_PERIOD_YEAR,
            self::KEY_ACCESS_MODE,
        ]);

        $request->session()->put([
            self::KEY_ROLE => self::ROLE_ADMIN,
            self::KEY_REVIEWER_NAME => trim($reviewerName) !== '' ? trim($reviewerName) : 'Tim Farmasi',
        ]);

        $request->session()->regenerate();
    }

    public function loginDoctor(Request $request, Doctor $doctor, int $periodYear, string $accessMode): void
    {
        $request->session()->forget([
            self::KEY_REVIEWER_NAME,
        ]);

        $request->session()->put([
            self::KEY_ROLE => self::ROLE_DOCTOR,
            self::KEY_DOCTOR_ID => (int) $doctor->id,
            self::KEY_DOCTOR_NAME => $doctor->name,
            self::KEY_PERIOD_YEAR => $periodYear,
            self::KEY_ACCESS_MODE => $accessMode,
        ]);

        $request->session()->regenerate();
    }

    public function logout(Request $request): void
    {
        $request->session()->invalidate();
        $request->session()->regenerateToken();
    }

    public function hasDoctorSubmittedInPeriod(int $doctorId, int $periodYear): bool
    {
        return Proposal::query()
            ->where('doctor_id', $doctorId)
            ->where('period_year', $periodYear)
            ->exists();
    }
}
