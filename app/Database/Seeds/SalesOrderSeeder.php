<?php

namespace App\Database\Seeds;

use App\Libraries\MasterLogger;
use CodeIgniter\Database\Seeder;
use RuntimeException;

class SalesOrderSeeder extends Seeder
{
    public function run()
    {
        // Item: [kode produk, qty, harga satuan]
        $orders = [
            // ── OKTOBER 2026 (05 - 30 Okt) ──────────────────────────────────────
            [
                'number' => 'SO-202610-0001', 'date' => '2026-10-05', 'customer' => 'CV Cipta Solusi Digital', 'status' => 'Open',
                'items'  => [['CPU-002', 8, 1900000], ['MB-002', 8, 1700000], ['RAM-002', 12, 820000]],
            ],
            [
                'number' => 'SO-202610-0002', 'date' => '2026-10-10', 'customer' => 'Toko Komputer Maju Jaya', 'status' => 'Open',
                'items'  => [['PSU-001', 8, 770000], ['CS-001', 8, 650000], ['NET-001', 5, 540000]],
            ],
            [
                'number' => 'SO-202610-0003', 'date' => '2026-10-14', 'customer' => 'Warnet Bintang Net', 'status' => 'Dibatalkan',
                'cancelled_date' => '2026-10-15', 'cancel_reason' => 'Revisi spesifikasi unit dari pelanggan',
                'items'  => [['VGA-001', 2, 3650000]],
            ],
            [
                'number' => 'SO-202610-0004', 'date' => '2026-10-21', 'customer' => 'Warnet Bintang Net', 'status' => 'Open',
                'items'  => [['VGA-002', 4, 5150000], ['MON-002', 6, 2400000], ['PER-002', 15, 270000]],
            ],
            [
                'number' => 'SO-202610-0005', 'date' => '2026-10-26', 'customer' => 'PT Mitra Sekolah Teknologi', 'status' => 'Open',
                'items'  => [['PSU-002', 6, 1550000], ['CS-002', 5, 1400000], ['PER-003', 6, 880000]],
            ],
            [
                'number' => 'SO-202610-0006', 'date' => '2026-10-30', 'customer' => 'Kantor Notaris Hartono', 'status' => 'Open',
                'items'  => [['CPU-002', 6, 1900000], ['RAM-002', 8, 820000], ['STG-001', 10, 720000]],
            ],

            // ── NOVEMBER 2026 (13 - 28 Nov) ─────────────────────────────────────
            [
                'number' => 'SO-202611-0001', 'date' => '2026-11-13', 'customer' => 'Toko Komputer Maju Jaya', 'status' => 'Open',
                'items'  => [['CPU-001', 5, 1950000], ['MB-001', 5, 1750000], ['RAM-001', 10, 420000]],
            ],
            [
                'number' => 'SO-202611-0002', 'date' => '2026-11-15', 'customer' => 'CV Cipta Solusi Digital', 'status' => 'Open',
                'items'  => [['STG-001', 10, 720000], ['STG-002', 5, 1300000], ['STG-003', 8, 770000]],
            ],
            [
                'number' => 'SO-202611-0003', 'date' => '2026-11-18', 'customer' => 'PT Mitra Sekolah Teknologi', 'status' => 'Open',
                'items'  => [['CPU-001', 10, 1950000], ['RAM-001', 20, 420000]],
            ],
            [
                'number' => 'SO-202611-0004', 'date' => '2026-11-19', 'customer' => 'Warnet Bintang Net', 'status' => 'Dibatalkan',
                'cancelled_date' => '2026-11-20', 'cancel_reason' => 'Pelanggan membatalkan pesanan',
                'items'  => [['STG-003', 4, 770000]],
            ],
            [
                'number' => 'SO-202611-0005', 'date' => '2026-11-21', 'customer' => 'CV Cipta Solusi Digital', 'status' => 'Open',
                'items'  => [['PSU-002', 5, 1550000], ['CS-002', 4, 1400000], ['PER-002', 12, 270000]],
            ],
            [
                'number' => 'SO-202611-0006', 'date' => '2026-11-25', 'customer' => 'Toko Komputer Maju Jaya', 'status' => 'Open',
                'items'  => [['VGA-002', 3, 5150000], ['MON-002', 5, 2400000], ['PER-003', 5, 880000]],
            ],
            [
                'number' => 'SO-202611-0007', 'date' => '2026-11-28', 'customer' => 'Kantor Notaris Hartono', 'status' => 'Open',
                'items'  => [['NET-001', 8, 540000], ['NET-002', 4, 1650000]],
            ],

            // ── DESEMBER 2026 (s/d 02 Des) ─────────────────────────────────────────
            [
                'number' => 'SO-202612-0001', 'date' => '2026-12-02', 'customer' => 'PT Mitra Sekolah Teknologi', 'status' => 'Open',
                'items'  => [['MON-001', 8, 1550000], ['PER-001', 10, 340000], ['NET-002', 4, 1650000]],
            ],
        ];

        $sales  = $this->userId('sales');
        $logger = new MasterLogger($this->db);

        foreach ($orders as $o) {
            if ($this->db->table('sales_orders')->where('so_number', $o['number'])->countAllResults() > 0) {
                continue;
            }

            $this->db->transStart();

            $total    = 0;
            $itemsLog = [];
            foreach ($o['items'] as [$code, $qty, $price]) {
                $subtotal   = $qty * $price;
                $total     += $subtotal;
                $productId  = $this->productId($code);
                $itemsLog[] = [
                    'product_id' => $productId,
                    'quantity'   => (int) $qty,
                    'unit_price' => number_format((float) $price, 2, '.', ''),
                    'subtotal'   => number_format((float) $subtotal, 2, '.', ''),
                ];
            }

            $cancelled   = $o['status'] === 'Dibatalkan';
            $customerId  = $this->customerId($o['customer']);
            $createdAt   = $o['date'] . ' 09:00:00+07';
            $cancelledAt = $cancelled ? $o['cancelled_date'] . ' 10:00:00+07' : null;

            $this->db->table('sales_orders')->insert([
                'so_number'     => $o['number'],
                'so_date'       => $o['date'],
                'customer_id'   => $customerId,
                'status'        => $o['status'],
                'total_amount'  => $total,
                'created_by'    => $sales,
                'created_at'    => $createdAt,
                'cancelled_by'  => $cancelled ? $sales : null,
                'cancelled_at'  => $cancelledAt,
                'cancel_reason' => $o['cancel_reason'] ?? null,
            ]);
            $soId = (int) $this->db->insertID();

            foreach ($o['items'] as [$code, $qty, $price]) {
                $this->db->table('sales_order_items')->insert([
                    'sales_order_id' => $soId,
                    'product_id'     => $this->productId($code),
                    'quantity'       => $qty,
                    'unit_price'     => $price,
                    'subtotal'       => $qty * $price,
                ]);
            }

            $logger->log(
                'sales_order',
                $soId,
                $o['number'],
                MasterLogger::CREATE,
                null,
                [
                    'so_number'    => $o['number'],
                    'so_date'      => $o['date'],
                    'customer_id'  => $customerId,
                    'status'       => 'Open',
                    'total_amount' => number_format((float) $total, 2, '.', ''),
                    'items'        => $itemsLog,
                ],
                $sales,
                'seeder',
                $createdAt
            );

            if ($cancelled) {
                $logger->log(
                    'sales_order',
                    $soId,
                    $o['number'],
                    MasterLogger::UPDATE,
                    ['status' => 'Open', 'cancelled_by' => null, 'cancel_reason' => null],
                    ['status' => 'Dibatalkan', 'cancelled_by' => $sales, 'cancel_reason' => $o['cancel_reason'] ?? null],
                    $sales,
                    'seeder',
                    $cancelledAt
                );
            }

            $this->db->transComplete();
        }
    }

    private function userId(string $username): int
    {
        $row = $this->db->table('users')->where('username', $username)->get()->getRowArray();
        return $row['id'] ?? throw new RuntimeException("User '$username' tidak ada. Jalankan UserSeeder dulu.");
    }

    private function productId(string $code): int
    {
        $row = $this->db->query('SELECT id FROM products WHERE lower(code) = ?', [strtolower($code)])->getRowArray();
        return $row['id'] ?? throw new RuntimeException("Produk '$code' tidak ada. Jalankan ProductSeeder dulu.");
    }

    private function customerId(string $name): int
    {
        $row = $this->db->table('customers')->where('name', $name)->get()->getRowArray();
        return $row['id'] ?? throw new RuntimeException("Customer '$name' tidak ada. Jalankan CustomerSeeder dulu.");
    }
}