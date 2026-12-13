# Dokumentasi Teknis & Panduan Sistem
## Sistem Usulan Obat Formularium RS (RS Aisyiyah Siti Fatimah Tulangan)

Dokumen ini menyajikan panduan arsitektur komprehensif, spesifikasi teknis, mekanisme kerja domain, kamus data, panduan operasional, hingga catatan rilis dan pengujian untuk **Sistem Usulan Obat Formularium RS Aisyiyah Siti Fatimah Tulangan** hingga rilis **v2.0.0**.

---

## Daftar Isi

- [1. Pendahuluan & Latar Belakang](#1-pendahuluan--latar-belakang)
- [2. Arsitektur Sistem](#2-arsitektur-sistem)
  - [2.1 Diagram Arsitektur Komponen](#21-diagram-arsitektur-komponen)
  - [2.2 Stack Teknologi](#22-stack-teknologi)
- [3. Skema Basis Data & Konvensi](#3-skema-basis-data--konvensi)
  - [3.1 Tabel Utama & Master SIMRS (`doctors`, `principals`, `medicines`, `formulary_periods`, `doctor_passcodes`)](#31-tabel-utama--master-simrs)
  - [3.2 Tabel `proposals` & `proposal_items` (Kolom v2.0.0)](#32-tabel-proposals--proposal_items)
- [4. Mekanisme & Alur Kerja Komponen Inti (`v2.0.0`)](#4-mekanisme--alur-kerja-komponen-inti-v200)
  - [4.1 Gerbang Passcode 6-Digit & Manajemen Sesi Peran](#41-gerbang-passcode-6-digit--manajemen-sesi-peran)
  - [4.2 Sinkronisasi Master SIMRS `sik2` (`Sik2SyncService`)](#42-sinkronisasi-master-simrs-sik2-sik2syncservice)
  - [4.3 Manajemen Periode & Passcode Admin (`/management`)](#43-manajemen-periode--passcode-admin-management)
  - [4.4 Formulir Usulan 1x/Periode, Snapshot Harga & Popup Komitmen](#44-formulir-usulan-1xperiode-snapshot-harga--popup-komitmen)
  - [4.5 Rekapitulasi Berbasis Peran, Isolasi Dokter & Edit Item](#45-rekapitulasi-berbasis-peran-isolasi-dokter--edit-item)
  - [4.6 Telaah KFT, Harga Principle & Bulk Propagation](#46-telaah-kft-harga-principle--bulk-propagation)
  - [4.7 Analitik Konsensus Sidang KFT (`ProposalConsensusQuery`)](#47-analitik-konsensus-sidang-kft-proposalconsensusquery)
  - [4.8 Export Excel Dual-Mode (Batch Periode & Per Principle Vendor-Safe)](#48-export-excel-dual-mode-batch-periode--per-principle-vendor-safe)
- [5. Referensi Rute & Endpoint API](#5-referensi-rute--endpoint-api)
- [6. Panduan Instalasi, Konfigurasi & Operasional](#6-panduan-instalasi-konfigurasi--operasional)
- [7. Verifikasi Kualitas & Pengujian Otomatis](#7-verifikasi-kualitas--pengujian-otomatis)
- [8. Catatan Rilis & Riwayat Versi (Changelog)](#8-catatan-rilis--riwayat-versi-changelog)

---

## 1. Pendahuluan & Latar Belakang

Setiap tahun, Rumah Sakit Aisyiyah Siti Fatimah Tulangan menyelenggarakan siklus peninjauan dan pembaruan Formularium Rumah Sakit melalui Komite Farmasi dan Terapi (KFT) bersama Instalasi Farmasi. Pada versi **v2.0.0**, sistem berevolusi dari formulir terbuka + Google Sheets webhook menjadi platform terpadu yang tersinkronisasi langsung dengan database SIMRS **MySQL `sik2` (read-only)**, dilengkapi gerbang otentikasi **passcode 6-digit berbasis peran** (Admin KFT & Dokter DPJP), penegakan aturan **1x pengajuan per dokter per tahun periode**, transparansi isolasi harga bagi dokter, penetapan harga APOL/penawaran principle beserta propagasi massal, dan ekspor Excel dual-mode (Batch Periode & Per Principle vendor-safe).

---

## 2. Arsitektur Sistem

Aplikasi dibangun dengan arsitektur **Monolitik Fungsional Ringan (*Lightweight Functional Monolith*)** tanpa lapisan abstraksi buatan seperti Generic Repository Pattern (`*RepositoryInterface`). Seluruh alur mengikuti layering: `HTTP Routing -> Middleware -> Controller (+ FormRequest) -> Service / Query Object / Model -> SQLite WAL`.

### 2.1 Diagram Arsitektur Komponen

```mermaid
flowchart TD
    subgraph Klien["Klien & Antarmuka Pengguna"]
        Dokter["Dokter DPJP (Mobile / Desktop)\nPasscode 6-Digit Per Periode"]
        Admin["Admin / Tim Farmasi KFT\nPasscode Admin 6-Digit"]
    end

    subgraph AppLayer["Aplikasi Laravel 12 (FormulariumRS)"]
        Gate["PasscodeAuthController\n(/gate, /auth/passcode)"]
        Guard["Middleware: formulary.auth\nformulary.admin | formulary.doctor"]

        subgraph Controllers["Controllers"]
            MgmtCtrl["FormularyManagementController\n(Periode, Passcode, WA, Sync)"]
            PropCtrl["ProposalController\n(Form 1x/Tahun & Snapshot Harga)"]
            ItemCtrl["ProposalItemController\n(Tambah/Edit/Hapus Item)"]
            RecapCtrl["ProposalRecapController\n(Doctor Recap vs Admin 4-Tab)"]
            ReviewCtrl["ProposalReviewController\n(Status, Harga & Propagasi Massal)"]
            ExpCtrl["ProposalExportController\n(Batch XLSX & Principle XLSX/ZIP)"]
            SuggCtrl["SuggestionController\n(Autocomplete + in_simrs + already_proposed)"]
        end

        subgraph Services["Services & Queries"]
            Sik2Sync["Sik2SyncService"]
            PassSvc["PasscodeService"]
            SessSvc["FormularySessionService"]
            SnapRes["MedicineSnapshotResolver"]
            AutoSvc["AutocompleteService"]
            ExpSvc["ProposalExportService"]
            RecapQ["ProposalItemRecapQuery"]
            ConsQ["ProposalConsensusQuery"]
        end
    end

    subgraph DataLayer["Penyimpanan"]
        SQLite[("SQLite 3 (WAL Mode)\nbusy_timeout=5000")]
        SIK2[("MySQL SIMRS sik2\n(Read-Only SELECT)")]
    end

    Dokter & Admin --> Gate --> Guard
    Guard --> MgmtCtrl & PropCtrl & ItemCtrl & RecapCtrl & ReviewCtrl & ExpCtrl & SuggCtrl
    Sik2Sync -->|Read-Only Sync| SIK2
    Sik2Sync --> SQLite
    MgmtCtrl --> PassSvc & Sik2Sync
    PropCtrl --> SessSvc & SnapRes & SQLite
    ItemCtrl --> SessSvc & SnapRes & SQLite
    RecapCtrl --> SessSvc & RecapQ & ConsQ
    ReviewCtrl --> SQLite
    ExpCtrl --> ExpSvc & RecapQ
    SuggCtrl --> AutoSvc
```

### 2.2 Stack Teknologi
- **Backend:** PHP `^8.3`, Laravel `^12.0` (`bootstrap/app.php`).
- **Database Utama:** SQLite 3 (`journal_mode = WAL`, `busy_timeout = 5000`, `synchronous = NORMAL`, `foreign_key_constraints = true`).
- **Database Master SIMRS:** MySQL `sik2` (koneksi read-only terpisah di `config/database.php`).
- **Frontend:** Laravel Blade Components (`<x-layout>`, `<x-custom-select>`, `<x-table-sort-header>`), Alpine.js `^3.17` lokal via Vite, Tailwind CSS `^4.0` (`@tailwindcss/vite`).
- **Spreadsheet & Arsip:** `openspout/openspout:^4.32` & ekstensi PHP `ZipArchive`.
- **Testing & Code Style:** Pest PHP `^3.7` (**85 tests, 652 assertions**), Laravel Pint `^1.24`.

---

## 3. Skema Basis Data & Konvensi

Semua penamaan tabel, kolom, model, dan relasi menggunakan Bahasa Inggris baku (`snake_case` pada database, `PascalCase`/`camelCase` pada PHP), dengan aturan migrasi aditif (tidak ada penghapusan atau pengubahan destruktif terhadap tabel/kolom berjalan).

### 3.1 Tabel Utama & Master SIMRS
- **`doctors`** (`App\Models\Doctor`): Master dokter tersinkron dari `sik2` (`sik2_code` unique, `name`, `specialty`, `phone`, `is_active`, `synced_at`).
- **`principals`** (`App\Models\Principal`): Master pabrikan tersinkron dari `sik2` (`sik2_code` unique, `name`, `synced_at`).
- **`medicines`** (`App\Models\Medicine`): Master obat aktif non-alkes tersinkron dari `sik2` (`sik2_code` unique, `name`, `active_ingredient`, `principal_sik2_code`, `principal_name`, `base_price`, `purchase_price`, `is_active`, `synced_at`).
- **`formulary_periods`** (`App\Models\FormularyPeriod`): Pengaturan periode tahunan (`period_year` unique, `open_month` 1–12, `is_open`, `updated_by`).
- **`doctor_passcodes`** (`App\Models\DoctorPasscode`): Passcode 6-digit unik per dokter per tahun periode (`doctor_id` FK, `period_year`, `open_month`, `passcode_encrypted`, `passcode_hash`, `generated_at`, `last_used_at`).
- **`reference_medicines`** (`App\Models\ReferenceMedicine`): Kamus referensi historis v1 (dipertahankan read-only untuk kompatibilitas).

### 3.2 Tabel `proposals` & `proposal_items`
- **`proposals`** (`App\Models\Proposal`):
  - `doctor_id` (FK nullable ke `doctors.id`), `doctor_name`, `proposal_date`, `period_year`, `period_month`, `notes`.
  - **SQLite Partial Unique Index:** `proposals_doctor_period_unique` pada `(doctor_id, period_year) WHERE doctor_id IS NOT NULL` menjamin maksimal 1 pengajuan per dokter per tahun periode.
- **`proposal_items`** (`App\Models\ProposalItem`):
  - Kolom usulan: `proposal_id` (FK cascade), `medicine_name`, `active_ingredient`, `principal_name`, `sik2_medicine_code`, `clinical_justification`.
  - Kolom snapshot & penetapan harga: `base_price`, `purchase_price`, `apol_price`, `principle_offer_price`.
  - Kolom telaah KFT: `review_status` (default `'pending'`; nilai baku v2.0.0: `pending`, `disetujui`, `ditolak`, `dipertimbangkan`), `review_notes`, `vendor_notes`, `reviewed_at`, `reviewer_name`.

---

## 4. Mekanisme & Alur Kerja Komponen Inti (`v2.0.0`)

### 4.1 Gerbang Passcode 6-Digit & Manajemen Sesi Peran
- **Controller & Service:** [`PasscodeAuthController.php`](../../app/Http/Controllers/PasscodeAuthController.php), [`PasscodeService.php`](../../app/Services/PasscodeService.php), [`FormularySessionService.php`](../../app/Services/FormularySessionService.php).
- Login melalui `GET /gate` & `POST /auth/passcode` (`throttle:15,1`):
  1. Jika cocok dengan `config('formulary.admin_passcode')` (`hash_equals`), sesi ditetapkan sebagai `admin` dan diarahkan ke `/recap`.
  2. Jika cocok dengan `DoctorPasscode` dokter aktif pada periode berjalan, sistem mengecek status periode (`FormularyPeriod`):
     - Sebelum `open_month` atau saat `is_open = false` (jika belum pernah submit): login ditolak dengan pesan informasi jadwal buka usulan.
     - Saat `open_month` aktif, `is_open = true`, dan dokter belum pernah mengajukan pada `period_year` tersebut: akses `full`, diarahkan ke `/`.
     - Setelah dokter mengajukan atau setelah `open_month` terlewati: akses `read_only`, diarahkan ke `/recap`.

### 4.2 Sinkronisasi Master SIMRS `sik2` (`Sik2SyncService`)
- **Service & Command:** [`Sik2SyncService.php`](../../app/Services/Sik2SyncService.php) & [`SyncSik2Command.php`](../../app/Console/Commands/SyncSik2Command.php).
- Mengekstrak dokter aktif (`dokter` LEFT JOIN `spesialis`), principle (`industrifarmasi` dinormalisasi via `TextNormalizer::normalizePrincipal()`), serta obat aktif non-alkes (`databarang` LEFT JOIN `industrifarmasi` dengan `status = '1'`, mengecualikan kode jenis `excluded_medicine_type_codes`, memetakan `letak_barang` ke `active_ingredient`, `dasar`, dan `h_beli`).
- Jika koneksi `sik2` gagal, service melempar `RuntimeException` dan membatalkan pembaruan tanpa merusak data SQLite yang sudah ada.

### 4.3 Manajemen Periode & Passcode Admin (`/management`)
- **Controller & View:** [`FormularyManagementController.php`](../../app/Http/Controllers/FormularyManagementController.php) & [`management/index.blade.php`](../../resources/views/management/index.blade.php).
- Admin dapat memperbarui tahun periode/bulan buka/sakelar aktif, membuat passcode massal untuk dokter aktif yang belum memiliki passcode, meregenerasi passcode individual, memicu sinkronisasi `sik2` manual, dan mengirim undangan via tautan `wa.me` (`PhoneNormalizer`).

### 4.4 Formulir Usulan 1x/Periode, Snapshot Harga & Popup Komitmen
- **Controller & Resolver:** [`ProposalController.php`](../../app/Http/Controllers/ProposalController.php) & [`MedicineSnapshotResolver.php`](../../app/Services/MedicineSnapshotResolver.php).
- Nama dokter dan tanggal hari ini (`Asia/Jakarta`) diinjeksi langsung di server dari sesi aktif.
- `StoreProposalRequest` menolak duplikat nama obat dalam satu pengiriman (*case-insensitive*).
- Saat disimpan dalam `DB::transaction()`, setiap item otomatis mengambil snapshot `sik2_medicine_code`, `base_price`, `purchase_price`, dan `active_ingredient` default jika tersedia di tabel `medicines`.
- Antarmuka dilengkapi modal **Konfirmasi Komitmen** sebelum pengiriman final dan draf lokal `localStorage` (`formulary_draft_v2_{doctorId}_{periodYear}`).

### 4.5 Rekapitulasi Berbasis Peran, Isolasi Dokter & Edit Item
- **Controllers & Views:** [`ProposalRecapController.php`](../../app/Http/Controllers/ProposalRecapController.php), [`ProposalItemController.php`](../../app/Http/Controllers/ProposalItemController.php), [`doctor-recap.blade.php`](../../resources/views/proposals/doctor-recap.blade.php), [`index.blade.php`](../../resources/views/proposals/index.blade.php).
- **Isolasi Dokter:** Dokter hanya melihat item miliknya (`doctor-recap.blade.php`), tanpa kolom harga maupun catatan vendor. Dokter dengan akses `full` (yang tervalidasi live terhadap status periode & keaktifan dokter) dapat menambah item baru, mengedit, atau menghapus item periode aktif yang masih berstatus `pending` (minimal tersisa 1 item pada proposal).
- **Dashboard Admin (4 Tab):** `items` (Daftar Obat Keseluruhan), `available` (Sudah Tersedia di SIMRS), `unavailable` (Belum Tersedia di SIMRS), dan `consensus` (Analitik Konsensus), lengkap dengan lencana jumlah pengusul unik untuk obat dengan pengusul > 1 dokter.

### 4.6 Telaah KFT, Harga Principle & Bulk Propagation
- **Controller:** [`ProposalReviewController.php`](../../app/Http/Controllers/ProposalReviewController.php).
- Admin dapat memperbarui `review_status` (`pending`, `disetujui`, `ditolak`, `dipertimbangkan`), `review_notes`, `vendor_notes`, `apol_price`, dan `principle_offer_price`.
- Tersedia opsi propagasi massal transaksional:
  - `apply_apol_to_same_ingredient`: Menyebarkan `apol_price` ke seluruh item dengan `active_ingredient` yang sama pada periode terkait.
  - `apply_price_to_same_medicine`: Menyebarkan `principle_offer_price` dan/atau `vendor_notes` ke seluruh item dengan `medicine_name` dan `principal_name` yang sama pada periode terkait.

### 4.7 Analitik Konsensus Sidang KFT (`ProposalConsensusQuery`)
- Menggunakan *Two-Stage Hybrid Aggregation* di [`ProposalConsensusQuery.php`](../../app/Queries/ProposalConsensusQuery.php) (pengelompokan *case-insensitive*, aman terhadap koma pada gelar dokter di SQLite).
- Menyajikan status ketersediaan SIMRS, rata-rata harga (`base_price`, `purchase_price`, `apol_price`, `principle_offer_price`), bahan aktif, serta status telaah dan catatan KFT per DPJP pengusul.

### 4.8 Export Excel Dual-Mode (Batch Periode & Per Principle Vendor-Safe)
- **Service & Controller:** [`ProposalExportService.php`](../../app/Services/ProposalExportService.php) & [`ProposalExportController.php`](../../app/Http/Controllers/ProposalExportController.php).
- **Batch Periode (`GET /exports/batch.xlsx`):** 3 sheet (`Daftar Obat`, `Belum Tersedia di SIMRS`, `Sudah Tersedia di SIMRS`) saat `scope=all` atau 1 sheet sesuai tab aktif, dengan 14 kolom lengkap termasuk seluruh harga.
- **Per Principle (`GET /exports/principle`):** Mode `single` (1 XLSX) atau `all_zip` (ZIP seluruh principle). Dideduplikasi per nama obat, menghitung `Jumlah Pengusul`, menyertakan `Harga Dasar`, `Harga APOL`, `Harga Penawaran Principle`, dan `Catatan Farmasi` (`vendor_notes`), serta **mengecualikan** `Harga Beli`, Nama Dokter, Tanggal Usulan, Alasan Klinis, Status Telaah, dan Catatan Internal.
- Seluruh sel teks disanitasi dengan `SpreadsheetSanitizer::sanitizeCell()`.

---

## 5. Referensi Rute & Endpoint API

| HTTP Method | URI Path | Nama Rute | Middleware | Fungsi |
| :--- | :--- | :--- | :--- | :--- |
| `GET` | `/gate` | `auth.gate` | Web | Halaman gerbang passcode 6-digit. |
| `POST` | `/auth/passcode` | `auth.passcode.verify` | `throttle:15,1` | Verifikasi passcode Admin atau Dokter. |
| `POST` | `/auth/logout` | `auth.logout` | Web | Menghapus sesi aktif dan kembali ke gerbang. |
| `POST` | `/auth/reviewer-name` | `auth.reviewer-name.update` | `formulary.auth`, `formulary.admin` | Mengubah nama penelaah KFT aktif di sesi. |
| `GET` | `/` | `proposals.create` | `formulary.auth`, `formulary.doctor` | Formulir usulan obat (hanya akses `full` & belum submit). |
| `POST` | `/proposals` | `proposals.store` | `formulary.auth`, `formulary.doctor`, `throttle:30,1` | Simpan usulan atomik 1x/periode + snapshot harga SIMRS. |
| `GET` | `/recap` | `proposals.index` | `formulary.auth` | Rekapitulasi terisolasi dokter atau 4-tab Admin KFT. |
| `POST` | `/proposals/items` | `proposals.items.store` | `formulary.auth` | Tambah item pada proposal aktif (khusus dokter `full`). |
| `PATCH` | `/proposals/items/{item}` | `proposals.items.update` | `formulary.auth` | Edit item (dokter: milik sendiri periode aktif & `pending`; admin: semua). |
| `DELETE` | `/proposals/items/{item}` | `proposals.items.destroy` | `formulary.auth` | Hapus item (dokter: sisakan >1 item periode aktif; admin: hapus parent jika terakhir). |
| `PATCH` | `/proposals/items/{item}/review` | `proposals.items.review` | `formulary.auth`, `formulary.admin` | Telaah KFT, penetapan harga & propagasi massal. |
| `GET` | `/management` | `management.index` | `formulary.auth`, `formulary.admin` | Halaman manajemen periode, passcode dokter & sync `sik2`. |
| `PUT` | `/management/period` | `management.period.update` | `formulary.auth`, `formulary.admin` | Simpan pengaturan periode aktif & bulan buka. |
| `POST` | `/management/passcodes/generate-all` | `management.passcodes.generate-all` | `formulary.auth`, `formulary.admin` | Generate massal passcode dokter aktif pada periode terpilih. |
| `POST` | `/management/passcodes/{doctor}/regenerate` | `management.passcodes.regenerate` | `formulary.auth`, `formulary.admin` | Regenerasi passcode dokter tertentu. |
| `POST` | `/management/sync-sik2` | `management.sync-sik2` | `formulary.auth`, `formulary.admin` | Sinkronisasi manual master SIMRS `sik2`. |
| `GET` | `/api/suggestions/doctors` | `suggestions.doctors` | `formulary.auth`, `formulary.admin` | Autocomplete JSON dokter aktif (khusus Admin). |
| `GET` | `/api/suggestions/medicines` | `suggestions.medicines` | `formulary.auth` | Autocomplete JSON obat (`in_simrs`, `already_proposed`). |
| `GET` | `/api/suggestions/principals` | `suggestions.principals` | `formulary.auth` | Autocomplete JSON principle. |
| `GET` | `/exports/batch.xlsx` | `exports.batch.xlsx` | `formulary.auth`, `formulary.admin` | Unduh XLSX Batch Periode (1–3 sheet). |
| `GET` | `/exports/principle` | `exports.principle` | `formulary.auth`, `formulary.admin` | Unduh XLSX Per Principle (`single`) atau arsip ZIP (`all_zip`). |

---

## 6. Panduan Instalasi, Konfigurasi & Operasional

```bash
composer install --no-interaction --prefer-dist
npm install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate
php artisan formulary:sync-sik2
npm run build
```

### Jadwal Otomatis (`routes/console.php`)
- `formulary:backup`: Setiap hari pukul `02:00` WIB (`SQLite VACUUM INTO`, retensi default 30 hari).
- `formulary:sync-sik2`: Dua kali sehari pukul `06:00` dan `18:00` WIB.

---

## 7. Verifikasi Kualitas & Pengujian Otomatis

```bash
./vendor/bin/pint --test
./vendor/bin/pest
npm run build
```

Suite pengujian **Pest PHP** mencakup **85 tests (652 assertions, 100% pass)**:
- `DatabaseSchemaAndWalTest`, `Sik2SyncServiceTest`, `AutocompleteSuggestionTest`
- `PasscodeAuthTest`, `FormularyManagementTest`
- `ProposalSubmissionTest`, `DoctorRecapIsolationAndEditTest`
- `ProposalRecapFilterTest`, `ProposalRecapSortingTest`, `ProposalRecapReviewUiTest`, `ProposalReviewTest`
- `ProposalConsensusQueryTest`, `ProposalConsensusTabTest`, `ProposalExportTest`
- `DatabaseBackupCommandTest`, `NormalizePrincipalsCommandTest`, `TunnelViteAssetResolutionTest`, `ExampleTest`

---

## 8. Catatan Rilis & Riwayat Versi (Changelog)

### `v2.0.0` — Integrasi SIMRS `sik2`, Passcode 6-Digit Berbasis Peran, Harga Principle & Export Dual-Mode
- **Added:** Koneksi MySQL read-only `sik2`, sinkronisasi `formulary:sync-sik2` (`doctors`, `principals`, `medicines`), normalisasi nomor HP (`PhoneNormalizer`) & bahan aktif (`TextNormalizer::normalizeActiveIngredient()`).
- **Added:** Gerbang otentikasi passcode 6-digit (`/gate`) dengan middleware `formulary.auth`, `formulary.admin`, dan `formulary.doctor`.
- **Added:** Halaman Manajemen Admin (`/management`) untuk pengaturan periode tahunan/bulan buka, generasi & regenerasi passcode dokter, undangan WhatsApp `wa.me`, dan sinkronisasi `sik2` manual.
- **Changed:** Formulir usulan dokter (`1x/periode` dengan *partial unique index*), identitas & tanggal server-side, snapshot harga SIMRS otomatis (`MedicineSnapshotResolver`), deteksi duplikat obat, badge `Ada di SIMRS` / anonim `Sudah Diusulkan`, serta modal Konfirmasi Komitmen.
- **Changed:** Rekapitulasi berbasis peran: tampilan terisolasi bebas harga dengan tambah/edit/hapus item `pending` bagi dokter; dashboard 4-tab bagi Admin beserta status telaah baru (`pending`, `disetujui`, `ditolak`, `dipertimbangkan`), kolom harga (`base_price`, `purchase_price`, `apol_price`, `principle_offer_price`), `vendor_notes`, dan propagasi massal transaksional.
- **Changed:** Export Excel Dual-Mode via OpenSpout & `ZipArchive` (Batch Periode 3-sheet & Per Principle terdeduplikasi vendor-safe).
- **Removed:** Layanan/perintah legacy Portal Sifast API, CSV importer, Live CSV feed, dan Google Apps Script webhook (`DoctorDirectoryService`, `FormularyCsvImporter`, `GoogleSheetSyncService`, `formulary:sync-doctors`, `formulary:import-csv`, `formulary:sync-sheets`, `formulary:test-webhook`).

### `v1.2.1` (2026-11-17) — Observabilitas Webhook Google Sheets & Tooling Diagnostik
- Penambahan `formulary:test-webhook`, endpoint `doGet()`, dan validasi payload webhook.

### `v1.2.0` (2026-11-17) — Modul Telaah KFT Farmasi & Real-Time Google Sheets Sync
- Penambahan kolom telaah pada `proposal_items`, otorisasi passcode KFT awal, dan push webhook via `defer()`.

### `v1.1.0` (2026-11-17) — Analitik Konsensus Usulan Obat Sidang KFT
- Penambahan tab konsensus dan `ProposalConsensusQuery` dua tahap.

### `v1.0.3` (2026-11-17) — Hot-Backup SQLite & CLI Directory Sync
- Penambahan `formulary:backup` berbasis SQLite `VACUUM INTO`.

### `v1.0.2` (2026-11-17) — Rekapitulasi Interactive Sorting & Data Hardening
- Multi-column sorting whitelist `SORT_MAP`, indeks komposit, sanitasi OWASP, dan `formulary:normalize-principals`.

### `v1.0.1` (2026-11-16) — Form Doctor UX Micro-Polish
- Guard `beforeunload`, auto-save draf lokal, pintasan keyboard, dan floating mobile bar.

### `v1.0.0` (2026-11-15) — Rilis Perdana Sistem Usulan Obat Formularium RS
- Baseline rilis awal formulir dinamis 1–50 obat dan ekspor OpenSpout XLSX.
