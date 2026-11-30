<?php

namespace App\Models;

use App\Libraries\MasterLogger;
use CodeIgniter\Model;

/** Akses data supplier (UC-05). Semua query memakai Query Builder / query parameterized (NFR-02). */
class SupplierModel extends Model
{
    protected $table         = 'suppliers';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $useTimestamps = false; // updated_at diisi manual (now() dari PostgreSQL)

    /** Kolom yang dicatat ke master_logs (sama dengan yang dicatat SupplierSeeder). */
    private const LOG_FIELDS = ['name', 'address', 'phone', 'email'];

    private ?MasterLogger $logger = null;

    private function logger(): MasterLogger
    {
        // Pakai koneksi yang sama dengan model, supaya log ikut transaksi yang sedang berjalan
        return $this->logger ??= new MasterLogger($this->db);
    }

    /**
     * Daftar supplier, 10 baris per halaman, urut nama (NFR-11). Pager di $this->pager.
     * $search = potongan nama (tanpa membedakan huruf besar/kecil); '' = semua data.
     */
    public function listPage(int $perPage = 10, string $search = ''): array
    {
        $this->select('id, name, address, phone, email');

        if ($search !== '') {
            $this->like('name', $search, 'both', true, true);
        }

        $rows = $this
            ->orderBy('lower(name)', 'ASC', false)
            ->orderBy('id', 'ASC')
            ->paginate($perPage);

        foreach ($rows as &$row) {
            $row['id'] = (int) $row['id'];
        }

        return $rows;
    }

    public function findById(int $id): ?array
    {
        $row = $this->db->table('suppliers')->select('id, name, address, phone, email')
            ->where('id', $id)->get()->getRowArray();

        if (! $row) {
            return null;
        }
        $row['id'] = (int) $row['id'];

        return $row;
    }

    /**
     * Supplier sudah dipakai Purchase Order? (VR-15, BR-09)
     * Tabel yang belum dibuat (modul PO belum selesai) dilewati: pasti belum ada pemakaian.
     */
    public function isUsed(int $id): bool
    {
        if (! $this->db->tableExists('purchase_orders')) {
            return false;
        }

        $row = $this->db->query('SELECT 1 FROM purchase_orders WHERE supplier_id = ? LIMIT 1', [$id])->getRowArray();

        return ! empty($row);
    }

    /**
     * Tambah supplier + catat log 'create' dalam satu transaksi.
     *
     * @param array{name:string,address:?string,phone:?string,email:?string} $d
     * @param int $userId pelaku (users.id)
     */
    public function insertSupplier(array $d, int $userId): bool
    {
        $this->db->transBegin();

        try {
            $this->db->table('suppliers')->insert([
                'name'    => $d['name'],
                'address' => $d['address'],
                'phone'   => $d['phone'],
                'email'   => $d['email'],
            ]);
            $id = (int) $this->db->insertID();

            // Ambil baris yang tersimpan sebagai sumber kebenaran
            $stored = $this->findById($id);
            $new    = MasterLogger::snapshotForCreate($d, $stored, self::LOG_FIELDS);

            $this->logger()->log(
                'supplier',
                $id,
                MasterLogger::label($new, 'name'),
                MasterLogger::CREATE,
                null,
                $new,
                $userId
            );

            $this->db->transCommit();

            return true;
        } catch (\Throwable $e) {
            $this->db->transRollback();

            throw $e;
        }
    }

    /**
     * Ubah supplier + catat log 'update' (hanya kolom yang berubah) dalam satu transaksi.
     * Bila tidak ada kolom yang berubah, tidak ada update dan tidak ada log.
     *
     * @return int jumlah baris terubah (0 = supplier sudah tidak ada). Tanpa perubahan data dianggap 1 (berhasil).
     */
    public function updateSupplier(int $id, array $d, int $userId): int
    {
        $this->db->transBegin();

        try {
            // Kunci baris agar snapshot "old" akurat walau ada edit bersamaan
            $current = $this->db->query(
                'SELECT id, name, address, phone, email FROM suppliers WHERE id = ? FOR UPDATE',
                [$id]
            )->getRowArray();
            if (! $current) {
                $this->db->transRollback();

                return 0;
            }

            $old = MasterLogger::snapshot($current, self::LOG_FIELDS) ?? [];
            $new = MasterLogger::snapshot($d, self::LOG_FIELDS) ?? [];
            [$oldDiff, $newDiff] = MasterLogger::diff($old, $new);

            if ($newDiff === []) {
                $this->db->transRollback(); // tidak ada yang berubah

                return 1;
            }

            $this->db->table('suppliers')
                ->set('name', $d['name'])
                ->set('address', $d['address'])
                ->set('phone', $d['phone'])
                ->set('email', $d['email'])
                ->set('updated_at', 'now()', false)
                ->where('id', $id)
                ->update();

            $this->logger()->log(
                'supplier',
                $id,
                MasterLogger::label($new, 'name'),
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
     * Hapus supplier bila belum dipakai PO + catat log 'delete' dalam satu transaksi.
     * Baris dikunci selama pengecekan (FOR UPDATE).
     *
     * @return string 'ok' | 'not_found' | 'in_use'
     */
    public function deleteIfUnused(int $id, int $userId): string
    {
        $this->db->transBegin();

        try {
            $row = $this->db->query(
                'SELECT id, name, address, phone, email FROM suppliers WHERE id = ? FOR UPDATE',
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

            $this->db->query('DELETE FROM suppliers WHERE id = ?', [$id]);

            $old = MasterLogger::snapshot($row, self::LOG_FIELDS) ?? [];
            $this->logger()->log(
                'supplier',
                $id,
                MasterLogger::label($old, 'name'),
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
}