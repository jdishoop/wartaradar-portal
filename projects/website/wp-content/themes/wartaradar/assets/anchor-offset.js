/**
 * Anchor offset — WartaRadar
 *
 * Navbar utama bersifat fixed (tinggi ~95px). Saat halaman dibuka dengan
 * alamat ber-anchor (mis. /#podcast), browser menggulir terlalu ke atas
 * sehingga judul section tertutup navbar. Tema juga memakai
 * `scroll-behavior: smooth`, yang membuat koreksi posisi jadi melayang.
 *
 * Skrip ini:
 * 1. Menggulir ke section tujuan dengan jarak aman dari navbar (instan).
 * 2. Menjaga posisi tersebut sebentar, karena gambar / iklan / slider yang
 *    dimuat belakangan membuat tata letak bergeser.
 * 3. Mematikan pemulihan posisi scroll otomatis browser, yang kalau tidak
 *    dimatikan akan menimpa posisi anchor setelah halaman selesai dimuat.
 * 4. Berhenti begitu pengguna menggulir sendiri.
 */
(function () {
    'use strict';

    var OFFSET = 96;
    var TICK_MS = 250;
    var MAX_TICKS = 16; // ~4 detik

    var userScrolled = false;
    var ticks = 0;
    var timer = null;
    var root = document.documentElement;

    function getTarget() {
        if (!window.location.hash || window.location.hash.length < 2) {
            return null;
        }

        var id = window.location.hash.slice(1);

        try {
            id = decodeURIComponent(id);
        } catch (error) {
            return null;
        }

        return document.getElementById(id);
    }

    function stop() {
        if (timer) {
            window.clearInterval(timer);
            timer = null;
        }
    }

    /*
     * Gulir instan: matikan sementara `scroll-behavior: smooth` agar
     * posisi langsung tepat, tanpa animasi yang bisa meleset.
     */
    function scrollInstant(top) {
        var previous = root.style.scrollBehavior;

        root.style.scrollBehavior = 'auto';
        window.scrollTo(0, Math.max(top, 0));
        root.style.scrollBehavior = previous;
    }

    function align(instant) {
        var target = getTarget();

        if (!target) {
            return false;
        }

        var top = target.getBoundingClientRect().top + window.pageYOffset - OFFSET;

        if (instant) {
            scrollInstant(top);
        } else {
            window.scrollTo({ top: Math.max(top, 0), behavior: 'smooth' });
        }

        return true;
    }

    function settle() {
        if (userScrolled) {
            stop();
            return;
        }

        ticks++;

        if (ticks > MAX_TICKS || !getTarget()) {
            stop();
            return;
        }

        var distance = getTarget().getBoundingClientRect().top - OFFSET;

        if (Math.abs(distance) > 2) {
            align(true);
        }
    }

    function startSettle() {
        stop();
        ticks = 0;
        timer = window.setInterval(settle, TICK_MS);
    }

    function markUserScroll() {
        userScrolled = true;
        stop();
    }

    ['wheel', 'touchstart', 'keydown'].forEach(function (eventName) {
        window.addEventListener(eventName, markUserScroll, { passive: true });
    });

    document.addEventListener('mousedown', function (event) {
        // Klik pada tautan anchor bukan berarti pengguna menggulir.
        if (event.target && event.target.closest && event.target.closest('a[href*="#"]')) {
            return;
        }

        markUserScroll();
    });

    /*
     * Browser memulihkan posisi scroll lama setelah halaman dimuat, dan itu
     * menimpa posisi anchor. Nonaktifkan bila halaman dibuka dengan anchor.
     */
    if (window.location.hash && 'scrollRestoration' in window.history) {
        window.history.scrollRestoration = 'manual';
    }

    window.addEventListener('load', function () {
        if (!align(true)) {
            return;
        }

        startSettle();
    });

    window.addEventListener('hashchange', function () {
        userScrolled = false;
        ticks = 0;

        if (align(false)) {
            // Beri waktu animasi smooth selesai sebelum koreksi halus.
            window.setTimeout(function () {
                if (!userScrolled) {
                    startSettle();
                }
            }, 600);
        }
    });
})();
