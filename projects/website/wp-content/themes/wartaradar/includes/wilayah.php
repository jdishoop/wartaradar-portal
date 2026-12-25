<?php
/**
 * WartaRadar
 * Filter wilayah Kabupaten Subang untuk quick count Pilkades.
 *
 * Komponen:
 * - Dataset 30 kecamatan, 245 desa, 8 kelurahan (includes/data/subang-wilayah.php).
 * - Selektor wilayah di halaman quick count (kecamatan + desa/kelurahan).
 * - Konteks wilayah untuk JavaScript quick count (menyaring desa yang tampil).
 *
 * Wilayah tidak memakai taxonomy dan tidak menandai artikel; semua data
 * wilayah diambil dari dataset resmi agar ringan di shared hosting.
 *
 * @package WartaRadar
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Dataset wilayah Kabupaten Subang.
 *
 * @return array
 */
function wartaradar_wilayah_data() {

    static $data = null;

    if ( null !== $data ) {
        return $data;
    }

    $file = get_theme_file_path( 'includes/data/subang-wilayah.php' );

    if ( ! file_exists( $file ) ) {
        $data = array(
            'version'   => '0',
            'source'    => '',
            'kecamatan' => array(),
        );

        return $data;
    }

    $loaded = require $file;

    $data = is_array( $loaded )
        ? $loaded
        : array(
            'version'   => '0',
            'source'    => '',
            'kecamatan' => array(),
        );

    return $data;
}

/**
 * Indeks datar wilayah: slug => informasi.
 *
 * @return array
 */
function wartaradar_wilayah_index() {

    static $index = null;

    if ( null !== $index ) {
        return $index;
    }

    $index = array(
        'kecamatan'      => array(),
        'desa'           => array(),
        'kec_desa_slugs' => array(),
        'total'          => 0,
    );

    foreach ( wartaradar_wilayah_data()['kecamatan'] as $kec ) {

        $index['kecamatan'][ $kec['slug'] ] = array(
            'name'     => $kec['name'],
            'slug'     => $kec['slug'],
            'code'     => $kec['code'],
            'type'     => isset( $kec['type'] ) ? $kec['type'] : 'desa',
            'kode_pos' => isset( $kec['kode_pos'] ) ? $kec['kode_pos'] : '',
        );

        $index['kec_desa_slugs'][ $kec['slug'] ] = array( $kec['slug'] );

        foreach ( (array) $kec['desa'] as $desa_name => $desa_slug ) {

            $index['desa'][ $desa_slug ] = array(
                'name'     => $desa_name,
                'slug'     => $desa_slug,
                'kec_name' => $kec['name'],
                'kec_slug' => $kec['slug'],
                'kec_code' => $kec['code'],
                'type'     => isset( $kec['type'] ) ? $kec['type'] : 'desa',
            );

            $index['kec_desa_slugs'][ $kec['slug'] ][] = $desa_slug;
            $index['total']++;
        }
    }

    return $index;
}

/**
 * Normalisasi nama wilayah untuk pencocokan longgar.
 *
 * @param string $name Nama wilayah.
 * @return string
 */
function wartaradar_wilayah_normalize_name( $name ) {
    $name = strtolower( trim( (string) $name ) );
    $name = preg_replace( '/[^a-z0-9]+/', ' ', $name );

    return trim( $name );
}

/* =========================================================
 * WILAYAH AKTIF
 * ========================================================= */

/**
 * Wilayah yang dipilih pengunjung.
 *
 * Sumber parameter (berurutan): wr_desa, wr_kec, wr_wilayah.
 * Nilai `all`, `semua`, atau `0` berarti tanpa filter.
 *
 * @return array Konteks wilayah, atau array kosong bila tidak ada pilihan.
 */
function wartaradar_wilayah_active() {

    static $active = null;

    if ( null !== $active ) {
        return $active;
    }

    $active = array();

    $get_slug = static function ( $key ) {
        if ( ! isset( $_GET[ $key ] ) ) {
            return '';
        }

        $value = wp_unslash( $_GET[ $key ] );
        $value = is_string( $value ) ? sanitize_title( $value ) : '';

        return in_array( $value, array( 'all', 'semua', '0' ), true ) ? '' : $value;
    };

    $desa_slug = $get_slug( 'wr_desa' );
    $kec_slug  = $get_slug( 'wr_kec' );
    $any_slug  = $get_slug( 'wr_wilayah' );

    $slug = $desa_slug ? $desa_slug : ( $kec_slug ? $kec_slug : $any_slug );

    if ( '' === $slug ) {
        return $active;
    }

    $index = wartaradar_wilayah_index();

    if ( isset( $index['desa'][ $slug ] ) ) {

        $info = $index['desa'][ $slug ];

        $active = array(
            'slug'      => $slug,
            'name'      => $info['name'],
            'level'     => 'desa',
            'label'     => 'Desa ' . $info['name'] . ', Kec. ' . $info['kec_name'],
            'kec_name'  => $info['kec_name'],
            'kec_slug'  => $info['kec_slug'],
            'desa_name' => $info['name'],
        );

    } elseif ( isset( $index['kecamatan'][ $slug ] ) ) {

        $info = $index['kecamatan'][ $slug ];

        $active = array(
            'slug'      => $slug,
            'name'      => $info['name'],
            'level'     => 'kecamatan',
            'label'     => 'Kecamatan ' . $info['name'],
            'kec_name'  => $info['name'],
            'kec_slug'  => $slug,
            'desa_name' => '',
        );
    }

    return $active;
}

/**
 * Label wilayah dari slug.
 *
 * @param string $slug Slug wilayah.
 * @return string
 */
function wartaradar_wilayah_label( $slug ) {

    $index = wartaradar_wilayah_index();

    if ( isset( $index['desa'][ $slug ] ) ) {
        $info = $index['desa'][ $slug ];

        return 'Desa ' . $info['name'] . ', Kec. ' . $info['kec_name'];
    }

    if ( isset( $index['kecamatan'][ $slug ] ) ) {
        return 'Kecamatan ' . $index['kecamatan'][ $slug ]['name'];
    }

    return '';
}

/**
 * Konteks wilayah untuk JavaScript quick count.
 *
 * @return array
 */
function wartaradar_wilayah_js_context() {

    $active = wartaradar_wilayah_active();

    if ( empty( $active ) ) {
        return array(
            'active'    => false,
            'level'     => '',
            'label'     => '',
            'kecName'   => '',
            'desaName'  => '',
        );
    }

    return array(
        'active'   => true,
        'level'    => $active['level'],
        'label'    => $active['label'],
        'kecName'  => $active['kec_name'],
        'desaName' => $active['desa_name'],
    );
}

/**
 * URL quick count dengan filter wilayah.
 *
 * @param string $slug Slug wilayah.
 * @return string
 */
function wartaradar_wilayah_url( $slug = '', $base = '' ) {

    $url = '' !== $base ? $base : home_url( '/' );

    if ( '' === $slug ) {
        return $url;
    }

    return add_query_arg( 'wr_wilayah', rawurlencode( $slug ), $url );
}

/* =========================================================
 * SELEKTOR
 * ========================================================= */

/**
 * Data wilayah versi ringkas untuk JavaScript.
 *
 * @return array
 */
function wartaradar_wilayah_js_data() {

    $out = array();

    foreach ( wartaradar_wilayah_data()['kecamatan'] as $kec ) {

        $desa = array();

        foreach ( (array) $kec['desa'] as $desa_name => $desa_slug ) {
            $desa[] = array(
                's' => $desa_slug,
                'n' => $desa_name,
            );
        }

        $out[] = array(
            's' => $kec['slug'],
            'n' => $kec['name'],
            'd' => $desa,
        );
    }

    return $out;
}

/**
 * Cetak komponen selektor wilayah.
 *
 * @param array $args context, title, lead, action.
 */
function wartaradar_wilayah_render_selector( $args = array() ) {

    $data = wartaradar_wilayah_data();

    if ( empty( $data['kecamatan'] ) ) {
        return;
    }

    $active = wartaradar_wilayah_active();

    $args = wp_parse_args(
        $args,
        array(
            'context' => 'quick-count',
            'title'   => 'Pilih Wilayah',
            'lead'    => 'Tampilkan quick count Pilkades sesuai kecamatan atau desa/kelurahan di Kabupaten Subang.',
            'action'  => get_permalink() ? get_permalink() : home_url( '/' ),
        )
    );

    $index = wartaradar_wilayah_index();

    $kec_value  = '';
    $desa_value = '';

    if ( ! empty( $active ) ) {
        $kec_value = $active['kec_slug'];

        if ( 'desa' === $active['level'] ) {
            $desa_value = $active['slug'];
        }
    }

    $total_desa = (int) $index['total'];
    $reset_url  = wartaradar_wilayah_url( '', $args['action'] );
    ?>
    <section class="wr-wilayah wr-wilayah--<?php echo esc_attr( $args['context'] ); ?>" aria-labelledby="wr-wilayah-title">

        <div class="wr-wilayah__intro">
            <span class="wr-wilayah__icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0Z"></path>
                    <circle cx="12" cy="10" r="3"></circle>
                </svg>
            </span>
            <div>
                <h2 class="wr-wilayah__title" id="wr-wilayah-title"><?php echo esc_html( $args['title'] ); ?></h2>
                <p class="wr-wilayah__lead"><?php echo esc_html( $args['lead'] ); ?></p>
            </div>
        </div>

        <form class="wr-wilayah__form" method="get" action="<?php echo esc_url( $args['action'] ); ?>" data-wr-wilayah-form>
            <div class="wr-wilayah__field">
                <label for="wr-wilayah-kec">Kecamatan</label>
                <select id="wr-wilayah-kec" name="wr_kec" data-wr-wilayah-kec>
                    <option value="">Semua kecamatan</option>
                    <?php foreach ( $data['kecamatan'] as $kec ) : ?>
                        <option value="<?php echo esc_attr( $kec['slug'] ); ?>" <?php selected( $kec_value, $kec['slug'] ); ?>>
                            <?php echo esc_html( $kec['name'] ); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="wr-wilayah__field">
                <label for="wr-wilayah-desa">Desa / Kelurahan</label>
                <select id="wr-wilayah-desa" name="wr_desa" data-wr-wilayah-desa>
                    <option value="">Semua desa</option>
                    <?php if ( $kec_value && isset( $index['kecamatan'][ $kec_value ] ) ) : ?>
                        <?php
                        foreach ( $data['kecamatan'] as $kec ) :
                            if ( $kec['slug'] !== $kec_value ) {
                                continue;
                            }

                            foreach ( (array) $kec['desa'] as $desa_name => $desa_slug ) :
                                ?>
                                <option value="<?php echo esc_attr( $desa_slug ); ?>" <?php selected( $desa_value, $desa_slug ); ?>>
                                    <?php echo esc_html( $desa_name ); ?>
                                </option>
                                <?php
                            endforeach;
                        endforeach;
                        ?>
                    <?php endif; ?>
                </select>
                <p class="wr-wilayah__hint" data-wr-wilayah-hint<?php echo $kec_value ? ' hidden' : ''; ?>>
                    Pilih kecamatan dulu untuk melihat daftar desa.
                </p>
            </div>

            <div class="wr-wilayah__actions">
                <button type="submit" class="wr-wilayah__submit">Tampilkan</button>
                <a class="wr-wilayah__reset" href="<?php echo esc_url( $reset_url ); ?>">Semua wilayah</a>
            </div>
        </form>

        <?php if ( ! empty( $active ) ) : ?>
            <p class="wr-wilayah__active" data-wr-wilayah-active>
                <span class="wr-wilayah__badge">Wilayah aktif</span>
                <strong><?php echo esc_html( $active['label'] ); ?></strong>
                <a href="<?php echo esc_url( $reset_url ); ?>">Hapus filter</a>
            </p>
        <?php else : ?>
            <p class="wr-wilayah__meta">
                <?php echo esc_html( count( $data['kecamatan'] ) ); ?> kecamatan &middot;
                <?php echo esc_html( $total_desa ); ?> desa/kelurahan &middot;
                sumber data Permendagri via Wikipedia
            </p>
        <?php endif; ?>

        <script type="application/json" data-wr-wilayah-json><?php echo wp_json_encode( wartaradar_wilayah_js_data() ); ?></script>
    </section>
    <?php
}
