<?php

namespace App\Models;

use App\Libraries\MasterLogger;
use CodeIgniter\Model;

/**
 * Akses data produk (UC-04). Semua query memakai Query Builder / query parameterized (NFR-02).
 * Penulisan produk selalu bersama baris stock_balances (stok awal 0) dalam satu transaction (BR-08).
 * Setiap tambah/ubah/hapus juga dicatat ke master_logs dalam transaction yang sama.
 */
class ProductModel extends Model
{
    protected $table         = 'products';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $useTimestamps = false;

    /** Kolom yang dicatat ke master_logs (sama dengan yang dicatat ProductSeeder). */
    private const LOG_FIELDS = [
        'code', 'name', 'unit_id', 'purchase_price', 'selling_price',
        'category_id', 'min_stock', 'max_stock',
    ];

    private ?MasterLogger $logger = null;

    private function logger(): MasterLogger
    {
        // Pakai koneksi yang sama dengan model, supaya log ikut transaction yang sedang berjalan
        return $this->logger ??= new MasterLogger($this->db);
    }

    /**
     * Snapshot untuk log, dengan tipe dinormalkan supaya perbandingan old/new akurat:
     * NUMERIC dari DB berbentuk "1700000.00" sedangkan input bisa "1700000", jadi harga dibakukan
     * ke 2 desimal agar tidak tercatat sebagai perubahan palsu.
     */
    private function logSnapshot(array $row): array
    {
        $s = MasterLogger::snapshot($row, self::LOG_FIELDS) ?? [];

        foreach (['unit_id', 'category_id', 'min_stock'] as $k) {
            $s[$k] = (int) $s[$k];
        }
        $s['max_stock'] = $s['max_stock'] === null ? null : (int) $s['max_stock'];

        foreach (['purchase_price', 'selling_price'] as $k) {
            $s[$k] = number_format((float) $s[$k], 2, '.', '');
        }

        return $s;
    }

    public function listPage(string $search = '', int $perPage = 10): array
    {
        $this->select(
            'products.id, products.code, products.name,
            products.purchase_price, products.selling_price,
            products.min_stock, products.max_stock,
            c.name AS category_name,
            u.code AS unit_code, u.name AS unit_name',
            false
        )
            ->join('categories c', 'c.id = products.category_id', 'left')
            ->join('units u', 'u.id = products.unit_id', 'left');

        if ($search !== '') {
            $this->groupStart()
                ->like('products.code', $search, 'both', null, true)
                ->orLike('products.name', $search, 'both', null, true)
                ->groupEnd();
        }

        $rows = $this->orderBy('lower(products.name)', 'ASC', false)
            ->orderBy('products.id', 'ASC')
            ->paginate($perPage);

        foreach ($rows as &$row) {
            $row['id'] = (int) $row['id'];
        }

        return $rows;
    }

    public function findById(int $id): ?array
    {
        $row = $this->db->table('products p')
            ->select('p.id, p.code, p.name, p.unit_id,
                    p.purchase_price, p.selling_price,
                    p.min_stock, p.max_stock,
                    p.category_id, u.code AS unit_code, u.name AS unit_name')
            ->join('units u', 'u.id = p.unit_id', 'left')
            ->where('p.id', $id)
            ->get()->getRowArray();

        if (! $row) {
            return null;
        }
        $row['id']          = (int) $row['id'];
        $row['category_id'] = (int) $row['category_id'];
        $row['unit_id']     = (int) $row['unit_id'];
        $row['min_stock']   = (int) $row['min_stock'];
        $row['max_stock']   = $row['max_stock'] !== null ? (int) $row['max_stock'] : null;

        return $row;
    }

    /**
     * Opsi kategori untuk form produk: id, name, code, dan next_code (pratinjau kode produk berikutnya,
     * mis. CPU-003). Kode final tetap dibuat di insertProduct() agar aman saat dua Admin menyimpan bersamaan.
     */
    public function categoryOptions(): array
    {
        $rows = $this->db->query(<<<'SQL'
            SELECT c.id, c.name, c.code,
                   COALESCE((
                       SELECT MAX(substring(upper(p.code) from ('^' || c.code || '-([0-9]{1,9})$'))::int)
                       FROM products p
                       WHERE upper(p.code) ~ ('^' || c.code || '-[0-9]{1,9}$')
                   ), 0) + 1 AS next_number
            FROM categories c
            ORDER BY lower(c.name) ASC, c.id ASC
SQL)->getResultArray();

        foreach ($rows as &$r) {
            $r['id']        = (int) $r['id'];
            $r['next_code'] = self::formatCode($r['code'], (int) $r['next_number']);
            unset($r['next_number']);
        }

        return $rows;
    }

    /** Format kode produk: AWALAN-001 (3 digit, otomatis melebar bila lebih dari 999). */
    public static function formatCode(string $prefix, int $number): string
    {
        return $prefix . '-' . str_pad((string) $number, 3, '0', STR_PAD_LEFT);
    }

    /** Kode produk berikutnya untuk awalan kategori (nomor tertinggi yang ada + 1, lintas semua produk). */
    private function nextCode(string $prefix): string
    {
        $prefix  = strtoupper($prefix);
        $pattern = '^' . $prefix . '-([0-9]{1,9})$';

        $row = $this->db->query(
            'SELECT COALESCE(MAX(substring(upper(code) from ?)::int), 0) AS n
             FROM products WHERE upper(code) ~ ?',
            [$pattern, $pattern]
        )->getRowArray();

        return self::formatCode($prefix, ((int) ($row['n'] ?? 0)) + 1);
    }

    public function unitOptions(): array
    {
        return $this->db->table('units')->select('id, code, name')
            ->orderBy('name', 'ASC')->orderBy('id', 'ASC')
            ->get()->getResultArray();
    }

    public function categoryExists(int $id): bool
    {
        return ! empty($this->db->table('categories')->select('id')->where('id', $id)->get()->getRowArray());
    }

    public function unitExists(int $id): bool
    {
        return ! empty($this->db->table('units')->select('id')->where('id', $id)->get()->getRowArray());
    }

    public function codeExists(string $code, ?int $exceptId = null): bool
    {
        if ($exceptId === null) {
            $row = $this->db->query('SELECT 1 FROM products WHERE lower(code) = lower(?) LIMIT 1', [$code])->getRowArray();
        } else {
            $row = $this->db->query('SELECT 1 FROM products WHERE lower(code) = lower(?) AND id <> ? LIMIT 1', [$code, $exceptId])->getRowArray();
        }

        return ! empty($row);
    }

    public function isUsed(int $id): bool
    {
        foreach (['purchase_order_items', 'sales_order_items', 'stock_movements'] as $table) {
            if (! $this->db->tableExists($table)) {
                continue;
            }
            $row = $this->db->query("SELECT 1 FROM {$table} WHERE product_id = ? LIMIT 1", [$id])->getRowArray();
            if (! empty($row)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Simpan produk baru + baris stok awal 0 + log 'create' dalam satu transaction.
     * Kode dibuat di sini: awalan = kode kategori, nomor = urutan berikutnya (CPU-001, CPU-002, ...).
     * Baris kategori dikunci (FOR UPDATE) agar dua penyimpanan bersamaan tidak menghasilkan kode kembar.
     *
     * @param array{
     *   name:string, unit_id:int, purchase_price:string,
     *   selling_price:string, category_id:int, min_stock:int, max_stock:?int
     * } $d   (kunci 'code', bila ada, diabaikan)
     * @param int $userId pelaku (users.id)
     * @return int id produk baru
     */
    public function insertProduct(array $d, int $userId): int
    {
        $this->db->transBegin();
        try {
            $cat = $this->db->query(
                'SELECT code FROM categories WHERE id = ? FOR UPDATE',
                [$d['category_id']]
            )->getRowArray();
            if (! $cat) {
                throw new \CodeIgniter\Database\Exceptions\DatabaseException('Kategori tidak ditemukan.');
            }

            $code = $this->nextCode((string) $cat['code']);

            $row = $this->db->query(
                'INSERT INTO products
                    (code, name, unit_id, purchase_price, selling_price, category_id, min_stock, max_stock)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?) RETURNING id',
                [
                    $code, $d['name'], $d['unit_id'],
                    $d['purchase_price'], $d['selling_price'], $d['category_id'],
                    $d['min_stock'], $d['max_stock'],
                ]
            )->getRowArray();

            $id = (int) $row['id'];

            $this->db->query('INSERT INTO stock_balances (product_id, quantity) VALUES (?, 0)', [$id]);

            // Log memakai baris yang tersimpan (sumber kebenaran, termasuk kode hasil generate)
            $stored = $this->findById($id) ?? array_merge($d, ['code' => $code]);
            $new    = $this->logSnapshot($stored);

            $this->logger()->log(
                'product',
                $id,
                MasterLogger::label($new, 'code', 'name'),
                MasterLogger::CREATE,
                null,
                $new,
                $userId
            );

            $this->db->transCommit();

            return $id;
        } catch (\Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    /**
     * Ubah produk + catat log 'update' (hanya kolom yang berubah) dalam satu transaction.
     * Kolom kode hanya ikut diubah bila $d['code'] ada (tidak diisi bila terkunci, VR-21).
     * Stok tidak pernah disentuh di sini (BR-06).
     * Bila tidak ada kolom yang berubah, tidak ada update dan tidak ada log.
     *
     * @return int 0 = produk sudah tidak ada; selain itu dianggap berhasil
     */
    public function updateProduct(int $id, array $d, int $userId): int
    {
        $this->db->transBegin();
        try {
            // Kunci baris agar snapshot "old" akurat walau ada edit bersamaan
            $current = $this->db->query(
                'SELECT id, code, name, unit_id, purchase_price, selling_price, category_id, min_stock, max_stock
                 FROM products WHERE id = ? FOR UPDATE',
                [$id]
            )->getRowArray();
            if (! $current) {
                $this->db->transRollback();

                return 0;
            }

            $old = $this->logSnapshot($current);
            $new = $this->logSnapshot(array_merge($current, $d));
            [$oldDiff, $newDiff] = MasterLogger::diff($old, $new);

            if ($newDiff === []) {
                $this->db->transRollback(); // tidak ada yang berubah

                return 1;
            }

            $b = $this->db->table('products')
                ->set('name', $d['name'])
                ->set('unit_id', $d['unit_id'])
                ->set('purchase_price', $d['purchase_price'])
                ->set('selling_price', $d['selling_price'])
                ->set('category_id', $d['category_id'])
                ->set('min_stock', $d['min_stock'])
                ->set('max_stock', $d['max_stock'])                          // null = tanpa batas
                ->set('updated_at', 'now()', false);

            if (array_key_exists('code', $d)) {
                $b->set('code', $d['code']);
            }

            $b->where('id', $id)->update();

            $this->logger()->log(
                'product',
                $id,
                MasterLogger::label($new, 'code', 'name'),
                MasterLogger::UPDATE,
                $oldDiff,
                $newDiff,
                $userId
            );

            $this->db->transCommit();

            return 1;
        } catch (\Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    /**
     * Hapus produk bila belum dipakai + catat log 'delete' dalam satu transaction.
     *
     * @return string 'ok' | 'not_found' | 'in_use'
     */
    public function deleteIfUnused(int $id, int $userId): string
    {
        $this->db->transBegin();
        try {
            $row = $this->db->query(
                'SELECT id, code, name, unit_id, purchase_price, selling_price, category_id, min_stock, max_stock
                 FROM products WHERE id = ? FOR UPDATE',
                [$id]
            )->getRowArray();
            if (! $row) {
                $this->db->transRollback();
                return 'not_found';
            }
            if ($this->isUsed($id)) {
                $this->db->transRollback();
                return 'in_use';
            }

            $this->db->query('DELETE FROM stock_balances WHERE product_id = ?', [$id]);
            $this->db->query('DELETE FROM products WHERE id = ?', [$id]);

            $old = $this->logSnapshot($row);
            $this->logger()->log(
                'product',
                $id,
                MasterLogger::label($old, 'code', 'name'),
                MasterLogger::DELETE,
                $old,
                null,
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
     * Produk dengan stok di bawah/sama dengan batas minimum → perlu PO.
     */
    public function listNearMin(int $limit = 20): array
    {
        return $this->db->query(
            'SELECT p.id, p.code, p.name, u.code AS unit,
                    p.min_stock, p.max_stock, p.purchase_price,
                    COALESCE(sb.quantity, 0)::int AS current_stock
             FROM products p
             LEFT JOIN units u ON u.id = p.unit_id
             LEFT JOIN stock_balances sb ON sb.product_id = p.id
             WHERE p.min_stock > 0
               AND COALESCE(sb.quantity, 0) <= p.min_stock
             ORDER BY (p.min_stock - COALESCE(sb.quantity, 0)) DESC, p.name ASC
             LIMIT ?',
            [$limit]
        )->getResultArray();
    }

    /**
     * Produk dengan stok mendekati (≥80%) atau sudah di batas atas.
     */
    public function listNearMax(int $limit = 20): array
    {
        return $this->db->query(
            'SELECT p.id, p.code, p.name, u.code AS unit,
                    p.min_stock, p.max_stock,
                    COALESCE(sb.quantity, 0)::int AS current_stock
             FROM products p
             LEFT JOIN units u ON u.id = p.unit_id
             LEFT JOIN stock_balances sb ON sb.product_id = p.id
             WHERE p.max_stock IS NOT NULL
               AND p.max_stock > 0
               AND COALESCE(sb.quantity, 0) >= (p.max_stock * 0.8)
             ORDER BY (COALESCE(sb.quantity, 0)::numeric / NULLIF(p.max_stock, 0)) DESC, p.name ASC
             LIMIT ?',
            [$limit]
        )->getResultArray();
    }

    /**
     * Hitung kapasitas tersisa per produk untuk validasi PO.
     *
     * @return array<int, array{current_stock:int, pending_qty:int, max_stock:?int, available_room:int}>
     */
    public function stockCapacityFor(array $productIds): array
    {
        $productIds = array_values(array_unique(array_map('intval', $productIds)));
        if ($productIds === []) {
            return [];
        }

        $ph = implode(',', array_fill(0, count($productIds), '?'));

        $rows = $this->db->query(
            "SELECT p.id,
                    p.max_stock,
                    COALESCE(sb.quantity, 0)::int AS current_stock,
                    COALESCE((
                        SELECT SUM(poi.quantity - COALESCE(gr.received, 0))
                        FROM purchase_order_items poi
                        JOIN purchase_orders po ON po.id = poi.purchase_order_id
                        LEFT JOIN (
                            SELECT gri.purchase_order_item_id,
                                   SUM(gri.quantity_received) AS received
                            FROM goods_receipt_items gri
                            JOIN goods_receipts gr ON gr.id = gri.goods_receipt_id
                            WHERE gr.status = 'Aktif'
                            GROUP BY gri.purchase_order_item_id
                        ) gr ON gr.purchase_order_item_id = poi.id
                        WHERE poi.product_id = p.id
                          AND po.status IN ('Draft', 'Approved')
                    ), 0)::int AS pending_qty
             FROM products p
             LEFT JOIN stock_balances sb ON sb.product_id = p.id
             WHERE p.id IN ({$ph})",
            $productIds
        )->getResultArray();

        $result = [];
        foreach ($rows as $r) {
            $current = (int) $r['current_stock'];
            $pending = (int) $r['pending_qty'];
            $max     = $r['max_stock'] !== null ? (int) $r['max_stock'] : null;

            $result[(int) $r['id']] = [
                'current_stock'  => $current,
                'pending_qty'    => $pending,
                'max_stock'      => $max,
                'available_room' => $max !== null ? max(0, $max - $current - $pending) : PHP_INT_MAX,
            ];
        }

        return $result;
    }
}