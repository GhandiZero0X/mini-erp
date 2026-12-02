<?php

namespace App\Models;

use CodeIgniter\Model;

class RoleModel extends Model
{
    protected $table         = 'roles';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $allowedFields = ['code', 'name'];
    protected $useTimestamps = false; // tabel roles memang tidak punya created_at / updated_at

    /**
     * Role bawaan dari RoleSeeder. Kodenya dipakai di matriks hak akses (Config\Auth)
     * dan seeder, jadi role ini tidak boleh dihapus (nama tampilannya masih boleh diubah).
     */
    public const PROTECTED_CODES = ['admin', 'purchasing', 'gudang', 'sales', 'manajer'];

    public static function isProtected(string $code): bool
    {
        return in_array($code, self::PROTECTED_CODES, true);
    }

    /** Semua peran untuk pilihan pada form Pengguna (VR-36). */
    public function all(): array
    {
        return $this->db->table('roles')->select('id, code, name')->orderBy('id')->get()->getResultArray();
    }

    public function exists(int $id): bool
    {
        $row = $this->db->table('roles')->select('id')->where('id', $id)->get()->getRowArray();

        return ! empty($row);
    }

    public function codeById(int $id): ?string
    {
        $row = $this->db->table('roles')->select('code')->where('id', $id)->get()->getRowArray();

        return $row['code'] ?? null;
    }

    /**
     * Menyiapkan query daftar role + jumlah pengguna yang memakainya (kolom user_count).
     */
    public function listWithUserCount(?string $search = null): static
    {
        $this->select('roles.id, roles.code, roles.name, COUNT(users.id) AS user_count')
            ->join('users', 'users.role_id = roles.id', 'left')
            ->groupBy('roles.id, roles.code, roles.name')
            ->orderBy('roles.id', 'ASC');

        if ($search !== null && $search !== '') {
            $this->groupStart()
                ->like('roles.code', $search, 'both', null, true)
                ->orLike('roles.name', $search, 'both', null, true)
                ->groupEnd();
        }

        return $this;
    }

    /** Kode sudah dipakai? (kode selalu disimpan huruf kecil) */
    public function codeExists(string $code): bool
    {
        return $this->db
            ->query('SELECT 1 FROM roles WHERE lower(code) = ? LIMIT 1', [mb_strtolower($code)])
            ->getRowArray() !== null;
    }

    /** Nama sudah dipakai role lain? (tanpa membedakan huruf besar/kecil) */
    public function nameExists(string $name, int $ignoreId = 0): bool
    {
        return $this->db
            ->query('SELECT 1 FROM roles WHERE lower(name) = ? AND id <> ? LIMIT 1', [mb_strtolower($name), $ignoreId])
            ->getRowArray() !== null;
    }

    /** Jumlah pengguna yang memakai role ini. */
    public function countUsers(int $roleId): int
    {
        return (int) $this->db->table('users')->where('role_id', $roleId)->countAllResults();
    }
}