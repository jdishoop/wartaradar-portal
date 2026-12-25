/**
 * WartaRadar — Karosel Foto & Video
 *
 * 6 kartu per halaman + navigasi nomor halaman + geser (drag/swipe).
 *
 * Markup yang dibutuhkan:
 * [data-wr-media-carousel] -> wadah
 *   .wr-media-page         -> tiap halaman
 *   [data-media-to]        -> tombol nomor halaman
 *   [data-media-prev] / [data-media-next]
 */
(function () {
    'use strict';

    var SWIPE_THRESHOLD = 55;
    var DRAG_LIMIT = 0.9;

    function initCarousel(root) {
        if (!root || root.getAttribute('data-wr-media-ready') === '1') {
            return;
        }

        var viewport = root.querySelector('[data-media-viewport]');
        var pages = Array.prototype.slice.call(root.querySelectorAll('.wr-media-page'));

        if (!viewport || !pages.length) {
            return;
        }

        root.setAttribute('data-wr-media-ready', '1');

        /*
         * Kartu Video memutar file asli di halaman ini. Tidak ada navigasi
         * ke artikel; video dibuat setelah tombol play ditekan agar ringan.
         */
        Array.prototype.slice.call(root.querySelectorAll('[data-wr-video-play]'))
            .forEach(function (trigger) {
                trigger.addEventListener('click', function (event) {
                    event.preventDefault();
                    event.stopPropagation();

                    var source = trigger.getAttribute('data-video-src');
                    var media = trigger.querySelector('.wr-media-card__media');

                    if (!source || !media) {
                        return;
                    }

                    var existingVideo = media.querySelector('.wr-media-card__video');

                    if (existingVideo) {
                        if (existingVideo.paused) {
                            existingVideo.play().catch(function () {
                                /* Controls tetap tersedia bila browser menahan autoplay. */
                            });
                        } else {
                            existingVideo.pause();
                        }

                        return;
                    }

                    var video = document.createElement('video');
                    video.className = 'wr-media-card__video';
                    video.src = source;
                    video.controls = true;
                    video.autoplay = true;
                    video.playsInline = true;
                    video.setAttribute('preload', 'metadata');

                    var poster = trigger.getAttribute('data-video-poster');
                    if (poster) {
                        video.poster = poster;
                    }

                    media.querySelectorAll('img, .wr-media-card__fallback')
                        .forEach(function (element) {
                            element.style.display = 'none';
                        });

                    media.insertBefore(video, media.firstChild);
                    trigger.classList.add('is-playing');

                    var playIcon = trigger.querySelector('.wr-media-card__play');
                    if (playIcon) {
                        playIcon.style.display = 'none';
                    }

                    video.play().catch(function () {
                        /* Browser dapat menunggu interaksi lanjutan; controls tetap tersedia. */
                    });
                });
            });

        var buttons = Array.prototype.slice.call(root.querySelectorAll('[data-media-to]'));
        var prevBtn = root.querySelector('[data-media-prev]');
        var nextBtn = root.querySelector('[data-media-next]');
        var index = 0;
        var total = pages.length;

        function clamp(value) {
            if (value < 0) {
                return 0;
            }
            if (value > total - 1) {
                return total - 1;
            }
            return value;
        }

        function syncControls() {
            pages.forEach(function (page, position) {
                var isActive = position === index;

                page.classList.toggle('is-active', isActive);
                page.setAttribute('aria-hidden', isActive ? 'false' : 'true');
            });

            buttons.forEach(function (button, position) {
                var isActive = position === index;

                button.classList.toggle('is-active', isActive);
                button.setAttribute('aria-selected', isActive ? 'true' : 'false');
                button.setAttribute('tabindex', isActive ? '0' : '-1');
            });

            if (prevBtn) {
                prevBtn.disabled = index === 0;
            }

            if (nextBtn) {
                nextBtn.disabled = index === total - 1;
            }

            root.setAttribute('data-media-index', String(index));
        }

        function goTo(nextIndex) {
            var target = clamp(nextIndex);

            if (target === index) {
                resetDrag();
                return;
            }

            index = target;
            resetDrag();
            syncControls();
        }

        function resetDrag() {
            pages.forEach(function (page) {
                page.style.transform = '';
                page.style.transition = '';
            });
        }

        buttons.forEach(function (button) {
            button.addEventListener('click', function () {
                goTo(parseInt(button.getAttribute('data-media-to'), 10) || 0);
            });
        });

        if (prevBtn) {
            prevBtn.addEventListener('click', function () {
                goTo(index - 1);
            });
        }

        if (nextBtn) {
            nextBtn.addEventListener('click', function () {
                goTo(index + 1);
            });
        }

        /* -------------------------------------------------
         * Geser dengan pointer (mouse / sentuh / pena)
         * ------------------------------------------------- */

        var pointerId = null;
        var startX = 0;
        var startY = 0;
        var deltaX = 0;
        var dragging = false;
        var locked = false;
        var suppressClickUntil = 0;

        viewport.addEventListener('pointerdown', function (event) {
            if (event.pointerType === 'mouse' && event.button !== 0) {
                return;
            }

            var active = pages[index];

            if (!active) {
                return;
            }

            pointerId = event.pointerId;
            startX = event.clientX;
            startY = event.clientY;
            deltaX = 0;
            dragging = true;
            locked = false;

            active.style.transition = 'none';
        });

        viewport.addEventListener('pointermove', function (event) {
            if (!dragging || event.pointerId !== pointerId) {
                return;
            }

            var active = pages[index];

            if (!active) {
                return;
            }

            var moveX = event.clientX - startX;
            var moveY = event.clientY - startY;

            if (!locked) {
                if (Math.abs(moveX) < 4 && Math.abs(moveY) < 4) {
                    return;
                }

                if (Math.abs(moveY) > Math.abs(moveX)) {
                    // Gerakan vertikal: biarkan halaman menggulir.
                    dragging = false;
                    active.style.transition = '';
                    active.style.transform = '';
                    return;
                }

                locked = true;

                if (viewport.setPointerCapture) {
                    try {
                        viewport.setPointerCapture(event.pointerId);
                    } catch (error) {
                        /* abaikan */
                    }
                }
            }

            event.preventDefault();

            var width = viewport.clientWidth || 1;
            var limit = width * DRAG_LIMIT;

            deltaX = Math.max(-limit, Math.min(limit, moveX));

            if ((index === 0 && deltaX > 0) || (index === total - 1 && deltaX < 0)) {
                deltaX *= 0.35;
            }

            active.style.transform = 'translate3d(' + deltaX + 'px, 0, 0)';
        });

        function endDrag(event) {
            if (!dragging || (event && event.pointerId !== pointerId)) {
                return;
            }

            dragging = false;
            pointerId = null;

            if (locked) {
                suppressClickUntil = Date.now() + 400;
            }

            var active = pages[index];

            if (!active) {
                return;
            }

            active.style.transition = '';

            if (locked && Math.abs(deltaX) >= SWIPE_THRESHOLD) {
                if (deltaX < 0) {
                    index = clamp(index + 1);
                } else {
                    index = clamp(index - 1);
                }

                resetDrag();
                syncControls();
                return;
            }

            resetDrag();
        }

        viewport.addEventListener('pointerup', endDrag);
        viewport.addEventListener('pointercancel', endDrag);
        viewport.addEventListener('pointerleave', function (event) {
            if (event.pointerType === 'mouse') {
                endDrag(event);
            }
        });

        // Cegah klik navigasi saat kartu digeser.
        viewport.addEventListener('click', function (event) {
            if (Date.now() < suppressClickUntil) {
                event.preventDefault();
                event.stopPropagation();
            }
        }, true);

        /* -------------------------------------------------
         * Papan ketik (panah kiri / kanan pada tombol pager)
         * ------------------------------------------------- */

        var pagesNav = root.querySelector('.wr-media-pages');

        if (pagesNav) {
            pagesNav.addEventListener('keydown', function (event) {
                if (event.key !== 'ArrowLeft' && event.key !== 'ArrowRight') {
                    return;
                }

                event.preventDefault();
                goTo(event.key === 'ArrowRight' ? index + 1 : index - 1);

                var focused = pagesNav.querySelector('.wr-media-page-btn.is-active');

                if (focused) {
                    focused.focus();
                }
            });
        }

        syncControls();
    }

    function initAll() {
        Array.prototype.slice
            .call(document.querySelectorAll('[data-wr-media-carousel]'))
            .forEach(initCarousel);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initAll);
    } else {
        initAll();
    }
})();
