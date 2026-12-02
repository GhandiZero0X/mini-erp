<?php

namespace Config;

use CodeIgniter\Config\BaseConfig;
use Throwable;

/**
 * Konfigurasi autentikasi & hak akses (SRS: NFR-16, NFR-17, NFR-19, Tabel 2.3).
 */
class Auth extends BaseConfig
{
    public int $maxLoginAttempts = 5;
    public int $lockMinutes      = 15;
    public int $sessionTimeout   = 1800;

    private ?array $resolvedPermissions = null;

    public array $messages = [
        'required'  => 'Username dan password wajib diisi.',
        'invalid'   => 'Username atau password salah.',
        'expired'   => 'Masa berlaku akun Anda telah berakhir. Hubungi Admin untuk perpanjangan.',
        'locked'    => 'Akun terkunci sementara karena terlalu banyak percobaan gagal. Hubungi Admin atau coba lagi nanti.',
        'forbidden' => 'Anda tidak memiliki hak akses ke halaman ini.',
        'logout'    => 'Anda telah berhasil keluar.',
        'timeout'   => 'Sesi Anda telah berakhir karena tidak aktif. Silakan login kembali.',
    ];

    public array $userMessages = [
        'name_required'     => 'Nama lengkap wajib diisi.',
        'name_max'          => 'Nama lengkap maksimal 100 karakter.',
        'username_required' => 'Username wajib diisi.',
        'username_taken'    => 'Username sudah digunakan.',
        'username_max'      => 'Username maksimal 50 karakter.',
        'username_format'   => 'Username hanya boleh berisi huruf, angka, titik, garis bawah, dan strip.',
        'password_invalid'  => 'Password wajib diisi dan minimal 8 karakter.',
        'password_max'      => 'Password maksimal 72 karakter.',
        'role_required'     => 'Peran wajib dipilih.',
        'expires_invalid'   => 'Format tanggal masa berlaku tidak valid (YYYY-MM-DD).',
        'expires_past'      => 'Tanggal masa berlaku tidak boleh lebih kecil dari hari ini.',
        'last_admin'        => 'Akun ini tidak dapat dinonaktifkan atau diubah perannya karena sistem harus memiliki minimal satu Admin aktif.',
        'not_found'         => 'Data tidak ditemukan.',
        'save_failed'       => 'Data gagal disimpan. Silakan coba lagi.',
        'created'           => 'Akun pengguna berhasil dibuat.',
        'updated'           => 'Data akun berhasil diperbarui.',
        'activated'         => 'Akun berhasil diaktifkan.',
        'deactivated'       => 'Akun berhasil dinonaktifkan.',
        'password_reset'    => 'Password berhasil direset.',
        'unlocked'          => 'Kunci akun berhasil dibuka.',
    ];

    public array $permissions = [
        // --- Hak Akses Modul ---
        'master_data'     => ['admin' => 'W', 'purchasing' => 'R', 'sales' => 'R'],
        'users'           => ['admin' => 'W'],
        'units'           => ['admin' => 'W'],
        'roles'           => ['admin' => 'W'],
        'purchase_order'  => ['purchasing' => 'W', 'gudang' => 'R', 'manajer' => 'R'],
        'po_approve'      => ['manajer' => 'W'],
        'goods_receipt'   => ['gudang' => 'W'],
        'sales_order'     => ['gudang' => 'R', 'sales' => 'W'],
        'delivery'        => ['gudang' => 'W'],
        'po_cancel'       => ['purchasing' => 'W'],
        'gr_cancel'       => ['gudang' => 'W'],
        'so_cancel'       => ['sales' => 'W'],
        'dl_cancel'       => ['gudang' => 'W'],
        'stock'           => ['admin' => 'R', 'gudang' => 'R', 'sales' => 'R', 'manajer' => 'R'],
        'stock_movement'  => ['admin' => 'R', 'gudang' => 'R', 'manajer' => 'R'],
        'report_purchase' => ['admin' => 'R', 'purchasing' => 'R', 'manajer' => 'R'],
        'report_sales'    => ['admin' => 'R', 'sales' => 'R', 'manajer' => 'R'],
        'report_stock'    => ['admin' => 'R', 'gudang' => 'R', 'sales' => 'R', 'manajer' => 'R'],
        'report_top'      => ['admin' => 'R', 'manajer' => 'R'],
        'master_log'      => ['admin' => 'R'],

        // --- Widget Dashboard (Beranda) ---
        'dash_kpi_sales'     => ['admin' => 'R', 'sales' => 'R', 'manajer' => 'R'],
        'dash_kpi_purchase'  => ['admin' => 'R', 'purchasing' => 'R', 'manajer' => 'R'],
        'dash_kpi_products'  => ['admin' => 'R', 'manajer' => 'R'],
        'dash_kpi_customers' => ['admin' => 'R', 'sales' => 'R', 'manajer' => 'R'],
        'dash_kpi_suppliers' => ['purchasing' => 'R'],
        'dash_kpi_users'     => ['admin' => 'R'],
        'dash_locked_users'  => ['admin' => 'R'],
        'dash_top_products'  => ['admin' => 'R', 'manajer' => 'R'],

        'dash_approve'       => ['manajer' => 'R'],
        'dash_rep_purchase'  => ['purchasing' => 'R', 'manajer' => 'R'],
        'dash_rep_sales'     => ['sales' => 'R', 'manajer' => 'R'],
        'dash_rep_stock'     => ['manajer' => 'R'],

        'dash_pu_draft'      => ['purchasing' => 'R'],
        'dash_pu_receipt'    => ['purchasing' => 'R'],
        'dash_pu_stock'      => ['purchasing' => 'R'],
        'dash_pu_supplier'   => ['purchasing' => 'R'],

        'dash_sl_delivery'   => ['sales' => 'R'],
        'dash_sl_stock'      => ['sales' => 'R'],
        'dash_sl_customer'   => ['sales' => 'R'],

        'dash_wh_receipt'    => ['gudang' => 'R'],
        'dash_wh_delivery'   => ['gudang' => 'R'],
        'dash_wh_stock'      => ['gudang' => 'R'],
        'dash_wh_move'       => ['gudang' => 'R'],
    ];

    public array $featureCatalog = [
        'Master Data' => [
            'master_data' => [
                'label'  => 'Kategori, Produk, Supplier & Customer',
                'desc'   => 'Akses daftar (Lihat) serta tambah, ubah, dan hapus data master utama (Kelola).',
                'levels' => ['R', 'W'],
            ],
            'units' => [
                'label'  => 'Satuan Produk',
                'desc'   => 'Akses daftar satuan produk (Lihat) serta tambah, ubah, dan hapus satuan (Kelola).',
                'levels' => ['R', 'W'],
            ],
            'roles' => [
                'label'  => 'Role & Hak Akses',
                'desc'   => 'Mengelola peran pengguna dan mengatur matriks izin setiap role.',
                'levels' => ['W'],
            ],
        ],
        'Administrasi' => [
            'users' => [
                'label'  => 'Akun Pengguna',
                'desc'   => 'Membuat akun baru, mengubah peran, reset password, dan membuka kunci akun.',
                'levels' => ['W'],
            ],
            'master_log' => [
                'label'  => 'History Data Master',
                'desc'   => 'Melihat log audit perubahan data master dan hak akses.',
                'levels' => ['R'],
            ],
        ],
        'Purchasing' => [
            'purchase_order' => [
                'label'  => 'Purchase Order (PO)',
                'desc'   => 'Melihat daftar & detail PO (Lihat) serta membuat/mengubah PO Draft (Kelola).',
                'levels' => ['R', 'W'],
            ],
            'po_approve' => [
                'label'  => 'Persetujuan PO & Short-Close Item',
                'desc'   => 'Menyetujui PO Draft menjadi Approved serta membatalkan sisa item PO.',
                'levels' => ['W'],
            ],
            'po_cancel' => [
                'label'  => 'Pembatalan Purchase Order',
                'desc'   => 'Membatalkan dokumen PO secara keseluruhan (selama belum ada GR aktif).',
                'levels' => ['W'],
            ],
            'goods_receipt' => [
                'label'  => 'Goods Receipt (Penerimaan Barang)',
                'desc'   => 'Melihat riwayat penerimaan (Lihat) serta mencatat penerimaan barang baru (Kelola).',
                'levels' => ['R', 'W'],
            ],
            'gr_cancel' => [
                'label'  => 'Pembatalan Goods Receipt',
                'desc'   => 'Membatalkan dokumen penerimaan barang dan mengembalikan saldo stok.',
                'levels' => ['W'],
            ],
        ],
        'Sales' => [
            'sales_order' => [
                'label'  => 'Sales Order (SO)',
                'desc'   => 'Melihat daftar & detail SO (Lihat) serta membuat/mengubah pesanan penjualan (Kelola).',
                'levels' => ['R', 'W'],
            ],
            'so_cancel' => [
                'label'  => 'Pembatalan Sales Order',
                'desc'   => 'Membatalkan pesanan penjualan yang belum dikirim.',
                'levels' => ['W'],
            ],
            'delivery' => [
                'label'  => 'Delivery (Pengeluaran Barang)',
                'desc'   => 'Melihat riwayat pengiriman (Lihat) serta mencatat pengeluaran/pengiriman barang (Kelola).',
                'levels' => ['R', 'W'],
            ],
            'dl_cancel' => [
                'label'  => 'Pembatalan & Aktivasi Ulang Delivery',
                'desc'   => 'Membatalkan atau mengaktifkan kembali surat jalan pengiriman barang.',
                'levels' => ['W'],
            ],
        ],
        'Inventory' => [
            'stock' => [
                'label'  => 'Stok Produk',
                'desc'   => 'Memantau saldo stok terkini dan status stok minimum seluruh produk.',
                'levels' => ['R'],
            ],
            'stock_movement' => [
                'label'  => 'Histori Mutasi Stok',
                'desc'   => 'Menelusuri riwayat transaksi masuk dan keluar stok setiap produk.',
                'levels' => ['R'],
            ],
        ],
        'Laporan' => [
            'report_purchase' => [
                'label'  => 'Laporan Pembelian',
                'desc'   => 'Melihat dan mengunduh rekap transaksi pembelian per periode.',
                'levels' => ['R'],
            ],
            'report_sales' => [
                'label'  => 'Laporan Penjualan',
                'desc'   => 'Melihat dan mengunduh rekap transaksi penjualan per periode.',
                'levels' => ['R'],
            ],
            'report_stock' => [
                'label'  => 'Laporan Stok',
                'desc'   => 'Melihat dan mengunduh laporan kondisi stok terkini.',
                'levels' => ['R'],
            ],
            'report_top' => [
                'label'  => 'Produk Terlaris',
                'desc'   => 'Melihat dan mengunduh peringkat 10 produk terlaris per periode.',
                'levels' => ['R'],
            ],
        ],
        'Widget Dashboard (Beranda)' => [
            'dash_kpi_sales' => [
                'label'  => 'KPI & Grafik Tren Penjualan',
                'desc'   => 'Menampilkan kartu nominal Penjualan periode berjalan beserta garis tren penjualan.',
                'levels' => ['R'],
            ],
            'dash_kpi_purchase' => [
                'label'  => 'KPI & Grafik Tren Pembelian',
                'desc'   => 'Menampilkan kartu nominal Pembelian periode berjalan beserta garis tren pembelian.',
                'levels' => ['R'],
            ],
            'dash_kpi_products' => [
                'label'  => 'KPI Total Produk',
                'desc'   => 'Menampilkan kartu ringkasan jumlah seluruh item produk terdaftar.',
                'levels' => ['R'],
            ],
            'dash_kpi_customers' => [
                'label'  => 'KPI Total Customer',
                'desc'   => 'Menampilkan kartu ringkasan jumlah customer terdaftar.',
                'levels' => ['R'],
            ],
            'dash_kpi_suppliers' => [
                'label'  => 'KPI Total Supplier',
                'desc'   => 'Menampilkan kartu ringkasan jumlah supplier terdaftar.',
                'levels' => ['R'],
            ],
            'dash_kpi_users' => [
                'label'  => 'KPI Pengguna Aktif',
                'desc'   => 'Menampilkan kartu jumlah akun pengguna yang berstatus aktif.',
                'levels' => ['R'],
            ],
            'dash_locked_users' => [
                'label'  => 'Panel Akun Terkunci',
                'desc'   => 'Menampilkan daftar akun terkunci akibat gagal login beserta tombol buka kunci.',
                'levels' => ['R'],
            ],
            'dash_top_products' => [
                'label'  => 'Grafik Produk & Kategori Terlaris',
                'desc'   => 'Menampilkan grafik batang produk terlaris dan donat kategori terlaris.',
                'levels' => ['R'],
            ],
            'dash_approve' => [
                'label'  => 'Panel Persetujuan Purchase Order',
                'desc'   => 'Menampilkan antrean PO Draft di beranda untuk disetujui langsung (butuh izin Setujui PO).',
                'levels' => ['R'],
            ],
            'dash_rep_purchase' => [
                'label'  => 'Tabel & Grafik Status Pembelian',
                'desc'   => 'Menampilkan rekap tabel PO periode berjalan dan donat komposisi status pembelian.',
                'levels' => ['R'],
            ],
            'dash_rep_sales' => [
                'label'  => 'Tabel & Grafik Status Penjualan',
                'desc'   => 'Menampilkan rekap tabel SO periode berjalan dan donat komposisi status penjualan.',
                'levels' => ['R'],
            ],
            'dash_rep_stock' => [
                'label'  => 'Tabel Laporan Pergerakan Stok',
                'desc'   => 'Menampilkan tabel stok awal, masuk, keluar, dan stok akhir per produk.',
                'levels' => ['R'],
            ],
            'dash_pu_draft' => [
                'label'  => 'Panel PO Draft Menunggu Persetujuan',
                'desc'   => 'Menampilkan daftar PO Draft yang belum disetujui beserta pintasan edit.',
                'levels' => ['R'],
            ],
            'dash_pu_receipt' => [
                'label'  => 'Panel Pantau Penerimaan Barang (PO)',
                'desc'   => 'Menampilkan progres penerimaan barang dari PO Approved yang belum lengkap.',
                'levels' => ['R'],
            ],
            'dash_pu_stock' => [
                'label'  => 'Panel Peringatan Stok Minimum & Maksimum (Purchasing)',
                'desc'   => 'Menampilkan produk yang perlu diisi ulang beserta tombol Buat PO.',
                'levels' => ['R'],
            ],
            'dash_pu_supplier' => [
                'label'  => 'KPI Jumlah PO & Supplier Teratas',
                'desc'   => 'Menampilkan kartu jumlah PO aktif dan peringkat supplier berdasarkan nilai PO.',
                'levels' => ['R'],
            ],
            'dash_sl_delivery' => [
                'label'  => 'Panel Status Pengiriman SO',
                'desc'   => 'Menampilkan progres pengiriman SO Open beserta status kecukupan stoknya.',
                'levels' => ['R'],
            ],
            'dash_sl_stock' => [
                'label'  => 'Panel Ketersediaan Stok Menipis / Habis (Sales)',
                'desc'   => 'Menampilkan kartu stok menipis dan tabel produk habis/minimum beserta harga jual.',
                'levels' => ['R'],
            ],
            'dash_sl_customer' => [
                'label'  => 'KPI Jumlah SO & Customer Teratas',
                'desc'   => 'Menampilkan kartu jumlah SO aktif dan peringkat customer berdasarkan nilai pesanan.',
                'levels' => ['R'],
            ],
            'dash_wh_receipt' => [
                'label'  => 'Panel Antrean Penerimaan Barang (Gudang)',
                'desc'   => 'Menampilkan kartu dan daftar PO Approved yang menunggu proses Goods Receipt.',
                'levels' => ['R'],
            ],
            'dash_wh_delivery' => [
                'label'  => 'Panel Antrean Pengiriman Barang (Gudang)',
                'desc'   => 'Menampilkan kartu dan daftar SO Open yang menunggu proses Delivery.',
                'levels' => ['R'],
            ],
            'dash_wh_stock' => [
                'label'  => 'Panel Peringatan Stok Gudang (Min & Maks)',
                'desc'   => 'Menampilkan kartu stok di bawah minimum serta daftar produk menipis & hampir penuh.',
                'levels' => ['R'],
            ],
            'dash_wh_move' => [
                'label'  => 'Grafik Unit Masuk/Keluar & Mutasi Terakhir',
                'desc'   => 'Menampilkan kartu unit masuk/keluar, grafik arus barang, dan 10 mutasi terbaru.',
                'levels' => ['R'],
            ],
        ],
    ];

    public array $roleDescriptions = [
        'admin'      => 'Mengelola data master dan akun pengguna, serta memantau stok dan laporan.',
        'purchasing' => 'Membuat Purchase Order, memantau persetujuan dan penerimaan barang, serta memantau pembelian.',
        'gudang'     => 'Mencatat Goods Receipt dan Delivery, serta memeriksa stok.',
        'sales'      => 'Membuat Sales Order dan memeriksa ketersediaan stok.',
        'manajer'    => 'Menyetujui Purchase Order serta memantau stok dan laporan operasional.',
    ];

    public array $menu = [
        ['group' => null,           'label' => 'Beranda',            'path' => 'dashboard',            'icon' => 'bi-speedometer2',          'feature' => null,              'ready' => true, 'desc' => ''],

        ['group' => 'Master Data',  'label' => 'Kategori',           'path' => 'categories',           'icon' => 'bi-tags',                  'feature' => 'master_data',     'ready' => true, 'desc' => 'Kelola kategori produk.'],
        ['group' => 'Master Data',  'label' => 'Satuan',             'path' => 'units',                'icon' => 'bi-rulers',                'feature' => 'units',           'ready' => true, 'desc' => 'Kelola satuan produk.'],
        ['group' => 'Master Data',  'label' => 'Produk',             'path' => 'products',             'icon' => 'bi-box-seam',              'feature' => 'master_data',     'ready' => true, 'desc' => 'Kelola data produk dan harga.'],
        ['group' => 'Master Data',  'label' => 'Supplier',           'path' => 'suppliers',            'icon' => 'bi-truck',                 'feature' => 'master_data',     'ready' => true, 'desc' => 'Kelola data supplier.'],
        ['group' => 'Master Data',  'label' => 'Customer',           'path' => 'customers',            'icon' => 'bi-people',                'feature' => 'master_data',     'ready' => true, 'desc' => 'Kelola data customer.'],
        ['group' => 'Master Data',  'label' => 'Role',               'path' => 'roles',                'icon' => 'bi-shield-lock',           'feature' => 'roles',           'ready' => true, 'desc' => 'Kelola peran dan hak akses.'],

        ['group' => 'Administrasi', 'label' => 'Pengguna',           'path' => 'users',                'icon' => 'bi-person-gear',           'feature' => 'users',           'ready' => true, 'desc' => 'Kelola akun pengguna.'],
        ['group' => 'Administrasi', 'label' => 'History Data',       'path' => 'master-logs',          'icon' => 'bi-journal-text',          'feature' => 'master_log',      'ready' => true, 'desc' => 'History data master.'],

        ['group' => 'Purchasing',   'label' => 'Purchase Order',     'path' => 'purchase-orders',      'icon' => 'bi-cart-plus',             'feature' => 'purchase_order',  'ready' => true, 'desc' => 'Buat PO atau setujui PO.'],
        ['group' => 'Purchasing',   'label' => 'Goods Receipt',      'path' => 'goods-receipts',       'icon' => 'bi-box-arrow-in-down',     'feature' => 'goods_receipt',   'ready' => true, 'desc' => 'Catat penerimaan barang.'],

        ['group' => 'Sales',        'label' => 'Sales Order',        'path' => 'sales-orders',         'icon' => 'bi-receipt',               'feature' => 'sales_order',     'ready' => true, 'desc' => 'Buat & pantau Sales Order.'],
        ['group' => 'Sales',        'label' => 'Delivery',           'path' => 'deliveries',           'icon' => 'bi-box-arrow-up',          'feature' => 'delivery',        'ready' => true, 'desc' => 'Catat pengeluaran barang.'],

        ['group' => 'Inventory',    'label' => 'Stok Produk',        'path' => 'stock',                'icon' => 'bi-boxes',                 'feature' => 'stock',           'ready' => true, 'desc' => 'Lihat stok terkini per produk.'],
        ['group' => 'Inventory',    'label' => 'Histori Mutasi',     'path' => 'stock-movements',      'icon' => 'bi-clock-history',         'feature' => 'stock_movement',  'ready' => true, 'desc' => 'Telusuri mutasi stok.'],

        ['group' => 'Laporan',      'label' => 'Laporan Pembelian',  'path' => 'reports/purchases',    'icon' => 'bi-file-earmark-bar-graph','feature' => 'report_purchase', 'ready' => true, 'desc' => 'Rekap pembelian per periode.'],
        ['group' => 'Laporan',      'label' => 'Laporan Penjualan',  'path' => 'reports/sales',        'icon' => 'bi-file-earmark-bar-graph','feature' => 'report_sales',    'ready' => true, 'desc' => 'Rekap penjualan per periode.'],
        ['group' => 'Laporan',      'label' => 'Laporan Stok',       'path' => 'reports/stock',        'icon' => 'bi-file-earmark-bar-graph','feature' => 'report_stock',    'ready' => true, 'desc' => 'Kondisi stok terkini.'],
        ['group' => 'Laporan',      'label' => 'Produk Terlaris',    'path' => 'reports/top-products', 'icon' => 'bi-trophy',                'feature' => 'report_top',      'ready' => true, 'desc' => '10 produk terlaris per periode.'],
    ];

    public function allows(?string $roleCode, ?string $feature, string $level = 'R'): bool
    {
        if ($feature === null) {
            return $roleCode !== null;
        }
        if ($roleCode === null || $roleCode === '') {
            return false;
        }

        $matrix  = $this->loadPermissions();
        $granted = $matrix[$feature][$roleCode] ?? null;
        if ($granted === null) {
            return false;
        }

        return $level === 'W' ? $granted === 'W' : true;
    }

    public function clearPermissionCache(): void
    {
        $this->resolvedPermissions = null;
    }

    private function loadPermissions(): array
    {
        if ($this->resolvedPermissions !== null) {
            return $this->resolvedPermissions;
        }

        try {
            $db = db_connect();
            if (! $db->tableExists('role_permissions')) {
                return $this->resolvedPermissions = $this->permissions;
            }

            $rows = $db->table('role_permissions rp')
                ->select('r.code AS role_code, rp.feature, rp.level')
                ->join('roles r', 'r.id = rp.role_id')
                ->get()
                ->getResultArray();

            $map = [];
            foreach ($rows as $row) {
                $map[$row['feature']][$row['role_code']] = $row['level'];
            }

            return $this->resolvedPermissions = $map;
        } catch (Throwable $e) {
            return $this->permissions;
        }
    }
}