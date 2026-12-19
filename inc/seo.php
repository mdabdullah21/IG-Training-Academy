<?php
/**
 * SEO: title, meta description, Open Graph & Twitter tags.
 * Skipped when Yoast / Rank Math is active.
 */
defined( 'ABSPATH' ) || exit;

define( 'MDV_BRAND', 'I&G Training Academy' );
define( 'MDV_BRAND_DESC', 'Accredited health & safety training in Malta & Gozo — First Aid, Fire Safety, Manual Handling, Working at Heights and more. Face-to-face, live online and on-demand courses for individuals and businesses.' );

function mdv_seo_active_plugin() {
	return defined( 'WPSEO_VERSION' ) || defined( 'RANK_MATH_VERSION' );
}

/** Site name: use brand if the WP site title is unset or the old placeholder. */
function mdv_site_name() {
	$n = trim( get_bloginfo( 'name' ) );
	return ( '' === $n || 'mattdivita' === strtolower( $n ) ) ? MDV_BRAND : $n;
}

add_filter( 'document_title_parts', function ( $parts ) {
	if ( mdv_seo_active_plugin() ) { return $parts; }
	if ( isset( $parts['site'] ) ) { $parts['site'] = mdv_site_name(); }
	if ( is_front_page() ) {
		$parts['title'] = mdv_site_name();
		$parts['tagline'] = 'Health & Safety Training Courses';
		unset( $parts['site'] );
	} elseif ( isset( $parts['title'] ) && ! isset( $parts['site'] ) ) {
		$parts['site'] = mdv_site_name();
	}
	return $parts;
} );
add_filter( 'document_title_separator', function () { return '|'; } );

function mdv_seo_description() {
	$d = '';
	if ( is_singular() ) {
		$post = get_queried_object();
		$d = has_excerpt( $post ) ? get_the_excerpt( $post ) : '';
		if ( ! $d && 'hs_course' === $post->post_type ) {
			$d = get_post_meta( $post->ID, '_mdv_subtitle', true );
		}
		if ( ! $d && ! is_front_page() ) {
			$c = strip_shortcodes( $post->post_content );
			$d = $c ? wp_trim_words( wp_strip_all_tags( $c ), 30, '…' ) : '';
		}
	} elseif ( is_tax() || is_category() ) {
		$d = term_description();
	} elseif ( is_post_type_archive( 'hs_course' ) ) {
		$d = 'Browse our accredited health & safety courses — First Aid, Fire Safety, Manual Handling, Working at Heights and more, face-to-face or online.';
	}
	if ( ! $d ) {
		$tag = trim( get_bloginfo( 'description' ) );
		$d   = $tag ?: MDV_BRAND_DESC;
	}
	$d = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( $d ) ) );
	return mb_strlen( $d ) > 160 ? mb_substr( $d, 0, 157 ) . '…' : $d;
}

function mdv_seo_image() {
	if ( is_singular() && has_post_thumbnail() ) {
		$src = wp_get_attachment_image_src( get_post_thumbnail_id(), 'large' );
		if ( $src ) { return $src[0]; }
	}
	return get_template_directory_uri() . '/assets/images/ig_hero_classroom.jpg';
}

function mdv_seo_meta_tags() {
	if ( mdv_seo_active_plugin() ) { return; }
	$title = wp_get_document_title();
	$desc  = mdv_seo_description();
	$img   = mdv_seo_image();
	$url   = is_singular() ? get_permalink() : home_url( add_query_arg( array(), $GLOBALS['wp']->request ?? '' ) );
	$type  = is_singular( 'hs_course' ) || is_singular( 'post' ) ? 'article' : 'website';
	$tags  = array(
		array( 'name', 'description', $desc ),
		array( 'property', 'og:site_name', mdv_site_name() ),
		array( 'property', 'og:type', $type ),
		array( 'property', 'og:title', $title ),
		array( 'property', 'og:description', $desc ),
		array( 'property', 'og:url', $url ),
		array( 'property', 'og:image', $img ),
		array( 'property', 'og:locale', 'en_MT' ),
		array( 'name', 'twitter:card', 'summary_large_image' ),
		array( 'name', 'twitter:title', $title ),
		array( 'name', 'twitter:description', $desc ),
		array( 'name', 'twitter:image', $img ),
	);
	foreach ( $tags as $t ) {
		printf( '<meta %s="%s" content="%s">' . "\n", $t[0], esc_attr( $t[1] ), esc_attr( $t[2] ) );
	}
	if ( ! has_site_icon() ) {
		$ico = get_template_directory_uri() . '/assets/images/ig_logo.png';
		printf( '<link rel="icon" href="%s">' . "\n", esc_url( $ico ) );
	}
}
add_action( 'wp_head', 'mdv_seo_meta_tags', 5 );
