<?php

namespace App\Database\Seeds;

use App\Libraries\MasterLogger;
use CodeIgniter\Database\Seeder;
use RuntimeException;

class DeliverySeeder extends Seeder
{
    public function run()
    {
        // Item: [kode produk, qty dikirim]
        $deliveries = [
            // ── OKTOBER 2026 ────────────────────────────────────────────────────
            ['number' => 'DL-202610-0001', 'so' => 'SO-202610-0001', 'date' => '2026-10-07', 'items' => [['CPU-002', 8], ['MB-002', 8], ['RAM-002', 12]]],
            ['number' => 'DL-202610-0002', 'so' => 'SO-202610-0002', 'date' => '2026-10-12', 'items' => [['PSU-001', 6], ['CS-001', 6], ['NET-001', 5]]],
            ['number' => 'DL-202610-0003', 'so' => 'SO-202610-0004', 'date' => '2026-10-22', 'items' => [['VGA-002', 4], ['MON-002', 6], ['PER-002', 15]]],
            ['number' => 'DL-202610-0004', 'so' => 'SO-202610-0005', 'date' => '2026-10-27', 'items' => [['PSU-002', 6], ['CS-002', 5], ['PER-003', 6]]],
            ['number' => 'DL-202610-0005', 'so' => 'SO-202610-0006', 'date' => '2026-10-31', 'items' => [['CPU-002', 6], ['RAM-002', 8], ['STG-001', 10]]],

            // ── NOVEMBER 2026 ───────────────────────────────────────────────────
            ['number' => 'DL-202611-0001', 'so' => 'SO-202611-0001', 'date' => '2026-11-14', 'items' => [['CPU-001', 3], ['MB-001', 3], ['RAM-001', 6]]],
            ['number' => 'DL-202611-0002', 'so' => 'SO-202611-0001', 'date' => '2026-11-16', 'items' => [['CPU-001', 2], ['MB-001', 2], ['RAM-001', 4]]],
            ['number' => 'DL-202611-0003', 'so' => 'SO-202611-0002', 'date' => '2026-11-17', 'items' => [['STG-001', 6], ['STG-002', 5]]],
            [
                'number' => 'DL-202611-0004', 'so' => 'SO-202611-0002', 'date' => '2026-11-18', 'items' => [['STG-003', 8]],
                'cancelled_date' => '2026-11-19', 'cancel_reason' => 'Alamat pengiriman salah, barang dikembalikan ke gudang',
            ],
            ['number' => 'DL-202611-0005', 'so' => 'SO-202611-0005', 'date' => '2026-11-22', 'items' => [['PSU-002', 5], ['CS-002', 4], ['PER-002', 12]]],
            ['number' => 'DL-202611-0006', 'so' => 'SO-202611-0006', 'date' => '2026-11-26', 'items' => [['VGA-002', 3], ['MON-002', 5], ['PER-003', 5]]],
            ['number' => 'DL-202611-0007', 'so' => 'SO-202611-0007', 'date' => '2026-11-29', 'items' => [['NET-001', 6], ['NET-002', 3]]],
        ];

        $gudang = $this->userId('gudang');
        $logger = new MasterLogger($this->db);

        foreach ($deliveries as $d) {
            if ($this->db->table('deliveries')->where('delivery_number', $d['number'])->countAllResults() > 0) {
                continue;
            }

            $so = $this->db->table('sales_orders')->where('so_number', $d['so'])->get()->getRowArray();
            if (! $so) {
                throw new RuntimeException("{$d['so']} tidak ada. Jalankan SalesOrderSeeder dulu.");
            }

            $cancelled   = isset($d['cancelled_date']);
            $when        = $d['date'] . ' 10:00:00+07';
            $cancelledAt = $cancelled ? $d['cancelled_date'] . ' 10:00:00+07' : null;

            $this->db->transStart();

            $this->db->table('deliveries')->insert([
                'delivery_number' => $d['number'],
                'sales_order_id'  => $so['id'],
                'delivery_date'   => $d['date'],
                'status'          => $cancelled ? 'Dibatalkan' : 'Aktif',
                'created_by'      => $gudang,
                'created_at'      => $when,
                'cancelled_by'    => $cancelled ? $gudang : null,
                'cancelled_at'    => $cancelledAt,
                'cancel_reason'   => $d['cancel_reason'] ?? null,
            ]);
            $dlId = (int) $this->db->insertID();

            $itemsLog = [];
            foreach ($d['items'] as [$code, $qty]) {
                $item = $this->db->query(
                    'SELECT soi.id, soi.product_id FROM sales_order_items soi
                     JOIN products p ON p.id = soi.product_id
                     WHERE soi.sales_order_id = ? AND lower(p.code) = ?',
                    [$so['id'], strtolower($code)]
                )->getRowArray();
                if (! $item) {
                    throw new RuntimeException("Produk $code tidak ada di {$d['so']}.");
                }

                $this->db->table('delivery_items')->insert([
                    'delivery_id'         => $dlId,
                    'sales_order_item_id' => $item['id'],
                    'quantity_delivered'  => $qty,
                ]);

                $itemsLog[] = [
                    'product_id'         => (int) $item['product_id'],
                    'quantity_delivered' => (int) $qty,
                ];

                $this->moveStock($item['product_id'], 'keluar', -$qty, $when, 'DELIVERY', $dlId, $d['number'], "Pengiriman barang {$d['number']}", $gudang);

                if ($cancelled) {
                    $this->moveStock(
                        $item['product_id'],
                        'masuk',
                        $qty,
                        $cancelledAt,
                        'DELIVERY_CANCEL',
                        $dlId,
                        $d['number'],
                        "Pembatalan {$d['number']}",
                        $gudang
                    );
                }
            }

            $logger->log(
                'delivery',
                $dlId,
                $d['number'],
                MasterLogger::CREATE,
                null,
                [
                    'delivery_number' => $d['number'],
                    'sales_order_id'  => (int) $so['id'],
                    'delivery_date'   => $d['date'],
                    'status'          => 'Aktif',
                    'items'           => $itemsLog,
                ],
                $gudang,
                'seeder',
                $when
            );

            if ($cancelled) {
                $logger->log(
                    'delivery',
                    $dlId,
                    $d['number'],
                    MasterLogger::UPDATE,
                    ['status' => 'Aktif', 'cancelled_by' => null, 'cancel_reason' => null],
                    ['status' => 'Dibatalkan', 'cancelled_by' => $gudang, 'cancel_reason' => $d['cancel_reason'] ?? null],
                    $gudang,
                    'seeder',
                    $cancelledAt
                );
            }

            $this->db->transComplete();
        }

        // Ubah status SO menjadi 'Selesai' jika seluruh itemnya sudah terkirim penuh, sekaligus catat log-nya
        $completedSos = $this->db->query("
            SELECT so.id, so.so_number,
                   (SELECT MAX(d2.created_at)
                      FROM deliveries d2
                     WHERE d2.sales_order_id = so.id AND d2.status = 'Aktif') AS completed_at
            FROM sales_orders so
            WHERE so.status = 'Open'
            AND NOT EXISTS (
                SELECT 1
                FROM sales_order_items soi
                WHERE soi.sales_order_id = so.id
                AND soi.quantity > COALESCE((
                    SELECT SUM(di.quantity_delivered)
                    FROM delivery_items di
                    JOIN deliveries d ON d.id = di.delivery_id
                    WHERE di.sales_order_item_id = soi.id
                      AND d.status = 'Aktif'
                ), 0)
            )
        ")->getResultArray();

        foreach ($completedSos as $cso) {
            $completedAt = $cso['completed_at'] ?? date('Y-m-d H:i:sP');
            $this->db->query(
                "UPDATE sales_orders SET status = 'Selesai', updated_at = ? WHERE id = ?",
                [$completedAt, $cso['id']]
            );
            $logger->log(
                'sales_order',
                (int) $cso['id'],
                (string) $cso['so_number'],
                MasterLogger::UPDATE,
                ['status' => 'Open'],
                ['status' => 'Selesai'],
                $gudang,
                'seeder',
                $completedAt
            );
        }
    }

    private function moveStock(int $productId, string $type, int $change, string $when, string $refType, int $refId, string $refNumber, string $notes, int $userId): void
    {
        $this->db->query('INSERT INTO stock_balances (product_id, quantity) VALUES (?, 0) ON CONFLICT (product_id) DO NOTHING', [$productId]);

        $this->db->table('stock_movements')->insert([
            'product_id'       => $productId,
            'movement_type'    => $type,
            'quantity_change'  => $change,
            'movement_date'    => $when,
            'reference_type'   => $refType,
            'reference_id'     => $refId,
            'reference_number' => $refNumber,
            'notes'            => $notes,
            'created_by'       => $userId,
            'created_at'       => $when,
        ]);

        $this->db->query('UPDATE stock_balances SET quantity = quantity + ?, updated_at = ? WHERE product_id = ?', [$change, $when, $productId]);
    }

    private function userId(string $username): int
    {
        $row = $this->db->table('users')->where('username', $username)->get()->getRowArray();
        return $row['id'] ?? throw new RuntimeException("User '$username' tidak ada. Jalankan UserSeeder dulu.");
    }
}