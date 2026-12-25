/**
 * WartaRadar — Widget Quick Count Pilkades
 *
 * Mengambil data agregat dari REST plugin WartaRadar Pilkades Mandiri
 * (wr-pilkades/v1/quick-count), lalu merender KPI, papan calon,
 * ring progres TPS, dan statistik partisipasi.
 *
 * Mode pratinjau: tambahkan ?demo=1 pada URL (khusus administrator)
 * untuk melihat widget dengan data contoh tanpa data asli.
 */

(function () {
    'use strict';

    var roots = document.querySelectorAll('[data-wr-quick-count]');

    if (!roots.length) {
        return;
    }

    var cfg = window.wrQuickCount || {};
    var i18n = cfg.i18n || {};
    var numberFormat = new Intl.NumberFormat('id-ID');
    var reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    var demoRequested = false;

    try {
        demoRequested = new URLSearchParams(window.location.search).get('demo') === '1';
    } catch (error) {
        demoRequested = false;
    }

    var demoAllowed = !!cfg.demo && demoRequested;

    var icons = {
        tps: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 21h18"></path><path d="M5 21V7l7-4 7 4v14"></path><path d="M9 21v-6h6v6"></path></svg>',
        turnout: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"></path><circle cx="9" cy="7" r="4"></circle><path d="M22 21v-2a4 4 0 0 0-3-3.87"></path><path d="M16 3.13a4 4 0 0 1 0 7.75"></path></svg>',
        valid: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5"></path></svg>',
        invalid: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"></circle><path d="m9 9 6 6"></path><path d="m15 9-6 6"></path></svg>',
        empty: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 3v18h18"></path><path d="M7 15l4-4 3 3 5-6"></path></svg>',
        alert: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0Z"></path><path d="M12 9v4"></path><path d="M12 17h.01"></path></svg>'
    };

    function pad2(value) {
        return String(value).padStart(2, '0');
    }

    function escapeHtml(value) {
        return String(value === null || value === undefined ? '' : value)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function normalizeName(value) {
        return String(value === null || value === undefined ? '' : value)
            .toLowerCase()
            .replace(/jalan cagak|jalancagak/g, 'jalancagak')
            .replace(/[^a-z0-9]+/g, ' ')
            .trim();
    }

    function fmt(value) {
        var number = Number(value);

        if (!isFinite(number)) {
            return '0';
        }

        return numberFormat.format(Math.max(0, Math.round(number)));
    }

    function pct(value) {
        var number = Number(value);

        if (!isFinite(number)) {
            return '0%';
        }

        return number.toLocaleString('id-ID', {
            minimumFractionDigits: 0,
            maximumFractionDigits: 1
        }) + '%';
    }

    function share(part, total) {
        if (!total) {
            return 0;
        }

        return (part / total) * 100;
    }

    function formatStamp(value) {
        if (!value) {
            return '';
        }

        var date = new Date(String(value).replace(' ', 'T'));

        if (isNaN(date.getTime())) {
            return String(value);
        }

        try {
            return new Intl.DateTimeFormat('id-ID', {
                day: '2-digit',
                month: 'short',
                year: 'numeric',
                hour: '2-digit',
                minute: '2-digit',
                timeZone: 'Asia/Jakarta'
            }).format(date) + ' WIB';
        } catch (error) {
            return date.toLocaleString('id-ID');
        }
    }

    function animateNumber(element, target) {
        var to = Number(target) || 0;
        var from = Number(element.getAttribute('data-value') || 0);

        element.setAttribute('data-value', String(to));

        if (reduceMotion || from === to) {
            element.textContent = fmt(to);
            return;
        }

        var started = null;
        var duration = 700;

        function step(timestamp) {
            if (started === null) {
                started = timestamp;
            }

            var progress = Math.min(1, (timestamp - started) / duration);
            var eased = 1 - Math.pow(1 - progress, 3);
            var current = Math.round(from + (to - from) * eased);

            element.textContent = fmt(current);

            if (progress < 1) {
                window.requestAnimationFrame(step);
            } else {
                element.textContent = fmt(to);
            }
        }

        window.requestAnimationFrame(step);
    }

    /* ---------- Data contoh (mode pratinjau) ---------- */

    function buildDemoPayload() {
        var now = new Date();
        var stamp = [
            now.getFullYear(),
            pad2(now.getMonth() + 1),
            pad2(now.getDate())
        ].join('-') + ' ' + [
            pad2(now.getHours()),
            pad2(now.getMinutes()),
            pad2(now.getSeconds())
        ].join(':');

        var raw = [
            {
                area_id: 9001,
                kecamatan: 'Cibogo',
                desa: 'Cibogo',
                tps_total: 9,
                tps_entered: 6,
                dpt_total: 4820,
                dpt_entered: 3210,
                invalid_votes: 37,
                candidates: [
                    { id: 9101, ballot_number: 1, name: 'H. Ahmad Suryana, S.H.', votes: 1015 },
                    { id: 9102, ballot_number: 2, name: 'Dedi Kurniawan, S.E.', votes: 1288 },
                    { id: 9103, ballot_number: 3, name: 'Hj. Neneng Hasanah', votes: 470 }
                ]
            },
            {
                area_id: 9002,
                kecamatan: 'Cibogo',
                desa: 'Sadawarna',
                tps_total: 7,
                tps_entered: 7,
                dpt_total: 3760,
                dpt_entered: 3760,
                invalid_votes: 22,
                candidates: [
                    { id: 9201, ballot_number: 1, name: 'Asep Saepudin', votes: 1300 },
                    { id: 9202, ballot_number: 2, name: 'Rina Marlina, S.Pd.', votes: 1180 },
                    { id: 9203, ballot_number: 3, name: 'Ujang Suryadi', votes: 930 }
                ]
            }
        ];

        var totals = {
            areas: 0,
            tps_total: 0,
            tps_entered: 0,
            dpt_total: 0,
            dpt_entered: 0,
            valid_votes: 0,
            invalid_votes: 0,
            total_votes: 0,
            last_update: stamp,
            progress_percent: 0,
            participation_percent: 0
        };

        var areas = raw.map(function (area) {
            var valid = 0;
            var candidates = area.candidates.map(function (candidate) {
                valid += candidate.votes;

                return {
                    id: candidate.id,
                    ballot_number: candidate.ballot_number,
                    name: candidate.name,
                    votes: candidate.votes,
                    percent: 0
                };
            });

            candidates.forEach(function (candidate) {
                candidate.percent = valid > 0 ? (candidate.votes / valid) * 100 : 0;
            });

            candidates.sort(function (a, b) {
                if (a.votes === b.votes) {
                    return a.ballot_number - b.ballot_number;
                }

                return b.votes - a.votes;
            });

            if (candidates.length && candidates[0].votes > 0) {
                var top = candidates[0].votes;

                candidates.forEach(function (candidate) {
                    candidate.is_leader = candidate.votes === top;
                });
            }

            var total = valid + area.invalid_votes;

            totals.areas += 1;
            totals.tps_total += area.tps_total;
            totals.tps_entered += area.tps_entered;
            totals.dpt_total += area.dpt_total;
            totals.dpt_entered += area.dpt_entered;
            totals.valid_votes += valid;
            totals.invalid_votes += area.invalid_votes;
            totals.total_votes += total;

            return {
                area_id: area.area_id,
                kecamatan: area.kecamatan,
                desa: area.desa,
                label: 'Desa ' + area.desa + ', Kec. ' + area.kecamatan,
                tps_total: area.tps_total,
                tps_entered: area.tps_entered,
                dpt_total: area.dpt_total,
                dpt_entered: area.dpt_entered,
                valid_votes: valid,
                invalid_votes: area.invalid_votes,
                total_votes: total,
                progress_percent: area.tps_total > 0 ? (area.tps_entered / area.tps_total) * 100 : 0,
                participation_percent: area.dpt_entered > 0 ? (total / area.dpt_entered) * 100 : 0,
                last_update: stamp,
                candidates: candidates
            };
        });

        totals.progress_percent = totals.tps_total > 0
            ? (totals.tps_entered / totals.tps_total) * 100
            : 0;

        totals.participation_percent = totals.dpt_entered > 0
            ? (totals.total_votes / totals.dpt_entered) * 100
            : 0;

        return {
            generated_at: stamp,
            cached: false,
            notice: 'Data contoh untuk pratinjau tampilan. Bukan hasil pemilihan sesungguhnya.',
            totals: totals,
            areas: areas
        };
    }

    /* ---------- Render ---------- */

    function initRoot(root) {
        var state = {
            data: null,
            scope: null,
            loading: false,
            error: null,
            timer: null,
            demo: demoAllowed,
            tabsSignature: null,
            candSignature: null
        };

        var endpoint = root.getAttribute('data-endpoint') || cfg.endpoint || '';
        var refresh = parseInt(root.getAttribute('data-refresh'), 10) || cfg.refresh || 30000;

        var wilayahCfg = cfg.wilayah || {};

        var region = {
            active: !!wilayahCfg.active,
            level: wilayahCfg.level || '',
            label: wilayahCfg.label || '',
            kec: normalizeName(wilayahCfg.kecName),
            desa: normalizeName(wilayahCfg.desaName)
        };

        function areaMatches(area) {
            if (!region.active) {
                return true;
            }

            if (region.kec && normalizeName(area.kecamatan) !== region.kec) {
                return false;
            }

            if (region.level === 'desa' && region.desa && normalizeName(area.desa) !== region.desa) {
                return false;
            }

            return true;
        }

        function visibleAreas() {
            if (!state.data || !state.data.areas) {
                return [];
            }

            return state.data.areas.filter(areaMatches);
        }

        var kpisEl = root.querySelector('[data-qc-kpis]');
        var tabsEl = root.querySelector('[data-qc-tabs]');
        var candsEl = root.querySelector('[data-qc-cands]');
        var scopeLabelEl = root.querySelector('[data-qc-scope-label]');
        var headMetaEl = root.querySelector('[data-qc-headmeta]');
        var updatedEl = root.querySelector('[data-qc-updated]');
        var ringEl = root.querySelector('[data-qc-ring]');
        var ringValueEl = root.querySelector('[data-qc-ring-value]');
        var ringChipEl = root.querySelector('[data-qc-ring-chip]');
        var ringCapEl = root.querySelector('[data-qc-ring-cap]');
        var flashEl = root.querySelector('[data-qc-flash]');
        var demoEl = root.querySelector('[data-qc-demo]');
        var refreshBtn = root.querySelector('[data-qc-refresh]');

        root.classList.add('is-loading', 'is-first-load');
        root.setAttribute('aria-busy', 'true');

        if (state.demo) {
            root.classList.add('is-demo');

            if (demoEl) {
                demoEl.hidden = false;
                demoEl.textContent = (i18n.demo || 'MODE PRATINJAU') + ' · data contoh';
            }

            showFlash('Mode pratinjau aktif. Data yang tampil adalah contoh, bukan hasil pemilihan sesungguhnya.', 'demo');
        }

        function showFlash(message, type) {
            if (!flashEl) {
                return;
            }

            flashEl.hidden = false;
            flashEl.textContent = message;
            flashEl.className = 'wr-qc__flash';

            if (type) {
                flashEl.classList.add('is-' + type);
            }
        }

        function hideFlash() {
            if (!flashEl) {
                return;
            }

            if (state.demo) {
                return;
            }

            flashEl.hidden = true;
            flashEl.textContent = '';
        }

        function currentArea() {
            var areas = visibleAreas();

            if (!areas.length) {
                return null;
            }

            for (var index = 0; index < areas.length; index += 1) {
                if (String(areas[index].area_id) === String(state.scope)) {
                    return areas[index];
                }
            }

            return areas[0];
        }

        function headTotals(areas) {
            var totals = {
                areas: 0,
                tps_total: 0,
                tps_entered: 0
            };

            (areas || []).forEach(function (area) {
                totals.areas += 1;
                totals.tps_total += Number(area.tps_total) || 0;
                totals.tps_entered += Number(area.tps_entered) || 0;
            });

            return totals;
        }

        function renderKpis(area) {
            if (!kpisEl) {
                return;
            }

            if (!area) {
                kpisEl.innerHTML = [
                    '<article class="wr-qc-kpi wr-qc-kpi--tps">',
                    '<div class="wr-qc-kpi__head"><span class="wr-qc-kpi__icon">' + icons.tps + '</span><span class="wr-qc-kpi__label">TPS masuk</span></div>',
                    '<div class="wr-qc-kpi__value">—</div>',
                    '<div class="wr-qc-kpi__caption">Belum ada data TPS</div>',
                    '</article>',

                    '<article class="wr-qc-kpi wr-qc-kpi--turnout">',
                    '<div class="wr-qc-kpi__head"><span class="wr-qc-kpi__icon">' + icons.turnout + '</span><span class="wr-qc-kpi__label">Partisipasi</span></div>',
                    '<div class="wr-qc-kpi__value">—</div>',
                    '<div class="wr-qc-kpi__caption">Belum ada data DPT</div>',
                    '</article>',

                    '<article class="wr-qc-kpi wr-qc-kpi--valid">',
                    '<div class="wr-qc-kpi__head"><span class="wr-qc-kpi__icon">' + icons.valid + '</span><span class="wr-qc-kpi__label">Suara sah</span></div>',
                    '<div class="wr-qc-kpi__value">—</div>',
                    '<div class="wr-qc-kpi__caption">Belum ada suara masuk</div>',
                    '</article>',

                    '<article class="wr-qc-kpi wr-qc-kpi--invalid">',
                    '<div class="wr-qc-kpi__head"><span class="wr-qc-kpi__icon">' + icons.invalid + '</span><span class="wr-qc-kpi__label">Suara tidak sah</span></div>',
                    '<div class="wr-qc-kpi__value">—</div>',
                    '<div class="wr-qc-kpi__caption">Belum ada suara masuk</div>',
                    '</article>'
                ].join('');

                return;
            }

            var tpsTotal = area.tps_total;
            var tpsEntered = area ? area.tps_entered : 0;
            var dptEntered = area ? area.dpt_entered : 0;
            var valid = area ? area.valid_votes : 0;
            var invalid = area ? area.invalid_votes : 0;
            var total = area ? area.total_votes : 0;
            var progress = area ? area.progress_percent : 0;
            var turnout = area ? area.participation_percent : 0;

            kpisEl.innerHTML = [
                '<article class="wr-qc-kpi wr-qc-kpi--tps">',
                '<div class="wr-qc-kpi__head"><span class="wr-qc-kpi__icon">' + icons.tps + '</span><span class="wr-qc-kpi__label">TPS masuk</span></div>',
                '<div class="wr-qc-kpi__value">' + fmt(tpsEntered) + '<small>/' + fmt(tpsTotal) + '</small></div>',
                '<div class="wr-qc-kpi__bar"><span data-qc-kpi-bar style="width:0%"></span></div>',
                '<div class="wr-qc-kpi__caption">' + pct(progress) + ' TPS sudah masuk</div>',
                '</article>',

                '<article class="wr-qc-kpi wr-qc-kpi--turnout">',
                '<div class="wr-qc-kpi__head"><span class="wr-qc-kpi__icon">' + icons.turnout + '</span><span class="wr-qc-kpi__label">Partisipasi</span></div>',
                '<div class="wr-qc-kpi__value">' + pct(turnout) + '</div>',
                '<div class="wr-qc-kpi__bar"><span data-qc-kpi-bar style="width:0%"></span></div>',
                '<div class="wr-qc-kpi__caption">Dari ' + fmt(dptEntered) + ' DPT di TPS masuk</div>',
                '</article>',

                '<article class="wr-qc-kpi wr-qc-kpi--valid">',
                '<div class="wr-qc-kpi__head"><span class="wr-qc-kpi__icon">' + icons.valid + '</span><span class="wr-qc-kpi__label">Suara sah</span></div>',
                '<div class="wr-qc-kpi__value">' + fmt(valid) + '</div>',
                '<div class="wr-qc-kpi__bar"><span data-qc-kpi-bar style="width:0%"></span></div>',
                '<div class="wr-qc-kpi__caption">' + pct(share(valid, total)) + ' dari total suara</div>',
                '</article>',

                '<article class="wr-qc-kpi wr-qc-kpi--invalid">',
                '<div class="wr-qc-kpi__head"><span class="wr-qc-kpi__icon">' + icons.invalid + '</span><span class="wr-qc-kpi__label">Suara tidak sah</span></div>',
                '<div class="wr-qc-kpi__value">' + fmt(invalid) + '</div>',
                '<div class="wr-qc-kpi__bar"><span data-qc-kpi-bar style="width:0%"></span></div>',
                '<div class="wr-qc-kpi__caption">' + pct(share(invalid, total)) + ' dari total suara</div>',
                '</article>'
            ].join('');

            var bars = kpisEl.querySelectorAll('[data-qc-kpi-bar]');
            var widths = [progress, turnout, share(valid, total), share(invalid, total)];

            window.requestAnimationFrame(function () {
                for (var index = 0; index < bars.length; index += 1) {
                    bars[index].style.width = Math.min(100, Math.max(0, widths[index] || 0)) + '%';
                }
            });
        }

        function renderHeadMeta(totals) {
            if (!headMetaEl || !totals) {
                return;
            }

            var parts = [];

            if ( !totals.areas ) {
                headMetaEl.textContent = 'Belum ada wilayah Pilkades yang aktif.';
                return;
            }

            parts.push(fmt(totals.areas) + ' desa');
            parts.push(fmt(totals.tps_total) + ' TPS');
            parts.push(fmt(totals.tps_entered) + ' TPS sudah masuk');

            headMetaEl.textContent = parts.join('  ·  ');
        }

        function renderTabs(areas) {
            if (!tabsEl) {
                return;
            }

            if (!areas || areas.length < 2) {
                tabsEl.hidden = true;
                tabsEl.innerHTML = '';
                state.tabsSignature = null;
                return;
            }

            var signature = areas.map(function (area) {
                return area.area_id + ':' + area.tps_entered + '/' + area.tps_total;
            }).join('|');

            tabsEl.hidden = false;

            if (state.tabsSignature === signature) {
                return;
            }

            state.tabsSignature = signature;

            tabsEl.innerHTML = areas.map(function (area) {
                return [
                    '<button type="button" class="wr-qc-tab" role="tab"',
                    ' data-qc-scope="' + escapeHtml(area.area_id) + '"',
                    ' aria-selected="false">',
                    '<span>' + escapeHtml('Desa ' + area.desa) + '</span>',
                    '<span class="wr-qc-tab__count">' + fmt(area.tps_entered) + '/' + fmt(area.tps_total) + '</span>',
                    '</button>'
                ].join('');
            }).join('');

            syncTabs();
        }

        function syncTabs() {
            if (!tabsEl) {
                return;
            }

            var buttons = tabsEl.querySelectorAll('[data-qc-scope]');

            for (var index = 0; index < buttons.length; index += 1) {
                var active = String(buttons[index].getAttribute('data-qc-scope')) === String(state.scope);

                buttons[index].classList.toggle('is-active', active);
                buttons[index].setAttribute('aria-selected', active ? 'true' : 'false');
            }
        }

        function renderScopeLabel(area) {
            if (!scopeLabelEl) {
                return;
            }

            if (!area) {
                scopeLabelEl.textContent = 'Menunggu data wilayah…';
                return;
            }

            scopeLabelEl.textContent = area.label + ' · ' + fmt(area.tps_entered) + ' dari ' + fmt(area.tps_total) + ' TPS';
        }

        function emptyState(title, text, withRetry, isError) {
            return [
                '<div class="wr-qc-empty">',
                '<span class="wr-qc-empty__icon">' + (isError ? icons.alert : icons.empty) + '</span>',
                '<strong>' + escapeHtml(title) + '</strong>',
                '<p>' + escapeHtml(text) + '</p>',
                withRetry ? '<button type="button" class="wr-qc-empty__btn" data-qc-retry>' + escapeHtml(i18n.retry || 'Coba lagi') + '</button>' : '',
                '</div>'
            ].join('');
        }

        function renderCandidates(area) {
            if (!candsEl) {
                return;
            }

            if (!area) {
                candsEl.innerHTML = emptyState(
                    i18n.emptyTitle || 'Data quick count belum tersedia',
                    i18n.emptyText || '',
                    true,
                    false
                );
                state.candSignature = null;
                return;
            }

            if (!area.candidates || !area.candidates.length) {
                candsEl.innerHTML = emptyState(
                    'Belum ada calon',
                    i18n.noCandidate || 'Belum ada calon aktif pada wilayah ini.',
                    false,
                    false
                );
                state.candSignature = null;
                return;
            }

            if (!area.tps_total) {
                candsEl.innerHTML = emptyState(
                    'Belum ada TPS',
                    i18n.noTps || 'Belum ada TPS aktif pada wilayah ini.',
                    false,
                    false
                );
                state.candSignature = null;
                return;
            }

            var signature = area.area_id + '|' + area.candidates.map(function (candidate) {
                return candidate.id + (candidate.is_leader ? 'L' : '');
            }).join(',');

            if (state.candSignature !== signature) {
                state.candSignature = signature;

                candsEl.innerHTML = area.candidates.map(function (candidate, index) {
                    var isLeader = !!candidate.is_leader;

                    return [
                        '<article class="wr-qc-cand' + (isLeader ? ' is-leader' : '') + '" data-cand="' + escapeHtml(candidate.id) + '">',
                        '<div class="wr-qc-cand__rank">' + (index + 1) + '</div>',
                        '<div class="wr-qc-cand__main">',
                        '<div class="wr-qc-cand__top">',
                        '<div class="wr-qc-cand__who">',
                        '<span class="wr-qc-cand__no">No. ' + pad2(candidate.ballot_number) + '</span>',
                        '<span class="wr-qc-cand__name">' + escapeHtml(candidate.name) + '</span>',
                        isLeader ? '<span class="wr-qc-cand__badge">Tertinggi</span>' : '',
                        '</div>',
                        '<div class="wr-qc-cand__num">',
                        '<strong class="wr-qc-cand__votes" data-cand-votes data-value="0">0</strong>',
                        '<span class="wr-qc-cand__pct" data-cand-pct>0%</span>',
                        '</div>',
                        '</div>',
                        '<div class="wr-qc-cand__bar"><span data-cand-bar style="width:0%"></span></div>',
                        '<div class="wr-qc-cand__meta" data-cand-meta></div>',
                        '</div>',
                        '</article>'
                    ].join('');
                }).join('');

                window.requestAnimationFrame(function () {
                    var rows = candsEl.querySelectorAll('[data-cand]');

                    rows.forEach(function (row) {
                        var id = row.getAttribute('data-cand');
                        var candidate = null;

                        area.candidates.forEach(function (item) {
                            if (String(item.id) === String(id)) {
                                candidate = item;
                            }
                        });

                        if (!candidate) {
                            return;
                        }

                        var bar = row.querySelector('[data-cand-bar]');

                        if (bar) {
                            bar.style.width = Math.min(100, Math.max(candidate.votes > 0 ? 1.5 : 0, candidate.percent)) + '%';
                        }

                        var meta = row.querySelector('[data-cand-meta]');

                        if (meta) {
                            meta.textContent = fmt(candidate.votes) + ' suara dari ' + fmt(area.valid_votes) + ' suara sah';
                        }
                    });
                });
            }

            area.candidates.forEach(function (candidate) {
                var row = candsEl.querySelector('[data-cand="' + String(candidate.id).replace(/"/g, '\\"') + '"]');

                if (!row) {
                    return;
                }

                var votesEl = row.querySelector('[data-cand-votes]');
                var pctEl = row.querySelector('[data-cand-pct]');
                var bar = row.querySelector('[data-cand-bar]');
                var meta = row.querySelector('[data-cand-meta]');

                if (votesEl) {
                    animateNumber(votesEl, candidate.votes);
                }

                if (pctEl) {
                    pctEl.textContent = pct(candidate.percent);
                }

                if (bar) {
                    bar.style.width = Math.min(100, Math.max(candidate.votes > 0 ? 1.5 : 0, candidate.percent)) + '%';
                }

                if (meta) {
                    meta.textContent = fmt(candidate.votes) + ' suara dari ' + fmt(area.valid_votes) + ' suara sah';
                }
            });
        }

        function renderRing(area) {
            var progress = area ? Number(area.progress_percent) || 0 : 0;
            var entered = area ? area.tps_entered : 0;
            var total = area ? area.tps_total : 0;

            if (ringEl) {
                ringEl.style.setProperty('--wr-qc-deg', (Math.min(100, Math.max(0, progress)) * 3.6).toFixed(2) + 'deg');
            }

            if (ringValueEl) {
                ringValueEl.textContent = Math.round(progress) + '%';
            }

            if (ringChipEl) {
                ringChipEl.textContent = fmt(entered) + ' / ' + fmt(total);
            }

            if (ringCapEl) {
                if (!total) {
                    ringCapEl.textContent = 'Belum ada TPS aktif di wilayah ini.';
                } else if (entered >= total) {
                    ringCapEl.textContent = 'Seluruh TPS sudah masuk.';
                } else {
                    ringCapEl.textContent = fmt(total - entered) + ' TPS belum masuk.';
                }
            }
        }

        function renderStats(area) {
            var map = {
                'dpt-total': area ? fmt(area.dpt_total) : '—',
                'dpt-entered': area ? fmt(area.dpt_entered) : '—',
                'valid': area ? fmt(area.valid_votes) : '—',
                'invalid': area ? fmt(area.invalid_votes) : '—',
                'turnout': area ? pct(area.participation_percent) : '—'
            };

            Object.keys(map).forEach(function (key) {
                var el = root.querySelector('[data-qc-stat="' + key + '"]');

                if (el) {
                    el.textContent = map[key];
                }
            });
        }

        function render() {
            root.classList.remove('is-first-load');

            var data = state.data;
            var areas = visibleAreas();
            var area = currentArea();

            if (!data) {
                renderKpis(null);
                renderScopeLabel(null);
                renderRing(null);
                renderStats(null);

                if (tabsEl) {
                    tabsEl.hidden = true;
                }

                if (headMetaEl) {
                    headMetaEl.textContent = 'Menunggu data dari pusat quick count…';
                }

                if (updatedEl) {
                    updatedEl.textContent = i18n.loading || 'Memuat data…';
                }

                if (candsEl) {
                    candsEl.innerHTML = state.error
                        ? emptyState(
                            i18n.errorTitle || 'Gagal memuat data',
                            i18n.errorText || '',
                            true,
                            true
                        )
                        : emptyState(
                            i18n.emptyTitle || 'Data quick count belum tersedia',
                            i18n.emptyText || '',
                            true,
                            false
                        );
                }

                return;
            }

            if (!areas.length) {
                renderKpis(null);
                renderRing(null);
                renderStats(null);

                if (tabsEl) {
                    tabsEl.hidden = true;
                    tabsEl.innerHTML = '';
                    state.tabsSignature = null;
                }

                if (headMetaEl) {
                    headMetaEl.textContent = region.active && region.label
                        ? 'Belum ada TPS pada ' + region.label + '.'
                        : 'Belum ada wilayah Pilkades yang aktif.';
                }

                if (scopeLabelEl) {
                    scopeLabelEl.textContent = region.active && region.label
                        ? region.label
                        : 'Menunggu data wilayah…';
                }

                if (candsEl) {
                    candsEl.innerHTML = emptyState(
                        region.active
                            ? (i18n.emptyAreaTitle || 'Belum ada data pada wilayah ini')
                            : (i18n.emptyTitle || 'Data quick count belum tersedia'),
                        region.active
                            ? (i18n.emptyAreaText || '')
                            : (i18n.emptyText || ''),
                        !region.active,
                        false
                    );
                }

                if (updatedEl) {
                    updatedEl.textContent = (i18n.updated || 'Diperbarui') + ' ' + formatStamp(data.generated_at);
                }

                return;
            }

            renderKpis(area);
            renderHeadMeta(headTotals(areas));
            renderTabs(areas);
            syncTabs();
            renderScopeLabel(area);
            renderCandidates(area);
            renderRing(area);
            renderStats(area);

            if (updatedEl) {
                var stamp = formatStamp(data.generated_at);

                updatedEl.textContent = (i18n.updated || 'Diperbarui') + ' ' + stamp;
            }
        }

        /* ---------- Pengambilan data ---------- */

        function schedule() {
            if (state.timer) {
                window.clearTimeout(state.timer);
                state.timer = null;
            }

            if (state.demo) {
                return;
            }

            state.timer = window.setTimeout(function () {
                if (document.hidden) {
                    return;
                }

                load();
            }, refresh);
        }

        function load(options) {
            options = options || {};

            if (state.loading) {
                return;
            }

            state.loading = true;
            root.classList.add('is-loading');
            root.setAttribute('aria-busy', 'true');

            if (refreshBtn) {
                refreshBtn.disabled = true;
            }

            var task;

            if (state.demo) {
                task = new Promise(function (resolve) {
                    window.setTimeout(function () {
                        resolve(buildDemoPayload());
                    }, options.immediate ? 0 : 260);
                });
            } else {
                var separator = endpoint.indexOf('?') >= 0 ? '&' : '?';
                var url = endpoint + separator + '_=' + Date.now();

                task = fetch(url, {
                    credentials: 'same-origin',
                    cache: 'no-store',
                    headers: {
                        Accept: 'application/json'
                    }
                }).then(function (response) {
                    if (!response.ok) {
                        throw new Error('HTTP ' + response.status);
                    }

                    return response.json();
                });
            }

            task.then(function (data) {
                if (!data || !data.areas) {
                    throw new Error('Payload quick count tidak valid.');
                }

                state.data = data;
                state.error = null;

                var areas = visibleAreas();

                if (areas.length) {
                    var found = false;

                    areas.forEach(function (area) {
                        if (String(area.area_id) === String(state.scope)) {
                            found = true;
                        }
                    });

                    if (!found) {
                        state.scope = areas[0].area_id;
                    }
                }

                hideFlash();
                render();
            }).catch(function (error) {
                state.error = error;

                if (state.data) {
                    showFlash(i18n.stale || 'Koneksi terputus — menampilkan data terakhir.', 'error');
                } else {
                    render();
                }
            }).then(function () {
                state.loading = false;
                root.classList.remove('is-loading');
                root.setAttribute('aria-busy', 'false');

                if (refreshBtn) {
                    refreshBtn.disabled = false;
                }

                schedule();
            });
        }

        /* ---------- Interaksi ---------- */

        root.addEventListener('click', function (event) {
            var retry = event.target.closest('[data-qc-retry]');

            if (retry) {
                event.preventDefault();
                state.error = null;
                load({ immediate: true });
                return;
            }

            if (event.target.closest('[data-qc-refresh]')) {
                event.preventDefault();
                load({ immediate: true });
                return;
            }

            var tab = event.target.closest('[data-qc-scope]');

            if (tab) {
                event.preventDefault();
                state.scope = tab.getAttribute('data-qc-scope');
                syncTabs();
                render();
            }
        });

        document.addEventListener('visibilitychange', function () {
            if (!document.hidden) {
                load();
            }
        });

        load({ immediate: true });
    }

    roots.forEach(function (root) {
        initRoot(root);
    });
})();
