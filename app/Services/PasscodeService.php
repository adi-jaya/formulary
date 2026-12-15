<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Doctor;
use App\Models\DoctorPasscode;
use App\Models\FormularyPeriod;
use App\Models\Proposal;
use App\Support\PhoneNormalizer;
use Carbon\Carbon;
use Illuminate\Support\Facades\Crypt;
use InvalidArgumentException;
use RuntimeException;

class PasscodeService
{
    public function hashPasscode(string $code): string
    {
        return hash_hmac('sha256', $code, (string) config('app.key'));
    }

    public function generateUniqueCode(?string $excludeHash = null): string
    {
        $adminPasscode = (string) config('formulary.admin_passcode', '');

        for ($attempt = 0; $attempt < 100; $attempt++) {
            $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

            if ($adminPasscode !== '' && hash_equals($adminPasscode, $code)) {
                continue;
            }

            $hash = $this->hashPasscode($code);

            if ($excludeHash !== null && hash_equals($excludeHash, $hash)) {
                continue;
            }

            if (! DoctorPasscode::query()->where('passcode_hash', $hash)->exists()) {
                return $code;
            }
        }

        throw new RuntimeException('Gagal menghasilkan passcode 6 digit yang unik.');
    }

    /**
     * @return array{created: int, skipped: int}
     */
    public function generateForAllActiveDoctors(int $periodYear, int $openMonth): array
    {
        $activeDoctors = Doctor::query()
            ->where('is_active', true)
            ->orderBy('id')
            ->get();

        $existingDoctorIds = DoctorPasscode::query()
            ->where('period_year', $periodYear)
            ->pluck('doctor_id')
            ->flip()
            ->all();

        $created = 0;
        $skipped = 0;

        foreach ($activeDoctors as $doctor) {
            if (isset($existingDoctorIds[$doctor->id])) {
                $skipped++;

                continue;
            }

            $code = $this->generateUniqueCode();

            DoctorPasscode::query()->create([
                'doctor_id' => $doctor->id,
                'period_year' => $periodYear,
                'open_month' => $openMonth,
                'passcode_encrypted' => Crypt::encryptString($code),
                'passcode_hash' => $this->hashPasscode($code),
                'generated_at' => now(),
            ]);

            $created++;
        }

        return [
            'created' => $created,
            'skipped' => $skipped,
        ];
    }

    public function regenerateForDoctor(Doctor $doctor, int $periodYear, int $openMonth): DoctorPasscode
    {
        $existing = DoctorPasscode::query()
            ->where('doctor_id', $doctor->id)
            ->where('period_year', $periodYear)
            ->first();

        $code = $this->generateUniqueCode($existing?->passcode_hash);

        return DoctorPasscode::query()->updateOrCreate(
            [
                'doctor_id' => $doctor->id,
                'period_year' => $periodYear,
            ],
            [
                'open_month' => $openMonth,
                'passcode_encrypted' => Crypt::encryptString($code),
                'passcode_hash' => $this->hashPasscode($code),
                'generated_at' => now(),
                'wa_sent_at' => null,
                'wa_sent_method' => null,
            ]
        );
    }

    public function markWaSent(DoctorPasscode $passcode, string $method): DoctorPasscode
    {
        if (! in_array($method, DoctorPasscode::WA_METHODS, true)) {
            throw new InvalidArgumentException("Metode pengiriman WA tidak valid: {$method}");
        }

        $passcode->forceFill([
            'wa_sent_at' => now(),
            'wa_sent_method' => $method,
        ])->save();

        return $passcode;
    }

    public function resetWaSent(DoctorPasscode $passcode): DoctorPasscode
    {
        $passcode->forceFill([
            'wa_sent_at' => null,
            'wa_sent_method' => null,
        ])->save();

        return $passcode;
    }

    /**
     * @return array{
     *     sent: bool,
     *     method: ?string,
     *     method_label: ?string,
     *     sent_at: ?string,
     *     sent_at_label: ?string,
     *     update_url: string
     * }
     */
    public function formatWaStatus(DoctorPasscode $passcode, string $updateUrl): array
    {
        $sentAt = $passcode->wa_sent_at?->copy()->timezone('Asia/Jakarta');

        return [
            'sent' => $sentAt !== null,
            'method' => $passcode->wa_sent_method,
            'method_label' => match ($passcode->wa_sent_method) {
                DoctorPasscode::WA_METHOD_COPY => 'Copy WA',
                DoctorPasscode::WA_METHOD_WA_ME => 'wa.me',
                DoctorPasscode::WA_METHOD_MANUAL => 'Manual',
                default => null,
            },
            'sent_at' => $sentAt?->toIso8601String(),
            'sent_at_label' => $sentAt !== null ? $sentAt->format('d/m/Y H:i').' WIB' : null,
            'update_url' => $updateUrl,
        ];
    }

    /**
     * Summarize WA invitation delivery and proposal submission progress among active doctors.
     *
     * @return array{
     *     active_doctors_count: int,
     *     wa_sent_count: int,
     *     wa_sent_submitted_count: int,
     *     wa_sent_not_submitted_count: int,
     *     wa_sent_submitted_percent: int,
     *     wa_sent_not_submitted_percent: int
     * }
     */
    public function summarizeWaDelivery(int $periodYear): array
    {
        $activeDoctorsCount = Doctor::query()
            ->where('is_active', true)
            ->count();

        $waSentBaseQuery = Doctor::query()
            ->where('is_active', true)
            ->whereHas('passcodes', fn ($q) => $q
                ->where('period_year', $periodYear)
                ->whereNotNull('wa_sent_at'));

        $waSentCount = (clone $waSentBaseQuery)->count();
        $waSentSubmittedCount = (clone $waSentBaseQuery)
            ->whereHas('proposals', fn ($q) => $q->where('period_year', $periodYear))
            ->count();
        $waSentNotSubmittedCount = max(0, $waSentCount - $waSentSubmittedCount);

        $submittedPercent = $waSentCount > 0
            ? (int) round(($waSentSubmittedCount / $waSentCount) * 100)
            : 0;
        $notSubmittedPercent = $waSentCount > 0
            ? 100 - $submittedPercent
            : 0;

        return [
            'active_doctors_count' => $activeDoctorsCount,
            'wa_sent_count' => $waSentCount,
            'wa_sent_submitted_count' => $waSentSubmittedCount,
            'wa_sent_not_submitted_count' => $waSentNotSubmittedCount,
            'wa_sent_submitted_percent' => $submittedPercent,
            'wa_sent_not_submitted_percent' => $notSubmittedPercent,
        ];
    }

    public function decryptCode(DoctorPasscode $passcode): string
    {
        return Crypt::decryptString($passcode->passcode_encrypted);
    }

    /**
     * Verify a 6-digit passcode against Admin and Doctor passcodes with period rules.
     *
     * @return array{
     *     status: string,
     *     message: string,
     *     doctor: ?Doctor,
     *     passcode: ?DoctorPasscode,
     *     period_year: ?int,
     *     has_submitted: bool
     * }
     */
    public function verify(string $inputCode, ?Carbon $now = null): array
    {
        $code = trim($inputCode);

        if (preg_match('/^\d{6}$/', $code) !== 1) {
            return $this->result('invalid', 'Passcode harus berupa 6 digit angka.');
        }

        $adminPasscode = (string) config('formulary.admin_passcode', '');
        if ($adminPasscode !== '' && hash_equals($adminPasscode, $code)) {
            return $this->result('admin', 'Selamat Datang, Admin Farmasi');
        }

        $passcode = DoctorPasscode::query()
            ->with('doctor')
            ->where('passcode_hash', $this->hashPasscode($code))
            ->first();

        if ($passcode === null || $passcode->doctor === null || ! $passcode->doctor->is_active) {
            return $this->result('invalid', 'Passcode tidak valid. Silakan periksa kembali dan coba lagi.');
        }

        $currentTime = ($now ?? Carbon::now('Asia/Jakarta'))->copy()->timezone('Asia/Jakarta');
        $period = FormularyPeriod::query()->where('period_year', $passcode->period_year)->first();

        $isOpen = $period !== null ? (bool) $period->is_open : false;
        $hasSubmitted = Proposal::query()
            ->where('doctor_id', $passcode->doctor_id)
            ->where('period_year', $passcode->period_year)
            ->exists();

        $doctor = $passcode->doctor;
        $periodYear = (int) $passcode->period_year;

        if ($currentTime->year > $periodYear) {
            return $this->result(
                'expired',
                'Passcode sudah tidak berlaku karena periode tahun telah berakhir.',
                $doctor,
                $passcode,
                $periodYear,
                $hasSubmitted
            );
        }

        $effectivePeriod = $period ?? new FormularyPeriod([
            'period_year' => $periodYear,
            'open_month' => (int) $passcode->open_month,
        ]);

        $startDate = $effectivePeriod->effectiveStartDate();
        $endDate = $effectivePeriod->effectiveEndDate();
        $dateRange = $effectivePeriod->formatDateRange();
        $today = $currentTime->copy()->startOfDay();

        if ($today->lt($startDate)) {
            return $this->result(
                'not_open',
                "Formulir Usulan Obat Formularium {$periodYear} belum dibuka. Pengisian dibuka pada {$dateRange}.",
                $doctor,
                $passcode,
                $periodYear,
                $hasSubmitted
            );
        }

        if ($today->betweenIncluded($startDate, $endDate)) {
            if ($isOpen) {
                return $this->result(
                    'doctor_full',
                    "Selamat Datang, {$doctor->name}",
                    $doctor,
                    $passcode,
                    $periodYear,
                    $hasSubmitted
                );
            }

            if ($hasSubmitted) {
                return $this->result(
                    'doctor_read_only',
                    "Selamat Datang, {$doctor->name}",
                    $doctor,
                    $passcode,
                    $periodYear,
                    true
                );
            }

            return $this->result(
                'not_open',
                'Formulir Usulan Obat sedang ditutup sementara.',
                $doctor,
                $passcode,
                $periodYear,
                false
            );
        }

        if ($hasSubmitted) {
            return $this->result(
                'doctor_read_only',
                "Selamat Datang, {$doctor->name}",
                $doctor,
                $passcode,
                $periodYear,
                true
            );
        }

        return $this->result(
            'expired',
            'Periode pengisian Formulir Usulan Obat telah berakhir.',
            $doctor,
            $passcode,
            $periodYear,
            false
        );
    }

    public function buildWhatsappMessage(Doctor $doctor, DoctorPasscode $passcode, FormularyPeriod $period): string
    {
        $dateRange = $period->formatDateRange();
        $appUrl = rtrim((string) config('app.url'), '/');
        $code = $this->decryptCode($passcode);

        return implode("\n", [
            "Assalamu'alaikum wr. wb.",
            "Yth. {$doctor->name},",
            '',
            "Dengan hormat, kami menginformasikan pembukaan pengisian Formulir Usulan Obat Formularium Tahun {$period->period_year} RS Aisyiyah Siti Fatimah Tulangan pada tanggal {$dateRange}.",
            '',
            'Silakan mengakses tautan berikut:',
            $appUrl,
            '',
            "Passcode 6 Digit Anda: *{$code}*",
            '',
            'Catatan: Passcode bersifat pribadi, berlaku pada periode pembukaan formulir, dan setiap dokter dapat mengisi formulir satu kali (serta memantau status usulan di halaman Rekapitulasi).',
            '',
            'Terima kasih atas partisipasi dan kerja sama Dokter.',
            "Wassalamu'alaikum wr. wb.",
            'Instalasi Farmasi — RS Aisyiyah Siti Fatimah Tulangan',
        ]);
    }

    public function buildWhatsappUrl(Doctor $doctor, string $message): ?string
    {
        $normalized = PhoneNormalizer::normalize($doctor->phone);

        if ($normalized === null) {
            return null;
        }

        return 'https://wa.me/'.$normalized.'?text='.rawurlencode($message);
    }

    /**
     * @return array{
     *     status: string,
     *     message: string,
     *     doctor: ?Doctor,
     *     passcode: ?DoctorPasscode,
     *     period_year: ?int,
     *     has_submitted: bool
     * }
     */
    private function result(
        string $status,
        string $message,
        ?Doctor $doctor = null,
        ?DoctorPasscode $passcode = null,
        ?int $periodYear = null,
        bool $hasSubmitted = false
    ): array {
        return [
            'status' => $status,
            'message' => $message,
            'doctor' => $doctor,
            'passcode' => $passcode,
            'period_year' => $periodYear,
            'has_submitted' => $hasSubmitted,
        ];
    }
}
