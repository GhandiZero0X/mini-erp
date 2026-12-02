<?php

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;

class UserSeeder extends Seeder
{
    public function run()
    {
        // Password awal HANYA untuk development, wajib diganti di lingkungan lain.
        // Bisa di-override lewat .env:  seed.defaultPassword = 'isi-sendiri'
        $plain = env('seed.defaultPassword', 'Password123!');
        $hash  = password_hash($plain, PASSWORD_DEFAULT); // disimpan sebagai hash (NFR-01)

        // Format: [full_name, username, role_code, expires_at (null = permanen, atau 'YYYY-MM-DD')]
        $users = [
            ['Administrator',   'admin',      'admin',      null],
            ['Staf Purchasing', 'purchasing', 'purchasing', null],
            ['Staf Gudang',     'gudang',     'gudang',     null],
            ['Staf Sales',      'sales',      'sales',      null],
            ['Manajer',         'manajer',    'manajer',    null],

            // Contoh akun dengan batas masa berlaku untuk pengujian (hapus/komentari di production):
            // ['Staf Magang Sales', 'sales.magang', 'sales', date('Y-m-d', strtotime('+30 days'))],
            // ['Akun Kedaluwarsa',  'sales.expired', 'sales', date('Y-m-d', strtotime('-1 day'))],
        ];

        foreach ($users as [$fullName, $username, $roleCode, $expiresAt]) {
            if ($this->db->table('users')->where('username', $username)->countAllResults() > 0) {
                continue;
            }

            // Cari role_id lewat code, jangan hardcode angka
            $role = $this->db->table('roles')->where('code', $roleCode)->get()->getRowArray();
            if (! $role) {
                continue; // jalankan RoleSeeder dulu
            }

            $this->db->table('users')->insert([
                'full_name'     => $fullName,
                'username'      => $username,
                'password_hash' => $hash,
                'role_id'       => $role['id'],
                'is_active'     => true,
                'expires_at'    => $expiresAt,
            ]);
        }
    }
}