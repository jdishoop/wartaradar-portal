<?php
/**
 * WartaRadar
 * Search Archive - Clean Final
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

get_header();

$search_query = get_search_query();
?>

<main class="wr-main wr-search-page">

    <div class="wr-container">

        <header class="wr-search-header">

            <h1 class="wr-page-title">
                Hasil Pencarian
            </h1>

            <p class="wr-search-summary">

                Menampilkan hasil pencarian untuk:
                <strong>
                    <?php echo esc_html( $search_query ); ?>
                </strong>

            </p>

        </header>


        <div class="wr-content-grid">

            <!-- ================================================
                 HASIL PENCARIAN
                 ================================================ -->

            <section class="wr-feed" aria-label="Hasil Pencarian">

                <?php if ( have_posts() ) : ?>

        <div class="wr-post-feed">

                    <?php while ( have_posts() ) : the_post(); ?>

                        <article <?php post_class( 'wr-feed-item' ); ?>>

                            <!-- THUMBNAIL -->

                            <div class="wr-feed-thumb">

                                <a
                                    href="<?php the_permalink(); ?>"
                                    aria-label="<?php the_title_attribute(); ?>"
                                >

                                    <?php
$wr_thumbnail = wartaradar_get_article_thumbnail_html(
    'medium_large',
    'lazy'
);
?>

<?php if ( $wr_thumbnail ) : ?>

    <?php echo wp_kses_post( $wr_thumbnail ); ?>

<?php else : ?>

    <div class="wr-no-image">
        WartaRadar
    </div>

<?php endif; ?>

                                </a>

                            </div>


                            <!-- INFORMASI BERITA -->

                            <div class="wr-feed-content">

                                <div class="wr-feed-category">

                                    <?php
                                    $categories = get_the_category();

                                    if ( ! empty( $categories ) ) {
                                        echo esc_html( $categories[0]->name );
                                    }
                                    ?>

                                </div>


                                <h2 class="wr-feed-title">

                                    <a href="<?php the_permalink(); ?>">
                                        <?php the_title(); ?>
                                    </a>

                                </h2>


                                <div class="wr-feed-time">

                                    <?php
                                    echo esc_html(
                                        wp_date(
                                            'd F Y • H:i',
                                            get_post_timestamp()
                                        )
                                    );
                                    ?>

                                    WIB

                                </div>

                            </div>

                        </article>

<?php endwhile; ?>

</div>


                    <!-- IKLAN ARSIP -->
                    <?php wartaradar_render_ad_slot( 'archive', 'wr-ad-slot--banner' ); ?>

                    <!-- PAGINATION -->

                    <nav
                        class="wr-search-pagination"
                        aria-label="Navigasi halaman pencarian"
                    >

                        <?php
                        the_posts_pagination(
                            array(
                                'mid_size'  => 2,
                                'prev_text' => '&larr; Sebelumnya',
                                'next_text' => 'Berikutnya &rarr;',
                            )
                        );
                        ?>

                    </nav>


                <?php else : ?>

                    <div class="wr-empty-state">

                        <h2>
                            Tidak Ada Hasil
                        </h2>

                        <p>
                            Tidak ditemukan berita untuk pencarian
                            <strong>
                                <?php echo esc_html( $search_query ); ?>
                            </strong>.
                        </p>

                    </div>

                <?php endif; ?>

            </section>


            <!-- ================================================
                 SIDEBAR
                 ================================================ -->

            <aside class="wr-sidebar">


                <!-- TERPOPULER -->

                <section class="wr-sidebar-box">

                    <h2 class="wr-sidebar-title">
                        Terpopuler
                    </h2>

                    <?php
                    $popular_query = new WP_Query(
                        array(
                            'post_type'      => 'post',
                            'post_status'    => 'publish',
                            'posts_per_page' => 5,
                            'meta_key'       => '_wartaradar_views',
                            'orderby'        => 'meta_value_num',
                            'order'          => 'DESC',
                            'no_found_rows'  => true,
                        )
                    );
                    ?>

                    <?php if ( $popular_query->have_posts() ) : ?>

                        <ol class="wr-popular-list">

                            <?php
                            $popular_number = 1;
                            ?>

                            <?php while ( $popular_query->have_posts() ) : ?>

                                <?php $popular_query->the_post(); ?>

                                <li class="wr-popular-item">

                                    <div class="wr-popular-number">
                                        <?php
                                        echo esc_html(
                                            str_pad(
                                                $popular_number,
                                                2,
                                                '0',
                                                STR_PAD_LEFT
                                            )
                                        );
                                        ?>
                                    </div>


                                    <div class="wr-popular-content">

                                        <h3 class="wr-popular-title">

                                            <a href="<?php the_permalink(); ?>">
                                                <?php the_title(); ?>
                                            </a>

                                        </h3>


                                        <div class="wr-popular-meta">

                                            <?php
                                            echo esc_html(
                                                wp_date(
                                                    'd F Y',
                                                    get_post_timestamp()
                                                )
                                            );
                                            ?>

                                        </div>

                                    </div>

                                </li>

                                <?php
                                $popular_number++;
                                ?>

                            <?php endwhile; ?>

                        </ol>

                        <?php wp_reset_postdata(); ?>

                    <?php else : ?>

                        <p class="wr-sidebar-empty">
                            Belum ada data terpopuler.
                        </p>

                    <?php endif; ?>

                </section>


                <!-- RUANG IKLAN -->

                <?php wartaradar_render_ad_slot( 'sidebar' ); ?>


                <!-- IKLAN SIDEBAR 2 -->
                <?php wartaradar_render_ad_slot( 'sidebar_2' ); ?>
            </aside>

        </div>

    </div>

</main>

<?php
get_footer();
