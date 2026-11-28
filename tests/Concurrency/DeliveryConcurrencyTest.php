<?php

namespace Tests\Concurrency;

use CodeIgniter\Test\CIUnitTestCase;
use Config\Database;

class DeliveryConcurrencyTest extends CIUnitTestCase
{
    // DATA DISESUAIKAN DENGAN DATABASE ANDA
    protected $baseUrl  = 'http://localhost:8080';
    protected $soId     = 7;  // Sesuai data Anda
    protected $itemId   = 12; // Sesuai data Anda
    protected $productId= 16; // Sesuai data Anda
    protected $qty      = 5;
    protected $date     = '2026-11-29';
    
    protected $users = [
        ['username' => 'gudang2', 'password' => 'admin123'],
        ['username' => 'gudang',  'password' => ' Password123!'],
    ];

    public function testConcurrentDelivery()
    {
        $mh = curl_multi_init();
        $handles = [];
        $cookies = [];

        // 1. Persiapan: Login dan ambil CSRF Token untuk kedua user
        foreach ($this->users as $index => $user) {
            $ch = curl_init();
            
            // -- Login --
            curl_setopt($ch, CURLOPT_URL, $this->baseUrl . '/login');
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_COOKIEJAR, sys_get_temp_dir() . "/cookie_$index.txt");
            curl_setopt($ch, CURLOPT_COOKIEFILE, sys_get_temp_dir() . "/cookie_$index.txt");
            $loginHtml = curl_exec($ch);
            
            $csrf1 = $this->extractCsrf($loginHtml);
            
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query([
                'csrf_test_name' => $csrf1,
                'username' => $user['username'],
                'password' => $user['password']
            ]));
            curl_exec($ch);

            // -- Ambil form Delivery --
            $formUrl = $this->baseUrl . '/deliveries/new/' . $this->soId;
            curl_setopt($ch, CURLOPT_URL, $formUrl);
            curl_setopt($ch, CURLOPT_HTTPGET, true);
            $formHtml = curl_exec($ch);
            
            $csrf2 = $this->extractCsrf($formHtml);
            
            $handles[$index] = $ch;
            $cookies[$index] = $csrf2;
            curl_multi_add_handle($mh, $ch);
        }

        // 2. Eksekusi: Tembak POST secara bersamaan
        foreach ($this->users as $index => $user) {
            $ch = $handles[$index];
            curl_setopt($ch, CURLOPT_URL, $this->baseUrl . '/deliveries/new/' . $this->soId);
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query([
                'csrf_test_name' => $cookies[$index],
                'delivery_date'  => $this->date,
                'quantities'     => [$this->itemId => $this->qty]
            ]));
            curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
        }

        // Jalankan semuanya di saat yang bersamaan
        $running = null;
        do {
            curl_multi_exec($mh, $running);
        } while ($running > 0);

        // 3. Cek Hasil dari Response Server
        $responses = [];
        foreach ($handles as $index => $ch) {
            $body = curl_multi_getcontent($ch);
            $url  = curl_getinfo($ch, CURLINFO_EFFECTIVE_URL);
            
            // Logika pengecekan diperbaiki
            if (str_contains($body, 'tidak cukup') || str_contains($body, 'tidak mencukupi')) {
                $responses[$index] = 'FAILED (Stok Habis)';
            } else if (str_contains($url, '/deliveries/') && !str_contains($url, '/new/')) {
                // Jika URL mengandung /deliveries/ TAPI BUKAN /deliveries/new/, berarti masuk ke halaman detail (Sukses)
                $responses[$index] = 'OK (Sukses)';
            } else {
                // Jika redirect balik ke form /new/, berarti gagal validasi
                $responses[$index] = 'FAILED (Validasi)';
            }
            
            curl_multi_remove_handle($mh, $ch);
            curl_close($ch);
        }
        curl_multi_close($mh);

        // 4. CETAK HASIL
        fwrite(STDERR, "\n=== HASIL CONCURRENCY TEST ===\n");
        fwrite(STDERR, "User 1: " . $responses[0] . "\n");
        fwrite(STDERR, "User 2: " . $responses[1] . "\n");
        fwrite(STDERR, "==============================\n");

        // 5. ASSERTION DATABASE (Gunakan koneksi 'default' PostgreSQL, BUKAN sqlite)
        $db = Database::connect('default');
        
        $balance = $db->table('stock_balances')->where('product_id', $this->productId)->get()->getRow();
        $this->assertNotNull($balance, "Data stok produk tidak ditemukan!");
        
        // Pastikan quantity 0 (tidak minus)
        $this->assertEquals(0, $balance->quantity, "GAGAL! Stok saat ini adalah {$balance->quantity}. Stok tidak boleh minus dan harus 0!");

        $deliveryCount = $db->table('deliveries')->where('sales_order_id', $this->soId)->countAllResults();
        $this->assertEquals(1, $deliveryCount, "GAGAL! Ada $deliveryCount delivery yang tersimpan. Seharusnya hanya 1!");
    }

    private function extractCsrf($html): string
    {
        preg_match('/name="csrf_test_name" value="([^"]+)"/', $html, $matches);
        return $matches[1] ?? '';
    }
}