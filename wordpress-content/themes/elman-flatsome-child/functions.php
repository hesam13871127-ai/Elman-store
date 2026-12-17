<?php
/**
 * Elman Store child theme layer for the official Persian Flatsome parent theme.
 * Keep all edits in this child theme so parent updates remain safe.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

add_action( 'wp_enqueue_scripts', function () {
    $theme_version = wp_get_theme()->get( 'Version' );
    $palette_path = get_stylesheet_directory() . '/assets/css/elman-store.css';
    $palette_version = file_exists( $palette_path ) ? (string) filemtime( $palette_path ) : $theme_version;
    wp_enqueue_style( 'elman-flatsome-child', get_stylesheet_uri(), array(), $theme_version );
    wp_enqueue_style( 'elman-store-palette', get_stylesheet_directory_uri() . '/assets/css/elman-store.css', array( 'elman-flatsome-child' ), $palette_version );
}, 30 );

add_action( 'after_switch_theme', function () {
    // Start with full-width pages and Flatsome's shop filter column; the setup plugin populates it.
    set_theme_mod( 'pages_template', 'blank' );
    set_theme_mod( 'category_sidebar', 'left-sidebar' );
    set_theme_mod( 'category_filter_text', 'فیلتر محصولات' );
    set_theme_mod( 'product_layout', 'no-sidebar' );
    set_theme_mod( 'blog_layout', 'no-sidebar' );
    set_theme_mod( 'blog_post_layout', 'no-sidebar' );
    set_theme_mod( 'category_grid_style', 'grid' );
}, 10 );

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
