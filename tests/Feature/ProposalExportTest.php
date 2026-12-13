<?php

declare(strict_types=1);

use App\Models\Doctor;
use App\Models\Proposal;
use App\Models\ProposalItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use OpenSpout\Reader\XLSX\Reader;

uses(RefreshDatabase::class);

it('forbids doctors and unauthenticated users from accessing export endpoints', function (): void {
    $this->get(route('exports.batch.xlsx'))->assertRedirect(route('auth.gate'));
    $this->get(route('exports.principle', ['mode' => 'all_zip']))->assertRedirect(route('auth.gate'));

    $doctor = Doctor::factory()->create();
    $this->actingAsDoctor($doctor);

    $this->get(route('exports.batch.xlsx'))->assertForbidden();
    $this->get(route('exports.principle', ['mode' => 'all_zip']))->assertForbidden();
});

it('exports Batch Periode XLSX with 3 sheets, price columns, readable statuses, and formula injection sanitization', function (): void {
    $this->actingAsAdmin();

    $p1 = Proposal::create([
        'doctor_name' => 'dr. Ahmad Sp.PD',
        'proposal_date' => '2026-11-03',
        'period_year' => 2026,
    ]);
    $p1->items()->create([
        'sik2_medicine_code' => 'OBT-001',
        'medicine_name' => 'Diarvit 100 Mg Tab',
        'active_ingredient' => 'Attapulgite',
        'principal_name' => 'Novell',
        'base_price' => 12000,
        'purchase_price' => 9500,
        'apol_price' => 11000,
        'principle_offer_price' => 10200,
        'clinical_justification' => 'Terapi diare akut',
        'review_status' => ProposalItem::STATUS_DISETUJUI,
        'review_notes' => 'Disetujui KFT',
    ]);

    $p2 = Proposal::create([
        'doctor_name' => 'dr. Budi Sp.A',
        'proposal_date' => '2026-11-04',
        'period_year' => 2026,
    ]);
    $p2->items()->create([
        'sik2_medicine_code' => null,
        'medicine_name' => '=CMD("calc")',
        'active_ingredient' => '+SUM(A1:A2)',
        'principal_name' => null,
        'clinical_justification' => '@HYPERLINK("x")',
        'review_status' => ProposalItem::STATUS_DIPERTIMBANGKAN,
    ]);

    $response = $this->get(route('exports.batch.xlsx', ['period_year' => 2026, 'scope' => 'all']))->assertOk();
    expect($response->headers->get('Content-Type'))
        ->toContain('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

    $tmpFile = tempnam(sys_get_temp_dir(), 'batch_test_').'.xlsx';
    file_put_contents($tmpFile, $response->streamedContent());

    $reader = new Reader;
    $reader->open($tmpFile);

    /** @var array<string, list<list<mixed>>> $sheetsData */
    $sheetsData = [];
    foreach ($reader->getSheetIterator() as $sheet) {
        $rows = [];
        foreach ($sheet->getRowIterator() as $row) {
            $rows[] = $row->toArray();
        }
        $sheetsData[$sheet->getName()] = $rows;
    }
    $reader->close();
    @unlink($tmpFile);

    expect(array_keys($sheetsData))->toBe([
        'Daftar Obat',
        'Belum Tersedia di SIMRS',
        'Sudah Tersedia di SIMRS',
    ]);

    // Daftar Obat: 3 non-empty header/meta rows + 2 data rows = 5 rows (OpenSpout Reader skips blank spacer row)
    expect($sheetsData['Daftar Obat'])->toHaveCount(5)
        ->and($sheetsData['Belum Tersedia di SIMRS'])->toHaveCount(4)
        ->and($sheetsData['Sudah Tersedia di SIMRS'])->toHaveCount(4);

    $allFlat = array_merge(...array_values(array_map(fn ($rows) => array_merge(...$rows), $sheetsData)));
    $allStrings = array_map(fn ($v) => (string) $v, $allFlat);

    expect($allStrings)->toContain('Diarvit 100 Mg Tab')
        ->and($allStrings)->toContain('DISETUJUI')
        ->and($allStrings)->toContain('DIPERTIMBANGKAN')
        ->and($allStrings)->toContain("'=CMD(\"calc\")")
        ->and($allStrings)->toContain("'+SUM(A1:A2)")
        ->and($allStrings)->toContain("'@HYPERLINK(\"x\")")
        ->and($allStrings)->toContain('03/11/2026')
        ->and($allStrings)->toContain('-')
        ->and($allStrings)->not->toContain("'-");
});

it('exports deduplicated vendor-safe single principle XLSX excluding purchase_price, doctor_name, and internal review_notes', function (): void {
    $this->actingAsAdmin();

    $doc1 = Doctor::factory()->create(['name' => 'dr. Rahasia Satu']);
    $doc2 = Doctor::factory()->create(['name' => 'dr. Rahasia Dua']);

    $p1 = Proposal::create([
        'doctor_id' => $doc1->id,
        'doctor_name' => $doc1->name,
        'proposal_date' => '2026-11-01',
        'period_year' => 2026,
    ]);
    $p1->items()->create([
        'medicine_name' => 'Cefixime 100 Mg',
        'active_ingredient' => 'Cefixime',
        'principal_name' => 'Novell',
        'base_price' => 15000,
        'purchase_price' => 99999,
        'apol_price' => 14000,
        'principle_offer_price' => 13000,
        'clinical_justification' => 'Justifikasi Rahasia Dokter',
        'review_status' => ProposalItem::STATUS_DISETUJUI,
        'review_notes' => 'Catatan Internal Rahasia KFT',
        'vendor_notes' => 'Mohon harga khusus RS',
    ]);

    $p2 = Proposal::create([
        'doctor_id' => $doc2->id,
        'doctor_name' => $doc2->name,
        'proposal_date' => '2026-11-02',
        'period_year' => 2026,
    ]);
    $p2->items()->create([
        'medicine_name' => 'cefixime 100 mg',
        'active_ingredient' => 'Cefixime',
        'principal_name' => 'Novell',
        'base_price' => 15000,
        'purchase_price' => 99999,
        'apol_price' => 14000,
        'principle_offer_price' => 13000,
        'vendor_notes' => 'Termin 30 hari',
    ]);

    $response = $this->get(route('exports.principle', [
        'mode' => 'single',
        'principal' => 'Novell',
        'period_year' => 2026,
    ]))->assertOk();

    $tmpFile = tempnam(sys_get_temp_dir(), 'principle_test_').'.xlsx';
    file_put_contents($tmpFile, $response->streamedContent());

    $reader = new Reader;
    $reader->open($tmpFile);

    $rows = [];
    foreach ($reader->getSheetIterator() as $sheet) {
        foreach ($sheet->getRowIterator() as $row) {
            $rows[] = $row->toArray();
        }
    }
    $reader->close();
    @unlink($tmpFile);

    // 3 non-empty header/meta rows + 1 deduplicated data row = 4 rows
    expect($rows)->toHaveCount(4);

    $dataRow = $rows[3];
    expect(mb_strtolower((string) $dataRow[1]))->toBe('cefixime 100 mg')
        ->and((string) $dataRow[2])->toBe('Cefixime')
        ->and((string) $dataRow[3])->toBe('Novell')
        ->and((int) $dataRow[4])->toBe(2) // Jumlah Pengusul
        ->and((float) $dataRow[5])->toBe(15000.0)
        ->and((float) $dataRow[6])->toBe(14000.0)
        ->and((float) $dataRow[7])->toBe(13000.0)
        ->and((string) $dataRow[8])->toContain('Mohon harga khusus RS')
        ->and((string) $dataRow[8])->toContain('Termin 30 hari');

    $allStrings = array_map(fn ($v) => (string) $v, array_merge(...$rows));
    expect($allStrings)->not->toContain('99999')
        ->and($allStrings)->not->toContain('dr. Rahasia Satu')
        ->and($allStrings)->not->toContain('dr. Rahasia Dua')
        ->and($allStrings)->not->toContain('Justifikasi Rahasia Dokter')
        ->and($allStrings)->not->toContain('Catatan Internal Rahasia KFT');
});

it('exports valid ZIP archive containing separate XLSX files per principal in all_zip mode', function (): void {
    $this->actingAsAdmin();

    $p = Proposal::create(['doctor_name' => 'dr. A', 'proposal_date' => '2026-11-01', 'period_year' => 2026]);
    $p->items()->create(['medicine_name' => 'Obat Novell', 'principal_name' => 'Novell']);
    $p->items()->create(['medicine_name' => 'Obat Sanbe', 'principal_name' => 'Sanbe']);

    $response = $this->get(route('exports.principle', ['mode' => 'all_zip', 'period_year' => 2026]))->assertOk();
    expect($response->headers->get('Content-Type'))->toContain('application/zip');

    $tmpZip = tempnam(sys_get_temp_dir(), 'zip_test_').'.zip';
    file_put_contents($tmpZip, $response->streamedContent());

    $zip = new ZipArchive;
    expect($zip->open($tmpZip))->toBeTrue();

    $names = [];
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $names[] = $zip->getNameIndex($i);
    }
    $zip->close();
    @unlink($tmpZip);

    expect($names)->toContain('Novell.xlsx')
        ->and($names)->toContain('Sanbe.xlsx');
});

it('leaves principle_offer_price blank when null and deduplicates colliding sanitized ZIP filenames', function (): void {
    $this->actingAsAdmin();

    $p = Proposal::create(['doctor_name' => 'dr. Zip', 'proposal_date' => '2026-11-01', 'period_year' => 2026]);
    $p->items()->create(['medicine_name' => 'Obat Satu', 'principal_name' => 'PT A/B', 'principle_offer_price' => null]);
    $p->items()->create(['medicine_name' => 'Obat Dua', 'principal_name' => 'PT A*B', 'principle_offer_price' => null]);

    // Single principle with null principle_offer_price leaves column index 7 blank ('')
    $singleResp = $this->get(route('exports.principle', [
        'mode' => 'single',
        'principal' => 'PT A/B',
        'period_year' => 2026,
    ]))->assertOk();

    $tmpXlsx = tempnam(sys_get_temp_dir(), 'blank_offer_').'.xlsx';
    file_put_contents($tmpXlsx, $singleResp->streamedContent());

    $reader = new Reader;
    $reader->open($tmpXlsx);
    $rows = [];
    foreach ($reader->getSheetIterator() as $sheet) {
        foreach ($sheet->getRowIterator() as $row) {
            $rows[] = $row->toArray();
        }
    }
    $reader->close();
    @unlink($tmpXlsx);

    expect($rows[3][7])->toBe('');

    // all_zip with colliding sanitized filenames creates two distinct files
    $zipResp = $this->get(route('exports.principle', ['mode' => 'all_zip', 'period_year' => 2026]))->assertOk();
    $tmpZip = tempnam(sys_get_temp_dir(), 'zip_collide_').'.zip';
    file_put_contents($tmpZip, $zipResp->streamedContent());

    $zip = new ZipArchive;
    expect($zip->open($tmpZip))->toBeTrue();
    $names = [];
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $names[] = $zip->getNameIndex($i);
    }
    $zip->close();
    @unlink($tmpZip);

    expect($names)->toHaveCount(2)
        ->and($names)->toContain('PT_A_B.xlsx')
        ->and($names)->toContain('PT_A_B_2.xlsx');
});
