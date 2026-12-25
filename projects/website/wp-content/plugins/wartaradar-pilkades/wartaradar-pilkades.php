<?php
/**
 * Plugin Name: WartaRadar Pilkades Mandiri
 * Description: Pendaftaran petugas, penugasan wilayah/TPS, input hasil TPS, dan publikasi hasil sementara + quick count Pilkades melalui REST API.
 * Version: 0.4.0
 * Requires at least: 6.2
 * Requires PHP: 8.0
 * Author: WartaRadar
 * Text Domain: wartaradar-pilkades
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class WRPK_Pilkades {
    const VERSION          = '0.5.0';
    const REST_NS          = 'wr-pilkades/v1';
    const ROLE_PENDING     = 'wrpk_pending';
    const ROLE_RECORDER    = 'wrpk_recorder';
    const ROLE_COORDINATOR = 'wrpk_coordinator';
    const CAP_ENTER        = 'wrpk_enter_results';
    const OPTION_DB        = 'wrpk_db_version';
    const MAX_VOTE         = 2147483647;
    const CACHE_QC         = 'wrpk_quick_count_v1';

    const OPTION_SHEET_URL  = 'wrpk_sheet_url';
    const OPTION_SHEET_AUTO = 'wrpk_sheet_auto';
    const OPTION_SHEET_LAST = 'wrpk_sheet_last';
    const OPTION_SHEET_LOCK = 'wrpk_sheet_lock_until';
    const CRON_SHEET        = 'wrpk_sheet_sync_event';
    const SHEET_MAX_BYTES   = 5242880;
    const SHEET_MAX_ROWS    = 3000;

    public static function init() {
        self::maybe_upgrade();

        add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
        add_action( 'admin_menu', array( __CLASS__, 'admin_menu' ) );
        add_action( 'admin_post_wrpk_add_area', array( __CLASS__, 'handle_add_area' ) );
        add_action( 'admin_post_wrpk_add_candidate', array( __CLASS__, 'handle_add_candidate' ) );
        add_action( 'admin_post_wrpk_add_tps', array( __CLASS__, 'handle_add_tps' ) );
        add_action( 'admin_post_wrpk_approve_user', array( __CLASS__, 'handle_approve_user' ) );
        add_action( 'admin_post_wrpk_add_assignment', array( __CLASS__, 'handle_add_assignment' ) );
        add_action( 'admin_post_wrpk_remove_assignment', array( __CLASS__, 'handle_remove_assignment' ) );
        add_action( 'admin_post_wrpk_add_coordinator', array( __CLASS__, 'handle_add_coordinator' ) );
        add_action( 'admin_post_wrpk_remove_coordinator', array( __CLASS__, 'handle_remove_coordinator' ) );
        add_action( 'admin_post_wrpk_save_sheet', array( __CLASS__, 'handle_save_sheet_settings' ) );
        add_action( 'admin_post_wrpk_import_sheet', array( __CLASS__, 'handle_import_sheet' ) );
        add_action( 'admin_post_wrpk_import_file', array( __CLASS__, 'handle_import_file' ) );
        add_action( 'admin_post_wrpk_sheet_template', array( __CLASS__, 'handle_sheet_template' ) );

        add_filter( 'cron_schedules', array( __CLASS__, 'cron_schedules' ) );
        add_action( self::CRON_SHEET, array( __CLASS__, 'cron_sync_sheet' ) );

        if ( ! wp_next_scheduled( self::CRON_SHEET ) ) {
            wp_schedule_event( time() + 300, 'wrpk_five_minutes', self::CRON_SHEET );
        }
    }

    public static function cron_schedules( $schedules ) {
        if ( ! isset( $schedules['wrpk_five_minutes'] ) ) {
            $schedules['wrpk_five_minutes'] = array(
                'interval' => 300,
                'display'  => 'Setiap 5 menit (Pilkades Mandiri)',
            );
        }
        return $schedules;
    }


    private static function table( $name ) {
        global $wpdb;
        return $wpdb->prefix . 'wrpk_' . $name;
    }

    public static function activate() {
        self::sync_roles();
        self::install_schema();
        update_option( self::OPTION_DB, self::VERSION, false );
        delete_transient( self::CACHE_QC );
    }

    /**
     * Pastikan peran dan capability selalu sama dengan aturan plugin.
     *
     * - wrpk_pending     : pendaftar, hanya boleh login (read).
     * - wrpk_recorder    : petugas pencatat, wajib punya penugasan desa/TPS.
     * - wrpk_coordinator : koordinator kecamatan, akses seluruh desa/TPS di kecamatan tugas.
     *
     * Capability wrpk_enter_results dipakai untuk memeriksa hak akses,
     * bukan nama peran, sehingga aturan tetap konsisten bila peran
     * disesuaikan lewat plugin manajemen peran.
     */
    private static function sync_roles() {
        $pending_caps  = array( 'read' => true );
        $recorder_caps = array(
            'read'             => true,
            self::CAP_ENTER    => true,
        );

        $pending = get_role( self::ROLE_PENDING );
        if ( ! $pending ) {
            add_role( self::ROLE_PENDING, 'Pendaftar Petugas Pilkades', $pending_caps );
        } else {
            foreach ( array_keys( $pending_caps ) as $cap ) {
                $pending->add_cap( $cap );
            }
        }

        $recorder = get_role( self::ROLE_RECORDER );
        if ( ! $recorder ) {
            add_role( self::ROLE_RECORDER, 'Petugas Pencatat Pilkades', $recorder_caps );
        } else {
            foreach ( array_keys( $recorder_caps ) as $cap ) {
                $recorder->add_cap( $cap );
            }
        }

        $coordinator = get_role( self::ROLE_COORDINATOR );
        if ( ! $coordinator ) {
            add_role( self::ROLE_COORDINATOR, 'Koordinator Kecamatan Pilkades', $recorder_caps );
        } else {
            foreach ( array_keys( $recorder_caps ) as $cap ) {
                $coordinator->add_cap( $cap );
            }
        }

        $admin = get_role( 'administrator' );
        if ( $admin ) {
            $admin->add_cap( self::CAP_ENTER );
        }
    }

    /**
     * Buat/perbarui tabel plugin. Dipakai saat aktivasi dan upgrade.
     */
    private static function install_schema() {
        global $wpdb;

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $collate = $wpdb->get_charset_collate();
        $engine  = ' ENGINE=InnoDB';

        $schemas = array(
            'areas' => "CREATE TABLE " . self::table( 'areas' ) . " (
                id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                kecamatan varchar(80) NOT NULL,
                desa varchar(80) NOT NULL,
                active tinyint(1) NOT NULL DEFAULT 1,
                created_at datetime NOT NULL,
                PRIMARY KEY  (id),
                UNIQUE KEY area_unique (kecamatan,desa),
                KEY active (active)
            ) $collate$engine;",
            'tps' => "CREATE TABLE " . self::table( 'tps' ) . " (
                id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                area_id bigint(20) unsigned NOT NULL,
                tps_code varchar(32) NOT NULL,
                dpt bigint(20) unsigned NOT NULL DEFAULT 0,
                active tinyint(1) NOT NULL DEFAULT 1,
                created_at datetime NOT NULL,
                PRIMARY KEY  (id),
                UNIQUE KEY tps_unique (area_id,tps_code),
                KEY area_id (area_id),
                KEY active (active)
            ) $collate$engine;",
            'candidates' => "CREATE TABLE " . self::table( 'candidates' ) . " (
                id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                area_id bigint(20) unsigned NOT NULL,
                ballot_number smallint(5) unsigned NOT NULL,
                name varchar(150) NOT NULL,
                active tinyint(1) NOT NULL DEFAULT 1,
                created_at datetime NOT NULL,
                PRIMARY KEY  (id),
                UNIQUE KEY candidate_unique (area_id,ballot_number),
                KEY area_id (area_id),
                KEY active (active)
            ) $collate$engine;",
            'results' => "CREATE TABLE " . self::table( 'results' ) . " (
                id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                tps_id bigint(20) unsigned NOT NULL,
                invalid_votes bigint(20) unsigned NOT NULL DEFAULT 0,
                status varchar(20) NOT NULL DEFAULT 'published',
                entered_by bigint(20) unsigned NOT NULL,
                created_at datetime NOT NULL,
                updated_at datetime NOT NULL,
                PRIMARY KEY  (id),
                UNIQUE KEY tps_unique (tps_id),
                KEY status (status),
                KEY entered_by (entered_by)
            ) $collate$engine;",
            'votes' => "CREATE TABLE " . self::table( 'votes' ) . " (
                id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                result_id bigint(20) unsigned NOT NULL,
                candidate_id bigint(20) unsigned NOT NULL,
                votes bigint(20) unsigned NOT NULL DEFAULT 0,
                PRIMARY KEY  (id),
                UNIQUE KEY result_candidate (result_id,candidate_id),
                KEY candidate_id (candidate_id)
            ) $collate$engine;",
            'assignments' => "CREATE TABLE " . self::table( 'assignments' ) . " (
                id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                user_id bigint(20) unsigned NOT NULL,
                area_id bigint(20) unsigned NOT NULL,
                tps_id bigint(20) unsigned NOT NULL DEFAULT 0,
                created_at datetime NOT NULL,
                PRIMARY KEY  (id),
                UNIQUE KEY user_area_tps (user_id,area_id,tps_id),
                KEY area_id (area_id),
                KEY tps_id (tps_id)
            ) $collate$engine;",
            'coordinator_assignments' => "CREATE TABLE " . self::table( 'coordinator_assignments' ) . " (
                id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                user_id bigint(20) unsigned NOT NULL,
                kecamatan varchar(80) NOT NULL,
                created_at datetime NOT NULL,
                PRIMARY KEY  (id),
                UNIQUE KEY user_kecamatan (user_id,kecamatan),
                KEY kecamatan (kecamatan)
            ) $collate$engine;",
            'logs' => "CREATE TABLE " . self::table( 'logs' ) . " (
                id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                result_id bigint(20) unsigned NOT NULL,
                user_id bigint(20) unsigned NOT NULL,
                action varchar(32) NOT NULL,
                old_data longtext NULL,
                new_data longtext NULL,
                created_at datetime NOT NULL,
                PRIMARY KEY  (id),
                KEY result_id (result_id),
                KEY user_id (user_id),
                KEY created_at (created_at)
            ) $collate$engine;",
        );

        foreach ( $schemas as $sql ) {
            dbDelta( $sql );
        }
    }

    /**
     * Upgrade ringan saat versi plugin berubah (tanpa perlu aktivasi ulang).
     */
    private static function maybe_upgrade() {
        if ( self::VERSION === (string) get_option( self::OPTION_DB, '' ) ) {
            return;
        }

        self::sync_roles();
        self::install_schema();
        self::migrate_assignment_indexes();

        update_option( self::OPTION_DB, self::VERSION, false );
        delete_transient( self::CACHE_QC );
    }

    /**
     * Versi lama memakai UNIQUE (user_id, area_id) sehingga satu petugas
     * hanya bisa memegang satu penugasan per desa. Versi baru mengizinkan
     * penugasan per TPS, jadi indeks lama harus dilepas.
     */
    private static function migrate_assignment_indexes() {
        global $wpdb;

        $table = self::table( 'assignments' );
        $rows  = $wpdb->get_results( 'SHOW INDEX FROM `' . $table . '`', ARRAY_A );

        if ( empty( $rows ) ) {
            return;
        }

        $indexes = array();
        $columns = array();

        foreach ( $rows as $row ) {
            $name = isset( $row['Key_name'] ) ? $row['Key_name'] : '';
            $column = isset( $row['Column_name'] ) ? $row['Column_name'] : '';
            if ( '' === $name ) {
                continue;
            }
            if ( ! isset( $indexes[ $name ] ) ) {
                $indexes[ $name ] = array();
            }
            $indexes[ $name ][] = $column;
            $columns[ $column ] = true;
        }

        if ( ! isset( $columns['tps_id'] ) ) {
            $wpdb->query( 'ALTER TABLE `' . $table . '` ADD COLUMN tps_id bigint(20) unsigned NOT NULL DEFAULT 0 AFTER area_id' );
        }

        if ( isset( $indexes['user_area'] ) ) {
            $wpdb->query( 'ALTER TABLE `' . $table . '` DROP INDEX user_area' );
        }

        if ( ! isset( $indexes['user_area_tps'] ) ) {
            $wpdb->query( 'ALTER TABLE `' . $table . '` ADD UNIQUE KEY user_area_tps (user_id,area_id,tps_id)' );
        }

        if ( ! isset( $indexes['tps_id'] ) ) {
            $wpdb->query( 'ALTER TABLE `' . $table . '` ADD KEY tps_id (tps_id)' );
        }
    }

    /* ---------------------------------------------------------------------
     * Master wilayah Kabupaten Subang
     * ------------------------------------------------------------------ */

    /**
     * Dataset kecamatan/desa. Diambil dari tema bila tersedia, lalu
     * memakai salinan yang dibundel plugin sebagai cadangan.
     *
     * @return array
     */
    private static function wilayah_data() {
        static $data = null;

        if ( null !== $data ) {
            return $data;
        }

        $candidates = array(
            get_theme_file_path( 'includes/data/subang-wilayah.php' ),
            plugin_dir_path( __FILE__ ) . 'includes/wilayah-subang.php',
        );

        foreach ( $candidates as $file ) {
            if ( ! $file || ! is_readable( $file ) ) {
                continue;
            }

            $loaded = require $file;

            if ( is_array( $loaded ) && ! empty( $loaded['kecamatan'] ) ) {
                $data = $loaded;
                return $data;
            }
        }

        $data = array( 'kecamatan' => array() );
        return $data;
    }

    /**
     * Daftar nama kecamatan.
     *
     * @return array
     */
    private static function kecamatan_names() {
        $names = array();

        foreach ( (array) self::wilayah_data()['kecamatan'] as $kecamatan ) {
            if ( isset( $kecamatan['name'] ) ) {
                $names[] = (string) $kecamatan['name'];
            }
        }

        return $names;
    }

    /**
     * Peta kecamatan => daftar nama desa/kelurahan.
     *
     * @return array
     */
    private static function desa_by_kecamatan() {
        $map = array();

        foreach ( (array) self::wilayah_data()['kecamatan'] as $kecamatan ) {
            if ( empty( $kecamatan['name'] ) || empty( $kecamatan['desa'] ) ) {
                continue;
            }

            $map[ (string) $kecamatan['name'] ] = array_keys( (array) $kecamatan['desa'] );
        }

        return $map;
    }

    /**
     * Apakah pasangan kecamatan/desa ada di dataset?
     *
     * @param string $kecamatan Nama kecamatan.
     * @param string $desa      Nama desa.
     * @return bool
     */
    private static function valid_wilayah( $kecamatan, $desa ) {
        $map = self::desa_by_kecamatan();

        return isset( $map[ $kecamatan ] ) && in_array( $desa, $map[ $kecamatan ], true );
    }

    /**
     * Pastikan wilayah ada di tabel areas, buat bila belum.
     *
     * @param string $kecamatan Nama kecamatan.
     * @param string $desa      Nama desa.
     * @return int area_id, atau 0 bila gagal.
     */
    private static function ensure_area( $kecamatan, $desa ) {
        global $wpdb;

        $kecamatan = sanitize_text_field( (string) $kecamatan );
        $desa      = sanitize_text_field( (string) $desa );

        if ( '' === $kecamatan || '' === $desa ) {
            return 0;
        }

        $row = $wpdb->get_row(
            $wpdb->prepare(
                'SELECT id, active FROM ' . self::table( 'areas' ) . ' WHERE kecamatan = %s AND desa = %s',
                $kecamatan,
                $desa
            )
        );

        if ( $row ) {
            if ( 0 === (int) $row->active ) {
                $wpdb->update( self::table( 'areas' ), array( 'active' => 1 ), array( 'id' => (int) $row->id ), array( '%d' ), array( '%d' ) );
            }
            return (int) $row->id;
        }

        $inserted = $wpdb->insert(
            self::table( 'areas' ),
            array(
                'kecamatan' => $kecamatan,
                'desa'      => $desa,
                'active'    => 1,
                'created_at' => current_time( 'mysql' ),
            ),
            array( '%s', '%s', '%d', '%s' )
        );

        return $inserted ? (int) $wpdb->insert_id : 0;
    }

    /**
     * Daftar kecamatan yang dikoordinasikan seorang pengguna.
     *
     * @param int $user_id ID pengguna.
     * @return array
     */
    private static function coordinator_kecamatan( $user_id ) {
        global $wpdb;

        return (array) $wpdb->get_col(
            $wpdb->prepare(
                'SELECT kecamatan FROM ' . self::table( 'coordinator_assignments' ) . ' WHERE user_id = %d ORDER BY kecamatan',
                (int) $user_id
            )
        );
    }

    /**
     * Apakah pengguna boleh menyimpan hasil pada TPS ini?
     *
     * @param int    $user_id ID pengguna.
     * @param object $tps     Baris TPS (id, area_id).
     * @return bool
     */
    private static function user_can_enter_tps( $user_id, $tps ) {
        global $wpdb;

        $direct = $wpdb->get_var(
            $wpdb->prepare(
                'SELECT id FROM ' . self::table( 'assignments' ) . '
                 WHERE user_id = %d AND area_id = %d AND ( tps_id = 0 OR tps_id = %d )
                 LIMIT 1',
                (int) $user_id,
                (int) $tps->area_id,
                (int) $tps->id
            )
        );

        if ( $direct ) {
            return true;
        }

        $kecamatan = $wpdb->get_var(
            $wpdb->prepare(
                'SELECT kecamatan FROM ' . self::table( 'areas' ) . ' WHERE id = %d',
                (int) $tps->area_id
            )
        );

        if ( ! $kecamatan ) {
            return false;
        }

        $coordinator = $wpdb->get_var(
            $wpdb->prepare(
                'SELECT id FROM ' . self::table( 'coordinator_assignments' ) . '
                 WHERE user_id = %d AND kecamatan = %s LIMIT 1',
                (int) $user_id,
                $kecamatan
            )
        );

        return (bool) $coordinator;
    }

    /**
     * Sinkronkan peran dengan penugasan yang tersisa.
     *
     * Hanya menyentuh akun yang perannya murni peran plugin, agar akun
     * administrator/editor tidak ikut berubah.
     *
     * @param int $user_id ID pengguna.
     * @return string Peran akhir.
     */
    private static function sync_user_role( $user_id ) {
        global $wpdb;

        $user = get_user_by( 'id', $user_id );

        if ( ! $user ) {
            return '';
        }

        $managed = array( self::ROLE_PENDING, self::ROLE_RECORDER, self::ROLE_COORDINATOR );

        if ( array_diff( (array) $user->roles, $managed ) ) {
            return '';
        }

        $assignments = (int) $wpdb->get_var(
            $wpdb->prepare(
                'SELECT COUNT(*) FROM ' . self::table( 'assignments' ) . ' WHERE user_id = %d',
                (int) $user_id
            )
        );

        $coordinators = (int) $wpdb->get_var(
            $wpdb->prepare(
                'SELECT COUNT(*) FROM ' . self::table( 'coordinator_assignments' ) . ' WHERE user_id = %d',
                (int) $user_id
            )
        );

        if ( $coordinators > 0 ) {
            $user->set_role( self::ROLE_COORDINATOR );
            update_user_meta( (int) $user_id, '_wrpk_application_status', 'approved' );
            return self::ROLE_COORDINATOR;
        }

        if ( $assignments > 0 ) {
            $user->set_role( self::ROLE_RECORDER );
            update_user_meta( (int) $user_id, '_wrpk_application_status', 'approved' );
            return self::ROLE_RECORDER;
        }

        $user->set_role( self::ROLE_PENDING );
        update_user_meta( (int) $user_id, '_wrpk_application_status', 'pending' );
        return self::ROLE_PENDING;
    }

    private static function response_error( $code, $message, $status = 400, $data = array() ) {
        return new WP_Error(
            $code,
            $message,
            array_merge( array( 'status' => $status ), $data )
        );
    }

    private static function positive_id( $value ) {
        if ( is_int( $value ) ) {
            return $value > 0 ? $value : 0;
        }
        if ( ! is_string( $value ) || ! preg_match( '/^[1-9][0-9]*$/D', $value ) ) {
            return 0;
        }
        $id = filter_var( $value, FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 1 ) ) );
        return false === $id ? 0 : (int) $id;
    }

    private static function nonnegative_integer( $value, $max = self::MAX_VOTE ) {
        if ( is_int( $value ) ) {
            return ( $value >= 0 && $value <= $max ) ? $value : false;
        }
        if ( ! is_string( $value ) || ! preg_match( '/^(0|[1-9][0-9]*)$/D', $value ) ) {
            return false;
        }
        if ( strlen( $value ) > strlen( (string) $max ) ) {
            return false;
        }
        $number = filter_var( $value, FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 0, 'max_range' => $max ) ) );
        return false === $number ? false : (int) $number;
    }

    public static function recorder_permission() {
        if ( ! is_user_logged_in() ) {
            return self::response_error( 'wrpk_auth_required', 'Silakan login terlebih dahulu.', 401 );
        }

        $user = wp_get_current_user();
        $allowed = current_user_can( self::CAP_ENTER )
            || in_array( self::ROLE_RECORDER, (array) $user->roles, true )
            || in_array( self::ROLE_COORDINATOR, (array) $user->roles, true );

        if ( ! $allowed ) {
            return self::response_error( 'wrpk_forbidden', 'Akun belum memiliki hak petugas pencatat.', 403 );
        }

        return true;
    }

    public static function register_routes() {
        register_rest_route(
            self::REST_NS,
            '/register',
            array(
                'methods' => WP_REST_Server::CREATABLE,
                'callback' => array( __CLASS__, 'register_applicant' ),
                'permission_callback' => '__return_true',
            )
        );

        register_rest_route(
            self::REST_NS,
            '/areas',
            array(
                'methods' => WP_REST_Server::READABLE,
                'callback' => array( __CLASS__, 'public_areas' ),
                'permission_callback' => '__return_true',
            )
        );

        register_rest_route(
            self::REST_NS,
            '/quick-count',
            array(
                'methods' => WP_REST_Server::READABLE,
                'callback' => array( __CLASS__, 'public_quick_count' ),
                'permission_callback' => '__return_true',
            )
        );

        register_rest_route(
            self::REST_NS,
            '/results',
            array(
                array(
                    'methods' => WP_REST_Server::READABLE,
                    'callback' => array( __CLASS__, 'public_results' ),
                    'permission_callback' => '__return_true',
                ),
                array(
                    'methods' => WP_REST_Server::CREATABLE,
                    'callback' => array( __CLASS__, 'save_result' ),
                    'permission_callback' => array( __CLASS__, 'recorder_permission' ),
                ),
            )
        );

        register_rest_route(
            self::REST_NS,
            '/my-tps',
            array(
                'methods' => WP_REST_Server::READABLE,
                'callback' => array( __CLASS__, 'my_tps' ),
                'permission_callback' => array( __CLASS__, 'recorder_permission' ),
            )
        );

        register_rest_route(
            self::REST_NS,
            '/my-dashboard',
            array(
                'methods' => WP_REST_Server::READABLE,
                'callback' => array( __CLASS__, 'my_dashboard' ),
                'permission_callback' => array( __CLASS__, 'recorder_permission' ),
            )
        );
    }

    public static function register_applicant( WP_REST_Request $request ) {
        $ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : 'unknown';
        $rate_key = 'wrpk_register_' . hash( 'sha256', $ip );
        if ( get_transient( $rate_key ) ) {
            return self::response_error( 'wrpk_rate_limited', 'Terlalu banyak percobaan. Coba lagi beberapa menit.', 429 );
        }

        $name     = sanitize_text_field( (string) $request->get_param( 'name' ) );
        $email    = sanitize_email( (string) $request->get_param( 'email' ) );
        $password = (string) $request->get_param( 'password' );

        if ( '' === $name || strlen( $name ) > 150 || ! is_email( $email ) || strlen( $password ) < 12 || strlen( $password ) > 4096 ) {
            set_transient( $rate_key, 1, 5 * MINUTE_IN_SECONDS );
            return self::response_error( 'wrpk_invalid_registration', 'Nama, email, atau kata sandi tidak memenuhi ketentuan.' );
        }

        if ( email_exists( $email ) ) {
            set_transient( $rate_key, 1, 5 * MINUTE_IN_SECONDS );
            return self::response_error( 'wrpk_email_exists', 'Email sudah terdaftar.', 409 );
        }

        $local = strstr( $email, '@', true );
        $base  = sanitize_user( $local, true );
        $base  = substr( $base ?: 'wrpk', 0, 35 );
        $login = $base;

        for ( $attempt = 0; username_exists( $login ) && $attempt < 5; $attempt++ ) {
            $login = substr( $base, 0, 27 ) . '-' . strtolower( wp_generate_password( 7, false, false ) );
        }

        if ( username_exists( $login ) ) {
            return self::response_error( 'wrpk_username_conflict', 'Tidak dapat membuat nama pengguna. Hubungi administrator.', 500 );
        }

        $user_id = wp_insert_user(
            array(
                'user_login' => $login,
                'user_pass' => $password,
                'user_email' => $email,
                'display_name' => $name,
                'role' => self::ROLE_PENDING,
            )
        );

        if ( is_wp_error( $user_id ) ) {
            return self::response_error( 'wrpk_registration_failed', 'Pendaftaran gagal diproses.', 500 );
        }

        update_user_meta( $user_id, '_wrpk_application_status', 'pending' );
        set_transient( $rate_key, 1, 5 * MINUTE_IN_SECONDS );

        return new WP_REST_Response(
            array(
                'success' => true,
                'message' => 'Pendaftaran diterima dan menunggu persetujuan administrator.',
            ),
            201
        );
    }

    public static function public_areas() {
        global $wpdb;
        $rows = $wpdb->get_results(
            'SELECT id, kecamatan, desa FROM ' . self::table( 'areas' ) . ' WHERE active = 1 ORDER BY kecamatan, desa'
        );
        return rest_ensure_response( $rows ?: array() );
    }

    public static function public_results() {
        global $wpdb;

        $sql = 'SELECT r.id AS result_id, r.updated_at, t.id AS tps_id, t.tps_code, t.dpt,
                       a.kecamatan, a.desa, r.invalid_votes,
                       c.id AS candidate_id, c.ballot_number, c.name AS candidate_name,
                       COALESCE(v.votes, 0) AS votes
                FROM ' . self::table( 'results' ) . ' r
                INNER JOIN ' . self::table( 'tps' ) . ' t ON t.id = r.tps_id
                INNER JOIN ' . self::table( 'areas' ) . ' a ON a.id = t.area_id
                INNER JOIN ' . self::table( 'candidates' ) . ' c ON c.area_id = a.id AND c.active = 1
                LEFT JOIN ' . self::table( 'votes' ) . ' v ON v.result_id = r.id AND v.candidate_id = c.id
                WHERE r.status = %s AND t.active = 1 AND a.active = 1
                ORDER BY a.kecamatan, a.desa, t.tps_code, c.ballot_number';

        $rows = $wpdb->get_results( $wpdb->prepare( $sql, 'published' ) );
        return rest_ensure_response(
            array(
                'notice' => 'Hasil sementara yang dimasukkan petugas; bukan penetapan atau hasil resmi yang disahkan penyelenggara pemilihan.',
                'results' => $rows ?: array(),
            )
        );
    }

    public static function public_quick_count() {
        global $wpdb;

        $bypass = isset( $_GET['nocache'] ) && current_user_can( 'manage_options' );

        if ( ! $bypass ) {
            // Alternatif petugas TPS: tarik hasil terbaru dari spreadsheet (maks. sekali per menit).
            self::maybe_auto_sync_sheet();

            $cached = get_transient( self::CACHE_QC );

            if ( is_array( $cached ) ) {
                $cached['cached'] = true;
                return rest_ensure_response( $cached );
            }
        }

        $areas = $wpdb->get_results(
            'SELECT id, kecamatan, desa FROM ' . self::table( 'areas' ) . ' WHERE active = 1 ORDER BY kecamatan, desa'
        );

        $tps_totals = array();

        foreach (
            $wpdb->get_results(
                'SELECT area_id, COUNT(*) AS tps_total, COALESCE(SUM(dpt), 0) AS dpt_total
                 FROM ' . self::table( 'tps' ) . '
                 WHERE active = 1
                 GROUP BY area_id'
            ) as $row
        ) {
            $tps_totals[ (int) $row->area_id ] = array(
                'tps_total' => (int) $row->tps_total,
                'dpt_total' => (int) $row->dpt_total,
            );
        }

        $entered_rows = $wpdb->get_results(
            $wpdb->prepare(
                'SELECT t.area_id, COUNT(*) AS tps_entered,
                        COALESCE(SUM(t.dpt), 0) AS dpt_entered,
                        COALESCE(SUM(r.invalid_votes), 0) AS invalid_votes,
                        MAX(r.updated_at) AS last_update
                 FROM ' . self::table( 'results' ) . ' r
                 INNER JOIN ' . self::table( 'tps' ) . ' t ON t.id = r.tps_id
                 INNER JOIN ' . self::table( 'areas' ) . ' a ON a.id = t.area_id
                 WHERE r.status = %s AND t.active = 1 AND a.active = 1
                 GROUP BY t.area_id',
                'published'
            )
        );

        $entered = array();

        foreach ( $entered_rows as $row ) {
            $entered[ (int) $row->area_id ] = array(
                'tps_entered'   => (int) $row->tps_entered,
                'dpt_entered'   => (int) $row->dpt_entered,
                'invalid_votes' => (int) $row->invalid_votes,
                'last_update'   => $row->last_update,
            );
        }

        $candidates = array();

        foreach (
            $wpdb->get_results(
                'SELECT c.id, c.area_id, c.ballot_number, c.name
                 FROM ' . self::table( 'candidates' ) . ' c
                 INNER JOIN ' . self::table( 'areas' ) . ' a ON a.id = c.area_id AND a.active = 1
                 WHERE c.active = 1
                 ORDER BY c.area_id, c.ballot_number'
            ) as $row
        ) {
            $candidates[ (int) $row->area_id ][] = $row;
        }

        $candidate_votes = array();

        foreach (
            $wpdb->get_results(
                $wpdb->prepare(
                    'SELECT v.candidate_id, SUM(v.votes) AS votes
                     FROM ' . self::table( 'votes' ) . ' v
                     INNER JOIN ' . self::table( 'results' ) . ' r ON r.id = v.result_id AND r.status = %s
                     INNER JOIN ' . self::table( 'tps' ) . ' t ON t.id = r.tps_id AND t.active = 1
                     INNER JOIN ' . self::table( 'areas' ) . ' a ON a.id = t.area_id AND a.active = 1
                     GROUP BY v.candidate_id',
                    'published'
                )
            ) as $row
        ) {
            $candidate_votes[ (int) $row->candidate_id ] = (int) $row->votes;
        }

        $totals = array(
            'areas'                 => 0,
            'tps_total'             => 0,
            'tps_entered'           => 0,
            'dpt_total'             => 0,
            'dpt_entered'           => 0,
            'valid_votes'           => 0,
            'invalid_votes'         => 0,
            'total_votes'           => 0,
            'last_update'           => null,
            'progress_percent'      => 0,
            'participation_percent' => 0,
        );

        $out_areas = array();

        foreach ( $areas as $area ) {
            $area_id = (int) $area->id;

            $tps_total = isset( $tps_totals[ $area_id ] ) ? $tps_totals[ $area_id ]['tps_total'] : 0;
            $dpt_total = isset( $tps_totals[ $area_id ] ) ? $tps_totals[ $area_id ]['dpt_total'] : 0;

            $tps_entered   = isset( $entered[ $area_id ] ) ? $entered[ $area_id ]['tps_entered'] : 0;
            $dpt_entered   = isset( $entered[ $area_id ] ) ? $entered[ $area_id ]['dpt_entered'] : 0;
            $invalid_votes = isset( $entered[ $area_id ] ) ? $entered[ $area_id ]['invalid_votes'] : 0;
            $last_update   = isset( $entered[ $area_id ] ) ? $entered[ $area_id ]['last_update'] : null;

            $area_candidates = isset( $candidates[ $area_id ] ) ? $candidates[ $area_id ] : array();
            $valid_votes     = 0;
            $out_candidates  = array();

            foreach ( $area_candidates as $candidate ) {
                $votes = isset( $candidate_votes[ (int) $candidate->id ] )
                    ? $candidate_votes[ (int) $candidate->id ]
                    : 0;

                $valid_votes += $votes;

                $out_candidates[] = array(
                    'id'            => (int) $candidate->id,
                    'ballot_number' => (int) $candidate->ballot_number,
                    'name'          => $candidate->name,
                    'votes'         => $votes,
                    'percent'       => 0,
                );
            }

            foreach ( $out_candidates as $index => $candidate ) {
                $out_candidates[ $index ]['percent'] = $valid_votes > 0
                    ? round( ( $candidate['votes'] / $valid_votes ) * 100, 2 )
                    : 0;
            }

            usort(
                $out_candidates,
                function ( $a, $b ) {
                    if ( $a['votes'] === $b['votes'] ) {
                        return $a['ballot_number'] <=> $b['ballot_number'];
                    }
                    return $b['votes'] <=> $a['votes'];
                }
            );

            if ( ! empty( $out_candidates ) && $out_candidates[0]['votes'] > 0 ) {
                $top_votes = $out_candidates[0]['votes'];

                foreach ( $out_candidates as $index => $candidate ) {
                    $out_candidates[ $index ]['is_leader'] = ( $candidate['votes'] === $top_votes );
                }
            }

            $total_votes = $valid_votes + $invalid_votes;

            $out_areas[] = array(
                'area_id'               => $area_id,
                'kecamatan'             => $area->kecamatan,
                'desa'                  => $area->desa,
                'label'                 => 'Desa ' . $area->desa . ', Kec. ' . $area->kecamatan,
                'tps_total'             => $tps_total,
                'tps_entered'           => $tps_entered,
                'dpt_total'             => $dpt_total,
                'dpt_entered'           => $dpt_entered,
                'valid_votes'           => $valid_votes,
                'invalid_votes'         => $invalid_votes,
                'total_votes'           => $total_votes,
                'progress_percent'      => $tps_total > 0 ? round( ( $tps_entered / $tps_total ) * 100, 1 ) : 0,
                'participation_percent' => $dpt_entered > 0 ? round( ( $total_votes / $dpt_entered ) * 100, 2 ) : 0,
                'last_update'           => $last_update,
                'candidates'            => $out_candidates,
            );

            $totals['areas']++;
            $totals['tps_total']     += $tps_total;
            $totals['tps_entered']   += $tps_entered;
            $totals['dpt_total']     += $dpt_total;
            $totals['dpt_entered']   += $dpt_entered;
            $totals['valid_votes']   += $valid_votes;
            $totals['invalid_votes'] += $invalid_votes;
            $totals['total_votes']   += $total_votes;

            if ( $last_update && ( ! $totals['last_update'] || $last_update > $totals['last_update'] ) ) {
                $totals['last_update'] = $last_update;
            }
        }

        $totals['progress_percent']      = $totals['tps_total'] > 0
            ? round( ( $totals['tps_entered'] / $totals['tps_total'] ) * 100, 1 )
            : 0;
        $totals['participation_percent'] = $totals['dpt_entered'] > 0
            ? round( ( $totals['total_votes'] / $totals['dpt_entered'] ) * 100, 2 )
            : 0;

        $payload = array(
            'generated_at' => current_time( 'mysql' ),
            'cached'       => false,
            'notice'       => 'Hasil sementara yang dimasukkan petugas; bukan penetapan atau hasil resmi yang disahkan penyelenggara pemilihan.',
            'totals'       => $totals,
            'areas'        => $out_areas,
        );

        set_transient( self::CACHE_QC, $payload, 20 );

        return rest_ensure_response( $payload );
    }

    public static function my_tps() {
        global $wpdb;
        $user_id = get_current_user_id();

        $rows = $wpdb->get_results(
            $wpdb->prepare(
                'SELECT t.id, t.tps_code, t.dpt, a.id AS area_id, a.kecamatan, a.desa, x.tps_id AS assigned_tps_id
                 FROM ' . self::table( 'assignments' ) . ' x
                 INNER JOIN ' . self::table( 'areas' ) . ' a ON a.id = x.area_id AND a.active = 1
                 INNER JOIN ' . self::table( 'tps' ) . ' t
                     ON t.active = 1
                     AND ( ( x.tps_id > 0 AND t.id = x.tps_id ) OR ( x.tps_id = 0 AND t.area_id = a.id ) )
                 WHERE x.user_id = %d
                 ORDER BY a.kecamatan, a.desa, t.tps_code',
                $user_id
            )
        );

        $out = array();

        foreach ( (array) $rows as $row ) {
            $out[ (int) $row->id ] = $row;
        }

        $kecamatan = self::coordinator_kecamatan( $user_id );

        if ( ! empty( $kecamatan ) ) {
            $placeholders = implode( ',', array_fill( 0, count( $kecamatan ), '%s' ) );
            $coordinator_rows = $wpdb->get_results(
                $wpdb->prepare(
                    'SELECT t.id, t.tps_code, t.dpt, a.id AS area_id, a.kecamatan, a.desa, 0 AS assigned_tps_id
                     FROM ' . self::table( 'tps' ) . ' t
                     INNER JOIN ' . self::table( 'areas' ) . ' a ON a.id = t.area_id AND a.active = 1
                     WHERE t.active = 1 AND a.kecamatan IN (' . $placeholders . ')
                     ORDER BY a.kecamatan, a.desa, t.tps_code',
                    $kecamatan
                )
            );

            foreach ( (array) $coordinator_rows as $row ) {
                if ( ! isset( $out[ (int) $row->id ] ) ) {
                    $out[ (int) $row->id ] = $row;
                }
            }
        }

        usort(
            $out,
            static function ( $a, $b ) {
                $left  = $a->kecamatan . '|' . $a->desa . '|' . $a->tps_code;
                $right = $b->kecamatan . '|' . $b->desa . '|' . $b->tps_code;
                return strcmp( $left, $right );
            }
        );

        return rest_ensure_response( array_values( $out ) );
    }

    /**
     * Ringkasan lengkap untuk dashboard petugas pencatat: wilayah tugas,
     * calon aktif, TPS yang ditugaskan, dan hasil yang sudah masuk.
     */
    public static function my_dashboard() {
        global $wpdb;
        $user    = wp_get_current_user();
        $user_id = (int) $user->ID;

        // Peta penugasan: area_id => array( 'all' => bool, 'tps' => array( tps_id => true ) ).
        $scope = array();

        foreach (
            (array) $wpdb->get_results(
                $wpdb->prepare(
                    'SELECT area_id, tps_id FROM ' . self::table( 'assignments' ) . ' WHERE user_id = %d',
                    $user_id
                )
            ) as $assignment
        ) {
            $area_key = (int) $assignment->area_id;
            $tps_key  = (int) $assignment->tps_id;

            if ( ! isset( $scope[ $area_key ] ) ) {
                $scope[ $area_key ] = array(
                    'all' => false,
                    'tps' => array(),
                );
            }

            if ( 0 === $tps_key ) {
                $scope[ $area_key ]['all'] = true;
            } else {
                $scope[ $area_key ]['tps'][ $tps_key ] = true;
            }
        }

        $area_rows = array();

        foreach (
            (array) $wpdb->get_results(
                $wpdb->prepare(
                    'SELECT DISTINCT a.id, a.kecamatan, a.desa
                     FROM ' . self::table( 'assignments' ) . ' x
                     INNER JOIN ' . self::table( 'areas' ) . ' a ON a.id = x.area_id AND a.active = 1
                     WHERE x.user_id = %d',
                    $user_id
                )
            ) as $area_row
        ) {
            $area_row->coordinator = false;
            $area_rows[ (int) $area_row->id ] = $area_row;
        }

        $coordinator_kecamatan = self::coordinator_kecamatan( $user_id );

        if ( ! empty( $coordinator_kecamatan ) ) {
            $placeholders = implode( ',', array_fill( 0, count( $coordinator_kecamatan ), '%s' ) );
            $coordinator_areas = $wpdb->get_results(
                $wpdb->prepare(
                    'SELECT id, kecamatan, desa FROM ' . self::table( 'areas' ) . '
                     WHERE active = 1 AND kecamatan IN (' . $placeholders . ')
                     ORDER BY kecamatan, desa',
                    $coordinator_kecamatan
                )
            );

            foreach ( (array) $coordinator_areas as $area_row ) {
                $area_row->coordinator = true;
                $area_rows[ (int) $area_row->id ] = $area_row;
            }
        }

        usort(
            $area_rows,
            static function ( $a, $b ) {
                return strcmp( $a->kecamatan . '|' . $a->desa, $b->kecamatan . '|' . $b->desa );
            }
        );

        $summary = array(
            'areas'                 => 0,
            'tps_total'             => 0,
            'tps_entered'           => 0,
            'tps_pending'           => 0,
            'dpt_total'             => 0,
            'dpt_entered'           => 0,
            'valid_votes'           => 0,
            'invalid_votes'         => 0,
            'total_votes'           => 0,
            'progress_percent'      => 0,
            'participation_percent' => 0,
        );

        $areas_out = array();

        foreach ( (array) $area_rows as $area ) {
            $area_id = (int) $area->id;

            $candidates = $wpdb->get_results(
                $wpdb->prepare(
                    'SELECT id, ballot_number, name FROM ' . self::table( 'candidates' ) . '
                     WHERE area_id = %d AND active = 1 ORDER BY ballot_number, id',
                    $area_id
                )
            );

            $tps_rows = $wpdb->get_results(
                $wpdb->prepare(
                    'SELECT id, tps_code, dpt FROM ' . self::table( 'tps' ) . '
                     WHERE area_id = %d AND active = 1 ORDER BY tps_code, id',
                    $area_id
                )
            );

            $area_scope   = isset( $scope[ $area_id ] ) ? $scope[ $area_id ] : array( 'all' => false, 'tps' => array() );
            $assigned_tps = array_keys( $area_scope['tps'] );

            if ( ! empty( $area->coordinator ) ) {
                // Koordinator kecamatan mengelola seluruh TPS di wilayahnya.
                $area_scope['all'] = true;
                $scope_type        = 'kecamatan';
                $assigned_tps      = array();
            } elseif ( $area_scope['all'] ) {
                $scope_type = 'area';
            } else {
                $scope_type = 'tps';

                $filtered = array();
                foreach ( (array) $tps_rows as $tps_row ) {
                    if ( in_array( (int) $tps_row->id, $assigned_tps, true ) ) {
                        $filtered[] = $tps_row;
                    }
                }
                $tps_rows = $filtered;
            }

            $results = array();

            foreach (
                $wpdb->get_results(
                    $wpdb->prepare(
                        'SELECT r.id, r.tps_id, r.invalid_votes, r.updated_at
                         FROM ' . self::table( 'results' ) . ' r
                         INNER JOIN ' . self::table( 'tps' ) . ' t ON t.id = r.tps_id
                         WHERE t.area_id = %d AND r.status = %s',
                        $area_id,
                        'published'
                    )
                ) as $row
            ) {
                $results[ (int) $row->tps_id ] = array(
                    'result_id'     => (int) $row->id,
                    'invalid_votes' => (int) $row->invalid_votes,
                    'updated_at'    => $row->updated_at,
                    'valid_votes'   => 0,
                    'total_votes'   => 0,
                    'votes'         => array(),
                );
            }

            if ( ! empty( $results ) ) {
                foreach (
                    $wpdb->get_results(
                        $wpdb->prepare(
                            'SELECT r.tps_id, v.candidate_id, v.votes
                             FROM ' . self::table( 'votes' ) . ' v
                             INNER JOIN ' . self::table( 'results' ) . ' r ON r.id = v.result_id
                             INNER JOIN ' . self::table( 'tps' ) . ' t ON t.id = r.tps_id
                             WHERE t.area_id = %d AND r.status = %s',
                            $area_id,
                            'published'
                        )
                    ) as $vote
                ) {
                    $tps_id = (int) $vote->tps_id;
                    if ( isset( $results[ $tps_id ] ) ) {
                        $results[ $tps_id ]['votes'][ (int) $vote->candidate_id ] = (int) $vote->votes;
                    }
                }
            }

            $area_summary = array(
                'tps_total'             => 0,
                'tps_entered'           => 0,
                'tps_pending'           => 0,
                'dpt_total'             => 0,
                'dpt_entered'           => 0,
                'valid_votes'           => 0,
                'invalid_votes'         => 0,
                'total_votes'           => 0,
                'progress_percent'      => 0,
                'participation_percent' => 0,
            );

            $tps_out = array();

            foreach ( (array) $tps_rows as $tps ) {
                $tps_id = (int) $tps->id;
                $result = isset( $results[ $tps_id ] ) ? $results[ $tps_id ] : null;

                if ( $result ) {
                    $valid = 0;
                    foreach ( $result['votes'] as $votes ) {
                        $valid += (int) $votes;
                    }
                    $result['valid_votes'] = $valid;
                    $result['total_votes'] = $valid + (int) $result['invalid_votes'];
                }

                $tps_out[] = array(
                    'id'       => $tps_id,
                    'tps_code' => $tps->tps_code,
                    'dpt'      => (int) $tps->dpt,
                    'filled'   => null !== $result,
                    'result'   => $result,
                );

                $area_summary['tps_total']++;
                $area_summary['dpt_total'] += (int) $tps->dpt;

                if ( $result ) {
                    $area_summary['tps_entered']++;
                    $area_summary['dpt_entered'] += (int) $tps->dpt;
                    $area_summary['valid_votes'] += (int) $result['valid_votes'];
                    $area_summary['invalid_votes'] += (int) $result['invalid_votes'];
                    $area_summary['total_votes'] += (int) $result['total_votes'];
                }
            }

            $area_summary['tps_pending'] = max( 0, $area_summary['tps_total'] - $area_summary['tps_entered'] );
            $area_summary['progress_percent'] = $area_summary['tps_total'] > 0
                ? round( ( $area_summary['tps_entered'] / $area_summary['tps_total'] ) * 100, 1 )
                : 0;
            $area_summary['participation_percent'] = $area_summary['dpt_entered'] > 0
                ? round( ( $area_summary['total_votes'] / $area_summary['dpt_entered'] ) * 100, 2 )
                : 0;

            $candidates_out = array();
            foreach ( (array) $candidates as $candidate ) {
                $candidates_out[] = array(
                    'id'            => (int) $candidate->id,
                    'ballot_number' => (int) $candidate->ballot_number,
                    'name'          => $candidate->name,
                );
            }

            $areas_out[] = array(
                'area_id'      => $area_id,
                'kecamatan'    => $area->kecamatan,
                'desa'         => $area->desa,
                'label'        => 'Desa ' . $area->desa . ', Kec. ' . $area->kecamatan,
                'scope'        => $scope_type,
                'coordinator'  => ! empty( $area->coordinator ),
                'assigned_tps' => array_map( 'intval', $assigned_tps ),
                'candidates'   => $candidates_out,
                'summary'      => $area_summary,
                'tps'          => $tps_out,
            );

            $summary['areas']++;
            foreach ( array( 'tps_total', 'tps_entered', 'tps_pending', 'dpt_total', 'dpt_entered', 'valid_votes', 'invalid_votes', 'total_votes' ) as $key ) {
                $summary[ $key ] += $area_summary[ $key ];
            }
        }

        $summary['progress_percent'] = $summary['tps_total'] > 0
            ? round( ( $summary['tps_entered'] / $summary['tps_total'] ) * 100, 1 )
            : 0;
        $summary['participation_percent'] = $summary['dpt_entered'] > 0
            ? round( ( $summary['total_votes'] / $summary['dpt_entered'] ) * 100, 2 )
            : 0;

        return rest_ensure_response(
            array(
                'generated_at' => current_time( 'mysql' ),
                'user'         => array(
                    'id'   => $user_id,
                    'name' => $user->display_name,
                ),
                'summary'      => $summary,
                'areas'        => $areas_out,
            )
        );
    }

    public static function save_result( WP_REST_Request $request ) {
        global $wpdb;

        $tps_id = self::positive_id( $request->get_param( 'tps_id' ) );
        $invalid = self::nonnegative_integer( $request->get_param( 'invalid_votes' ) );
        $candidate_votes = $request->get_param( 'candidate_votes' );

        if ( ! $tps_id || false === $invalid || ! is_array( $candidate_votes ) || count( $candidate_votes ) > 200 ) {
            return self::response_error( 'wrpk_invalid_payload', 'Data TPS atau suara tidak valid.' );
        }

        $tps = $wpdb->get_row(
            $wpdb->prepare(
                'SELECT t.id, t.area_id, t.dpt FROM ' . self::table( 'tps' ) . ' t
                 INNER JOIN ' . self::table( 'areas' ) . ' a ON a.id = t.area_id
                 WHERE t.id = %d AND t.active = 1 AND a.active = 1',
                $tps_id
            )
        );

        if ( ! $tps ) {
            return self::response_error( 'wrpk_tps_not_found', 'TPS tidak ditemukan atau tidak aktif.', 404 );
        }

        if ( ! self::user_can_enter_tps( get_current_user_id(), $tps ) ) {
            return self::response_error( 'wrpk_tps_forbidden', 'Anda tidak ditugaskan pada TPS ini. Hubungi administrator untuk penugasan.', 403 );
        }

        $candidates = $wpdb->get_results(
            $wpdb->prepare(
                'SELECT id FROM ' . self::table( 'candidates' ) . ' WHERE area_id = %d AND active = 1 ORDER BY id',
                $tps->area_id
            )
        );

        if ( empty( $candidates ) ) {
            return self::response_error( 'wrpk_no_candidates', 'Belum ada calon aktif pada wilayah ini.', 409 );
        }

        $expected = array();
        foreach ( $candidates as $candidate ) {
            $expected[] = (int) $candidate->id;
        }

        $normalized = array();
        foreach ( $candidate_votes as $key => $value ) {
            $candidate_id = self::positive_id( (string) $key );
            $votes = self::nonnegative_integer( $value );
            if ( ! $candidate_id || false === $votes || isset( $normalized[ $candidate_id ] ) ) {
                return self::response_error( 'wrpk_invalid_votes', 'Nomor calon atau jumlah suara tidak valid.' );
            }
            $normalized[ $candidate_id ] = $votes;
        }

        $provided = array_keys( $normalized );
        sort( $provided, SORT_NUMERIC );
        sort( $expected, SORT_NUMERIC );
        if ( $provided !== $expected ) {
            return self::response_error( 'wrpk_candidate_mismatch', 'Masukkan suara untuk setiap calon aktif tepat satu kali.' );
        }

        $saved = self::persist_result( $tps, $invalid, $normalized, get_current_user_id(), 'manual' );

        if ( is_wp_error( $saved ) ) {
            return $saved;
        }

        $participation = (int) $tps->dpt > 0 ? round( ( $saved['total_votes'] / (int) $tps->dpt ) * 100, 2 ) : null;

        return new WP_REST_Response(
            array(
                'success' => true,
                'status' => 'published',
                'notice' => 'Hasil sementara; bukan penetapan atau hasil resmi yang disahkan penyelenggara pemilihan.',
                'summary' => array(
                    'valid_votes' => $saved['valid_votes'],
                    'invalid_votes' => $saved['invalid_votes'],
                    'total_votes' => $saved['total_votes'],
                    'dpt' => (int) $tps->dpt,
                    'participation_percent' => $participation,
                ),
                'result' => array(
                    'result_id'     => $saved['result_id'],
                    'tps_id'        => (int) $tps->id,
                    'invalid_votes' => $saved['invalid_votes'],
                    'valid_votes'   => $saved['valid_votes'],
                    'total_votes'   => $saved['total_votes'],
                    'created'       => $saved['created'],
                ),
            ),
            200
        );
    }

    /**
     * Menyimpan hasil satu TPS secara atomik beserta log audit.
     *
     * Dipakai oleh endpoint petugas (POST /results) dan oleh impor spreadsheet.
     *
     * @param object $tps        Baris TPS (id, area_id, dpt).
     * @param int    $invalid    Suara tidak sah.
     * @param array  $normalized Peta candidate_id => votes (lengkap).
     * @param int    $user_id    Pencatat; 0 untuk impor otomatis.
     * @param string $source     Sumber data untuk log audit.
     * @return array|WP_Error
     */
    private static function persist_result( $tps, $invalid, $normalized, $user_id, $source = 'manual' ) {
        global $wpdb;

        $valid_votes = 0;
        foreach ( $normalized as $votes ) {
            if ( $valid_votes > self::MAX_VOTE - $votes ) {
                return self::response_error( 'wrpk_vote_overflow', 'Jumlah suara melampaui batas yang diizinkan.' );
            }
            $valid_votes += $votes;
        }

        if ( $valid_votes > self::MAX_VOTE - $invalid ) {
            return self::response_error( 'wrpk_vote_overflow', 'Total suara melampaui batas yang diizinkan.' );
        }
        $total_votes = $valid_votes + $invalid;

        if ( (int) $tps->dpt > 0 && $total_votes > (int) $tps->dpt ) {
            return self::response_error( 'wrpk_exceeds_dpt', 'Total suara melebihi DPT pada TPS ini.' );
        }

        $tps_id       = (int) $tps->id;
        $result_table = self::table( 'results' );
        $votes_table  = self::table( 'votes' );
        $logs_table   = self::table( 'logs' );
        $now          = current_time( 'mysql' );
        $user_id      = (int) $user_id;

        // All reads used for audit and all writes must be inside one InnoDB transaction.
        if ( false === $wpdb->query( 'START TRANSACTION' ) ) {
            return self::response_error( 'wrpk_transaction_failed', 'Database tidak dapat memulai transaksi.', 500 );
        }

        $existing = $wpdb->get_row(
            $wpdb->prepare( 'SELECT * FROM ' . $result_table . ' WHERE tps_id = %d FOR UPDATE', $tps_id )
        );

        if ( $wpdb->last_error ) {
            $wpdb->query( 'ROLLBACK' );
            return self::response_error( 'wrpk_result_read_failed', 'Data hasil lama gagal dibaca.', 500 );
        }

        $old_data  = null;
        $result_id = 0;
        if ( $existing ) {
            $old_votes = $wpdb->get_results(
                $wpdb->prepare( 'SELECT candidate_id, votes FROM ' . $votes_table . ' WHERE result_id = %d ORDER BY candidate_id', $existing->id ),
                ARRAY_A
            );
            if ( $wpdb->last_error ) {
                $wpdb->query( 'ROLLBACK' );
                return self::response_error( 'wrpk_old_votes_read_failed', 'Data suara lama gagal dibaca.', 500 );
            }
            $old_data = wp_json_encode(
                array(
                    'result' => $existing,
                    'votes'  => $old_votes,
                )
            );
            $result_id = (int) $existing->id;
        }

        $result_data = array(
            'tps_id'        => $tps_id,
            'invalid_votes' => $invalid,
            'status'        => 'published',
            'entered_by'    => $user_id,
            'updated_at'    => $now,
        );

        if ( $existing ) {
            $write_result = $wpdb->update(
                $result_table,
                $result_data,
                array( 'id' => $result_id ),
                array( '%d', '%d', '%s', '%d', '%s' ),
                array( '%d' )
            );
            if ( false === $write_result ) {
                $wpdb->query( 'ROLLBACK' );
                return self::response_error( 'wrpk_result_write_failed', 'Hasil gagal diperbarui.', 500 );
            }
        } else {
            $result_data['created_at'] = $now;
            $write_result = $wpdb->insert(
                $result_table,
                $result_data,
                array( '%d', '%d', '%s', '%d', '%s', '%s' )
            );
            if ( false === $write_result ) {
                $wpdb->query( 'ROLLBACK' );
                return self::response_error( 'wrpk_result_write_failed', 'Hasil gagal disimpan.', 500 );
            }
            $result_id = (int) $wpdb->insert_id;
        }

        $delete_result = $wpdb->delete( $votes_table, array( 'result_id' => $result_id ), array( '%d' ) );
        if ( false === $delete_result ) {
            $wpdb->query( 'ROLLBACK' );
            return self::response_error( 'wrpk_votes_clear_failed', 'Data suara lama gagal diganti.', 500 );
        }

        foreach ( $normalized as $candidate_id => $votes ) {
            $inserted = $wpdb->insert(
                $votes_table,
                array(
                    'result_id'    => $result_id,
                    'candidate_id' => $candidate_id,
                    'votes'        => $votes,
                ),
                array( '%d', '%d', '%d' )
            );
            if ( false === $inserted ) {
                $wpdb->query( 'ROLLBACK' );
                return self::response_error( 'wrpk_vote_write_failed', 'Penyimpanan suara gagal; perubahan dibatalkan.', 500 );
            }
        }

        $new_data = wp_json_encode(
            array(
                'tps_id'          => $tps_id,
                'invalid_votes'   => $invalid,
                'candidate_votes' => $normalized,
                'valid_votes'     => $valid_votes,
                'total_votes'     => $total_votes,
                'status'          => 'published',
                'source'          => $source,
            )
        );

        $logged = $wpdb->insert(
            $logs_table,
            array(
                'result_id'  => $result_id,
                'user_id'    => $user_id,
                'action'     => $existing ? 'updated' : 'created',
                'old_data'   => $old_data,
                'new_data'   => $new_data,
                'created_at' => $now,
            ),
            array( '%d', '%d', '%s', '%s', '%s', '%s' )
        );

        if ( false === $logged ) {
            $wpdb->query( 'ROLLBACK' );
            return self::response_error( 'wrpk_log_write_failed', 'Log audit gagal disimpan; perubahan dibatalkan.', 500 );
        }

        if ( false === $wpdb->query( 'COMMIT' ) ) {
            $wpdb->query( 'ROLLBACK' );
            return self::response_error( 'wrpk_commit_failed', 'Transaksi database gagal diselesaikan. Periksa data sebelum mengulangi.', 500 );
        }

        delete_transient( self::CACHE_QC );

        return array(
            'result_id'     => $result_id,
            'valid_votes'   => $valid_votes,
            'invalid_votes' => $invalid,
            'total_votes'   => $total_votes,
            'created'       => ! $existing,
        );
    }

    public static function admin_menu() {
        add_menu_page(
            'Pilkades Mandiri',
            'Pilkades Mandiri',
            'manage_options',
            'wrpk-pilkades',
            array( __CLASS__, 'admin_page' ),
            'dashicons-chart-bar',
            58
        );

        add_submenu_page(
            'wrpk-pilkades',
            'Impor Spreadsheet',
            'Impor Spreadsheet',
            'manage_options',
            'wrpk-pilkades-sheet',
            array( __CLASS__, 'admin_sheet_page' )
        );
    }

    private static function admin_redirect( $message, $page = 'wrpk-pilkades', $is_error = false ) {
        delete_transient( self::CACHE_QC );

        $args = array(
            'page'     => $page,
            'wrpk_msg' => $message,
        );

        if ( $is_error ) {
            $args['wrpk_err'] = 1;
        }

        wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php' ) ) );
        exit;
    }

    private static function verify_admin_post( $nonce_action ) {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Anda tidak memiliki izin untuk melakukan tindakan ini.', 'wartaradar-pilkades' ), 403 );
        }
        check_admin_referer( $nonce_action );
    }

    /**
     * Resolusi wilayah dari form admin.
     *
     * Form baru mengirim pasangan kecamatan/desa dari daftar master. Bila
     * pasangan itu valid, area dibuat otomatis saat belum ada. Form lama yang
     * masih mengirim area_id tetap didukung sebagai cadangan.
     *
     * @return array array( area_id, error_message )
     */
    private static function area_from_request() {
        global $wpdb;

        $kecamatan = isset( $_POST['kecamatan'] ) ? sanitize_text_field( wp_unslash( $_POST['kecamatan'] ) ) : '';
        $desa      = isset( $_POST['desa'] ) ? sanitize_text_field( wp_unslash( $_POST['desa'] ) ) : '';
        $area_id   = self::positive_id( isset( $_POST['area_id'] ) ? wp_unslash( $_POST['area_id'] ) : null );

        if ( '' !== $kecamatan || '' !== $desa ) {
            if ( ! self::valid_wilayah( $kecamatan, $desa ) ) {
                return array( 0, 'Kecamatan atau desa tidak ada di daftar wilayah Kabupaten Subang.' );
            }

            $area_id = self::ensure_area( $kecamatan, $desa );

            if ( ! $area_id ) {
                return array( 0, 'Wilayah gagal disiapkan. Coba lagi atau periksa izin basis data.' );
            }

            return array( $area_id, '' );
        }

        if ( ! $area_id ) {
            return array( 0, 'Pilih kecamatan dan desa terlebih dahulu.' );
        }

        $active = $wpdb->get_var(
            $wpdb->prepare( 'SELECT id FROM ' . self::table( 'areas' ) . ' WHERE id = %d AND active = 1', $area_id )
        );

        if ( ! $active ) {
            return array( 0, 'Wilayah tidak ditemukan atau tidak aktif.' );
        }

        return array( (int) $area_id, '' );
    }

    public static function handle_add_area() {
        self::verify_admin_post( 'wrpk_add_area' );
        global $wpdb;

        $kecamatan = isset( $_POST['kecamatan'] ) ? sanitize_text_field( wp_unslash( $_POST['kecamatan'] ) ) : '';
        $desa      = isset( $_POST['desa'] ) ? sanitize_text_field( wp_unslash( $_POST['desa'] ) ) : '';

        if ( ! self::valid_wilayah( $kecamatan, $desa ) ) {
            self::admin_redirect( 'Kecamatan atau desa tidak ada di daftar wilayah Kabupaten Subang.', 'wrpk-pilkades', true );
        }

        $existing = $wpdb->get_row(
            $wpdb->prepare(
                'SELECT id, active FROM ' . self::table( 'areas' ) . ' WHERE kecamatan = %s AND desa = %s',
                $kecamatan,
                $desa
            )
        );

        if ( $existing && (int) $existing->active === 1 ) {
            self::admin_redirect( 'Wilayah tersebut sudah terdaftar.', 'wrpk-pilkades', true );
        }

        $area_id = self::ensure_area( $kecamatan, $desa );

        if ( ! $area_id ) {
            self::admin_redirect( 'Wilayah gagal ditambahkan. Coba lagi.', 'wrpk-pilkades', true );
        }

        self::admin_redirect( $existing ? 'Wilayah berhasil diaktifkan kembali.' : 'Wilayah berhasil ditambahkan.' );
    }

    public static function handle_add_candidate() {
        self::verify_admin_post( 'wrpk_add_candidate' );
        global $wpdb;

        list( $area_id, $area_error ) = self::area_from_request();

        $ballot = self::nonnegative_integer( isset( $_POST['ballot_number'] ) ? wp_unslash( $_POST['ballot_number'] ) : null, 65535 );
        $name   = isset( $_POST['candidate_name'] ) ? sanitize_text_field( wp_unslash( $_POST['candidate_name'] ) ) : '';

        if ( ! $area_id || false === $ballot || 0 === $ballot || '' === $name || mb_strlen( $name ) > 150 ) {
            self::admin_redirect( $area_error ? $area_error : 'Wilayah, nomor urut, atau nama calon tidak valid.', 'wrpk-pilkades', true );
        }

        $inserted = $wpdb->insert(
            self::table( 'candidates' ),
            array(
                'area_id' => $area_id,
                'ballot_number' => $ballot,
                'name' => $name,
                'active' => 1,
                'created_at' => current_time( 'mysql' ),
            ),
            array( '%d', '%d', '%s', '%d', '%s' )
        );

        self::admin_redirect( false === $inserted ? 'Calon gagal ditambahkan. Periksa duplikasi nomor urut.' : 'Calon berhasil ditambahkan.', 'wrpk-pilkades', false === $inserted );
    }

    public static function handle_add_tps() {
        self::verify_admin_post( 'wrpk_add_tps' );
        global $wpdb;

        list( $area_id, $area_error ) = self::area_from_request();

        $code = isset( $_POST['tps_code'] ) ? sanitize_text_field( wp_unslash( $_POST['tps_code'] ) ) : '';
        $dpt  = self::nonnegative_integer( isset( $_POST['dpt'] ) ? wp_unslash( $_POST['dpt'] ) : null, self::MAX_VOTE );

        if ( ! $area_id || '' === $code || mb_strlen( $code ) > 32 || false === $dpt ) {
            self::admin_redirect( $area_error ? $area_error : 'Wilayah, kode TPS, atau DPT tidak valid.', 'wrpk-pilkades', true );
        }

        $inserted = $wpdb->insert(
            self::table( 'tps' ),
            array(
                'area_id' => $area_id,
                'tps_code' => $code,
                'dpt' => $dpt,
                'active' => 1,
                'created_at' => current_time( 'mysql' ),
            ),
            array( '%d', '%s', '%d', '%d', '%s' )
        );

        self::admin_redirect( false === $inserted ? 'TPS gagal ditambahkan. Periksa duplikasi kode TPS pada desa tersebut.' : 'TPS berhasil ditambahkan.', 'wrpk-pilkades', false === $inserted );
    }

    public static function handle_approve_user() {
        self::verify_admin_post( 'wrpk_approve_user' );
        global $wpdb;

        $user_id     = self::positive_id( isset( $_POST['user_id'] ) ? wp_unslash( $_POST['user_id'] ) : null );
        $assign_type = isset( $_POST['assign_type'] ) ? sanitize_key( wp_unslash( $_POST['assign_type'] ) ) : 'recorder';
        $kecamatan   = isset( $_POST['kecamatan'] ) ? sanitize_text_field( wp_unslash( $_POST['kecamatan'] ) ) : '';
        $area_id     = self::positive_id( isset( $_POST['area_id'] ) ? wp_unslash( $_POST['area_id'] ) : null );
        $tps_id      = self::nonnegative_integer( isset( $_POST['tps_id'] ) ? wp_unslash( $_POST['tps_id'] ) : '0', self::MAX_VOTE );

        $user = $user_id ? get_user_by( 'id', $user_id ) : false;

        if ( ! $user || ! in_array( self::ROLE_PENDING, (array) $user->roles, true ) ) {
            self::admin_redirect( 'Pendaftar tidak valid atau sudah diproses.', 'wrpk-pilkades', true );
        }

        if ( 'coordinator' === $assign_type ) {
            if ( ! in_array( $kecamatan, self::kecamatan_names(), true ) ) {
                self::admin_redirect( 'Kecamatan yang dipilih tidak ada di daftar wilayah Kabupaten Subang.', 'wrpk-pilkades', true );
            }

            $wpdb->query( 'START TRANSACTION' );

            $assigned = $wpdb->insert(
                self::table( 'coordinator_assignments' ),
                array(
                    'user_id'     => $user_id,
                    'kecamatan'   => $kecamatan,
                    'created_at'  => current_time( 'mysql' ),
                ),
                array( '%d', '%s', '%s' )
            );

            if ( false === $assigned ) {
                $wpdb->query( 'ROLLBACK' );
                self::admin_redirect( 'Penugasan koordinator gagal disimpan. Periksa apakah kecamatan tersebut sudah ditugaskan ke akun ini.', 'wrpk-pilkades', true );
            }

            $coordinator_id = (int) $wpdb->insert_id;

            if ( false === $wpdb->query( 'COMMIT' ) ) {
                $wpdb->query( 'ROLLBACK' );
                self::admin_redirect( 'Transaksi penugasan koordinator gagal diselesaikan.', 'wrpk-pilkades', true );
            }

            $role = self::sync_user_role( $user_id );

            if ( self::ROLE_COORDINATOR !== $role ) {
                $wpdb->delete( self::table( 'coordinator_assignments' ), array( 'id' => $coordinator_id ), array( '%d' ) );
                self::sync_user_role( $user_id );
                self::admin_redirect( 'Peran koordinator gagal diberikan; penugasan dibatalkan.', 'wrpk-pilkades', true );
            }

            self::admin_redirect( 'Koordinator disetujui untuk Kecamatan ' . $kecamatan . '.' );
        }

        $area = $area_id ? $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . self::table( 'areas' ) . ' WHERE id = %d AND active = 1', $area_id ) ) : null;

        if ( ! $area || false === $tps_id ) {
            self::admin_redirect( 'Wilayah atau TPS tidak valid.', 'wrpk-pilkades', true );
        }

        // TPS harus benar-benar berada di desa yang dipilih dan masih aktif.
        if ( $tps_id > 0 ) {
            $valid_tps = $wpdb->get_var(
                $wpdb->prepare(
                    'SELECT id FROM ' . self::table( 'tps' ) . ' WHERE id = %d AND area_id = %d AND active = 1',
                    $tps_id,
                    $area_id
                )
            );

            if ( ! $valid_tps ) {
                self::admin_redirect( 'TPS yang dipilih tidak berada di desa tersebut atau sudah tidak aktif.', 'wrpk-pilkades', true );
            }
        }

        // Persist the assignment first. Do not grant the recorder role if this fails.
        $wpdb->query( 'START TRANSACTION' );
        $assigned = $wpdb->insert(
            self::table( 'assignments' ),
            array(
                'user_id' => $user_id,
                'area_id' => $area_id,
                'tps_id' => $tps_id,
                'created_at' => current_time( 'mysql' ),
            ),
            array( '%d', '%d', '%d', '%s' )
        );

        if ( false === $assigned ) {
            $wpdb->query( 'ROLLBACK' );
            self::admin_redirect( 'Penugasan gagal disimpan. Periksa apakah penugasan yang sama sudah ada.', 'wrpk-pilkades', true );
        }

        $user->set_role( self::ROLE_RECORDER );
        $fresh_user = get_user_by( 'id', $user_id );

        if ( ! $fresh_user || ! in_array( self::ROLE_RECORDER, (array) $fresh_user->roles, true ) ) {
            $wpdb->query( 'ROLLBACK' );
            self::admin_redirect( 'Peran petugas gagal diberikan; penugasan dibatalkan.', 'wrpk-pilkades', true );
        }

        update_user_meta( $user_id, '_wrpk_application_status', 'approved' );

        if ( false === $wpdb->query( 'COMMIT' ) ) {
            $wpdb->query( 'ROLLBACK' );
            $fresh_user->set_role( self::ROLE_PENDING );
            update_user_meta( $user_id, '_wrpk_application_status', 'pending' );
            self::admin_redirect( 'Transaksi penugasan gagal diselesaikan; peran petugas dikembalikan.', 'wrpk-pilkades', true );
        }

        self::admin_redirect( 'Petugas disetujui dan ditugaskan ke ' . ( $tps_id > 0 ? 'TPS yang dipilih.' : 'seluruh TPS di desa tersebut.' ) );
    }

    /**
     * Tambah penugasan (desa/TPS) untuk petugas yang sudah disetujui.
     * Penugasan lama tidak diubah; gunakan formulir hapus untuk mencabutnya.
     */
    public static function handle_add_assignment() {
        self::verify_admin_post( 'wrpk_add_assignment' );
        global $wpdb;

        $user_id = self::positive_id( isset( $_POST['user_id'] ) ? wp_unslash( $_POST['user_id'] ) : null );
        $area_id = self::positive_id( isset( $_POST['area_id'] ) ? wp_unslash( $_POST['area_id'] ) : null );
        $tps_id  = self::nonnegative_integer( isset( $_POST['tps_id'] ) ? wp_unslash( $_POST['tps_id'] ) : '0', self::MAX_VOTE );

        $user = $user_id ? get_user_by( 'id', $user_id ) : false;
        $area = $area_id ? $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . self::table( 'areas' ) . ' WHERE id = %d AND active = 1', $area_id ) ) : null;

        if ( ! $user || ! $area || false === $tps_id ) {
            self::admin_redirect( 'Petugas, wilayah, atau TPS tidak valid.', 'wrpk-pilkades', true );
        }

        $roles = (array) $user->roles;
        if ( ! in_array( self::ROLE_RECORDER, $roles, true ) && ! user_can( $user, self::CAP_ENTER ) ) {
            self::admin_redirect( 'Akun ini belum berperan sebagai petugas pencatat.', 'wrpk-pilkades', true );
        }

        if ( $tps_id > 0 ) {
            $valid_tps = $wpdb->get_var(
                $wpdb->prepare(
                    'SELECT id FROM ' . self::table( 'tps' ) . ' WHERE id = %d AND area_id = %d AND active = 1',
                    $tps_id,
                    $area_id
                )
            );

            if ( ! $valid_tps ) {
                self::admin_redirect( 'TPS yang dipilih tidak berada di desa tersebut atau sudah tidak aktif.', 'wrpk-pilkades', true );
            }

            $area_wide = $wpdb->get_var(
                $wpdb->prepare(
                    'SELECT id FROM ' . self::table( 'assignments' ) . ' WHERE user_id = %d AND area_id = %d AND tps_id = 0',
                    $user_id,
                    $area_id
                )
            );

            if ( $area_wide ) {
                self::admin_redirect( 'Petugas ini sudah ditugaskan untuk seluruh TPS di desa tersebut. Hapus penugasan itu terlebih dahulu.', 'wrpk-pilkades', true );
            }
        } else {
            $existing = $wpdb->get_var(
                $wpdb->prepare(
                    'SELECT id FROM ' . self::table( 'assignments' ) . ' WHERE user_id = %d AND area_id = %d LIMIT 1',
                    $user_id,
                    $area_id
                )
            );

            if ( $existing ) {
                self::admin_redirect( 'Petugas ini sudah memiliki penugasan di desa tersebut. Hapus penugasan lama terlebih dahulu.', 'wrpk-pilkades', true );
            }
        }

        $inserted = $wpdb->insert(
            self::table( 'assignments' ),
            array(
                'user_id' => $user_id,
                'area_id' => $area_id,
                'tps_id' => $tps_id,
                'created_at' => current_time( 'mysql' ),
            ),
            array( '%d', '%d', '%d', '%s' )
        );

        if ( false === $inserted ) {
            self::admin_redirect( 'Penugasan gagal disimpan. Periksa apakah penugasan yang sama sudah ada.', 'wrpk-pilkades', true );
        }

        self::sync_user_role( $user_id );

        self::admin_redirect( 'Penugasan baru berhasil ditambahkan.' );
    }

    /**
     * Cabut satu penugasan. Bila petugas tidak lagi punya penugasan,
     * perannya dikembalikan ke wrpk_pending agar peran dan penugasan sinkron.
     */
    public static function handle_remove_assignment() {
        self::verify_admin_post( 'wrpk_remove_assignment' );
        global $wpdb;

        $assignment_id = self::positive_id( isset( $_POST['assignment_id'] ) ? wp_unslash( $_POST['assignment_id'] ) : null );

        if ( ! $assignment_id ) {
            self::admin_redirect( 'Penugasan tidak valid.', 'wrpk-pilkades', true );
        }

        $assignment = $wpdb->get_row(
            $wpdb->prepare(
                'SELECT id, user_id, area_id, tps_id FROM ' . self::table( 'assignments' ) . ' WHERE id = %d',
                $assignment_id
            )
        );

        if ( ! $assignment ) {
            self::admin_redirect( 'Penugasan tidak ditemukan atau sudah dihapus.', 'wrpk-pilkades', true );
        }

        $deleted = $wpdb->delete( self::table( 'assignments' ), array( 'id' => $assignment_id ), array( '%d' ) );

        if ( false === $deleted ) {
            self::admin_redirect( 'Penugasan gagal dihapus.', 'wrpk-pilkades', true );
        }

        $user_id = (int) $assignment->user_id;
        $before  = (string) self::current_managed_role( $user_id );
        $after   = self::sync_user_role( $user_id );
        $reset_role = ( self::ROLE_PENDING === $after && self::ROLE_PENDING !== $before );

        self::admin_redirect(
            'Penugasan berhasil dihapus.' .
            ( $reset_role ? ' Petugas tidak lagi memiliki penugasan, sehingga perannya dikembalikan ke pendaftar (menunggu persetujuan ulang).' : '' )
        );
    }

    /**
     * Peran plugin yang sedang dipegang pengguna (string kosong bila akun
     * tidak dikelola plugin, misalnya administrator).
     *
     * @param int $user_id ID pengguna.
     * @return string
     */
    private static function current_managed_role( $user_id ) {
        $user = get_user_by( 'id', $user_id );

        if ( ! $user ) {
            return '';
        }

        foreach ( array( self::ROLE_COORDINATOR, self::ROLE_RECORDER, self::ROLE_PENDING ) as $role ) {
            if ( in_array( $role, (array) $user->roles, true ) ) {
                return $role;
            }
        }

        return '';
    }

    /**
     * Tambahkan penugasan koordinator kecamatan.
     */
    public static function handle_add_coordinator() {
        self::verify_admin_post( 'wrpk_add_coordinator' );
        global $wpdb;

        $user_id   = self::positive_id( isset( $_POST['user_id'] ) ? wp_unslash( $_POST['user_id'] ) : null );
        $kecamatan = isset( $_POST['kecamatan'] ) ? sanitize_text_field( wp_unslash( $_POST['kecamatan'] ) ) : '';

        $user = $user_id ? get_user_by( 'id', $user_id ) : false;

        if ( ! $user || ! in_array( $kecamatan, self::kecamatan_names(), true ) ) {
            self::admin_redirect( 'Akun atau kecamatan tidak valid.', 'wrpk-pilkades', true );
        }

        $inserted = $wpdb->insert(
            self::table( 'coordinator_assignments' ),
            array(
                'user_id'    => $user_id,
                'kecamatan'  => $kecamatan,
                'created_at' => current_time( 'mysql' ),
            ),
            array( '%d', '%s', '%s' )
        );

        if ( false === $inserted ) {
            self::admin_redirect( 'Penugasan koordinator gagal disimpan. Periksa apakah kecamatan tersebut sudah ditugaskan ke akun ini.', 'wrpk-pilkades', true );
        }

        self::sync_user_role( $user_id );

        self::admin_redirect( 'Penugasan koordinator untuk Kecamatan ' . $kecamatan . ' berhasil ditambahkan.' );
    }

    /**
     * Cabut satu penugasan koordinator kecamatan.
     */
    public static function handle_remove_coordinator() {
        self::verify_admin_post( 'wrpk_remove_coordinator' );
        global $wpdb;

        $assignment_id = self::positive_id( isset( $_POST['coordinator_id'] ) ? wp_unslash( $_POST['coordinator_id'] ) : null );

        if ( ! $assignment_id ) {
            self::admin_redirect( 'Penugasan koordinator tidak valid.', 'wrpk-pilkades', true );
        }

        $assignment = $wpdb->get_row(
            $wpdb->prepare(
                'SELECT id, user_id, kecamatan FROM ' . self::table( 'coordinator_assignments' ) . ' WHERE id = %d',
                $assignment_id
            )
        );

        if ( ! $assignment ) {
            self::admin_redirect( 'Penugasan koordinator tidak ditemukan atau sudah dihapus.', 'wrpk-pilkades', true );
        }

        if ( false === $wpdb->delete( self::table( 'coordinator_assignments' ), array( 'id' => $assignment_id ), array( '%d' ) ) ) {
            self::admin_redirect( 'Penugasan koordinator gagal dihapus.', 'wrpk-pilkades', true );
        }

        $before = (string) self::current_managed_role( (int) $assignment->user_id );
        $after  = self::sync_user_role( (int) $assignment->user_id );

        self::admin_redirect(
            'Penugasan koordinator berhasil dihapus.' .
            ( self::ROLE_PENDING === $after && self::ROLE_PENDING !== $before
                ? ' Akun tidak lagi memiliki penugasan, sehingga perannya dikembalikan ke pendaftar.'
                : '' )
        );
    }

    /* ---------------------------------------------------------------------
     * Impor spreadsheet (alternatif petugas pencatat TPS)
     * ------------------------------------------------------------------ */

    /**
     * Sinkron otomatis ringan saat endpoint quick count diakses.
     * Dibatasi satu kali per 60 detik agar tidak membebani hosting.
     */
    public static function maybe_auto_sync_sheet() {
        if ( '1' !== (string) get_option( self::OPTION_SHEET_AUTO, '0' ) ) {
            return;
        }

        $url = trim( (string) get_option( self::OPTION_SHEET_URL, '' ) );
        if ( '' === $url ) {
            return;
        }

        $lock = (int) get_option( self::OPTION_SHEET_LOCK, 0 );
        if ( $lock > time() ) {
            return;
        }

        update_option( self::OPTION_SHEET_LOCK, time() + 60, false );
        self::sync_sheet_from_url( $url, 'auto' );
    }

    /**
     * Sinkronisasi terjadwal lewat WP-Cron (setiap 5 menit).
     */
    public static function cron_sync_sheet() {
        if ( '1' !== (string) get_option( self::OPTION_SHEET_AUTO, '0' ) ) {
            return;
        }

        $url = trim( (string) get_option( self::OPTION_SHEET_URL, '' ) );
        if ( '' === $url ) {
            return;
        }

        $lock = (int) get_option( self::OPTION_SHEET_LOCK, 0 );
        if ( $lock > time() ) {
            return;
        }

        update_option( self::OPTION_SHEET_LOCK, time() + 60, false );
        self::sync_sheet_from_url( $url, 'cron' );
    }

    /**
     * Ubah link Google Sheets biasa menjadi URL ekspor CSV.
     *
     * @param string $url URL yang ditempel administrator.
     * @return string URL CSV yang aman, atau string kosong.
     */
    private static function normalize_sheet_url( $url ) {
        $url = trim( (string) $url );

        if ( '' === $url || ! preg_match( '#^https?://#i', $url ) ) {
            return '';
        }

        if ( preg_match( '#^https?://docs\.google\.com/spreadsheets/d/([A-Za-z0-9_-]+)#i', $url, $matches ) ) {
            $gid = '0';
            if ( preg_match( '/[?&#]gid=([0-9]+)/', $url, $gid_match ) ) {
                $gid = $gid_match[1];
            }

            if ( preg_match( '#/pub(?:html)?#i', $url ) ) {
                return 'https://docs.google.com/spreadsheets/d/' . $matches[1] . '/pub?output=csv&gid=' . $gid;
            }

            return 'https://docs.google.com/spreadsheets/d/' . $matches[1] . '/export?format=csv&gid=' . $gid;
        }

        $safe = esc_url_raw( $url, array( 'http', 'https' ) );
        return $safe ? $safe : '';
    }

    /**
     * Unduh CSV dari URL lalu impor.
     *
     * @param string $url    URL spreadsheet.
     * @param string $source auto|cron|manual.
     * @return array|WP_Error
     */
    private static function sync_sheet_from_url( $url, $source = 'manual' ) {
        $url = self::normalize_sheet_url( $url );

        if ( '' === $url ) {
            $error = new WP_Error( 'wrpk_sheet_url', 'Link spreadsheet tidak valid. Gunakan URL http/https atau link Google Sheets.' );
            self::record_sheet_status( false, $error->get_error_message(), array() );
            return $error;
        }

        $response = wp_safe_remote_get(
            $url,
            array(
                'timeout'             => 20,
                'redirection'         => 3,
                'limit_response_size' => self::SHEET_MAX_BYTES,
                'user-agent'          => 'WartaRadar-Pilkades/' . self::VERSION . '; ' . home_url( '/' ),
            )
        );

        if ( is_wp_error( $response ) ) {
            $error = new WP_Error( 'wrpk_sheet_fetch', 'Gagal mengunduh spreadsheet: ' . $response->get_error_message() );
            self::record_sheet_status( false, $error->get_error_message(), array() );
            return $error;
        }

        $code = (int) wp_remote_retrieve_response_code( $response );
        if ( $code < 200 || $code >= 300 ) {
            $error = new WP_Error( 'wrpk_sheet_http', 'Spreadsheet menolak diunduh (HTTP ' . $code . '). Pastikan sheet dibagikan untuk publik atau dipublikasikan ke web.' );
            self::record_sheet_status( false, $error->get_error_message(), array() );
            return $error;
        }

        $body = wp_remote_retrieve_body( $response );

        if ( '' === trim( (string) $body ) ) {
            $error = new WP_Error( 'wrpk_sheet_empty', 'Spreadsheet kosong atau tidak dapat dibaca sebagai CSV.' );
            self::record_sheet_status( false, $error->get_error_message(), array() );
            return $error;
        }

        return self::run_import( $body, $source );
    }

    /**
     * Jalankan impor dan simpan status terakhir.
     *
     * @param string $csv    Isi CSV.
     * @param string $source auto|cron|manual|upload.
     * @return array|WP_Error
     */
    private static function run_import( $csv, $source ) {
        $result = self::import_csv( $csv, $source );

        if ( is_wp_error( $result ) ) {
            self::record_sheet_status( false, $result->get_error_message(), array() );
            return $result;
        }

        self::record_sheet_status( ! empty( $result['error_count'] ) ? false : true, self::sheet_result_message( $result ), $result );
        return $result;
    }

    private static function sheet_result_message( $stats ) {
        return sprintf(
            'Impor selesai: %1$d baris diproses, %2$d hasil baru, %3$d hasil diperbarui, %4$d TPS dibuat, %5$d error.',
            isset( $stats['rows'] ) ? (int) $stats['rows'] : 0,
            isset( $stats['imported'] ) ? (int) $stats['imported'] : 0,
            isset( $stats['updated'] ) ? (int) $stats['updated'] : 0,
            isset( $stats['tps_created'] ) ? (int) $stats['tps_created'] : 0,
            isset( $stats['error_count'] ) ? (int) $stats['error_count'] : 0
        );
    }

    private static function record_sheet_status( $ok, $message, $stats ) {
        update_option(
            self::OPTION_SHEET_LAST,
            array(
                'time'    => current_time( 'mysql' ),
                'ts'      => time(),
                'ok'      => (bool) $ok,
                'message' => (string) $message,
                'stats'   => is_array( $stats ) ? $stats : array(),
            ),
            false
        );
    }

    private static function area_key( $kecamatan, $desa ) {
        $normalize = static function ( $value ) {
            $value = trim( (string) $value );
            $value = preg_replace( '/\s+/u', ' ', $value );
            return function_exists( 'mb_strtolower' ) ? mb_strtolower( $value, 'UTF-8' ) : strtolower( $value );
        };

        return $normalize( $kecamatan ) . '|' . $normalize( $desa );
    }

    /**
     * Pecah CSV menjadi header dan baris data.
     *
     * @param string $csv Isi CSV.
     * @return array|WP_Error array( header names, rows ).
     */
    private static function parse_csv( $csv ) {
        $csv = preg_replace( '/^\xEF\xBB\xBF/', '', (string) $csv );

        $handle = fopen( 'php://temp', 'r+' );
        if ( false === $handle ) {
            return new WP_Error( 'wrpk_csv_temp', 'CSV tidak dapat dibaca pada server ini.' );
        }

        fwrite( $handle, $csv );
        rewind( $handle );

        $first = fgets( $handle );
        rewind( $handle );

        $delimiter = ',';
        if ( false !== $first && substr_count( $first, ';' ) > substr_count( $first, ',' ) ) {
            $delimiter = ';';
        }

        $header = null;
        $rows   = array();

        while ( false !== ( $row = fgetcsv( $handle, 0, $delimiter, '"', '\\' ) ) ) {
            if ( 1 === count( $row ) && ( null === $row[0] || '' === trim( (string) $row[0] ) ) ) {
                continue;
            }

            if ( null === $header ) {
                $header = self::normalize_header( $row );
                continue;
            }

            $rows[] = $row;
        }

        fclose( $handle );

        if ( null === $header ) {
            return new WP_Error( 'wrpk_csv_empty', 'CSV tidak memiliki baris header.' );
        }

        return array( $header, $rows );
    }

    private static function normalize_header( $row ) {
        $names = array();

        foreach ( (array) $row as $cell ) {
            $name = trim( (string) $cell );
            $name = preg_replace( '/^\xEF\xBB\xBF/', '', $name );
            $name = function_exists( 'mb_strtolower' ) ? mb_strtolower( $name, 'UTF-8' ) : strtolower( $name );
            $name = preg_replace( '/[\s\-]+/u', '_', $name );
            $name = trim( preg_replace( '/_+/', '_', $name ), '_' );

            if ( 'kec' === $name ) {
                $name = 'kecamatan';
            } elseif ( 'kelurahan' === $name ) {
                $name = 'desa';
            } elseif ( 'kode' === $name || 'tps' === $name || 'tps_code' === $name || 'kodetps' === $name ) {
                $name = 'kode_tps';
            } elseif ( 'invalid' === $name || 'suara_tidak_sah' === $name || 'tidak_sah_suara' === $name || 'suaratidaksah' === $name ) {
                $name = 'tidak_sah';
            } elseif ( 'jumlah_dpt' === $name || 'total_dpt' === $name ) {
                $name = 'dpt';
            } elseif ( preg_match( '/^(?:suara|calon|paslon)_?([0-9]{1,5})$/', $name, $match ) ) {
                $name = 'suara_' . (int) $match[1];
            }

            $names[] = $name;
        }

        return $names;
    }

    /**
     * Impor CSV lebar:
     * kecamatan, desa, kode_tps, dpt, tidak_sah, suara_1 .. suara_N.
     *
     * Tidak membuat wilayah atau calon baru. TPS baru pada wilayah yang sudah
     * ada boleh dibuat bila kolom DPT terisi.
     *
     * @param string $csv    Isi CSV.
     * @param string $source auto|cron|manual|upload.
     * @return array|WP_Error
     */
    private static function import_csv( $csv, $source = 'manual' ) {
        global $wpdb;

        if ( function_exists( 'set_time_limit' ) ) {
            @set_time_limit( 120 );
        }

        $parsed = self::parse_csv( $csv );

        if ( is_wp_error( $parsed ) ) {
            return $parsed;
        }

        list( $header, $rows ) = $parsed;

        $index = array();
        foreach ( (array) $header as $position => $name ) {
            if ( '' !== $name ) {
                $index[ $name ] = $position;
            }
        }

        $required = array(
            'kecamatan' => 'kecamatan',
            'desa'      => 'desa',
            'kode_tps'  => 'kode TPS',
            'tidak_sah' => 'tidak sah',
        );

        foreach ( $required as $key => $label ) {
            if ( ! isset( $index[ $key ] ) ) {
                return new WP_Error(
                    'wrpk_csv_header',
                    'Kolom "' . $label . '" tidak ditemukan. Header wajib: kecamatan, desa, kode_tps, dpt, tidak_sah, suara_1, suara_2, ...'
                );
            }
        }

        $suara_columns = array();
        foreach ( $index as $name => $position ) {
            if ( preg_match( '/^suara_([0-9]{1,5})$/', $name, $match ) ) {
                $ballot = (int) $match[1];
                if ( $ballot > 0 ) {
                    $suara_columns[ $ballot ] = $position;
                }
            }
        }

        if ( empty( $suara_columns ) ) {
            return new WP_Error( 'wrpk_csv_header', 'Minimal satu kolom suara (suara_1, suara_2, …) harus ada pada header CSV.' );
        }

        if ( count( $rows ) > self::SHEET_MAX_ROWS ) {
            return new WP_Error(
                'wrpk_csv_too_many',
                'CSV berisi ' . count( $rows ) . ' baris; batas impor adalah ' . self::SHEET_MAX_ROWS . ' baris per proses.'
            );
        }

        $area_rows = $wpdb->get_results(
            'SELECT id, kecamatan, desa FROM ' . self::table( 'areas' ) . ' WHERE active = 1'
        );

        $areas = array();
        foreach ( (array) $area_rows as $area ) {
            $areas[ self::area_key( $area->kecamatan, $area->desa ) ] = array(
                'id'        => (int) $area->id,
                'kecamatan' => $area->kecamatan,
                'desa'      => $area->desa,
            );
        }

        $candidates = array();
        foreach (
            $wpdb->get_results(
                'SELECT id, area_id, ballot_number FROM ' . self::table( 'candidates' ) . ' WHERE active = 1 ORDER BY ballot_number'
            ) as $candidate
        ) {
            $candidates[ (int) $candidate->area_id ][ (int) $candidate->ballot_number ] = (int) $candidate->id;
        }

        $tps_cache = array();
        foreach (
            $wpdb->get_results(
                'SELECT t.id, t.area_id, t.tps_code, t.dpt
                 FROM ' . self::table( 'tps' ) . ' t
                 INNER JOIN ' . self::table( 'areas' ) . ' a ON a.id = t.area_id AND a.active = 1
                 WHERE t.active = 1'
            ) as $tps
        ) {
            $tps_cache[ (int) $tps->area_id . '|' . strtolower( preg_replace( '/\s+/', ' ', trim( $tps->tps_code ) ) ) ] = array(
                'id'       => (int) $tps->id,
                'area_id'  => (int) $tps->area_id,
                'tps_code' => $tps->tps_code,
                'dpt'      => (int) $tps->dpt,
            );
        }

        $stats = array(
            'source'       => $source,
            'rows'         => 0,
            'imported'     => 0,
            'updated'      => 0,
            'skipped'      => 0,
            'tps_created'  => 0,
            'error_count'  => 0,
            'errors'       => array(),
        );

        foreach ( $rows as $offset => $row ) {
            $line = $offset + 2;

            $nonempty = false;
            foreach ( (array) $row as $cell ) {
                if ( '' !== trim( (string) $cell ) ) {
                    $nonempty = true;
                    break;
                }
            }

            if ( ! $nonempty ) {
                $stats['skipped']++;
                continue;
            }

            $stats['rows']++;

            $get = static function ( $position ) use ( $row ) {
                return isset( $row[ $position ] ) ? trim( (string) $row[ $position ] ) : '';
            };

            $kecamatan = sanitize_text_field( $get( $index['kecamatan'] ) );
            $desa      = sanitize_text_field( $get( $index['desa'] ) );
            $tps_code  = sanitize_text_field( $get( $index['kode_tps'] ) );

            if ( '' === $kecamatan || '' === $desa || '' === $tps_code ) {
                self::add_import_error( $stats, $line, 'Kecamatan, desa, dan kode TPS wajib diisi.' );
                continue;
            }

            $code_length = function_exists( 'mb_strlen' ) ? mb_strlen( $tps_code, 'UTF-8' ) : strlen( $tps_code );
            if ( $code_length > 32 ) {
                self::add_import_error( $stats, $line, 'Kode TPS maksimal 32 karakter (saat ini ' . $code_length . ').' );
                continue;
            }

            $area_key = self::area_key( $kecamatan, $desa );
            if ( ! isset( $areas[ $area_key ] ) ) {
                self::add_import_error( $stats, $line, 'Wilayah "Kec. ' . $kecamatan . ' — Desa ' . $desa . '" belum terdaftar. Impor tidak membuat wilayah baru.' );
                continue;
            }

            $area_id = (int) $areas[ $area_key ]['id'];

            if ( empty( $candidates[ $area_id ] ) ) {
                self::add_import_error( $stats, $line, 'Belum ada calon aktif pada wilayah "Desa ' . $desa . '".' );
                continue;
            }

            $missing_columns = array();
            foreach ( array_keys( $candidates[ $area_id ] ) as $ballot ) {
                if ( ! isset( $suara_columns[ $ballot ] ) ) {
                    $missing_columns[] = 'suara_' . $ballot;
                }
            }

            if ( ! empty( $missing_columns ) ) {
                self::add_import_error( $stats, $line, 'Header CSV tidak memiliki kolom ' . implode( ', ', $missing_columns ) . ' yang dibutuhkan calon pada desa ini.' );
                continue;
            }

            // Baris dengan seluruh kolom suara kosong dianggap belum diisi.
            $has_any_vote = '' !== $get( $index['tidak_sah'] );
            foreach ( $suara_columns as $position ) {
                if ( '' !== $get( $position ) ) {
                    $has_any_vote = true;
                    break;
                }
            }

            if ( ! $has_any_vote ) {
                $stats['skipped']++;
                continue;
            }

            $invalid_raw = $get( $index['tidak_sah'] );
            $invalid     = '' === $invalid_raw ? 0 : self::nonnegative_integer( $invalid_raw );

            if ( false === $invalid ) {
                self::add_import_error( $stats, $line, 'Suara tidak sah harus bilangan bulat 0 atau lebih.' );
                continue;
            }

            $normalized  = array();
            $invalid_row = false;

            foreach ( $candidates[ $area_id ] as $ballot => $candidate_id ) {
                $raw   = $get( $suara_columns[ $ballot ] );
                $votes = '' === $raw ? 0 : self::nonnegative_integer( $raw );

                if ( false === $votes ) {
                    self::add_import_error( $stats, $line, 'Suara calon nomor urut ' . $ballot . ' harus bilangan bulat 0 atau lebih.' );
                    $invalid_row = true;
                    break;
                }

                $normalized[ $candidate_id ] = $votes;
            }

            if ( $invalid_row ) {
                continue;
            }

            $total_votes = $invalid;
            foreach ( $normalized as $votes ) {
                $total_votes += $votes;
            }

            $dpt_raw = isset( $index['dpt'] ) ? $get( $index['dpt'] ) : '';
            $dpt     = null;

            if ( '' !== $dpt_raw ) {
                $dpt = self::nonnegative_integer( $dpt_raw );
                if ( false === $dpt ) {
                    self::add_import_error( $stats, $line, 'DPT harus bilangan bulat 0 atau lebih.' );
                    continue;
                }
            }

            $tps_key = $area_id . '|' . strtolower( preg_replace( '/\s+/', ' ', $tps_code ) );
            $tps     = isset( $tps_cache[ $tps_key ] ) ? $tps_cache[ $tps_key ] : null;

            if ( ! $tps ) {
                if ( null === $dpt || 0 === $dpt ) {
                    self::add_import_error( $stats, $line, 'TPS baru memerlukan DPT lebih dari 0 pada kolom dpt.' );
                    continue;
                }

                $inserted = $wpdb->insert(
                    self::table( 'tps' ),
                    array(
                        'area_id'    => $area_id,
                        'tps_code'   => $tps_code,
                        'dpt'        => $dpt,
                        'active'     => 1,
                        'created_at' => current_time( 'mysql' ),
                    ),
                    array( '%d', '%s', '%d', '%d', '%s' )
                );

                if ( false === $inserted ) {
                    self::add_import_error( $stats, $line, 'TPS "' . $tps_code . '" gagal dibuat. Periksa duplikasi kode TPS.' );
                    continue;
                }

                $tps = array(
                    'id'       => (int) $wpdb->insert_id,
                    'area_id'  => $area_id,
                    'tps_code' => $tps_code,
                    'dpt'      => $dpt,
                );
                $tps_cache[ $tps_key ] = $tps;
                $stats['tps_created']++;
            } elseif ( null !== $dpt && $dpt > 0 && $dpt !== (int) $tps['dpt'] ) {
                if ( $total_votes > $dpt ) {
                    self::add_import_error( $stats, $line, 'DPT baru (' . $dpt . ') lebih kecil dari total suara (' . $total_votes . ').' );
                    continue;
                }

                $updated_dpt = $wpdb->update(
                    self::table( 'tps' ),
                    array( 'dpt' => $dpt ),
                    array( 'id' => $tps['id'] ),
                    array( '%d' ),
                    array( '%d' )
                );

                if ( false === $updated_dpt ) {
                    self::add_import_error( $stats, $line, 'DPT TPS "' . $tps_code . '" gagal diperbarui.' );
                    continue;
                }

                $tps['dpt'] = $dpt;
                $tps_cache[ $tps_key ] = $tps;
            }

            if ( (int) $tps['dpt'] > 0 && $total_votes > (int) $tps['dpt'] ) {
                self::add_import_error( $stats, $line, 'Total suara (' . $total_votes . ') melebihi DPT (' . (int) $tps['dpt'] . ').' );
                continue;
            }

            $saved = self::persist_result( (object) $tps, $invalid, $normalized, 0, 'import:' . $source );

            if ( is_wp_error( $saved ) ) {
                self::add_import_error( $stats, $line, $saved->get_error_message() );
                continue;
            }

            if ( $saved['created'] ) {
                $stats['imported']++;
            } else {
                $stats['updated']++;
            }
        }

        delete_transient( self::CACHE_QC );

        return $stats;
    }

    private static function add_import_error( &$stats, $line, $message ) {
        $stats['error_count']++;
        if ( count( $stats['errors'] ) < 100 ) {
            $stats['errors'][] = 'Baris ' . $line . ': ' . $message;
        }
    }

    /**
     * Template CSV lebar dari wilayah, calon, TPS, dan hasil yang ada.
     *
     * @return string CSV dengan BOM agar ramah Excel.
     */
    private static function build_template_csv() {
        global $wpdb;

        $ballots = array_map( 'intval', (array) $wpdb->get_col(
            'SELECT DISTINCT c.ballot_number
             FROM ' . self::table( 'candidates' ) . ' c
             INNER JOIN ' . self::table( 'areas' ) . ' a ON a.id = c.area_id AND a.active = 1
             WHERE c.active = 1
             ORDER BY c.ballot_number'
        ) );

        $area_candidates = array();
        foreach (
            $wpdb->get_results(
                'SELECT area_id, ballot_number FROM ' . self::table( 'candidates' ) . ' WHERE active = 1'
            ) as $candidate
        ) {
            $area_candidates[ (int) $candidate->area_id ][ (int) $candidate->ballot_number ] = true;
        }

        $tps_rows = $wpdb->get_results(
            'SELECT t.id, t.area_id, t.tps_code, t.dpt, a.kecamatan, a.desa
             FROM ' . self::table( 'tps' ) . ' t
             INNER JOIN ' . self::table( 'areas' ) . ' a ON a.id = t.area_id AND a.active = 1
             WHERE t.active = 1
             ORDER BY a.kecamatan, a.desa, t.tps_code, t.id'
        );

        $saved = array();
        foreach (
            $wpdb->get_results(
                'SELECT t.id AS tps_id, COALESCE( r.invalid_votes, 0 ) AS invalid_votes,
                        c.ballot_number, v.votes
                 FROM ' . self::table( 'tps' ) . ' t
                 INNER JOIN ' . self::table( 'areas' ) . ' a ON a.id = t.area_id AND a.active = 1
                 LEFT JOIN ' . self::table( 'results' ) . ' r ON r.tps_id = t.id AND r.status = \'published\'
                 LEFT JOIN ' . self::table( 'votes' ) . ' v ON v.result_id = r.id
                 LEFT JOIN ' . self::table( 'candidates' ) . ' c ON c.id = v.candidate_id
                 WHERE t.active = 1'
            ) as $row
        ) {
            $tps_id = (int) $row->tps_id;

            if ( ! isset( $saved[ $tps_id ] ) ) {
                $saved[ $tps_id ] = array(
                    'invalid' => (int) $row->invalid_votes,
                    'votes'   => array(),
                );
            }

            if ( null !== $row->ballot_number ) {
                $saved[ $tps_id ]['votes'][ (int) $row->ballot_number ] = (int) $row->votes;
            }
        }

        $handle = fopen( 'php://temp', 'w+' );
        if ( false === $handle ) {
            return '';
        }

        $header = array( 'kecamatan', 'desa', 'kode_tps', 'dpt', 'tidak_sah' );
        foreach ( $ballots as $ballot ) {
            $header[] = 'suara_' . $ballot;
        }
        fputcsv( $handle, $header, ',', '"', '\\' );

        foreach ( (array) $tps_rows as $tps ) {
            $area_id = (int) $tps->area_id;
            $tps_id  = (int) $tps->id;
            $filled  = isset( $saved[ $tps_id ] );

            $line = array(
                $tps->kecamatan,
                $tps->desa,
                $tps->tps_code,
                (int) $tps->dpt,
                $filled ? $saved[ $tps_id ]['invalid'] : '',
            );

            foreach ( $ballots as $ballot ) {
                if ( isset( $area_candidates[ $area_id ][ $ballot ] ) ) {
                    $line[] = $filled && array_key_exists( $ballot, $saved[ $tps_id ]['votes'] )
                        ? $saved[ $tps_id ]['votes'][ $ballot ]
                        : '';
                } else {
                    $line[] = '';
                }
            }

            fputcsv( $handle, $line, ',', '"', '\\' );
        }

        rewind( $handle );
        $csv = stream_get_contents( $handle );
        fclose( $handle );

        return "\xEF\xBB\xBF" . $csv;
    }

    public static function handle_save_sheet_settings() {
        self::verify_admin_post( 'wrpk_save_sheet' );

        $raw = isset( $_POST['sheet_url'] ) ? trim( (string) wp_unslash( $_POST['sheet_url'] ) ) : '';
        $url = '' === $raw ? '' : esc_url_raw( $raw, array( 'http', 'https' ) );

        if ( '' !== $raw && '' === $url ) {
            self::admin_redirect( 'Link spreadsheet tidak valid. Tempel URL http/https atau link Google Sheets.', 'wrpk-pilkades-sheet', true );
        }

        update_option( self::OPTION_SHEET_URL, $url, false );
        update_option( self::OPTION_SHEET_AUTO, isset( $_POST['sheet_auto'] ) ? '1' : '0', false );

        if ( '' === $url ) {
            update_option( self::OPTION_SHEET_LOCK, 0, false );
            self::admin_redirect( 'Link spreadsheet dikosongkan. Impor otomatis tidak akan berjalan.', 'wrpk-pilkades-sheet' );
        }

        $message = 'Link spreadsheet disimpan.';
        if ( isset( $_POST['sheet_auto'] ) ) {
            $message .= ' Sinkron otomatis aktif: WP-Cron setiap 5 menit dan saat endpoint quick count diakses.';
        } else {
            $message .= ' Sinkron otomatis nonaktif; gunakan tombol "Impor sekarang" bila data berubah.';
        }

        self::admin_redirect( $message, 'wrpk-pilkades-sheet' );
    }

    public static function handle_import_sheet() {
        self::verify_admin_post( 'wrpk_import_sheet' );

        $raw = isset( $_POST['sheet_url'] ) ? trim( (string) wp_unslash( $_POST['sheet_url'] ) ) : '';
        if ( '' === $raw ) {
            $raw = trim( (string) get_option( self::OPTION_SHEET_URL, '' ) );
        }

        if ( '' === $raw ) {
            self::admin_redirect( 'Belum ada link spreadsheet. Simpan link terlebih dahulu.', 'wrpk-pilkades-sheet', true );
        }

        $result = self::sync_sheet_from_url( $raw, 'manual' );

        if ( is_wp_error( $result ) ) {
            self::admin_redirect( $result->get_error_message(), 'wrpk-pilkades-sheet', true );
        }

        $message = self::sheet_result_message( $result );
        if ( ! empty( $result['error_count'] ) ) {
            $message .= ' Periksa daftar error pada status di bawah.';
        }

        self::admin_redirect( $message, 'wrpk-pilkades-sheet', ! empty( $result['error_count'] ) );
    }

    public static function handle_import_file() {
        self::verify_admin_post( 'wrpk_import_file' );

        if ( empty( $_FILES['wrpk_csv'] ) || ! is_array( $_FILES['wrpk_csv'] ) ) {
            self::admin_redirect( 'Berkas CSV belum dipilih.', 'wrpk-pilkades-sheet', true );
        }

        $file = $_FILES['wrpk_csv'];

        if ( ! empty( $file['error'] ) ) {
            self::admin_redirect( 'Berkas gagal diunggah (kode ' . (int) $file['error'] . ').', 'wrpk-pilkades-sheet', true );
        }

        if ( (int) $file['size'] <= 0 || (int) $file['size'] > self::SHEET_MAX_BYTES ) {
            self::admin_redirect( 'Ukuran berkas harus antara 1 byte dan 5 MB.', 'wrpk-pilkades-sheet', true );
        }

        $name = isset( $file['name'] ) ? sanitize_file_name( (string) $file['name'] ) : 'impor.csv';
        $ext  = strtolower( pathinfo( $name, PATHINFO_EXTENSION ) );

        if ( ! in_array( $ext, array( 'csv', 'txt' ), true ) ) {
            self::admin_redirect( 'Format berkas harus .csv atau .txt.', 'wrpk-pilkades-sheet', true );
        }

        if ( empty( $file['tmp_name'] ) || ! is_uploaded_file( $file['tmp_name'] ) ) {
            self::admin_redirect( 'Berkas unggahan tidak valid.', 'wrpk-pilkades-sheet', true );
        }

        $content = file_get_contents( $file['tmp_name'] );

        if ( false === $content || '' === trim( $content ) ) {
            self::admin_redirect( 'Berkas CSV kosong atau tidak dapat dibaca.', 'wrpk-pilkades-sheet', true );
        }

        $result = self::run_import( $content, 'upload' );

        if ( is_wp_error( $result ) ) {
            self::admin_redirect( $result->get_error_message(), 'wrpk-pilkades-sheet', true );
        }

        $message = self::sheet_result_message( $result );
        if ( ! empty( $result['error_count'] ) ) {
            $message .= ' Periksa daftar error pada status di bawah.';
        }

        self::admin_redirect( $message, 'wrpk-pilkades-sheet', ! empty( $result['error_count'] ) );
    }

    public static function handle_sheet_template() {
        self::verify_admin_post( 'wrpk_sheet_template' );

        $csv = self::build_template_csv();

        nocache_headers();
        header( 'Content-Type: text/csv; charset=utf-8' );
        header( 'Content-Disposition: attachment; filename="template-hasil-pilkades-' . gmdate( 'Ymd' ) . '.csv"' );
        header( 'Content-Length: ' . strlen( $csv ) );
        echo $csv; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSV unduhan.
        exit;
    }

    public static function admin_sheet_page() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Anda tidak memiliki izin untuk membuka halaman ini.', 'wartaradar-pilkades' ), 403 );
        }

        $url        = (string) get_option( self::OPTION_SHEET_URL, '' );
        $auto       = '1' === (string) get_option( self::OPTION_SHEET_AUTO, '0' );
        $last       = get_option( self::OPTION_SHEET_LAST, array() );
        $normalized = self::normalize_sheet_url( $url );
        $next       = wp_next_scheduled( self::CRON_SHEET );
        ?>
        <div class="wrap">
            <h1>Impor Spreadsheet — Pilkades Mandiri</h1>
            <p>
                Gunakan halaman ini bila hasil TPS dikumpulkan lewat spreadsheet, bukan lewat petugas pencatat.
                Data yang diimpor langsung masuk ke tabel hasil yang sama dengan dashboard petugas, sehingga
                halaman quick count ikut diperbarui otomatis.
            </p>

            <?php if ( isset( $_GET['wrpk_msg'] ) ) : ?>
                <div class="notice <?php echo ! empty( $_GET['wrpk_err'] ) ? 'notice-error' : 'notice-success'; ?> is-dismissible">
                    <p><?php echo esc_html( sanitize_text_field( wp_unslash( $_GET['wrpk_msg'] ) ) ); ?></p>
                </div>
            <?php endif; ?>

            <div class="card" style="max-width:960px;padding:0 16px 16px;margin-top:16px;">
                <h2>Status sinkronisasi</h2>
                <?php if ( empty( $last ) || ! is_array( $last ) ) : ?>
                    <p>Belum ada impor yang dijalankan.</p>
                <?php else : ?>
                    <?php
                    $last_ok    = ! empty( $last['ok'] );
                    $last_time  = isset( $last['time'] ) ? $last['time'] : '';
                    $last_stats = isset( $last['stats'] ) && is_array( $last['stats'] ) ? $last['stats'] : array();
                    ?>
                    <p>
                        <span class="dashicons <?php echo $last_ok ? 'dashicons-yes-alt' : 'dashicons-warning'; ?>"
                              style="color:<?php echo $last_ok ? '#008a20' : '#b32d2e'; ?>"></span>
                        <strong><?php echo $last_ok ? 'Berhasil' : 'Perlu diperiksa'; ?></strong>
                        — <?php echo esc_html( $last_time ); ?>
                    </p>
                    <p><?php echo esc_html( isset( $last['message'] ) ? $last['message'] : '' ); ?></p>

                    <?php if ( ! empty( $last_stats ) ) : ?>
                        <ul style="display:flex;gap:24px;flex-wrap:wrap;margin:8px 0 12px;list-style:none;padding:0;">
                            <li><strong><?php echo esc_html( (int) ( $last_stats['rows'] ?? 0 ) ); ?></strong> baris</li>
                            <li><strong><?php echo esc_html( (int) ( $last_stats['imported'] ?? 0 ) ); ?></strong> hasil baru</li>
                            <li><strong><?php echo esc_html( (int) ( $last_stats['updated'] ?? 0 ) ); ?></strong> diperbarui</li>
                            <li><strong><?php echo esc_html( (int) ( $last_stats['tps_created'] ?? 0 ) ); ?></strong> TPS dibuat</li>
                            <li><strong><?php echo esc_html( (int) ( $last_stats['error_count'] ?? 0 ) ); ?></strong> error</li>
                        </ul>
                    <?php endif; ?>

                    <?php if ( ! empty( $last_stats['errors'] ) && is_array( $last_stats['errors'] ) ) : ?>
                        <details>
                            <summary><strong>Daftar error impor terakhir</strong></summary>
                            <ol style="max-height:240px;overflow:auto;">
                                <?php foreach ( $last_stats['errors'] as $error ) : ?>
                                    <li><?php echo esc_html( $error ); ?></li>
                                <?php endforeach; ?>
                            </ol>
                            <?php if ( (int) ( $last_stats['error_count'] ?? 0 ) > count( $last_stats['errors'] ) ) : ?>
                                <p>… dan <?php echo esc_html( (int) $last_stats['error_count'] - count( $last_stats['errors'] ) ); ?> error lainnya.</p>
                            <?php endif; ?>
                        </details>
                    <?php endif; ?>
                <?php endif; ?>

                <p>
                    Sinkron otomatis: <strong><?php echo $auto ? 'aktif' : 'nonaktif'; ?></strong>.
                    <?php if ( $next ) : ?>
                        Jadwal WP-Cron berikutnya: <strong><?php echo esc_html( wp_date( 'd M Y H:i', (int) $next ) ); ?></strong>.
                    <?php else : ?>
                        WP-Cron belum terjadwal.
                    <?php endif; ?>
                    WP-Cron berjalan saat ada kunjungan; sinkron juga dipicu saat endpoint quick count diakses (maksimal sekali per menit).
                </p>
            </div>

            <h2>1. Link spreadsheet</h2>
            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                <input type="hidden" name="action" value="wrpk_save_sheet">
                <?php wp_nonce_field( 'wrpk_save_sheet' ); ?>
                <table class="form-table" role="presentation">
                    <tr>
                        <th scope="row"><label for="wrpk-sheet-url">URL spreadsheet atau CSV</label></th>
                        <td>
                            <input
                                type="url"
                                id="wrpk-sheet-url"
                                name="sheet_url"
                                class="large-text code"
                                value="<?php echo esc_attr( $url ); ?>"
                                placeholder="https://docs.google.com/spreadsheets/d/…/edit#gid=0"
                            >
                            <p class="description">
                                Tempel link Google Sheets (boleh link <em>edit</em>) atau URL CSV publik.
                                Link akan diubah otomatis menjadi ekspor CSV.
                            </p>
                            <?php if ( '' !== $normalized ) : ?>
                                <p class="description">URL yang diunduh: <code><?php echo esc_html( $normalized ); ?></code></p>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">Sinkron otomatis</th>
                        <td>
                            <label>
                                <input type="checkbox" name="sheet_auto" value="1" <?php checked( $auto ); ?>>
                                Perbarui hasil otomatis dari spreadsheet
                            </label>
                            <p class="description">
                                Aktifkan bila spreadsheet menjadi sumber data utama. Nonaktifkan bila TPS diisi lewat dashboard petugas,
                                agar data tidak saling menimpa.
                            </p>
                        </td>
                    </tr>
                </table>
                <?php submit_button( 'Simpan pengaturan', 'primary', 'submit', false ); ?>
            </form>

            <h2>2. Jalankan impor</h2>
            <p>
                Impor manual memakai link yang tersimpan di atas. Kolom <code>dpt</code> boleh dikosongkan untuk TPS yang sudah ada;
                TPS baru wajib memiliki DPT.
            </p>
            <p style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
                <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin:0;">
                    <input type="hidden" name="action" value="wrpk_import_sheet">
                    <?php wp_nonce_field( 'wrpk_import_sheet' ); ?>
                    <?php submit_button( 'Impor sekarang', 'primary', 'submit', false, '' === $url ? array( 'disabled' => 'disabled' ) : array() ); ?>
                </form>
                <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin:0;">
                    <input type="hidden" name="action" value="wrpk_sheet_template">
                    <?php wp_nonce_field( 'wrpk_sheet_template' ); ?>
                    <?php submit_button( 'Unduh template CSV', 'secondary', 'submit', false ); ?>
                </form>
            </p>

            <form method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                <input type="hidden" name="action" value="wrpk_import_file">
                <?php wp_nonce_field( 'wrpk_import_file' ); ?>
                <p>
                    <label for="wrpk-csv-file"><strong>Atau unggah berkas CSV</strong> (maksimal 5 MB)</label><br>
                    <input type="file" id="wrpk-csv-file" name="wrpk_csv" accept=".csv,.txt,text/csv">
                    <?php submit_button( 'Impor berkas', 'secondary', 'submit', false ); ?>
                </p>
                <p class="description">Unggahan berguna bila spreadsheet tidak dapat dibagikan publik.</p>
            </form>

            <h2>3. Format kolom</h2>
            <p>Gunakan template di atas agar header selalu sesuai. Format lebar (satu baris = satu TPS):</p>
            <table class="widefat striped" style="max-width:960px;">
                <thead>
                    <tr><th>Kolom</th><th>Wajib</th><th>Keterangan</th></tr>
                </thead>
                <tbody>
                    <tr><td><code>kecamatan</code></td><td>Ya</td><td>Harus sama dengan wilayah yang sudah dibuat di menu Pilkades Mandiri.</td></tr>
                    <tr><td><code>desa</code></td><td>Ya</td><td>Harus sama dengan desa yang sudah terdaftar. Impor tidak membuat wilayah baru.</td></tr>
                    <tr><td><code>kode_tps</code></td><td>Ya</td><td>Contoh <code>TPS 01</code>. Bila belum ada, TPS dibuat otomatis pada desa tersebut.</td></tr>
                    <tr><td><code>dpt</code></td><td>Untuk TPS baru</td><td>Jumlah pemilih terdaftar. Bila diisi pada TPS lama, DPT diperbarui selama tidak lebih kecil dari total suara.</td></tr>
                    <tr><td><code>tidak_sah</code></td><td>Ya</td><td>Suara tidak sah. Kosongkan bersama seluruh kolom suara bila TPS belum diisi.</td></tr>
                    <tr><td><code>suara_1</code> … <code>suara_N</code></td><td>Ya</td><td>Suara untuk calon dengan nomor urut tersebut. N = nomor urut calon pada desa terkait.</td></tr>
                </tbody>
            </table>
            <p>
                Baris dengan seluruh kolom suara dan <code>tidak_sah</code> kosong akan dilewati, sehingga Anda dapat mengisi
                spreadsheet bertahap. Total suara (sah + tidak sah) tidak boleh melebihi DPT.
            </p>

            <h2>4. Menyiapkan Google Sheets</h2>
            <ol>
                <li>Buka spreadsheet, lalu pilih <strong>File → Share → Publish to web</strong>.</li>
                <li>Pilih sheet yang berisi data, format <strong>Comma-separated values (.csv)</strong>, lalu klik <strong>Publish</strong>.</li>
                <li>Salin tautan CSV yang muncul dan tempel pada kolom link di atas.</li>
                <li>Alternatif: <strong>Share → Anyone with the link</strong>, lalu tempel link <em>edit</em>; plugin akan mengubahnya menjadi ekspor CSV.</li>
                <li>Klik <strong>Impor sekarang</strong> untuk menguji, lalu aktifkan sinkron otomatis.</li>
            </ol>
            <p class="description">
                Catatan: impor menimpa hasil TPS yang sudah ada untuk TPS yang sama, menghapus cache quick count,
                dan mencatat setiap perubahan pada log audit dengan sumber <code>import</code>.
            </p>

            <p style="margin-top:24px;">
                <a href="<?php echo esc_url( admin_url( 'admin.php?page=wrpk-pilkades' ) ); ?>">&larr; Kembali ke panel Pilkades</a>
            </p>
        </div>
        <?php
    }

    public static function admin_page() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Anda tidak memiliki izin untuk membuka halaman ini.', 'wartaradar-pilkades' ), 403 );
        }

        global $wpdb;
        $areas = $wpdb->get_results( 'SELECT id, kecamatan, desa FROM ' . self::table( 'areas' ) . ' WHERE active = 1 ORDER BY kecamatan, desa' );
        $tps_all = $wpdb->get_results(
            'SELECT id, area_id, tps_code FROM ' . self::table( 'tps' ) . ' WHERE active = 1 ORDER BY area_id, tps_code, id'
        );
        $pending = get_users(
            array(
                'role' => self::ROLE_PENDING,
                'number' => 100,
                'orderby' => 'registered',
                'order' => 'ASC',
            )
        );
        $recorders = get_users(
            array(
                'role' => self::ROLE_RECORDER,
                'number' => 200,
                'orderby' => 'display_name',
                'order' => 'ASC',
            )
        );
        $coordinators = get_users(
            array(
                'role' => self::ROLE_COORDINATOR,
                'number' => 200,
                'orderby' => 'display_name',
                'order' => 'ASC',
            )
        );

        $kecamatan_names = self::kecamatan_names();
        $desa_map        = self::desa_by_kecamatan();

        // Akun yang bisa diberi penugasan tambahan (petugas dan koordinator).
        $staff_users = array();
        foreach ( array_merge( (array) $recorders, (array) $coordinators ) as $staff ) {
            $staff_users[ (int) $staff->ID ] = $staff;
        }
        uasort(
            $staff_users,
            static function ( $a, $b ) {
                return strcasecmp( $a->display_name, $b->display_name );
            }
        );

        // Penugasan koordinator kecamatan per akun.
        $coordinator_rows = $wpdb->get_results(
            'SELECT id, user_id, kecamatan FROM ' . self::table( 'coordinator_assignments' ) . ' ORDER BY kecamatan'
        );
        $coordinator_by_user = array();

        foreach ( (array) $coordinator_rows as $coordinator_row ) {
            $key = (int) $coordinator_row->user_id;
            if ( ! isset( $coordinator_by_user[ $key ] ) ) {
                $coordinator_by_user[ $key ] = array();
            }
            $coordinator_by_user[ $key ][] = $coordinator_row;
        }

        // Peta area_id => daftar TPS untuk penyaring dropdown di admin.
        $tps_by_area = array();
        foreach ( (array) $tps_all as $tps_row ) {
            $area_key = (int) $tps_row->area_id;
            if ( ! isset( $tps_by_area[ $area_key ] ) ) {
                $tps_by_area[ $area_key ] = array();
            }
            $tps_by_area[ $area_key ][] = array(
                'id'    => (int) $tps_row->id,
                'label' => (string) $tps_row->tps_code,
            );
        }

        // Penugasan tiap petugas, termasuk label desa dan TPS.
        $assignments_by_user = array();
        if ( ! empty( $recorders ) ) {
            $recorder_ids = array();
            foreach ( $recorders as $recorder ) {
                $recorder_ids[] = (int) $recorder->ID;
            }

            $placeholders = implode( ',', array_fill( 0, count( $recorder_ids ), '%d' ) );
            $assignment_rows = $wpdb->get_results(
                $wpdb->prepare(
                    'SELECT x.id, x.user_id, x.area_id, x.tps_id, a.kecamatan, a.desa, t.tps_code
                     FROM ' . self::table( 'assignments' ) . ' x
                     INNER JOIN ' . self::table( 'areas' ) . ' a ON a.id = x.area_id
                     LEFT JOIN ' . self::table( 'tps' ) . ' t ON t.id = x.tps_id
                     WHERE x.user_id IN (' . $placeholders . ')
                     ORDER BY a.kecamatan, a.desa, x.tps_id, t.tps_code',
                    $recorder_ids
                )
            );

            foreach ( (array) $assignment_rows as $assignment_row ) {
                $key = (int) $assignment_row->user_id;
                if ( ! isset( $assignments_by_user[ $key ] ) ) {
                    $assignments_by_user[ $key ] = array();
                }
                $assignments_by_user[ $key ][] = $assignment_row;
            }
        }
        ?>
        <div class="wrap">
            <h1>WartaRadar — Pilkades Mandiri</h1>
            <p>Kelola wilayah, calon, TPS, dan persetujuan petugas. Hasil yang dipublikasikan adalah hasil sementara dan bukan penetapan resmi.</p>
            <?php if ( isset( $_GET['wrpk_msg'] ) ) : ?>
                <div class="notice <?php echo ! empty( $_GET['wrpk_err'] ) ? 'notice-error' : 'notice-info'; ?> is-dismissible"><p><?php echo esc_html( sanitize_text_field( wp_unslash( $_GET['wrpk_msg'] ) ) ); ?></p></div>
            <?php endif; ?>

            <p>
                <a class="button button-secondary" href="<?php echo esc_url( admin_url( 'admin.php?page=wrpk-pilkades-sheet' ) ); ?>">
                    Buka Impor Spreadsheet
                </a>
                <span class="description">Alternatif bila hasil TPS tidak diisi lewat petugas pencatat.</span>
            </p>

            <hr><h2>1. Tambah Kecamatan dan Desa</h2>
            <p>Wilayah diambil dari daftar master Kabupaten Subang. Desa yang belum ada di daftar wilayah plugin akan dibuat otomatis saat calon atau TPS ditambahkan.</p>
            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-wrpk-wilayah-form>
                <input type="hidden" name="action" value="wrpk_add_area">
                <?php wp_nonce_field( 'wrpk_add_area' ); ?>
                <p>
                    <label>Kecamatan
                        <select name="kecamatan" required data-wrpk-kec>
                            <option value="">Pilih kecamatan</option>
                            <?php foreach ( $kecamatan_names as $kecamatan_name ) : ?>
                                <option value="<?php echo esc_attr( $kecamatan_name ); ?>"><?php echo esc_html( $kecamatan_name ); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label>Desa / Kelurahan
                        <select name="desa" required data-wrpk-desa>
                            <option value="">Pilih kecamatan dahulu</option>
                        </select>
                    </label>
                    <?php submit_button( 'Tambah Wilayah', 'secondary', 'submit', false ); ?>
                </p>
            </form>

            <hr><h2>2. Tambah Calon</h2>
            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-wrpk-wilayah-form>
                <input type="hidden" name="action" value="wrpk_add_candidate">
                <?php wp_nonce_field( 'wrpk_add_candidate' ); ?>
                <p>
                    <label>Kecamatan
                        <select name="kecamatan" required data-wrpk-kec>
                            <option value="">Pilih kecamatan</option>
                            <?php foreach ( $kecamatan_names as $kecamatan_name ) : ?>
                                <option value="<?php echo esc_attr( $kecamatan_name ); ?>"><?php echo esc_html( $kecamatan_name ); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label>Desa / Kelurahan
                        <select name="desa" required data-wrpk-desa>
                            <option value="">Pilih kecamatan dahulu</option>
                        </select>
                    </label>
                    <label>Nomor urut <input type="number" name="ballot_number" min="1" max="65535" required></label>
                    <label>Nama calon <input name="candidate_name" maxlength="150" required></label>
                    <?php submit_button( 'Tambah Calon', 'secondary', 'submit', false ); ?>
                </p>
            </form>

            <hr><h2>3. Tambah TPS dan DPT</h2>
            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-wrpk-wilayah-form>
                <input type="hidden" name="action" value="wrpk_add_tps">
                <?php wp_nonce_field( 'wrpk_add_tps' ); ?>
                <p>
                    <label>Kecamatan
                        <select name="kecamatan" required data-wrpk-kec>
                            <option value="">Pilih kecamatan</option>
                            <?php foreach ( $kecamatan_names as $kecamatan_name ) : ?>
                                <option value="<?php echo esc_attr( $kecamatan_name ); ?>"><?php echo esc_html( $kecamatan_name ); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label>Desa / Kelurahan
                        <select name="desa" required data-wrpk-desa>
                            <option value="">Pilih kecamatan dahulu</option>
                        </select>
                    </label>
                    <label>Kode TPS <input name="tps_code" maxlength="32" required placeholder="TPS 01"></label>
                    <label>DPT <input type="number" name="dpt" min="0" max="<?php echo esc_attr( self::MAX_VOTE ); ?>" required></label>
                    <?php submit_button( 'Tambah TPS', 'secondary', 'submit', false ); ?>
                </p>
            </form>

            <hr><h2>4. Persetujuan Pendaftaran Petugas</h2>
            <?php if ( empty( $pending ) ) : ?>
                <p>Tidak ada pendaftaran yang menunggu persetujuan.</p>
            <?php else : ?>
                <table class="widefat striped">
                    <thead><tr><th>Nama</th><th>Email</th><th>Terdaftar</th><th>Penugasan dan persetujuan</th></tr></thead>
                    <tbody>
                    <?php foreach ( $pending as $user ) : ?>
                        <tr>
                            <td><?php echo esc_html( $user->display_name ); ?></td>
                            <td><?php echo esc_html( $user->user_email ); ?></td>
                            <td><?php echo esc_html( $user->user_registered ); ?></td>
                            <td>
                            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-wrpk-approve-form>
                                <input type="hidden" name="action" value="wrpk_approve_user">
                                <input type="hidden" name="user_id" value="<?php echo esc_attr( $user->ID ); ?>">
                                <?php wp_nonce_field( 'wrpk_approve_user' ); ?>
                                <p>
                                    <label>Jenis penugasan
                                        <select name="assign_type" data-wrpk-assign-type>
                                            <option value="recorder">Petugas pencatat (desa/TPS)</option>
                                            <option value="coordinator">Koordinator kecamatan</option>
                                        </select>
                                    </label>
                                </p>
                                <p data-wrpk-recorder-fields>
                                    <label>Desa tugas
                                        <select name="area_id" data-wrpk-area>
                                            <option value="">Pilih desa tugas</option>
                                            <?php foreach ( (array) $areas as $area ) : ?>
                                                <option value="<?php echo esc_attr( $area->id ); ?>"><?php echo esc_html( $area->kecamatan . ' — ' . $area->desa ); ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </label>
                                    <label>TPS
                                        <select name="tps_id" data-wrpk-tps>
                                            <option value="0">Semua TPS di desa ini</option>
                                        </select>
                                    </label>
                                </p>
                                <p data-wrpk-coordinator-fields hidden>
                                    <label>Kecamatan tugas
                                        <select name="kecamatan" data-wrpk-kec-coordinator>
                                            <option value="">Pilih kecamatan</option>
                                            <?php foreach ( $kecamatan_names as $kecamatan_name ) : ?>
                                                <option value="<?php echo esc_attr( $kecamatan_name ); ?>"><?php echo esc_html( $kecamatan_name ); ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </label>
                                </p>
                                <?php submit_button( 'Setujui dan Tugaskan', 'primary', 'submit', false ); ?>
                            </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>

            <hr><h2>5. Penugasan dan Peran Petugas</h2>
            <p>
                <strong>Petugas Pencatat</strong> hanya dapat mengisi hasil pada TPS yang ditugaskan.
                Penugasan <em>Semua TPS di desa ini</em> berlaku untuk seluruh TPS aktif di desa tersebut,
                termasuk TPS yang ditambahkan kemudian. Penugasan per TPS lebih ketat dan disarankan bila
                satu desa memiliki beberapa petugas.
            </p>
            <p>
                <strong>Koordinator Kecamatan</strong> dapat melihat dan mengisi hasil seluruh desa/TPS
                di kecamatan yang ditugaskan. Satu akun boleh memegang lebih dari satu kecamatan.
            </p>

            <?php if ( empty( $staff_users ) ) : ?>
                <p>Belum ada petugas pencatat atau koordinator yang disetujui.</p>
            <?php else : ?>
                <table class="widefat striped">
                    <thead><tr><th>Akun</th><th>Penugasan TPS/desa</th><th>Koordinator kecamatan</th><th>Tambah penugasan</th></tr></thead>
                    <tbody>
                    <?php foreach ( $staff_users as $staff ) : ?>
                        <?php
                        $uid               = (int) $staff->ID;
                        $rows              = isset( $assignments_by_user[ $uid ] ) ? $assignments_by_user[ $uid ] : array();
                        $coord_rows        = isset( $coordinator_by_user[ $uid ] ) ? $coordinator_by_user[ $uid ] : array();
                        $is_coordinator    = in_array( self::ROLE_COORDINATOR, (array) $staff->roles, true );
                        ?>
                        <tr>
                            <td>
                                <strong><?php echo esc_html( $staff->display_name ); ?></strong><br>
                                <small><?php echo esc_html( $staff->user_email ); ?></small><br>
                                <small><?php echo $is_coordinator ? 'Koordinator kecamatan' : 'Petugas pencatat'; ?></small>
                            </td>
                            <td>
                                <?php if ( empty( $rows ) ) : ?>
                                    <em>Belum ada penugasan.</em>
                                <?php else : ?>
                                    <ul style="margin:0;">
                                    <?php foreach ( $rows as $row ) : ?>
                                        <li>
                                            <?php echo esc_html( $row->kecamatan . ' — ' . $row->desa ); ?>
                                            · <?php echo ( (int) $row->tps_id > 0 ? esc_html( $row->tps_code ? $row->tps_code : 'TPS #' . (int) $row->tps_id ) : '<strong>Semua TPS</strong>' ); ?>
                                            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline;">
                                                <input type="hidden" name="action" value="wrpk_remove_assignment">
                                                <input type="hidden" name="assignment_id" value="<?php echo esc_attr( $row->id ); ?>">
                                                <?php wp_nonce_field( 'wrpk_remove_assignment' ); ?>
                                                <?php submit_button( 'Hapus', 'button-link-delete', 'submit', false, array( 'style' => 'color:#b32d2e;' ) ); ?>
                                            </form>
                                        </li>
                                    <?php endforeach; ?>
                                    </ul>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ( empty( $coord_rows ) ) : ?>
                                    <em>Belum ada penugasan kecamatan.</em>
                                <?php else : ?>
                                    <ul style="margin:0;">
                                    <?php foreach ( $coord_rows as $coord_row ) : ?>
                                        <li>
                                            <?php echo esc_html( $coord_row->kecamatan ); ?>
                                            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline;">
                                                <input type="hidden" name="action" value="wrpk_remove_coordinator">
                                                <input type="hidden" name="coordinator_id" value="<?php echo esc_attr( $coord_row->id ); ?>">
                                                <?php wp_nonce_field( 'wrpk_remove_coordinator' ); ?>
                                                <?php submit_button( 'Hapus', 'button-link-delete', 'submit', false, array( 'style' => 'color:#b32d2e;' ) ); ?>
                                            </form>
                                        </li>
                                    <?php endforeach; ?>
                                    </ul>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ( empty( $areas ) ) : ?>
                                    <em>Buat wilayah terlebih dahulu untuk penugasan TPS/desa.</em>
                                <?php else : ?>
                                    <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-wrpk-assign-form>
                                        <input type="hidden" name="action" value="wrpk_add_assignment">
                                        <input type="hidden" name="user_id" value="<?php echo esc_attr( $staff->ID ); ?>">
                                        <?php wp_nonce_field( 'wrpk_add_assignment' ); ?>
                                        <select name="area_id" required data-wrpk-area><option value="">Pilih desa</option>
                                        <?php foreach ( (array) $areas as $area ) : ?>
                                            <option value="<?php echo esc_attr( $area->id ); ?>"><?php echo esc_html( $area->kecamatan . ' — ' . $area->desa ); ?></option>
                                        <?php endforeach; ?>
                                        </select>
                                        <select name="tps_id" data-wrpk-tps>
                                            <option value="0">Semua TPS di desa ini</option>
                                        </select>
                                        <?php submit_button( 'Tambah TPS/desa', 'secondary', 'submit', false ); ?>
                                    </form>
                                <?php endif; ?>
                                <?php if ( ! empty( $kecamatan_names ) ) : ?>
                                    <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-top:6px;">
                                        <input type="hidden" name="action" value="wrpk_add_coordinator">
                                        <input type="hidden" name="user_id" value="<?php echo esc_attr( $staff->ID ); ?>">
                                        <?php wp_nonce_field( 'wrpk_add_coordinator' ); ?>
                                        <select name="kecamatan" required>
                                            <option value="">Pilih kecamatan</option>
                                            <?php foreach ( $kecamatan_names as $kecamatan_name ) : ?>
                                                <option value="<?php echo esc_attr( $kecamatan_name ); ?>"><?php echo esc_html( $kecamatan_name ); ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                        <?php submit_button( 'Tambah koordinator', 'secondary', 'submit', false ); ?>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>

            <script>
            (function () {
                var tpsByArea = <?php echo wp_json_encode( $tps_by_area ); ?>;
                var wilayah = <?php echo wp_json_encode( $desa_map ); ?>;

                function fillDesa(form, kecamatan) {
                    var desa = form.querySelector('[data-wrpk-desa]');

                    if (!desa) {
                        return;
                    }

                    var current = desa.value;
                    var list = wilayah[kecamatan] || [];
                    var keep = false;

                    desa.innerHTML = '';

                    var placeholder = document.createElement('option');
                    placeholder.value = '';
                    placeholder.textContent = list.length ? 'Pilih desa' : 'Pilih kecamatan dahulu';
                    desa.appendChild(placeholder);

                    list.forEach(function (name) {
                        var option = document.createElement('option');
                        option.value = name;
                        option.textContent = name;
                        desa.appendChild(option);

                        if (name === current) {
                            keep = true;
                        }
                    });

                    desa.value = keep ? current : '';
                }

                function syncTps(form) {
                    var area = form.querySelector('[data-wrpk-area]');
                    var tps = form.querySelector('[data-wrpk-tps]');

                    if (!area || !tps) {
                        return;
                    }

                    var list = tpsByArea[area.value] || [];
                    var current = tps.value;
                    var keep = false;

                    tps.innerHTML = '';

                    var all = document.createElement('option');
                    all.value = '0';
                    all.textContent = 'Semua TPS di desa ini';
                    tps.appendChild(all);

                    list.forEach(function (item) {
                        var option = document.createElement('option');
                        option.value = String(item.id);
                        option.textContent = item.label;
                        tps.appendChild(option);

                        if (String(item.id) === current) {
                            keep = true;
                        }
                    });

                    tps.value = keep ? current : '0';
                }

                Array.prototype.forEach.call(document.querySelectorAll('[data-wrpk-wilayah-form]'), function (form) {
                    var kecamatan = form.querySelector('[data-wrpk-kec]');

                    if (kecamatan) {
                        kecamatan.addEventListener('change', function () {
                            fillDesa(form, kecamatan.value);
                        });
                        fillDesa(form, kecamatan.value);
                    }
                });

                Array.prototype.forEach.call(document.querySelectorAll('[data-wrpk-assign-form]'), function (form) {
                    var area = form.querySelector('[data-wrpk-area]');

                    if (area) {
                        area.addEventListener('change', function () {
                            syncTps(form);
                        });
                    }

                    syncTps(form);
                });

                Array.prototype.forEach.call(document.querySelectorAll('[data-wrpk-approve-form]'), function (form) {
                    var type = form.querySelector('[data-wrpk-assign-type]');
                    var recorderFields = form.querySelector('[data-wrpk-recorder-fields]');
                    var coordinatorFields = form.querySelector('[data-wrpk-coordinator-fields]');
                    var area = form.querySelector('[data-wrpk-area]');
                    var kecamatan = form.querySelector('[data-wrpk-kec-coordinator]');

                    function toggle() {
                        var isCoordinator = type && type.value === 'coordinator';

                        if (recorderFields) {
                            recorderFields.hidden = isCoordinator;
                        }

                        if (coordinatorFields) {
                            coordinatorFields.hidden = !isCoordinator;
                        }

                        if (area) {
                            area.required = !isCoordinator;
                            area.disabled = isCoordinator;
                        }

                        if (kecamatan) {
                            kecamatan.required = isCoordinator;
                            kecamatan.disabled = !isCoordinator;
                        }

                        if (isCoordinator && !coordinatorFields) {
                            return;
                        }

                        if (!isCoordinator) {
                            syncTps(form);
                        }
                    }

                    if (type) {
                        type.addEventListener('change', toggle);
                    }

                    var areaSelect = form.querySelector('[data-wrpk-area]');

                    if (areaSelect) {
                        areaSelect.addEventListener('change', function () {
                            syncTps(form);
                        });
                    }

                    toggle();
                });
            })();
            </script>

            <hr><h2>6. Status dan Aturan Peran</h2>
            <p>REST namespace: <code><?php echo esc_html( rest_url( self::REST_NS ) ); ?></code></p>
            <p>Publikasi otomatis hanya terjadi setelah validasi server dan penyimpanan transaksi berhasil. Hasil tetap bersifat sementara.</p>
            <ul>
                <li><code><?php echo esc_html( self::ROLE_PENDING ); ?></code> — pendaftar; hanya bisa login, belum bisa mengisi hasil.</li>
                <li><code><?php echo esc_html( self::ROLE_RECORDER ); ?></code> — petugas pencatat; memiliki capability <code><?php echo esc_html( self::CAP_ENTER ); ?></code> dan wajib memiliki penugasan desa/TPS.</li>
                <li><code><?php echo esc_html( self::ROLE_COORDINATOR ); ?></code> — koordinator kecamatan; memiliki capability yang sama dan dapat mengisi seluruh desa/TPS di kecamatan tugas.</li>
            </ul>
            <p>
                Pemeriksaan dilakukan di server: petugas hanya bisa menyimpan hasil pada TPS yang ditugaskan,
                koordinator pada TPS di kecamatan tugas, dan dashboard hanya menampilkan TPS tersebut. Bila
                penugasan terakhir dicabut, peran otomatis kembali ke pendaftar agar peran dan penugasan tetap sinkron.
            </p>
            <p>
                Dashboard petugas pencatat: buat halaman berisi shortcode
                <code>[wartaradar_pilkades_dashboard]</code> atau pilih template <strong>Dashboard Petugas Pilkades</strong>.
                Petugas yang sudah disetujui dapat login dan mengisi hasil TPS dari ponsel.
            </p>
        </div>
        <?php
    }
}

register_activation_hook( __FILE__, array( 'WRPK_Pilkades', 'activate' ) );
add_action( 'plugins_loaded', array( 'WRPK_Pilkades', 'init' ) );
