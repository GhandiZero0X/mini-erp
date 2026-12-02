<?php

namespace App\Models;

use CodeIgniter\Model;

class RoleModel extends Model
{
    protected $table         = 'roles';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $allowedFields = ['code', 'name'];
    protected $useTimestamps = false;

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

    /** Query daftar role + jumlah pengguna + jumlah hak akses modul aktif. */
    public function listWithUserCount(?string $search = null): static
    {
        $this->select(
            'roles.id, roles.code, roles.name,
             COUNT(DISTINCT users.id) AS user_count,
             COUNT(DISTINCT role_permissions.id) AS perm_count',
            false
        )
            ->join('users', 'users.role_id = roles.id', 'left')
            ->join('role_permissions', 'role_permissions.role_id = roles.id', 'left')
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

    public function codeExists(string $code): bool
    {
        return $this->db
            ->query('SELECT 1 FROM roles WHERE lower(code) = ? LIMIT 1', [mb_strtolower($code)])
            ->getRowArray() !== null;
    }

    public function nameExists(string $name, int $ignoreId = 0): bool
    {
        return $this->db
            ->query('SELECT 1 FROM roles WHERE lower(name) = ? AND id <> ? LIMIT 1', [mb_strtolower($name), $ignoreId])
            ->getRowArray() !== null;
    }

    public function countUsers(int $roleId): int
    {
        return (int) $this->db->table('users')->where('role_id', $roleId)->countAllResults();
    }

    /** Ambil map hak akses milik satu role: ['feature_key' => 'R'|'W', ...] */
    public function getPermissions(int $roleId): array
    {
        $rows = $this->db->table('role_permissions')
            ->select('feature, level')
            ->where('role_id', $roleId)
            ->orderBy('feature', 'ASC')
            ->get()
            ->getResultArray();

        $map = [];
        foreach ($rows as $r) {
            $map[$r['feature']] = $r['level'];
        }

        return $map;
    }

    /** Simpan ulang seluruh hak akses untuk satu role. */
    public function syncPermissions(int $roleId, array $permissions): void
    {
        $this->db->table('role_permissions')->where('role_id', $roleId)->delete();

        if ($permissions === []) {
            return;
        }

        $batch = [];
        foreach ($permissions as $feature => $level) {
            $batch[] = [
                'role_id' => $roleId,
                'feature' => $feature,
                'level'   => $level,
            ];
        }

        $this->db->table('role_permissions')->insertBatch($batch);
    }
}