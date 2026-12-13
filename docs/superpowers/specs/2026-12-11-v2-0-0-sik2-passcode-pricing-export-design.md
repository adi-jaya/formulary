# Spesifikasi Desain `v2.0.0` — Integrasi `sik2`, Gerbang Passcode 6 Digit, Manajemen Formulir, Harga Principle & Export Dual-Mode

**Tanggal**: 11 Desember 2026  
**Target Versi**: `v2.0.0` (Major Release)  
**Repositori**: `FormulariumRS` — RS Aisyiyah Siti Fatimah Tulangan  
**Sumber Kebutuhan**: `Pembaruan.md`, 3 tangkapan layar sheet referensi (`daftar-obat.png`, `obat-usulan-belum-tersedia.png`, `obat-usulan-sudah-tersedia.png`), dan hasil inspeksi skema aktual database `sik2`.

---

## 1. Ringkasan Eksekutif & Ruang Lingkup

Rilis `v2.0.0` meningkatkan sistem FormulariumRS dari formulir terbuka berbasis CSV/API eksternal menjadi aplikasi terpadu yang terhubung *read-only* ke SIMRS (`sik2`), terlindungi oleh gerbang **Passcode 6 Digit** untuk membedakan peran **Dokter** dan **Admin/Farmasi**, serta mendukung siklus lengkap pengadaan formularium tahunan (buka/tutup periode, distribusi passcode via WhatsApp, pencatatan harga SIMRS & harga penawaran principle, telaah status sesuai sheet RS, serta ekspor Excel batch dan per-principle).

### Perubahan Utama
1. **Integrasi `sik2` (Read-Only) → Sync SQLite Lokal**: Mengganti total API Dokter Portal Sifast dan katalog CSV `reference_medicines` dengan sinkronisasi lokal dari database `sik2` (`dokter`, `spesialis`, `industrifarmasi`, `databarang`, `jenis`) ke 3 tabel SQLite yang ramping (`doctors`, `principals`, `medicines`).
2. **Gerbang Passcode 6 Digit Terpadu**: Seluruh akses ke `https://formulary.rsasitifatimah.com/` diawali popup dialog Passcode 6 digit untuk membedakan sesi **Admin/Farmasi** (passcode di `.env`) dan **Dokter** (passcode unik 6 digit per periode di SQLite).
3. **Menu Manajemen Formulir (Khusus Admin/Farmasi)**: Pengaturan tahun & bulan pembukaan formulir, saklar buka/tutup manual, generator passcode 1-klik, regenerate satuan, tombol **Copy Pesan WA** + tombol langsung **`wa.me`**, serta tombol sync manual `sik2`.
4. **Formulir Usulan Dokter & Popup Komitmen**: Nama dokter & tanggal usulan otomatis (*readonly*), field opsional Bahan Aktif, batas 1x kirim per periode tahunan, pencegahan duplikasi baris obat dalam 1 dokter, serta popup dialog konfirmasi ucapan terima kasih & komitmen halus sebelum submit final.
5. **Rekapitulasi Berbasis Peran, Status Baru & Harga Principle**:
   - Dokter hanya melihat & mengedit (saat periode buka & status masih `pending`) usulannya sendiri, filter hanya Tahun, seluruh kolom harga disembunyikan.
   - Admin melihat seluruh usulan, tab konsensus/duplikasi antar dokter, filter ketersediaan SIMRS (*Sudah Tersedia* vs *Belum Tersedia*), snapshot harga `dasar` & `h_beli`, input **Harga Penawaran Principle** (dengan opsi terapkan ke semua item obat+principle sama pada periode berjalan), pembaruan 4 status telaah sesuai sheet + catatan Farmasi, serta edit/hapus item usulan.
6. **2 Opsi Export Excel (XLSX)**:
   - **Export Batch Periode**: 1 file XLSX berisi 3 sheet (`Daftar Obat`, `Belum Tersedia di SIMRS`, `Sudah Tersedia di SIMRS`) — plus opsi unduh 1 sheet sesuai tab aktif — memuat seluruh kolom termasuk `Harga Dasar`, `Harga Beli`, `Harga APOL`, dan `Harga Penawaran Principle`.
   - **Export per Principle**: Unduh 1 file XLSX untuk 1 principle terpilih **atau** 1 file ZIP berisi file XLSX terpisah per masing-masing principle dengan data obat terdeduplikasi dan kolom khusus vendor (menampilkan `Jumlah Pengusul`, `Harga Dasar`, `Harga APOL`, dan `Catatan Farmasi` khusus vendor dari `vendor_notes`, namun mengecualikan `Harga Beli`, Nama Dokter, Alasan Klinis, dan catatan telaah internal).
7. **Pembersihan Fitur Legacy**: Menghapus integrasi API Portal Sifast, impor CSV referensi obat lama, Google Sheet Webhook otomatis, dan kartu Live CSV Feed dari UI.

---

## 2. Arsitektur & Integrasi `sik2` (Read-Only)

### 2.1 Konfigurasi Koneksi Database
Database utama tetap **SQLite 3** (`WAL`, `busy_timeout = 5000`, `foreign_key_constraints = true`). Ditambahkan koneksi sekunder bernama `sik2` pada `config/database.php` (driver `mysql`) yang hanya digunakan untuk operasi `SELECT` (*read-only*):

```env
# Koneksi Read-Only SIMRS Khanza (sik2)
SIK2_DB_HOST=127.0.0.1
SIK2_DB_PORT=3306
SIK2_DB_DATABASE=sik2
SIK2_DB_USERNAME=root
SIK2_DB_PASSWORD=

# Passcode Admin/Farmasi (6 digit, menggantikan FORMULARY_REVIEW_SECRET)
FORMULARY_ADMIN_PASSCODE=123456
```

### 2.2 Aturan Sinkronisasi (`Sik2SyncService` + `php artisan formulary:sync-sik2`)
Sinkronisasi dilakukan secara terjadwal (2x sehari via `routes/console.php`, mis. `06:00` dan `18:00`) dan dapat dipicu kapan saja oleh Admin melalui tombol **"Sync Data SIMRS (`sik2`)"** di menu Manajemen Formulir. Apabila `sik2` sedang tidak dapat dijangkau, aplikasi tetap berjalan lancar menggunakan data terakhir di SQLite dan mencatat log peringatan.

| Sumber `sik2` (Read-Only) | Filter & Transformasi | Tabel SQLite Tujuan |
|---|---|---|
| `dokter` LEFT JOIN `spesialis` ON `dokter.kd_sps = spesialis.kd_sps` | Hanya `dokter.status = '1'` (140 dokter aktif). Normalisasi spasi pada `nm_dokter`, ubah `nm_sps = '-'` menjadi `null`, simpan `no_telp` (normalisasi digit nomor HP). Dokter yang berubah menjadi `status = '0'` di `sik2` ditandai `is_active = false` di SQLite (tidak dihapus agar relasi historis aman). | `doctors` |
| `industrifarmasi` | Abaikan baris `kode_industri = '-'` atau `nama_industri = '-'` (92 principle). Normalisasi whitespace `nama_industri`. | `principals` |
| `databarang` LEFT JOIN `industrifarmasi` ON `databarang.kode_industri = industrifarmasi.kode_industri` | Hanya `databarang.status = '1'`. **Kecualikan jenis non-obat** (`kdjns NOT IN ('JB03', 'JB04', 'J020', 'J019', 'J018', 'JB05')` — yakni Alkes Habis Pakai, Alkes Non Habis Pakai, Implan, Reagen, Gas Medis, Logistik). Untuk `letak_barang` → `active_ingredient`: abaikan jika kosong, `-`, atau mengandung kata lokasi (`gudang`, `rak`, `lemari`, `etalase`, `implan`). | `medicines` |

---

## 3. Desain Skema Database SQLite

Sesuai aturan `AGENTS.md`, seluruh perubahan skema pada tabel eksisting (`proposals`, `proposal_items`) bersifat **aditif** (*nullable* atau memiliki *default*) tanpa me-drop atau me-rename tabel/kolom berjalan.

### 3.1 Tabel Master Baru (Cache `sik2`)

#### `doctors`
| Kolom | Tipe | Keterangan |
|---|---|---|
| `id` | `bigIncrements` | PK |
| `sik2_code` | `string(32)` unique | Dari `sik2.dokter.kd_dokter` |
| `name` | `string(255)` index | Dari `sik2.dokter.nm_dokter` |
| `specialty` | `string(100)` nullable | Dari `sik2.spesialis.nm_sps` |
| `phone` | `string(32)` nullable | Dari `sik2.dokter.no_telp` |
| `is_active` | `boolean` default `true` index | Status aktif dokter di `sik2` |
| `synced_at` | `timestamp` nullable | Waktu terakhir tersinkron |
| `created_at`, `updated_at` | `timestamps` | |

#### `principals`
| Kolom | Tipe | Keterangan |
|---|---|---|
| `id` | `bigIncrements` | PK |
| `sik2_code` | `string(32)` unique | Dari `sik2.industrifarmasi.kode_industri` |
| `name` | `string(255)` index | Dari `sik2.industrifarmasi.nama_industri` |
| `synced_at` | `timestamp` nullable | Waktu terakhir tersinkron |
| `created_at`, `updated_at` | `timestamps` | |

#### `medicines`
| Kolom | Tipe | Keterangan |
|---|---|---|
| `id` | `bigIncrements` | PK |
| `sik2_code` | `string(32)` unique | Dari `sik2.databarang.kode_brng` |
| `name` | `string(255)` index | Dari `sik2.databarang.nama_brng` |
| `active_ingredient` | `string(255)` nullable index | Dari `sik2.databarang.letak_barang` (tersaring non-gudang) |
| `principal_sik2_code` | `string(32)` nullable index | Dari `sik2.databarang.kode_industri` |
| `principal_name` | `string(255)` nullable index | Dari `sik2.industrifarmasi.nama_industri` |
| `base_price` | `decimal(15,2)` default `0` | Dari `sik2.databarang.dasar` |
| `purchase_price` | `decimal(15,2)` default `0` | Dari `sik2.databarang.h_beli` |
| `is_active` | `boolean` default `true` index | Status aktif di `sik2` |
| `synced_at` | `timestamp` nullable | Waktu terakhir tersinkron |
| `created_at`, `updated_at` | `timestamps` | |

### 3.2 Tabel Manajemen Formulir & Passcode

#### `formulary_periods`
Menyimpan konfigurasi jadwal buka/tutup periode formulir tahunan.
| Kolom | Tipe | Keterangan |
|---|---|---|
| `id` | `bigIncrements` | PK |
| `period_year` | `unsignedSmallInteger` unique | Tahun periode usulan (mis. `2026`) |
| `open_month` | `unsignedTinyInteger` | Bulan formulir dibuka (`1`–`12`) |
| `is_open` | `boolean` default `false` | Saklar buka/tutup manual oleh Admin |
| `updated_by` | `string(255)` nullable | Nama petugas Farmasi terakhir yang mengubah |
| `created_at`, `updated_at` | `timestamps` | |

#### `doctor_passcodes`
Menyimpan passcode 6 digit per dokter per periode tahunan.
| Kolom | Tipe | Keterangan |
|---|---|---|
| `id` | `bigIncrements` | PK |
| `doctor_id` | `foreignId('doctors.id')` cascade | Relasi ke dokter |
| `period_year` | `unsignedSmallInteger` index | Tahun periode target |
| `open_month` | `unsignedTinyInteger` | Bulan target (selaras `formulary_periods.open_month` saat berlaku) |
| `passcode_encrypted` | `text` | Nilai 6 digit terenkripsi (`Crypt::encryptString`) agar aman namun bisa dibaca & disalin Admin ke WA |
| `passcode_hash` | `string(64)` unique | HMAC-SHA256 (`hash_hmac('sha256', $code, config('app.key'))`) untuk lookup waktu-konstan tanpa membuka semua baris |
| `generated_at` | `timestamp` | Waktu terakhir generate/regenerate |
| `last_used_at` | `timestamp` nullable | Waktu terakhir dokter berhasil masuk |
| `created_at`, `updated_at` | `timestamps` | |
| **Unique constraint** | `(doctor_id, period_year)` | 1 dokter memiliki 1 passcode aktif per periode tahun |

> **Catatan Sinkronisasi Jadwal**: Ketika Admin mengubah `open_month` pada `formulary_periods` untuk suatu `period_year`, pengecekan masa berlaku selalu mengacu pada `formulary_periods` tahun tersebut (kolom `open_month` pada `doctor_passcodes` turut diperbarui agar konsisten).

### 3.3 Perubahan Aditif pada Tabel Eksisting

#### `proposals` (Migrasi Aditif)
| Kolom Baru | Tipe | Keterangan |
|---|---|---|
| `doctor_id` | `foreignId('doctors.id')` nullable nullOnDelete | Identitas relasional dokter pengusul (null hanya untuk data historis lama) |
| `period_month` | `unsignedTinyInteger` nullable index | Bulan saat usulan diajukan (`1`–`12`) |

> Penegakan aturan **"1 dokter hanya 1 formulir per periode tahun"**: divalidasi di level aplikasi (`Proposal::where('doctor_id', $doctorId)->where('period_year', $year)->exists()`) serta partial/composite unique index pada `(doctor_id, period_year)` di SQLite (`WHERE doctor_id IS NOT NULL`).

#### `proposal_items` (Migrasi Aditif + Migrasi Data Status)
| Kolom Baru | Tipe | Keterangan |
|---|---|---|
| `sik2_medicine_code` | `string(32)` nullable index | Terisi `kode_brng` jika cocok dengan `medicines` (`!= null` berarti **Sudah Tersedia di SIMRS**, `null` berarti **Belum Tersedia di SIMRS**) |
| `active_ingredient` | `string(255)` nullable index | Bahan Aktif / Kandungan (opsional, auto-fill dari `medicines` bila tersedia) |
| `base_price` | `decimal(15,2)` nullable | Snapshot permanen `sik2.databarang.dasar` saat submit (atau saat obat diedit) |
| `purchase_price` | `decimal(15,2)` nullable | Snapshot permanen `sik2.databarang.h_beli` saat submit (atau saat obat diedit) |
| `apol_price` | `decimal(15,2)` nullable | Harga APOL (Apotek Online) — diinput manual oleh Farmasi di sistem ini (tidak mengubah `sik2`) |
| `principle_offer_price` | `decimal(15,2)` nullable | Harga Penawaran Principle (diinput oleh Admin/Farmasi) |
| `vendor_notes` | `text` nullable | Catatan / pesan khusus dari Tim Farmasi untuk Principle (terpisah dari catatan telaah internal `review_notes`, ditampilkan di Excel per Principle) |

**Migrasi Data Status `review_status`:**
- `approved` → `disetujui`
- `substituted` → `dipertimbangkan`
- `rejected` → `ditolak`
- `pending` tetap `pending`

Daftar 4 status resmi pada aplikasi:
| Nilai DB | Label UI & Export | Warna Badge |
|---|---|---|
| `pending` | Menunggu Telaah | Abu-abu / Slate |
| `disetujui` | DISETUJUI | Hijau Zamrud (`emerald`) |
| `ditolak` | DITOLAK | Merah (`rose`) |
| `dipertimbangkan` | DIPERTIMBANGKAN | Kuning / Amber (`amber`) |

---

## 4. Sistem Passcode 6 Digit, Sesi & Hak Akses

### 4.1 Gerbang Passcode Terpadu (Modal Dialog)
- Setiap request ke halaman web utama (`/`, `/recap`, `/management`) diperiksa oleh middleware `EnsureFormularySession`.
- Jika belum memiliki sesi valid, sistem menampilkan layar gerbang bersih bernuansa RS dengan **popup dialog Passcode 6 digit** (6 kotak input digit / numeric input `inputmode="numeric"`, auto-submit atau tombol "Masuk", dukungan paste 6 digit, rate-limit `throttle:15,1`).
- Verifikasi dilakukan di `PasscodeAuthController@verify` (`POST /auth/passcode`):
  1. **Cek Passcode Admin**: Bandingkan dengan `config('formulary.admin_passcode')` menggunakan `hash_equals()`.
     - Jika cocok: simpan sesi `formulary_role = 'admin'`, `formulary_reviewer_name = 'Tim Farmasi'`, regenerate session ID, kembalikan JSON `{ role: 'admin', welcome: 'Selamat Datang, Admin Farmasi', redirect: route('proposals.index') }`.
  2. **Cek Passcode Dokter**: Hitung `passcode_hash` dan cari di `doctor_passcodes` beserta relasi `doctor` dan `formulary_period`.
     - Jika tidak ditemukan atau dokter tidak aktif: kembalikan error 422 `"Passcode tidak valid. Silakan periksa kembali dan coba lagi."`.
     - Evaluasi masa berlaku terhadap tanggal sekarang (`Carbon::now('Asia/Jakarta')`) dan konfigurasi `formulary_periods`:
       - **Kondisi 1 — Tahun sudah lewat (`$now->year > $passcode->period_year`)**: Tolak dengan pesan `"Passcode sudah tidak berlaku karena periode tahun telah berakhir."`.
       - **Kondisi 2 — Sebelum jadwal pembukaan (`$now->year < $period->period_year` atau (`$now->year === $period->period_year && $now->month < $period->open_month`)) ATAU saklar manual belum dibuka saat belum melewati bulan target**: Tolak dengan pesan `"Formulir Usulan Obat belum dibuka."`.
       - **Kondisi 3 — Bulan target sedang berjalan (`$now->year === $period->period_year && $now->month === $period->open_month`)**:
         - Jika `$period->is_open === false`: Tolak dengan pesan `"Formulir Usulan Obat belum dibuka."` (kecuali dokter sudah pernah submit sebelumnya pada periode ini → izinkan masuk mode `read_only` untuk melihat status usulannya).
         - Jika `$period->is_open === true`: Izinkan akses penuh (`access_mode = 'full'`).
       - **Kondisi 4 — Setelah bulan target berlalu pada tahun yang sama (`$now->year === $period->period_year && $now->month > $period->open_month`)**:
         - Jika dokter sudah memiliki usulan pada tahun tersebut: izinkan akses **READ-ONLY** (`access_mode = 'read_only'`), redirect langsung ke `/recap` dengan banner info *"Periode pengisian telah ditutup. Anda dapat memantau status telaah usulan Anda di bawah ini."*
         - Jika dokter belum pernah mengajukan usulan sama sekali pada periode yang sudah lewat: tolak dengan pesan `"Periode pengisian Formulir Usulan Obat telah berakhir."`
     - Saat berhasil: perbarui `last_used_at`, simpan sesi (`formulary_role = 'doctor'`, `formulary_doctor_id`, `formulary_doctor_name`, `formulary_period_year`, `formulary_access_mode`), regenerate session ID, tampilkan pesan **`"Selamat Datang, [NAMA_DOKTER]"`**, lalu arahkan ke:
       - `/` (Formulir Usulan) bila `access_mode === 'full'` dan dokter belum pernah submit pada `period_year` tersebut.
       - `/recap` (Rekapitulasi Usulan Saya) bila dokter sudah pernah submit atau `access_mode === 'read_only'`.

### 4.2 Matriks Hak Akses

| Fitur / Rute | Admin/Farmasi | Dokter (`full`) | Dokter (`read_only`) |
|---|---|---|---|
| `GET /` (Formulir Usulan) | Redirect ke `/recap` (tidak boleh input usulan) | Boleh (hanya jika belum submit tahun ini; jika sudah → redirect `/recap`) | Redirect ke `/recap` |
| `POST /proposals` | 403 Forbidden | Boleh (maks 1x per tahun) | 403 Forbidden |
| `GET /recap` | Semua usulan + Filter lengkap + Harga + Konsensus + Export | Hanya usulan milik sendiri + Filter Tahun saja + Tanpa Harga | Hanya usulan milik sendiri + Filter Tahun saja + Tanpa Harga |
| Edit / Tambah / Hapus Item Usulan Dokter | Edit & hapus item mana saja kapan saja | Hanya pada usulannya sendiri & hanya item berstatus `pending` | 403 Forbidden |
| Ubah Status Telaah, Catatan Farmasi & Harga Penawaran Principle | Boleh | 403 Forbidden | 403 Forbidden |
| Menu & Aksi Manajemen Formulir (`/management/*`) | Boleh | 403 Forbidden | 403 Forbidden |
| Export XLSX Batch Periode & Per Principle | Boleh | 403 Forbidden | 403 Forbidden |
| `GET /api/suggestions/*` | Boleh | Boleh (khusus medicines & principals) | 403 / Read-only |
| `POST /auth/logout` | Boleh | Boleh | Boleh |

---

## 5. Menu Manajemen Formulir (Khusus Admin/Farmasi)

Rute utama: `GET /management` (`management.index`), tampil di tab navigasi header khusus Admin: **Rekapitulasi Usulan** | **Manajemen Formulir**.

### 5.1 Bagian Pengaturan Periode & Sinkronisasi SIMRS
- **Form Periode Aktif**:
  - Pilihan **Tahun Periode** (default tahun berjalan / berikutnya).
  - Pilihan **Bulan Pembukaan** (`Januari` – `Desember`).
  - Saklar **Status Formulir**: `Dibuka` / `Ditutup`.
  - Indikator status live: menampilkan status aktual saat ini (mis. *"Terjadwal untuk November 2026 — Saat ini belum dibuka bagi dokter"* atau *"AKTIF — Dokter dapat mengisi formulir sekarang"*).
- **Panel Sinkronisasi `sik2`**:
  - Menampilkan ringkasan jumlah data di SQLite: Dokter Aktif, Obat Aktif, Principle, serta waktu `synced_at` terakhir.
  - Tombol **"Sync Data SIMRS (`sik2`)"** (`POST /management/sync-sik2`) untuk menarik pembaruan terbaru dari `sik2` secara manual.

### 5.2 Tabel Pengelolaan Passcode Dokter
- Pencarian dokter (nama / spesialisasi) + filter status passcode (*Semua*, *Sudah Punya Passcode*, *Belum Punya*, *Sudah Mengisi Usulan*).
- Tombol utama **"Generate Passcode Semua Dokter (1 Klik)"** (`POST /management/passcodes/generate-all`):
  - Membuatkan passcode 6 digit unik (tidak bertabrakan dengan passcode Admin maupun dokter lain) **hanya untuk dokter aktif yang belum memiliki passcode** pada `period_year` terpilih.
  - Menampilkan notifikasi jumlah passcode baru yang berhasil dibuat.
- Kolom per baris dokter:
  - Nama Dokter & Spesialisasi
  - No. Telepon (dari `sik2`)
  - Passcode 6 Digit (format monospace, mudah dibaca)
  - Status Pengisian (*Belum Mengisi* / *Sudah Mengisi — N obat*)
  - Aksi per baris:
    1. **Copy Pesan WA** (client-side clipboard dengan toast *"Pesan WhatsApp berhasil disalin"*).
    2. **Kirim via WA (`wa.me`)**: membuka `https://wa.me/628xxxx?text=...` di tab baru (otomatis menormalisasi `08xx` → `628xx`; nonaktif dengan tooltip jika nomor telepon kosong/tidak valid).
    3. **Regenerate Passcode** (`POST /management/passcodes/{doctor}/regenerate`) dengan dialog konfirmasi agar tidak terklik tidak sengaja.

### 5.3 Template Pesan WhatsApp Siap Kirim
```text
Assalamu'alaikum wr. wb.
Yth. [NAMA_DOKTER],

Dengan hormat, kami menginformasikan pembukaan pengisian Formulir Usulan Obat Formularium RS Aisyiyah Siti Fatimah Tulangan Periode [BULAN] [TAHUN].

Silakan mengakses tautan berikut:
[APP_URL]

Passcode 6 Digit Anda: *[PASSCODE]*

Catatan: Passcode bersifat pribadi, berlaku pada periode pembukaan formulir, dan setiap dokter dapat mengisi formulir satu kali (serta memantau status usulan di halaman Rekapitulasi).

Terima kasih atas partisipasi dan kerja sama Dokter.
Wassalamu'alaikum wr. wb.
Instalasi Farmasi — RS Aisyiyah Siti Fatimah Tulangan
```

---

## 6. Alur Formulir Usulan Dokter

### 6.1 Perubahan Field & Perilaku Form (`GET /` & `POST /proposals`)
- **Nama Dokter**: Diisi otomatis dari sesi passcode dokter (`readonly`, tampil sebagai kartu identitas dokter + spesialisasi, tidak bisa diubah ke dokter lain).
- **Tanggal Usulan**: Diisi otomatis dengan tanggal hari ini zona `Asia/Jakarta` (`readonly`, server juga memaksa tanggal hari ini saat `POST /proposals` sehingga tidak dapat dimanipulasi dari client).
- **Daftar Item Obat** (minimal 1, maksimal 50):
  - **Nama Obat** (wajib): Autocomplete dari tabel `medicines` (hasil sync `sik2`) + histori `proposal_items`. Setiap opsi di dropdown menampilkan hingga 2 badge ringkas:
    - Badge hijau **`Ada di SIMRS`** apabila obat sudah terdata di tabel `medicines` (`sik2.databarang`).
    - Badge biru/amber **`Sudah Diusulkan`** apabila obat sudah diusulkan oleh dokter lain pada periode tahun berjalan (**anonim**, tanpa menampilkan nama dokter).
    Saat dokter memilih obat dari katalog `medicines`:
    - `sik2_medicine_code` terisi tersembunyi.
    - **Bahan Aktif** terisi otomatis dari `medicines.active_ingredient` (jika ada, tetap bisa diedit).
    - **Nama Principle** terisi otomatis dari `medicines.principal_name` (jika ada, tetap bisa diedit).
  - **Bahan Aktif / Kandungan** (opsional, maks 255 karakter).
  - **Nama Principle / Pabrikan** (opsional): Autocomplete dari tabel `principals` (hasil sync `sik2`) + histori `proposal_items`.
  - **Alasan Klinis** (opsional, maks 2.000 karakter).
- **Snapshot Harga di Server**: Saat `POST /proposals` disimpan (atau saat obat diubah pada edit), server mencocokkan `sik2_medicine_code` (atau exact case-insensitive match `medicines.name` bila dokter mengetik nama persis) dan menyimpan snapshot permanen `sik2_medicine_code`, `base_price` (`dasar`), dan `purchase_price` (`h_beli`). Jika obat baru tidak ada di `medicines`, ketiga kolom tersebut bernilai `null` (*Belum Tersedia di SIMRS*).

### 6.2 Pencegahan Duplikasi
- **Dalam 1 Dokter**:
  - Client-side (Alpine.js) & server-side (`StoreProposalRequest` / `UpdateDoctorProposalRequest`): menolak apabila terdapat dua baris dengan `mb_strtolower(medicine_name)` yang sama dalam satu formulir usulan dokter.
- **Antar Dokter**:
  - **Diizinkan penuh** (dokter tetap bebas memilih & mengirim obat yang sama agar Farmasi dapat menghitung dukungan konsensus KFT). Di dropdown opsi obat hanya tampil badge anonim **`Sudah Diusulkan`** tanpa pernah menyebut nama dokter lain.
  - Deteksi duplikasi antar dokter lengkap (nama dokter pengusul & jumlah dukungan) ditampilkan khusus di sisi **Admin/Farmasi** pada halaman Rekapitulasi (badge jumlah pengusul pada baris item yang diusulkan ≥ 2 dokter + Tab **Konsensus & Duplikasi**).

### 6.3 Popup Dialog Komitmen (Sebelum Submit Final)
Saat dokter menekan tombol **"Kirim Usulan Obat"**:
1. Validasi client-side ringan (minimal 1 obat terisi, tidak ada nama obat duplikat pada form).
2. Muncul **Modal Dialog Konfirmasi & Komitmen** dengan penyajian yang santun, hangat, dan menghormati profesi dokter:
   - Judul: *"Terima Kasih atas Usulan Obat Anda"*
   - Isi ringkas:
     - Menampilkan ringkasan jumlah obat yang akan diajukan untuk periode berjalan.
     - Pesan halus komitmen: *"Terima kasih, [NAMA_DOKTER], atas kontribusi dan masukan dalam penyusunan Formularium RS Aisyiyah Siti Fatimah Tulangan. Apabila obat yang diusulkan nantinya disetujui dan masuk dalam Formularium RS, kami mohon kesediaan Dokter untuk turut berkomitmen memanfaatkannya dalam peresepan sesuai indikasi klinis pasien."*
     - Tombol aksi: **"Periksa Kembali"** (tutup modal) dan **"Ya, Kirim Usulan"** (eksekusi submit form).
3. Setelah tersimpan, dokter langsung diarahkan ke halaman **Rekapitulasi Usulan Saya (`/recap`)** dengan banner sukses.

---

## 7. Rekapitulasi Berbasis Peran, Harga Principle & Edit Usulan

### 7.1 Tampilan Rekapitulasi Dokter (Sederhana & Terisolasi)
- Query otomatis dibatasi `where('proposals.doctor_id', $sessionDoctorId)` (fallback nama dokter bila ada data migrasi). Dokter **tidak pernah** bisa mengakses atau melihat usulan dokter lain.
- **Komponen UI**:
  - Hanya **Filter Tahun** (`period_year`) — **tidak ada** filter dokter, **tidak ada** filter rentang tanggal, **tidak ada** tab Konsensus, **tidak ada** tombol Export.
  - Tabel menampilkan: `No`, `Tanggal`, `Nama Obat`, `Bahan Aktif`, `Principle`, `Alasan Klinis`, `Status Telaah` (badge berwarna), `Catatan Farmasi`, dan kolom `Aksi` (khusus saat `access_mode === 'full'`).
  - **Seluruh kolom harga (`dasar`, `h_beli`, `Harga APOL`, `Harga Penawaran Principle`) disembunyikan total** (tidak dirender ke HTML maupun JSON response untuk dokter).
- **Hak Edit Dokter** (hanya saat `access_mode === 'full'` dan periode masih buka):
  - Item dengan `review_status === 'pending'` dapat diedit detailnya (`medicine_name`, `active_ingredient`, `principal_name`, `clinical_justification`) atau dihapus (selama minimal tersisa 1 item pada usulan).
  - Dokter dapat menekan tombol **"+ Tambah Obat"** untuk menambah item baru ke usulan tahun berjalannya (dengan pengecekan duplikasi terhadap item lain miliknya + batas maks 50 item).
  - Item yang statusnya sudah diubah Farmasi (`disetujui`, `ditolak`, `dipertimbangkan`) otomatis **terkunci** dengan indikator gembok (*"Sudah ditelaah Farmasi"*).

### 7.2 Tampilan Rekapitulasi Admin/Farmasi (Lengkap)
- **Filter Multi-Dimensi**: Tahun Periode, Dokter, Principle, Status Telaah (4 status baru), **Ketersediaan di SIMRS** (*Semua*, *Sudah Tersedia*, *Belum Tersedia*), Rentang Tanggal, Pencarian bebas (nama obat, bahan aktif, dokter, principle).
- **Tab / Laporan Rekap Cepat Admin** (kriteria ketersediaan berdasarkan keberadaan obat di SIMRS `sik2.databarang`):
  1. **Daftar Obat Keseluruhan** (seluruh usulan pada filter aktif, dilengkapi badge indikator *"Diusulkan X dokter"* bila obat muncul pada ≥ 2 dokter berbeda di tahun periode yang sama, serta opsi urutkan berdasarkan **Bahan Aktif → Nama Obat** selaras `REKAP FORMULARIUM RS.xlsx`).
  2. **Obat Usulan Sudah Tersedia** (`sik2_medicine_code IS NOT NULL` — sudah terdata di `sik2.databarang`).
  3. **Obat Usulan Belum Tersedia** (`sik2_medicine_code IS NULL` — obat baru di luar SIMRS).
  4. **Konsensus & Duplikasi Antar Dokter** (pengelompokan per obat + daftar dokter pengusul, principle, status ketersediaan SIMRS, harga `dasar`/`h_beli`/`APOL`, dan status telaah).
- **Kolom Harga pada Tabel Admin**:
  - **Harga Dasar (`dasar`)** & **Harga Beli (`h_beli`)** dari snapshot `proposal_items` (tampil `-` + badge *"Belum di SIMRS"* jika `sik2_medicine_code` kosong).
  - **Harga APOL (Apotek Online)**: diinput oleh Farmasi di sistem ini (tidak memperbarui `sik2.databarang`), tampil dalam format Rupiah (`Rp ...`) atau `-`.
  - **Harga Penawaran Principle**: tampil dalam format Rupiah (`Rp ...`) atau `-` jika belum diinput.
- **Aksi Admin per Item**:
  1. **Telaah Status, Harga APOL & Harga Principle** (Modal / Panel Cepat `PATCH /proposals/items/{item}/review`):
     - Ubah **Status Telaah** (`pending`, `disetujui`, `ditolak`, `dipertimbangkan`).
     - Input **Catatan Telaah Internal (`review_notes`)** untuk dokumentasi Farmasi/Dokter.
     - Input **Catatan untuk Principle (`vendor_notes`)** — pesan opsional khusus untuk pihak Principle yang akan tampil di kolom `Catatan Farmasi` pada Excel per Principle.
     - Input **Harga APOL (`apol_price`)** (numerik non-negatif) — dengan opsi propagasi otomatis ke semua usulan dengan **Bahan Aktif** sama (bila terisi) atau **Nama Obat** sama pada periode tahun berjalan (selaras pengelompokan `BAHAN AKTIF` ↔ `HARGA APOL` pada `REKAP FORMULARIUM RS.xlsx`).
     - Input **Harga Penawaran Principle** (`principle_offer_price`, numerik non-negatif).
     - Checkbox aktif secara default: **"Terapkan Harga Penawaran & Catatan Principle ke semua usulan obat & principle yang sama pada periode tahun ini"** (menghindari input berulang ketika obat yang sama diusulkan beberapa dokter).
  2. **Edit Detail Item Usulan** (`PATCH /proposals/items/{item}`): Admin dapat memperbaiki typo nama obat, bahan aktif, principle, atau alasan klinis (jika nama obat berubah dan cocok katalog `medicines`, harga snapshot dapat ikut diperbarui).
  3. **Hapus Item Usulan** (`DELETE /proposals/items/{item}`): Dengan dialog konfirmasi; jika item terakhir pada sebuah `Proposal` dihapus, header `Proposal` terkait ikut dibersihkan agar tidak menjadi yatim.
- **Nama Penelaah Opsional**: Di bar atas Rekap Admin terdapat badge *"Petugas: Tim Farmasi (Ubah)"* agar staf Farmasi dapat mengganti nama penelaah pada sesi aktif bila diperlukan.

---

## 8. Fitur Export Excel (2 Opsi) — Khusus Admin/Farmasi

Seluruh ekspor tetap menggunakan **OpenSpout `^4.32`** dengan sanitasi formula via `SpreadsheetSanitizer::sanitizeCell()` dan format tanggal `d/m/Y`.

### 8.1 Opsi 1: Export Batch Periode / Laporan Rekap (`GET /exports/batch.xlsx`)
Menghasilkan **1 file XLSX** (`rekap_batch_formularium_[PERIODE]_[YYYYMMDD_His].xlsx`) berisi **3 sheet** sesuai struktur workbook referensi RS (`REKAP FORMULARIUM RS.xlsx`, diurutkan rapi per Bahan Aktif → Nama Obat atau mengikuti sorting aktif):
1. Sheet **`Daftar Obat`** — seluruh item sesuai filter aktif.
2. Sheet **`Belum Tersedia di SIMRS`** — subset item dengan `sik2_medicine_code IS NULL`.
3. Sheet **`Sudah Tersedia di SIMRS`** — subset item dengan `sik2_medicine_code IS NOT NULL`.

*(Opsional via parameter `scope=all|available|unavailable`, Admin juga dapat mengunduh 1 sheet khusus sesuai tab laporan yang sedang dibuka di Rekap).*

**Kolom pada ketiga sheet:**
`No | Tanggal | Tahun | Nama Obat | Bahan Aktif | Principle | Harga Dasar (SIMRS) | Harga Beli (SIMRS) | Harga APOL | Harga Penawaran Principle | Nama Dokter | Alasan Klinis | Status | Catatan Farmasi`

### 8.2 Opsi 2: Export per Principle (`GET /exports/principle`)
Dirancang untuk dikirim langsung oleh Farmasi kepada pihak Principle agar mengisi kolom Harga Penawaran Principle.
- Di UI Rekap Admin, tombol **"Export per Principle"** membuka modal ringkas dengan 2 pilihan:
  1. **1 Principle Tertentu** (pilih dari daftar principle yang muncul pada periode/filter aktif) → mengunduh **1 file XLSX** (`penawaran_principle_[SLUG_PRINCIPLE]_[PERIODE].xlsx`).
  2. **Semua Principle (Arsip ZIP)** → mengunduh **1 file ZIP** (`penawaran_semua_principle_[PERIODE]_[YYYYMMDD_His].zip`) menggunakan `ZipArchive` yang berisi file `.xlsx` terpisah untuk setiap principle (item tanpa principle dikelompokkan dalam `tanpa_principle.xlsx` bila ada).
- **Aturan Privasi & Deduplikasi Vendor**:
  - Data obat **dideduplikasi** per `(medicine_name, principal_name)` (case-insensitive) sehingga principle cukup mengisi 1 baris per obat unik meskipun diusulkan oleh banyak dokter.
  - **Kolom yang ditampilkan untuk vendor**:
    `No | Nama Obat | Bahan Aktif | Principle | Jumlah Pengusul | Harga Dasar | Harga APOL | Harga Penawaran Principle | Catatan Farmasi | Catatan Principle`
    - `Jumlah Pengusul`: banyaknya dokter unik yang mengusulkan obat tersebut ke principle tersebut pada periode/filter aktif (menunjukkan tingkat dukungan klinis tanpa membocorkan nama dokter).
    - `Harga Dasar`: acuan dari `sik2.databarang.dasar` (`-` jika obat belum tersedia di SIMRS).
    - `Harga APOL`: harga Apotek Online yang diinput Farmasi di sistem ini (`-` jika belum diisi).
    - `Harga Penawaran Principle`: kosong (atau nilai saat ini jika sudah ada) dengan style highlight lembut agar jelas perlu diisi vendor.
    - `Catatan Farmasi`: pesan dari Tim Farmasi untuk Principle (diambil dari kolom terpisah `vendor_notes` — digabung unik bila ada lebih dari satu catatan berbeda pada obat & principle yang sama — sehingga tidak tercampur dengan catatan telaah internal `review_notes`).
    - `Catatan Principle`: kolom kosong untuk diisi balasan/keterangan oleh pihak Principle.
  - **Dikecualikan / disembunyikan total**: **Harga Beli (`h_beli`)**, Nama Dokter, Tanggal Usulan, Alasan Klinis, Status Telaah, dan Catatan Telaah Internal (`review_notes`).

---

## 9. Penghapusan Fitur Legacy & Pembersihan

Sesuai keputusan desain:
1. **Hapus Integrasi Portal Sifast API**:
   - Hapus `DoctorDirectoryService` (atau ganti sepenuhnya dengan query ke model `Doctor`), hapus `SyncDoctorsCommand` (`formulary:sync-doctors`), hapus `storage/app/doctors_snapshot.json` dari alur aktif, hapus config `FORMULARY_DOCTOR_API_*`.
2. **Hapus Impor CSV Obat Referensi Lama**:
   - Hapus `FormularyCsvImporter`, `ImportFormularyCsvCommand` (`formulary:import-csv`), `ReferenceMedicineSeeder`, dan `FormulariumDataSeeder` lama (ganti dengan `formulary:sync-sik2`).
   - *Catatan*: Tabel SQLite `reference_medicines` tidak di-drop melalui migrasi baru demi menjaga aturan integritas migrasi `AGENTS.md`, namun tidak lagi digunakan oleh aplikasi.
3. **Hapus Fitur Google Sheets Webhook & Kartu Live CSV Feed**:
   - Hapus pemanggilan `defer(GoogleSheetSyncService::pushNewProposal(...))` dari `ProposalController`.
   - Hapus `GoogleSheetSyncService`, `SyncGoogleSheetCommand`, `TestGoogleSheetWebhookCommand`, rute `/exports/proposals.csv`, dan kartu UI `Live CSV Feed / =IMPORTDATA(...)` pada `proposals/index.blade.php`.
   - Hapus konfigurasi `FORMULARY_FEED_TOKEN`, `FORMULARY_SHEET_WEBHOOK_URL`, `FORMULARY_SHEET_WEBHOOK_SECRET`, serta `FORMULARY_REVIEW_SECRET` (digantikan `FORMULARY_ADMIN_PASSCODE`).

---

## 10. Pertimbangan Keamanan & Verifikasi

- **Proteksi Brute-Force Passcode**: Middleware `throttle:15,1` pada `POST /auth/passcode`, perbandingan Admin passcode via `hash_equals()`, lookup dokter via HMAC-SHA256.
- **Session Fixation & Isolation**: Panggil `$request->session()->regenerate()` setiap kali passcode berhasil diverifikasi, dan `$request->session()->invalidate()` + `regenerateToken()` saat logout.
- **Authorisasi Ketat di Server**: Dokter tidak pernah dapat mengubah `doctor_id`, melihat harga (`dasar`, `h_beli`, `principle_offer_price`), melihat usulan dokter lain, atau memodifikasi item yang sudah ditelaah Farmasi — seluruhnya divalidasi di controller/policy server, bukan hanya disembunyikan di UI.
- **Sanitasi Spreadsheet**: Semua sel teks pada Export Batch Periode dan Export per Principle wajib melalui `SpreadsheetSanitizer::sanitizeCell()`.
- **Quality Gate Pra-Selesai**:
  - `./vendor/bin/pest` — 100% PASS (termasuk test baru untuk `sik2` sync, gerbang passcode, siklus berlaku periode, batas 1x kirim & edit dokter, isolasi data & privasi harga, propagasi harga principle, dan kedua mode export Excel/ZIP).
  - `./vendor/bin/pint --test` — bersih tanpa pelanggaran.
  - `npm run build` — kompilasi Vite + Tailwind CSS v4 + Alpine.js tanpa error.
