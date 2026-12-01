# Dokumentasi Migrasi Database — Mini ERP (Inventory & Sales)

Dokumen ini merangkum seluruh file migrasi CodeIgniter 4 pada folder `App\Database\Migrations` (18 file, tanggal 2026-11-20) untuk database **PostgreSQL**.

## 1. Ringkasan Umum

| Item | Keterangan |
|---|---|
| Framework | CodeIgniter 4 (`CodeIgniter\Database\Migration`) |
| DBMS | PostgreSQL (memakai `TIMESTAMPTZ`, `JSONB`, `NUMERIC`, functional index, regex CHECK) |
| Jumlah tabel | 18 |
| Namespace | `App\Database\Migrations` |
| `INT` + `auto_increment` | menjadi `SERIAL` |
| `BIGINT` + `auto_increment` | menjadi `BIGSERIAL` |
| Aturan FK | Semua FK memakai `ON UPDATE RESTRICT` dan `ON DELETE RESTRICT` |
| Nullability | Kolom `NOT NULL` kecuali ditandai `'null' => true` |
| Rollback (`down()`) | `dropTable('<nama>', true)` (dengan `IF EXISTS`) |
| Format nomor dokumen | `PO-YYYYMM-0001`, `GR-YYYYMM-0001`, `SO-YYYYMM-0001`, `DL-YYYYMM-0001` |

### Daftar & urutan eksekusi migrasi

| No | File | Tabel |
|---|---|---|
| 01 | `2026-11-20-000001_CreateRolesTable` | `roles` |
| 02 | `2026-11-20-000002_CreateUsersTable` | `users` |
| 03 | `2026-11-20-000003_CreateCategoriesTable` | `categories` |
| 04 | `2026-11-20-000004_CreateUnitsTable` | `units` |
| 05 | `2026-11-20-000005_CreateProductsTable` | `products` |
| 06 | `2026-11-20-000006_CreateSuppliersTable` | `suppliers` |
| 07 | `2026-11-20-000007_CreateCustomersTable` | `customers` |
| 08 | `2026-11-20-000008_CreateMasterLogsTable` | `master_logs` |
| 09 | `2026-11-20-000009_CreatePurchaseOrdersTable` | `purchase_orders` |
| 10 | `2026-11-20-000010_CreatePurchaseOrderItemsTable` | `purchase_order_items` |
| 11 | `2026-11-20-000011_CreateGoodsReceiptsTable` | `goods_receipts` |
| 12 | `2026-11-20-000012_CreateGoodsReceiptItemsTable` | `goods_receipt_items` |
| 13 | `2026-11-20-000013_CreateSalesOrdersTable` | `sales_orders` |
| 14 | `2026-11-20-000014_CreateSalesOrderItemsTable` | `sales_order_items` |
| 15 | `2026-11-20-000015_CreateDeliveriesTable` | `deliveries` |
| 16 | `2026-11-20-000016_CreateDeliveryItemsTable` | `delivery_items` |
| 17 | `2026-11-20-000017_CreateStockBalancesTable` | `stock_balances` |
| 18 | `2026-11-20-000018_CreateStockMovementsTable` | `stock_movements` |

Urutan ini sudah memenuhi dependensi FK (tabel induk dibuat lebih dulu daripada tabel anak).

---

## 2. Diagram Relasi (ERD)

```mermaid
erDiagram
    roles ||--o{ users : "role_id"
    categories ||--o{ products : "category_id"
    units ||--o{ products : "unit_id"
    products ||--|| stock_balances : "product_id (PK=FK)"
    products ||--o{ stock_movements : "product_id"
    products ||--o{ purchase_order_items : "product_id"
    products ||--o{ sales_order_items : "product_id"

    suppliers ||--o{ purchase_orders : "supplier_id"
    purchase_orders ||--o{ purchase_order_items : "purchase_order_id"
    purchase_orders ||--o{ goods_receipts : "purchase_order_id"
    goods_receipts ||--o{ goods_receipt_items : "goods_receipt_id"
    purchase_order_items ||--o{ goods_receipt_items : "purchase_order_item_id"

    customers ||--o{ sales_orders : "customer_id"
    sales_orders ||--o{ sales_order_items : "sales_order_id"
    sales_orders ||--o{ deliveries : "sales_order_id"
    deliveries ||--o{ delivery_items : "delivery_id"
    sales_order_items ||--o{ delivery_items : "sales_order_item_id"

    users ||--o{ master_logs : "changed_by"
    users ||--o{ stock_movements : "created_by"
    users ||--o{ purchase_orders : "created/approved/cancelled_by"
    users ||--o{ sales_orders : "created/cancelled_by"
    users ||--o{ goods_receipts : "created/cancelled_by"
    users ||--o{ deliveries : "created/cancelled_by"
```

---

## 3. Detail Setiap Tabel

### 3.1 `roles` — Peran pengguna
File: `000001_CreateRolesTable`

| Kolom | Tipe | Null | Default | Keterangan |
|---|---|---|---|---|
| `id` | INT (SERIAL) | NO | auto | **PK** |
| `code` | VARCHAR(30) | NO | — | `admin`, `purchasing`, `gudang`, `sales`, `manajer` |
| `name` | VARCHAR(50) | NO | — | Nama peran |

**Constraint / Index**
- PK: `id`
- Unique: `uq_roles_code` (`code`)

---

### 3.2 `users` — Pengguna aplikasi
File: `000002_CreateUsersTable`

| Kolom | Tipe | Null | Default | Keterangan |
|---|---|---|---|---|
| `id` | INT (SERIAL) | NO | auto | **PK** |
| `full_name` | VARCHAR(100) | NO | — | |
| `username` | VARCHAR(50) | NO | — | |
| `password_hash` | VARCHAR(255) | NO | — | |
| `role_id` | INT | NO | — | FK → `roles.id` |
| `is_active` | BOOLEAN | NO | `true` | Penonaktifan akun (pengganti hapus) |
| `failed_login_count` | SMALLINT | NO | `0` | Hitungan gagal login |
| `locked_until` | TIMESTAMPTZ | YES | — | Akun terkunci sampai waktu ini |
| `last_login_at` | TIMESTAMPTZ | YES | — | |
| `created_at` | TIMESTAMPTZ | NO | `now()` | |
| `updated_at` | TIMESTAMPTZ | NO | `now()` | |

**Constraint / Index**
- PK: `id`
- Unique: `uq_users_username` (`username`)
- Index: `idx_users_role_id`, `idx_users_is_active`
- FK: `fk_users_role` (`role_id` → `roles.id`, RESTRICT/RESTRICT)
- CHECK: `chk_users_failed_login` → `failed_login_count >= 0`

---

### 3.3 `categories` — Kategori produk
File: `000003_CreateCategoriesTable`

| Kolom | Tipe | Null | Default | Keterangan |
|---|---|---|---|---|
| `id` | INT (SERIAL) | NO | auto | **PK** |
| `code` | VARCHAR(10) | NO | — | Awalan kode produk, mis. `CPU` |
| `name` | VARCHAR(100) | NO | — | |
| `description` | VARCHAR(255) | NO | — | |
| `created_at` | TIMESTAMPTZ | NO | `now()` | |
| `updated_at` | TIMESTAMPTZ | NO | `now()` | |

**Constraint / Index**
- PK: `id`
- Unique (case-sensitive): `uq_categories_code`, `uq_categories_name`, `uq_categories_description`
- Unique index (case-insensitive, functional):
  - `uq_categories_code_lower` → `lower(code)`
  - `uq_categories_name_lower` → `lower(name)`
  - `uq_categories_description_lower` → `lower(description)`
- CHECK: `chk_categories_code_format` → `code ~ '^[A-Z0-9]+$'` (hanya huruf kapital & angka)

---

### 3.4 `units` — Satuan produk
File: `000004_CreateUnitsTable`

| Kolom | Tipe | Null | Default | Keterangan |
|---|---|---|---|---|
| `id` | INT (SERIAL) | NO | auto | **PK** |
| `code` | VARCHAR(20) | NO | — | |
| `name` | VARCHAR(50) | NO | — | |
| `created_at` | TIMESTAMPTZ | NO | `now()` | |
| `updated_at` | TIMESTAMPTZ | NO | `now()` | |

**Constraint / Index**
- PK: `id`
- Unique: `uq_units_code` (`code`)
- Index (non-unique): `idx_units_name` (`name`)

---

### 3.5 `products` — Master produk
File: `000005_CreateProductsTable`

| Kolom | Tipe | Null | Default | Keterangan |
|---|---|---|---|---|
| `id` | INT (SERIAL) | NO | auto | **PK** |
| `code` | VARCHAR(30) | NO | — | |
| `name` | VARCHAR(150) | NO | — | |
| `unit_id` | INT | NO | — | FK → `units.id` |
| `purchase_price` | NUMERIC(15,2) | NO | `0` | Harga beli master |
| `selling_price` | NUMERIC(15,2) | NO | `0` | Harga jual master |
| `category_id` | INT | NO | — | FK → `categories.id` |
| `min_stock` | INT | NO | `0` | Stok minimum |
| `max_stock` | INT | YES | — | Stok maksimum (opsional) |
| `created_at` | TIMESTAMPTZ | NO | `now()` | |
| `updated_at` | TIMESTAMPTZ | NO | `now()` | |

**Constraint / Index**
- PK: `id`
- Unique: `uq_products_code` (`code`)
- Unique index (case-insensitive): `uq_products_code_lower` → `lower(code)`
- Index: `idx_products_category_id`, `idx_products_unit_id`, `idx_products_name`
- FK: `fk_products_category` (→ `categories.id`), `fk_products_unit` (→ `units.id`), keduanya RESTRICT/RESTRICT
- CHECK:
  - `chk_products_purchase_price` → `purchase_price >= 0`
  - `chk_products_selling_price` → `selling_price >= 0`
  - `chk_products_min_stock` → `min_stock >= 0`
  - `chk_products_max_stock` → `max_stock IS NULL OR max_stock >= min_stock`

---

### 3.6 `suppliers` — Pemasok
File: `000006_CreateSuppliersTable`

| Kolom | Tipe | Null | Default | Keterangan |
|---|---|---|---|---|
| `id` | INT (SERIAL) | NO | auto | **PK** |
| `name` | VARCHAR(150) | NO | — | |
| `address` | TEXT | YES | — | |
| `phone` | VARCHAR(20) | YES | — | Opsional (VR-23) |
| `email` | VARCHAR(100) | YES | — | Opsional (VR-24) |
| `created_at` | TIMESTAMPTZ | NO | `now()` | |
| `updated_at` | TIMESTAMPTZ | NO | `now()` | |

**Constraint / Index**
- PK: `id`
- Index: `idx_suppliers_name` (`name`)

---

### 3.7 `customers` — Pelanggan
File: `000007_CreateCustomersTable`

| Kolom | Tipe | Null | Default | Keterangan |
|---|---|---|---|---|
| `id` | INT (SERIAL) | NO | auto | **PK** |
| `name` | VARCHAR(150) | NO | — | |
| `address` | TEXT | YES | — | |
| `phone` | VARCHAR(20) | YES | — | Opsional (VR-23) |
| `email` | VARCHAR(100) | YES | — | Opsional (VR-24) |
| `created_at` | TIMESTAMPTZ | NO | `now()` | |
| `updated_at` | TIMESTAMPTZ | NO | `now()` | |

**Constraint / Index**
- PK: `id`
- Index: `idx_customers_name` (`name`)

---

### 3.8 `master_logs` — Audit log data master
File: `000008_CreateMasterLogsTable`

| Kolom | Tipe | Null | Default | Keterangan |
|---|---|---|---|---|
| `id` | BIGINT (BIGSERIAL) | NO | auto | **PK** |
| `entity_type` | VARCHAR(30) | NO | — | `unit`, `category`, `product`, `supplier`, `customer` |
| `entity_id` | INT | NO | — | **Bukan FK**: log tetap ada walau data dihapus |
| `entity_label` | VARCHAR(150) | NO | — | Snapshot kode/nama saat kejadian |
| `action` | VARCHAR(10) | NO | — | `create` \| `update` \| `delete` |
| `old_values` | JSONB | YES | — | `NULL` saat create |
| `new_values` | JSONB | YES | — | `NULL` saat delete |
| `source` | VARCHAR(20) | NO | `'app'` | `app` \| `seeder` |
| `changed_by` | INT | NO | — | FK → `users.id` |
| `created_at` | TIMESTAMPTZ | NO | `now()` | |

**Constraint / Index**
- PK: `id`
- Index: `idx_master_logs_entity` (`entity_type`, `entity_id`) — riwayat satu data; `idx_master_logs_changed_by`; `idx_master_logs_created_at`
- FK: `fk_master_logs_user` (`changed_by` → `users.id`, RESTRICT/RESTRICT). User yang pernah mengubah data tidak boleh dihapus; gunakan `is_active` untuk menonaktifkan.
- CHECK:
  - `chk_master_logs_action` → `action IN ('create','update','delete')`
  - `chk_master_logs_values` → isi old/new wajib sesuai aksi:

| `action` | `old_values` | `new_values` |
|---|---|---|
| create | NULL | NOT NULL |
| update | NOT NULL | NOT NULL |
| delete | NOT NULL | NULL |

---

### 3.9 `purchase_orders` — Header Purchase Order
File: `000009_CreatePurchaseOrdersTable`

| Kolom | Tipe | Null | Default | Keterangan |
|---|---|---|---|---|
| `id` | INT (SERIAL) | NO | auto | **PK** |
| `po_number` | VARCHAR(20) | NO | — | Format `PO-YYYYMM-0001` |
| `po_date` | DATE | NO | `CURRENT_DATE` | |
| `supplier_id` | INT | NO | — | FK → `suppliers.id` |
| `status` | VARCHAR(15) | NO | `'Draft'` | `Draft` \| `Approved` \| `Dibatalkan` |
| `total_amount` | NUMERIC(15,2) | NO | `0` | |
| `created_by` | INT | NO | — | FK → `users.id` |
| `created_at` | TIMESTAMPTZ | NO | `now()` | |
| `approved_by` | INT | YES | — | FK → `users.id` |
| `approved_at` | TIMESTAMPTZ | YES | — | |
| `cancelled_by` | INT | YES | — | FK → `users.id` |
| `cancelled_at` | TIMESTAMPTZ | YES | — | |
| `cancel_reason` | TEXT | YES | — | |
| `updated_at` | TIMESTAMPTZ | NO | `now()` | |

**Constraint / Index**
- PK: `id`
- Unique: `uq_purchase_orders_po_number`
- Index: `idx_po_po_date`, `idx_po_status`, `idx_po_supplier_id`
- FK (semua RESTRICT/RESTRICT): `fk_po_supplier`, `fk_po_created_by`, `fk_po_approved_by`, `fk_po_cancelled_by`
- CHECK:
  - `chk_po_status` → status ∈ (`Draft`,`Approved`,`Dibatalkan`)
  - `chk_po_total` → `total_amount >= 0`
  - `chk_po_approval` → jika `Approved`, maka `approved_by` dan `approved_at` wajib terisi
  - `chk_po_cancel` → jika `Dibatalkan`, maka `cancelled_by`, `cancelled_at`, `cancel_reason` wajib terisi

---

### 3.10 `purchase_order_items` — Detail PO
File: `000010_CreatePurchaseOrderItemsTable`

| Kolom | Tipe | Null | Default | Keterangan |
|---|---|---|---|---|
| `id` | INT (SERIAL) | NO | auto | **PK** |
| `purchase_order_id` | INT | NO | — | FK → `purchase_orders.id` |
| `product_id` | INT | NO | — | FK → `products.id` |
| `quantity` | INT | NO | — | |
| `cancelled_qty` | INT | NO | `0` | Qty yang dibatalkan |
| `unit_price` | NUMERIC(15,2) | NO | — | Harga yang dipakai pada PO |
| `price_master` | NUMERIC(15,2) | YES | — | Snapshot harga master |
| `price_approved_by` | INT | YES | — | FK → `users.id` |
| `price_approved_at` | TIMESTAMPTZ | YES | — | |
| `subtotal` | NUMERIC(15,2) | NO | — | |
| `cancel_reason` | TEXT | YES | — | |
| `cancelled_by` | INT | YES | — | FK → `users.id` |
| `cancelled_at` | TIMESTAMPTZ | YES | — | |

**Constraint / Index**
- PK: `id`
- Unique: `uq_po_items_po_product` (`purchase_order_id`, `product_id`) — satu produk hanya sekali per PO
- Index: `idx_po_items_product_id`
- FK (semua RESTRICT/RESTRICT): `fk_po_items_po`, `fk_po_items_product`, `fk_po_items_cancelled_by`, `fk_po_items_price_approved_by`
- CHECK:
  - `chk_po_items_qty` → `quantity > 0`
  - `chk_po_items_cancelled_qty` → `cancelled_qty >= 0 AND cancelled_qty <= quantity`
  - `chk_po_items_price` → `unit_price >= 0`
  - `chk_po_items_subtotal` → `subtotal >= 0`
  - `chk_po_items_cancel_meta` → jika `cancelled_qty > 0`, maka `cancelled_by`, `cancelled_at`, `cancel_reason` wajib terisi

---

### 3.11 `goods_receipts` — Header Penerimaan Barang
File: `000011_CreateGoodsReceiptsTable`

| Kolom | Tipe | Null | Default | Keterangan |
|---|---|---|---|---|
| `id` | INT (SERIAL) | NO | auto | **PK** |
| `gr_number` | VARCHAR(20) | NO | — | Format `GR-YYYYMM-0001` |
| `purchase_order_id` | INT | NO | — | FK → `purchase_orders.id` |
| `receipt_date` | DATE | NO | `CURRENT_DATE` | |
| `status` | VARCHAR(15) | NO | `'Aktif'` | `Aktif` \| `Dibatalkan` |
| `created_by` | INT | NO | — | FK → `users.id` |
| `created_at` | TIMESTAMPTZ | NO | `now()` | |
| `cancelled_by` | INT | YES | — | FK → `users.id` |
| `cancelled_at` | TIMESTAMPTZ | YES | — | |
| `cancel_reason` | TEXT | YES | — | |
| `updated_at` | TIMESTAMPTZ | NO | `now()` | |

**Constraint / Index**
- PK: `id`
- Unique: `uq_goods_receipts_gr_number`
- Index: `idx_gr_purchase_order_id`, `idx_gr_receipt_date`, `idx_gr_status`
- FK (RESTRICT/RESTRICT): `fk_gr_po`, `fk_gr_created_by`, `fk_gr_cancelled_by`
- CHECK:
  - `chk_gr_status` → status ∈ (`Aktif`,`Dibatalkan`)
  - `chk_gr_cancel` → jika `Dibatalkan`, maka `cancelled_by`, `cancelled_at`, `cancel_reason` wajib terisi

---

### 3.12 `goods_receipt_items` — Detail Penerimaan Barang
File: `000012_CreateGoodsReceiptItemsTable`

| Kolom | Tipe | Null | Default | Keterangan |
|---|---|---|---|---|
| `id` | INT (SERIAL) | NO | auto | **PK** |
| `goods_receipt_id` | INT | NO | — | FK → `goods_receipts.id` |
| `purchase_order_item_id` | INT | NO | — | FK → `purchase_order_items.id` |
| `quantity_received` | INT | NO | — | |

**Constraint / Index**
- PK: `id`
- Unique: `uq_gr_items_gr_poitem` (`goods_receipt_id`, `purchase_order_item_id`)
- Index: `idx_gr_items_po_item_id`
- FK (RESTRICT/RESTRICT): `fk_gr_items_gr`, `fk_gr_items_po_item`
- CHECK: `chk_gr_items_qty` → `quantity_received > 0`

---

### 3.13 `sales_orders` — Header Sales Order
File: `000013_CreateSalesOrdersTable`

| Kolom | Tipe | Null | Default | Keterangan |
|---|---|---|---|---|
| `id` | INT (SERIAL) | NO | auto | **PK** |
| `so_number` | VARCHAR(20) | NO | — | Format `SO-YYYYMM-0001` |
| `so_date` | DATE | NO | `CURRENT_DATE` | |
| `customer_id` | INT | NO | — | FK → `customers.id` |
| `status` | VARCHAR(15) | NO | `'Open'` | `Open` \| `Dibatalkan` \| `Selesai` (lihat catatan) |
| `total_amount` | NUMERIC(15,2) | NO | `0` | |
| `created_by` | INT | NO | — | FK → `users.id` |
| `created_at` | TIMESTAMPTZ | NO | `now()` | |
| `cancelled_by` | INT | YES | — | FK → `users.id` |
| `cancelled_at` | TIMESTAMPTZ | YES | — | |
| `cancel_reason` | TEXT | YES | — | |
| `updated_at` | TIMESTAMPTZ | NO | `now()` | |

**Constraint / Index**
- PK: `id`
- Unique: `uq_sales_orders_so_number`
- Index: `idx_so_so_date`, `idx_so_status`, `idx_so_customer_id`
- FK (RESTRICT/RESTRICT): `fk_so_customer`, `fk_so_created_by`, `fk_so_cancelled_by`
- CHECK:
  - `chk_so_status` → status ∈ (`Open`,`Dibatalkan`,`Selesai`)
  - `chk_so_total` → `total_amount >= 0`
  - `chk_so_cancel` → jika `Dibatalkan`, maka `cancelled_by`, `cancelled_at`, `cancel_reason` wajib terisi

---

### 3.14 `sales_order_items` — Detail Sales Order
File: `000014_CreateSalesOrderItemsTable`

| Kolom | Tipe | Null | Default | Keterangan |
|---|---|---|---|---|
| `id` | INT (SERIAL) | NO | auto | **PK** |
| `sales_order_id` | INT | NO | — | FK → `sales_orders.id` |
| `product_id` | INT | NO | — | FK → `products.id` |
| `quantity` | INT | NO | — | |
| `unit_price` | NUMERIC(15,2) | NO | — | |
| `price_master` | NUMERIC(15,2) | YES | — | Snapshot harga master |
| `price_approved_by` | INT | YES | — | FK → `users.id` |
| `price_approved_at` | TIMESTAMPTZ | YES | — | |
| `subtotal` | NUMERIC(15,2) | NO | — | |

**Constraint / Index**
- PK: `id`
- Unique: `uq_so_items_so_product` (`sales_order_id`, `product_id`)
- Index: `idx_so_items_product_id`
- FK (RESTRICT/RESTRICT): `fk_so_items_so`, `fk_so_items_product`, `fk_so_items_price_approved_by`
- CHECK:
  - `chk_so_items_qty` → `quantity > 0`
  - `chk_so_items_price` → `unit_price >= 0`
  - `chk_so_items_subtotal` → `subtotal >= 0`
  - `chk_so_items_price_meta` → `(price_approved_by IS NULL) = (price_approved_at IS NULL)` (pemberi izin harga & waktunya terisi bersamaan)

---

### 3.15 `deliveries` — Header Pengiriman
File: `000015_CreateDeliveriesTable`

| Kolom | Tipe | Null | Default | Keterangan |
|---|---|---|---|---|
| `id` | INT (SERIAL) | NO | auto | **PK** |
| `delivery_number` | VARCHAR(20) | NO | — | Format `DL-YYYYMM-0001` |
| `sales_order_id` | INT | NO | — | FK → `sales_orders.id` |
| `delivery_date` | DATE | NO | `CURRENT_DATE` | |
| `status` | VARCHAR(15) | NO | `'Aktif'` | `Aktif` \| `Dibatalkan` \| `Terjadwal` (lihat catatan) |
| `created_by` | INT | NO | — | FK → `users.id` |
| `created_at` | TIMESTAMPTZ | NO | `now()` | |
| `cancelled_by` | INT | YES | — | FK → `users.id` |
| `cancelled_at` | TIMESTAMPTZ | YES | — | |
| `cancel_reason` | TEXT | YES | — | |
| `updated_at` | TIMESTAMPTZ | NO | `now()` | |

**Constraint / Index**
- PK: `id`
- Unique: `uq_deliveries_delivery_number`
- Index: `idx_dl_sales_order_id`, `idx_dl_delivery_date`, `idx_dl_status`
- FK (RESTRICT/RESTRICT): `fk_dl_so`, `fk_dl_created_by`, `fk_dl_cancelled_by`
- CHECK:
  - `chk_dl_status` → status ∈ (`Aktif`,`Dibatalkan`,`Terjadwal`)
  - `chk_dl_cancel` → jika `Dibatalkan`, maka `cancelled_by`, `cancelled_at`, `cancel_reason` wajib terisi

---

### 3.16 `delivery_items` — Detail Pengiriman
File: `000016_CreateDeliveryItemsTable`

| Kolom | Tipe | Null | Default | Keterangan |
|---|---|---|---|---|
| `id` | INT (SERIAL) | NO | auto | **PK** |
| `delivery_id` | INT | NO | — | FK → `deliveries.id` |
| `sales_order_item_id` | INT | NO | — | FK → `sales_order_items.id` |
| `quantity_delivered` | INT | NO | — | |

**Constraint / Index**
- PK: `id`
- Unique: `uq_dl_items_dl_soitem` (`delivery_id`, `sales_order_item_id`)
- Index: `idx_dl_items_so_item_id`
- FK (RESTRICT/RESTRICT): `fk_dl_items_dl`, `fk_dl_items_so_item`
- CHECK: `chk_dl_items_qty` → `quantity_delivered > 0`

---

### 3.17 `stock_balances` — Saldo stok per produk
File: `000017_CreateStockBalancesTable`

| Kolom | Tipe | Null | Default | Keterangan |
|---|---|---|---|---|
| `product_id` | INT | NO | — | **PK sekaligus FK** → `products.id` (relasi 1:1, tidak auto increment) |
| `quantity` | INT | NO | `0` | Saldo stok saat ini |
| `updated_at` | TIMESTAMPTZ | NO | `now()` | |

**Constraint / Index**
- PK: `product_id`
- FK: `fk_stock_balances_product` (RESTRICT/RESTRICT)
- CHECK: `chk_stock_balances_qty_nonneg` → `quantity >= 0` (BR-07: pengaman terakhir agar stok tidak pernah negatif)

---

### 3.18 `stock_movements` — Riwayat pergerakan stok (kartu stok)
File: `000018_CreateStockMovementsTable`

| Kolom | Tipe | Null | Default | Keterangan |
|---|---|---|---|---|
| `id` | BIGINT (BIGSERIAL) | NO | auto | **PK** |
| `product_id` | INT | NO | — | FK → `products.id` |
| `movement_type` | VARCHAR(15) | NO | — | `masuk` \| `keluar` \| `penyesuaian` |
| `quantity_change` | INT | NO | — | Bertanda (+/−) |
| `movement_date` | TIMESTAMPTZ | NO | `now()` | |
| `reference_type` | VARCHAR(30) | NO | — | `GOODS_RECEIPT`, `DELIVERY`, dst. |
| `reference_id` | INT | YES | — | Generik, **tanpa FK** (NFR-19) |
| `reference_number` | VARCHAR(20) | YES | — | Nomor dokumen referensi |
| `notes` | VARCHAR(255) | YES | — | |
| `created_by` | INT | NO | — | FK → `users.id` |
| `created_at` | TIMESTAMPTZ | NO | `now()` | |

**Constraint / Index**
- PK: `id`
- Index: `idx_stock_mov_product_date` (`product_id`, `movement_date`); `idx_stock_mov_reference` (`reference_type`, `reference_id`); `idx_stock_mov_date` (`movement_date`)
- FK (RESTRICT/RESTRICT): `fk_stock_mov_product`, `fk_stock_mov_user`
- CHECK:
  - `chk_stock_mov_type` → type ∈ (`masuk`,`keluar`,`penyesuaian`)
  - `chk_stock_mov_nonzero` → `quantity_change <> 0`
  - `chk_stock_mov_masuk` → jika `masuk`, maka `quantity_change > 0`
  - `chk_stock_mov_keluar` → jika `keluar`, maka `quantity_change < 0`

---

## 4. Ringkasan Foreign Key

| Tabel | Kolom | Referensi | Nama FK |
|---|---|---|---|
| `users` | `role_id` | `roles.id` | `fk_users_role` |
| `products` | `category_id` | `categories.id` | `fk_products_category` |
| `products` | `unit_id` | `units.id` | `fk_products_unit` |
| `master_logs` | `changed_by` | `users.id` | `fk_master_logs_user` |
| `purchase_orders` | `supplier_id` | `suppliers.id` | `fk_po_supplier` |
| `purchase_orders` | `created_by` | `users.id` | `fk_po_created_by` |
| `purchase_orders` | `approved_by` | `users.id` | `fk_po_approved_by` |
| `purchase_orders` | `cancelled_by` | `users.id` | `fk_po_cancelled_by` |
| `purchase_order_items` | `purchase_order_id` | `purchase_orders.id` | `fk_po_items_po` |
| `purchase_order_items` | `product_id` | `products.id` | `fk_po_items_product` |
| `purchase_order_items` | `cancelled_by` | `users.id` | `fk_po_items_cancelled_by` |
| `purchase_order_items` | `price_approved_by` | `users.id` | `fk_po_items_price_approved_by` |
| `goods_receipts` | `purchase_order_id` | `purchase_orders.id` | `fk_gr_po` |
| `goods_receipts` | `created_by` | `users.id` | `fk_gr_created_by` |
| `goods_receipts` | `cancelled_by` | `users.id` | `fk_gr_cancelled_by` |
| `goods_receipt_items` | `goods_receipt_id` | `goods_receipts.id` | `fk_gr_items_gr` |
| `goods_receipt_items` | `purchase_order_item_id` | `purchase_order_items.id` | `fk_gr_items_po_item` |
| `sales_orders` | `customer_id` | `customers.id` | `fk_so_customer` |
| `sales_orders` | `created_by` | `users.id` | `fk_so_created_by` |
| `sales_orders` | `cancelled_by` | `users.id` | `fk_so_cancelled_by` |
| `sales_order_items` | `sales_order_id` | `sales_orders.id` | `fk_so_items_so` |
| `sales_order_items` | `product_id` | `products.id` | `fk_so_items_product` |
| `sales_order_items` | `price_approved_by` | `users.id` | `fk_so_items_price_approved_by` |
| `deliveries` | `sales_order_id` | `sales_orders.id` | `fk_dl_so` |
| `deliveries` | `created_by` | `users.id` | `fk_dl_created_by` |
| `deliveries` | `cancelled_by` | `users.id` | `fk_dl_cancelled_by` |
| `delivery_items` | `delivery_id` | `deliveries.id` | `fk_dl_items_dl` |
| `delivery_items` | `sales_order_item_id` | `sales_order_items.id` | `fk_dl_items_so_item` |
| `stock_balances` | `product_id` | `products.id` | `fk_stock_balances_product` |
| `stock_movements` | `product_id` | `products.id` | `fk_stock_mov_product` |
| `stock_movements` | `created_by` | `users.id` | `fk_stock_mov_user` |

Semua FK memakai `ON UPDATE RESTRICT` / `ON DELETE RESTRICT`, jadi data induk yang sudah dipakai tidak bisa dihapus.

---

## 5. Ringkasan Status Dokumen

| Tabel | Nilai status yang diizinkan (CHECK) | Default |
|---|---|---|
| `purchase_orders` | `Draft`, `Approved`, `Dibatalkan` | `Draft` |
| `goods_receipts` | `Aktif`, `Dibatalkan` | `Aktif` |
| `sales_orders` | `Open`, `Dibatalkan`, `Selesai` | `Open` |
| `deliveries` | `Aktif`, `Dibatalkan`, `Terjadwal` | `Aktif` |

---

## 6. Aturan Bisnis yang Tertanam di Database

| Kode | Aturan | Diterapkan oleh |
|---|---|---|
| BR-07 | Stok tidak boleh negatif | `chk_stock_balances_qty_nonneg` |
| VR-23 | Telepon supplier/customer opsional | kolom `phone` nullable |
| VR-24 | Email supplier/customer opsional | kolom `email` nullable |
| NFR-19 | Referensi stock movement bersifat generik (tanpa FK) | `reference_type` + `reference_id` |
| — | Kode kategori hanya huruf kapital & angka | `chk_categories_code_format` |
| — | Kode kategori/nama/deskripsi dan kode produk unik tanpa membedakan huruf besar/kecil | functional index `lower(...)` |
| — | Harga, qty, subtotal tidak boleh negatif / qty item harus > 0 | berbagai CHECK |
| — | `max_stock >= min_stock` bila `max_stock` diisi | `chk_products_max_stock` |
| — | Pembatalan dokumen wajib mencatat siapa, kapan, dan alasan | `chk_po_cancel`, `chk_gr_cancel`, `chk_so_cancel`, `chk_dl_cancel` |
| — | Persetujuan PO wajib mencatat siapa & kapan | `chk_po_approval` |
| — | Satu produk hanya boleh satu baris per PO / SO | unique `(po_id, product_id)` & `(so_id, product_id)` |
| — | Log tidak boleh kehilangan jejak walau data master dihapus | `master_logs.entity_id` tanpa FK |
| — | Isi `old_values`/`new_values` konsisten dengan aksi log | `chk_master_logs_values` |

---

## 7. Catatan & Hal yang Perlu Diperhatikan

Beberapa temuan saat membaca kode migrasi, supaya tidak membingungkan saat dikembangkan lebih lanjut:

1. **Komentar vs CHECK tidak sinkron (`sales_orders.status`)**: komentar kolom hanya menulis `Open | Dibatalkan`, tetapi CHECK mengizinkan juga `Selesai`.
2. **Komentar vs CHECK tidak sinkron (`deliveries.status`)**: komentar menulis `Aktif | Dibatalkan`, tetapi CHECK mengizinkan juga `Terjadwal`.
3. **Unique ganda pada `categories`**: `code`, `name`, `description` punya unique constraint biasa *dan* unique index `lower(...)`. Unique index `lower(...)` sudah mencakup yang biasa, jadi constraint biasa bersifat redundan (menambah ukuran index, tanpa menambah proteksi).
4. **`categories.description` wajib & unik**: kolom ini `NOT NULL` dan `UNIQUE`, artinya dua kategori tidak boleh punya deskripsi sama dan deskripsi tidak boleh kosong/NULL. Pastikan memang itu yang dimaksud.
5. **`users.username` hanya unik case-sensitive**: `Admin` dan `admin` dianggap berbeda. Bila ingin tanpa membedakan huruf, tambahkan unique index `lower(username)` seperti pada `products.code`.
6. **Tabel detail tidak punya `created_at/updated_at`**: `purchase_order_items`, `sales_order_items`, `goods_receipt_items`, `delivery_items` (dan `roles`) tidak memiliki kolom timestamp.
7. **`purchase_order_items` tidak punya CHECK pasangan harga**: berbeda dengan `sales_order_items` (`chk_so_items_price_meta`), kolom `price_approved_by` dan `price_approved_at` di PO items tidak dipaksa terisi bersamaan.
8. **Konsistensi `subtotal` dan `total_amount` tidak dijaga DB**: tidak ada CHECK `subtotal = quantity * unit_price` maupun `total_amount = SUM(subtotal)`; harus dijaga di logika aplikasi/transaksi.
9. **Kuantitas diterima/dikirim tidak dibatasi DB**: tidak ada constraint bahwa total `quantity_received` ≤ `quantity - cancelled_qty` atau total `quantity_delivered` ≤ `quantity`; validasi ada di aplikasi.
10. **Status belum dicek untuk transisi**: CHECK hanya membatasi nilai, bukan alur perpindahan status.
11. **`reference_number` VARCHAR(20)**: cukup untuk format `XX-YYYYMM-0001` (14 karakter), tetapi tetap perlu diperhatikan bila format nomor berubah.
12. **`stock_balances.quantity` dan `stock_movements`**: saldo disimpan terpisah dari riwayat; keduanya harus diperbarui dalam satu transaksi agar tetap konsisten.
13. **Tipe `TIMESTAMPTZ` & `JSONB`** hanya tersedia di PostgreSQL, sehingga migrasi ini tidak portabel ke MySQL tanpa penyesuaian.
