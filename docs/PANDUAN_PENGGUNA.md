# Panduan Pengguna (User Manual)
## Sistem Usulan Obat Formularium RS — RS Aisyiyah Siti Fatimah Tulangan

Dokumen ini adalah panduan praktis pengoperasian **Sistem Usulan Obat Formularium RS** untuk dua peran utama: **Dokter (DPJP)** sebagai pengusul obat dan **Admin / Tim Farmasi & KFT** sebagai pengelola periode, penelaah usulan, serta penyusun laporan sidang KFT.

---

## Ringkasan Aplikasi & Hak Akses Peran

| Fitur / Hak Akses | Dokter (DPJP) | Admin / Tim Farmasi & KFT |
| :--- | :--- | :--- |
| **Otentikasi** | Passcode 6 digit unik pribadi per periode | Passcode 6 digit Admin |
| **Formulir Usulan Obat** | Ya (1 kali pengiriman per periode tahun saat dibuka) | Tidak (khusus pengelolaan & telaah) |
| **Tambah / Edit / Hapus Item** | Ya, selama periode **Dibuka** dan status item masih **Menunggu Telaah** | Ya, kapan saja pada seluruh item |
| **Melihat Usulan Dokter Lain** | Tidak (hanya melihat riwayat usulan milik sendiri) | Ya (seluruh dokter & statistik partisipasi) |
| **Kolom Harga (Dasar, Beli, APOL, Principle)** | **Disembunyikan** (isolasi privasi harga) | **Ditampilkan penuh** & dapat dipetakan |
| **Telaah KFT & Propagasi Harga** | Tidak | Ya (`DISETUJUI`, `DITOLAK`, `DIPERTIMBANGKAN`, `Menunggu Telaah`) |
| **Analitik Konsensus Multidokter** | Tidak | Ya (peringkat dukungan DPJP) |
| **Manajemen Periode, Sync SIMRS & Passcode** | Tidak | Ya (`/management`) |
| **Ekspor Excel (Batch & Per Principle)** | Tidak | Ya (Batch 3-sheet & Per Principle *vendor-safe*) |

> **Catatan Rekaman Layar:** Panduan ini disusun berdasarkan pengoperasian langsung aplikasi pada alur nyata. Setiap tahapan dilengkapi tangkapan layar beresolusi penuh pada folder `docs/assets/user-manual/`.

---

## Bagian 1 — Akses Aplikasi & Gerbang Passcode

### 1.1 Membuka Aplikasi
1. Buka peramban (browser) dan akses alamat aplikasi: `http://localhost:8081` (atau URL resmi rumah sakit).
2. Jika belum masuk, sistem otomatis mengarahkan Anda ke halaman **Gerbang Passcode** (`/gate`).

![Gerbang Passcode 6 Digit](assets/user-manual/01-gerbang-passcode.png)

### 1.2 Memasukkan Passcode
- Ketik **6 digit angka passcode** Anda (atau tempel / *paste* langsung dari pesan WhatsApp).
- Sistem otomatis memverifikasi passcode begitu digit ke-6 terisi.
- Jika passcode salah, sistem menampilkan pesan peringatan berwarna merah.

![Validasi Passcode Salah](assets/user-manual/02-passcode-error.png)

> **Catatan Keamanan:** Sistem membatasi maksimal **15 percobaan per menit**. Jika melebihi batas, tunggu 1 menit sebelum mencoba kembali.

### 1.3 Keluar dari Sistem
- Untuk mengakhiri sesi, klik tombol **Keluar** di pojok kanan atas bilah navigasi. Anda akan dikembalikan ke halaman Gerbang Passcode.

---

## Bagian 2 — Panduan untuk Dokter (DPJP)

### 2.1 Login & Pengenalan Formulir Usulan
Setelah memasukkan passcode dokter (contoh: `XXXXXX`) pada periode yang sedang **Dibuka**:
- Jika Anda **belum** pernah mengirim usulan pada periode tahun berjalan, sistem langsung membuka halaman **Formulir Usulan Obat Formularium**.
- **Nama Dokter Pengusul** dan **Tanggal Usulan** ditetapkan otomatis oleh sistem sesuai sesi login Anda.

![Tampilan Awal Formulir Usulan Dokter](assets/user-manual/05-dokter-formulir-usulan-awal.png)

### 2.2 Mengisi Obat dari Katalog SIMRS (Autocomplete)
1. Pada kolom **Nama Obat & Bentuk Sediaan**, ketik minimal 2–3 huruf nama obat atau kandungan aktif (contoh: `AMOXSAN`).
2. Daftar saran dari katalog SIMRS akan muncul otomatis:
   - Label **`Ada di SIMRS`** menandakan obat sudah terdaftar di master SIMRS.
   - Label **`Sudah Diusulkan`** menandakan obat tersebut sudah pernah diusulkan pada periode ini (sebagai informasi anonim agar tidak terjadi duplikasi yang tidak perlu).
3. Klik salah satu saran untuk mengisi **Bahan Aktif / Kandungan** dan **Nama Principle / Pabrik** secara otomatis.
4. Lengkapi **Alasan Klinis / Justifikasi Pengusulan** (opsional, maksimal 2.000 karakter).

![Autocomplete Obat SIMRS](assets/user-manual/06-dokter-autocomplete-simrs.png)

### 2.3 Menambah Beberapa Obat, Obat Baru Non-SIMRS & Draf Otomatis
1. Klik tombol **Tambah Baris Obat Lainnya** untuk menambahkan item obat berikutnya (maksimal 50 obat dalam satu formulir).
2. Jika obat belum ada di SIMRS, ketik langsung **Nama Obat & Bentuk Sediaan**, **Bahan Aktif / Kandungan**, dan **Nama Principle / Pabrik** (tersedia juga saran autocomplete untuk nama principle).
3. Isi **Catatan / Rekomendasi Tambahan Pengusul** di bagian bawah jika ada catatan khusus (misalnya kebutuhan IGD/rawat inap).
4. **Simpan Draf Otomatis:** Seluruh isian Anda tersimpan otomatis sebagai draf di perangkat lokal selama belum dikirim, sehingga aman jika halaman tidak sengaja tertutup atau dimuat ulang.

![Formulir Multi Obat dan Catatan Tambahan](assets/user-manual/07-dokter-formulir-multi-obat.png)

### 2.4 Konfirmasi Komitmen & Pengiriman Usulan
1. Klik tombol **Kirim Usulan Obat (N Obat)**.
2. Sistem menampilkan **Modal Konfirmasi & Komitmen Usulan Obat** yang mengingatkan bahwa:
   - Pengiriman formulir hanya dapat dilakukan **1 kali per periode tahun**.
   - Dokter diharapkan berkomitmen meresepkan obat yang telah disetujui masuk ke Formularium RS sesuai indikasi klinis.
3. Klik **Ya, Kirim Usulan** untuk mengirim, atau **Periksa Kembali** jika masih ada yang ingin diubah.

![Modal Konfirmasi dan Komitmen Usulan](assets/user-manual/08-dokter-modal-komitmen.png)

4. Setelah terkirim, Anda diarahkan ke halaman **Rekapitulasi Usulan Saya** dengan notifikasi hijau *"Usulan Obat Berhasil Dikirimkan!"*.

![Rekapitulasi Usulan Saya Setelah Kirim](assets/user-manual/09-dokter-rekap-sukses.png)

### 2.5 Mengelola Usulan di Halaman *Rekapitulasi Usulan Saya*
Selama periode masih **Dibuka**, Anda dapat:
- **Menambah Obat Susulan:** Klik tombol **+ Tambah Obat (Tahun)** di kanan atas untuk menambahkan item baru melalui modal.

![Modal Tambah Obat Susulan](assets/user-manual/10-dokter-modal-tambah-obat.png)

- **Mengedit atau Menghapus Item:** Klik **Edit** atau **Hapus** pada item yang masih berstatus **`Menunggu Telaah`**.

![Modal Edit Obat Dokter](assets/user-manual/11-dokter-modal-edit-obat.png)

- **Item Terkunci:** Jika item sudah ditelaah oleh Tim Farmasi/KFT (`DISETUJUI`, `DITOLAK`, atau `DIPERTIMBANGKAN`), kolom aksi berubah menjadi **`Terkunci`** dan catatan dari Farmasi akan tampil pada tabel.
- **Mode Lihat Saja:** Jika periode pengisian sudah **Ditutup**, Anda tetap dapat login untuk melihat riwayat usulan dan hasil telaah, namun tombol tambah/edit/hapus dinonaktifkan.

![Tampilan Item Sudah Ditelaah dan Terkunci](assets/user-manual/12-dokter-rekap-status-terkunci.png)

---

## Bagian 3 — Panduan untuk Admin / Tim Farmasi & KFT

### 3.1 Persiapan Periode & Sinkronisasi Master SIMRS
1. Login menggunakan passcode Admin (`XXXXXX`).
2. Buka menu **Manajemen Formulir** (`/management`) di bilah navigasi atas.
3. Pada kartu **Jadwal Pembukaan Formulir**:
   - Pilih **Tahun Periode** dan **Bulan Pembukaan** target.
   - Aktifkan saklar **Status Formulir Dibuka** agar dokter dapat mengisi usulan pada bulan tersebut. Perubahan tersimpan otomatis.
4. Pada kartu **Sinkronisasi Data SIMRS**:
   - Klik **Sync Data SIMRS** untuk memperbarui cache lokal data **Dokter Aktif**, **Obat Aktif** (non-alkes), dan **Principle** dari database SIMRS (`sik2`, read-only).

![Manajemen Jadwal dan Sinkronisasi SIMRS](assets/user-manual/03-admin-manajemen-jadwal-sync.png)

### 3.2 Pembuatan & Distribusi Passcode Dokter via WhatsApp
1. Pada kartu **Pengelolaan Passcode Dokter**, klik **Generate Passcode Semua Dokter** untuk membuat passcode 6 digit unik bagi seluruh dokter aktif pada tahun periode terpilih.
2. Gunakan kotak pencarian atau filter status (`Semua Status`, `Sudah Punya Passcode`, `Belum Punya Passcode`, `Sudah Mengisi Usulan`) untuk mencari dokter tertentu.
3. Untuk membagikan passcode ke dokter:
   - Klik **Copy WA** untuk menyalin template pesan undangan beserta tautan dan passcode ke *clipboard*.
   - Klik **wa.me** untuk langsung membuka chat WhatsApp dokter yang bersangkutan (aktif jika nomor telepon valid tersedia di SIMRS).
   - Klik **Regenerate** jika perlu mengganti passcode dokter tertentu.

![Pengelolaan Passcode dan Copy WA](assets/user-manual/04-admin-manajemen-passcode-wa.png)

### 3.3 Memantau Rekapitulasi Usulan & Tab Ketersediaan SIMRS
Halaman **Rekapitulasi Usulan Obat Formularium** (`/recap`) menyediakan 4 tab segmentasi:
1. **Daftar Obat Keseluruhan:** Menampilkan seluruh usulan dari semua dokter beserta kolom harga (Harga Dasar, Harga Beli, Harga APOL, Harga Penawaran Principle) dan status telaah.
2. **Sudah Tersedia di SIMRS:** Memfilter khusus obat usulan yang sudah memiliki kode/padanan di SIMRS.
3. **Belum Tersedia di SIMRS:** Memfilter obat baru yang belum terdaftar di SIMRS.
4. **Analitik Konsensus:** Peringkat obat berdasarkan jumlah DPJP yang mengusulkan.

Anda juga dapat menyaring data berdasarkan **Tahun Periode**, **Dokter**, **Principle / Pabrik**, **Status Telaah**, **Rentang Tanggal**, serta **kata kunci pencarian**.

![Rekapitulasi Usulan Keseluruhan Admin](assets/user-manual/13-admin-rekap-keseluruhan.png)

![Tab Sudah Tersedia di SIMRS](assets/user-manual/14-admin-tab-tersedia-simrs.png)

![Tab Belum Tersedia di SIMRS](assets/user-manual/15-admin-tab-belum-simrs.png)

### 3.4 Melakukan Telaah KFT, Pemetaan Harga & Propagasi Massal
1. Pada baris item yang akan ditelaah, klik tombol **Telaah**.
2. Pada **Modal Telaah KFT & Pemetaan Harga**:
   - Pilih **Status Telaah** (`Menunggu Telaah`, `DISETUJUI`, `DITOLAK`, atau `DIPERTIMBANGKAN`).
   - Isi **Harga APOL (Rp)** dan **Harga Penawaran Principle (Rp)**.
   - *(Opsional)* Centang **Terapkan Harga APOL ke seluruh obat dengan bahan aktif yang sama pada periode ini** dan/atau **Terapkan Harga & Catatan Principle ke obat & principle yang sama pada periode ini** untuk mempercepat pemetaan massal.
   - Isi **Catatan Farmasi untuk Principle (Ekspor Vendor)** jika ada catatan negosiasi/stok untuk principle.
   - Isi **Catatan Pertimbangan Internal KFT** untuk dokumentasi internal (catatan ini juga tampil ke dokter pengusul sebagai hasil telaah).
3. Klik **Simpan Telaah**.

![Modal Telaah KFT dan Pemetaan Harga](assets/user-manual/16-admin-modal-telaah-harga.png)

![Rekapitulasi Setelah Telaah Disimpan](assets/user-manual/17-admin-rekap-setelah-telaah.png)

### 3.5 Mengedit atau Menghapus Item Usulan
- Admin dapat mengklik **Edit** pada baris item untuk memperbaiki penulisan nama obat, bahan aktif, principle, atau alasan klinis, serta **Hapus** untuk menghapus item yang tidak valid.

![Modal Edit Item oleh Admin](assets/user-manual/18-admin-modal-edit-item.png)

### 3.6 Analitik Konsensus Multidokter untuk Sidang KFT
1. Buka tab **Analitik Konsensus**.
2. Pantau 3 kartu ringkasan: **Total Obat Unik Diusulkan**, **Obat Konsensus Multidokter (≥ 2 DPJP)**, dan **Dukungan Tertinggi**.
3. Gunakan filter **Hanya Usulan Konsensus (≥ 2 Dokter)** untuk memfokuskan pembahasan sidang KFT pada obat yang paling banyak dibutuhkan lintas DPJP.
4. Klik **Lihat Rincian Usulan** pada kartu obat untuk melihat daftar dokter pengusul dan alasan klinisnya.

![Analitik Konsensus Sidang KFT](assets/user-manual/19-admin-analitik-konsensus.png)

### 3.7 Ekspor Laporan Excel (Batch Periode & Per Principle Vendor-Safe)
1. **Export Batch Periode (XLSX):** Klik tombol **Export Batch Periode (XLSX)** di kanan atas untuk mengunduh workbook Excel berisi 3 *sheet* (*Semua Usulan*, *Sudah Tersedia di SIMRS*, dan *Belum Tersedia di SIMRS*) lengkap sesuai filter aktif.
2. **Export per Principle (Vendor-Safe):** Klik tombol **Export per Principle** untuk membuka modal ekspor khusus vendor/principle:
   - Pilih satu principle lalu klik **Unduh 1 Principle (XLSX)**, atau klik **Unduh Semua Principle (ZIP)** untuk mengunduh seluruh file principle dalam satu arsip ZIP.
   - File ekspor ini **terdeduplikasi otomatis** dan **menyembunyikan data sensitif** (Harga Beli SIMRS, nama dokter pengusul, tanggal usulan, alasan klinis, status telaah, dan catatan internal KFT) sehingga aman dikirimkan ke pihak principle/distributor.

![Modal Export Laporan per Principle](assets/user-manual/20-admin-modal-export-principle.png)

---

## Bagian 4 — Pertanyaan Umum (FAQ) & Solusi Cepat

- **Mengapa passcode saya ditolak?**
  Pastikan Anda memasukkan 6 digit angka yang benar untuk periode tahun aktif. Jika salah berkali-kali hingga muncul peringatan batas percobaan, tunggu **1 menit** lalu coba lagi.
- **Mengapa saya tidak melihat tombol "Formulir Usulan" setelah login sebagai Dokter?**
  Ada dua kemungkinan: (1) Anda **sudah mengirim** formulir usulan pada periode tahun ini (silakan kelola item melalui menu **Rekapitulasi Saya**), atau (2) periode pengisian sedang **Ditutup** / di luar bulan pembukaan sehingga akun berada dalam mode lihat saja.
- **Mengapa tombol Edit dan Hapus pada item saya berubah menjadi "Terkunci"?**
  Item yang sudah ditelaah oleh Tim Farmasi/KFT (`DISETUJUI`, `DITOLAK`, atau `DIPERTIMBANGKAN`) otomatis dikunci agar keputusan telaah tetap konsisten.
- **Mengapa tombol `wa.me` pada daftar passcode dokter tidak bisa diklik?**
  Nomor telepon dokter pada master SIMRS belum tersedia atau formatnya belum valid. Lakukan pembaruan nomor telepon di SIMRS lalu jalankan **Sync Data SIMRS** kembali.
- **Apa perbedaan Export Batch Periode dan Export per Principle?**
  **Export Batch Periode** ditujukan untuk internal Farmasi/KFT (lengkap dengan nama dokter, harga beli SIMRS, dan catatan KFT), sedangkan **Export per Principle** dirancang aman untuk vendor/principle (*vendor-safe*) tanpa identitas dokter maupun harga beli internal rumah sakit.
