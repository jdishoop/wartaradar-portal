<?php
/**
 * WartaRadar
 * Footer
 */

$wr_footer_regions = function_exists( 'wrfe_get_regions' )
    ? wrfe_get_regions()
    : array();

$wr_footer_region = static function ( $key ) use ( $wr_footer_regions ) {
    if ( ! isset( $wr_footer_regions[ $key ] ) ) {
        return '';
    }

    $value = trim( (string) $wr_footer_regions[ $key ] );

    return '' !== $value ? $value : '';
};

$wr_footer_intro = $wr_footer_region( 'footer-intro' );
$wr_footer_legal = $wr_footer_region( 'footer-legal' );
$wr_footer_phone = $wr_footer_region( 'footer-phone' );
$wr_footer_email = $wr_footer_region( 'footer-email' );
?>

<!-- IKLAN FOOTER -->
<div class="wr-container">
    <?php wartaradar_render_ad_slot( 'footer', 'wr-ad-slot--footer' ); ?>
</div>

<footer class="wr-footer">

    <div class="wr-container">

        <div class="wr-footer-top">

            <div class="wr-footer-brand">

                <?php
                $custom_logo_id = get_theme_mod( 'custom_logo' );
                $footer_logo_url = '';

                if ( $custom_logo_id ) {
                    $footer_logo_url = wp_get_attachment_image_url(
                        $custom_logo_id,
                        'full'
                    );
                }
                ?>

                <?php if ( $footer_logo_url ) : ?>

                    <a
                        class="wr-footer-logo"
                        href="<?php echo esc_url( home_url( '/' ) ); ?>"
                        aria-label="WartaRadar"
                    >
                        <img
                            src="<?php echo esc_url( $footer_logo_url ); ?>"
                            alt="Logo WartaRadar"
                        >
                    </a>

                <?php endif; ?>

                <p class="wr-footer-slogan">
                    Radar Informasi Terdepan dan Terpercaya
                </p>

                <p class="wr-footer-description">
                    <?php if ( '' !== $wr_footer_intro ) : ?>

                        <?php echo wp_kses_post( $wr_footer_intro ); ?>

                    <?php else : ?>

                        WartaRadar menyajikan informasi aktual, terpercaya,
                        dan berimbang dari berbagai daerah dan bidang.

                    <?php endif; ?>
                </p>

                <?php if ( '' !== $wr_footer_phone || '' !== $wr_footer_email ) : ?>

                    <ul class="wr-footer-contact">

                        <?php if ( '' !== $wr_footer_phone ) : ?>

                            <li>
                                <a href="tel:<?php echo esc_attr( preg_replace( '/[^0-9+]/', '', $wr_footer_phone ) ); ?>">
                                    <?php echo esc_html( $wr_footer_phone ); ?>
                                </a>
                            </li>

                        <?php endif; ?>

                        <?php if ( '' !== $wr_footer_email ) : ?>

                            <li>
                                <a href="mailto:<?php echo esc_attr( antispambot( $wr_footer_email ) ); ?>">
                                    <?php echo esc_html( antispambot( $wr_footer_email ) ); ?>
                                </a>
                            </li>

                        <?php endif; ?>

                    </ul>

                <?php endif; ?>

                <p class="wr-footer-affiliate-title">
                    Affiliate By
                </p>

                <?php
                if (
                    function_exists( 'wrmi_get_footer_affiliates' ) &&
                    function_exists( 'wrmi_get_affiliate_logo' ) &&
                    function_exists( 'wrmi_get_affiliate_website' )
                ) :

                    $wr_footer_affiliates = wrmi_get_footer_affiliates( 12 );

                    if (
                        $wr_footer_affiliates instanceof WP_Query &&
                        $wr_footer_affiliates->have_posts()
                    ) :
                        ?>

                        <div
                            class="wr-footer-affiliates"
                            aria-label="Affiliate WartaRadar"
                        >

                            <?php
                            while ( $wr_footer_affiliates->have_posts() ) :
                                $wr_footer_affiliates->the_post();

                                $wr_affiliate_id = get_the_ID();

                                $wr_affiliate_logo = wrmi_get_affiliate_logo(
                                    $wr_affiliate_id
                                );

                                $wr_affiliate_website = wrmi_get_affiliate_website(
                                    $wr_affiliate_id
                                );

                                if ( empty( $wr_affiliate_logo ) ) {
                                    continue;
                                }
                                ?>

                                <div class="wr-footer-affiliate">

                                    <?php if ( ! empty( $wr_affiliate_website ) ) : ?>

                                        <a
                                            href="<?php echo esc_url( $wr_affiliate_website ); ?>"
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            aria-label="<?php echo esc_attr( get_the_title( $wr_affiliate_id ) ); ?>"
                                        >
                                            <?php
                                            echo wp_kses_post(
                                                $wr_affiliate_logo
                                            );
                                            ?>
                                        </a>

                                    <?php else : ?>

                                        <?php
                                        echo wp_kses_post(
                                            $wr_affiliate_logo
                                        );
                                        ?>

                                    <?php endif; ?>

                                </div>

                                <?php
                            endwhile;

                            wp_reset_postdata();
                            ?>

                        </div>

                    <?php endif; ?>

                <?php endif; ?>

            </div>


            <nav
                class="wr-footer-links"
                aria-label="Navigasi Footer"
            >

                <div class="wr-footer-column">

                    <h2 class="wr-footer-heading">
                        Informasi &amp; Redaksi
                    </h2>

                    <ul class="wr-footer-nav">

                        <li>
                            <a href="<?php echo esc_url( home_url( '/' ) ); ?>">
                                Beranda
                            </a>
                        </li>

                        <li>
                            <a href="<?php echo esc_url( get_permalink( get_page_by_path( 'tentang-kami' ) ) ?: home_url( '/tentang-kami/' ) ); ?>">
                                Tentang Kami
                            </a>
                        </li>

                        <li>
                            <a href="<?php echo esc_url( get_permalink( get_page_by_path( 'redaksi' ) ) ?: home_url( '/redaksi/' ) ); ?>">
                                Redaksi
                            </a>
                        </li>

                        <li>
                            <a href="<?php echo esc_url( get_permalink( get_page_by_path( 'kontak' ) ) ?: home_url( '/kontak/' ) ); ?>">
                                Kontak
                            </a>
                        </li>

                    </ul>

                </div>


                <div class="wr-footer-column">

                    <h2 class="wr-footer-heading">
                        Layanan
                    </h2>

                    <ul class="wr-footer-nav">

                        <li>
                            <a href="<?php echo esc_url( get_permalink( get_page_by_path( 'pasang-iklan' ) ) ?: home_url( '/pasang-iklan/' ) ); ?>">
                                Pasang Iklan
                            </a>
                        </li>

                        <li>
                            <a href="<?php echo esc_url( get_permalink( get_page_by_path( 'kerja-sama-media' ) ) ?: home_url( '/kerja-sama-media/' ) ); ?>">
                                Kerja Sama Media
                            </a>
                        </li>

                        <li>
                            <a href="<?php echo esc_url( get_permalink( get_page_by_path( 'lowongan-kerja' ) ) ?: home_url( '/lowongan-kerja/' ) ); ?>">
                                Lowongan Kerja
                            </a>
                        </li>

                    </ul>

                </div>


                <div class="wr-footer-column">

                    <h2 class="wr-footer-heading">
                        Legal
                    </h2>

                    <ul class="wr-footer-nav">

                        <li>
                            <a href="<?php echo esc_url( get_permalink( get_page_by_path( 'kebijakan-privasi' ) ) ?: home_url( '/kebijakan-privasi/' ) ); ?>">
                                Kebijakan Privasi
                            </a>
                        </li>

                        <li>
                            <a href="<?php echo esc_url( get_permalink( get_page_by_path( 'kode-etik-jurnalistik' ) ) ?: home_url( '/kode-etik-jurnalistik/' ) ); ?>">
                                Kode Etik Jurnalistik
                            </a>
                        </li>

                        <li>
                            <a href="<?php echo esc_url( get_permalink( get_page_by_path( 'pedoman-media-siber' ) ) ?: home_url( '/pedoman-media-siber/' ) ); ?>">
                                Pedoman Media Siber
                            </a>
                        </li>

                        <li>
                            <a href="<?php echo esc_url( get_permalink( get_page_by_path( 'disclaimer' ) ) ?: home_url( '/disclaimer/' ) ); ?>">
                                Disclaimer
                            </a>
                        </li>

                        <li>
                            <a href="<?php echo esc_url( get_permalink( get_page_by_path( 'syarat-ketentuan' ) ) ?: home_url( '/syarat-ketentuan/' ) ); ?>">
                                Syarat &amp; Ketentuan
                            </a>
                        </li>

                    </ul>

                </div>

            </nav>

        </div>


        <div class="wr-footer-bottom">

            <p class="wr-footer-copyright">
                &copy;
                <?php echo esc_html( wp_date( 'Y' ) ); ?>
                WartaRadar. Seluruh hak cipta dilindungi.
            </p>

            <p class="wr-footer-note">
                <?php if ( '' !== $wr_footer_legal ) : ?>

                    <?php echo wp_kses_post( $wr_footer_legal ); ?>

                <?php else : ?>

                    Media informasi dan berita Indonesia.

                <?php endif; ?>
            </p>

        </div>

    </div>

</footer>

<?php wp_footer(); ?>

</body>
</html>
