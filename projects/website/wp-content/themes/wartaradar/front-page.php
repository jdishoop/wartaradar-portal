<?php
/**
 * WartaRadar
 * Front Page - Clean Final
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

get_header();

/* =====================================================
 * INTEGRASI EDITORIAL PLUGIN MANAJEMEN JURNAL
 * ===================================================== */
$editorial_data = function_exists('wrmj_get_homepage_editorial_data')
    ? wrmj_get_homepage_editorial_data()
    : array('headline_id' => 0, 'editor_pick_ids' => array());

$headline_id  = absint($editorial_data['headline_id'] ?? 0);
$editor_picks = array_map('absint', (array) ($editorial_data['editor_pick_ids'] ?? array()));
$hero_post_ids = array_values(array_unique(array_filter(array_merge(array($headline_id), $editor_picks))));
$hero_post_ids = array_slice($hero_post_ids, 0, 5);

/* Kunci meta Podcast dari plugin Core (fallback bila plugin nonaktif). */
$wr_podcast_meta_key = defined( 'WARTARADAR_META_IS_PODCAST' )
    ? WARTARADAR_META_IS_PODCAST
    : '_wartaradar_is_podcast';

$wr_podcast_audio_meta_key = defined( 'WARTARADAR_META_PODCAST_AUDIO_URL' )
    ? WARTARADAR_META_PODCAST_AUDIO_URL
    : '_wartaradar_podcast_audio_url';

/* =====================================================
 * FILTER KONTEN MEDIA DARI BERITA UMUM
 * ===================================================== */

$wr_home_media_category_ids = array_filter(
    array(
        get_category_by_slug( 'foto' )
            ? (int) get_category_by_slug( 'foto' )->term_id
            : 0,
        get_category_by_slug( 'video' )
            ? (int) get_category_by_slug( 'video' )->term_id
            : 0,
    )
);

$wr_home_default_category_id = (int) get_option( 'default_category' );

$wr_home_non_media_category_ids = get_terms(
    array(
        'taxonomy'   => 'category',
        'hide_empty' => false,
        'fields'     => 'ids',
        'exclude'    => array_merge(
            $wr_home_media_category_ids,
            array( $wr_home_default_category_id )
        ),
    )
);

if ( is_wp_error( $wr_home_non_media_category_ids ) ) {
    $wr_home_non_media_category_ids = array();
}

$wr_home_news_tax_query = array(
    'relation' => 'OR',

    // Artikel yang tidak berkategori Foto maupun Video.
    array(
        'taxonomy' => 'category',
        'field'    => 'term_id',
        'terms'    => $wr_home_media_category_ids,
        'operator' => 'NOT IN',
    ),

    // Artikel berkategori Foto/Video yang juga memiliki kategori berita lain.
    array(
        'taxonomy' => 'category',
        'field'    => 'term_id',
        'terms'    => $wr_home_non_media_category_ids,
        'operator' => 'IN',
    ),
);

$wr_home_non_media_meta_query = array(
    'relation' => 'OR',

    array(
        'key'     => $wr_podcast_meta_key,
        'compare' => 'NOT EXISTS',
    ),

    array(
        'key'     => $wr_podcast_meta_key,
        'value'   => '1',
        'compare' => '!=',
    ),
);
?>

<main class="wr-main">

    <div class="wr-container">

        <!-- =====================================================
             BERITA UTAMA (HEADLINE HORIZONTAL)
        ====================================================== -->
        <section class="wr-home-section wr-section-headline">

            <div class="wr-section-heading">
                <h2>Headline</h2>
            </div>

            <?php
            $wr_hero_args = array(
                'post_type'           => 'post',
                'post_status'         => 'publish',
                'posts_per_page'      => 5,
                'ignore_sticky_posts' => true,
                'tax_query'          => $wr_home_news_tax_query,
                'meta_query'          => $wr_home_non_media_meta_query,
            );

            // Jika ada pilihan editorial dari plugin manajemen jurnal
            if ( ! empty( $hero_post_ids ) ) {
                $wr_hero_args['post__in'] = $hero_post_ids;
                $wr_hero_args['orderby']  = 'post__in';
            }

            $wr_hero = new WP_Query( $wr_hero_args );

            // Kumpulan data slide: 1 berita utama + 4 sorotan redaksi.
            $hero_posts = array();

            if ( $wr_hero->have_posts() ) {
                while ( $wr_hero->have_posts() ) : $wr_hero->the_post();

                    $wr_slide_cats    = get_the_category();
                    $wr_slide_excerpt = get_the_excerpt();

                    if ( '' === trim( (string) $wr_slide_excerpt ) ) {
                        $wr_slide_excerpt = wp_strip_all_tags( get_the_content() );
                    }

                    $wr_slide_type = 'pick';

                    if ( $headline_id && get_the_ID() === $headline_id ) {
                        $wr_slide_type = 'headline';
                    } elseif ( ! $headline_id && 0 === count( $hero_posts ) ) {
                        $wr_slide_type = 'headline';
                    }

                    $hero_posts[] = array(
                        'id'        => get_the_ID(),
                        'permalink' => get_the_permalink(),
                        'title'     => get_the_title(),
                        'excerpt'   => wp_trim_words( $wr_slide_excerpt, 24, '…' ),
                        'author'    => get_the_author(),
                        'date'      => get_the_date( 'd F Y' ),
                        'time'      => get_the_date( 'H:i' ),
                        'category'  => ! empty( $wr_slide_cats ) ? esc_html( $wr_slide_cats[0]->name ) : 'BERITA',
                        'type'      => $wr_slide_type,
                        'thumbnail' => wartaradar_get_article_thumbnail_html( 'full', 'eager' ),
                    );

                endwhile;
                wp_reset_postdata();
            }

            /*
             * Pelengkap: bila redaksi baru memilih kurang dari 4 sorotan,
             * sisa slot diisi berita terbaru supaya box tetap berisi 5 berita.
             */
            if ( count( $hero_posts ) < 5 ) {

                $wr_slide_taken_ids = wp_list_pluck( $hero_posts, 'id' );

                $wr_fill_args = array(
                    'post_type'           => 'post',
                    'post_status'         => 'publish',
                    'posts_per_page'      => 5 - count( $hero_posts ),
                    'ignore_sticky_posts' => true,
                    'post__not_in'        => array_map( 'absint', $wr_slide_taken_ids ),
                    'tax_query'           => $wr_home_news_tax_query,
                    'meta_query'          => $wr_home_non_media_meta_query,
                );

                $wr_fill = new WP_Query( $wr_fill_args );

                if ( $wr_fill->have_posts() ) {
                    while ( $wr_fill->have_posts() ) : $wr_fill->the_post();

                        if ( count( $hero_posts ) >= 5 ) {
                            break;
                        }

                        $wr_fill_cats    = get_the_category();
                        $wr_fill_excerpt = get_the_excerpt();

                        if ( '' === trim( (string) $wr_fill_excerpt ) ) {
                            $wr_fill_excerpt = wp_strip_all_tags( get_the_content() );
                        }

                        $hero_posts[] = array(
                            'id'        => get_the_ID(),
                            'permalink' => get_the_permalink(),
                            'title'     => get_the_title(),
                            'excerpt'   => wp_trim_words( $wr_fill_excerpt, 24, '…' ),
                            'author'    => get_the_author(),
                            'date'      => get_the_date( 'd F Y' ),
                            'time'      => get_the_date( 'H:i' ),
                            'category'  => ! empty( $wr_fill_cats ) ? esc_html( $wr_fill_cats[0]->name ) : 'BERITA',
                            'type'      => 'latest',
                            'thumbnail' => wartaradar_get_article_thumbnail_html( 'full', 'eager' ),
                        );

                    endwhile;
                    wp_reset_postdata();
                }
            }

            // Sinkronkan daftar ID agar tidak tampil ulang di section lain.
            $hero_post_ids = array_map( 'absint', wp_list_pluck( $hero_posts, 'id' ) );
            ?>
            
            <?php if ( ! empty( $hero_posts ) ) : ?>
            
            <!-- SLIDE OTOMATIS: 1 Berita Utama + 4 Sorotan Redaksi -->
            <div
                class="wr-slider"
                data-wr-slider
                data-interval="6000"
                data-pause-hover="true"
                role="region"
                aria-roledescription="carousel"
                aria-label="Headline berita utama"
                tabindex="0"
            >

                <div class="wr-slider__viewport">
                    <div class="wr-slider__track">

                        <?php foreach ( $hero_posts as $wr_slide_index => $wr_slide ) : ?>

                            <article
                                class="wr-slide<?php echo 0 === $wr_slide_index ? ' is-active' : ''; ?>"
                                data-slide-index="<?php echo (int) $wr_slide_index; ?>"
                                role="group"
                                aria-roledescription="slide"
                                aria-label="<?php echo esc_attr( sprintf( 'Slide %1$d dari %2$d', $wr_slide_index + 1, count( $hero_posts ) ) ); ?>"
                                aria-hidden="<?php echo 0 === $wr_slide_index ? 'false' : 'true'; ?>"
                            >
                                <a class="wr-slide__link" href="<?php echo esc_url( $wr_slide['permalink'] ); ?>">

                                    <div class="wr-slide__media">
                                        <?php if ( ! empty( $wr_slide['thumbnail'] ) ) : ?>
                                            <?php echo wp_kses_post( $wr_slide['thumbnail'] ); ?>
                                        <?php else : ?>
                                            <div class="wr-slide__media-fallback"></div>
                                        <?php endif; ?>
                                    </div>

                                    <div class="wr-slide__shade" aria-hidden="true"></div>

                                    <div class="wr-slide__content">

                                        <?php
                                        $wr_badge_class = 'wr-slide__badge--pick';
                                        $wr_badge_text  = 'Sorotan Redaksi';

                                        if ( 'headline' === $wr_slide['type'] ) {
                                            $wr_badge_class = 'wr-slide__badge--main';
                                            $wr_badge_text  = '★ Berita Utama';
                                        } elseif ( 'latest' === $wr_slide['type'] ) {
                                            $wr_badge_text = 'Berita Terbaru';
                                        }
                                        ?>

                                        <span class="wr-slide__badge <?php echo esc_attr( $wr_badge_class ); ?>">
                                            <?php echo esc_html( $wr_badge_text ); ?>
                                        </span>

                                        <h3 class="wr-slide__title">
                                            <?php echo esc_html( $wr_slide['title'] ); ?>
                                        </h3>

                                        <p class="wr-slide__excerpt">
                                            <?php echo esc_html( $wr_slide['excerpt'] ); ?>
                                        </p>

                                        <div class="wr-slide__meta">
                                            <span class="wr-slide__avatar" aria-hidden="true">
                                                <?php echo esc_html( strtoupper( function_exists( 'mb_substr' ) ? mb_substr( $wr_slide['author'], 0, 1 ) : substr( $wr_slide['author'], 0, 1 ) ) ); ?>
                                            </span>
                                            <span class="wr-slide__author"><?php echo esc_html( $wr_slide['author'] ); ?></span>
                                            <span class="wr-slide__sep" aria-hidden="true">&bull;</span>
                                            <span class="wr-slide__cat"><?php echo esc_html( $wr_slide['category'] ); ?></span>
                                            <span class="wr-slide__sep" aria-hidden="true">&bull;</span>
                                            <time class="wr-slide__date"><?php echo esc_html( $wr_slide['date'] ); ?> &middot; <?php echo esc_html( $wr_slide['time'] ); ?> WIB</time>
                                        </div>

                                    </div>

                                </a>
                            </article>

                        <?php endforeach; ?>

                    </div>
                </div>

                <?php if ( count( $hero_posts ) > 1 ) : ?>

                    <button type="button" class="wr-slider__nav wr-slider__nav--prev" data-slider-prev aria-label="Berita sebelumnya">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 18l-6-6 6-6"/></svg>
                    </button>

                    <button type="button" class="wr-slider__nav wr-slider__nav--next" data-slider-next aria-label="Berita berikutnya">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 18l6-6-6-6"/></svg>
                    </button>

                    <div class="wr-slider__dots" data-slider-dots role="tablist" aria-label="Pilih berita utama">
                        <?php foreach ( $hero_posts as $wr_slide_index => $wr_slide ) : ?>
                            <button
                                type="button"
                                class="wr-slider__dot<?php echo 0 === $wr_slide_index ? ' is-active' : ''; ?>"
                                data-slide-to="<?php echo (int) $wr_slide_index; ?>"
                                role="tab"
                                aria-selected="<?php echo 0 === $wr_slide_index ? 'true' : 'false'; ?>"
                                aria-label="<?php echo esc_attr( sprintf( 'Berita %1$d: %2$s', $wr_slide_index + 1, wp_trim_words( $wr_slide['title'], 8, '…' ) ) ); ?>"
                            ></button>
                        <?php endforeach; ?>
                    </div>

                    <div class="wr-slider__progress" aria-hidden="true"><span data-slider-progress></span></div>

                <?php endif; ?>

            </div>

            <?php else : ?>
            
                <div class="p-12 text-center bg-gradient-to-br from-blue-50 to-cyan-50 rounded-2xl border-2 border-dashed border-blue-200">
                    <svg class="w-16 h-16 text-blue-200 mx-auto mb-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M19 20H5a2 2 0 01-2-2V6a2 2 0 012-2h10a2 2 0 012 2v1m2 13a2 2 0 01-2-2V7m2 13a2 2 0 002-2V9a2 2 0 00-2-2h-2m-4-3H9M7 16h6M7 8h6v4H7V8z"></path></svg>
                    <p class="text-blue-400 font-medium text-lg">Belum ada headline</p>
                </div>
            
            <?php endif; ?>

            <!-- IKLAN HERO (di bawah headline) -->
            <?php wartaradar_render_ad_slot( 'hero', 'wr-ad-slot--banner' ); ?>

        </section>


        <!-- =====================================================
             BERITA TERBARU + SIDEBAR
        ====================================================== -->
        <section class="wr-home-section">

            <div class="wr-home-columns">

                <!-- FEED BERITA -->
                <div class="wr-home-feed">

                    <div class="wr-section-heading">
                        <h2>Berita Terbaru</h2>
                    </div>

                    <?php
                    $wr_latest = new WP_Query(
                        array(
                            'post_type'           => 'post',
                            'post_status'         => 'publish',
                            'posts_per_page'      => 8,
                            'tax_query'          => $wr_home_news_tax_query,
                            'meta_query'          => $wr_home_non_media_meta_query,
                            'post__not_in'        => !empty($hero_post_ids) ? $hero_post_ids : array(),
                            'ignore_sticky_posts' => true,
                        )
                    );
                    ?>

                    <?php if ( $wr_latest->have_posts() ) : ?>

                        <div class="wr-post-feed">

                            <?php while ( $wr_latest->have_posts() ) : $wr_latest->the_post(); ?>

                                <article class="wr-feed-item">

                                    <?php
                                    $wr_thumbnail = wartaradar_get_article_thumbnail_html(
                                        'medium',
                                        'lazy'
                                    );
                                    ?>

                                    <?php if ( $wr_thumbnail ) : ?>

                                        <a
                                            class="wr-feed-thumb"
                                            href="<?php the_permalink(); ?>"
                                            aria-label="<?php echo esc_attr( get_the_title() ); ?>"
                                        >
                                            <?php echo wp_kses_post( $wr_thumbnail ); ?>
                                        </a>

                                    <?php else : ?>

                                        <a
                                            class="wr-feed-thumb"
                                            href="<?php the_permalink(); ?>"
                                            aria-label="<?php echo esc_attr( get_the_title() ); ?>"
                                        >
                                            <div class="wr-no-image">
                                                WartaRadar
                                            </div>
                                        </a>

                                    <?php endif; ?>

                                    <div class="wr-feed-content">

                                        <div class="wr-post-category">
                                            <?php
                                            $categories = get_the_category();

                                            if ( ! empty( $categories ) ) {
                                                echo esc_html( $categories[0]->name );
                                            }
                                            ?>
                                        </div>

                                        <h3 class="wr-feed-title">
                                            <a href="<?php the_permalink(); ?>">
                                                <?php the_title(); ?>
                                            </a>
                                        </h3>

                                        <?php
                                        $wr_feed_excerpt = get_the_excerpt();

                                        if ( '' === trim( (string) $wr_feed_excerpt ) ) {
                                            $wr_feed_excerpt = wp_strip_all_tags( get_the_content() );
                                        }

                                        $wr_feed_excerpt = wp_trim_words( $wr_feed_excerpt, 22, '…' );
                                        ?>

                                        <?php if ( '' !== trim( (string) $wr_feed_excerpt ) ) : ?>
                                            <p class="wr-feed-excerpt">
                                                <?php echo esc_html( $wr_feed_excerpt ); ?>
                                            </p>
                                        <?php endif; ?>

                                        <div class="wr-post-meta">

                                            <span class="wr-feed-author">
                                                Oleh
                                                <a
                                                    href="<?php echo esc_url(
                                                        get_author_posts_url(
                                                            get_the_author_meta( 'ID' )
                                                        )
                                                    ); ?>"
                                                >
                                                    <?php echo esc_html( get_the_author() ); ?>
                                                </a>
                                            </span>

                                            &nbsp;&bull;&nbsp;

                                            <time
                                                datetime="<?php echo esc_attr( get_the_date( 'c' ) ); ?>"
                                            >
                                                <?php
                                                echo esc_html(
                                                    wp_date(
                                                        'd F Y',
                                                        get_post_timestamp()
                                                    )
                                                );
                                                ?>

                                                &nbsp;&bull;&nbsp;

                                                <?php
                                                echo esc_html(
                                                    wp_date(
                                                        'H:i',
                                                        get_post_timestamp()
                                                    )
                                                );
                                                ?>

                                                WIB
                                            </time>

                                        </div>

                                    </div>

                                </article>

                            <?php endwhile; ?>

                        </div>

                    <?php else : ?>

                        <div class="wr-empty-state">
                            Belum ada berita terbaru.
                        </div>

                    <?php endif; ?>

                    <?php wp_reset_postdata(); ?>

                    <!-- IKLAN FEED -->
                    <?php wartaradar_render_ad_slot( 'feed', 'wr-ad-slot--banner' ); ?>

                </div>


                <!-- SIDEBAR -->
                <aside class="wr-home-sidebar">

                    <!-- TERPOPULER -->
                    <div class="wr-sidebar-box wr-sidebar-popular-box">

                        <div class="wr-section-heading wr-section-heading-small">
                            <h2>Terpopuler</h2>
                        </div>


                        <!-- PALING BANYAK DILIHAT -->
                        <div class="wr-sidebar-stat">

                            <h3 class="wr-sidebar-stat-title">
                                Paling Banyak Dilihat
                            </h3>

                            <?php
                            $wr_sidebar_views = new WP_Query(
                                array(
                                    'post_type'           => 'post',
                                    'post_status'         => 'publish',
                                    'posts_per_page'      => 4,
                                    'meta_key'            => '_wartaradar_views',
                                    'orderby'             => 'meta_value_num',
                                    'order'               => 'DESC',
                                    'tax_query'          => $wr_home_news_tax_query,
                                    'meta_query'          => $wr_home_non_media_meta_query,
                                    'ignore_sticky_posts' => true,
                                )
                            );
                            ?>

                            <?php if ( $wr_sidebar_views->have_posts() ) : ?>

                                <ol class="wr-sidebar-popular-list">

                                    <?php $wr_sidebar_view_number = 1; ?>

                                    <?php while ( $wr_sidebar_views->have_posts() ) : $wr_sidebar_views->the_post(); ?>

                                        <?php
                                        $wr_sidebar_view_count = absint(
                                            get_post_meta(
                                                get_the_ID(),
                                                '_wartaradar_views',
                                                true
                                            )
                                        );

                                        $wr_sidebar_thumbnail = wartaradar_get_article_thumbnail_html(
                                            'thumbnail',
                                            'lazy'
                                        );
                                        ?>

                                        <li class="wr-sidebar-popular-item">

                                            <span class="wr-sidebar-popular-number">
                                                <?php echo esc_html( $wr_sidebar_view_number ); ?>
                                            </span>

                                            <div class="wr-sidebar-popular-thumb">

                                                <?php if ( $wr_sidebar_thumbnail ) : ?>

                                                    <a
                                                        href="<?php the_permalink(); ?>"
                                                        aria-label="<?php echo esc_attr( get_the_title() ); ?>"
                                                    >
                                                        <?php echo $wr_sidebar_thumbnail; ?>
                                                    </a>

                                                <?php endif; ?>

                                            </div>

                                            <div class="wr-sidebar-popular-content">

                                                <h4>
                                                    <a href="<?php the_permalink(); ?>">
                                                        <?php the_title(); ?>
                                                    </a>
                                                </h4>

                                                <div class="wr-sidebar-popular-meta">
                                                    <?php
                                                    echo esc_html(
                                                        number_format_i18n(
                                                            $wr_sidebar_view_count
                                                        )
                                                    );
                                                    ?>
                                                    views
                                                </div>

                                            </div>

                                        </li>

                                        <?php $wr_sidebar_view_number++; ?>

                                    <?php endwhile; ?>

                                </ol>

                            <?php else : ?>

                                <div class="wr-empty-state">
                                    Belum ada data kunjungan.
                                </div>

                            <?php endif; ?>

                            <?php wp_reset_postdata(); ?>

                        </div>


                        <!-- PEMBATAS -->
                        <div class="wr-sidebar-stat-divider" aria-hidden="true"></div>


                        <!-- SLOT IKLAN 1 (di atas Paling Banyak Komentar) -->
                        <?php wartaradar_render_ad_slot( 'sidebar', 'wr-ad-slot--inline' ); ?>


                        <!-- PALING BANYAK KOMENTAR -->
                        <div class="wr-sidebar-stat">

                            <h3 class="wr-sidebar-stat-title">
                                Paling Banyak Komentar
                            </h3>

                            <?php
                            $wr_sidebar_comments = new WP_Query(
                                array(
                                    'post_type'           => 'post',
                                    'post_status'         => 'publish',
                                    'posts_per_page'      => 4,
                                    'orderby'             => 'comment_count',
                                    'order'               => 'DESC',
                                    'tax_query'          => $wr_home_news_tax_query,
                                    'meta_query'          => $wr_home_non_media_meta_query,
                                    'ignore_sticky_posts' => true,
                                )
                            );
                            ?>

                            <?php if ( $wr_sidebar_comments->have_posts() ) : ?>

                                <ol class="wr-sidebar-popular-list">

                                    <?php $wr_sidebar_comment_number = 1; ?>

                                    <?php while ( $wr_sidebar_comments->have_posts() ) : $wr_sidebar_comments->the_post(); ?>

                                        <?php
                                        $wr_sidebar_comment_count = absint(
                                            get_comments_number()
                                        );

                                        $wr_sidebar_thumbnail = wartaradar_get_article_thumbnail_html(
                                            'thumbnail',
                                            'lazy'
                                        );
                                        ?>

                                        <li class="wr-sidebar-popular-item">

                                            <span class="wr-sidebar-popular-number">
                                                <?php echo esc_html( $wr_sidebar_comment_number ); ?>
                                            </span>

                                            <div class="wr-sidebar-popular-thumb">

                                                <?php if ( $wr_sidebar_thumbnail ) : ?>

                                                    <a
                                                        href="<?php the_permalink(); ?>"
                                                        aria-label="<?php echo esc_attr( get_the_title() ); ?>"
                                                    >
                                                        <?php echo $wr_sidebar_thumbnail; ?>
                                                    </a>

                                                <?php endif; ?>

                                            </div>

                                            <div class="wr-sidebar-popular-content">

                                                <h4>
                                                    <a href="<?php the_permalink(); ?>">
                                                        <?php the_title(); ?>
                                                    </a>
                                                </h4>

                                                <div class="wr-sidebar-popular-meta">
                                                    <?php
                                                    echo esc_html(
                                                        number_format_i18n(
                                                            $wr_sidebar_comment_count
                                                        )
                                                    );
                                                    ?>
                                                    komentar
                                                </div>

                                            </div>

                                        </li>

                                        <?php $wr_sidebar_comment_number++; ?>

                                    <?php endwhile; ?>

                                </ol>

                            <?php else : ?>

                                <div class="wr-empty-state">
                                    Belum ada data komentar.
                                </div>

                            <?php endif; ?>

                            <?php wp_reset_postdata(); ?>

                        </div>

                    </div>


                    <!-- SLOT IKLAN 2 (paling bawah sidebar) -->
                    <?php wartaradar_render_ad_slot( 'sidebar_2', 'wr-ad-slot--bottom' ); ?>

                </aside>

            </div>

        </section>


        <!-- =====================================================
             IKLAN MID CONTENT (antara berita dan foto)
        ====================================================== -->
        <div class="wr-home-section wr-section-mid-content">
            <?php wartaradar_render_ad_slot( 'mid_content', 'wr-ad-slot--banner' ); ?>
        </div>


<!-- =====================================================
             FOTO
        ====================================================== -->
        <section class="wr-home-section wr-section-foto">

            <div class="wr-section-heading">

                <h2>Foto</h2>

                <?php
                $wr_foto_term = get_category_by_slug( 'foto' );

                if ( $wr_foto_term ) :
                    ?>

                    <a
                        class="wr-section-more"
                        href="<?php echo esc_url( get_category_link( $wr_foto_term ) ); ?>"
                    >
                        Lihat Semua
                        <span aria-hidden="true">&#8594;</span>
                    </a>

                <?php endif; ?>

            </div>

            <?php wartaradar_render_media_carousel( 'foto', 'Foto', 'foto' ); ?>

            <!-- IKLAN FOTO -->
            <?php wartaradar_render_ad_slot( 'foto', 'wr-ad-slot--banner' ); ?>

        </section>


        <!-- =====================================================
             VIDEO
        ====================================================== -->
        <section class="wr-home-section wr-section-video">

            <div class="wr-section-heading">

                <h2>Video</h2>

                <?php
                $wr_video_term = get_category_by_slug( 'video' );

                if ( $wr_video_term ) :
                    ?>

                    <a
                        class="wr-section-more"
                        href="<?php echo esc_url( get_category_link( $wr_video_term ) ); ?>"
                    >
                        Lihat Semua
                        <span aria-hidden="true">&#8594;</span>
                    </a>

                <?php endif; ?>

            </div>

            <?php wartaradar_render_media_carousel( 'video', 'Video', 'video' ); ?>

            <!-- IKLAN VIDEO -->
            <?php wartaradar_render_ad_slot( 'video', 'wr-ad-slot--banner' ); ?>

        </section>

        <!-- =====================================================
             PODCAST
        ====================================================== -->
        <section class="wr-home-section wr-section-podcast" id="podcast">

            <div class="wr-section-heading">
                <h2>Podcast</h2>
            </div>

            <?php
            $wr_podcast = new WP_Query(
                array(
                    'post_type'           => 'post',
                    'post_status'         => 'publish',
                    'posts_per_page'      => 4,
                    'meta_query'          => array(
                        array(
                            'key'     => $wr_podcast_meta_key,
                            'value'   => '1',
                            'compare' => '=',
                        ),
                    ),
                    'ignore_sticky_posts' => true,
                )
            );

            /*
             * Episode yang tampil di layar: episode pertama.
             * Bila punya audio/video, layar otomatis menjadi player.
             */
            $wr_podcast_featured = null;
            $wr_podcast_audio    = '';
            $wr_podcast_video    = '';
            $wr_podcast_series   = '';
            $wr_podcast_episode  = 0;
            $wr_podcast_has_media = false;

            $wr_podcast_has_posts = $wr_podcast->have_posts();

            if ( $wr_podcast_has_posts ) {

                $wr_podcast_featured = $wr_podcast->posts[0];

                $wr_podcast_audio = trim(
                    (string) get_post_meta(
                        $wr_podcast_featured->ID,
                        $wr_podcast_audio_meta_key,
                        true
                    )
                );

                if ( '' === $wr_podcast_audio ) {
                    $wr_podcast_video = wartaradar_get_podcast_video_embed(
                        $wr_podcast_featured
                    );
                }

                $wr_podcast_has_media = (
                    '' !== $wr_podcast_audio
                    || '' !== $wr_podcast_video
                );

                if ( function_exists( 'wartaradar_core_get_podcast_series_title' ) ) {
                    $wr_podcast_series = (string) wartaradar_core_get_podcast_series_title(
                        $wr_podcast_featured->ID
                    );
                }

                if ( function_exists( 'wartaradar_core_get_podcast_episode' ) ) {
                    $wr_podcast_episode = (int) wartaradar_core_get_podcast_episode(
                        $wr_podcast_featured->ID
                    );
                }
            }
            ?>

            <div class="wr-podcast-shell">

                <!-- LAYAR: nanti otomatis menjadi pemutar video/audio -->
                <div class="wr-podcast-screen<?php echo $wr_podcast_has_posts ? '' : ' is-empty'; ?>">

                    <?php if ( $wr_podcast_featured && '' !== $wr_podcast_video ) : ?>

                        <div class="wr-podcast-screen__embed">
                            <?php echo $wr_podcast_video; ?>
                        </div>

                    <?php elseif ( $wr_podcast_featured ) : ?>

                        <?php
                        $wr_podcast_thumb = get_the_post_thumbnail(
                            $wr_podcast_featured->ID,
                            'large',
                            array(
                                'alt'     => esc_attr( get_the_title( $wr_podcast_featured ) ),
                                'loading' => 'lazy',
                            )
                        );

                        $wr_podcast_permalink = get_permalink( $wr_podcast_featured->ID );
                        ?>

                        <?php if ( $wr_podcast_thumb ) : ?>
                            <div class="wr-podcast-screen__cover">
                                <?php echo $wr_podcast_thumb; ?>
                            </div>
                        <?php endif; ?>

                        <div class="wr-podcast-screen__overlay" aria-hidden="true"></div>

                        <div class="wr-podcast-screen__head">
                            <span class="wr-podcast-tag">
                                <?php echo esc_html( '' !== $wr_podcast_series ? $wr_podcast_series : 'WartaRadar Podcast' ); ?>
                            </span>
                        </div>

                        <div class="wr-podcast-screen__center">

                            <?php if ( $wr_podcast_has_media ) : ?>

                                <a
                                    class="wr-podcast-play"
                                    href="<?php echo esc_url( $wr_podcast_permalink ); ?>"
                                    aria-label="<?php echo esc_attr( 'Putar episode: ' . get_the_title( $wr_podcast_featured ) ); ?>"
                                >
                                    <svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                                        <path d="M8 5.14v13.72c0 .8.87 1.3 1.56.9l10.5-6.86a1.05 1.05 0 000-1.8L9.56 4.24A1.05 1.05 0 008 5.14z"></path>
                                    </svg>
                                </a>

                            <?php else : ?>

                                <a
                                    class="wr-podcast-read"
                                    href="<?php echo esc_url( $wr_podcast_permalink ); ?>"
                                >
                                    Baca artikel
                                </a>

                            <?php endif; ?>

                            <div>
                                <p class="wr-podcast-screen__title">
                                    <?php echo esc_html( get_the_title( $wr_podcast_featured ) ); ?>
                                </p>

                                <p class="wr-podcast-screen__sub">
                                    <?php
                                    $wr_podcast_meta_parts = array();

                                    if ( $wr_podcast_episode > 0 ) {
                                        $wr_podcast_meta_parts[] = 'Episode ' . $wr_podcast_episode;
                                    }

                                    $wr_podcast_meta_parts[] = get_the_date( 'd F Y', $wr_podcast_featured );

                                    echo esc_html( implode( ' • ', $wr_podcast_meta_parts ) );
                                    ?>
                                </p>
                            </div>

                        </div>

                        <?php if ( '' !== $wr_podcast_audio ) : ?>

                            <div class="wr-podcast-screen__bar">

                                <audio
                                    class="wr-podcast-audio"
                                    controls
                                    preload="none"
                                    src="<?php echo esc_url( $wr_podcast_audio ); ?>"
                                ></audio>

                            </div>

                        <?php endif; ?>

                    <?php else : ?>

                        <!-- Tampilan kosong: tetap menarik & siap jadi player -->
                        <div class="wr-podcast-screen__head">
                            <span class="wr-podcast-tag">WartaRadar Podcast</span>
                        </div>

                        <div class="wr-podcast-screen__center">

                            <span class="wr-podcast-play is-disabled" aria-hidden="true">
                                <svg viewBox="0 0 24 24" fill="currentColor">
                                    <path d="M8 5.14v13.72c0 .8.87 1.3 1.56.9l10.5-6.86a1.05 1.05 0 000-1.8L9.56 4.24A1.05 1.05 0 008 5.14z"></path>
                                </svg>
                            </span>

                            <div>
                                <p class="wr-podcast-screen__title">Studio Podcast</p>
                                <p class="wr-podcast-screen__sub">
                                    Segera hadir — siap tayang sebagai video maupun audio
                                </p>
                            </div>

                            <div class="wr-podcast-eq" aria-hidden="true">
                                <span></span><span></span><span></span>
                                <span></span><span></span><span></span>
                                <span></span><span></span><span></span>
                            </div>

                        </div>

                        <div class="wr-podcast-screen__bar" aria-hidden="true">
                            <span class="wr-podcast-bar__time">00:00</span>
                            <span class="wr-podcast-bar__track"><span></span></span>
                            <span class="wr-podcast-bar__time">--:--</span>
                        </div>

                    <?php endif; ?>

                </div>

                <!-- DAFTAR EPISODE -->
                <div class="wr-podcast-list">

                    <?php if ( $wr_podcast_has_posts ) : ?>

                        <?php $wr_podcast_number = 1; ?>

                        <?php while ( $wr_podcast->have_posts() ) : $wr_podcast->the_post(); ?>

                            <a class="wr-podcast-item" href="<?php the_permalink(); ?>">
                                <span class="wr-podcast-item__num"><?php echo esc_html( $wr_podcast_number ); ?></span>
                                <span>
                                    <span class="wr-podcast-item__title"><?php the_title(); ?></span>
                                    <span class="wr-podcast-item__meta"><?php echo esc_html( get_the_date( 'd F Y' ) ); ?></span>
                                </span>
                            </a>

                            <?php $wr_podcast_number++; ?>

                        <?php endwhile; ?>

                        <?php wp_reset_postdata(); ?>

                    <?php else : ?>

                        <?php for ( $wr_podcast_skel = 1; $wr_podcast_skel <= 3; $wr_podcast_skel++ ) : ?>

                            <div class="wr-podcast-item is-skeleton">
                                <span class="wr-podcast-item__num"><?php echo esc_html( $wr_podcast_skel ); ?></span>
                                <span>
                                    <span class="wr-podcast-skel-line"></span>
                                    <span class="wr-podcast-skel-line"></span>
                                </span>
                            </div>

                        <?php endfor; ?>

                        <div class="wr-podcast-list__foot">
                            <span class="wr-podcast-soon">Episode segera tayang</span>
                        </div>

                    <?php endif; ?>

                </div>

            </div>

            <!-- IKLAN PODCAST -->
            <?php wartaradar_render_ad_slot( 'podcast', 'wr-ad-slot--banner' ); ?>

        </section>

    </div>

</main>

<?php get_footer(); ?>

