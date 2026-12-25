/**
 * WartaRadar — Widget live header
 *
 * Mengambil grafik IHSG + cuaca BMKG lewat AJAX, lalu memperbarui
 * tampilan secara berkala. Data di-cache di server (transient), jadi
 * satu permintaan ke sumber dipakai bersama semua pengunjung.
 *
 * Cuaca mengikuti lokasi pengunjung:
 * 1. Koordinat presisi dari browser (bila diizinkan, disimpan di localStorage).
 * 2. Perkiraan lokasi dari IP (dihitung di server).
 * 3. Lokasi bawaan redaksi.
 */
(function () {
    'use strict';

    var root = document.querySelector('[data-wr-live-widgets]');

    if (!root || !window.wrHeaderWidgets || !window.wrHeaderWidgets.ajaxUrl) {
        return;
    }

    var config = window.wrHeaderWidgets;

    var GEO_KEY = 'wrWeatherGeo';
    var GEO_MAX_AGE = 30 * 24 * 60 * 60 * 1000;

    var refs = {
        price: root.querySelector('[data-wr-finance-price]'),
        change: root.querySelector('[data-wr-finance-change]'),
        updated: root.querySelector('[data-wr-finance-updated]'),
        sparkline: root.querySelector('[data-wr-sparkline]'),
        weatherIcon: root.querySelector('[data-wr-weather-icon]'),
        weatherEmoji: root.querySelector('[data-wr-weather-emoji]'),
        weatherTemp: root.querySelector('[data-wr-weather-temp]'),
        weatherDesc: root.querySelector('[data-wr-weather-desc]'),
        weatherLocation: root.querySelector('[data-wr-weather-location]'),
        weatherHumidity: root.querySelector('[data-wr-weather-humidity]'),
        weatherWind: root.querySelector('[data-wr-weather-wind]'),
        geo: root.querySelector('[data-wr-weather-geo]')
    };

    var emojis = {
        1: '☀️',
        2: '⛅',
        3: '☁️',
        4: '🌫️',
        5: '🌫️',
        10: '🌫️',
        45: '🌫️',
        60: '🌧️',
        61: '🌧️',
        63: '🌧️',
        80: '🌦️',
        95: '⛈️',
        97: '⛈️'
    };

    /**
     * Lokasi presisi yang tersimpan (localStorage).
     */
    function readStoredPosition() {
        try {
            var raw = window.localStorage.getItem(GEO_KEY);

            if (!raw) {
                return null;
            }

            var parsed = JSON.parse(raw);

            if (!parsed || typeof parsed.lat !== 'number' || typeof parsed.lon !== 'number') {
                return null;
            }

            if (parsed.ts && Date.now() - parsed.ts > GEO_MAX_AGE) {
                return null;
            }

            return parsed;
        } catch (error) {
            return null;
        }
    }

    var position = readStoredPosition();

    function storePosition(lat, lon) {
        position = { lat: lat, lon: lon, ts: Date.now() };

        try {
            window.localStorage.setItem(GEO_KEY, JSON.stringify(position));
        } catch (error) {
            /* Mode privat / kuota penuh: cukup pakai memori. */
        }
    }

    function number(value, digits) {
        if (typeof value !== 'number' || !isFinite(value)) {
            return '—';
        }

        return value.toLocaleString('id-ID', {
            minimumFractionDigits: digits,
            maximumFractionDigits: digits
        });
    }

    function signed(value, digits) {
        if (typeof value !== 'number' || !isFinite(value)) {
            return '—';
        }

        var sign = value > 0 ? '+' : (value < 0 ? '−' : '');

        return sign + number(Math.abs(value), digits);
    }

    /**
     * Menggambar grafik garis sederhana (SVG) dari deret harga.
     */
    function drawSparkline(points, previous, positive) {
        var svg = refs.sparkline;

        if (!svg) {
            return;
        }

        svg.textContent = '';

        if (!points || points.length < 2) {
            return;
        }

        var width = 160;
        var height = 32;
        var pad = 2;

        var min = Math.min.apply(null, points);
        var max = Math.max.apply(null, points);

        if (previous > 0) {
            min = Math.min(min, previous);
            max = Math.max(max, previous);
        }

        if (max - min < 0.0001) {
            max = min + 1;
        }

        function x(index) {
            return pad + (index / (points.length - 1)) * (width - pad * 2);
        }

        function y(value) {
            return height - pad - ((value - min) / (max - min)) * (height - pad * 2);
        }

        var coords = points.map(function (value, index) {
            return x(index).toFixed(1) + ',' + y(value).toFixed(1);
        });

        var color = positive ? '#0a7d33' : '#c62828';
        var fill = positive ? 'rgba(10,125,51,.12)' : 'rgba(198,40,40,.12)';
        var ns = 'http://www.w3.org/2000/svg';

        // Garis putus-putus harga penutupan sebelumnya.
        if (previous > 0 && previous >= min && previous <= max) {
            var baseline = document.createElementNS(ns, 'line');

            baseline.setAttribute('x1', pad);
            baseline.setAttribute('x2', width - pad);
            baseline.setAttribute('y1', y(previous).toFixed(1));
            baseline.setAttribute('y2', y(previous).toFixed(1));
            baseline.setAttribute('stroke', '#b9c4ce');
            baseline.setAttribute('stroke-width', '1');
            baseline.setAttribute('stroke-dasharray', '3 3');

            svg.appendChild(baseline);
        }

        var area = document.createElementNS(ns, 'polygon');

        area.setAttribute(
            'points',
            coords.join(' ')
                + ' ' + (width - pad) + ',' + (height - pad)
                + ' ' + pad + ',' + (height - pad)
        );
        area.setAttribute('fill', fill);

        svg.appendChild(area);

        var line = document.createElementNS(ns, 'polyline');

        line.setAttribute('points', coords.join(' '));
        line.setAttribute('fill', 'none');
        line.setAttribute('stroke', color);
        line.setAttribute('stroke-width', '2');
        line.setAttribute('stroke-linejoin', 'round');
        line.setAttribute('stroke-linecap', 'round');
        line.setAttribute('vector-effect', 'non-scaling-stroke');

        svg.appendChild(line);
    }

    function renderMarket(market) {
        if (!market || market.error) {
            if (refs.change) {
                refs.change.textContent = 'Data bursa tidak tersedia';
                refs.change.classList.remove('is-up', 'is-down');
            }

            if (refs.updated) {
                refs.updated.textContent = 'Coba lagi nanti';
            }

            return;
        }

        var up = market.change >= 0;

        if (refs.price) {
            refs.price.textContent = number(market.price, 2);
        }

        if (refs.change) {
            refs.change.textContent = signed(market.change, 2)
                + ' (' + signed(market.change_pct, 2) + '%)';
            refs.change.classList.toggle('is-up', up);
            refs.change.classList.toggle('is-down', !up);
        }

        if (refs.updated) {
            refs.updated.textContent = 'Diperbarui ' + (market.updated_label || '—') + ' WIB';
        }

        drawSparkline(market.points, market.previous, up);
    }

    function syncGeoButton(source) {
        if (!refs.geo) {
            return;
        }

        if (source === 'gps') {
            refs.geo.classList.add('is-active');
            refs.geo.title = 'Cuaca mengikuti lokasi presisi perangkat Anda';
            refs.geo.setAttribute('aria-label', 'Cuaca mengikuti lokasi presisi perangkat Anda');
        } else {
            refs.geo.classList.remove('is-active');
            refs.geo.title = 'Gunakan lokasi presisi (GPS browser)';
            refs.geo.setAttribute('aria-label', 'Gunakan lokasi presisi');
        }
    }

    function renderWeather(weather) {
        if (!weather || weather.error) {
            if (refs.weatherDesc) {
                refs.weatherDesc.textContent = 'Cuaca tidak tersedia';
            }

            return;
        }

        if (refs.weatherTemp) {
            refs.weatherTemp.textContent = weather.temperature === null
                ? '—'
                : String(weather.temperature);
        }

        if (refs.weatherDesc) {
            refs.weatherDesc.textContent = weather.desc || '—';
        }

        if (refs.weatherLocation) {
            refs.weatherLocation.textContent = weather.location_short
                || weather.location
                || 'Subang, Jawa Barat';

            refs.weatherLocation.title = (weather.location || '')
                + (weather.location_note ? ' — ' + weather.location_note : '');
        }

        if (refs.weatherHumidity) {
            refs.weatherHumidity.textContent = weather.humidity === null
                ? '—'
                : weather.humidity + '%';
        }

        if (refs.weatherWind) {
            refs.weatherWind.textContent = weather.wind === null
                ? '—'
                : number(weather.wind, 0) + ' km/jam'
                    + (weather.wind_dir ? ' ' + weather.wind_dir : '');
        }

        if (refs.weatherEmoji) {
            refs.weatherEmoji.textContent = emojis[weather.weather_code] || '⛅';
        }

        if (refs.weatherIcon && weather.icon) {
            refs.weatherIcon.onload = function () {
                refs.weatherIcon.hidden = false;

                if (refs.weatherEmoji) {
                    refs.weatherEmoji.hidden = true;
                }
            };

            refs.weatherIcon.onerror = function () {
                refs.weatherIcon.hidden = true;

                if (refs.weatherEmoji) {
                    refs.weatherEmoji.hidden = false;
                }
            };

            refs.weatherIcon.src = weather.icon;
            refs.weatherIcon.alt = weather.desc || 'Cuaca';
        }

        syncGeoButton(weather.location_source);
    }

    var loading = false;
    var hasData = false;

    function load() {
        if (loading) {
            return Promise.resolve();
        }

        loading = true;

        var url = config.ajaxUrl
            + (config.ajaxUrl.indexOf('?') > -1 ? '&' : '?')
            + 'action=wartaradar_header_widgets';

        if (position) {
            url += '&lat=' + encodeURIComponent(position.lat)
                + '&lon=' + encodeURIComponent(position.lon);
        }

        return fetch(url, {
            credentials: 'same-origin',
            cache: 'no-store'
        })
            .then(function (response) {
                return response.json();
            })
            .then(function (payload) {
                if (!payload || !payload.success || !payload.data) {
                    return;
                }

                hasData = true;

                renderMarket(payload.data.market);
                renderWeather(payload.data.weather);
            })
            .catch(function () {
                if (hasData) {
                    /* Data terakhir tetap tampil sampai percobaan berikutnya. */
                    return;
                }

                if (refs.change) {
                    refs.change.textContent = 'Gagal memuat data bursa';
                }

                if (refs.weatherDesc) {
                    refs.weatherDesc.textContent = 'Gagal memuat cuaca';
                }
            })
            .then(function () {
                loading = false;
            });
    }

    function getPosition() {
        return new Promise(function (resolve, reject) {
            if (!navigator.geolocation) {
                reject({ code: 0 });
                return;
            }

            navigator.geolocation.getCurrentPosition(resolve, reject, {
                enableHighAccuracy: false,
                timeout: 8000,
                maximumAge: 10 * 60 * 1000
            });
        });
    }

    function bindGeoButton() {
        if (!refs.geo) {
            return;
        }

        refs.geo.addEventListener('click', function () {
            if (refs.geo.disabled) {
                return;
            }

            refs.geo.disabled = true;
            refs.geo.classList.add('is-busy');

            getPosition()
                .then(function (result) {
                    storePosition(result.coords.latitude, result.coords.longitude);

                    return load();
                })
                .catch(function (error) {
                    var hadStored = !!position;

                    if (error && error.code === 1) {
                        position = null;

                        try {
                            window.localStorage.removeItem(GEO_KEY);
                        } catch (ignore) {
                            /* abaikan */
                        }

                        refs.geo.title = 'Izin lokasi ditolak. Cuaca memakai perkiraan lokasi jaringan.';

                        /* Kembali ke cuaca berbasis IP/lokasi bawaan. */
                        if (hadStored) {
                            return load();
                        }
                    } else {
                        refs.geo.title = 'Lokasi belum bisa dibaca. Coba lagi.';
                    }
                })
                .then(function () {
                    refs.geo.disabled = false;
                    refs.geo.classList.remove('is-busy');
                });
        });
    }

    /**
     * Bila izin lokasi sudah pernah diberikan, perbarui koordinat
     * tanpa menunggu pengunjung menekan tombol.
     */
    function refinePosition() {
        if (!navigator.geolocation || !navigator.permissions || !navigator.permissions.query) {
            return;
        }

        navigator.permissions.query({ name: 'geolocation' })
            .then(function (status) {
                if (status.state !== 'granted') {
                    return;
                }

                getPosition()
                    .then(function (result) {
                        var lat = result.coords.latitude;
                        var lon = result.coords.longitude;

                        var moved = !position
                            || Math.abs(position.lat - lat) > 0.02
                            || Math.abs(position.lon - lon) > 0.02;

                        storePosition(lat, lon);

                        if (moved) {
                            load();
                        }
                    })
                    .catch(function () {
                        /* Diamkan: lokasi IP/bawaan tetap dipakai. */
                    });
            })
            .catch(function () {
                /* Browser lama / izin tidak bisa ditanyakan. */
            });
    }

    function init() {
        bindGeoButton();
        load();
        refinePosition();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }

    window.setInterval(function () {
        if (!document.hidden) {
            load();
        }
    }, Math.max(30000, config.refresh || 60000));

    document.addEventListener('visibilitychange', function () {
        if (!document.hidden) {
            load();
        }
    });
})();
