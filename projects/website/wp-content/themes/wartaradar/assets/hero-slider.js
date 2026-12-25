/**
 * WartaRadar — Headline Slider
 * Slide otomatis untuk 5 berita utama (1 headline + 4 sorotan redaksi).
 *
 * Markup yang dibutuhkan:
 * [data-wr-slider]  -> wadah
 *   .wr-slide       -> setiap slide (minimal 2)
 *   [data-slide-to] -> dot navigasi
 *   [data-slider-prev] / [data-slider-next]
 *   [data-slider-progress] -> indikator durasi
 */
(function () {
    'use strict';

    var SWIPE_THRESHOLD = 45;

    function initSlider(root) {
        if (!root || root.getAttribute('data-wr-slider-ready') === '1') {
            return;
        }

        var slides = Array.prototype.slice.call(root.querySelectorAll('.wr-slide'));
        if (!slides.length) {
            return;
        }

        root.setAttribute('data-wr-slider-ready', '1');

        var dots = Array.prototype.slice.call(root.querySelectorAll('[data-slide-to]'));
        var prevBtn = root.querySelector('[data-slider-prev]');
        var nextBtn = root.querySelector('[data-slider-next]');
        var progress = root.querySelector('[data-slider-progress]');

        var interval = parseInt(root.getAttribute('data-interval'), 10);
        if (!interval || interval < 1500) {
            interval = 6000;
        }

        var pauseOnHover = root.getAttribute('data-pause-hover') === 'true';
        var reduceMotion = window.matchMedia &&
            window.matchMedia('(prefers-reduced-motion: reduce)').matches;

        var index = 0;
        var timer = null;
        var paused = false;
        var isSingle = slides.length < 2;

        root.style.setProperty('--wr-slider-duration', interval + 'ms');

        function render(target) {
            index = ((target % slides.length) + slides.length) % slides.length;

            slides.forEach(function (slide, i) {
                var active = i === index;

                slide.classList.toggle('is-active', active);
                slide.setAttribute('aria-hidden', active ? 'false' : 'true');
            });

            dots.forEach(function (dot, i) {
                var active = i === index;

                dot.classList.toggle('is-active', active);
                dot.setAttribute('aria-selected', active ? 'true' : 'false');
                dot.setAttribute('tabindex', active ? '0' : '-1');
            });

            armProgress();
        }

        function armProgress() {
            if (!progress || reduceMotion || isSingle) {
                return;
            }

            root.classList.remove('is-playing');
            // Paksa reflow agar animasi progress dimulai dari awal.
            void progress.offsetWidth;
            root.classList.add('is-playing');
        }

        function stopTimer() {
            if (timer) {
                window.clearInterval(timer);
                timer = null;
            }
        }

        function startTimer() {
            stopTimer();

            if (isSingle || paused) {
                return;
            }

            timer = window.setInterval(function () {
                render(index + 1);
            }, interval);
        }

        function goTo(target) {
            if (isSingle) {
                return;
            }

            render(target);
            startTimer();
        }

        function next() {
            goTo(index + 1);
        }

        function previous() {
            goTo(index - 1);
        }

        function pause() {
            paused = true;
            stopTimer();
            root.classList.add('is-paused');
            root.classList.remove('is-playing');
        }

        function resume() {
            if (!paused) {
                return;
            }

            paused = false;
            root.classList.remove('is-paused');
            armProgress();
            startTimer();
        }

        if (prevBtn) {
            prevBtn.addEventListener('click', function (event) {
                event.preventDefault();
                previous();
            });
        }

        if (nextBtn) {
            nextBtn.addEventListener('click', function (event) {
                event.preventDefault();
                next();
            });
        }

        dots.forEach(function (dot) {
            dot.addEventListener('click', function (event) {
                event.preventDefault();

                var target = parseInt(dot.getAttribute('data-slide-to'), 10);
                if (!isNaN(target)) {
                    goTo(target);
                }
            });
        });

        if (pauseOnHover && !isSingle) {
            root.addEventListener('mouseenter', pause);
            root.addEventListener('mouseleave', resume);
            root.addEventListener('focusin', pause);
            root.addEventListener('focusout', function (event) {
                if (!root.contains(event.relatedTarget)) {
                    resume();
                }
            });
        }

        root.addEventListener('keydown', function (event) {
            if (event.key === 'ArrowLeft') {
                event.preventDefault();
                previous();
            } else if (event.key === 'ArrowRight') {
                event.preventDefault();
                next();
            }
        });

        var touchStartX = null;

        root.addEventListener(
            'touchstart',
            function (event) {
                if (event.touches.length !== 1) {
                    return;
                }

                touchStartX = event.touches[0].clientX;
            },
            { passive: true }
        );

        root.addEventListener(
            'touchend',
            function (event) {
                if (touchStartX === null || !event.changedTouches.length) {
                    touchStartX = null;
                    return;
                }

                var delta = event.changedTouches[0].clientX - touchStartX;
                touchStartX = null;

                if (Math.abs(delta) < SWIPE_THRESHOLD) {
                    return;
                }

                if (delta < 0) {
                    next();
                } else {
                    previous();
                }
            },
            { passive: true }
        );

        document.addEventListener('visibilitychange', function () {
            if (document.hidden) {
                stopTimer();
            } else if (!paused) {
                armProgress();
                startTimer();
            }
        });

        render(0);

        if (!isSingle) {
            startTimer();
        }
    }

    function initAll() {
        var sliders = document.querySelectorAll('[data-wr-slider]');

        Array.prototype.forEach.call(sliders, initSlider);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initAll);
    } else {
        initAll();
    }
})();
