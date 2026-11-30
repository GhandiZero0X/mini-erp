<?php

namespace App\Services;

use App\Libraries\InputGuard;
use App\Libraries\MasterLogger;
use App\Models\CategoryModel;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\Exceptions\DatabaseException;
use Config\Database;
use Config\Master as MasterConfig;

/**
 * Logika bisnis UC-03 Mengelola Kategori (VR-15, VR-19, VR-20).
 * Kategori punya kode (awalan kode produk otomatis), nama, dan deskripsi; ketiganya unik.
 *
 * Setiap perubahan data (tambah/ubah/hapus) dicatat ke master_logs (entity_type 'category')
 * dalam transaksi yang sama dengan perubahan datanya: kalau salah satu gagal, keduanya dibatalkan.
 *
 * Setiap method mengembalikan:
 *   ['ok' => bool, 'code' => 'ok'|'invalid'|'not_found'|'in_use'|'failed',
 *    'errors' => [field => pesan], 'message' => string]
 *
 * Teks pesan dibaca dari Config\Master::$messages; kunci yang belum ada memakai DEFAULTS.
 */
class CategoryService
{
    /** entity_type di master_logs. */
    private const LOG_TYPE = 'category';

    /** Kolom yang disimpan ke old_values/new_values (sama dengan CategorySeeder). */
    private const LOG_FIELDS = ['code', 'name', 'description'];

    public const DEFAULTS = [
        'category_code_required'        => 'Kode kategori wajib diisi.',
        'category_code_taken'           => 'Kode kategori sudah digunakan.',
        'category_code_max'             => 'Kode kategori maksimal 10 karakter.',
        'category_code_format'          => 'Kode kategori hanya boleh huruf dan angka, tanpa spasi.',
        'category_name_required'        => 'Nama kategori wajib diisi.',
        'category_name_taken'           => 'Nama kategori sudah digunakan.',
        'category_name_max'             => 'Nama kategori maksimal 100 karakter.',
        'category_description_required' => 'Deskripsi kategori wajib diisi.',
        'category_description_taken'    => 'Deskripsi kategori sudah digunakan.',
        'category_description_max'      => 'Deskripsi kategori maksimal 255 karakter.',
        'category_created'              => 'Kategori berhasil ditambahkan.',
        'category_updated'              => 'Kategori berhasil diperbarui.',
        'category_deleted'              => 'Kategori berhasil dihapus.',
        'in_use'                        => 'Data tidak dapat dihapus karena sudah digunakan pada %s.', // VR-15
        'not_found'                     => 'Data tidak ditemukan.',
        'save_failed'                   => 'Data gagal disimpan. Silakan coba lagi.',
    ];

    private CategoryModel $categories;
    private MasterLogger $logger;
    private BaseConnection $db;
    private array $msg;

    public function __construct(
        ?CategoryModel $categories = null,
        ?MasterConfig $cfg = null,
        ?MasterLogger $logger = null,
        ?BaseConnection $db = null
    ) {
        $this->categories = $categories ?? new CategoryModel();
        $this->db         = $db ?? Database::connect();   // koneksi yang sama dengan model & MasterLogger
        $this->logger     = $logger ?? new MasterLogger($this->db);
        $this->msg        = array_merge(self::DEFAULTS, ($cfg ?? config('Master'))->messages ?? []);
    }

    /**
     * Daftar halaman ini; $search = kata kunci kode/nama/deskripsi (boleh kosong).
     *
     * @return array{rows: array, pager: mixed, search: string}
     */
    public function listPage(string $search = ''): array
    {
        $search = self::cleanSearch($search);
        $rows   = $this->categories->listPage(10, $search);

        return ['rows' => $rows, 'pager' => $this->categories->pager, 'search' => $search];
    }

    /** Kata kunci pencarian: karakter terlarang dibuang, spasi dirapikan, maksimal 100 karakter. */
    public static function cleanSearch(mixed $q): string
    {
        return InputGuard::cleanSearch($q);
    }

    public function find(int $id): ?array
    {
        return $this->categories->findById($id);
    }

    /**
     * Tambah kategori (UC-03 langkah 3-6) + log 'create'.
     *
     * @param int $userId id user yang login (users.id), dicatat sebagai changed_by
     */
    public function create(array $input, int $userId): array
    {
        $in     = self::clean($input);
        $errors = $this->validate($in, null);
        if ($errors !== []) {
            return $this->invalid($errors);
        }

        $this->db->transBegin();
        try {
            $id = $this->categories->insertCategory($in);

            if ($id > 0) {
                // Sumber kebenaran = baris yang tersimpan di database
                $new = MasterLogger::snapshotForCreate($in, $this->categories->findById($id), self::LOG_FIELDS);

                $this->logger->log(
                    self::LOG_TYPE,
                    $id,
                    MasterLogger::label($new, 'code', 'name'),
                    MasterLogger::CREATE,
                    null,
                    $new,
                    $userId
                );

                $this->db->transCommit();

                return $this->success('category_created');
            }

            $this->db->transRollback();
        } catch (DatabaseException $e) {
            // Dua Admin menyimpan nilai sama bersamaan: pemeriksaan di atas lolos, UNIQUE di database menolak.
            // Rollback dulu (PostgreSQL membatalkan transaksi yang error) baru cek ulang.
            $this->db->transRollback();

            return $this->afterWriteFailure($in, null, $e);
        }

        return $this->afterWriteFailure($in, null);
    }

    /**
     * Ubah kategori (UC-03 langkah 7-8) + log 'update'.
     * Kode terkunci bila sudah dipakai produk (kode produk mengikutinya).
     * Log hanya berisi kolom yang berubah; bila tidak ada yang berubah, tidak ada yang ditulis.
     */
    public function update(int $id, array $input, int $userId): array
    {
        $current = $this->categories->findById($id);
        if ($current === null) {
            return $this->failure('not_found', 'not_found');                  // A5
        }

        $in = self::clean($input);
        if ($current['product_count'] > 0) {
            $in['code'] = $current['code'];                                   // abaikan kode dari browser
        }

        $errors = $this->validate($in, $id);
        if ($errors !== []) {
            return $this->invalid($errors);
        }

        [$old, $new] = MasterLogger::diff(MasterLogger::snapshot($current, self::LOG_FIELDS) ?? [], $in);
        if ($new === []) {
            return $this->success('category_updated');                        // tidak ada perubahan
        }

        $this->db->transBegin();
        try {
            $affected = $this->categories->updateCategory($id, $in);

            if ($affected > 0) {
                $this->logger->log(
                    self::LOG_TYPE,
                    $id,
                    MasterLogger::label($in, 'code', 'name'),                 // label = kondisi setelah diubah
                    MasterLogger::UPDATE,
                    $old,
                    $new,
                    $userId
                );

                $this->db->transCommit();

                return $this->success('category_updated');
            }

            $this->db->transRollback();
        } catch (DatabaseException $e) {
            $this->db->transRollback();

            return $this->afterWriteFailure($in, $id, $e);
        }

        // 0 baris terubah: kategori dihapus Admin lain di sela proses
        return $this->failure('not_found', 'not_found');
    }

    /** Hapus kategori (UC-03 langkah 9-10) + log 'delete'. Ditolak bila masih dipakai produk (VR-15, BR-09). */
    public function delete(int $id, int $userId): array
    {
        $current = $this->categories->findById($id);
        if ($current === null) {
            return $this->failure('not_found', 'not_found');                  // A5
        }
        if ($this->categories->productCount($id) > 0) {
            return $this->inUse();                                            // A3
        }

        $this->db->transBegin();
        try {
            $deleted = $this->categories->deleteById($id);

            if ($deleted > 0) {
                $this->logger->log(
                    self::LOG_TYPE,
                    $id,
                    MasterLogger::label($current, 'code', 'name'),            // snapshot sebelum dihapus
                    MasterLogger::DELETE,
                    MasterLogger::snapshot($current, self::LOG_FIELDS),
                    null,
                    $userId
                );

                $this->db->transCommit();

                return $this->success('category_deleted');
            }

            $this->db->transRollback();
        } catch (DatabaseException $e) {
            // Foreign key RESTRICT adalah pengaman terakhir
            $this->db->transRollback();
            log_message('warning', 'Hapus kategori ditolak database: ' . $e->getMessage());

            return $this->categories->productCount($id) > 0 ? $this->inUse() : $this->failure('save_failed');
        }

        return $this->categories->findById($id) === null
            ? $this->failure('not_found', 'not_found')
            : ($this->categories->productCount($id) > 0 ? $this->inUse() : $this->failure('save_failed'));
    }

    /**
     * Validasi format (murni, tanpa database, mudah diuji).
     *
     * @return array<string,string> field => pesan
     */
    public static function validateFields(array $in, array $msg): array
    {
        $e = [];

        if ($in['code'] === '') {
            $e['code'] = $msg['category_code_required'];
        } elseif (mb_strlen($in['code']) > 10) {
            $e['code'] = $msg['category_code_max'];
        } elseif (! preg_match('/^[A-Z0-9]+$/', $in['code'])) {
            $e['code'] = $msg['category_code_format'];                        // juga menolak spasi & tanda kutip
        }

        if ($in['name'] === '') {
            $e['name'] = $msg['category_name_required'];                      // VR-19
        } elseif (mb_strlen($in['name']) > 100) {
            $e['name'] = $msg['category_name_max'];
        } elseif (InputGuard::hasForbidden($in['name'])) {
            $e['name'] = InputGuard::MESSAGE;
        }

        if ($in['description'] === '') {
            $e['description'] = $msg['category_description_required'];
        } elseif (mb_strlen($in['description']) > 255) {
            $e['description'] = $msg['category_description_max'];
        } elseif (InputGuard::hasForbidden($in['description'])) {
            $e['description'] = InputGuard::MESSAGE;
        }

        return $e;
    }

    /** Format + keunikan (keunikan hanya dicek untuk field yang formatnya sudah benar). VR-20. */
    private function validate(array $in, ?int $exceptId): array
    {
        $errors = self::validateFields($in, $this->msg);

        if (! isset($errors['code']) && $this->categories->codeExists($in['code'], $exceptId)) {
            $errors['code'] = $this->msg['category_code_taken'];
        }
        if (! isset($errors['name']) && $this->categories->nameExists($in['name'], $exceptId)) {
            $errors['name'] = $this->msg['category_name_taken'];
        }
        if (! isset($errors['description']) && $this->categories->descriptionExists($in['description'], $exceptId)) {
            $errors['description'] = $this->msg['category_description_taken'];
        }

        return $errors;
    }

    /** Kode dijadikan huruf kapital tanpa spasi; nama & deskripsi: spasi ganda diringkas. */
    public static function clean(array $input): array
    {
        return [
            'code'        => mb_strtoupper(InputGuard::trimAll((string) ($input['code'] ?? ''))),
            'name'        => InputGuard::squish((string) ($input['name'] ?? '')),
            'description' => InputGuard::squish((string) ($input['description'] ?? '')),
        ];
    }

    /** Penulisan gagal: pastikan dulu apakah penyebabnya nilai kembar, kalau bukan baru dianggap kesalahan sistem (A7). */
    private function afterWriteFailure(array $in, ?int $exceptId, ?\Throwable $e = null): array
    {
        $errors = [];
        if ($this->categories->codeExists($in['code'], $exceptId)) {
            $errors['code'] = $this->msg['category_code_taken'];
        }
        if ($this->categories->nameExists($in['name'], $exceptId)) {
            $errors['name'] = $this->msg['category_name_taken'];
        }
        if ($this->categories->descriptionExists($in['description'], $exceptId)) {
            $errors['description'] = $this->msg['category_description_taken'];
        }
        if ($errors !== []) {
            return $this->invalid($errors);
        }
        if ($e !== null) {
            log_message('error', 'Gagal menyimpan kategori: ' . $e->getMessage());
        }

        return $this->failure('save_failed');
    }

    private function inUse(): array
    {
        return ['ok' => false, 'code' => 'in_use', 'errors' => [], 'message' => sprintf($this->msg['in_use'], 'produk')];
    }

    private function success(string $key): array
    {
        return ['ok' => true, 'code' => 'ok', 'errors' => [], 'message' => $this->msg[$key]];
    }

    private function failure(string $key, string $code = 'failed'): array
    {
        return ['ok' => false, 'code' => $code, 'errors' => [], 'message' => $this->msg[$key]];
    }

    private function invalid(array $errors): array
    {
        return ['ok' => false, 'code' => 'invalid', 'errors' => $errors, 'message' => ''];
    }
}