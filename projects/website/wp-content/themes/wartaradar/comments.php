<?php
/**
 * WartaRadar
 * Native WordPress Comments Template
 */

if ( post_password_required() ) {
    return;
}
?>

<section id="comments" class="comments-area">

    <?php if ( have_comments() ) : ?>

        <h2 class="comments-title">
            <?php
            $comment_count = get_comments_number();

            printf(
                esc_html(
                    _n(
                        '%s Komentar',
                        '%s Komentar',
                        $comment_count,
                        'wartaradar'
                    )
                ),
                number_format_i18n( $comment_count )
            );
            ?>
        </h2>

        <ol class="comment-list">
            <?php
            wp_list_comments(
                array(
                    'style'      => 'ol',
                    'short_ping' => true,
                    'avatar_size' => 48,
                )
            );
            ?>
        </ol>

        <?php
        the_comments_pagination(
            array(
                'prev_text' => '&#8592; Komentar Sebelumnya',
                'next_text' => 'Komentar Berikutnya &#8594;',
            )
        );
        ?>

    <?php else : ?>

        <?php if ( comments_open() ) : ?>

            <h2 class="comments-title">
                Belum Ada Komentar
            </h2>

        <?php else : ?>

            <h2 class="comments-title">
                Komentar Ditutup
            </h2>

        <?php endif; ?>

    <?php endif; ?>

    <?php
    if ( comments_open() ) :
        comment_form();
    endif;
    ?>

</section>
