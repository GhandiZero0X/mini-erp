<?php

namespace App\Database\Seeds;

use App\Libraries\MasterLogger;
use CodeIgniter\Database\Seeder;
use RuntimeException;

class PurchaseOrderSeeder extends Seeder
{
    public function run()
    {
        // Item: [kode produk, qty, harga satuan, opsi pembatalan item (opsional)]
        $orders = [
            // ── OKTOBER 2026 (02 - 28 Okt) ──────────────────────────────────────
            [
                'number' => 'PO-202610-0001', 'date' => '2026-10-02', 'supplier' => 'PT Synnex Metrodata Indonesia',
                'status' => 'Approved', 'created_by' => 'purchasing', 'approved_by' => 'manajer',
                'items'  => [['CPU-002', 10, 1650000], ['MB-002', 10, 1450000], ['RAM-002', 15, 700000]],
            ],
            [
                'number' => 'PO-202610-0002', 'date' => '2026-10-06', 'supplier' => 'CV Mega Komputindo',
                'status' => 'Approved', 'created_by' => 'purchasing', 'approved_by' => 'manajer',
                'items'  => [['PSU-001', 10, 650000], ['CS-001', 10, 550000], ['NET-001', 10, 450000]],
            ],
            [
                'number' => 'PO-202610-0003', 'date' => '2026-10-14', 'supplier' => 'UD Sumber Jaya Teknik',
                'status' => 'Dibatalkan', 'created_by' => 'purchasing',
                'cancelled_by' => 'purchasing', 'cancelled_date' => '2026-10-15', 'cancel_reason' => 'Harga penawaran berubah',
                'items'  => [['NET-002', 5, 1400000]],
            ],
            [
                'number' => 'PO-202610-0004', 'date' => '2026-10-18', 'supplier' => 'PT Erajaya Hardware Supply',
                'status' => 'Approved', 'created_by' => 'purchasing', 'approved_by' => 'manajer',
                'items'  => [['VGA-002', 5, 4500000], ['MON-002', 8, 2100000], ['PER-002', 20, 220000]],
            ],
            [
                'number' => 'PO-202610-0005', 'date' => '2026-10-23', 'supplier' => 'PT Datascrip Komponen',
                'status' => 'Approved', 'created_by' => 'purchasing', 'approved_by' => 'manajer',
                'items'  => [['PSU-002', 10, 1350000], ['CS-002', 8, 1200000], ['PER-003', 10, 750000]],
            ],
            [
                'number' => 'PO-202610-0006', 'date' => '2026-10-28', 'supplier' => 'PT Synnex Metrodata Indonesia',
                'status' => 'Approved', 'created_by' => 'purchasing', 'approved_by' => 'manajer',
                'items'  => [['CPU-002', 8, 1650000], ['RAM-002', 10, 700000], ['STG-001', 15, 600000]],
            ],

            // ── NOVEMBER 2026 (02 - 27 Nov) ─────────────────────────────────────
            [
                'number' => 'PO-202611-0001', 'date' => '2026-11-02', 'supplier' => 'PT Synnex Metrodata Indonesia',
                'status' => 'Approved', 'created_by' => 'purchasing', 'approved_by' => 'manajer',
                'items'  => [['CPU-001', 20, 1700000], ['MB-001', 20, 1500000], ['RAM-001', 40, 350000]],
            ],
            [
                'number' => 'PO-202611-0002', 'date' => '2026-11-05', 'supplier' => 'PT Datascrip Komponen',
                'status' => 'Approved', 'created_by' => 'purchasing', 'approved_by' => 'manajer',
                'items'  => [['STG-001', 30, 600000], ['STG-002', 15, 1100000], ['STG-003', 20, 650000], ['PSU-001', 10, 650000]],
            ],
            [
                'number' => 'PO-202611-0003', 'date' => '2026-11-12', 'supplier' => 'CV Mega Komputindo',
                'status' => 'Draft', 'created_by' => 'purchasing',
                'items'  => [['VGA-001', 5, 3200000], ['CS-001', 10, 550000]],
            ],
            [
                'number' => 'PO-202611-0004', 'date' => '2026-11-06', 'supplier' => 'PT Erajaya Hardware Supply',
                'status' => 'Dibatalkan', 'created_by' => 'purchasing',
                'cancelled_by' => 'purchasing', 'cancelled_date' => '2026-11-07', 'cancel_reason' => 'Supplier kehabisan stok',
                'items'  => [['MON-001', 10, 1350000]],
            ],
            [
                'number' => 'PO-202611-0005', 'date' => '2026-11-17', 'supplier' => 'CV Mega Komputindo',
                'status' => 'Approved', 'created_by' => 'purchasing', 'approved_by' => 'manajer',
                'items'  => [['PSU-002', 8, 1350000], ['CS-002', 6, 1200000], ['PER-002', 15, 220000]],
            ],
            [
                'number' => 'PO-202611-0006', 'date' => '2026-11-22', 'supplier' => 'PT Erajaya Hardware Supply',
                'status' => 'Approved', 'created_by' => 'purchasing', 'approved_by' => 'manajer',
                'items'  => [['VGA-002', 4, 4500000], ['MON-002', 6, 2100000], ['PER-003', 8, 750000]],
            ],
            [
                'number' => 'PO-202611-0007', 'date' => '2026-11-27', 'supplier' => 'UD Sumber Jaya Teknik',
                'status' => 'Approved', 'created_by' => 'purchasing', 'approved_by' => 'manajer',
                'items'  => [['NET-001', 10, 450000], ['NET-002', 5, 1400000]],
            ],

            // ── DESEMBER 2026 (s/d 02 Des) ─────────────────────────────────────────
            [
                'number' => 'PO-202612-0001', 'date' => '2026-12-02', 'supplier' => 'PT Datascrip Komponen',
                'status' => 'Approved', 'created_by' => 'purchasing', 'approved_by' => 'manajer',
                'items'  => [['MON-001', 10, 1350000], ['PER-001', 15, 280000], ['NET-002', 6, 1400000]],
            ],
        ];

        $logger = new MasterLogger($this->db);

        foreach ($orders as $o) {
            if ($this->db->table('purchase_orders')->where('po_number', $o['number'])->countAllResults() > 0) {
                continue;
            }

            $this->db->transStart();

            $initialTotal = 0;
            $finalTotal   = 0;
            $itemsLog     = [];

            foreach ($o['items'] as $itemRow) {
                $code         = $itemRow[0];
                $qty          = (int) $itemRow[1];
                $price        = (float) $itemRow[2];
                $cancelMeta   = $itemRow[3] ?? [];
                $cancelledQty = (int) ($cancelMeta['cancelled_qty'] ?? 0);
                $effectiveQty = max(0, $qty - $cancelledQty);
                $productId    = $this->productId($code);

                $initialTotal += $qty * $price;
                $finalTotal   += $effectiveQty * $price;

                $itemsLog[] = [
                    'product_id' => $productId,
                    'quantity'   => $qty,
                    'unit_price' => number_format($price, 2, '.', ''),
                    'subtotal'   => number_format($qty * $price, 2, '.', ''),
                ];
            }

            $supplierId  = $this->idByName('suppliers', $o['supplier']);
            $creatorId   = $this->userId($o['created_by']);
            $createdAt   = $o['date'] . ' 09:00:00+07';
            $approvedBy  = isset($o['approved_by']) ? $this->userId($o['approved_by']) : null;
            $approvedAt  = isset($o['approved_by']) ? $o['date'] . ' 14:00:00+07' : null;
            $cancelledBy = isset($o['cancelled_by']) ? $this->userId($o['cancelled_by']) : null;
            $cancelledAt = isset($o['cancelled_by']) ? $o['cancelled_date'] . ' 10:00:00+07' : null;

            $this->db->table('purchase_orders')->insert([
                'po_number'     => $o['number'],
                'po_date'       => $o['date'],
                'supplier_id'   => $supplierId,
                'status'        => $o['status'],
                'total_amount'  => $finalTotal,
                'created_by'    => $creatorId,
                'created_at'    => $createdAt,
                'approved_by'   => $approvedBy,
                'approved_at'   => $approvedAt,
                'cancelled_by'  => $cancelledBy,
                'cancelled_at'  => $cancelledAt,
                'cancel_reason' => $o['cancel_reason'] ?? null,
            ]);
            $poId = (int) $this->db->insertID();

            // Log 1: Pembuatan PO (selalu berawal dari Draft)
            $logger->log(
                'purchase_order',
                $poId,
                $o['number'],
                MasterLogger::CREATE,
                null,
                [
                    'po_number'    => $o['number'],
                    'po_date'      => $o['date'],
                    'supplier_id'  => $supplierId,
                    'status'       => 'Draft',
                    'total_amount' => number_format($initialTotal, 2, '.', ''),
                    'items'        => $itemsLog,
                ],
                $creatorId,
                'seeder',
                $createdAt
            );

            // Log 2: Persetujuan PO (jika Approved)
            if ($approvedBy !== null) {
                $logger->log(
                    'purchase_order',
                    $poId,
                    $o['number'],
                    MasterLogger::UPDATE,
                    ['status' => 'Draft', 'approved_by' => null],
                    ['status' => 'Approved', 'approved_by' => $approvedBy],
                    $approvedBy,
                    'seeder',
                    $approvedAt
                );
            }

            foreach ($o['items'] as $itemRow) {
                $code         = $itemRow[0];
                $qty          = (int) $itemRow[1];
                $price        = (float) $itemRow[2];
                $cancelMeta   = $itemRow[3] ?? [];
                $cancelledQty = (int) ($cancelMeta['cancelled_qty'] ?? 0);
                $effectiveQty = max(0, $qty - $cancelledQty);
                $productId    = $this->productId($code);
                $itemCancelBy = $cancelledQty > 0 ? $this->userId($cancelMeta['cancelled_by']) : null;
                $itemCancelAt = $cancelledQty > 0 ? ($cancelMeta['cancelled_at'] ?? $o['date'] . ' 15:00:00+07') : null;

                $this->db->table('purchase_order_items')->insert([
                    'purchase_order_id' => $poId,
                    'product_id'        => $productId,
                    'quantity'          => $qty,
                    'cancelled_qty'     => $cancelledQty,
                    'unit_price'        => $price,
                    'subtotal'          => $effectiveQty * $price,
                    'cancel_reason'     => $cancelledQty > 0 ? ($cancelMeta['cancel_reason'] ?? null) : null,
                    'cancelled_by'      => $itemCancelBy,
                    'cancelled_at'      => $itemCancelAt,
                ]);
                $poItemId = (int) $this->db->insertID();

                if ($cancelledQty > 0) {
                    $logger->log(
                        'purchase_order',
                        $poId,
                        $o['number'],
                        MasterLogger::UPDATE,
                        [
                            'cancelled_item' => ['item_id' => $poItemId, 'product_id' => $productId, 'cancelled_qty' => 0],
                            'total_amount'   => number_format($initialTotal, 2, '.', ''),
                        ],
                        [
                            'cancelled_item' => [
                                'item_id'       => $poItemId,
                                'product_id'    => $productId,
                                'cancelled_qty' => $cancelledQty,
                                'cancel_reason' => $cancelMeta['cancel_reason'] ?? null,
                            ],
                            'total_amount' => number_format($finalTotal, 2, '.', ''),
                        ],
                        $itemCancelBy,
                        'seeder',
                        $itemCancelAt
                    );
                }
            }

            // Log 3: Pembatalan PO (jika Dibatalkan)
            if ($o['status'] === 'Dibatalkan' && $cancelledBy !== null) {
                $logger->log(
                    'purchase_order',
                    $poId,
                    $o['number'],
                    MasterLogger::UPDATE,
                    ['status' => $approvedBy !== null ? 'Approved' : 'Draft', 'cancelled_by' => null, 'cancel_reason' => null],
                    ['status' => 'Dibatalkan', 'cancelled_by' => $cancelledBy, 'cancel_reason' => $o['cancel_reason'] ?? null],
                    $cancelledBy,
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

    private function idByName(string $table, string $name): int
    {
        $row = $this->db->table($table)->where('name', $name)->get()->getRowArray();
        return $row['id'] ?? throw new RuntimeException("'$name' tidak ada di tabel $table.");
    }
}