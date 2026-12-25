<?php
/**
 * Sinkronisasi lampiran WordPress ke Google Drive API v3.
 * Menggunakan service account JWT tanpa library eksternal.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class WartaRadar_Google_Drive {

    const OPTION_CREDENTIALS = 'wartaradar_drive_service_account';
    const OPTION_ROOT_FOLDER = 'wartaradar_drive_root_folder';
    const META_FILE_ID = '_wartaradar_drive_file_id';
    const META_FOLDER_ID = '_wartaradar_drive_folder_id';
    const TOKEN_TRANSIENT = 'wartaradar_drive_access_token';
    const ROOT_FOLDER_ID = '11D_E_uS823A605f6YayQihsgBmn7sJd0';

    public static function init() {
        add_action( 'add_attachment', array( __CLASS__, 'sync_attachment' ), 20 );
    }

    public static function credentials_configured() {
        $json = trim( (string) get_option( self::OPTION_CREDENTIALS, '' ) );
        return '' !== $json && self::parse_credentials( $json );
    }

    public static function valid_credentials_json( $json ) {
        return '' !== trim( (string) $json ) && false !== self::parse_credentials( $json );
    }

    public static function sync_attachment( $attachment_id ) {
        $attachment_id = absint( $attachment_id );
        if ( ! $attachment_id || 'attachment' !== get_post_type( $attachment_id ) ) {
            return;
        }

        if ( get_post_meta( $attachment_id, self::META_FILE_ID, true ) ) {
            return;
        }

        $path = get_attached_file( $attachment_id );
        $mime = (string) get_post_mime_type( $attachment_id );
        if ( ! $path || ! is_readable( $path ) || ! self::media_type( $mime ) ) {
            return;
        }

        $result = self::upload( $attachment_id, $path, $mime );
        if ( is_wp_error( $result ) ) {
            update_post_meta( $attachment_id, '_wartaradar_drive_sync_error', $result->get_error_message() );
            return;
        }
        update_post_meta( $attachment_id, self::META_FILE_ID, $result['id'] );
        update_post_meta( $attachment_id, self::META_FOLDER_ID, $result['folder_id'] );
        delete_post_meta( $attachment_id, '_wartaradar_drive_sync_error' );
    }

    public static function upload( $attachment_id, $path, $mime ) {
        $token = self::access_token();
        if ( is_wp_error( $token ) ) {
            return $token;
        }

        $type = self::media_type( $mime );
        $category = self::category_name( $attachment_id );
        $folder_name = ucfirst( $type );
        $folder_id = self::ensure_folder( $token, $folder_name, self::root_folder_id() );
        if ( is_wp_error( $folder_id ) ) {
            return $folder_id;
        }
        $category_id = self::ensure_folder( $token, $category, $folder_id );
        if ( is_wp_error( $category_id ) ) {
            return $category_id;
        }

        $original = basename( $path );
        $name = sanitize_file_name( $category . '-' . gmdate( 'Ymd-His' ) . '-' . $original );
        $metadata = array(
            'name' => $name,
            'parents' => array( $category_id ),
            'description' => 'WartaRadar Media - ' . $category,
        );
        $data = file_get_contents( $path );
        if ( false === $data ) {
            return new WP_Error( 'wartaradar_drive_read_failed', 'Berkas media tidak dapat dibaca.' );
        }

        $boundary = 'WartaRadarDrive' . wp_rand( 100000, 999999 );
        $body = '--' . $boundary . "\r\n"
            . "Content-Type: application/json; charset=UTF-8\r\n\r\n"
            . wp_json_encode( $metadata ) . "\r\n"
            . '--' . $boundary . "\r\n"
            . 'Content-Type: ' . $mime . "\r\n\r\n"
            . $data . "\r\n"
            . '--' . $boundary . "--\r\n";

        $response = wp_remote_post(
            'https://www.googleapis.com/upload/drive/v3/files?uploadType=multipart&fields=id,parents',
            array(
                'timeout' => 120,
                'headers' => array(
                    'Authorization' => 'Bearer ' . $token,
                    'Content-Type' => 'multipart/related; boundary=' . $boundary,
                ),
                'body' => $body,
            )
        );
        if ( is_wp_error( $response ) ) {
            return $response;
        }
        $code = (int) wp_remote_retrieve_response_code( $response );
        $json = json_decode( wp_remote_retrieve_body( $response ), true );
        if ( $code < 200 || $code >= 300 || empty( $json['id'] ) ) {
            $message = ! empty( $json['error']['message'] ) ? $json['error']['message'] : 'Google Drive menolak unggahan.';
            return new WP_Error( 'wartaradar_drive_upload_failed', $message, array( 'status' => $code ) );
        }
        return array( 'id' => sanitize_text_field( $json['id'] ), 'folder_id' => $category_id );
    }

    private static function root_folder_id() {
        $value = trim( (string) get_option( self::OPTION_ROOT_FOLDER, self::ROOT_FOLDER_ID ) );
        return '' !== $value ? $value : self::ROOT_FOLDER_ID;
    }

    private static function media_type( $mime ) {
        if ( 0 === strpos( $mime, 'image/' ) ) {
            return 'gambar';
        }
        if ( 0 === strpos( $mime, 'video/' ) ) {
            return 'video';
        }
        if ( 0 === strpos( $mime, 'audio/' ) ) {
            return 'suara';
        }
        return '';
    }

    private static function category_name( $attachment_id ) {
        $category_id = absint( get_post_meta( $attachment_id, '_wartaradar_upload_category', true ) );
        if ( $category_id ) {
            $term = get_term( $category_id, 'category' );
            if ( $term && ! is_wp_error( $term ) ) {
                return sanitize_text_field( $term->name );
            }
        }
        $parent = (int) wp_get_post_parent_id( $attachment_id );
        if ( $parent ) {
            $terms = get_the_category( $parent );
            if ( ! empty( $terms ) && ! is_wp_error( $terms ) ) {
                return sanitize_text_field( $terms[0]->name );
            }
        }
        return 'Tanpa Kategori';
    }

    private static function ensure_folder( $token, $name, $parent_id ) {
        $query = sprintf(
            "name = '%s' and '%s' in parents and mimeType = 'application/vnd.google-apps.folder' and trashed = false",
            str_replace( "'", "\\'", $name ),
            str_replace( "'", "\\'", $parent_id )
        );
        $url = add_query_arg(
            array(
                'q' => $query,
                'pageSize' => 1,
                'fields' => 'files(id,name)',
            ),
            'https://www.googleapis.com/drive/v3/files'
        );
        $response = wp_remote_get( $url, array( 'timeout' => 30, 'headers' => array( 'Authorization' => 'Bearer ' . $token ) ) );
        if ( is_wp_error( $response ) ) {
            return $response;
        }
        $json = json_decode( wp_remote_retrieve_body( $response ), true );
        if ( ! empty( $json['files'][0]['id'] ) ) {
            return $json['files'][0]['id'];
        }

        $response = wp_remote_post(
            'https://www.googleapis.com/drive/v3/files?fields=id',
            array(
                'timeout' => 30,
                'headers' => array(
                    'Authorization' => 'Bearer ' . $token,
                    'Content-Type' => 'application/json; charset=UTF-8',
                ),
                'body' => wp_json_encode(
                    array(
                        'name' => $name,
                        'mimeType' => 'application/vnd.google-apps.folder',
                        'parents' => array( $parent_id ),
                    )
                ),
            )
        );
        if ( is_wp_error( $response ) ) {
            return $response;
        }
        $json = json_decode( wp_remote_retrieve_body( $response ), true );
        if ( empty( $json['id'] ) ) {
            return new WP_Error( 'wartaradar_drive_folder_failed', 'Folder Google Drive tidak dapat dibuat.' );
        }
        return $json['id'];
    }

    private static function access_token() {
        $cached = get_transient( self::TOKEN_TRANSIENT );
        if ( $cached ) {
            return $cached;
        }
        $credentials = self::parse_credentials( (string) get_option( self::OPTION_CREDENTIALS, '' ) );
        if ( ! $credentials || empty( $credentials['client_email'] ) || empty( $credentials['private_key'] ) ) {
            return new WP_Error( 'wartaradar_drive_not_configured', 'Kredensial Google Drive belum dikonfigurasi.' );
        }
        $now = time();
        $header = self::base64url( wp_json_encode( array( 'alg' => 'RS256', 'typ' => 'JWT' ) ) );
        $claim = self::base64url(
            wp_json_encode(
                array(
                    'iss' => $credentials['client_email'],
                    'scope' => 'https://www.googleapis.com/auth/drive',
                    'aud' => 'https://oauth2.googleapis.com/token',
                    'iat' => $now,
                    'exp' => $now + 3600,
                )
            )
        );
        $unsigned = $header . '.' . $claim;
        $signature = '';
        if ( ! openssl_sign( $unsigned, $signature, $credentials['private_key'], OPENSSL_ALGO_SHA256 ) ) {
            return new WP_Error( 'wartaradar_drive_sign_failed', 'JWT Google Drive tidak dapat ditandatangani.' );
        }
        $response = wp_remote_post(
            'https://oauth2.googleapis.com/token',
            array(
                'timeout' => 30,
                'body' => array(
                    'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                    'assertion' => $unsigned . '.' . self::base64url( $signature ),
                ),
            )
        );
        if ( is_wp_error( $response ) ) {
            return $response;
        }
        $json = json_decode( wp_remote_retrieve_body( $response ), true );
        if ( empty( $json['access_token'] ) ) {
            return new WP_Error( 'wartaradar_drive_token_failed', 'Token Google Drive tidak dapat dibuat.' );
        }
        set_transient( self::TOKEN_TRANSIENT, $json['access_token'], max( 60, absint( $json['expires_in'] ) - 60 ) );
        return $json['access_token'];
    }

    private static function parse_credentials( $json ) {
        $data = json_decode( $json, true );
        return is_array( $data ) && ! empty( $data['client_email'] ) && ! empty( $data['private_key'] ) ? $data : false;
    }

    private static function base64url( $value ) {
        return rtrim( strtr( base64_encode( $value ), '+/', '-_' ), '=' );
    }
}
