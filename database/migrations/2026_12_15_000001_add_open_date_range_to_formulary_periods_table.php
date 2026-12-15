<?php

declare(strict_types=1);

use Carbon\Carbon;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('formulary_periods', function (Blueprint $table): void {
            if (! Schema::hasColumn('formulary_periods', 'open_starts_at')) {
                $table->date('open_starts_at')->nullable()->after('open_month');
            }

            if (! Schema::hasColumn('formulary_periods', 'open_ends_at')) {
                $table->date('open_ends_at')->nullable()->after('open_starts_at');
            }
        });

        $periods = DB::table('formulary_periods')
            ->select(['id', 'period_year', 'open_month', 'open_starts_at', 'open_ends_at'])
            ->where(function ($query): void {
                $query->whereNull('open_starts_at')
                    ->orWhereNull('open_ends_at');
            })
            ->get();

        foreach ($periods as $period) {
            $year = (int) $period->period_year;
            $month = max(1, min(12, (int) $period->open_month));
            $monthStart = Carbon::create($year, $month, 1, 0, 0, 0, 'Asia/Jakarta')->startOfMonth();
            $monthEnd = $monthStart->copy()->endOfMonth();

            DB::table('formulary_periods')
                ->where('id', $period->id)
                ->update([
                    'open_starts_at' => $period->open_starts_at ?? $monthStart->toDateString(),
                    'open_ends_at' => $period->open_ends_at ?? $monthEnd->toDateString(),
                ]);
        }
    }

    public function down(): void
    {
        Schema::table('formulary_periods', function (Blueprint $table): void {
            if (Schema::hasColumn('formulary_periods', 'open_ends_at')) {
                $table->dropColumn('open_ends_at');
            }

            if (Schema::hasColumn('formulary_periods', 'open_starts_at')) {
                $table->dropColumn('open_starts_at');
            }
        });
    }
};
