<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('doctors', function (Blueprint $table): void {
            $table->id();
            $table->string('sik2_code', 32)->unique();
            $table->string('name')->index();
            $table->string('specialty', 100)->nullable();
            $table->string('phone', 32)->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();
        });

        Schema::create('principals', function (Blueprint $table): void {
            $table->id();
            $table->string('sik2_code', 32)->unique();
            $table->string('name')->index();
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();
        });

        Schema::create('medicines', function (Blueprint $table): void {
            $table->id();
            $table->string('sik2_code', 32)->unique();
            $table->string('name')->index();
            $table->string('active_ingredient')->nullable()->index();
            $table->string('principal_sik2_code', 32)->nullable()->index();
            $table->string('principal_name')->nullable()->index();
            $table->decimal('base_price', 15, 2)->default(0);
            $table->decimal('purchase_price', 15, 2)->default(0);
            $table->boolean('is_active')->default(true)->index();
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('medicines');
        Schema::dropIfExists('principals');
        Schema::dropIfExists('doctors');
    }
};
