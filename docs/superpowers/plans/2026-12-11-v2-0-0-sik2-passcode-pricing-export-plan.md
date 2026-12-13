# Rencana Implementasi Rinci `v2.0.0` — FormulariumRS

**Acuan Spesifikasi**: [2026-12-11-v2-0-0-sik2-passcode-pricing-export-design.md](../specs/2026-12-11-v2-0-0-sik2-passcode-pricing-export-design.md)  
**Target Versi**: `v2.0.0`  
**Prinsip Kerja**: Incremental TDD (tulis/perbarui test Pest per fase, jaga strict types `declare(strict_types=1);`, ikuti layering Controller → FormRequest → Service / Query Object → Eloquent Model tanpa Repository Pattern).

---

## Ringkasan Urutan Fase

| Fase | Fokus Utama | Ketergantungan |
|---|---|---|
| **Fase 1** | Konfigurasi `sik2` (read-only), Migrasi Skema SQLite, & Model Eloquent | — |
| **Fase 2** | `Sik2SyncService`, Command `formulary:sync-sik2`, & Pembaruan Autocomplete | Fase 1 |
| **Fase 3** | Sistem Passcode 6 Digit, Middleware Sesi, & Gerbang Login Popup | Fase 1, 2 |
| **Fase 4** | Modul Manajemen Formulir (Periode, Generator Passcode 1-Klik, Copy WA & `wa.me`) | Fase 2, 3 |
| **Fase 5** | Formulir Usulan Dokter (Auto/Readonly, Bahan Aktif, Snapshot Harga, Duplikasi, Popup Komitmen) | Fase 2, 3 |
| **Fase 6** | Rekapitulasi Berbasis Peran (Dokter Terisolasi + Edit Item vs Admin Lengkap + Status Baru + Harga Principle) | Fase 3, 5 |
| **Fase 7** | Export Excel Dual-Mode (Batch Periode 3-Sheet XLSX + Per Principle XLSX/ZIP) | Fase 6 |
| **Fase 8** | Pembersihan Fitur Legacy (Portal Sifast, CSV Importer, Google Sheets Webhook & Live CSV UI) | Fase 2, 6, 7 |
| **Fase 9** | Pembaruan Dokumentasi, Verifikasi Menyeluruh (Pest, Pint, Vite Build) | Semua Fase |

---

## Fase 1 — Konfigurasi `sik2`, Migrasi Skema SQLite & Model Eloquent

### Tujuan
Menyiapkan koneksi database `sik2` read-only, membuat 5 tabel baru di SQLite, menambahkan kolom aditif pada `proposals` dan `proposal_items`, memigrasikan nilai status telaah lama, serta membuat/memperbarui Model dan Factory.

### Daftar Berkas
1. **Edit `config/database.php`**:
   - Tambah koneksi `'sik2'` (driver `mysql`, host/port/database/username/password dari env `SIK2_DB_*`, `strict => false` untuk kompatibilitas MariaDB/MySQL Khanza).
2. **Edit `config/formulary.php` & `.env.example`**:
   - Tambah `'admin_passcode' => env('FORMULARY_ADMIN_PASSCODE', '')`.
   - Tambah `'sik2_connection' => env('FORMULARY_SIK2_CONNECTION', 'sik2')`.
   - Tambah daftar `excluded_medicine_type_codes` (`['JB03', 'JB04', 'J020', 'J019', 'J018', 'JB05']`).
3. **Buat Migrasi Baru** (urutan kronologis):
   - `database/migrations/2026_12_11_000001_create_sik2_cache_tables.php`: membuat tabel `doctors`, `principals`, `medicines`.
   - `database/migrations/2026_12_11_000002_create_formulary_management_tables.php`: membuat tabel `formulary_periods`, `doctor_passcodes`.
   - `database/migrations/2026_12_11_000003_add_v2_columns_to_proposals_and_items_tables.php`:
     - Tambah `doctor_id`, `period_month` ke `proposals` (+ index `(doctor_id, period_year)`).
     - Tambah `sik2_medicine_code`, `active_ingredient`, `base_price`, `purchase_price`, `apol_price`, `principle_offer_price`, `vendor_notes` ke `proposal_items`.
     - Migrasi data status: `approved` → `disetujui`, `substituted` → `dipertimbangkan`, `rejected` → `ditolak`.
4. **Buat Model & Factory Baru**:
   - `app/Models/Doctor.php` + `database/factories/DoctorFactory.php`
   - `app/Models/Principal.php` + `database/factories/PrincipalFactory.php`
   - `app/Models/Medicine.php` + `database/factories/MedicineFactory.php`
   - `app/Models/FormularyPeriod.php` + `database/factories/FormularyPeriodFactory.php`
   - `app/Models/DoctorPasscode.php` + `database/factories/DoctorPasscodeFactory.php`
5. **Perbarui Model & Factory Eksisting**:
   - `app/Models/Proposal.php`: tambah `doctor_id`, `period_month` di `$fillable` & `casts()`, tambah relasi `doctor(): BelongsTo`.
   - `app/Models/ProposalItem.php`: tambah 7 kolom baru di `$fillable` & `casts()`, konstanta/helper status resmi (`STATUS_PENDING`, `STATUS_DISETUJUI`, `STATUS_DITOLAK`, `STATUS_DIPERTIMBANGKAN`).
   - Perbarui `ProposalFactory.php` & `ProposalItemFactory.php`.

### Verifikasi Fase 1
- `php artisan migrate` berjalan bersih pada SQLite lokal dan testing in-memory.
- Buat/perbarui `tests/Feature/DatabaseSchemaAndWalTest.php` untuk memverifikasi seluruh tabel/kolom baru & migrasi data status.

---

## Fase 2 — `Sik2SyncService`, Artisan Command & Pembaruan Autocomplete

### Tujuan
Menarik data `dokter` (+ `spesialis`), `industrifarmasi`, dan `databarang` dari `sik2` secara *read-only* ke SQLite, serta mengarahkan seluruh endpoint autocomplete ke tabel baru.

### Daftar Berkas
1. **Buat `app/Support/PhoneNormalizer.php`**:
   - Helper statis untuk membersihkan `no_telp` (`08xx` → `628xx`, validasi panjang digit 10–15 untuk kelayakan tautan `wa.me`).
2. **Edit `app/Support/TextNormalizer.php`**:
   - Tambah `normalizeActiveIngredient(?string $value): ?string` yang membersihkan spasi serta mengembalikan `null` jika `-` atau mengandung kata lokasi penyimpanan (`gudang`, `rak`, `lemari`, `etalase`, `implan`, `ruang`).
3. **Buat `app/Services/Sik2SyncService.php`**:
   - `syncAll(): array{doctors: int, principals: int, medicines: int, synced_at: string}`
   - `syncDoctors(): int` — `DB::connection($conn)->table('dokter')->leftJoin('spesialis', ...)` (upsert ke `doctors`, nonaktifkan dokter yang tidak lagi `status = '1'`).
   - `syncPrincipals(): int` — `industrifarmasi` tanpa `-` (upsert ke `principals`).
   - `syncMedicines(): int` — `databarang` `status = '1'` LEFT JOIN `industrifarmasi`, filter `whereNotIn('kdjns', $excludedCodes)`, normalisasi `letak_barang` → `active_ingredient`, simpan `dasar` → `base_price` & `h_beli` → `purchase_price` (chunked upsert agar hemat memori, nonaktifkan yang tidak aktif lagi).
   - Penanganan error yang rapi (melempar `RuntimeException` ramah saat koneksi `sik2` gagal tanpa merusak data SQLite eksisting).
4. **Buat `app/Console/Commands/SyncSik2Command.php`**:
   - Signature: `formulary:sync-sik2 {--only= : doctors|principals|medicines}`
   - Output ringkas jumlah baris tersinkron.
5. **Edit `routes/console.php`**:
   - Ganti jadwal `formulary:sync-doctors` menjadi `Schedule::command('formulary:sync-sik2')->twiceDaily(6, 18)->runInBackground();`.
6. **Perbarui `app/Services/AutocompleteService.php` & `app/Http/Controllers/SuggestionController.php`**:
   - `suggestMedicines(string $query, int $limit = 15, ?int $periodYear = null, ?int $excludeDoctorId = null)`: membaca dari `medicines` (`is_active = true`) digabung histori `proposal_items`, mengembalikan `{ medicine_name, active_ingredient, principal_name, sik2_medicine_code, in_simrs, already_proposed }` (flag `already_proposed` anonim — hanya boolean apakah obat sudah diusulkan dokter lain di `period_year` aktif tanpa mengembalikan nama dokter).
   - `suggestPrincipals(string $query, int $limit = 15)`: membaca dari `principals` digabung histori `proposal_items`.
   - Endpoint `doctors` (jika masih dipakai di filter Admin): membaca dari `doctors` lokal.

### Verifikasi Fase 2
- Jalankan `php artisan formulary:sync-sik2` terhadap database `sik2` lokal dan verifikasi jumlah data di SQLite (~140 dokter, ~91 principle, obat aktif non-alkes).
- Buat `tests/Feature/Sik2SyncServiceTest.php` (menggunakan koneksi SQLite dummy untuk mensimulasikan tabel `sik2` di test suite agar berjalan deterministik di CI/testing tanpa ketergantungan MySQL) dan perbarui `tests/Feature/AutocompleteSuggestionTest.php`.

---

## Fase 3 — Sistem Passcode 6 Digit, Middleware Sesi & Gerbang Popup

### Tujuan
Membangun lapisan autentikasi gerbang tunggal berbasis Passcode 6 digit untuk Admin/Farmasi dan Dokter lengkap dengan aturan masa berlaku periode.

### Daftar Berkas
1. **Buat `app/Services/PasscodeService.php`**:
   - `hashPasscode(string $code): string` (HMAC-SHA256 dengan `app.key`).
   - `generateUniqueCode(): string` (6 digit numerik `'000000'`–`'999999'`, menghindari tabrakan dengan `admin_passcode` dan `passcode_hash` yang sudah ada).
   - `generateForAllActiveDoctors(int $periodYear, int $openMonth): array{created: int, skipped: int}` — hanya membuat untuk dokter aktif yang belum memiliki passcode pada `$periodYear`.
   - `regenerateForDoctor(Doctor $doctor, int $periodYear, int $openMonth): DoctorPasscode`.
   - `decryptCode(DoctorPasscode $passcode): string`.
   - `verify(string $inputCode, ?Carbon $now = null): array` — mengembalikan struktur hasil verifikasi terstandar (`status`: `admin` | `doctor_full` | `doctor_read_only` | `invalid` | `not_open` | `expired`, beserta `message`, `doctor`, `period_year`).
   - `buildWhatsappMessage(Doctor $doctor, DoctorPasscode $passcode, FormularyPeriod $period): string`.
   - `buildWhatsappUrl(Doctor $doctor, string $message): ?string`.
2. **Buat `app/Services/FormularySessionService.php`**:
   - Enkapsulasi baca/tulis sesi (`isAuthenticated()`, `isAdmin()`, `isDoctor()`, `doctorId()`, `doctorName()`, `periodYear()`, `accessMode()`, `canDoctorEdit()`, `reviewerName()`, `loginAdmin()`, `loginDoctor()`, `logout()`).
3. **Buat Middleware**:
   - `app/Http/Middleware/EnsureFormularyAuthenticated.php` — mengarahkan guest ke halaman gerbang popup Passcode (atau 401 JSON untuk AJAX/API).
   - `app/Http/Middleware/EnsureAdminRole.php` — membatasi rute Admin/Farmasi (403 untuk dokter).
   - `app/Http/Middleware/EnsureDoctorRole.php` — membatasi rute khusus Dokter (redirect Admin ke `/recap` untuk `GET /`, 403 untuk mutasi).
   - Daftarkan alias middleware di `bootstrap/app.php`.
4. **Buat `app/Http/Controllers/PasscodeAuthController.php`**:
   - `showGate()`: menampilkan halaman gerbang dengan popup dialog Passcode 6 digit (jika sudah login, redirect otomatis sesuai peran).
   - `verify(Request $request)`: throttle `15,1`, verifikasi 6 digit via `PasscodeService`, set sesi & regenerate session ID, kembalikan JSON `{ success, role, welcome_message, redirect_url }`.
   - `logout(Request $request)`: invalidate session & redirect ke gerbang.
   - `updateReviewerName(Request $request)`: khusus Admin, mengubah nama petugas penelaah di sesi aktif.
5. **Buat View `resources/views/auth/passcode-gate.blade.php`**:
   - Halaman gerbang elegan bernuansa hijau zamrud RS dengan modal dialog Passcode 6 digit terpusat, input 6 digit responsif (support ketik, backspace, paste 6 digit), feedback inline saat salah, dan animasi pesan sukses `"Selamat Datang, [NAMA_DOKTER]"` sebelum redirect.
6. **Perbarui `resources/views/components/layout.blade.php`**:
   - Navigasi adaptif berdasarkan peran sesi:
     - **Admin/Farmasi**: tab `Rekapitulasi Usulan` & `Manajemen Formulir` + badge `Admin Farmasi` + tombol `Keluar`.
     - **Dokter**: tab `Formulir Usulan` (tampil hanya jika `full` & belum submit) & `Rekapitulasi Saya` + badge nama dokter + tombol `Keluar`.

### Verifikasi Fase 3
- Buat `tests/Feature/PasscodeAuthTest.php` menguji:
  - Guest mengakses `/` atau `/recap` melihat gerbang passcode.
  - Passcode Admin sukses → redirect `/recap`, tidak bisa akses `POST /proposals`.
  - Passcode Dokter sebelum bulan target → ditolak (`"Formulir Usulan Obat belum dibuka"`).
  - Passcode Dokter saat saklar ditutup → ditolak.
  - Passcode Dokter saat bulan target & terbuka → sukses (`"Selamat Datang, [NAMA_DOKTER]"`), redirect `/` (jika belum submit) atau `/recap` (jika sudah submit).
  - Passcode Dokter setelah bulan target lewat (tahun sama, sudah submit) → masuk mode `read_only`, redirect `/recap`.
  - Passcode Dokter beda tahun → ditolak (`expired`).
  - Passcode salah → ditolak & terkena rate-limit setelah batas percobaan.

---

## Fase 4 — Menu Manajemen Formulir (Khusus Admin/Farmasi)

### Tujuan
Menyediakan antarmuka lengkap bagi Farmasi untuk mengatur jadwal buka/tutup formulir, sinkronisasi `sik2`, generate passcode 1-klik, regenerate satuan, copy pesan WA, dan tombol `wa.me`.

### Daftar Berkas
1. **Buat `app/Http/Requests/UpdateFormularyPeriodRequest.php`**:
   - Validasi `period_year` (2024–2100), `open_month` (1–12), `is_open` (boolean).
2. **Buat `app/Http/Controllers/FormularyManagementController.php`**:
   - `index(Request $request)`: tampilkan halaman Manajemen Formulir (periode aktif, daftar dokter + status passcode + status submit + pesan WA + tautan `wa.me`, info sync `sik2` terakhir).
   - `updatePeriod(UpdateFormularyPeriodRequest $request)`: simpan/perbarui `formulary_periods` dan sinkronkan `open_month` pada `doctor_passcodes` tahun tersebut.
   - `generateAllPasscodes(Request $request, PasscodeService $service)`: 1-klik generate untuk semua dokter aktif yang belum punya passcode.
   - `regeneratePasscode(Request $request, Doctor $doctor, PasscodeService $service)`: regenerate satuan per dokter.
   - `syncSik2(Sik2SyncService $service)`: jalankan sync manual `sik2` dan kembalikan ringkasan flash sukses/gagal.
3. **Buat View `resources/views/management/index.blade.php`**:
   - Kartu 1: Pengaturan Jadwal Pembukaan Formulir (Tahun, Bulan, Saklar Buka/Tutup, status badge live).
   - Kartu 2: Status & Tombol Sync Data SIMRS (`sik2`) (jumlah dokter, obat, principle, timestamp sync terakhir).
   - Kartu 3: Daftar Dokter & Pengelolaan Passcode (search, filter status, tombol **"Generate Passcode Semua Dokter"**, tabel passcode dengan tombol **Copy WA**, tombol **`wa.me`**, dan **Regenerate**).
4. **Daftarkan Rute Admin di `routes/web.php`** (di bawah grup `middleware(['formulary.auth', 'formulary.admin'])`):
   - `GET /management` → `management.index`
   - `PUT /management/period` → `management.period.update`
   - `POST /management/passcodes/generate-all` → `management.passcodes.generate-all`
   - `POST /management/passcodes/{doctor}/regenerate` → `management.passcodes.regenerate`
   - `POST /management/sync-sik2` → `management.sync-sik2`

### Verifikasi Fase 4
- Buat `tests/Feature/FormularyManagementTest.php` menguji:
  - Dokter mendapat 403 saat mengakses `/management`.
  - Admin dapat mengatur tahun, bulan, dan saklar buka/tutup.
  - Generate semua hanya membuatkan untuk dokter aktif yang belum punya (tidak menimpa passcode lama).
  - Regenerate satuan menghasilkan passcode 6 digit baru yang berbeda dan membatalkan kode lama.
  - Template pesan WA memuat nama dokter, passcode, dan `APP_URL`; tautan `wa.me` menormalisasi `08xx` → `628xx` dan kosong jika `phone` null.

---

## Fase 5 — Formulir Usulan Dokter & Popup Komitmen

### Tujuan
Memperbarui formulir usulan dokter agar terikat sesi dokter, tanggal otomatis readonly, mendukung Bahan Aktif, menyimpan snapshot harga `sik2`, mencegah duplikasi baris dalam 1 dokter, membatasi 1x kirim per tahun, dan menampilkan popup dialog komitmen sebelum submit final.

### Daftar Berkas
1. **Perbarui `app/Http/Requests/StoreProposalRequest.php`**:
   - Hapus ketergantungan input `doctor_name` & `proposal_date` dari user (keduanya diambil dari sesi & tanggal hari ini di server).
   - Tambah validasi `items.*.sik2_medicine_code` (`nullable|string|max:32`), `items.*.active_ingredient` (`nullable|string|max:255`).
   - Tambah aturan validasi custom (`after()`) untuk menolak duplikasi `medicine_name` (case-insensitive setelah `TextNormalizer::collapseWhitespace`) dalam array `items` yang sama.
2. **Buat `app/Services/MedicineSnapshotResolver.php`**:
   - Method `resolve(?string $sik2Code, string $medicineName): array{sik2_medicine_code: ?string, base_price: ?float, purchase_price: ?float, default_active_ingredient: ?string}` untuk mencocokkan obat terhadap tabel `medicines` dan mengembalikan snapshot harga `dasar` & `h_beli`.
3. **Perbarui `app/Http/Controllers/ProposalController.php`**:
   - `create()`: khusus dokter `full`; jika dokter sudah memiliki proposal di `period_year` berjalan → redirect ke `proposals.index` dengan info *"Anda sudah mengirimkan usulan pada periode ini. Anda dapat meninjau atau mengubahnya di sini."*
   - `store()`: cek ulang hak akses & batas 1x kirim dalam transaksi DB; gunakan `doctor_id` & `doctor_name` dari sesi, `proposal_date = Carbon::now('Asia/Jakarta')->toDateString()`, `period_year = $sessionPeriodYear`, `period_month = (int) $now->format('n')`; resolve snapshot harga `dasar` & `h_beli` per item; redirect ke `proposals.index` dengan flash `submitted_summary`.
4. **Perbarui `resources/views/proposals/create.blade.php` & `resources/js/app.js`**:
   - Tampilkan kartu identitas Dokter (readonly) & Tanggal Usulan hari ini (readonly).
   - Tambah input **Bahan Aktif** per baris obat (auto-fill saat memilih dari dropdown autocomplete `medicines`, tetap bisa diedit).
   - Tampilkan badge status pada setiap opsi dropdown autocomplete **Nama Obat**: badge hijau **`Ada di SIMRS`** (`in_simrs`) dan badge biru/amber **`Sudah Diusulkan`** (`already_proposed`, anonim tanpa nama dokter).
   - Deteksi & peringatkan baris duplikat dalam formulir dokter secara real-time sebelum kirim.
   - Tambahkan **Modal Dialog Konfirmasi & Komitmen** sebelum submit final saat dokter menekan tombol Kirim (dengan ucapan terima kasih, ringkasan jumlah obat, pesan komitmen yang halus dan sopan, tombol *"Periksa Kembali"* & *"Ya, Kirim Usulan"*).

### Verifikasi Fase 5
- Perbarui `tests/Feature/ProposalSubmissionTest.php` menguji:
  - Dokter tidak bisa memalsukan `doctor_name` atau `proposal_date`.
  - Snapshot `base_price`, `purchase_price`, `sik2_medicine_code` tersimpan saat cocok katalog `medicines`, dan bernilai `null` untuk obat baru.
  - Duplikasi obat dalam 1 form ditolak; obat sama oleh dokter berbeda diizinkan.
  - Submit ke-2 oleh dokter yang sama pada periode tahun yang sama ditolak / diarahkan ke Rekap.
  - Admin yang mengakses `/` diarahkan ke `/recap` dan `POST /proposals` ditolak 403.

---

## Fase 6 — Rekapitulasi Berbasis Peran, Status Baru, Harga Principle & Edit Item

### Tujuan
Memisahkan pengalaman Rekapitulasi antara Dokter (sederhana, terisolasi, tanpa harga, bisa edit item `pending`) dan Admin/Farmasi (lengkap, harga `sik2`, harga penawaran principle + propagasi massal, 4 status telaah baru, edit & hapus item, deteksi duplikasi antar dokter).

### Daftar Berkas
1. **Perbarui `app/Queries/ProposalItemRecapQuery.php`**:
   - Tambah seleksi kolom baru: `sik2_medicine_code`, `active_ingredient`, `base_price`, `purchase_price`, `apol_price`, `principle_offer_price`, `vendor_notes`, `proposals.doctor_id`.
   - Tambah filter `doctor_id` (untuk isolasi ketat dokter), `availability` (`available` → `whereNotNull('sik2_medicine_code')`, `unavailable` → `whereNull('sik2_medicine_code')`).
   - Perluas `search` agar mencakup `active_ingredient`.
   - Tambah kolom sort baru di `SORT_MAP`: `active_ingredient`, `base_price`, `purchase_price`, `apol_price`, `principle_offer_price`.
   - Tambah helper untuk menghitung jumlah dokter pengusul per `medicine_name` (case-insensitive) pada periode aktif (khusus Admin) agar baris duplikat antar dokter mendapat badge *"X Dokter"*.
2. **Perbarui `app/Queries/ProposalConsensusQuery.php`**:
   - Sertakan `active_ingredient`, status ketersediaan SIMRS, rata-rata/nilai `base_price`, `purchase_price`, `principle_offer_price`, dan rincian status telaah per pengusul.
3. **Perbarui `app/Http/Controllers/ProposalRecapController.php`**:
   - Deteksi peran dari `FormularySessionService`:
     - **Dokter**: paksa `filters['doctor_id'] = $session->doctorId()`, abaikan filter `doctor`, `date_from`, `date_to`, `tab=consensus`; render view sederhana `proposals.doctor-recap` (tanpa kolom harga sama sekali).
     - **Admin**: muat seluruh filter (termasuk `availability`), 4 status baru (`pending`, `disetujui`, `ditolak`, `dipertimbangkan`), metrik ringkasan & konsensus; render `proposals.index`.
4. **Perbarui `app/Http/Controllers/ProposalReviewController.php`** (khusus Admin):
   - Hapus method `auth()` & `logout()` lama (sudah digantikan `PasscodeAuthController`).
   - Perbarui `update(Request $request, ProposalItem $item)`:
     - Validasi `review_status` (`in:pending,disetujui,ditolak,dipertimbangkan`), `review_notes` (`nullable|string|max:2000`), `vendor_notes` (`nullable|string|max:2000`), `apol_price` (`nullable|numeric|min:0|max:999999999`), `principle_offer_price` (`nullable|numeric|min:0|max:999999999`), `apply_price_to_same_medicine` (`boolean`), `apply_apol_to_same_ingredient` (`boolean`).
     - Jika `apply_apol_to_same_ingredient === true` dan `apol_price` diisi: perbarui `apol_price` ke semua `proposal_items` di `period_year` sama yang memiliki `LOWER(active_ingredient)` sama (atau `LOWER(medicine_name)` sama bila `active_ingredient` kosong).
     - Jika `apply_price_to_same_medicine === true` (dan `principle_offer_price` atau `vendor_notes` diisi): perbarui juga `principle_offer_price` dan/atau `vendor_notes` pada seluruh `proposal_items` lain di `period_year` yang sama yang memiliki `LOWER(medicine_name)` dan `LOWER(COALESCE(principal_name, ''))` sama.
     - Kembalikan JSON termasuk jumlah item terkait yang ikut diperbarui harganya.
5. **Buat `app/Http/Controllers/ProposalItemController.php`** (Edit/Tambah/Hapus Item untuk Dokter & Admin):
   - `store(StoreProposalItemRequest $request)`: khusus dokter (`access_mode === 'full'`) menambah item baru ke usulan tahun berjalannya (cek duplikasi & batas maks 50 item, resolve snapshot harga).
   - `update(UpdateProposalItemRequest $request, ProposalItem $item)`:
     - **Admin**: boleh edit item siapa pun (`medicine_name`, `active_ingredient`, `principal_name`, `clinical_justification`, plus refresh snapshot harga jika obat diubah).
     - **Dokter**: hanya boleh edit item miliknya sendiri saat `access_mode === 'full'` dan `review_status === 'pending'` (403 jika milik dokter lain, periode tutup, atau sudah ditelaah). Cek duplikasi dengan item lain miliknya.
   - `destroy(Request $request, ProposalItem $item)`:
     - **Admin**: boleh hapus item mana pun (hapus header `Proposal` bila itu item terakhir).
     - **Dokter**: hanya boleh hapus item miliknya saat `access_mode === 'full'`, `review_status === 'pending'`, dan masih tersisa minimal 1 item pada usulan tersebut.
6. **Buat / Perbarui Views**:
   - Buat `resources/views/proposals/doctor-recap.blade.php` (halaman rekap sederhana khusus Dokter: filter Tahun saja, tanpa harga, badge status berwarna, tombol edit/hapus pada item `pending` + modal tambah/edit obat saat periode buka).
   - Perbarui `resources/views/proposals/index.blade.php` & `resources/views/proposals/partials/consensus-tab.blade.php` (Admin: 4 tab laporan *Daftar Obat Keseluruhan*, *Sudah Tersedia di SIMRS*, *Belum Tersedia di SIMRS*, & *Konsensus*, kolom Harga Dasar, Harga Beli, Harga APOL, Harga Penawaran Principle, badge duplikasi antar dokter, 4 status baru, modal telaah + input Harga APOL + Harga Principle + Catatan untuk Principle dengan opsi propagasi, modal edit item, tombol hapus item, tombol Export Laporan Batch/Tab & Export per Principle, tanpa kartu Live CSV Feed).

### Verifikasi Fase 6
- Perbarui & perluas test suite:
  - `tests/Feature/ProposalRecapFilterTest.php`
  - `tests/Feature/ProposalRecapSortingTest.php`
  - `tests/Feature/ProposalReviewTest.php` (4 status baru + catatan + harga principle + propagasi massal)
  - `tests/Feature/ProposalConsensusQueryTest.php` & `tests/Feature/ProposalConsensusTabTest.php`
  - Buat `tests/Feature/DoctorRecapIsolationAndEditTest.php` (isolasi data dokter, harga tidak bocor di HTML/JSON, edit & tambah/hapus item `pending`, terkunci saat sudah ditelaah atau `read_only`, hak edit & hapus Admin).

---

## Fase 7 — Export Excel Dual-Mode (Batch Periode & Per Principle)

### Tujuan
Menyediakan dua fitur ekspor Excel khusus Admin/Farmasi: (1) **Export Batch Periode** 3-sheet XLSX dan (2) **Export per Principle** (1 XLSX untuk 1 principle terpilih atau ZIP berisi XLSX per principle) dengan deduplikasi & penyembunyian data rahasia RS/dokter.

### Daftar Berkas
1. **Perbarui `app/Services/ProposalExportService.php`**:
   - `generateBatchXlsx(array $filters = [], string $scope = 'all'): string`:
     - Saat `scope = 'all'`, membuat workbook OpenSpout dengan 3 sheet (`Daftar Obat`, `Belum Tersedia di SIMRS`, `Sudah Tersedia di SIMRS`); saat `scope = 'available'` atau `'unavailable'`, membuat 1 sheet khusus sesuai tab aktif.
     - Kolom: `No`, `Tanggal`, `Tahun`, `Nama Obat`, `Bahan Aktif`, `Principle`, `Harga Dasar (SIMRS)`, `Harga Beli (SIMRS)`, `Harga APOL`, `Harga Penawaran Principle`, `Nama Dokter`, `Alasan Klinis`, `Status`, `Catatan Farmasi`.
     - Menggunakan label status terbaca (`Menunggu Telaah`, `DISETUJUI`, `DITOLAK`, `DIPERTIMBANGKAN`) dan sanitasi `SpreadsheetSanitizer::sanitizeCell()`.
   - `generatePrincipleXlsx(string $principalName, array $filters = []): string`:
     - Memfilter berdasarkan `principal_name` (atau tanpa principle bila khusus), **mendeduplikasi** per `mb_strtolower(medicine_name)` sambil menghitung `Jumlah Pengusul` (banyaknya dokter unik yang mengusulkan obat tersebut ke principle tersebut) dan menggabungkan `vendor_notes` unik.
     - Kolom untuk vendor: `No`, `Nama Obat`, `Bahan Aktif`, `Principle`, `Jumlah Pengusul`, `Harga Dasar`, `Harga APOL`, `Harga Penawaran Principle`, `Catatan Farmasi`, `Catatan Principle`.
     - Mengecualikan **Harga Beli (`h_beli`)**, Nama Dokter, Tanggal Usulan, Alasan Klinis, maupun Status & Catatan Telaah Internal (`review_notes`).
   - `generateAllPrinciplesZip(array $filters = []): string`:
     - Mengelompokkan seluruh principle unik dari hasil query filter aktif, membuat 1 file XLSX per principle via `generatePrincipleXlsx()`, lalu membungkusnya ke 1 file `.zip` menggunakan `ZipArchive` dan membersihkan file temporer XLSX setelah masuk ZIP.
2. **Perbarui `app/Http/Controllers/ProposalExportController.php`** (dilindungi `formulary.auth` + `formulary.admin`):
   - `batchXlsx(Request $request, ProposalExportService $service)`: `GET /exports/batch.xlsx`
   - `principle(Request $request, ProposalExportService $service)`: `GET /exports/principle` (parameter `mode=single&principal=...` atau `mode=all_zip`).
   - Hapus method `csv()`.
3. **UI Modal Export di `resources/views/proposals/index.blade.php`**:
   - Tombol **"Export Batch Periode (XLSX)"** (langsung unduh mengikuti filter aktif).
   - Tombol **"Export per Principle"** membuka modal pilihan: unduh 1 Principle (dropdown principle yang ada di periode aktif) atau unduh Semua Principle (ZIP).

### Verifikasi Fase 7
- Perbarui `tests/Feature/ProposalExportTest.php` menguji:
  - Akses export ditolak 403 bagi dokter.
  - Export Batch Periode menghasilkan XLSX valid berisi tepat 3 sheet (`Daftar Obat`, `Belum Tersedia di SIMRS`, `Sudah Tersedia di SIMRS`) dengan distribusi baris & kolom harga yang akurat.
  - Export per Principle (`single`) menghasilkan XLSX terdeduplikasi yang menyertakan `Jumlah Pengusul`, `Harga Dasar`, `Harga APOL`, dan `Catatan Farmasi` (dari `vendor_notes`), namun mengecualikan `Harga Beli` (`h_beli`), Nama Dokter, dan catatan telaah internal (`review_notes`).
  - Export per Principle (`all_zip`) menghasilkan arsip ZIP valid berisi file XLSX terpisah per principle.
  - Formula injection (`=CMD`, `+SUM`, `-1`, `@HYPERLINK`) tetap tersanitasi dengan awalan `'`.

---

## Fase 8 — Pembersihan Fitur Legacy

### Tujuan
Menghapus seluruh kode, command, konfigurasi, dan test yang sudah digantikan secara resmi pada `v2.0.0`.

### Daftar Penghapusan
- **Services**:
  - `app/Services/DoctorDirectoryService.php`
  - `app/Services/FormularyCsvImporter.php`
  - `app/Services/GoogleSheetSyncService.php`
- **Commands**:
  - `app/Console/Commands/SyncDoctorsCommand.php`
  - `app/Console/Commands/ImportFormularyCsvCommand.php`
  - `app/Console/Commands/SyncGoogleSheetCommand.php`
  - `app/Console/Commands/TestGoogleSheetWebhookCommand.php`
- **Seeders / Scripts lama** (yang tidak lagi relevan):
  - `database/seeders/ReferenceMedicineSeeder.php`
  - `database/seeders/FormulariumDataSeeder.php`
  - `resources/scripts/google-apps-script-webhook.js`
- **Tests lama yang terhapus bersama fiturnya**:
  - `tests/Feature/DoctorDirectoryServiceTest.php`
  - `tests/Feature/SyncDoctorsCommandTest.php`
  - `tests/Unit/CsvImportNormalizationTest.php`
  - `tests/Feature/GoogleSheetSyncServiceTest.php`
  - `tests/Feature/SyncGoogleSheetCommandTest.php`
  - `tests/Feature/TestGoogleSheetWebhookCommandTest.php`
  - `tests/Feature/ProposalExportReviewCsvTest.php`
- **Konfigurasi**: Bersihkan key usang di `config/formulary.php` & `.env.example` (sisakan `FORMULARY_BACKUP_*`, `FORMULARY_ADMIN_PASSCODE`, `FORMULARY_SIK2_CONNECTION`, `SIK2_DB_*`).

### Verifikasi Fase 8
- Pastikan tidak ada referensi rusak (*dangling imports / routes / references*) di seluruh `app/`, `routes/`, `resources/`, `tests/`.

---

## Fase 9 — Pembaruan Dokumentasi & Quality Gate Final

### Daftar Berkas & Perintah
1. Perbarui `AGENTS.md` (selaraskan dokumentasi arsitektur, perintah `formulary:sync-sik2`, dan catatan gerbang passcode) serta `docs/DOKUMENTASI_SISTEM.md` / `README.md` bila diperlukan.
2. Jalankan seluruh verifikasi wajib:
   ```bash
   ./vendor/bin/pint --test
   ./vendor/bin/pest
   npm run build
   ```
3. Pastikan seluruh test lulus 100%, format PHP mematuhi Pint, dan aset produksi Vite (`public/build`) terkompilasi tanpa peringatan atau galat.
