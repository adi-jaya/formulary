<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\Carbon;
use Database\Factories\FormularyPeriodFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class FormularyPeriod extends Model
{
    /** @use HasFactory<FormularyPeriodFactory> */
    use HasFactory;

    /**
     * @var array<int, string>
     */
    private const array INDONESIAN_MONTHS = [
        1 => 'Januari',
        2 => 'Februari',
        3 => 'Maret',
        4 => 'April',
        5 => 'Mei',
        6 => 'Juni',
        7 => 'Juli',
        8 => 'Agustus',
        9 => 'September',
        10 => 'Oktober',
        11 => 'November',
        12 => 'Desember',
    ];

    /**
     * @var array<int, string>
     */
    private const array INDONESIAN_SHORT_MONTHS = [
        1 => 'Jan',
        2 => 'Feb',
        3 => 'Mar',
        4 => 'Apr',
        5 => 'Mei',
        6 => 'Jun',
        7 => 'Jul',
        8 => 'Agu',
        9 => 'Sep',
        10 => 'Okt',
        11 => 'Nov',
        12 => 'Des',
    ];

    /**
     * @var list<string>
     */
    protected $fillable = [
        'period_year',
        'open_month',
        'open_starts_at',
        'open_ends_at',
        'is_open',
        'principle_open_starts_at',
        'principle_open_ends_at',
        'is_principle_open',
        'principle_allowed_statuses',
        'principle_show_base_price',
        'principle_show_apol_price',
        'updated_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'period_year' => 'integer',
            'open_month' => 'integer',
            'open_starts_at' => 'date',
            'open_ends_at' => 'date',
            'is_open' => 'boolean',
            'principle_open_starts_at' => 'date',
            'principle_open_ends_at' => 'date',
            'is_principle_open' => 'boolean',
            'principle_allowed_statuses' => 'array',
            'principle_show_base_price' => 'boolean',
            'principle_show_apol_price' => 'boolean',
        ];
    }

    public function effectiveStartDate(): Carbon
    {
        if ($this->open_starts_at !== null) {
            return Carbon::createFromFormat('Y-m-d', $this->open_starts_at->toDateString(), 'Asia/Jakarta')->startOfDay();
        }

        $month = max(1, min(12, (int) $this->open_month));

        return Carbon::create((int) $this->period_year, $month, 1, 0, 0, 0, 'Asia/Jakarta')
            ->startOfMonth()
            ->startOfDay();
    }

    public function effectiveEndDate(): Carbon
    {
        if ($this->open_ends_at !== null) {
            return Carbon::createFromFormat('Y-m-d', $this->open_ends_at->toDateString(), 'Asia/Jakarta')->startOfDay();
        }

        $month = max(1, min(12, (int) $this->open_month));

        return Carbon::create((int) $this->period_year, $month, 1, 0, 0, 0, 'Asia/Jakarta')
            ->endOfMonth()
            ->startOfDay();
    }

    public function isWithinOpenWindow(Carbon $now): bool
    {
        $today = $now->copy()->timezone('Asia/Jakarta')->startOfDay();

        return $today->betweenIncluded($this->effectiveStartDate(), $this->effectiveEndDate());
    }

    public function isBeforeOpenWindow(Carbon $now): bool
    {
        $today = $now->copy()->timezone('Asia/Jakarta')->startOfDay();

        return $today->lt($this->effectiveStartDate());
    }

    public function isAfterOpenWindow(Carbon $now): bool
    {
        $today = $now->copy()->timezone('Asia/Jakarta')->startOfDay();

        return $today->gt($this->effectiveEndDate());
    }

    public function formatDateRange(bool $shortMonth = false): string
    {
        $start = $this->effectiveStartDate();
        $end = $this->effectiveEndDate();

        $startText = $this->formatIndonesianDate($start, $shortMonth);
        if ($start->isSameDay($end)) {
            return $startText;
        }

        $endText = $this->formatIndonesianDate($end, $shortMonth);

        return "{$startText} – {$endText}";
    }

    /**
     * @return array{open_starts_at: string, open_ends_at: string, open_month: int}
     */
    public static function defaultDatesForYear(int $periodYear, ?Carbon $now = null): array
    {
        $current = ($now ?? Carbon::now('Asia/Jakarta'))->copy()->timezone('Asia/Jakarta');

        if ($periodYear === $current->year) {
            $start = $current->copy()->startOfMonth();
            $end = $current->copy()->endOfMonth();
        } elseif ($periodYear > $current->year) {
            $start = Carbon::create($periodYear - 1, 12, 1, 0, 0, 0, 'Asia/Jakarta');
            $end = $start->copy()->endOfMonth();
        } else {
            $start = Carbon::create($periodYear, 12, 1, 0, 0, 0, 'Asia/Jakarta');
            $end = $start->copy()->endOfMonth();
        }

        return [
            'open_starts_at' => $start->toDateString(),
            'open_ends_at' => $end->toDateString(),
            'open_month' => (int) $start->month,
        ];
    }

    public function effectivePrincipleStartDate(): ?Carbon
    {
        if ($this->principle_open_starts_at === null) {
            return null;
        }

        return Carbon::createFromFormat('Y-m-d', $this->principle_open_starts_at->toDateString(), 'Asia/Jakarta')->startOfDay();
    }

    public function effectivePrincipleEndDate(): ?Carbon
    {
        if ($this->principle_open_ends_at === null) {
            return null;
        }

        return Carbon::createFromFormat('Y-m-d', $this->principle_open_ends_at->toDateString(), 'Asia/Jakarta')->startOfDay();
    }

    public function hasPrincipleDateRange(): bool
    {
        return $this->principle_open_starts_at !== null && $this->principle_open_ends_at !== null;
    }

    public function isWithinPrincipleOpenWindow(Carbon $now): bool
    {
        if (! $this->hasPrincipleDateRange()) {
            return false;
        }

        $today = $now->copy()->timezone('Asia/Jakarta')->startOfDay();

        return $today->betweenIncluded($this->effectivePrincipleStartDate(), $this->effectivePrincipleEndDate());
    }

    public function isBeforePrincipleOpenWindow(Carbon $now): bool
    {
        if (! $this->hasPrincipleDateRange()) {
            return false;
        }

        return $now->copy()->timezone('Asia/Jakarta')->startOfDay()->lt($this->effectivePrincipleStartDate());
    }

    public function isAfterPrincipleOpenWindow(Carbon $now): bool
    {
        if (! $this->hasPrincipleDateRange()) {
            return false;
        }

        return $now->copy()->timezone('Asia/Jakarta')->startOfDay()->gt($this->effectivePrincipleEndDate());
    }

    public function formatPrincipleDateRange(bool $shortMonth = false): ?string
    {
        if (! $this->hasPrincipleDateRange()) {
            return null;
        }

        $start = $this->effectivePrincipleStartDate();
        $end = $this->effectivePrincipleEndDate();

        if ($start === null || $end === null) {
            return null;
        }

        $startText = $this->formatIndonesianDate($start, $shortMonth);
        if ($start->isSameDay($end)) {
            return $startText;
        }

        $endText = $this->formatIndonesianDate($end, $shortMonth);

        return "{$startText} – {$endText}";
    }

    /**
     * @return list<string>
     */
    public function allowedPrincipleStatuses(): array
    {
        $configured = $this->principle_allowed_statuses;
        if (! is_array($configured) || $configured === []) {
            return ProposalItem::STATUSES;
        }

        $filtered = array_values(array_intersect(ProposalItem::STATUSES, $configured));

        return $filtered !== [] ? $filtered : ProposalItem::STATUSES;
    }

    public function showsBasePriceToPrinciple(): bool
    {
        return $this->principle_show_base_price ?? true;
    }

    public function showsApolPriceToPrinciple(): bool
    {
        return $this->principle_show_apol_price ?? true;
    }

    /**
     * @return array{open_starts_at: string, open_ends_at: string}
     */
    public static function defaultPrincipleDatesForYear(int $periodYear, ?Carbon $now = null): array
    {
        $current = ($now ?? Carbon::now('Asia/Jakarta'))->copy()->timezone('Asia/Jakarta')->startOfDay();
        $minStart = Carbon::create($periodYear - 1, 1, 1, 0, 0, 0, 'Asia/Jakarta')->startOfDay();
        $maxEnd = Carbon::create($periodYear, 12, 31, 0, 0, 0, 'Asia/Jakarta')->startOfDay();

        if ($current->betweenIncluded($minStart, $maxEnd)) {
            $end = $current->copy()->addDays(14);
            if ($end->gt($maxEnd)) {
                $end = $maxEnd->copy();
            }

            return [
                'open_starts_at' => $current->toDateString(),
                'open_ends_at' => $end->toDateString(),
            ];
        }

        $fallback = self::defaultDatesForYear($periodYear, $current);

        return [
            'open_starts_at' => $fallback['open_starts_at'],
            'open_ends_at' => $fallback['open_ends_at'],
        ];
    }

    private function formatIndonesianDate(Carbon $date, bool $shortMonth): string
    {
        $months = $shortMonth ? self::INDONESIAN_SHORT_MONTHS : self::INDONESIAN_MONTHS;
        $monthLabel = $months[(int) $date->month] ?? (string) $date->month;

        return sprintf('%d %s %d', $date->day, $monthLabel, $date->year);
    }
}
