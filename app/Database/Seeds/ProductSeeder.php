<?php

namespace App\Database\Seeds;

use App\Libraries\MasterLogger;
use CodeIgniter\Database\Seeder;
use RuntimeException;

class ProductSeeder extends Seeder
{
    /** Tanggal stok awal: harus lebih awal dari transaksi pertama (PO-202611-0001 = 2026-11-02). */
    private const INITIAL_STOCK_DATE = '2026-10-01 08:00:00+07';

    public function run()
    {
        // [kode, nama, satuan, harga_beli, harga_jual, kategori, min_stock, max_stock, stok_awal]
        $products = [
            ['CPU-001', 'Intel Core i5-12400F',                 'PCS', 1700000, 1950000, 'Processor',     2,  20,  1], // below min
            ['CPU-002', 'AMD Ryzen 5 5600',                     'PCS', 1650000, 1900000, 'Processor',     2,  20,  8],
            ['MB-001',  'ASUS PRIME B660M-K D4',                'PCS', 1500000, 1750000, 'Motherboard',   2,  20, 18], // near max
            ['MB-002',  'MSI B550M PRO-VDH WiFi',               'PCS', 1450000, 1700000, 'Motherboard',   2,  20, 12],
            ['RAM-001', 'Kingston Fury Beast DDR4 8GB 3200',    'PCS', 350000,  420000,  'Memory (RAM)',  5,  50, 40], // near max
            ['RAM-002', 'Corsair Vengeance DDR4 16GB 3200',     'PCS', 700000,  820000,  'Memory (RAM)',  5,  50, 20],
            ['STG-001', 'WD Blue SN570 NVMe 500GB',             'PCS', 600000,  720000,  'Storage',       5,  50,  3], // below min
            ['STG-002', 'Samsung 980 NVMe 1TB',                 'PCS', 1100000, 1300000, 'Storage',       5,  50, 45], // near max
            ['STG-003', 'Seagate Barracuda 1TB 7200RPM',        'PCS', 650000,  770000,  'Storage',       5,  50, 30],
            ['VGA-001', 'ASUS Dual GeForce RTX 3050 8GB',       'PCS', 3200000, 3650000, 'VGA Card',      1,  10, 10], // FULL
            ['VGA-002', 'MSI GeForce RTX 4060 Ventus 2X 8GB',   'PCS', 4500000, 5150000, 'VGA Card',      1,  10,  4],
            ['PSU-001', 'Corsair CV550 550W 80+ Bronze',        'PCS', 650000,  770000,  'Power Supply',  3,  30, 15],
            ['PSU-002', 'Seasonic Focus GX-650 650W 80+ Gold',  'PCS', 1350000, 1550000, 'Power Supply',  3,  30,  6],
            ['CS-001',  'Cooler Master MasterBox Q300L',        'PCS', 550000,  650000,  'Casing',        3,  30,  8],
            ['CS-002',  'NZXT H5 Flow Mid-Tower',               'PCS', 1200000, 1400000, 'Casing',        3,  30,  5],
            ['MON-001', 'LG 24MP400 24 inch IPS',               'PCS', 1350000, 1550000, 'Monitor',       3,  30, 25], // near max
            ['MON-002', 'AOC 24G2SP 24 inch 165Hz IPS',         'PCS', 2100000, 2400000, 'Monitor',       2,  20,  7],
            ['PER-001', 'Logitech MK235 Wireless Combo',        'PCS', 280000,  340000,  'Periferal',     3,  30,  2], // below min
            ['PER-002', 'Logitech G102 Lightsync Gaming Mouse', 'PCS', 220000,  270000,  'Periferal',     5,  50, 12],
            ['PER-003', 'Fantech MAXFIT67 Mechanical Keyboard', 'PCS', 750000,  880000,  'Periferal',     3,  30,  6],
            ['NET-001', 'TP-Link Archer C6 AC1200',             'PCS', 450000,  540000,  'Jaringan',      3,  30, 15],
            ['NET-002', 'Kabel UTP Cat6 305m',                  'BOX', 1400000, 1650000, 'Jaringan',      2,  20,  5],
        ];

        $unitMap = [];
        foreach ($this->db->table('units')->get()->getResultArray() as $u) {
            $unitMap[$u['code']] = (int) $u['id'];
        }

        $categoryMap = [];
        foreach ($this->db->table('categories')->get()->getResultArray() as $c) {
            $categoryMap[$c['name']] = ['id' => (int) $c['id'], 'code' => $c['code']];
        }

        // Pelaku log seeder = user 'admin' (error jelas jika UserSeeder belum dijalankan)
        $logger  = new MasterLogger($this->db);
        $adminId = $logger->seederUserId();

        $now = date('Y-m-d H:i:s');

        foreach ($products as [$code, $name, $unitCode, $buy, $sell, $categoryName, $min, $max, $initialStock]) {

            if (! isset($unitMap[$unitCode])) {
                echo "SKIP {$code}: unit '{$unitCode}' tidak ada. Jalankan UnitSeeder dulu.\n";
                continue;
            }
            if (! isset($categoryMap[$categoryName])) {
                echo "SKIP {$code}: kategori '{$categoryName}' tidak ada. Jalankan CategorySeeder dulu.\n";
                continue;
            }

            // Kode produk wajib berawalan kode kategori (aturan yang sama dengan kode otomatis di aplikasi)
            if (stripos($code, $categoryMap[$categoryName]['code'] . '-') !== 0) {
                throw new RuntimeException("Kode produk {$code} harus berawalan {$categoryMap[$categoryName]['code']}- (kategori {$categoryName}).");
            }

            $exists = $this->db
                ->query('SELECT 1 FROM products WHERE lower(code) = ? LIMIT 1', [strtolower($code)])
                ->getRowArray();
            if ($exists) {
                continue;
            }

            $this->db->transStart();

            $row = $this->db->query(
                'INSERT INTO products
                    (code, name, unit_id, purchase_price, selling_price, category_id, min_stock, max_stock, created_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?) RETURNING id',
                [
                    $code, $name, $unitMap[$unitCode],
                    $buy, $sell, $categoryMap[$categoryName]['id'],
                    $min, $max,
                    $now, $now,
                ]
            )->getRowArray();

            $productId = (int) $row['id'];

            // Catat ke master_logs (dalam transaksi yang sama dengan insert produk)
            $logger->log(
                'product',
                $productId,
                "{$code} - {$name}",
                MasterLogger::CREATE,
                null,
                [
                    'code'           => $code,
                    'name'           => $name,
                    'unit_id'        => $unitMap[$unitCode],
                    'purchase_price' => $buy,
                    'selling_price'  => $sell,
                    'category_id'    => $categoryMap[$categoryName]['id'],
                    'min_stock'      => $min,
                    'max_stock'      => $max,
                ],
                $adminId,
                'seeder'
            );

            // Saldo SELALU dibuat dari 0, lalu dinaikkan lewat stock_movements,
            // supaya saldo (menu Inventory) == total movement (Laporan Stok).
            $this->db->query(
                'INSERT INTO stock_balances (product_id, quantity, updated_at) VALUES (?, 0, ?)
                 ON CONFLICT (product_id) DO NOTHING',
                [$productId, $now]
            );

            if ($initialStock > 0) {
                $this->db->table('stock_movements')->insert([
                    'product_id'       => $productId,
                    'movement_type'    => 'masuk',
                    'quantity_change'  => $initialStock,
                    'movement_date'    => self::INITIAL_STOCK_DATE,
                    'reference_type'   => 'INITIAL_STOCK',
                    'reference_id'     => $productId,
                    'reference_number' => 'STOK-AWAL',
                    'notes'            => 'Stok awal',
                    'created_by'       => $adminId,
                    'created_at'       => self::INITIAL_STOCK_DATE,
                ]);

                $this->db->query(
                    'UPDATE stock_balances SET quantity = quantity + ?, updated_at = ? WHERE product_id = ?',
                    [$initialStock, self::INITIAL_STOCK_DATE, $productId]
                );
            }

            $this->db->transComplete();
        }
    }
}