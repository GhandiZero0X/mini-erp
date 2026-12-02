<?php

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;

class RoleSeeder extends Seeder
{
    public function run()
    {
        $cfg   = config('Auth');
        $descs = $cfg->roleDescriptions;

        $roles = [
            ['id' => 1, 'code' => 'admin',      'name' => 'Admin',           'description' => $descs['admin'] ?? null],
            ['id' => 2, 'code' => 'purchasing', 'name' => 'Staf Purchasing', 'description' => $descs['purchasing'] ?? null],
            ['id' => 3, 'code' => 'gudang',     'name' => 'Staf Gudang',     'description' => $descs['gudang'] ?? null],
            ['id' => 4, 'code' => 'sales',      'name' => 'Staf Sales',      'description' => $descs['sales'] ?? null],
            ['id' => 5, 'code' => 'manajer',    'name' => 'Manajer',         'description' => $descs['manajer'] ?? null],
        ];

        foreach ($roles as $role) {
            if ($this->db->table('roles')->where('code', $role['code'])->countAllResults() === 0) {
                $this->db->table('roles')->insert($role);
            }
        }

        // Sinkronkan sequence SERIAL setelah insert dengan ID eksplisit
        $this->db->query("SELECT setval(pg_get_serial_sequence('roles','id'), (SELECT MAX(id) FROM roles))");

        // Isi matriks hak akses modul & widget dashboard bawaan ke role_permissions
        $roleRows     = $this->db->table('roles')->select('id, code')->get()->getResultArray();
        $roleIdByCode = [];
        foreach ($roleRows as $r) {
            $roleIdByCode[$r['code']] = (int) $r['id'];
        }

        foreach ($cfg->permissions as $feature => $grants) {
            foreach ($grants as $roleCode => $level) {
                $roleId = $roleIdByCode[$roleCode] ?? null;
                if ($roleId === null) {
                    continue;
                }

                $exists = $this->db->table('role_permissions')
                    ->where('role_id', $roleId)
                    ->where('feature', $feature)
                    ->countAllResults() > 0;

                if (! $exists) {
                    $this->db->table('role_permissions')->insert([
                        'role_id' => $roleId,
                        'feature' => $feature,
                        'level'   => $level,
                    ]);
                }
            }
        }
    }
}