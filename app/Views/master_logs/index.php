<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>

<?php
// Query string dasar (tanggal selalu ikut agar "tanpa batas" tidak kembali ke bawaan 30 hari)
$baseQuery = ['start' => $filter['start'], 'end' => $filter['end']]
    + array_filter([
        'entity_type' => $filter['entity_type'],
        'action'      => $filter['action'],
        'source'      => $filter['source'],
        'changed_by'  => $filter['changed_by'] ?: null,
        'q'           => $filter['q'],
    ], static fn ($v) => $v !== null && $v !== '');
$pageUrl   = static fn (int $n): string => site_url('master-logs') . '?' . http_build_query($baseQuery + ['page' => $n]);
$exportUrl = site_url('master-logs/download') . '?' . http_build_query($baseQuery);

$actionClass = ['create' => 'is-create', 'update' => 'is-update', 'delete' => 'is-delete'];
$actionIcon  = ['create' => 'bi-plus-circle', 'update' => 'bi-pencil-square', 'delete' => 'bi-trash3'];
$firstNo     = ($page - 1) * $perPage;
?>

<style>
/* Prefiks "lmlg-" (Log Master) */
.lmlg-head {
    position: relative;
    overflow: hidden;
    border-radius: 22px;
    padding: 1.25rem 1.5rem;
    color: #fff;
    background: linear-gradient(125deg, #4338ca 0%, #6d4aed 55%, #0ea5c6 130%);
    box-shadow: 0 18px 40px -24px rgba(67, 56, 202, .7);
}

.lmlg-head::before {
    content: "";
    position: absolute;
    width: 220px;
    height: 220px;
    right: -60px;
    top: -100px;
    border-radius: 50%;
    background: rgba(255, 255, 255, .11);
}

.lmlg-head>* {
    position: relative;
    z-index: 1;
}

.lmlg-head-ico {
    flex: 0 0 auto;
    width: 44px;
    height: 44px;
    display: grid;
    place-items: center;
    border-radius: 13px;
    background: rgba(255, 255, 255, .2);
    font-size: 1.25rem;
}

.lmlg-head h2 {
    font-size: 1.22rem;
    font-weight: 800;
    letter-spacing: -.01em;
    margin: 0;
}

.lmlg-head p {
    margin: .1rem 0 0;
    font-size: .82rem;
    opacity: .88;
}

.lmlg-chip {
    background: rgba(255, 255, 255, .2);
    padding: .38rem .75rem;
    border-radius: 10px;
    font-size: .78rem;
    font-weight: 600;
    backdrop-filter: blur(4px);
    white-space: nowrap;
}

.lmlg-chip strong {
    font-size: .92rem;
    font-weight: 800;
    margin-left: .2rem;
}

.lmlg-export {
    padding: .4rem .85rem;
    border-radius: 10px;
    font-size: .8rem;
    white-space: nowrap;
}

/* ---------- Filter ---------- */
.lmlg-bar {
    padding: 1.25rem;
    border-bottom: 1px solid var(--app-line);
    background: #fafbff;
    border-radius: 18px 18px 0 0;
}

.lmlg-filter {
    display: flex;
    flex-wrap: wrap;
    gap: 1rem;
    align-items: flex-end;
}

.lmlg-group {
    display: flex;
    flex-direction: column;
    gap: .35rem;
    flex: 1 1 170px;
    max-width: 220px;
}

.lmlg-group.is-wide {
    flex-basis: 240px;
    max-width: 300px;
}

.lmlg-group label {
    font-size: .78rem;
    font-weight: 700;
    color: var(--app-muted);
    text-transform: uppercase;
    letter-spacing: .04em;
    margin: 0;
}

.lmlg-group .form-control,
.lmlg-group .form-select {
    border-radius: 10px;
    border-color: #dfe3ee;
    background-color: #fff;
}

.lmlg-actions {
    display: flex;
    gap: .5rem;
    flex: 0 0 auto;
}

/* ---------- Tabel ---------- */
.lmlg-table td {
    vertical-align: top;
}

.lmlg-time strong {
    display: block;
    font-size: .88rem;
    white-space: nowrap;
}

.lmlg-time span {
    font-size: .76rem;
    color: var(--app-muted);
    font-variant-numeric: tabular-nums;
}

.lmlg-badge {
    display: inline-flex;
    align-items: center;
    gap: .3rem;
    padding: .15rem .6rem;
    border-radius: 99px;
    font-size: .72rem;
    font-weight: 700;
    white-space: nowrap;
}

.lmlg-badge.is-create {
    background: #dcfce7;
    color: #15803d;
}

.lmlg-badge.is-update {
    background: #fef3c7;
    color: #b45309;
}

.lmlg-badge.is-delete {
    background: #fee2e2;
    color: #b91c1c;
}

.lmlg-badge.is-type {
    background: #eef0ff;
    color: #4338ca;
}

.lmlg-label {
    font-weight: 600;
    overflow-wrap: anywhere;
}

.lmlg-sub {
    font-size: .74rem;
    color: var(--app-muted);
}

.lmlg-src {
    display: inline-block;
    padding: .12rem .5rem;
    border-radius: 8px;
    border: 1px solid var(--app-line);
    color: var(--app-muted);
    font-size: .72rem;
    font-weight: 700;
}

/* Tabel lebar: geser kiri-kanan lewat .table-responsive */
.lmlg-table {
    table-layout: fixed;
    min-width: 1400px;
}

.lmlg-table td.lmlg-chgs {
    padding-left: 0;
    padding-right: 0;
}

/* Atribut | Record Lama | Record Baru: rasio sama dengan lebar <th> */
.lmlg-grid {
    display: grid;
    grid-template-columns: 150fr 230fr 230fr;
}

.lmlg-chgrow {
    display: contents;
}

.lmlg-chgrow>div {
    padding: .25rem .5rem;
    border-bottom: 1px dashed var(--app-line);
    font-size: .83rem;
    line-height: 1.5;
    overflow-wrap: anywhere;
}

.lmlg-chgrow:last-child>div {
    border-bottom: 0;
}

.lmlg-attr {
    font-weight: 700;
    color: #3b4358;
}

.lmlg-old {
    color: #b91c1c;
    background: #fef2f2;
    padding: 0 .35rem;
    border-radius: 6px;
}

.lmlg-new {
    color: #15803d;
    background: #f0fdf4;
    padding: 0 .35rem;
    border-radius: 6px;
}

.lmlg-dash {
    color: var(--app-muted);
}

.lmlg-val {
    background: #f1f3f9;
    padding: 0 .35rem;
    border-radius: 6px;
}

.lmlg-none {
    font-size: .82rem;
    color: var(--app-muted);
    font-style: italic;
}

.lmlg-toggle {
    border: 0;
    background: none;
    padding: 0;
    margin-top: .25rem;
    font-size: .78rem;
    font-weight: 700;
    color: #4338ca;
}

.lmlg-toggle .when-open {
    display: none;
}

.lmlg-toggle:not(.collapsed) .when-open {
    display: inline;
}

.lmlg-toggle:not(.collapsed) .when-closed {
    display: none;
}

/* ---------- Kosong ---------- */
.lmlg-empty {
    padding: 3.2rem 1rem;
    text-align: center;
}

.lmlg-empty-ico {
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

.lmlg-empty h3 {
    font-size: 1.05rem;
    font-weight: 800;
    margin-bottom: .25rem;
}

.lmlg-empty p {
    color: var(--app-muted);
    font-size: .88rem;
    margin: 0;
}

.lmlg-foot {
    display: flex;
    flex-wrap: wrap;
    gap: .75rem;
    justify-content: space-between;
    align-items: center;
    padding: .9rem 1.25rem;
    border-top: 1px solid var(--app-line);
    font-size: .82rem;
    color: var(--app-muted);
}

/* ---------- Ponsel ---------- */
@media (max-width: 767.98px) {
    .lmlg-head {
        padding: 1.1rem;
    }

    .lmlg-filter {
        flex-direction: column;
        align-items: stretch;
    }

    .lmlg-group,
    .lmlg-group.is-wide {
        max-width: 100%;
    }

    .lmlg-actions {
        width: 100%;
    }

    .lmlg-actions .btn {
        flex: 1;
    }

    .lmlg-table,
    .lmlg-table tbody,
    .lmlg-table tr,
    .lmlg-table td {
        display: block;
        width: 100%;
    }

    .lmlg-table thead {
        display: none;
    }

    .lmlg-table tbody tr {
        padding: .9rem 1.1rem;
        border-bottom: 1px solid var(--app-line);
    }

    .lmlg-table tbody tr:last-child {
        border-bottom: 0;
    }

    .lmlg-table tbody td {
        padding: .3rem 0;
        border: 0;
        text-align: left !important;
    }

    .lmlg-table td[data-th] {
        display: flex;
        justify-content: space-between;
        align-items: flex-start;
        gap: 1rem;
    }

    .lmlg-table td[data-th]::before {
        content: attr(data-th);
        flex: 0 0 auto;
        color: var(--app-muted);
        font-size: .76rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: .05em;
    }

    .lmlg-table td[data-th] .lmlg-cell {
        text-align: right;
        min-width: 0;
    }

    .lmlg-table {
        table-layout: auto;
        min-width: 0;
    }

    .lmlg-table td.lmlg-chgs {
        padding: .3rem 0;
    }

    .lmlg-grid {
        grid-template-columns: 1fr;
    }

    .lmlg-chgrow {
        display: block;
        margin-top: .4rem;
        padding: .4rem .6rem;
        border: 1px solid var(--app-line);
        border-radius: 10px;
    }

    .lmlg-chgrow>div,
    .lmlg-chgrow:last-child>div {
        display: flex;
        justify-content: space-between;
        gap: 1rem;
        padding: .15rem 0;
        border: 0;
    }

    .lmlg-chgrow>div::before {
        content: attr(data-th);
        flex: 0 0 auto;
        color: var(--app-muted);
        font-size: .72rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: .05em;
    }
}
</style>

<!-- Header -->
<div class="lmlg-head d-flex flex-wrap flex-xl-nowrap justify-content-between align-items-center gap-3">
    <div class="d-flex align-items-center gap-3">
        <span class="lmlg-head-ico" aria-hidden="true"><i class="bi bi-journal-text"></i></span>
        <div>
            <h2>Riwayat Data Master</h2>
            <p>Jejak perubahan data master, transaksi (PO, GR, SO, DO), dan autentikasi.</p>
        </div>
    </div>

    <div class="d-flex align-items-center gap-2 flex-wrap flex-md-nowrap">
        <div class="lmlg-chip">Total Catatan: <strong><?= number_format($total, 0, ',', '.') ?></strong></div>
        <div class="lmlg-chip">Dibuat: <strong><?= number_format($byAction['create'], 0, ',', '.') ?></strong></div>
        <div class="lmlg-chip">Diubah: <strong><?= number_format($byAction['update'], 0, ',', '.') ?></strong></div>
        <div class="lmlg-chip">Dihapus: <strong><?= number_format($byAction['delete'], 0, ',', '.') ?></strong></div>
        <a href="<?= esc($exportUrl) ?>" class="btn btn-light fw-semibold shadow-sm lmlg-export">
            <i class="bi bi-file-earmark-excel me-1 text-success"></i>Unduh Excel
        </a>
    </div>
</div>

<div class="mb-3"></div>

<div class="card overflow-hidden">
    <!-- Filter -->
    <div class="lmlg-bar">
        <form method="get" action="<?= site_url('master-logs') ?>" class="lmlg-filter">
            <div class="lmlg-group">
                <label for="start">Tanggal Mulai</label>
                <input type="date" id="start" name="start" class="form-control" value="<?= esc($filter['start']) ?>">
            </div>

            <div class="lmlg-group">
                <label for="end">Tanggal Akhir</label>
                <input type="date" id="end" name="end" class="form-control" value="<?= esc($filter['end']) ?>">
            </div>

            <div class="lmlg-group">
                <label for="entity_type">Jenis Data</label>
                <select name="entity_type" id="entity_type" class="form-select">
                    <option value="">Semua Jenis</option>
                    <?php foreach ($entityTypes as $k => $label): ?>
                    <option value="<?= esc($k) ?>" <?= $filter['entity_type'] === $k ? 'selected' : '' ?>>
                        <?= esc($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="lmlg-group">
                <label for="action">Aksi</label>
                <select name="action" id="action" class="form-select">
                    <option value="">Semua Aksi</option>
                    <?php foreach ($actions as $k => $label): ?>
                    <option value="<?= esc($k) ?>" <?= $filter['action'] === $k ? 'selected' : '' ?>><?= esc($label) ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="lmlg-group">
                <label for="changed_by">Pengguna</label>
                <select name="changed_by" id="changed_by" class="form-select">
                    <option value="">Semua Pengguna</option>
                    <?php foreach ($changers as $u): ?>
                    <option value="<?= (int) $u['id'] ?>"
                        <?= $filter['changed_by'] === (int) $u['id'] ? 'selected' : '' ?>><?= esc($u['full_name']) ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="lmlg-group">
                <label for="source">Sumber</label>
                <select name="source" id="source" class="form-select">
                    <option value="">Semua Sumber</option>
                    <?php foreach ($sources as $k => $label): ?>
                    <option value="<?= esc($k) ?>" <?= $filter['source'] === $k ? 'selected' : '' ?>><?= esc($label) ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="lmlg-group is-wide">
                <label for="q">Cari Kode / Nama / ID</label>
                <input type="search" id="q" name="q" class="form-control" maxlength="100" placeholder=""
                    value="<?= esc($filter['q']) ?>">
            </div>

            <div class="lmlg-actions">
                <button type="submit" class="btn btn-primary px-4">
                    <i class="bi bi-funnel me-1"></i>Tampilkan
                </button>
                <?php if ($isFiltered): ?>
                <a href="<?= site_url('master-logs') ?>" class="btn btn-outline-secondary">Reset</a>
                <?php endif; ?>
            </div>
        </form>
    </div>

    <?php if (isset($errors['period'])): ?>
    <div class="alert alert-danger rounded-0 border-0 m-0 py-2 text-center">
        <i class="bi bi-exclamation-triangle me-1"></i><?= esc($errors['period']) ?>
    </div>
    <?php endif; ?>

    <!-- Tabel -->
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 lmlg-table">
            <thead>
                <tr>
                    <th style="width: 140px;">Waktu</th>
                    <th style="width: 160px;">Pengguna</th>
                    <th style="width: 100px;">Aksi</th>
                    <th style="width: 145px;">Jenis</th>
                    <th style="width: 200px;">Data</th>
                    <th style="width: 150px;">Atribut</th>
                    <th style="width: 230px;">Record Lama</th>
                    <th style="width: 230px;">Record Baru</th>
                    <th style="width: 100px;">Sumber</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($rows === []): ?>
                <tr>
                    <td colspan="9" class="p-0">
                        <div class="lmlg-empty">
                            <div class="lmlg-empty-ico"><i class="bi bi-journal-x"></i></div>
                            <h3>Tidak Ada Riwayat</h3>
                            <p>Tidak ada catatan perubahan yang sesuai dengan filter yang Anda pilih.</p>
                        </div>
                    </td>
                </tr>
                <?php else: ?>
                <?php foreach ($rows as $r): ?>
                <?php
                    $act     = (string) $r['action'];
                    $changes = $r['changes'];
                    $visible = array_slice($changes, 0, 3);
                    $hidden  = array_slice($changes, 3);
                ?>
                <tr>
                    <td data-th="Waktu">
                        <div class="lmlg-cell lmlg-time">
                            <strong><?= esc($r['time_date']) ?></strong>
                            <span><?= esc($r['time_clock']) ?></span>
                        </div>
                    </td>
                    <td data-th="Pengguna">
                        <div class="lmlg-cell">
                            <div class="lmlg-label">
                                <?= esc($r['changed_by_name'] ?? ('Pengguna #' . $r['changed_by'])) ?></div>
                            <?php if (! empty($r['changed_by_username'])): ?>
                            <div class="lmlg-sub">@<?= esc($r['changed_by_username']) ?></div>
                            <?php endif; ?>
                        </div>
                    </td>
                    <td data-th="Aksi">
                        <span class="lmlg-badge <?= esc($actionClass[$act] ?? '') ?>">
                            <i
                                class="bi <?= esc($actionIcon[$act] ?? 'bi-dot') ?>"></i><?= esc($actions[$act] ?? $act) ?>
                        </span>
                    </td>
                    <td data-th="Jenis">
                        <span class="lmlg-badge is-type"><?= esc($r['entity_name']) ?></span>
                    </td>
                    <td data-th="Data">
                        <div class="lmlg-cell">
                            <div class="lmlg-label"><?= esc($r['entity_label']) ?></div>
                            <div class="lmlg-sub">ID: <?= (int) $r['entity_id'] ?></div>
                        </div>
                    </td>
                    <td class="lmlg-chgs" colspan="3">
                        <?php if ($changes === []): ?>
                        <span class="lmlg-none px-2">Tidak ada perubahan kolom bermakna.</span>
                        <?php else: ?>
                        <div class="lmlg-grid">
                            <?php foreach ($visible as $c): ?>
                            <?= view('master_logs/_change', ['c' => $c, 'act' => $act]) ?>
                            <?php endforeach; ?>
                        </div>

                        <?php if ($hidden !== []): ?>
                        <div class="collapse" id="lmlg-more-<?= (int) $r['id'] ?>">
                            <div class="lmlg-grid">
                                <?php foreach ($hidden as $c): ?>
                                <?= view('master_logs/_change', ['c' => $c, 'act' => $act]) ?>
                                <?php endforeach; ?>
                            </div>
                        </div>
                        <button type="button" class="lmlg-toggle collapsed ms-2" data-bs-toggle="collapse"
                            data-bs-target="#lmlg-more-<?= (int) $r['id'] ?>" aria-expanded="false"
                            aria-controls="lmlg-more-<?= (int) $r['id'] ?>">
                            <span class="when-closed">Lihat <?= count($hidden) ?> lainnya</span>
                            <span class="when-open">Sembunyikan</span>
                        </button>
                        <?php endif; ?>
                        <?php endif; ?>
                    </td>
                    <td data-th="Sumber">
                        <span class="lmlg-src"><?= esc($sources[$r['source']] ?? $r['source']) ?></span>
                    </td>
                </tr>
                <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <?php if ($rows !== []): ?>
    <?php
        $from = $firstNo + 1;
        $to   = $firstNo + count($rows);
        // Jendela nomor halaman: 1 ... (p-2..p+2) ... N
        $pages = array_unique(array_filter(
            array_merge([1, $pageCount], range(max(1, $page - 2), min($pageCount, $page + 2))),
            static fn ($n) => $n >= 1 && $n <= $pageCount
        ));
        sort($pages);
    ?>
    <div class="lmlg-foot">
        <span>Menampilkan <?= number_format($from, 0, ',', '.') ?>–<?= number_format($to, 0, ',', '.') ?> dari
            <?= number_format($total, 0, ',', '.') ?> catatan</span>

        <?php if ($pageCount > 1): ?>
        <nav aria-label="Halaman riwayat">
            <ul class="pagination pagination-sm mb-0">
                <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">
                    <a class="page-link" href="<?= $page <= 1 ? '#' : esc($pageUrl($page - 1)) ?>"
                        aria-label="Sebelumnya">&laquo;</a>
                </li>
                <?php $prev = 0; foreach ($pages as $n): ?>
                <?php if ($n - $prev > 1): ?>
                <li class="page-item disabled"><span class="page-link">…</span></li>
                <?php endif; $prev = $n; ?>
                <li class="page-item <?= $n === $page ? 'active' : '' ?>">
                    <a class="page-link" href="<?= esc($pageUrl($n)) ?>"><?= $n ?></a>
                </li>
                <?php endforeach; ?>
                <li class="page-item <?= $page >= $pageCount ? 'disabled' : '' ?>">
                    <a class="page-link" href="<?= $page >= $pageCount ? '#' : esc($pageUrl($page + 1)) ?>"
                        aria-label="Berikutnya">&raquo;</a>
                </li>
            </ul>
        </nav>
        <?php endif; ?>
    </div>
    <?php endif; ?>
</div>

<?= $this->endSection() ?>