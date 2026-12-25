<?php
/**
 * Template Name: Quick Count Pilkades
 *
 * Halaman khusus widget quick count Pilkades.
 * Data diambil dari plugin "WartaRadar Pilkades Mandiri".
 *
 * Halaman otomatis memakai template ini bila slug-nya "quick-count".
 *
 * @package WartaRadar
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

get_header();
?>

<main class="wr-main wr-page wr-qc-page">

    <div class="wr-container">

        <?php
        echo wartaradar_quick_count_widget(
            array(
                'heading'    => 'Quick Count Pilkades',
                'subheading' => 'Pantau perolehan suara sementara pemilihan kepala desa dari TPS yang sudah masuk. Angka diperbarui otomatis, tanpa perlu memuat ulang halaman.',
                'kicker'     => 'Pilkades Serentak',
            )
        );
        ?>

        <section class="wr-qc-guide" aria-label="Panduan membaca quick count Pilkades">

            <article class="wr-qc-guide__item">
                <span class="wr-qc-guide__icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M3 21h18"></path>
                        <path d="M5 21V7l7-4 7 4v14"></path>
                        <path d="M9 21v-6h6v6"></path>
                    </svg>
                </span>
                <h2>Data langsung dari TPS</h2>
                <p>Hasil diisi oleh petugas pencatat yang ditugaskan pada tiap TPS melalui panel Pilkades Mandiri, lalu langsung tampil di halaman ini.</p>
            </article>

            <article class="wr-qc-guide__item">
                <span class="wr-qc-guide__icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M21 12a9 9 0 1 1-2.64-6.36"></path>
                        <path d="M21 3v6h-6"></path>
                    </svg>
                </span>
                <h2>Diperbarui otomatis</h2>
                <p>Widget menyegarkan data setiap 30 detik. Tombol <strong>Perbarui</strong> memuat angka terbaru saat itu juga tanpa memuat ulang halaman.</p>
            </article>

            <article class="wr-qc-guide__item">
                <span class="wr-qc-guide__icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M12 3 4 6v6c0 5 3.4 8.3 8 9 4.6-.7 8-4 8-9V6l-8-3Z"></path>
                        <path d="m9 12 2 2 4-4"></path>
                    </svg>
                </span>
                <h2>Hasil sementara</h2>
                <p>Quick count bukan hasil resmi. Penetapan kepala desa terpilih tetap dilakukan oleh penyelenggara pemilihan setelah seluruh tahapan selesai.</p>
            </article>

        </section>

        <p class="wr-qc-disclaimer">
            <strong>Catatan redaksi:</strong> WartaRadar menampilkan quick count sebagai informasi publik yang bersifat sementara.
            Angka dapat berubah selama TPS masih mengirimkan hasil, dan tidak boleh dijadikan dasar klaim kemenangan.
            Hasil resmi mengikuti pengumuman penyelenggara Pilkades.
        </p>

    </div>

</main>

<?php
get_footer();
