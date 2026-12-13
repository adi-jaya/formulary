<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Doctor;
use App\Models\Medicine;
use App\Models\Principal;
use App\Support\PhoneNormalizer;
use App\Support\TextNormalizer;
use Carbon\CarbonInterface;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

class Sik2SyncService
{
    private const int UPSERT_CHUNK_SIZE = 200;

    private const int DEACTIVATE_CHUNK_SIZE = 500;

    /**
     * Synchronize doctors, principals, and active non-alkes medicines from sik2.
     *
     * @return array{doctors: int, principals: int, medicines: int, synced_at: string}
     */
    public function syncAll(): array
    {
        return [
            'doctors' => $this->syncDoctors(),
            'principals' => $this->syncPrincipals(),
            'medicines' => $this->syncMedicines(),
            'synced_at' => now()->toIso8601String(),
        ];
    }

    /**
     * Synchronize active doctors and their specialties from sik2.
     */
    public function syncDoctors(): int
    {
        $sourceRows = $this->fetchFromSik2(function (Connection $conn): Collection {
            return $conn->table('dokter')
                ->leftJoin('spesialis', 'dokter.kd_sps', '=', 'spesialis.kd_sps')
                ->select([
                    'dokter.kd_dokter',
                    'dokter.nm_dokter',
                    'spesialis.nm_sps',
                    'dokter.no_telp',
                ])
                ->where('dokter.status', '1')
                ->get();
        });

        $now = now();
        /** @var array<string, array<string, mixed>> $deduped */
        $deduped = [];

        foreach ($sourceRows as $row) {
            $sik2Code = trim((string) ($row->kd_dokter ?? ''));
            $name = TextNormalizer::collapseWhitespace((string) ($row->nm_dokter ?? ''));

            if ($sik2Code === '' || $sik2Code === '-' || $name === '' || $name === '-') {
                continue;
            }

            $rawSpecialty = TextNormalizer::collapseWhitespace($row->nm_sps !== null ? (string) $row->nm_sps : null);
            $specialty = ($rawSpecialty === '' || preg_match('/^-+$/', $rawSpecialty) === 1) ? null : $rawSpecialty;

            $deduped[$sik2Code] = [
                'sik2_code' => $sik2Code,
                'name' => $name,
                'specialty' => $specialty,
                'phone' => PhoneNormalizer::normalize($row->no_telp !== null ? (string) $row->no_telp : null),
                'is_active' => true,
                'synced_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        $rows = array_values($deduped);
        $activeCodes = array_keys($deduped);

        DB::transaction(function () use ($rows, $activeCodes, $now): void {
            foreach (array_chunk($rows, self::UPSERT_CHUNK_SIZE) as $chunk) {
                Doctor::upsert(
                    $chunk,
                    ['sik2_code'],
                    ['name', 'specialty', 'phone', 'is_active', 'synced_at', 'updated_at']
                );
            }

            $this->deactivateMissing(Doctor::class, $activeCodes, $now);
        });

        return count($rows);
    }

    /**
     * Synchronize pharmaceutical principals from sik2.
     */
    public function syncPrincipals(): int
    {
        $sourceRows = $this->fetchFromSik2(function (Connection $conn): Collection {
            return $conn->table('industrifarmasi')
                ->select(['kode_industri', 'nama_industri'])
                ->get();
        });

        $now = now();
        /** @var array<string, array<string, mixed>> $deduped */
        $deduped = [];

        foreach ($sourceRows as $row) {
            $sik2Code = trim((string) ($row->kode_industri ?? ''));
            if ($sik2Code === '' || $sik2Code === '-') {
                continue;
            }

            $name = TextNormalizer::normalizePrincipal($row->nama_industri !== null ? (string) $row->nama_industri : null);
            if ($name === null) {
                continue;
            }

            $deduped[$sik2Code] = [
                'sik2_code' => $sik2Code,
                'name' => $name,
                'synced_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        $rows = array_values($deduped);

        DB::transaction(function () use ($rows): void {
            foreach (array_chunk($rows, self::UPSERT_CHUNK_SIZE) as $chunk) {
                Principal::upsert(
                    $chunk,
                    ['sik2_code'],
                    ['name', 'synced_at', 'updated_at']
                );
            }
        });

        return count($rows);
    }

    /**
     * Synchronize active non-alkes medicines from sik2.
     */
    public function syncMedicines(): int
    {
        $excludedCodes = array_values(array_filter(
            (array) config('formulary.excluded_medicine_type_codes', ['JB03', 'JB04', 'J020', 'J019', 'J018', 'JB05'])
        ));

        $sourceRows = $this->fetchFromSik2(function (Connection $conn) use ($excludedCodes): Collection {
            $query = $conn->table('databarang')
                ->leftJoin('industrifarmasi', 'databarang.kode_industri', '=', 'industrifarmasi.kode_industri')
                ->select([
                    'databarang.kode_brng',
                    'databarang.nama_brng',
                    'databarang.letak_barang',
                    'databarang.kode_industri',
                    'industrifarmasi.nama_industri',
                    'databarang.dasar',
                    'databarang.h_beli',
                ])
                ->where('databarang.status', '1');

            if ($excludedCodes !== []) {
                $query->where(function ($q) use ($excludedCodes): void {
                    $q->whereNull('databarang.kdjns')
                        ->orWhereNotIn('databarang.kdjns', $excludedCodes);
                });
            }

            return $query->get();
        });

        $now = now();
        /** @var array<string, array<string, mixed>> $deduped */
        $deduped = [];

        foreach ($sourceRows as $row) {
            $sik2Code = trim((string) ($row->kode_brng ?? ''));
            $name = TextNormalizer::collapseWhitespace((string) ($row->nama_brng ?? ''));

            if ($sik2Code === '' || $sik2Code === '-' || $name === '' || $name === '-') {
                continue;
            }

            $rawPrincipalCode = trim((string) ($row->kode_industri ?? ''));
            $principalCode = ($rawPrincipalCode === '' || $rawPrincipalCode === '-') ? null : $rawPrincipalCode;

            $deduped[$sik2Code] = [
                'sik2_code' => $sik2Code,
                'name' => $name,
                'active_ingredient' => TextNormalizer::normalizeActiveIngredient(
                    $row->letak_barang !== null ? (string) $row->letak_barang : null
                ),
                'principal_sik2_code' => $principalCode,
                'principal_name' => TextNormalizer::normalizePrincipal(
                    $row->nama_industri !== null ? (string) $row->nama_industri : null
                ),
                'base_price' => max(0.0, round((float) ($row->dasar ?? 0), 2)),
                'purchase_price' => max(0.0, round((float) ($row->h_beli ?? 0), 2)),
                'is_active' => true,
                'synced_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        $rows = array_values($deduped);
        $activeCodes = array_keys($deduped);

        DB::transaction(function () use ($rows, $activeCodes, $now): void {
            foreach (array_chunk($rows, self::UPSERT_CHUNK_SIZE) as $chunk) {
                Medicine::upsert(
                    $chunk,
                    ['sik2_code'],
                    [
                        'name',
                        'active_ingredient',
                        'principal_sik2_code',
                        'principal_name',
                        'base_price',
                        'purchase_price',
                        'is_active',
                        'synced_at',
                        'updated_at',
                    ]
                );
            }

            $this->deactivateMissing(Medicine::class, $activeCodes, $now);
        });

        return count($rows);
    }

    private function sik2Connection(): Connection
    {
        return DB::connection((string) config('formulary.sik2_connection', 'sik2'));
    }

    /**
     * Execute a read-only query against sik2 and wrap connection failures cleanly.
     *
     * @template TReturn
     *
     * @param  callable(Connection): TReturn  $callback
     * @return TReturn
     */
    private function fetchFromSik2(callable $callback): mixed
    {
        try {
            return $callback($this->sik2Connection());
        } catch (Throwable $e) {
            Log::warning('Sinkronisasi sik2 gagal', ['error' => $e->getMessage()]);

            throw new RuntimeException("Gagal terhubung ke database SIMRS (sik2): {$e->getMessage()}", 0, $e);
        }
    }

    /**
     * Deactivate records not present in activeCodes without exceeding SQLite's bind parameter limit.
     *
     * @param  class-string<Model>  $modelClass
     * @param  list<string>  $activeCodes
     */
    private function deactivateMissing(string $modelClass, array $activeCodes, CarbonInterface $now): void
    {
        $activeLookup = array_flip($activeCodes);

        $inactiveIds = $modelClass::query()
            ->where('is_active', true)
            ->get(['id', 'sik2_code'])
            ->filter(fn (Model $record): bool => ! isset($activeLookup[(string) $record->getAttribute('sik2_code')]))
            ->pluck('id')
            ->all();

        foreach (array_chunk($inactiveIds, self::DEACTIVATE_CHUNK_SIZE) as $idChunk) {
            $modelClass::query()
                ->whereIn('id', $idChunk)
                ->update([
                    'is_active' => false,
                    'synced_at' => $now,
                ]);
        }
    }
}
