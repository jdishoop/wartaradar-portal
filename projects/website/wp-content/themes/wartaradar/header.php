<?php
/**
 * WartaRadar
 * Header
 *
 * 19.3T-13 - Header Navigation + Side Drawer
 *
 * STRUKTUR:
 * 1. Tanggal + Widget Live + Pencarian (baris atas)
 * 2. Logo + Slogan (kiri) + Iklan Header (kanan)
 * 3. Navigasi Utama
 * 4. Breaking News
 * 5. Side Drawer MEDIA + LAYANAN
 *
 * PERILAKU:
 * - Ruang iklan tidak sticky
 * - Logo dan brand tidak sticky
 * - Navigation muncul saat scroll ke atas
 * - Navigation menghilang saat scroll ke bawah
 * - Breaking News tetap berada di bawah navigation
 * - Breaking News berganti otomatis
 * - Media dan Layanan berada di drawer sisi kanan
 * - Drawer dapat dibuka dengan tombol atau swipe dari kanan
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}
?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>

<head>

    <meta charset="<?php bloginfo( 'charset' ); ?>">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1"
    >

    <?php wp_head(); ?>

</head>

<body <?php body_class(); ?>>

<?php wp_body_open(); ?>


<!-- =========================================================
     HEADER
     ========================================================= -->

<header class="wr-site-header">


    <!-- =====================================================
         1. LOGO + BRAND + WAKTU + WIDGET LIVE + IKLAN KANAN
         ===================================================== -->

    <div class="wr-header-main">

        <div class="wr-container">

            <div class="wr-header-brand-row">


                <!-- BRAND -->
                <div class="wr-header-brand">

                    <a
                        class="wr-brand-link"
                        href="<?php echo esc_url( home_url( '/' ) ); ?>"
                        aria-label="WartaRadar"
                    >

                        <?php
                        $custom_logo_id = get_theme_mod( 'custom_logo' );
                        $logo_url       = '';

                        if ( $custom_logo_id ) {

                            $logo_url = wp_get_attachment_image_url(
                                $custom_logo_id,
                                'full'
                            );

                        }
                        ?>

                        <?php if ( $logo_url ) : ?>

                            <span class="wr-brand-logo">

                                <img
                                    src="<?php echo esc_url( $logo_url ); ?>"
                                    alt="Logo WartaRadar"
                                >

                            </span>

                        <?php endif; ?>

                    </a>


                    <p class="wr-header-slogan">
                        Radar Informasi Terdepan dan Terpercaya
                    </p>

                </div>


                <!-- IKLAN HEADER (kanan logo) -->
                <div class="wr-header-ad">

                    <?php wartaradar_render_ad_slot( 'header', 'wr-ad-slot--header' ); ?>

                </div>


                <!-- TANGGAL + WIDGET LIVE + PENCARIAN -->
                <div class="wr-header-info">

                    <div class="wr-header-date">

                        <?php
                        echo esc_html(
                            wp_date(
                                'l, d F Y',
                                current_time( 'timestamp' )
                            )
                        );
                        ?>

                    </div>


                    <div class="wr-live-widgets" data-wr-live-widgets>

                        <!-- GRAFIK IHSG -->
                        <section
                            class="wr-live-card wr-live-card--market"
                            aria-label="Grafik IHSG hari ini"
                        >

                            <span class="wr-live-label">IHSG</span>

                            <strong class="wr-live-price" data-wr-finance-price>—</strong>

                            <span class="wr-live-change" data-wr-finance-change>Memuat…</span>

                            <svg
                                class="wr-live-sparkline"
                                data-wr-sparkline
                                viewBox="0 0 160 32"
                                preserveAspectRatio="none"
                                role="img"
                                aria-label="Grafik pergerakan IHSG hari ini"
                            ></svg>

                            <span class="wr-live-updated" data-wr-finance-updated></span>

                        </section>


                        <!-- CUACA BMKG -->
                        <section
                            class="wr-live-card wr-live-card--weather"
                            aria-label="Prakiraan cuaca BMKG"
                        >

                            <span class="wr-live-weather-icon">

                                <img
                                    data-wr-weather-icon
                                    src=""
                                    alt=""
                                    width="22"
                                    height="22"
                                    hidden
                                >

                                <span class="wr-live-weather-emoji" data-wr-weather-emoji aria-hidden="true">⛅</span>

                            </span>

                            <strong class="wr-live-weather-temp">
                                <span data-wr-weather-temp>—</span><span class="wr-live-weather-deg">°</span>
                            </strong>

                            <span class="wr-live-weather-desc" data-wr-weather-desc>Memuat…</span>

                            <span class="wr-live-weather-detail" data-wr-weather-location title="Lokasi prakiraan cuaca"></span>

                            <span class="wr-live-weather-meta">
                                <span data-wr-weather-humidity>—</span> · <span data-wr-weather-wind>—</span>
                            </span>

                            <a
                                class="wr-live-source"
                                href="https://www.bmkg.go.id/"
                                target="_blank"
                                rel="noopener"
                                title="Sumber data: BMKG"
                                aria-label="Sumber data: BMKG"
                            >BMKG</a>

                            <button
                                class="wr-live-geo"
                                type="button"
                                data-wr-weather-geo
                                title="Gunakan lokasi presisi (GPS browser)"
                                aria-label="Gunakan lokasi presisi"
                            >

                                <svg
                                    viewBox="0 0 24 24"
                                    fill="none"
                                    stroke="currentColor"
                                    stroke-width="2"
                                    stroke-linecap="round"
                                    stroke-linejoin="round"
                                    aria-hidden="true"
                                    focusable="false"
                                >
                                    <path d="M12 21s7-6.1 7-11a7 7 0 1 0-14 0c0 4.9 7 11 7 11Z"></path>
                                    <circle cx="12" cy="10" r="2.6"></circle>
                                </svg>

                            </button>

                        </section>

                    </div>

                    <!-- PENCARIAN -->
                    <form
                        class="wr-header-search"
                        role="search"
                        method="get"
                        action="<?php echo esc_url( home_url( '/' ) ); ?>"
                    >

                        <label
                            class="screen-reader-text"
                            for="wr-header-search-input"
                        >
                            Cari berita
                        </label>

                        <input
                            type="search"
                            id="wr-header-search-input"
                            name="s"
                            value="<?php echo esc_attr( get_search_query() ); ?>"
                            placeholder="Cari berita..."
                            autocomplete="off"
                        >

                        <button
                            type="submit"
                            aria-label="Cari berita"
                        >
                            Cari
                        </button>

                    </form>

                </div>

            </div>

        </div>

    </div>


    <!-- =====================================================
         3. NAVIGATION + BREAKING NEWS
         ===================================================== -->

    <div
        class="wr-nav-system"
        id="wr-nav-system"
    >
        <!-- =================================================
             NAVIGATION UTAMA
             =================================================-->
        <nav
            class="wr-nav"
            id="wr-main-navigation"
            aria-label="Navigasi Utama"
        >

            <div class="wr-container">

                <div class="wr-nav-inner" id="wr-nav-inner">

                    <!-- =================================================
                         AREA MENU YANG BISA DIGESER
                         ================================================= -->

                    <div class="wr-nav-scroll" id="wr-nav-scroll">

                        <?php

                        /*
                         * =================================================
                         * MENU UTAMA
                         *
                         * Item Media dan Layanan tidak ditampilkan
                         * pada navigation bar utama.
                         *
                         * Item tersebut tersedia melalui side drawer.
                         * =================================================
                         */

                        class WartaRadar_Main_Navigation_Walker extends Walker_Nav_Menu {

                            public function start_el(
                                &$output,
                                $data_object,
                                $depth = 0,
                                $args = null,
                                $current_object_id = 0
                            ) {

                                if ( $depth === 0 ) {

                                    $title = trim(
                                        wp_strip_all_tags(
                                            $data_object->title
                                        )
                                    );

                                    $hidden_items = array(
                                        'foto',
                                        'video',
                                        'podcast',
                                        'pasang iklan',
                                        'kerja sama media',
                                        'kontak',
                                        'tentang kami',
                                        'redaksi',
                                        'pedoman media siber',
                                        'kode etik jurnalistik',
                                        'disclaimer',
                                        'kebijakan privasi',
                                        'syarat & ketentuan',
                                    );

                                    if (
                                        in_array(
                                            strtolower( $title ),
                                            $hidden_items,
                                            true
                                        )
                                    ) {
                                        return;
                                    }
                                }

                                parent::start_el(
                                    $output,
                                    $data_object,
                                    $depth,
                                    $args,
                                    $current_object_id
                                );
                            }
                        }

                        wp_nav_menu(
                            array(
                                'theme_location' => 'primary',
                                'container'      => false,
                                'menu_class'     => 'wr-nav-menu',
                                'fallback_cb'    => false,
                                'walker'         => new WartaRadar_Main_Navigation_Walker(),
                            )
                        );

                        ?>

                    </div>

                    <!-- =================================================
                         TOMBOL DRAWER
                         ================================================= -->

                    <button
                        type="button"
                        class="wr-drawer-toggle"
                        id="wr-drawer-toggle"
                        aria-label="Buka menu Media dan Layanan"
                        aria-controls="wr-side-drawer"
                        aria-expanded="false"
                    >

                        <span
                            class="wr-drawer-toggle-icon"
                            aria-hidden="true"
                        >
                            <span></span>
                            <span></span>
                            <span></span>
                        </span>

                        <span class="wr-drawer-toggle-text">
                            MENU
                        </span>

                    </button>

                </div>

            </div>

        </nav>

        <!-- =================================================
             BREAKING NEWS
             ================================================= -->

        <div class="wr-breaking-news">

            <div class="wr-container">

                <div class="wr-breaking-inner">


                    <div class="wr-breaking-label">

                        <span class="wr-breaking-dot"></span>

                        BREAKING NEWS

                    </div>


                    <div
                        class="wr-breaking-window"
                        id="wr-breaking-window"
                    >

                        <?php

                        $breaking_query = new WP_Query(
                            array(
                                'post_type'           => 'post',
                                'post_status'         => 'publish',
                                'posts_per_page'      => 5,
                                'ignore_sticky_posts' => true,
                                'orderby'             => 'date',
                                'order'               => 'DESC',
                                'no_found_rows'       => true,
                            )
                        );

                        if ( $breaking_query->have_posts() ) :

                            while ( $breaking_query->have_posts() ) :

                                $breaking_query->the_post();
                                ?>

                                <a
                                    class="wr-breaking-link"
                                    href="<?php the_permalink(); ?>"
                                >
                                    <?php the_title(); ?>
                                </a>

                                <?php

                            endwhile;

                            wp_reset_postdata();

                        else :
                            ?>

                            <span class="wr-breaking-link">
                                WartaRadar
</span>

                            <?php
                        endif;
                        ?>

                    </div>

                </div>

            </div>

        </div>

    </div>

</header>


<!-- =========================================================
     4. SIDE DRAWER
     ========================================================= -->

<aside
    class="wr-side-drawer"
    id="wr-side-drawer"
    aria-hidden="true"
    aria-label="Menu Media dan Layanan"
>

    <div class="wr-side-drawer-panel">


        <!-- =================================================
             DRAWER HEADER
             ================================================= -->

        <div class="wr-side-drawer-header">

            <div>

                <div class="wr-side-drawer-kicker">
                    WARTARADAR
                </div>

                <h2 class="wr-side-drawer-title">
                    Menu
                </h2>

            </div>


            <button
                type="button"
                class="wr-side-drawer-close"
                id="wr-drawer-close"
                aria-label="Tutup menu"
            >
                <span aria-hidden="true">&#215;</span>
            </button>

        </div>


        <!-- =================================================
             DRAWER CONTENT
             ================================================= -->

        <div class="wr-side-drawer-content">


            <!-- =================================================
                 MEDIA
                 ================================================= -->

            <section class="wr-drawer-section">

                <div class="wr-drawer-section-title">

                    <span class="wr-drawer-section-line"></span>

                    <span>MEDIA</span>

                </div>


                <nav
                    class="wr-drawer-menu"
                    aria-label="Media"
                >

                    <?php
                    $media_categories = array(
    'foto'  => 'Foto',
    'video' => 'Video',
);

foreach ( $media_categories as $slug => $label ) :
    ?>

    <a
        class="wr-drawer-link"
        href="<?php echo esc_url( get_category_link( get_category_by_slug( $slug )->term_id ) ); ?>"
    >

        <span class="wr-drawer-link-icon">

            <?php
            if ( 'foto' === $slug ) {
                echo '&#128247;';
            } else {
                echo '&#9654;';
            }
            ?>

        </span>

        <span>
            <?php echo esc_html( $label ); ?>
        </span>

        <span
            class="wr-drawer-link-arrow"
            aria-hidden="true"
        >
            &#8250;
        </span>

    </a>

<?php endforeach; ?>

<a
    class="wr-drawer-link"
    href="<?php echo esc_url( home_url( '/#podcast' ) ); ?>"
>

    <span class="wr-drawer-link-icon">
        &#127908;
    </span>

    <span>
        Podcast
    </span>

    <span class="wr-drawer-link-arrow" aria-hidden="true">
        &#8250;
    </span>

</a>

</nav>

            </section>


            <!-- =================================================
                 LAYANAN
                 ================================================= -->

            <section class="wr-drawer-section">

                <div class="wr-drawer-section-title">

                    <span class="wr-drawer-section-line"></span>

                    <span>LAYANAN</span>

                </div>


                <nav
                    class="wr-drawer-menu"
                    aria-label="Layanan"
                >

                    <?php

                    $service_pages = array(
                        'pasang-iklan'            => 'Pasang Iklan',
                        'kerja-sama-media'       => 'Kerja Sama Media',
                        'kontak'                  => 'Kontak',
                        'tentang-kami'            => 'Tentang Kami',
                        'redaksi'                 => 'Redaksi',
                        'pedoman-media-siber'    => 'Pedoman Media Siber',
                        'kode-etik-jurnalistik'  => 'Kode Etik Jurnalistik',
                        'disclaimer'             => 'Disclaimer',
                        'kebijakan-privasi'      => 'Kebijakan Privasi',
                        'syarat-ketentuan'       => 'Syarat & Ketentuan',
                    );


                    foreach ( $service_pages as $slug => $label ) :

                        $service_page = get_page_by_path( $slug );

                        if ( $service_page ) :
                            ?>

                            <a
                                class="wr-drawer-link"
                                href="<?php echo esc_url( get_permalink( $service_page->ID ) ); ?>"
                            >

                                <span class="wr-drawer-link-icon">
                                    &#8250;
                                </span>

                                <span>
                                    <?php echo esc_html( $label ); ?>
                                </span>

                                <span
                                    class="wr-drawer-link-arrow"
                                    aria-hidden="true"
                                >
                                    &#8250;
                                </span>

                            </a>

                            <?php
                        endif;

                    endforeach;
                    ?>

                </nav>

            </section>


        </div>


        <!-- =================================================
             DRAWER FOOTER
             ================================================= -->

        <div class="wr-side-drawer-footer">

            <span>
                Radar Informasi Terdepan dan Terpercaya
            </span>

        </div>

    </div>

</aside>


<!-- =========================================================
     DRAWER OVERLAY
     ========================================================= -->

<div
    class="wr-drawer-overlay"
    id="wr-drawer-overlay"
    aria-hidden="true"
></div>


<!-- =========================================================
     HEADER INTERACTION
     ========================================================= -->

<script>
document.addEventListener('DOMContentLoaded', function () {

    /* =====================================================
     * ELEMENT REFERENCES
     * ===================================================== */

    const navSystem =
        document.getElementById('wr-nav-system');

    const navInner =
        document.getElementById('wr-nav-scroll');

    const breakingWindow =
        document.getElementById('wr-breaking-window');

    const drawer =
        document.getElementById('wr-side-drawer');

    const drawerPanel =
        drawer
            ? drawer.querySelector('.wr-side-drawer-panel')
            : null;

    const drawerToggle =
        document.getElementById('wr-drawer-toggle');

    const drawerClose =
        document.getElementById('wr-drawer-close');

    const drawerOverlay =
        document.getElementById('wr-drawer-overlay');


    /* =====================================================
     * NAVIGATION AUTO SHOW / HIDE
     * ===================================================== */

    if (navSystem) {

        let lastScrollY = window.scrollY;
        let ticking = false;

        const triggerDistance = 80;


        function updateNavigation() {

            const currentScrollY = window.scrollY;


            if (currentScrollY <= triggerDistance) {

                navSystem.classList.remove(
                    'wr-nav-active'
                );

                navSystem.classList.remove(
                    'wr-nav-hidden'
                );

                lastScrollY = currentScrollY;
                ticking = false;

                return;
            }


            if (currentScrollY > lastScrollY) {

                navSystem.classList.add(
                    'wr-nav-active'
                );

                navSystem.classList.add(
                    'wr-nav-hidden'
                );

            } else if (currentScrollY < lastScrollY) {

                navSystem.classList.add(
                    'wr-nav-active'
                );

                navSystem.classList.remove(
                    'wr-nav-hidden'
                );

            }


            lastScrollY = currentScrollY;
            ticking = false;

        }


        window.addEventListener(
            'scroll',
            function () {

                if (!ticking) {

                    window.requestAnimationFrame(
                        updateNavigation
                    );

                    ticking = true;

                }

            },
            {
                passive: true
            }
        );


        document.addEventListener(
            'mousemove',
            function (event) {

                if (
                    event.clientY <= 10 &&
                    window.scrollY > triggerDistance
                ) {

                    navSystem.classList.add(
                        'wr-nav-active'
                    );

                    navSystem.classList.remove(
                        'wr-nav-hidden'
                    );

                }

            }
        );

    }


    /* =====================================================
     * HORIZONTAL NAVIGATION
     * ===================================================== */

    if (navInner) {

        let isDragging = false;
        let startX = 0;
        let startScrollLeft = 0;


        navInner.addEventListener(
            'wheel',
            function (event) {

                const maxScroll =
                    navInner.scrollWidth -
                    navInner.clientWidth;


                if (maxScroll <= 0) {
                    return;
                }


                const verticalMovement =
                    Math.abs(event.deltaY);

                const horizontalMovement =
                    Math.abs(event.deltaX);


                if (
                    verticalMovement > 0 ||
                    horizontalMovement > 0
                ) {

                    const movement =
                        horizontalMovement >
                        verticalMovement
                            ? event.deltaX
                            : event.deltaY;


                    navInner.scrollLeft =
                        Math.max(
                            0,
                            Math.min(
                                maxScroll,
                                navInner.scrollLeft + movement
                            )
                        );


                    event.preventDefault();

                }

            },
            {
                passive: false
            }
        );


        navInner.addEventListener(
            'mousedown',
            function (event) {

                if (event.button !== 0) {
                    return;
                }


                isDragging = true;

                startX = event.pageX;

                startScrollLeft =
                    navInner.scrollLeft;


                navInner.classList.add(
                    'wr-nav-dragging'
                );

            }
        );


        window.addEventListener(
            'mousemove',
            function (event) {

                if (!isDragging) {
                    return;
                }


                const distance =
                    event.pageX - startX;


                navInner.scrollLeft =
                    startScrollLeft - distance;

            }
        );


        window.addEventListener(
            'mouseup',
            function () {

                if (!isDragging) {
                    return;
                }


                isDragging = false;

                navInner.classList.remove(
                    'wr-nav-dragging'
                );

            }
        );


        navInner.addEventListener(
            'dragstart',
            function (event) {

                event.preventDefault();

            }
        );

    }


    /* =====================================================
     * SIDE DRAWER
     * ===================================================== */

    if (
        drawer &&
        drawerPanel &&
        drawerToggle &&
        drawerClose &&
        drawerOverlay
    ) {

        let drawerOpen = false;


        function openDrawer() {

            drawerOpen = true;

            drawer.classList.add(
                'wr-side-drawer-open'
            );

            drawerOverlay.classList.add(
                'wr-drawer-overlay-visible'
            );

            drawer.setAttribute(
                'aria-hidden',
                'false'
            );

            drawerOverlay.setAttribute(
                'aria-hidden',
                'false'
            );

            drawerToggle.setAttribute(
                'aria-expanded',
                'true'
            );

            document.body.classList.add(
                'wr-drawer-is-open'
            );

        }


        function closeDrawer() {

            drawerOpen = false;

            drawer.classList.remove(
                'wr-side-drawer-open'
            );

            drawerOverlay.classList.remove(
                'wr-drawer-overlay-visible'
            );

            drawer.setAttribute(
                'aria-hidden',
                'true'
            );

            drawerOverlay.setAttribute(
                'aria-hidden',
                'true'
            );

            drawerToggle.setAttribute(
                'aria-expanded',
                'false'
            );

            document.body.classList.remove(
                'wr-drawer-is-open'
            );

        }


        drawerToggle.addEventListener(
            'click',
            function () {

                if (drawerOpen) {
                    closeDrawer();
                } else {
                    openDrawer();
                }

            }
        );


        drawerClose.addEventListener(
            'click',
            closeDrawer
        );


        drawerOverlay.addEventListener(
            'click',
            closeDrawer
        );


        /*
         * Tautan di drawer: tutup drawer.
         * Untuk anchor dalam halaman (mis. Podcast → #podcast) ini perlu
         * supaya panel tidak menutupi section tujuan.
         */
        drawer.addEventListener(
            'click',
            function (event) {

                const link = event.target.closest(
                    '.wr-drawer-link'
                );

                if (link) {
                    closeDrawer();
                }

            }
        );


        document.addEventListener(
            'keydown',
            function (event) {

                if (
                    event.key === 'Escape' &&
                    drawerOpen
                ) {

                    closeDrawer();

                }

            }
        );


        /* =================================================
         * SWIPE DARI TEPI KANAN
         * ================================================= */

        let touchStartX = 0;
        let touchStartY = 0;
        let touchTracking = false;


        document.addEventListener(
            'touchstart',
            function (event) {

                if (
                    !event.touches ||
                    !event.touches.length
                ) {
                    return;
                }


                const touch =
                    event.touches[0];


                touchStartX =
                    touch.clientX;

                touchStartY =
                    touch.clientY;


                touchTracking =
                    touchStartX >=
                    window.innerWidth - 28;

            },
            {
                passive: true
            }
        );


        document.addEventListener(
            'touchend',
            function (event) {

                if (!touchTracking) {
                    return;
                }


                touchTracking = false;


                if (
                    !event.changedTouches ||
                    !event.changedTouches.length
                ) {
                    return;
                }


                const touch =
                    event.changedTouches[0];


                const distanceX =
                    touch.clientX -
                    touchStartX;

                const distanceY =
                    Math.abs(
                        touch.clientY -
                        touchStartY
                    );


                if (
                    distanceX < -60 &&
                    distanceY < 100
                ) {

                    openDrawer();

                }

            },
            {
                passive: true
            }
        );


        /* =================================================
         * SWIPE KELUAR UNTUK MENUTUP DRAWER
         * ================================================= */

        let drawerTouchStartX = 0;
        let drawerTouchStartY = 0;


        drawerPanel.addEventListener(
            'touchstart',
            function (event) {

                if (
                    !event.touches ||
                    !event.touches.length
                ) {
                    return;
                }


                drawerTouchStartX =
                    event.touches[0].clientX;

                drawerTouchStartY =
                    event.touches[0].clientY;

            },
            {
                passive: true
            }
        );


        drawerPanel.addEventListener(
            'touchend',
            function (event) {

                if (
                    !event.changedTouches ||
                    !event.changedTouches.length
                ) {
                    return;
                }


                const touch =
                    event.changedTouches[0];


                const distanceX =
                    touch.clientX -
                    drawerTouchStartX;

                const distanceY =
                    Math.abs(
                        touch.clientY -
                        drawerTouchStartY
                    );


                if (
                    distanceX > 70 &&
                    distanceY < 100
                ) {

                    closeDrawer();

                }

            },
            {
                passive: true
            }
        );

    }


    /* =====================================================
     * BREAKING NEWS RUNNING TEXT
     * ===================================================== */

    if (breakingWindow) {

        const headlines =
            breakingWindow.querySelectorAll(
                '.wr-breaking-link'
            );

        if (headlines.length > 0) {

            const track =
                document.createElement('div');

            track.className =
                'wr-breaking-running-track';

            track.style.display =
                'inline-flex';

            track.style.width =
                'max-content';

            track.style.minWidth =
                'max-content';

            track.style.alignItems =
                'center';

            track.style.whiteSpace =
                'nowrap';

            track.style.willChange =
                'transform';

            headlines.forEach(
                function (headline, index) {

                    headline.style.display =
                        'inline-flex';

                    headline.style.width =
                        'auto';

                    headline.style.flex =
                        '0 0 auto';

                    track.appendChild(
                        headline
                    );

                    if (
                        index <
                        headlines.length - 1
                    ) {

                        const separator =
                            document.createElement('span');

                        separator.className =
                            'wr-breaking-running-separator';

                        separator.innerHTML =
                            '&bull;';

                        separator.style.display =
                            'inline-block';

                        separator.style.margin =
                            '0 18px';

                        separator.style.flex =
                            '0 0 auto';

                        separator.style.color =
                            'var(--wr-blue)';

                        separator.style.fontWeight =
                            '900';

                        track.appendChild(
                            separator
                        );

                    }

                }
            );

            breakingWindow.innerHTML = '';

            breakingWindow.appendChild(
                track
            );

            let position =
                breakingWindow.offsetWidth;

            const speed = 0.7;

            function moveBreakingNews() {

                position -= speed;

                const trackWidth =
                    track.offsetWidth;

                if (
                    position <
                    -trackWidth
                ) {

                    position =
                        breakingWindow.offsetWidth;

                }

                track.style.transform =
                    'translate3d(' +
                    position +
                    'px, 0, 0)';

                window.requestAnimationFrame(
                    moveBreakingNews
                );

            }

            moveBreakingNews();

        }

    }


});
</script>

