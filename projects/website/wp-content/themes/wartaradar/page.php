<?php
/**
 * WartaRadar
 * Static Page - Clean Final
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

get_header();
?>

<main class="wr-main wr-page">

    <div class="wr-container">

        <?php if ( have_posts() ) : ?>

            <?php while ( have_posts() ) : the_post(); ?>

                <article
                    <?php post_class( 'wr-page-article' ); ?>
                >

                    <!-- =========================================
                         JUDUL HALAMAN
                         ========================================= -->

                    <header class="wr-page-header">

                        <h1 class="wr-page-title">
                            <?php the_title(); ?>
                        </h1>

                    </header>


                    <!-- IKLAN ATAS HALAMAN -->
                    <?php wartaradar_render_ad_slot( 'archive', 'wr-ad-slot--banner' ); ?>


                    <!-- =========================================
                         FEATURED IMAGE
                         ========================================= -->

                    <?php if ( has_post_thumbnail() ) : ?>

                        <figure class="wr-page-thumbnail">

                            <?php
                            the_post_thumbnail(
                                'full',
                                array(
                                    'loading' => 'eager',
                                )
                            );
                            ?>

                            <?php
                            $caption = get_the_post_thumbnail_caption();

                            if ( $caption ) :
                                ?>

                                <figcaption>
                                    <?php echo esc_html( $caption ); ?>
                                </figcaption>

                            <?php endif; ?>

                        </figure>

                    <?php endif; ?>


                    <!-- =========================================
                         ISI HALAMAN
                         ========================================= -->

                    <div class="wr-page-content">

                        <?php
                        the_content();
                        ?>

                    </div>


                    <!-- IKLAN TENGAH HALAMAN -->
                    <?php wartaradar_render_ad_slot( 'mid_content', 'wr-ad-slot--banner' ); ?>


                    <!-- =========================================
                         PAGINATION HALAMAN
                         ========================================= -->

                    <?php
                    wp_link_pages(
                        array(
                            'before' => '<nav class="wr-page-pagination" aria-label="Navigasi halaman">',
                            'after'  => '</nav>',
                            'link_before' => '<span>',
                            'link_after'  => '</span>',
                        )
                    );
                    ?>


                </article>

            <?php endwhile; ?>

        <?php else : ?>

            <div class="wr-empty-state">

                <h1>
                    Halaman Tidak Ditemukan
                </h1>

                <p>
                    Halaman yang Anda cari tidak tersedia.
                </p>

            </div>

        <?php endif; ?>

    </div>

</main>

<?php
get_footer();
