<?php
/**
 * Master Role (form tambah/ubah). Hanya Admin.
 * @var array|null $role    null = tambah, array = ubah
 * @var string     $action
 * @var array      $errors  field => pesan
 * @var array      $old     isian sebelumnya (setelah gagal validasi)
 */
$isEdit = $role !== null;
$val    = static fn (string $f): string => (string) ($old[$f] ?? ($role[$f] ?? ''));
$err    = static fn (string $f): ?string => $errors[$f] ?? null;
?>
<?= $this->extend('layouts/main') ?>

<?= $this->section('content') ?>

<style>
.rof-head {
    position: relative;
    overflow: hidden;
    border-radius: 22px;
    padding: 1.35rem 1.6rem;
    color: #fff;
    background: linear-gradient(125deg, #4338ca 0%, #6d4aed 55%, #0ea5c6 130%);
    box-shadow: 0 18px 40px -24px rgba(67, 56, 202, .7);
}

.rof-head::before {
    content: "";
    position: absolute;
    width: 220px;
    height: 220px;
    right: -60px;
    top: -100px;
    border-radius: 50%;
    background: rgba(255, 255, 255, .11);
}

.rof-head>* {
    position: relative;
    z-index: 1;
}

.rof-head-ico {
    flex: 0 0 auto;
    width: 48px;
    height: 48px;
    display: grid;
    place-items: center;
    border-radius: 14px;
    background: rgba(255, 255, 255, .2);
    font-size: 1.35rem;
}

.rof-head h2 {
    font-size: 1.3rem;
    font-weight: 800;
    letter-spacing: -.01em;
    margin: 0;
}

.rof-head p {
    margin: .1rem 0 0;
    font-size: .86rem;
    opacity: .88;
}

.rof-card {
    max-width: 640px;
}

.rof-card .form-label {
    font-weight: 700;
    font-size: .86rem;
}

.rof-card .form-text {
    font-size: .78rem;
}

.rof-code {
    text-transform: none;
    font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
    letter-spacing: .05em;
}

.rof-req {
    color: #dc2626;
}
</style>

<div class="rof-head d-flex flex-wrap justify-content-between align-items-center gap-3">
    <div class="d-flex align-items-center gap-3">
        <span class="rof-head-ico" aria-hidden="true"><i class="bi bi-shield-lock"></i></span>
        <div>
            <h2><?= $isEdit ? 'Ubah Role' : 'Tambah Role' ?></h2>
            <p><?= $isEdit ? 'Perbarui nama dan deskripsi role.' : 'Isi kode, nama, dan deskripsi singkat role baru.' ?>
            </p>
        </div>
    </div>
</div>

<div class="mb-3"></div>

<div class="card rof-card">
    <div class="card-body p-4">
        <form method="post" action="<?= esc($action, 'attr') ?>" novalidate>
            <?= csrf_field() ?>

            <div class="mb-3">
                <label for="code" class="form-label">Kode Role <?php if (! $isEdit): ?><span
                        class="rof-req">*</span><?php endif; ?></label>
                <?php if ($isEdit): ?>
                <input type="text" id="code" class="form-control rof-code" value="<?= esc($role['code'], 'attr') ?>"
                    disabled>
                <div class="form-text">Kode dikunci karena dipakai sebagai pengenal tetap role pada hak akses.</div>
                <?php else: ?>
                <input type="text" id="code" name="code"
                    class="form-control rof-code<?= $err('code') ? ' is-invalid' : '' ?>" maxlength="30"
                    value="<?= esc($val('code'), 'attr') ?>" placeholder="Contoh: manajer_sales" autocomplete="off"
                    required autofocus oninput="this.value = this.value.toLowerCase().replace(/[^a-z0-9_]/g, '')">
                <?php if ($err('code')): ?>
                <div class="invalid-feedback"><?= esc($err('code')) ?></div>
                <?php else: ?>
                <div class="form-text">Huruf kecil, angka, dan garis bawah; diawali huruf. Tidak dapat diubah setelah
                    disimpan.</div>
                <?php endif; ?>
                <?php endif; ?>
            </div>

            <div class="mb-3">
                <label for="name" class="form-label">Nama Role <span class="rof-req">*</span></label>
                <input type="text" id="name" name="name" class="form-control<?= $err('name') ? ' is-invalid' : '' ?>"
                    maxlength="50" value="<?= esc($val('name'), 'attr') ?>" placeholder="Contoh: Manajer Sales"
                    autocomplete="off" required<?= $isEdit ? ' autofocus' : '' ?>>
                <?php if ($err('name')): ?>
                <div class="invalid-feedback"><?= esc($err('name')) ?></div>
                <?php else: ?>
                <div class="form-text">Nama yang tampil pada pilihan peran di data pengguna dan bilah atas.</div>
                <?php endif; ?>
            </div>

            <div class="mb-4">
                <label for="description" class="form-label">Deskripsi Tugas Role</label>
                <textarea id="description" name="description" rows="2"
                    class="form-control<?= $err('description') ? ' is-invalid' : '' ?>" maxlength="255"
                    placeholder="Contoh: Memantau performa penjualan, customer teratas, serta ketersediaan stok."><?= esc($val('description')) ?></textarea>
                <?php if ($err('description')): ?>
                <div class="invalid-feedback"><?= esc($err('description')) ?></div>
                <?php else: ?>
                <div class="form-text">Tampil pada banner sapaan di halaman Beranda pengguna dengan role ini.</div>
                <?php endif; ?>
            </div>

            <div class="d-flex gap-2">
                <button type="submit" class="btn btn-primary px-4">
                    <i class="bi bi-check-lg me-1"></i><?= $isEdit ? 'Simpan Perubahan' : 'Simpan' ?>
                </button>
                <a href="<?= site_url('roles') ?>" class="btn btn-outline-secondary">Batal</a>
            </div>
        </form>
    </div>
</div>

<?= $this->include('partials/char_counter') ?>

<?= $this->endSection() ?>