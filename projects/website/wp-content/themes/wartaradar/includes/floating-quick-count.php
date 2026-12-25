<?php
/**
 * WartaRadar
 * Tombol mengambang Quick Count Pilkades.
 *
 * Tombol berbentuk papan kecil yang menggantung di sisi kanan bawah layar.
 * Bisa digeser (drag) ke posisi lain; posisi disimpan di localStorage.
 * Klik tombol membuka halaman Quick Count Pilkades.
 *
 * Tidak tampil di halaman quick count itu sendiri, dashboard petugas,
 * wp-admin, feed, maupun saat mencetak.
 *
 * @package WartaRadar
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * URL halaman Quick Count Pilkades.
 *
 * @return string URL, atau string kosong bila halaman belum tersedia.
 */
function wartaradar_qc_float_url() {

    $page = get_page_by_path( 'quick-count' );

    if ( $page instanceof WP_Post && 'publish' === $page->post_status ) {
        return (string) get_permalink( $page );
    }

    return '';
}

/**
 * Apakah tombol mengambang perlu ditampilkan?
 *
 * @return bool
 */
function wartaradar_qc_float_should_render() {

    if ( is_admin() || is_feed() || is_robots() || is_trackback() || is_preview() ) {
        return false;
    }

    if ( is_404() ) {
        return false;
    }

    // Tidak perlu di halaman quick count (tombolnya sudah ada di sana).
    if ( function_exists( 'wartaradar_quick_count_needs_assets' ) && wartaradar_quick_count_needs_assets() ) {
        return false;
    }

    // Tidak perlu di dashboard petugas.
    if ( is_page( 'dashboard-petugas' ) || is_page_template( 'page-dashboard-pilkades.php' ) ) {
        return false;
    }

    if ( '' === wartaradar_qc_float_url() ) {
        return false;
    }

    /**
     * Filter: sembunyikan/tampilkan tombol mengambang.
     *
     * @param bool $show Default true.
     */
    return (bool) apply_filters( 'wartaradar_qc_float_should_render', true );
}

/**
 * Muat CSS/JS tombol mengambang.
 */
function wartaradar_qc_float_enqueue_assets() {

    if ( ! wartaradar_qc_float_should_render() ) {
        return;
    }

    $css_path = get_theme_file_path( 'assets/quick-count-float.css' );

    if ( file_exists( $css_path ) ) {
        wp_enqueue_style(
            'wartaradar-qc-float',
            get_theme_file_uri( 'assets/quick-count-float.css' ),
            array( 'wartaradar-style' ),
            filemtime( $css_path )
        );
    }

    $js_path = get_theme_file_path( 'assets/quick-count-float.js' );

    if ( file_exists( $js_path ) ) {
        wp_enqueue_script(
            'wartaradar-qc-float',
            get_theme_file_uri( 'assets/quick-count-float.js' ),
            array(),
            filemtime( $js_path ),
            true
        );
    }
}

add_action( 'wp_enqueue_scripts', 'wartaradar_qc_float_enqueue_assets', 25 );

/**
 * Cetak tombol mengambang di footer.
 */
function wartaradar_qc_float_render() {

    if ( ! wartaradar_qc_float_should_render() ) {
        return;
    }

    $url = wartaradar_qc_float_url();

    if ( '' === $url ) {
        return;
    }
    ?>
    <div
        class="wr-qc-float"
        data-wr-qc-float
        data-wr-qc-float-storage="wartaradarQcFloatPosV1"
    >
        <a
            class="wr-qc-float__link"
            href="<?php echo esc_url( $url ); ?>"
            data-wr-qc-float-link
            draggable="false"
            aria-label="Buka halaman Quick Count Pilkades"
        >
            <span class="wr-qc-float__swing">
                <span class="wr-qc-float__rope" aria-hidden="true"></span>
                <span class="wr-qc-float__card">
                    <span class="wr-qc-float__live" aria-hidden="true"></span>
                    <span class="wr-qc-float__icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M4 20V10"></path>
                            <path d="M10 20V4"></path>
                            <path d="M16 20v-7"></path>
                            <path d="M22 20H2"></path>
                        </svg>
                    </span>
                    <span class="wr-qc-float__label">Quick Count</span>
                    <span class="wr-qc-float__sub">Pilkades</span>
                </span>
            </span>
        </a>
    </div>
    <?php
}

add_action( 'wp_footer', 'wartaradar_qc_float_render', 10 );
