<?php
/**
 * Shared helpers: course access control, client IP, rate limiting, currency formatting.
 *
 * @package MDV_Safety_Training
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Allowed currencies and their symbols.
 */
function mdv_allowed_currencies() {
	return array(
		'EUR' => '€',
		'GBP' => '£',
		'USD' => '$',
	);
}

function mdv_get_currency() {
	$cur = strtoupper( (string) get_option( 'mdv_currency', 'EUR' ) );
	return array_key_exists( $cur, mdv_allowed_currencies() ) ? $cur : 'EUR';
}

function mdv_currency_symbol() {
	$map = mdv_allowed_currencies();
	return $map[ mdv_get_currency() ];
}

/**
 * Client IP. Only trusts proxy headers when the site owner opts in
 * (define MDV_TRUST_PROXY_HEADERS true in wp-config.php when behind Cloudflare / a load balancer).
 */
function mdv_client_ip() {
	if ( defined( 'MDV_TRUST_PROXY_HEADERS' ) && MDV_TRUST_PROXY_HEADERS ) {
		foreach ( array( 'HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR', 'HTTP_X_REAL_IP' ) as $h ) {
			if ( ! empty( $_SERVER[ $h ] ) ) {
				$ip = trim( explode( ',', sanitize_text_field( wp_unslash( $_SERVER[ $h ] ) ) )[0] );
				if ( filter_var( $ip, FILTER_VALIDATE_IP ) ) {
					return $ip;
				}
			}
		}
	}
	$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
	return filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : 'unknown';
}

/**
 * Simple fixed-window rate limiter. Returns true when the request is allowed.
 */
function mdv_rate_limit( $bucket, $max, $window_seconds ) {
	$key   = 'mdv_rl_' . $bucket . '_' . md5( mdv_client_ip() );
	$count = intval( get_transient( $key ) );
	if ( $count >= $max ) {
		return false;
	}
	set_transient( $key, $count + 1, $window_seconds );
	return true;
}

/**
 * Parse "mm:ss" / "hh:mm:ss" / "12 min" into seconds.
 */
function mdv_parse_duration_seconds( $duration ) {
	$duration = trim( (string) $duration );
	if ( preg_match( '/^(\d+):(\d{1,2})(?::(\d{1,2}))?$/', $duration, $m ) ) {
		return isset( $m[3] ) && '' !== $m[3]
			? intval( $m[1] ) * 3600 + intval( $m[2] ) * 60 + intval( $m[3] )
			: intval( $m[1] ) * 60 + intval( $m[2] );
	}
	if ( preg_match( '/(\d+)\s*min/i', $duration, $m ) ) {
		return intval( $m[1] ) * 60;
	}
	return 0;
}

/**
 * Whether a user may access a paid course's lessons and quiz.
 * Access = admin/editor, a paid booking (by user ID or account email),
 * or a course assigned by the user's Business Manager.
 */
function mdv_user_has_course_access( $course_id, $user_id = 0 ) {
	$course_id = intval( $course_id );
	$user_id   = $user_id ? intval( $user_id ) : get_current_user_id();
	if ( ! $course_id || ! $user_id ) {
		return false;
	}
	if ( user_can( $user_id, 'edit_post', $course_id ) ) {
		return true;
	}

	$assigned = get_user_meta( $user_id, 'mdv_assigned_courses', true );
	if ( is_array( $assigned ) && in_array( $course_id, array_map( 'intval', $assigned ), true ) ) {
		return true;
	}

	$user = get_userdata( $user_id );
	if ( ! $user ) {
		return false;
	}

	global $wpdb;
	$table = $wpdb->prefix . 'mdv_bookings';
	$found = $wpdb->get_var( $wpdb->prepare(
		"SELECT id FROM $table WHERE course_id = %d AND status = 'paid' AND ( user_id = %d OR customer_email = %s ) LIMIT 1",
		$course_id,
		$user_id,
		$user->user_email
	) );

	return (bool) apply_filters( 'mdv_user_has_course_access', ! empty( $found ), $course_id, $user_id );
}

/**
 * Whether the current visitor is allowed to use sandbox (no-Stripe-key) checkout.
 * Sandbox bookings are only allowed for administrators, or when WP_DEBUG is on,
 * so a live site without a Stripe key can never hand out free "paid" bookings.
 */
function mdv_sandbox_checkout_allowed() {
	return current_user_can( 'manage_options' ) || ( defined( 'WP_DEBUG' ) && WP_DEBUG );
}

/**
 * Render Captcha field (Cloudflare Turnstile if configured, otherwise signed Math + Honeypot).
 */
function mdv_render_captcha_field( $context = 'auth' ) {
	$site_key = trim( (string) get_option( 'mdv_turnstile_site_key', '' ) );
	$out      = '<div style="position:absolute;left:-9999px;opacity:0;height:0;overflow:hidden;" aria-hidden="true"><label>Website<input type="text" name="mdv_hp" tabindex="-1" autocomplete="off" value=""></label></div>';

	if ( '' !== $site_key && '' !== trim( (string) get_option( 'mdv_turnstile_secret_key', '' ) ) ) {
		wp_enqueue_script( 'cf-turnstile', 'https://challenges.cloudflare.com/turnstile/v0/api.js', array(), null, true );
		$out .= '<div class="cf-turnstile" data-sitekey="' . esc_attr( $site_key ) . '" style="margin:0.5rem 0 0.9rem;"></div>';
		return $out;
	}

	$a     = wp_rand( 2, 9 );
	$b     = wp_rand( 1, 9 );
	$exp   = time() + 1800;
	$sig   = wp_hash( $context . '|' . ( $a + $b ) . '|' . $exp );
	$token = base64_encode( $exp . '|' . $sig );

	$out .= '<div style="margin:0.5rem 0 0.9rem;">'
		. '<label class="mdv-label" style="margin-bottom:0;">'
		/* translators: 1: first number, 2: second number */
		. esc_html( sprintf( __( 'Security check: What is %1$d + %2$d?', 'mdv-safety' ), $a, $b ) )
		. '<input type="number" name="mdv_captcha_answer" required class="mdv-input" inputmode="numeric" autocomplete="off" placeholder="' . esc_attr__( 'Enter answer', 'mdv-safety' ) . '">'
		. '</label>'
		. '<input type="hidden" name="mdv_captcha_token" value="' . esc_attr( $token ) . '">'
		. '<input type="hidden" name="mdv_captcha_ctx" value="' . esc_attr( $context ) . '">'
		. '</div>';
	return $out;
}

/**
 * Verify Captcha submission (Turnstile or signed Math + Honeypot).
 */
function mdv_verify_captcha_submission( $params ) {
	if ( ! empty( $params['mdv_hp'] ) ) {
		return false;
	}

	$secret_key = trim( (string) get_option( 'mdv_turnstile_secret_key', '' ) );
	$site_key   = trim( (string) get_option( 'mdv_turnstile_site_key', '' ) );
	if ( '' !== $site_key && '' !== $secret_key ) {
		$token = sanitize_text_field( (string) ( $params['cf-turnstile-response'] ?? '' ) );
		if ( '' === $token ) {
			return false;
		}
		$res = wp_remote_post( 'https://challenges.cloudflare.com/turnstile/v0/siteverify', array(
			'body'    => array(
				'secret'   => $secret_key,
				'response' => $token,
				'remoteip' => function_exists( 'mdv_client_ip' ) ? mdv_client_ip() : '',
			),
			'timeout' => 10,
		) );
		if ( is_wp_error( $res ) ) {
			return false;
		}
		$body = json_decode( wp_remote_retrieve_body( $res ), true );
		return ! empty( $body['success'] );
	}

	$raw_token = (string) ( $params['mdv_captcha_token'] ?? '' );
	$answer    = trim( (string) ( $params['mdv_captcha_answer'] ?? '' ) );
	$ctx       = sanitize_key( (string) ( $params['mdv_captcha_ctx'] ?? 'auth' ) );
	if ( '' === $raw_token || '' === $answer ) {
		return false;
	}
	$decoded = base64_decode( $raw_token, true );
	if ( ! $decoded || false === strpos( $decoded, '|' ) ) {
		return false;
	}
	list( $exp, $sig ) = explode( '|', $decoded, 2 );
	if ( intval( $exp ) < time() ) {
		return false;
	}
	$expected_sig = wp_hash( $ctx . '|' . intval( $answer ) . '|' . intval( $exp ) );
	return hash_equals( $expected_sig, $sig );
}
