<?php
/**
 * Master Role (daftar). Hanya Admin.
 * @var array $rows       baris role + user_count + perm_count
 * @var \CodeIgniter\Pager\Pager|null $pager
 * @var bool $canWrite
 * @var string $search
 * @var array $protected  kode role bawaan (tidak boleh dihapus)
 */
$search  = $search ?? '';
$perPage = $pager ? ((int) $pager->getPerPage() ?: 10) : 10;
$page    = $pager ? $pager->getCurrentPage() : 1;
$offset  = ($page - 1) * $perPage;
$total   = max($pager ? (int) $pager->getTotal() : 0, $offset + count($rows));
$colspan = $canWrite ? 6 : 5;
?>
<?= $this->extend('layouts/main') ?>

<?= $this->section('content') ?>

<style>
.rol-head {
    position: relative;
    overflow: hidden;
    border-radius: 22px;
    padding: 1.35rem 1.6rem;
    color: #fff;
    background: linear-gradient(125deg, #4338ca 0%, #6d4aed 55%, #0ea5c6 130%);
    box-shadow: 0 18px 40px -24px rgba(67, 56, 202, .7);
}

.rol-head::before {
    content: "";
    position: absolute;
    width: 220px;
    height: 220px;
    right: -60px;
    top: -100px;
    border-radius: 50%;
    background: rgba(255, 255, 255, .11);
}

.rol-head>* {
    position: relative;
    z-index: 1;
}

.rol-head-ico {
    flex: 0 0 auto;
    width: 48px;
    height: 48px;
    display: grid;
    place-items: center;
    border-radius: 14px;
    background: rgba(255, 255, 255, .2);
    font-size: 1.35rem;
}

.rol-head h2 {
    font-size: 1.3rem;
    font-weight: 800;
    letter-spacing: -.01em;
    margin: 0;
}

.rol-head p {
    margin: .1rem 0 0;
    font-size: .86rem;
    opacity: .88;
}

.rol-head .btn-light {
    color: #4338ca;
    font-weight: 700;
    border: 0;
    box-shadow: 0 8px 18px -10px rgba(0, 0, 0, .5);
}

.rol-head .btn-light:hover {
    background: #fff;
    transform: translateY(-1px);
}

.rol-bar {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: .75rem;
    padding: .9rem 1.25rem;
    border-bottom: 1px solid var(--app-line);
}

.rol-search {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: .5rem;
    flex: 1 1 320px;
    max-width: 520px;
}

.rol-search-field {
    position: relative;
    flex: 1 1 220px;
}

.rol-search-field i {
    position: absolute;
    left: .85rem;
    top: 50%;
    transform: translateY(-50%);
    color: #9aa1b5;
    pointer-events: none;
}

.rol-search-field input {
    padding-left: 2.3rem;
    border-radius: 99px;
    background: #f8f9fd;
}

.rol-meta {
    color: var(--app-muted);
    font-size: .82rem;
}

.rol-meta b {
    color: var(--app-ink);
}

.rol-q {
    display: inline-flex;
    align-items: center;
    gap: .3rem;
    margin-left: .35rem;
    padding: .15rem .6rem;
    border-radius: 99px;
    background: #eef0ff;
    color: #4338ca;
    font-size: .76rem;
    font-weight: 700;
    overflow-wrap: anywhere;
}

.rol-table td {
    vertical-align: middle;
}

.rol-name {
    font-weight: 700;
    overflow-wrap: anywhere;
}

.rol-badge {
    display: inline-flex;
    align-items: center;
    gap: .3rem;
    padding: .25rem .75rem;
    border-radius: 99px;
    background: #f1f3f9;
    color: #3b4358;
    font-size: .82rem;
    font-weight: 700;
    border: 1px solid var(--app-line);
}

.rol-badge.is-perm {
    background: #eef0ff;
    color: #4338ca;
    border-color: #d6d9f5;
}

.rol-act {
    display: inline-grid;
    place-items: center;
    width: 34px;
    height: 34px;
    padding: 0;
    border: 0;
    border-radius: 10px;
    background: #f1f3f9;
    color: #475069;
    font-size: .95rem;
    text-decoration: none;
    transition: background .15s ease, color .15s ease, transform .15s ease;
}

.rol-act:hover {
    transform: translateY(-1px);
}

.rol-act.is-perm {
    background: #eef0ff;
    color: #4338ca;
}

.rol-act.is-perm:hover {
    background: #4338ca;
    color: #fff;
}

.rol-act.is-edit:hover {
    background: #e7e9fb;
    color: #4338ca;
}

.rol-act.is-del:hover {
    background: #fee2e2;
    color: #b91c1c;
}

.rol-act:focus-visible {
    outline: 2px solid #a5b4fc;
    outline-offset: 2px;
}

.rol-empty {
    padding: 3.2rem 1rem;
    text-align: center;
}

.rol-empty-ico {
    width: 60px;
    height: 60px;
    display: grid;
    place-items: center;
    margin: 0 auto 1rem;
    border-radius: 18px;
    background: #eef0ff;
    color: #4338ca;
    font-size: 1.6rem;
}

.rol-empty h3 {
    font-size: 1.05rem;
    font-weight: 800;
    margin-bottom: .25rem;
}

.rol-empty p {
    color: var(--app-muted);
    font-size: .88rem;
    margin-bottom: 1rem;
}

.rol-del-ico {
    width: 56px;
    height: 56px;
    display: grid;
    place-items: center;
    margin: 0 auto 1rem;
    border-radius: 18px;
    background: #fee2e2;
    color: #b91c1c;
    font-size: 1.5rem;
}

.rol-del-name {
    display: inline-block;
    max-width: 100%;
    padding: .2rem .65rem;
    border-radius: 8px;
    background: #f1f3f9;
    overflow-wrap: anywhere;
}

@media (max-width: 767.98px) {
    .rol-head {
        padding: 1.1rem;
    }

    .rol-table,
    .rol-table tbody,
    .rol-table tr,
    .rol-table td {
        display: block;
        width: 100%;
    }

    .rol-table thead {
        display: none;
    }

    .rol-table tbody tr {
        padding: .9rem 1.1rem;
        border-bottom: 1px solid var(--app-line);
    }

    .rol-table tbody tr:last-child {
        border-bottom: 0;
    }

    .rol-table tbody td {
        padding: .3rem 0;
        border: 0;
        background: transparent;
        box-shadow: none;
        text-align: left !important;
    }

    .rol-table td[data-th] {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 1rem;
    }

    .rol-table td[data-th]::before {
        content: attr(data-th);
        color: var(--app-muted);
        font-size: .76rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: .05em;
    }

    .rol-table td.rol-td-act {
        margin-top: .4rem;
    }
}

.rol-code {
    display: inline-block;
    min-width: 54px;
    padding: .25rem .7rem;
    border-radius: 8px;
    background: #eef0ff;
    color: #4338ca;
    font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
    font-size: .82rem;
    font-weight: 700;
    letter-spacing: .04em;
    text-align: center;
}

.rol-act:disabled {
    opacity: .4;
    cursor: not-allowed;
    transform: none;
}

.rol-act:disabled:hover {
    background: #f1f3f9;
    color: #475069;
}

.rol-core {
    display: inline-block;
    margin-left: .5rem;
    padding: .1rem .55rem;
    border-radius: 99px;
    background: #fef3c7;
    color: #92400e;
    font-size: .68rem;
    font-weight: 700;
    letter-spacing: .04em;
    text-transform: uppercase;
    vertical-align: middle;
}

.rol-note {
    border-radius: 14px;
    font-size: .84rem;
}
</style>

<div class="rol-head d-flex flex-wrap justify-content-between align-items-center gap-3">
    <div class="d-flex align-items-center gap-3">
        <span class="rol-head-ico" aria-hidden="true"><i class="bi bi-shield-lock"></i></span>
        <div>
            <h2>Role &amp; Hak Akses</h2>
            <p>Kelola peran pengguna serta atur modul dan izin aksi untuk setiap role.</p>
        </div>
    </div>

    <?php if ($canWrite): ?>
    <a href="<?= site_url('roles/new') ?>" class="btn btn-light">
        <i class="bi bi-plus-lg me-1"></i>Tambah Role
    </a>
    <?php endif; ?>
</div>

<div class="mb-3"></div>

<div class="alert alert-info rol-note py-2 mb-3" role="note">
    <i class="bi bi-info-circle me-1"></i>
    Klik ikon kunci (<i class="bi bi-key"></i>) pada kolom <strong>Aksi</strong> untuk mengatur modul apa saja yang
    dapat
    dilihat atau dikelola oleh masing-masing role.
</div>

<div class="card overflow-hidden">
    <div class="rol-bar">
        <form method="get" action="<?= site_url('roles') ?>" class="rol-search">
            <label class="rol-search-field mb-0">
                <i class="bi bi-search"></i>
                <input type="search" name="q" class="form-control" maxlength="100"
                    placeholder="Cari kode atau nama role" value="<?= esc($search, 'attr') ?>"
                    aria-label="Cari kode atau nama role" autocomplete="off">
            </label>
            <button type="submit" class="btn btn-primary px-3">Cari</button>
            <?php if ($search !== ''): ?>
            <a href="<?= site_url('roles') ?>" class="btn btn-outline-secondary">Reset</a>
            <?php endif; ?>
        </form>

        <?php if ($rows !== []): ?>
        <div class="rol-meta">
            Menampilkan <b><?= $offset + 1 ?>&ndash;<?= $offset + count($rows) ?></b> dari <b><?= $total ?></b> role
            <?php if ($search !== ''): ?>
            <span class="rol-q"><i class="bi bi-funnel"></i><?= esc($search) ?></span>
            <?php endif; ?>
        </div>
        <?php endif; ?>
    </div>

    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 rol-table">
            <thead>
                <tr>
                    <th style="width: 70px;" class="text-center">No</th>
                    <th style="width: 170px;">Kode</th>
                    <th>Nama Role</th>
                    <th class="text-center" style="width: 170px;">Izin Modul</th>
                    <th class="text-center" style="width: 170px;">Dipakai Pengguna</th>
                    <?php if ($canWrite): ?>
                    <th class="text-end" style="width: 145px;">Aksi</th>
                    <?php endif; ?>
                </tr>
            </thead>
            <tbody>
                <?php if ($rows === []): ?>
                <tr>
                    <td colspan="<?= $colspan ?>" class="p-0">
                        <div class="rol-empty">
                            <div class="rol-empty-ico"><i
                                    class="bi <?= $search !== '' ? 'bi-search' : 'bi-shield-lock' ?>"></i></div>
                            <?php if ($search !== ''): ?>
                            <h3>Role tidak ditemukan</h3>
                            <p>Tidak ada role yang cocok dengan &ldquo;<?= esc($search) ?>&rdquo;. Coba kata kunci lain.
                            </p>
                            <a href="<?= site_url('roles') ?>" class="btn btn-outline-secondary btn-sm">Reset
                                pencarian</a>
                            <?php else: ?>
                            <h3>Belum ada role</h3>
                            <?php if ($canWrite): ?>
                            <p>Tambahkan role pertama agar bisa dipilih pada akun pengguna.</p>
                            <a href="<?= site_url('roles/new') ?>" class="btn btn-primary btn-sm">
                                <i class="bi bi-plus-lg me-1"></i>Tambah Role
                            </a>
                            <?php else: ?>
                            <p class="mb-0">Role akan tampil di sini setelah ditambahkan.</p>
                            <?php endif; ?>
                            <?php endif; ?>
                        </div>
                    </td>
                </tr>
                <?php else: ?>
                <?php
                    $no = $offset;
                    foreach ($rows as $row):
                        $no++;
                        $used     = (int) $row['user_count'];
                        $permCnt  = (int) ($row['perm_count'] ?? 0);
                        $isCore   = in_array($row['code'], $protected, true);
                        $locked   = $isCore || $used > 0;
                        $delTitle = $isCore
                            ? 'Tidak dapat dihapus: role bawaan'
                            : ($used > 0 ? 'Tidak dapat dihapus: dipakai ' . $used . ' pengguna' : 'Hapus role'); ?>
                <tr>
                    <td class="text-center text-muted fw-medium"><?= $no ?></td>
                    <td data-th="Kode"><span class="rol-code"><?= esc($row['code']) ?></span></td>
                    <td>
                        <div class="rol-name">
                            <?= esc($row['name']) ?>
                            <?php if ($isCore): ?><span class="rol-core">Bawaan</span><?php endif; ?>
                        </div>
                    </td>
                    <td class="text-center" data-th="Izin Modul">
                        <span class="rol-badge is-perm">
                            <i class="bi bi-shield-check"></i> <?= $permCnt ?> Fitur
                        </span>
                    </td>
                    <td class="text-center" data-th="Dipakai Pengguna">
                        <span class="rol-badge">
                            <i class="bi bi-people"></i> <?= $used ?> Pengguna
                        </span>
                    </td>
                    <?php if ($canWrite): ?>
                    <td class="text-end text-nowrap rol-td-act">
                        <a href="<?= site_url('roles/' . $row['id'] . '/permissions') ?>" class="rol-act is-perm"
                            title="Atur hak akses role" aria-label="Atur hak akses <?= esc($row['name'], 'attr') ?>">
                            <i class="bi bi-key"></i>
                        </a>
                        <a href="<?= site_url('roles/' . $row['id'] . '/edit') ?>" class="rol-act is-edit"
                            title="Ubah nama role" aria-label="Ubah <?= esc($row['name'], 'attr') ?>">
                            <i class="bi bi-pencil-square"></i>
                        </a>
                        <button type="button" class="rol-act is-del" data-bs-toggle="modal"
                            data-bs-target="#deleteRoleModal" title="<?= esc($delTitle, 'attr') ?>"
                            aria-label="Hapus <?= esc($row['name'], 'attr') ?>"
                            data-action="<?= esc(site_url('roles/' . $row['id'] . '/delete'), 'attr') ?>"
                            data-label="<?= esc($row['code'] . ' - ' . $row['name'], 'attr') ?>"
                            <?= $locked ? 'disabled' : '' ?>>
                            <i class="bi bi-trash3"></i>
                        </button>
                    </td>
                    <?php endif; ?>
                </tr>
                <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <?php if ($pager !== null && $pager->getPageCount() > 1): ?>
    <div class="card-footer bg-white d-flex justify-content-end border-top-0 py-3">
        <?= $pager->links('default', 'bootstrap_full') ?>
    </div>
    <?php endif; ?>
</div>

<?php if ($canWrite): ?>
<div class="modal fade" id="deleteRoleModal" tabindex="-1" aria-labelledby="deleteRoleTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" style="max-width: 420px;">
        <form method="post" action="" id="deleteRoleForm" class="modal-content border-0" style="border-radius: 20px;">
            <?= csrf_field() ?>
            <div class="modal-body text-center p-4 pb-3">
                <div class="rol-del-ico"><i class="bi bi-trash3"></i></div>
                <h5 class="fw-bold mb-2" id="deleteRoleTitle">Hapus role?</h5>
                <p class="mb-2 text-muted small">Role berikut akan dihapus dan tindakan ini tidak dapat dibatalkan.</p>
                <strong class="rol-del-name" id="deleteRoleLabel"></strong>
            </div>
            <div class="modal-footer border-0 pt-0 px-4 pb-4 gap-2">
                <button type="button" class="btn btn-outline-secondary flex-fill m-0"
                    data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-danger flex-fill m-0">Hapus</button>
            </div>
        </form>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    var modal = document.getElementById('deleteRoleModal');
    var form = document.getElementById('deleteRoleForm');
    if (!modal) return;
    modal.addEventListener('show.bs.modal', function(event) {
        var btn = event.relatedTarget;
        if (!btn) return;
        form.action = btn.getAttribute('data-action');
        document.getElementById('deleteRoleLabel').textContent = btn.getAttribute('data-label');
    });
    form.addEventListener('submit', function() {
        var b = form.querySelector('button[type="submit"]');
        if (b) {
            b.disabled = true;
            b.textContent = 'Menghapus...';
        }
    });
});
</script>
<?php endif; ?>

<?= $this->endSection() ?>