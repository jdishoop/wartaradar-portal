/**
 * WartaRadar - Tombol mengambang Quick Count Pilkades.
 *
 * - Bisa digeser dengan mouse/sentuhan (pointer events).
 * - Posisi disimpan di localStorage dan dipulihkan saat halaman dibuka lagi.
 * - Klik tanpa geser membuka halaman Quick Count Pilkades (href bawaan).
 */
(function () {
    'use strict';

    function init() {
        var el = document.querySelector('[data-wr-qc-float]');

        if (!el) {
            return;
        }

        var link = el.querySelector('[data-wr-qc-float-link]');
        var storageKey = el.getAttribute('data-wr-qc-float-storage') || 'wartaradarQcFloatPosV1';
        var EDGE = 10;
        var THRESHOLD = 6;

        var press = null;
        var moved = false;
        var suppressClick = false;
        var lastPos = null;
        var resizeTimer = null;

        function clamp(value, min, max) {
            return Math.min(Math.max(value, min), Math.max(min, max));
        }

        function place(left, top) {
            var rect = el.getBoundingClientRect();
            var width = rect.width || 78;
            var height = rect.height || 120;

            left = clamp(left, EDGE, window.innerWidth - width - EDGE);
            top = clamp(top, EDGE, window.innerHeight - height - EDGE);

            el.style.left = left + 'px';
            el.style.top = top + 'px';
            el.style.right = 'auto';
            el.style.bottom = 'auto';

            lastPos = { left: left, top: top };

            return lastPos;
        }

        function save() {
            if (!lastPos) {
                return;
            }

            try {
                window.localStorage.setItem(storageKey, JSON.stringify(lastPos));
            } catch (error) {
                /* localStorage bisa diblokir; abaikan. */
            }
        }

        function restore() {
            var raw = null;

            try {
                raw = window.localStorage.getItem(storageKey);
            } catch (error) {
                return;
            }

            if (!raw) {
                return;
            }

            var pos = null;

            try {
                pos = JSON.parse(raw);
            } catch (error) {
                return;
            }

            if (!pos || typeof pos.left !== 'number' || typeof pos.top !== 'number') {
                return;
            }

            place(pos.left, pos.top);
        }

        function onPointerDown(event) {
            if (event.pointerType === 'mouse' && event.button !== 0) {
                return;
            }

            if (event.isPrimary === false) {
                return;
            }

            var rect = el.getBoundingClientRect();

            press = {
                id: event.pointerId,
                x: event.clientX,
                y: event.clientY,
                left: rect.left,
                top: rect.top
            };

            moved = false;
            el.classList.add('is-pressing');
        }

        function onPointerMove(event) {
            if (!press || event.pointerId !== press.id) {
                return;
            }

            var dx = event.clientX - press.x;
            var dy = event.clientY - press.y;

            if (!moved && Math.abs(dx) + Math.abs(dy) < THRESHOLD) {
                return;
            }

            if (!moved) {
                moved = true;
                el.classList.remove('is-pressing');
                el.classList.add('is-dragging');

                try {
                    el.setPointerCapture(event.pointerId);
                } catch (error) {
                    /* Browser lama tanpa pointer capture. */
                }
            }

            if (event.cancelable) {
                event.preventDefault();
            }

            place(press.left + dx, press.top + dy);
        }

        function onPointerUp(event) {
            if (!press || event.pointerId !== press.id) {
                return;
            }

            var dragged = moved;

            press = null;
            moved = false;

            el.classList.remove('is-pressing', 'is-dragging');

            if (dragged) {
                save();

                // Cegah klik navigasi tepat setelah selesai menggeser.
                suppressClick = true;

                window.setTimeout(function () {
                    suppressClick = false;
                }, 400);
            }
        }

        function onClick(event) {
            if (!suppressClick) {
                return;
            }

            event.preventDefault();
            event.stopPropagation();
            suppressClick = false;
        }

        el.addEventListener('pointerdown', onPointerDown);
        window.addEventListener('pointermove', onPointerMove, { passive: false });
        window.addEventListener('pointerup', onPointerUp);
        window.addEventListener('pointercancel', onPointerUp);

        if (link) {
            link.addEventListener('click', onClick);
            link.addEventListener('dragstart', function (event) {
                event.preventDefault();
            });
        }

        window.addEventListener('resize', function () {
            if (!lastPos) {
                return;
            }

            window.clearTimeout(resizeTimer);
            resizeTimer = window.setTimeout(function () {
                place(lastPos.left, lastPos.top);
            }, 120);
        });

        restore();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
