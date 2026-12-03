/*
 * Jargon GO — semua dropdown bisa dicari (select2), tanpa merusak halaman.
 *
 * MASALAH YANG DIHINDARI
 *
 * select2 memberi tahu perubahan pilihan lewat `$(el).trigger('change')`
 * milik jQuery. Event jQuery itu TIDAK sampai ke listener native
 * (`el.addEventListener('change', ...)`), padahal beberapa halaman memakainya
 * — mis. pilihan sekolah di formulir siswa yang memuat daftar kelas. Memasang
 * select2 begitu saja membuat fitur seperti itu diam-diam mati.
 *
 * Karena itu, untuk dropdown yang dipasang oleh berkas ini, `trigger('change')`
 * diganti dengan event `change` NATIVE. Event native sampai ke SEMUA pendengar
 * — native, atribut onchange, dan jQuery (jQuery memasang pendengarnya secara
 * native juga) — masing-masing tepat sekali.
 *
 * Arah sebaliknya juga dijaga: bila skrip halaman mengganti isi <option> atau
 * menyetel `el.value` langsung, tampilan select2 ikut diperbarui.
 *
 * TIDAK disentuh: dropdown yang sudah dipasang Metronic (data-control),
 * pilihan jumlah baris DataTables, layar kios, dan yang bertanda
 * `data-no-search`.
 */
(function ($) {
    'use strict';
    if (!$ || !$.fn || !$.fn.select2) return;

    // ---- 1. trigger('change') -> event native untuk dropdown milik kita ----
    var triggerAsli = $.fn.trigger;
    $.fn.trigger = function (ev) {
        var nama = typeof ev === 'string' ? ev : (ev && ev.type);
        if ((nama === 'change' || nama === 'input') && this.length) {
            var semuaMilikKita = true;
            this.each(function () { if (!this.__jgS2) semuaMilikKita = false; });
            if (semuaMilikKita) {
                this.each(function () { this.dispatchEvent(new Event(nama, { bubbles: true })); });
                return this;
            }
        }
        return triggerAsli.apply(this, arguments);
    };

    function segarkan(el) {
        // Namespace .select2: hanya select2 yang mendengar, bukan halaman.
        triggerAsli.call($(el), 'change.select2');
    }

    // ---- 2. Perubahan dari skrip halaman -> tampilan select2 ----
    var proto = Object.getOwnPropertyDescriptor(HTMLSelectElement.prototype, 'value');
    var protoIdx = Object.getOwnPropertyDescriptor(HTMLSelectElement.prototype, 'selectedIndex');
    function awasiNilai(el) {
        try {
            Object.defineProperty(el, 'value', {
                configurable: true,
                get: function () { return proto.get.call(this); },
                set: function (v) { proto.set.call(this, v); segarkan(this); }
            });
            Object.defineProperty(el, 'selectedIndex', {
                configurable: true,
                get: function () { return protoIdx.get.call(this); },
                set: function (v) { protoIdx.set.call(this, v); segarkan(this); }
            });
        } catch (e) { /* peramban lama: tampilan diperbarui saat dibuka */ }
        new MutationObserver(function () { segarkan(el); }).observe(el, { childList: true, subtree: true });
    }

    // ---- 3. Pemasangan ----
    function lewati(el) {
        return el.__jgS2
            || el.classList.contains('select2-hidden-accessible')
            || el.hasAttribute('data-control')
            || el.hasAttribute('data-kt-select2')
            || el.hasAttribute('data-no-search')
            || el.closest('.dataTables_length, .dt-length, .jg-kios, .select2-container')
            // Pilihan jumlah baris DataTables: selalu ber-aria-controls ke
            // tabelnya dan bernama <id>_length. Berisi 4 angka; pencarian
            // tidak berguna dan melebar merusak baris "Tampilkan 25 baris".
            || el.hasAttribute('aria-controls')
            || /_length$/.test(el.name || '');
    }

    function lebar(el) {
        if (el.offsetParent === null) return '100%';                  // tersembunyi (modal/tab)
        var induk = el.parentElement;
        if (!induk || el.offsetWidth >= induk.clientWidth * 0.9) return '100%';
        return Math.max(el.offsetWidth, 160) + 'px';                   // dropdown sebaris di toolbar
    }

    function pasang(el) {
        if (lewati(el)) return;
        var induk = el.closest('.modal, .menu-sub-dropdown, .offcanvas, .drawer');
        var kosong = el.querySelector('option[value=""]');
        try {
            el.__jgS2 = true;
            $(el).select2({
                width: lebar(el),
                dropdownParent: induk ? $(induk) : $(document.body),
                minimumResultsForSearch: 0,
                placeholder: kosong ? (kosong.textContent || '').trim() : undefined,
                allowClear: false,
                // selectionCssClass TIDAK disetel: bawaan Metronic ':all:' menyalin
                // kelas form-select dari <select> asli. Menimpanya membuat
                // dropdown kehilangan bingkai dan latar.
                language: {
                    noResults: function () { return 'Tidak ditemukan'; },
                    searching: function () { return 'Mencari…'; }
                }
            });
            awasiNilai(el);
            // Kolom cari langsung aktif saat dropdown dibuka.
            $(el).on('select2:open', function () {
                var cari = document.querySelector('.select2-container--open .select2-search__field');
                if (cari) setTimeout(function () { cari.focus(); }, 0);
            });
        } catch (e) {
            // Apa pun yang gagal, dropdown asli tetap dipakai.
            el.__jgS2 = false;
            if (window.console) console.warn('jargon-select: dilewati', el, e);
        }
    }

    function pasangSemua(akar) {
        (akar || document).querySelectorAll('select').forEach(pasang);
    }

    function mulai() {
        pasangSemua();
        // Dropdown yang ditambahkan belakangan (modal dinamis, baris baru).
        var tunda = null;
        new MutationObserver(function (m) {
            var ada = m.some(function (r) {
                return Array.prototype.some.call(r.addedNodes, function (n) {
                    return n.nodeType === 1 && (n.tagName === 'SELECT' || n.querySelector && n.querySelector('select'));
                });
            });
            if (!ada) return;
            clearTimeout(tunda);
            tunda = setTimeout(pasangSemua, 50);
        }).observe(document.body, { childList: true, subtree: true });
        // Lebar dropdown di modal dihitung ulang saat modal tampil.
        $(document).on('shown.bs.modal', function (e) {
            $(e.target).find('select').each(function () { if (this.__jgS2) $(this).next('.select2-container').css('width', '100%'); });
        });
    }

    // Setelah skrip halaman dan Metronic selesai memasang dropdown mereka.
    if (document.readyState === 'complete') setTimeout(mulai, 0);
    else window.addEventListener('load', function () { setTimeout(mulai, 0); });
})(window.jQuery);
