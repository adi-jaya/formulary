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
            $table->unsignedBigInteger('doctor_id')->nullable()->after('id');
            $table->unsignedTinyInteger('period_month')->nullable()->after('period_year')->index();
            $table->index(['doctor_id', 'period_year']);
        });

        if (Schema::getConnection()->getDriverName() === 'sqlite') {
            DB::statement(
                'CREATE UNIQUE INDEX proposals_doctor_period_unique ON proposals (doctor_id, period_year) WHERE doctor_id IS NOT NULL'
            );
        }

        Schema::table('proposal_items', function (Blueprint $table): void {
            $table->string('sik2_medicine_code', 32)->nullable()->after('proposal_id')->index();
            $table->string('active_ingredient')->nullable()->after('medicine_name')->index();
            $table->decimal('base_price', 15, 2)->nullable()->after('principal_name');
            $table->decimal('purchase_price', 15, 2)->nullable()->after('base_price');
            $table->decimal('apol_price', 15, 2)->nullable()->after('purchase_price');
            $table->decimal('principle_offer_price', 15, 2)->nullable()->after('apol_price');
            $table->text('vendor_notes')->nullable()->after('review_notes');
        });

        DB::table('proposal_items')->where('review_status', 'approved')->update(['review_status' => 'disetujui']);
        DB::table('proposal_items')->where('review_status', 'substituted')->update(['review_status' => 'dipertimbangkan']);
        DB::table('proposal_items')->where('review_status', 'rejected')->update(['review_status' => 'ditolak']);
    }

    public function down(): void
    {
        Schema::disableForeignKeyConstraints();

        try {
            DB::table('proposal_items')->where('review_status', 'disetujui')->update(['review_status' => 'approved']);
            DB::table('proposal_items')->where('review_status', 'dipertimbangkan')->update(['review_status' => 'substituted']);
            DB::table('proposal_items')->where('review_status', 'ditolak')->update(['review_status' => 'rejected']);

            Schema::table('proposal_items', function (Blueprint $table): void {
                $table->dropIndex(['sik2_medicine_code']);
                $table->dropIndex(['active_ingredient']);
                $table->dropColumn([
                    'sik2_medicine_code',
                    'active_ingredient',
                    'base_price',
                    'purchase_price',
                    'apol_price',
                    'principle_offer_price',
                    'vendor_notes',
                ]);
            });

            if (Schema::getConnection()->getDriverName() === 'sqlite') {
                DB::statement('DROP INDEX IF EXISTS proposals_doctor_period_unique');
            }

            Schema::table('proposals', function (Blueprint $table): void {
                $table->dropIndex(['doctor_id', 'period_year']);
                $table->dropIndex(['period_month']);
                $table->dropColumn(['doctor_id', 'period_month']);
            });
        } finally {
            Schema::enableForeignKeyConstraints();
        }
    }
};
