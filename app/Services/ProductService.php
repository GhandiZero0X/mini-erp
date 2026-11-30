<?php

namespace App\Services;

use App\Libraries\InputGuard;
use App\Models\ProductModel;
use CodeIgniter\Database\Exceptions\DatabaseException;
use Config\Master as MasterConfig;

/**
 * Logika bisnis UC-04 Mengelola Produk.
 *
 * Setiap perubahan data (tambah/ubah/hapus) dicatat ke master_logs oleh ProductModel dalam transaction yang sama,
 * karena itu create/update/delete menerima $userId (pelaku).
 */
class ProductService
{
    public const DEFAULTS = [
        'product_code_required'     => 'Kode produk wajib diisi.',
        'product_code_taken'        => 'Kode produk sudah digunakan.',
        'product_code_max'          => 'Kode produk maksimal 30 karakter.',
        'product_name_required'     => 'Nama produk wajib diisi.',
        'product_name_max'          => 'Nama produk maksimal 150 karakter.',
        'product_unit_required'     => 'Satuan wajib dipilih.',
        'product_unit_invalid'      => 'Satuan tidak valid.',
        'product_category_required' => 'Kategori wajib dipilih.',
        'product_category_invalid'  => 'Kategori tidak valid.',
        'product_price_invalid'     => 'Harga harus berupa angka dan tidak boleh negatif.',

        'product_min_stock_invalid'       => 'Batas bawah harus berupa bilangan bulat ≥ 0.',
        'product_max_stock_invalid'       => 'Batas atas harus berupa bilangan bulat ≥ 0, atau dikosongkan.',
        'product_max_stock_less_than_min' => 'Batas atas tidak boleh kurang dari batas bawah.',

        'product_code_locked'       => 'Kode produk tidak dapat diubah karena sudah digunakan pada transaksi.',
        'product_created'           => 'Produk berhasil ditambahkan.',
        'product_updated'           => 'Produk berhasil diperbarui.',
        'product_deleted'           => 'Produk berhasil dihapus.',
        'in_use'                    => 'Data tidak dapat dihapus karena sudah digunakan pada %s.',
        'not_found'                 => 'Data tidak ditemukan.',
        'save_failed'               => 'Data gagal disimpan karena terjadi kesalahan sistem. Silakan coba lagi.',
    ];

    private ProductModel $products;
    private array $msg;

    public function __construct(?ProductModel $products = null, ?MasterConfig $cfg = null)
    {
        $this->products = $products ?? new ProductModel();
        $this->msg      = array_merge(self::DEFAULTS, ($cfg ?? config('Master'))->messages ?? []);
    }

    public function listPage(string $search = ''): array
    {
        $search = InputGuard::cleanSearch($search);
        $rows   = $this->products->listPage($search, 10);

        return ['rows' => $rows, 'pager' => $this->products->pager];
    }

    public function find(int $id): ?array
    {
        $p = $this->products->findById($id);
        if ($p === null) {
            return null;
        }
        $p['code_locked'] = $this->products->isUsed($id);

        return $p;
    }

    public function categoryOptions(): array
    {
        return $this->products->categoryOptions();
    }

    public function unitOptions(): array
    {
        return $this->products->unitOptions();
    }

    /**
     * Tambah produk. Kode TIDAK diinput: dibuat otomatis dari kode kategori + nomor urut oleh ProductModel.
     * $userId = pelaku, dicatat di master_logs.
     */
    public function create(array $input, int $userId): array
    {
        $in     = self::clean($input);
        $errors = self::validateFields($in, $this->msg);

        if (! isset($errors['category_id']) && ! $this->products->categoryExists($in['category_id'])) {
            $errors['category_id'] = $this->msg['product_category_invalid'];
        }
        if (! isset($errors['unit_id']) && ! $this->products->unitExists($in['unit_id'])) {
            $errors['unit_id'] = $this->msg['product_unit_invalid'];
        }
        if ($errors !== []) {
            return $this->invalid($errors);
        }

        try {
            $this->products->insertProduct($this->payload($in), $userId);
        } catch (DatabaseException $e) {
            return $this->afterWriteFailure($in, null, $e);
        }

        return $this->success('product_created');
    }

    /** Ubah produk. Kode dan kategori terkunci: kode otomatis mengikuti kategori saat produk dibuat. */
    public function update(int $id, array $input, int $userId): array
    {
        $current = $this->products->findById($id);
        if ($current === null) {
            return $this->failure('not_found', 'not_found');
        }

        $in                = self::clean($input);
        $in['category_id'] = (int) $current['category_id'];                  // abaikan kategori dari browser

        $errors = self::validateFields($in, $this->msg);
        if (! isset($errors['unit_id']) && ! $this->products->unitExists($in['unit_id'])) {
            $errors['unit_id'] = $this->msg['product_unit_invalid'];
        }
        if ($errors !== []) {
            return $this->invalid($errors);
        }

        try {
            $affected = $this->products->updateProduct($id, $this->payload($in), $userId);
        } catch (DatabaseException $e) {
            return $this->afterWriteFailure($in, $id, $e);
        }

        if ($affected === 0) {
            return $this->failure('not_found', 'not_found');
        }

        return $this->success('product_updated');
    }

    public function delete(int $id, int $userId): array
    {
        try {
            $status = $this->products->deleteIfUnused($id, $userId);
        } catch (DatabaseException $e) {
            log_message('warning', 'Hapus produk ditolak database: ' . $e->getMessage());

            return $this->products->isUsed($id) ? $this->inUse() : $this->failure('save_failed');
        }

        return match ($status) {
            'ok'        => $this->success('product_deleted'),
            'not_found' => $this->failure('not_found', 'not_found'),
            default     => $this->inUse(),
        };
    }

    // ------------------------------------------------------------------
    // Validasi & normalisasi (murni, mudah diuji)
    // ------------------------------------------------------------------

    public static function validateFields(array $in, array $msg): array
    {
        $e = [];

        if ($in['name'] === '') {
            $e['name'] = $msg['product_name_required'];
        } elseif (mb_strlen($in['name']) > 150) {
            $e['name'] = $msg['product_name_max'];
        } elseif (InputGuard::hasForbidden($in['name'])) {
            $e['name'] = InputGuard::MESSAGE;
        }

        if ($in['unit_id'] <= 0) {
            $e['unit_id'] = $msg['product_unit_required'];
        }

        if ($in['category_id'] <= 0) {
            $e['category_id'] = $msg['product_category_required'];
        }

        foreach (['purchase_price', 'selling_price'] as $f) {
            if (! self::isValidPrice($in[$f])) {
                $e[$f] = $msg['product_price_invalid'];
            }
        }

        // clean() sudah memastikan min_stock bertipe int (dari cast), jadi tinggal cek >= 0
        if ($in['min_stock'] < 0) {
            $e['min_stock'] = $msg['product_min_stock_invalid'];
        }

        // max_stock boleh kosong = tanpa batas atas
        if ($in['max_stock'] !== '') {
            if (! ctype_digit((string) $in['max_stock'])) {
                $e['max_stock'] = $msg['product_max_stock_invalid'];
            } elseif ((int) $in['max_stock'] < $in['min_stock']) {
                $e['max_stock'] = $msg['product_max_stock_less_than_min'];
            }
        }

        return $e;
    }

    public static function isValidPrice(string $v): bool
    {
        return (bool) preg_match('/^\d{1,13}(\.\d{1,2})?$/', $v);
    }

    /** Samakan tipe dan buang spasi di tepi; nama dirapatkan spasinya. */
    public static function clean(array $input): array
    {
        return [
            'name'           => InputGuard::squish((string) ($input['name'] ?? '')),
            'unit_id'        => (int) ($input['unit_id'] ?? 0),
            'purchase_price' => trim((string) ($input['purchase_price'] ?? '')),
            'selling_price'  => trim((string) ($input['selling_price'] ?? '')),
            'category_id'    => (int) ($input['category_id'] ?? 0),
            'min_stock'      => max(0, (int) ($input['min_stock'] ?? 0)),
            'max_stock'      => trim((string) ($input['max_stock'] ?? '')),
        ];
    }

    private function payload(array $in): array
    {
        return [
            'name'           => $in['name'],
            'unit_id'        => $in['unit_id'],
            'purchase_price' => $in['purchase_price'],
            'selling_price'  => $in['selling_price'],
            'category_id'    => $in['category_id'],
            'min_stock'      => $in['min_stock'],
            'max_stock'      => $in['max_stock'] === '' ? null : (int) $in['max_stock'],
        ];
    }

    private function afterWriteFailure(array $in, ?int $exceptId, \Throwable $e): array
    {
        if (! $this->products->categoryExists($in['category_id'])) {
            return $this->invalid(['category_id' => $this->msg['product_category_invalid']]);
        }
        if (! $this->products->unitExists($in['unit_id'])) {
            return $this->invalid(['unit_id' => $this->msg['product_unit_invalid']]);
        }
        log_message('error', 'Gagal menyimpan produk: ' . $e->getMessage());

        return $this->failure('save_failed');
    }

    private function inUse(): array
    {
        return [
            'ok' => false, 'code' => 'in_use', 'errors' => [], 'warning' => '',
            'message' => sprintf($this->msg['in_use'], 'transaksi atau catatan stok'),
        ];
    }

    private function success(string $key): array
    {
        return ['ok' => true, 'code' => 'ok', 'errors' => [], 'message' => $this->msg[$key], 'warning' => ''];
    }

    private function failure(string $key, string $code = 'failed'): array
    {
        return ['ok' => false, 'code' => $code, 'errors' => [], 'message' => $this->msg[$key], 'warning' => ''];
    }

    private function invalid(array $errors): array
    {
        return ['ok' => false, 'code' => 'invalid', 'errors' => $errors, 'message' => '', 'warning' => ''];
    }
}