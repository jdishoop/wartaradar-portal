/* =========================================================
   DASHBOARD PETUGAS PILKADES — WARTARADAR
   Memuat ringkasan tugas, formulir hasil TPS, dan penyimpanan
   ke REST wr-pilkades/v1. Tanpa dependensi.
========================================================= */

(function () {
    'use strict';

    var root = document.querySelector('[data-wr-dashboard]');
    if (!root) {
        return;
    }

    var app = root.querySelector('[data-dash-app]');
    if (!app) {
        // Pengguna belum login atau belum menjadi petugas: gerbang dirender server.
        return;
    }

    var cfg = window.wrDashboard || {};
    var i18n = Object.assign(
        {
            loading: 'Memuat data TPS…',
            empty: 'Belum ada TPS yang ditugaskan untuk akun ini.',
            emptyArea: 'Belum ada TPS aktif pada wilayah ini.',
            noCandidate: 'Belum ada calon aktif pada wilayah ini.',
            notFilled: 'Belum diisi',
            filled: 'Sudah diisi',
            updated: 'Diperbarui',
            save: 'Simpan hasil',
            saving: 'Menyimpan…',
            saved: 'Hasil TPS disimpan.',
            loadError: 'Gagal memuat data. Periksa koneksi lalu coba lagi.',
            retry: 'Coba lagi',
            overDpt: 'Total suara melebihi DPT TPS ini.',
            invalidTotal: 'Masukkan angka 0 atau lebih pada setiap kolom.',
            session: 'Sesi login berakhir. Muat ulang halaman lalu login kembali.'
        },
        cfg.i18n || {}
    );

    var myEndpoint = app.getAttribute('data-my-endpoint') || cfg.myEndpoint || '';
    var saveEndpoint = app.getAttribute('data-save-endpoint') || cfg.saveEndpoint || '';
    var nonce = cfg.nonce || '';

    var ui = {
        updated: root.querySelector('[data-dash-updated]'),
        refresh: root.querySelector('[data-dash-refresh]'),
        notice: root.querySelector('[data-dash-notice]'),
        areas: root.querySelector('[data-dash-areas]'),
        empty: root.querySelector('[data-dash-empty]'),
        progressBar: root.querySelector('[data-dash-progress-bar]'),
        progressLabel: root.querySelector('[data-dash-progress-label]'),
        progressCap: root.querySelector('[data-dash-progress-cap]'),
        modal: root.querySelector('[data-dash-modal]'),
        form: root.querySelector('[data-dash-form]'),
        fields: root.querySelector('[data-dash-fields]'),
        invalid: root.querySelector('[data-dash-invalid]'),
        totalBox: root.querySelector('[data-dash-total-box]'),
        total: root.querySelector('[data-dash-total]'),
        totalDpt: root.querySelector('[data-dash-total-dpt]'),
        totalBar: root.querySelector('[data-dash-total-bar]'),
        totalNote: root.querySelector('[data-dash-total-note]'),
        submit: root.querySelector('[data-dash-submit]'),
        formError: root.querySelector('[data-dash-form-error]'),
        modalArea: root.querySelector('[data-dash-modal-area]'),
        modalTitle: root.querySelector('[data-dash-modal-title]'),
        modalDpt: root.querySelector('[data-dash-modal-dpt]'),
        modalStatus: root.querySelector('[data-dash-modal-status]'),
        toast: root.querySelector('[data-dash-toast]')
    };

    var state = {
        data: null,
        loading: false,
        saving: false,
        active: null,
        modalOpen: false,
        lastLoad: 0
    };

    var toastTimer = 0;

    /* ---------- Utilitas ---------- */

    function fmt(value) {
        var number = Number(value);
        if (!isFinite(number)) {
            number = 0;
        }
        try {
            return new Intl.NumberFormat('id-ID').format(number);
        } catch (error) {
            return String(number);
        }
    }

    function fmtPct(value) {
        var number = Number(value);
        if (!isFinite(number)) {
            number = 0;
        }
        var rounded = Math.round(number * 10) / 10;
        return String(rounded).replace('.', ',') + '%';
    }

    function clampPercent(value) {
        var number = Number(value);
        if (!isFinite(number)) {
            return 0;
        }
        return Math.min(100, Math.max(0, number));
    }

    function esc(value) {
        return String(value === null || value === undefined ? '' : value)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function toInt(value) {
        var number = parseInt(value, 10);
        return isNaN(number) || number < 0 ? 0 : number;
    }

    function nowLabel() {
        try {
            return new Date().toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' });
        } catch (error) {
            return '';
        }
    }

    function findArea(areaId) {
        if (!state.data || !state.data.areas) {
            return null;
        }
        return state.data.areas.find(function (area) {
            return Number(area.area_id) === Number(areaId);
        }) || null;
    }

    function findTps(area, tpsId) {
        if (!area) {
            return null;
        }
        return area.tps.find(function (tps) {
            return Number(tps.id) === Number(tpsId);
        }) || null;
    }

    /* ---------- Komunikasi REST ---------- */

    function api(url, options) {
        var opts = options || {};
        var headers = Object.assign(
            {
                Accept: 'application/json',
                'X-WP-Nonce': nonce
            },
            opts.headers || {}
        );

        if (opts.body) {
            headers['Content-Type'] = 'application/json';
        }

        return fetch(url, {
            method: opts.method || 'GET',
            credentials: 'same-origin',
            headers: headers,
            body: opts.body || undefined
        }).then(function (response) {
            return response.json().catch(function () {
                return null;
            }).then(function (body) {
                if (!response.ok) {
                    var message = body && body.message ? body.message : i18n.loadError;
                    var error = new Error(message);
                    error.status = response.status;
                    throw error;
                }
                return body;
            });
        }, function () {
            throw new Error(i18n.loadError);
        });
    }

    /* ---------- Toast dan pesan ---------- */

    function toast(message, type) {
        if (!ui.toast) {
            return;
        }

        ui.toast.textContent = message;
        ui.toast.setAttribute('data-type', type || 'success');
        ui.toast.hidden = false;

        window.clearTimeout(toastTimer);
        toastTimer = window.setTimeout(function () {
            ui.toast.hidden = true;
        }, 4200);
    }

    function showNotice(message) {
        if (!ui.notice) {
            return;
        }
        ui.notice.textContent = message;
        ui.notice.hidden = false;
    }

    function clearNotice() {
        if (!ui.notice) {
            return;
        }
        ui.notice.hidden = true;
        ui.notice.textContent = '';
    }

    /* ---------- Render ringkasan ---------- */

    function renderSummary(summary) {
        if (!summary) {
            return;
        }

        Array.prototype.forEach.call(root.querySelectorAll('[data-dash-stat]'), function (el) {
            var key = el.getAttribute('data-dash-stat');
            el.textContent = fmt(summary[key] || 0);
        });

        var progress = clampPercent(summary.progress_percent);

        if (ui.progressBar) {
            ui.progressBar.style.width = progress + '%';
        }
        if (ui.progressLabel) {
            ui.progressLabel.textContent = fmtPct(progress);
        }
        if (ui.progressCap) {
            ui.progressCap.textContent =
                fmt(summary.tps_entered || 0) + ' dari ' + fmt(summary.tps_total || 0) + ' TPS sudah masuk · ' +
                fmt(summary.dpt_entered || 0) + ' DPT tercakup · partisipasi ' +
                fmtPct(summary.participation_percent || 0);
        }
    }

    function renderAreas() {
        if (!ui.areas) {
            return;
        }

        var areas = state.data && state.data.areas ? state.data.areas : [];

        if (!areas.length) {
            ui.areas.innerHTML = '';
            if (ui.empty) {
                ui.empty.textContent = i18n.empty;
                ui.empty.hidden = false;
            }
            return;
        }

        if (ui.empty) {
            ui.empty.hidden = true;
        }

        ui.areas.innerHTML = areas.map(areaCard).join('');

        Array.prototype.forEach.call(ui.areas.querySelectorAll('[data-tps-id]'), function (button) {
            button.addEventListener('click', function () {
                if (button.getAttribute('aria-disabled') === 'true') {
                    toast(i18n.noCandidate, 'error');
                    return;
                }

                var area = findArea(button.getAttribute('data-area-id'));
                var tps = findTps(area, button.getAttribute('data-tps-id'));

                if (area && tps) {
                    openModal(area, tps);
                }
            });
        });
    }

    function areaCard(area) {
        var summary = area.summary || {};
        var progress = clampPercent(summary.progress_percent);
        var tpsList = (area.tps || []).map(function (tps) {
            return tpsCard(tps, area);
        }).join('');

        return '' +
            '<article class="wr-dash__area">' +
                '<header class="wr-dash__area-head">' +
                    '<div>' +
                        '<h3>Desa ' + esc(area.desa) + '</h3>' +
                        '<p>Kec. ' + esc(area.kecamatan) + (area.coordinator ? ' · Koordinator kecamatan' : '') + '</p>' +
                    '</div>' +
                    '<div class="wr-dash__area-progress">' +
                        '<span>' + fmt(summary.tps_entered || 0) + '/' + fmt(summary.tps_total || 0) + ' TPS</span>' +
                        '<span class="wr-dash__mini-track"><span style="width:' + progress + '%"></span></span>' +
                    '</div>' +
                '</header>' +
                '<ul class="wr-dash__tps-list">' + tpsList + '</ul>' +
            '</article>';
    }

    function tpsCard(tps, area) {
        var filled = !!tps.filled;
        var hasCandidates = area.candidates && area.candidates.length > 0;
        var meta = 'DPT ' + fmt(tps.dpt);

        if (filled && tps.result) {
            meta += ' · ' + fmt(tps.result.total_votes) + ' suara';
        }

        var status = filled ? i18n.filled : (hasCandidates ? i18n.notFilled : i18n.noCandidate);

        return '' +
            '<li>' +
                '<button type="button" class="wr-dash__tps' + (filled ? ' is-filled' : '') + '"' +
                    ' data-tps-id="' + esc(tps.id) + '"' +
                    ' data-area-id="' + esc(area.area_id) + '"' +
                    (hasCandidates ? '' : ' aria-disabled="true"') + '>' +
                    '<span class="wr-dash__tps-code">' + esc(tps.tps_code) + '</span>' +
                    '<span class="wr-dash__tps-meta">' + esc(meta) + '</span>' +
                    '<span class="wr-dash__tps-state">' + esc(status) + '</span>' +
                '</button>' +
            '</li>';
    }

    function render() {
        if (!state.data) {
            return;
        }
        renderSummary(state.data.summary);
        renderAreas();
    }

    /* ---------- Muat data ---------- */

    function load(options) {
        if (state.loading || !myEndpoint) {
            return Promise.resolve();
        }

        state.loading = true;

        if (ui.refresh) {
            ui.refresh.setAttribute('aria-busy', 'true');
            ui.refresh.disabled = true;
        }

        return api(myEndpoint, { method: 'GET' }).then(function (data) {
            state.data = data;
            state.lastLoad = Date.now();
            clearNotice();
            render();

            if (ui.updated) {
                ui.updated.textContent = i18n.updated + ' ' + nowLabel();
            }
        }).catch(function (error) {
            if (error.status === 401 || error.status === 403) {
                showNotice(i18n.session);
            } else {
                showNotice(error.message || i18n.loadError);
            }

            if (!state.data && ui.areas) {
                ui.areas.innerHTML = '' +
                    '<div class="wr-dash__empty">' + esc(error.message || i18n.loadError) + '<br>' +
                        '<button type="button" class="wr-dash__btn wr-dash__btn--ghost" data-dash-retry style="margin-top:12px;">' +
                            esc(i18n.retry) +
                        '</button>' +
                    '</div>';

                var retry = ui.areas.querySelector('[data-dash-retry]');
                if (retry) {
                    retry.addEventListener('click', function () {
                        load();
                    });
                }
            }
        }).then(function () {
            state.loading = false;

            if (ui.refresh) {
                ui.refresh.removeAttribute('aria-busy');
                ui.refresh.disabled = false;
            }

            if (options && options.toast && state.data) {
                toast(i18n.updated + ' ' + nowLabel());
            }
        });
    }

    /* ---------- Modal ---------- */

    function openModal(area, tps) {
        if (!ui.modal || !ui.form || !ui.fields) {
            return;
        }

        state.active = { areaId: area.area_id, tpsId: tps.id };

        var votes = tps.result && tps.result.votes ? tps.result.votes : {};

        if (ui.modalArea) {
            ui.modalArea.textContent = area.label || ('Desa ' + area.desa + ', Kec. ' + area.kecamatan);
        }
        if (ui.modalTitle) {
            ui.modalTitle.textContent = tps.tps_code;
        }
        if (ui.modalDpt) {
            ui.modalDpt.textContent = fmt(tps.dpt);
        }
        if (ui.modalStatus) {
            ui.modalStatus.textContent = tps.filled ? i18n.filled : i18n.notFilled;
        }

        ui.fields.innerHTML = (area.candidates || []).map(function (candidate) {
            var value = votes[candidate.id] !== undefined ? votes[candidate.id] : 0;

            return '' +
                '<label class="wr-dash__field">' +
                    '<span class="wr-dash__field-no">' + esc(candidate.ballot_number) + '</span>' +
                    '<span class="wr-dash__field-name">' + esc(candidate.name) + '</span>' +
                    '<input type="number" min="0" step="1" inputmode="numeric"' +
                        ' data-candidate="' + esc(candidate.id) + '"' +
                        ' value="' + esc(value) + '"' +
                        ' aria-label="Suara ' + esc(candidate.name) + '">' +
                '</label>';
        }).join('');

        if (ui.invalid) {
            ui.invalid.value = tps.result ? tps.result.invalid_votes : 0;
        }

        hideFormError();
        recalc();
        showDialog();
    }

    function showDialog() {
        state.modalOpen = true;
        document.body.classList.add('wr-dash-modal-open');

        if (typeof ui.modal.showModal === 'function') {
            if (!ui.modal.open) {
                ui.modal.showModal();
            }
        } else {
            ui.modal.setAttribute('open', '');
        }

        window.requestAnimationFrame(function () {
            var first = ui.fields.querySelector('input');
            if (first) {
                first.focus();
                if (first.select) {
                    first.select();
                }
            }
        });
    }

    function closeModal() {
        if (!ui.modal) {
            return;
        }

        if (typeof ui.modal.close === 'function' && ui.modal.open) {
            ui.modal.close();
        } else {
            ui.modal.removeAttribute('open');
        }

        state.modalOpen = false;
        state.active = null;
        document.body.classList.remove('wr-dash-modal-open');
    }

    function recalc() {
        if (!state.active || !ui.fields) {
            return;
        }

        var area = findArea(state.active.areaId);
        var tps = findTps(area, state.active.tpsId);

        if (!tps) {
            return;
        }

        var dpt = Number(tps.dpt) || 0;
        var valid = 0;

        Array.prototype.forEach.call(ui.fields.querySelectorAll('[data-candidate]'), function (input) {
            valid += toInt(input.value);
        });

        var invalid = ui.invalid ? toInt(ui.invalid.value) : 0;
        var total = valid + invalid;
        var over = dpt > 0 && total > dpt;

        if (ui.total) {
            ui.total.textContent = fmt(total);
        }
        if (ui.totalDpt) {
            ui.totalDpt.textContent = fmt(dpt);
        }
        if (ui.totalBar) {
            ui.totalBar.style.width = (dpt > 0 ? Math.min(100, (total / dpt) * 100) : (total > 0 ? 100 : 0)) + '%';
        }
        if (ui.totalBox) {
            ui.totalBox.classList.toggle('is-over', over);
        }
        if (ui.totalNote) {
            ui.totalNote.textContent = over
                ? i18n.overDpt
                : 'Sisa hingga DPT: ' + fmt(Math.max(0, dpt - total)) + ' suara.';
        }
        if (ui.submit) {
            ui.submit.disabled = over || state.saving;
        }
    }

    function showFormError(message) {
        if (!ui.formError) {
            return;
        }
        ui.formError.textContent = message;
        ui.formError.hidden = false;
    }

    function hideFormError() {
        if (!ui.formError) {
            return;
        }
        ui.formError.hidden = true;
        ui.formError.textContent = '';
    }

    function readForm() {
        var votes = {};
        var error = null;

        Array.prototype.forEach.call(ui.fields.querySelectorAll('[data-candidate]'), function (input) {
            var raw = String(input.value).trim();

            if ('' !== raw && !/^\d+$/.test(raw)) {
                error = i18n.invalidTotal;
            }

            votes[input.getAttribute('data-candidate')] = '' === raw ? 0 : toInt(raw);
        });

        var invalidRaw = ui.invalid ? String(ui.invalid.value).trim() : '0';

        if ('' !== invalidRaw && !/^\d+$/.test(invalidRaw)) {
            error = i18n.invalidTotal;
        }

        return {
            votes: votes,
            invalid: '' === invalidRaw ? 0 : toInt(invalidRaw),
            error: error
        };
    }

    function applyResult(votes, invalid) {
        if (!state.active) {
            return;
        }

        var area = findArea(state.active.areaId);
        var tps = findTps(area, state.active.tpsId);

        if (!area || !tps) {
            return;
        }

        var valid = 0;
        Object.keys(votes).forEach(function (key) {
            valid += Number(votes[key]) || 0;
        });

        tps.filled = true;
        tps.result = {
            result_id: tps.result ? tps.result.result_id : null,
            invalid_votes: invalid,
            valid_votes: valid,
            total_votes: valid + invalid,
            votes: Object.assign({}, votes),
            updated_at: new Date().toISOString()
        };

        recomputeSummary();
    }

    function recomputeSummary() {
        var total = {
            areas: 0,
            tps_total: 0,
            tps_entered: 0,
            tps_pending: 0,
            dpt_total: 0,
            dpt_entered: 0,
            valid_votes: 0,
            invalid_votes: 0,
            total_votes: 0,
            progress_percent: 0,
            participation_percent: 0
        };

        (state.data.areas || []).forEach(function (area) {
            var sum = {
                tps_total: 0,
                tps_entered: 0,
                tps_pending: 0,
                dpt_total: 0,
                dpt_entered: 0,
                valid_votes: 0,
                invalid_votes: 0,
                total_votes: 0,
                progress_percent: 0,
                participation_percent: 0
            };

            (area.tps || []).forEach(function (tps) {
                sum.tps_total++;
                sum.dpt_total += Number(tps.dpt) || 0;

                if (tps.filled && tps.result) {
                    sum.tps_entered++;
                    sum.dpt_entered += Number(tps.dpt) || 0;
                    sum.valid_votes += Number(tps.result.valid_votes) || 0;
                    sum.invalid_votes += Number(tps.result.invalid_votes) || 0;
                    sum.total_votes += Number(tps.result.total_votes) || 0;
                }
            });

            sum.tps_pending = Math.max(0, sum.tps_total - sum.tps_entered);
            sum.progress_percent = sum.tps_total > 0 ? (sum.tps_entered / sum.tps_total) * 100 : 0;
            sum.participation_percent = sum.dpt_entered > 0 ? (sum.total_votes / sum.dpt_entered) * 100 : 0;
            area.summary = sum;

            total.areas++;
            total.tps_total += sum.tps_total;
            total.tps_entered += sum.tps_entered;
            total.tps_pending += sum.tps_pending;
            total.dpt_total += sum.dpt_total;
            total.dpt_entered += sum.dpt_entered;
            total.valid_votes += sum.valid_votes;
            total.invalid_votes += sum.invalid_votes;
            total.total_votes += sum.total_votes;
        });

        total.progress_percent = total.tps_total > 0 ? (total.tps_entered / total.tps_total) * 100 : 0;
        total.participation_percent = total.dpt_entered > 0 ? (total.total_votes / total.dpt_entered) * 100 : 0;

        state.data.summary = total;
    }

    function submitForm(event) {
        event.preventDefault();

        if (!state.active || state.saving) {
            return;
        }

        var area = findArea(state.active.areaId);
        var tps = findTps(area, state.active.tpsId);

        if (!area || !tps) {
            return;
        }

        var payload = readForm();

        if (payload.error) {
            showFormError(payload.error);
            return;
        }

        var total = payload.invalid;
        Object.keys(payload.votes).forEach(function (key) {
            total += Number(payload.votes[key]) || 0;
        });

        if (Number(tps.dpt) > 0 && total > Number(tps.dpt)) {
            showFormError(i18n.overDpt);
            return;
        }

        state.saving = true;
        hideFormError();

        if (ui.submit) {
            ui.submit.disabled = true;
            ui.submit.textContent = i18n.saving;
        }

        api(saveEndpoint, {
            method: 'POST',
            body: JSON.stringify({
                tps_id: tps.id,
                invalid_votes: payload.invalid,
                candidate_votes: payload.votes
            })
        }).then(function () {
            var label = tps.tps_code;

            applyResult(payload.votes, payload.invalid);
            closeModal();
            render();

            if (ui.updated) {
                ui.updated.textContent = i18n.updated + ' ' + nowLabel();
            }

            toast(i18n.saved + ' ' + label);
        }).catch(function (error) {
            showFormError(error.message || i18n.loadError);
        }).then(function () {
            state.saving = false;

            if (ui.submit) {
                ui.submit.disabled = false;
                ui.submit.textContent = i18n.save;
            }
        });
    }

    /* ---------- Pemasangan event ---------- */

    if (ui.refresh) {
        ui.refresh.addEventListener('click', function () {
            load({ toast: true });
        });
    }

    if (ui.form) {
        ui.form.addEventListener('submit', submitForm);
    }

    if (ui.fields) {
        ui.fields.addEventListener('input', recalc);
    }

    if (ui.invalid) {
        ui.invalid.addEventListener('input', recalc);
    }

    Array.prototype.forEach.call(root.querySelectorAll('[data-dash-close]'), function (button) {
        button.addEventListener('click', closeModal);
    });

    if (ui.modal) {
        ui.modal.addEventListener('click', function (event) {
            if (event.target === ui.modal) {
                closeModal();
            }
        });

        ui.modal.addEventListener('close', function () {
            state.modalOpen = false;
            state.active = null;
            document.body.classList.remove('wr-dash-modal-open');
        });
    }

    document.addEventListener('keydown', function (event) {
        if ('Escape' === event.key && state.modalOpen) {
            closeModal();
        }
    });

    // Segarkan data setiap menit saat tab terlihat, tanpa mengganggu formulir yang terbuka.
    window.setInterval(function () {
        if (document.hidden || state.modalOpen || state.saving) {
            return;
        }
        if (Date.now() - state.lastLoad < 55000) {
            return;
        }
        load();
    }, 60000);

    document.addEventListener('visibilitychange', function () {
        if (!document.hidden && !state.modalOpen && Date.now() - state.lastLoad > 15000) {
            load();
        }
    });

    /* ---------- Mulai ---------- */

    if (ui.progressCap) {
        ui.progressCap.textContent = i18n.loading;
    }

    load();
})();
