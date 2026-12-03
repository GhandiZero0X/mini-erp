<?php

namespace App\Models;

use CodeIgniter\Model;

/**
 * Histori mutasi stok (UI-15, UC-16). Read-only, selalu urut dari yang terbaru.
 * Filter: produk (opsional), rentang tanggal (inklusif; end + 1 hari sebagai batas eksklusif).
 *
 * Saldo per baris:
 *  - stock_after  = saldo sekarang (stock_balances) dikurangi semua mutasi setelah baris ini
 *  - stock_before = stock_after - quantity_change
 */
class StockMovementModel extends Model
{
    protected $table         = 'stock_movements';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $useTimestamps = false;

    public function listFiltered(?int $productId, ?string $startDate, ?string $endDate, int $perPage = 10): array
    {
        $this->select(
            'stock_movements.id, stock_movements.movement_date, stock_movements.movement_type,
             stock_movements.quantity_change, stock_movements.reference_type,
             stock_movements.reference_id, stock_movements.reference_number, stock_movements.notes,
             p.code, p.name AS product_name,
             un.code AS unit,
             u.full_name AS created_by_name,
             (COALESCE(sb.quantity, 0) - COALESCE((
                 SELECT SUM(m2.quantity_change)
                 FROM stock_movements m2
                 WHERE m2.product_id = stock_movements.product_id
                   AND (m2.movement_date > stock_movements.movement_date
                        OR (m2.movement_date = stock_movements.movement_date AND m2.id > stock_movements.id))
             ), 0)) AS stock_after',
            false
        )
            ->join('products p', 'p.id = stock_movements.product_id')
            ->join('units un', 'un.id = p.unit_id', 'left')
            ->join('stock_balances sb', 'sb.product_id = stock_movements.product_id', 'left')
            ->join('users u', 'u.id = stock_movements.created_by');

        if ($productId !== null && $productId > 0) {
            $this->where('stock_movements.product_id', $productId);
        }
        if ($startDate !== null && $startDate !== '') {
            $this->where('stock_movements.movement_date >=', $startDate);
        }
        if ($endDate !== null && $endDate !== '') {
            $endNext = date('Y-m-d', strtotime($endDate . ' +1 day'));
            $this->where('stock_movements.movement_date <', $endNext);
        }

        $rows = $this->orderBy('stock_movements.movement_date', 'DESC')
            ->orderBy('stock_movements.id', 'DESC')
            ->paginate($perPage);

        foreach ($rows as &$r) {
            $r['id']              = (int) $r['id'];
            $r['quantity_change'] = (int) $r['quantity_change'];
            $r['reference_id']    = $r['reference_id'] !== null ? (int) $r['reference_id'] : null;
            $r['stock_after']     = (int) $r['stock_after'];
            $r['stock_before']    = $r['stock_after'] - $r['quantity_change'];
        }
        return $rows;
    }

    /**
     * Menghitung saldo stok awal tepat sebelum $startDate.
     * Jika $productId kosong/null, menghitung akumulasi saldo awal seluruh produk.
     */
    public function openingStock(?int $productId, ?string $startDate): int
    {
        $balBinds = [];
        $balSql   = 'SELECT COALESCE(SUM(quantity), 0) AS total FROM stock_balances';
        if ($productId !== null && $productId > 0) {
            $balSql .= ' WHERE product_id = ?';
            $balBinds[] = $productId;
        }
        $currentBalance = (int) ($this->db->query($balSql, $balBinds)->getRowArray()['total'] ?? 0);

        $movWhere = [];
        $movBinds = [];
        if ($productId !== null && $productId > 0) {
            $movWhere[] = 'product_id = ?';
            $movBinds[] = $productId;
        }
        if ($startDate !== null && $startDate !== '') {
            $movWhere[] = 'movement_date >= ?';
            $movBinds[] = $startDate;
        }

        $movSql = 'SELECT COALESCE(SUM(quantity_change), 0) AS delta FROM stock_movements';
        if ($movWhere !== []) {
            $movSql .= ' WHERE ' . implode(' AND ', $movWhere);
        }
        $deltaSinceStart = (int) ($this->db->query($movSql, $movBinds)->getRowArray()['delta'] ?? 0);

        return $currentBalance - $deltaSinceStart;
    }

    /** Pilihan produk untuk filter (opsional di UI-15). */
    public function productOptions(): array
    {
        return $this->db->table('products p')
            ->select('p.id, p.code, p.name, un.code AS unit')
            ->join('units un', 'un.id = p.unit_id', 'left')
            ->orderBy('lower(p.name)', 'ASC', false)
            ->orderBy('p.id', 'ASC')
            ->get()->getResultArray();
    }
}