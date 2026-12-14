<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('doctor_passcodes', function (Blueprint $table): void {
            $table->timestamp('wa_sent_at')->nullable()->after('last_used_at');
            $table->string('wa_sent_method', 20)->nullable()->after('wa_sent_at');
        });
    }

    public function down(): void
    {
        Schema::table('doctor_passcodes', function (Blueprint $table): void {
            if (Schema::hasColumns('doctor_passcodes', ['wa_sent_at', 'wa_sent_method'])) {
                $table->dropColumn(['wa_sent_at', 'wa_sent_method']);
            }
        });
    }
};
