# Sistem Usulan Obat Formularium RS
### RS Aisyiyah Siti Fatimah Tulangan • Komite Farmasi dan Terapi (KFT)

Aplikasi web mandiri (*standalone*) berbasis **Laravel 12**, **Blade**, **Alpine.js**, dan **Tailwind CSS v4** dengan basis data **SQLite WAL Mode** yang terintegrasi secara *read-only* dengan database SIMRS **MySQL `sik2`**. Sistem ini mengelola pengumpulan usulan obat tahunan oleh DPJP (1x pengajuan per dokter per periode), gerbang otentikasi passcode 6-digit berbasis peran (Admin KFT & Dokter), pengelolaan periode & passcode, penelaahan KFT beserta penetapan harga (APOL & penawaran principle), hingga ekspor spreadsheet Excel dual-mode yang siap dibagikan ke vendor maupun untuk rapat KFT.

---

## Fitur Utama (`v2.0.0`)

- **Gerbang Passcode 6-Digit Berbasis Peran (`/gate`):**
  - **Otentikasi Terpadu:** Seluruh aplikasi dilindungi gerbang passcode 6-digit (`POST /auth/passcode`, `throttle:15,1`) tanpa manajemen akun/email yang rumit.
  - **Admin / KFT (`FORMULARY_ADMIN_PASSCODE`):** Mendapat akses penuh ke Dashboard Rekapitulasi 4-Tab, Manajemen Periode & Passcode (`/management`), Telaah & Penetapan Harga, serta Export Excel Dual-Mode.
  - **Dokter DPJP (`DoctorPasscode`):** Setiap dokter memiliki passcode 6-digit unik per tahun periode. Sebelum bulan buka periode atau saat sakelar periode nonaktif (`is_open = false`), login dokter ditolak dengan pesan jadwal. Saat periode buka dan belum mengajukan, dokter diarahkan ke formulir usulan (`GET /`); setelah mengajukan (atau setelah bulan buka berakhir), dokter mendapat akses *read-only* ke rekapitulasi usulannya sendiri.

- **Sinkronisasi Master SIMRS `sik2` (`formulary:sync-sik2`):**
  - Menarik data master langsung dari database MySQL **read-only** `sik2`:
    - **Dokter (`doctors`):** `dokter` LEFT JOIN `spesialis` (menyimpan `sik2_code`, `name`, `specialty`, dan nomor HP ternormalisasi).
    - **Principle (`principals`):** `industrifarmasi` dengan normalisasi awalan badan usaha & alias pabrikan.
    - **Obat Aktif Non-Alkes (`medicines`):** `databarang` LEFT JOIN `industrifarmasi` (`status = '1'`, mengecualikan kode jenis alkes/BHP pada `excluded_medicine_type_codes`, memetakan harga dasar `dasar`, harga beli `h_beli`, dan bahan aktif `letak_barang`).
  - Terjadwal otomatis dua kali sehari (`06:00` & `18:00` WIB) dan dapat dipicu manual dari halaman Manajemen Admin.

- **Manajemen Periode & Passcode Admin (`/management`):**
  - Mengatur tahun periode aktif, bulan buka usulan (`open_month`), dan sakelar aktif/nonaktif penerimaan usulan.
  - Generate massal passcode 6-digit untuk dokter aktif yang belum memiliki passcode pada periode terpilih, serta regenerasi passcode per dokter (otomatis membatalkan passcode lama).
  - Salin pesan undangan WhatsApp atau buka langsung tautan `wa.me` berbasis nomor telepon terstandarisasi (`628xxx`).

- **Formulir Usulan Dokter 1x/Periode (`/`):**
  - **Identitas & Tanggal Server-Side:** Nama dokter dan tanggal usulan (`Asia/Jakarta`) terkunci otomatis dari sesi aktif; sistem menolak duplikasi pengajuan dokter dalam satu tahun periode melalui *partial unique index* SQLite dan transaksi DB.
  - **Dynamic Medicine Repeater (1–50 Obat):** Mendukung input **Nama Obat**, **Bahan Aktif**, **Principle**, dan **Alasan Klinis**, dilengkapi deteksi duplikat nama obat real-time dalam satu pengiriman.
  - **Autocomplete Hibrida & Lencana Status:** Menampilkan penanda **"Ada di SIMRS"** (dari tabel `medicines`) dan lencana anonim **"Sudah Diusulkan"** (tanpa membocorkan identitas dokter lain).
  - **Popup Konfirmasi Komitmen:** Sebelum pengiriman final, dokter melihat ringkasan daftar obat dan wajib menyetujui pernyataan komitmen pengajuan 1x per periode.
  - **UX Mobile & Auto-Save:** Draf lokal (`formulary_draft_v2_{doctorId}_{periodYear}`), `Ctrl/Cmd+Enter` submit, auto-focus baris baru, counter 2.000 karakter, dan floating bar ramah smartphone.

- **Dashboard Rekapitulasi Berbasis Peran (`/recap`):**
  - **Tampilan Dokter (Terisolasi & Bebas Harga):** Dokter hanya melihat usulannya sendiri, dapat memfilter tahun periode, dan dapat **Menambah / Mengedit / Menghapus** item yang masih berstatus `pending` selama berada dalam bulan buka (`full` access). Seluruh kolom harga dan catatan vendor disembunyikan total.
  - **Tampilan Admin KFT (4 Tab + Multi-Dimensi):**
    - `Daftar Obat Keseluruhan` (`items`), `Sudah Tersedia di SIMRS` (`available`), `Belum Tersedia di SIMRS` (`unavailable`), dan `Analitik Konsensus` (`consensus`).
    - Filter tahun periode, status telaah (`Menunggu Telaah`, `Disetujui`, `Ditolak`, `Dipertimbangkan`), ketersediaan SIMRS, dokter, principle, rentang tanggal, dan pencarian teks (termasuk bahan aktif).
    - Sorting multi-kolom interaktif (`<x-table-sort-header>`) termasuk kolom harga (`Harga Dasar`, `Harga Beli`, `Harga APOL`, `Harga Penawaran`).
    - Lencana jumlah pengusul unik untuk obat yang diusulkan oleh lebih dari 1 dokter.

- **Telaah KFT, Harga Principle & Bulk Propagation (`PATCH /proposals/items/{item}/review`):**
  - Penetapan 4 status baku (`pending`, `disetujui`, `ditolak`, `dipertimbangkan`), `review_notes` internal, `vendor_notes` untuk principle, `apol_price`, dan `principle_offer_price`.
  - **Bulk Propagation Transaksional:** Opsi menyebarkan `apol_price` ke seluruh item dengan `active_ingredient` yang sama, dan menyebarkan `principle_offer_price` ke seluruh item dengan `medicine_name` yang sama pada periode terkait.

- **Export Excel Dual-Mode (Admin Only):**
  - **Batch Periode (`GET /exports/batch.xlsx`):** Workbook OpenSpout ber-style hijau zamrud RS (`#065F46`) dengan 3 sheet (`Daftar Obat`, `Belum Tersedia di SIMRS`, `Sudah Tersedia di SIMRS`) atau 1 sheet sesuai tab aktif, lengkap dengan 14 kolom termasuk seluruh kolom harga.
  - **Per Principle Vendor-Safe (`GET /exports/principle`):** Mendukung unduh 1 principle (`mode=single`) maupun semua principle sekaligus dalam arsip ZIP (`mode=all_zip`). Data dideduplikasi per nama obat dengan menghitung `Jumlah Pengusul` serta menyembunyikan `Harga Beli (h_beli)`, Nama Dokter, Tanggal Usulan, Alasan Klinis, Status Telaah, dan Catatan Internal.
  - **Anti-Formula Injection OWASP:** Seluruh sel teks disanitasi via `SpreadsheetSanitizer::sanitizeCell()`.

---

## Tech Stack & Arsitektur

| Lapisan | Teknologi | Keterangan |
| :--- | :--- | :--- |
| **Backend** | PHP `^8.3`, Laravel `^12.0` | Monolitik fungsional ringan, routing modern `bootstrap/app.php` |
| **Database Utama** | SQLite 3 (`WAL` Mode) | `busy_timeout = 5000`, `synchronous = NORMAL`, `foreign_keys = true`, hot-backup `VACUUM INTO` |
| **Database Master** | MySQL `sik2` (Read-Only) | Sinkronisasi dokter, principle, & obat aktif SIMRS (`formulary:sync-sik2`) |
| **Frontend** | Blade + Alpine.js `^3.17` | Dibundel lokal via Vite (tanpa CDN eksternal), arsitektur modular komponen |
| **Styling** | Tailwind CSS `^4.0` | Terintegrasi via `@tailwindcss/vite` dengan palet hijau zamrud RS (`#065F46`) |
| **Spreadsheet** | `openspout/openspout` `^4.32` + `ZipArchive` | Streaming XLSX hemat memori & pengemasan arsip ZIP multi-principle |
| **Testing** | Pest PHP `^3.7` | **85 Feature & Unit Tests (652 assertions, 100% pass)** |
| **Code Style** | Laravel Pint `^1.24` | Strict types `declare(strict_types=1);` pada seluruh berkas PHP |

Dokumentasi arsitektur dan teknis mendalam tersedia di [docs/DOKUMENTASI_SISTEM.md](docs/DOKUMENTASI_SISTEM.md).

---

## Panduan Cepat Memulai (*Quick Start*)

### 1. Kebutuhan Sistem
- PHP `>= 8.3` (ekstensi: `pdo_sqlite`, `pdo_mysql`, `mbstring`, `zip`, `xml`, `openssl`, `tokenizer`)
- Composer `>= 2.7`
- Node.js `>= 20.0` & NPM
- SQLite 3 & akses jaringan read-only ke database MySQL `sik2`

### 2. Instalasi & Setup Lingkungan
```bash
# Masuk ke direktori proyek
cd FormulariumRS

# Pasang dependensi
composer install
npm install

# Setup konfigurasi lingkungan
cp .env.example .env
php artisan key:generate

# Buat database SQLite dan jalankan migrasi
touch database/database.sqlite
php artisan migrate

# Sinkronisasi data master dokter, principle, dan obat aktif dari SIMRS sik2
php artisan formulary:sync-sik2

# Kompilasi aset Vite untuk produksi
npm run build
```

### 3. Konfigurasi Penting `.env`
Pastikan variabel berikut terisi di berkas `.env`:
```dotenv
APP_NAME="Formularium RS RSUASF"
APP_TIMEZONE=Asia/Jakarta
APP_LOCALE=id

DB_CONNECTION=sqlite
DB_FOREIGN_KEYS=true

# Konfigurasi Backup Otomatis SQLite
FORMULARY_BACKUP_PATH="./storage/app/backups"
FORMULARY_BACKUP_RETENTION_DAYS=30

# Passcode 6-Digit Admin / Tim Farmasi KFT
FORMULARY_ADMIN_PASSCODE="123456"

# Koneksi Database Master SIMRS sik2 (Read-Only)
FORMULARY_SIK2_CONNECTION=sik2
SIK2_DB_HOST=127.0.0.1
SIK2_DB_PORT=3306
SIK2_DB_DATABASE=sik2
SIK2_DB_USERNAME=readonly_user
SIK2_DB_PASSWORD=
```

### 4. Menjalankan Server Pengembangan Lokal
```bash
composer run dev
```
Akses di browser:
- Gerbang Passcode: `http://localhost:8000/gate`
- Formulir Usulan Dokter: `http://localhost:8000/` (setelah login passcode dokter saat periode buka)
- Rekapitulasi & Telaah KFT: `http://localhost:8000/recap`
- Manajemen Periode & Passcode (Admin): `http://localhost:8000/management`

### 5. Membagikan Akses Publik via Cloudflare Tunnel
Untuk pengujian mobile oleh para DPJP:
- **Windows (Herd)**: Jalankan `.\tunnel.bat`
- **macOS (Terminal)**: Jalankan `./tunnel.sh`

Panduan lengkap konfigurasi tunnel tersedia di [docs/PANDUAN_TUNNEL.md](docs/PANDUAN_TUNNEL.md).

---

## Perintah Artisan yang Tersedia

```bash
# 1. Sinkronisasi master dokter, principle, dan obat aktif dari SIMRS sik2
php artisan formulary:sync-sik2
php artisan formulary:sync-sik2 --only=medicines

# 2. Hot-Backup atomic basis data SQLite (Aman WAL, rotasi 30 hari)
php artisan formulary:backup

# 3. Normalisasi nama principle historis (pembersihan PT/CV dan alias)
php artisan formulary:normalize-principals --dry-run
php artisan formulary:normalize-principals

# 4. Menjalankan seluruh pengujian otomatis (85 tests, 652 assertions)
./vendor/bin/pest

# 5. Memeriksa kepatuhan formatting kode PHP
./vendor/bin/pint --test
```

---

## Struktur Direktori Utama

```text
FormulariumRS/
├── app/
│   ├── Console/Commands/
│   │   ├── DatabaseBackupCommand.php         # formulary:backup (SQLite VACUUM INTO)
│   │   ├── NormalizePrincipalsCommand.php    # formulary:normalize-principals (PT/CV strip)
│   │   └── SyncSik2Command.php               # formulary:sync-sik2 (MySQL sik2 -> SQLite)
│   ├── Http/
│   │   ├── Controllers/
│   │   │   ├── FormularyManagementController.php # Periode, passcode dokter, sync manual
│   │   │   ├── PasscodeAuthController.php        # Login/logout passcode 6-digit & reviewer
│   │   │   ├── ProposalController.php            # Form usulan 1x/tahun & snapshot harga
│   │   │   ├── ProposalItemController.php        # Tambah/edit/hapus item (peran dokter & admin)
│   │   │   ├── ProposalRecapController.php       # Rekapitulasi terisolasi dokter vs 4-tab admin
│   │   │   ├── ProposalReviewController.php      # Telaah KFT, harga & bulk propagation
│   │   │   ├── ProposalExportController.php      # Export Batch XLSX & Per Principle XLSX/ZIP
│   │   │   └── SuggestionController.php          # Autocomplete JSON dokter, obat, principle
│   │   ├── Middleware/
│   │   │   ├── EnsureFormularyAuthenticated.php  # Guard sesi passcode (formulary.auth)
│   │   │   ├── EnsureAdminRole.php               # Guard admin KFT (formulary.admin)
│   │   │   └── EnsureDoctorRole.php              # Guard dokter (formulary.doctor)
│   │   └── Requests/
│   │       ├── StoreProposalRequest.php          # Validasi usulan & anti-duplikat obat
│   │       ├── StoreProposalItemRequest.php      # Validasi tambah item pending
│   │       ├── UpdateProposalItemRequest.php     # Validasi edit item
│   │       └── UpdateFormularyPeriodRequest.php  # Validasi pengaturan periode aktif
│   ├── Models/
│   │   ├── Doctor.php                            # Master dokter tersinkron dari sik2
│   │   ├── DoctorPasscode.php                    # Passcode 6-digit dokter per periode
│   │   ├── FormularyPeriod.php                   # Pengaturan periode tahunan & bulan buka
│   │   ├── Medicine.php                          # Master obat aktif non-alkes dari sik2
│   │   ├── Principal.php                         # Master principle tersinkron dari sik2
│   │   ├── Proposal.php                          # Master sesi usulan DPJP (1x/tahun)
│   │   ├── ProposalItem.php                      # Rincian obat, snapshot harga & telaah KFT
│   │   └── ReferenceMedicine.php                 # Kamus referensi obat historis (read-only)
│   ├── Queries/
│   │   ├── ProposalItemRecapQuery.php            # Filter rekapitulasi, sorting & duplikat dokter
│   │   └── ProposalConsensusQuery.php            # Agregasi hibrida 2-tahap konsensus KFT
│   ├── Services/
│   │   ├── AutocompleteService.php               # Saran obat/principle + in_simrs + already_proposed
│   │   ├── FormularySessionService.php           # Manajemen sesi peran & akses dokter
│   │   ├── MedicineSnapshotResolver.php          # Resolusi harga dasar/beli & bahan aktif SIMRS
│   │   ├── PasscodeService.php                   # Generasi/verifikasi passcode & URL WhatsApp
│   │   ├── ProposalExportService.php             # OpenSpout XLSX dual-mode & ZipArchive
│   │   └── Sik2SyncService.php                   # Sinkronisasi read-only MySQL sik2 -> SQLite
│   └── Support/
│       ├── PhoneNormalizer.php                   # Normalisasi nomor HP ke format 628xxx
│       ├── SpreadsheetSanitizer.php              # Sanitasi formula injection OWASP
│       └── TextNormalizer.php                    # Normalisasi spasi, PT/CV, alias & bahan aktif
├── config/
│   ├── database.php                              # Koneksi SQLite WAL & MySQL read-only sik2
│   └── formulary.php                             # Konfigurasi backup, admin passcode & sik2
├── database/
│   ├── factories/                                # Factory seluruh model domain v2.0.0
│   ├── migrations/                               # Skema v1 & aditif v2.0.0 (tanpa drop/rename)
│   └── seeders/                                  # DatabaseSeeder (sinkronisasi via formulary:sync-sik2)
├── docs/
│   ├── DOKUMENTASI_SISTEM.md                     # Dokumentasi teknis & arsitektur komprehensif
│   ├── PANDUAN_TUNNEL.md                         # Panduan konfigurasi Cloudflare Tunnel
│   └── superpowers/                              # Arsip spesifikasi arsitektur & rencana kerja
├── resources/
│   ├── css/app.css                               # Styling Tailwind CSS v4 palet hijau zamrud RS
│   ├── js/app.js                                 # Alpine.js autocomplete, repeater & modal komitmen
│   └── views/
│       ├── auth/passcode-gate.blade.php          # Gerbang login passcode 6-digit
│       ├── components/                           # Layout & Blade components
│       ├── management/index.blade.php            # Halaman Manajemen Periode & Passcode Admin
│       └── proposals/
│           ├── create.blade.php                  # Formulir usulan obat dokter + modal komitmen
│           ├── doctor-recap.blade.php            # Rekapitulasi terisolasi dokter (tanpa harga)
│           ├── index.blade.php                   # Dashboard rekapitulasi 4-tab Admin & modal telaah/export
│           └── partials/
│               └── consensus-tab.blade.php       # Partial tab analitik konsensus sidang KFT
└── tests/
    ├── Feature/                                  # Pengujian integrasi seluruh modul v2.0.0
    └── Unit/                                     # Pengujian unit dasar
```

---

## Lisensi & Kepemilikan
Aplikasi ini dikembangkan khusus untuk **RS Aisyiyah Siti Fatimah Tulangan** di bawah pengelolaan Komite Farmasi dan Terapi (KFT) & Instalasi Farmasi.  
Hak Cipta &copy; 2026 RS Aisyiyah Siti Fatimah Tulangan. Seluruh hak cipta dilindungi.
