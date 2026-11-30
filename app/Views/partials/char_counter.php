<?php
/**
 * Penghitung karakter otomatis untuk semua kolom ketik ber-maxlength (contoh tampilan: "64/100 · sisa 36").
 * Pakai di form mana pun dengan satu baris, tepat sebelum endSection():
 *     <?= $this->include('partials/char_counter') ?>
 * Dilewati otomatis: password, pencarian (type=search), number, readonly, disabled,
 * dan kolom yang diberi atribut data-counter="off".
 */
?>
<style>
.cc-counter {
    margin-top: .3rem;
    text-align: right;
    font-size: .76rem;
    font-weight: 600;
    font-variant-numeric: tabular-nums;
    color: #8b92a8;
}

.cc-counter.is-near {
    color: #b45309;
}

.cc-counter.is-full {
    color: #b91c1c;
}
</style>

<script>
(function() {
    'use strict';

    var SELECTOR = 'input[maxlength]:not([type="password"]):not([type="search"]):not([type="hidden"])' +
        ':not([type="number"]):not([type="checkbox"]):not([type="radio"]):not([readonly]):not([disabled]),' +
        'textarea[maxlength]:not([readonly]):not([disabled])';

    function attach(el) {
        var max = parseInt(el.getAttribute('maxlength'), 10);
        if (!max || max < 1 || el.getAttribute('data-counter') === 'off' || el._ccAttached) return;
        el._ccAttached = true;

        var counter = document.createElement('div');
        counter.className = 'cc-counter';

        // Letakkan di bawah kolom (di bawah input-group bila ada ikon di sisinya)
        var anchor = el.closest('.input-group') || el.closest('.cat-input-wrap') || el;
        anchor.insertAdjacentElement('afterend', counter);

        function update() {
            var len = el.value.length;
            counter.textContent = len + '/' + max + ' \u00b7 sisa ' + Math.max(0, max - len);
            counter.classList.toggle('is-near', len >= max * 0.9 && len < max);
            counter.classList.toggle('is-full', len >= max);
        }

        el.addEventListener('input', update);
        update();
    }

    document.querySelectorAll(SELECTOR).forEach(attach);
})();
</script>
