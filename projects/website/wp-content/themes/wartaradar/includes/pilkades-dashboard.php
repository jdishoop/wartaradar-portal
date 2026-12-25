<?php
/**
 * WartaRadar
 * Dashboard petugas pencatat hasil TPS Pilkades.
 *
 * Sumber data: plugin "WartaRadar Pilkades Mandiri"
 * (REST /wp-json/wr-pilkades/v1/my-dashboard dan /results).
 *
 * Dipakai oleh:
 * - template page-dashboard-pilkades.php
 * - shortcode [wartaradar_pilkades_dashboard]
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Apakah halaman saat ini membutuhkan aset dashboard?
 *
 * @return bool
 */
function wartaradar_pilkades_dashboard_needs_assets() {

    if ( is_page_template( 'page-dashboard-pilkades.php' ) ) {
        return true;
    }

    if ( is_page( array( 'dashboard-petugas', 'dashboard-pilkades' ) ) ) {
        return true;
    }

    if ( is_singular() ) {
        $post = get_post();

        if ( $post && has_shortcode( $post->post_content, 'wartaradar_pilkades_dashboard' ) ) {
            return true;
        }
    }

    return false;
}

/**
 * Muat CSS/JS hanya di halaman dashboard.
 */
function wartaradar_pilkades_dashboard_enqueue_assets() {

    if ( ! wartaradar_pilkades_dashboard_needs_assets() ) {
        return;
    }

    $css_path = get_theme_file_path( 'assets/dashboard.css' );

    if ( file_exists( $css_path ) ) {
        wp_enqueue_style(
            'wartaradar-dashboard',
            get_theme_file_uri( 'assets/dashboard.css' ),
            array( 'wartaradar-style' ),
            filemtime( $css_path )
        );
    }

    $js_path = get_theme_file_path( 'assets/dashboard.js' );

    if ( file_exists( $js_path ) ) {
        wp_enqueue_script(
            'wartaradar-dashboard',
            get_theme_file_uri( 'assets/dashboard.js' ),
            array(),
            filemtime( $js_path ),
            true
        );

        wp_localize_script(
            'wartaradar-dashboard',
            'wrDashboard',
            array(
                'myEndpoint'    => esc_url_raw( rest_url( 'wr-pilkades/v1/my-dashboard' ) ),
                'saveEndpoint'  => esc_url_raw( rest_url( 'wr-pilkades/v1/results' ) ),
                'nonce'         => wp_create_nonce( 'wp_rest' ),
                'isRecorder'    => (bool) wartaradar_pilkades_is_recorder(),
                'isAdmin'       => current_user_can( 'manage_options' ),
                'loginUrl'      => esc_url( wp_login_url( get_permalink() ? get_permalink() : home_url( '/' ) ) ),
                'logoutUrl'     => esc_url( wp_logout_url( get_permalink() ? get_permalink() : home_url( '/' ) ) ),
                'sheetUrl'      => current_user_can( 'manage_options' ) ? esc_url( admin_url( 'admin.php?page=wrpk-pilkades-sheet' ) ) : '',
                'quickCountUrl' => esc_url( home_url( '/quick-count/' ) ),
                'i18n'          => array(
                    'loading'      => 'Memuat data TPS…',
                    'empty'        => 'Belum ada TPS yang ditugaskan untuk akun ini. Hubungi administrator Pilkades.',
                    'emptyArea'    => 'Belum ada TPS aktif pada wilayah ini.',
                    'noCandidate'  => 'Belum ada calon aktif pada wilayah ini.',
                    'notFilled'    => 'Belum diisi',
                    'filled'       => 'Sudah diisi',
                    'updated'      => 'Diperbarui',
                    'save'         => 'Simpan hasil',
                    'saving'       => 'Menyimpan…',
                    'saved'        => 'Hasil TPS disimpan.',
                    'loadError'    => 'Gagal memuat data. Periksa koneksi lalu coba lagi.',
                    'retry'        => 'Coba lagi',
                    'overDpt'      => 'Total suara melebihi DPT TPS ini.',
                    'invalidTotal' => 'Masukkan angka 0 atau lebih pada setiap kolom.',
                    'session'      => 'Sesi login berakhir. Muat ulang halaman lalu login kembali.',
                ),
            )
        );
    }
}

add_action( 'wp_enqueue_scripts', 'wartaradar_pilkades_dashboard_enqueue_assets', 20 );

/**
 * Apakah pengguna saat ini berperan sebagai petugas pencatat?
 *
 * @return bool
 */
function wartaradar_pilkades_is_recorder() {

    if ( ! is_user_logged_in() ) {
        return false;
    }

    $user = wp_get_current_user();

    if ( in_array( 'wrpk_recorder', (array) $user->roles, true ) ) {
        return true;
    }

    // Plugin 0.4.0+ memakai capability, sehingga admin/koordinator
    // yang diberi hak petugas tetap bisa membuka dashboard.
    return current_user_can( 'wrpk_enter_results' );
}

/**
 * Markup dashboard petugas.
 *
 * @return string
 */
function wartaradar_pilkades_dashboard_widget() {

    // Pastikan CSS/JS termuat bila dipanggil langsung dari template.
    if ( did_action( 'wp_enqueue_scripts' ) ) {
        wartaradar_pilkades_dashboard_enqueue_assets();
    }

    $logged_in   = is_user_logged_in();
    $is_recorder = wartaradar_pilkades_is_recorder();
    $is_admin    = current_user_can( 'manage_options' );
    $user        = wp_get_current_user();
    $login_url   = wp_login_url( get_permalink() ? get_permalink() : home_url( '/' ) );
    $logout_url  = wp_logout_url( get_permalink() ? get_permalink() : home_url( '/' ) );
    $sheet_url   = admin_url( 'admin.php?page=wrpk-pilkades-sheet' );
    $panel_url   = admin_url( 'admin.php?page=wrpk-pilkades' );
    $qc_url      = home_url( '/quick-count/' );

    $initials = '';
    if ( $logged_in && ! empty( $user->display_name ) ) {
        $initials = function_exists( 'mb_substr' )
            ? mb_substr( $user->display_name, 0, 2, 'UTF-8' )
            : substr( $user->display_name, 0, 2 );
    }

    ob_start();
    ?>
<section class="wr-dash <?php echo ( $is_recorder ? 'wr-dash--app' : 'wr-dash--gate' ); ?>" data-wr-dashboard>

    <header class="wr-dash__head">

        <div class="wr-dash__head-main">
            <p class="wr-dash__eyebrow">
                <span class="wr-dash__live"><span class="wr-dash__live-dot" aria-hidden="true"></span> Ruang Petugas</span>
                <span>Pilkades Mandiri</span>
            </p>

            <h1 class="wr-dash__title">Dashboard Petugas Pencatat</h1>

            <p class="wr-dash__lead">
                Masukkan hasil per TPS dari ponsel atau komputer. Data langsung tampil di halaman quick count
                setelah tersimpan, tanpa perlu menghubungi redaksi.
            </p>
        </div>

        <?php if ( $is_recorder ) : ?>
            <div class="wr-dash__user">
                <span class="wr-dash__avatar" aria-hidden="true"><?php echo esc_html( $initials ); ?></span>
                <span class="wr-dash__user-meta">
                    <strong><?php echo esc_html( $user->display_name ); ?></strong>
                    <small>Petugas pencatat</small>
                </span>
                <a class="wr-dash__logout" href="<?php echo esc_url( $logout_url ); ?>">Keluar</a>
            </div>
        <?php endif; ?>

    </header>

    <?php if ( ! $logged_in ) : ?>

        <div class="wr-dash__gate-card">
            <span class="wr-dash__gate-icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                    <rect x="4" y="10" width="16" height="11" rx="2"></rect>
                    <path d="M8 10V7a4 4 0 0 1 8 0v3"></path>
                    <path d="M12 14v3"></path>
                </svg>
            </span>
            <h2>Masuk untuk mengisi hasil TPS</h2>
            <p>
                Dashboard ini khusus akun petugas pencatat yang sudah disetujui administrator Pilkades.
                Gunakan email dan kata sandi yang didaftarkan melalui formulir petugas.
            </p>
            <div class="wr-dash__gate-actions">
                <a class="wr-dash__btn wr-dash__btn--primary" href="<?php echo esc_url( $login_url ); ?>">Masuk ke dashboard</a>
                <a class="wr-dash__btn wr-dash__btn--ghost" href="<?php echo esc_url( $qc_url ); ?>">Lihat quick count</a>
            </div>
            <p class="wr-dash__gate-note">
                Belum punya akun petugas? Hubungi panitia Pilkades atau administrator WartaRadar untuk pendaftaran.
            </p>
        </div>

    <?php elseif ( ! $is_recorder ) : ?>

        <div class="wr-dash__gate-card">
            <span class="wr-dash__gate-icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                    <circle cx="12" cy="12" r="9"></circle>
                    <path d="M12 8v5"></path>
                    <path d="M12 16h.01"></path>
                </svg>
            </span>

            <?php if ( $is_admin ) : ?>
                <h2>Anda masuk sebagai administrator</h2>
                <p>
                    Dashboard input dipakai akun petugas pencatat. Sebagai administrator, Anda dapat memantau
                    hasil lewat halaman quick count, mengelola petugas, atau mengimpor data dari spreadsheet
                    bila TPS tidak diisi manual.
                </p>
                <div class="wr-dash__gate-actions">
                    <a class="wr-dash__btn wr-dash__btn--primary" href="<?php echo esc_url( $sheet_url ); ?>">Impor spreadsheet</a>
                    <a class="wr-dash__btn wr-dash__btn--ghost" href="<?php echo esc_url( $panel_url ); ?>">Panel Pilkades</a>
                    <a class="wr-dash__btn wr-dash__btn--ghost" href="<?php echo esc_url( $qc_url ); ?>">Quick count</a>
                </div>
            <?php else : ?>
                <h2>Akun belum disetujui</h2>
                <p>
                    Akun Anda terdaftar, tetapi belum memiliki peran petugas pencatat. Pendaftaran perlu disetujui
                    administrator dan ditugaskan ke desa sebelum dashboard dapat digunakan.
                </p>
                <div class="wr-dash__gate-actions">
                    <a class="wr-dash__btn wr-dash__btn--ghost" href="<?php echo esc_url( $qc_url ); ?>">Lihat quick count</a>
                    <a class="wr-dash__btn wr-dash__btn--ghost" href="<?php echo esc_url( $logout_url ); ?>">Keluar</a>
                </div>
                <p class="wr-dash__gate-note">
                    Hubungi administrator Pilkades bila persetujuan Anda belum diproses.
                </p>
            <?php endif; ?>
        </div>

    <?php else : ?>

        <div
            class="wr-dash__app"
            data-dash-app
            data-my-endpoint="<?php echo esc_url( rest_url( 'wr-pilkades/v1/my-dashboard' ) ); ?>"
            data-save-endpoint="<?php echo esc_url( rest_url( 'wr-pilkades/v1/results' ) ); ?>"
        >

            <div class="wr-dash__toolbar">
                <p class="wr-dash__stamp" data-dash-updated aria-live="polite">Menghubungkan ke pusat data…</p>
                <button type="button" class="wr-dash__refresh" data-dash-refresh>
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M21 12a9 9 0 1 1-2.64-6.36"></path>
                        <path d="M21 3v6h-6"></path>
                    </svg>
                    <span>Perbarui</span>
                </button>
            </div>

            <div class="wr-dash__notice" data-dash-notice hidden></div>

            <div class="wr-dash__stats">

                <div class="wr-dash__stat">
                    <span class="wr-dash__stat-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 20V10"></path><path d="M10 20V4"></path><path d="M16 20v-7"></path><path d="M22 20H2"></path></svg>
                    </span>
                    <span class="wr-dash__stat-label">TPS tugas</span>
                    <strong class="wr-dash__stat-value" data-dash-stat="tps_total">—</strong>
                </div>

                <div class="wr-dash__stat wr-dash__stat--ok">
                    <span class="wr-dash__stat-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"></path></svg>
                    </span>
                    <span class="wr-dash__stat-label">Sudah diisi</span>
                    <strong class="wr-dash__stat-value" data-dash-stat="tps_entered">—</strong>
                </div>

                <div class="wr-dash__stat wr-dash__stat--warn">
                    <span class="wr-dash__stat-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"></circle><path d="M12 7v6"></path><path d="M12 17h.01"></path></svg>
                    </span>
                    <span class="wr-dash__stat-label">Belum diisi</span>
                    <strong class="wr-dash__stat-value" data-dash-stat="tps_pending">—</strong>
                </div>

                <div class="wr-dash__stat">
                    <span class="wr-dash__stat-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"></path><circle cx="9" cy="7" r="4"></circle><path d="M22 21v-2a4 4 0 0 0-3-3.87"></path><path d="M16 3.13a4 4 0 0 1 0 7.75"></path></svg>
                    </span>
                    <span class="wr-dash__stat-label">DPT wilayah</span>
                    <strong class="wr-dash__stat-value" data-dash-stat="dpt_total">—</strong>
                </div>

                <div class="wr-dash__stat">
                    <span class="wr-dash__stat-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 11l3 3L22 4"></path><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"></path></svg>
                    </span>
                    <span class="wr-dash__stat-label">Suara masuk</span>
                    <strong class="wr-dash__stat-value" data-dash-stat="total_votes">—</strong>
                </div>

            </div>

            <div class="wr-dash__progress-card">
                <div class="wr-dash__progress-head">
                    <span>Progres pengisian TPS</span>
                    <strong data-dash-progress-label>0%</strong>
                </div>
                <div class="wr-dash__progress-track">
                    <span data-dash-progress-bar style="width:0%"></span>
                </div>
                <p class="wr-dash__progress-cap" data-dash-progress-cap>Menunggu data TPS…</p>
            </div>

            <div class="wr-dash__section-head">
                <h2>TPS tugas Anda</h2>
                <p>Ketuk kartu TPS untuk mengisi atau mengubah hasil.</p>
            </div>

            <div class="wr-dash__areas" data-dash-areas aria-live="polite">
                <div class="wr-dash__area wr-dash__area--skel">
                    <span class="wr-dash__skel wr-dash__skel--title"></span>
                    <span class="wr-dash__skel wr-dash__skel--row"></span>
                    <span class="wr-dash__skel wr-dash__skel--row"></span>
                </div>
                <div class="wr-dash__area wr-dash__area--skel">
                    <span class="wr-dash__skel wr-dash__skel--title"></span>
                    <span class="wr-dash__skel wr-dash__skel--row"></span>
                    <span class="wr-dash__skel wr-dash__skel--row"></span>
                </div>
            </div>

            <p class="wr-dash__empty" data-dash-empty hidden></p>

            <div class="wr-dash__footnote">
                <span class="wr-dash__footnote-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"></circle><path d="M12 8h.01"></path><path d="M11 12h1v4h1"></path></svg>
                </span>
                <p>
                    Hasil yang disimpan bersifat sementara dan bukan penetapan resmi. Periksa kembali angka
                    sebelum menekan simpan; setiap perubahan tercatat pada log audit.
                </p>
            </div>

        </div>

        <dialog class="wr-dash__modal" data-dash-modal aria-labelledby="wr-dash-modal-title">
            <form class="wr-dash__form" data-dash-form novalidate>

                <header class="wr-dash__modal-head">
                    <div>
                        <p class="wr-dash__modal-area" data-dash-modal-area>—</p>
                        <h2 class="wr-dash__modal-title" id="wr-dash-modal-title" data-dash-modal-title>TPS</h2>
                    </div>
                    <button type="button" class="wr-dash__modal-close" data-dash-close aria-label="Tutup formulir">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M18 6 6 18"></path><path d="m6 6 12 12"></path></svg>
                    </button>
                </header>

                <div class="wr-dash__modal-meta">
                    <span>DPT <strong data-dash-modal-dpt>—</strong></span>
                    <span>Status <strong data-dash-modal-status>—</strong></span>
                </div>

                <div class="wr-dash__fields" data-dash-fields></div>

                <div class="wr-dash__invalid">
                    <label for="wr-dash-invalid">Suara tidak sah</label>
                    <input id="wr-dash-invalid" data-dash-invalid type="number" min="0" step="1" inputmode="numeric" value="0">
                </div>

                <div class="wr-dash__total" data-dash-total-box>
                    <div class="wr-dash__total-item">
                        <span>Total suara</span>
                        <strong data-dash-total>0</strong>
                    </div>
                    <div class="wr-dash__total-item">
                        <span>DPT</span>
                        <strong data-dash-total-dpt>0</strong>
                    </div>
                    <div class="wr-dash__total-track"><span data-dash-total-bar style="width:0%"></span></div>
                    <p class="wr-dash__total-note" data-dash-total-note>Total suara tidak boleh melebihi DPT.</p>
                </div>

                <p class="wr-dash__form-error" data-dash-form-error hidden></p>

                <footer class="wr-dash__modal-foot">
                    <button type="button" class="wr-dash__btn wr-dash__btn--ghost" data-dash-close>Batal</button>
                    <button type="submit" class="wr-dash__btn wr-dash__btn--primary" data-dash-submit>Simpan hasil</button>
                </footer>

            </form>
        </dialog>

        <div class="wr-dash__toast" data-dash-toast role="status" aria-live="polite" hidden></div>

    <?php endif; ?>

    <noscript>
        <p class="wr-dash__noscript">
            Dashboard petugas memerlukan JavaScript. Aktifkan JavaScript pada peramban Anda untuk mengisi hasil TPS.
        </p>
    </noscript>

</section>
    <?php

    return ob_get_clean();
}

/**
 * Shortcode [wartaradar_pilkades_dashboard].
 *
 * @return string
 */
function wartaradar_pilkades_dashboard_shortcode() {
    return wartaradar_pilkades_dashboard_widget();
}

add_shortcode( 'wartaradar_pilkades_dashboard', 'wartaradar_pilkades_dashboard_shortcode' );
