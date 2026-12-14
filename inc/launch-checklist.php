<?php
/**
 * Launch checklist: what still needs doing before the site takes real bookings.
 * Shown on Safety Platform → Launch Checklist and as a dashboard widget.
 *
 * @package MDV_Safety_Training
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function mdv_launch_checks() {
	global $wpdb;
	$secret  = (string) get_option( 'mdv_stripe_secret_key', '' );
	$public  = (string) get_option( 'mdv_stripe_publishable_key', '' );
	$hook    = (string) get_option( 'mdv_stripe_webhook_secret', '' );
	$settings = admin_url( 'admin.php?page=mdv-safety-settings' );

	$demo_titles = array( 'Fire Safety Awareness', 'Emergency First Aid at Work', 'Manual Handling', 'Risk Assessment Essentials', 'Workplace Health & Safety', 'Mental Health Awareness', 'Fire Marshal / Warden', 'COSHH Awareness' );
	$sample_video = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->postmeta} pm JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE p.post_type = 'hs_course' AND p.post_status = 'publish' AND pm.meta_key = '_mdv_lessons' AND pm.meta_value LIKE '%commondatastorage.googleapis.com%'" );
	$no_price = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} p LEFT JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = '_mdv_price' WHERE p.post_type = 'hs_course' AND p.post_status = 'publish' AND ( pm.meta_value IS NULL OR pm.meta_value = '' OR pm.meta_value = '0' )" );
	$courses  = (int) wp_count_posts( 'hs_course' )->publish;

	$smtp_plugins = array( 'wp-mail-smtp/wp_mail_smtp.php', 'fluent-smtp/fluent-smtp.php', 'post-smtp/postman-smtp.php', 'easy-wp-smtp/easy-wp-smtp.php', 'smtp-mailer/main.php' );
	$active       = (array) get_option( 'active_plugins', array() );
	$has_smtp     = (bool) array_intersect( $smtp_plugins, $active ) || ( function_exists( 'svsmtp_is_configured' ) && svsmtp_is_configured() );

	return array(
		array( ! empty( $secret ) && ! empty( $public ), __( 'Stripe secret & publishable keys entered', 'mdv-safety' ), __( 'Without keys, customers cannot pay (only admins can make test bookings).', 'mdv-safety' ), $settings ),
		array( 0 === strpos( $secret, 'sk_live_' ) || 0 === strpos( $secret, 'rk_live_' ), __( 'Stripe is in LIVE mode (sk_live_… key)', 'mdv-safety' ), __( 'Test keys (sk_test_…) take no real money. Switch to live keys on launch day.', 'mdv-safety' ), $settings ),
		array( ! empty( $hook ), __( 'Stripe webhook signing secret entered', 'mdv-safety' ), sprintf( __( 'Add endpoint %s for event payment_intent.succeeded in Stripe → Developers → Webhooks.', 'mdv-safety' ), rest_url( 'mdv/v1/stripe/webhook' ) ), $settings ),
		array( '' !== trim( (string) get_option( 'mdv_company_legal_name', '' ) ) && '' !== trim( (string) get_option( 'mdv_company_vat', '' ) ), __( 'Company legal name & VAT number set (printed on fiscal receipts)', 'mdv-safety' ), '', $settings ),
		array( '1' !== (string) get_option( 'mdv_show_sample_prices', '1' ), __( '"sample" label next to prices turned off', 'mdv-safety' ), __( 'Untick "Preview mode prices" once real prices are entered.', 'mdv-safety' ), $settings ),
		array( $courses > 0 && 0 === $no_price, __( 'Every published course has a price', 'mdv-safety' ), sprintf( _n( '%d course has no price (it shows "Price on request").', '%d courses have no price (they show "Price on request").', $no_price, 'mdv-safety' ), $no_price ), admin_url( 'edit.php?post_type=hs_course' ) ),
		array( 0 === $sample_video, __( 'No sample/demo videos left in courses', 'mdv-safety' ), sprintf( _n( '%d course still uses the demo video.', '%d courses still use the demo video.', $sample_video, 'mdv-safety' ), $sample_video ), admin_url( 'edit.php?post_type=hs_course' ) ),
		array( 0 === count( array_filter( $demo_titles, 'mdv_find_course_by_title' ) ) || '1' === (string) get_option( 'mdv_demo_courses_reviewed', '0' ), __( 'Demo courses reviewed (edited with real content or deleted)', 'mdv-safety' ), __( 'The 8 starter courses contain placeholder text, dates and quizzes.', 'mdv-safety' ), admin_url( 'edit.php?post_type=hs_course' ) ),
		array( 0 === strpos( home_url(), 'https://' ), __( 'Site uses HTTPS (SSL)', 'mdv-safety' ), __( 'Stripe and Google Pay require HTTPS on the live domain.', 'mdv-safety' ), admin_url( 'options-general.php' ) ),
		array( '' !== (string) get_option( 'permalink_structure' ), __( 'Pretty permalinks enabled', 'mdv-safety' ), __( 'Settings → Permalinks → "Post name".', 'mdv-safety' ), admin_url( 'options-permalink.php' ) ),
		array( '1' === (string) get_option( 'blog_public' ), __( 'Search engines allowed to index the site', 'mdv-safety' ), __( 'Settings → Reading → untick "Discourage search engines" on launch.', 'mdv-safety' ), admin_url( 'options-reading.php' ) ),
		array( $has_smtp, __( 'SMTP email plugin active (receipts & invitations get delivered)', 'mdv-safety' ), __( 'Install Softvence SMTP Mailer (or WP Mail SMTP / FluentSMTP), switch it on and send a test email.', 'mdv-safety' ), admin_url( 'plugin-install.php?s=smtp&tab=search' ) ),
	);
}

function mdv_render_launch_checklist( $compact = false ) {
	$checks = mdv_launch_checks();
	$done   = count( array_filter( $checks, function( $c ) { return $c[0]; } ) );
	echo '<p><strong>' . esc_html( sprintf( __( '%1$d of %2$d ready', 'mdv-safety' ), $done, count( $checks ) ) ) . '</strong></p>';
	echo '<ul style="margin:0;">';
	foreach ( $checks as $c ) {
		echo '<li style="display:flex;gap:8px;align-items:flex-start;margin:0 0 8px;">';
		echo '<span class="dashicons ' . ( $c[0] ? 'dashicons-yes-alt" style="color:#00a32a;' : 'dashicons-warning" style="color:#dba617;' ) . '"></span><span>';
		echo $c[0] ? esc_html( $c[1] ) : '<a href="' . esc_url( $c[3] ) . '">' . esc_html( $c[1] ) . '</a>';
		if ( ! $c[0] && $c[2] && ! $compact ) {
			echo '<br><span class="description">' . esc_html( $c[2] ) . '</span>';
		}
		echo '</span></li>';
	}
	echo '</ul>';
}

function mdv_render_launch_checklist_page() {
	if ( isset( $_POST['mdv_demo_reviewed'] ) && check_admin_referer( 'mdv_demo_reviewed' ) ) {
		update_option( 'mdv_demo_courses_reviewed', '1' );
	}
	echo '<div class="wrap"><h1>' . esc_html__( 'Launch Checklist', 'mdv-safety' ) . '</h1>';
	echo '<div class="card" style="max-width:820px;">';
	mdv_render_launch_checklist();
	echo '<form method="post" style="margin-top:12px;">';
	wp_nonce_field( 'mdv_demo_reviewed' );
	echo '<button class="button" name="mdv_demo_reviewed" value="1">' . esc_html__( 'I have reviewed the starter courses', 'mdv-safety' ) . '</button></form>';
	echo '</div></div>';
}

add_action( 'wp_dashboard_setup', function() {
	if ( current_user_can( 'manage_options' ) ) {
		wp_add_dashboard_widget( 'mdv_launch_checklist', __( 'I&G Academy — Launch Checklist', 'mdv-safety' ), function() { mdv_render_launch_checklist( true ); } );
	}
} );
