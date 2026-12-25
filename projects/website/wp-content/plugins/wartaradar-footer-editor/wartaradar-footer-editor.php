<?php
/**
 * Plugin Name: WartaRadar Footer & Page Inline Editor
 * Description: Penyimpanan konten footer dan halaman informasi melalui REST API, khusus Administrator.
 * Version: 1.0.0
 * Requires PHP: 8.0
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

define( 'WRFE_OPTION_NAME', 'warta_radar_editable_regions' );

function wrfe_default_regions() {
    return array(
        'redaksi'      => '',
        'redaksi-legal' => '',
        'redaksi-struktur' => '',
        'redaksi-integritas' => '',
                'pedoman-landasan' => '',
        'pedoman-verifikasi' => '',
        'pedoman-hak-jawab' => '',
        'pedoman-perlindungan' => '',
        'pedoman-suap' => '',
        'pedoman-pengaduan' => '',
        'pedoman-isi' => '',
        'pedoman'      => '',
        'kontak-header'=> '',
        'kontak-info'  => '',
        'kontak-alamat' => '',
        'kontak-telepon' => '',
        'kontak-email' => '',
        'kontak-jam' => '',
        'rate-card'    => '',
        'footer-legal' => '',
        'footer-intro' => '',
        'rate-card-benefits' => '',
        'rate-card-header' => '',
        'footer-title' => '',
        'footer-susunan'=> '',
        'footer-pedoman'=> '',
        'footer-rate'  => '',
        'footer-kontak'=> '',
        'footer-phone' => '',
        'footer-email' => '',
    );
}

function wrfe_get_regions() {
    $saved = get_option( WRFE_OPTION_NAME, array() );
    if ( ! is_array( $saved ) ) {
        $saved = array();
    }

    $result = wrfe_default_regions();
    foreach ( $result as $key => $unused ) {
        if ( isset( $saved[ $key ] ) && is_string( $saved[ $key ] ) ) {
            $result[ $key ] = $saved[ $key ];
        }
    }
    return $result;
}

function wrfe_admin_permission() {
    if ( ! current_user_can( 'manage_options' ) ) {
        return new WP_Error(
            'wrfe_forbidden',
            'Hanya Administrator yang dapat mengubah konten ini.',
            array( 'status' => 403 )
        );
    }
    return true;
}

function wrfe_register_routes() {
    register_rest_route(
        'warta-radar-footer/v1',
        '/content',
        array(
            array(
                'methods' => WP_REST_Server::READABLE,
                'callback' => function () {
                    return rest_ensure_response( array( 'content' => wrfe_get_regions() ) );
                },
                'permission_callback' => '__return_true',
            ),
            array(
                'methods' => WP_REST_Server::CREATABLE,
                'callback' => 'wrfe_save_region',
                'permission_callback' => 'wrfe_admin_permission',
                'args' => array(
                    'key' => array( 'required' => true, 'type' => 'string' ),
                    'html' => array( 'required' => true, 'type' => 'string' ),
                ),
            ),
        )
    );
}
add_action( 'rest_api_init', 'wrfe_register_routes' );

function wrfe_save_region( WP_REST_Request $request ) {
    $key = sanitize_key( (string) $request->get_param( 'key' ) );
    $html = $request->get_param( 'html' );
    $allowed = array_keys( wrfe_default_regions() );

    if ( ! in_array( $key, $allowed, true ) ) {
        return new WP_Error( 'wrfe_invalid_key', 'Bagian konten tidak dikenal.', array( 'status' => 400 ) );
    }
    if ( ! is_string( $html ) || strlen( $html ) > 150000 ) {
        return new WP_Error( 'wrfe_invalid_content', 'Konten tidak valid atau terlalu besar.', array( 'status' => 400 ) );
    }

    $content = wrfe_get_regions();
    $content[ $key ] = wp_kses_post( $html );
    update_option( WRFE_OPTION_NAME, $content, false );

    return rest_ensure_response(
        array(
            'success' => true,
            'key' => $key,
            'html' => $content[ $key ],
            'message' => 'Konten berhasil disimpan.',
        )
    );
}