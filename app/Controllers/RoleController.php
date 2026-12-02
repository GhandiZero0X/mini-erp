<?php

namespace App\Controllers;

use App\Libraries\MasterLogger;
use App\Models\RoleModel;
use CodeIgniter\HTTP\RedirectResponse;
use RuntimeException;
use Throwable;

/**
 * Master Role (CRUD).
 * - Hanya Admin (fitur 'roles' di Config\Auth::$permissions; menu juga hanya tampil untuk Admin).
 * - Kode role: huruf kecil, angka, underscore, diawali huruf; unik; tidak bisa diubah setelah dibuat.
 * - Role bawaan (admin, purchasing, gudang, sales, manajer) tidak boleh dihapus.
 * - Role yang masih dipakai pengguna tidak boleh dihapus (FK users.role_id = RESTRICT).
 * - Setiap tambah / ubah / hapus dicatat ke master_logs dalam transaksi yang sama.
 */
class RoleController extends BaseController
{
    private const PER_PAGE = 10;

    private RoleModel $roles;

    public function __construct()
    {
        $this->roles = new RoleModel();
    }

    private function currentUserId(): int
    {
        return (int) (auth_user()['id'] ?? 0);
    }

    /** Fitur 'roles' di Config\Auth::$permissions: hanya Admin (W). Peran lain = ditolak. */
    private function canManage(): bool
    {
        $roleCode = auth_user()['role_code'] ?? null;

        return config('Auth')->allows($roleCode, 'roles', 'W');
    }

    /** Tolak akses jika bukan Admin (pesan VR-17). Mengembalikan redirect, atau null jika boleh. */
    private function guard(): ?RedirectResponse
    {
        if (! $this->canManage()) {
            return redirect()->to(site_url('dashboard'))
                ->with('error', config('Auth')->messages['forbidden']);
        }

        return null;
    }

    private function toIndex(): RedirectResponse
    {
        return redirect()->to(site_url('roles'));
    }

    // ---------------------------------------------------------------- DAFTAR
    public function index()
    {
        if ($deny = $this->guard()) {
            return $deny;
        }

        $search = trim((string) $this->request->getGet('q'));
        $rows   = $this->roles->listWithUserCount($search)->paginate(self::PER_PAGE);

        return view('roles/index', [
            'title'     => 'Role',
            'rows'      => $rows,
            'pager'     => $this->roles->pager,
            'canWrite'  => true,
            'search'    => $search,
            'protected' => RoleModel::PROTECTED_CODES,
        ]);
    }

    // ----------------------------------------------------------------- FORM
    public function new()
    {
        if ($deny = $this->guard()) {
            return $deny;
        }

        return $this->renderForm(null, site_url('roles/create'), 'Tambah Role');
    }

    public function edit(int $id)
    {
        if ($deny = $this->guard()) {
            return $deny;
        }

        $role = $this->roles->find($id);
        if (! $role) {
            return $this->toIndex()->with('error', 'Role tidak ditemukan.');
        }

        return $this->renderForm($role, site_url("roles/{$id}/update"), 'Ubah Role');
    }

    private function renderForm(?array $role, string $action, string $title)
    {
        return view('roles/form', [
            'title'  => $title,
            'role'   => $role,
            'action' => $action,
            'errors' => session()->getFlashdata('errors') ?? [],
            'old'    => session()->getFlashdata('old') ?? [],
        ]);
    }

    // --------------------------------------------------------------- TAMBAH
    public function create()
    {
        if ($deny = $this->guard()) {
            return $deny;
        }

        $input = [
            'code' => strtolower(trim((string) $this->request->getPost('code'))),
            'name' => trim((string) $this->request->getPost('name')),
        ];

        $errors = $this->validateInput($input, null);
        if ($errors !== []) {
            return redirect()->to(site_url('roles/new'))->with('errors', $errors)->with('old', $input);
        }

        $db = db_connect();
        $db->transBegin();

        try {
            if ($this->roles->insert($input) === false) {
                throw new RuntimeException('Insert role gagal.');
            }
            $id = (int) $this->roles->getInsertID();

            (new MasterLogger($db))->log(
                'role',
                $id,
                "{$input['code']} - {$input['name']}",
                MasterLogger::CREATE,
                null,
                $input,
                $this->currentUserId(),
                'app'
            );

            $db->transCommit();
        } catch (Throwable $e) {
            $db->transRollback();
            log_message('error', '[Role] gagal menambah: ' . $e->getMessage());

            return redirect()->to(site_url('roles/new'))->with('old', $input)
                ->with('error', 'Role gagal disimpan. Silakan coba lagi.');
        }

        return $this->toIndex()->with('success', "Role \"{$input['name']}\" berhasil ditambahkan.");
    }

    // ----------------------------------------------------------------- UBAH
    public function update(int $id)
    {
        if ($deny = $this->guard()) {
            return $deny;
        }

        $role = $this->roles->find($id);
        if (! $role) {
            return $this->toIndex()->with('error', 'Role tidak ditemukan.');
        }

        // Hanya nama yang boleh diubah; kode dikunci.
        $input = ['name' => trim((string) $this->request->getPost('name'))];

        $errors = $this->validateInput($input, $role);
        if ($errors !== []) {
            return redirect()->to(site_url("roles/{$id}/edit"))->with('errors', $errors)->with('old', $input);
        }

        if ($input['name'] === $role['name']) {
            return $this->toIndex()->with('success', 'Tidak ada perubahan data.');
        }

        $old = ['code' => $role['code'], 'name' => $role['name']];
        $new = ['code' => $role['code'], 'name' => $input['name']];

        $db = db_connect();
        $db->transBegin();

        try {
            if ($this->roles->update($id, ['name' => $input['name']]) === false) {
                throw new RuntimeException('Update role gagal.');
            }

            (new MasterLogger($db))->log(
                'role',
                $id,
                "{$role['code']} - {$input['name']}",
                'update',
                $old,
                $new,
                $this->currentUserId(),
                'app'
            );

            $db->transCommit();
        } catch (Throwable $e) {
            $db->transRollback();
            log_message('error', '[Role] gagal mengubah: ' . $e->getMessage());

            return redirect()->to(site_url("roles/{$id}/edit"))->with('old', $input)
                ->with('error', 'Role gagal diperbarui. Silakan coba lagi.');
        }

        return $this->toIndex()->with('success', "Role \"{$input['name']}\" berhasil diperbarui.");
    }

    // ---------------------------------------------------------------- HAPUS
    public function delete(int $id)
    {
        if ($deny = $this->guard()) {
            return $deny;
        }

        $role = $this->roles->find($id);
        if (! $role) {
            return $this->toIndex()->with('error', 'Role tidak ditemukan.');
        }

        if (RoleModel::isProtected($role['code'])) {
            return $this->toIndex()->with('error', "Role bawaan \"{$role['name']}\" tidak boleh dihapus.");
        }

        $userCount = $this->roles->countUsers($id);
        if ($userCount > 0) {
            return $this->toIndex()->with(
                'error',
                "Role \"{$role['name']}\" masih dipakai {$userCount} pengguna. Pindahkan pengguna tersebut ke role lain dulu."
            );
        }

        $db = db_connect();
        $db->transBegin();

        try {
            $this->roles->delete($id);

            (new MasterLogger($db))->log(
                'role',
                $id,
                "{$role['code']} - {$role['name']}",
                'delete',
                ['code' => $role['code'], 'name' => $role['name']],
                null,
                $this->currentUserId(),
                'app'
            );

            $db->transCommit();
        } catch (Throwable $e) {
            $db->transRollback();
            log_message('error', '[Role] gagal menghapus: ' . $e->getMessage());

            return $this->toIndex()->with('error', 'Role gagal dihapus. Pastikan tidak ada pengguna yang memakainya.');
        }

        return $this->toIndex()->with('success', "Role \"{$role['name']}\" berhasil dihapus.");
    }

    // ------------------------------------------------------------- VALIDASI
    /**
     * @param array      $input    data yang sudah di-trim
     * @param array|null $existing baris role saat ini (null = mode tambah)
     *
     * @return array<string,string> pesan error per field (kosong jika valid)
     */
    private function validateInput(array $input, ?array $existing): array
    {
        $isCreate = $existing === null;

        $rules = [
            'name' => 'required|min_length[3]|max_length[50]',
        ];
        $messages = [
            'name' => [
                'required'   => 'Nama role wajib diisi.',
                'min_length' => 'Nama role minimal 3 karakter.',
                'max_length' => 'Nama role maksimal 50 karakter.',
            ],
        ];

        if ($isCreate) {
            $rules['code'] = 'required|min_length[2]|max_length[30]|regex_match[/^[a-z][a-z0-9_]*$/]';
            $messages['code'] = [
                'required'    => 'Kode role wajib diisi.',
                'min_length'  => 'Kode role minimal 2 karakter.',
                'max_length'  => 'Kode role maksimal 30 karakter.',
                'regex_match' => 'Kode hanya boleh huruf kecil, angka, dan underscore, serta diawali huruf (contoh: staf_audit).',
            ];
        }

        $validation = service('validation', null, false);
        $validation->setRules($rules, $messages);
        $validation->run($input);
        $errors = $validation->getErrors();

        if ($isCreate && ! isset($errors['code']) && $this->roles->codeExists($input['code'])) {
            $errors['code'] = 'Kode role sudah dipakai.';
        }
        if (! isset($errors['name']) && $this->roles->nameExists($input['name'], (int) ($existing['id'] ?? 0))) {
            $errors['name'] = 'Nama role sudah dipakai.';
        }

        return $errors;
    }
}