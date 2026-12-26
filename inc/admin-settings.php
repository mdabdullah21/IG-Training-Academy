<?php
/**
 * WordPress Admin Settings: Bookings/Accounting Ledger, Stripe/AI/WhatsApp Config, Instructional Video Guides
 *
 * @package MDV_Safety_Training
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Admin menu is registered in inc/admin-menu.php (I&G Academy).

function mdv_render_admin_bookings_page() {
	global $wpdb;
	$table = $wpdb->prefix . 'mdv_bookings';
	if ( isset( $_GET['mdv_set_status'], $_GET['booking'] ) && check_admin_referer( 'mdv_booking_status' ) ) {
		$new = sanitize_key( wp_unslash( $_GET['mdv_set_status'] ) );
		if ( in_array( $new, array( 'paid', 'cancelled', 'refunded' ), true ) ) {
			$wpdb->update( $table, array( 'status' => $new ), array( 'id' => intval( $_GET['booking'] ) ) );
			echo '<div class="notice notice-success"><p>' . esc_html__( 'Booking status updated. Remember to issue any refund in your Stripe Dashboard.', 'mdv-safety' ) . '</p></div>';
		}
	}
	$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
	if ( $search ) {
		$like = '%' . $wpdb->esc_like( $search ) . '%';
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $table WHERE receipt_number LIKE %s OR customer_email LIKE %s OR customer_name LIKE %s OR course_title LIKE %s ORDER BY created_at DESC LIMIT 500", $like, $like, $like, $like ), ARRAY_A );
	} else {
		$rows = $wpdb->get_results( "SELECT * FROM $table ORDER BY created_at DESC LIMIT 200", ARRAY_A );
	}
	$export_url = wp_nonce_url( admin_url( 'admin.php?page=mdv-bookings&mdv_export_csv=1' ), 'mdv_export_accounting' );
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Course Bookings, Fiscal Receipts & Stripe Accounting Ledger', 'mdv-safety' ); ?></h1>
		<form method="get" style="display:flex;gap:8px;align-items:center;margin:12px 0;">
			<input type="hidden" name="page" value="mdv-bookings">
			<input type="search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Receipt, name, email or course', 'mdv-safety' ); ?>" class="regular-text">
			<button class="button"><?php esc_html_e( 'Search bookings', 'mdv-safety' ); ?></button>
			<a href="<?php echo esc_url( $export_url ); ?>" class="button button-primary"><?php esc_html_e( 'Export Accounting CSV (Stripe & VAT)', 'mdv-safety' ); ?></a>
		</form>
		<table class="widefat striped">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Receipt No', 'mdv-safety' ); ?></th>
					<th><?php esc_html_e( 'Date', 'mdv-safety' ); ?></th>
					<th><?php esc_html_e( 'Course', 'mdv-safety' ); ?></th>
					<th><?php esc_html_e( 'Session', 'mdv-safety' ); ?></th>
					<th><?php esc_html_e( 'Participants', 'mdv-safety' ); ?></th>
					<th><?php esc_html_e( 'Customer', 'mdv-safety' ); ?></th>
					<th><?php esc_html_e( 'Method', 'mdv-safety' ); ?></th>
					<th><?php esc_html_e( 'Subtotal', 'mdv-safety' ); ?></th>
					<th><?php esc_html_e( 'VAT', 'mdv-safety' ); ?></th>
					<th><?php esc_html_e( 'Total', 'mdv-safety' ); ?></th>
					<th><?php esc_html_e( 'Status', 'mdv-safety' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php if ( empty( $rows ) ) : ?>
					<tr><td colspan="11"><?php esc_html_e( 'No bookings recorded yet.', 'mdv-safety' ); ?></td></tr>
				<?php else :
					foreach ( $rows as $r ) : ?>
						<tr>
							<td><strong><?php echo esc_html( $r['receipt_number'] ); ?></strong></td>
							<td><?php echo esc_html( $r['created_at'] ); ?></td>
							<td><?php echo esc_html( $r['course_title'] ); ?></td>
							<td><?php echo esc_html( $r['session_label'] ); ?></td>
							<td><?php echo intval( $r['participants'] ?? 1 ); ?></td>
							<td><?php echo esc_html( $r['customer_name'] ); ?><br><small><?php echo esc_html( $r['customer_email'] ); ?></small></td>
							<td><?php echo esc_html( $r['payment_method'] ); ?></td>
							<td><?php echo esc_html( ( mdv_allowed_currencies()[ $r['currency'] ?? 'EUR' ] ?? '€' ) . $r['subtotal'] ); ?></td>
							<td><?php echo esc_html( ( mdv_allowed_currencies()[ $r['currency'] ?? 'EUR' ] ?? '€' ) . $r['vat_amount'] ); ?></td>
							<td><strong><?php echo esc_html( ( mdv_allowed_currencies()[ $r['currency'] ?? 'EUR' ] ?? '€' ) . $r['total_amount'] ); ?></strong></td>
							<td>
								<strong><?php echo esc_html( strtoupper( $r['status'] ) ); ?></strong>
								<div class="row-actions visible">
									<?php foreach ( array( 'paid' => __( 'Paid', 'mdv-safety' ), 'cancelled' => __( 'Cancel', 'mdv-safety' ), 'refunded' => __( 'Refunded', 'mdv-safety' ) ) as $st => $lbl ) :
										if ( $st === $r['status'] ) {
											continue;
										} ?>
										<a href="<?php echo esc_url( wp_nonce_url( add_query_arg( array( 'page' => 'mdv-bookings', 'mdv_set_status' => $st, 'booking' => intval( $r['id'] ) ), admin_url( 'admin.php' ) ), 'mdv_booking_status' ) ); ?>" onclick="return confirm('<?php echo esc_js( __( 'Change this booking status?', 'mdv-safety' ) ); ?>');"><?php echo esc_html( $lbl ); ?></a>
									<?php endforeach; ?>
								</div>
							</td>
						</tr>
					<?php endforeach;
				endif; ?>
			</tbody>
		</table>
	</div>
	<?php
}

function mdv_render_admin_settings_page() {
	if ( isset( $_POST['mdv_save_settings'] ) && check_admin_referer( 'mdv_settings_nonce' ) ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'mdv-safety' ) );
		}

		if ( isset( $_POST['mdv_currency'] ) ) {
			$cur = strtoupper( sanitize_text_field( wp_unslash( $_POST['mdv_currency'] ) ) );
			if ( array_key_exists( $cur, mdv_allowed_currencies() ) ) {
				update_option( 'mdv_currency', $cur );
			}
		}
		update_option( 'mdv_show_sample_prices', empty( $_POST['mdv_show_sample_prices'] ) ? '0' : '1' );
		if ( isset( $_POST['mdv_vat_rate'] ) ) {
			$vat = floatval( wp_unslash( $_POST['mdv_vat_rate'] ) );
			update_option( 'mdv_vat_rate', (string) max( 0, min( 100, $vat ) ) );
		}

		$plain_keys = array(
			'mdv_stripe_publishable_key',
			'mdv_turnstile_site_key',
			'mdv_company_legal_name',
			'mdv_company_vat',
			'mdv_whatsapp_number',
		);
		foreach ( $plain_keys as $k ) {
			if ( isset( $_POST[ $k ] ) ) {
				update_option( $k, sanitize_text_field( wp_unslash( $_POST[ $k ] ) ) );
			}
		}

		// Secret keys are only updated when a new non-empty value is submitted (never echoed in HTML).
		foreach ( array( 'mdv_stripe_secret_key', 'mdv_stripe_webhook_secret', 'mdv_gemini_api_key', 'mdv_turnstile_secret_key' ) as $secret_key ) {
			if ( isset( $_POST[ $secret_key ] ) ) {
				$val = trim( sanitize_text_field( wp_unslash( $_POST[ $secret_key ] ) ) );
				if ( '' !== $val ) {
					update_option( $secret_key, $val );
				}
			}
		}

		echo '<div class="notice notice-success"><p>' . esc_html__( 'Settings saved.', 'mdv-safety' ) . '</p></div>';
	}

	$has_stripe_sk = ! empty( get_option( 'mdv_stripe_secret_key', '' ) );
	$has_gemini    = ! empty( get_option( 'mdv_gemini_api_key', '' ) );
	$has_turnstile = ! empty( get_option( 'mdv_turnstile_secret_key', '' ) );
	$has_whsec     = ! empty( get_option( 'mdv_stripe_webhook_secret', '' ) );
	$currency      = get_option( 'mdv_currency', 'EUR' );
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Platform Settings (Stripe, Fiscal Receipts, WhatsApp & AI)', 'mdv-safety' ); ?></h1>
		<form method="post">
			<?php wp_nonce_field( 'mdv_settings_nonce' ); ?>
			<table class="form-table">
				<tr><th>Stripe Publishable Key</th><td><input type="text" name="mdv_stripe_publishable_key" value="<?php echo esc_attr( get_option( 'mdv_stripe_publishable_key', '' ) ); ?>" class="regular-text"></td></tr>
				<tr>
					<th>Stripe Secret Key</th>
					<td>
						<input type="password" name="mdv_stripe_secret_key" value="" autocomplete="new-password" placeholder="<?php echo $has_stripe_sk ? esc_attr__( 'Saved (enter new key to replace)', 'mdv-safety' ) : 'sk_live_...'; ?>" class="regular-text">
					</td>
				</tr>
				<tr>
					<th>Stripe Webhook Signing Secret</th>
					<td>
						<input type="password" name="mdv_stripe_webhook_secret" value="" autocomplete="new-password" placeholder="<?php echo $has_whsec ? esc_attr__( 'Saved (enter new secret to replace)', 'mdv-safety' ) : 'whsec_...'; ?>" class="regular-text">
						<p class="description">
							<?php esc_html_e( 'In Stripe Dashboard → Developers → Webhooks, add this endpoint for the event payment_intent.succeeded, then paste its signing secret here:', 'mdv-safety' ); ?>
							<code><?php echo esc_html( rest_url( 'mdv/v1/stripe/webhook' ) ); ?></code>
						</p>
					</td>
				</tr>
				<?php if ( ! get_option( 'mdv_stripe_secret_key', '' ) ) : ?>
				<tr><th></th><td><p class="description" style="color:#b45309;"><?php esc_html_e( 'No Stripe secret key yet: public checkout is disabled. Administrators can still place sandbox test bookings.', 'mdv-safety' ); ?></p></td></tr>
				<?php endif; ?>
				<tr>
					<th><?php esc_html_e( 'Preview mode prices', 'mdv-safety' ); ?></th>
					<td><label><input type="checkbox" name="mdv_show_sample_prices" value="1" <?php checked( get_option( 'mdv_show_sample_prices', '1' ), '1' ); ?>> <?php esc_html_e( 'Show "sample" next to prices (turn off when real prices are entered)', 'mdv-safety' ); ?></label></td>
				</tr>
				<tr>
					<th>Currency</th>
					<td>
						<select name="mdv_currency">
							<option value="EUR" <?php selected( $currency, 'EUR' ); ?>>EUR (&euro;)</option>
							<option value="GBP" <?php selected( $currency, 'GBP' ); ?>>GBP (&pound;)</option>
							<option value="USD" <?php selected( $currency, 'USD' ); ?>>USD ($)</option>
						</select>
					</td>
				</tr>
				<tr><th>VAT Rate (%)</th><td><input type="number" step="0.1" name="mdv_vat_rate" value="<?php echo esc_attr( get_option( 'mdv_vat_rate', '18' ) ); ?>" class="small-text"></td></tr>
				<tr><th>Company Legal Name</th><td><input type="text" name="mdv_company_legal_name" value="<?php echo esc_attr( get_option( 'mdv_company_legal_name', 'I&G Training Academy' ) ); ?>" class="regular-text"></td></tr>
				<tr><th>Company VAT Number</th><td><input type="text" name="mdv_company_vat" value="<?php echo esc_attr( get_option( 'mdv_company_vat', '' ) ); ?>" class="regular-text"></td></tr>
				<tr><th>WhatsApp Number (with country code)</th><td><input type="text" name="mdv_whatsapp_number" value="<?php echo esc_attr( get_option( 'mdv_whatsapp_number', '35699764900' ) ); ?>" class="regular-text"></td></tr>
				<tr>
					<th>AI Chatbot API Key (Optional Gemini)</th>
					<td>
						<input type="password" name="mdv_gemini_api_key" value="" autocomplete="new-password" placeholder="<?php echo $has_gemini ? esc_attr__( 'Saved (enter new key to replace)', 'mdv-safety' ) : 'AIza...'; ?>" class="regular-text">
					</td>
				</tr>
				<tr>
					<th>Cloudflare Turnstile Site Key (Optional)</th>
					<td><input type="text" name="mdv_turnstile_site_key" value="<?php echo esc_attr( get_option( 'mdv_turnstile_site_key', '' ) ); ?>" placeholder="0x4AAA..." class="regular-text"></td>
				</tr>
				<tr>
					<th>Cloudflare Turnstile Secret Key (Optional)</th>
					<td><input type="password" name="mdv_turnstile_secret_key" value="" autocomplete="new-password" placeholder="<?php echo $has_turnstile ? esc_attr__( 'Saved (enter new key to replace)', 'mdv-safety' ) : '0x4AAA...'; ?>" class="regular-text"></td>
				</tr>
			</table>
			<p><button type="submit" name="mdv_save_settings" class="button button-primary"><?php esc_html_e( 'Save Platform Settings', 'mdv-safety' ); ?></button></p>
		</form>
	</div>
	<?php
}

function mdv_render_admin_guides_page() {
	?>
	<div class="wrap" style="max-width:920px;">
		<h1><?php esc_html_e( 'Website Management & Elementor Instructional Guides', 'mdv-safety' ); ?></h1>
		<div style="background:#fff;border:1px solid #ccd0d4;padding:20px;border-radius:6px;margin-top:16px;">
			<h2>1. Editing Any Text or Image with Elementor</h2>
			<p>Go to <strong>Pages &rarr; All Pages</strong>, hover over <strong>Home</strong> (or any page), and click <strong>Edit with Elementor</strong>. Click any headline, paragraph, course section, or image to update text and swap images directly from the WordPress Media Library.</p>
			<h2>2. Adding Face-to-Face, Live Online, or Pre-Recorded Courses</h2>
			<p>Go to <strong>Safety Courses &rarr; Add New</strong>. Choose the Course Delivery Type, set the Euro price, enter available dates/locations, or paste pre-recorded video URLs and quiz questions in the course details box.</p>
			<h2>3. Exporting Accounting & Stripe Invoices</h2>
			<p>Visit <strong>Safety Platform &rarr; Bookings &amp; Accounting</strong> and click <strong>Export Accounting CSV</strong> to download VAT-ready reconciliation records for your accountant.</p>
		</div>
	</div>
	<?php
}
