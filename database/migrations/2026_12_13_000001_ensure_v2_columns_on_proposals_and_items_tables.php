<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('proposals', function (Blueprint $table): void {
            if (! Schema::hasColumn('proposals', 'doctor_id')) {
                $table->unsignedBigInteger('doctor_id')->nullable()->after('id');
            }
            if (! Schema::hasColumn('proposals', 'period_month')) {
                $table->unsignedTinyInteger('period_month')->nullable()->after('period_year');
            }
        });

        if (Schema::getConnection()->getDriverName() === 'sqlite') {
            DB::statement('CREATE INDEX IF NOT EXISTS proposals_period_month_index ON proposals (period_month)');
            DB::statement('CREATE INDEX IF NOT EXISTS proposals_doctor_id_period_year_index ON proposals (doctor_id, period_year)');
            DB::statement(
                'CREATE UNIQUE INDEX IF NOT EXISTS proposals_doctor_period_unique ON proposals (doctor_id, period_year) WHERE doctor_id IS NOT NULL'
            );
        }

        Schema::table('proposal_items', function (Blueprint $table): void {
            if (! Schema::hasColumn('proposal_items', 'sik2_medicine_code')) {
                $table->string('sik2_medicine_code', 32)->nullable()->after('proposal_id');
            }
            if (! Schema::hasColumn('proposal_items', 'active_ingredient')) {
                $table->string('active_ingredient')->nullable()->after('medicine_name');
            }
            if (! Schema::hasColumn('proposal_items', 'base_price')) {
                $table->decimal('base_price', 15, 2)->nullable()->after('principal_name');
            }
            if (! Schema::hasColumn('proposal_items', 'purchase_price')) {
                $table->decimal('purchase_price', 15, 2)->nullable()->after('base_price');
            }
            if (! Schema::hasColumn('proposal_items', 'apol_price')) {
                $table->decimal('apol_price', 15, 2)->nullable()->after('purchase_price');
            }
            if (! Schema::hasColumn('proposal_items', 'principle_offer_price')) {
                $table->decimal('principle_offer_price', 15, 2)->nullable()->after('apol_price');
            }
            if (! Schema::hasColumn('proposal_items', 'vendor_notes')) {
                $table->text('vendor_notes')->nullable()->after('review_notes');
            }
        });

        if (Schema::getConnection()->getDriverName() === 'sqlite') {
            DB::statement('CREATE INDEX IF NOT EXISTS proposal_items_sik2_medicine_code_index ON proposal_items (sik2_medicine_code)');
            DB::statement('CREATE INDEX IF NOT EXISTS proposal_items_active_ingredient_index ON proposal_items (active_ingredient)');
        }

        DB::table('proposal_items')->where('review_status', 'approved')->update(['review_status' => 'disetujui']);
        DB::table('proposal_items')->where('review_status', 'substituted')->update(['review_status' => 'dipertimbangkan']);
        DB::table('proposal_items')->where('review_status', 'rejected')->update(['review_status' => 'ditolak']);
    }

    public function down(): void
    {
        // Additive repair migration; intentionally left non-destructive.
    }
};
