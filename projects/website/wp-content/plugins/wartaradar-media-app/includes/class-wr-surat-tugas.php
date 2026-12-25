<?php
/**
 * Surat tugas sederhana untuk pengguna WartaRadar Media.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class WartaRadar_Surat_Tugas {

    const POST_TYPE = 'wr_surat_tugas';
    const META_USER = '_wr_st_user_id';
    const META_NUMBER = '_wr_st_number';
    const META_DATE = '_wr_st_date';
    const META_DESTINATION = '_wr_st_destination';
    const META_ACTIVITY = '_wr_st_activity';
    const META_VALID_UNTIL = '_wr_st_valid_until';
    const META_SIGNER = '_wr_st_signer';

    public static function register_post_type() {
        register_post_type(
            self::POST_TYPE,
            array(
                'labels' => array(
                    'name' => 'Surat Tugas',
                    'singular_name' => 'Surat Tugas',
                    'add_new_item' => 'Tambah Surat Tugas',
                    'edit_item' => 'Edit Surat Tugas',
                ),
                'public' => false,
                'show_ui' => true,
                'show_in_menu' => true,
                'menu_icon' => 'dashicons-media-document',
                'supports' => array( 'title' ),
                'capability_type' => 'post',
                'map_meta_cap' => true,
            )
        );
    }

    public static function register_admin() {
        add_meta_box(
            'wr_surat_tugas_detail',
            'Detail Surat Tugas',
            array( __CLASS__, 'render_meta_box' ),
            self::POST_TYPE,
            'normal',
            'high'
        );
        add_action( 'save_post_' . self::POST_TYPE, array( __CLASS__, 'save_meta' ), 10, 2 );
    }

    public static function render_meta_box( $post ) {
        wp_nonce_field( 'wr_surat_tugas_save', 'wr_surat_tugas_nonce' );
        $users = get_users( array( 'orderby' => 'display_name', 'order' => 'ASC' ) );
        $user_id = (int) get_post_meta( $post->ID, self::META_USER, true );
        ?>
        <p><label><strong>Petugas</strong></label><br>
            <select name="wr_st_user_id" style="min-width:320px">
                <option value="0">— Pilih pengguna —</option>
                <?php foreach ( $users as $user ) : ?>
                    <option value="<?php echo esc_attr( $user->ID ); ?>" <?php selected( $user_id, $user->ID ); ?>>
                        <?php echo esc_html( $user->display_name . ' (' . $user->user_login . ')' ); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </p>
        <?php self::field( $post, self::META_NUMBER, 'Nomor surat', 'text' ); ?>
        <?php self::field( $post, self::META_DATE, 'Tanggal surat', 'date' ); ?>
        <?php self::field( $post, self::META_DESTINATION, 'Tujuan', 'text' ); ?>
        <?php self::field( $post, self::META_ACTIVITY, 'Kegiatan / tugas', 'textarea' ); ?>
        <?php self::field( $post, self::META_VALID_UNTIL, 'Berlaku sampai', 'date' ); ?>
        <?php self::field( $post, self::META_SIGNER, 'Penandatangan', 'text' ); ?>
        <?php
    }

    private static function field( $post, $key, $label, $type ) {
        $value = get_post_meta( $post->ID, $key, true );
        $field_name = ltrim( $key, '_' );
        echo '<p><label><strong>' . esc_html( $label ) . '</strong></label><br>';
        if ( 'textarea' === $type ) {
            echo '<textarea name="' . esc_attr( $field_name ) . '" rows="3" style="width:100%">' . esc_textarea( $value ) . '</textarea>';
        } else {
            echo '<input type="' . esc_attr( $type ) . '" name="' . esc_attr( $field_name ) . '" value="' . esc_attr( $value ) . '" style="width:100%">';
        }
        echo '</p>';
    }

    public static function save_meta( $post_id, $post ) {
        if ( ! isset( $_POST['wr_surat_tugas_nonce'] )
            || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['wr_surat_tugas_nonce'] ) ), 'wr_surat_tugas_save' )
            || ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE )
            || ! current_user_can( 'edit_post', $post_id )
            || self::POST_TYPE !== $post->post_type ) {
            return;
        }

        $map = array(
            self::META_USER => array( 'wr_st_user_id', 'absint' ),
            self::META_NUMBER => array( 'wr_st_number', 'sanitize_text_field' ),
            self::META_DATE => array( 'wr_st_date', 'sanitize_text_field' ),
            self::META_DESTINATION => array( 'wr_st_destination', 'sanitize_text_field' ),
            self::META_ACTIVITY => array( 'wr_st_activity', 'sanitize_textarea_field' ),
            self::META_VALID_UNTIL => array( 'wr_st_valid_until', 'sanitize_text_field' ),
            self::META_SIGNER => array( 'wr_st_signer', 'sanitize_text_field' ),
        );
        foreach ( $map as $meta_key => $config ) {
            $raw = isset( $_POST[ $config[0] ] ) ? wp_unslash( $_POST[ $config[0] ] ) : '';
            $value = call_user_func( $config[1], $raw );
            update_post_meta( $post_id, $meta_key, $value );
        }
    }

    public static function list_for_user( $user_id ) {
        $posts = get_posts(
            array(
                'post_type' => self::POST_TYPE,
                'post_status' => 'publish',
                'posts_per_page' => 50,
                'orderby' => 'date',
                'order' => 'DESC',
                'meta_key' => self::META_USER,
                'meta_value' => (string) absint( $user_id ),
            )
        );
        $items = array();
        foreach ( $posts as $post ) {
            $items[] = self::payload( $post );
        }
        return $items;
    }

    public static function payload( $post ) {
        return array(
            'id' => (int) $post->ID,
            'title' => $post->post_title,
            'number' => (string) get_post_meta( $post->ID, self::META_NUMBER, true ),
            'date' => (string) get_post_meta( $post->ID, self::META_DATE, true ),
            'destination' => (string) get_post_meta( $post->ID, self::META_DESTINATION, true ),
            'activity' => (string) get_post_meta( $post->ID, self::META_ACTIVITY, true ),
            'valid_until' => (string) get_post_meta( $post->ID, self::META_VALID_UNTIL, true ),
            'download_url' => rest_url( WartaRadar_Media_App::REST_NS . '/surat-tugas/' . $post->ID . '/pdf' ),
        );
    }

    public static function generate_pdf( $post ) {
        $user = get_user_by( 'id', (int) get_post_meta( $post->ID, self::META_USER, true ) );
        $lines = array(
            'WARTARADAR MEDIA',
            'SURAT TUGAS',
            '',
            'Nomor: ' . get_post_meta( $post->ID, self::META_NUMBER, true ),
            'Yang bertugas: ' . ( $user ? $user->display_name : '-' ),
            'Tanggal: ' . get_post_meta( $post->ID, self::META_DATE, true ),
            'Tujuan: ' . get_post_meta( $post->ID, self::META_DESTINATION, true ),
            'Kegiatan: ' . get_post_meta( $post->ID, self::META_ACTIVITY, true ),
            'Berlaku sampai: ' . get_post_meta( $post->ID, self::META_VALID_UNTIL, true ),
            '',
            'Demikian surat tugas ini dibuat untuk dilaksanakan dengan penuh tanggung jawab.',
            '',
            get_post_meta( $post->ID, self::META_SIGNER, true ),
        );
        return self::make_pdf( $lines );
    }

    private static function make_pdf( $lines ) {
        $content = "BT\n/F1 16 Tf\n72 780 Td\n(WARTARADAR MEDIA) Tj\n/F1 13 Tf\n0 -28 Td\n(SURAT TUGAS) Tj\n/F1 10 Tf\n";
        $y = 0;
        foreach ( $lines as $index => $line ) {
            if ( $index < 2 ) {
                continue;
            }
            $safe = self::pdf_escape( self::ascii( $line ) );
            $content .= '0 -' . ( 24 === $index ? 18 : 22 ) . " Td\n(" . $safe . ") Tj\n";
            $y++;
        }
        $content .= "ET";
        $objects = array(
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 4 0 R >> >> /Contents 5 0 R >>',
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
            '<< /Length ' . strlen( $content ) . " >>\nstream\n" . $content . "\nendstream",
        );
        $pdf = "%PDF-1.4\n";
        $offsets = array( 0 );
        foreach ( $objects as $number => $object ) {
            $offsets[] = strlen( $pdf );
            $pdf .= ( $number + 1 ) . " 0 obj\n" . $object . "\nendobj\n";
        }
        $xref = strlen( $pdf );
        $pdf .= "xref\n0 " . ( count( $objects ) + 1 ) . "\n0000000000 65535 f \n";
        for ( $i = 1; $i <= count( $objects ); $i++ ) {
            $pdf .= sprintf( "%010d 00000 n \n", $offsets[ $i ] );
        }
        $pdf .= "trailer\n<< /Size " . ( count( $objects ) + 1 ) . " /Root 1 0 R >>\nstartxref\n" . $xref . "\n%%EOF";
        return $pdf;
    }

    private static function ascii( $text ) {
        $text = remove_accents( (string) $text );
        return preg_replace( '/[^\x20-\x7E]/', '', $text );
    }

    private static function pdf_escape( $text ) {
        return str_replace( array( '\\', '(', ')' ), array( '\\\\', '\\(', '\\)' ), (string) $text );
    }
}
