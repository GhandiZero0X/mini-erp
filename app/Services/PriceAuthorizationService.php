<?php

namespace App\Services;

use CodeIgniter\Database\BaseConnection;

/**
 * Verifikasi username + password Manajer untuk mengizinkan perubahan harga satuan.
 * Tidak mengubah sesi login: staf tetap login sebagai dirinya sendiri.
 * Aturan penguncian sama dengan login (NFR-17).
 */
class PriceAuthorizationService
{
    private BaseConnection $db;
    private \Config\Auth $auth;

    public function __construct(?BaseConnection $db = null, ?\Config\Auth $auth = null)
    {
        $this->db   = $db ?? db_connect();
        $this->auth = $auth ?? config('Auth');
    }

    /**
     * @return array{ok:bool, manager_id:?int, error:?string} error = kunci pesan di Config\Purchasing
     */
    public function verify(string $username, string $password): array
    {
        $username = trim($username);
        if ($username === '' || $password === '') {
            return $this->deny('price_auth_required');
        }

        $user = $this->db->query(
            'SELECT u.id, u.password_hash, r.code AS role_code,
                    CASE WHEN u.is_active THEN 1 ELSE 0 END AS active,
                    CASE WHEN u.locked_until > now() THEN 1 ELSE 0 END AS locked
               FROM users u
               JOIN roles r ON r.id = u.role_id
              WHERE u.username = ?',
            [$username]
        )->getRowArray();

        // Hanya akun aktif yang berhak menyetujui PO (manajer) yang boleh mengizinkan
        if (! $user || (int) $user['active'] !== 1 || ! $this->auth->allows($user['role_code'], 'po_approve', 'W')) {
            return $this->deny('price_auth_invalid');
        }

        if ((int) $user['locked'] === 1) {
            return $this->deny('price_auth_locked');
        }

        if (! password_verify($password, $user['password_hash'])) {
            $this->recordFailure((int) $user['id']);

            return $this->deny('price_auth_invalid');
        }

        $this->db->query(
            'UPDATE users SET failed_login_count = 0, locked_until = NULL WHERE id = ?',
            [(int) $user['id']]
        );

        return ['ok' => true, 'manager_id' => (int) $user['id'], 'error' => null];
    }

    /** Tambah hitungan gagal; kunci akun bila mencapai batas. Kunci yang sudah lewat mulai dari 1 lagi. */
    private function recordFailure(int $userId): void
    {
        $next = 'CASE WHEN locked_until <= now() THEN 1 ELSE failed_login_count + 1 END';

        $this->db->query(
            "UPDATE users
                SET failed_login_count = {$next},
                    locked_until = CASE WHEN ({$next}) >= ?
                                        THEN now() + (? * interval '1 minute')
                                        ELSE NULL END
              WHERE id = ?",
            [$this->auth->maxLoginAttempts, $this->auth->lockMinutes, $userId]
        );
    }

    private function deny(string $key): array
    {
        return ['ok' => false, 'manager_id' => null, 'error' => $key];
    }
}
