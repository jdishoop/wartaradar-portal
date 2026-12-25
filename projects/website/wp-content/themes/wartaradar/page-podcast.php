<?php
/**
 * WartaRadar
 * Podcast Archive Page
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

get_header();

$wr_podcast_section = '';

if ( isset( $_GET['media'] ) ) {
    $wr_podcast_section = sanitize_key( wp_unslash( $_GET['media'] ) );
}

$wr_allowed_sections = array(
    'foto',
    'video',
);

if ( ! in_array( $wr_podcast_section, $wr_allowed_sections, true ) ) {
    $wr_podcast_section = '';
}

$wr_page_title = 'Podcast';

if ( 'foto' === $wr_podcast_section ) {
    $wr_page_title = 'Podcast Foto';
} elseif ( 'video' === $wr_podcast_section ) {
    $wr_page_title = 'Podcast Video';
}

$wr_meta_query = array(
    array(
        'key'     => defined( 'WARTARADAR_META_IS_PODCAST' )
            ? WARTARADAR_META_IS_PODCAST
            : '_wartaradar_is_podcast',
        'value'   => '1',
        'compare' => '=',
    ),
);

$wr_tax_query = array();

if ( $wr_podcast_section ) {
    $wr_tax_query[] = array(
        'taxonomy' => 'category',
        'field'    => 'slug',
        'terms'    => $wr_podcast_section,
    );
}

$wr_query_args = array(
    'post_type'      => 'post',
    'post_status'    => 'publish',
    'posts_per_page' => 12,
    'paged'          => max( 1, get_query_var( 'paged' ) ),
    'meta_query'     => $wr_meta_query,
    'orderby'        => 'date',
    'order'          => 'DESC',
);

if ( ! empty( $wr_tax_query ) ) {
    $wr_query_args['tax_query'] = $wr_tax_query;
}

$wr_podcast_query = new WP_Query( $wr_query_args );
?>

<main class="wr-main wr-page wr-podcast-page">
    <div class="wr-container">

        <header class="wr-page-header">
            <h1 class="wr-page-title">
                <?php echo esc_html( $wr_page_title ); ?>
            </h1>
        </header>

        <!-- IKLAN PODCAST -->
        <?php wartaradar_render_ad_slot( 'podcast', 'wr-ad-slot--banner' ); ?>

        <?php if ( $wr_podcast_query->have_posts() ) : ?>

            <div class="wr-feed-list">

                <?php while ( $wr_podcast_query->have_posts() ) : $wr_podcast_query->the_post(); ?>

                    <?php $wr_podcast_thumb_html = wartaradar_get_article_thumbnail_html( 'medium', 'lazy' ); ?>

                    <article <?php post_class( $wr_podcast_thumb_html ? 'wr-feed-item' : 'wr-feed-item wr-feed-item--no-thumb' ); ?>>

                        <?php if ( $wr_podcast_thumb_html ) : ?>

                            <div class="wr-feed-thumb">
                                <a
                                    href="<?php the_permalink(); ?>"
                                    aria-label="<?php the_title_attribute(); ?>"
                                >
                                    <?php echo $wr_podcast_thumb_html; ?>
                                </a>
                            </div>

                        <?php endif; ?>

                        <div class="wr-feed-content">

                            <div class="wr-feed-meta">
                                <?php
                                $categories = get_the_category();

                                if ( ! empty( $categories ) ) {
                                    echo esc_html( $categories[0]->name );
                                }
                                ?>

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
                    'total'     => $wr_podcast_query->max_num_pages,
                    'current'   => max( 1, get_query_var( 'paged' ) ),
                    'type'      => 'list',
                    'prev_text' => '← Sebelumnya',
                    'next_text' => 'Berikutnya →',
                )
            );
            ?>

        <?php else : ?>

            <div class="wr-empty-state">
                <h2>
                    <?php
                    echo esc_html(
                        'foto' === $wr_podcast_section
                            ? 'Belum Ada Podcast Foto'
                            : (
                                'video' === $wr_podcast_section
                                    ? 'Belum Ada Podcast Video'
                                    : 'Belum Ada Podcast'
                            )
                    );
                    ?>
                </h2>

                <p>
                    <?php
                    echo esc_html(
                        'foto' === $wr_podcast_section
                            ? 'Belum ada berita Podcast yang berkategori Foto.'
                            : (
                                'video' === $wr_podcast_section
                                    ? 'Belum ada berita Podcast yang berkategori Video.'
                                    : 'Belum ada berita yang ditandai sebagai Podcast.'
                            )
                    );
                    ?>
                </p>
            </div>

        <?php endif; ?>

        <?php wp_reset_postdata(); ?>

    </div>
</main>

<?php
get_footer();
