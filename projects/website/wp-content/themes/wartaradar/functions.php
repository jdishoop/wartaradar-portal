<?php
/**
 * WartaRadar
 * Theme Functions
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}


/* =========================================================
 * THEME SETUP
 * ========================================================= */

function wartaradar_setup() {

    add_theme_support( 'title-tag' );

    add_theme_support( 'post-thumbnails' );

    add_theme_support(
        'custom-logo',
        array(
            'height'      => 80,
            'width'       => 300,
            'flex-height' => true,
            'flex-width'  => true,
        )
    );

    add_theme_support(
        'html5',
        array(
            'search-form',
            'comment-form',
            'comment-list',
            'gallery',
            'caption',
            'style',
            'script',
        )
    );

    register_nav_menus(
        array(
            'primary' => 'Menu Utama',
            'footer'  => 'Menu Footer',
        )
    );
}

add_action(
    'after_setup_theme',
    'wartaradar_setup'
);


/* =========================================================
 * SHORTLINK & PRATINJAU BAGIKAN
 * ========================================================= */

require_once get_theme_file_path( 'includes/share.php' );

/* =========================================================
 * LOAD STYLE
 * ========================================================= */

function wartaradar_enqueue_assets() {

    $style_file = get_stylesheet_directory() . '/style.css';

    wp_enqueue_style(
        'wartaradar-style',
        get_stylesheet_uri(),
        array(),
        file_exists( $style_file )
            ? filemtime( $style_file )
            : '1.0.0'
    );

    // Pro Upgrades CSS (10 Fitur Gratis)
    $pro_css_path = get_theme_file_path( 'style_pro_upgrades.css' );
    if ( file_exists( $pro_css_path ) ) {
        wp_enqueue_style(
            'wartaradar-pro-upgrades',
            get_theme_file_uri( 'style_pro_upgrades.css' ),
            array( 'wartaradar-style' ),
            filemtime( $pro_css_path )
        );
    }

    // Widget live header: grafik IHSG + cuaca BMKG (dimuat di semua halaman).
    $live_widgets_js = get_theme_file_path( 'assets/header-widgets.js' );

    if ( file_exists( $live_widgets_js ) ) {

        wp_enqueue_script(
            'wartaradar-header-widgets',
            get_theme_file_uri( 'assets/header-widgets.js' ),
            array(),
            filemtime( $live_widgets_js ),
            true
        );

        wp_localize_script(
            'wartaradar-header-widgets',
            'wrHeaderWidgets',
            array(
                'ajaxUrl' => admin_url( 'admin-ajax.php' ),
                'refresh' => 60000,
            )
        );
    }

    // Headline Slider (1 berita utama + 4 sorotan redaksi) — hanya di homepage.
    if ( is_front_page() ) {

        // Utilitas layout homepage (markup memakai kelas Tailwind).
        $utils_css = get_theme_file_path( 'assets/front-page-utils.css' );

        if ( file_exists( $utils_css ) ) {
            wp_enqueue_style(
                'wartaradar-front-page-utils',
                get_theme_file_uri( 'assets/front-page-utils.css' ),
                array( 'wartaradar-style' ),
                filemtime( $utils_css )
            );
        }

        $slider_css = get_theme_file_path( 'assets/hero-slider.css' );

        if ( file_exists( $slider_css ) ) {
            wp_enqueue_style(
                'wartaradar-hero-slider',
                get_theme_file_uri( 'assets/hero-slider.css' ),
                array( 'wartaradar-style' ),
                filemtime( $slider_css )
            );
        }

        $slider_js = get_theme_file_path( 'assets/hero-slider.js' );

        if ( file_exists( $slider_js ) ) {
            wp_enqueue_script(
                'wartaradar-hero-slider',
                get_theme_file_uri( 'assets/hero-slider.js' ),
                array(),
                filemtime( $slider_js ),
                true
            );
        }

        // Karosel Foto & Video (6 kartu per halaman).
        $media_js = get_theme_file_path( 'assets/media-carousel.js' );

        if ( file_exists( $media_js ) ) {
            wp_enqueue_script(
                'wartaradar-media-carousel',
                get_theme_file_uri( 'assets/media-carousel.js' ),
                array(),
                filemtime( $media_js ),
                true
            );
        }

        /*
         * Offset anchor: menu "Podcast" mengarah ke /#podcast, jadi gulir
         * otomatis harus berhenti di bawah navbar sticky.
         */
        $anchor_js = get_theme_file_path( 'assets/anchor-offset.js' );

        if ( file_exists( $anchor_js ) ) {
            wp_enqueue_script(
                'wartaradar-anchor-offset',
                get_theme_file_uri( 'assets/anchor-offset.js' ),
                array(),
                filemtime( $anchor_js ),
                true
            );
        }
    }
}

add_action(
    'wp_enqueue_scripts',
    'wartaradar_enqueue_assets'
);


/* =========================================================
 * PODCAST MEDIA
 * ========================================================= */

/**
 * Mengambil embed video dari konten episode podcast.
 *
 * Mendukung tautan YouTube/Vimeo yang ditulis di editor. Bila episode
 * hanya punya audio, fungsi ini tidak dipakai (audio diprioritaskan).
 *
 * @param int|WP_Post $post Post podcast.
 * @return string HTML embed siap tampil, atau string kosong.
 */
function wartaradar_get_podcast_video_embed( $post ) {

    $post = get_post( $post );

    if ( ! $post || empty( $post->post_content ) ) {
        return '';
    }

    $pattern = '#https?://(?:www\.)?(?:youtube\.com|youtu\.be|vimeo\.com)[^\s"\'<>]+#i';

    if ( ! preg_match( $pattern, $post->post_content, $matches ) ) {
        return '';
    }

    $embed = wp_oembed_get( $matches[0] );

    return $embed ? $embed : '';
}

/**
 * Mengambil URL file video yang dirilis di dalam artikel.
 *
 * Mendukung blok/video HTML5, shortcode wr_player, attachment video
 * yang menjadi child artikel, dan URL file video langsung di konten.
 *
 * @param int|WP_Post $post Post artikel.
 * @return string URL video langsung atau string kosong.
 */
function wartaradar_get_article_video_url( $post ) {
    $post = get_post( $post );

    if ( ! $post ) {
        return '';
    }

    $content = (string) $post->post_content;
    $url     = '';

    if ( preg_match( '/<video\b[^>]*\bsrc=["\']([^"\']+)["\']/i', $content, $matches ) ) {
        $url = $matches[1];
    } elseif ( preg_match( '/<source\b[^>]*\bsrc=["\']([^"\']+)["\']/i', $content, $matches ) ) {
        $url = $matches[1];
    } elseif ( preg_match( '/\[wr_player\b[^\]]*\bsrc=["\']?([^"\'\s\]]+)/i', $content, $matches ) ) {
        $url = $matches[1];
    } elseif ( preg_match( '#https?://[^\s"\'<>]+\.(?:mp4|webm|ogg|ogv|m4v)(?:\?[^\s"\'<>]*)?#i', $content, $matches ) ) {
        $url = $matches[0];
    }

    if ( '' !== trim( $url ) ) {
        return esc_url_raw( html_entity_decode( $url, ENT_QUOTES, get_bloginfo( 'charset' ) ) );
    }

    $attachments = get_children(
        array(
            'post_parent'    => $post->ID,
            'post_type'      => 'attachment',
            'post_mime_type' => 'video',
            'post_status'    => 'inherit',
            'numberposts'    => 1,
            'orderby'        => 'menu_order ID',
            'order'          => 'ASC',
        )
    );

    if ( ! empty( $attachments ) ) {
        $attachment = reset( $attachments );
        $attachment_url = wp_get_attachment_url( $attachment->ID );

        if ( $attachment_url ) {
            return esc_url_raw( $attachment_url );
        }
    }

    return '';
}


/* =========================================================
 * AD SLOT (SEMUA PLACEMENT)
 * ========================================================= */

/**
 * Menampilkan satu slot iklan untuk posisi Placement apa pun.
 *
 * Bila posisi tersebut belum punya iklan aktif, slot tidak dirender sama sekali
 * (tidak ada ruang kosong di halaman). Kirim argumen 'placeholder' => true
 * bila ingin menampilkan kotak "Slot Iklan" untuk keperluan pratinjau.
 * Ukuran slot mengikuti konfigurasi ukuran Placement di plugin Manajemen Iklan.
 *
 * @param string $position    Posisi placement (mis. 'header', 'sidebar', 'foto').
 * @param string $extra_class Class CSS tambahan.
 * @param array  $args        Opsi: 'placeholder' (bool), 'size' (string).
 */
function wartaradar_render_ad_slot( $position, $extra_class = '', $args = array() ) {

    $position = sanitize_key( $position );

    if ( '' === $position ) {
        return;
    }

    $args = wp_parse_args(
        $args,
        array(
            'placeholder' => false,
            'size'        => '',
        )
    );

    $ad_html = '';

    if ( function_exists( 'wrmi_render_placement' ) ) {

        ob_start();
        wrmi_render_placement( $position );
        $ad_html = trim( (string) ob_get_clean() );
    }

    // Ukuran slot dari konfigurasi Placement.
    $size_config = array(
        'default_width'  => 728,
        'default_height' => 90,
    );

    if ( function_exists( 'wrmi_get_placement_size_config' ) ) {
        $size_config = wrmi_get_placement_size_config( $position );
    }

    $default_width  = absint( $size_config['default_width'] );
    $default_height = absint( $size_config['default_height'] );

    $size_text = '' !== $args['size']
        ? $args['size']
        : sprintf( '%d × %d px', $default_width, $default_height );

    // Placeholder tidak perlu setinggi sidebar 250px untuk banner biasa.
    $slot_height = (int) min( max( $default_height, 60 ), 250 );

    if ( '' === $ad_html && empty( $args['placeholder'] ) ) {
        return;
    }

    $classes = 'wr-ad-slot wr-ad-slot--' . $position;

    if ( '' !== $extra_class ) {
        $classes .= ' ' . $extra_class;
    }
    ?>

    <div
        class="<?php echo esc_attr( $classes ); ?>"
        data-slot="<?php echo esc_attr( $position ); ?>"
        style="--wr-ad-slot-height:<?php echo esc_attr( $slot_height ); ?>px;"
    >

        <?php if ( '' !== $ad_html ) : ?>

            <div class="wr-ad-slot__media">
                <?php echo $ad_html; ?>
            </div>

        <?php else : ?>

            <div class="wr-ad-slot__placeholder" aria-label="Slot iklan tersedia">
                <svg class="wr-ad-slot__icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                    <rect x="3" y="5" width="18" height="14" rx="2"></rect>
                    <path stroke-linecap="round" d="M7 15l3-3 2.5 2.5L16 11l3 3"></path>
                    <circle cx="8.5" cy="9.5" r="1.2"></circle>
                </svg>
                <span class="wr-ad-slot__title">Slot Iklan</span>
                <span class="wr-ad-slot__size"><?php echo esc_html( $size_text ); ?></span>
                <span class="wr-ad-slot__note">Tersedia</span>
            </div>

        <?php endif; ?>

    </div>

    <?php
}


/* =========================================================
 * ANTI DUPLIKAT IKLAN HEADER (PLUGIN ARTICLE LAYOUT)
 * ========================================================= */

/**
 * Tema sudah menampilkan iklan Header di atas logo.
 *
 * Plugin `warta-radar-article-layout` juga menyuntikkan iklan Header lewat
 * REST `warta-radar/v1/homepage-ads`, sehingga iklan yang sama muncul dua
 * kali (yang kedua di bawah navigasi/breaking news). Filter ini membuang
 * entri `header` supaya hanya iklan dari tema yang tampil.
 *
 * @param WP_REST_Response $response Respons REST.
 * @param array            $handler  Handler yang dipanggil.
 * @param WP_REST_Request  $request  Permintaan REST.
 * @return WP_REST_Response
 */
function wartaradar_filter_duplicate_header_ad( $response, $handler, $request ) {

    if ( ! $response instanceof WP_REST_Response ) {
        return $response;
    }

    if ( '/warta-radar/v1/homepage-ads' !== $request->get_route() ) {
        return $response;
    }

    $data = $response->get_data();

    if ( is_array( $data ) && isset( $data['header'] ) ) {
        unset( $data['header'] );
        $response->set_data( $data );
    }

    return $response;
}

add_filter( 'rest_request_after_callbacks', 'wartaradar_filter_duplicate_header_ad', 10, 3 );


/* =========================================================
 * WIDGET LIVE HEADER: BURSA SAHAM & CUACA BMKG
 * ========================================================= */

/**
 * Mengambil JSON dari layanan eksternal dengan cache transient.
 *
 * Kegagalan disimpan sebentar (2 menit) supaya server tidak terus
 * memanggil layanan sumber saat sedang bermasalah.
 *
 * @param string $url       URL sumber.
 * @param string $cache_key Nama transient.
 * @param int    $ttl       Masa simpan data sukses (detik).
 * @return array|null
 */
function wartaradar_fetch_json_cached( $url, $cache_key, $ttl ) {

    $cached = get_transient( $cache_key );

    if ( is_array( $cached ) ) {
        return isset( $cached['__error'] ) ? null : $cached;
    }

    $response = wp_remote_get(
        $url,
        array(
            'timeout'     => 8,
            'redirection' => 3,
            'headers'     => array(
                'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0 Safari/537.36',
                'Accept'     => 'application/json,text/plain,*/*',
            ),
        )
    );

    if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {

        set_transient( $cache_key, array( '__error' => true ), 120 );

        return null;
    }

    $data = json_decode( (string) wp_remote_retrieve_body( $response ), true );

    if ( ! is_array( $data ) ) {

        set_transient( $cache_key, array( '__error' => true ), 120 );

        return null;
    }

    set_transient( $cache_key, $data, max( 30, (int) $ttl ) );

    return $data;
}


/**
 * Snapshot IHSG: harga terakhir, perubahan, dan titik grafik intraday.
 *
 * Sumber: Yahoo Finance. Simbol dapat diganti lewat filter
 * `wartaradar_market_symbol` (mis. `^JKLQ45` untuk LQ45).
 *
 * @return array
 */
function wartaradar_get_market_snapshot() {

    $symbol = apply_filters( 'wartaradar_market_symbol', '^JKSE' );
    $symbol = is_string( $symbol ) && '' !== trim( $symbol )
        ? trim( $symbol )
        : '^JKSE';

    $ttl = (int) apply_filters( 'wartaradar_market_cache_ttl', 60 );

    $data = null;

    foreach ( array( 'https://query1.finance.yahoo.com', 'https://query2.finance.yahoo.com' ) as $host ) {

        $data = wartaradar_fetch_json_cached(
            $host . '/v8/finance/chart/' . rawurlencode( $symbol ) . '?interval=5m&range=1d',
            'wartaradar_market_' . md5( $host . '|' . $symbol ),
            $ttl
        );

        if ( ! empty( $data['chart']['result'][0] ) ) {
            break;
        }

        $data = null;
    }

    if ( empty( $data['chart']['result'][0] ) ) {
        return array( 'error' => true );
    }

    $result = $data['chart']['result'][0];
    $meta   = isset( $result['meta'] ) && is_array( $result['meta'] )
        ? $result['meta']
        : array();

    $price = isset( $meta['regularMarketPrice'] )
        ? (float) $meta['regularMarketPrice']
        : 0.0;

    $previous = 0.0;

    foreach ( array( 'chartPreviousClose', 'previousClose' ) as $key ) {

        if ( isset( $meta[ $key ] ) && (float) $meta[ $key ] > 0 ) {
            $previous = (float) $meta[ $key ];
            break;
        }
    }

    if ( $price <= 0 ) {
        return array( 'error' => true );
    }

    $points = array();

    if ( ! empty( $result['timestamp'] ) && ! empty( $result['indicators']['quote'][0]['close'] ) ) {

        $closes = (array) $result['indicators']['quote'][0]['close'];

        foreach ( (array) $result['timestamp'] as $index => $stamp ) {

            $value = isset( $closes[ $index ] ) ? $closes[ $index ] : null;

            if ( is_numeric( $value ) && (float) $value > 0 ) {
                $points[] = round( (float) $value, 2 );
            }
        }
    }

    // Ringkas grafik jadi maksimal 60 titik agar payload tetap kecil.
    if ( count( $points ) > 60 ) {

        $last  = count( $points ) - 1;
        $step  = $last / 59;
        $moves = array();

        for ( $i = 0; $i < 60; $i++ ) {
            $moves[] = $points[ (int) round( $i * $step ) ];
        }

        $points = $moves;
    }

    if ( empty( $points ) ) {
        $points = array( $price );
    }

    $change     = $previous > 0 ? $price - $previous : 0.0;
    $change_pct = $previous > 0 ? ( $change / $previous ) * 100 : 0.0;
    $timestamp  = ! empty( $meta['regularMarketTime'] )
        ? (int) $meta['regularMarketTime']
        : time();

    return array(
        'error'         => false,
        'symbol'        => isset( $meta['symbol'] ) ? (string) $meta['symbol'] : $symbol,
        'name'          => 'IHSG',
        'price'         => round( $price, 2 ),
        'previous'      => round( $previous, 2 ),
        'change'        => round( $change, 2 ),
        'change_pct'    => round( $change_pct, 2 ),
        'points'        => $points,
        'currency'      => isset( $meta['currency'] ) ? (string) $meta['currency'] : 'IDR',
        'exchange'      => isset( $meta['exchangeName'] ) ? (string) $meta['exchangeName'] : 'JKT',
        'updated'       => $timestamp,
        'updated_label' => wp_date( 'H:i', $timestamp ),
    );
}


/**
 * Kode wilayah adm4 bawaan (cadangan bila lokasi pengunjung tak diketahui).
 *
 * Default: Desa Parung, Kecamatan Subang, Jawa Barat.
 *
 * @return string
 */
function wartaradar_default_weather_adm4() {

    $adm4 = apply_filters( 'wartaradar_bmkg_adm4', '32.13.03.1001' );

    return is_string( $adm4 ) && preg_match( '/^\d{2}\.\d{2}\.\d{2}\.\d{4}$/', $adm4 )
        ? $adm4
        : '32.13.03.1001';
}


/**
 * Dataset titik pusat kecamatan: [ adm4, lat, lon ].
 *
 * Dimuat sekali per request (static cache) dan berasal dari data kode
 * wilayah resmi + koordinat BMKG (lihat includes/bmkg-locations.json).
 *
 * @return array
 */
function wartaradar_bmkg_locations() {

    static $locations = null;

    if ( null !== $locations ) {
        return $locations;
    }

    $locations = array();
    $file      = get_theme_file_path( 'includes/bmkg-locations.json' );

    if ( ! file_exists( $file ) ) {
        return $locations;
    }

    $data = json_decode( (string) file_get_contents( $file ), true );

    if ( is_array( $data ) ) {
        $locations = $data;
    }

    return $locations;
}


/**
 * Mencari kode adm4 terdekat dari sebuah koordinat.
 *
 * Perbandingan memakai jarak kuadrat dengan koreksi cos(lat) supaya
 * akurat untuk Indonesia. Cukup untuk memilih kecamatan, bukan
 * perhitungan geodesi presisi.
 *
 * @param float $lat Lintang.
 * @param float $lon Bujur.
 * @return string Kode adm4, atau string kosong bila di luar jangkauan.
 */
function wartaradar_nearest_adm4( $lat, $lon ) {

    if ( ! is_numeric( $lat ) || ! is_numeric( $lon ) ) {
        return '';
    }

    $lat = (float) $lat;
    $lon = (float) $lon;

    // Batas kasar Indonesia; koordinat lain tidak dilayani BMKG.
    if ( $lat < -11.5 || $lat > 6.5 || $lon < 94.0 || $lon > 142.0 ) {
        return '';
    }

    $cos = cos( deg2rad( $lat ) );

    $best      = '';
    $best_dist = INF;

    foreach ( wartaradar_bmkg_locations() as $row ) {

        if ( ! isset( $row[0], $row[1], $row[2] ) ) {
            continue;
        }

        $dlat = (float) $row[1] - $lat;
        $dlon = ( (float) $row[2] - $lon ) * $cos;

        $dist = ( $dlat * $dlat ) + ( $dlon * $dlon );

        if ( $dist < $best_dist ) {

            $best_dist = $dist;
            $best      = (string) $row[0];
        }
    }

    return preg_match( '/^\d{2}\.\d{2}\.\d{2}\.\d{4}$/', $best ) ? $best : '';
}


/**
 * Alamat IP pengunjung dari header proxy (Cloudflare, LiteSpeed, dll).
 *
 * Hanya IP publik yang dipakai, jadi localhost/private range otomatis
 * diabaikan dan cuaca jatuh ke lokasi bawaan.
 *
 * @return string
 */
function wartaradar_get_visitor_ip() {

    $keys = array(
        'HTTP_CF_CONNECTING_IP',
        'HTTP_TRUE_CLIENT_IP',
        'HTTP_X_REAL_IP',
        'HTTP_X_FORWARDED_FOR',
        'REMOTE_ADDR',
    );

    foreach ( $keys as $key ) {

        if ( empty( $_SERVER[ $key ] ) ) {
            continue;
        }

        foreach ( explode( ',', (string) $_SERVER[ $key ] ) as $part ) {

            $ip = trim( $part );

            if ( '' === $ip ) {
                continue;
            }

            // Buang port / zone id pada IPv6 (mis. [::1]:1234 atau fe80::1%eth0).
            $ip = preg_replace( '/^\[|\]$/', '', $ip );
            $ip = preg_replace( '/%.*$/', '', $ip );

            // Buang port pada IPv4 (mis. 1.2.3.4:5678).
            if ( preg_match( '/^(\d{1,3}(?:\.\d{1,3}){3}):\d+$/', $ip, $match ) ) {
                $ip = $match[1];
            }

            if ( ! filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) {
                continue;
            }

            return $ip;
        }
    }

    return '';
}


/**
 * Kuota harian layanan IP geolocation.
 *
 * ipwho.is gratis 1.000 permintaan/hari per IP server. Kita berhenti di
 * 900 agar masih ada sisa untuk keperluan lain, lalu cuaca memakai
 * lokasi bawaan sampai kuota harian pulih.
 *
 * @return bool True bila masih boleh memanggil layanan.
 */
function wartaradar_ipgeo_budget_available() {

    $key   = 'wartaradar_ipgeo_budget_' . gmdate( 'Ymd' );
    $count = (int) get_transient( $key );
    $limit = max( 1, (int) apply_filters( 'wartaradar_ipgeo_daily_budget', 900 ) );

    if ( $count >= $limit ) {
        return false;
    }

    set_transient( $key, $count + 1, 2 * DAY_IN_SECONDS );

    return true;
}


/**
 * Perkiraan lokasi dari alamat IP pengunjung (ipwho.is).
 *
 * Hasil sukses disimpan 7 hari per IP, kegagalan 30 menit, supaya
 * kuota harian tetap hemat.
 *
 * @param string $ip Alamat IP publik.
 * @return array|null
 */
function wartaradar_ip_geolocate( $ip ) {

    if ( '' === $ip ) {
        return null;
    }

    $cache_key = 'wartaradar_ipgeo_' . md5( $ip );
    $cached    = get_transient( $cache_key );

    if ( is_array( $cached ) ) {
        return ! empty( $cached['lat'] ) ? $cached : null;
    }

    if ( ! wartaradar_ipgeo_budget_available() ) {
        return null;
    }

    $response = wp_remote_get(
        'https://ipwho.is/' . rawurlencode( $ip ) . '?fields=success,country_code,region,city,latitude,longitude',
        array(
            'timeout'     => 6,
            'redirection' => 2,
            'headers'     => array(
                'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0 Safari/537.36',
                'Accept'     => 'application/json',
            ),
        )
    );

    $data = null;

    if ( ! is_wp_error( $response ) && 200 === (int) wp_remote_retrieve_response_code( $response ) ) {
        $data = json_decode( (string) wp_remote_retrieve_body( $response ), true );
    }

    if (
        ! is_array( $data )
        || empty( $data['success'] )
        || empty( $data['country_code'] )
        || 'ID' !== $data['country_code']
        || ! isset( $data['latitude'], $data['longitude'] )
    ) {
        set_transient( $cache_key, array( 'none' => true ), 30 * MINUTE_IN_SECONDS );

        return null;
    }

    $result = array(
        'lat'    => (float) $data['latitude'],
        'lon'    => (float) $data['longitude'],
        'city'   => isset( $data['city'] ) ? (string) $data['city'] : '',
        'region' => isset( $data['region'] ) ? (string) $data['region'] : '',
    );

    // Simpan adm4 sekalian supaya permintaan berikutnya tidak perlu
    // memuat ulang dataset kecamatan.
    $result['adm4'] = wartaradar_nearest_adm4( $result['lat'], $result['lon'] );

    set_transient( $cache_key, $result, 7 * DAY_IN_SECONDS );

    return $result;
}


/**
 * Menentukan lokasi cuaca pengunjung.
 *
 * Urutan: koordinat perangkat (GPS) → perkiraan IP → lokasi bawaan.
 *
 * @param float|null $lat Lintang dari browser (opsional).
 * @param float|null $lon Bujur dari browser (opsional).
 * @return array
 */
function wartaradar_resolve_weather_location( $lat = null, $lon = null ) {

    if ( null !== $lat && null !== $lon ) {

        $adm4 = wartaradar_nearest_adm4( $lat, $lon );

        if ( '' !== $adm4 ) {
            return array(
                'adm4'   => $adm4,
                'source' => 'gps',
                'label'  => 'Lokasi presisi dari perangkat Anda',
            );
        }
    }

    $geo = wartaradar_ip_geolocate( wartaradar_get_visitor_ip() );

    if ( $geo ) {

        $adm4 = ! empty( $geo['adm4'] )
            ? (string) $geo['adm4']
            : wartaradar_nearest_adm4( $geo['lat'], $geo['lon'] );

        if ( '' !== $adm4 ) {
            return array(
                'adm4'   => $adm4,
                'source' => 'ip',
                'label'  => 'Perkiraan lokasi dari jaringan internet Anda',
            );
        }
    }

    return array(
        'adm4'   => wartaradar_default_weather_adm4(),
        'source' => 'default',
        'label'  => 'Lokasi bawaan redaksi',
    );
}


/**
 * Kuota panggilan BMKG per jam.
 *
 * BMKG membatasi 60 permintaan/menit per IP. Cache 30 menit sudah
 * menekan sebagian besar panggilan; batas ini mencegah lonjakan bila
 * banyak kode wilayah berbeda diminta sekaligus.
 *
 * @return bool
 */
function wartaradar_weather_budget_available() {

    $key   = 'wartaradar_weather_budget_' . gmdate( 'YmdH' );
    $count = (int) get_transient( $key );
    $limit = max( 1, (int) apply_filters( 'wartaradar_weather_hourly_budget', 1200 ) );

    if ( $count >= $limit ) {
        return false;
    }

    set_transient( $key, $count + 1, 2 * HOUR_IN_SECONDS );

    return true;
}


/**
 * Snapshot cuaca BMKG untuk satu desa/kelurahan (kode adm4).
 *
 * @param string $adm4 Kode wilayah tingkat desa/kelurahan.
 * @return array
 */
function wartaradar_get_weather_snapshot( $adm4 = '' ) {

    if ( ! is_string( $adm4 ) || ! preg_match( '/^\d{2}\.\d{2}\.\d{2}\.\d{4}$/', $adm4 ) ) {
        $adm4 = wartaradar_default_weather_adm4();
    }

    // BMKG memperbarui prakiraan 2x sehari; cache 30 menit menjaga beban
    // server tetap rendah meski pengunjung tersebar di banyak kecamatan.
    $ttl = (int) apply_filters( 'wartaradar_weather_cache_ttl', 1800 );

    $cache_key = 'wartaradar_weather_' . md5( $adm4 );

    if ( false === get_transient( $cache_key ) && ! wartaradar_weather_budget_available() ) {

        // Kuota panggilan habis: pakai lokasi bawaan yang biasanya sudah
        // tersimpan di cache, supaya widget tetap terisi.
        $fallback = wartaradar_default_weather_adm4();

        if ( $fallback !== $adm4 ) {
            $adm4       = $fallback;
            $cache_key  = 'wartaradar_weather_' . md5( $adm4 );
        }
    }

    $data = wartaradar_fetch_json_cached(
        'https://api.bmkg.go.id/publik/prakiraan-cuaca?adm4=' . rawurlencode( $adm4 ),
        $cache_key,
        $ttl
    );

    if ( empty( $data['data'] ) ) {
        return array( 'error' => true );
    }

    $rows = array();

    foreach ( (array) $data['data'] as $group ) {

        if ( empty( $group['cuaca'] ) ) {
            continue;
        }

        foreach ( (array) $group['cuaca'] as $chunk ) {

            if ( ! is_array( $chunk ) ) {
                continue;
            }

            foreach ( $chunk as $row ) {

                if ( is_array( $row ) ) {
                    $rows[] = $row;
                }
            }
        }
    }

    if ( empty( $rows ) ) {
        return array( 'error' => true );
    }

    // BMKG memakai WIB (+07:00), jadi bandingkan dengan waktu WIB,
    // bukan timezone situs (agar tetap benar bila timezone salah setel).
    $now    = gmdate( 'Y-m-d H:i:s', time() + ( 7 * HOUR_IN_SECONDS ) );
    $chosen = null;

    foreach ( $rows as $row ) {

        if ( ! empty( $row['local_datetime'] ) && $row['local_datetime'] >= $now ) {
            $chosen = $row;
            break;
        }
    }

    if ( ! $chosen ) {
        $chosen = end( $rows );
    }

    $location = isset( $data['lokasi'] ) && is_array( $data['lokasi'] )
        ? $data['lokasi']
        : array();

    $kecamatan = isset( $location['kecamatan'] ) ? (string) $location['kecamatan'] : '';
    $kotkab    = isset( $location['kotkab'] ) ? (string) $location['kotkab'] : '';
    $provinsi  = isset( $location['provinsi'] ) ? (string) $location['provinsi'] : '';

    if ( '' !== $kecamatan && $kecamatan === $kotkab ) {
        $place = trim( $kecamatan . ', ' . $provinsi, ', ' );
    } else {
        $place = trim( $kecamatan . ', ' . $kotkab, ', ' );
    }

    return array(
        'error'         => false,
        'temperature'   => isset( $chosen['t'] ) ? (int) round( (float) $chosen['t'] ) : null,
        'desc'          => isset( $chosen['weather_desc'] ) ? (string) $chosen['weather_desc'] : '',
        'humidity'      => isset( $chosen['hu'] ) ? (int) $chosen['hu'] : null,
        'wind'          => isset( $chosen['ws'] ) ? (float) $chosen['ws'] : null,
        'wind_dir'      => isset( $chosen['wd'] ) ? (string) $chosen['wd'] : '',
        'icon'          => isset( $chosen['image'] ) ? esc_url_raw( $chosen['image'] ) : '',
        'weather_code'  => isset( $chosen['weather'] ) ? (int) $chosen['weather'] : 0,
        'location'      => '' !== $place ? $place : 'Subang, Jawa Barat',
        'location_short' => '' !== $kecamatan ? $kecamatan : $place,
        'province'      => $provinsi,
        'local_time'    => isset( $chosen['local_datetime'] ) ? (string) $chosen['local_datetime'] : '',
        'updated_label' => isset( $chosen['local_datetime'] )
            ? substr( (string) $chosen['local_datetime'], 11, 5 )
            : '',
    );
}


/**
 * Endpoint AJAX untuk widget live header (bukan data statis).
 *
 * Menerima `lat`/`lon` dari browser (geolocation). Bila tidak ada,
 * cuaca mengikuti perkiraan lokasi dari IP pengunjung.
 */
function wartaradar_header_widgets_ajax() {

    nocache_headers();

    $lat = null;
    $lon = null;

    $raw_lat = isset( $_REQUEST['lat'] ) ? wp_unslash( $_REQUEST['lat'] ) : '';
    $raw_lon = isset( $_REQUEST['lon'] ) ? wp_unslash( $_REQUEST['lon'] ) : '';

    if ( is_numeric( $raw_lat ) && is_numeric( $raw_lon ) ) {

        $lat = (float) $raw_lat;
        $lon = (float) $raw_lon;

        if ( $lat < -90 || $lat > 90 || $lon < -180 || $lon > 180 ) {
            $lat = null;
            $lon = null;
        }
    }

    $place   = wartaradar_resolve_weather_location( $lat, $lon );
    $weather = wartaradar_get_weather_snapshot( $place['adm4'] );

    if ( is_array( $weather ) && empty( $weather['error'] ) ) {
        $weather['location_source'] = $place['source'];
        $weather['location_note']   = $place['label'];
    }

    wp_send_json_success(
        array(
            'market'      => wartaradar_get_market_snapshot(),
            'weather'     => $weather,
            'location'    => $place,
            'server_time' => current_time( 'H:i:s' ),
        )
    );
}

add_action( 'wp_ajax_wartaradar_header_widgets', 'wartaradar_header_widgets_ajax' );
add_action( 'wp_ajax_nopriv_wartaradar_header_widgets', 'wartaradar_header_widgets_ajax' );


/* =========================================================
 * MEDIA ONLINE WARTARADAR (SIDEBAR BERITA)
 * ========================================================= */

/**
 * Daftar akun media sosial WartaRadar.
 *
 * URL dapat diganti dari sini atau lewat filter
 * `wartaradar_social_media_links`.
 *
 * @return array
 */
function wartaradar_get_social_media_links() {

    $saved = function_exists( 'wrss_get_urls' )
        ? wrss_get_urls()
        : array();

    $links = array(
        'youtube'   => array(
            'label' => 'YouTube',
            'url'   => ! empty( $saved['youtube'] )
                ? $saved['youtube']
                : 'https://www.youtube.com/@wartaradar',
        ),
        'tiktok'    => array(
            'label' => 'TikTok',
            'url'   => ! empty( $saved['tiktok'] )
                ? $saved['tiktok']
                : 'https://www.tiktok.com/@wartaradar',
        ),
        'instagram' => array(
            'label' => 'Instagram',
            'url'   => ! empty( $saved['instagram'] )
                ? $saved['instagram']
                : 'https://www.instagram.com/wartaradar.official',
        ),
        'x'         => array(
            'label' => 'Twitter / X',
            'url'   => ! empty( $saved['twitter'] )
                ? $saved['twitter']
                : 'https://x.com/wartaradar',
        ),
        'facebook'  => array(
            'label' => 'Facebook',
            'url'   => ! empty( $saved['facebook'] )
                ? $saved['facebook']
                : 'https://facebook.com/wartaradar',
        ),
    );

    return apply_filters(
        'wartaradar_social_media_links',
        $links
    );
}

/**
 * Ikon SVG media sosial.
 *
 * @param string $key Kunci akun.
 * @return string Path SVG.
 */
function wartaradar_get_social_icon( $key ) {

    $icons = array(
        'youtube'   => '<path d="M23.5 6.2a3 3 0 0 0-2.1-2.12C19.54 3.5 12 3.5 12 3.5s-7.54 0-9.4.58A3 3 0 0 0 .5 6.2 31.1 31.1 0 0 0 0 12a31.1 31.1 0 0 0 .5 5.8 3 3 0 0 0 2.1 2.12C4.46 20.5 12 20.5 12 20.5s7.54 0 9.4-.58a3 3 0 0 0 2.1-2.12A31.1 31.1 0 0 0 24 12a31.1 31.1 0 0 0-.5-5.8Zm-14.3 9.3V8.5l6.5 3.5-6.5 3.5Z"/>',
        'tiktok'    => '<path d="M19.59 6.69a4.83 4.83 0 0 1-3.77-3.77V2h-3.2v13.67a2.88 2.88 0 1 1-2.88-2.88c.3 0 .59.05.86.13V9.68a6.06 6.06 0 0 0-.86-.06A6.08 6.08 0 1 0 15.82 15V8.86a8.05 8.05 0 0 0 4.72 1.52V7.17a4.83 4.83 0 0 1-.95-.48Z"/>',
        'instagram' => '<path d="M7.5 2h9A5.5 5.5 0 0 1 22 7.5v9a5.5 5.5 0 0 1-5.5 5.5h-9A5.5 5.5 0 0 1 2 16.5v-9A5.5 5.5 0 0 1 7.5 2Zm0 2A3.5 3.5 0 0 0 4 7.5v9A3.5 3.5 0 0 0 7.5 20h9a3.5 3.5 0 0 0 3.5-3.5v-9A3.5 3.5 0 0 0 16.5 4h-9Zm9.75 1.5a1.25 1.25 0 1 1 0 2.5 1.25 1.25 0 0 1 0-2.5ZM12 7a5 5 0 1 1 0 10 5 5 0 0 1 0-10Zm0 2a3 3 0 1 0 0 6 3 3 0 0 0-3-3Z"/>',
        'x'         => '<path d="M18.9 2H22l-6.77 7.74L23.2 22h-6.24l-4.88-6.38L6.5 22H3.4l7.24-8.28L2.8 2h6.4l4.41 5.82L18.9 2Zm-1.1 17.8h1.73L8.3 4.08H6.45L17.8 19.8Z"/>',
        'facebook'  => '<path d="M13.5 21v-8h2.7l.4-3h-3.1V8.08c0-.87.24-1.46 1.5-1.46h1.7V3.94c-.29-.04-1.28-.12-2.43-.12-2.4 0-4.05 1.46-4.05 4.15V10H7.5v3h2.72v8h3.28Z"/>',
    );

    return isset( $icons[ $key ] )
        ? $icons[ $key ]
        : '';
}

/**
 * Kotak "Media Online" untuk sidebar halaman berita.
 */
function wartaradar_render_social_box() {

    $links = wartaradar_get_social_media_links();

    if ( empty( $links ) ) {
        return;
    }
    ?>

    <section class="wr-sidebar-box wr-social-box" aria-label="Media online WartaRadar">

        <h2 class="wr-sidebar-title">
            Media Online
        </h2>

        <p class="wr-social-box__lead">
            Ikuti WartaRadar di:
        </p>

        <ul class="wr-social-list">

            <?php foreach ( $links as $key => $item ) : ?>

                <?php
                if ( empty( $item['url'] ) ) {
                    continue;
                }
                ?>

                <li>

                    <a
                        class="wr-social-item wr-social-item--<?php echo esc_attr( $key ); ?>"
                        href="<?php echo esc_url( $item['url'] ); ?>"
                        target="_blank"
                        rel="noopener noreferrer"
                    >

                        <span class="wr-social-item__icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="currentColor">
                                <?php echo wartaradar_get_social_icon( $key ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                            </svg>
                        </span>

                        <span class="wr-social-item__label">
                            <?php echo esc_html( $item['label'] ); ?>
                        </span>

                        <span class="wr-social-item__arrow" aria-hidden="true">
                            &#8250;
                        </span>

                    </a>

                </li>

            <?php endforeach; ?>

        </ul>

    </section>

    <?php
}


/* =========================================================
 * KAROSEL FOTO & VIDEO (HOMEPAGE)
 * ========================================================= */

/**
 * Menampilkan karosel kartu media: 6 kartu per halaman,
 * dengan navigasi nomor halaman 1 2 3 dan dukungan geser.
 *
 * @param string $category_slug Slug kategori (mis. 'foto').
 * @param string $label         Label kategori.
 * @param string $type          'foto' atau 'video' (menentukan ikon putar).
 */
function wartaradar_render_media_carousel( $category_slug, $label, $type = 'foto' ) {

    $category_slug = sanitize_title( $category_slug );

    $query = new WP_Query(
        array(
            'post_type'           => 'post',
            'post_status'         => 'publish',
            'posts_per_page'      => 18,
            'category_name'       => $category_slug,
            'ignore_sticky_posts' => true,
        )
    );

    if ( ! $query->have_posts() ) {
        wp_reset_postdata();
        return;
    }

    $pages = array_chunk( $query->posts, 6 );

    $carousel_id = 'wr-media-' . $category_slug;
    ?>

    <div
        class="wr-media-carousel wr-media-carousel--<?php echo esc_attr( $type ); ?>"
        id="<?php echo esc_attr( $carousel_id ); ?>"
        data-wr-media-carousel
        role="region"
        aria-roledescription="karosel"
        aria-label="<?php echo esc_attr( $label . ' terbaru' ); ?>"
    >

        <div class="wr-media-viewport" data-media-viewport>

            <?php foreach ( $pages as $page_index => $page_posts ) : ?>

                <div
                    class="wr-media-page<?php echo 0 === $page_index ? ' is-active' : ''; ?>"
                    data-media-page="<?php echo (int) $page_index; ?>"
                    role="group"
                    aria-roledescription="halaman"
                    aria-label="Halaman <?php echo (int) $page_index + 1; ?> dari <?php echo count( $pages ); ?>"
                    <?php echo 0 === $page_index ? '' : 'aria-hidden="true"'; ?>
                >

                    <?php foreach ( $page_posts as $media_post ) : ?>

                        <?php
                        $GLOBALS['post'] = $media_post; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
                        setup_postdata( $media_post );

                        $media_thumb = wartaradar_get_article_thumbnail_html(
                            'medium_large',
                            'lazy'
                        );
                        $media_video_url = 'video' === $type
                            ? wartaradar_get_article_video_url( $media_post )
                            : '';
                        $media_poster_url = get_the_post_thumbnail_url(
                            $media_post->ID,
                            'medium_large'
                        );
                        ?>

                        <article class="wr-media-card wr-media-card--<?php echo esc_attr( $type ); ?>">

                            <?php if ( 'video' === $type && '' !== $media_video_url ) : ?>
                                <button
                                    type="button"
                                    class="wr-media-card__link wr-media-card__video-trigger"
                                    data-wr-video-play
                                    data-video-src="<?php echo esc_url( $media_video_url ); ?>"
                                    <?php if ( $media_poster_url ) : ?>
                                        data-video-poster="<?php echo esc_url( $media_poster_url ); ?>"
                                    <?php endif; ?>
                                    aria-label="<?php echo esc_attr( 'Putar video: ' . get_the_title( $media_post ) ); ?>"
                                >
                            <?php else : ?>
                                <a
                                    class="wr-media-card__link"
                                    href="<?php the_permalink(); ?>"
                                    aria-label="<?php the_title_attribute(); ?>"
                                >
                            <?php endif; ?>

                                <span class="wr-media-card__media">

                                    <?php if ( $media_thumb ) : ?>

                                        <?php echo wp_kses_post( $media_thumb ); ?>

                                    <?php else : ?>

                                        <span class="wr-media-card__fallback" aria-hidden="true">
                                            WartaRadar
                                        </span>

                                    <?php endif; ?>

                                    <span class="wr-media-card__shade" aria-hidden="true"></span>

                                    <span class="wr-media-card__badge">
                                        <?php echo esc_html( $label ); ?>
                                    </span>

                                    <?php if ( 'video' === $type ) : ?>

                                        <span class="wr-media-card__play" aria-hidden="true">
                                            <svg viewBox="0 0 24 24" fill="currentColor">
                                                <path d="M8 5.5v13l11-6.5-11-6.5Z"/>
                                            </svg>
                                        </span>

                                    <?php endif; ?>

                                    <span class="wr-media-card__body">

                                        <span class="wr-media-card__title">
                                            <?php the_title(); ?>
                                        </span>

                                        <span class="wr-media-card__meta">
                                            <time datetime="<?php echo esc_attr( get_the_date( 'c' ) ); ?>">
                                                <?php echo esc_html( get_the_date( 'd M Y' ) ); ?>
                                            </time>
                                        </span>

                                    </span>

                                </span>

                            <?php if ( 'video' === $type && '' !== $media_video_url ) : ?>
                                </button>
                            <?php else : ?>
                                </a>
                            <?php endif; ?>

                        </article>

                    <?php endforeach; ?>

                </div>

            <?php endforeach; ?>

        </div>

        <?php if ( count( $pages ) > 1 ) : ?>

            <div class="wr-media-pager">

                <button
                    type="button"
                    class="wr-media-arrow"
                    data-media-prev
                    aria-label="Halaman sebelumnya"
                >
                    &#8249;
                </button>

                <div
                    class="wr-media-pages"
                    role="tablist"
                    aria-label="Pilih halaman <?php echo esc_attr( strtolower( $label ) ); ?>"
                >

                    <?php foreach ( array_keys( $pages ) as $page_number ) : ?>

                        <button
                            type="button"
                            class="wr-media-page-btn<?php echo 0 === $page_number ? ' is-active' : ''; ?>"
                            data-media-to="<?php echo (int) $page_number; ?>"
                            role="tab"
                            aria-selected="<?php echo 0 === $page_number ? 'true' : 'false'; ?>"
                            aria-label="Halaman <?php echo (int) $page_number + 1; ?>"
                            tabindex="<?php echo 0 === $page_number ? '0' : '-1'; ?>"
                        >
                            <?php echo (int) $page_number + 1; ?>
                        </button>

                    <?php endforeach; ?>

                </div>

                <button
                    type="button"
                    class="wr-media-arrow"
                    data-media-next
                    aria-label="Halaman berikutnya"
                >
                    &#8250;
                </button>

            </div>

        <?php endif; ?>

    </div>

    <?php
    wp_reset_postdata();
}


/* =========================================================
 * VIEW COUNTER
 * ========================================================= */

/**
 * Mencatat satu view unik per artikel dalam periode 30 menit.
 *
 * Tidak menghitung:
 * - Administrator/editor/jurnalis yang memiliki edit_posts.
 * - Request yang bukan single post.
 * - Post yang bukan post type "post".
 * - Post yang belum terbit.
 */
function wartaradar_track_post_view() {

    if ( ! is_singular( 'post' ) ) {
        return;
    }

    if ( is_user_logged_in() && current_user_can( 'edit_posts' ) ) {
        return;
    }

    $post_id = get_queried_object_id();

    if ( ! $post_id ) {
        return;
    }

    $post = get_post( $post_id );

    if ( ! $post ) {
        return;
    }

    if ( $post->post_type !== 'post' ) {
        return;
    }

    if ( $post->post_status !== 'publish' ) {
        return;
    }

    $cookie_name = 'wartaradar_viewed_' . $post_id;

    if ( isset( $_COOKIE[ $cookie_name ] ) ) {
        return;
    }

    $views = get_post_meta(
        $post_id,
        '_wartaradar_views',
        true
    );

    $views = absint( $views );

    $views++;

    update_post_meta(
        $post_id,
        '_wartaradar_views',
        $views
    );

    setcookie(
        $cookie_name,
        '1',
        time() + ( 30 * MINUTE_IN_SECONDS ),
        COOKIEPATH,
        COOKIE_DOMAIN,
        is_ssl(),
        true
    );
}

/* =========================================================
 * ARTICLE THUMBNAIL FALLBACK
 * Featured Image â†’ First Article Image â†’ No Image
 * ========================================================= */

/**
 * Alt text gambar: pakai alt media, atau judul artikel sebagai cadangan.
 *
 * @param int $attachment_id ID lampiran media.
 * @return string
 */
function wartaradar_get_thumbnail_alt( $attachment_id ) {

    $alt = trim(
        (string) get_post_meta(
            absint( $attachment_id ),
            '_wp_attachment_image_alt',
            true
        )
    );

    if ( '' !== $alt ) {
        return $alt;
    }

    return trim( wp_strip_all_tags( get_the_title() ) );
}

function wartaradar_get_article_thumbnail_html( $size = 'medium_large', $loading = 'lazy' ) {

    if ( has_post_thumbnail() ) {

        return get_the_post_thumbnail(
            get_the_ID(),
            $size,
            array(
                'loading' => $loading,
                'alt'     => wartaradar_get_thumbnail_alt( get_post_thumbnail_id( get_the_ID() ) ),
            )
        );
    }

    $content = get_post_field(
        'post_content',
        get_the_ID()
    );

    if ( empty( $content ) ) {
        return '';
    }

    $image_id = 0;

    if ( preg_match( '/wp-image-(\d+)/', $content, $matches ) ) {
        $image_id = absint( $matches[1] );
    }

    if ( $image_id ) {

        $image = wp_get_attachment_image(
            $image_id,
            $size,
            false,
            array(
                'loading' => $loading,
                'alt'     => wartaradar_get_thumbnail_alt( $image_id ),
            )
        );

        if ( $image ) {
            return $image;
        }
    }

    if ( preg_match( '/<img[^>]+src=["\']([^"\']+)["\']/i', $content, $matches ) ) {

        $image_url = esc_url( $matches[1] );

        if ( $image_url ) {

            $attachment_id = attachment_url_to_postid( $image_url );

            if ( $attachment_id ) {

                $image = wp_get_attachment_image(
                    $attachment_id,
                    $size,
                    false,
                    array(
                        'loading' => $loading,
                        'alt'     => wartaradar_get_thumbnail_alt( $attachment_id ),
                    )
                );

                if ( $image ) {
                    return $image;
                }
            }

            return sprintf(
                '<img src="%1$s" alt="%2$s" loading="%3$s">',
                $image_url,
                esc_attr( get_the_title() ),
                esc_attr( $loading )
            );
        }
    }

    return '';
}

add_action(
    'wp',
    'wartaradar_track_post_view'
);


/* =========================================================
 * KOMENTAR - HAPUS FIELD WEBSITE
 * ========================================================= */

function wartaradar_remove_comment_website_field( $fields ) {

    if ( isset( $fields['url'] ) ) {
        unset( $fields['url'] );
    }

    return $fields;
}

add_filter(
    'comment_form_default_fields',
    'wartaradar_remove_comment_website_field'
);

/* =========================================================
 * PRO UPGRADES - SEMUA FITUR GRATIS PROGRAMMER
 * ========================================================= */
require_once get_theme_file_path( 'includes/pro-upgrades.php' );


/* =========================================================
 * WARTA RADAR DAILY IMPORTER (WP-CRON)
 *
 * Fitur importer/sync hanya untuk lingkungan pengembangan.
 * Nonaktif secara default agar aman di server produksi.
 * Aktifkan manual di wp-config.php bila diperlukan:
 * define( 'WARTARADAR_SYNC_ENABLED', true );
 * ========================================================= */

if ( defined( 'WARTARADAR_SYNC_ENABLED' ) && WARTARADAR_SYNC_ENABLED ) :

// Schedule the event to run daily
add_action( 'wp', 'wartaradar_schedule_daily_sync' );
function wartaradar_schedule_daily_sync() {
    if ( ! wp_next_scheduled( 'wartaradar_daily_sync_event' ) ) {
        wp_schedule_event( time(), 'daily', 'wartaradar_daily_sync_event' );
    }
}

// Hook our custom function to the scheduled event
add_action( 'wartaradar_daily_sync_event', 'wartaradar_do_daily_sync' );
function wartaradar_do_daily_sync() {
    $theme_dir   = get_theme_root() . '/' . get_stylesheet();
    $json_file   = $theme_dir . '/sync-data/wartaradar-articles.json';
    $img_cache   = $theme_dir . '/sync-data/cache-images';

    // Buat direktori cache jika belum ada
    if ( ! is_dir( $img_cache ) ) {
        wp_mkdir_p( $img_cache );
    }

    // Jika file JSON tidak ada, abort
    if ( ! file_exists( $json_file ) ) {
        error_log( 'WartaRadar Sync: File JSON tidak ditemukan.' );
        return;
    }

    require_once ABSPATH . 'wp-admin/includes/image.php';
    require_once ABSPATH . 'wp-admin/includes/file.php';
    require_once ABSPATH . 'wp-admin/includes/media.php';

    $data = json_decode( file_get_contents( $json_file ), true );
    if ( ! is_array( $data ) || empty( $data ) ) {
        error_log( 'WartaRadar Sync: Data JSON kosong atau invalid.' );
        return;
    }

    $stats = array( 'new' => 0, 'skipped' => 0, 'failed' => 0 );
    foreach ( $data as $art ) {
        try {
            $slug = isset( $art['slug'] ) ? $art['slug'] : '';
            if ( empty( $slug ) ) continue;

            // Skip jika sudah ada
            if ( get_page_by_path( $slug, OBJECT, 'post' ) ) {
                $stats['skipped']++;
                continue;
            }

            // Download gambar jika ada
            $attach_id = 0;
            $img_url   = isset( $art['image_url'] ) ? $art['image_url'] : '';
            if ( ! empty( $img_url ) ) {
                $fname     = basename( parse_url( $img_url, PHP_URL_PATH ) );
                $dest      = $img_cache . '/' . $fname;
                if ( ! file_exists( $dest ) ) {
                    $ctx = stream_context_create( array( 'http' => array( 'timeout' => 20 ) ) );
                    $raw = @file_get_contents( $img_url, false, $ctx );
                    if ( $raw && strlen( $raw ) > 1000 ) {
                        file_put_contents( $dest, $raw );
                    }
                }
                if ( file_exists( $dest ) ) {
                    $attach_id = media_sideload_image( $dest, 0, '', 'id' );
                    if ( ! is_wp_error( $attach_id ) && is_numeric( $attach_id ) ) {
                        $attach_id = (int) $attach_id;
                    }
                }
            }

            // Insert post
            $post_data = array(
                'post_title'   => html_entity_decode( isset( $art['title'] ) ? $art['title'] : 'Untitled', ENT_QUOTES, 'UTF-8' ),
                'post_name'    => $slug,
                'post_status'  => 'publish',
                'post_date'    => gmdate( 'Y-m-d H:i:s', strtotime( isset( $art['date'] ) ? $art['date'] : current_time('mysql') ) ),
                'post_content' => isset( $art['content'] ) ? $art['content'] : '',
                'post_excerpt' => isset( $art['excerpt'] ) ? $art['excerpt'] : '',
                'post_type'    => 'post',
            );
            $post_id = wp_insert_post( $post_data, true );
            if ( ! is_wp_error( $post_id ) ) {
                if ( $attach_id > 0 ) set_post_thumbnail( $post_id, $attach_id );
                $stats['new']++;
            } else {
                $stats['failed']++;
            }
        } catch ( Exception $e ) {
            $stats['failed']++;
        }
    }

    // Log hasil sinkronisasi
    error_log( sprintf( 'WartaRadar Sync Selesai: Baru=%d, Skip=%d, Gagal=%d', $stats['new'], $stats['skipped'], $stats['failed'] ) );
}

/* =========================================================

 * ADMIN SYNC MONITOR PANEL

 * ========================================================= */

$wr_sync_panel = get_theme_file_path( 'scripts/admin-sync-panel.php' );
if ( file_exists( $wr_sync_panel ) ) {
    require_once $wr_sync_panel;
}

endif; // WARTARADAR_SYNC_ENABLED

