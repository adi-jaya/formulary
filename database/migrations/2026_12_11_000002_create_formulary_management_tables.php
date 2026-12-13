<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('formulary_periods', function (Blueprint $table): void {
            $table->id();
            $table->unsignedSmallInteger('period_year')->unique();
            $table->unsignedTinyInteger('open_month');
            $table->boolean('is_open')->default(false);
            $table->string('updated_by')->nullable();
            $table->timestamps();
        });

        Schema::create('doctor_passcodes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('doctor_id')->constrained('doctors')->cascadeOnDelete();
            $table->unsignedSmallInteger('period_year')->index();
            $table->unsignedTinyInteger('open_month');
            $table->text('passcode_encrypted');
            $table->string('passcode_hash', 64)->unique();
            $table->timestamp('generated_at');
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();

            $table->unique(['doctor_id', 'period_year']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('doctor_passcodes');
        Schema::dropIfExists('formulary_periods');
    }
};
