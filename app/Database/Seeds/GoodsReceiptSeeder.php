<?php

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;
use RuntimeException;

class GoodsReceiptSeeder extends Seeder
{
    public function run()
    {
        // Item: [kode produk, qty diterima]
        $receipts = [
            // ── OKTOBER 2026 ────────────────────────────────────────────────────
            // PO-202610-0001 diterima penuh
            ['number' => 'GR-202610-0001', 'po' => 'PO-202610-0001', 'date' => '2026-10-04', 'items' => [['CPU-002', 10], ['MB-002', 10], ['RAM-002', 15]]],
            // PO-202610-0002 diterima sebagian
            ['number' => 'GR-202610-0002', 'po' => 'PO-202610-0002', 'date' => '2026-10-08', 'items' => [['PSU-001', 10], ['CS-001', 10], ['NET-001', 6]]],
            // GR Oktober dibatalkan
            [
                'number' => 'GR-202610-0003', 'po' => 'PO-202610-0002', 'date' => '2026-10-12', 'items' => [['NET-001', 4]],
                'cancelled_date' => '2026-10-13', 'cancel_reason' => 'Segel kemasan rusak saat pengecekan gudang',
            ],
            // PO-202610-0004, 0005, 0006 diterima penuh (setengah bulan kedua Okt)
            ['number' => 'GR-202610-0004', 'po' => 'PO-202610-0004', 'date' => '2026-10-20', 'items' => [['VGA-002', 5], ['MON-002', 8], ['PER-002', 20]]],
            ['number' => 'GR-202610-0005', 'po' => 'PO-202610-0005', 'date' => '2026-10-25', 'items' => [['PSU-002', 10], ['CS-002', 8], ['PER-003', 10]]],
            ['number' => 'GR-202610-0006', 'po' => 'PO-202610-0006', 'date' => '2026-10-30', 'items' => [['CPU-002', 8], ['RAM-002', 10], ['STG-001', 15]]],

            // ── NOVEMBER 2026 ───────────────────────────────────────────────────
            // PO-0001 diterima penuh lewat dua kali penerimaan
            ['number' => 'GR-202611-0001', 'po' => 'PO-202611-0001', 'date' => '2026-11-04', 'items' => [['CPU-001', 12], ['MB-001', 12], ['RAM-001', 25]]],
            ['number' => 'GR-202611-0002', 'po' => 'PO-202611-0001', 'date' => '2026-11-09', 'items' => [['CPU-001', 8], ['MB-001', 8], ['RAM-001', 15]]],
            // PO-0002 baru diterima sebagian
            ['number' => 'GR-202611-0003', 'po' => 'PO-202611-0002', 'date' => '2026-11-10', 'items' => [['STG-001', 20], ['STG-002', 10], ['STG-003', 20]]],
            // GR yang dibatalkan: stok masuk lalu dibalik dengan movement pembalik
            [
                'number' => 'GR-202611-0004', 'po' => 'PO-202611-0002', 'date' => '2026-11-11', 'items' => [['PSU-001', 5]],
                'cancelled_date' => '2026-11-12', 'cancel_reason' => 'Barang rusak saat diterima, dikembalikan ke supplier',
            ],
            // PO-202611-0005, 0006, 0007 diterima penuh (setengah bulan kedua Nov)
            ['number' => 'GR-202611-0005', 'po' => 'PO-202611-0005', 'date' => '2026-11-19', 'items' => [['PSU-002', 8], ['CS-002', 6], ['PER-002', 15]]],
            ['number' => 'GR-202611-0006', 'po' => 'PO-202611-0006', 'date' => '2026-11-24', 'items' => [['VGA-002', 4], ['MON-002', 6], ['PER-003', 8]]],
            ['number' => 'GR-202611-0007', 'po' => 'PO-202611-0007', 'date' => '2026-11-29', 'items' => [['NET-001', 10], ['NET-002', 5]]],

            // ── DESEMBER 2026 ───────────────────────────────────────────────────
            // PO-202612-0001 diterima penuh
            ['number' => 'GR-202612-0001', 'po' => 'PO-202612-0001', 'date' => '2026-12-04', 'items' => [['MON-001', 10], ['PER-001', 15], ['NET-002', 6]]],
            // PO-202612-0002 diterima sebagian
            ['number' => 'GR-202612-0002', 'po' => 'PO-202612-0002', 'date' => '2026-12-09', 'items' => [['VGA-001', 6], ['CPU-001', 5]]],
        ];

        $gudang = $this->userId('gudang');

        foreach ($receipts as $r) {
            if ($this->db->table('goods_receipts')->where('gr_number', $r['number'])->countAllResults() > 0) {
                continue;
            }

            $po = $this->db->table('purchase_orders')->where('po_number', $r['po'])->get()->getRowArray();
            if (! $po || $po['status'] !== 'Approved') {
                throw new RuntimeException("{$r['po']} tidak ada / belum Approved. Jalankan PurchaseOrderSeeder dulu.");
            }

            $cancelled = isset($r['cancelled_date']);
            $when      = $r['date'] . ' 10:00:00+07';

            $this->db->transStart();

            $this->db->table('goods_receipts')->insert([
                'gr_number'         => $r['number'],
                'purchase_order_id' => $po['id'],
                'receipt_date'      => $r['date'],
                'status'            => $cancelled ? 'Dibatalkan' : 'Aktif',
                'created_by'        => $gudang,
                'created_at'        => $when,
                'cancelled_by'      => $cancelled ? $gudang : null,
                'cancelled_at'      => $cancelled ? $r['cancelled_date'] . ' 10:00:00+07' : null,
                'cancel_reason'     => $r['cancel_reason'] ?? null,
            ]);
            $grId = $this->db->insertID();

            foreach ($r['items'] as [$code, $qty]) {
                $item = $this->db->query(
                    'SELECT poi.id, poi.product_id FROM purchase_order_items poi
                     JOIN products p ON p.id = poi.product_id
                     WHERE poi.purchase_order_id = ? AND lower(p.code) = ?',
                    [$po['id'], strtolower($code)]
                )->getRowArray();
                if (! $item) {
                    throw new RuntimeException("Produk $code tidak ada di {$r['po']}.");
                }

                $this->db->table('goods_receipt_items')->insert([
                    'goods_receipt_id'       => $grId,
                    'purchase_order_item_id' => $item['id'],
                    'quantity_received'      => $qty,
                ]);

                $this->moveStock($item['product_id'], 'masuk', $qty, $when, 'GOODS_RECEIPT', $grId, $r['number'], "Penerimaan barang {$r['number']}", $gudang);

                if ($cancelled) {
                    $this->moveStock(
                        $item['product_id'], 'keluar', -$qty, $r['cancelled_date'] . ' 10:00:00+07',
                        'GOODS_RECEIPT_CANCEL', $grId, $r['number'], "Pembatalan {$r['number']}", $gudang
                    );
                }
            }

            $this->db->transComplete();
        }
    }

    /** Tulis stock_movements dan perbarui stock_balances (selalu berpasangan). */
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