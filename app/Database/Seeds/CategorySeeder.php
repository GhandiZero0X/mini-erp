<?php

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;

class CategorySeeder extends Seeder
{
    public function run()
    {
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
            if ($this->db->table('categories')->where('name', $name)->countAllResults() === 0) {
                $this->db->table('categories')->insert([
                    'code'        => $code,
                    'name'        => $name,
                    'description' => $description,
                ]);
            }
        }
    }
}