<?php

namespace App\Models;

use App\Libraries\MasterLogger;
use App\Services\DocumentNumberService;
use CodeIgniter\Database\Exceptions\DatabaseException;
use CodeIgniter\Model;
use Config\Documents;

/**
 * Akses data Purchase Order dan itemnya (UC-07, UC-08).
 * Semua query memakai Query Builder / query parameterized (NFR-02).
 * Model ini TIDAK menyentuh stok: PO Draft/Approved tidak mengubah stok (BR-01).
 */
class PurchaseOrderModel extends Model
{
    protected $table         = 'purchase_orders';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $useTimestamps = false; // updated_at diisi manual (now() dari PostgreSQL)

    private ?MasterLogger $logger = null;

    private function logger(): MasterLogger
    {
        return $this->logger ??= new MasterLogger($this->db);
    }

    /** @return list<array<string,mixed>> */
    private static function formatItemsForLog(array $items): array
    {
        return array_map(static fn (array $it): array => [
            'product_id' => (int) $it['product_id'],
            'quantity'   => (int) $it['quantity'],
            'unit_price' => (string) $it['unit_price'],
            'subtotal'   => (string) $it['subtotal'],
        ], $items);
    }

    /**
     * Daftar PO + nama supplier, 10 baris per halaman, terbaru di atas (NFR-11).
     * $search mencari di nomor PO atau nama supplier; $status memfilter status (NFR-13). Pager di $this->pager.
     */
    public function listPage(string $search = '', string $status = '', int $perPage = 10): array
    {
        $this->select(
            'purchase_orders.id, purchase_orders.po_number, purchase_orders.po_date,
             purchase_orders.status, purchase_orders.total_amount, s.name AS supplier_name,
             purchase_orders.cancel_reason',
            false
        )->join('suppliers s', 's.id = purchase_orders.supplier_id');

        if ($status !== '') {
            $this->where('purchase_orders.status', $status);
        }
        if ($search !== '') {
            $this->groupStart()
                ->like('purchase_orders.po_number', $search, 'both', null, true)
                ->orLike('s.name', $search, 'both', null, true)
                ->groupEnd();
        }

        $rows = $this->orderBy('purchase_orders.po_date', 'DESC')
            ->orderBy('purchase_orders.id', 'DESC')
            ->paginate($perPage);

        foreach ($rows as &$row) {
            $row['id'] = (int) $row['id'];
        }

        return $rows;
    }

    /**
     * Daftar PO Approved yang masih memiliki sisa kuantitas efektif belum diterima (UC-09 langkah 1, UI-07 untuk Gudang).
     * Sisa dihitung dari (quantity - cancelled_qty) dikurangi item GR berstatus Aktif. Pager di $this->pager.
     */
    public function listReceivable(string $search = '', int $perPage = 10): array
    {
        $active = Documents::GR_ACTIVE;

        $this->select(
            'purchase_orders.id, purchase_orders.po_number, purchase_orders.po_date,
             purchase_orders.status, purchase_orders.total_amount, s.name AS supplier_name',
            false
        )->join('suppliers s', 's.id = purchase_orders.supplier_id')
            ->where('purchase_orders.status', Documents::PO_APPROVED)
            ->where(
                "EXISTS (SELECT 1 FROM purchase_order_items poi
                         WHERE poi.purchase_order_id = purchase_orders.id
                           AND (poi.quantity - poi.cancelled_qty) > COALESCE((SELECT SUM(gri.quantity_received)
                                                                              FROM goods_receipt_items gri
                                                                              JOIN goods_receipts gr ON gr.id = gri.goods_receipt_id
                                                                              WHERE gri.purchase_order_item_id = poi.id
                                                                                AND gr.status = '{$active}'), 0))",
                null,
                false
            );

        if ($search !== '') {
            $this->groupStart()
                ->like('purchase_orders.po_number', $search, 'both', null, true)
                ->orLike('s.name', $search, 'both', null, true)
                ->groupEnd();
        }

        $rows = $this->orderBy('purchase_orders.po_date', 'ASC') // yang paling lama menunggu di atas
            ->orderBy('purchase_orders.id', 'ASC')
            ->paginate($perPage);

        foreach ($rows as &$row) {
            $row['id'] = (int) $row['id'];
        }

        return $rows;
    }

    /** Riwayat GR sebuah PO (nomor, tanggal, status, total kuantitas). Kosong bila tabel GR belum ada. */
    public function receiptsOf(int $poId): array
    {
        if (! $this->db->tableExists('goods_receipts') || ! $this->db->tableExists('goods_receipt_items')) {
            return [];
        }

        $rows = $this->db->query(
            'SELECT gr.id, gr.gr_number, gr.receipt_date, gr.status,
                    (SELECT COALESCE(SUM(i.quantity_received), 0) FROM goods_receipt_items i WHERE i.goods_receipt_id = gr.id) AS total_qty
             FROM goods_receipts gr
             WHERE gr.purchase_order_id = ?
             ORDER BY gr.receipt_date DESC, gr.id DESC',
            [$poId]
        )->getResultArray();

        foreach ($rows as &$r) {
            $r['id']        = (int) $r['id'];
            $r['total_qty'] = (int) $r['total_qty'];
        }

        return $rows;
    }

    /** Header PO beserta nama supplier dan pengguna pencatat/penyetuju. */
    public function findById(int $id): ?array
    {
        $row = $this->db->table('purchase_orders po')
            ->select(
                'po.id, po.po_number, po.po_date, po.supplier_id, po.status, po.total_amount,
                 po.created_at, po.approved_at, po.cancelled_at, po.cancel_reason,
                 s.name AS supplier_name, cu.full_name AS created_by_name,
                 au.full_name AS approved_by_name, xu.full_name AS cancelled_by_name',
                false
            )
            ->join('suppliers s', 's.id = po.supplier_id')
            ->join('users cu', 'cu.id = po.created_by')
            ->join('users au', 'au.id = po.approved_by', 'left')
            ->join('users xu', 'xu.id = po.cancelled_by', 'left')
            ->where('po.id', $id)
            ->get()->getRowArray();

        if (! $row) {
            return null;
        }
        $row['id']          = (int) $row['id'];
        $row['supplier_id'] = (int) $row['supplier_id'];

        return $row;
    }

    /**
     * Item PO beserta kuantitas yang sudah diterima (dari GR berstatus Aktif) dan informasi pembatalan per baris.
     * Sisa tidak disimpan, dihitung di Service dari (quantity - cancelled_qty - received).
     */
    public function itemsOf(int $poId): array
    {
        $received = '0';
        if ($this->db->tableExists('goods_receipt_items') && $this->db->tableExists('goods_receipts')) {
            $active   = Documents::GR_ACTIVE;
            $received = "(SELECT COALESCE(SUM(gri.quantity_received), 0)
                        FROM goods_receipt_items gri
                        JOIN goods_receipts gr ON gr.id = gri.goods_receipt_id
                        WHERE gri.purchase_order_item_id = poi.id AND gr.status = '{$active}')";
        }

        $rows = $this->db->query(
            "SELECT poi.id, poi.product_id, p.code, p.name,
                    u.code AS unit,
                    poi.quantity, poi.cancelled_qty, poi.unit_price, poi.subtotal,
                    poi.cancel_reason, poi.cancelled_at, xu.full_name AS cancelled_by_name,
                    poi.price_master, poi.price_approved_by, poi.price_approved_at,
                    pu.full_name AS price_approved_by_name,
                    {$received} AS received
            FROM purchase_order_items poi
            JOIN products p ON p.id = poi.product_id
            JOIN units u ON u.id = p.unit_id
            LEFT JOIN users xu ON xu.id = poi.cancelled_by
            LEFT JOIN users pu ON pu.id = poi.price_approved_by
            WHERE poi.purchase_order_id = ?
            ORDER BY poi.id",
            [$poId]
        )->getResultArray();

        foreach ($rows as &$r) {
            $r['id']            = (int) $r['id'];
            $r['product_id']    = (int) $r['product_id'];
            $r['quantity']      = (int) $r['quantity'];
            $r['cancelled_qty'] = (int) $r['cancelled_qty'];
            $r['received']      = (int) $r['received'];
        }

        return $rows;
    }

    /** Pilihan supplier untuk form, urut nama. */
    public function supplierOptions(): array
    {
        return $this->db->table('suppliers')->select('id, name')
            ->orderBy('lower(name)', 'ASC', false)->orderBy('id', 'ASC')
            ->get()->getResultArray();
    }

    /**
     * Produk untuk pilihan di form Purchase Order.
     * Kolom yang dibutuhkan form.php: id, code, name, unit, purchase_price,
     * max_stock (NULL = tanpa batas atas) dan available_room (sisa kapasitas
     * = max_stock - stok - PO yang masih menunggu; NULL bila tanpa batas atas).
     * Sisa kapasitas diambil dari ProductModel::stockCapacityFor() supaya angkanya
     * sama dengan pemeriksaan di PurchaseOrderService::checkStockLimits().
     */
    public function productOptions(): array
    {
        $rows = $this->db->query(
            'SELECT p.id, p.code, p.name, u.code AS unit,
                    p.purchase_price, p.max_stock
               FROM products p
               JOIN units u ON u.id = p.unit_id
           ORDER BY lower(p.name) ASC, p.id ASC'
        )->getResultArray();

        if ($rows === []) {
            return [];
        }

        $capacity = (new ProductModel())->stockCapacityFor(array_map('intval', array_column($rows, 'id')));

        foreach ($rows as &$r) {
            $r['id']        = (int) $r['id'];
            $r['max_stock'] = $r['max_stock'] !== null ? (int) $r['max_stock'] : null;

            $cap                 = $capacity[$r['id']] ?? null;
            $r['available_room'] = ($r['max_stock'] !== null && $cap !== null)
                ? (int) $cap['available_room']
                : null;
        }
        unset($r);

        return $rows;
    }

    public function supplierExists(int $id): bool
    {
        $row = $this->db->table('suppliers')->select('id')->where('id', $id)->get()->getRowArray();

        return ! empty($row);
    }

    /** @return int[] id produk (dari $ids) yang benar-benar ada di master data */
    public function existingProductIds(array $ids): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        if ($ids === []) {
            return [];
        }

        $rows = $this->db->table('products')->select('id')->whereIn('id', $ids)->get()->getResultArray();

        return array_map(static fn ($r) => (int) $r['id'], $rows);
    }

    /** @return array<int,string> product_id => harga beli master */
    public function purchasePrices(array $ids): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        if ($ids === []) {
            return [];
        }

        $rows = $this->db->table('products')->select('id, purchase_price')->whereIn('id', $ids)->get()->getResultArray();

        return array_column($rows, 'purchase_price', 'id');
    }

    /**
     * Simpan header + seluruh item dalam satu transaction (BR-08). Nomor PO dibuat di dalam
     * transaction yang sama agar aman dari nomor ganda. Gagal di mana pun = rollback penuh.
     *
     * @param array{po_date:string,supplier_id:int,total_amount:string,created_by:int} $h
     * @param list<array{product_id:int,quantity:int,unit_price:string,subtotal:string}> $items
     *
     * @return array{id:int, po_number:string}
     */
    public function createWithItems(array $h, array $items, ?DocumentNumberService $numbers = null): array
    {
        $numbers ??= new DocumentNumberService();

        $this->db->transBegin();

        try {
            $number = $numbers->next('purchase_order', $h['po_date']);

            $row = $this->run(
                'INSERT INTO purchase_orders (po_number, po_date, supplier_id, status, total_amount, created_by)
                 VALUES (?, ?, ?, ?, ?, ?) RETURNING id',
                [$number, $h['po_date'], $h['supplier_id'], Documents::PO_DRAFT, $h['total_amount'], $h['created_by']]
            )->getRowArray();
            $id = (int) $row['id'];

            foreach ($items as $it) {
                $this->insertItem($id, $it);
            }

            $this->logger()->log(
                'purchase_order',
                $id,
                $number,
                MasterLogger::CREATE,
                null,
                [
                    'po_number'    => $number,
                    'po_date'      => $h['po_date'],
                    'supplier_id'  => (int) $h['supplier_id'],
                    'status'       => Documents::PO_DRAFT,
                    'total_amount' => (string) $h['total_amount'],
                    'items'        => self::formatItemsForLog($items),
                ],
                (int) $h['created_by']
            );

            $this->db->transCommit();

            return ['id' => $id, 'po_number' => $number];
        } catch (\Throwable $e) {
            $this->db->transRollback();

            throw $e;
        }
    }

    /**
     * Setujui PO: Draft menjadi Approved, pengguna dan waktu persetujuan tercatat (UC-08, VR-25).
     * Baris PO dikunci (FOR UPDATE) agar dua persetujuan bersamaan tidak sama-sama lolos.
     * Stok tidak disentuh (BR-01).
     *
     * @return string 'ok' | 'not_found' | 'not_draft' | 'no_items'
     */
    public function approve(int $id, int $userId): string
    {
        $this->db->transBegin();

        try {
            $row = $this->run('SELECT po_number, status, approved_by FROM purchase_orders WHERE id = ? FOR UPDATE', [$id])->getRowArray();
            if (! $row) {
                $this->db->transRollback();

                return 'not_found';
            }
            if ($row['status'] !== Documents::PO_DRAFT) {
                $this->db->transRollback();

                return 'not_draft';
            }

            $has = $this->run('SELECT 1 FROM purchase_order_items WHERE purchase_order_id = ? LIMIT 1', [$id])->getRowArray();
            if (! $has) {
                $this->db->transRollback();

                return 'no_items';
            }

            $this->run(
                'UPDATE purchase_orders SET status = ?, approved_by = ?, approved_at = now(), updated_at = now() WHERE id = ?',
                [Documents::PO_APPROVED, $userId, $id]
            );

            $this->logger()->log(
                'purchase_order',
                $id,
                (string) $row['po_number'],
                MasterLogger::UPDATE,
                ['status' => $row['status'], 'approved_by' => $row['approved_by']],
                ['status' => Documents::PO_APPROVED, 'approved_by' => $userId],
                $userId
            );

            $this->db->transCommit();

            return 'ok';
        } catch (\Throwable $e) {
            $this->db->transRollback();

            throw $e;
        }
    }

    /**
     * Batalkan PO: Draft/Approved → Dibatalkan, dengan syarat tidak ada GR aktif.
     * Baris dikunci FOR UPDATE agar dua pembatalan bersamaan tidak lolos.
     *
     * @return string 'ok' | 'not_found' | 'not_cancellable' | 'has_active_gr'
     */
    public function cancel(int $id, int $userId, string $reason): string
    {
        $this->db->transBegin();

        try {
            $row = $this->run(
                'SELECT po_number, status, cancelled_by, cancel_reason FROM purchase_orders WHERE id = ? FOR UPDATE',
                [$id]
            )->getRowArray();

            if (! $row) {
                $this->db->transRollback();
                return 'not_found';
            }

            if (! in_array($row['status'], [Documents::PO_DRAFT, Documents::PO_APPROVED], true)) {
                $this->db->transRollback();
                return 'not_cancellable';
            }

            // Cegah pembatalan PO jika masih ada GR aktif (BR: stok sudah berubah karena GR)
            $active = Documents::GR_ACTIVE;
            $hasGr  = $this->run(
                'SELECT 1 FROM goods_receipts WHERE purchase_order_id = ? AND status = ? LIMIT 1',
                [$id, $active]
            )->getRowArray();
            if ($hasGr) {
                $this->db->transRollback();
                return 'has_active_gr';
            }

            $this->run(
                'UPDATE purchase_orders
                    SET status = ?, cancelled_by = ?, cancelled_at = now(),
                        cancel_reason = ?, updated_at = now()
                WHERE id = ?',
                [Documents::PO_CANCELLED, $userId, $reason, $id]
            );

            $this->logger()->log(
                'purchase_order',
                $id,
                (string) $row['po_number'],
                MasterLogger::UPDATE,
                [
                    'status'        => $row['status'],
                    'cancelled_by'  => $row['cancelled_by'],
                    'cancel_reason' => $row['cancel_reason'],
                ],
                [
                    'status'        => Documents::PO_CANCELLED,
                    'cancelled_by'  => $userId,
                    'cancel_reason' => $reason,
                ],
                $userId
            );

            $this->db->transCommit();
            return 'ok';
        } catch (\Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    /**
     * Tutup sebagian / batalkan sisa item PO (short-close) pada status Approved.
     * Kuantitas asli tidak diubah; subtotal & total_amount PO dihitung ulang dari kuantitas efektif.
     * Bila seluruh item PO dibatalkan penuh dan tidak ada GR aktif, status PO diubah ke Dibatalkan.
     *
     * @return array{status: string, max?: int}
     */
    public function cancelItem(int $poId, int $itemId, int $cancelQty, int $userId, string $reason): array
    {
        $this->db->transBegin();

        try {
            $po = $this->run(
                'SELECT po_number, status, total_amount, cancelled_by, cancel_reason FROM purchase_orders WHERE id = ? FOR UPDATE',
                [$poId]
            )->getRowArray();

            if (! $po) {
                $this->db->transRollback();
                return ['status' => 'not_found'];
            }

            if ($po['status'] !== Documents::PO_APPROVED) {
                $this->db->transRollback();
                return ['status' => 'not_approved'];
            }

            $item = $this->run(
                'SELECT id, product_id, quantity, cancelled_qty, unit_price
                   FROM purchase_order_items
                  WHERE id = ? AND purchase_order_id = ?
                  FOR UPDATE',
                [$itemId, $poId]
            )->getRowArray();

            if (! $item) {
                $this->db->transRollback();
                return ['status' => 'item_not_found'];
            }

            $received = 0;
            if ($this->db->tableExists('goods_receipt_items') && $this->db->tableExists('goods_receipts')) {
                $grRow = $this->run(
                    'SELECT COALESCE(SUM(gri.quantity_received), 0) AS total
                       FROM goods_receipt_items gri
                       JOIN goods_receipts gr ON gr.id = gri.goods_receipt_id
                      WHERE gri.purchase_order_item_id = ? AND gr.status = ?',
                    [$itemId, Documents::GR_ACTIVE]
                )->getRowArray();
                $received = (int) ($grRow['total'] ?? 0);
            }

            $qty          = (int) $item['quantity'];
            $prevCancel   = (int) $item['cancelled_qty'];
            $maxCancelQty = max(0, $qty - $prevCancel - $received);

            if ($cancelQty < 1 || $cancelQty > $maxCancelQty) {
                $this->db->transRollback();
                return ['status' => 'invalid_qty', 'max' => $maxCancelQty];
            }

            $newCancelledQty = $prevCancel + $cancelQty;
            $effectiveQty    = $qty - $newCancelledQty;

            $this->run(
                "UPDATE purchase_order_items
                    SET cancelled_qty = ?,
                        subtotal      = (?::numeric * unit_price),
                        cancel_reason = CASE
                            WHEN cancel_reason IS NULL OR cancel_reason = '' THEN ?
                            ELSE cancel_reason || ' | ' || ?
                        END,
                        cancelled_by  = ?,
                        cancelled_at  = now()
                  WHERE id = ?",
                [$newCancelledQty, $effectiveQty, $reason, $reason, $userId, $itemId]
            );

            $this->run(
                'UPDATE purchase_orders
                    SET total_amount = COALESCE((
                            SELECT SUM((quantity - cancelled_qty) * unit_price)
                              FROM purchase_order_items
                             WHERE purchase_order_id = ?
                        ), 0),
                        updated_at = now()
                  WHERE id = ?',
                [$poId, $poId]
            );

            $activeRow = $this->run(
                'SELECT COALESCE(SUM(quantity - cancelled_qty), 0) AS total_effective
                   FROM purchase_order_items
                  WHERE purchase_order_id = ?',
                [$poId]
            )->getRowArray();

            $hasActiveGr = $this->run(
                'SELECT 1 FROM goods_receipts WHERE purchase_order_id = ? AND status = ? LIMIT 1',
                [$poId, Documents::GR_ACTIVE]
            )->getRowArray();

            $autoCancelled = false;
            if ((int) ($activeRow['total_effective'] ?? 0) === 0 && ! $hasActiveGr) {
                $autoCancelled = true;
                $this->run(
                    'UPDATE purchase_orders
                        SET status = ?, cancelled_by = ?, cancelled_at = now(),
                            cancel_reason = ?, updated_at = now()
                      WHERE id = ?',
                    [Documents::PO_CANCELLED, $userId, $reason, $poId]
                );
            }

            $newPo = $this->run(
                'SELECT total_amount FROM purchase_orders WHERE id = ?',
                [$poId]
            )->getRowArray();

            $oldLog = [
                'cancelled_item' => [
                    'item_id'       => $itemId,
                    'product_id'    => (int) $item['product_id'],
                    'cancelled_qty' => $prevCancel,
                ],
                'total_amount' => (string) $po['total_amount'],
            ];
            $newLog = [
                'cancelled_item' => [
                    'item_id'       => $itemId,
                    'product_id'    => (int) $item['product_id'],
                    'cancelled_qty' => $newCancelledQty,
                    'cancel_reason' => $reason,
                ],
                'total_amount' => (string) ($newPo['total_amount'] ?? $po['total_amount']),
            ];
            if ($autoCancelled) {
                $oldLog['status']        = $po['status'];
                $oldLog['cancelled_by']  = $po['cancelled_by'];
                $oldLog['cancel_reason'] = $po['cancel_reason'];
                $newLog['status']        = Documents::PO_CANCELLED;
                $newLog['cancelled_by']  = $userId;
                $newLog['cancel_reason'] = $reason;
            }

            $this->logger()->log(
                'purchase_order',
                $poId,
                (string) $po['po_number'],
                MasterLogger::UPDATE,
                $oldLog,
                $newLog,
                $userId
            );

            $this->db->transCommit();
            return ['status' => 'ok'];
        } catch (\Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    /**
     * Ubah header PO dan itemnya. Hanya boleh untuk status Draft.
     * Item lama dihapus, item baru dimasukkan (replace).
     *
     * @return string 'ok' | 'not_found' | 'not_draft'
     */
    public function updateWithItems(int $id, array $h, array $items, int $userId = 0): string
    {
        $this->db->transBegin();
        try {
            // Kunci baris PO
            $row = $this->run(
                'SELECT po_number, po_date, supplier_id, total_amount, status FROM purchase_orders WHERE id = ? FOR UPDATE',
                [$id]
            )->getRowArray();
            if (! $row) {
                $this->db->transRollback();
                return 'not_found';
            }
            if ($row['status'] !== Documents::PO_DRAFT) {
                $this->db->transRollback();
                return 'not_draft';
            }

            $oldItems = $this->run(
                'SELECT product_id, quantity, unit_price, subtotal FROM purchase_order_items WHERE purchase_order_id = ? ORDER BY id',
                [$id]
            )->getResultArray();

            // 1. Update Header
            $this->run(
                'UPDATE purchase_orders 
                 SET po_date = ?, supplier_id = ?, total_amount = ?, updated_at = now() 
                 WHERE id = ?',
                [$h['po_date'], $h['supplier_id'], $h['total_amount'], $id]
            );

            // 2. Hapus Item Lama
            $this->run('DELETE FROM purchase_order_items WHERE purchase_order_id = ?', [$id]);

            // 3. Masukkan Item Baru
            foreach ($items as $it) {
                $this->insertItem($id, $it);
            }

            $oldSnap = [
                'po_date'      => (string) $row['po_date'],
                'supplier_id'  => (int) $row['supplier_id'],
                'total_amount' => (string) $row['total_amount'],
                'items'        => self::formatItemsForLog($oldItems),
            ];
            $newSnap = [
                'po_date'      => (string) $h['po_date'],
                'supplier_id'  => (int) $h['supplier_id'],
                'total_amount' => (string) $h['total_amount'],
                'items'        => self::formatItemsForLog($items),
            ];
            [$oldDiff, $newDiff] = MasterLogger::diff($oldSnap, $newSnap);
            $actorId = $userId > 0 ? $userId : (int) ($h['created_by'] ?? 0);
            if ($newDiff !== [] && $actorId > 0) {
                $this->logger()->log(
                    'purchase_order',
                    $id,
                    (string) $row['po_number'],
                    MasterLogger::UPDATE,
                    $oldDiff,
                    $newDiff,
                    $actorId
                );
            }

            $this->db->transCommit();
            return 'ok';
        } catch (\Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    private function insertItem(int $poId, array $it): void
    {
        $this->run(
            'INSERT INTO purchase_order_items
                (purchase_order_id, product_id, quantity, unit_price, subtotal,
                 price_master, price_approved_by, price_approved_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [
                $poId, $it['product_id'], $it['quantity'], $it['unit_price'], $it['subtotal'],
                $it['price_master'] ?? null, $it['price_approved_by'] ?? null, $it['price_approved_at'] ?? null,
            ]
        );
    }

    /** Jalankan query; bila driver mengembalikan false (DBDebug mati), ubah menjadi exception agar rollback. */
    private function run(string $sql, array $binds = [])
    {
        $result = $this->db->query($sql, $binds);
        if ($result === false) {
            throw new DatabaseException($this->db->error()['message'] ?? 'Query gagal dijalankan.');
        }

        return $result;
    }
}