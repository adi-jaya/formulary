<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('principal_contacts', function (Blueprint $table): void {
            $table->id();
            $table->string('principal_key')->unique();
            $table->string('principal_name');
            $table->string('pic_name', 120)->nullable();
            $table->string('pic_phone', 32)->nullable();
            $table->timestamps();
        });

        Schema::create('principal_invitations', function (Blueprint $table): void {
            $table->id();
            $table->unsignedSmallInteger('period_year')->index();
            $table->string('principal_key')->index();
            $table->string('principal_name');
            $table->text('token_encrypted');
            $table->string('token_hash', 64)->unique();
            $table->string('access_override', 20)->nullable();
            $table->string('status', 20)->default('draft');
            $table->string('pic_name', 120)->nullable();
            $table->string('pic_phone', 32)->nullable();
            $table->text('offer_letter_url')->nullable();
            $table->timestamp('generated_at');
            $table->timestamp('last_accessed_at')->nullable();
            $table->timestamp('last_saved_at')->nullable();
            $table->timestamp('finalized_at')->nullable();
            $table->timestamp('wa_sent_at')->nullable();
            $table->string('wa_sent_method', 20)->nullable();
            $table->timestamps();

            $table->unique(['period_year', 'principal_key']);
        });

        Schema::create('principal_offers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('principal_invitation_id')->constrained('principal_invitations')->cascadeOnDelete();
            $table->unsignedSmallInteger('period_year')->index();
            $table->string('principal_key')->index();
            $table->string('medicine_key')->index();
            $table->string('medicine_name');
            $table->string('availability_status', 20)->nullable();
            $table->decimal('offer_price', 15, 2)->nullable();
            $table->string('packaging_unit', 100)->nullable();
            $table->string('ppn_status', 20)->nullable();
            $table->text('principle_notes')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('applied_to_recap_at')->nullable();
            $table->string('applied_by', 120)->nullable();
            $table->decimal('applied_price', 15, 2)->nullable();
            $table->timestamps();

            $table->unique(['principal_invitation_id', 'medicine_key']);
            $table->index(['period_year', 'principal_key', 'medicine_key'], 'principal_offers_lookup_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('principal_offers');
        Schema::dropIfExists('principal_invitations');
        Schema::dropIfExists('principal_contacts');
    }
};
