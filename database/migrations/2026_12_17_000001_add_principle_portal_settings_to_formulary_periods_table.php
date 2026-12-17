<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('formulary_periods', function (Blueprint $table): void {
            if (! Schema::hasColumn('formulary_periods', 'principle_open_starts_at')) {
                $table->date('principle_open_starts_at')->nullable()->after('is_open');
            }

            if (! Schema::hasColumn('formulary_periods', 'principle_open_ends_at')) {
                $table->date('principle_open_ends_at')->nullable()->after('principle_open_starts_at');
            }

            if (! Schema::hasColumn('formulary_periods', 'is_principle_open')) {
                $table->boolean('is_principle_open')->default(false)->after('principle_open_ends_at');
            }

            if (! Schema::hasColumn('formulary_periods', 'principle_allowed_statuses')) {
                $table->json('principle_allowed_statuses')->nullable()->after('is_principle_open');
            }

            if (! Schema::hasColumn('formulary_periods', 'principle_show_base_price')) {
                $table->boolean('principle_show_base_price')->default(true)->after('principle_allowed_statuses');
            }

            if (! Schema::hasColumn('formulary_periods', 'principle_show_apol_price')) {
                $table->boolean('principle_show_apol_price')->default(true)->after('principle_show_base_price');
            }
        });
    }

    public function down(): void
    {
        Schema::table('formulary_periods', function (Blueprint $table): void {
            if (Schema::hasColumn('formulary_periods', 'principle_show_apol_price')) {
                $table->dropColumn('principle_show_apol_price');
            }

            if (Schema::hasColumn('formulary_periods', 'principle_show_base_price')) {
                $table->dropColumn('principle_show_base_price');
            }

            if (Schema::hasColumn('formulary_periods', 'principle_allowed_statuses')) {
                $table->dropColumn('principle_allowed_statuses');
            }

            if (Schema::hasColumn('formulary_periods', 'is_principle_open')) {
                $table->dropColumn('is_principle_open');
            }

            if (Schema::hasColumn('formulary_periods', 'principle_open_ends_at')) {
                $table->dropColumn('principle_open_ends_at');
            }

            if (Schema::hasColumn('formulary_periods', 'principle_open_starts_at')) {
                $table->dropColumn('principle_open_starts_at');
            }
        });
    }
};
