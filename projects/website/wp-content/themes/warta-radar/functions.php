
<?php
/**
 * Warta Radar Theme Functions and Definitions
 *
 * @package Warta_Radar
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Theme setup.
 */
function warta_radar_theme_setup() {
    add_theme_support('title-tag');
    add_theme_support('post-thumbnails');
    add_theme_support('html5', array(
        'search-form',
        'comment-form',
        'comment-list',
        'gallery',
        'caption',
    ));
}
add_action('after_setup_theme', 'warta_radar_theme_setup');

/**
 * Enqueue the current Vite build and pass WordPress data to React.
 */
function warta_radar_enqueue_scripts() {
    $theme_dir = get_template_directory();
    $theme_uri = get_template_directory_uri();

    wp_enqueue_style(
        'warta-radar-style',
        get_stylesheet_uri(),
        array(),
        '1.0.0'
    );

    $css_file = $theme_dir . '/assets/index-BLS9SN3C.css';

    if (is_file($css_file)) {
        wp_enqueue_style(
            'warta-radar-bundle-css',
            $theme_uri . '/assets/index-BLS9SN3C.css',
            array('warta-radar-style'),
            filemtime($css_file)
        );
    }

    $js_file = $theme_dir . '/assets/index-DOj6wUT-.js';

    if (!is_file($js_file)) {
        return;
    }

    wp_enqueue_script(
        'warta-radar-bundle-js',
        $theme_uri . '/assets/index-DOj6wUT-.js',
        array(),
        filemtime($js_file),
        true
    );

    $warta_posts = get_posts(array(
        'post_type' => 'post',
        'post_status' => 'publish',
        'numberposts' => 100,
        'orderby' => 'date',
        'order' => 'DESC',
    ));

    $warta_articles = array();

    /*
     * Pilihan editorial dimiliki plugin Manajemen Jurnal.
     * Jika plugin tidak aktif, tidak ada artikel yang otomatis dipilih.
     */
    $editorial_data = function_exists('wrmj_get_homepage_editorial_data')
        ? wrmj_get_homepage_editorial_data()
        : array(
            'headline_id' => 0,
            'editor_pick_ids' => array(),
        );

    $headline_post_id = absint($editorial_data['headline_id']);
    $editor_pick_ids = array_map(
        'absint',
        (array) $editorial_data['editor_pick_ids']
    );

    /*
     * Pilihan editorial tetap dimuat meskipun artikelnya lebih lama
     * daripada 100 berita terbaru yang menjadi sumber feed utama.
     */
    $editorial_post_ids = array_values(
        array_unique(
            array_filter(
                array_merge(
                    array( $headline_post_id ),
                    $editor_pick_ids
                )
            )
        )
    );

    if ( ! empty( $editorial_post_ids ) ) {
        $editorial_posts = get_posts(
            array(
                'post_type'      => 'post',
                'post_status'    => 'publish',
                'post__in'       => $editorial_post_ids,
                'posts_per_page' => -1,
                'orderby'        => 'post__in',
            )
        );

        $existing_post_ids = array_map(
            'absint',
            wp_list_pluck( $warta_posts, 'ID' )
        );

        foreach ( $editorial_posts as $editorial_post ) {
            if ( ! in_array( (int) $editorial_post->ID, $existing_post_ids, true ) ) {
                $warta_posts[] = $editorial_post;
            }
        }
    }

    foreach ($warta_posts as $post_item) {
        $post_id = (int) $post_item->ID;

        /*
         * Read the podcast flag without modifying WartaRadar Core.
         */
        if (function_exists('wartaradar_core_is_podcast')) {
            $is_podcast = (bool) wartaradar_core_is_podcast($post_id);
        } else {
            $podcast_meta = get_post_meta(
                $post_id,
                '_wartaradar_is_podcast',
                true
            );

            $is_podcast = in_array(
                $podcast_meta,
                array('1', 1, true, 'true'),
                true
            );
        }

        /*
         * Podcast posts must not enter the ordinary news feed.
         */
        if ($is_podcast) {
            continue;
        }

        if (
            count($warta_articles) >= 40
            && !in_array($post_id, $editorial_post_ids, true)
        ) {
            continue;
        }

        $post_categories = get_the_category($post_id);

        $category_name = !empty($post_categories)
            ? $post_categories[0]->name
            : 'Berita';

        $category_id = !empty($post_categories)
            ? (int) $post_categories[0]->term_id
            : 0;

        $author_name = get_the_author_meta(
            'display_name',
            $post_item->post_author
        );

        $image_url = get_the_post_thumbnail_url($post_id, 'large');

        $plain_excerpt = has_excerpt($post_id)
            ? get_the_excerpt($post_id)
            : wp_trim_words(
                wp_strip_all_tags($post_item->post_content),
                32,
                "\xE2\x80\xA6"
            );

        $paragraphs = preg_split(
            '/\R+/',
            trim(wp_strip_all_tags($post_item->post_content))
        );

        $paragraphs = array_values(
            array_filter(array_map('trim', $paragraphs))
        );

        if (empty($paragraphs)) {
            $paragraphs = array($plain_excerpt);
        }

        $word_count = str_word_count(
            wp_strip_all_tags($post_item->post_content)
        );

        $warta_articles[] = array(
            'id' => 'wp-' . $post_id,
            'wpId' => $post_id,
            'title' => get_the_title($post_id),
            'slug' => $post_item->post_name,
            'summary' => $plain_excerpt,
            'kicker' => strtoupper($category_name),
            'category' => $category_name,
            'categoryId' => $category_id,
            'region' => 'Nasional',
            'author' => array(
                'name' => $author_name
                    ? $author_name
                    : get_bloginfo('name'),
                'role' => 'Redaksi',
            ),
            'date' => get_the_date('l, j F Y', $post_id),
            'timeAgo' => human_time_diff(
                get_post_time('U', true, $post_id),
                current_time('timestamp')
            ) . ' yang lalu',
            'readTime' => max(
                1,
                (int) ceil($word_count / 200)
            ) . ' menit baca',
            'image' => $image_url ? esc_url_raw($image_url) : '',
            'imageCaption' => get_the_title($post_id),
            'isLead' => $post_id === $headline_post_id,
            'isTrending' => false,
            'isEditorPick' => in_array($post_id, $editor_pick_ids, true),
            'is_podcast' => false,
            'views' => 0,
            'commentsCount' => (int) $post_item->comment_count,
            'content' => $paragraphs,
            'url' => get_permalink($post_id),
        );
    }

    wp_localize_script(
        'warta-radar-bundle-js',
        'wartaRadarWP',
        array(
            'siteUrl' => esc_url(home_url('/')),
            'restUrl' => esc_url_raw(rest_url()),
            'nonce' => wp_create_nonce('wp_rest'),
            'siteName' => get_bloginfo('name'),
            'siteDesc' => get_bloginfo('description'),
            'logoUrl' => (function () {
                $logo_id = absint(
                    get_option('wr_logo_attachment_id', 0)
                );

                $logo_url = $logo_id
                    ? wp_get_attachment_image_url($logo_id, 'full')
                    : false;

                return $logo_url
                    ? esc_url_raw($logo_url)
                    : esc_url_raw(get_theme_file_uri('logo.png'));
            })(),
            'logoWidth' => min(
                600,
                max(60, absint(get_option('wr_logo_width', 180)))
            ),
            'isLoggedIn' => is_user_logged_in(),
        'canManageSocialLinks' => current_user_can('manage_options'),
        'canManageFooterContent' => current_user_can('manage_options'),
            'articles' => $warta_articles,
            'headlineArticleId' => $headline_post_id,
            'editorPickIds' => $editor_pick_ids,
        )
    );
}
add_action('wp_enqueue_scripts', 'warta_radar_enqueue_scripts');

/**
 * Load the Vite bundle as an ES module.
 */
function warta_radar_script_type_module($tag, $handle, $src) {
    if ($handle === 'warta-radar-bundle-js') {
        return '<script type="module" src="' . esc_url($src) . '"></script>';
    }

    return $tag;
}
add_filter('script_loader_tag', 'warta_radar_script_type_module', 10, 3);

require_once get_template_directory() . '/includes/logo-settings.php';



