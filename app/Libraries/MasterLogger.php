<?php

namespace App\Libraries;

use CodeIgniter\Database\BaseConnection;
use Config\Database;
use RuntimeException;

/**
 * Audit trail untuk data master & transaksi
 * (unit, category, product, supplier, customer, purchase_order, goods_receipt, sales_order, delivery).
 *
 * Setiap perubahan (create/update/delete) dicatat ke tabel master_logs:
 * - entity_type : unit | category | product | supplier | customer | purchase_order | goods_receipt | sales_order | delivery
 * - entity_id   : id baris yang berubah (bukan FK — log tetap ada walau data dihapus)
 * - entity_label: snapshot nama/kode saat kejadian
 * - action      : create | update | delete
 * - old_values  : null saat create; JSONB saat update/delete
 * - new_values  : null saat delete; JSONB saat create/update
 * - source      : app (dari UI) | seeder (dari DatabaseSeeder)
 * - changed_by  : FK users.id (RESTRICT — user tidak boleh dihapus kalau punya log)
 *
 * Log ditulis dalam transaksi yang sama dengan perubahan datanya (dipanggil dari Service/Model),
 * jadi kalau insert/update gagal, log juga ikut di-rollback.
 */
class MasterLogger
{
    public const CREATE = 'create';
    public const UPDATE = 'update';
    public const DELETE = 'delete';

    private BaseConnection $db;
    private ?int $seederUserId = null;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? Database::connect();
    }

    /**
     * Tulis satu baris ke master_logs.
     *
     * @param ?array  $old       null untuk CREATE; array kolom-lama untuk UPDATE/DELETE
     * @param ?array  $new       null untuk DELETE; array kolom-baru untuk CREATE/UPDATE
     * @param ?string $createdAt Timestamp kustom (opsional, dipakai oleh seeder untuk tanggal historis)
     */
    public function log(
        string $entityType,
        int $entityId,
        string $label,
        string $action,
        ?array $old,
        ?array $new,
        int $userId,
        string $source = 'app',
        ?string $createdAt = null
    ): void {
        $data = [
            'entity_type'  => $entityType,
            'entity_id'    => $entityId,
            'entity_label' => $label,
            'action'       => $action,
            'old_values'   => $old === null ? null : json_encode($old, JSON_UNESCAPED_UNICODE),
            'new_values'   => $new === null ? null : json_encode($new, JSON_UNESCAPED_UNICODE),
            'source'       => $source,
            'changed_by'   => $userId,
        ];

        if ($createdAt !== null) {
            $data['created_at'] = $createdAt;
        }

        $this->db->table('master_logs')->insert($data);
    }

    /**
     * Untuk aksi UPDATE: hanya simpan kolom yang benar-benar berubah,
     * supaya log tidak penuh data yang sama.
     *
     * @return array{0: array, 1: array} [old, new]
     */
    public static function diff(array $old, array $new): array
    {
        $o = $n = [];
        foreach ($new as $key => $value) {
            $hasOld = array_key_exists($key, $old);
            $oldVal = $hasOld ? $old[$key] : null;
            $same   = $hasOld && (
                (is_array($oldVal) || is_array($value))
                    ? json_encode($oldVal) === json_encode($value)
                    : (string) $oldVal === (string) $value
            );
            if (! $same) {
                $o[$key] = $oldVal;
                $n[$key] = $value;
            }
        }
        return [$o, $n];
    }

    /**
     * Label siap pakai untuk entity_label: gabungkan nilai kolom yang tidak kosong
     * dengan " - ", mis. "CLN-001 - Gentle Facial Wash 100 ml".
     *
     * @param array  $row     Data baris
     * @param string ...$keys Kolom yang digabung (urut sesuai pemakaian)
     */
    public static function label(array $row, string ...$keys): string
    {
        $parts = [];
        foreach ($keys as $k) {
            $v = trim((string) ($row[$k] ?? ''));
            if ($v !== '') {
                $parts[] = $v;
            }
        }
        return $parts === [] ? '(tanpa nama)' : implode(' - ', $parts);
    }

    /**
     * Ambil snapshot kolom-kolom tertentu dari sebuah baris, untuk old_values/new_values.
     *
     * @param ?array $row    Baris sumber (boleh null)
     * @param array  $fields Daftar nama kolom yang mau disimpan
     * @return ?array<string,mixed>
     */
    public static function snapshot(?array $row, array $fields): ?array
    {
        if ($row === null) {
            return null;
        }
        $out = [];
        foreach ($fields as $f) {
            $out[$f] = $row[$f] ?? null;
        }
        return $out;
    }

    /**
     * Ambil snapshot untuk CREATE: gabungkan nilai input yang sudah di-clean dengan
     * baris hasil insert.
     *
     * @param array  $input  Input yang sudah di-clean
     * @param ?array $stored Baris hasil findById setelah insert
     * @param array  $fields Daftar kolom yang mau disimpan
     * @return array<string,mixed>
     */
    public static function snapshotForCreate(array $input, ?array $stored, array $fields): array
    {
        $source = $stored ?? $input;
        return self::snapshot($source, $fields) ?? [];
    }

    /** User 'admin' dipakai sebagai pelaku untuk data seeder. */
    public function seederUserId(): int
    {
        if ($this->seederUserId === null) {
            $admin = $this->db->table('users')->select('id')->where('username', 'admin')->get()->getRowArray();
            if (! $admin) {
                throw new RuntimeException("User 'admin' tidak ada. Jalankan UserSeeder dulu.");
            }
            $this->seederUserId = (int) $admin['id'];
        }
        return $this->seederUserId;
    }
}