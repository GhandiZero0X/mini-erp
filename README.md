<!-- markdownlint-disable MD033 MD041 -->
<p align="center">
  <img src="public/img/Logo.png" alt="Logo Nusantara Distribusi Tracking" width="120">
</p>

<h1 align="center">Nusantara Distribusi Tracking (NDT)</h1>

<p align="center">
  Aplikasi Mini ERP untuk pembelian, penjualan, dan persediaan barang PT Nusantara Distribusi.
</p>
<!-- markdownlint-enable MD033 MD041 -->

---

## Daftar Isi

1. [Tentang Aplikasi](#tentang-aplikasi)
2. [Fitur](#fitur)
3. [Teknologi](#teknologi)
4. [Kebutuhan Sistem](#kebutuhan-sistem)
5. [Instalasi](#instalasi)
6. [Akun Awal](#akun-awal)
7. [Hak Akses per Peran](#hak-akses-per-peran)
8. [Aturan Bisnis Penting](#aturan-bisnis-penting)
9. [Struktur Proyek](#struktur-proyek)
10. [Dokumentasi](#dokumentasi)
11. [Pengujian](#pengujian)
12. [Backup dan Restore Database](#backup-dan-restore-database)
13. [Pemecahan Masalah](#pemecahan-masalah)
14. [Lisensi](#lisensi)

---

## Tentang Aplikasi

NDT adalah aplikasi web internal untuk mengelola alur barang dari pembelian ke supplier sampai
pengiriman ke customer, dengan stok yang selalu dapat ditelusuri. Pengembangannya mengacu pada
dokumen SRS Mini ERP (Inventory & Sales Management System), lihat bagian [Dokumentasi](#dokumentasi).

Alur utama:

```text
Purchase Order (Draft -> Approved) -> Goods Receipt             -> stok bertambah
Sales Order (Open -> Selesai)      -> Delivery (Aktif/Terjadwal)-> stok berkurang
```

## Fitur

| Modul | Isi |
| --- | --- |
| Autentikasi | Login, logout, penguncian akun setelah 5 kali gagal (15 menit), sesi berakhir setelah 30 menit tidak aktif, proteksi CSRF |
| Master Data | Kategori (dengan kode awalan unik dan deskripsi), Satuan (khusus Admin), Produk (kode otomatis dari awalan kategori, `min_stock` dan `max_stock` opsional, harga beli/jual hanya tampil untuk peran dengan hak ubah), Supplier, Customer, validasi input aman (`InputGuard`) & penghitung karakter |
| Purchasing | Purchase Order (`Draft`/`Approved`/`Dibatalkan`), ubah PO `Draft`, persetujuan PO dan pembatalan sisa item sebagian (*short-close*) oleh Manajer, otorisasi Manajer saat mengubah harga satuan, peringatan kapasitas `max_stock` (bawaan berupa peringatan; dapat dijadikan batas keras lewat konfigurasi), Goods Receipt (penerimaan bertahap), pembatalan PO dan GR |
| Sales | Sales Order (`Open`/`Selesai`/`Dibatalkan`), ubah SO `Open` (selama belum ada Delivery aktif), otorisasi Manajer saat mengubah harga satuan, pembuatan PO `Draft` otomatis (*Auto-PO*) jika stok kurang, Delivery (pengiriman bertahap, status `Aktif` atau `Terjadwal` untuk tanggal mendatang beserta aktivasinya, penutupan SO otomatis ke `Selesai`), pembatalan SO dan Delivery |
| Inventory | Stok per produk (dengan filter kategori), histori mutasi stok lengkap dengan saldo awal, masuk/keluar, dan saldo akhir per baris mutasi |
| Dashboard per Peran | Filter periode (`Hari Ini`, `Minggu Ini`, `Bulan Ini`, `Tahun Ini`, serta rentang tanggal *custom* dan navigasi periode historis), kartu KPI, grafik tren & kategori, serta panel & widget yang dikendalikan hak akses peran (termasuk widget Purchasing untuk produk perlu dipesan ulang dengan tombol **Buat PO** dan produk mendekati `max_stock`) |
| Laporan | Pembelian (PO `Approved`), penjualan (SO selain `Dibatalkan`), stok (filter kategori), dan 10 produk terlaris, dilengkapi unduh Excel (`.xlsx`) dua sheet (*Laporan* + *Grafik* native Excel) |
| Administrasi | Kelola akun pengguna (tambah, ubah nama/peran dengan penguncian peran Admin, aktif/nonaktif, reset password, buka kunci), **Kelola Role & Hak Akses** (CRUD peran serta pengaturan hak akses modul dan widget dashboard per peran), dan **History Data** (*audit log* `master_logs` read-only khusus Admin untuk perubahan master data) |

## Teknologi

- **Framework:** CodeIgniter 4 (`^4.7`, pola MVC, logika bisnis di folder `app/Services`)
- **Database:** PostgreSQL
- **Ekspor Excel:** PhpSpreadsheet (`phpoffice/phpspreadsheet` `^5.12`)
- **Tampilan:** Bootstrap 5.3.3, Bootstrap Icons 1.11.3, Google Fonts (*Plus Jakarta Sans*), Tom Select 2.3.1, dan Chart.js 4.4.1 (dimuat dari CDN, jadi perlu koneksi internet saat membuka halaman)
- **Bahasa:** PHP `^8.2` (teruji pada PHP 8.5.12)

## Kebutuhan Sistem

| Komponen | Versi / Keterangan |
| --- | --- |
| PHP | `^8.2` (teruji pada 8.5.12) |
| Ekstensi PHP | `intl`, `mbstring`, `json`, `pgsql` (`pdo_pgsql` opsional), `zip` (untuk Composer & file `.xlsx`), `gd` / `xml` / `dom` (PhpSpreadsheet & PHPUnit), serta `curl` (untuk pengujian konkurensi) |
| PostgreSQL | Teruji pada 18.7 |
| Composer | Teruji pada 2.11.2, membutuhkan koneksi internet untuk mengunduh paket |
| Browser | Edge, Chrome, atau Firefox versi terbaru |

> Pengguna XAMPP: buka `php.ini` (lewat tombol **Config** pada modul Apache di XAMPP Control Panel),
> hilangkan tanda `;` di depan `extension=intl`, `extension=pgsql`, `extension=zip`, dan `extension=gd`,
> lalu simpan dan mulai ulang Apache.
>
> Perhatikan: perintah `php` di terminal bisa memakai file `php.ini` yang berbeda dari Apache.
> Cek dengan `php --ini`, lalu ubah file yang ditunjukkan pada baris *Loaded Configuration File*.

## Instalasi

### 1. Ambil kode dan pasang dependensi

Sebelum `composer install`, pastikan ekstensi PHP yang dibutuhkan sudah aktif (lihat
[Kebutuhan Sistem](#kebutuhan-sistem)), terutama `zip`. Cek dengan:

```bash
php -m
```

Daftar yang muncul harus memuat `intl`, `mbstring`, `pgsql`, `zip`, dan `gd`. Kalau ada yang belum
muncul, aktifkan di `php.ini` lalu buka terminal baru.

```bash
git clone <alamat-repository> mini-erp
cd mini-erp
composer install
```

### 2. Buat database PostgreSQL

Masuk ke `psql` sebagai superuser, lalu jalankan (ganti password sesuai keinginan):

```sql
CREATE USER mini_erp WITH PASSWORD 'ganti_dengan_password_anda';
CREATE DATABASE mini_erp OWNER mini_erp;
```

### 3. Buat file `.env`

Salin `env` menjadi `.env`, lalu isi seperti berikut:

```ini
CI_ENVIRONMENT = development

app.baseURL = 'http://localhost:8080/'
app.forceGlobalSecureRequests = false

database.default.hostname = localhost
database.default.database = mini_erp
database.default.username = mini_erp
database.default.password = ganti_dengan_password_anda
database.default.DBDriver = Postgre
database.default.DBPrefix =
database.default.port = 5432
database.default.charset = utf8
database.default.DBCollat =

# Disarankan diisi eksplisit untuk password awal akun seeder
seed.defaultPassword = 'Password123!'
```

File `.env` berisi rahasia dan **tidak boleh** di-commit. Pastikan `.gitignore` memuat baris `.env`.

### 4. Atur zona waktu

Buka `app/Config/App.php` lalu ubah:

```php
public string $appTimezone = 'Asia/Jakarta';
```

Tanpa ini, jam dokumen tampil dalam UTC (selisih 7 jam) dan tanggal bawaan di form bisa mundur sehari
pada dini hari.

### 5. Jalankan migrasi (membuat 19 tabel)

```bash
php spark migrate
```

### 6. Isi data awal

```bash
php spark db:seed DatabaseSeeder
```

`DatabaseSeeder` mengisi:

- 5 peran (beserta hak akses modul dan widget dashboard bawaannya di `role_permissions`) dan 5 akun pengguna
- 10 kategori, 5 satuan (`PCS`, `KG`, `BOX`, `LTR`, `MTR`), 16 produk beserta stok awalnya, 5 supplier, dan 5 customer
- **Data transaksi contoh periode Oktober–2 Desember 2026** (PO, Goods Receipt, Sales Order, Delivery; dokumen baru per 2 Desember 2026 berstatus belum diterima/dikirim) lengkap dengan stok, histori mutasi, dan log perubahan master data (`master_logs`), termasuk contoh dokumen yang dibatalkan serta verifikasi otomatis sinkronisasi stok

### 7. Jalankan aplikasi

```bash
php spark serve
```

Buka `http://localhost:8080` lalu login dengan salah satu akun di bawah.

## Akun Awal

Jika `seed.defaultPassword` di `.env` diisi `'Password123!'`, semua akun memakai password tersebut
(catatan: di `UserSeeder.php`, nilai bawaan bila `seed.defaultPassword` tidak diatur di `.env`
adalah `' Password123!'` dengan satu spasi di depan).

| Username | Peran |
| --- | --- |
| `admin` | Admin |
| `purchasing` | Staf Purchasing |
| `gudang` | Staf Gudang |
| `sales` | Staf Sales |
| `manajer` | Manajer |

> **Penting:** password awal hanya untuk pengembangan. Di lingkungan lain, ganti semua password lewat
> menu **Pengguna > Reset Password**, atau isi `seed.defaultPassword` sebelum menjalankan seeder.

## Hak Akses per Peran

| Fitur | Admin | Purchasing | Gudang | Sales | Manajer |
| --- | :---: | :---: | :---: | :---: | :---: |
| Master data (Kategori, Produk, Supplier, Customer) | Ubah | Lihat | - | Lihat | - |
| Master satuan (`units`) | Ubah | - | - | - | - |
| Kelola pengguna | Ubah | - | - | - | - |
| Kelola peran & hak akses | Ubah | - | - | - | - |
| History Data Master (`master-logs`) | Lihat | - | - | - | - |
| Purchase Order | - | Ubah, Batal (tanpa approve) | Lihat | - | Lihat, Approve, Batal Item |
| Goods Receipt | - | - | Ubah, Batal | - | - |
| Sales Order | - | - | Lihat | Ubah, Batal | - |
| Delivery | - | - | Ubah, Aktifkan, Batal | - | - |
| Stok produk | Lihat | - | Lihat | Lihat | Lihat |
| Histori mutasi | Lihat | - | Lihat | - | Lihat |
| Laporan | Semua | Pembelian | Stok | Penjualan, Stok | Semua |

Catatan tambahan:

- Pada daftar **Produk**, harga beli dan harga jual hanya ditampilkan kepada pengguna dengan hak ubah (`master_data` level `W`, yaitu Admin).
- Hak akses diperiksa di sisi server pada setiap permintaan (`AuthFilter`), bukan hanya dengan menyembunyikan menu. Matriks bawaan didefinisikan di `app/Config/Auth.php` dan disimpan di tabel `role_permissions` sehingga Admin dapat menyesuaikan hak akses modul maupun widget dashboard tiap peran melalui menu **Role**.

## Aturan Bisnis Penting

- **Dokumen transaksi tidak pernah dihapus.** PO, Goods Receipt, Sales Order, dan Delivery dikoreksi dengan pembatalan (disertai alasan wajib). PO berstatus `Draft` masih dapat diubah; SO berstatus `Open` dan belum memiliki Delivery aktif juga dapat diubah (item yang pernah masuk riwayat Delivery tidak dapat dihapus). Master data hanya bisa dihapus selama belum dipakai transaksi, dan setiap perubahan master data tercatat ke `master_logs`.
- **Stok hanya berubah lewat `StockService`.** Setiap perubahan selalu menulis catatan di `stock_movements` dan memperbarui saldo di `stock_balances` dalam satu database transaction. Bila ada langkah yang gagal, seluruh transaksi di-rollback.
- **Stok tidak boleh negatif.** Delivery (baik berstatus `Aktif` maupun `Terjadwal`) dan pembatalan Goods Receipt ditolak bila stok tidak cukup. Pengiriman bersamaan untuk produk yang sama diamankan dengan row lock (`SELECT ... FOR UPDATE`).
- **PO Draft tidak mengubah stok.** Hanya PO berstatus `Approved` yang bisa diterima barangnya melalui Goods Receipt.
- **Persetujuan dan penutupan sebagian PO.** Hanya Manajer (`po_approve`) yang dapat menyetujui PO `Draft` maupun membatalkan sebagian sisa kuantitas item (*short-close*) pada PO `Approved`. PO yang sudah `Approved` tidak dapat disetujui ulang.
- **Otorisasi perubahan harga satuan.** Pada form PO dan SO, bila harga satuan diubah sehingga berbeda dari harga master produk (atau harga tersimpan saat mengedit), pengguna wajib memasukkan kredensial username dan password Manajer aktif yang diverifikasi oleh `PriceAuthorizationService` tanpa mengubah sesi login.
- **Kapasitas `max_stock` pada PO dapat dikonfigurasi.** Secara bawaan (`Config\Purchasing::$enforceMaxStock = false`), pemesanan yang melebihi `max_stock` hanya memunculkan peringatan di form dan PO tetap dapat disimpan. Jika diubah menjadi `true`, PO ditolak saat melebihi sisa kapasitas (`max_stock` - stok - PO Draft/Approved yang belum diterima). Produk tanpa `max_stock` tidak dibatasi.
- **Sales Order boleh melebihi stok & Auto-PO.** SO tetap tersimpan dengan penanda stok kurang; jika stok fisik kurang saat SO dibuat (dan data supplier tersedia), sistem otomatis membuat PO `Draft` (`AUTO-PO`) sebesar kekurangannya. Stok baru diperiksa dan dikurangi saat Delivery.
- **Penerimaan dan pengiriman bertahap serta pengiriman terjadwal.** Sisa kuantitas dihitung dari dokumen Goods Receipt (`Aktif`) atau Delivery (`Aktif` dan `Terjadwal`). Delivery dengan tanggal setelah hari ini berstatus `Terjadwal` (stok langsung dipotong saat pembuatan, dan dapat diaktifkan menjadi `Aktif` tanpa memotong stok ulang). Saat seluruh item SO terkirim, status SO otomatis menjadi `Selesai`.
- **Pembatalan berurutan.** PO dengan Goods Receipt aktif tidak bisa dibatalkan seluruhnya, begitu juga SO dengan Delivery aktif. Batalkan Goods Receipt atau Delivery-nya lebih dulu.
- **Nomor dokumen dan kode produk otomatis:** dokumen memakai format `PO-YYYYMM-0001`, `GR-YYYYMM-0001`, `SO-YYYYMM-0001`, `DL-YYYYMM-0001`; kode produk dibuat otomatis dari kode kategori + nomor urut (misalnya `CPU-001`).
- **Total dihitung di server** dari kuantitas × harga satuan (pada PO mengikuti kuantitas efektif setelah *short-close*), bukan dari nilai kiriman form.

## Struktur Proyek

```text
mini-erp/
├── app/
│   ├── Config/              # Auth, Documents, Inventory, Master, Purchasing, Reporting, Sales, Routes, Filters
│   ├── Controllers/         # Tipis: menerima request, memanggil Service/Model, memilih View
│   ├── Database/
│   │   ├── Migrations/      # 19 tabel (roles, role_permissions sampai stock_movements, units, master_logs)
│   │   └── Seeds/           # Data awal dan data contoh
│   ├── Exceptions/          # Exception khusus aplikasi (InsufficientStockException)
│   ├── Filters/             # AuthFilter dan GuestFilter
│   ├── Helpers/             # auth_helper dan format_helper (Rupiah, tanggal, label status)
│   ├── Language/            # File bahasa (pesan)
│   ├── Libraries/           # DashboardStats, InputGuard, MasterLogger, ReportWorkbook
│   ├── Models/              # Akses data, query berparameter (RoleModel, MasterLogHistoryModel, UnitModel)
│   ├── Services/            # Logika bisnis & validasi (StockService, DocumentNumberService, PO/SO, dst.)
│   ├── ThirdParty/          # Kode pihak ketiga
│   └── Views/               # Template Bootstrap (layouts, partials, roles, master_logs, units, dst.)
├── dokumen_analisis/
│   ├── BRD/                 # Business Requirements Document
│   ├── Ppt/                 # Slide presentasi NDT Mini ERP
│   ├── SRS/                 # Software Requirements Specification & diagram (Activity, DFD, ERD, Use Case)
│   └── Test Case/           # Workbook skenario pengujian & Dokumentasi Bukti TestCase
├── postman/                 # Koleksi request Postman (Mini ERP) dan global workspace
├── public/
│   └── img/                 # Aset gambar & logo aplikasi
└── tests/                   # Pengujian PHPUnit (termasuk DeliveryConcurrencyTest)
```

## Dokumentasi

Dokumen analisis dan pendukung tersedia di folder `dokumen_analisis/` dan `postman/`:

| Dokumen | Lokasi | Isi |
| --- | --- | --- |
| BRD | `dokumen_analisis/BRD/` | Kebutuhan bisnis (`BRD_mini_erp.docx`, `BRD_mini_erp_Revisi.docx`) |
| SRS | `dokumen_analisis/SRS/` | Kebutuhan fungsional dan non-fungsional (FR, BR, VR, NFR), buku tugas, serta diagram Activity, DFD, ERD, dan Use Case |
| Test Case | `dokumen_analisis/Test Case/` | 37 skenario uji (`TC-01` sampai `TC-37`) di `Test_Case_Mini_ERP.xlsx` dan bukti tangkapan layar di `Dokumentasi Bukti TestCase/` |
| Presentasi | `dokumen_analisis/Ppt/` | Slide presentasi aplikasi NDT Mini ERP |
| Postman | `postman/` | Koleksi API/route Postman per modul (`Auth`, `Master Data`, `Pembelian`, `Penjualan`, `Inventory`, `Report`) |

## Pengujian

### 1. Pengujian Manual

Pengujian fungsional dilakukan mengikuti 37 skenario (`TC-01` sampai `TC-37`) pada `dokumen_analisis/Test Case/Test_Case_Mini_ERP.xlsx` beserta bukti pengujian di `dokumen_analisis/Test Case/Dokumentasi Bukti TestCase/`. Tiap skenario merujuk ke kebutuhan pada SRS dan mencakup alur stok, approval & *short-close* PO, otorisasi harga, pembatalan dokumen, laporan & ekspor Excel, hak akses, riwayat data master, penguncian akun, *session timeout*, dan proteksi CSRF.

Jalankan `php spark db:seed DatabaseSeeder` terlebih dahulu agar data contoh tersedia.

### 2. Pengujian Otomatis (PHPUnit & Konkurensi)

Suite pengujian PHPUnit dapat dijalankan dengan:

```bash
composer test
```

Untuk pengujian konkurensi pengiriman barang (`tests/Concurrency/DeliveryConcurrencyTest.php`), jalankan server aplikasi terlebih dahulu (`php spark serve`) dan sesuaikan parameter data/akun di file test tersebut sebelum menjalankan:

```bash
vendor/bin/phpunit tests/Concurrency/DeliveryConcurrencyTest.php
```

## Backup dan Restore Database

Cadangan berkala dianjurkan karena data transaksi tidak pernah dihapus.

**Backup:**

```bash
pg_dump -U mini_erp -h localhost -F c -f ndt_backup.dump mini_erp
```

**Restore ke database kosong:**

```bash
createdb -U postgres -O mini_erp mini_erp_restore
pg_restore -U mini_erp -h localhost -d mini_erp_restore ndt_backup.dump
```

Setelah restore, arahkan `database.default.database` di `.env` ke database yang dipulihkan, lalu
bandingkan jumlah data dan saldo stok dengan database asal.

## Pemecahan Masalah

| Masalah | Penyebab dan solusi |
| --- | --- |
| `could not find driver` | Ekstensi `pgsql` belum aktif di `php.ini` |
| Composer: `zip extension and unzip/7z commands are both missing` | Aktifkan `extension=zip` di `php.ini`, buka terminal baru, lalu ulangi `composer install` |
| Error `intl` saat `composer install` atau `spark` | Aktifkan `extension=intl` di `php.ini` |
| Gagal ekspor Excel (`.xlsx`) | Pastikan ekstensi `zip`, `gd`, dan `xml` aktif di `php.ini` |
| `password authentication failed` | Periksa `username` dan `password` di `.env` |
| Tabel tidak ditemukan | Jalankan `php spark migrate` |
| Tidak bisa login dengan akun seeder | Jalankan `php spark db:seed UserSeeder`. Pastikan `seed.defaultPassword` sudah diatur di `.env` (jika belum, bawaan `UserSeeder.php` memiliki spasi di depan `' Password123!'`). Akun yang terkunci bisa dibuka Admin lewat menu Pengguna |
| Request POST ditolak HTTP 403 | Token CSRF tidak terkirim atau kedaluwarsa. Muat ulang halaman lalu kirim ulang form |
| Alamat mengandung `index.php` | Ubah `public string $indexPage = '';` di `app/Config/App.php` |
| Ingin login dua akun di dua tab | Cookie sesi dipakai bersama satu browser. Pakai jendela incognito, browser lain, atau host berbeda (`localhost` dan `127.0.0.1`, keduanya sudah terdaftar di `$allowedHostnames` pada `App.php`) |
| `127.0.0.1` tidak bisa dibuka | Jalankan `php spark serve --host 0.0.0.0` |
| Logo tidak muncul | Pastikan file ada di `public/img/Logo.png` (huruf besar `L`) lalu tekan `Ctrl+F5` |

## Lisensi

Proyek internal PT Nusantara Distribusi. Hak penggunaan mengikuti kebijakan perusahaan.
