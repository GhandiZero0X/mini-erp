<?php

namespace Config;

use CodeIgniter\Config\BaseConfig;
use Throwable;

/**
 * Konfigurasi autentikasi & hak akses (SRS: NFR-16, NFR-17, NFR-19, Tabel 2.3).
 */
class Auth extends BaseConfig
{
    /** NFR-17: maksimal percobaan login gagal berturut-turut. */
    public int $maxLoginAttempts = 5;

    /** NFR-17: lama penguncian akun (menit). */
    public int $lockMinutes = 15;

    /** NFR-16: sesi berakhir setelah tidak aktif (detik) = 30 menit. */
    public int $sessionTimeout = 1800;

    /** Cache hak akses dari DB selama satu siklus request. */
    private ?array $resolvedPermissions = null;

    /** Pesan standar (Bab 6 SRS + pesan UC-02). */
    public array $messages = [
        'required'  => 'Username dan password wajib diisi.',
        'invalid'   => 'Username atau password salah.',
        'locked'    => 'Akun terkunci sementara karena terlalu banyak percobaan gagal. Hubungi Admin atau coba lagi nanti.',
        'forbidden' => 'Anda tidak memiliki hak akses ke halaman ini.',
        'logout'    => 'Anda telah berhasil keluar.',
        'timeout'   => 'Sesi Anda telah berakhir karena tidak aktif. Silakan login kembali.',
    ];

    /** Pesan UC-21 Kelola Akun Pengguna (VR-33 s.d. VR-37). */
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

    /**
     * Matriks hak akses bawaan (digunakan oleh RoleSeeder saat seeder dijalankan
     * dan sebagai fallback bila tabel role_permissions belum tersedia).
     */
    public array $permissions = [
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
    ];

    /**
     * Katalog modul & aksi untuk halaman pengaturan hak akses dinamis per role.
     */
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
    ];

    /** Keterangan singkat peran untuk dashboard (UI-02). */
    public array $roleDescriptions = [
        'admin'      => 'Mengelola data master dan akun pengguna, serta memantau stok dan laporan.',
        'purchasing' => 'Membuat Purchase Order, memantau persetujuan dan penerimaan barang, serta memantau pembelian.',
        'gudang'     => 'Mencatat Goods Receipt dan Delivery, serta memeriksa stok.',
        'sales'      => 'Membuat Sales Order dan memeriksa ketersediaan stok.',
        'manajer'    => 'Menyetujui Purchase Order serta memantau stok dan laporan operasional.',
    ];

    /** Menu navigasi sidebar. */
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

    /** Pemeriksaan hak akses terpusat dari database (NFR-19). $level: 'R' = lihat, 'W' = ubah/proses. */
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