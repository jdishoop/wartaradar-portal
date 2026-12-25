<?php
/**
 * WartaRadar
 * Halaman Lowongan Kerja
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

get_header();

$wr_lowongan_paged = max( 1, (int) get_query_var( 'paged' ), (int) get_query_var( 'page' ) );
$wr_lowongan_base  = '';

$wr_lowongan_query = new WP_Query(
    array(
        'post_type'      => 'lowongan_kerja',
        'post_status'    => 'publish',
        'posts_per_page' => 12,
        'paged'          => $wr_lowongan_paged,
        'orderby'        => 'date',
        'order'          => 'DESC',
    )
);
?>

<main class="wr-main wr-page wr-lowongan-page">

    <div class="wr-container">

        <?php if ( have_posts() ) : ?>

            <?php while ( have_posts() ) : the_post(); ?>

                <?php $wr_lowongan_base = trailingslashit( get_permalink() ); ?>

                <header class="wr-page-header">

                    <h1 class="wr-page-title">
                        <?php the_title(); ?>
                    </h1>

                </header>

                <?php wartaradar_render_ad_slot( 'archive', 'wr-ad-slot--banner' ); ?>

                <?php if ( '' !== trim( (string) get_the_content() ) ) : ?>

                    <div class="wr-page-content">

                        <?php the_content(); ?>

                    </div>

                <?php endif; ?>

            <?php endwhile; ?>

        <?php else : ?>

            <header class="wr-page-header">

                <h1 class="wr-page-title">
                    Lowongan Kerja
                </h1>

            </header>

        <?php endif; ?>

        <?php if ( $wr_lowongan_query->have_posts() ) : ?>

            <div class="wr-feed-list">

                <?php while ( $wr_lowongan_query->have_posts() ) : $wr_lowongan_query->the_post(); ?>

                    <?php $wr_lowongan_thumb_html = function_exists( 'wartaradar_get_article_thumbnail_html' ) ? wartaradar_get_article_thumbnail_html( 'medium', 'lazy' ) : ''; ?>

                    <article <?php post_class( $wr_lowongan_thumb_html ? 'wr-feed-item' : 'wr-feed-item wr-feed-item--no-thumb' ); ?>>

                        <?php if ( $wr_lowongan_thumb_html ) : ?>

                            <div class="wr-feed-thumb">

                                <a
                                    href="<?php the_permalink(); ?>"
                                    aria-label="<?php the_title_attribute(); ?>"
                                >
                                    <?php echo $wr_lowongan_thumb_html; ?>
                                </a>

                            </div>

                        <?php endif; ?>

                        <div class="wr-feed-content">

                            <div class="wr-feed-meta">

                                <span>Lowongan Kerja</span>

                                <span aria-hidden="true">•</span>

                                <?php
                                echo esc_html(
                                    wp_date(
                                        'd F Y',
                                        get_post_timestamp()
                                    )
                                );
                                ?>

                            </div>

                            <h2 class="wr-feed-title">

                                <a href="<?php the_permalink(); ?>">
                                    <?php the_title(); ?>
                                </a>

                            </h2>

                            <div class="wr-feed-excerpt">

                                <?php
                                echo esc_html(
                                    wp_trim_words(
                                        get_the_excerpt(),
                                        24
                                    )
                                );
                                ?>

                            </div>

                        </div>

                    </article>

                <?php endwhile; ?>

            </div>

            <?php
            echo paginate_links(
                array(
                    'base'      => $wr_lowongan_base . '%_%',
                    'format'    => '?paged=%#%',
                    'total'     => $wr_lowongan_query->max_num_pages,
                    'current'   => $wr_lowongan_paged,
                    'type'      => 'list',
                    'prev_text' => '← Sebelumnya',
                    'next_text' => 'Berikutnya →',
                )
            );
            ?>

        <?php else : ?>

            <div class="wr-empty-state">

                <h2>
                    Belum Ada Lowongan Kerja
                </h2>

                <p>
                    Belum ada informasi lowongan kerja yang dipublikasikan.
                </p>

            </div>

        <?php endif; ?>

        <?php wp_reset_postdata(); ?>

    </div>

</main>

<?php
get_footer();
