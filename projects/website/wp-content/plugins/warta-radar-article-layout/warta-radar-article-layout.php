<?php

/**
 * Plugin Name: WartaRadar Article Layout Repair
 * Description: Menampilkan isi berita, gambar, dan placement iklan secara rapi pada detail artikel WartaRadar.
 * Version: 1.0.0
 * Author: WartaRadar
 * Requires at least: 6.0
 * Requires PHP: 7.4
 */

if (! defined('ABSPATH')) {
    exit;
}

/**
 * Load the article renderer on the public-facing site.
 */
function wral_enqueue_assets()
{
    $base_path = plugin_dir_path(__FILE__);
    $base_url  = plugin_dir_url(__FILE__);
    $js_path   = $base_path . 'assets/article-layout.js';
    $css_path  = $base_path . 'assets/article-layout.css';

    wp_enqueue_style(
        'wral-article-layout',
        $base_url . 'assets/article-layout.css',
        array(),
        is_file($css_path) ? (string) filemtime($css_path) : '1.0.0'
    );

    wp_enqueue_script(
        'wral-article-layout',
        $base_url . 'assets/article-layout.js',
        array(),
        is_file($js_path) ? (string) filemtime($js_path) : '1.0.0',
        true
    );

    wp_localize_script(
        'wral-article-layout',
        'WRArticleLayout',
        array(
            'postApi' => esc_url_raw(rest_url('wp/v2/posts/')),
            'adApi'   => esc_url_raw(rest_url('warta-radar/v1/article-ads')),
            'homeAdsApi' => esc_url_raw(rest_url('warta-radar/v1/homepage-ads')),
            'editorialApi' => esc_url_raw(rest_url('warta-radar/v1/homepage-editorial')),
        )
    );
}
add_action('wp_enqueue_scripts', 'wral_enqueue_assets');

/**
 * Add a dedicated logo-row option to the existing WRMI placement editor.
 *
 * @param string $hook Current admin screen hook.
 * @return void
 */
function wral_enqueue_placement_admin_assets($hook)
{
    if (! in_array($hook, array('post.php', 'post-new.php'), true)) {
        return;
    }

    $screen = function_exists('get_current_screen') ? get_current_screen() : null;
    if (! $screen || 'wrmi_placement' !== $screen->post_type) {
        return;
    }

    $path = plugin_dir_path(__FILE__) . 'assets/admin-placement.js';
    $url  = plugin_dir_url(__FILE__) . 'assets/admin-placement.js';

    wp_enqueue_script(
        'wral-placement-admin',
        $url,
        array(),
        is_file($path) ? (string) filemtime($path) : '1.0.0',
        true
    );

    $post_id = isset($_GET['post']) ? absint($_GET['post']) : 0;
    wp_localize_script(
        'wral-placement-admin',
        'WRALPlacementAdmin',
        array(
            'savedPosition' => $post_id
                ? (string) get_post_meta($post_id, '_wrmi_placement_position', true)
                : '',
        )
    );
}
add_action('admin_enqueue_scripts', 'wral_enqueue_placement_admin_assets');

/**
 * Extend the Manajemen Jurnal homepage form with a second headline selector.
 *
 * @param string $hook Current admin screen hook.
 * @return void
 */
function wral_enqueue_editorial_admin_assets($hook)
{
    if (
        ! in_array($hook, array('admin.php'), true)
        || ! isset($_GET['page'])
        || 'wrmj-editorial-settings' !== sanitize_key(wp_unslash($_GET['page']))
    ) {
        return;
    }

    $path = plugin_dir_path(__FILE__) . 'assets/editorial-settings.js';
    $url  = plugin_dir_url(__FILE__) . 'assets/editorial-settings.js';

    wp_enqueue_script(
        'wral-editorial-settings',
        $url,
        array(),
        is_file($path) ? (string) filemtime($path) : '1.0.0',
        true
    );

    wp_localize_script(
        'wral-editorial-settings',
        'WRALEditorialSettings',
        array('secondHeadlineId' => wral_get_secondary_headline_id())
    );
}
add_action('admin_enqueue_scripts', 'wral_enqueue_editorial_admin_assets');

/**
 * Return the currently valid second headline ID.
 *
 * @return int
 */
function wral_get_secondary_headline_id()
{
    $settings = get_option('wrmj_homepage_editorial', array());
    $post_id  = is_array($settings) && isset($settings['headline_second_id'])
        ? absint($settings['headline_second_id'])
        : 0;

    if (
        ! $post_id
        || ! function_exists('wrmj_editorial_is_valid_published_post')
        || ! wrmj_editorial_is_valid_published_post($post_id)
    ) {
        return 0;
    }

    return $post_id;
}

/**
 * Save both homepage headlines and Sorotan picks from the editorial settings form.
 * The second headline is also included in editor_pick_ids internally so the active
 * React theme provides its existing article object and click handler for promotion.
 *
 * @return void
 */
function wral_save_homepage_editorial()
{
    if (
        ! function_exists('wrmj_editorial_user_can_manage')
        || ! wrmj_editorial_user_can_manage()
    ) {
        wp_die('Anda tidak memiliki izin untuk mengelola pilihan editorial.');
    }

    check_admin_referer('wrmj_save_homepage_editorial', 'wrmj_editorial_nonce');

    $headline_id = isset($_POST['headline_id'])
        ? absint(wp_unslash($_POST['headline_id']))
        : 0;
    $second_id = isset($_POST['headline_second_id'])
        ? absint(wp_unslash($_POST['headline_second_id']))
        : 0;

    foreach (array($headline_id, $second_id) as $post_id) {
        if (
            $post_id
            && (
                ! function_exists('wrmj_editorial_is_valid_published_post')
                || ! wrmj_editorial_is_valid_published_post($post_id)
            )
        ) {
            wp_die('Kedua Headline Utama harus berupa artikel berita yang sudah terbit.');
        }
    }

    if ($headline_id && $headline_id === $second_id) {
        wp_die('Pilih artikel yang berbeda untuk Headline Utama 1 dan 2.');
    }

    $raw_pick_ids = isset($_POST['editor_pick_ids'])
        ? wp_unslash($_POST['editor_pick_ids'])
        : array();
    if (! is_array($raw_pick_ids)) {
        $raw_pick_ids = array();
    }

    $editor_pick_ids = array();
    foreach ($raw_pick_ids as $raw_id) {
        $post_id = absint($raw_id);
        if (
            $post_id
            && $post_id !== $headline_id
            && $post_id !== $second_id
            && wrmj_editorial_is_valid_published_post($post_id)
            && ! in_array($post_id, $editor_pick_ids, true)
        ) {
            $editor_pick_ids[] = $post_id;
        }
    }

    if ($second_id) {
        $editor_pick_ids[] = $second_id;
    }

    update_option(
        'wrmj_homepage_editorial',
        array(
            'headline_id'        => $headline_id,
            'headline_second_id' => $second_id,
            'editor_pick_ids'    => $editor_pick_ids,
        ),
        false
    );

    wp_safe_redirect(
        add_query_arg(
            'updated',
            '1',
            admin_url('admin.php?page=wrmj-editorial-settings')
        )
    );
    exit;
}
add_action('admin_post_wral_save_homepage_editorial', 'wral_save_homepage_editorial');

/**
 * Restore the extension's logo placement after WRMI saves its built-in fields.
 *
 * @param int $post_id Placement post ID.
 * @return void
 */
function wral_save_logo_placement($post_id)
{
    if (
        empty($_POST['wrmi_placement_nonce'])
        || ! wp_verify_nonce(
            sanitize_text_field(wp_unslash($_POST['wrmi_placement_nonce'])),
            'wrmi_placement_save'
        )
        || (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE)
        || wp_is_post_revision($post_id)
        || ! current_user_can('edit_post', $post_id)
    ) {
        return;
    }

    $is_logo = isset($_POST['wral_logo_placement'])
        && '1' === sanitize_text_field(wp_unslash($_POST['wral_logo_placement']));

    if ($is_logo) {
        update_post_meta($post_id, '_wrmi_placement_position', 'logo');
        update_post_meta($post_id, '_wral_logo_placement', '1');
    } else {
        delete_post_meta($post_id, '_wral_logo_placement');
    }
}
add_action('save_post_wrmi_placement', 'wral_save_logo_placement', 20);

/**
 * Render only configured article ad placements for the frontend renderer.
 * The allow-list prevents this public endpoint from being used to enumerate
 * arbitrary internal placement names.
 *
 * @return WP_REST_Response
 */
function wral_get_article_ads()
{
    $ads = array();

    if (! function_exists('wrmi_render_placement')) {
        return new WP_REST_Response($ads, 200);
    }

    foreach (array('header', 'mid_content', 'article') as $position) {
        ob_start();
        wrmi_render_placement($position);
        $markup = trim((string) ob_get_clean());

        if ('' !== $markup) {
            $ads[$position] = $markup;
        }
    }

    $response = new WP_REST_Response($ads, 200);
    $response->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');

    return $response;
}

/**
 * Register the narrow public endpoint used by the article modal.
 */
function wral_register_rest_routes()
{
    register_rest_route(
        'warta-radar/v1',
        '/article-ads',
        array(
            'methods'             => WP_REST_Server::READABLE,
            'callback'            => 'wral_get_article_ads',
            'permission_callback' => '__return_true',
        )
    );

    register_rest_route(
        'warta-radar/v1',
        '/homepage-ads',
        array(
            'methods'             => WP_REST_Server::READABLE,
            'callback'            => 'wral_get_homepage_ads',
            'permission_callback' => '__return_true',
        )
    );

    register_rest_route(
        'warta-radar/v1',
        '/homepage-editorial',
        array(
            'methods'             => WP_REST_Server::READABLE,
            'callback'            => 'wral_get_homepage_editorial',
            'permission_callback' => '__return_true',
        )
    );
}
add_action('rest_api_init', 'wral_register_rest_routes');

/**
 * Return the optional second headline used by the homepage renderer.
 *
 * @return WP_REST_Response
 */
function wral_get_homepage_editorial()
{
    $response = new WP_REST_Response(
        array('headlineSecondId' => wral_get_secondary_headline_id()),
        200
    );
    $response->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');

    return $response;
}

/**
 * Render configured homepage placements using WartaRadar Manajemen Iklan.
 *
 * @return WP_REST_Response
 */
function wral_get_homepage_ads()
{
    $ads = array();

    if (function_exists('wrmi_render_placement')) {
        foreach (array('logo', 'top', 'header', 'feed', 'sidebar') as $position) {
            ob_start();
            wrmi_render_placement($position);
            $markup = trim((string) ob_get_clean());

            if ('' !== $markup) {
                $ads[$position] = array(
                    'label'  => 'logo' === $position
                        ? 'LOGO / MITRA'
                        : (function_exists('wrmi_get_placement_label')
                            ? wrmi_get_placement_label($position)
                            : strtoupper($position)),
                    'markup' => $markup,
                );
            }
        }
    }

    $response = new WP_REST_Response($ads, 200);
    $response->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');

    return $response;
}
