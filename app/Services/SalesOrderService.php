<?php

namespace App\Services;

use App\Libraries\MasterLogger;
use App\Models\SalesOrderModel;
use CodeIgniter\Database\Exceptions\DatabaseException;
use Config\Documents;

class SalesOrderService
{
    private const MAX_ROWS = 100;

    private SalesOrderModel $orders;
    private array $msg;
    private ?PriceAuthorizationService $priceAuth;

    public function __construct(?SalesOrderModel $orders = null, ?\Config\Sales $cfg = null, ?PriceAuthorizationService $priceAuth = null)
    {
        $this->priceAuth = $priceAuth;
        $this->orders = $orders ?? new SalesOrderModel();
        $this->msg    = ($cfg ?? config('Sales'))->messages;
    }

    public function listPage(string $search = '', string $status = '', bool $shippableOnly = false): array
    {
        if ($shippableOnly) {
            return ['rows' => $this->orders->listShippable($search, 10), 'pager' => $this->orders->pager];
        }
        if (! in_array($status, config('Documents')->soStatuses, true)) { $status = ''; }
        return ['rows' => $this->orders->listPage($search, $status, 10), 'pager' => $this->orders->pager];
    }

    public function find(int $id): ?array
    {
        $so = $this->orders->findById($id);
        if ($so === null) { return null; }

        $items     = $this->orders->itemsOf($id);
        $remaining = 0;
        foreach ($items as &$it) {
            $it['remaining'] = max(0, $it['quantity'] - $it['delivered']);
            $remaining      += $it['remaining'];
        }
        unset($it);

        $so['items']       = $items;
        $so['deliveries']  = $this->orders->deliveriesOf($id);
        $so['deliverable'] = $so['status'] === Documents::SO_OPEN && $remaining > 0;

        // Hapus logika virtual status
        return $so;
    }
    public function formData(): array
    {
        return [
            'customers' => $this->orders->customerOptions(),
            'products'  => $this->orders->productOptions(),
        ];
    }

    public function create(array $input, int $userId, array $managerAuth = []): array
    {
        $in     = self::clean($input);
        $errors = self::validateFields($in, $this->msg);
        $errors = $this->checkReferences($in, $errors);
        if ($errors !== []) { return $this->invalid($errors); }

        [$header, $items] = self::buildPayload($in, $userId);

        // Harga berbeda dari harga jual master wajib diizinkan Manajer
        $auth = $this->authorizePrices($items, [], $managerAuth);
        if ($auth['error'] !== null) { return $this->invalid(['manager_auth' => $auth['error']]); }
        $items = $auth['items'];

        try {
            $saved = $this->orders->createWithItems($header, $items);

            // Auto-PO adalah efek samping; kegagalannya tidak boleh membatalkan SO
            try {
                $this->generateAutoPO($saved['id'], $items, $userId);
            } catch (\Throwable $e) {
                log_message('error', 'Auto-PO exception: ' . $e->getMessage());
            }
        } catch (DatabaseException $e) {
            $errors = $this->checkReferences($in, []);
            if ($errors !== []) { return $this->invalid($errors); }
            log_message('error', 'Gagal menyimpan SO: ' . $e->getMessage());
            return $this->failure('save_failed');
        }

        $res       = $this->success('so_created');
        $res['id'] = $saved['id'];
        return $res;
    }

    public function update(int $id, array $input, int $userId, array $managerAuth = []): array
    {
        // Cek status lebih dulu agar password Manajer tidak diminta untuk SO yang tidak bisa diubah
        $so = $this->orders->findById($id);
        if ($so === null) { return $this->failure('so_not_found', 'not_found'); }
        if ($so['status'] !== Documents::SO_OPEN) { return $this->failure('so_edit_not_allowed', 'not_cancellable'); }

        $in     = self::clean($input);
        $errors = self::validateFields($in, $this->msg);
        $errors = $this->checkReferences($in, $errors);
        if ($errors !== []) { return $this->invalid($errors); }

        [$header, $items] = self::buildPayload($in, $userId);

        // Harga yang sudah tersimpan di SO ini tidak perlu diizinkan ulang
        $auth = $this->authorizePrices($items, $this->orders->itemsOf($id), $managerAuth);
        if ($auth['error'] !== null) { return $this->invalid(['manager_auth' => $auth['error']]); }
        $items = $auth['items'];

        try {
            $status = $this->orders->updateWithItems($id, $header, $items, $userId);
        } catch (DatabaseException $e) {
            log_message('error', 'Gagal memperbarui SO: ' . $e->getMessage());
            return $this->failure('save_failed');
        }

        return match ($status) {
            'ok'                  => $this->success('so_updated'),
            'not_found'           => $this->failure('so_not_found', 'not_found'),
            'not_cancellable'     => $this->failure('so_edit_not_allowed', 'not_cancellable'),
            'has_active_delivery' => $this->failure('so_cancel_has_delivery', 'not_cancellable'),
            'item_has_delivery_history' => $this->failure('so_item_has_delivery', 'not_cancellable'),
            default               => $this->failure('save_failed'),
        };
    }

    /**
     * Item yang harganya dianggap DIUBAH: berbeda dari harga jual master DAN
     * berbeda dari harga yang sudah tersimpan di SO ini (saat edit).
     *
     * @param array<int,string> $master product_id => harga jual master
     * @param array<int,string> $saved  product_id => harga satuan tersimpan
     *
     * @return int[] indeks item
     */
    public static function changedPriceIndexes(array $items, array $master, array $saved = []): array
    {
        $changed = [];
        foreach ($items as $i => $it) {
            $pid   = (int) $it['product_id'];
            $price = self::moneyToCents((string) $it['unit_price']);

            if (isset($saved[$pid]) && $price === self::moneyToCents((string) $saved[$pid])) { continue; }
            if (isset($master[$pid]) && $price === self::moneyToCents((string) $master[$pid])) { continue; }
            $changed[] = $i;
        }
        return $changed;
    }

    /**
     * Verifikasi Manajer bila ada harga diubah, lalu isi kolom jejak harga pada setiap item.
     *
     * @param list<array> $oldItems item SO sebelum diubah (kosong saat membuat SO)
     *
     * @return array{error:?string, items:array}
     */
    private function authorizePrices(array $items, array $oldItems, array $managerAuth): array
    {
        $old     = array_column($oldItems, null, 'product_id');
        $saved   = array_column($oldItems, 'unit_price', 'product_id');
        $master  = $this->orders->salePrices(array_column($items, 'product_id'));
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
                    && self::moneyToCents((string) $prev['unit_price']) === self::moneyToCents($it['unit_price']);

                $it['price_master']      = $keep ? ($prev['price_master'] ?? null) : null;
                $it['price_approved_by'] = $keep ? ($prev['price_approved_by'] ?? null) : null;
                $it['price_approved_at'] = $keep ? ($prev['price_approved_at'] ?? null) : null;
            }
        }
        unset($it);

        return ['error' => null, 'items' => $items];
    }

    private function generateAutoPO(int $soId, array $items, int $userId): void
    {
        $db = \Config\Database::connect();
        $shortages = [];

        foreach ($items as $it) {
            $sb = $db->table('stock_balances')->where('product_id', $it['product_id'])->get()->getRowArray();
            $physical = $sb ? (int) $sb['quantity'] : 0;

            if ($it['quantity'] > $physical) {
                $prod = $db->table('products')->select('purchase_price')
                    ->where('id', $it['product_id'])->get()->getRowArray();
                $purchasePrice = $prod ? $prod['purchase_price'] : 0;

                $shortages[] = [
                    'product_id' => $it['product_id'],
                    'qty'        => $it['quantity'] - $physical,
                    'price'      => $purchasePrice,
                ];
            }
        }

        if (empty($shortages)) {
            return;
        }

        $supplier = $db->table('suppliers')->get()->getRowArray();
        if (! $supplier) {
            return; // Belum ada supplier → lewati, jangan gagalkan SO
        }

        $db->transBegin();
        try {
            // ✅ next() WAJIB di dalam transaction
            $numbers  = new \App\Services\DocumentNumberService();
            $poNumber = $numbers->next('purchase_order', date('Y-m-d'));

            $db->table('purchase_orders')->insert([
                'po_number'     => $poNumber,
                'po_date'       => date('Y-m-d'),
                'supplier_id'   => $supplier['id'],
                'status'        => 'Draft',
                'total_amount'  => 0,
                'created_by'    => $userId,
                'cancel_reason' => 'AUTO-PO: Dari kekurangan stok SO #' . $soId,
            ]);
            $poId = $db->insertID();

            $poItemsLog = [];
            $total = 0;
            foreach ($shortages as $s) {
                $subtotal = $s['qty'] * $s['price'];
                $total   += $subtotal;

                $db->table('purchase_order_items')->insert([
                    'purchase_order_id' => $poId,
                    'product_id'        => $s['product_id'],
                    'quantity'          => $s['qty'],
                    'unit_price'        => $s['price'],
                    'subtotal'          => $subtotal,
                ]);
                $poItemsLog[] = [
                    'product_id' => (int) $s['product_id'],
                    'quantity'   => (int) $s['qty'],
                    'unit_price' => (string) $s['price'],
                    'subtotal'   => (string) $subtotal,
                ];
            }

            $db->table('purchase_orders')->where('id', $poId)->update(['total_amount' => $total]);

            (new MasterLogger($db))->log(
                'purchase_order',
                (int) $poId,
                $poNumber,
                MasterLogger::CREATE,
                null,
                [
                    'po_number'     => $poNumber,
                    'po_date'       => date('Y-m-d'),
                    'supplier_id'   => (int) $supplier['id'],
                    'status'        => 'Draft',
                    'total_amount'  => (string) $total,
                    'cancel_reason' => 'AUTO-PO: Dari kekurangan stok SO #' . $soId,
                    'items'         => $poItemsLog,
                ],
                $userId
            );

            $db->transCommit();
        } catch (\Throwable $e) {
            $db->transRollback();
            log_message('error', 'Auto-PO gagal dibuat: ' . $e->getMessage());
        }
    }

    public function cancel(int $id, array $input, int $userId): array
    {
        $reason = trim((string) ($input['cancel_reason'] ?? ''));
        if ($reason === '') { return $this->invalid(['cancel_reason' => $this->msg['cancel_reason_required']]); }
        if (mb_strlen($reason) > 500) { return $this->invalid(['cancel_reason' => $this->msg['cancel_reason_max']]); }

        try {
            $status = $this->orders->cancel($id, $userId, $reason);
        } catch (DatabaseException $e) {
            log_message('error', 'Gagal membatalkan SO: ' . $e->getMessage());
            return $this->failure('save_failed');
        }

        return match ($status) {
            'ok'                  => $this->success('so_cancelled'),
            'not_found'           => $this->failure('so_not_found', 'not_found'),
            'has_active_delivery' => $this->failure('so_cancel_has_delivery', 'not_cancellable'),
            'not_cancellable'     => $this->failure('so_cancel_not_allowed', 'not_cancellable'),
            default               => $this->failure('save_failed'),
        };
    }

    // ---------- Pure validators ----------

    public static function clean(array $input): array
    {
        $items = [];
        if (is_array($input['items'] ?? null)) {
            foreach ($input['items'] as $row) {
                if (! is_array($row)) { continue; }
                $items[] = [
                    'product_id' => trim((string) ($row['product_id'] ?? '')),
                    'quantity'   => trim((string) ($row['quantity']   ?? '')),
                    'unit_price' => trim((string) ($row['unit_price'] ?? '')),
                ];
            }
        }
        return [
            'so_date'     => trim((string) ($input['so_date'] ?? '')),
            'customer_id' => (int) ($input['customer_id'] ?? 0),
            'items'       => $items,
        ];
    }

    public static function validateFields(array $in, array $msg): array
    {
        $e = [];
        if (! PurchaseOrderService::isValidDate($in['so_date'])) { $e['so_date'] = $msg['so_date_invalid']; }
        if ($in['customer_id'] <= 0) { $e['customer_id'] = $msg['customer_required']; }
        if ($in['items'] === []) { $e['items'] = $msg['items_required']; return $e; }
        if (count($in['items']) > self::MAX_ROWS) { $e['items'] = $msg['items_too_many']; return $e; }

        $seen      = [];
        $rowErrors = [];
        foreach ($in['items'] as $idx => $row) {
            $rErr = [];
            $pid  = $row['product_id'] === '' ? 0 : (int) $row['product_id'];
            if ($pid <= 0)                 { $rErr['product_id'] = $msg['product_required']; }
            elseif (isset($seen[$pid]))    { $rErr['product_id'] = $msg['product_duplicate']; }
            else                           { $seen[$pid] = true; }

            if (! preg_match('/^[1-9]\d{0,9}$/', $row['quantity'])) {
                $rErr['quantity'] = $msg['quantity_invalid'];
            }
            if (! preg_match('/^\d{1,13}(\.\d{1,2})?$/', $row['unit_price'])) {
                $rErr['unit_price'] = $msg['unit_price_invalid'];
            }
            if ($rErr !== []) { $rowErrors[$idx] = $rErr; }
        }
        if ($rowErrors !== []) { $e['item_rows'] = $rowErrors; }
        return $e;
    }

    public function checkReferences(array $in, array $errors): array
    {
        if ($in['customer_id'] > 0 && ! $this->orders->customerExists($in['customer_id'])) {
            $errors['customer_id'] = $this->msg['customer_not_found'];
        }
        $ids = [];
        foreach ($in['items'] as $r) {
            $pid = (int) $r['product_id'];
            if ($pid > 0) { $ids[] = $pid; }
        }
        $missing = array_diff($ids, $this->orders->existingProductIds($ids));
        if ($missing !== []) {
            $errors['item_rows'] ??= [];
            foreach ($in['items'] as $idx => $r) {
                $pid = (int) $r['product_id'];
                if ($pid > 0 && in_array($pid, $missing, true)) {
                    $errors['item_rows'][$idx]['product_id'] = $this->msg['product_not_found'];
                }
            }
        }
        return $errors;
    }

    public static function buildPayload(array $in, int $userId): array
    {
        $totalCents = 0;
        $items      = [];
        foreach ($in['items'] as $row) {
            $qty        = (int) $row['quantity'];
            $priceCents = self::moneyToCents($row['unit_price']);
            $subCents   = $qty * $priceCents;
            $totalCents += $subCents;
            $items[] = [
                'product_id' => (int) $row['product_id'],
                'quantity'   => $qty,
                'unit_price' => self::centsToMoney($priceCents),
                'subtotal'   => self::centsToMoney($subCents),
            ];
        }
        return [
            [
                'so_date'      => $in['so_date'],
                'customer_id'  => $in['customer_id'],
                'total_amount' => self::centsToMoney($totalCents),
                'created_by'   => $userId,
            ],
            $items,
        ];
    }

    private static function moneyToCents(string $s): int
    {
        $s = str_replace(',', '.', $s);
        if (! preg_match('/^(\d+)(?:\.(\d{1,2}))?$/', $s, $m)) { return 0; }
        return (int) $m[1] * 100 + (int) str_pad($m[2] ?? '0', 2, '0');
    }

    private static function centsToMoney(int $cents): string
    {
        return intdiv($cents, 100) . '.' . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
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