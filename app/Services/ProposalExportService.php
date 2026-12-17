<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\FormularyPeriod;
use App\Models\PrincipalInvitation;
use App\Models\ProposalItem;
use App\Queries\ProposalItemRecapQuery;
use App\Support\SpreadsheetSanitizer;
use App\Support\TextNormalizer;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Border;
use OpenSpout\Common\Entity\Style\BorderPart;
use OpenSpout\Common\Entity\Style\Color;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Options;
use OpenSpout\Writer\XLSX\Writer;
use RuntimeException;
use ZipArchive;

class ProposalExportService
{
    public const string NO_PRINCIPAL_KEY = '__tanpa_principle__';

    /**
     * Generates a styled Batch Periode Excel XLSX file (3 sheets when scope='all', 1 sheet otherwise).
     *
     * @param  array<string, mixed>  $filters
     */
    public function generateBatchXlsx(array $filters = [], string $scope = 'all'): string
    {
        $options = $this->createBatchOptions();
        $tempPath = $this->createTempFilePath('formulary_batch_', 'xlsx');

        $writer = new Writer($options);
        $writer->openToFile($tempPath);

        $styles = $this->createStyles();

        $sheets = match ($scope) {
            'available' => [
                ['title' => 'Sudah Tersedia di SIMRS', 'availability' => 'available'],
            ],
            'unavailable' => [
                ['title' => 'Belum Tersedia di SIMRS', 'availability' => 'unavailable'],
            ],
            default => [
                ['title' => 'Daftar Obat', 'availability' => null],
                ['title' => 'Belum Tersedia di SIMRS', 'availability' => 'unavailable'],
                ['title' => 'Sudah Tersedia di SIMRS', 'availability' => 'available'],
            ],
        };

        foreach ($sheets as $index => $sheetSpec) {
            if ($index === 0) {
                $sheet = $writer->getCurrentSheet();
            } else {
                $sheet = $writer->addNewSheetAndMakeItCurrent();
            }
            $sheet->setName($sheetSpec['title']);

            $sheetFilters = $filters;
            if ($sheetSpec['availability'] !== null) {
                $sheetFilters['availability'] = $sheetSpec['availability'];
            } else {
                unset($sheetFilters['availability']);
            }

            $this->writeBatchSheet($writer, $sheetSpec['title'], $sheetFilters, $styles);
        }

        $writer->close();

        return $tempPath;
    }

    /**
     * Generates a deduplicated, vendor-safe XLSX file for a single principal.
     * Excludes purchase_price, doctor_name, proposal_date, clinical_justification, review_status, and review_notes.
     *
     * @param  array<string, mixed>  $filters
     */
    public function generatePrincipleXlsx(string $principalName, array $filters = []): string
    {
        $options = $this->createPrincipleOptions();
        $tempPath = $this->createTempFilePath('formulary_principle_', 'xlsx');

        $writer = new Writer($options);
        $writer->openToFile($tempPath);

        $styles = $this->createStyles();
        $displayPrincipal = ($principalName === '' || $principalName === self::NO_PRINCIPAL_KEY)
            ? 'Tanpa Principle'
            : $principalName;

        $writer->getCurrentSheet()->setName('Daftar Penawaran');

        $writer->addRow(Row::fromValues([
            'DAFTAR USULAN OBAT FORMULARIUM — '.$displayPrincipal,
        ], $styles['title']));

        $nowStr = Carbon::now('Asia/Jakarta')->translatedFormat('d F Y H:i').' WIB';
        $periodInfo = ! empty($filters['period_year']) ? "Periode Tahun: {$filters['period_year']} • " : '';
        $writer->addRow(Row::fromValues([
            "{$periodInfo}Dicetak pada: {$nowStr}",
        ], $styles['meta']));

        $writer->addRow(Row::fromValues(['']));

        $writer->addRow(Row::fromValues([
            'No',
            'Nama Obat',
            'Bahan Aktif',
            'Principle',
            'Jumlah Pengusul',
            'Harga Dasar',
            'Harga APOL',
            'Harga Penawaran Principle',
            'Catatan Farmasi',
            'Catatan Principle',
        ], $styles['header']));

        $query = $this->buildPrincipleFilteredQuery($principalName, $filters);

        /** @var array<string, array{
         *     medicine_name: string,
         *     active_ingredient: ?string,
         *     principal_name: string,
         *     doctors: array<string, true>,
         *     base_price: ?float,
         *     apol_price: ?float,
         *     principle_offer_price: ?float,
         *     vendor_notes: list<string>
         * }> $grouped */
        $grouped = [];

        foreach ($query->get() as $item) {
            $medName = TextNormalizer::collapseWhitespace((string) $item->medicine_name);
            if ($medName === '') {
                continue;
            }
            $medKey = mb_strtolower($medName);
            $doctorKey = $item->doctor_id !== null
                ? 'id:'.$item->doctor_id
                : 'name:'.mb_strtolower(TextNormalizer::collapseWhitespace((string) $item->doctor_name));

            if (! isset($grouped[$medKey])) {
                $grouped[$medKey] = [
                    'medicine_name' => $medName,
                    'active_ingredient' => TextNormalizer::collapseWhitespace($item->active_ingredient) ?: null,
                    'principal_name' => $displayPrincipal,
                    'doctors' => [],
                    'base_price' => $item->base_price !== null ? (float) $item->base_price : null,
                    'apol_price' => $item->apol_price !== null ? (float) $item->apol_price : null,
                    'principle_offer_price' => $item->principle_offer_price !== null ? (float) $item->principle_offer_price : null,
                    'vendor_notes' => [],
                ];
            }

            $grouped[$medKey]['doctors'][$doctorKey] = true;

            if ($grouped[$medKey]['active_ingredient'] === null && $item->active_ingredient !== null) {
                $ingredient = TextNormalizer::collapseWhitespace($item->active_ingredient);
                if ($ingredient !== '') {
                    $grouped[$medKey]['active_ingredient'] = $ingredient;
                }
            }
            if ($grouped[$medKey]['base_price'] === null && $item->base_price !== null) {
                $grouped[$medKey]['base_price'] = (float) $item->base_price;
            }
            if ($grouped[$medKey]['apol_price'] === null && $item->apol_price !== null) {
                $grouped[$medKey]['apol_price'] = (float) $item->apol_price;
            }
            if ($grouped[$medKey]['principle_offer_price'] === null && $item->principle_offer_price !== null) {
                $grouped[$medKey]['principle_offer_price'] = (float) $item->principle_offer_price;
            }

            $vendorNote = TextNormalizer::collapseWhitespace($item->vendor_notes);
            if ($vendorNote !== '' && ! in_array($vendorNote, $grouped[$medKey]['vendor_notes'], true)) {
                $grouped[$medKey]['vendor_notes'][] = $vendorNote;
            }
        }

        $no = 1;
        foreach ($grouped as $row) {
            $writer->addRow(Row::fromValues([
                $no++,
                SpreadsheetSanitizer::sanitizeCell($row['medicine_name']),
                $row['active_ingredient'] !== null ? SpreadsheetSanitizer::sanitizeCell($row['active_ingredient']) : '-',
                SpreadsheetSanitizer::sanitizeCell($row['principal_name']),
                count($row['doctors']),
                $row['base_price'] ?? '-',
                $row['apol_price'] ?? '-',
                $row['principle_offer_price'] ?? '',
                $row['vendor_notes'] !== [] ? SpreadsheetSanitizer::sanitizeCell(implode('; ', $row['vendor_notes'])) : '-',
                '',
            ], $styles['data']));
        }

        $writer->close();

        return $tempPath;
    }

    /**
     * Generates a ZIP archive containing one deduplicated XLSX file per distinct principal.
     *
     * @param  array<string, mixed>  $filters
     */
    public function generateAllPrinciplesZip(array $filters = []): string
    {
        $query = ProposalItemRecapQuery::build($filters);
        $items = $query->get();

        /** @var array<string, string> $principalsMap */
        $principalsMap = [];
        foreach ($items as $item) {
            $raw = TextNormalizer::collapseWhitespace($item->principal_name);
            if ($raw === '') {
                $principalsMap[self::NO_PRINCIPAL_KEY] = 'Tanpa_Principle';
            } else {
                $mapKey = mb_strtolower($raw);
                if (! isset($principalsMap[$mapKey])) {
                    $principalsMap[$mapKey] = $raw;
                }
            }
        }

        $zipPath = $this->createTempFilePath('formulary_principles_', 'zip');
        $zip = new ZipArchive;
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Gagal membuat arsip ZIP ekspor per principle.');
        }

        /** @var list<string> $tempXlsxFiles */
        $tempXlsxFiles = [];
        /** @var array<string, true> $usedZipNames */
        $usedZipNames = [];

        try {
            if ($principalsMap === []) {
                $emptyXlsx = $this->generatePrincipleXlsx(self::NO_PRINCIPAL_KEY, $filters);
                $tempXlsxFiles[] = $emptyXlsx;
                $zip->addFile($emptyXlsx, 'Tanpa_Principle.xlsx');
            } else {
                foreach ($principalsMap as $principalKey => $label) {
                    $filterValue = $principalKey === self::NO_PRINCIPAL_KEY ? self::NO_PRINCIPAL_KEY : $label;
                    $xlsxPath = $this->generatePrincipleXlsx($filterValue, $filters);
                    $tempXlsxFiles[] = $xlsxPath;

                    $safeFilename = trim((string) (preg_replace('/[^A-Za-z0-9._-]+/', '_', $label) ?: 'Principle'), '_');
                    if ($safeFilename === '') {
                        $safeFilename = 'Principle';
                    }

                    $candidate = "{$safeFilename}.xlsx";
                    $suffix = 2;
                    while (isset($usedZipNames[mb_strtolower($candidate)])) {
                        $candidate = "{$safeFilename}_{$suffix}.xlsx";
                        $suffix++;
                    }
                    $usedZipNames[mb_strtolower($candidate)] = true;

                    $zip->addFile($xlsxPath, $candidate);
                }
            }

            $zip->close();
        } finally {
            foreach ($tempXlsxFiles as $file) {
                @unlink($file);
            }
        }

        return $zipPath;
    }

    /**
     * Generates a vendor-safe summary XLSX file for the Principle Portal.
     *
     * @param  list<array<string, mixed>>  $rows
     */
    public function generatePrincipalPortalSummaryXlsx(
        PrincipalInvitation $invitation,
        FormularyPeriod $period,
        array $rows
    ): string {
        $showBasePrice = $period->showsBasePriceToPrinciple();
        $showApolPrice = $period->showsApolPriceToPrinciple();

        $options = new Options;
        $col = 1;
        $options->setColumnWidth(6, $col++);  // No
        $options->setColumnWidth(36, $col++); // Nama Obat
        $options->setColumnWidth(26, $col++); // Bahan Aktif
        $options->setColumnWidth(16, $col++); // Jumlah Pengusul
        if ($showBasePrice) {
            $options->setColumnWidth(16, $col++); // Harga Dasar
        }
        if ($showApolPrice) {
            $options->setColumnWidth(16, $col++); // Harga APOL
        }
        $options->setColumnWidth(20, $col++); // Status Ketersediaan
        $options->setColumnWidth(22, $col++); // Harga Penawaran Principle
        $options->setColumnWidth(18, $col++); // Satuan Kemasan
        $options->setColumnWidth(22, $col++); // Keterangan PPN
        $options->setColumnWidth(32, $col++); // Catatan Farmasi
        $options->setColumnWidth(32, $col++); // Catatan Principle

        $tempPath = $this->createTempFilePath('portal_principle_summary_', 'xlsx');
        $writer = new Writer($options);
        $writer->openToFile($tempPath);

        $styles = $this->createStyles();
        $writer->getCurrentSheet()->setName('Ringkasan Penawaran');

        $writer->addRow(Row::fromValues([
            SpreadsheetSanitizer::sanitizeCell('RINGKASAN PENAWARAN OBAT FORMULARIUM — '.$invitation->principal_name),
        ], $styles['title']));

        $nowStr = Carbon::now('Asia/Jakarta')->translatedFormat('d F Y H:i').' WIB';
        $statusLabel = $invitation->isFinalized() ? 'Final' : 'Draft';
        $picInfo = trim(($invitation->pic_name ?? '').($invitation->pic_phone ? ' ('.$invitation->pic_phone.')' : ''));
        $metaLine = "Periode Tahun: {$invitation->period_year} • Status: {$statusLabel}";
        if ($picInfo !== '') {
            $metaLine .= ' • PIC: '.SpreadsheetSanitizer::sanitizeCell($picInfo);
        }
        $metaLine .= " • Dicetak pada: {$nowStr}";

        $writer->addRow(Row::fromValues([$metaLine], $styles['meta']));

        if ($invitation->offer_letter_url !== null && $invitation->offer_letter_url !== '') {
            $writer->addRow(Row::fromValues([
                'Tautan Surat Penawaran: '.SpreadsheetSanitizer::sanitizeCell($invitation->offer_letter_url),
            ], $styles['meta']));
        }

        $writer->addRow(Row::fromValues(['']));

        $headers = [
            'No',
            'Nama Obat',
            'Bahan Aktif',
            'Jumlah Pengusul',
        ];
        if ($showBasePrice) {
            $headers[] = 'Harga Dasar';
        }
        if ($showApolPrice) {
            $headers[] = 'Harga APOL';
        }
        $headers[] = 'Status Ketersediaan';
        $headers[] = 'Harga Penawaran Principle';
        $headers[] = 'Satuan Kemasan';
        $headers[] = 'Keterangan PPN';
        $headers[] = 'Catatan Farmasi';
        $headers[] = 'Catatan Principle';

        $writer->addRow(Row::fromValues($headers, $styles['header']));

        $no = 1;
        foreach ($rows as $row) {
            $cells = [
                $no++,
                SpreadsheetSanitizer::sanitizeCell((string) ($row['medicine_name'] ?? '')),
                ! empty($row['active_ingredient'])
                    ? SpreadsheetSanitizer::sanitizeCell((string) $row['active_ingredient'])
                    : '-',
                (int) ($row['proposer_count'] ?? 0),
            ];

            if ($showBasePrice) {
                $cells[] = isset($row['base_price']) && $row['base_price'] !== null ? (float) $row['base_price'] : '-';
            }
            if ($showApolPrice) {
                $cells[] = isset($row['apol_price']) && $row['apol_price'] !== null ? (float) $row['apol_price'] : '-';
            }

            $cells[] = SpreadsheetSanitizer::sanitizeCell((string) ($row['availability_label'] ?? 'Belum Direspons'));
            $cells[] = isset($row['offer_price']) && $row['offer_price'] !== null ? (float) $row['offer_price'] : '-';
            $cells[] = ! empty($row['packaging_unit'])
                ? SpreadsheetSanitizer::sanitizeCell((string) $row['packaging_unit'])
                : '-';
            $cells[] = SpreadsheetSanitizer::sanitizeCell((string) ($row['ppn_label'] ?? '-'));
            $cells[] = ! empty($row['vendor_notes'])
                ? SpreadsheetSanitizer::sanitizeCell((string) $row['vendor_notes'])
                : '-';
            $cells[] = ! empty($row['principle_notes'])
                ? SpreadsheetSanitizer::sanitizeCell((string) $row['principle_notes'])
                : '-';

            $writer->addRow(Row::fromValues($cells, $styles['data']));
        }

        $writer->close();

        return $tempPath;
    }

    /**
     * @param  array<string, mixed>  $filters
     * @param  array{title: Style, meta: Style, header: Style, data: Style}  $styles
     */
    private function writeBatchSheet(Writer $writer, string $sheetTitle, array $filters, array $styles): void
    {
        $writer->addRow(Row::fromValues([
            'REKAPITULASI USULAN OBAT FORMULARIUM RS AISYIYAH SITI FATIMAH TULANGAN — '.mb_strtoupper($sheetTitle),
        ], $styles['title']));

        $nowStr = Carbon::now('Asia/Jakarta')->translatedFormat('d F Y H:i').' WIB';
        $periodInfo = ! empty($filters['period_year']) ? "Periode Tahun: {$filters['period_year']} • " : '';
        $writer->addRow(Row::fromValues([
            "{$periodInfo}Dicetak pada: {$nowStr}",
        ], $styles['meta']));

        $writer->addRow(Row::fromValues(['']));

        $writer->addRow(Row::fromValues([
            'No',
            'Tanggal',
            'Tahun',
            'Nama Obat',
            'Bahan Aktif',
            'Principle',
            'Harga Dasar (SIMRS)',
            'Harga Beli (SIMRS)',
            'Harga APOL',
            'Harga Penawaran Principle',
            'Nama Dokter',
            'Alasan Klinis',
            'Status',
            'Catatan Farmasi',
        ], $styles['header']));

        $query = ProposalItemRecapQuery::build($filters);
        $no = 1;

        $query->chunk(250, function ($items) use ($writer, $styles, &$no): void {
            foreach ($items as $item) {
                $activeIngredient = $item->active_ingredient !== null && $item->active_ingredient !== ''
                    ? SpreadsheetSanitizer::sanitizeCell($item->active_ingredient)
                    : '-';
                $principal = $item->principal_name !== null && $item->principal_name !== ''
                    ? SpreadsheetSanitizer::sanitizeCell($item->principal_name)
                    : '-';
                $justification = $item->clinical_justification !== null && $item->clinical_justification !== ''
                    ? SpreadsheetSanitizer::sanitizeCell($item->clinical_justification)
                    : '-';
                $statusLabel = SpreadsheetSanitizer::sanitizeCell(ProposalItem::labelForStatus($item->review_status));
                $reviewNotes = $item->review_notes !== null && $item->review_notes !== ''
                    ? SpreadsheetSanitizer::sanitizeCell($item->review_notes)
                    : '-';

                $writer->addRow(Row::fromValues([
                    $no++,
                    Carbon::parse($item->proposal_date)->format('d/m/Y'),
                    $item->period_year,
                    SpreadsheetSanitizer::sanitizeCell($item->medicine_name),
                    $activeIngredient,
                    $principal,
                    $item->base_price !== null ? (float) $item->base_price : '-',
                    $item->purchase_price !== null ? (float) $item->purchase_price : '-',
                    $item->apol_price !== null ? (float) $item->apol_price : '-',
                    $item->principle_offer_price !== null ? (float) $item->principle_offer_price : '-',
                    SpreadsheetSanitizer::sanitizeCell($item->doctor_name),
                    $justification,
                    $statusLabel,
                    $reviewNotes,
                ], $styles['data']));
            }
        });
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Builder<ProposalItem>
     */
    private function buildPrincipleFilteredQuery(string $principalName, array $filters): Builder
    {
        $cleanFilters = $filters;
        unset($cleanFilters['principal']);

        $query = ProposalItemRecapQuery::build($cleanFilters);

        if ($principalName === '' || $principalName === self::NO_PRINCIPAL_KEY) {
            $query->where(function (Builder $q): void {
                $q->whereNull('proposal_items.principal_name')
                    ->orWhere('proposal_items.principal_name', '');
            });
        } else {
            $normalizedPrincipal = mb_strtolower(TextNormalizer::collapseWhitespace($principalName));
            $query->whereRaw('LOWER(TRIM(proposal_items.principal_name)) = ?', [$normalizedPrincipal]);
        }

        return $query;
    }

    private function createTempFilePath(string $prefix, string $extension): string
    {
        return sys_get_temp_dir().DIRECTORY_SEPARATOR.$prefix.Str::uuid()->toString().'.'.$extension;
    }

    private function createBatchOptions(): Options
    {
        $options = new Options;
        $options->setColumnWidth(6, 1);   // No
        $options->setColumnWidth(13, 2);  // Tanggal
        $options->setColumnWidth(9, 3);   // Tahun
        $options->setColumnWidth(36, 4);  // Nama Obat
        $options->setColumnWidth(28, 5);  // Bahan Aktif
        $options->setColumnWidth(22, 6);  // Principle
        $options->setColumnWidth(18, 7);  // Harga Dasar
        $options->setColumnWidth(18, 8);  // Harga Beli
        $options->setColumnWidth(16, 9);  // Harga APOL
        $options->setColumnWidth(22, 10); // Harga Penawaran Principle
        $options->setColumnWidth(32, 11); // Nama Dokter
        $options->setColumnWidth(40, 12); // Alasan Klinis
        $options->setColumnWidth(18, 13); // Status
        $options->setColumnWidth(34, 14); // Catatan Farmasi

        return $options;
    }

    private function createPrincipleOptions(): Options
    {
        $options = new Options;
        $options->setColumnWidth(6, 1);   // No
        $options->setColumnWidth(38, 2);  // Nama Obat
        $options->setColumnWidth(28, 3);  // Bahan Aktif
        $options->setColumnWidth(22, 4);  // Principle
        $options->setColumnWidth(16, 5);  // Jumlah Pengusul
        $options->setColumnWidth(16, 6);  // Harga Dasar
        $options->setColumnWidth(16, 7);  // Harga APOL
        $options->setColumnWidth(22, 8);  // Harga Penawaran Principle
        $options->setColumnWidth(36, 9);  // Catatan Farmasi
        $options->setColumnWidth(30, 10); // Catatan Principle

        return $options;
    }

    /**
     * @return array{title: Style, meta: Style, header: Style, data: Style}
     */
    private function createStyles(): array
    {
        $thinGrayBorder = new Border(
            new BorderPart(Border::TOP, Color::rgb(226, 232, 240), Border::WIDTH_THIN, Border::STYLE_SOLID),
            new BorderPart(Border::BOTTOM, Color::rgb(226, 232, 240), Border::WIDTH_THIN, Border::STYLE_SOLID),
            new BorderPart(Border::LEFT, Color::rgb(226, 232, 240), Border::WIDTH_THIN, Border::STYLE_SOLID),
            new BorderPart(Border::RIGHT, Color::rgb(226, 232, 240), Border::WIDTH_THIN, Border::STYLE_SOLID)
        );

        return [
            'title' => (new Style)
                ->setFontBold()
                ->setFontSize(13)
                ->setFontColor(Color::rgb(6, 95, 70)),
            'meta' => (new Style)
                ->setFontItalic()
                ->setFontSize(10)
                ->setFontColor(Color::rgb(100, 116, 139)),
            'header' => (new Style)
                ->setFontBold()
                ->setFontSize(11)
                ->setFontColor(Color::WHITE)
                ->setBackgroundColor(Color::rgb(6, 95, 70))
                ->setBorder($thinGrayBorder),
            'data' => (new Style)
                ->setFontSize(10)
                ->setBorder($thinGrayBorder),
        ];
    }
}
