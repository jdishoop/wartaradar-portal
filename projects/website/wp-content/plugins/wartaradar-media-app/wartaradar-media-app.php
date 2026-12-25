<?php
/**
 * Plugin Name: WartaRadar Media App
 * Plugin URI: https://wartaradar.com
 * Description: API login token, daftar artikel, editor, dan unggah gambar untuk aplikasi Android WartaRadar Media.
 * Version: 1.0.0
 * Author: WartaRadar
 * Author URI: https://wartaradar.com
 * Text Domain: wartaradar-media-app
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class WartaRadar_Media_App {

    const VERSION    = '1.0.0';
    const DB_VERSION = '1.0.0';
    const REST_NS    = 'wartaradar/v1';
    const OPTION_DB  = 'wartaradar_media_app_db';
    const OPTION_PUBLISH_ALL = 'wartaradar_app_publish_all';
    const TOKEN_DAYS = 90;

    /**
     * Daftar route REST.
     */
    public static function init() {
        add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
        add_filter( 'determine_current_user', array( __CLASS__, 'authenticate_token' ), 20 );
        add_action( 'admin_menu', array( __CLASS__, 'admin_menu' ) );
        add_action( 'admin_post_wartaradar_app_revoke_token', array( __CLASS__, 'handle_revoke_token' ) );
        add_action( 'admin_post_wartaradar_app_save_settings', array( __CLASS__, 'handle_save_settings' ) );
        add_action( 'after_password_reset', array( __CLASS__, 'revoke_all_tokens' ) );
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
                array(
                    'ID'           => $post_id,
                    'post_title'   => $title,
                    'post_content' => $content,
                    'post_excerpt' => $excerpt,
                    'post_status'  => $status,
                ),
                true
            );
        } else {
            $result = wp_insert_post(
                array(
                    'post_type'    => 'post',
                    'post_status'  => $status,
                    'post_title'   => $title,
                    'post_content' => $content,
                    'post_excerpt' => $excerpt,
                    'post_author'  => get_current_user_id(),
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

        $metadata = wp_get_attachment_metadata( $attachment_id );

        return rest_ensure_response(
            array(
                'id'     => (int) $attachment_id,
                'url'    => wp_get_attachment_url( $attachment_id ),
                'mime'   => get_post_mime_type( $attachment_id ),
                'width'  => isset( $metadata['width'] ) ? (int) $metadata['width'] : 0,
                'height' => isset( $metadata['height'] ) ? (int) $metadata['height'] : 0,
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
add_action( 'plugins_loaded', array( 'WartaRadar_Media_App', 'maybe_upgrade' ), 5 );
WartaRadar_Media_App::init();
