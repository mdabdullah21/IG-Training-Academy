<?php
/**
 * WordPress REST API Endpoints (mdv/v1) for Booking, Stripe, Progress, Quiz, B2B, Contact & AI Chat
 *
 * @package MDV_Safety_Training
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function mdv_current_user_can_manage_business() {
	if ( ! is_user_logged_in() ) {
		return false;
	}
	if ( current_user_can( 'manage_options' ) ) {
		return true;
	}
	$user = wp_get_current_user();
	return in_array( 'mdv_business_manager', (array) $user->roles, true );
}

add_action( 'rest_api_init', function() {
	$routes = array(
		'/booking/intent'    => array( 'mdv_rest_create_booking_intent', '__return_true' ),
		'/booking/confirm'   => array( 'mdv_rest_confirm_booking', '__return_true' ),
		'/progress'          => array( 'mdv_rest_update_progress', 'is_user_logged_in' ),
		'/quiz/submit'       => array( 'mdv_rest_submit_quiz', 'is_user_logged_in' ),
		'/subscribe'         => array( 'mdv_rest_subscribe', '__return_true' ),
		'/contact'           => array( 'mdv_rest_contact', '__return_true' ),
		'/business/register' => array( 'mdv_rest_register_company', '__return_true' ),
		'/auth/register'     => array( 'mdv_rest_register_student', '__return_true' ),
		'/business/employee' => array( 'mdv_rest_add_employee', 'mdv_current_user_can_manage_business' ),
		'/business/assign'   => array( 'mdv_rest_assign_course', 'mdv_current_user_can_manage_business' ),
		'/business/remove'   => array( 'mdv_rest_remove_employee', 'mdv_current_user_can_manage_business' ),
		'/ai-chat'           => array( 'mdv_rest_ai_chat', '__return_true' ),
	);
	foreach ( $routes as $route => $cfg ) {
		register_rest_route( 'mdv/v1', $route, array(
			'methods'             => 'POST',
			'callback'            => $cfg[0],
			'permission_callback' => $cfg[1],
		) );
	}
} );

function mdv_get_valid_course( $course_id ) {
	$course = get_post( intval( $course_id ) );
	if ( ! $course || 'hs_course' !== $course->post_type || 'publish' !== $course->post_status ) {
		return null;
	}
	return $course;
}

/**
 * Step 1: validate the booking, create a Stripe PaymentIntent carrying all booking details.
 */
function mdv_rest_create_booking_intent( WP_REST_Request $req ) {
	if ( ! mdv_rate_limit( 'intent', 20, 10 * MINUTE_IN_SECONDS ) ) {
		return new WP_REST_Response( array( 'error' => __( 'Too many attempts. Please try again shortly.', 'mdv-safety' ) ), 429 );
	}

	$course_id      = intval( $req->get_param( 'course_id' ) );
	$participants   = max( 1, min( 50, intval( $req->get_param( 'participants' ) ?: 1 ) ) );
	$customer_name  = sanitize_text_field( (string) $req->get_param( 'customer_name' ) );
	$customer_email = sanitize_email( (string) $req->get_param( 'customer_email' ) );
	$session_label  = sanitize_text_field( (string) $req->get_param( 'session_label' ) );
	$payment_method = in_array( $req->get_param( 'payment_method' ), array( 'stripe_card', 'google_pay' ), true ) ? $req->get_param( 'payment_method' ) : 'stripe_card';

	if ( ! mdv_get_valid_course( $course_id ) ) {
		return new WP_REST_Response( array( 'error' => __( 'Invalid course.', 'mdv-safety' ) ), 400 );
	}
	if ( empty( $customer_name ) || ! is_email( $customer_email ) ) {
		return new WP_REST_Response( array( 'error' => __( 'Valid name and email are required.', 'mdv-safety' ) ), 400 );
	}
	$session_ok = mdv_validate_session( $course_id, $session_label, $participants );
	if ( is_wp_error( $session_ok ) ) {
		return new WP_REST_Response( array( 'error' => $session_ok->get_error_message() ), 400 );
	}
	$totals = mdv_calculate_booking_totals( $course_id, $participants );
	if ( is_wp_error( $totals ) ) {
		return new WP_REST_Response( array( 'error' => $totals->get_error_message() ), 400 );
	}

	$intent = mdv_create_stripe_payment_intent( $totals['total_cents'], mdv_get_currency(), array(
		'course_id'      => $course_id,
		'participants'   => $participants,
		'customer_name'  => $customer_name,
		'customer_email' => $customer_email,
		'session_label'  => $session_label,
		'payment_method' => $payment_method,
		'user_id'        => get_current_user_id(),
	) );
	if ( is_wp_error( $intent ) ) {
		return new WP_REST_Response( array( 'error' => $intent->get_error_message() ), 400 );
	}

	return rest_ensure_response( array(
		'intent_id'     => $intent['id'],
		'client_secret' => $intent['client_secret'],
		'mode'          => $intent['mode'],
		'participants'  => $participants,
		'subtotal'      => $totals['subtotal'],
		'vat'           => $totals['vat'],
		'total'         => $totals['total'],
	) );
}

/**
 * Step 2 (after stripe.confirmPayment succeeds in the browser): verify with Stripe
 * and issue the fiscal receipt. Booking details come from the PaymentIntent metadata,
 * never from the request, so they cannot be altered after payment.
 */
function mdv_rest_confirm_booking( WP_REST_Request $req ) {
	if ( ! mdv_rate_limit( 'confirm', 30, 10 * MINUTE_IN_SECONDS ) ) {
		return new WP_REST_Response( array( 'error' => __( 'Too many attempts. Please try again shortly.', 'mdv-safety' ) ), 429 );
	}

	$intent_id = sanitize_text_field( (string) $req->get_param( 'intent_id' ) );
	$course_id = intval( $req->get_param( 'course_id' ) );
	if ( ! mdv_get_valid_course( $course_id ) ) {
		return new WP_REST_Response( array( 'error' => __( 'Invalid course selected.', 'mdv-safety' ) ), 400 );
	}

	$sandbox = 0 === strpos( $intent_id, 'pi_demo_' );
	if ( $sandbox ) {
		// Sandbox (admin / WP_DEBUG only): details come from the request.
		$meta = array(
			'participants'   => $req->get_param( 'participants' ),
			'customer_name'  => $req->get_param( 'customer_name' ),
			'customer_email' => $req->get_param( 'customer_email' ),
			'session_label'  => $req->get_param( 'session_label' ),
			'payment_method' => $req->get_param( 'payment_method' ),
			'user_id'        => get_current_user_id(),
		);
	}

	if ( $sandbox ) {
		$participants = max( 1, min( 50, intval( $meta['participants'] ) ) );
	} else {
		// Live: the participant count is read from the PaymentIntent itself, never from the request.
		if ( ! preg_match( '/^pi_[A-Za-z0-9]+$/', $intent_id ) ) {
			return new WP_REST_Response( array( 'error' => __( 'Invalid Stripe PaymentIntent ID.', 'mdv-safety' ) ), 400 );
		}
		$pre = mdv_stripe_request( 'GET', 'payment_intents/' . rawurlencode( $intent_id ) );
		if ( is_wp_error( $pre ) ) {
			return new WP_REST_Response( array( 'error' => $pre->get_error_message() ), 402 );
		}
		$participants = max( 1, min( 50, intval( $pre['metadata']['participants'] ?? 1 ) ) );
	}
	$totals       = mdv_calculate_booking_totals( $course_id, $participants );
	if ( is_wp_error( $totals ) ) {
		return new WP_REST_Response( array( 'error' => $totals->get_error_message() ), 400 );
	}

	$intent = mdv_verify_stripe_payment_intent( $intent_id, $totals['total_cents'], $course_id );
	if ( is_wp_error( $intent ) ) {
		return new WP_REST_Response( array( 'error' => $intent->get_error_message() ), 402 );
	}
	if ( ! $sandbox ) {
		$meta = $intent['metadata'];
	}

	$customer_email = sanitize_email( (string) ( $meta['customer_email'] ?? '' ) );
	$customer_name  = sanitize_text_field( (string) ( $meta['customer_name'] ?? '' ) );
	if ( empty( $customer_name ) || ! is_email( $customer_email ) ) {
		return new WP_REST_Response( array( 'error' => __( 'Valid name and email are required.', 'mdv-safety' ) ), 400 );
	}

	$booking = mdv_finalize_booking( array(
		'intent_id'      => $intent_id,
		'course_id'      => $course_id,
		'participants'   => $participants,
		'session_label'  => sanitize_text_field( (string) ( $meta['session_label'] ?? '' ) ),
		'user_id'        => intval( $meta['user_id'] ?? 0 ),
		'customer_name'  => $customer_name,
		'customer_email' => $customer_email,
		'payment_method' => in_array( $meta['payment_method'] ?? '', array( 'stripe_card', 'google_pay' ), true ) ? $meta['payment_method'] : 'stripe_card',
		'subtotal'       => $totals['subtotal'],
		'vat'            => $totals['vat'],
		'total'          => $totals['total'],
	) );
	if ( is_wp_error( $booking ) ) {
		return new WP_REST_Response( array( 'error' => $booking->get_error_message() ), 500 );
	}

	return rest_ensure_response( array(
		'success'         => true,
		'receipt_number'  => $booking['receipt_number'],
		'course_title'    => $booking['course_title'],
		'session_label'   => $booking['session_label'],
		'participants'    => intval( $booking['participants'] ),
		'subtotal'        => floatval( $booking['subtotal'] ),
		'vat'             => floatval( $booking['vat_amount'] ),
		'total'           => floatval( $booking['total_amount'] ),
		'currency_symbol' => mdv_currency_symbol(),
		'access_link'     => esc_url_raw( $booking['access_link'] ),
		'company_name'    => get_option( 'mdv_company_legal_name', 'I&G Training Academy' ),
		'company_vat'     => get_option( 'mdv_company_vat', '' ),
		'date'            => mysql2date( 'Y-m-d H:i', $booking['created_at'] ?? current_time( 'mysql' ) ),
	) );
}

/**
 * Lesson progress is tracked server-side. The browser reports "start" when a lesson
 * video begins and "complete" when it ends; a lesson only counts once at least 80%
 * of its configured duration has passed since it was started.
 */
function mdv_rest_update_progress( WP_REST_Request $req ) {
	$course_id = intval( $req->get_param( 'course_id' ) );
	$lesson_id = sanitize_text_field( (string) $req->get_param( 'lesson_id' ) );
	$event     = 'start' === $req->get_param( 'event' ) ? 'start' : 'complete';
	$user_id   = get_current_user_id();

	if ( ! mdv_get_valid_course( $course_id ) || ! mdv_user_has_course_access( $course_id, $user_id ) ) {
		return new WP_REST_Response( array( 'error' => __( 'You do not have access to this course.', 'mdv-safety' ) ), 403 );
	}

	$lessons = get_post_meta( $course_id, '_mdv_lessons', true ) ?: array();
	$lesson  = null;
	foreach ( $lessons as $l ) {
		if ( (string) ( $l['id'] ?? '' ) === $lesson_id ) {
			$lesson = $l;
			break;
		}
	}
	if ( ! $lesson ) {
		return new WP_REST_Response( array( 'error' => __( 'Unknown lesson.', 'mdv-safety' ) ), 400 );
	}

	$starts   = get_user_meta( $user_id, 'mdv_lesson_starts', true );
	$starts   = is_array( $starts ) ? $starts : array();
	$start_key = $course_id . ':' . $lesson_id;

	global $wpdb;
	$table     = $wpdb->prefix . 'mdv_progress';
	$row       = $wpdb->get_row( $wpdb->prepare( "SELECT id, completed_lessons FROM $table WHERE user_id = %d AND course_id = %d", $user_id, $course_id ), ARRAY_A );
	$completed = $row ? ( json_decode( (string) $row['completed_lessons'], true ) ?: array() ) : array();
	$valid_ids = array_map( function( $l ) { return (string) ( $l['id'] ?? '' ); }, $lessons );

	if ( 'start' === $event ) {
		if ( empty( $starts[ $start_key ] ) ) {
			$starts[ $start_key ] = time();
			update_user_meta( $user_id, 'mdv_lesson_starts', $starts );
		}
	} elseif ( ! in_array( $lesson_id, $completed, true ) ) {
		$required = intval( mdv_parse_duration_seconds( $lesson['duration'] ?? '' ) * 0.8 );
		if ( user_can( $user_id, 'edit_post', $course_id ) ) {
			$required = 0; // Staff can test the flow without watching every video.
		}
		$started  = intval( $starts[ $start_key ] ?? 0 );
		if ( ! $started ) {
			return new WP_REST_Response( array( 'error' => __( 'Please watch the lesson video first.', 'mdv-safety' ) ), 400 );
		}
		$elapsed = time() - $started;
		if ( $elapsed < $required ) {
			return new WP_REST_Response( array(
				/* translators: %d: minutes remaining */
				'error' => sprintf( __( 'Please keep watching — about %d more minute(s) of this lesson remaining.', 'mdv-safety' ), max( 1, (int) ceil( ( $required - $elapsed ) / 60 ) ) ),
			), 400 );
		}
		$completed[] = $lesson_id;
	}

	$completed = array_values( array_unique( array_intersect( $completed, $valid_ids ) ) );
	$percent   = min( 100, intval( round( ( count( $completed ) / max( 1, count( $lessons ) ) ) * 100 ) ) );
	$data      = array(
		'user_id'           => $user_id,
		'course_id'         => $course_id,
		'completed_lessons' => wp_json_encode( $completed ),
		'progress_percent'  => $percent,
	);
	if ( $row ) {
		$wpdb->update( $table, $data, array( 'id' => $row['id'] ) );
	} else {
		$wpdb->insert( $table, $data );
	}

	return rest_ensure_response( array(
		'progress_percent'  => $percent,
		'completed_lessons' => $completed,
		'quiz_unlocked'     => $percent >= 100,
	) );
}

function mdv_rest_submit_quiz( WP_REST_Request $req ) {
	$course_id = intval( $req->get_param( 'course_id' ) );
	$answers   = (array) $req->get_param( 'answers' );
	$user_id   = get_current_user_id();

	if ( ! mdv_get_valid_course( $course_id ) || ! mdv_user_has_course_access( $course_id, $user_id ) ) {
		return new WP_REST_Response( array( 'error' => __( 'You do not have access to this course.', 'mdv-safety' ) ), 403 );
	}
	if ( ! mdv_rate_limit( 'quiz_' . $user_id . '_' . $course_id, 10, HOUR_IN_SECONDS ) ) {
		return new WP_REST_Response( array( 'error' => __( 'Too many attempts. Please review the modules and try again later.', 'mdv-safety' ) ), 429 );
	}

	$quiz = get_post_meta( $course_id, '_mdv_quiz', true ) ?: array();
	if ( empty( $quiz ) ) {
		return new WP_REST_Response( array( 'error' => __( 'No quiz configured for this course.', 'mdv-safety' ) ), 400 );
	}

	global $wpdb;
	$table    = $wpdb->prefix . 'mdv_progress';
	$progress = $wpdb->get_row( $wpdb->prepare( "SELECT id, progress_percent, quiz_passed, certificate_code FROM $table WHERE user_id = %d AND course_id = %d", $user_id, $course_id ), ARRAY_A );
	if ( ! $progress || intval( $progress['progress_percent'] ) < 100 ) {
		return new WP_REST_Response( array( 'error' => __( 'Complete all video modules before submitting the quiz.', 'mdv-safety' ) ), 403 );
	}

	$correct_count = 0;
	foreach ( $quiz as $idx => $q ) {
		if ( isset( $answers[ $idx ] ) && intval( $answers[ $idx ] ) === intval( $q['correct'] ) ) {
			$correct_count++;
		}
	}
	$score  = intval( round( ( $correct_count / max( 1, count( $quiz ) ) ) * 100 ) );
	$passed = $score >= 70 ? 1 : 0;

	// Keep an already-issued certificate; never downgrade a pass.
	if ( intval( $progress['quiz_passed'] ) ) {
		return rest_ensure_response( array( 'score' => $score, 'passed' => true, 'certificate_code' => $progress['certificate_code'] ) );
	}

	$cert = $passed ? 'CERT-' . strtoupper( substr( wp_hash( $course_id . '-' . $user_id . '-' . microtime() ), 0, 10 ) ) : '';
	$wpdb->update(
		$table,
		array( 'quiz_score' => $score, 'quiz_passed' => $passed, 'certificate_code' => $cert ),
		array( 'id' => $progress['id'] )
	);

	return rest_ensure_response( array(
		'score'            => $score,
		'passed'           => (bool) $passed,
		'certificate_code' => $cert,
	) );
}

function mdv_rest_subscribe( WP_REST_Request $req ) {
	if ( ! mdv_rate_limit( 'subscribe', 5, HOUR_IN_SECONDS ) ) {
		return new WP_REST_Response( array( 'error' => __( 'Too many attempts. Please try again later.', 'mdv-safety' ) ), 429 );
	}
	global $wpdb;
	$email = sanitize_email( (string) $req->get_param( 'email' ) );
	if ( ! is_email( $email ) ) {
		return new WP_REST_Response( array( 'error' => __( 'Please enter a valid email address.', 'mdv-safety' ) ), 400 );
	}
	$table = $wpdb->prefix . 'mdv_subscribers';
	$wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO $table (email) VALUES (%s)", $email ) );
	return rest_ensure_response( array( 'success' => true, 'message' => __( 'Subscribed to live course updates.', 'mdv-safety' ) ) );
}

function mdv_rest_contact( WP_REST_Request $req ) {
	// Honeypot: real users never fill the hidden "website" field.
	if ( '' !== (string) $req->get_param( 'website' ) ) {
		return rest_ensure_response( array( 'success' => true, 'message' => __( "Thanks! We've received your enquiry.", 'mdv-safety' ) ) );
	}
	if ( ! mdv_rate_limit( 'contact', 5, HOUR_IN_SECONDS ) ) {
		return new WP_REST_Response( array( 'error' => __( 'Too many messages. Please try again later or contact us on WhatsApp.', 'mdv-safety' ) ), 429 );
	}

	$name    = sanitize_text_field( (string) $req->get_param( 'name' ) );
	$email   = sanitize_email( (string) $req->get_param( 'email' ) );
	$phone   = sanitize_text_field( (string) $req->get_param( 'phone' ) );
	$type    = sanitize_text_field( (string) $req->get_param( 'enquiry_type' ) );
	$message = mb_substr( sanitize_textarea_field( (string) $req->get_param( 'message' ) ), 0, 5000 );

	if ( empty( $name ) || ! is_email( $email ) || empty( $message ) ) {
		return new WP_REST_Response( array( 'error' => __( 'Please fill in your name, valid email, and message.', 'mdv-safety' ) ), 400 );
	}

	$to      = get_option( 'admin_email' );
	$subject = sprintf( '[I&G Enquiry] %s — %s', $type ?: 'General', $name );
	$body    = "Name: $name\nEmail: $email\nPhone: $phone\nType: $type\n\nMessage:\n$message\n";
	$safe_nm = str_replace( array( '"', '<', '>' ), '', $name );
	wp_mail( $to, $subject, $body, array( 'Reply-To: "' . $safe_nm . '" <' . $email . '>' ) );

	return rest_ensure_response( array(
		'success' => true,
		'message' => __( "Thanks! We've received your enquiry and will respond within one working day.", 'mdv-safety' ),
	) );
}

function mdv_send_mail( $to, $subject, $body, $headers = array() ) {
	$sent = wp_mail( $to, $subject, $body, $headers );
	if ( ! $sent ) {
		error_log( sprintf( '[I&G Academy] wp_mail failed for recipient %s (subject: %s)', (string) $to, (string) $subject ) );
	}
	return $sent;
}

function mdv_rest_register_company( WP_REST_Request $req ) {
	if ( ! mdv_rate_limit( 'reg', 5, 15 * MINUTE_IN_SECONDS ) ) {
		return new WP_REST_Response( array( 'error' => __( 'Too many registration attempts. Please try again later.', 'mdv-safety' ) ), 429 );
	}
	if ( function_exists( 'mdv_verify_captcha_submission' ) && ! mdv_verify_captcha_submission( $req->get_params() ) ) {
		return new WP_REST_Response( array( 'error' => __( 'Please complete the security check correctly.', 'mdv-safety' ) ), 400 );
	}

	$company = sanitize_text_field( (string) $req->get_param( 'company_name' ) );
	$name    = sanitize_text_field( (string) $req->get_param( 'manager_name' ) );
	$email   = sanitize_email( (string) $req->get_param( 'email' ) );
	$pass    = (string) $req->get_param( 'password' );

	if ( empty( $company ) || empty( $name ) || ! is_email( $email ) || strlen( $pass ) < 8 ) {
		return new WP_REST_Response( array( 'error' => __( 'Company name, manager name, valid email, and a password of at least 8 characters are required.', 'mdv-safety' ) ), 400 );
	}
	if ( email_exists( $email ) || username_exists( $email ) ) {
		return new WP_REST_Response( array( 'error' => __( 'An account with this email already exists.', 'mdv-safety' ) ), 400 );
	}
	$user_id = wp_create_user( $email, $pass, $email );
	if ( is_wp_error( $user_id ) ) {
		return new WP_REST_Response( array( 'error' => $user_id->get_error_message() ), 400 );
	}
	wp_update_user( array( 'ID' => $user_id, 'display_name' => $name, 'role' => 'mdv_business_manager' ) );
	update_user_meta( $user_id, 'mdv_company_name', $company );

	// Let the academy and the new business manager know.
	mdv_send_mail( get_option( 'admin_email' ), sprintf( '[I&G] New business account: %s', $company ), "Company: $company\nManager: $name\nEmail: $email\n" );
	mdv_send_mail(
		$email,
		__( 'Welcome to I&G Training Academy — Business Account Created', 'mdv-safety' ),
		sprintf( "Hello %s,\n\nYour business account for %s is ready.\nAccess your Business Portal here: %s\n\nRegards,\nI&G Training Academy", $name, $company, home_url( '/business/' ) )
	);

	wp_set_current_user( $user_id );
	wp_set_auth_cookie( $user_id );
	return rest_ensure_response( array( 'success' => true ) );
}

function mdv_rest_register_student( WP_REST_Request $req ) {
	if ( ! mdv_rate_limit( 'sreg', 5, 15 * MINUTE_IN_SECONDS ) ) {
		return new WP_REST_Response( array( 'error' => __( 'Too many registration attempts. Please try again later.', 'mdv-safety' ) ), 429 );
	}
	if ( function_exists( 'mdv_verify_captcha_submission' ) && ! mdv_verify_captcha_submission( $req->get_params() ) ) {
		return new WP_REST_Response( array( 'error' => __( 'Please complete the security check correctly.', 'mdv-safety' ) ), 400 );
	}

	$name  = sanitize_text_field( (string) $req->get_param( 'name' ) );
	$email = sanitize_email( (string) $req->get_param( 'email' ) );
	$pass  = (string) $req->get_param( 'password' );

	if ( empty( $name ) || ! is_email( $email ) || strlen( $pass ) < 8 ) {
		return new WP_REST_Response( array( 'error' => __( 'Full name, valid email, and password of at least 8 characters are required.', 'mdv-safety' ) ), 400 );
	}
	if ( email_exists( $email ) || username_exists( $email ) ) {
		return new WP_REST_Response( array( 'error' => __( 'An account with this email already exists.', 'mdv-safety' ) ), 400 );
	}

	$user_id = wp_create_user( $email, $pass, $email );
	if ( is_wp_error( $user_id ) ) {
		return new WP_REST_Response( array( 'error' => $user_id->get_error_message() ), 400 );
	}
	wp_update_user( array( 'ID' => $user_id, 'display_name' => $name, 'role' => 'subscriber' ) );

	mdv_send_mail(
		$email,
		__( 'Welcome to I&G Training Academy — Registration Confirmed', 'mdv-safety' ),
		sprintf( "Hello %s,\n\nThank you for registering with I&G Training Academy.\nAccess your Student Dashboard here: %s\n\nRegards,\nI&G Training Academy", $name, home_url( '/dashboard/' ) )
	);

	wp_set_current_user( $user_id );
	wp_set_auth_cookie( $user_id );
	return rest_ensure_response( array( 'success' => true ) );
}

function mdv_rest_add_employee( WP_REST_Request $req ) {
	$manager_id = get_current_user_id();
	$name       = sanitize_text_field( (string) $req->get_param( 'name' ) );
	$email      = sanitize_email( (string) $req->get_param( 'email' ) );
	$dept       = sanitize_text_field( (string) $req->get_param( 'department' ) );

	if ( empty( $name ) || ! is_email( $email ) ) {
		return new WP_REST_Response( array( 'error' => __( 'Valid employee name and email are required.', 'mdv-safety' ) ), 400 );
	}
	if ( email_exists( $email ) || username_exists( $email ) ) {
		return new WP_REST_Response( array( 'error' => __( 'Employee email already registered.', 'mdv-safety' ) ), 400 );
	}
	$emp_id = wp_create_user( $email, wp_generate_password( 24, true ), $email );
	if ( is_wp_error( $emp_id ) ) {
		return new WP_REST_Response( array( 'error' => $emp_id->get_error_message() ), 400 );
	}
	wp_update_user( array( 'ID' => $emp_id, 'display_name' => $name, 'role' => 'mdv_employee' ) );
	update_user_meta( $emp_id, 'mdv_manager_id', $manager_id );
	update_user_meta( $emp_id, 'mdv_department', $dept );

	$emp_user = get_user_by( 'id', $emp_id );
	$reset_key = $emp_user ? get_password_reset_key( $emp_user ) : '';
	if ( $emp_user && ! is_wp_error( $reset_key ) && function_exists( 'mdv_login_page_url' ) ) {
		$set_url = mdv_login_page_url( array(
			'view'  => 'reset',
			'key'   => $reset_key,
			'login' => rawurlencode( $emp_user->user_login ),
		) );
		mdv_send_mail(
			$email,
			__( 'I&G Training Academy — Set Your Password', 'mdv-safety' ),
			sprintf( "Hello %s,\n\nYour employer has added you to I&G Training Academy.\nPlease set your password using the link below:\n%s\n\nRegards,\nI&G Training Academy", $name, $set_url )
		);
	} else {
		wp_new_user_notification( $emp_id, null, 'user' );
	}

	return rest_ensure_response( array( 'success' => true, 'employee_id' => $emp_id ) );
}

function mdv_rest_assign_course( WP_REST_Request $req ) {
	$employee_id = intval( $req->get_param( 'employee_id' ) );
	$course_id   = intval( $req->get_param( 'course_id' ) );
	$employee    = get_user_by( 'id', $employee_id );
	$course      = mdv_get_valid_course( $course_id );

	if ( ! $employee || ! $course ) {
		return new WP_REST_Response( array( 'error' => __( 'Invalid employee or course.', 'mdv-safety' ) ), 400 );
	}
	if ( ! current_user_can( 'manage_options' ) && intval( get_user_meta( $employee_id, 'mdv_manager_id', true ) ) !== get_current_user_id() ) {
		return new WP_REST_Response( array( 'error' => __( 'You do not manage this employee.', 'mdv-safety' ) ), 403 );
	}

	$assigned = get_user_meta( $employee_id, 'mdv_assigned_courses', true );
	$assigned = is_array( $assigned ) ? array_map( 'intval', $assigned ) : array();
	if ( ! in_array( $course_id, $assigned, true ) ) {
		$assigned[] = $course_id;
	}
	update_user_meta( $employee_id, 'mdv_assigned_courses', $assigned );
	update_user_meta( $employee_id, 'mdv_assigned_course_id', $course_id );

	$due_date = sanitize_text_field( (string) $req->get_param( 'due_date' ) );
	if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $due_date ) ) {
		$due = get_user_meta( $employee_id, 'mdv_course_due', true );
		$due = is_array( $due ) ? $due : array();
		$due[ $course_id ] = $due_date;
		update_user_meta( $employee_id, 'mdv_course_due', $due );
	}

	$due_line = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $due_date ) ? "\nDue date: " . $due_date : '';
	$subject  = sprintf( __( 'New Training Assigned: %s', 'mdv-safety' ), $course->post_title );
	$body     = sprintf(
		"Hello %s,\n\nYou have been assigned the course: %s.%s\nAccess it here: %s\n\nRegards,\nI&G Training Academy",
		$employee->display_name,
		$course->post_title,
		$due_line,
		get_permalink( $course_id )
	);
	mdv_send_mail( $employee->user_email, $subject, $body );

	return rest_ensure_response( array( 'success' => true ) );
}

function mdv_rest_ai_chat( WP_REST_Request $req ) {
	if ( ! mdv_rate_limit( 'ai', 30, 10 * MINUTE_IN_SECONDS ) ) {
		return new WP_REST_Response( array( 'reply' => __( 'You have sent a lot of messages — please wait a moment, or reach our team directly.', 'mdv-safety' ), 'actions' => mdv_ai_contact_actions() ), 429 );
	}
	$question = mb_substr( sanitize_text_field( (string) $req->get_param( 'message' ) ), 0, 400 );
	if ( '' === $question ) {
		return new WP_REST_Response( array( 'reply' => __( 'Please type a question about our courses or training.', 'mdv-safety' ) ), 400 );
	}
	return rest_ensure_response( mdv_ai_answer( $question ) );
}

/**
 * Remove an employee from the manager's company. The WordPress account and
 * training history are kept (certificates stay valid); only the link is removed.
 */
function mdv_rest_remove_employee( WP_REST_Request $req ) {
	$employee_id = intval( $req->get_param( 'employee_id' ) );
	$employee    = get_user_by( 'id', $employee_id );
	if ( ! $employee ) {
		return new WP_REST_Response( array( 'error' => __( 'Invalid employee.', 'mdv-safety' ) ), 400 );
	}
	if ( ! current_user_can( 'manage_options' ) && intval( get_user_meta( $employee_id, 'mdv_manager_id', true ) ) !== get_current_user_id() ) {
		return new WP_REST_Response( array( 'error' => __( 'You do not manage this employee.', 'mdv-safety' ) ), 403 );
	}
	delete_user_meta( $employee_id, 'mdv_manager_id' );
	return rest_ensure_response( array( 'success' => true ) );
}
