<?php
/**
 * Header template for Warta Radar Theme
 *
 * @package Warta_Radar
 */
?><!doctype html>
<html <?php language_attributes(); ?>>
<head>
  <meta charset="<?php bloginfo('charset'); ?>" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:ital,wght@0,300..800;1,300..800&family=Source+Serif+4:ital,opsz,wght@0,8..60,400..700;1,8..60,400..700&display=swap" rel="stylesheet">
  <?php wp_head(); ?>
</head>
<body <?php body_class('bg-[#FAF9F5] text-stone-900 antialiased selection:bg-red-700 selection:text-white'); ?>>
<?php wp_body_open(); ?>
