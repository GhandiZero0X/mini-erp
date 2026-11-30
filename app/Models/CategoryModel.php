<?php

namespace App\Models;

use CodeIgniter\Model;

/** Akses data kategori. Semua query memakai Query Builder / query parameterized (NFR-02). */
class CategoryModel extends Model
{
    protected $table         = 'categories';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $useTimestamps = false; // updated_at diisi manual (now() dari PostgreSQL)

    /**
     * Daftar kategori + jumlah produk, 10 baris per halaman, urut nama (NFR-11). Pager di $this->pager.
     * $search = potongan kode/nama/deskripsi (tanpa membedakan huruf besar/kecil); '' = semua kategori.
     */
    public function listPage(int $perPage = 10, string $search = ''): array
    {
        $this->select(
            'categories.id, categories.code, categories.name, categories.description,
             (SELECT COUNT(*) FROM products p WHERE p.category_id = categories.id) AS product_count',
            false
        );

        if ($search !== '') {
            // like(): karakter % dan _ di-escape; argumen terakhir true = ILIKE (PostgreSQL)
            $this->groupStart()
                ->like('categories.code', $search, 'both', true, true)
                ->orLike('categories.name', $search, 'both', true, true)
                ->orLike('categories.description', $search, 'both', true, true)
                ->groupEnd();
        }

        $rows = $this
            ->orderBy('lower(categories.name)', 'ASC', false)
            ->orderBy('categories.id', 'ASC')
            ->paginate($perPage);

        foreach ($rows as &$row) {
            $row['id']            = (int) $row['id'];
            $row['product_count'] = (int) $row['product_count'];
        }

        return $rows;
    }

    /** Detail kategori + jumlah produk (dipakai form ubah untuk mengunci kode). */
    public function findById(int $id): ?array
    {
        $row = $this->db->table('categories c')
            ->select(
                'c.id, c.code, c.name, c.description,
                 (SELECT COUNT(*) FROM products p WHERE p.category_id = c.id) AS product_count',
                false
            )
            ->where('c.id', $id)
            ->get()->getRowArray();

        if (! $row) {
            return null;
        }

        return [
            'id'            => (int) $row['id'],
            'code'          => $row['code'],
            'name'          => $row['name'],
            'description'   => $row['description'],
            'product_count' => (int) $row['product_count'],
        ];
    }

    public function codeExists(string $code, ?int $exceptId = null): bool
    {
        return $this->existsLower('code', $code, $exceptId);
    }

    public function nameExists(string $name, ?int $exceptId = null): bool
    {
        return $this->existsLower('name', $name, $exceptId);
    }

    public function descriptionExists(string $description, ?int $exceptId = null): bool
    {
        return $this->existsLower('description', $description, $exceptId);
    }

    /** Nilai sudah dipakai kategori lain? Tanpa membedakan huruf besar/kecil; $exceptId dikecualikan saat ubah. */
    private function existsLower(string $column, string $value, ?int $exceptId): bool
    {
        if (! in_array($column, ['code', 'name', 'description'], true)) {
            throw new \InvalidArgumentException('Kolom tidak dikenal: ' . $column);
        }

        $sql   = "SELECT 1 FROM categories WHERE lower({$column}) = lower(?)";
        $binds = [$value];
        if ($exceptId !== null) {
            $sql    .= ' AND id <> ?';
            $binds[] = $exceptId;
        }

        return ! empty($this->db->query($sql . ' LIMIT 1', $binds)->getRowArray());
    }

    /**
     * @param array{code:string, name:string, description:string} $d
     * @return int id kategori baru (0 = insert gagal); dipakai Service untuk mencatat master_logs
     */
    public function insertCategory(array $d): int
    {
        $ok = $this->db->table('categories')->insert([
            'code'        => $d['code'],
            'name'        => $d['name'],
            'description' => $d['description'],
        ]);

        return $ok ? (int) $this->db->insertID() : 0;
    }

    /**
     * @param array{code:string, name:string, description:string} $d
     * @return int jumlah baris terubah (0 = kategori sudah tidak ada)
     */
    public function updateCategory(int $id, array $d): int
    {
        $this->db->table('categories')
            ->set('code', $d['code'])
            ->set('name', $d['name'])
            ->set('description', $d['description'])
            ->set('updated_at', 'now()', false)
            ->where('id', $id)
            ->update();

        return $this->db->affectedRows();
    }

    public function productCount(int $id): int
    {
        return $this->db->table('products')->where('category_id', $id)->countAllResults();
    }

    /** @return int jumlah baris terhapus */
    public function deleteById(int $id): int
    {
        $this->db->table('categories')->where('id', $id)->delete();

        return $this->db->affectedRows();
    }
}