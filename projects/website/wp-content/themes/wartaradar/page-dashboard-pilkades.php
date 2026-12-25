<?php
/**
 * Template Name: Dashboard Petugas Pilkades
 *
 * Halaman dashboard petugas pencatat hasil TPS Pilkades.
 * Data diambil dari plugin "WartaRadar Pilkades Mandiri".
 *
 * Halaman otomatis memakai template ini bila slug-nya "dashboard-petugas"
 * atau "dashboard-pilkades".
 *
 * @package WartaRadar
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

get_header();
?>

<main class="wr-main wr-page wr-dash-page">

    <div class="wr-container">

        <?php
        echo wartaradar_pilkades_dashboard_widget();
        ?>

        <?php if ( wartaradar_pilkades_is_recorder() ) : ?>

            <section class="wr-dash-guide" aria-label="Panduan mengisi hasil TPS">

                <article class="wr-dash-guide__item">
                    <span class="wr-dash-guide__icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M9 11l3 3L22 4"></path>
                            <path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"></path>
                        </svg>
                    </span>
                    <h2>Isi satu TPS sekali jalan</h2>
                    <p>Ketuk kartu TPS, masukkan suara setiap calon dan suara tidak sah. Total suara divalidasi terhadap DPT sebelum disimpan.</p>
                </article>

                <article class="wr-dash-guide__item">
                    <span class="wr-dash-guide__icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M21 12a9 9 0 1 1-2.64-6.36"></path>
                            <path d="M21 3v6h-6"></path>
                        </svg>
                    </span>
                    <h2>Bisa diperbarui</h2>
                    <p>Bila ada koreksi, buka kembali kartu TPS yang sama. Data lama diganti dan perubahan tercatat pada log audit.</p>
                </article>

                <article class="wr-dash-guide__item">
                    <span class="wr-dash-guide__icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M12 3 4 6v6c0 5 3.4 8.3 8 9 4.6-.7 8-4 8-9V6l-8-3Z"></path>
                            <path d="m9 12 2 2 4-4"></path>
                        </svg>
                    </span>
                    <h2>Hasil sementara</h2>
                    <p>Angka yang tampil di quick count adalah hasil sementara petugas, bukan penetapan resmi penyelenggara Pilkades.</p>
                </article>

            </section>

        <?php endif; ?>

    </div>

</main>

<?php
get_footer();
