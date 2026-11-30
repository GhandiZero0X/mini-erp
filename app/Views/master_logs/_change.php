<?php
/** @var array{label:string,old:?string,new:?string} $c */
/** @var string $act create|update|delete */

$showOld = $act !== 'create' && $c['old'] !== null;
$showNew = $act !== 'delete' && $c['new'] !== null;
?>
<div class="lmlg-chgrow">
    <div class="lmlg-attr" data-th="Atribut"><?= esc($c['label']) ?></div>
    <div data-th="Record Lama">
        <?php if ($showOld): ?>
        <span class="lmlg-old"><?= esc($c['old']) ?></span>
        <?php else: ?>
        <span class="lmlg-dash" aria-label="tidak ada">—</span>
        <?php endif; ?>
    </div>
    <div data-th="Record Baru">
        <?php if ($showNew): ?>
        <span class="lmlg-new"><?= esc($c['new']) ?></span>
        <?php else: ?>
        <span class="lmlg-dash" aria-label="tidak ada">—</span>
        <?php endif; ?>
    </div>
</div>