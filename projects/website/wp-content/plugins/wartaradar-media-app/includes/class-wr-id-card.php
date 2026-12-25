<?php
/**
 * Generator Kartu Tanda Pengenal (ID Card) Jurnalis WartaRadar.
 *
 * Data diambil dari Google Sheet pendaftaran jurnalis (live, dengan cache),
 * lalu dicocokkan ke akun WordPress. Tampilan kartu mengikuti model kartu
 * yang sudah diterbitkan sebelumnya (contoh: andrew-id.pdf).
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class WartaRadar_ID_Card {

    const SHEET_ID       = '1Un8fgINvBz5aA7GRRZ64IlggaxPz98eD5igRtSdz4TE';
    const SHEET_TRANSIENT = 'wartaradar_app_sheet_records_v1';
    const SHEET_TTL      = 21600; // 6 jam.
    const OPTION_MAP     = 'wartaradar_app_card_map';

    // Geometri halaman cetak (pt), sama dengan file ID card yang sudah terbit.
    const PAGE_W_PT = 516.0;
    const PAGE_H_PT = 728.25;
    const SCALE     = 2.7777777778; // 200 dpi / 72 (lebih aman untuk memori lokal; halaman PDF tetap 516x728.25pt).

    const CARD_W = 400;
    const CARD_H = 615;

    const FRONT_ORIGINS_PT = array(
        array( 21.14, 380.27 ),
        array( 186.14, 380.27 ),
        array( 351.02, 380.27 ),
    );

    const BACK_ORIGINS_PT = array(
        array( 20.87, 127.85 ),
        array( 185.87, 127.85 ),
        array( 350.75, 127.85 ),
    );

    // Posisi relatif elemen pada kartu depan (pt, relatif origin kartu).
    const PHOTO_RECT  = array( 3.70, 41.99, 63.61, 75.88 );
    const QR_RECT     = array( 87.93, 93.52, 38.36, 38.36 );
    const BARCODE_RECT = array( 45.40, 185.74, 94.40, 21.58 );

    const BACK_QR_RECT = array( 86.15, 103.47, 49.53, 49.53 );

    // Posisi teks (pt): x, baseline y, ukuran font pt, gaya.
    const TEXT_ID      = array( 83.28, 138.71, 6.00, 'bold' );
    const TEXT_NAME    = array( 45.24, 151.91, 6.96, 'bold' );
    const TEXT_NAME_L  = array( 11.02, 152.51, 6.96, 'regular' );
    const TEXT_JAB     = array( 46.20, 164.15, 6.96, 'bold' );
    const TEXT_JAB_L   = array( 10.90, 164.15, 6.96, 'regular' );
    const TEXT_EXP     = array( 94.44, 183.61, 6.96, 'regular' );

    const NAME_LABEL  = 'NAMA      :';
    const JABATAN_LBL = 'JABATAN :';

    /**
     * Direktori aset.
     */
    public static function assets_dir( $sub = '' ) {
        $dir = dirname( __DIR__ ) . '/assets/id-card';
        return '' === $sub ? $dir : $dir . '/' . ltrim( $sub, '/' );
    }

    /**
     * URL aset.
     */
    public static function assets_url( $sub = '' ) {
        $rel = 'assets/id-card' . ( '' === $sub ? '' : '/' . ltrim( $sub, '/' ) );
        return plugins_url( $rel, dirname( __DIR__ ) . '/wartaradar-media-app.php' );
    }

    /**
     * Ambil data jurnalis dari Google Sheet (CSV gviz), fallback ke snapshot lokal.
     *
     * @return array<int,array<string,string>>
     */
    public static function records( $force = false ) {
        if ( ! $force ) {
            $cached = get_transient( self::SHEET_TRANSIENT );
            if ( is_array( $cached ) && ! empty( $cached ) ) {
                return $cached;
            }
        }

        $csv = self::fetch_sheet_csv();

        if ( '' === $csv ) {
            $local = self::assets_dir( 'jurnalis-sheet.csv' );
            if ( is_readable( $local ) ) {
                $csv = (string) file_get_contents( $local );
            }
        }

        $records = self::parse_csv( $csv );

        if ( ! empty( $records ) ) {
            set_transient( self::SHEET_TRANSIENT, $records, self::SHEET_TTL );
        }

        return $records;
    }

    /**
     * Ambil CSV live dari Google Sheet.
     */
    private static function fetch_sheet_csv() {
        $url = 'https://docs.google.com/spreadsheets/d/' . self::SHEET_ID . '/gviz/tq?tqx=out:csv';

        $response = wp_remote_get(
            $url,
            array(
                'timeout'     => 10,
                'redirection' => 3,
                'headers'     => array( 'Accept' => 'text/csv,text/plain,*/*' ),
            )
        );

        if ( is_wp_error( $response ) ) {
            return '';
        }

        if ( 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
            return '';
        }

        $body = (string) wp_remote_retrieve_body( $response );

        if ( strlen( $body ) < 30 || false === stripos( $body, 'ID CARD' ) ) {
            return '';
        }

        return $body;
    }

    /**
     * Parser CSV dengan dukungan kutip dan BOM.
     *
     * @return array<int,array<string,string>>
     */
    public static function parse_csv( $csv ) {
        $csv = preg_replace( '/^\xEF\xBB\xBF/', '', (string) $csv );

        if ( '' === trim( $csv ) ) {
            return array();
        }

        $handle = fopen( 'php://temp', 'r+' );
        fwrite( $handle, $csv );
        rewind( $handle );

        $rows = array();
        while ( false !== ( $row = fgetcsv( $handle, 0, ',', '"', '\\' ) ) ) {
            $rows[] = $row;
        }
        fclose( $handle );

        if ( count( $rows ) < 2 ) {
            return array();
        }

        $header = array_map(
            static function ( $h ) {
                return strtolower( trim( (string) $h ) );
            },
            array_shift( $rows )
        );

        // Kolom penting berdasarkan posisi (header Google Sheet bisa berubah spasi).
        $records = array();
        $index   = 0;

        foreach ( $rows as $row ) {
            if ( empty( array_filter( $row, static function ( $v ) { return '' !== trim( (string) $v ); } ) ) ) {
                continue;
            }

            $cell = static function ( $i ) use ( $row ) {
                return isset( $row[ $i ] ) ? trim( (string) $row[ $i ] ) : '';
            };

            $id_card = $cell( 9 );
            if ( '' === $id_card ) {
                continue;
            }

            $index++;

            $records[] = array(
                'index'        => $index,
                'timestamp'    => $cell( 0 ),
                'nama'         => $cell( 1 ),
                'panggilan'    => $cell( 2 ),
                'email'        => $cell( 3 ),
                'biografi'     => $cell( 4 ),
                'foto_ref'     => $cell( 5 ),
                'telp'         => $cell( 6 ),
                'no_ktp'       => $cell( 7 ),
                'ktp_ref'      => $cell( 8 ),
                'id_card'      => $id_card,
                'masa_aktif'   => $cell( 10 ),
                'jabatan_upper'=> $cell( 13 ),
                'jabatan'      => $cell( 14 ),
            );
        }

        return $records;
    }

    /**
     * Mapping manual dari admin: baris "user_login=ID CARD" atau "user_login=#index".
     *
     * @return array<string,string>
     */
    public static function manual_map() {
        $raw = (string) get_option( self::OPTION_MAP, '' );
        $map = array();

        foreach ( preg_split( '/\r\n|\r|\n/', $raw ) as $line ) {
            if ( false === strpos( $line, '=' ) ) {
                continue;
            }
            list( $login, $target ) = array_map( 'trim', explode( '=', $line, 2 ) );
            if ( '' !== $login && '' !== $target ) {
                $map[ strtolower( $login ) ] = $target;
            }
        }

        return $map;
    }

    /**
     * Normalisasi teks untuk pencocokan nama.
     */
    private static function norm( $text ) {
        $text = strtolower( remove_accents( (string) $text ) );
        return preg_replace( '/[^a-z0-9]+/', '', $text );
    }

    /**
     * Daftar kandidat nama milik user WP.
     */
    private static function user_tokens( $user ) {
        $tokens = array(
            self::norm( $user->display_name ),
            self::norm( $user->user_login ),
            self::norm( $user->first_name . $user->last_name ),
            self::norm( get_user_meta( $user->ID, 'nickname', true ) ),
        );

        return array_values( array_unique( array_filter( $tokens ) ) );
    }

    /**
     * Cari record Google Sheet untuk seorang user WordPress.
     *
     * @return array<string,string>|null
     */
    public static function record_for_user( $user ) {
        if ( ! $user instanceof WP_User ) {
            return null;
        }

        $records = self::records();
        if ( empty( $records ) ) {
            return null;
        }

        $by_id    = array();
        $by_index = array();
        foreach ( $records as $record ) {
            $by_id[ strtoupper( $record['id_card'] ) ] = $record;
            $by_index[ (string) $record['index'] ]    = $record;
        }

        // 1) Mapping manual admin.
        $map = self::manual_map();
        foreach ( array( strtolower( $user->user_login ), (string) $user->ID ) as $key ) {
            if ( isset( $map[ $key ] ) ) {
                $target = trim( $map[ $key ] );
                $upper  = strtoupper( $target );
                if ( isset( $by_id[ $upper ] ) ) {
                    return $by_id[ $upper ];
                }
                if ( isset( $by_index[ ltrim( $target, '#' ) ] ) ) {
                    return $by_index[ ltrim( $target, '#' ) ];
                }
            }
        }

        // 2) Email persis (case-insensitive).
        $email = strtolower( trim( (string) $user->user_email ) );
        if ( '' !== $email ) {
            foreach ( $records as $record ) {
                if ( strtolower( trim( $record['email'] ) ) === $email ) {
                    return $record;
                }
            }
        }

        $user_tokens = self::user_tokens( $user );
        $email_local = self::norm( strstr( $email, '@', true ) );

        $best       = null;
        $best_score = 0;

        foreach ( $records as $record ) {
            $nama = self::norm( $record['nama'] );
            $nick = self::norm( $record['panggilan'] );
            $score = 0;

            // Nama / panggilan persis sama dengan salah satu identitas user.
            foreach ( $user_tokens as $token ) {
                if ( '' === $token ) {
                    continue;
                }
                if ( $token === $nama || $token === $nick ) {
                    $score = max( $score, 100 );
                } elseif ( strlen( $token ) >= 6 && ( false !== strpos( $nama, $token ) || false !== strpos( $nick, $token ) ) ) {
                    $score = max( $score, 85 );
                } elseif ( strlen( $token ) >= 4 && ( false !== strpos( $nama, $token ) || false !== strpos( $nick, $token ) ) ) {
                    $score = max( $score, 70 );
                } elseif ( strlen( $nama ) >= 5 && false !== strpos( $token, $nama ) ) {
                    $score = max( $score, 65 );
                }

                // Toleransi salah ketik 1 karakter (mis. bobicengos vs bobycengos).
                if ( strlen( $nama ) >= 6 && abs( strlen( $token ) - strlen( $nama ) ) <= 1 && levenshtein( $token, $nama ) <= 1 ) {
                    $score = max( $score, 90 );
                }
            }

            // Email lokal diawali nama panggilan / nama (mis. jdishoop -> JDI, rikidamayanto -> RIKI).
            if ( '' !== $email_local ) {
                if ( strlen( $nick ) >= 3 && 0 === strpos( $email_local, $nick ) ) {
                    $score = max( $score, 80 );
                }
                if ( strlen( $nama ) >= 4 && 0 === strpos( $email_local, $nama ) ) {
                    $score = max( $score, 80 );
                }
            }

            if ( $score > $best_score ) {
                $best_score = $score;
                $best       = $record;
            }
        }

        return $best_score >= 70 ? $best : null;
    }

    /**
     * Nama bulan Indonesia.
     */
    private static function month_map() {
        return array(
            'januari' => 1, 'jan' => 1,
            'februari' => 2, 'feb' => 2,
            'maret' => 3, 'mar' => 3,
            'april' => 4, 'apr' => 4,
            'mei' => 5, 'may' => 5,
            'juni' => 6, 'jun' => 6,
            'juli' => 7, 'jul' => 7,
            'agustus' => 8, 'agu' => 8, 'aug' => 8, 'ags' => 8,
            'september' => 9, 'sep' => 9,
            'oktober' => 10, 'okt' => 10, 'oct' => 10,
            'november' => 11, 'nov' => 11,
            'desember' => 12, 'des' => 12, 'dec' => 12,
        );
    }

    private static function month_abbr() {
        return array(
            1 => 'JAN', 2 => 'FEB', 3 => 'MAR', 4 => 'APR', 5 => 'MEI', 6 => 'JUN',
            7 => 'JUL', 8 => 'AGU', 9 => 'SEP', 10 => 'OKT', 11 => 'NOV', 12 => 'DES',
        );
    }

    /**
     * Parse "Desember 2027" menjadi timestamp tanggal 1 dan label "DES 2027".
     *
     * @return array{ts:int|null,exp:string,masa_aktif:string}
     */
    public static function parse_masa_aktif( $text ) {
        $text = trim( (string) $text );
        $out  = array( 'ts' => null, 'exp' => '', 'masa_aktif' => $text );

        if ( '' === $text ) {
            return $out;
        }

        $lower = strtolower( $text );
        $month = 0;
        $year  = 0;

        foreach ( self::month_map() as $name => $num ) {
            if ( preg_match( '/\b' . preg_quote( $name, '/' ) . '\b/', $lower ) ) {
                $month = $num;
                break;
            }
        }

        if ( preg_match( '/\b(20\d{2})\b/', $text, $m ) ) {
            $year = (int) $m[1];
        }

        if ( $month && $year ) {
            $abbr = self::month_abbr();
            $out['exp'] = $abbr[ $month ] . ' ' . $year;
            try {
                $date = new DateTimeImmutable( sprintf( '%04d-%02d-01 00:00:00', $year, $month ), new DateTimeZone( 'Asia/Jakarta' ) );
                $out['ts'] = $date->getTimestamp();
            } catch ( Exception $e ) {
                $out['ts'] = null;
            }
        }

        return $out;
    }

    /**
     * Label jabatan yang tercetak di kartu.
     */
    public static function card_jabatan( $record ) {
        $jabatan = trim( (string) $record['jabatan'] );
        if ( '' === $jabatan ) {
            $jabatan = trim( (string) $record['jabatan_upper'] );
        }
        if ( '' === $jabatan ) {
            $jabatan = 'JURNALIS';
        }
        return $jabatan;
    }

    /**
     * Slug nama berkas foto berdasarkan ID Card.
     */
    public static function photo_slug( $id_card ) {
        return trim( preg_replace( '/[^A-Za-z0-9]+/', '-', (string) $id_card ), '-' );
    }

    /**
     * Path foto lokal untuk record.
     */
    public static function photo_path( $record ) {
        if ( empty( $record['id_card'] ) ) {
            return '';
        }
        $path = self::assets_dir( 'photos/' . self::photo_slug( $record['id_card'] ) . '.jpg' );
        return is_readable( $path ) ? $path : '';
    }

    /**
     * Payload kartu untuk REST.
     */
    public static function card_payload( $record ) {
        if ( empty( $record ) ) {
            return array(
                'available' => false,
                'id_card'   => '',
                'nama'      => '',
                'jabatan'   => '',
                'masa_aktif'=> '',
                'exp'       => '',
                'photo_url' => '',
            );
        }

        $masa = self::parse_masa_aktif( $record['masa_aktif'] );
        $photo = self::photo_path( $record );

        return array(
            'available'  => true,
            'id_card'    => (string) $record['id_card'],
            'nama'       => (string) $record['nama'],
            'jabatan'    => self::card_jabatan( $record ),
            'masa_aktif' => (string) $record['masa_aktif'],
            'exp'        => (string) $masa['exp'],
            'email'      => (string) $record['email'],
            'photo_url'  => $photo ? self::assets_url( 'photos/' . self::photo_slug( $record['id_card'] ) . '.jpg' ) : '',
        );
    }

    /**
     * Payload profil tergabung untuk user.
     */
    public static function profile_payload( $user ) {
        $record = self::record_for_user( $user );
        return self::card_payload( $record );
    }

    /**
     * Payload QR depan kartu.
     */
    public static function qr_payload( $record ) {
        $masa = self::parse_masa_aktif( $record['masa_aktif'] );
        $date = '';

        if ( $masa['ts'] ) {
            // Format Date.toString() JavaScript di zona Asia/Jakarta, sama seperti kartu lama.
            $date = gmdate( 'D M d Y H:i:s', $masa['ts'] + 7 * HOUR_IN_SECONDS ) . ' GMT+0700 (Indochina Time)';
        }

        $out = "ID CARD JURNALIS\n";
        $out .= 'Nama: ' . $record['nama'] . " \n";
        $out .= 'ID: ' . $record['id_card'] . "\n";
        $out .= 'Email: ' . $record['email'] . "\n";
        $out .= 'Masa Aktif: ' . $date;

        return $out;
    }

    /**
     * Font TTF.
     */
    private static function font( $style ) {
        return self::assets_dir( 'bold' === $style ? 'fonts/Carlito-Bold.ttf' : 'fonts/Carlito-Regular.ttf' );
    }

    /**
     * Gambar kotak crop-cover dengan GD.
     */
    private static function draw_photo( $front, $photo_file, $rect_pt ) {
        if ( ! $photo_file || ! is_readable( $photo_file ) ) {
            return;
        }

        $src = imagecreatefromstring( (string) file_get_contents( $photo_file ) );
        if ( ! $src ) {
            return;
        }

        $sw = imagesx( $src );
        $sh = imagesy( $src );

        $dst_x = (int) round( $rect_pt[0] * self::SCALE );
        $dst_y = (int) round( $rect_pt[1] * self::SCALE );
        $dst_w = (int) round( $rect_pt[2] * self::SCALE );
        $dst_h = (int) round( $rect_pt[3] * self::SCALE );

        $target_ratio = $dst_w / max( 1, $dst_h );
        $src_ratio    = $sw / max( 1, $sh );

        if ( $src_ratio > $target_ratio ) {
            $crop_h = $sh;
            $crop_w = (int) round( $sh * $target_ratio );
            $crop_x = (int) round( ( $sw - $crop_w ) / 2 );
            $crop_y = 0;
        } else {
            $crop_w = $sw;
            $crop_h = (int) round( $sw / $target_ratio );
            $crop_x = 0;
            // Sedikit ke atas supaya wajah tidak terpotong.
            $crop_y = (int) round( ( $sh - $crop_h ) * 0.35 );
        }

        imagecopyresampled( $front, $src, $dst_x, $dst_y, $crop_x, $crop_y, $dst_w, $dst_h, $crop_w, $crop_h );
        imagedestroy( $src );
    }

    /**
     * Gambar QR matrix ke kartu.
     */
    private static function draw_qr( $image, $payload, $rect_pt ) {
        if ( ! class_exists( 'QRcode' ) ) {
            require_once self::assets_dir( 'qrlib/phpqrcode.php' );
        }

        $old = error_reporting();
        error_reporting( $old & ~E_DEPRECATED & ~E_WARNING & ~E_NOTICE );
        try {
            $rows = QRcode::text( $payload, false, QR_ECLEVEL_M );
        } catch ( Exception $e ) {
            $rows = array();
        }
        error_reporting( $old );

        if ( empty( $rows ) || ! is_array( $rows ) ) {
            return;
        }

        $n     = count( $rows );
        $quiet = 4;
        $total = $n + ( $quiet * 2 );

        $dst_x = (int) round( $rect_pt[0] * self::SCALE );
        $dst_y = (int) round( $rect_pt[1] * self::SCALE );
        $dst_w = (int) round( $rect_pt[2] * self::SCALE );
        $dst_h = (int) round( $rect_pt[3] * self::SCALE );

        $white = imagecolorallocate( $image, 255, 255, 255 );
        $black = imagecolorallocate( $image, 0, 0, 0 );

        imagefilledrectangle( $image, $dst_x, $dst_y, $dst_x + $dst_w - 1, $dst_y + $dst_h - 1, $white );

        $cell_w = $dst_w / $total;
        $cell_h = $dst_h / $total;

        for ( $r = 0; $r < $n; $r++ ) {
            $row = $rows[ $r ];
            $len = strlen( $row );
            for ( $c = 0; $c < $len; $c++ ) {
                if ( '1' !== $row[ $c ] ) {
                    continue;
                }
                $x0 = (int) round( $dst_x + ( $c + $quiet ) * $cell_w );
                $x1 = (int) round( $dst_x + ( $c + $quiet + 1 ) * $cell_w );
                $y0 = (int) round( $dst_y + ( $r + $quiet ) * $cell_h );
                $y1 = (int) round( $dst_y + ( $r + $quiet + 1 ) * $cell_h );
                if ( $x1 <= $x0 ) {
                    $x1 = $x0 + 1;
                }
                if ( $y1 <= $y0 ) {
                    $y1 = $y0 + 1;
                }
                imagefilledrectangle( $image, $x0, $y0, $x1 - 1, $y1 - 1, $black );
            }
        }
    }

    /**
     * Muat autoloader Picqer Barcode.
     */
    private static function load_barcode_lib() {
        if ( class_exists( '\\Picqer\\Barcode\\Types\\TypeCode128' ) ) {
            return;
        }

        spl_autoload_register(
            static function ( $class ) {
                $prefix = 'Picqer\\Barcode\\';
                if ( 0 !== strpos( $class, $prefix ) ) {
                    return;
                }
                $rel  = str_replace( '\\', '/', substr( $class, strlen( $prefix ) ) );
                $file = dirname( __DIR__ ) . '/assets/barcode/src/' . $rel . '.php';
                if ( is_readable( $file ) ) {
                    require_once $file;
                }
            }
        );
    }

    /**
     * Gambar barcode Code128.
     */
    private static function draw_barcode( $image, $code, $rect_pt ) {
        if ( '' === trim( (string) $code ) ) {
            return;
        }

        self::load_barcode_lib();

        try {
            $type    = new \Picqer\Barcode\Types\TypeCode128();
            $barcode = $type->getBarcode( (string) $code );
        } catch ( Exception $e ) {
            return;
        }

        $bars    = $barcode->getBars();
        $modules = 0;
        foreach ( $bars as $bar ) {
            $modules += $bar->getWidth();
        }
        if ( $modules <= 0 ) {
            return;
        }

        $dst_x      = (int) round( $rect_pt[0] * self::SCALE );
        $dst_y      = (int) round( $rect_pt[1] * self::SCALE );
        $dst_w      = (int) round( $rect_pt[2] * self::SCALE );
        $dst_h      = (int) round( $rect_pt[3] * self::SCALE );

        $white = imagecolorallocate( $image, 255, 255, 255 );
        $black = imagecolorallocate( $image, 0, 0, 0 );

        imagefilledrectangle( $image, $dst_x, $dst_y, $dst_x + $dst_w - 1, $dst_y + $dst_h - 1, $white );

        // Library Picqer sudah menyertakan quiet zone di total modul, jadi pakai $modules sebagai total.
        $total = $modules;
        $unit  = 0;

        foreach ( $bars as $bar ) {
            $w = $bar->getWidth();
            if ( $bar->isBar() ) {
                $x0 = (int) round( $dst_x + ( $unit / $total ) * $dst_w );
                $x1 = (int) round( $dst_x + ( ( $unit + $w ) / $total ) * $dst_w );
                if ( $x1 <= $x0 ) {
                    $x1 = $x0 + 1;
                }
                imagefilledrectangle( $image, $x0, $dst_y, $x1 - 1, $dst_y + $dst_h - 1, $black );
            }
            $unit += $w;
        }
    }

    /**
     * Teks dengan titik (x, baseline y) dalam pt relatif kartu, diskalakan ke 300dpi.
     */
    private static function draw_text( $image, $text, $spec, $color ) {
        if ( '' === trim( (string) $text ) ) {
            return;
        }

        list( $x_pt, $y_pt, $size_pt, $style ) = $spec;

        $font = self::font( $style );
        // GD memakai titik 96dpi; target tinggi em = size_pt * 300/72 px.
        $gd_size = $size_pt * self::SCALE * 0.75; // = size_pt * 3.125
        $x       = (int) round( $x_pt * self::SCALE );
        $y       = (int) round( $y_pt * self::SCALE );

        imagettftext( $image, $gd_size, 0, $x, $y, $color, $font, (string) $text );
    }

    /**
     * Render satu kartu depan (600x923).
     */
    public static function render_front( $record ) {
        $template = self::assets_dir( 'front-template.jpg' );
        $src      = imagecreatefromjpeg( $template );
        $card     = imagecreatetruecolor( self::CARD_W, self::CARD_H );
        imagecopyresampled( $card, $src, 0, 0, 0, 0, self::CARD_W, self::CARD_H, imagesx( $src ), imagesy( $src ) );
        imagedestroy( $src );

        // Foto.
        self::draw_photo( $card, self::photo_path( $record ), self::PHOTO_RECT );

        // QR Code pribadi.
        self::draw_qr( $card, self::qr_payload( $record ), self::QR_RECT );

        // Barcode.
        self::draw_barcode( $card, $record['id_card'], self::BARCODE_RECT );

        // Teks.
        $black = imagecolorallocate( $card, 0, 0, 0 );
        $nama  = trim( (string) $record['nama'] );
        $jab   = self::card_jabatan( $record );
        $masa  = self::parse_masa_aktif( $record['masa_aktif'] );

        self::draw_text( $card, $record['id_card'], self::TEXT_ID, $black );
        self::draw_text( $card, $nama, self::TEXT_NAME, $black );
        self::draw_text( $card, self::NAME_LABEL, self::TEXT_NAME_L, $black );
        self::draw_text( $card, $jab, self::TEXT_JAB, $black );
        self::draw_text( $card, self::JABATAN_LBL, self::TEXT_JAB_L, $black );

        if ( '' !== $masa['exp'] ) {
            self::draw_text( $card, 'EXP : ' . $masa['exp'], self::TEXT_EXP, $black );
        }

        return $card;
    }

    /**
     * Render satu kartu belakang (600x923).
     */
    public static function render_back() {
        $template = self::assets_dir( 'back-template.jpg' );
        $src      = imagecreatefromjpeg( $template );
        $card     = imagecreatetruecolor( self::CARD_W, self::CARD_H );
        imagecopyresampled( $card, $src, 0, 0, 0, 0, self::CARD_W, self::CARD_H, imagesx( $src ), imagesy( $src ) );
        imagedestroy( $src );

        // Overlay QR statis (sama seperti lapisan asli pada kartu yang sudah terbit).
        $qr_file = self::assets_dir( 'back-qr.jpg' );
        if ( is_readable( $qr_file ) ) {
            $qr  = imagecreatefromjpeg( $qr_file );
            $dst_x = (int) round( self::BACK_QR_RECT[0] * self::SCALE );
            $dst_y = (int) round( self::BACK_QR_RECT[1] * self::SCALE );
            $dst_w = (int) round( self::BACK_QR_RECT[2] * self::SCALE );
            $dst_h = (int) round( self::BACK_QR_RECT[3] * self::SCALE );
            imagecopyresampled( $card, $qr, $dst_x, $dst_y, 0, 0, $dst_w, $dst_h, imagesx( $qr ), imagesy( $qr ) );
            imagedestroy( $qr );
        }

        return $card;
    }

    /**
     * Render halaman cetak (3 depan + 3 belakang) seperti file ID card yang sudah terbit.
     */
    public static function render_sheet( $record ) {
        $w = (int) round( self::PAGE_W_PT * self::SCALE );
        $h = (int) round( self::PAGE_H_PT * self::SCALE );

        $page = imagecreatetruecolor( $w, $h );
        $white = imagecolorallocate( $page, 255, 255, 255 );
        imagefill( $page, 0, 0, $white );

        $back  = self::render_back();
        $front = self::render_front( $record );

        foreach ( self::BACK_ORIGINS_PT as $origin ) {
            $x = (int) round( $origin[0] * self::SCALE );
            $y = (int) round( $origin[1] * self::SCALE );
            imagecopyresampled( $page, $back, $x, $y, 0, 0, self::CARD_W, self::CARD_H, self::CARD_W, self::CARD_H );
        }

        foreach ( self::FRONT_ORIGINS_PT as $origin ) {
            $x = (int) round( $origin[0] * self::SCALE );
            $y = (int) round( $origin[1] * self::SCALE );
            imagecopyresampled( $page, $front, $x, $y, 0, 0, self::CARD_W, self::CARD_H, self::CARD_W, self::CARD_H );
        }

        imagedestroy( $back );
        imagedestroy( $front );

        return $page;
    }

    /**
     * Bungkus gambar JPEG menjadi PDF satu halaman (embed DCTDecode).
     */
    public static function jpeg_to_pdf( $jpeg, $w_pt, $h_pt, $px_w, $px_h ) {
        $objects = array();

        $objects[1] = "<< /Type /Catalog /Pages 2 0 R >>";
        $objects[2] = "<< /Type /Pages /Kids [3 0 R] /Count 1 >>";
        $objects[3] = sprintf(
            "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %.2F %.2F] /Resources << /XObject << /Im0 4 0 R >> >> /Contents 5 0 R >>",
            $w_pt,
            $h_pt
        );
        $objects[4] = "<< /Type /XObject /Subtype /Image /Width {$px_w} /Height {$px_h} /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length " . strlen( $jpeg ) . " >>\nstream\n" . $jpeg . "\nendstream";

        $content    = sprintf( "q %.2F 0 0 %.2F 0 0 cm /Im0 Do Q\n", $w_pt, $h_pt );
        $objects[5] = "<< /Length " . strlen( $content ) . " >>\nstream\n" . $content . "endstream";

        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = array();

        foreach ( $objects as $num => $body ) {
            $offsets[ $num ] = strlen( $pdf );
            $pdf            .= $num . " 0 obj\n" . $body . "\nendobj\n";
        }

        $xref_pos = strlen( $pdf );
        $count    = count( $objects ) + 1;
        $pdf     .= "xref\n0 {$count}\n";
        $pdf     .= "0000000000 65535 f \n";

        for ( $i = 1; $i < $count; $i++ ) {
            $pdf .= sprintf( "%010d 00000 n \n", $offsets[ $i ] );
        }

        $pdf .= "trailer\n<< /Size {$count} /Root 1 0 R >>\nstartxref\n{$xref_pos}\n%%EOF";

        return $pdf;
    }

    /**
     * Buat PDF ID Card untuk user.
     *
     * @return string|WP_Error
     */
    public static function generate_pdf( $user ) {
        $record = self::record_for_user( $user );

        if ( empty( $record ) ) {
            return new WP_Error( 'wartaradar_no_card', 'Data kartu tanda pengenal untuk akun ini belum tersedia di lembar pendataan jurnalis.', array( 'status' => 404 ) );
        }

        $page = self::render_sheet( $record );

        ob_start();
        imagejpeg( $page, null, 92 );
        $jpeg = (string) ob_get_clean();
        imagedestroy( $page );

        if ( '' === $jpeg ) {
            return new WP_Error( 'wartaradar_card_failed', 'Gagal membuat berkas kartu tanda pengenal.', array( 'status' => 500 ) );
        }

        return self::jpeg_to_pdf(
            $jpeg,
            self::PAGE_W_PT,
            self::PAGE_H_PT,
            (int) round( self::PAGE_W_PT * self::SCALE ),
            (int) round( self::PAGE_H_PT * self::SCALE )
        );
    }
}
