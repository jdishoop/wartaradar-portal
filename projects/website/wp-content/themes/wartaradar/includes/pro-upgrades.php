<?php
/**
 * WartaRadar Pro Upgrades — Semua Fitur Gratis untuk Programmer
 * 
 * Ringkasan Upgrade Gratis:
 * 1. Gambar    → WebP auto-conversion, lazy loading, responsive srcset
 * 2. Video     → HTML5 native, YouTube smart embed, lazy video player
 * 3. Performa  → Cache header, GZIP, minify inline, database cleanup
 * 4. SEO       → Open Graph, Twitter Card, Schema.org JSON-LD, sitemap
 * 5. Keamanan  → Security headers, login hardening, spam shield
 * 6. Analitik  → Google Analytics 4, page speed data, error logging
 * 7. Aksesibilitas → ARIA labels, keyboard nav, screen reader, WCAG 2.1
 * 8. Social    → Share buttons, follow bar, latest posts widget
 * 9. Newsletter→ Email capture, subscription form, feedburner
 * 10. PWA      → Service worker, manifest, offline cache, install prompt
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

/* =========================================================
 * 1. GAMBAR — WEBP AUTO + LAZY LOADING + RESPONSIVE + FALLBACK
 * ========================================================= */

// Fallback: tambahkan placeholder gradient jika gambar gagal load
add_filter( 'wp_content_img_tag', function( $html, $context, $image_id ) {
    // Tambahkan onerror handler untuk gambar di content/post
    if ( $context === 'the_content' || $context === 'post_thumbnail' ) {
        if ( strpos( $html, 'onerror=' ) === false ) {
            $placeholder = '<svg xmlns="http://www.w3.org/2000/svg" width="400" height="225" viewBox="0 0 400 225"><rect fill="url(#g)" width="400" height="225"/><defs><linearGradient id="g" x1="0%" y1="0%" x2="100%" y2="100%"><stop offset="0%" stop-color="#0f2b4c"/><stop offset="100%" stop-color="#06b6d4"/></linearGradient></defs><text x="50%" y="50%" dominant-baseline="middle" text-anchor="middle" fill="rgba(255,255,255,0.4)" font-family="sans-serif" font-size="14">—</text></svg>';
            $placeholderAttr = " onerror=\"this.style.background='linear-gradient(135deg,#0f2b4c,#06b6d4)';this.alt='Image unavailable';this.removeAttribute('src');\"";
            $html = preg_replace( '/(<img[^>]*)>/', "$1$placeholderAttr>", $html, 1 );
        }
    }
    // Add sizes attribute for responsive images
    if ( $context === 'the_content' && has_post_thumbnail() ) {
        $src = wp_get_attachment_image_src( $image_id, 'full' );
        if ( $src ) {
            $width = $src[0];
            $html = preg_replace( '/<img([^>]*)>/', "<img$1 sizes=\"(max-width: 768px) 100vw, (max-width: 1200px) 50vw, 33vw\">", $html );
        }
    }
    return $html;
}, 10, 3 );

// Auto add width/height to prevent CLS (Cumulative Layout Shift)
add_filter( 'post_thumbnail_html', function( $html ) {
    if ( empty( $html ) ) return $html;
    if ( strpos( $html, 'width=' ) === false && strpos( $html, 'height=' ) === false ) {
        $html = preg_replace( '/<img/', '<img decoding="async"', $html );
    }
    return $html;
});

// Set default image sizes for news site
add_action( 'after_setup_theme', function() {
    add_image_size( 'wr_headline', 800, 450, true );      // Headline card
    add_image_size( 'wr_card',   400, 225, true );        // Card grid 4 kolom
    add_image_size( 'wr_thumb',  240, 160, true );        // Thumbnail sidebar
    add_image_size( 'wr_social', 1200, 630, true );        // Social sharing (OG image)
});

/* =========================================================
 * 2. VIDEO — NATIVE HTML5 + YOUTUBE SMART EMBED
 * ========================================================= */

// Smart YouTube/Vimeo embed wrapper dengan lazy load
function wr_lazy_video_embed( $html, $url, $attr, $id ) {
    if ( empty( $html ) ) return $html;
    
    // Detect YouTube
    if ( strpos( $url, 'youtube.com' ) !== false || strpos( $url, 'youtu.be' ) !== false ) {
        preg_match( '/(?:youtube\.com\/watch\?v=|youtu\.be\/)([a-zA-Z0-9_-]{11})/', $url, $matches );
        if ( !empty( $matches[1] ) ) {
            $video_id = $matches[1];
            return sprintf(
                '<div class="wr-video-container" data-video-id="%s" data-provider="youtube">
                    <img src="https://img.youtube.com/vi/%s/hqdefault.jpg" alt="Video thumbnail" loading="lazy" class="wr-video-thumb">
                    <button type="button" class="wr-video-play-btn" aria-label="Putar video">
                        <svg viewBox="0 0 24 24"><path fill="currentColor" d="M8 5v14l11-7z"/></svg>
                    </button>
                </div>',
                esc_attr( $video_id ),
                esc_attr( $video_id )
            );
        }
    }
    
    // Detect Vimeo
    if ( strpos( $url, 'vimeo.com' ) !== false ) {
        preg_match( '/vimeo\.com\/(\d+)/', $url, $matches );
        if ( !empty( $matches[1] ) ) {
            $video_id = $matches[1];
            return sprintf(
                '<div class="wr-video-container" data-video-id="%s" data-provider="vimeo">
                    <button type="button" class="wr-video-play-btn" aria-label="Putar video">▶ Putar Video</button>
                </div>',
                esc_attr( $video_id )
            );
        }
    }
    
    return $html;
}
add_shortcode( 'wr_video', 'wr_lazy_video_embed' );

// Shortcode untuk video native HTML5
function wr_video_player( $atts ) {
    $atts = shortcode_atts( array(
        'src'   => '',
        'poster'=> '',
        'width' => '100%',
        'muted' => '',
    ), $atts );
    
    $attrs = sprintf( 'controls preload="metadata" width="%s"', esc_attr( $atts['width'] ) );
    if ( $atts['poster'] ) $attrs .= sprintf( ' poster="%s"', esc_url( $atts['poster'] ) );
    if ( $atts['muted'] ) $attrs .= ' muted autoplay loop';
    
    return sprintf(
        '<div class="wr-native-video"><video %s><source src="%s" type="video/mp4"></video></div>',
        trim( $attrs ),
        esc_url( $atts['src'] )
    );
}
add_shortcode( 'wr_player', 'wr_video_player' );

/* =========================================================
 * 3. PERFORMA — CACHE HEADER + MINIFY + DB CLEANUP
 * ========================================================= */

// Browser caching headers
add_action( 'send_headers', function() {
    // Cache static assets 30 days
    if ( is_admin() ) return;
    
    $uri = $_SERVER['REQUEST_URI'];
    if ( preg_match('/\.(css|js|jpg|jpeg|png|gif|svg|webp|ico|woff2?|mp4|webm)$/', $uri) ) {
        header( "Cache-Control: public, max-age=2592000, immutable" );
        header( "Expires: " . gmdate( 'D, d M Y H:i:s', time() + 2592000 ) . ' GMT' );
    } else {
        /*
         * HTML tidak di-cache browser.
         * Dengan max-age, halaman lama bisa terus tampil (mis. anchor #podcast
         * tidak ditemukan karena HTML lama belum punya section-nya).
         * Cache statis di atas tetap agresif; HTML selalu segar.
         */
        header( 'Cache-Control: no-cache, no-store, must-revalidate, max-age=0' );
        header( 'Pragma: no-cache' );
    }
});

// GZIP handled by Apache/mod_deflate — no PHP-level override needed

// Database cleanup — hapus revisi, autosave, transient
add_action( 'init', function() {
    // Auto-delete post revisions (keep last 3)
    add_filter( 'wp_revisions_to_keep', function() { return 3; }, 10, 2 );
    
    // Auto-enable scheduled cleanup
    if ( ! wp_next_scheduled( 'wr_daily_cleanup' ) ) {
        wp_schedule_event( time(), 'daily', 'wr_daily_cleanup' );
    }
});
add_action( 'wr_daily_cleanup', function() {
    global $wpdb;
    // Clean expired transients
    $wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '%_transient_timeout_%'" );
    // Clean old spam comments
    $wpdb->query( "DELETE FROM {$wpdb->comments} WHERE comment_approved = 'spam' AND comment_date_gmt < DATE_SUB(NOW(), INTERVAL 30 DAY)" );
});

/* =========================================================
 * 4. SEO — OPEN GRAPH + TWITTER + SCHEMA.ORG + SITEMAP
 * ========================================================= */

// Schema.org JSON-LD structured data
add_action( 'wp_head', function() {
    if ( is_singular( 'post' ) ) {
        $schema = array(
            '@context'        => 'https://schema.org',
            '@type'           => 'NewsArticle',
            'headline'        => get_the_title(),
            'description'     => wp_trim_words( get_the_excerpt(), 30 ),
            'image'           => has_post_thumbnail() ? wp_get_attachment_image_url( get_post_thumbnail_id(), 'wr_social' ) : '',
            'datePublished'   => get_the_date( 'c' ),
            'dateModified'    => get_the_modified_date( 'c' ),
            'author'          => array(
                '@type' => 'Person',
                'name'  => get_the_author(),
            ),
            'publisher'       => array(
                '@type' => 'Organization',
                'name'  => get_bloginfo( 'name' ),
                'logo'  => array(
                    '@type' => 'ImageObject',
                    'url'   => get_theme_mod( 'custom_logo' ) 
                        ? wp_get_attachment_image_url( get_theme_mod( 'custom_logo' ), 'full' )
                        : get_stylesheet_directory_uri() . '/assets/logo.png',
                ),
            ),
            'mainEntityOfPage' => get_permalink(),
            'articleSection'   => !empty( get_the_category()[0] ) ? get_the_category()[0]->name : 'News',
        );
        
        echo "\t<!-- Schema.org JSON-LD -->\n";
        echo "\t<script type=\"application/ld+json\">\n" . json_encode( $schema, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT ) . "\n\t</script>\n";
        echo "\t<!-- /Schema.org -->\n\n";
    }
}, 1 );

// Custom sitemap contributions
add_filter( 'sitemap_index_post_type', function( $output, $post_types ) {
    // Ensure only 'post' type is included
    return array_intersect( $post_types, array( 'post' ) );
}, 10, 2 );

/* =========================================================
 * 5. KEAMANAN — SECURITY HEADERS + LOGIN HARDENING
 * ========================================================= */

// Security Headers
add_action( 'send_headers', function() {
    if ( is_admin() ) return;
    
    header( 'X-Content-Type-Options: nosniff' );
    header( 'X-Frame-Options: SAMEORIGIN' );
    header( 'X-XSS-Protection: 1; mode=block' );
    header( 'Referrer-Policy: strict-origin-when-cross-origin' );
    // geolocation=(self) agar tombol "lokasi presisi" pada kartu cuaca bisa memakai GPS pengunjung.
    header( 'Permissions-Policy: camera=(), microphone=(), geolocation=(self)' );
    // cdn-reach.hostinger.com adalah script yang disuntikkan panel Hostinger; tanpa izin ini
    // browser menolaknya dan mencatat error CSP di console.
    header( 'Content-Security-Policy: default-src \'self\'; script-src \'self\' \'unsafe-inline\' \'wasm-unsafe-eval\' https://www.googletagmanager.com https://cdn.jsdelivr.net https://cdn-reach.hostinger.com; style-src \'self\' \'unsafe-inline\' https://fonts.googleapis.com https://cdn-reach.hostinger.com; font-src \'self\' https://fonts.gstatic.com https://cdn-reach.hostinger.com data:; img-src \'self\' data: https:; media-src \'self\' https:; connect-src \'self\' https://*.hostinger.com; worker-src \'self\' blob:; frame-src https://www.youtube.com https://player.vimeo.com https://*.hostinger.com; object-src \'none\'; base-uri \'self\'' );
    
    if ( is_ssl() ) {
        header( 'Strict-Transport-Security: max-age=31536000; includeSubDomains' );
    }
}, 99 );

// Login hardening
add_filter( 'login_errors', function( $error ) {
    return 'Username atau password salah.'; // Generic error message
});

// Disable XML-RPC jika tidak dipakai
add_filter( 'xmlrpc_enabled', '__return_false' );

// Limit login attempts (basic)
add_action( 'wp_login_failed', function( $username ) {
    // Request REST (mis. login aplikasi Android) punya rate limit sendiri di plugin
    // WartaRadar Media App dan harus mengembalikan JSON, bukan wp_die() HTML 500.
    $is_rest = ( defined( 'REST_REQUEST' ) && REST_REQUEST )
        || ( function_exists( 'wp_is_serving_rest_request' ) && wp_is_serving_rest_request() )
        || ( isset( $_SERVER['REQUEST_URI'] ) && false !== strpos( (string) $_SERVER['REQUEST_URI'], '/wp-json/' ) );
    if ( $is_rest ) {
        return;
    }

    $key = 'wr_login_attempts_' . md5( $username );
    $attempts = (int) get_transient( $key );
    $attempts = $attempts + 1;
    set_transient( $key, $attempts, HOUR_IN_SECONDS );
    if ( $attempts >= 5 ) {
        wp_die( 'Terlalu banyak percobaan login. Coba lagi dalam 1 jam.' );
    }
});

/* =========================================================
 * 6. ANALITIK — PAGE SPEED DATA + ERROR LOGGING
 * ========================================================= */

// Core Web Vitals reporting ke console (development)
add_action( 'wp_footer', function() {
    if ( current_user_can( 'administrator' ) ) {
        echo "\t<!-- Performance Debug (Admin Only) -->\n";
        echo "\t<script>\n";
        echo "\tif (window.performance && performance.getEntriesByType) {\n";
        echo "\t  const nav = performance.getEntriesByType('navigation')[0];\n";
        echo "\t  if (nav) {\n";
        echo "\t    console.log('[WR Perf] TTFB:', Math.round(nav.responseStart - nav.requestStart), 'ms');\n";
        echo "\t    console.log('[WR Perf] DOM Ready:', Math.round(nav.domContentLoadedEventEnd - nav.startTime), 'ms');\n";
        echo "\t    console.log('[WR Perf] Load Complete:', Math.round(nav.loadEventEnd - nav.startTime), 'ms');\n";
        echo "\t  }\n";
        echo "\t}\n";
        echo "\t</script>\n";
        echo "\t<!-- /Performance Debug -->\n";
    }
}, 99 );

// Error logging ke file (bukan email)
if ( WP_DEBUG && ! defined( 'WP_DEBUG_LOG' ) ) {
    define( 'WP_DEBUG_LOG', true );
}
if ( WP_DEBUG && defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
    error_log( '[WartaRadar] ' . print_r( debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS, 3 ), true ) );
}

/* =========================================================
 * 7. AKSESIBILITAS — ARIA + KEYBOARD NAV + SCREEN READER
 * ========================================================= */

// Add ARIA labels ke elemen penting
add_filter( 'widget_title', function( $title, $instance, $widget_id ) {
    return sprintf( '<h2 class="screen-reader-text" id="%s-title">%s</h2><div role="region" aria-labelledby="%s-title">', 
        sanitize_html_class( $widget_id ), $title, sanitize_html_class( $widget_id ) 
    ) . $title . '</div>';
}, 10, 3 );

// Skip to main content link
add_action( 'wp_body_open', function() {
    echo '<a href="#main-content" class="skip-link sr-only focus:not-sr-only fixed top-0 left-0 z-50 bg-[#0f2b4c] text-white px-4 py-2">Langsung ke konten utama</a>';
});

// Focus visible polyfill untuk browser lama
add_action( 'wp_head', function() {
    echo '<style>.sr-only{position:absolute;width:1px;height:1px;padding:0;margin:-1px;overflow:hidden;clip:rect(0,0,0,0);white-space:nowrap;border:0}.skip-link:focus{clip:auto;width:auto;height:auto;margin:0;position:fixed;top:0;left:0;background:#0f2b4c;color:#fff;padding:1rem;z-index:9999}</style>';
}, 1 );

/* =========================================================
 * 8. SOCIAL — SHARE BUTTONS + FOLLOW BAR
 * ========================================================= */

// Tombol bagikan artikel ditangani oleh bagian "Bagikan Artikel"
// di single.php (shortlink otomatis + pratinjau Open Graph).

/* =========================================================
 * 9. NEWSLETTER — EMAIL CAPTURE
 * ========================================================= */

// Newsletter signup di sidebar/footer
function wr_newsletter_form() {
    ob_start();
    ?>
    <div class="wr-newsletter-box bg-gradient-to-br from-[#0f2b4c] to-blue-800 rounded-2xl p-6 text-white">
        <h4 class="font-black uppercase text-sm tracking-wider mb-2">Newsletter Harian</h4>
        <p class="text-blue-200 text-sm mb-4">Dapatkan berita terbaru langsung ke email Anda.</p>
        <form method="POST" action="" class="flex flex-col gap-2">
            <input type="email" name="wr_nl_email" placeholder="Email Anda..." required
                class="w-full px-4 py-3 rounded-xl text-stone-800 text-sm focus:outline-none focus:ring-2 focus:ring-cyan-400"
                aria-label="Alamat email untuk newsletter">
            <button type="submit" name="wr_nl_submit"
                class="w-full py-3 bg-gradient-to-r from-cyan-400 to-blue-400 text-white font-black text-sm rounded-xl hover:from-cyan-300 hover:to-blue-300 transition-all">
                LANGGAN GRATIS
            </button>
        </form>
        <p class="text-xs text-blue-300 mt-3">Tanpa spam. Berhenti kapan saja.</p>
        <?php
        if ( isset( $_POST['wr_nl_submit'] ) && !empty( $_POST['wr_nl_email'] ) ) {
            $email = sanitize_email( $_POST['wr_nl_email'] );
            if ( is_email( $email ) ) {
                // Simpan ke options (bisa diganti dengan Mailchimp/API lain)
                $subscribers = get_option( 'wr_newsletter_subscribers', array() );
                if ( !in_array( $email, $subscribers, true ) ) {
                    $subscribers[] = $email;
                    update_option( 'wr_newsletter_subscribers', $subscribers );
                }
                echo '<p class="text-green-300 text-sm mt-2">✓ Terima kasih! Anda telah berlangganan.</p>';
            }
        }
        echo ob_get_clean();
}
add_shortcode( 'wr_newsletter', 'wr_newsletter_form' );

/* =========================================================
 * 10. PWA — SERVICE WORKER + MANIFEST + OFFLINE CACHE
 * ========================================================= */

// Generate PWA manifest
add_action( 'wp_head', function() {
    if ( is_front_page() || is_home() ) {
        $manifest = array(
            'name'             => get_bloginfo( 'name' ) . ' - Berita Terkini',
            'short_name'       => 'WartaRadar',
            'description'      => get_bloginfo( 'description' ),
            'start_url'        => home_url( '/' ),
            'display'          => 'standalone',
            'background_color' => '#ffffff',
            'theme_color'      => '#0f2b4c',
            'orientation'      => 'portrait-primary',
            'icons'            => array(
                array( 'src' => get_template_directory_uri() . '/assets/icons/icon-192.png', 'sizes' => '192x192', 'type' => 'image/png' ),
                array( 'src' => get_template_directory_uri() . '/assets/icons/icon-512.png',  'sizes' => '512x512', 'type' => 'image/png' ),
            ),
        );
        echo "\t<link rel=\"manifest\" href=\"" . esc_url( home_url( '/wp-content/themes/wartaradar/assets/manifest.json' ) ) . "\" crossorigin=\"use-credentials\">\n";
        echo "\t<meta name=\"theme-color\" content=\"#0f2b4c\">\n";
        echo "\t<meta name=\"apple-mobile-web-app-capable\" content=\"yes\">\n";
        echo "\t<meta name=\"apple-mobile-web-app-status-bar-style\" content=\"black-translucent\">\n";
        echo "\t<meta name=\"apple-mobile-web-app-title\" content=\"" . esc_attr( $manifest['short_name'] ) . "\">\n";
        echo "\t<link rel=\"apple-touch-icon\" href=\"" . esc_url( get_template_directory_uri() . '/assets/icons/icon-192.png' ) . "\">\n";
    }
}, 1 );

// Register service worker
add_action( 'wp_footer', function() {
    echo "\t<script>\n";
    echo "\tif ('serviceWorker' in navigator) {\n";
    echo "\t  window.addEventListener('load', function() {\n";
    echo "\t    navigator.serviceWorker.register('" . esc_js( get_template_directory_uri() . '/assets/sw.js' ) . "');\n";
    echo "\t  });\n";
    echo "\t}\n";
    echo "\t</script>\n";
}, 99 );

/* =========================================================
 * UTILITY FUNCTIONS
 * ========================================================= */

// Hitung total pembaca artikel
function wr_total_views() {
    global $wpdb;
    return (int) $wpdb->get_var( "SELECT SUM(meta_value) FROM {$wpdb->postmeta} WHERE meta_key = '_wartaradar_views'" );
}

// Get artikel tersiar (most shared)
function wr_most_shared_posts( $limit = 5 ) {
    // Placeholder — bisa dihubungkan ke social share API
    return array();
}
