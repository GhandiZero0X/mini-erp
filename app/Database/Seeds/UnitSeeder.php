<?php

namespace App\Database\Seeds;

use App\Libraries\MasterLogger;
use CodeIgniter\Database\Seeder;

class UnitSeeder extends Seeder
{
    public function run()
    {
        $logger  = new MasterLogger($this->db);
        $adminId = $logger->seederUserId();

        $units = [
            ['code' => 'PCS', 'name' => 'Pieces'],
            ['code' => 'KG',  'name' => 'Kilogram'],
            ['code' => 'BOX', 'name' => 'Box'],
            ['code' => 'LTR', 'name' => 'Liter'],
            ['code' => 'MTR', 'name' => 'Meter'],
        ];

        foreach ($units as $u) {
            // Idempotent: aman dijalankan berulang kali
            if ($this->db->table('units')->where('code', $u['code'])->countAllResults() > 0) {
                continue;
            }

            // Data + log dalam satu transaksi: masuk bersama atau gagal bersama
            $this->db->transStart();
            $this->db->table('units')->insert($u);
            $id = (int) $this->db->insertID();
            $logger->log('unit', $id, $u['code'], MasterLogger::CREATE, null, $u, $adminId, 'seeder');
            $this->db->transComplete();
        }
    }
}