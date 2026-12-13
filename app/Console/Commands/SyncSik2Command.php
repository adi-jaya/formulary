<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Sik2SyncService;
use Illuminate\Console\Command;
use Throwable;

class SyncSik2Command extends Command
{
    /**
     * @var string
     */
    protected $signature = 'formulary:sync-sik2 {--only= : Sinkronisasi sebagian saja (doctors|principals|medicines)}';

    /**
     * @var string
     */
    protected $description = 'Menyinkronkan data dokter, principle, dan obat aktif dari SIMRS (sik2) ke SQLite lokal';

    public function handle(Sik2SyncService $syncService): int
    {
        $only = trim((string) ($this->option('only') ?? ''));

        if ($only !== '' && ! in_array($only, ['doctors', 'principals', 'medicines'], true)) {
            $this->error("Opsi --only tidak valid: '{$only}'. Gunakan doctors, principals, atau medicines.");

            return self::FAILURE;
        }

        $this->info('Menyinkronkan data dari SIMRS (sik2)...');

        try {
            if ($only === 'doctors') {
                $count = $syncService->syncDoctors();
                $this->info("Sinkronisasi dokter berhasil: {$count} dokter aktif.");

                return self::SUCCESS;
            }

            if ($only === 'principals') {
                $count = $syncService->syncPrincipals();
                $this->info("Sinkronisasi principle berhasil: {$count} principle.");

                return self::SUCCESS;
            }

            if ($only === 'medicines') {
                $count = $syncService->syncMedicines();
                $this->info("Sinkronisasi obat berhasil: {$count} obat aktif.");

                return self::SUCCESS;
            }

            $result = $syncService->syncAll();
            $this->info(sprintf(
                'Sinkronisasi sik2 berhasil: %d dokter, %d principle, %d obat aktif (%s).',
                $result['doctors'],
                $result['principals'],
                $result['medicines'],
                $result['synced_at']
            ));

            return self::SUCCESS;
        } catch (Throwable $e) {
            $this->error("Sinkronisasi sik2 gagal: {$e->getMessage()}");

            return self::FAILURE;
        }
    }
}
