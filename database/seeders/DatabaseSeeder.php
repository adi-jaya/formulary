<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // Data master (doctors, principals, medicines) disinkronkan langsung
        // dari database SIMRS sik2 melalui perintah: php artisan formulary:sync-sik2
    }
}
