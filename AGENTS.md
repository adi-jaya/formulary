# AGENTS.md — Technical Guidelines & Operational Rules for AI Agents

Dokumen ini adalah acuan kerja teknis utama (*ground truth*) bagi seluruh AI coding assistant yang bekerja pada repositori **FormulariumRS** (Sistem Usulan Obat Formularium Rumah Sakit Aisyiyah Siti Fatimah Tulangan).

---

## 1. Overview Stack & Arsitektur Eksisting

### 1.1 Core Technology Stack
- **Runtime & Bahasa**: PHP `^8.2` / `^8.3` (wajib menggunakan `declare(strict_types=1);` pada seluruh berkas PHP).
- **Backend Framework**: Laravel `^12.0` (arsitektur modern berbasis `bootstrap/app.php`, tanpa file `app/Http/Kernel.php` warisan).
- **Database Utama (SQLite 3)**: Terkonfigurasi untuk konkurensi produksi di `config/database.php`:
  - `journal_mode = WAL` (*Write-Ahead Logging*).
  - `busy_timeout = 5000` (toleransi antrean transaksi hingga 5 detik).
  - `synchronous = NORMAL`.
  - `foreign_key_constraints = true`.
  - `transaction_mode = DEFERRED`.
- **Database Master SIMRS (`sik2`)**: Koneksi MySQL **read-only** terpisah (`config/database.php` -> `connections.sik2`, default via `config('formulary.sik2_connection')`) untuk sinkronisasi master dokter (`dokter` + `spesialis`), principle (`industrifarmasi`), dan obat aktif non-alkes (`databarang` + `industrifarmasi`).
- **Frontend Stack**:
  - **Blade Components**: Server-side rendering cepat, layout via `<x-layout>`, komponen reusable di `resources/views/components/` (misal: `<x-custom-select>`, `<x-table-sort-header>`).
  - **Tailwind CSS `^4.0`**: Terintegrasi via `@tailwindcss/vite` di `vite.config.js` dan `@import "tailwindcss";` di `resources/css/app.css`.
  - **Alpine.js `^3.17`**: Dibundel secara lokal via Vite di `resources/js/app.js` (bebas ketergantungan CDN eksternal).
  - **Data Hydration Form**: Data formulir awal dioper melalui `<script id="...-data" type="application/json">` untuk mencegah karakter kutip (`'` atau `"`) merusak parser HTML.
- **Spreadsheet / Export Engine**:
  - `openspout/openspout: ^4.32` untuk ekspor XLSX dual-mode ber-style hijau zamrud RS (Batch Periode 1–3 sheet & Per Principle terdeduplikasi vendor-safe) dengan streaming memori konstan.
  - `ZipArchive` (ekstensi PHP `zip`) untuk mengemas arsip ZIP berisi seluruh file XLSX per principle (`mode=all_zip`).
- **Testing & Tooling**: Pest PHP `^3.7`, Laravel Pint `^1.24`, Laravel Pail `^1.2`.

### 1.2 Struktur Layering Aktual (No Repository Pattern)
> **PENTING**: Repositori ini **TIDAK MENGGUNAKAN** Generic Repository Pattern (`*RepositoryInterface`, `*Repository`). Jangan memperkenalkan lapisan abstraksi repositori buatan.

Aplikasi menggunakan arsitektur modular fungsional:
1. **HTTP Controllers (`app/Http/Controllers/`)**:
   - Berfungsi sebagai orchestrator HTTP.
   - Menerima `FormRequest` atau `Request`, memanggil Service atau Query Object, dan mengembalikan `View`, `RedirectResponse`, `JsonResponse`, atau `StreamedResponse`.
   - Dependency Injection dilakukan langsung via controller method atau constructor.
2. **Form Requests (`app/Http/Requests/`)**:
   - Menangani validasi dan sanitasi awal data input.
   - Menggunakan hook `prepareForValidation(): void` untuk menormalisasi string (membuang spasi ganda, mereduksi dash `-` menjadi `null`) sebelum aturan validasi dievaluasi.
   - Mendefinisikan pesan error berbahasa Indonesia di method `messages(): array`.
3. **Domain Services (`app/Services/`)**:
   - Mengenkapsulasi logika bisnis mandiri, proses multi-langkah, dan integrasi eksternal.
   - Daftar service aktif:
     - `Sik2SyncService`: Sinkronisasi master dokter, principle, dan obat aktif non-alkes dari koneksi MySQL read-only `sik2` ke SQLite tanpa merusak data usulan lokal.
     - `PasscodeService`: Generasi/regenerasi passcode 6-digit unik per dokter per periode, verifikasi otentikasi Admin & Dokter, serta pembentukan template pesan & URL `wa.me` berbasis `PhoneNormalizer`.
     - `FormularySessionService`: Manajemen sesi role (`admin` | `doctor`), akses dokter (`full` | `read_only`), identitas dokter aktif, dan nama penelaah KFT.
     - `MedicineSnapshotResolver`: Resolusi `sik2_medicine_code`, `base_price` (`dasar`), `purchase_price` (`h_beli`), dan `default_active_ingredient` dari tabel `medicines` saat pengajuan atau edit item.
     - `AutocompleteService`: Menggabungkan katalog `medicines`, `principals`, dan riwayat `proposal_items` secara *case-insensitive*, dilengkapi penanda `in_simrs` dan status anonim `already_proposed`.
     - `ProposalExportService`: Generator file XLSX Batch Periode (3 sheet), XLSX Per Principle terdeduplikasi (vendor-safe), dan arsip ZIP semua principle via OpenSpout & `ZipArchive`.
4. **Query Objects (`app/Queries/`)**:
   - Mengenkapsulasi query kompleks, multi-filter, dan join antar tabel.
   - `ProposalItemRecapQuery::build(array $filters = [])` dan `ProposalItemRecapQuery::duplicateDoctorCounts(?int $periodYear)` serta `ProposalConsensusQuery` mengembalikan/memproses instans `Builder` Eloquent murni sehingga fleksibel untuk dipaginasi, dihitung agregatnya (`clone $query`), atau diekspor.
5. **Support Utilities (`app/Support/`)**:
   - Pure helper statis tanpa dependensi database.
   - `TextNormalizer`: Normalisasi spasi Unicode (`\s+/u`), penanganan alias principle pabrikan, normalisasi dash ke `null`, dan `normalizeActiveIngredient()`.
   - `PhoneNormalizer`: Normalisasi nomor telepon ke format internasional `628xxx` untuk tautan WhatsApp.
   - `SpreadsheetSanitizer`: Pencegahan *CSV / Spreadsheet Formula Injection* (mengawali prefix dangerous `=`, `+`, `-`, `@`, `\t`, `\r`, `|`, `%` dengan `'`).
6. **Eloquent Models (`app/Models/`)**:
   - Lean models yang memuat `$fillable`, `casts(): array` (gaya baru Laravel 11/12), dan method relasi bertipe (`HasMany`, `BelongsTo`).
   - Model aktif: `Proposal`, `ProposalItem`, `Doctor`, `Principal`, `Medicine`, `FormularyPeriod`, `DoctorPasscode`, dan `ReferenceMedicine` (legacy read-only untuk kompatibilitas histori).
   - Query CRUD sederhana dan mutasi transaksional langsung dieksekusi via Eloquent di Controller atau Service.

---

## 2. Konvensi Koding Asli Proyek (Coding Conventions)

### 2.1 Deklarasi Tipe Ketat & Standar Penamaan
- **Strict Types**: Wajib mencantumkan `declare(strict_types=1);` tepat setelah tag pembuka `<?php` di setiap berkas PHP tanpa kecuali.
- **Bahasa & Istilah Basis Data**:
  - Tabel database: Bahasa Inggris baku, bentuk jamak snake_case (`proposals`, `proposal_items`, `doctors`, `principals`, `medicines`, `formulary_periods`, `doctor_passcodes`, `reference_medicines`).
  - Kolom database: Bahasa Inggris baku snake_case (`doctor_id`, `doctor_name`, `proposal_date`, `period_year`, `medicine_name`, `active_ingredient`, `principal_name`, `sik2_medicine_code`, `base_price`, `purchase_price`, `apol_price`, `principle_offer_price`, `vendor_notes`).
  - Status telaah `proposal_items.review_status`: Bahasa Indonesia baku `pending`, `disetujui`, `ditolak`, `dipertimbangkan`.
  - Model & Class PHP: PascalCase Bahasa Inggris (`Proposal`, `ProposalItem`, `Doctor`, `Principal`, `Medicine`, `FormularyPeriod`, `DoctorPasscode`).
  - Relasi Model: camelCase (`items()`, `proposal()`, `doctor()`, `passcodes()`).
  - Variabel & Method: camelCase (`$baseDoctors`, `suggestMedicines()`, `normalizePrincipal()`, `normalizeActiveIngredient()`).
  - Routes: Resourceful dot-notation (`auth.gate`, `auth.passcode.verify`, `auth.logout`, `auth.reviewer-name.update`, `management.index`, `management.period.update`, `management.passcodes.generate-all`, `management.passcodes.regenerate`, `management.sync-sik2`, `proposals.create`, `proposals.store`, `proposals.index`, `proposals.items.store`, `proposals.items.update`, `proposals.items.destroy`, `proposals.items.review`, `suggestions.doctors`, `suggestions.medicines`, `suggestions.principals`, `exports.batch.xlsx`, `exports.principle`).

### 2.2 Response API & Endpoint Autocomplete
- Endpoint saran/autocomplete (`/api/suggestions/*`, dilindungi middleware `formulary.auth`; khusus `/api/suggestions/doctors` ditambah `formulary.admin`) mengembalikan JSON dengan wrapper seragam:
  ```json
  {
    "data": [ ... ]
  }
  ```
- Contoh implementasi di Controller:
  ```php
  public function doctors(Request $request, AutocompleteService $service): JsonResponse
  {
      $query = trim((string) $request->query('q', ''));
      if ($query === '') {
          return response()->json(['data' => []]);
      }

      return response()->json(['data' => $service->suggestDoctors($query)]);
  }
  ```

### 2.3 Validasi & Sanitasi Data
- Gunakan Form Request khusus untuk mutasi data (`StoreProposalRequest`, `StoreProposalItemRequest`, `UpdateProposalItemRequest`, `UpdateFormularyPeriodRequest`).
- Selalu sanitasi input di `prepareForValidation()`:
  ```php
  protected function prepareForValidation(): void
  {
      $this->merge([
          // normalisasi item array via TextNormalizer...
      ]);
  }
  ```
- Pada pengajuan dokter (`StoreProposalRequest`), `doctor_id`/`doctor_name` dan `proposal_date` **tidak pernah dipercaya dari input form**; `ProposalController::store()` mengambil identitas dokter dari `FormularySessionService` dan tanggal hari ini (`Carbon::now('Asia/Jakarta')`).
- Aturan validasi wajib menggunakan array notation, bukan pipe-delimited string:
  ```php
  'items' => ['required', 'array', 'min:1', 'max:50'],
  'items.*.medicine_name' => ['required', 'string', 'max:255'],
  'items.*.active_ingredient' => ['nullable', 'string', 'max:255'],
  'items.*.principal_name' => ['nullable', 'string', 'max:255'],
  ```

### 2.4 Gaya Penulisan Eloquent & Query Builder
- **Model Casts**: Definisikan menggunakan method `protected function casts(): array`, bukan property `protected $casts = [...]`.
- **Eksplisit Table Scope**: Saat melakukan join, selalu sertakan prefix tabel pada kolom (`proposals.id`, `proposal_items.proposal_id`) untuk mencegah ambiguitas SQL.
- **Pencarian Aman**: Selalu escape karakter wildcard SQL pada klausa `LIKE` dengan `addcslashes($term, '%_')`:
  ```php
  $term = addcslashes(trim((string) $filters['search']), '%_');
  $query->where('medicine_name', 'like', "%{$term}%");
  ```
- **Transaksi DB & Idempotency**:
  - Mutasi yang melibatkan master-detail wajib dibungkus `DB::transaction(function () { ... });`.
  - Gunakan fingerprint payload SHA-256 dan `Cache::add("formulary:idempotency:{$hash}", true, now()->addSeconds(15))` untuk mencegah duplikasi data akibat double-click atau retry jaringan lambat.
- **Format Tanggal Spreadsheet**: Seluruh ekspor spreadsheet XLSX menggunakan format tanggal lokal `d/m/Y` agar dikenali dengan benar oleh Google Sheets dan Excel regional Indonesia.

---

## 3. Batasan Operasional AI (Strict Rules)

Setiap AI agent yang berinteraksi dengan codebase ini **WAJIB** mematuhi batasan mutlak berikut:

1. **Konsistensi Penuh Terhadap Pola Eksisting**:
   - Wajib menjaga konsistensi dengan pola koding yang sudah ada saat membuat fitur baru atau memperbaiki bug.
   - Selalu ikuti pola layering yang ada (Controller -> Service -> Query Object / Model).
   - Jangan menambahkan arsitektur asing seperti Repository-Interface pattern, CQRS terpisah, Event/Listener yang berlebihan, atau DTO library eksternal tanpa instruksi eksplisit.
   - Pertahankan penggunaan Tailwind CSS v4 dan Alpine.js lokal; jangan memasukkan library CSS/JS lain (Bootstrap, jQuery, CDN script eksternal).
2. **Dilarang Refactor Arsitektur Berjalan Tanpa Instruksi**:
   - Dilarang keras mengubah atau me-refactor arsitektur utama yang sudah berjalan tanpa instruksi eksplisit dari pengguna.
   - Dilarang mengubah struktur rute web dan API utama (`auth.*`, `management.*`, `proposals.*`, `proposals.items.*`, `suggestions.*`, `exports.*`).
   - Dilarang mengubah skema SQLite WAL atau memindahkan database ke provider lain tanpa instruksi eksplisit.
   - Koneksi MySQL `sik2` wajib selalu bersifat **read-only** (`SELECT` saja); dilarang menulis ke database `sik2`.
3. **Integritas Basis Data & Proteksi Migrasi**:
   - **DILARANG MERUSAK SKEMA LAMA**: Jangan pernah membuat file migrasi baru yang me-drop atau me-rename tabel/kolom yang sedang berjalan (`proposals`, `proposal_items`, `doctors`, `principals`, `medicines`, `formulary_periods`, `doctor_passcodes`, `reference_medicines`) tanpa instruksi eksplisit.
   - Jika perlu menambahkan kolom baru, gunakan migrasi terpisah yang bersifat aditif (`nullable` atau memiliki `default`).
   - Jangan pernah menjalankan `migrate:fresh` di lingkungan selain pengujian lokal/testing.
4. **Keamanan, Isolasi Peran & Sanitasi Export**:
   - Seluruh rute aplikasi (kecuali `GET /gate`, `POST /auth/passcode`, dan `POST /auth/logout`) wajib dilindungi middleware `formulary.auth`, dan rute admin (`/management*`, `POST /auth/reviewer-name`, `PATCH /proposals/items/{item}/review`, `/exports/*`, `/api/suggestions/doctors`) wajib dilindungi `formulary.admin`.
   - **Isolasi Dokter**: Rekapitulasi dokter dan respons JSON edit item dokter **dilarang keras** mengekspos kolom harga (`base_price`, `purchase_price`, `apol_price`, `principle_offer_price`) atau `vendor_notes`, dan dokter hanya boleh memodifikasi/menghapus item miliknya sendiri yang berstatus `pending` saat periode berstatus `full`.
   - **Vendor-Safe Export**: Export Per Principle (`ProposalExportService::generatePrincipleXlsx()`) wajib mengecualikan `purchase_price`, `doctor_name`, `proposal_date`, `clinical_justification`, `review_status`, dan `review_notes`.
   - Setiap nilai teks yang dikeluarkan ke XLSX wajib melalui `SpreadsheetSanitizer::sanitizeCell()` untuk mencegah Formula Injection.
5. **Pelaporan Pasca-Tugas & Checklist Persiapan Pengguna (Wajib Proaktif)**:
   - Setiap selesai mengimplementasikan fitur, memperbaiki bug, atau mengeksekusi task apa pun, agent **WAJIB** tidak hanya melaporkan apa yang telah dikerjakan, tetapi juga secara proaktif menyertakan bagian **"Yang Perlu Disiapkan / Dikonfigurasi untuk Review & Uji Coba"**.
   - Sebelum menutup respons akhir, agent **WAJIB** memeriksa dan menyebutkan secara eksplisit seluruh tindakan yang perlu dilakukan pengguna, meliputi:
     - **Sinkronisasi `.env` vs `.env.example`**: Periksa selisih variabel di `.env` aktif terhadap `.env.example` dan `config/*.php`. Sebutkan secara spesifik key baru yang wajib ditambahkan, key yang berubah, serta key usang yang sudah bisa dihapus. Jangan menimpa rahasia/kredensial di `.env` tanpa izin pengguna, tetapi tawarkan untuk membantu merapikannya.
     - **Migrasi, Sinkronisasi Data & Cache**: Sebutkan perintah yang perlu dijalankan di lingkungan lokal/produksi (misal `php artisan migrate`, `php artisan formulary:sync-sik2`, `php artisan optimize:clear`).
     - **Dependensi, Build & Layanan**: Informasikan jika diperlukan `composer install`, `npm install`, `npm run build`, restart server/queue, atau ekstensi PHP tertentu.
     - **Panduan Singkat Uji Coba Langsung**: Sertakan langkah ringkas untuk review langsung oleh pengguna (URL/halaman yang dibuka, role/passcode uji, prasyarat data seperti periode aktif atau koneksi `sik2`, serta alur utama yang perlu diverifikasi).
   - Jika tidak ada konfigurasi atau persiapan tambahan yang dibutuhkan, agent tetap **WAJIB** menyatakannya secara eksplisit (misal: *"Tidak ada perubahan `.env`, migrasi, atau konfigurasi tambahan yang diperlukan"*), agar jelas bahwa pemeriksaan tersebut benar-benar sudah dilakukan.

---

## 4. Perintah Operasional Utama

Gunakan perintah-perintah berikut untuk operasional pengembangan, migrasi, build, dan pengujian:

### 4.1 Menjalankan Server & Environment
```bash
# Menjalankan seluruh stack pengembangan sekaligus (server, queue, logs, vite)
composer dev

# ATAU jalankan terminal terpisah:
php artisan serve
npm run dev
```

### 4.2 Manajemen Database, Migrasi & Sinkronisasi SIMRS
```bash
# Menjalankan migrasi database
php artisan migrate

# Sinkronisasi data master dokter, principle, dan obat aktif dari SIMRS sik2
php artisan formulary:sync-sik2

# Sinkronisasi parsial hanya entitas tertentu (doctors | principals | medicines)
php artisan formulary:sync-sik2 --only=medicines

# Hot-backup atomic database SQLite (rotasi 30 hari)
php artisan formulary:backup

# Normalisasi nama principle historis (simulasi & eksekusi)
php artisan formulary:normalize-principals --dry-run
php artisan formulary:normalize-principals
```

### 4.3 Kompilasi Aset Frontend
```bash
# Build aset untuk produksi (Tailwind v4 & Alpine.js via Vite)
npm run build

# Menjalankan dev server Vite dengan HMR
npm run dev
```

### 4.4 Pengujian (Testing) & Standarisasi Kode
```bash
# Menjalankan seluruh suite Pest PHP (85 tests, 652 assertions)
./vendor/bin/pest

# Menjalankan test via artisan/composer
composer test
# atau:
php artisan test

# Menjalankan uji satu file test tertentu
./vendor/bin/pest tests/Feature/ProposalSubmissionTest.php

# Memeriksa kepatuhan standarisasi kode PHP (Laravel Pint dry-run)
./vendor/bin/pint --test

# Memperbaiki formatting kode secara otomatis
./vendor/bin/pint
```

---

## 5. Prosedur Release & Git Tagging (Operational Guidelines for Agents)

Ketika pengguna menginstruksikan AI Agent untuk membuat **tag** atau **release**, agent **WAJIB** mengikuti alur kerja baku berikut secara disiplin:

### 5.1 Verifikasi Kualitas Pra-Rilis (*Quality Gate*)
Sebelum membuat tag apa pun, agent dilarang langsung mengeksekusi `git tag`. Agent wajib memastikan seluruh tahap verifikasi berikut terpenuhi:
1. **Working Tree Bersih**: Jalankan `git status` dan pastikan tidak ada uncommitted changes atau untracked files yang tertinggal. Jika ada perubahan yang sah, commit terlebih dahulu dengan pesan deskriptif.
2. **Suite Test 100% Pass**: Jalankan `./vendor/bin/pest`. Seluruh pengujian wajib berstatus PASS tanpa error atau peringatan kegagalan.
3. **Standarisasi Kode Bersih**: Jalankan `./vendor/bin/pint --test` untuk memastikan formatting kode PHP mematuhi standar repositori.
4. **Verifikasi Build Aset**: Jalankan `npm run build` untuk memvalidasi bahwa seluruh komponen Blade, Vite, Tailwind CSS v4, dan Alpine.js dapat terkompilasi ke `public/build` tanpa error.
5. **Sinkronisasi Branch**: Pastikan berada di branch `main` dan telah tersinkronisasi dengan upstream (`origin/main`).

### 5.2 Penentuan Versi Berdasarkan Semantic Versioning (SemVer)
- Periksa tag terakhir yang ada dengan `git tag -l --sort=-v:refname` atau `git describe --tags --abbrev=0`.
- Terapkan format `v<MAJOR>.<MINOR>.<PATCH>`:
  - **`v1.0.0`**: Rilis perdana sistem usulan (baseline produksi).
  - **`PATCH` (misal: `v1.0.1`)**: Perbaikan bug, perbaikan CSS/Blade, sanitasi spreadsheet, atau pembaruan dokumentasi tanpa perubahan fitur.
  - **`MINOR` (misal: `v1.1.0`)**: Penambahan fitur baru yang backward-compatible (misal: penambahan filter baru di rekapitulasi, tipe ekspor baru, integrasi API baru).
  - **`MAJOR` (misal: `v2.0.0`)**: Perubahan arsitektur mendasar, breaking changes skema database, atau perombakan alur formulir yang mengubah kontrak data lama.

### 5.3 Pembuatan Annotated Git Tag
Agent **WAJIB** menggunakan annotated tag (bendera `-a`), bukan lightweight tag:
```bash
# Contoh pembuatan annotated tag
git tag -a v1.0.0 -m "Release v1.0.0: Sistem Usulan Obat Formularium RS Aisyiyah Siti Fatimah Tulangan"

# Verifikasi metadata tag
git show v1.0.0

# Push tag ke remote GitHub
git push origin v1.0.0
```
> **PENTING**: Dilarang menggunakan force push (`--force`) pada tag yang sudah dipublikasikan ke remote.

### 5.4 Pembuatan GitHub Release & Penyusunan Catatan Rilis (*Release Notes*)
1. Jika GitHub CLI (`gh`) tersedia dan terautentikasi:
   ```bash
   gh release create v1.0.0 \
     --title "v1.0.0 — Rilis Awal Sistem Usulan Obat Formularium RS" \
     --generate-notes
   ```
2. Jika pembuatan release dilakukan via antarmuka web GitHub, Agent wajib menyajikan teks **Catatan Rilis (*Release Notes*)** yang terstruktur rapi untuk disalin pengguna, dengan struktur:
   - **Ringkasan Rilis**: Tujuan dan konteks rilis ini.
   - **Fitur Baru (Added)**: Fitur yang baru diimplementasikan beserta dampaknya bagi pengguna/DPJP/Farmasi.
   - **Perbaikan & Peningkatan (Changed / Fixed)**: Perbaikan bug, performa, atau penyesuaian UI.
   - **Dokumentasi & Operasional (Docs)**: Pembaruan panduan atau file referensi teknis.
   - **Status Pengujian**: Ringkasan jumlah test passing pada versi tersebut.
