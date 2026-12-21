# Panduan Pengguna (User Manual)
## Sistem Usulan Obat Formularium RS — RS Aisyiyah Siti Fatimah Tulangan

Dokumen ini adalah panduan praktis pengoperasian **Sistem Usulan Obat Formularium RS** untuk tiga peran utama: **Dokter (DPJP)** sebagai pengusul obat, **Admin / Tim Farmasi & KFT** sebagai pengelola periode, penelaah usulan, dan pengelola penawaran harga, serta **Principle / Vendor** yang mengajukan penawaran harga melalui tautan khusus (*Magic Link*).

---

## Ringkasan Aplikasi & Hak Akses Peran

| Fitur / Hak Akses | Dokter (DPJP) | Admin / Tim Farmasi & KFT | Principle / Vendor |
| :--- | :--- | :--- | :--- |
| **Otentikasi** | Passcode 6 digit unik pribadi per periode | Passcode 6 digit Admin | Magic Link unik (`/penawaran/{token}`) |
| **Formulir Usulan Obat** | Ya (1 kali pengiriman per periode saat dibuka) | Tidak | Tidak |
| **Tambah / Edit / Hapus Item** | Ya, selama periode **Dibuka** & status **Menunggu Telaah** | Ya, kapan saja pada seluruh item | Tidak |
| **Melihat Usulan Dokter Lain** | Tidak (hanya usulan milik sendiri) | Ya (seluruh dokter & statistik) | Tidak (hanya jumlah pengusul anonim) |
| **Kolom Harga** | **Disembunyikan** (isolasi privasi) | **Ditampilkan penuh** & dapat dipetakan | Harga Dasar/APOL opsional; **Harga Beli disembunyikan** |
| **Telaah KFT & Propagasi Harga** | Tidak | Ya (`DISETUJUI`, `DITOLAK`, `DIPERTIMBANGKAN`, `Menunggu Telaah`) | Tidak |
| **Analitik Konsensus Multidokter** | Tidak | Ya (peringkat dukungan DPJP) | Tidak |
| **Manajemen Periode, Sync SIMRS & Passcode** | Tidak | Ya (`/management`) | Tidak |
| **Portal & Manajemen Penawaran Principle** | Tidak | Ya (`/principle-offers`) | Ya (isi Draft/Final & unduh XLSX ringkasan) |
| **Ekspor Excel (Batch & Per Principle)** | Tidak | Ya (Batch 3-sheet & Per Principle *vendor-safe*) | Unduh ringkasan XLSX miliknya sendiri |

> **Catatan Rekaman Layar:** Panduan ini disusun berdasarkan pengoperasian langsung aplikasi versi **v2.0.0** di browser desktop (Retina) dan perangkat mobile. Seluruh tangkapan layar tersimpan di folder `docs/assets/user-manual/`.

---

## Bagian 1 — Akses Aplikasi & Gerbang Passcode

### 1.1 Membuka Aplikasi
1. Buka peramban (browser) dan akses alamat resmi rumah sakit (atau server lokal).
2. Jika belum masuk, sistem otomatis mengarahkan Anda ke halaman **Gerbang Passcode** (`/gate`).

![Gerbang Passcode 6 Digit](assets/user-manual/01-gerbang-passcode.png)

### 1.2 Memasukkan Passcode
- Ketik **6 digit angka passcode** Anda (atau tempel / *paste* langsung dari pesan WhatsApp).
- Sistem otomatis memverifikasi passcode begitu digit ke-6 terisi.
- Jika passcode salah, sistem menampilkan pesan peringatan berwarna merah.

![Validasi Passcode Salah](assets/user-manual/02-passcode-error.png)

> **Catatan Keamanan:** Sistem membatasi maksimal **15 percobaan per menit**. Jika melebihi batas, tunggu 1 menit sebelum mencoba kembali.

### 1.3 Keluar dari Sistem
- Pada **desktop**, klik tombol **Keluar** di pojok kanan atas bilah navigasi.
- Pada **perangkat mobile**, ketuk ikon menu garis tiga (**hamburger**) di pojok kanan atas untuk membuka menu akun lalu ketuk **Keluar**.

---

## Bagian 2 — Panduan untuk Dokter (DPJP)

### 2.1 Login & Pengenalan Formulir Usulan
Setelah memasukkan passcode dokter pada rentang tanggal periode yang sedang **Dibuka**:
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
Selama rentang tanggal periode masih **Dibuka**, Anda dapat:
- **Menambah Obat Susulan:** Klik tombol **+ Tambah Obat (Tahun)** di kanan atas untuk menambahkan item baru melalui modal.

![Modal Tambah Obat Susulan](assets/user-manual/10-dokter-modal-tambah-obat.png)

- **Mengedit atau Menghapus Item:** Klik **Edit** atau **Hapus** pada item yang masih berstatus **`Menunggu Telaah`**.

![Modal Edit Obat Dokter](assets/user-manual/11-dokter-modal-edit-obat.png)

- **Item Terkunci:** Jika item sudah ditelaah oleh Tim Farmasi/KFT (`DISETUJUI`, `DITOLAK`, atau `DIPERTIMBANGKAN`), kolom aksi berubah menjadi **`Terkunci`** dan catatan dari Farmasi akan tampil pada tabel.
- **Mode Lihat Saja:** Jika periode pengisian sudah **Ditutup** atau melewati tanggal akhir pembukaan, Anda tetap dapat login untuk melihat riwayat usulan dan hasil telaah, namun tombol tambah/edit/hapus dinonaktifkan.

![Tampilan Item Sudah Ditelaah dan Terkunci](assets/user-manual/12-dokter-rekap-status-terkunci.png)

---

## Bagian 3 — Panduan untuk Admin / Tim Farmasi & KFT

### 3.1 Sinkronisasi Master SIMRS & Jadwal Pembukaan Formulir
1. Login menggunakan passcode Admin.
2. Buka menu **Manajemen Formulir** (`/management`) di bilah navigasi atas.
3. Pada kartu paling atas (**Sinkronisasi Data SIMRS**):
   - Pantau jumlah **Dokter Aktif**, **Obat Aktif**, dan **Principle** hasil sinkronisasi terakhir.
   - Klik **Sync Data SIMRS** untuk memperbarui cache lokal dari database SIMRS secara manual (sinkronisasi otomatis berjalan pukul 06:00 dan 18:00 WIB).
4. Pada kartu **Jadwal Pembukaan Formulir** (dapat dilipat dengan tombol **Show more / Show less**):
   - Pilih **Tahun** formularium dan aktifkan saklar **Status Formulir Dibuka** (tersimpan otomatis).
   - Klik **Show more** untuk mengatur **Tanggal Mulai Pembukaan** dan **Tanggal Selesai Pembukaan** secara eksplisit (misalnya membuka Formularium 2027 pada Desember 2026), lalu klik **Simpan Jadwal**.
   - Dari area yang sama, klik **Generate Passcode Semua Dokter** untuk membuat passcode bagi dokter aktif yang belum memilikinya.

![Manajemen Jadwal dan Sinkronisasi SIMRS](assets/user-manual/03-admin-manajemen-jadwal-sync.png)

### 3.2 Pembuatan Passcode, Dialog Konfirmasi & Pelacakan Undangan WhatsApp
1. Saat mengklik **Generate Passcode Semua Dokter** (atau **Regenerate Passcode** per dokter), sistem menampilkan **Modal Konfirmasi** untuk mencegah pembuatan ulang yang tidak disengaja.

![Modal Konfirmasi Generate Passcode](assets/user-manual/21-admin-modal-konfirmasi-passcode.png)

2. Di atas tabel dokter terdapat 3 kartu ringkasan pengiriman WA yang terbarui otomatis:
   - **Sudah Menerima WA** (dari total dokter aktif),
   - **Sudah Mengisi Usulan** (persentase dari penerima WA),
   - **Belum Mengisi Usulan** (persentase dari penerima WA).
3. Gunakan kotak pencarian atau filter status (`Semua Status`, `Sudah Punya Passcode`, `Belum Punya Passcode`, `Belum Dikirim WA`, `Sudah Dikirim WA`, `WA Terkirim — Belum Mengisi`, `Sudah Mengisi Usulan`).
4. Klik tombol menu aksi (**`⋮`**) di kolom kanan tabel untuk mengakses:
   - **Copy WA** — menyalin pesan undangan ke *clipboard* dan otomatis menandai **WA Terkirim**,
   - **Buka WhatsApp (wa.me)** — langsung membuka chat WhatsApp dokter (aktif jika nomor telepon valid tersedia),
   - **Tandai / Reset Status WA**, serta
   - **Regenerate Passcode**.

![Pengelolaan Passcode dan Pelacakan WA](assets/user-manual/04-admin-manajemen-passcode-wa.png)

### 3.3 Memantau Rekapitulasi Usulan & Tab Ketersediaan SIMRS
Halaman **Rekapitulasi Usulan Obat Formularium** (`/recap`) kini menggunakan panel **Tampilan (Tab)** dan **Filter & Pencarian** yang dapat dilipat (*collapsible*) serta tombol **Export** terpadu di kanan atas. Tersedia 4 tab segmentasi:
1. **Daftar Obat Keseluruhan:** Menampilkan seluruh usulan beserta kolom harga (Harga Dasar, Harga Beli, Harga APOL, Harga Penawaran Principle) dan status telaah.
2. **Sudah Tersedia di SIMRS:** Memfilter khusus obat usulan yang sudah memiliki kode/padanan di SIMRS.
3. **Belum Tersedia di SIMRS:** Memfilter obat baru yang belum terdaftar di SIMRS.
4. **Analitik Konsensus:** Peringkat obat berdasarkan jumlah DPJP yang mengusulkan.

![Rekapitulasi Usulan Keseluruhan Admin](assets/user-manual/13-admin-rekap-keseluruhan.png)

![Tab Sudah Tersedia di SIMRS](assets/user-manual/14-admin-tab-tersedia-simrs.png)

![Tab Belum Tersedia di SIMRS](assets/user-manual/15-admin-tab-belum-simrs.png)

### 3.4 Melakukan Telaah KFT, Pemetaan Harga & Propagasi Massal
1. Pada baris item yang akan ditelaah, klik menu aksi (**`⋮`**) lalu pilih **Telaah**.
2. Pada **Modal Telaah KFT & Pemetaan Harga**:
   - Pilih **Status Telaah** (`Menunggu Telaah`, `DISETUJUI`, `DITOLAK`, atau `DIPERTIMBANGKAN`).
   - Isi **Harga APOL (Rp)** dan **Harga Penawaran Principle (Rp)**.
   - *(Opsional)* Centang opsi propagasi massal untuk menerapkan **Harga APOL** ke bahan aktif yang sama atau **Harga & Catatan Principle** ke obat & principle yang sama pada periode terkait.
   - Isi **Catatan Farmasi untuk Principle (Ekspor Vendor)** dan **Catatan Pertimbangan Internal KFT**.
3. Klik **Simpan Telaah**.

![Modal Telaah KFT dan Pemetaan Harga](assets/user-manual/16-admin-modal-telaah-harga.png)

![Rekapitulasi Setelah Telaah Disimpan](assets/user-manual/17-admin-rekap-setelah-telaah.png)

### 3.5 Mengedit atau Menghapus Item Usulan
- Melalui menu aksi (**`⋮`**) pada baris item, Admin dapat memilih **Edit** untuk memperbaiki penulisan nama obat, bahan aktif, principle, atau alasan klinis, maupun **Hapus** untuk menghapus item yang tidak valid.

![Modal Edit Item oleh Admin](assets/user-manual/18-admin-modal-edit-item.png)

### 3.6 Analitik Konsensus Multidokter untuk Sidang KFT
1. Buka panel **Tampilan** lalu pilih tab **Analitik Konsensus**.
2. Pantau 3 kartu ringkasan: **Total Obat Unik Diusulkan**, **Obat Konsensus Multidokter (≥ 2 DPJP)**, dan **Dukungan Tertinggi**.
3. Gunakan filter **Hanya Usulan Konsensus (≥ 2 Dokter)** untuk memfokuskan pembahasan sidang KFT.
4. Klik **Lihat Rincian Usulan** pada kartu obat untuk melihat daftar dokter pengusul dan alasan klinisnya.

![Analitik Konsensus Sidang KFT](assets/user-manual/19-admin-analitik-konsensus.png)

### 3.7 Ekspor Laporan Excel (Batch Periode & Per Principle Vendor-Safe)
1. Klik dropdown **Export** di pojok kanan atas halaman Rekapitulasi.
2. Pilih **Export Batch Periode (XLSX)** untuk mengunduh workbook Excel internal berisi 3 *sheet* (*Semua Usulan*, *Sudah Tersedia di SIMRS*, dan *Belum Tersedia di SIMRS*).
3. Pilih **Export per Principle** untuk membuka modal ekspor khusus vendor/principle:
   - Pilih satu principle lalu klik **Unduh 1 Principle (XLSX)**, atau klik **Unduh Semua Principle (ZIP)** untuk arsip seluruh principle.
   - File ekspor ini **terdeduplikasi otomatis** dan **menyembunyikan data sensitif** (Harga Beli SIMRS, nama dokter pengusul, tanggal usulan, alasan klinis, status telaah, dan catatan internal KFT).

![Modal Export Laporan per Principle](assets/user-manual/20-admin-modal-export-principle.png)

### 3.8 Manajemen Penawaran Principle (`/principle-offers`)
Menu **Penawaran Principle** memungkinkan Tim Farmasi mengelola pengumpulan penawaran harga langsung dari principle melalui *Magic Link*:
1. **Pengaturan Portal Penawaran Principle** (kartu *collapsible*):
   - Pilih **Tahun**, aktifkan saklar **Status Portal Principle Dibuka**, dan klik **Show more** untuk mengatur **Tanggal Mulai/Selesai Portal Principle**.
   - Pilih **Cakupan Status Obat Usulan** yang ditampilkan ke principle (`Menunggu Telaah`, `Disetujui`, `Ditolak`, `Dipertimbangkan`).
   - Atur **Visibilitas Harga Acuan**: apakah **Harga Dasar (SIMRS)** dan **Harga APOL** ditampilkan ke principle.
   - Klik **Buat Magic Link untuk Semua Principle** untuk membuat tautan unik massal bagi seluruh principle pada periode tersebut.

![Pengaturan Portal Penawaran Principle](assets/user-manual/22-admin-penawaran-principle-pengaturan.png)

2. **Ringkasan Progres & Daftar Principle:**
   - Pantau 4 kartu ringkasan: **Total Principle Periode**, **Undangan WA Terkirim**, **Draft / Final**, dan **Siap Diterapkan ke Rekap**.
   - Pada setiap baris principle, gunakan menu aksi (**`⋮`**) untuk **Atur Kontak PIC**, **Copy WA / Buka WhatsApp (wa.me)**, **Salin Link Portal**, **Buka Portal (Preview)**, **Lihat Detail & Terapkan Harga**, atau **Regenerate Link**.

![Daftar Principle dan Distribusi Magic Link](assets/user-manual/23-admin-penawaran-principle-daftar.png)

3. **Detail Perbandingan & Penerapan Harga ke Rekap:**
   - Klik **Lihat Detail** pada principle untuk membandingkan **Harga Dasar & APOL**, **Harga Rekap Saat Ini**, serta **Penawaran Principle** (status ketersediaan, harga, satuan kemasan, PPN, catatan principle, dan tautan surat penawaran resmi).
   - Klik **Terapkan Semua** (atau per baris melalui menu aksi **`⋮`**) untuk langsung memperbarui `Harga Penawaran Principle` pada tabel Rekapitulasi.
   - Tersedia pengaturan **Akses Override** (`Ikuti Jadwal`, `Buka Paksa`, `Tutup Paksa`) serta **Buka Kunci (Reopen)** apabila principle yang sudah Final perlu merevisi penawarannya.

![Detail Perbandingan Penawaran Principle](assets/user-manual/24-admin-penawaran-principle-detail.png)

---

## Bagian 4 — Panduan untuk Principle / Vendor (Portal Penawaran Harga)

Principle tidak perlu membuat akun atau mengingat kata sandi—cukup membuka tautan unik (*Magic Link*) `/penawaran/{token}` yang dikirimkan oleh Instalasi Farmasi melalui WhatsApp.

### 4.1 Mengisi Identitas PIC & Data Penawaran
1. Lengkapi **Nama PIC / Sales**, **No. HP / WhatsApp PIC**, dan (opsional) **Tautan Surat Penawaran Resmi** (URL Google Drive/dokumen resmi).
2. Untuk setiap obat yang tertera pada daftar:
   - Pilih **Status Ketersediaan**: `Tersedia`, `Tidak Tersedia`, atau `Discontinue`.
   - Jika `Tersedia`, isi **Harga Penawaran (Rp)** sesuai satuan kemasan (ketuk ikon **`i`** di judul kolom untuk melihat penjelasan lengkap harga per satuan).
   - Lengkapi **Satuan Kemasan** (misal: `Tablet / Box (30)`), **Status PPN** (`Termasuk PPN` / `Belum Termasuk PPN`), dan **Catatan Principle** (misal: diskon bertingkat, MOQ, atau *lead time*).
3. Klik **Simpan Draft** kapan saja untuk menyimpan sementara tanpa mengunci formulir.

![Portal Penawaran Harga Principle (Mode Pengisian)](assets/user-manual/25-portal-principle-pengisian.png)

### 4.2 Finalisasi & Unduh Ringkasan
1. Setelah seluruh obat memiliki status ketersediaan dan setiap obat `Tersedia` telah memiliki harga `> 0`, klik **Finalisasi & Kunci Penawaran**.
2. Setelah difinalisasi, status berubah menjadi **Final (Terkunci)** dan formulir tidak dapat diubah lagi kecuali dibuka kembali (*Reopen*) oleh Instalasi Farmasi.
3. Klik **Unduh Ringkasan (XLSX)** atau **Cetak** untuk menyimpan salinan penawaran resmi bagi arsip perusahaan.

![Portal Penawaran Harga Principle (Mode Final Terkunci)](assets/user-manual/26-portal-principle-final.png)

---

## Bagian 5 — Tampilan Responsif Perangkat Mobile

Antarmuka v2.0.0 dioptimalkan untuk layar *smartphone*:
- **Header Ringkas:** Informasi peran & tombol **Keluar** dirapikan ke dalam menu *hamburger* di pojok kanan atas.
- **Kartu Metrik 1 Baris:** Seluruh kartu ringkasan tampil kompak sejajar dalam 1 baris (ikon + angka). Ketuk salah satu kartu untuk menampilkan popover rincian keterangan.
- **Kartu & Filter Collapsible:** Panel pengaturan, tab, dan filter dapat dilipat agar daftar data utama langsung terlihat.

![Tampilan Responsif Mobile dan Popover Kartu Metrik](assets/user-manual/27-tampilan-mobile-responsif.png)

---

## Bagian 6 — Pertanyaan Umum (FAQ) & Solusi Cepat

- **Mengapa passcode saya ditolak?**
  Pastikan Anda memasukkan 6 digit angka yang benar untuk periode tahun aktif. Jika salah berkali-kali hingga muncul peringatan batas percobaan, tunggu **1 menit** lalu coba lagi.
- **Mengapa saya tidak melihat tombol "Formulir Usulan" setelah login sebagai Dokter?**
  Ada dua kemungkinan: (1) Anda **sudah mengirim** formulir usulan pada periode tahun ini (silakan kelola item melalui menu **Rekapitulasi Saya**), atau (2) periode pengisian sedang **Ditutup** / di luar rentang tanggal pembukaan sehingga akun berada dalam mode lihat saja.
- **Mengapa tombol Edit dan Hapus pada item saya berubah menjadi "Terkunci"?**
  Item yang sudah ditelaah oleh Tim Farmasi/KFT (`DISETUJUI`, `DITOLAK`, atau `DIPERTIMBANGKAN`) otomatis dikunci agar keputusan telaah tetap konsisten.
- **Bagaimana cara kerja pelacakan status WhatsApp pada Manajemen Passcode?**
  Setiap kali Admin mengklik **Copy WA** atau **Buka WhatsApp (wa.me)** pada dokter tertentu, status otomatis berubah menjadi **WA Terkirim** dan memperbarui 3 kartu ringkasan di atas tabel. Admin juga dapat menandai atau mereset status WA secara manual melalui menu aksi (`⋮`).
- **Apakah data sensitif rumah sakit aman pada Portal Penawaran Principle?**
  Ya. Portal Principle hanya menampilkan obat milik principle tersebut, menyembunyikan **Harga Beli SIMRS**, identitas dokter pengusul, alasan klinis, status telaah, dan catatan internal KFT. Tautan juga dilindungi token terenkripsi dan header `noindex, nofollow`.
- **Bagaimana jika principle sudah Final tetapi perlu merevisi harga?**
  Admin dapat membuka halaman detail penawaran principle tersebut di `/principle-offers`, lalu klik menu aksi kanan atas (**Opsi lainnya**) dan pilih **Buka Kunci (Reopen)**.
- **Apakah harga dari Portal Principle otomatis mengubah tabel Rekapitulasi?**
  Tidak secara diam-diam. Admin tetap meninjau perbandingan harga terlebih dahulu, lalu mengklik **Terapkan** (per obat) atau **Terapkan Semua** untuk memperbarui harga di tabel Rekapitulasi.
