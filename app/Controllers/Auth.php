<?php

namespace App\Controllers;

use App\Services\AuthService;

/** UC-01 Login dan UC-02 Logout. Controller tipis: logika ada di AuthService. */
class Auth extends BaseController
{
    /** GET /login (UI-01) */
    public function login()
    {
        return view('auth/login');
    }

    /** POST /login */
    public function attempt()
    {
        $cfg      = config('Auth');
        $service  = new AuthService();
        $username = trim((string) $this->request->getPost('username'));
        $password = (string) $this->request->getPost('password');
        $meta     = $this->requestMeta();

        // VR-01: keduanya wajib diisi (A1)
        if ($username === '' || $password === '') {
            $service->logValidationFailure($username, 'Username atau password kosong', $meta);

            return $this->back($cfg->messages['required'], $username);
        }

        // Batas panjang sesuai kolom database; di luar itu pasti tidak cocok (VR-02)
        if (mb_strlen($username) > 50 || strlen($password) > 255) {
            $service->logValidationFailure(mb_substr($username, 0, 50), 'Input melebihi batas panjang karakter', $meta);

            return $this->back($cfg->messages['invalid'], $username);
        }

        $result = $service->attempt($username, $password, $meta);

        if (! $result['ok']) {
            return $this->back($result['message'], $username);
        }

        // Berhasil: langsung ke dashboard sesuai peran
        return redirect()->to('/dashboard');
    }

    /** POST /logout (dilindungi token CSRF) */
    public function logout()
    {
        $wasLoggedIn = session()->has('user_id');

        (new AuthService())->logout();

        // A1: sesi sudah berakhir sebelum logout -> langsung ke login tanpa pesan
        if (! $wasLoggedIn) {
            return redirect()->to('/login');
        }

        return redirect()->to('/login')->with('success', config('Auth')->messages['logout']);
    }

    /** Metadata klien untuk audit trail login. */
    private function requestMeta(): array
    {
        $ua = trim((string) $this->request->getUserAgent());

        return [
            'ip_address' => $this->request->getIPAddress(),
            'user_agent' => $ua !== '' ? mb_substr($ua, 0, 255) : '-',
        ];
    }

    /** Kembali ke form login dengan pesan. Password sengaja TIDAK dikirim balik ke browser. */
    private function back(string $message, string $username)
    {
        return redirect()->to('/login')
            ->with('error', $message)
            ->with('old_username', $username);
    }
}