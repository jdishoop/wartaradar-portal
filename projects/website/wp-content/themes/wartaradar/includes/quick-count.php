<?php
/**
 * WartaRadar
 * Widget Quick Count Pilkades.
 *
 * Sumber data: plugin "WartaRadar Pilkades Mandiri"
 * (REST /wp-json/wr-pilkades/v1/quick-count).
 *
 * Dipakai oleh:
 * - template page-quick-count.php (halaman khusus quick count)
 * - shortcode [wartaradar_quick_count] di halaman/artikel lain
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Apakah halaman saat ini membutuhkan aset quick count?
 *
 * @return bool
 */
function wartaradar_quick_count_needs_assets() {

    if ( is_page_template( 'page-quick-count.php' ) ) {
        return true;
    }

    if ( is_page( 'quick-count' ) ) {
        return true;
    }

    if ( is_singular() ) {
        $post = get_post();

        if ( $post && has_shortcode( $post->post_content, 'wartaradar_quick_count' ) ) {
            return true;
        }
    }

    return false;
}

/**
 * Muat CSS/JS hanya di halaman yang memakai widget.
 */
function wartaradar_quick_count_enqueue_assets() {

    if ( ! wartaradar_quick_count_needs_assets() ) {
        return;
    }

    $css_path = get_theme_file_path( 'assets/quick-count.css' );

    if ( file_exists( $css_path ) ) {
        wp_enqueue_style(
            'wartaradar-quick-count',
            get_theme_file_uri( 'assets/quick-count.css' ),
            array( 'wartaradar-style' ),
            filemtime( $css_path )
        );
    }

    // Selektor wilayah dipakai widget quick count, bukan beranda.
    $wilayah_css = get_theme_file_path( 'assets/wilayah.css' );

    if ( file_exists( $wilayah_css ) ) {
        wp_enqueue_style(
            'wartaradar-wilayah',
            get_theme_file_uri( 'assets/wilayah.css' ),
            array( 'wartaradar-style' ),
            filemtime( $wilayah_css )
        );
    }

    $wilayah_js = get_theme_file_path( 'assets/wilayah.js' );

    if ( file_exists( $wilayah_js ) ) {
        wp_enqueue_script(
            'wartaradar-wilayah',
            get_theme_file_uri( 'assets/wilayah.js' ),
            array(),
            filemtime( $wilayah_js ),
            true
        );
    }

    $js_path = get_theme_file_path( 'assets/quick-count.js' );

    if ( file_exists( $js_path ) ) {
        wp_enqueue_script(
            'wartaradar-quick-count',
            get_theme_file_uri( 'assets/quick-count.js' ),
            array(),
            filemtime( $js_path ),
            true
        );

        wp_localize_script(
            'wartaradar-quick-count',
            'wrQuickCount',
            array(
                'endpoint' => esc_url_raw( rest_url( 'wr-pilkades/v1/quick-count' ) ),
                'refresh'  => 30000,
                'demo'     => current_user_can( 'manage_options' ),
                'wilayah'  => function_exists( 'wartaradar_wilayah_js_context' )
                    ? wartaradar_wilayah_js_context()
                    : array(),
                'i18n'     => array(
                    'loading'      => 'Memuat data quick count…',
                    'emptyTitle'   => 'Data quick count belum tersedia',
                    'emptyText'    => 'Hasil TPS akan tampil otomatis begitu petugas mengirim data. Halaman ini menyegarkan diri setiap 30 detik.',
                    'emptyAreaTitle' => 'Belum ada data pada wilayah ini',
                    'emptyAreaText'  => 'Belum ada TPS yang mengirim hasil untuk wilayah yang dipilih. Pilih wilayah lain atau tampilkan semua wilayah.',
                    'errorTitle'   => 'Gagal memuat data',
                    'errorText'    => 'Periksa koneksi internet Anda, lalu coba lagi.',
                    'retry'        => 'Coba lagi',
                    'stale'        => 'Koneksi terputus — menampilkan data terakhir.',
                    'updated'      => 'Diperbarui',
                    'noCandidate'  => 'Belum ada calon aktif pada wilayah ini.',
                    'noTps'        => 'Belum ada TPS aktif pada wilayah ini.',
                    'demo'         => 'MODE PRATINJAU',
                ),
            )
        );
    }
}

add_action( 'wp_enqueue_scripts', 'wartaradar_quick_count_enqueue_assets', 20 );

/**
 * Markup widget quick count.
 *
 * @param array $args heading, subheading, kicker, class.
 * @return string
 */
function wartaradar_quick_count_widget( $args = array() ) {

    static $instance = 0;

    $instance++;

    // Bila widget dipanggil langsung dari template (bukan lewat shortcode),
    // pastikan CSS/JS tetap termuat. Aman dipanggil ulang.
    if ( did_action( 'wp_enqueue_scripts' ) ) {
        wartaradar_quick_count_enqueue_assets();
    }

    $args = wp_parse_args(
        $args,
        array(
            'heading'     => 'Quick Count Pilkades',
            'subheading'  => 'Perolehan suara sementara dari TPS yang sudah masuk. Angka diperbarui otomatis setiap 30 detik.',
            'kicker'      => 'Pilkades Serentak',
            'class'       => '',
            'heading_tag' => 'h1',
            'wilayah'     => true,
        )
    );

    $title_id    = 'wr-qc-title-' . $instance;
    $heading_tag = in_array( $args['heading_tag'], array( 'h1', 'h2', 'h3' ), true )
        ? $args['heading_tag']
        : 'h1';

    $endpoint = esc_url_raw( rest_url( 'wr-pilkades/v1/quick-count' ) );

    $permalink = get_permalink();
    $action    = $permalink ? $permalink : home_url( '/' );

    ob_start();

    if ( ! empty( $args['wilayah'] ) && function_exists( 'wartaradar_wilayah_render_selector' ) ) :
        ?>
        <div class="wr-qc-wilayah">
            <?php
            wartaradar_wilayah_render_selector(
                array(
                    'context' => 'quick-count',
                    'action'  => $action,
                )
            );
            ?>
        </div>
        <?php
    endif;
    ?>
<section
    class="wr-qc <?php echo esc_attr( $args['class'] ); ?>"
    data-wr-quick-count
    data-endpoint="<?php echo esc_url( $endpoint ); ?>"
    data-refresh="30000"
    aria-labelledby="<?php echo esc_attr( $title_id ); ?>"
>

    <div class="wr-qc__head">

        <div class="wr-qc__head-main">

            <p class="wr-qc__eyebrow">
                <span class="wr-qc__live">
                    <span class="wr-qc__live-dot" aria-hidden="true"></span>
                    Live
                </span>
                <span class="wr-qc__kicker"><?php echo esc_html( $args['kicker'] ); ?></span>
                <span class="wr-qc__demo" data-qc-demo hidden></span>
            </p>

            <<?php echo esc_html( $heading_tag ); ?> class="wr-qc__title" id="<?php echo esc_attr( $title_id ); ?>">
                <?php echo esc_html( $args['heading'] ); ?>
            </<?php echo esc_html( $heading_tag ); ?>>

            <p class="wr-qc__lead">
                <?php echo esc_html( $args['subheading'] ); ?>
            </p>

            <p class="wr-qc__headmeta" data-qc-headmeta>
                Menghubungkan ke pusat data…
            </p>

        </div>

        <div class="wr-qc__head-side">

            <span class="wr-qc__stamp" data-qc-updated aria-live="polite">
                Memuat data…
            </span>

            <button
                type="button"
                class="wr-qc__refresh"
                data-qc-refresh
                aria-label="Perbarui data sekarang"
            >
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M21 12a9 9 0 1 1-2.64-6.36"></path>
                    <path d="M21 3v6h-6"></path>
                </svg>
                <span>Perbarui</span>
            </button>

        </div>

    </div>

    <div class="wr-qc__flash" data-qc-flash aria-live="polite" hidden></div>

    <div class="wr-qc__kpis" data-qc-kpis>

        <div class="wr-qc-kpi wr-qc-kpi--skel">
            <span class="wr-qc-skel wr-qc-skel--icon"></span>
            <span class="wr-qc-skel wr-qc-skel--line"></span>
            <span class="wr-qc-skel wr-qc-skel--value"></span>
        </div>

        <div class="wr-qc-kpi wr-qc-kpi--skel">
            <span class="wr-qc-skel wr-qc-skel--icon"></span>
            <span class="wr-qc-skel wr-qc-skel--line"></span>
            <span class="wr-qc-skel wr-qc-skel--value"></span>
        </div>

        <div class="wr-qc-kpi wr-qc-kpi--skel">
            <span class="wr-qc-skel wr-qc-skel--icon"></span>
            <span class="wr-qc-skel wr-qc-skel--line"></span>
            <span class="wr-qc-skel wr-qc-skel--value"></span>
        </div>

        <div class="wr-qc-kpi wr-qc-kpi--skel">
            <span class="wr-qc-skel wr-qc-skel--icon"></span>
            <span class="wr-qc-skel wr-qc-skel--line"></span>
            <span class="wr-qc-skel wr-qc-skel--value"></span>
        </div>

    </div>

    <div class="wr-qc__body">

        <div class="wr-qc__board">

            <div class="wr-qc__board-head">

                <div class="wr-qc__board-title">
                    <h2>Perolehan suara calon</h2>
                    <p data-qc-scope-label>Menunggu data wilayah…</p>
                </div>

                <div
                    class="wr-qc__tabs"
                    data-qc-tabs
                    role="tablist"
                    aria-label="Pilih wilayah quick count"
                    hidden
                ></div>

            </div>

            <div class="wr-qc__cands" data-qc-cands>

                <div class="wr-qc-cand wr-qc-cand--skel">
                    <span class="wr-qc-skel wr-qc-skel--rank"></span>
                    <span class="wr-qc-skel wr-qc-skel--bar"></span>
                </div>

                <div class="wr-qc-cand wr-qc-cand--skel">
                    <span class="wr-qc-skel wr-qc-skel--rank"></span>
                    <span class="wr-qc-skel wr-qc-skel--bar"></span>
                </div>

                <div class="wr-qc-cand wr-qc-cand--skel">
                    <span class="wr-qc-skel wr-qc-skel--rank"></span>
                    <span class="wr-qc-skel wr-qc-skel--bar"></span>
                </div>

            </div>

        </div>

        <aside class="wr-qc__side">

            <div class="wr-qc__ring-card">

                <div class="wr-qc__ring-head">
                    <span>Progres TPS</span>
                    <span class="wr-qc__ring-chip" data-qc-ring-chip>0 / 0</span>
                </div>

                <div class="wr-qc__ring" data-qc-ring style="--wr-qc-deg: 0deg;">
                    <div class="wr-qc__ring-inner">
                        <strong data-qc-ring-value>0%</strong>
                        <span>TPS masuk</span>
                    </div>
                </div>

                <p class="wr-qc__ring-cap" data-qc-ring-cap>
                    Menunggu data TPS…
                </p>

            </div>

            <dl class="wr-qc__stats" data-qc-stats>
                <div>
                    <dt>DPT wilayah</dt>
                    <dd data-qc-stat="dpt-total">—</dd>
                </div>
                <div>
                    <dt>DPT TPS masuk</dt>
                    <dd data-qc-stat="dpt-entered">—</dd>
                </div>
                <div>
                    <dt>Suara sah</dt>
                    <dd data-qc-stat="valid">—</dd>
                </div>
                <div>
                    <dt>Suara tidak sah</dt>
                    <dd data-qc-stat="invalid">—</dd>
                </div>
                <div>
                    <dt>Partisipasi</dt>
                    <dd data-qc-stat="turnout">—</dd>
                </div>
            </dl>

            <p class="wr-qc__note">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <circle cx="12" cy="12" r="9"></circle>
                    <path d="M12 8h.01"></path>
                    <path d="M11 12h1v4h1"></path>
                </svg>
                <span>Angka bersifat sementara dan bukan hasil resmi penetapan penyelenggara pemilihan.</span>
            </p>

        </aside>

    </div>

    <div class="wr-qc__foot">
        <span data-qc-source>Sumber: WartaRadar Pilkades Mandiri</span>
        <span class="wr-qc__foot-auto">
            <span class="wr-qc__foot-dot" aria-hidden="true"></span>
            Auto-refresh 30 detik
        </span>
    </div>

    <noscript>
        <p class="wr-qc__noscript">
            Widget quick count memerlukan JavaScript. Aktifkan JavaScript pada peramban Anda untuk melihat perolehan suara.
        </p>
    </noscript>

</section>
    <?php

    return ob_get_clean();
}

/**
 * Shortcode [wartaradar_quick_count].
 *
 * @param array $atts Atribut shortcode.
 * @return string
 */
function wartaradar_quick_count_shortcode( $atts ) {

    $atts = shortcode_atts(
        array(
            'judul'   => 'Quick Count Pilkades',
            'sub'     => '',
            'kicker'  => 'Pilkades Serentak',
            'class'   => '',
        ),
        $atts,
        'wartaradar_quick_count'
    );

    $args = array(
        'heading'     => $atts['judul'],
        'kicker'      => $atts['kicker'],
        'class'       => $atts['class'],
        'heading_tag' => 'h2',
    );

    if ( '' !== $atts['sub'] ) {
        $args['subheading'] = $atts['sub'];
    }

    return wartaradar_quick_count_widget( $args );
}

add_shortcode( 'wartaradar_quick_count', 'wartaradar_quick_count_shortcode' );
