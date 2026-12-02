<?php

namespace App\Services;

use App\Models\ProductModel;
use App\Models\PurchaseOrderModel;
use CodeIgniter\Database\Exceptions\DatabaseException;
use Config\Documents;

class PurchaseOrderService
{
    private const MAX_CENTS = 999_999_999_999_999;

    private const MAX_ROWS = 100;

    private PurchaseOrderModel $orders;
    private ProductModel $products;
    private array $msg;
    private bool $enforceMaxStock;
    private ?PriceAuthorizationService $priceAuth;

    public function __construct(
        ?PurchaseOrderModel $orders = null,
        ?\Config\Purchasing $cfg = null,
        ?ProductModel $products = null,
        ?PriceAuthorizationService $priceAuth = null
    ) {
        $this->priceAuth = $priceAuth;
        $this->orders   = $orders   ?? new PurchaseOrderModel();
        $this->products = $products ?? new ProductModel();
        $this->msg      = array_merge(
            [
                // Fallback bila belum ditambahkan ke Config\Purchasing::$messages
                'stock_at_max'            => 'Stok produk sudah mencapai batas maksimal, tidak dapat dipesan.',
                'stock_exceeds_max'       => 'Jumlah melebihi kapasitas. Sisa yang dapat dipesan: %d (maks %d, sudah ada %d).',
                'item_cancelled'          => 'Sisa kuantitas item berhasil dibatalkan.',
                'item_not_found'          => 'Item Purchase Order tidak ditemukan.',
                'item_cancel_not_allowed' => 'Pembatalan item hanya dapat dilakukan pada PO berstatus Approved.',
                'item_cancel_qty_invalid' => 'Jumlah yang dibatalkan harus antara 1 hingga %d.',
            ],
            ($cfg ?? config('Purchasing'))->messages
        );
        $this->enforceMaxStock = (bool) (($cfg ?? config('Purchasing'))->enforceMaxStock ?? false);
    }

    public function listPage(string $search = '', string $status = '', bool $receivableOnly = false): array
    {
        if ($receivableOnly) {
            $rows = $this->orders->listReceivable($search, 10);

            return ['rows' => $rows, 'pager' => $this->orders->pager];
        }

        if (! in_array($status, config('Documents')->poStatuses, true)) {
            $status = '';
        }

        $rows = $this->orders->listPage($search, $status, 10);

        return ['rows' => $rows, 'pager' => $this->orders->pager];
    }

    public function find(int $id): ?array
    {
        $po = $this->orders->findById($id);
        if ($po === null) {
            return null;
        }

        $items     = $this->orders->itemsOf($id);
        $remaining = 0;
        foreach ($items as &$it) {
            $it['effective_qty'] = max(0, $it['quantity'] - $it['cancelled_qty']);
            $it['remaining']     = max(0, $it['effective_qty'] - $it['received']);
            $remaining          += $it['remaining'];
        }
        unset($it);

        $po['items']      = $items;
        $po['receipts']   = $this->orders->receiptsOf($id);
        $po['receivable'] = $po['status'] === Documents::PO_APPROVED && $remaining > 0;

        return $po;
    }

    public function formData(): array
    {
        return [
            'suppliers' => $this->orders->supplierOptions(),
            'products'  => $this->orders->productOptions(),
        ];
    }

    /** Buat PO Draft beserta itemnya (UC-07). */
    public function create(array $input, int $userId, array $managerAuth = []): array
    {
        $in     = self::clean($input);
        $errors = self::validateFields($in, $this->msg);
        $errors = $this->checkReferences($in, $errors);
        $errors = $this->checkStockLimits($in, $errors);

        if ($errors !== []) {
            return $this->invalid($errors);
        }

        [$header, $items] = self::buildPayload($in, $userId);

        // Harga berbeda dari harga master wajib diizinkan Manajer
        $auth = $this->authorizePrices($items, [], $managerAuth);
        if ($auth['error'] !== null) {
            return $this->invalid(['manager_auth' => $auth['error']]);
        }
        $items = $auth['items'];

        try {
            $saved = $this->orders->createWithItems($header, $items);
        } catch (DatabaseException $e) {
            $errors = $this->checkReferences($in, []);
            if ($errors !== []) {
                return $this->invalid($errors);
            }
            log_message('error', 'Gagal menyimpan Purchase Order: ' . $e->getMessage());

            return $this->failure('save_failed');
        }

        $r       = $this->success('po_created');
        $r['id'] = $saved['id'];

        return $r;
    }

    public function update(int $id, array $input, int $userId, array $managerAuth = []): array
    {
        // Cek status lebih dulu agar password Manajer tidak diminta untuk PO yang tidak bisa diubah
        $po = $this->orders->findById($id);
        if ($po === null) {
            return $this->failure('not_found', 'not_found');
        }
        if ($po['status'] !== Documents::PO_DRAFT) {
            return $this->failure('edit_not_draft', 'not_draft');
        }

        $in     = self::clean($input);
        $errors = self::validateFields($in, $this->msg);
        $errors = $this->checkReferences($in, $errors);
        $errors = $this->checkStockLimits($in, $errors);

        if ($errors !== []) {
            return $this->invalid($errors);
        }

        [$header, $items] = self::buildPayload($in, $userId);

        // Harga yang sudah tersimpan di PO ini tidak perlu diizinkan ulang
        $auth = $this->authorizePrices($items, $this->orders->itemsOf($id), $managerAuth);
        if ($auth['error'] !== null) {
            return $this->invalid(['manager_auth' => $auth['error']]);
        }
        $items = $auth['items'];

        try {
            $status = $this->orders->updateWithItems($id, $header, $items, $userId);
        } catch (DatabaseException $e) {
            // Cek ulang referensi (data bisa saja hilang bersamaan)
            $errors = $this->checkReferences($in, []);
            if ($errors !== []) {
                return $this->invalid($errors);
            }
            log_message('error', 'Gagal memperbarui Purchase Order: ' . $e->getMessage());

            return $this->failure('save_failed');
        }

        return match ($status) {
            'ok'        => $this->success('po_updated'),
            'not_found' => $this->failure('not_found', 'not_found'),
            'not_draft' => $this->failure('edit_not_draft', 'not_draft'),
            default     => $this->failure('save_failed'),
        };
    }

    public function approve(int $id, int $userId): array
    {
        try {
            $status = $this->orders->approve($id, $userId);
        } catch (DatabaseException $e) {
            log_message('error', 'Gagal menyetujui Purchase Order: ' . $e->getMessage());

            return $this->failure('save_failed');
        }

        return match ($status) {
            'ok'        => $this->success('po_approved'),
            'not_found' => $this->failure('not_found', 'not_found'),
            'not_draft' => $this->failure('approve_not_draft', 'not_draft'),
            'no_items'  => $this->failure('items_required', 'invalid'),
            default     => $this->failure('save_failed'),
        };
    }

    public function cancel(int $id, array $input, int $userId): array
    {
        $reason = trim((string) ($input['cancel_reason'] ?? ''));
        if ($reason === '') {
            return $this->invalid(['cancel_reason' => $this->msg['cancel_reason_required']]);
        }
        if (mb_strlen($reason) > 500) {
            return $this->invalid(['cancel_reason' => $this->msg['cancel_reason_max']]);
        }

        try {
            $status = $this->orders->cancel($id, $userId, $reason);
        } catch (DatabaseException $e) {
            log_message('error', 'Gagal membatalkan PO: ' . $e->getMessage());
            return $this->failure('save_failed');
        }

        return match ($status) {
            'ok'              => $this->success('po_cancelled'),
            'not_found'       => $this->failure('not_found', 'not_found'),
            'has_active_gr'   => $this->failure('po_cancel_has_gr', 'not_cancellable'),
            'not_cancellable' => $this->failure('po_cancel_not_allowed', 'not_cancellable'),
            default           => $this->failure('save_failed'),
        };
    }

    /** Tutup sebagian / batalkan sisa kuantitas item pada PO Approved (short-close). */
    public function cancelItem(int $poId, int $itemId, array $input, int $userId): array
    {
        $qtyRaw = trim((string) ($input['cancel_qty'] ?? ''));
        $reason = trim((string) ($input['cancel_reason'] ?? ''));

        $errors = [];
        if (! self::isValidQuantity($qtyRaw)) {
            $errors['cancel_qty'] = $this->msg['qty_invalid'];
        }
        if ($reason === '') {
            $errors['cancel_reason'] = $this->msg['cancel_reason_required'];
        } elseif (mb_strlen($reason) > 500) {
            $errors['cancel_reason'] = $this->msg['cancel_reason_max'];
        }

        if ($errors !== []) {
            return $this->invalid($errors);
        }

        try {
            $res = $this->orders->cancelItem($poId, $itemId, (int) $qtyRaw, $userId, $reason);
        } catch (DatabaseException $e) {
            log_message('error', 'Gagal membatalkan item PO: ' . $e->getMessage());
            return $this->failure('save_failed');
        }

        return match ($res['status']) {
            'ok'             => $this->success('item_cancelled'),
            'not_found'      => $this->failure('not_found', 'not_found'),
            'item_not_found' => $this->failure('item_not_found', 'not_found'),
            'not_approved'   => $this->failure('item_cancel_not_allowed', 'not_approved'),
            'invalid_qty'    => $this->invalid([
                'cancel_qty' => sprintf($this->msg['item_cancel_qty_invalid'], $res['max'] ?? 0),
            ]),
            default          => $this->failure('save_failed'),
        };
    }

    // ---------------- Validasi & perhitungan (murni) ----------------

    public static function clean(array $input): array
    {
        $rows = [];
        $raw  = is_array($input['items'] ?? null) ? $input['items'] : [];

        foreach ($raw as $idx => $r) {
            if (! is_array($r)) {
                continue;
            }
            $product = trim((string) ($r['product_id'] ?? ''));
            $qty     = trim((string) ($r['quantity'] ?? ''));
            if ($product === '' && $qty === '') {
                continue;
            }
            $rows[$idx] = [
                'product_id' => ctype_digit($product) ? (int) $product : 0,
                'quantity'   => $qty,
                'unit_price' => trim((string) ($r['unit_price'] ?? '')),
            ];
        }

        $supplier = trim((string) ($input['supplier_id'] ?? ''));

        return [
            'supplier_id' => ctype_digit($supplier) ? (int) $supplier : 0,
            'po_date'     => trim((string) ($input['po_date'] ?? '')),
            'rows'        => $rows,
        ];
    }

    public static function validateFields(array $in, array $msg): array
    {
        $e = [];

        if ($in['supplier_id'] <= 0) {
            $e['supplier_id'] = $msg['supplier_required'];
        }
        if (! self::isValidDate($in['po_date'])) {
            $e['po_date'] = $msg['date_invalid'];
        }

        if ($in['rows'] === []) {
            $e['items'] = $msg['items_required'];
        } elseif (count($in['rows']) > self::MAX_ROWS) {
            $e['items'] = $msg['items_max'];
        }

        $rowErrors = [];
        $seen      = [];
        foreach ($in['rows'] as $idx => $r) {
            $re = [];

            if ($r['product_id'] <= 0) {
                $re['product_id'] = $msg['product_required'];
            } elseif (isset($seen[$r['product_id']])) {
                $re['product_id'] = $msg['product_duplicate'];
            } else {
                $seen[$r['product_id']] = true;
            }

            if (! self::isValidQuantity($r['quantity'])) {
                $re['quantity'] = $msg['qty_invalid'];
            }
            if (! self::isValidPrice($r['unit_price'])) {
                $re['unit_price'] = $msg['price_invalid'];
            }

            if ($re !== []) {
                $rowErrors[$idx] = $re;
            }
        }

        if ($rowErrors !== []) {
            $e['item_rows'] = $rowErrors;
        } elseif ($in['rows'] !== [] && ! isset($e['items']) && self::totalCents($in['rows']) === null) {
            $e['items'] = $msg['total_too_large'];
        }

        return $e;
    }

    public static function isValidQuantity(string $v): bool
    {
        return (bool) preg_match('/^[1-9]\d{0,9}$/', $v) && (int) $v <= 2147483647;
    }

    public static function isValidPrice(string $v): bool
    {
        return (bool) preg_match('/^\d{1,13}(\.\d{1,2})?$/', $v);
    }

    public static function isValidDate(string $v): bool
    {
        return (bool) preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $v, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
    }

    public static function toCents(string $price): int
    {
        [$int, $dec] = array_pad(explode('.', $price, 2), 2, '');

        return ((int) $int) * 100 + (int) str_pad($dec, 2, '0');
    }

    public static function centsToString(int $cents): string
    {
        return sprintf('%d.%02d', intdiv($cents, 100), $cents % 100);
    }

    public static function lineCents(int $qty, int $priceCents): ?int
    {
        if ($qty > 0 && $priceCents > intdiv(self::MAX_CENTS, $qty)) {
            return null;
        }

        return $qty * $priceCents;
    }

    public static function totalCents(array $rows): ?int
    {
        $total = 0;
        foreach ($rows as $r) {
            $line = self::lineCents((int) $r['quantity'], self::toCents($r['unit_price']));
            if ($line === null) {
                return null;
            }
            $total += $line;
            if ($total > self::MAX_CENTS) {
                return null;
            }
        }

        return $total;
    }

    public static function buildPayload(array $in, int $userId): array
    {
        $items = [];
        $total = 0;

        foreach ($in['rows'] as $r) {
            $qty   = (int) $r['quantity'];
            $price = self::toCents($r['unit_price']);
            $line  = $qty * $price;
            $total += $line;

            $items[] = [
                'product_id' => $r['product_id'],
                'quantity'   => $qty,
                'unit_price' => self::centsToString($price),
                'subtotal'   => self::centsToString($line),
            ];
        }

        $header = [
            'po_date'      => $in['po_date'],
            'supplier_id'  => $in['supplier_id'],
            'total_amount' => self::centsToString($total),
            'created_by'   => $userId,
        ];

        return [$header, $items];
    }

    /**
     * Item yang harganya dianggap DIUBAH: berbeda dari harga master DAN
     * berbeda dari harga yang sudah tersimpan di PO ini (saat edit).
     *
     * @param array<int,string> $master product_id => harga beli master
     * @param array<int,string> $saved  product_id => harga satuan tersimpan
     *
     * @return int[] indeks item
     */
    public static function changedPriceIndexes(array $items, array $master, array $saved = []): array
    {
        $changed = [];
        foreach ($items as $i => $it) {
            $pid   = (int) $it['product_id'];
            $price = self::toCents((string) $it['unit_price']);

            if (isset($saved[$pid]) && $price === self::toCents((string) $saved[$pid])) {
                continue;
            }
            if (isset($master[$pid]) && $price === self::toCents((string) $master[$pid])) {
                continue;
            }
            $changed[] = $i;
        }

        return $changed;
    }

    // ------------------------------------------------------------------

    /**
     * Verifikasi Manajer bila ada harga diubah, lalu isi kolom jejak harga pada setiap item.
     *
     * @param list<array> $oldItems item PO sebelum diubah (kosong saat membuat PO)
     *
     * @return array{error:?string, items:array}
     */
    private function authorizePrices(array $items, array $oldItems, array $managerAuth): array
    {
        $old     = array_column($oldItems, null, 'product_id');
        $saved   = array_column($oldItems, 'unit_price', 'product_id');
        $master  = $this->orders->purchasePrices(array_column($items, 'product_id'));
        $changed = self::changedPriceIndexes($items, $master, $saved);

        $managerId = null;
        if ($changed !== []) {
            $this->priceAuth ??= new PriceAuthorizationService();
            $result = $this->priceAuth->verify(
                (string) ($managerAuth['username'] ?? ''),
                (string) ($managerAuth['password'] ?? '')
            );
            if (! $result['ok']) {
                return ['error' => $this->msg[$result['error']], 'items' => $items];
            }
            $managerId = $result['manager_id'];
        }

        $changed = array_flip($changed);
        $now     = date('Y-m-d H:i:sP');

        foreach ($items as $i => &$it) {
            $pid  = (int) $it['product_id'];
            $prev = $old[$pid] ?? null;

            if (isset($changed[$i])) {
                $it['price_master']      = $master[$pid] ?? null;
                $it['price_approved_by'] = $managerId;
                $it['price_approved_at'] = $now;
            } else {
                // Harga tetap sama dengan yang tersimpan: pertahankan jejak lama
                $keep = $prev !== null
                    && self::toCents((string) $prev['unit_price']) === self::toCents($it['unit_price']);

                $it['price_master']      = $keep ? ($prev['price_master'] ?? null) : null;
                $it['price_approved_by'] = $keep ? ($prev['price_approved_by'] ?? null) : null;
                $it['price_approved_at'] = $keep ? ($prev['price_approved_at'] ?? null) : null;
            }
        }
        unset($it);

        return ['error' => null, 'items' => $items];
    }

    private function checkReferences(array $in, array $errors): array
    {
        if (! isset($errors['supplier_id']) && $in['supplier_id'] > 0 && ! $this->orders->supplierExists($in['supplier_id'])) {
            $errors['supplier_id'] = $this->msg['supplier_invalid'];
        }

        $ids      = array_filter(array_column($in['rows'], 'product_id'), static fn ($v) => $v > 0);
        $existing = array_flip($this->orders->existingProductIds($ids));
        foreach ($in['rows'] as $idx => $r) {
            if ($r['product_id'] > 0 && ! isset($existing[$r['product_id']])) {
                $errors['item_rows'][$idx]['product_id'] = $this->msg['product_invalid'];
            }
        }

        return $errors;
    }

    /**
     * Pastikan total (current_stock + pending_po + qty_baru) tidak melewati max_stock.
     * Produk dengan max_stock = NULL (tanpa batas atas) dilewati.
     */
    private function checkStockLimits(array $in, array $errors): array
    {
        // max_stock hanya batas keras bila Config\Purchasing::$enforceMaxStock = true.
        // Selain itu form hanya menampilkan peringatan (PO boleh memesan melebihi max_stock).
        if (! $this->enforceMaxStock) {
            return $errors;
        }

        if ($in['rows'] === [] || isset($errors['items'])) {
            return $errors;
        }

        $ids = array_filter(array_column($in['rows'], 'product_id'), static fn ($v) => $v > 0);
        if ($ids === []) {
            return $errors;
        }

        $capacity = $this->products->stockCapacityFor($ids);

        foreach ($in['rows'] as $idx => $r) {
            $pid = (int) $r['product_id'];
            if ($pid <= 0 || ! isset($capacity[$pid])) {
                continue;
            }

            $cap = $capacity[$pid];
            if ($cap['max_stock'] === null) {
                continue; // tanpa batas atas
            }

            // Baris yang sudah gagal di validasi lain tidak perlu dicek ulang
            if (isset($errors['item_rows'][$idx]['quantity'])
                || isset($errors['item_rows'][$idx]['product_id'])) {
                continue;
            }

            $qty = (int) $r['quantity'];

            if ($cap['available_room'] <= 0) {
                $errors['item_rows'][$idx]['quantity'] = $this->msg['stock_at_max'];
                continue;
            }

            if ($qty > $cap['available_room']) {
                $errors['item_rows'][$idx]['quantity'] = sprintf(
                    $this->msg['stock_exceeds_max'],
                    $cap['available_room'],
                    $cap['max_stock'],
                    $cap['current_stock'] + $cap['pending_qty']
                );
            }
        }

        return $errors;
    }

    private function success(string $key): array
    {
        return ['ok' => true, 'code' => 'ok', 'errors' => [], 'message' => $this->msg[$key], 'id' => null];
    }

    private function failure(string $key, string $code = 'failed'): array
    {
        return ['ok' => false, 'code' => $code, 'errors' => [], 'message' => $this->msg[$key], 'id' => null];
    }

    private function invalid(array $errors): array
    {
        return ['ok' => false, 'code' => 'invalid', 'errors' => $errors, 'message' => '', 'id' => null];
    }
}