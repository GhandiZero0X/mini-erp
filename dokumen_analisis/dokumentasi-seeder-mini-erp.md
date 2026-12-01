# Dokumentasi Seeder — Mini ERP (Inventory & Sales)

Dokumen ini merangkum isi seluruh seeder CodeIgniter 4 pada namespace `App\Database\Seeds` (13 file). Seeder mengisi database PostgreSQL yang strukturnya dijelaskan di `dokumentasi-migrasi-mini-erp.md`.

## 1. Ringkasan Umum

| Item | Keterangan |
|---|---|
| Seeder induk | `DatabaseSeeder` (memanggil seeder lain secara berurutan) |
| Jumlah seeder | 13 (1 induk + 12 seeder data) |
| Perintah jalankan semua | `php spark db:seed DatabaseSeeder` |
| Perintah jalankan satu seeder | `php spark db:seed NamaSeeder` |
| Dependensi eksternal | `App\Libraries\MasterLogger` (dipakai Category, Unit, Product, Supplier, Customer seeder; file kelasnya tidak termasuk yang diunggah) |
| Zona waktu data transaksi | Ditulis dengan offset `+07` (WIB) |
| Sifat | **Idempotent**: setiap seeder mengecek data yang sudah ada dan melewatinya, jadi aman dijalankan berulang |
| Total data | 5 role, 5 user, 10 kategori, 5 satuan, 16 produk, 5 supplier, 5 customer, 4 PO, 4 GR, 4 SO, 4 delivery |

### Urutan eksekusi di `DatabaseSeeder`

| No | Seeder | Alasan urutan |
|---|---|---|
| 1 | `RoleSeeder` | Dibutuhkan oleh user |
| 2 | `UserSeeder` | Admin dibutuhkan `MasterLogger` sebagai pelaku log seeder |
| 3 | `CategorySeeder` | Induk produk |
| 4 | `UnitSeeder` | Induk produk |
| 5 | `ProductSeeder` | Membuat produk, saldo, dan stok awal |
| 6 | `StockBalanceSeeder` | Pengaman: melengkapi `stock_balances` untuk produk yang belum punya |
| 7 | `SupplierSeeder` | Dibutuhkan PO |
| 8 | `CustomerSeeder` | Dibutuhkan SO |
| 9 | `PurchaseOrderSeeder` | Transaksi pembelian |
| 10 | `GoodsReceiptSeeder` | Stok masuk dari PO |
| 11 | `SalesOrderSeeder` | Transaksi penjualan |
| 12 | `DeliverySeeder` | Stok keluar dari SO |

Alur transaksi: **PO → GR (stok masuk) → SO → Delivery (stok keluar)**.

Setelah semua seeder jalan, `DatabaseSeeder` menjalankan dua verifikasi (lihat bagian 4).

---

## 2. Seeder Master Data & Autentikasi

### 2.1 `RoleSeeder` → tabel `roles`

| id | code | name |
|---|---|---|
| 1 | `admin` | Admin |
| 2 | `purchasing` | Staf Purchasing |
| 3 | `gudang` | Staf Gudang |
| 4 | `sales` | Staf Sales |
| 5 | `manajer` | Manajer |

- Idempotent: insert hanya jika `code` belum ada.
- `id` diisi eksplisit, sehingga sequence SERIAL tidak ikut maju. Di akhir seeder menjalankan `setval(pg_get_serial_sequence('roles','id'), MAX(id))` untuk menyinkronkannya.

### 2.2 `UserSeeder` → tabel `users`

| full_name | username | role (code) |
|---|---|---|
| Administrator | `admin` | admin |
| Staf Purchasing | `purchasing` | purchasing |
| Staf Gudang | `gudang` | gudang |
| Staf Sales | `sales` | sales |
| Manajer | `manajer` | manajer |

- **Password**: semua user memakai satu password awal yang sama, di-hash dengan `password_hash(..., PASSWORD_DEFAULT)` (NFR-01). Nilainya diambil dari `.env` (`seed.defaultPassword`), dengan nilai bawaan di kode `' Password123!'`.
- Catatan di kode: password awal hanya untuk development dan wajib diganti di lingkungan lain.
- `is_active = true`. Kolom lain memakai default tabel.
- `role_id` dicari lewat `code` role (tidak di-hardcode). Jika role tidak ada, user dilewati diam-diam (`continue`).
- Idempotent berdasarkan `username`.
- Tidak mencatat ke `master_logs`.

### 2.3 `CategorySeeder` → tabel `categories`

| code | name | description |
|---|---|---|
| CPU | Processor | Prosesor (CPU) untuk komputer desktop dan laptop |
| MB | Motherboard | Papan induk tempat semua komponen terhubung |
| RAM | Memory (RAM) | Memori sementara untuk menjalankan program |
| STG | Storage | Media penyimpanan data seperti SSD dan HDD |
| VGA | VGA Card | Kartu grafis untuk pemrosesan tampilan |
| PSU | Power Supply | Catu daya untuk seluruh komponen komputer |
| CS | Casing | Casing atau rumah untuk komponen komputer |
| MON | Monitor | Layar tampilan komputer |
| PER | Periferal | Perangkat tambahan seperti keyboard dan mouse |
| NET | Jaringan | Perangkat dan kabel untuk jaringan |

- `code` = awalan kode produk (mis. `CPU` → `CPU-001`).
- Idempotent berdasarkan `name`.
- Tiap insert dibungkus transaksi bersama log `master_logs` (`entity_type = category`, label `"{code} - {name}"`, action `create`, source `seeder`, pelaku = admin).

### 2.4 `UnitSeeder` → tabel `units`

| code | name |
|---|---|
| PCS | Pieces |
| KG | Kilogram |
| BOX | Box |
| LTR | Liter |
| MTR | Meter |

- Idempotent berdasarkan `code`.
- Insert + log `master_logs` (`entity_type = unit`, label = `code`) dalam satu transaksi.
- Dari kelima satuan, produk seed hanya memakai `PCS` dan `BOX`.

### 2.5 `SupplierSeeder` → tabel `suppliers`

| name | address | phone | email |
|---|---|---|---|
| PT Synnex Metrodata Indonesia | Jl. Hayam Wuruk No. 12, Jakarta Barat | 021-5551001 | sales@synnex-contoh.co.id |
| PT Datascrip Komponen | Jl. Raya Darmo No. 45, Surabaya | 031-5551002 | order@datascrip-contoh.co.id |
| CV Mega Komputindo | Jl. Dr. Cipto No. 8, Bandung | 022-5551003 | *(null)* |
| PT Erajaya Hardware Supply | Jl. Gajah Mada No. 101, Jakarta Pusat | 021-5551004 | info@erajaya-contoh.co.id |
| UD Sumber Jaya Teknik | Jl. Kembang Jepun No. 77, Surabaya | *(null)* | *(null)* |

- Idempotent berdasarkan `name`. Insert + log `master_logs` (`entity_type = supplier`, label = nama) dalam satu transaksi.
- Contoh data dengan `phone`/`email` kosong menguji aturan opsional VR-23 dan VR-24.

### 2.6 `CustomerSeeder` → tabel `customers`

| name | address | phone | email |
|---|---|---|---|
| Toko Komputer Maju Jaya | Jl. Tunjungan No. 20, Surabaya | 031-5552001 | majujaya@contoh.co.id |
| CV Cipta Solusi Digital | Jl. Ahmad Yani No. 150, Sidoarjo | 031-5552002 | purchasing@ciptasolusi-contoh.co.id |
| PT Mitra Sekolah Teknologi | Jl. Raya Gubeng No. 9, Surabaya | 031-5552003 | *(null)* |
| Warnet Bintang Net | Jl. Kertajaya No. 33, Surabaya | 0812-5552004 | *(null)* |
| Kantor Notaris Hartono | Jl. Basuki Rahmat No. 5, Surabaya | *(null)* | admin@hartono-contoh.co.id |

- Idempotent berdasarkan `name`. Insert + log `master_logs` (`entity_type = customer`) dalam satu transaksi.

---

## 3. Seeder Produk & Stok

### 3.1 `ProductSeeder` → `products`, `stock_balances`, `stock_movements`, `master_logs`

Daftar 16 produk (harga dalam Rupiah):

| Kode | Nama | Satuan | Harga beli | Harga jual | Kategori | Min | Max | Stok awal | Catatan di kode |
|---|---|---|---|---|---|---|---|---|---|
| CPU-001 | Intel Core i5-12400F | PCS | 1.700.000 | 1.950.000 | Processor | 2 | 20 | 1 | below min |
| CPU-002 | AMD Ryzen 5 5600 | PCS | 1.650.000 | 1.900.000 | Processor | 2 | 20 | 8 | |
| MB-001 | ASUS PRIME B660M-K D4 | PCS | 1.500.000 | 1.750.000 | Motherboard | 2 | 20 | 18 | near max |
| MB-002 | MSI B550M PRO-VDH WiFi | PCS | 1.450.000 | 1.700.000 | Motherboard | 2 | 20 | 12 | |
| RAM-001 | Kingston Fury Beast DDR4 8GB 3200 | PCS | 350.000 | 420.000 | Memory (RAM) | 5 | 50 | 40 | near max |
| RAM-002 | Corsair Vengeance DDR4 16GB 3200 | PCS | 700.000 | 820.000 | Memory (RAM) | 5 | 50 | 20 | |
| STG-001 | WD Blue SN570 NVMe 500GB | PCS | 600.000 | 720.000 | Storage | 5 | 50 | 3 | below min |
| STG-002 | Samsung 980 NVMe 1TB | PCS | 1.100.000 | 1.300.000 | Storage | 5 | 50 | 45 | near max |
| STG-003 | Seagate Barracuda 1TB 7200RPM | PCS | 650.000 | 770.000 | Storage | 5 | 50 | 30 | |
| VGA-001 | ASUS Dual GeForce RTX 3050 8GB | PCS | 3.200.000 | 3.650.000 | VGA Card | 1 | 10 | 10 | FULL |
| PSU-001 | Corsair CV550 550W 80+ Bronze | PCS | 650.000 | 770.000 | Power Supply | 3 | 30 | 15 | |
| CS-001 | Cooler Master MasterBox Q300L | PCS | 550.000 | 650.000 | Casing | 3 | 30 | 8 | |
| MON-001 | LG 24MP400 24 inch IPS | PCS | 1.350.000 | 1.550.000 | Monitor | 3 | 30 | 25 | near max |
| PER-001 | Logitech MK235 Wireless Combo | PCS | 280.000 | 340.000 | Periferal | 3 | 30 | 2 | below min |
| NET-001 | TP-Link Archer C6 AC1200 | PCS | 450.000 | 540.000 | Jaringan | 3 | 30 | 15 | |
| NET-002 | Kabel UTP Cat6 305m | **BOX** | 1.400.000 | 1.650.000 | Jaringan | 2 | 20 | 5 | |

Perilaku seeder:
1. **Lookup**: memuat peta `units` (berdasarkan `code`) dan `categories` (berdasarkan `name`, membawa `id` + `code`).
2. **Validasi**: jika satuan atau kategori tidak ditemukan, produk di-`SKIP` dengan pesan. Jika kode produk tidak berawalan `{kode kategori}-` (mis. `CPU-`), melempar `RuntimeException` (aturan sama dengan kode otomatis di aplikasi).
3. **Idempotent**: dilewati jika `lower(code)` sudah ada.
4. **Satu transaksi per produk**:
   - `INSERT INTO products ... RETURNING id` (`created_at`/`updated_at` = waktu saat seeder dijalankan).
   - Log `master_logs` (`entity_type = product`, label `"{code} - {name}"`, new_values berisi code, name, unit_id, harga, category_id, min/max stock).
   - Buat `stock_balances` dengan `quantity = 0` (`ON CONFLICT DO NOTHING`).
   - Jika `stok awal > 0`: insert `stock_movements` (`movement_type = masuk`, `reference_type = INITIAL_STOCK`, `reference_id = product_id`, `reference_number = STOK-AWAL`, notes `Stok awal`, pembuat = admin), lalu naikkan saldo.
5. **Prinsip**: saldo selalu dimulai dari 0 lalu dinaikkan lewat `stock_movements`, sehingga saldo (menu Inventory) = total movement (Laporan Stok).
6. Tanggal stok awal: `2026-11-01 08:00:00+07` (konstanta `INITIAL_STOCK_DATE`), sengaja lebih awal dari transaksi pertama (PO-202611-0001 = 2026-11-02).

### 3.2 `StockBalanceSeeder` → `stock_balances`

Satu query: `INSERT INTO stock_balances (product_id, quantity) SELECT id, 0 FROM products ON CONFLICT DO NOTHING`. Fungsinya sebagai pengaman agar setiap produk punya baris saldo; idempotent. Pada alur normal baris tersebut sudah dibuat `ProductSeeder`, jadi seeder ini hanya berefek untuk produk yang dibuat dengan cara lain.

---

## 4. Seeder Transaksi (Data Contoh)

### 4.1 `PurchaseOrderSeeder` → `purchase_orders`, `purchase_order_items`

| No. PO | Tanggal | Supplier | Status | Dibuat | Disetujui | Total |
|---|---|---|---|---|---|---|
| PO-202611-0001 | 2026-11-02 | PT Synnex Metrodata Indonesia | Approved | purchasing | manajer (14:00 hari yang sama) | 78.000.000 |
| PO-202611-0002 | 2026-11-05 | PT Datascrip Komponen | Approved | purchasing | manajer (14:00 hari yang sama) | 54.000.000 |
| PO-202611-0003 | 2026-11-12 | CV Mega Komputindo | Draft | purchasing | — | 21.500.000 |
| PO-202611-0004 | 2026-11-06 | PT Erajaya Hardware Supply | Dibatalkan | purchasing | — | 13.500.000 |

PO-0004 dibatalkan oleh `purchasing` pada 2026-11-07 dengan alasan *"Supplier kehabisan stok"*.

Item PO:

| No. PO | Produk | Qty | Harga satuan | Subtotal |
|---|---|---|---|---|
| 0001 | CPU-001 | 20 | 1.700.000 | 34.000.000 |
| 0001 | MB-001 | 20 | 1.500.000 | 30.000.000 |
| 0001 | RAM-001 | 40 | 350.000 | 14.000.000 |
| 0002 | STG-001 | 30 | 600.000 | 18.000.000 |
| 0002 | STG-002 | 15 | 1.100.000 | 16.500.000 |
| 0002 | STG-003 | 20 | 650.000 | 13.000.000 |
| 0002 | PSU-001 | 10 | 650.000 | 6.500.000 |
| 0003 | VGA-001 | 5 | 3.200.000 | 16.000.000 |
| 0003 | CS-001 | 10 | 550.000 | 5.500.000 |
| 0004 | MON-001 | 10 | 1.350.000 | 13.500.000 |

Perilaku seeder:
- Idempotent berdasarkan `po_number`; satu transaksi per PO.
- `total_amount` dihitung dari `(qty − cancelled_qty) × harga`; `created_at` = tanggal PO `09:00:00+07`.
- Setiap item bisa membawa elemen ke-4 berupa opsi pembatalan (`cancelled_qty`, `cancel_reason`, `cancelled_by`, `cancelled_at`). **Fitur ini ada di kode tetapi tidak dipakai oleh data contoh mana pun**, sehingga semua `cancelled_qty = 0`.
- Kolom `price_master`, `price_approved_by`, `price_approved_at` tidak diisi (NULL).
- Supplier dicari dari `name`, user dari `username`, produk dari `lower(code)`; jika tidak ada, melempar `RuntimeException`.

### 4.2 `GoodsReceiptSeeder` → `goods_receipts`, `goods_receipt_items`, `stock_movements`, `stock_balances`

| No. GR | Tanggal | PO | Item (produk, qty) | Status |
|---|---|---|---|---|
| GR-202611-0001 | 2026-11-04 | PO-202611-0001 | CPU-001 ×12, MB-001 ×12, RAM-001 ×25 | Aktif |
| GR-202611-0002 | 2026-11-09 | PO-202611-0001 | CPU-001 ×8, MB-001 ×8, RAM-001 ×15 | Aktif |
| GR-202611-0003 | 2026-11-10 | PO-202611-0002 | STG-001 ×20, STG-002 ×10, STG-003 ×20 | Aktif |
| GR-202611-0004 | 2026-11-11 | PO-202611-0002 | PSU-001 ×5 | **Dibatalkan** (2026-11-12) |

- PO-0001 diterima penuh lewat dua kali penerimaan (CPU 20, MB 20, RAM 40).
- PO-0002 baru diterima sebagian (STG-001 20 dari 30, STG-002 10 dari 15; STG-003 20 dari 20; PSU-001 tidak ada penerimaan aktif).
- GR-0004 dibatalkan dengan alasan *"Barang rusak saat diterima, dikembalikan ke supplier"*.
- Seluruh GR dibuat oleh user `gudang`, `created_at` = tanggal `10:00:00+07`.

Perilaku seeder:
- Idempotent berdasarkan `gr_number`; satu transaksi per GR.
- PO induk harus ada **dan berstatus `Approved`**, kalau tidak melempar `RuntimeException`.
- Setiap item: insert `goods_receipt_items`, lalu `moveStock(... 'masuk', +qty, 'GOODS_RECEIPT' ...)`.
- Untuk GR yang dibatalkan: stok masuk dulu, lalu dibalik dengan **movement pembalik** `keluar` (−qty) bertipe `GOODS_RECEIPT_CANCEL` pada tanggal pembatalan. Movement asli tidak dihapus, sehingga jejak audit tetap utuh.
- Helper `moveStock()`: memastikan baris `stock_balances` ada, insert `stock_movements`, lalu `UPDATE stock_balances SET quantity = quantity + change`. Keduanya selalu berpasangan.

### 4.3 `SalesOrderSeeder` → `sales_orders`, `sales_order_items`

| No. SO | Tanggal | Customer | Status seed | Total |
|---|---|---|---|---|
| SO-202611-0001 | 2026-11-13 | Toko Komputer Maju Jaya | Open | 22.700.000 |
| SO-202611-0002 | 2026-11-15 | CV Cipta Solusi Digital | Open | 19.860.000 |
| SO-202611-0003 | 2026-11-18 | PT Mitra Sekolah Teknologi | Open | 27.900.000 |
| SO-202611-0004 | 2026-11-19 | Warnet Bintang Net | Dibatalkan | 3.080.000 |

SO-0004 dibatalkan oleh `sales` pada 2026-11-20 dengan alasan *"Pelanggan membatalkan pesanan"*.

Item SO:

| No. SO | Produk | Qty | Harga satuan | Subtotal |
|---|---|---|---|---|
| 0001 | CPU-001 | 5 | 1.950.000 | 9.750.000 |
| 0001 | MB-001 | 5 | 1.750.000 | 8.750.000 |
| 0001 | RAM-001 | 10 | 420.000 | 4.200.000 |
| 0002 | STG-001 | 10 | 720.000 | 7.200.000 |
| 0002 | STG-002 | 5 | 1.300.000 | 6.500.000 |
| 0002 | STG-003 | 8 | 770.000 | 6.160.000 |
| 0003 | CPU-001 | 10 | 1.950.000 | 19.500.000 |
| 0003 | RAM-001 | 20 | 420.000 | 8.400.000 |
| 0004 | STG-003 | 4 | 770.000 | 3.080.000 |

- Harga jual yang dipakai sama dengan `selling_price` master produk.
- Pembuat semua SO = user `sales`; `created_at` = tanggal SO `09:00:00+07`.
- Idempotent berdasarkan `so_number`; satu transaksi per SO. `price_master` dan `price_approved_*` tidak diisi.

### 4.4 `DeliverySeeder` → `deliveries`, `delivery_items`, `stock_movements`, `stock_balances`, `sales_orders`

| No. DL | Tanggal | SO | Item (produk, qty) | Status |
|---|---|---|---|---|
| DL-202611-0001 | 2026-11-14 | SO-202611-0001 | CPU-001 ×3, MB-001 ×3, RAM-001 ×6 | Aktif |
| DL-202611-0002 | 2026-11-16 | SO-202611-0001 | CPU-001 ×2, MB-001 ×2, RAM-001 ×4 | Aktif |
| DL-202611-0003 | 2026-11-17 | SO-202611-0002 | STG-001 ×6, STG-002 ×5 | Aktif |
| DL-202611-0004 | 2026-11-18 | SO-202611-0002 | STG-003 ×8 | **Dibatalkan** (2026-11-19) |

- SO-0001 terkirim penuh lewat dua kali pengiriman.
- SO-0002 baru terkirim sebagian (STG-001 6 dari 10, STG-002 5 dari 5, STG-003 belum ada pengiriman aktif).
- DL-0004 dibatalkan dengan alasan *"Alamat pengiriman salah, barang dikembalikan ke gudang"*.
- Dibuat oleh user `gudang`, `created_at` = tanggal `10:00:00+07`.

Perilaku seeder:
- Idempotent berdasarkan `delivery_number`; satu transaksi per delivery.
- SO harus ada; jika tidak melempar `RuntimeException`. Pengecekan status `Open` sengaja dihapus (komentar di kode) karena SO bisa sudah `Selesai` dari iterasi sebelumnya.
- Setiap item: insert `delivery_items`, lalu `moveStock(... 'keluar', −qty, 'DELIVERY' ...)`. Constraint `chk_stock_balances_qty_nonneg` akan menolak bila stok tidak cukup.
- Untuk delivery yang dibatalkan: ditambah movement pembalik `masuk` (+qty) bertipe `DELIVERY_CANCEL` pada tanggal pembatalan.
- **Blok akhir (auto-Selesai)**: setelah semua delivery diproses, satu `UPDATE` mengubah status SO `Open` menjadi `Selesai` jika setiap item SO sudah terkirim penuh, dihitung dari delivery dengan status `Aktif` saja. Hasil: **SO-202611-0001 menjadi `Selesai`**; SO-0002 dan SO-0003 tetap `Open`; SO-0004 tetap `Dibatalkan`.

---

## 5. Verifikasi Otomatis di `DatabaseSeeder`

| Method | Fungsi | Output |
|---|---|---|
| `verifyStockSync()` | Membandingkan `stock_balances.quantity` dengan `SUM(stock_movements.quantity_change)` per produk | `OK: stok di stock_balances sinkron dengan stock_movements.` atau daftar produk yang tidak sinkron |
| `verifyMasterLogs()` | Memastikan setiap baris di `units`, `categories`, `products`, `suppliers`, `customers` punya log `create` di `master_logs` | `OK: semua data master punya log 'create' di master_logs.` atau jumlah baris tanpa log per tabel |

---

## 6. Hasil Akhir Setelah Seeding

### 6.1 Pergerakan & saldo stok per produk

Saldo = stok awal + penerimaan (GR aktif) − pengiriman (DL aktif). Pembatalan GR/DL tidak mengubah saldo akhir karena dibalik oleh movement pembalik.

| Produk | Stok awal | + GR | − DL | **Saldo akhir** | Min | Max | Posisi |
|---|---|---|---|---|---|---|---|
| CPU-001 | 1 | 20 | 5 | **16** | 2 | 20 | Normal |
| CPU-002 | 8 | 0 | 0 | **8** | 2 | 20 | Normal |
| MB-001 | 18 | 20 | 5 | **33** | 2 | 20 | **Di atas max** |
| MB-002 | 12 | 0 | 0 | **12** | 2 | 20 | Normal |
| RAM-001 | 40 | 40 | 10 | **70** | 5 | 50 | **Di atas max** |
| RAM-002 | 20 | 0 | 0 | **20** | 5 | 50 | Normal |
| STG-001 | 3 | 20 | 6 | **17** | 5 | 50 | Normal |
| STG-002 | 45 | 10 | 5 | **50** | 5 | 50 | Tepat di max |
| STG-003 | 30 | 20 | 0 | **50** | 5 | 50 | Tepat di max |
| VGA-001 | 10 | 0 | 0 | **10** | 1 | 10 | Tepat di max |
| PSU-001 | 15 | 0 | 0 | **15** | 3 | 30 | Normal |
| CS-001 | 8 | 0 | 0 | **8** | 3 | 30 | Normal |
| MON-001 | 25 | 0 | 0 | **25** | 3 | 30 | Normal |
| PER-001 | 2 | 0 | 0 | **2** | 3 | 30 | **Di bawah min** |
| NET-001 | 15 | 0 | 0 | **15** | 3 | 30 | Normal |
| NET-002 | 5 | 0 | 0 | **5** | 2 | 20 | Normal |

Angka-angka ini hasil perhitungan manual dari data seeder; jalankan `verifyStockSync()` / cek langsung di database untuk memastikan.

### 6.2 Jumlah baris yang dihasilkan

| Tabel | Jumlah baris |
|---|---|
| `roles` | 5 |
| `users` | 5 |
| `categories` | 10 |
| `units` | 5 |
| `products` | 16 |
| `suppliers` | 5 |
| `customers` | 5 |
| `master_logs` | 41 (5 unit + 10 kategori + 16 produk + 5 supplier + 5 customer) |
| `purchase_orders` / `purchase_order_items` | 4 / 10 |
| `goods_receipts` / `goods_receipt_items` | 4 / 10 |
| `sales_orders` / `sales_order_items` | 4 / 9 |
| `deliveries` / `delivery_items` | 4 / 9 |
| `stock_balances` | 16 |
| `stock_movements` | 37 (16 stok awal + 11 dari GR + 10 dari delivery) |

### 6.3 Linimasa data contoh

| Tanggal | Kejadian |
|---|---|
| 2026-11-01 | Stok awal semua produk |
| 2026-11-02 | PO-0001 dibuat dan disetujui |
| 2026-11-04 | GR-0001 (PO-0001) |
| 2026-11-05 | PO-0002 dibuat dan disetujui |
| 2026-11-06 / 07 | PO-0004 dibuat / dibatalkan |
| 2026-11-09 | GR-0002 (PO-0001 lunas diterima) |
| 2026-11-10 | GR-0003 (PO-0002 sebagian) |
| 2026-11-11 / 12 | GR-0004 diterima / dibatalkan; PO-0003 (Draft) dibuat 11-12 |
| 2026-11-13 | SO-0001 dibuat |
| 2026-11-14 | DL-0001 |
| 2026-11-15 | SO-0002 dibuat |
| 2026-11-16 | DL-0002 (SO-0001 selesai dikirim) |
| 2026-11-17 | DL-0003 |
| 2026-11-18 | SO-0003 dibuat; DL-0004 dibuat |
| 2026-11-19 | DL-0004 dibatalkan; SO-0004 dibuat |
| 2026-11-20 | SO-0004 dibatalkan |

### 6.4 Skenario yang tercakup data contoh

| Skenario | Data yang mewakili |
|---|---|
| PO disetujui & diterima penuh (2 kali penerimaan) | PO-0001 |
| PO disetujui & diterima sebagian | PO-0002 |
| PO masih Draft | PO-0003 |
| PO dibatalkan | PO-0004 |
| GR dibatalkan (stok dibalik) | GR-0004 |
| SO terkirim penuh → otomatis `Selesai` | SO-0001 |
| SO terkirim sebagian | SO-0002 |
| SO belum ada pengiriman | SO-0003 |
| SO dibatalkan | SO-0004 |
| Delivery dibatalkan (stok dibalik) | DL-0004 |
| Stok di bawah min / di atas max / tepat max | PER-001 / MB-001, RAM-001 / STG-002, STG-003, VGA-001 |
| Supplier & customer dengan kontak opsional kosong | CV Mega Komputindo, UD Sumber Jaya Teknik, dll. |

---

## 7. Catatan & Hal yang Perlu Diperhatikan

1. **Password bawaan diawali spasi**: nilai default di `UserSeeder` adalah `' Password123!'` (ada spasi di depan). Jika memang tidak disengaja, login dengan `Password123!` akan gagal. Cek juga apakah aplikasi melakukan `trim()` pada input password.
2. **Semua user berbagi satu password awal** dan username identik dengan kode role. Aman untuk development, tetapi wajib diganti di staging/produksi (lewat `seed.defaultPassword` di `.env`, lalu ubah setelah login pertama).
3. **Komentar sisa di `DeliverySeeder`**: ada penanda `// ─── TAMBAHKAN BLOK INI ───` dan komentar tentang menghapus pengecekan `'Open'`. Sebaiknya dirapikan menjadi komentar yang menjelaskan alasan.
4. **Exception di dalam transaksi**: seeder GR/Delivery/PO melempar `RuntimeException` setelah `transStart()` tanpa `transRollback()` eksplisit. Jika terjadi, transaksi bisa tertinggal terbuka dan data sebagian tidak ter-rollback rapi. Pertimbangkan `try/catch` dengan `transRollback()` atau melakukan validasi sebelum `transStart()`.
5. **Saldo di atas `max_stock`**: setelah seeding, MB-001 (33 > 20) dan RAM-001 (70 > 50) melebihi stok maksimum. Database tidak membatasi hal ini (hanya `max_stock >= min_stock`), jadi ini murni data contoh; bagus untuk menguji peringatan stok berlebih, tetapi mungkin tidak disengaja.
6. **Status SO di seeder vs hasil akhir**: `SalesOrderSeeder` mengisi semua SO aktif sebagai `Open`, lalu `DeliverySeeder` menaikkan SO-0001 ke `Selesai`. Menjalankan `SalesOrderSeeder` saja tidak akan menghasilkan status `Selesai`.
7. **Ketergantungan pada `DeliverySeeder` untuk status**: logika "SO selesai" hanya ada di blok akhir seeder ini; pastikan aplikasi punya logika yang setara saat pengiriman dibuat lewat UI.
8. **`StockBalanceSeeder` redundan pada alur normal**: `ProductSeeder` sudah membuat `stock_balances` dan `moveStock()` juga memastikan baris saldo ada. Seeder ini tetap berguna sebagai pengaman.
9. **Fitur pembatalan item PO tidak terpakai**: struktur pembatalan per item (`cancelled_qty`, dst.) ada di kode seeder, tetapi tidak ada data contoh yang memakainya, sehingga jalur ini belum teruji oleh seed.
10. **`updated_at` pada transaksi**: seeder mengisi `created_at` dengan tanggal historis, tetapi `updated_at` memakai default `now()` (waktu seeding). Akibatnya `updated_at` bisa lebih baru dari `created_at` dan tanggal dokumen.
11. **Nomor PO tidak berurutan dengan tanggal**: PO-0003 bertanggal 2026-11-12 sedangkan PO-0004 bertanggal 2026-11-06. Tidak masalah secara fungsional, hanya catatan jika laporan diurutkan berdasarkan nomor.
12. **Pelaku log seeder**: kelas `MasterLogger` (method `seederUserId()` dan `log()`) tidak ikut diunggah, sehingga detail implementasinya (mis. apakah mengambil user `admin`) tidak tercakup dokumen ini. Dari pemakaian di seeder, signature `log()` adalah `(entityType, entityId, label, action, oldValues, newValues, userId, source)`.
13. **Tanggal ditulis dengan offset `+07`** (WIB) langsung di string. Pastikan timezone koneksi database/aplikasi konsisten agar tanggal tidak bergeser saat dibaca.
14. **Pengisian `users` tidak dicatat di `master_logs`** (wajar karena `users` bukan salah satu `entity_type` master log). Begitu pula tabel transaksi.
