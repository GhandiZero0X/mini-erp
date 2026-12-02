<?php

namespace App\Models;

use CodeIgniter\Database\BaseBuilder;
use CodeIgniter\Model;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Pembaca riwayat perubahan data master, transaksi & autentikasi (tabel master_logs). HANYA-BACA.
 */
class MasterLogHistoryModel extends Model
{
    protected $table         = 'master_logs';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $useTimestamps = false;
    protected $allowedFields = [];

    /** Jenis data master, transaksi & autentikasi => label tampilan. */
    public const ENTITY_TYPES = [
        'unit'           => 'Satuan',
        'category'       => 'Kategori',
        'product'        => 'Produk',
        'supplier'       => 'Supplier',
        'customer'       => 'Customer',
        'purchase_order' => 'Purchase Order',
        'goods_receipt'  => 'Goods Receipt',
        'sales_order'    => 'Sales Order',
        'delivery'       => 'Delivery',
        'auth'           => 'Login User',
    ];

    public const ACTIONS = ['create' => 'Dibuat', 'update' => 'Diubah', 'delete' => 'Dihapus'];
    public const SOURCES = ['app' => 'Aplikasi', 'seeder' => 'Seeder'];

    private const MONTHS = [1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];

    /** Kolom teknis yang diabaikan saat menghitung selisih pada aksi update. */
    private const IGNORED_ON_UPDATE = ['updated_at', 'created_at', 'deleted_at'];

    private const FIELD_LABELS = [
        'code'              => 'Kode',
        'name'              => 'Nama',
        'description'       => 'Deskripsi',
        'address'           => 'Alamat',
        'phone'             => 'Telepon',
        'email'             => 'Email',
        'contact_person'    => 'Kontak',
        'category_id'       => 'ID Kategori',
        'unit_id'           => 'ID Satuan',
        'purchase_price'    => 'Harga Beli',
        'selling_price'     => 'Harga Jual',
        'min_stock'         => 'Stok Minimum',
        'is_active'         => 'Status',
        'po_number'         => 'No. PO',
        'po_date'           => 'Tanggal PO',
        'supplier_id'       => 'ID Supplier',
        'gr_number'         => 'No. GR',
        'purchase_order_id' => 'ID Purchase Order',
        'receipt_date'      => 'Tanggal Penerimaan',
        'so_number'         => 'No. SO',
        'so_date'           => 'Tanggal SO',
        'customer_id'       => 'ID Customer',
        'delivery_number'   => 'No. Delivery',
        'sales_order_id'    => 'ID Sales Order',
        'delivery_date'     => 'Tanggal Pengiriman',
        'status'            => 'Status',
        'total_amount'      => 'Total',
        'approved_by'       => 'Disetujui Oleh (ID)',
        'cancelled_by'      => 'Dibatalkan Oleh (ID)',
        'cancel_reason'     => 'Alasan Pembatalan',
        'items'             => 'Daftar Item',
        'cancelled_item'    => 'Item Dibatalkan',
        'username'          => 'Username',
        'role'              => 'Peran',
        'reason'            => 'Keterangan',
        'ip_address'        => 'Alamat IP',
        'user_agent'        => 'Browser / Perangkat',
    ];

    // ==================================================================
    // Filter
    // ==================================================================

    /**
     * @return array{0: array<string,mixed>, 1: array<string,string>} [filter, errors]
     */
    public function normalizeFilter(array $in): array
    {
        $errors = [];
        $tz     = new DateTimeZone(date_default_timezone_get());
        $today  = new DateTimeImmutable('today', $tz);

        $hasDates = array_key_exists('start', $in) || array_key_exists('end', $in);
        $start    = $hasDates ? trim((string) ($in['start'] ?? '')) : $today->modify('-29 days')->format('Y-m-d');
        $end      = $hasDates ? trim((string) ($in['end'] ?? '')) : $today->format('Y-m-d');

        if ($start !== '' && ! self::isDate($start)) {
            $errors['period'] = 'Format tanggal mulai tidak valid.';
            $start            = '';
        }
        if ($end !== '' && ! self::isDate($end)) {
            $errors['period'] = 'Format tanggal akhir tidak valid.';
            $end              = '';
        }
        if ($errors === [] && $start !== '' && $end !== '' && $start > $end) {
            $errors['period'] = 'Tanggal mulai tidak boleh lebih besar dari tanggal akhir.';
        }

        $type   = (string) ($in['entity_type'] ?? '');
        $action = (string) ($in['action'] ?? '');
        $source = (string) ($in['source'] ?? '');
        $by     = (string) ($in['changed_by'] ?? '');

        return [[
            'start'       => $start,
            'end'         => $end,
            'entity_type' => isset(self::ENTITY_TYPES[$type]) ? $type : '',
            'action'      => isset(self::ACTIONS[$action]) ? $action : '',
            'source'      => isset(self::SOURCES[$source]) ? $source : '',
            'changed_by'  => ctype_digit($by) && strlen($by) <= 9 ? (int) $by : 0,
            'q'           => mb_substr(trim((string) ($in['q'] ?? '')), 0, 100),
        ], $errors];
    }

    private static function isDate(string $s): bool
    {
        $d = DateTimeImmutable::createFromFormat('!Y-m-d', $s);

        return $d !== false && $d->format('Y-m-d') === $s;
    }

    private function filtered(array $f): BaseBuilder
    {
        $tz = new DateTimeZone(date_default_timezone_get());
        $b  = $this->db->table('master_logs l')->join('users u', 'u.id = l.changed_by', 'left');

        if ($f['start'] !== '') {
            $b->where('l.created_at >=', (new DateTimeImmutable($f['start'], $tz))->setTime(0, 0)->format('Y-m-d H:i:sP'));
        }
        if ($f['end'] !== '') {
            $b->where('l.created_at <', (new DateTimeImmutable($f['end'], $tz))->setTime(0, 0)->modify('+1 day')->format('Y-m-d H:i:sP'));
        }
        if ($f['entity_type'] !== '') {
            $b->where('l.entity_type', $f['entity_type']);
        }
        if ($f['action'] !== '') {
            $b->where('l.action', $f['action']);
        }
        if ($f['source'] !== '') {
            $b->where('l.source', $f['source']);
        }
        if ($f['changed_by'] > 0) {
            $b->where('l.changed_by', $f['changed_by']);
        }
        if ($f['q'] !== '') {
            $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $f['q']) . '%';
            $b->groupStart()->where('l.entity_label ILIKE ' . $this->db->escape($like) . " ESCAPE '\\'", null, false);
            if (ctype_digit($f['q']) && strlen($f['q']) <= 9) {
                $b->orWhere('l.entity_id', (int) $f['q']);
            }
            $b->groupEnd();
        }

        return $b;
    }

    // ==================================================================
    // Query
    // ==================================================================

    /**
     * @param int|null $limit null = semua baris (untuk ekspor Excel)
     *
     * @return list<array<string,mixed>>
     */
    public function search(array $f, ?int $limit = null, int $offset = 0): array
    {
        $b = $this->filtered($f)
            ->select('l.id, l.entity_type, l.entity_id, l.entity_label, l.action, l.old_values, l.new_values, l.source, l.changed_by, l.created_at, u.full_name AS changed_by_name, u.username AS changed_by_username')
            ->orderBy('l.created_at', 'DESC')
            ->orderBy('l.id', 'DESC');

        if ($limit !== null) {
            $b->limit($limit, $offset);
        }

        return array_map([$this, 'decorate'], $b->get()->getResultArray());
    }

    public function countSearch(array $f): int
    {
        return (int) $this->filtered($f)->countAllResults();
    }

    /** @return array{create:int,update:int,delete:int} */
    public function countByAction(array $f): array
    {
        $out  = ['create' => 0, 'update' => 0, 'delete' => 0];
        $rows = $this->filtered($f)->select('l.action, COUNT(*) AS total')->groupBy('l.action')->get()->getResultArray();
        foreach ($rows as $r) {
            if (isset($out[$r['action']])) {
                $out[$r['action']] = (int) $r['total'];
            }
        }

        return $out;
    }

    /** Pengguna yang pernah melakukan perubahan (untuk dropdown filter). */
    public function changers(): array
    {
        return $this->db->table('master_logs l')
            ->select('u.id, u.full_name')
            ->join('users u', 'u.id = l.changed_by')
            ->distinct()
            ->orderBy('u.full_name', 'ASC')
            ->get()->getResultArray();
    }

    // ==================================================================
    // Penyajian baris
    // ==================================================================

    private function decorate(array $r): array
    {
        $tz = new DateTimeZone(date_default_timezone_get());
        $dt = (new DateTimeImmutable((string) $r['created_at']))->setTimezone($tz);

        $r['time_date']   = $dt->format('d') . ' ' . self::MONTHS[(int) $dt->format('n')] . ' ' . $dt->format('Y');
        $r['time_clock']  = $dt->format('H:i:s');
        $r['entity_name'] = self::ENTITY_TYPES[$r['entity_type']] ?? (string) $r['entity_type'];
        $r['changes']     = self::buildChanges((string) $r['action'], $r['old_values'] ?? null, $r['new_values'] ?? null);

        return $r;
    }

    /**
     * @return list<array{field:string,label:string,old:?string,new:?string}>
     */
    public static function buildChanges(string $action, mixed $oldJson, mixed $newJson): array
    {
        $old = self::decode($oldJson);
        $new = self::decode($newJson);
        $out = [];

        if ($action === 'create') {
            foreach ($new as $k => $v) {
                $out[] = self::change($k, null, self::fmt($k, $v));
            }
        } elseif ($action === 'delete') {
            foreach ($old as $k => $v) {
                $out[] = self::change($k, self::fmt($k, $v), null);
            }
        } else {
            foreach (array_unique(array_merge(array_keys($old), array_keys($new))) as $k) {
                if (in_array($k, self::IGNORED_ON_UPDATE, true)) {
                    continue;
                }
                $a = $old[$k] ?? null;
                $b = $new[$k] ?? null;
                if (json_encode($a) === json_encode($b)) {
                    continue;
                }
                $out[] = self::change((string) $k, self::fmt((string) $k, $a), self::fmt((string) $k, $b));
            }
        }

        return $out;
    }

    private static function change(string|int $key, ?string $old, ?string $new): array
    {
        $key = (string) $key;

        return [
            'field' => $key,
            'label' => self::FIELD_LABELS[$key] ?? ucfirst(str_replace('_', ' ', $key)),
            'old'   => $old,
            'new'   => $new,
        ];
    }

    private static function decode(mixed $json): array
    {
        if (is_array($json)) {
            return $json;
        }
        if (! is_string($json) || $json === '') {
            return [];
        }
        $d = json_decode($json, true);

        return is_array($d) ? $d : [];
    }

    private static function fmt(string $key, mixed $v): string
    {
        if (preg_match('/pass|hash|token|secret/i', $key) === 1) {
            return '••••••';
        }
        if ($v === null) {
            return '—';
        }
        if (is_bool($v)) {
            return $key === 'is_active' ? ($v ? 'Aktif' : 'Nonaktif') : ($v ? 'Ya' : 'Tidak');
        }
        if (is_array($v)) {
            if ($key === 'items') {
                $parts = [];
                foreach ($v as $it) {
                    if (! is_array($it)) {
                        continue;
                    }
                    $pid  = $it['product_id'] ?? '?';
                    $qty  = $it['quantity'] ?? $it['quantity_received'] ?? $it['quantity_delivered'] ?? 0;
                    $line = "Produk #{$pid} (Qty: {$qty}";
                    if (isset($it['unit_price'])) {
                        $line .= ", Harga: {$it['unit_price']}";
                    }
                    $line .= ')';
                    $parts[] = $line;
                }
                return $parts !== [] ? implode('; ', $parts) : '(kosong)';
            }

            if ($key === 'cancelled_item') {
                $pid = $v['product_id'] ?? '?';
                $qty = $v['cancelled_qty'] ?? 0;
                $res = "Produk #{$pid} (Batal: {$qty})";
                if (! empty($v['cancel_reason'])) {
                    $res .= " — {$v['cancel_reason']}";
                }
                return $res;
            }

            return (string) json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
        $s = (string) $v;

        return $s === '' ? '(kosong)' : $s;
    }
}