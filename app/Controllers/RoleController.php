<?php

namespace App\Controllers;

use App\Libraries\MasterLogger;
use App\Models\RoleModel;
use CodeIgniter\HTTP\RedirectResponse;
use RuntimeException;
use Throwable;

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

    private function canManage(): bool
    {
        $roleCode = auth_user()['role_code'] ?? null;

        return config('Auth')->allows($roleCode, 'roles', 'W');
    }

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

    public function create()
    {
        if ($deny = $this->guard()) {
            return $deny;
        }

        $desc  = trim((string) $this->request->getPost('description'));
        $input = [
            'code'        => strtolower(trim((string) $this->request->getPost('code'))),
            'name'        => trim((string) $this->request->getPost('name')),
            'description' => $desc !== '' ? $desc : null,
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

        return redirect()->to(site_url("roles/{$id}/permissions"))
            ->with('success', "Role \"{$input['name']}\" berhasil dibuat. Silakan centang modul dan widget dashboard yang diizinkan.");
    }

    public function update(int $id)
    {
        if ($deny = $this->guard()) {
            return $deny;
        }

        $role = $this->roles->find($id);
        if (! $role) {
            return $this->toIndex()->with('error', 'Role tidak ditemukan.');
        }

        $desc  = trim((string) $this->request->getPost('description'));
        $input = [
            'name'        => trim((string) $this->request->getPost('name')),
            'description' => $desc !== '' ? $desc : null,
        ];

        $errors = $this->validateInput($input, $role);
        if ($errors !== []) {
            return redirect()->to(site_url("roles/{$id}/edit"))->with('errors', $errors)->with('old', $input);
        }

        if ($input['name'] === $role['name'] && $input['description'] === ($role['description'] ?? null)) {
            return $this->toIndex()->with('success', 'Tidak ada perubahan data.');
        }

        $old = [
            'code'        => $role['code'],
            'name'        => $role['name'],
            'description' => $role['description'] ?? null,
        ];
        $new = [
            'code'        => $role['code'],
            'name'        => $input['name'],
            'description' => $input['description'],
        ];

        $db = db_connect();
        $db->transBegin();

        try {
            if ($this->roles->update($id, $input) === false) {
                throw new RuntimeException('Update role gagal.');
            }

            (new MasterLogger($db))->log(
                'role',
                $id,
                "{$role['code']} - {$input['name']}",
                MasterLogger::UPDATE,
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

        $oldPerms = $this->roles->getPermissions($id);

        $db = db_connect();
        $db->transBegin();

        try {
            $this->roles->delete($id);

            (new MasterLogger($db))->log(
                'role',
                $id,
                "{$role['code']} - {$role['name']}",
                MasterLogger::DELETE,
                [
                    'code'        => $role['code'],
                    'name'        => $role['name'],
                    'description' => $role['description'] ?? null,
                    'permissions' => $oldPerms,
                ],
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

    public function permissions(int $id)
    {
        if ($deny = $this->guard()) {
            return $deny;
        }

        $role = $this->roles->find($id);
        if (! $role) {
            return $this->toIndex()->with('error', 'Role tidak ditemukan.');
        }

        return view('roles/permissions', [
            'title'          => 'Atur Hak Akses - ' . $role['name'],
            'role'           => $role,
            'catalog'        => config('Auth')->featureCatalog,
            'currentPerms'   => $this->roles->getPermissions($id),
            'lockedFeatures' => $role['code'] === 'admin' ? ['roles', 'users'] : [],
        ]);
    }

    public function savePermissions(int $id)
    {
        if ($deny = $this->guard()) {
            return $deny;
        }

        $role = $this->roles->find($id);
        if (! $role) {
            return $this->toIndex()->with('error', 'Role tidak ditemukan.');
        }

        $posted  = (array) ($this->request->getPost('perms') ?? []);
        $catalog = config('Auth')->featureCatalog;

        $normalized = [];
        foreach ($catalog as $features) {
            foreach ($features as $feature => $meta) {
                $allowedLevels = $meta['levels'];
                $sel           = $posted[$feature] ?? [];
                if (! is_array($sel)) {
                    continue;
                }

                $hasW = in_array('W', $allowedLevels, true) && ! empty($sel['W']);
                $hasR = in_array('R', $allowedLevels, true) && ! empty($sel['R']);

                if ($hasW) {
                    $normalized[$feature] = 'W';
                } elseif ($hasR) {
                    $normalized[$feature] = 'R';
                }
            }
        }

        if ($role['code'] === 'admin') {
            $normalized['roles'] = 'W';
            $normalized['users'] = 'W';
        }

        ksort($normalized);
        $oldPerms = $this->roles->getPermissions($id);
        ksort($oldPerms);

        if ($normalized === $oldPerms) {
            return $this->toIndex()->with('success', "Tidak ada perubahan hak akses untuk role \"{$role['name']}\".");
        }

        $db = db_connect();
        $db->transBegin();

        try {
            $this->roles->syncPermissions($id, $normalized);

            (new MasterLogger($db))->log(
                'role_permission',
                $id,
                "{$role['code']} - {$role['name']}",
                MasterLogger::UPDATE,
                $oldPerms,
                $normalized,
                $this->currentUserId(),
                'app'
            );

            $db->transCommit();
            config('Auth')->clearPermissionCache();
        } catch (Throwable $e) {
            $db->transRollback();
            log_message('error', '[RolePermission] gagal menyimpan: ' . $e->getMessage());

            return redirect()->to(site_url("roles/{$id}/permissions"))
                ->with('error', 'Hak akses gagal disimpan. Silakan coba lagi.');
        }

        return $this->toIndex()->with('success', "Hak akses role \"{$role['name']}\" berhasil diperbarui.");
    }

    private function validateInput(array $input, ?array $existing): array
    {
        $isCreate = $existing === null;

        $rules = [
            'name'        => 'required|min_length[3]|max_length[50]',
            'description' => 'permit_empty|max_length[255]',
        ];
        $messages = [
            'name' => [
                'required'   => 'Nama role wajib diisi.',
                'min_length' => 'Nama role minimal 3 karakter.',
                'max_length' => 'Nama role maksimal 50 karakter.',
            ],
            'description' => [
                'max_length' => 'Deskripsi maksimal 255 karakter.',
            ],
        ];

        if ($isCreate) {
            $rules['code'] = 'required|min_length[2]|max_length[30]|regex_match[/^[a-z][a-z0-9_]*$/]';
            $messages['code'] = [
                'required'    => 'Kode role wajib diisi.',
                'min_length'  => 'Kode role minimal 2 karakter.',
                'max_length'  => 'Kode role maksimal 30 karakter.',
                'regex_match' => 'Kode hanya boleh huruf kecil, angka, dan underscore, serta diawali huruf (contoh: manajer_sales).',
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