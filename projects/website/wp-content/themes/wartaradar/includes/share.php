<?php
/**
 * WartaRadar - Shortlink & Pratinjau Bagikan
 *
 * - Shortlink otomatis: /s/{ID}
 * - Gambar pratinjau (Open Graph) 1200x630 dengan foto berita + logo WartaRadar
 * - Meta tag agar tampil rapi saat dibagikan ke WhatsApp, Facebook, X, dll.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}


/* =========================================================
 * SHORTLINK
 * ========================================================= */

/**
 * URL shortlink sebuah artikel.
 *
 * @param int $post_id ID artikel.
 * @return string
 */
function wartaradar_get_post_shortlink( $post_id = 0 ) {

    $post_id = $post_id ? (int) $post_id : (int) get_the_ID();

    if ( ! $post_id ) {
        return '';
    }

    $post = get_post( $post_id );

    if ( ! $post || 'publish' !== $post->post_status ) {
        return '';
    }

    return home_url( '/s/' . $post_id . '/' );
}

/**
 * Daftarkan rewrite shortlink dan endpoint gambar pratinjau.
 */
function wartaradar_register_share_routes() {

    add_rewrite_rule(
        '^s/([0-9]+)/?$',
        'index.php?p=$matches[1]&wartaradar_short=1',
        'top'
    );

    add_rewrite_rule(
        '^og/([0-9]+)\.jpg$',
        'index.php?wartaradar_og=$matches[1]',
        'top'
    );

    $version = '2026-11-10-2';

    if ( get_option( 'wartaradar_share_routes' ) !== $version ) {

        flush_rewrite_rules( false );

        update_option( 'wartaradar_share_routes', $version, false );
    }
}
add_action( 'init', 'wartaradar_register_share_routes', 5 );

/**
 * Daftarkan query var.
 *
 * @param array $vars Query vars.
 * @return array
 */
function wartaradar_share_query_vars( $vars ) {

    $vars[] = 'wartaradar_short';
    $vars[] = 'wartaradar_og';

    return $vars;
}
add_filter( 'query_vars', 'wartaradar_share_query_vars' );

/**
 * Jangan alihkan shortlink ke permalink panjang.
 *
 * @param string|false $redirect  URL pengalihan.
 * @param string       $requested URL yang diminta.
 * @return string|false
 */
function wartaradar_share_disable_canonical( $redirect, $requested ) {

    if ( get_query_var( 'wartaradar_short' ) || '' !== get_query_var( 'wartaradar_og' ) ) {
        return false;
    }

    return $redirect;
}
add_filter( 'redirect_canonical', 'wartaradar_share_disable_canonical', 10, 2 );

/**
 * Gunakan shortlink saat WordPress meminta shortlink.
 *
 * @param string|false $shortlink   Shortlink bawaan.
 * @param int          $id          ID post.
 * @param string       $context     Konteks.
 * @param bool         $allow_slugs Boleh memakai slug.
 * @return string|false
 */
function wartaradar_filter_shortlink( $shortlink, $id, $context, $allow_slugs ) {

    $post = get_post( $id );

    if (
        $post &&
        'publish' === $post->post_status &&
        in_array( $post->post_type, array( 'post', 'page' ), true )
    ) {
        return wartaradar_get_post_shortlink( $post->ID );
    }

    return $shortlink;
}
add_filter( 'pre_get_shortlink', 'wartaradar_filter_shortlink', 10, 4 );


/* =========================================================
 * GAMBAR PRATINJAU (OPEN GRAPH)
 * ========================================================= */

/**
 * URL gambar pratinjau untuk sebuah artikel.
 * ID 0 menghasilkan kartu brand bawaan.
 *
 * @param int $post_id ID artikel.
 * @return string
 */
function wartaradar_get_og_image_url( $post_id = 0 ) {

    $post_id = $post_id ? (int) $post_id : 0;

    return home_url( '/og/' . $post_id . '.jpg' );
}

/**
 * Lokasi cache gambar pratinjau.
 *
 * @param int $post_id ID artikel.
 * @return string
 */
function wartaradar_get_og_cache_file( $post_id ) {

    $uploads = wp_upload_dir();

    $dir = trailingslashit( $uploads['basedir'] ) . 'wartaradar-share';

    if ( ! file_exists( $dir ) ) {
        wp_mkdir_p( $dir );
    }

    return trailingslashit( $dir ) . 'og-' . (int) $post_id . '.jpg';
}

/**
 * Sajikan gambar pratinjau (dipanggil dari template_redirect).
 *
 * @param int $post_id ID artikel, 0 untuk kartu brand.
 */
function wartaradar_serve_og_image( $post_id ) {

    $post = $post_id ? get_post( $post_id ) : null;

    if ( $post_id && ( ! $post || 'publish' !== $post->post_status ) ) {
        status_header( 404 );
        nocache_headers();
        exit;
    }

    $file = wartaradar_get_og_cache_file( $post_id );

    if ( file_exists( $file ) ) {

        $source = $post_id ? wartaradar_get_share_image_path( $post_id ) : '';
        $logo   = wartaradar_get_share_logo_path();

        $stale = ( $source && filemtime( $source ) > filemtime( $file ) )
            || ( $logo && filemtime( $logo ) > filemtime( $file ) );

        if ( $stale ) {
            @unlink( $file );
        }
    }

    if ( ! file_exists( $file ) ) {

        if ( ! wartaradar_generate_og_image( $post_id, $file ) ) {

            $fallback = $post ? get_the_post_thumbnail_url( $post, 'large' ) : '';

            if ( $fallback ) {
                wp_redirect( $fallback, 302 );
            } else {
                status_header( 404 );
            }

            exit;
        }
    }

    header( 'Content-Type: image/jpeg' );
    header( 'Cache-Control: public, max-age=86400' );
    header( 'Content-Length: ' . filesize( $file ) );

    readfile( $file );
    exit;
}
add_action(
    'template_redirect',
    function () {

        $og = get_query_var( 'wartaradar_og' );

        if ( null !== $og && '' !== $og ) {
            wartaradar_serve_og_image( (int) $og );
        }
    },
    1
);

/**
 * Ubah URL unggahan menjadi path lokal bila filenya ada.
 *
 * @param string $url URL gambar.
 * @return string
 */
function wartaradar_url_to_local_path( $url ) {

    if ( ! $url ) {
        return '';
    }

    $uploads = wp_upload_dir();

    $base_url = set_url_scheme( $uploads['baseurl'], 'http' );
    $url      = set_url_scheme( $url, 'http' );

    if ( 0 !== strpos( $url, $base_url ) ) {
        return '';
    }

    $relative = ltrim( substr( $url, strlen( $base_url ) ), '/\\' );
    $path     = trailingslashit( $uploads['basedir'] ) . str_replace( '/', DIRECTORY_SEPARATOR, $relative );

    return file_exists( $path ) ? $path : '';
}

/**
 * Path gambar lokal yang mewakili artikel: featured image,
 * atau gambar pertama di dalam konten.
 *
 * @param int $post_id ID artikel.
 * @return string
 */
function wartaradar_get_share_image_path( $post_id ) {

    $thumb_id = (int) get_post_thumbnail_id( $post_id );

    if ( $thumb_id ) {

        $path = get_attached_file( $thumb_id );

        if ( $path && file_exists( $path ) ) {
            return $path;
        }
    }

    $content = (string) get_post_field( 'post_content', $post_id );

    if ( '' === $content ) {
        return '';
    }

    if ( preg_match( '/wp-image-(\d+)/', $content, $matches ) ) {

        $path = get_attached_file( (int) $matches[1] );

        if ( $path && file_exists( $path ) ) {
            return $path;
        }
    }

    if ( preg_match( '/<img[^>]+src=["\']([^"\']+)["\']/i', $content, $matches ) ) {

        $attachment_id = attachment_url_to_postid( $matches[1] );

        if ( $attachment_id ) {

            $path = get_attached_file( $attachment_id );

            if ( $path && file_exists( $path ) ) {
                return $path;
            }
        }

        $path = wartaradar_url_to_local_path( $matches[1] );

        if ( $path ) {
            return $path;
        }
    }

    return '';
}

/**
 * Path file logo yang dipakai di gambar pratinjau.
 *
 * @return string
 */
function wartaradar_get_share_logo_path() {

    $candidates = array();

    $logo_id = (int) get_theme_mod( 'custom_logo' );

    if ( $logo_id ) {
        $candidates[] = get_attached_file( $logo_id );
    }

    $icon_id = (int) get_option( 'site_icon' );

    if ( $icon_id ) {
        $candidates[] = get_attached_file( $icon_id );
    }

    foreach ( $candidates as $candidate ) {

        if ( $candidate && file_exists( $candidate ) ) {
            return $candidate;
        }
    }

    return '';
}

/**
 * Muat gambar ke resource GD.
 *
 * @param string $path Path gambar.
 * @return resource|GdImage|null
 */
function wartaradar_gd_load_image( $path ) {

    if ( ! $path || ! file_exists( $path ) ) {
        return null;
    }

    $info = @getimagesize( $path );

    if ( ! $info ) {
        return null;
    }

    switch ( $info[2] ) {

        case IMAGETYPE_JPEG:
            return @imagecreatefromjpeg( $path );

        case IMAGETYPE_PNG:
            return @imagecreatefrompng( $path );

        case IMAGETYPE_GIF:
            return @imagecreatefromgif( $path );

        case IMAGETYPE_WEBP:
            return function_exists( 'imagecreatefromwebp' )
                ? @imagecreatefromwebp( $path )
                : null;
    }

    return null;
}

/**
 * Kotak membulat.
 *
 * @param resource|GdImage $image  Kanvas.
 * @param int              $x1     Kiri.
 * @param int              $y1     Atas.
 * @param int              $x2     Kanan.
 * @param int              $y2     Bawah.
 * @param int              $radius Radius sudut.
 * @param int              $color  Warna.
 */
function wartaradar_gd_round_rect( $image, $x1, $y1, $x2, $y2, $radius, $color ) {

    imagefilledrectangle( $image, $x1 + $radius, $y1, $x2 - $radius, $y2, $color );
    imagefilledrectangle( $image, $x1, $y1 + $radius, $x2, $y2 - $radius, $color );

    imagefilledellipse( $image, $x1 + $radius, $y1 + $radius, $radius * 2, $radius * 2, $color );
    imagefilledellipse( $image, $x2 - $radius, $y1 + $radius, $radius * 2, $radius * 2, $color );
    imagefilledellipse( $image, $x1 + $radius, $y2 - $radius, $radius * 2, $radius * 2, $color );
    imagefilledellipse( $image, $x2 - $radius, $y2 - $radius, $radius * 2, $radius * 2, $color );
}

/**
 * Tempelkan logo di atas badge putih.
 *
 * @param resource|GdImage $canvas    Kanvas.
 * @param string           $logo_path Path logo.
 * @param int              $x         Posisi kiri badge.
 * @param int              $y         Posisi atas badge.
 * @param int              $max_w     Lebar maksimum logo.
 * @param int              $max_h     Tinggi maksimum logo.
 * @return bool
 */
function wartaradar_gd_draw_logo( $canvas, $logo_path, $x, $y, $max_w, $max_h ) {

    $logo = wartaradar_gd_load_image( $logo_path );

    if ( ! $logo ) {
        return false;
    }

    $logo_w = imagesx( $logo );
    $logo_h = imagesy( $logo );

    if ( $logo_w < 1 || $logo_h < 1 ) {
        imagedestroy( $logo );
        return false;
    }

    $scale = min( $max_w / $logo_w, $max_h / $logo_h );

    $draw_w = max( 1, (int) round( $logo_w * $scale ) );
    $draw_h = max( 1, (int) round( $logo_h * $scale ) );

    imagealphablending( $canvas, true );
    imagecopyresampled(
        $canvas,
        $logo,
        $x,
        $y,
        0,
        0,
        $draw_w,
        $draw_h,
        $logo_w,
        $logo_h
    );

    imagedestroy( $logo );

    return true;
}

/**
 * Latar gradasi biru untuk kartu brand.
 *
 * @param resource|GdImage $canvas Kanvas.
 * @param int              $width  Lebar.
 * @param int              $height Tinggi.
 */
function wartaradar_gd_brand_background( $canvas, $width, $height ) {

    $from = array( 0, 43, 92 );
    $to   = array( 10, 111, 209 );

    for ( $y = 0; $y < $height; $y++ ) {

        $t = $y / max( 1, $height - 1 );

        $color = imagecolorallocate(
            $canvas,
            (int) round( $from[0] + ( $to[0] - $from[0] ) * $t ),
            (int) round( $from[1] + ( $to[1] - $from[1] ) * $t ),
            (int) round( $from[2] + ( $to[2] - $from[2] ) * $t )
        );

        imageline( $canvas, 0, $y, $width, $y, $color );
    }

    // Ornamen radar.
    $cx = $width - 90;
    $cy = 90;

    imagesetthickness( $canvas, 3 );

    for ( $i = 1; $i <= 4; $i++ ) {

        $radius = 90 * $i;
        $color  = imagecolorallocatealpha( $canvas, 255, 255, 255, 118 );

        imageellipse( $canvas, $cx, $cy, $radius * 2, $radius * 2, $color );
    }

    imagesetthickness( $canvas, 1 );

    // Aksen merah.
    $accent = imagecolorallocate( $canvas, 216, 31, 42 );

    imagefilledrectangle( $canvas, 0, 0, $width, 10, $accent );
}

/**
 * Gradasi gelap di bagian bawah foto.
 *
 * @param resource|GdImage $canvas Kanvas.
 * @param int              $width  Lebar.
 * @param int              $height Tinggi.
 */
function wartaradar_gd_bottom_gradient( $canvas, $width, $height ) {

    $start = (int) round( $height * 0.52 );

    for ( $y = $start; $y < $height; $y++ ) {

        $t = ( $y - $start ) / max( 1, $height - $start );

        $alpha = (int) round( 127 - ( 118 * $t ) );

        $color = imagecolorallocatealpha( $canvas, 4, 18, 34, $alpha );

        imageline( $canvas, 0, $y, $width, $y, $color );
    }
}

/**
 * Buat gambar pratinjau 1200x630.
 *
 * @param int    $post_id ID artikel (0 = kartu brand).
 * @param string $file    Path tujuan.
 * @return bool
 */
function wartaradar_generate_og_image( $post_id, $file ) {

    if ( ! extension_loaded( 'gd' ) ) {
        return false;
    }

    $width  = 1200;
    $height = 630;

    $canvas = imagecreatetruecolor( $width, $height );

    if ( ! $canvas ) {
        return false;
    }

    imagealphablending( $canvas, true );

    $logo_path = wartaradar_get_share_logo_path();

    $thumb_path = $post_id ? wartaradar_get_share_image_path( $post_id ) : '';

    $photo = $thumb_path ? wartaradar_gd_load_image( $thumb_path ) : null;

    if ( $photo ) {

        $src_w = imagesx( $photo );
        $src_h = imagesy( $photo );

        $src_ratio = $src_w / max( 1, $src_h );
        $dst_ratio = $width / $height;

        if ( $src_ratio > $dst_ratio ) {

            $crop_h = $src_h;
            $crop_w = (int) round( $src_h * $dst_ratio );
            $src_x  = (int) round( ( $src_w - $crop_w ) / 2 );
            $src_y  = 0;

        } else {

            $crop_w = $src_w;
            $crop_h = (int) round( $src_w / $dst_ratio );
            $src_x  = 0;
            $src_y  = (int) round( ( $src_h - $crop_h ) / 2 );
        }

        imagecopyresampled(
            $canvas,
            $photo,
            0,
            0,
            $src_x,
            $src_y,
            $width,
            $height,
            $crop_w,
            $crop_h
        );

        imagedestroy( $photo );

        wartaradar_gd_bottom_gradient( $canvas, $width, $height );

        if ( $logo_path ) {

            $badge_x = 40;
            $badge_h = 104;
            $badge_w = 348;
            $badge_y = $height - 40 - $badge_h;

            $shadow = imagecolorallocatealpha( $canvas, 0, 0, 0, 100 );
            wartaradar_gd_round_rect(
                $canvas,
                $badge_x + 3,
                $badge_y + 4,
                $badge_x + $badge_w + 3,
                $badge_y + $badge_h + 4,
                16,
                $shadow
            );

            $white = imagecolorallocate( $canvas, 255, 255, 255 );
            wartaradar_gd_round_rect(
                $canvas,
                $badge_x,
                $badge_y,
                $badge_x + $badge_w,
                $badge_y + $badge_h,
                16,
                $white
            );

            wartaradar_gd_draw_logo(
                $canvas,
                $logo_path,
                $badge_x + 24,
                $badge_y + 16,
                $badge_w - 48,
                $badge_h - 32
            );
        }

    } else {

        wartaradar_gd_brand_background( $canvas, $width, $height );

        if ( $logo_path ) {

            $badge_w = 660;
            $badge_h = 190;
            $badge_x = (int) round( ( $width - $badge_w ) / 2 );
            $badge_y = (int) round( ( $height - $badge_h ) / 2 );

            $shadow = imagecolorallocatealpha( $canvas, 0, 0, 0, 92 );
            wartaradar_gd_round_rect(
                $canvas,
                $badge_x + 4,
                $badge_y + 6,
                $badge_x + $badge_w + 4,
                $badge_y + $badge_h + 6,
                26,
                $shadow
            );

            $white = imagecolorallocate( $canvas, 255, 255, 255 );
            wartaradar_gd_round_rect(
                $canvas,
                $badge_x,
                $badge_y,
                $badge_x + $badge_w,
                $badge_y + $badge_h,
                26,
                $white
            );

            wartaradar_gd_draw_logo(
                $canvas,
                $logo_path,
                $badge_x + 50,
                $badge_y + 35,
                $badge_w - 100,
                $badge_h - 70
            );
        }
    }

    $saved = imagejpeg( $canvas, $file, 84 );

    imagedestroy( $canvas );

    return $saved && file_exists( $file ) && filesize( $file ) > 0;
}


/* =========================================================
 * META TAG BAGIKAN
 * ========================================================= */

/**
 * Deskripsi ringkas untuk pratinjau bagikan.
 *
 * @param int $post_id ID artikel.
 * @return string
 */
function wartaradar_get_share_description( $post_id = 0 ) {

    $post = $post_id ? get_post( $post_id ) : null;

    if ( ! $post ) {
        return (string) get_bloginfo( 'description' );
    }

    $text = $post->post_excerpt ? $post->post_excerpt : $post->post_content;

    $text = strip_shortcodes( $text );
    $text = wp_strip_all_tags( $text );
    $text = html_entity_decode( $text, ENT_QUOTES, 'UTF-8' );
    $text = trim( preg_replace( '/\s+/u', ' ', $text ) );

    $limit = 160;

    if ( function_exists( 'mb_strlen' ) && mb_strlen( $text, 'UTF-8' ) > $limit ) {
        $text = mb_substr( $text, 0, $limit - 1, 'UTF-8' ) . "\xE2\x80\xA6";
    }

    return $text;
}

/**
 * Cetak meta Open Graph / Twitter Card.
 */
function wartaradar_output_share_meta() {

    if ( is_admin() || is_feed() ) {
        return;
    }

    $site_name = get_bloginfo( 'name' );

    if ( is_singular() ) {

        $post_id = (int) get_queried_object_id();

        $title   = get_the_title( $post_id );
        $desc    = wartaradar_get_share_description( $post_id );
        $url     = get_permalink( $post_id );
        $type    = is_single() ? 'article' : 'website';
        $image   = wartaradar_get_og_image_url( $post_id );
        $section = '';
        $tags    = array();

        if ( is_single() ) {

            $categories = get_the_category( $post_id );

            if ( ! empty( $categories ) ) {
                $section = $categories[0]->name;
            }

            $post_tags = get_the_tags( $post_id );

            if ( ! empty( $post_tags ) ) {
                $tags = wp_list_pluck( $post_tags, 'name' );
            }
        }

        $published = get_the_date( 'c', $post_id );
        $modified  = get_the_modified_date( 'c', $post_id );

    } else {

        $title     = $site_name;
        $desc      = get_bloginfo( 'description' );
        $url       = home_url( '/' );
        $type      = 'website';
        $image     = wartaradar_get_og_image_url( 0 );
        $section   = '';
        $tags      = array();
        $published = '';
        $modified  = '';
    }

    ?>
    <meta property="og:locale" content="id_ID" />
    <meta property="og:type" content="<?php echo esc_attr( $type ); ?>" />
    <meta property="og:site_name" content="<?php echo esc_attr( $site_name ); ?>" />
    <meta property="og:title" content="<?php echo esc_attr( $title ); ?>" />
    <meta property="og:description" content="<?php echo esc_attr( $desc ); ?>" />
    <meta property="og:url" content="<?php echo esc_url( $url ); ?>" />
    <meta property="og:image" content="<?php echo esc_url( $image ); ?>" />
    <?php if ( is_ssl() ) : ?>
        <meta property="og:image:secure_url" content="<?php echo esc_url( set_url_scheme( $image, 'https' ) ); ?>" />
    <?php endif; ?>
    <meta property="og:image:type" content="image/jpeg" />
    <meta property="og:image:width" content="1200" />
    <meta property="og:image:height" content="630" />
    <meta property="og:image:alt" content="<?php echo esc_attr( $title ); ?>" />
    <meta name="twitter:card" content="summary_large_image" />
    <meta name="twitter:title" content="<?php echo esc_attr( $title ); ?>" />
    <meta name="twitter:description" content="<?php echo esc_attr( $desc ); ?>" />
    <meta name="twitter:image" content="<?php echo esc_url( $image ); ?>" />
    <?php if ( $published ) : ?>
        <meta property="article:published_time" content="<?php echo esc_attr( $published ); ?>" />
    <?php endif; ?>
    <?php if ( $modified ) : ?>
        <meta property="article:modified_time" content="<?php echo esc_attr( $modified ); ?>" />
    <?php endif; ?>
    <?php if ( $section ) : ?>
        <meta property="article:section" content="<?php echo esc_attr( $section ); ?>" />
    <?php endif; ?>
    <?php foreach ( $tags as $tag_name ) : ?>
        <meta property="article:tag" content="<?php echo esc_attr( $tag_name ); ?>" />
    <?php endforeach; ?>
    <?php
}
add_action( 'wp_head', 'wartaradar_output_share_meta', 5 );
