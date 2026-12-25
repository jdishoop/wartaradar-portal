<?php
/**
 * Plugin Name: WartaRadar Media App
 * Plugin URI: https://wartaradar.com
 * Description: API login token, daftar artikel, editor, dan unggah gambar untuk aplikasi Android WartaRadar Media.
 * Version: 1.0.9
 * Author: WartaRadar
 * Author URI: https://wartaradar.com
 * Text Domain: wartaradar-media-app
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class WartaRadar_Media_App {

    const VERSION    = '1.2.0';
    public static $id_card;
    const DB_VERSION = '1.0.0';
    const REST_NS    = 'wartaradar/v1';
    const OPTION_DB  = 'wartaradar_media_app_db';
    const OPTION_PUBLISH_ALL = 'wartaradar_app_publish_all';
    const APP_PACKAGE = 'com.wartaradar.media';
    const APP_VERSION_NAME = '1.0.9';
    const APP_VERSION_CODE = 10;
    const APP_UPDATE_NOTES = 'Versi 1.0.9: default posting Foto dan WartaRadar News.';
    const OPTION_APP_VERSION_NAME = 'wartaradar_app_version_name';
    const OPTION_APP_VERSION_CODE = 'wartaradar_app_version_code';
    const OPTION_APP_APK_URL = 'wartaradar_app_apk_url';
    const OPTION_APP_UPDATE_NOTES = 'wartaradar_app_update_notes';
    const OPTION_APP_UPDATE_MANDATORY = 'wartaradar_app_update_mandatory';
    const TOKEN_DAYS = 90;
    const CLEANUP_HOOK = 'wartaradar_app_cleanup_tokens';

    /**
     * Fungsi membuat Custom Post Type Lowongan Kerja.
     */
    public static function register_lowongan_kerja_post_type() {
        $labels = array(
            'name'               => _x( 'Lowongan Kerja', 'post type general name', 'wartaradar-media-app' ),
            'singular_name'      => _x( 'Lowongan Kerja', 'post type singular name', 'wartaradar-media-app' ),
            'menu_name'          => _x( 'Lowongan Kerja', 'admin menu name', 'wartaradar-media-app' ),
            'name_admin_bar'     => _x( 'Lowongan Kerja', 'add new on admin bar', 'wartaradar-media-app' ),
            'add_new'            => _x( 'Tambah Lowongan', 'new post', 'wartaradar-media-app' ),
            'add_new_item'       => __( 'Tambah Lowongan Kerja Baru', 'wartaradar-media-app' ),
            'new_item'           => __( 'Lowongan Kerja Baru', 'wartaradar-media-app' ),
            'edit_item'          => __( 'Edit Lowongan Kerja', 'wartaradar-media-app' ),
            'view_item'          => __( 'Lihat Lowongan Kerja', 'wartaradar-media-app' ),
            'all_items'          => __( 'Semua Lowongan Kerja', 'wartaradar-media-app' ),
            'search_items'       => __( 'Cari Lowongan Kerja', 'wartaradar-media-app' ),
            'parent_item_col'    => __( 'Parent Lowongan', 'wartaradar-media-app' ),
            'not_found'          => __( 'Tidak ditemukan lowongan kerja', 'wartaradar-media-app' ),
            'not_found_in_trash' => __( 'Tidak ditemukan di keranjang', 'wartaradar-media-app' ),
        );

        $args = array(
            'labels'             => $labels,
            'public'             => true,
            'publicly_queryable' => true,
            'show_ui'            => true,
            'show_in_menu'       => true,
            'query_var'          => true,
            'rewrite'            => array( 'slug' => 'lowongan', 'with_front' => false ),
            'capability_type'    => 'post',
            'has_archive'        => false,
            'hierarchical'       => false,
            'menu_position'      => 20,
            'menu_icon'          => 'dashicons-businessman',
            'supports'           => array( 'title', 'editor', 'excerpt', 'thumbnail', 'custom-fields' ),
            'show_in_rest'       => true,
        );

        register_post_type( 'lowongan_kerja', $args );
    }

    /**
     * Daftar route REST.
     */
    public static function init() {
        require_once plugin_dir_path( __FILE__ ) . 'includes/class-wr-id-card.php';
        require_once plugin_dir_path( __FILE__ ) . 'includes/class-wr-surat-tugas.php';
        require_once plugin_dir_path( __FILE__ ) . 'includes/class-wr-google-drive.php';
        self::$id_card = new WartaRadar_ID_Card();
        WartaRadar_Google_Drive::init();
        add_action( 'init', array( 'WartaRadar_Surat_Tugas', 'register_post_type' ), 5 );
        add_action( 'init', array( __CLASS__, 'register_lowongan_kerja_post_type' ), 5 );
        add_action( 'add_meta_boxes', array( 'WartaRadar_Surat_Tugas', 'register_admin' ) );
        add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
        add_filter( 'determine_current_user', array( __CLASS__, 'authenticate_token' ), 20 );
        add_action( 'admin_menu', array( __CLASS__, 'admin_menu' ) );
        add_action( 'admin_enqueue_scripts', array( __CLASS__, 'admin_default_post_script' ) );
        add_action( 'admin_post_wartaradar_app_revoke_token', array( __CLASS__, 'handle_revoke_token' ) );
        add_action( 'admin_post_wartaradar_app_save_settings', array( __CLASS__, 'handle_save_settings' ) );
        add_action( 'after_password_reset', array( __CLASS__, 'revoke_all_tokens' ) );
        add_action( 'init', array( __CLASS__, 'schedule_cleanup' ) );
        add_action( 'init', array( __CLASS__, 'ensure_posting_defaults' ), 20 );
        add_filter( 'wp_insert_post_data', array( __CLASS__, 'default_post_author' ), 20, 2 );
        add_action( self::CLEANUP_HOOK, array( __CLASS__, 'cleanup_expired_tokens' ) );
    }

    /**
     * Buat tabel token saat plugin aktif.
     */
    public static function activate() {
        global $wpdb;

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        $table   = self::tokens_table();
        $collate = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE {$table} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            user_id bigint(20) unsigned NOT NULL,
            token_hash char(64) NOT NULL,
            device_name varchar(120) NOT NULL DEFAULT '',
            created_at datetime NOT NULL,
            last_used_at datetime NULL,
            expires_at datetime NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY token_hash (token_hash),
            KEY user_id (user_id),
            KEY expires_at (expires_at)
        ) {$collate};";

        dbDelta( $sql );
        update_option( self::OPTION_DB, self::DB_VERSION, false );

        if ( ! wp_next_scheduled( self::CLEANUP_HOOK ) ) {
            wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CLEANUP_HOOK );
        }
    }

    /**
     * Jadwalkan pembersihan token kedaluwarsa harian.
     */
    public static function schedule_cleanup() {
        if ( ! wp_next_scheduled( self::CLEANUP_HOOK ) ) {
            wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CLEANUP_HOOK );
        }
    }

    /**
     * Default editor website dan API: kategori Foto serta identitas redaksi.
     */
    public static function ensure_posting_defaults() {
        if ( '1' === (string) get_option( 'wartaradar_posting_defaults_ready', '0' ) ) {
            return;
        }

        $foto = get_category_by_slug( 'foto' );
        if ( $foto ) {
            update_option( 'default_category', (int) $foto->term_id, false );
        }

        $author = self::default_news_author();
        if ( $author && 'WartaRadar News' !== $author->display_name ) {
            wp_update_user(
                array(
                    'ID'           => (int) $author->ID,
                    'display_name' => 'WartaRadar News',
                    'nickname'     => 'WartaRadar News',
                )
            );
        }

        update_option( 'wartaradar_posting_defaults_ready', '1', false );
    }

    private static function default_news_author() {
        $author = get_user_by( 'login', 'redaksi' );

        if ( ! $author ) {
            $users = get_users(
                array(
                    'search'         => '*WartaRadar News*',
                    'search_columns' => array( 'display_name', 'user_nicename' ),
                    'number'         => 1,
                )
            );
            $author = ! empty( $users ) ? $users[0] : false;
        }

        return $author;
    }

    public static function default_post_author( $data, $postarr ) {
        if ( ! empty( $postarr['ID'] ) || 'post' !== ( $data['post_type'] ?? '' ) ) {
            return $data;
        }

        $author = self::default_news_author();
        if ( $author ) {
            $data['post_author'] = (string) $author->ID;
        }

        return $data;
    }

    /**
     * Menandai Foto dan WartaRadar News langsung pada panel editor Gutenberg.
     */
    public static function admin_default_post_script( $hook ) {
        if ( ! in_array( $hook, array( 'post-new.php', 'post.php' ), true ) ) {
            return;
        }

        $screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
        if ( ! $screen || 'post' !== $screen->post_type || 'post-new.php' !== $hook ) {
            return;
        }

        $foto = get_category_by_slug( 'foto' );
        $author = self::default_news_author();
        if ( ! $foto || ! $author ) {
            return;
        }

        wp_enqueue_script( 'wp-dom-ready' );
        wp_add_inline_script(
            'wp-dom-ready',
            'wp.domReady(function(){' .
                'var done=false;' .
                'var apply=function(){' .
                    'if(done||!wp.data||!wp.data.select||!wp.data.dispatch){return;}' .
                    'var s=wp.data.select("core/editor");' .
                    'if(!s||("function"===typeof s.getCurrentPostType&&"post"!==s.getCurrentPostType())){return;}' .
                    'var d=wp.data.dispatch("core/editor");' .
                    'if(d&&d.editPost){done=true;d.editPost({categories:[' . (int) $foto->term_id . '],author:' . (int) $author->ID . '});}' .
                '};' .
                'var unsubscribe=wp.data.subscribe(function(){apply();if(done&&unsubscribe){unsubscribe();}});' .
                'apply();' .
            '});'
        );
    }

    /**
     * Hentikan jadwal pembersihan saat plugin dinonaktifkan.
     */
    public static function deactivate() {
        wp_clear_scheduled_hook( self::CLEANUP_HOOK );
    }

    /**
     * Hapus token yang sudah kedaluwarsa dari tabel.
     */
    public static function cleanup_expired_tokens() {
        global $wpdb;

        $table = self::tokens_table();

        return (int) $wpdb->query(
            $wpdb->prepare( "DELETE FROM {$table} WHERE expires_at <= %s", self::now() )
        );
    }

    /**
     * Pastikan tabel tersedia setelah update plugin.
     */
    public static function maybe_upgrade() {
        if ( self::DB_VERSION === (string) get_option( self::OPTION_DB, '' ) ) {
            return;
        }

        self::activate();
    }

    private static function tokens_table() {
        global $wpdb;

        return $wpdb->prefix . 'wartaradar_app_tokens';
    }

    private static function now() {
        return current_time( 'mysql' );
    }

    private static function error( $code, $message, $status = 400 ) {
        return new WP_Error( $code, $message, array( 'status' => $status ) );
    }

    /**
     * Ambil token Bearer dari header. X-WartaRadar-Token dipakai sebagai
     * cadangan bila hosting menghapus header Authorization.
     */
    private static function bearer_token() {
        $headers = array();

        if ( ! empty( $_SERVER['HTTP_AUTHORIZATION'] ) ) {
            $headers[] = (string) $_SERVER['HTTP_AUTHORIZATION'];
        }

        if ( ! empty( $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ) ) {
            $headers[] = (string) $_SERVER['REDIRECT_HTTP_AUTHORIZATION'];
        }

        if ( function_exists( 'getallheaders' ) ) {
            foreach ( (array) getallheaders() as $key => $value ) {
                if ( 'authorization' === strtolower( (string) $key ) ) {
                    $headers[] = (string) $value;
                }
            }
        }

        foreach ( $headers as $header ) {
            if ( preg_match( '/^Bearer\s+(.+)$/i', trim( $header ), $matches ) ) {
                return trim( $matches[1] );
            }
        }

        if ( ! empty( $_SERVER['HTTP_X_WARTARADAR_TOKEN'] ) ) {
            return trim( (string) $_SERVER['HTTP_X_WARTARADAR_TOKEN'] );
        }

        return '';
    }

    /**
     * Login token untuk semua request REST WordPress.
     *
     * @param int|false $user_id User yang sudah dikenali WordPress.
     * @return int
     */
    public static function authenticate_token( $user_id ) {
        if ( $user_id ) {
            return (int) $user_id;
        }

        static $resolved = null;

        if ( null !== $resolved ) {
            return $resolved;
        }

        $resolved = 0;
        $token    = self::bearer_token();

        if ( '' === $token ) {
            return 0;
        }

        global $wpdb;

        $row = $wpdb->get_row(
            $wpdb->prepare(
                'SELECT * FROM ' . self::tokens_table() . ' WHERE token_hash = %s AND expires_at > %s LIMIT 1',
                hash( 'sha256', $token ),
                self::now()
            )
        );

        if ( ! $row ) {
            return 0;
        }

        $user = get_user_by( 'id', (int) $row->user_id );

        if ( ! $user || ! user_can( $user, 'edit_posts' ) ) {
            return 0;
        }

        $resolved = (int) $user->ID;

        if ( empty( $row->last_used_at ) || strtotime( $row->last_used_at ) < ( time() - 300 ) ) {
            $wpdb->update(
                self::tokens_table(),
                array( 'last_used_at' => self::now() ),
                array( 'id' => (int) $row->id ),
                array( '%s' ),
                array( '%d' )
            );
        }

        return $resolved;
    }

    /**
     * Hak menerbitkan di aplikasi. Secara bawaan semua akun redaksi yang
     * boleh menulis (edit_posts) juga boleh menerbitkan dari aplikasi.
     * Administrator dapat mematikan opsi ini di Settings.
     *
     * @param WP_User|null $user Pengguna.
     * @return bool
     */
    private static function app_can_publish( $user = null ) {
        if ( ! $user ) {
            $user = wp_get_current_user();
        }

        if ( user_can( $user, 'publish_posts' ) ) {
            return true;
        }

        return '1' === (string) get_option( self::OPTION_PUBLISH_ALL, '1' )
            && user_can( $user, 'edit_posts' );
    }

    /**
     * Data pengguna yang aman untuk aplikasi.
     */
    private static function user_payload( $user ) {
        $roles  = (array) $user->roles;
        $role   = $roles ? (string) reset( $roles ) : '';
        $labels = wp_roles()->get_names();

        return array(
            'id'               => (int) $user->ID,
            'name'             => (string) $user->display_name,
            'username'         => (string) $user->user_login,
            'email'            => (string) $user->user_email,
            'avatar'           => get_avatar_url( (int) $user->ID, array( 'size' => 128 ) ),
            'role'             => $role,
            'role_label'       => isset( $labels[ $role ] ) ? $labels[ $role ] : $role,
            'can_publish'      => self::app_can_publish( $user ),
            'can_edit_others'  => user_can( $user, 'edit_others_posts' ),
            'can_upload'       => user_can( $user, 'upload_files' ),
            'can_manage'       => user_can( $user, 'manage_options' ),
            'can_manage_podcast' => function_exists( 'wartaradar_core_can_manage_podcast' ) && wartaradar_core_can_manage_podcast( $user ),
            'can_publish_podcast' => function_exists( 'wartaradar_core_can_publish_podcast' ) && wartaradar_core_can_publish_podcast( $user ),
        );
    }

    private static function status_label( $status ) {
        $labels = array(
            'publish' => 'Terbit',
            'draft'   => 'Draft',
            'pending' => 'Menunggu Review',
            'future'  => 'Terjadwal',
            'private' => 'Privat',
            'trash'   => 'Tempat Sampah',
        );

        return isset( $labels[ $status ] ) ? $labels[ $status ] : ucfirst( (string) $status );
    }

    private static function post_payload( $post_id, $with_content = false ) {
        $post = get_post( $post_id );

        if ( ! $post || 'post' !== $post->post_type ) {
            return null;
        }

        $categories = array();

        foreach ( (array) get_the_category( $post_id ) as $term ) {
            $categories[] = array(
                'id'   => (int) $term->term_id,
                'name' => (string) $term->name,
            );
        }

        $thumbnail_id  = (int) get_post_thumbnail_id( $post_id );
        $thumbnail_url = $thumbnail_id ? get_the_post_thumbnail_url( $post_id, 'medium' ) : '';
        $author        = get_user_by( 'id', (int) $post->post_author );

        $data = array(
            'id'              => (int) $post->ID,
            'title'           => get_the_title( $post_id ),
            'excerpt'         => wp_trim_words( wp_strip_all_tags( $post->post_excerpt ? $post->post_excerpt : $post->post_content ), 28 ),
            'status'          => (string) $post->post_status,
            'status_label'    => self::status_label( $post->post_status ),
            'date'            => mysql2date( 'c', $post->post_date ),
            'modified'        => mysql2date( 'c', $post->post_modified ),
            'date_label'      => date_i18n( 'j M Y H:i', strtotime( $post->post_modified ) ),
            'link'            => get_permalink( $post_id ),
            'author_id'       => (int) $post->post_author,
            'author_name'     => $author ? $author->display_name : '',
            'thumbnail'       => $thumbnail_url ? $thumbnail_url : '',
            'featured_media'  => $thumbnail_id,
            'categories'      => $categories,
            'can_delete'      => current_user_can( 'delete_post', (int) $post_id ),
        );

        if ( $with_content ) {
            $data['content'] = (string) $post->post_content;
            $data['raw_title'] = (string) $post->post_title;
            $data['raw_excerpt'] = (string) $post->post_excerpt;
            $data['category_ids'] = wp_get_post_categories( $post_id, array( 'fields' => 'ids' ) );
        }

        return $data;
    }

    /**
     * Daftar route.
     */
    public static function register_routes() {
        register_rest_route(
            self::REST_NS,
            '/auth/login',
            array(
                'methods'             => 'POST',
                'callback'            => array( __CLASS__, 'login' ),
                'permission_callback' => '__return_true',
            )
        );

        register_rest_route(
            self::REST_NS,
            '/auth/logout',
            array(
                'methods'             => 'POST',
                'callback'            => array( __CLASS__, 'logout' ),
                'permission_callback' => array( __CLASS__, 'require_login' ),
            )
        );

        register_rest_route(
            self::REST_NS,
            '/auth/me',
            array(
                'methods'             => 'GET',
                'callback'            => array( __CLASS__, 'me' ),
                'permission_callback' => array( __CLASS__, 'require_login' ),
            )
        );

        register_rest_route(
            self::REST_NS,
            '/posts',
            array(
                array(
                    'methods'             => 'GET',
                    'callback'            => array( __CLASS__, 'list_posts' ),
                    'permission_callback' => array( __CLASS__, 'require_editor' ),
                ),
                array(
                    'methods'             => 'POST',
                    'callback'            => array( __CLASS__, 'save_post' ),
                    'permission_callback' => array( __CLASS__, 'require_editor' ),
                ),
            )
        );

        register_rest_route(
            self::REST_NS,
            '/reader/posts',
            array(
                'methods'             => 'GET',
                'callback'            => array( __CLASS__, 'reader_posts' ),
                'permission_callback' => '__return_true',
            )
        );

        register_rest_route(
            self::REST_NS,
            '/reader/posts/(?P<id>\d+)',
            array(
                'methods'             => 'GET',
                'callback'            => array( __CLASS__, 'reader_post' ),
                'permission_callback' => '__return_true',
            )
        );

        register_rest_route(
            self::REST_NS,
            '/reader/online',
            array(
                'methods'             => 'POST',
                'callback'            => array( __CLASS__, 'reader_online' ),
                'permission_callback' => '__return_true',
            )
        );

        register_rest_route(
            self::REST_NS,
            '/posts/(?P<id>\d+)',
            array(
                'methods'             => 'GET',
                'callback'            => array( __CLASS__, 'get_post' ),
                'permission_callback' => array( __CLASS__, 'require_editor' ),
                'args'                => array(
                    'id' => array( 'sanitize_callback' => 'absint' ),
                ),
            )
        );

        register_rest_route(
            self::REST_NS,
            '/posts/(?P<id>\d+)/delete',
            array(
                'methods'             => 'POST',
                'callback'            => array( __CLASS__, 'delete_post' ),
                'permission_callback' => array( __CLASS__, 'require_editor' ),
                'args'                => array(
                    'id' => array( 'sanitize_callback' => 'absint' ),
                ),
            )
        );

        register_rest_route(
            self::REST_NS,
            '/podcast/series',
            array(
                'methods' => 'GET',
                'callback' => array( __CLASS__, 'podcast_series' ),
                'permission_callback' => array( __CLASS__, 'require_podcast_manager' ),
            )
        );

        register_rest_route(
            self::REST_NS,
            '/podcast',
            array(
                'methods' => 'POST',
                'callback' => array( __CLASS__, 'save_podcast' ),
                'permission_callback' => array( __CLASS__, 'require_podcast_manager' ),
            )
        );

        register_rest_route(
            self::REST_NS,
            '/media',
            array(
                'methods'             => 'POST',
                'callback'            => array( __CLASS__, 'upload_media' ),
                'permission_callback' => array( __CLASS__, 'require_upload' ),
            )
        );

        register_rest_route(
            self::REST_NS,
            '/categories',
            array(
                'methods'             => 'GET',
                'callback'            => array( __CLASS__, 'categories' ),
                'permission_callback' => array( __CLASS__, 'require_editor' ),
            )
        );

        register_rest_route(
            self::REST_NS,
            '/app/version',
            array(
                'methods'             => 'GET',
                'callback'            => array( __CLASS__, 'app_version' ),
                'permission_callback' => '__return_true',
            )
        );

        register_rest_route(
            self::REST_NS,
            '/profile',
            array(
                'methods'             => 'GET',
                'callback'            => array( __CLASS__, 'profile' ),
                'permission_callback' => array( __CLASS__, 'require_login' ),
                'args'                => array(
                    'fields' => array(
                        'default' => '',
                    ),
                ),
            )
        );

        register_rest_route(
            self::REST_NS,
            '/profile/id-card',
            array(
                'methods'             => 'GET',
                'callback'            => array( __CLASS__, 'profile_id_card' ),
                'permission_callback' => array( __CLASS__, 'require_login' ),
            )
        );

        register_rest_route(
            self::REST_NS,
            '/surat-tugas',
            array(
                'methods' => 'GET',
                'callback' => array( __CLASS__, 'surat_tugas' ),
                'permission_callback' => array( __CLASS__, 'require_login' ),
            )
        );

        register_rest_route(
            self::REST_NS,
            '/surat-tugas/(?P<id>\d+)/pdf',
            array(
                'methods' => 'GET',
                'callback' => array( __CLASS__, 'surat_tugas_pdf' ),
                'permission_callback' => array( __CLASS__, 'require_login' ),
                'args' => array( 'id' => array( 'sanitize_callback' => 'absint' ) ),
            )
        );
    }

    /**
     * Informasi versi terbaru aplikasi Android untuk pengecekan pembaruan.
     */
    public static function app_version() {
        $name = trim( (string) get_option( self::OPTION_APP_VERSION_NAME, self::APP_VERSION_NAME ) );

        if ( '' === $name ) {
            $name = self::APP_VERSION_NAME;
        }

        $code = (int) get_option( self::OPTION_APP_VERSION_CODE, self::APP_VERSION_CODE );

        if ( $code <= 0 ) {
            $code = self::APP_VERSION_CODE;
        }

        $url = trim( (string) get_option( self::OPTION_APP_APK_URL, '' ) );

        if ( '' === $url ) {
            $url = content_url( '/uploads/wartaradar-app/wartaradar-media-' . rawurlencode( $name ) . '.apk' );
        }

        return rest_ensure_response(
            array(
                'package'      => self::APP_PACKAGE,
                'version'      => $name,
                'version_code' => $code,
                'apk_url'      => esc_url_raw( $url ),
                'notes'        => (string) get_option( self::OPTION_APP_UPDATE_NOTES, self::APP_UPDATE_NOTES ),
                'mandatory'    => '1' === (string) get_option( self::OPTION_APP_UPDATE_MANDATORY, '0' ),
            )
        );
    }

    /**
     * Endpoint REST: ambil profil user lengkap (foto, jabatan, ID card, masa aktif).
     * Butuh login.
     */
    public static function profile() {
        $user = wp_get_current_user();
        $id_card = self::$id_card;

        // Cek record kartu untuk user ini
        $record = $id_card->record_for_user( $user );
        if ( is_wp_error( $record ) ) {
            $record = null;
        }

        $card = $record ? WartaRadar_ID_Card::card_payload( $record ) : array();
        $photo_url = ! empty( $card['photo_url'] ) ? $card['photo_url'] : '';

        $jabatan = '';
        if ( $record && isset( $record['jabatan'] ) ) {
            $jabatan = $record['jabatan'];
        } elseif ( ! empty( $user->display_name ) ) {
            // Ambil dari nama jika tersedia
        }

        $role       = $user->roles ? (string) $user->roles[0] : 'subscriber';
        $labels     = wp_roles()->get_names();
        $role_label = isset( $labels[ $role ] ) ? $labels[ $role ] : $role;

        return rest_ensure_response(
            array(
                'id'                => $user->ID,
                'name'              => $user->display_name,
                'username'          => $user->user_login,
                'email'             => $user->user_email,
                'role'              => $role,
                'role_label'        => $role_label,
                'can_publish'       => self::app_can_publish( $user ),
                'can_edit_others'   => user_can( $user, 'edit_others_posts' ),
                'can_upload'        => user_can( $user, 'upload_files' ),
                'can_manage'        => user_can( $user, 'manage_options' ),
                'can_manage_podcast' => function_exists( 'wartaradar_core_can_manage_podcast' ) && wartaradar_core_can_manage_podcast( $user ),
                'can_publish_podcast' => function_exists( 'wartaradar_core_can_publish_podcast' ) && wartaradar_core_can_publish_podcast( $user ),
                'photo_url'         => $photo_url,
                'jabatan'           => $jabatan,
                'id_card'           => $record ? $record['id_card'] : '',
                'masa_aktif'        => $record ? $record['masa_aktif'] : '',
                'has_card'          => ! empty( $record ),
                'card'              => $card,
            )
        );
    }

    /**
     * Endpoint REST: unduh kartu tanda pengenal PDF untuk user yang login.
     * Butuh login, mengembalikan application/pdf.
     */
    public static function profile_id_card() {
        $user = wp_get_current_user();
        $id_card = self::$id_card;

        $record = $id_card->record_for_user( $user );
        if ( is_wp_error( $record ) || empty( $record ) ) {
            return new WP_Error( 'wartaradar_no_card', 'Tidak ada data kartu untuk user ini.', [ 'status' => 404 ] );
        }

        $pdf = $id_card->generate_pdf( $user );
        if ( is_wp_error( $pdf ) ) {
            return $pdf;
        }

        $filename = 'kartu-tanda-pengenal-' . sanitize_file_name( $record['id_card'] ) . '.pdf';

        // Set header dan kirim file
        header( 'Content-Type: application/pdf' );
        header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
        header( 'Content-Length: ' . strlen( $pdf ) );
        header( 'Cache-Control: max-age=0, must-revalidate' );
        echo $pdf;
        exit;
    }

    public static function surat_tugas() {
        return rest_ensure_response( array( 'items' => WartaRadar_Surat_Tugas::list_for_user( get_current_user_id() ) ) );
    }

    public static function surat_tugas_pdf( WP_REST_Request $request ) {
        $post = get_post( absint( $request['id'] ) );
        if ( ! $post || WartaRadar_Surat_Tugas::POST_TYPE !== $post->post_type || 'publish' !== $post->post_status
            || (int) get_post_meta( $post->ID, WartaRadar_Surat_Tugas::META_USER, true ) !== get_current_user_id() ) {
            return new WP_Error( 'wartaradar_no_surat_tugas', 'Surat tugas tidak ditemukan.', array( 'status' => 404 ) );
        }
        $pdf = WartaRadar_Surat_Tugas::generate_pdf( $post );
        header( 'Content-Type: application/pdf' );
        header( 'Content-Disposition: attachment; filename="surat-tugas-' . absint( $post->ID ) . '.pdf"' );
        header( 'Content-Length: ' . strlen( $pdf ) );
        header( 'Cache-Control: max-age=0, must-revalidate' );
        echo $pdf;
        exit;
    }

    public static function require_login() {
        return is_user_logged_in();
    }

    public static function require_editor() {
        return is_user_logged_in() && current_user_can( 'edit_posts' );
    }

    public static function require_upload() {
        return is_user_logged_in() && current_user_can( 'upload_files' );
    }

    public static function require_podcast_manager() {
        return is_user_logged_in()
            && function_exists( 'wartaradar_core_can_manage_podcast' )
            && wartaradar_core_can_manage_podcast();
    }

    public static function podcast_series() {
        if ( ! function_exists( 'wartaradar_core_get_podcast_series_list' ) ) {
            return new WP_Error( 'wartaradar_core_missing', 'Modul podcast WartaRadar Core belum aktif.', array( 'status' => 503 ) );
        }
        return rest_ensure_response( array( 'items' => wartaradar_core_get_podcast_series_list() ) );
    }

    public static function save_podcast( WP_REST_Request $request ) {
        if ( ! function_exists( 'wartaradar_core_set_podcast' ) || ! function_exists( 'wartaradar_core_can_publish_podcast' ) ) {
            return new WP_Error( 'wartaradar_core_missing', 'Modul podcast WartaRadar Core belum aktif.', array( 'status' => 503 ) );
        }

        $title = sanitize_text_field( (string) $request->get_param( 'title' ) );
        $media_url = esc_url_raw( trim( (string) $request->get_param( 'media_url' ) ), array( 'http', 'https' ) );
        $media_type = sanitize_key( (string) $request->get_param( 'media_type' ) );
        $description = wp_kses_post( (string) $request->get_param( 'description' ) );
        $series_mode = sanitize_key( (string) $request->get_param( 'series_mode' ) );
        $series_title = sanitize_text_field( (string) $request->get_param( 'series_title' ) );
        $series_id = sanitize_text_field( (string) $request->get_param( 'series_id' ) );
        $status = sanitize_key( (string) $request->get_param( 'status' ) );
        $category_ids = array_map( 'absint', (array) $request->get_param( 'category_ids' ) );

        if ( '' === $title || '' === $media_url ) {
            return new WP_Error( 'wartaradar_podcast_missing', 'Judul dan link media langsung wajib diisi.', array( 'status' => 400 ) );
        }
        $scheme = strtolower( (string) wp_parse_url( $media_url, PHP_URL_SCHEME ) );
        $host = strtolower( (string) wp_parse_url( $media_url, PHP_URL_HOST ) );
        if ( ! in_array( $scheme, array( 'http', 'https' ), true )
            || false !== strpos( $media_url, '/drive/folders/' )
            || ( false !== strpos( $media_url, '/file/d/' ) && false !== strpos( $media_url, '/view' ) )
            || in_array( $host, array( 'youtube.com', 'www.youtube.com', 'youtu.be' ), true ) ) {
            return new WP_Error( 'wartaradar_podcast_direct_url', 'Gunakan URL file langsung, bukan link folder/halaman Google Drive atau YouTube.', array( 'status' => 400 ) );
        }
        if ( ! in_array( $media_type, array( 'audio', 'video' ), true ) ) {
            $media_type = 'audio';
        }
        if ( ! in_array( $series_mode, array( 'new', 'existing' ), true ) ) {
            $series_mode = 'new';
        }
        if ( ! in_array( $status, array( 'draft', 'pending', 'publish' ), true ) ) {
            $status = 'draft';
        }
        if ( 'publish' === $status && ! wartaradar_core_can_publish_podcast() ) {
            $status = 'draft';
        }

        if ( empty( $category_ids ) ) {
            $foto = get_category_by_slug( 'foto' );
            if ( $foto ) {
                $category_ids = array( (int) $foto->term_id );
            }
        }

        $default_author = self::default_news_author();
        $post_id = wp_insert_post(
            array(
                'post_type' => 'post',
                'post_status' => $status,
                'post_title' => $title,
                'post_content' => $description,
                'post_excerpt' => wp_trim_words( wp_strip_all_tags( $description ), 35 ),
                'post_author' => $default_author ? (int) $default_author->ID : get_current_user_id(),
                'post_category' => array_values( array_filter( $category_ids ) ),
            ),
            true
        );
        if ( is_wp_error( $post_id ) ) {
            return $post_id;
        }

        wartaradar_core_set_podcast( $post_id, true );
        update_post_meta( $post_id, WARTARADAR_META_PODCAST_AUDIO_URL, $media_url );
        update_post_meta( $post_id, '_wartaradar_podcast_media_type', $media_type );

        if ( 'new' === $series_mode ) {
            if ( '' === $series_title ) {
                wp_delete_post( $post_id, true );
                return new WP_Error( 'wartaradar_podcast_series_missing', 'Nama serial baru wajib diisi.', array( 'status' => 400 ) );
            }
            $new_series_id = 'wr-series-' . wp_generate_uuid4();
            wartaradar_core_set_podcast_series( $post_id, $new_series_id, $series_title );
            wartaradar_core_set_podcast_episode( $post_id, 1 );
        } else {
            $series = wartaradar_core_get_podcast_series( $series_id );
            if ( ! $series ) {
                wp_delete_post( $post_id, true );
                return new WP_Error( 'wartaradar_podcast_series_invalid', 'Serial podcast tidak ditemukan.', array( 'status' => 400 ) );
            }
            wartaradar_core_set_podcast_series( $post_id, $series_id, $series['title'] );
            wartaradar_core_set_podcast_episode( $post_id, wartaradar_core_get_next_podcast_episode( $series_id, $post_id ) );
        }

        return rest_ensure_response( self::post_payload( $post_id, true ) );
    }

    /**
     * Login username/email + password, kembalikan token perangkat.
     */
    public static function login( WP_REST_Request $request ) {
        $params   = (array) $request->get_json_params();
        $username = isset( $params['username'] ) ? sanitize_text_field( (string) $params['username'] ) : '';
        $password = isset( $params['password'] ) ? (string) $params['password'] : '';
        $device   = isset( $params['device_name'] ) ? sanitize_text_field( (string) $params['device_name'] ) : 'Android';

        if ( '' === $username || '' === $password ) {
            return self::error( 'wartaradar_missing_credentials', 'Username dan password wajib diisi.', 400 );
        }

        $ip  = isset( $_SERVER['REMOTE_ADDR'] ) ? (string) $_SERVER['REMOTE_ADDR'] : 'unknown';
        $key = 'wartaradar_app_login_' . md5( $ip );

        if ( (int) get_transient( $key ) >= 12 ) {
            return self::error( 'wartaradar_login_limited', 'Terlalu banyak percobaan. Coba lagi dalam 15 menit.', 429 );
        }

        $user = wp_authenticate( $username, $password );

        if ( is_wp_error( $user ) ) {
            set_transient( $key, (int) get_transient( $key ) + 1, 15 * MINUTE_IN_SECONDS );
            return self::error( 'wartaradar_invalid_login', 'Username atau password salah.', 401 );
        }

        if ( ! user_can( $user, 'edit_posts' ) ) {
            return self::error( 'wartaradar_no_access', 'Akun ini belum memiliki akses menulis berita. Hubungi redaksi.', 403 );
        }

        delete_transient( $key );
        self::cleanup_expired_tokens();

        global $wpdb;

        $token      = bin2hex( random_bytes( 32 ) );
        $created_at = self::now();
        $expires_at = gmdate( 'Y-m-d H:i:s', strtotime( $created_at ) + ( self::TOKEN_DAYS * DAY_IN_SECONDS ) );

        $inserted = $wpdb->insert(
            self::tokens_table(),
            array(
                'user_id'      => (int) $user->ID,
                'token_hash'   => hash( 'sha256', $token ),
                'device_name'  => $device ? $device : 'Android',
                'created_at'   => $created_at,
                'last_used_at' => $created_at,
                'expires_at'   => $expires_at,
            ),
            array( '%d', '%s', '%s', '%s', '%s', '%s' )
        );

        if ( ! $inserted ) {
            return self::error( 'wartaradar_token_failed', 'Gagal membuat sesi login. Coba lagi.', 500 );
        }

        return rest_ensure_response(
            array(
                'token'      => $token,
                'expires_at' => mysql2date( 'c', $expires_at ),
                'user'       => self::user_payload( $user ),
            )
        );
    }

    public static function logout( WP_REST_Request $request ) {
        global $wpdb;

        $token = self::bearer_token();

        if ( '' !== $token ) {
            $wpdb->delete(
                self::tokens_table(),
                array( 'token_hash' => hash( 'sha256', $token ) ),
                array( '%s' )
            );
        }

        return rest_ensure_response( array( 'logged_out' => true ) );
    }

    public static function me() {
        return rest_ensure_response( self::user_payload( wp_get_current_user() ) );
    }

    /**
     * Daftar artikel milik pengguna, atau semua artikel bagi editor.
     */
    /**
     * Berita publik untuk APK pembaca, tanpa login.
     */
    public static function reader_posts( WP_REST_Request $request ) {
        $page = max( 1, absint( $request->get_param( 'page' ) ) );
        $per_page = min( 20, max( 1, absint( $request->get_param( 'per_page' ) ?: 10 ) ) );
        $search = sanitize_text_field( (string) $request->get_param( 'search' ) );
        $category = sanitize_title( (string) $request->get_param( 'category' ) );

        $args = array(
            'post_type'           => 'post',
            'post_status'         => 'publish',
            'posts_per_page'      => $per_page,
            'paged'               => $page,
            'ignore_sticky_posts' => true,
            'orderby'             => 'date',
            'order'               => 'DESC',
        );

        if ( '' !== $search ) {
            $args['s'] = $search;
        }
        if ( '' !== $category ) {
            $args['category_name'] = $category;
        }

        $query = new WP_Query( $args );
        $items = array();
        foreach ( $query->posts as $post ) {
            $items[] = self::post_payload( $post->ID, false );
        }

        return rest_ensure_response(
            array(
                'items'       => $items,
                'page'        => $page,
                'total_pages' => (int) $query->max_num_pages,
                'total'       => (int) $query->found_posts,
            )
        );
    }

    public static function reader_post( WP_REST_Request $request ) {
        $post = get_post( absint( $request['id'] ) );
        if ( ! $post || 'post' !== $post->post_type || 'publish' !== $post->post_status ) {
            return self::error( 'wartaradar_reader_not_found', 'Berita tidak ditemukan.', 404 );
        }

        return rest_ensure_response( self::post_payload( $post->ID, true ) );
    }

    /**
     * Heartbeat pengunjung APK. Hanya menyimpan ID anonim dan waktu terakhir.
     */
    public static function reader_online( WP_REST_Request $request ) {
        $client_id = sanitize_key( (string) $request->get_param( 'client_id' ) );
        if ( '' === $client_id ) {
            $client_id = wp_generate_uuid4();
        }

        $now = time();
        $online = get_option( 'wartaradar_reader_online', array() );
        if ( ! is_array( $online ) ) {
            $online = array();
        }

        foreach ( $online as $key => $seen ) {
            if ( (int) $seen < $now - 120 ) {
                unset( $online[ $key ] );
            }
        }

        $online[ $client_id ] = $now;
        update_option( 'wartaradar_reader_online', $online, false );

        return rest_ensure_response(
            array(
                'online'    => count( $online ),
                'client_id' => $client_id,
            )
        );
    }

    public static function list_posts( WP_REST_Request $request ) {
        $user_id  = get_current_user_id();
        $page     = max( 1, absint( $request->get_param( 'page' ) ) );
        $per_page = min( 50, max( 1, absint( $request->get_param( 'per_page' ) ) ) );
        $search   = sanitize_text_field( (string) $request->get_param( 'search' ) );
        $status   = sanitize_key( (string) $request->get_param( 'status' ) );

        if ( ! $per_page ) {
            $per_page = 20;
        }

        $can_others = current_user_can( 'edit_others_posts' );
        $statuses   = array( 'publish', 'draft', 'pending', 'future', 'private' );

        if ( $status && in_array( $status, $statuses, true ) ) {
            $statuses = array( $status );
        }

        $args = array(
            'post_type'           => 'post',
            'post_status'         => $statuses,
            'posts_per_page'      => $per_page,
            'paged'               => $page,
            'orderby'             => 'modified',
            'order'               => 'DESC',
            'ignore_sticky_posts' => true,
        );

        if ( ! $can_others ) {
            $args['author'] = $user_id;
        }

        if ( '' !== $search ) {
            $args['s'] = $search;
        }

        $query = new WP_Query( $args );
        $items = array();

        foreach ( $query->posts as $post ) {
            $payload = self::post_payload( (int) $post->ID );
            if ( $payload ) {
                $items[] = $payload;
            }
        }

        return rest_ensure_response(
            array(
                'items' => $items,
                'total' => (int) $query->found_posts,
                'pages' => (int) $query->max_num_pages,
                'page'  => $page,
            )
        );
    }

    public static function get_post( WP_REST_Request $request ) {
        $post_id = absint( $request->get_param( 'id' ) );
        $post    = get_post( $post_id );

        if ( ! $post || 'post' !== $post->post_type ) {
            return self::error( 'wartaradar_not_found', 'Artikel tidak ditemukan.', 404 );
        }

        if ( ! current_user_can( 'edit_post', $post_id ) ) {
            return self::error( 'wartaradar_forbidden', 'Anda tidak berhak mengedit artikel ini.', 403 );
        }

        return rest_ensure_response( self::post_payload( $post_id, true ) );
    }

    /**
     * Hapus artikel (pindahkan ke tempat sampah di situs).
     */
    public static function delete_post( WP_REST_Request $request ) {
        $post_id = absint( $request->get_param( 'id' ) );
        $post    = get_post( $post_id );

        if ( ! $post || 'post' !== $post->post_type ) {
            return self::error( 'wartaradar_not_found', 'Artikel tidak ditemukan.', 404 );
        }

        if ( ! current_user_can( 'delete_post', $post_id ) ) {
            return self::error( 'wartaradar_forbidden', 'Anda tidak berhak menghapus artikel ini.', 403 );
        }

        $result = wp_trash_post( $post_id );

        if ( ! $result || is_wp_error( $result ) ) {
            return self::error( 'wartaradar_delete_failed', 'Gagal menghapus artikel.', 500 );
        }

        return rest_ensure_response(
            array(
                'id'      => $post_id,
                'deleted' => true,
            )
        );
    }

    /**
     * Simpan artikel baru atau perubahan artikel.
     */
    public static function save_post( WP_REST_Request $request ) {
        $params  = (array) $request->get_json_params();
        $post_id = isset( $params['id'] ) ? absint( $params['id'] ) : 0;
        $title   = isset( $params['title'] ) ? wp_strip_all_tags( (string) $params['title'] ) : '';
        $content = isset( $params['content'] ) ? wp_kses_post( (string) $params['content'] ) : '';
        $excerpt = isset( $params['excerpt'] ) ? sanitize_textarea_field( (string) $params['excerpt'] ) : '';
        $status  = isset( $params['status'] ) ? sanitize_key( (string) $params['status'] ) : 'draft';

        if ( '' === trim( $title ) ) {
            return self::error( 'wartaradar_missing_title', 'Judul artikel wajib diisi.', 400 );
        }

        if ( ! in_array( $status, array( 'draft', 'pending', 'publish' ), true ) ) {
            $status = 'draft';
        }

        if ( 'publish' === $status && ! self::app_can_publish() ) {
            return self::error( 'wartaradar_cannot_publish', 'Akun Anda belum berwenang menerbitkan langsung. Simpan sebagai draft atau ajukan review.', 403 );
        }

        if ( $post_id ) {
            $existing = get_post( $post_id );

            if ( ! $existing || 'post' !== $existing->post_type ) {
                return self::error( 'wartaradar_not_found', 'Artikel tidak ditemukan.', 404 );
            }

            if ( ! current_user_can( 'edit_post', $post_id ) ) {
                return self::error( 'wartaradar_forbidden', 'Anda tidak berhak mengedit artikel ini.', 403 );
            }

            $result = wp_update_post(
                wp_slash(
                    array(
                        'ID'           => $post_id,
                        'post_title'   => $title,
                        'post_content' => $content,
                        'post_excerpt' => $excerpt,
                        'post_status'  => $status,
                    )
                ),
                true
            );
        } else {
            if ( empty( $category_ids ) ) {
                $foto = get_category_by_slug( 'foto' );
                if ( $foto ) {
                    $category_ids = array( (int) $foto->term_id );
                }
            }

            $default_author = self::default_news_author();
            $result = wp_insert_post(
                wp_slash(
                    array(
                        'post_type'    => 'post',
                        'post_status'  => $status,
                        'post_title'   => $title,
                        'post_content' => $content,
                        'post_excerpt' => $excerpt,
                        'post_author'  => $default_author ? (int) $default_author->ID : get_current_user_id(),
                    )
                ),
                true
            );
        }

        if ( is_wp_error( $result ) ) {
            return self::error( 'wartaradar_save_failed', $result->get_error_message(), 500 );
        }

        $post_id = (int) $result;

        if ( isset( $params['category_ids'] ) && is_array( $params['category_ids'] ) ) {
            $category_ids = array_values( array_filter( array_map( 'absint', $params['category_ids'] ) ) );
            wp_set_post_categories( $post_id, $category_ids, false );
        }

        if ( isset( $params['featured_media'] ) ) {
            $media_id = absint( $params['featured_media'] );

            if ( $media_id && 'attachment' === get_post_type( $media_id ) ) {
                set_post_thumbnail( $post_id, $media_id );
            } else {
                delete_post_thumbnail( $post_id );
            }
        }

        $workflow = 'draft';

        if ( 'publish' === $status ) {
            $workflow = 'published';
        } elseif ( 'pending' === $status ) {
            $workflow = 'menunggu_review';
        }

        update_post_meta( $post_id, '_wartaradar_workflow_status', $workflow );

        return rest_ensure_response( self::post_payload( $post_id, true ) );
    }

    /**
     * Unggah gambar unggulan dari aplikasi.
     */
    public static function upload_media( WP_REST_Request $request ) {
        if ( empty( $_FILES['file'] ) ) {
            return self::error( 'wartaradar_no_file', 'Berkas gambar tidak ditemukan.', 400 );
        }

        if ( ! empty( $_FILES['file']['size'] ) && $_FILES['file']['size'] > wp_max_upload_size() ) {
            return self::error( 'wartaradar_file_too_large', 'Ukuran gambar melebihi batas unggah server.', 413 );
        }

        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/image.php';
        require_once ABSPATH . 'wp-admin/includes/media.php';

        $attachment_id = media_handle_upload( 'file', 0 );

        if ( is_wp_error( $attachment_id ) ) {
            return self::error( 'wartaradar_upload_failed', $attachment_id->get_error_message(), 500 );
        }

        $category_id = $request->get_param( 'category_id' );
        if ( $category_id ) {
            update_post_meta( $attachment_id, '_wartaradar_upload_category', absint( $category_id ) );
        }
        WartaRadar_Google_Drive::sync_attachment( $attachment_id );

        $metadata = wp_get_attachment_metadata( $attachment_id );

        return rest_ensure_response(
            array(
                'id'     => (int) $attachment_id,
                'url'    => wp_get_attachment_url( $attachment_id ),
                'mime'   => get_post_mime_type( $attachment_id ),
                'width'  => isset( $metadata['width'] ) ? (int) $metadata['width'] : 0,
                'height' => isset( $metadata['height'] ) ? (int) $metadata['height'] : 0,
                'drive_file_id' => (string) get_post_meta( $attachment_id, WartaRadar_Google_Drive::META_FILE_ID, true ),
            )
        );
    }

    public static function categories() {
        $terms = get_terms(
            array(
                'taxonomy'   => 'category',
                'hide_empty' => false,
                'orderby'    => 'name',
                'order'      => 'ASC',
            )
        );

        if ( is_wp_error( $terms ) ) {
            return self::error( 'wartaradar_categories_failed', 'Gagal memuat kategori.', 500 );
        }

        $items = array();

        foreach ( $terms as $term ) {
            $items[] = array(
                'id'     => (int) $term->term_id,
                'name'   => (string) $term->name,
                'slug'   => (string) $term->slug,
                'parent' => (int) $term->parent,
                'count'  => (int) $term->count,
            );
        }

        return rest_ensure_response( array( 'items' => $items ) );
    }

    /**
     * Menu admin untuk melihat dan mencabut token perangkat.
     */
    public static function admin_menu() {
        add_options_page(
            'WartaRadar Media App',
            'WartaRadar Media App',
            'manage_options',
            'wartaradar-media-app',
            array( __CLASS__, 'render_admin_page' )
        );
    }

    public static function render_admin_page() {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }

        global $wpdb;

        self::cleanup_expired_tokens();

        $rows = $wpdb->get_results(
            'SELECT * FROM ' . self::tokens_table() . ' WHERE expires_at > "' . esc_sql( self::now() ) . '" ORDER BY created_at DESC LIMIT 200'
        );
        ?>
        <div class="wrap">
            <h1>WartaRadar Media App</h1>
            <?php if ( isset( $_GET['updated'] ) ) : ?>
                <div class="notice notice-success is-dismissible"><p>Pengaturan disimpan.</p></div>
            <?php endif; ?>
            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="max-width:720px;margin:16px 0 28px;">
                <input type="hidden" name="action" value="wartaradar_app_save_settings">
                <?php wp_nonce_field( 'wartaradar_app_settings' ); ?>
                <h2>Hak Terbit</h2>
                <label>
                    <input type="checkbox" name="publish_all" value="1" <?php checked( '1', (string) get_option( self::OPTION_PUBLISH_ALL, '1' ) ); ?>>
                    Izinkan semua akun redaksi (yang bisa menulis) menerbitkan langsung dari aplikasi.
                </label>
                <p class="description">Jika dimatikan, hanya akun dengan izin <code>publish_posts</code> (editor/administrator) yang dapat menerbitkan. Akun lain tetap bisa menyimpan draft dan mengajukan review.</p>
                 <h2>Pembaruan Aplikasi</h2>
                <p class="description">Aplikasi Android akan mengecek alamat <code>/wp-json/wartaradar/v1/app/version</code> saat dibuka. Jika <em>version code</em> di bawah ini lebih besar dari versi terpasang, pengguna akan diminta memperbarui.</p>
                <table class="form-table" role="presentation">
                    <tr>
                        <th scope="row"><label for="app_version_name">Versi terbaru</label></th>
                        <td>
                            <input type="text" class="regular-text" id="app_version_name" name="app_version_name" value="<?php echo esc_attr( (string) get_option( self::OPTION_APP_VERSION_NAME, self::APP_VERSION_NAME ) ); ?>" placeholder="1.0.1">
                            <p class="description">Nama versi yang ditampilkan di aplikasi, contoh <code>1.0.1</code>.</p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="app_version_code">Version code</label></th>
                        <td>
                            <input type="number" min="1" step="1" class="small-text" id="app_version_code" name="app_version_code" value="<?php echo esc_attr( (string) (int) get_option( self::OPTION_APP_VERSION_CODE, self::APP_VERSION_CODE ) ); ?>">
                            <p class="description">Harus lebih besar dari version code aplikasi yang terpasang. Versi 1.0.0 = 1, 1.0.1 = 2, dan seterusnya.</p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="app_apk_url">URL APK</label></th>
                        <td>
                            <input type="url" class="large-text" id="app_apk_url" name="app_apk_url" value="<?php echo esc_attr( (string) get_option( self::OPTION_APP_APK_URL, '' ) ); ?>" placeholder="<?php echo esc_attr( content_url( '/uploads/wartaradar-app/wartaradar-media-' . self::APP_VERSION_NAME . '.apk' ) ); ?>">
                            <p class="description">Kosongkan untuk memakai alamat otomatis di folder unggahan: <code>wp-content/uploads/wartaradar-app/</code>.</p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="app_update_notes">Catatan rilis</label></th>
                        <td>
                            <textarea class="large-text" rows="3" id="app_update_notes" name="app_update_notes" placeholder="Perbaikan dan fitur baru pada versi ini…"><?php echo esc_textarea( (string) get_option( self::OPTION_APP_UPDATE_NOTES, self::APP_UPDATE_NOTES ) ); ?></textarea>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">Wajib diperbarui</th>
                        <td>
                            <label>
                                <input type="checkbox" name="app_update_mandatory" value="1" <?php checked( '1', (string) get_option( self::OPTION_APP_UPDATE_MANDATORY, '0' ) ); ?>>
                                Pengguna tidak boleh menunda pembaruan ini.
                            </label>
                        </td>
                    </tr>
                 </table>
                <h2>Google Drive Media</h2>
                <p class="description">Lampiran gambar, video, dan suara baru akan disalin ke folder Drive berdasarkan tipe media lalu kategori berita.</p>
                <table class="form-table" role="presentation">
                    <tr>
                        <th scope="row"><label for="drive_root_folder">ID folder utama Drive</label></th>
                        <td><input type="text" class="large-text" id="drive_root_folder" name="drive_root_folder" value="<?php echo esc_attr( (string) get_option( WartaRadar_Google_Drive::OPTION_ROOT_FOLDER, WartaRadar_Google_Drive::ROOT_FOLDER_ID ) ); ?>">
                        <p class="description">Folder akan berisi subfolder <code>Gambar</code>, <code>Video</code>, dan <code>Suara</code>.</p></td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="drive_service_account">Service account JSON</label></th>
                        <td><textarea class="large-text code" rows="8" id="drive_service_account" name="drive_service_account" placeholder='Tempel isi file JSON service account di sini'><?php echo esc_textarea( (string) get_option( WartaRadar_Google_Drive::OPTION_CREDENTIALS, '' ) ); ?></textarea>
                        <p class="description">Bagikan folder Drive sebagai Editor kepada email <code>client_email</code> dari JSON ini. Aktifkan Google Drive API pada project Google Cloud.</p></td>
                    </tr>
                </table>
                <?php submit_button( 'Simpan Pengaturan', 'primary', 'submit', false ); ?>
            </form>
            <h2>Perangkat Terhubung</h2>
            <p>Token di bawah dipakai aplikasi Android. Mencabut token akan mengeluarkan perangkat tersebut.</p>
            <table class="widefat striped">
                <thead>
                    <tr>
                        <th>Pengguna</th>
                        <th>Perangkat</th>
                        <th>Dibuat</th>
                        <th>Terakhir dipakai</th>
                        <th>Kedaluwarsa</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                <?php if ( empty( $rows ) ) : ?>
                    <tr><td colspan="6">Belum ada perangkat yang terhubung.</td></tr>
                <?php else : ?>
                    <?php foreach ( $rows as $row ) : ?>
                        <?php $user = get_user_by( 'id', (int) $row->user_id ); ?>
                        <tr>
                            <td><?php echo esc_html( $user ? $user->display_name : 'User #' . $row->user_id ); ?></td>
                            <td><?php echo esc_html( $row->device_name ); ?></td>
                            <td><?php echo esc_html( $row->created_at ); ?></td>
                            <td><?php echo esc_html( $row->last_used_at ? $row->last_used_at : '-' ); ?></td>
                            <td><?php echo esc_html( $row->expires_at ); ?></td>
                            <td>
                                <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                                    <input type="hidden" name="action" value="wartaradar_app_revoke_token">
                                    <input type="hidden" name="token_id" value="<?php echo esc_attr( $row->id ); ?>">
                                    <?php wp_nonce_field( 'wartaradar_app_revoke_' . $row->id ); ?>
                                    <?php submit_button( 'Cabut', 'delete small', 'submit', false ); ?>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php
    }

    public static function handle_save_settings() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( 'Akses ditolak.' );
        }

        check_admin_referer( 'wartaradar_app_settings' );

        update_option( self::OPTION_PUBLISH_ALL, isset( $_POST['publish_all'] ) ? '1' : '0', false );

        $version_name = isset( $_POST['app_version_name'] ) ? sanitize_text_field( wp_unslash( $_POST['app_version_name'] ) ) : self::APP_VERSION_NAME;
        $version_code = isset( $_POST['app_version_code'] ) ? absint( $_POST['app_version_code'] ) : self::APP_VERSION_CODE;
        $apk_url      = isset( $_POST['app_apk_url'] ) ? esc_url_raw( wp_unslash( $_POST['app_apk_url'] ) ) : '';
        $notes        = isset( $_POST['app_update_notes'] ) ? sanitize_textarea_field( wp_unslash( $_POST['app_update_notes'] ) ) : '';

        if ( '' === $version_name ) {
            $version_name = self::APP_VERSION_NAME;
        }
        if ( $version_code <= 0 ) {
            $version_code = self::APP_VERSION_CODE;
        }

        update_option( self::OPTION_APP_VERSION_NAME, $version_name, false );
        update_option( self::OPTION_APP_VERSION_CODE, (string) $version_code, false );
        update_option( self::OPTION_APP_APK_URL, $apk_url, false );
        update_option( self::OPTION_APP_UPDATE_NOTES, $notes, false );
        update_option( self::OPTION_APP_UPDATE_MANDATORY, isset( $_POST['app_update_mandatory'] ) ? '1' : '0', false );
        update_option( WartaRadar_Google_Drive::OPTION_ROOT_FOLDER, isset( $_POST['drive_root_folder'] ) ? sanitize_text_field( wp_unslash( $_POST['drive_root_folder'] ) ) : WartaRadar_Google_Drive::ROOT_FOLDER_ID, false );
        if ( isset( $_POST['drive_service_account'] ) ) {
            $drive_json = trim( wp_unslash( $_POST['drive_service_account'] ) );
            if ( '' === $drive_json || WartaRadar_Google_Drive::valid_credentials_json( $drive_json ) ) {
                update_option( WartaRadar_Google_Drive::OPTION_CREDENTIALS, $drive_json, false );
            }
        }

        wp_safe_redirect( add_query_arg( 'updated', '1', admin_url( 'options-general.php?page=wartaradar-media-app' ) ) );
        exit;
    }

    public static function handle_revoke_token() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( 'Akses ditolak.' );
        }

        $token_id = isset( $_POST['token_id'] ) ? absint( $_POST['token_id'] ) : 0;

        check_admin_referer( 'wartaradar_app_revoke_' . $token_id );

        global $wpdb;

        $wpdb->delete( self::tokens_table(), array( 'id' => $token_id ), array( '%d' ) );

        wp_safe_redirect( add_query_arg( 'updated', '1', admin_url( 'options-general.php?page=wartaradar-media-app' ) ) );
        exit;
    }

    public static function revoke_all_tokens( $user ) {
        if ( ! $user instanceof WP_User ) {
            return;
        }

        global $wpdb;

        $wpdb->delete( self::tokens_table(), array( 'user_id' => (int) $user->ID ), array( '%d' ) );
    }
}

register_activation_hook( __FILE__, array( 'WartaRadar_Media_App', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'WartaRadar_Media_App', 'deactivate' ) );
add_action( 'plugins_loaded', array( 'WartaRadar_Media_App', 'maybe_upgrade' ), 5 );
WartaRadar_Media_App::init();
