<?php
/**
 * Pengaturan logo WartaRadar.
 * Menyimpan attachment ID dari Media Library WordPress.
 */

if (!defined('ABSPATH')) {
    exit;
}

add_action('admin_menu', function () {
    add_options_page(
        'Pengaturan Logo WartaRadar',
        'Pengaturan Logo WartaRadar',
        'manage_options',
        'warta-radar-logo',
        'warta_radar_render_logo_settings'
    );
});

add_action('admin_init', function () {
    register_setting(
        'warta_radar_logo_settings',
        'wr_logo_attachment_id',
        array(
            'type' => 'integer',
            'sanitize_callback' => 'absint',
            'default' => 0,
        )
    );

    register_setting(
        'warta_radar_logo_settings',
        'wr_logo_width',
        array(
            'type' => 'integer',
            'sanitize_callback' => function ($value) {
                return min(600, max(60, absint($value)));
            },
            'default' => 180,
        )
    );
});

add_action('admin_enqueue_scripts', function ($hook) {
    if ($hook !== 'settings_page_warta-radar-logo') {
        return;
    }

    wp_enqueue_media();
    wp_enqueue_script('jquery');

    $script = <<<'JS'
jQuery(function ($) {
    let frame;
    const input = $('#wr_logo_attachment_id');
    const preview = $('#wr-logo-preview');

    $('#wr-logo-select').on('click', function (event) {
        event.preventDefault();

        if (frame) {
            frame.open();
            return;
        }

        frame = wp.media({
            title: 'Pilih Logo WartaRadar',
            button: { text: 'Gunakan logo ini' },
            library: { type: 'image' },
            multiple: false
        });

        frame.on('select', function () {
            const item = frame.state().get('selection').first().toJSON();

            input.val(item.id);
            preview.attr('src', item.url).show();
            $('#wr-logo-remove').prop('hidden', false);
        });

        frame.open();
    });

    $('#wr-logo-remove').on('click', function (event) {
        event.preventDefault();
        input.val('0');
        preview.attr('src', '').hide();
        $(this).prop('hidden', true);
    });

    $('#wr_logo_width').on('input change', function () {
        $('#wr-logo-width-value').text($(this).val() + ' px');
        preview.css('width', $(this).val() + 'px');
    });
});
JS;

    wp_add_inline_script('jquery', $script);
});

function warta_radar_render_logo_settings() {
    if (!current_user_can('manage_options')) {
        wp_die(esc_html__('Anda tidak memiliki izin untuk mengakses halaman ini.', 'warta-radar'));
    }

    $logo_id = absint(get_option('wr_logo_attachment_id', 0));
    $logo_url = $logo_id ? wp_get_attachment_image_url($logo_id, 'full') : false;
    $width = min(600, max(60, absint(get_option('wr_logo_width', 180))));

    if (!$logo_url) {
        $logo_url = get_theme_file_uri('logo.png');
    }
    ?>
    <div class="wrap">
        <h1>Pengaturan Logo WartaRadar</h1>
        <p>Atur logo utama untuk header desktop, menu mobile, dan footer situs.</p>

        <form method="post" action="options.php">
            <?php settings_fields('warta_radar_logo_settings'); ?>

            <table class="form-table" role="presentation">
                <tr>
                    <th scope="row">Logo utama</th>
                    <td>
                        <div style="padding:20px;background:#f0f0f1;display:inline-block;max-width:100%;margin-bottom:12px">
                            <img
                                id="wr-logo-preview"
                                src="<?php echo esc_url($logo_url); ?>"
                                alt="Pratinjau logo WartaRadar"
                                style="display:block;width:<?php echo esc_attr((string) $width); ?>px;max-width:100%;height:auto;object-fit:contain"
                            >
                        </div>

                        <input
                            type="hidden"
                            id="wr_logo_attachment_id"
                            name="wr_logo_attachment_id"
                            value="<?php echo esc_attr((string) $logo_id); ?>"
                        >

                        <p>
                            <button type="button" class="button button-primary" id="wr-logo-select">
                                Unggah / Pilih dari Media Library
                            </button>
                            <button
                                type="button"
                                class="button"
                                id="wr-logo-remove"
                                <?php echo $logo_id ? '' : 'hidden'; ?>
                            >Hapus pilihan logo</button>
                        </p>
                        <p class="description">
                            Pilih gambar dari Media Library atau unggah gambar baru.
                            Menghapus pilihan akan mengembalikan logo bawaan tema.
                        </p>
                    </td>
                </tr>

                <tr>
                    <th scope="row"><label for="wr_logo_width">Lebar logo</label></th>
                    <td>
                        <input
                            type="range"
                            id="wr_logo_width"
                            name="wr_logo_width"
                            min="60"
                            max="600"
                            step="10"
                            value="<?php echo esc_attr((string) $width); ?>"
                        >
                        <strong id="wr-logo-width-value"><?php echo esc_html((string) $width); ?> px</strong>
                        <p class="description">
                            Lebar dalam piksel. Tinggi gambar tetap mengikuti proporsi logo.
                        </p>
                    </td>
                </tr>
            </table>

            <?php submit_button('Simpan Pengaturan Logo'); ?>
        </form>
    </div>
    <?php
}