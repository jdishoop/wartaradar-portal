<?php
/**
 * WartaRadar
 * Single Post - Clean Final
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

get_header();
?>

<main class="wr-main wr-single-page">

    <div class="wr-container">

        <?php if ( have_posts() ) : ?>

            <?php while ( have_posts() ) : the_post(); ?>

                <div class="wr-content-grid">

                    <!-- =========================================
                         ARTIKEL UTAMA
                         ========================================= -->

                    <article
                        <?php post_class( 'wr-single-article' ); ?>
                    >

                        <!-- KATEGORI -->

                        <div class="wr-single-category">

                            <?php
                            $categories = get_the_category();

                            if ( ! empty( $categories ) ) :

                                $primary_category = $categories[0];
                                ?>

                                <a
                                    href="<?php echo esc_url(
                                        get_category_link(
                                            $primary_category->term_id
                                        )
                                    ); ?>"
                                >
                                    <?php
                                    echo esc_html(
                                        $primary_category->name
                                    );
                                    ?>
                                </a>

                            <?php endif; ?>

                        </div>


                        <!-- JUDUL -->

                        <h1 class="wr-single-title">
                            <?php the_title(); ?>
                        </h1>


                        <!-- META ARTIKEL -->

                        <div class="wr-single-meta">

                            <?php
                            $wr_post_id     = get_the_ID();
                            $wr_author_id   = (int) get_post_field( 'post_author', $wr_post_id );
                            $wr_author_name = function_exists( 'wrmj_get_author_name' )
                                ? wrmj_get_author_name( $wr_post_id )
                                : get_the_author();

                            if ( $wr_author_id < 1 || '' === trim( (string) $wr_author_name ) || '-' === $wr_author_name ) {
                                $wr_author_id   = 0;
                                $wr_author_name = 'Redaksi WartaRadar';
                            }

                            $wr_editor_name = function_exists( 'wrmj_get_editor_name' )
                                ? (string) wrmj_get_editor_name( $wr_post_id )
                                : '';

                            if ( '-' === $wr_editor_name ) {
                                $wr_editor_name = '';
                            }

                            $wr_published_by = function_exists( 'wrmj_get_published_by_name' )
                                ? (string) wrmj_get_published_by_name( $wr_post_id )
                                : '';

                            if ( '-' === $wr_published_by || $wr_published_by === $wr_editor_name ) {
                                $wr_published_by = '';
                            }
                            ?>

                            <span class="wr-single-meta-item wr-single-author">
                                Oleh
                                <?php if ( $wr_author_id > 0 ) : ?>

                                    <a
                                        href="<?php echo esc_url(
                                            get_author_posts_url( $wr_author_id )
                                        ); ?>"
                                    >
                                        <?php echo esc_html( $wr_author_name ); ?>
                                    </a>

                                <?php else : ?>

                                    <span>
                                        <?php echo esc_html( $wr_author_name ); ?>
                                    </span>

                                <?php endif; ?>
                            </span>

                            <?php if ( '' !== $wr_editor_name ) : ?>

                                <span class="wr-single-meta-item wr-single-editor">
                                    Editor:
                                    <?php echo esc_html( $wr_editor_name ); ?>
                                </span>

                            <?php endif; ?>

                            <?php if ( '' !== $wr_published_by ) : ?>

                                <span class="wr-single-meta-item wr-single-editor">
                                    Publikasi:
                                    <?php echo esc_html( $wr_published_by ); ?>
                                </span>

                            <?php endif; ?>

                            <time
                                class="wr-single-meta-item wr-single-time"
                                datetime="<?php echo esc_attr(
                                    get_the_date( 'c' )
                                ); ?>"
                            >
                                <?php
                                echo esc_html(
                                    wp_date(
                                        'd F Y',
                                        get_post_timestamp()
                                    )
                                );
                                ?>

                                &nbsp;&#8226;&nbsp;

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


                        <!-- PODCAST -->

                        <?php
                        $wr_podcast_post_id = get_the_ID();

                        $wr_podcast_audio_key = defined( 'WARTARADAR_META_PODCAST_AUDIO_URL' )
                            ? WARTARADAR_META_PODCAST_AUDIO_URL
                            : '_wartaradar_podcast_audio_url';

                        $wr_is_podcast = (
                            function_exists( 'wartaradar_core_is_podcast' )
                            && wartaradar_core_is_podcast(
                                $wr_podcast_post_id
                            )
                        );

                        if ( $wr_is_podcast ) :

                            $wr_podcast_series = '';

                            if (
                                function_exists(
                                    'wartaradar_core_get_podcast_series_title'
                                )
                            ) {
                                $wr_podcast_series =
                                    wartaradar_core_get_podcast_series_title(
                                        $wr_podcast_post_id
                                    );
                            }

                            $wr_podcast_episode = 0;

                            if (
                                function_exists(
                                    'wartaradar_core_get_podcast_episode'
                                )
                            ) {
                                $wr_podcast_episode =
                                    (int) wartaradar_core_get_podcast_episode(
                                        $wr_podcast_post_id
                                    );
                            }
                            ?>

                            <div
                                class="wr-single-podcast-meta"
                                aria-label="Informasi Podcast"
                            >

                                <span class="wr-single-podcast-label">
                                    WartaRadar Podcast
                                </span>

                                <?php if ( ! empty( $wr_podcast_series ) ) : ?>

                                    <span class="wr-single-podcast-series">
                                        Serial:
                                        <?php
                                        echo esc_html(
                                            $wr_podcast_series
                                        );
                                        ?>
                                    </span>

                                <?php endif; ?>

                                <?php if ( $wr_podcast_episode > 0 ) : ?>

                                    <span class="wr-single-podcast-episode">
                                        Episode
                                        <?php
                                        echo esc_html(
                                            $wr_podcast_episode
                                        );
                                        ?>
                                    </span>

                                <?php endif; ?>

                            </div>

                            <?php
                            $wr_podcast_audio_url = trim(
                                (string) get_post_meta(
                                    $wr_podcast_post_id,
                                    $wr_podcast_audio_key,
                                    true
                                )
                            );
                            ?>

                            <?php if ( '' !== $wr_podcast_audio_url ) : ?>

                                <div class="wr-single-podcast-player">
                                    <audio
                                        controls
                                        preload="none"
                                        src="<?php echo esc_url( $wr_podcast_audio_url ); ?>"
                                    ></audio>
                                </div>

                            <?php endif; ?>

                        <?php endif; ?>


                        <!-- FEATURED IMAGE -->

                        <?php if ( has_post_thumbnail() ) : ?>

                            <figure class="wr-single-thumbnail">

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
                                        <?php
                                        echo esc_html( $caption );
                                        ?>
                                    </figcaption>

                                <?php endif; ?>

                            </figure>

                        <?php endif; ?>


                        <!-- ISI BERITA -->

                        <div class="wr-single-content">

                            <?php
                            $wr_article_content = apply_filters(
                                'the_content',
                                get_the_content()
                            );

                            $wr_article_paragraph_count = preg_match_all(
                                '/<\/p>/i',
                                $wr_article_content
                            );

                            if ( $wr_article_paragraph_count >= 4 ) {

                                $wr_article_parts = preg_split(
                                    '/(<\/p>)/i',
                                    $wr_article_content,
                                    -1,
                                    PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY
                                );

                                $wr_article_current_paragraph = 0;

                                foreach ( $wr_article_parts as $wr_article_part ) {

                                    echo $wr_article_part;

                                    if ( preg_match( '/<\/p>/i', $wr_article_part ) ) {

                                        $wr_article_current_paragraph++;

                                        if ( 2 === $wr_article_current_paragraph ) {

                                            ob_start();

                                            wartaradar_render_ad_slot(
                                                'article',
                                                'wr-ad-slot--inline'
                                            );

                                            $wr_article_ad = ob_get_clean();

                                            if ( ! empty( trim( $wr_article_ad ) ) ) {
                                                echo $wr_article_ad;
                                            }
                                        }
                                    }
                                }

                            } else {

                                echo $wr_article_content;
                            }
                            ?>

                        </div>


                        <!-- TAG -->

                        <?php
                        $post_tags = get_the_tags();

                        if ( $post_tags ) :
                            ?>

                            <div class="wr-single-tags">

                                <span class="wr-single-tags-label">
                                    Tag:
                                </span>

                                <div class="wr-single-tag-list">

                                    <?php foreach ( $post_tags as $tag ) : ?>

                                        <a
                                            href="<?php echo esc_url(
                                                get_tag_link(
                                                    $tag->term_id
                                                )
                                            ); ?>"
                                        >
                                            <?php
                                            echo esc_html(
                                                $tag->name
                                            );
                                            ?>
                                        </a>

                                    <?php endforeach; ?>

                                </div>

                            </div>

                        <?php endif; ?>


                        <!-- NAVIGASI ARTIKEL / EPISODE -->

                        <?php
                        if ( $wr_is_podcast ) :

                            $wr_podcast_series_id = wartaradar_core_get_podcast_series_id(
                                $wr_podcast_post_id
                            );

                            $wr_podcast_episode = wartaradar_core_get_podcast_episode(
                                $wr_podcast_post_id
                            );

                            $wr_podcast_previous_id = wartaradar_core_get_podcast_previous_episode(
                                $wr_podcast_series_id,
                                $wr_podcast_episode
                            );

                            $wr_podcast_next_id = wartaradar_core_get_podcast_next_episode(
                                $wr_podcast_series_id,
                                $wr_podcast_episode
                            );
                            ?>

                            <nav
                                class="wr-single-navigation"
                                aria-label="Navigasi episode Podcast"
                            >

                                <div class="wr-single-nav-prev">

                                    <?php if ( $wr_podcast_previous_id ) : ?>

                                        <a href="<?php echo esc_url( get_permalink( $wr_podcast_previous_id ) ); ?>">
                                            &#8592; Episode Sebelumnya
                                        </a>

                                    <?php endif; ?>

                                </div>

                                <div class="wr-single-nav-next">

                                    <?php if ( $wr_podcast_next_id ) : ?>

                                        <a href="<?php echo esc_url( get_permalink( $wr_podcast_next_id ) ); ?>">
                                            Episode Berikutnya &#8594;
                                        </a>

                                    <?php endif; ?>

                                </div>

                            </nav>

                        <?php else : ?>

                            <nav
                                class="wr-single-navigation"
                                aria-label="Navigasi berita"
                            >

                                <div class="wr-single-nav-prev">

                                    <?php
                                    previous_post_link(
                                        '%link',
                                        '&#8592; Berita Sebelumnya'
                                    );
                                    ?>

                                </div>

                                <div class="wr-single-nav-next">

                                    <?php
                                    next_post_link(
                                        '%link',
                                        'Berita Berikutnya &#8594;'
                                    );
                                    ?>

                                </div>

                            </nav>

                        <?php endif; ?>


                        <!-- MEDIA SOSIAL -->

                        <?php
                        $wr_social_accounts = array(
                            'tiktok'    => '',
                            'instagram' => '',
                            'facebook'  => '',
                            'youtube'   => '',
                            'x'         => '',
                        );

                        $wr_social_labels = array(
                            'tiktok'    => 'TikTok WartaRadar',
                            'instagram' => 'Instagram WartaRadar',
                            'facebook'  => 'Facebook WartaRadar',
                            'youtube'   => 'YouTube WartaRadar',
                            'x'         => 'X WartaRadar',
                        );

                        $wr_social_svg = array(
                            'tiktok' => '<path d="M19.59 6.69a4.83 4.83 0 0 1-3.77-3.77V2h-3.2v13.67a2.88 2.88 0 1 1-2.88-2.88c.3 0 .59.05.86.13V9.68a6.06 6.06 0 0 0-.86-.06A6.08 6.08 0 1 0 15.82 15V8.86a8.05 8.05 0 0 0 4.72 1.52V7.17a4.83 4.83 0 0 1-.95-.48Z"/>',
                            'instagram' => '<path d="M7.5 2h9A5.5 5.5 0 0 1 22 7.5v9a5.5 5.5 0 0 1-5.5 5.5h-9A5.5 5.5 0 0 1 2 16.5v-9A5.5 5.5 0 0 1 7.5 2Zm0 2A3.5 3.5 0 0 0 4 7.5v9A3.5 3.5 0 0 0 7.5 20h9a3.5 3.5 0 0 0 3.5-3.5v-9A3.5 3.5 0 0 0 16.5 4h-9Zm9.75 1.5a1.25 1.25 0 1 1 0 2.5 1.25 1.25 0 0 1 0-2.5ZM12 7a5 5 0 1 1 0 10 5 5 0 0 1 0-10Zm0 2a3 3 0 1 0 0 6 3 3 0 0 0-3-3Z"/>',
                            'facebook' => '<path d="M13.5 21v-8h2.7l.4-3h-3.1V8.08c0-.87.24-1.46 1.5-1.46h1.7V3.94c-.29-.04-1.28-.12-2.43-.12-2.4 0-4.05 1.46-4.05 4.15V10H7.5v3h2.72v8h3.28Z"/>',
                            'youtube' => '<path d="M23.5 6.2a3 3 0 0 0-2.1-2.12C19.54 3.5 12 3.5 12 3.5s-7.54 0-9.4.58A3 3 0 0 0 .5 6.2 31.1 31.1 0 0 0 0 12a31.1 31.1 0 0 0 .5 5.8 3 3 0 0 0 2.1 2.12C4.46 20.5 12 20.5 12 20.5s7.54 0 9.4-.58a3 3 0 0 0 2.1-2.12A31.1 31.1 0 0 0 24 12a31.1 31.1 0 0 0-.5-5.8Z"/>',
                            'x' => '<path d="M18.9 2H22l-6.77 7.74L23.2 22h-6.24l-4.88-6.38L6.5 22H3.4l7.24-8.28L2.8 2h6.4l4.41 5.82L18.9 2Zm-1.1 17.8h1.73L8.3 4.08H6.45L17.8 19.8Z"/>',
                        );

                        $wr_social_active = array_filter(
                            $wr_social_accounts
                        );

                        if ( ! empty( $wr_social_active ) ) :
                            ?>

                            <section
                                class="wr-social-follow"
                                aria-label="Media sosial WartaRadar"
                            >

                                <h2 class="wr-social-follow-title">
                                    Ikuti WartaRadar
                                </h2>

                                <div class="wr-social-follow-list">

                                    <?php foreach ( $wr_social_accounts as $wr_social_key => $wr_social_url ) : ?>

                                        <?php if ( ! empty( $wr_social_url ) ) : ?>

                                            <a
                                                class="wr-social-follow-link wr-social-<?php echo esc_attr( $wr_social_key ); ?>"
                                                href="<?php echo esc_url( $wr_social_url ); ?>"
                                                target="_blank"
                                                rel="noopener noreferrer"
                                                aria-label="<?php echo esc_attr( $wr_social_labels[ $wr_social_key ] ); ?>"
                                                title="<?php echo esc_attr( $wr_social_labels[ $wr_social_key ] ); ?>"
                                            >
                                                <svg
                                                    viewBox="0 0 24 24"
                                                    aria-hidden="true"
                                                    focusable="false"
                                                >
                                                    <?php
                                                    echo $wr_social_svg[
                                                        $wr_social_key
                                                    ];
                                                    ?>
                                                </svg>
                                            </a>

                                        <?php endif; ?>

                                    <?php endforeach; ?>

                                </div>

                            </section>

                        <?php endif; ?>


                        <!-- KOMENTAR WORDPRESS -->

<?php
comments_template();
?>


<!-- BAGIKAN ARTIKEL -->

<?php
$wr_share_url = wartaradar_get_post_shortlink( get_the_ID() );

if ( ! $wr_share_url ) {
    $wr_share_url = get_permalink();
}

$wr_share_title   = get_the_title();
$wr_share_message = $wr_share_title . "\n\n" . $wr_share_url;

$wr_share_whatsapp = 'https://api.whatsapp.com/send?text=' .
    rawurlencode( $wr_share_message );

$wr_share_facebook = 'https://www.facebook.com/sharer/sharer.php?u=' .
    rawurlencode( $wr_share_url );

$wr_share_x = 'https://x.com/intent/post?text=' .
    rawurlencode( $wr_share_title ) .
    '&url=' .
    rawurlencode( $wr_share_url );
?>

<section
    class="wr-article-share"
    aria-labelledby="wr-article-share-title"
>

    <div class="wr-article-share-head">

        <h2
            class="wr-article-share-title"
            id="wr-article-share-title"
        >
            Bagikan Artikel
        </h2>

        <p class="wr-article-share-sub">
            Link pendek otomatis, lengkap dengan foto berita dan logo
            WartaRadar saat dibagikan.
        </p>

    </div>

    <div class="wr-article-share-list">

        <a
            class="wr-article-share-item wr-share-whatsapp"
            href="<?php echo esc_attr( $wr_share_whatsapp ); ?>"
            target="_blank"
            rel="noopener noreferrer"
            aria-label="Bagikan artikel melalui WhatsApp"
        >
            <span class="wr-share-icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="currentColor">
                    <path d="M20.52 3.48A11.9 11.9 0 0 0 12.06 0C5.46 0 .1 5.36.1 11.96c0 2.11.55 4.17 1.6 5.99L0 24l6.2-1.63a11.9 11.9 0 0 0 5.86 1.5h.01c6.6 0 11.96-5.36 11.96-11.96 0-3.2-1.25-6.2-3.51-8.43Zm-8.46 18.4h-.01a9.9 9.9 0 0 1-5.05-1.38l-.36-.21-3.68.97.98-3.6-.24-.37a9.86 9.86 0 0 1-1.52-5.31c0-5.48 4.46-9.94 9.95-9.94 2.65 0 5.15 1.04 7.03 2.92a9.86 9.86 0 0 1 2.91 7.03c0 5.48-4.46 9.94-9.94 9.94Zm5.45-7.44c-.3-.15-1.76-.87-2.03-.97-.27-.1-.47-.15-.67.15-.2.3-.77.97-.95 1.17-.17.2-.35.22-.65.07-.3-.15-1.26-.46-2.4-1.48-.89-.79-1.48-1.77-1.66-2.07-.17-.3-.02-.46.13-.61.13-.13.3-.35.45-.52.15-.17.2-.3.3-.5.1-.2.05-.37-.02-.52-.08-.15-.67-1.61-.92-2.21-.24-.58-.49-.5-.67-.51h-.57c-.2 0-.52.07-.79.37-.27.3-1.04 1.02-1.04 2.48 0 1.46 1.07 2.88 1.22 3.08.15.2 2.1 3.2 5.08 4.49.71.31 1.26.49 1.69.63.71.23 1.36.2 1.87.12.57-.09 1.76-.72 2.01-1.41.25-.7.25-1.29.17-1.41-.07-.12-.27-.2-.57-.35Z"/>
                </svg>
            </span>
            <span class="wr-share-label">WhatsApp</span>
        </a>

        <a
            class="wr-article-share-item wr-share-facebook"
            href="<?php echo esc_attr( $wr_share_facebook ); ?>"
            target="_blank"
            rel="noopener noreferrer"
            aria-label="Bagikan artikel melalui Facebook"
        >
            <span class="wr-share-icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="currentColor">
                    <path d="M22 12.06C22 6.5 17.52 2 12 2S2 6.5 2 12.06c0 5.02 3.66 9.18 8.44 9.94v-7.03H7.9v-2.91h2.54V9.85c0-2.51 1.49-3.9 3.77-3.9 1.09 0 2.24.2 2.24.2v2.46h-1.26c-1.24 0-1.63.77-1.63 1.56v1.88h2.78l-.45 2.91h-2.33V22c4.78-.76 8.44-4.92 8.44-9.94Z"/>
                </svg>
            </span>
            <span class="wr-share-label">Facebook</span>
        </a>

        <a
            class="wr-article-share-item wr-share-x"
            href="<?php echo esc_attr( $wr_share_x ); ?>"
            target="_blank"
            rel="noopener noreferrer"
            aria-label="Bagikan artikel melalui X"
        >
            <span class="wr-share-icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="currentColor">
                    <path d="M18.9 2H22l-6.77 7.74L23.2 22h-6.24l-4.88-6.38L6.5 22H3.4l7.24-8.28L2.8 2h6.4l4.41 5.82L18.9 2Zm-1.1 17.8h1.73L8.3 4.08H6.45L17.8 19.8Z"/>
                </svg>
            </span>
            <span class="wr-share-label">X</span>
        </a>

    </div>

    <div class="wr-share-link">

        <span class="wr-share-link-icon" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="currentColor">
                <path d="M10.59 13.41a1 1 0 0 1 0-1.41l2.12-2.12a3 3 0 0 1 4.24 4.24l-1.42 1.42a1 1 0 0 1-1.41-1.41l1.41-1.42a1 1 0 0 0-1.41-1.41l-2.12 2.12a1 1 0 0 1-1.41 0Zm2.82-2.82a1 1 0 0 1 0 1.41l-2.12 2.12a3 3 0 0 1-4.24-4.24l1.42-1.42a1 1 0 0 1 1.41 1.41l-1.41 1.42a1 1 0 0 0 1.41 1.41l2.12-2.12a1 1 0 0 1 1.41 0Z"/>
            </svg>
        </span>

        <input
            class="wr-share-link-input"
            type="text"
            readonly
            value="<?php echo esc_attr( $wr_share_url ); ?>"
            aria-label="Shortlink artikel"
        />

        <button
            type="button"
            class="wr-share-copy"
            data-share-url="<?php echo esc_attr( $wr_share_url ); ?>"
            aria-label="Salin shortlink artikel"
        >
            <span class="wr-share-copy-icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="currentColor">
                    <path d="M16 1H4a2 2 0 0 0-2 2v14h2V3h12V1Zm3 4H8a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h11a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2Zm0 16H8V7h11v14Z"/>
                </svg>
            </span>
            <span class="wr-share-copy-text">Salin Link</span>
        </button>

    </div>

    <p
        class="wr-article-share-status"
        id="wr-article-share-status"
        aria-live="polite"
    ></p>

</section>


<script>
document.addEventListener('DOMContentLoaded', function () {

    var box = document.querySelector('.wr-article-share');

    if (!box) {
        return;
    }

    var copyButton = box.querySelector('.wr-share-copy');
    var input = box.querySelector('.wr-share-link-input');
    var status = box.querySelector('.wr-article-share-status');
    var label = box.querySelector('.wr-share-copy-text');

    if (!copyButton || !input || !status) {
        return;
    }

    var originalLabel = label ? label.textContent : '';
    var resetTimer = null;
    var statusTimer = null;

    function feedback(ok) {

        status.textContent = ok
            ? 'Shortlink berhasil disalin.'
            : 'Link gagal disalin. Silakan salin manual.';

        status.classList.toggle('is-error', !ok);

        if (statusTimer) {
            window.clearTimeout(statusTimer);
        }

        statusTimer = window.setTimeout(function () {
            status.textContent = '';
            status.classList.remove('is-error');
        }, 3200);

        if (!ok || !label) {
            return;
        }

        label.textContent = 'Tersalin!';
        copyButton.classList.add('is-copied');

        if (resetTimer) {
            window.clearTimeout(resetTimer);
        }

        resetTimer = window.setTimeout(function () {
            label.textContent = originalLabel;
            copyButton.classList.remove('is-copied');
        }, 2200);
    }

    function fallbackCopy(text) {

        input.focus();
        input.select();

        var copied = false;

        try {
            copied = document.execCommand('copy');
        } catch (error) {
            copied = false;
        }

        if (window.getSelection) {
            window.getSelection().removeAllRanges();
        }

        return copied;
    }

    copyButton.addEventListener('click', function () {

        var url = copyButton.getAttribute('data-share-url') || input.value;

        if (!url) {
            return;
        }

        if (navigator.clipboard && window.isSecureContext) {

            navigator.clipboard.writeText(url)
                .then(function () {
                    feedback(true);
                })
                .catch(function () {
                    feedback(fallbackCopy(url));
                });

            return;
        }

        feedback(fallbackCopy(url));
    });

    input.addEventListener('click', function () {
        input.select();
    });

    input.addEventListener('focus', function () {
        input.select();
    });

});
</script>


<!-- BERITA TERKAIT -->

                        <?php
                        $related_ids = array();

                        if ( ! empty( $categories ) ) {

                            $related_query = new WP_Query(
                                array(
                                    'post_type'      => 'post',
                                    'post_status'    => 'publish',
                                    'posts_per_page' => 4,
                                    'post__not_in'   => array(
                                        get_the_ID(),
                                    ),
                                    'category__in'   => array(
                                        $primary_category->term_id,
                                    ),
                                    'orderby'        => 'date',
                                    'order'          => 'DESC',
                                    'no_found_rows'  => true,
                                )
                            );

                        } else {

                            $related_query = new WP_Query(
                                array(
                                    'post_type'      => 'post',
                                    'post_status'    => 'publish',
                                    'posts_per_page' => 4,
                                    'post__not_in'   => array(
                                        get_the_ID(),
                                    ),
                                    'orderby'        => 'date',
                                    'order'          => 'DESC',
                                    'no_found_rows'  => true,
                                )
                            );

                        }
                        ?>

                        <?php if ( $related_query->have_posts() ) : ?>

                            <section class="wr-related">

                                <h2 class="wr-section-title">
                                    Berita Terkait
                                </h2>

                                <div class="wr-related-grid">

                                    <?php while ( $related_query->have_posts() ) : ?>

                                        <?php $related_query->the_post(); ?>

                                        <article class="wr-related-item">

                                            <a
                                                class="wr-related-thumbnail"
                                                href="<?php the_permalink(); ?>"
                                                aria-label="<?php the_title_attribute(); ?>"
                                            >

                                                <?php
                                                $related_thumb = wartaradar_get_article_thumbnail_html(
                                                    'medium',
                                                    'lazy'
                                                );
                                                ?>

                                                <?php if ( $related_thumb ) : ?>

                                                    <?php echo wp_kses_post( $related_thumb ); ?>

                                                <?php else : ?>

                                                    <div class="wr-no-image">
                                                        WartaRadar
                                                    </div>

                                                <?php endif; ?>

                                            </a>

                                            <div class="wr-related-content">

                                                <div class="wr-feed-category">

                                                    <?php
                                                    $related_categories =
                                                        get_the_category();

                                                    if (
                                                        ! empty(
                                                            $related_categories
                                                        )
                                                    ) {
                                                        echo esc_html(
                                                            $related_categories[0]->name
                                                        );
                                                    }
                                                    ?>

                                                </div>

                                                <h3 class="wr-related-title">

                                                    <a href="<?php the_permalink(); ?>">
                                                        <?php the_title(); ?>
                                                    </a>

                                                </h3>

                                                <div class="wr-feed-time">

                                                    <?php
                                                    echo esc_html(
                                                        wp_date(
                                                            'd F Y',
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

                            </section>

                            <?php wp_reset_postdata(); ?>

                        <?php endif; ?>

                    </article>


                    <!-- =========================================
                         SIDEBAR
                         ========================================= -->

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

                                            <div class="wr-popular-thumb">

                                                <a href="<?php the_permalink(); ?>">

                                                    <?php
                                                    echo wartaradar_get_article_thumbnail_html(
                                                        'medium',
                                                        'eager'
                                                    );
                                                    ?>

                                                </a>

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


                        <!-- KOMENTAR TERBANYAK -->

                        <section class="wr-sidebar-box wr-most-commented">

                            <h2 class="wr-sidebar-title">
                                Komentar Terbanyak
                            </h2>

                            <?php
                            $most_commented_query = new WP_Query(
                                array(
                                    'post_type'              => 'post',
                                    'post_status'            => 'publish',
                                    'posts_per_page'         => 5,
                                    'orderby'                => 'comment_count',
                                    'order'                  => 'DESC',
                                    'ignore_sticky_posts'    => true,
                                    'no_found_rows'          => true,
                                    'update_post_meta_cache' => false,
                                    'update_post_term_cache' => false,
                                )
                            );
                            ?>

                            <?php if ( $most_commented_query->have_posts() ) : ?>

                                <ol class="wr-most-commented-list">

                                    <?php while ( $most_commented_query->have_posts() ) : ?>

                                        <?php $most_commented_query->the_post(); ?>

                                        <li class="wr-most-commented-item">

                                            <a
                                                class="wr-most-commented-thumb"
                                                href="<?php the_permalink(); ?>"
                                                aria-label="<?php echo esc_attr( get_the_title() ); ?>"
                                            >

                                                <?php if ( has_post_thumbnail() ) : ?>

                                                    <?php
                                                    the_post_thumbnail(
                                                        'medium',
                                                        array(
                                                            'loading' => 'lazy',
                                                        )
                                                    );
                                                    ?>

                                                <?php else : ?>

                                                    <span class="wr-most-commented-no-image">
                                                        WartaRadar
                                                    </span>

                                                <?php endif; ?>

                                            </a>

                                            <div class="wr-most-commented-content">

                                                <h3 class="wr-most-commented-title">

                                                    <a href="<?php the_permalink(); ?>">
                                                        <?php the_title(); ?>
                                                    </a>

                                                </h3>

                                                <span class="wr-most-commented-meta">

                                                    <?php
                                                    printf(
                                                        esc_html(
                                                            _n(
                                                                '%s komentar',
                                                                '%s komentar',
                                                                (int) get_comments_number(),
                                                                'wartaradar'
                                                            )
                                                        ),
                                                        number_format_i18n(
                                                            (int) get_comments_number()
                                                        )
                                                    );
                                                    ?>

                                                </span>

                                            </div>

                                        </li>

                                    <?php endwhile; ?>

                                </ol>

                            <?php else : ?>

                                <p class="wr-sidebar-empty">
                                    Belum ada komentar.
                                </p>

                            <?php endif; ?>

                            <?php wp_reset_postdata(); ?>

                        </section>


                        <!-- MEDIA ONLINE WARTARADAR -->

                        <?php wartaradar_render_social_box(); ?>

                    </aside>

                </div>

            <?php endwhile; ?>

        <?php else : ?>

            <div class="wr-empty-state">

                <h1>
                    Berita Tidak Ditemukan
                </h1>

                <p>
                    Berita yang Anda cari tidak tersedia.
                </p>

            </div>

        <?php endif; ?>

    </div>

</main>

<?php
get_footer();