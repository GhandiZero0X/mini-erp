<?php
/**
 * Matriks Pengaturan Hak Akses per Role. Hanya Admin.
 *
 * @var array $role           baris role ('id', 'code', 'name')
 * @var array $catalog        Config\Auth::$featureCatalog
 * @var array $currentPerms   ['feature' => 'R'|'W']
 * @var array $lockedFeatures daftar fitur yang dikunci aktif (mis. ['roles', 'users'] untuk admin)
 */
?>
<?= $this->extend('layouts/main') ?>

<?= $this->section('content') ?>

<style>
.rop-head {
    position: relative;
    overflow: hidden;
    border-radius: 22px;
    padding: 1.35rem 1.6rem;
    color: #fff;
    background: linear-gradient(125deg, #4338ca 0%, #6d4aed 55%, #0ea5c6 130%);
    box-shadow: 0 18px 40px -24px rgba(67, 56, 202, .7);
}

.rop-head::before {
    content: "";
    position: absolute;
    width: 220px;
    height: 220px;
    right: -60px;
    top: -100px;
    border-radius: 50%;
    background: rgba(255, 255, 255, .11);
}

.rop-head>* {
    position: relative;
    z-index: 1;
}

.rop-head-ico {
    flex: 0 0 auto;
    width: 48px;
    height: 48px;
    display: grid;
    place-items: center;
    border-radius: 14px;
    background: rgba(255, 255, 255, .2);
    font-size: 1.35rem;
}

.rop-head h2 {
    font-size: 1.3rem;
    font-weight: 800;
    letter-spacing: -.01em;
    margin: 0;
}

.rop-head p {
    margin: .1rem 0 0;
    font-size: .86rem;
    opacity: .88;
}

.rop-code-pill {
    display: inline-block;
    padding: .15rem .6rem;
    border-radius: 8px;
    background: rgba(255, 255, 255, .22);
    font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
    font-size: .8rem;
    font-weight: 700;
}

.rop-group-head {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: .5rem;
    padding: .85rem 1.25rem;
    background: #fafbff;
    border-bottom: 1px solid var(--app-line);
}

.rop-group-title {
    font-weight: 800;
    font-size: .95rem;
    color: var(--app-ink);
    display: flex;
    align-items: center;
    gap: .5rem;
}

.rop-mod-name {
    font-weight: 700;
    color: var(--app-ink);
    font-size: .9rem;
}

.rop-mod-desc {
    font-size: .78rem;
    color: var(--app-muted);
    margin-top: .15rem;
}

.rop-chk-wrap {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: .4rem;
    cursor: pointer;
    user-select: none;
}

.rop-chk-wrap .form-check-input {
    width: 1.2rem;
    height: 1.2rem;
    margin: 0;
    cursor: pointer;
}

.rop-chk-wrap .form-check-input:disabled {
    cursor: not-allowed;
}

.rop-lock {
    display: inline-flex;
    align-items: center;
    gap: .25rem;
    padding: .12rem .5rem;
    border-radius: 99px;
    background: #fef3c7;
    color: #92400e;
    font-size: .68rem;
    font-weight: 700;
    margin-left: .4rem;
}

.rop-sticky-bar {
    position: sticky;
    bottom: 1rem;
    z-index: 100;
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: .75rem;
    padding: .9rem 1.25rem;
    border-radius: 16px;
    background: #fff;
    border: 1px solid var(--app-line);
    box-shadow: 0 12px 32px -12px rgba(30, 36, 51, .22);
}
</style>

<div class="rop-head d-flex flex-wrap justify-content-between align-items-center gap-3">
    <div class="d-flex align-items-center gap-3">
        <span class="rop-head-ico" aria-hidden="true"><i class="bi bi-key"></i></span>
        <div>
            <h2>Hak Akses: <?= esc($role['name']) ?></h2>
            <p>
                Kode Role: <span class="rop-code-pill"><?= esc($role['code']) ?></span>
                &middot; Menu <strong>Beranda</strong> otomatis aktif untuk semua role yang login.
            </p>
        </div>
    </div>

    <a href="<?= site_url('roles') ?>" class="btn btn-light fw-bold" style="color: #4338ca;">
        <i class="bi bi-arrow-left me-1"></i>Kembali ke Daftar Role
    </a>
</div>

<div class="mb-3"></div>

<div class="alert alert-info py-2 mb-3" style="border-radius: 14px; font-size: .84rem;">
    <i class="bi bi-info-circle me-1"></i>
    <strong>Panduan Izin:</strong>
    <strong>Lihat (R)</strong> mengizinkan membuka halaman dan melihat data.
    <strong>Kelola / Proses (W)</strong> mengizinkan menambah, mengubah, menghapus, atau memproses transaksi (otomatis
    mencakup hak Lihat).
</div>

<form method="post" action="<?= site_url('roles/' . $role['id'] . '/permissions') ?>" id="permForm">
    <?= csrf_field() ?>

    <?php $groupIdx = 0; ?>
    <?php foreach ($catalog as $groupName => $features): ?>
    <?php $groupIdx++; ?>
    <div class="card overflow-hidden mb-3" data-group="grp-<?= $groupIdx ?>">
        <div class="rop-group-head">
            <div class="rop-group-title">
                <i class="bi bi-folder2-open text-primary"></i>
                <span><?= esc($groupName) ?></span>
            </div>
            <div class="d-flex gap-2">
                <button type="button" class="btn btn-sm btn-outline-primary js-group-all"
                    data-target="grp-<?= $groupIdx ?>">
                    Centang Semua
                </button>
                <button type="button" class="btn btn-sm btn-outline-secondary js-group-none"
                    data-target="grp-<?= $groupIdx ?>">
                    Kosongkan
                </button>
            </div>
        </div>

        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead>
                    <tr>
                        <th>Modul / Fitur</th>
                        <th class="text-center" style="width: 150px;">Lihat (R)</th>
                        <th class="text-center" style="width: 180px;">Kelola / Proses (W)</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($features as $featureKey => $meta): ?>
                    <?php
                        $levels    = $meta['levels'];
                        $supportsR = in_array('R', $levels, true);
                        $supportsW = in_array('W', $levels, true);
                        $current   = $currentPerms[$featureKey] ?? null;
                        $checkedW  = $current === 'W';
                        $checkedR  = $current === 'R' || $checkedW;
                        $isLocked  = in_array($featureKey, $lockedFeatures, true);
                    ?>
                    <tr data-feature-row="<?= esc($featureKey, 'attr') ?>">
                        <td>
                            <div class="rop-mod-name">
                                <?= esc($meta['label']) ?>
                                <?php if ($isLocked): ?>
                                <span class="rop-lock" title="Wajib aktif agar Admin tidak terkunci dari sistem">
                                    <i class="bi bi-lock-fill"></i> Terkunci
                                </span>
                                <?php endif; ?>
                            </div>
                            <div class="rop-mod-desc"><?= esc($meta['desc']) ?></div>
                        </td>

                        <td class="text-center">
                            <?php if ($supportsR): ?>
                            <label class="rop-chk-wrap">
                                <input type="checkbox" class="form-check-input js-chk-r"
                                    name="perms[<?= esc($featureKey, 'attr') ?>][R]" value="1"
                                    <?= $checkedR ? 'checked' : '' ?> <?= $isLocked ? 'disabled' : '' ?>>
                                <span class="small text-muted">Lihat</span>
                            </label>
                            <?php else: ?>
                            <span class="text-muted small">&mdash;</span>
                            <?php endif; ?>
                        </td>

                        <td class="text-center">
                            <?php if ($supportsW): ?>
                            <label class="rop-chk-wrap">
                                <input type="checkbox" class="form-check-input js-chk-w"
                                    name="perms[<?= esc($featureKey, 'attr') ?>][W]" value="1"
                                    <?= $checkedW ? 'checked' : '' ?> <?= $isLocked ? 'disabled' : '' ?>>
                                <span class="small fw-semibold">
                                    <?= $supportsR ? 'Kelola' : 'Izinkan' ?>
                                </span>
                            </label>
                            <?php else: ?>
                            <span class="text-muted small">&mdash;</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php endforeach; ?>

    <div class="rop-sticky-bar mt-4">
        <div class="text-muted small">
            <i class="bi bi-shield-check text-primary me-1"></i>
            Perubahan hak akses langsung berlaku saat pengguna membuka halaman berikutnya.
        </div>
        <div class="d-flex gap-2">
            <a href="<?= site_url('roles') ?>" class="btn btn-outline-secondary">Batal</a>
            <button type="submit" class="btn btn-primary px-4">
                <i class="bi bi-check-lg me-1"></i>Simpan Hak Akses
            </button>
        </div>
    </div>
</form>

<script>
document.addEventListener('DOMContentLoaded', function() {
    document.querySelectorAll('.js-chk-w').forEach(function(chkW) {
        chkW.addEventListener('change', function() {
            if (chkW.checked) {
                var row = chkW.closest('tr');
                var chkR = row ? row.querySelector('.js-chk-r') : null;
                if (chkR && !chkR.disabled) {
                    chkR.checked = true;
                }
            }
        });
    });

    document.querySelectorAll('.js-chk-r').forEach(function(chkR) {
        chkR.addEventListener('change', function() {
            if (!chkR.checked) {
                var row = chkR.closest('tr');
                var chkW = row ? row.querySelector('.js-chk-w') : null;
                if (chkW && !chkW.disabled) {
                    chkW.checked = false;
                }
            }
        });
    });

    document.querySelectorAll('.js-group-all').forEach(function(btn) {
        btn.addEventListener('click', function() {
            var card = document.querySelector('[data-group="' + btn.dataset.target + '"]');
            if (!card) return;
            card.querySelectorAll('input[type="checkbox"]:not(:disabled)').forEach(function(
            cb) {
                cb.checked = true;
            });
        });
    });

    document.querySelectorAll('.js-group-none').forEach(function(btn) {
        btn.addEventListener('click', function() {
            var card = document.querySelector('[data-group="' + btn.dataset.target + '"]');
            if (!card) return;
            card.querySelectorAll('input[type="checkbox"]:not(:disabled)').forEach(function(
            cb) {
                cb.checked = false;
            });
        });
    });
});
</script>

<?= $this->endSection() ?>