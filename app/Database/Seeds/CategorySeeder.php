<?php

namespace App\Database\Seeds;

use App\Libraries\MasterLogger;
use CodeIgniter\Database\Seeder;

class CategorySeeder extends Seeder
{
    public function run()
    {
        $logger  = new MasterLogger($this->db);
        $adminId = $logger->seederUserId();

        // [kode, nama, deskripsi]: kode = awalan kode produk (CPU -> CPU-001), semuanya unik
        $categories = [
            ['CPU', 'Processor',    'Prosesor (CPU) untuk komputer desktop dan laptop'],
            ['MB',  'Motherboard',  'Papan induk tempat semua komponen terhubung'],
            ['RAM', 'Memory (RAM)', 'Memori sementara untuk menjalankan program'],
            ['STG', 'Storage',      'Media penyimpanan data seperti SSD dan HDD'],
            ['VGA', 'VGA Card',     'Kartu grafis untuk pemrosesan tampilan'],
            ['PSU', 'Power Supply', 'Catu daya untuk seluruh komponen komputer'],
            ['CS',  'Casing',       'Casing atau rumah untuk komponen komputer'],
            ['MON', 'Monitor',      'Layar tampilan komputer'],
            ['PER', 'Periferal',    'Perangkat tambahan seperti keyboard dan mouse'],
            ['NET', 'Jaringan',     'Perangkat dan kabel untuk jaringan'],
        ];

        foreach ($categories as [$code, $name, $description]) {
            if ($this->db->table('categories')->where('name', $name)->countAllResults() > 0) {
                continue;
            }

            $data = compact('code', 'name', 'description');

            $this->db->transStart();
            $this->db->table('categories')->insert($data);
            $id = (int) $this->db->insertID();
            $logger->log('category', $id, "{$code} - {$name}", MasterLogger::CREATE, null, $data, $adminId, 'seeder');
            $this->db->transComplete();
        }
    }
}