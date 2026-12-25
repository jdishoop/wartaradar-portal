/**
 * WartaRadar - Filter wilayah Kabupaten Subang.
 *
 * Menghubungkan dropdown kecamatan dan desa/kelurahan pada halaman quick
 * count Pilkades. Tanpa JavaScript form tetap berfungsi karena pilihan
 * dikirim sebagai GET.
 */
(function () {
    'use strict';

    function initForm(form) {
        var kec = form.querySelector('[data-wr-wilayah-kec]');
        var desa = form.querySelector('[data-wr-wilayah-desa]');
        var hint = form.querySelector('[data-wr-wilayah-hint]');

        if (!kec || !desa) {
            return;
        }

        var section = form.closest('.wr-wilayah');
        var json = section ? section.querySelector('[data-wr-wilayah-json]') : null;
        var data = [];

        if (json) {
            try {
                data = JSON.parse(json.textContent || '[]');
            } catch (error) {
                data = [];
            }
        }

        var bySlug = {};

        data.forEach(function (item) {
            bySlug[item.s] = item.d || [];
        });

        function fillDesa(kecSlug, selected) {
            var list = bySlug[kecSlug] || [];
            var html = '<option value="">Semua desa</option>';

            list.forEach(function (item) {
                html += '<option value="' + item.s + '"' +
                    (item.s === selected ? ' selected' : '') + '>' +
                    escapeHtml(item.n) + '</option>';
            });

            desa.innerHTML = html;
            desa.disabled = !kecSlug || !list.length;

            if (hint) {
                hint.hidden = !!kecSlug;
            }
        }

        kec.addEventListener('change', function () {
            fillDesa(kec.value, '');
        });

        desa.addEventListener('change', function () {
            if (desa.value) {
                submit(form);
            }
        });

        // Sinkronkan daftar desa dengan kecamatan yang sudah terpilih.
        if (kec.value) {
            fillDesa(kec.value, desa.value);
        } else {
            fillDesa('', '');
        }
    }

    function submit(form) {
        if (typeof form.requestSubmit === 'function') {
            form.requestSubmit();
        } else {
            form.submit();
        }
    }

    function escapeHtml(value) {
        return String(value === null || value === undefined ? '' : value)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function init() {
        var forms = document.querySelectorAll('[data-wr-wilayah-form]');

        Array.prototype.forEach.call(forms, initForm);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
