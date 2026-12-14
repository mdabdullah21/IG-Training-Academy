<?php
/**
 * MDV Safety Training Pro - Theme Functions & Bootstrap
 *
 * @package MDV_Safety_Training
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'MDV_THEME_VERSION', '1.5.0' );
define( 'MDV_THEME_DIR', get_template_directory() );
define( 'MDV_THEME_URI', get_template_directory_uri() );

/**
 * Core theme setup
 */
function mdv_safety_theme_setup() {
	load_theme_textdomain( 'mdv-safety', MDV_THEME_DIR . '/languages' );

	add_theme_support( 'title-tag' );
	add_theme_support( 'post-thumbnails' );
	add_theme_support( 'custom-logo', array(
		'height'      => 60,
		'width'       => 220,
		'flex-height' => true,
		'flex-width'  => true,
	) );
	add_theme_support( 'html5', array( 'search-form', 'comment-form', 'comment-list', 'gallery', 'caption', 'style', 'script' ) );
	add_theme_support( 'align-wide' );
	add_theme_support( 'responsive-embeds' );
	add_theme_support( 'elementor' );

	register_nav_menus( array(
		'primary' => __( 'Primary Navigation', 'mdv-safety' ),
		'footer'  => __( 'Footer Navigation', 'mdv-safety' ),
	) );
}
add_action( 'after_setup_theme', 'mdv_safety_theme_setup' );

/**
 * Register Elementor Theme Builder locations
 */
function mdv_register_elementor_locations( $elementor_theme_manager ) {
	$elementor_theme_manager->register_all_core_location();
}
add_action( 'elementor/theme/register_locations', 'mdv_register_elementor_locations' );

/**
 * Enqueue Google Fonts (Inter + Manrope), Theme CSS & JS
 */
function mdv_safety_enqueue_assets() {
	wp_enqueue_style(
		'mdv-google-fonts',
		'https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Manrope:wght@600;700;800&family=IBM+Plex+Mono:wght@400;500;600&display=swap',
		array(),
		null
	);

	// Version = theme version + file modified time, so browsers always pick up edited assets.
	$ver = function( $rel ) {
		$file = MDV_THEME_DIR . '/' . $rel;
		return MDV_THEME_VERSION . '.' . ( file_exists( $file ) ? filemtime( $file ) : '0' );
	};
	wp_enqueue_style( 'mdv-safety-style', get_stylesheet_uri(), array(), $ver( 'style.css' ) );
	wp_enqueue_style( 'mdv-safety-components', MDV_THEME_URI . '/assets/css/components.css', array( 'mdv-safety-style' ), $ver( 'assets/css/components.css' ) );

	wp_enqueue_script( 'mdv-safety-main', MDV_THEME_URI . '/assets/js/theme.js', array(), $ver( 'assets/js/theme.js' ), true );
	wp_enqueue_script( 'mdv-safety-select', MDV_THEME_URI . '/assets/js/select.js', array(), $ver( 'assets/js/select.js' ), true );
	wp_enqueue_script( 'mdv-safety-player', MDV_THEME_URI . '/assets/js/course-player.js', array(), $ver( 'assets/js/course-player.js' ), true );

	$stripe_pk = get_option( 'mdv_stripe_publishable_key', '' );
	if ( ! empty( $stripe_pk ) ) {
		wp_enqueue_script( 'stripe-js', 'https://js.stripe.com/v3/', array(), null, true );
	}

	wp_localize_script( 'mdv-safety-main', 'MDV_CONFIG', array(
		'restUrl'     => esc_url_raw( rest_url( 'mdv/v1/' ) ),
		'nonce'       => wp_create_nonce( 'wp_rest' ),
		'ajaxUrl'     => admin_url( 'admin-ajax.php' ),
		'stripeKey'   => $stripe_pk,
		'currency'    => mdv_get_currency(),
		'currencySymbol' => mdv_currency_symbol(),
		'sandbox'     => empty( get_option( 'mdv_stripe_secret_key', '' ) ),
		'vatRate'     => floatval( get_option( 'mdv_vat_rate', 18 ) ),
		'whatsapp'    => preg_replace( '/[^0-9]/', '', get_option( 'mdv_whatsapp_number', '35699764900' ) ),
		'isLoggedIn'  => is_user_logged_in(),
		'currentUser' => is_user_logged_in() ? wp_get_current_user()->display_name : '',
		'portalUrl'   => esc_url( home_url( '/business-portal/' ) ),
		'accountUrl'  => esc_url_raw( add_query_arg( 'mdv_account', '1', home_url( '/' ) ) ),
		'coursesUrl'  => esc_url( get_post_type_archive_link( 'hs_course' ) ),
	) );
}
add_action( 'wp_enqueue_scripts', 'mdv_safety_enqueue_assets' );

/**
 * Load modular theme components
 */
require_once MDV_THEME_DIR . '/inc/icons.php';
require_once MDV_THEME_DIR . '/inc/access.php';
require_once MDV_THEME_DIR . '/inc/database.php';
require_once MDV_THEME_DIR . '/inc/cpt-courses.php';
require_once MDV_THEME_DIR . '/inc/course-categories.php';
require_once MDV_THEME_DIR . '/inc/payments-accounting.php';
require_once MDV_THEME_DIR . '/inc/business-portal.php';
require_once MDV_THEME_DIR . '/inc/rest-api.php';
require_once MDV_THEME_DIR . '/inc/chatbot-whatsapp.php';
require_once MDV_THEME_DIR . '/inc/dashboards.php';
require_once MDV_THEME_DIR . '/inc/admin-settings.php';
require_once MDV_THEME_DIR . '/inc/launch-checklist.php';
require_once MDV_THEME_DIR . '/inc/admin-menu.php';
require_once MDV_THEME_DIR . '/inc/admin-learners.php';
require_once MDV_THEME_DIR . '/inc/auth-pages.php';
require_once MDV_THEME_DIR . '/inc/trainers.php';
require_once MDV_THEME_DIR . '/inc/test-data.php';
require_once MDV_THEME_DIR . '/inc/demo-importer.php';
require_once MDV_THEME_DIR . '/inc/elementor/widgets-loader.php';

/**
 * Run database & role setup on theme activation
 */
function mdv_on_theme_activation() {
	mdv_create_custom_tables();
	mdv_register_custom_roles();
	mdv_register_course_cpt();
	flush_rewrite_rules();
}
add_action( 'after_switch_theme', 'mdv_on_theme_activation' );

/**
 * SEO Meta Description & OpenGraph Tags (only if Yoast/RankMath are not active)
 */
function mdv_seo_meta_tags() {
	if ( defined( 'WPSEO_VERSION' ) || defined( 'RANK_MATH_VERSION' ) ) {
		return;
	}
	if ( is_singular( 'hs_course' ) ) {
		$excerpt = wp_strip_all_tags( get_the_excerpt() );
		echo '<meta name="description" content="' . esc_attr( $excerpt ) . '">' . "\n";
		echo '<meta property="og:title" content="' . esc_attr( get_the_title() ) . '">' . "\n";
		echo '<meta property="og:description" content="' . esc_attr( $excerpt ) . '">' . "\n";
	} else {
		echo '<meta name="description" content="' . esc_attr( get_bloginfo( 'description' ) ) . '">' . "\n";
	}
}
add_action( 'wp_head', 'mdv_seo_meta_tags', 5 );
