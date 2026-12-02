<?php

namespace App\Services;

use App\Libraries\MasterLogger;
use App\Models\UserModel;
use Config\Auth as AuthConfig;

/**
 * Logika bisnis autentikasi (UC-01, UC-02, NFR-16, NFR-17).
 * Controller dan Filter hanya memanggil kelas ini (Controller tipis, NFR-10).
 */
class AuthService
{
    private UserModel $users;
    private AuthConfig $cfg;
    private ?MasterLogger $logger = null;

    /** Hash palsu untuk menyamakan waktu respons saat username tidak ada. */
    private static ?string $dummyHash = null;

    public function __construct(?UserModel $users = null, ?AuthConfig $cfg = null, ?MasterLogger $logger = null)
    {
        $this->users  = $users ?? new UserModel();
        $this->cfg    = $cfg ?? config('Auth');
        $this->logger = $logger;
    }

    private function logger(): MasterLogger
    {
        return $this->logger ??= new MasterLogger();
    }

    /**
     * Proses login. Pesan gagal tidak membocorkan mana yang salah (VR-02).
     *
     * @param array{ip_address?:string, user_agent?:string} $meta
     * @return array{ok:bool, message:string}
     */
    public function attempt(string $username, string $password, array $meta = []): array
    {
        $msg  = $this->cfg->messages;
        $user = $this->users->findForLogin($username);

        if ($user === null) {
            $this->burnTime($password);
            $this->recordLoginLog(null, $username, false, 'Username tidak terdaftar', $meta);

            return $this->fail($msg['invalid']);
        }

        // VR-16: akun sedang terkunci
        if ($user['is_locked']) {
            $this->recordLoginLog($user, $username, false, 'Akun sedang terkunci', $meta);

            return $this->fail($msg['locked']);
        }

        // FR-23: kunci sudah kedaluwarsa -> terbuka otomatis, penghitung direset
        if ($user['locked_until'] !== null) {
            $this->users->resetAttempts($user['id']);
        }

        // A3: akun nonaktif memakai pesan yang sama dengan VR-02
        if (! $user['is_active']) {
            $this->burnTime($password);
            $this->recordLoginLog($user, $username, false, 'Akun nonaktif', $meta);

            return $this->fail($msg['invalid']);
        }

        // Masa berlaku akun sudah habis
        if ($user['is_expired']) {
            $this->burnTime($password);
            $this->recordLoginLog($user, $username, false, 'Masa berlaku akun habis', $meta);

            return $this->fail($msg['expired']);
        }

        if (! password_verify($password, $user['password_hash'])) {
            $result = $this->users->registerFailure($user['id'], $this->cfg->maxLoginAttempts, $this->cfg->lockMinutes);
            $reason = $result['locked']
                ? "Password salah (percobaan ke-{$result['count']}, akun dikunci otomatis)"
                : "Password salah (percobaan ke-{$result['count']})";

            $this->recordLoginLog($user, $username, false, $reason, $meta);

            return $this->fail($result['locked'] ? $msg['locked'] : $msg['invalid']);
        }

        // Berhasil
        if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
            $this->users->updatePasswordHash($user['id'], password_hash($password, PASSWORD_DEFAULT));
        }
        $this->users->markLogin($user['id']);
        $this->startSession($user);
        $this->recordLoginLog($user, $user['username'], true, null, $meta);

        return ['ok' => true, 'message' => ''];
    }

    /** Catat kegagalan validasi form login sebelum pengecekan database. */
    public function logValidationFailure(string $username, string $reason, array $meta = []): void
    {
        $this->recordLoginLog(null, $username, false, $reason, $meta);
    }

    /** Simpan riwayat percobaan login ke tabel master_logs. */
    private function recordLoginLog(?array $user, string $username, bool $success, ?string $reason, array $meta): void
    {
        try {
            $logger   = $this->logger();
            $entityId = $user !== null ? (int) $user['id'] : 0;
            $actorId  = $user !== null ? (int) $user['id'] : $logger->seederUserId();
            $label    = $user !== null
                ? MasterLogger::label($user, 'username', 'full_name')
                : ($username !== '' ? $username : '(tanpa username)');

            $values = [
                'status'     => $success ? 'Berhasil' : 'Gagal',
                'username'   => $username !== '' ? $username : '(kosong)',
                'ip_address' => $meta['ip_address'] ?? '-',
                'user_agent' => $meta['user_agent'] ?? '-',
            ];

            if ($success && $user !== null) {
                $values['role'] = $user['role_name'] ?? $user['role_code'] ?? '-';
            }

            if (! $success && $reason !== null) {
                $values['reason'] = $reason;
            }

            $logger->log(
                'auth',
                $entityId,
                $label,
                MasterLogger::CREATE,
                null,
                $values,
                $actorId
            );
        } catch (\Throwable $e) {
            // Jangan sampai error pencatatan log memblokir proses autentikasi user
            log_message('error', 'Gagal mencatat log login: ' . $e->getMessage());
        }
    }

    /** Buat sesi baru. ID sesi diganti untuk mencegah session fixation. */
    private function startSession(array $user): void
    {
        $session = session();
        $session->regenerate(true);
        $session->set([
            'user_id'       => $user['id'],
            'username'      => $user['username'],
            'full_name'     => $user['full_name'],
            'role_code'     => $user['role_code'],
            'role_name'     => $user['role_name'],
            'last_activity' => time(),
        ]);
    }

    /** Segarkan identitas & peran di sesi dari database (dipanggil filter tiap request). */
    public function refreshSession(array $user): void
    {
        session()->set([
            'full_name'     => $user['full_name'],
            'role_code'     => $user['role_code'],
            'role_name'     => $user['role_name'],
            'last_activity' => time(),
        ]);
    }

    /** Hapus seluruh data sesi (identitas & hak akses) dan ganti ID sesi. */
    public function logout(): void
    {
        $session = session();
        $keys    = array_filter(array_keys($_SESSION ?? []), static fn ($k) => ! str_starts_with((string) $k, '__ci'));
        if ($keys !== []) {
            $session->remove(array_values($keys));
        }
        $session->regenerate(true);
    }

    public function findActiveUser(int $id): ?array
    {
        return $this->users->findActiveById($id);
    }

    private function fail(string $message): array
    {
        return ['ok' => false, 'message' => $message];
    }

    /** Verifikasi hash palsu agar lama proses mirip dengan password salah (cegah user enumeration). */
    private function burnTime(string $password): void
    {
        self::$dummyHash ??= password_hash('dummy-password', PASSWORD_DEFAULT);
        password_verify($password, self::$dummyHash);
    }
}