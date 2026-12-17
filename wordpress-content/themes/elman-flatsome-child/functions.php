<?php
/**
 * Elman Store child theme layer for the official Persian Flatsome parent theme.
 * Keep all edits in this child theme so parent updates remain safe.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

add_action( 'wp_enqueue_scripts', function () {
    wp_enqueue_style( 'elman-flatsome-child', get_stylesheet_uri(), array(), '1.0.0' );
    wp_enqueue_style( 'elman-store-palette', get_stylesheet_directory_uri() . '/assets/css/elman-store.css', array( 'elman-flatsome-child' ), '1.0.0' );
}, 30 );

add_action( 'after_setup_theme', function () {
    add_theme_support( 'woocommerce' );
    add_theme_support( 'custom-logo', array( 'height' => 100, 'width' => 470, 'flex-height' => true, 'flex-width' => true ) );
    register_nav_menus( array(
        'elman_footer' => __( 'Elman Store footer links', 'elman-flatsome-child' ),
    ) );
}, 20 );

// Toman-facing catalogue: product values seeded by the setup plugin are entered as whole tomans.
add_filter( 'woocommerce_currency_symbol', function ( $symbol, $currency ) {
    return 'IRR' === $currency ? 'تومان' : $symbol;
}, 10, 2 );
