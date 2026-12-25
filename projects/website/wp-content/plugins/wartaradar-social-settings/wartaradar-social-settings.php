<?php
/**
 * Plugin Name: WartaRadar Social Settings
 * Description: Penyimpanan tautan saluran resmi WartaRadar melalui WordPress REST API.
 * Version: 1.0.0
 * Requires PHP: 8.0
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

define( 'WRSS_OPTION_NAME', 'wartaradar_social_channel_urls' );

function wrss_default_urls() {
    return array(
        'whatsapp'  => 'https://api.whatsapp.com/send?phone=6285322557559',
        'youtube'   => 'https://www.youtube.com/@wartaradar',
        'tiktok'    => 'https://www.tiktok.com/@wartaradar',
        'instagram' => 'https://www.instagram.com/wartaradar.official',
        'twitter'   => 'https://x.com/wartaradar',
        'facebook'  => 'https://facebook.com/wartaradar',
    );
}

function wrss_get_urls() {
    $defaults = wrss_default_urls();
    $saved    = get_option( WRSS_OPTION_NAME, array() );

    if ( ! is_array( $saved ) ) {
        $saved = array();
    }

    $result = array();

    foreach ( $defaults as $id => $default_url ) {
        $candidate = isset( $saved[ $id ] ) && is_string( $saved[ $id ] )
            ? esc_url_raw( $saved[ $id ], array( 'https' ) )
            : '';

        $result[ $id ] = $candidate !== '' ? $candidate : $default_url;
    }

    return $result;
}

function wrss_validate_urls( $urls ) {
    $defaults = wrss_default_urls();

    if ( ! is_array( $urls ) ) {
        return new WP_Error(
            'wrss_invalid_urls',
            'Format tautan tidak valid.',
            array( 'status' => 400 )
        );
    }

    $clean = array();

    foreach ( $defaults as $id => $default_url ) {
        if ( ! isset( $urls[ $id ] ) || ! is_string( $urls[ $id ] ) ) {
            return new WP_Error(
                'wrss_missing_url',
                'URL untuk kanal ' . $id . ' wajib diisi.',
                array( 'status' => 400 )
            );
        }

        $url = trim( $urls[ $id ] );

        if (
            $url === '' ||
            ! wp_http_validate_url( $url ) ||
            strtolower( (string) wp_parse_url( $url, PHP_URL_SCHEME ) ) !== 'https'
        ) {
            return new WP_Error(
                'wrss_invalid_url',
                'Setiap tautan harus berupa URL HTTPS yang valid. Kanal: ' . $id,
                array( 'status' => 400 )
            );
        }

        $clean[ $id ] = esc_url_raw( $url, array( 'https' ) );
    }

    return $clean;
}

function wrss_register_routes() {
    register_rest_route(
        'warta-radar-social/v1',
        '/links',
        array(
            array(
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => function () {
                    return rest_ensure_response(
                        array( 'urls' => wrss_get_urls() )
                    );
                },
                'permission_callback' => '__return_true',
            ),
            array(
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => 'wrss_save_urls',
                'permission_callback' => 'wrss_admin_permission',
            ),
            array(
                'methods'             => WP_REST_Server::DELETABLE,
                'callback'            => 'wrss_reset_urls',
                'permission_callback' => 'wrss_admin_permission',
            ),
        )
    );
}
add_action( 'rest_api_init', 'wrss_register_routes' );

function wrss_admin_permission() {
    if ( ! current_user_can( 'manage_options' ) ) {
        return new WP_Error(
            'wrss_forbidden',
            'Hanya Administrator yang dapat mengubah tautan saluran resmi.',
            array( 'status' => 403 )
        );
    }

    return true;
}

function wrss_save_urls( WP_REST_Request $request ) {
    $body = $request->get_json_params();
    $urls = isset( $body['urls'] ) ? $body['urls'] : null;
    $clean = wrss_validate_urls( $urls );

    if ( is_wp_error( $clean ) ) {
        return $clean;
    }

    update_option( WRSS_OPTION_NAME, $clean, false );

    return rest_ensure_response(
        array(
            'success' => true,
            'urls'    => wrss_get_urls(),
            'message' => 'Tautan saluran resmi berhasil disimpan.',
        )
    );
}

function wrss_reset_urls() {
    delete_option( WRSS_OPTION_NAME );

    return rest_ensure_response(
        array(
            'success' => true,
            'urls'    => wrss_default_urls(),
            'message' => 'Tautan saluran resmi dikembalikan ke nilai bawaan.',
        )
    );
}