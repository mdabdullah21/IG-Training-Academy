<?php
/**
 * Branded login / register / forgot-password / reset-password on /login/.
 * The default wp-login.php screens are redirected here for everyone.
 *
 * @package MDV_Safety_Training
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function mdv_login_page_url( $args = array() ) {
	return add_query_arg( $args, home_url( '/login/' ) );
}

/* ---------- Point WordPress' own links at /login/ ---------- */

add_filter( 'login_url', function( $url, $redirect ) {
	return mdv_login_page_url( $redirect ? array( 'redirect_to' => rawurlencode( $redirect ) ) : array() );
}, 10, 2 );
add_filter( 'lostpassword_url', function() {
	return mdv_login_page_url( array( 'view' => 'forgot' ) );
} );
add_filter( 'register_url', function() {
	return mdv_login_page_url( array( 'tab' => 'register' ) );
} );
add_filter( 'logout_redirect', function() {
	return home_url( '/' );
} );

/* ---------- Send wp-login.php screens to /login/ ---------- */

add_action( 'login_init', function() {
	if ( 'GET' !== ( $_SERVER['REQUEST_METHOD'] ?? 'GET' ) || isset( $_REQUEST['interim-login'] ) ) {
		return; // Keep form posts and the in-admin "session expired" popup working.
	}
	$action = isset( $_GET['action'] ) ? sanitize_key( $_GET['action'] ) : 'login';
	switch ( $action ) {
		case 'login':
			$args = array();
			if ( ! empty( $_GET['redirect_to'] ) ) {
				$args['redirect_to'] = rawurlencode( wp_unslash( $_GET['redirect_to'] ) );
			}
			if ( isset( $_GET['loggedout'] ) ) {
				$args['loggedout'] = 1;
			}
			wp_safe_redirect( mdv_login_page_url( $args ) );
			exit;
		case 'register':
			wp_safe_redirect( mdv_login_page_url( array( 'tab' => 'register' ) ) );
			exit;
		case 'lostpassword':
		case 'retrievepassword':
			wp_safe_redirect( mdv_login_page_url( array( 'view' => 'forgot' ) ) );
			exit;
		case 'rp':
		case 'resetpass':
			wp_safe_redirect( mdv_login_page_url( array(
				'view'  => 'reset',
				'key'   => rawurlencode( sanitize_text_field( wp_unslash( $_GET['key'] ?? '' ) ) ),
				'login' => rawurlencode( sanitize_user( wp_unslash( $_GET['login'] ?? '' ) ) ),
			) ) );
			exit;
	}
	// logout, postpass, confirmaction etc. keep WordPress' own handling.
} );

/* ---------- Form handling on /login/ ---------- */

$GLOBALS['mdv_auth_notice'] = null;

function mdv_auth_notice( $type, $msg ) {
	$GLOBALS['mdv_auth_notice'] = array( $type, $msg );
}

function mdv_auth_redirect_target( $user, $requested ) {
	$requested = $requested ? wp_validate_redirect( $requested, '' ) : '';
	if ( $requested ) {
		$is_admin_url = 0 === strpos( $requested, admin_url() );
		if ( ! $is_admin_url || user_can( $user, 'manage_options' ) ) {
			return $requested;
		}
	}
	return mdv_account_url_for_user( $user );
}

add_action( 'template_redirect', function() {
	if ( ! is_page( 'login' ) || 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || empty( $_POST['mdv_auth'] ) ) {
		return;
	}
	$do = sanitize_key( $_POST['mdv_auth'] );
	if ( ! isset( $_POST['_mdv_auth_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_mdv_auth_nonce'] ) ), 'mdv_auth_' . $do ) ) {
		mdv_auth_notice( 'error', __( 'Your session expired. Please try again.', 'mdv-safety' ) );
		return;
	}
	if ( function_exists( 'mdv_rate_limit' ) && ! mdv_rate_limit( 'auth_' . $do, 'login' === $do ? 30 : 10, 10 * MINUTE_IN_SECONDS ) ) {
		mdv_auth_notice( 'error', __( 'Too many attempts. Please wait a few minutes and try again.', 'mdv-safety' ) );
		return;
	}

	if ( 'login' === $do ) {
		if ( function_exists( 'mdv_verify_captcha_submission' ) && ! mdv_verify_captcha_submission( $_POST ) ) {
			mdv_auth_notice( 'error', __( 'Please complete the security check correctly.', 'mdv-safety' ) );
			return;
		}
		$login = sanitize_text_field( wp_unslash( $_POST['log'] ?? '' ) );
		$user  = wp_signon( array(
			'user_login'    => $login,
			'user_password' => (string) wp_unslash( $_POST['pwd'] ?? '' ),
			'remember'      => ! empty( $_POST['rememberme'] ),
		), is_ssl() );
		if ( is_wp_error( $user ) ) {
			mdv_auth_notice( 'error', __( 'Wrong email/username or password. Please try again.', 'mdv-safety' ) );
			return;
		}
		wp_safe_redirect( mdv_auth_redirect_target( $user, wp_unslash( $_POST['redirect_to'] ?? '' ) ) );
		exit;
	}

	if ( 'forgot' === $do ) {
		$login = sanitize_text_field( wp_unslash( $_POST['user_login'] ?? '' ) );
		if ( '' !== $login ) {
			retrieve_password( $login ); // Same message whether or not the account exists.
		}
		mdv_auth_notice( 'success', __( 'If an account exists for that email or username, we have emailed a link to set a new password.', 'mdv-safety' ) );
		return;
	}

	if ( 'reset' === $do ) {
		$key   = sanitize_text_field( wp_unslash( $_POST['key'] ?? '' ) );
		$login = sanitize_user( wp_unslash( $_POST['login'] ?? '' ) );
		$user  = check_password_reset_key( $key, $login );
		if ( is_wp_error( $user ) ) {
			mdv_auth_notice( 'error', __( 'This reset link is invalid or has expired. Please request a new one.', 'mdv-safety' ) );
			return;
		}
		$p1 = (string) wp_unslash( $_POST['pass1'] ?? '' );
		$p2 = (string) wp_unslash( $_POST['pass2'] ?? '' );
		if ( strlen( $p1 ) < 8 ) {
			mdv_auth_notice( 'error', __( 'Password must be at least 8 characters.', 'mdv-safety' ) );
			return;
		}
		if ( $p1 !== $p2 ) {
			mdv_auth_notice( 'error', __( 'The two passwords do not match.', 'mdv-safety' ) );
			return;
		}
		reset_password( $user, $p1 );
		wp_safe_redirect( mdv_login_page_url( array( 'reset' => 'done' ) ) );
		exit;
	}
} );

/* ---------- Pieces used by mdv_render_login_page() ---------- */

function mdv_auth_notice_html() {
	$n = $GLOBALS['mdv_auth_notice'];
	if ( ! $n ) {
		if ( isset( $_GET['reset'] ) && 'done' === $_GET['reset'] ) {
			$n = array( 'success', __( 'Your password has been changed. You can sign in now.', 'mdv-safety' ) );
		} elseif ( isset( $_GET['loggedout'] ) ) {
			$n = array( 'success', __( 'You have been signed out.', 'mdv-safety' ) );
		}
	}
	if ( ! $n ) {
		return '';
	}
	$ok = 'success' === $n[0];
	return '<div role="alert" style="margin:0 0 1rem;padding:0.75rem 1rem;border-radius:0.75rem;font-size:0.875rem;' . ( $ok ? 'background:#ecfdf3;color:#067647;border:1px solid #abefc6;' : 'background:#fef3f2;color:#b42318;border:1px solid #fecdca;' ) . '">' . esc_html( $n[1] ) . '</div>';
}

function mdv_auth_login_form_html() {
	$redirect = isset( $_REQUEST['redirect_to'] ) ? esc_url_raw( wp_unslash( $_REQUEST['redirect_to'] ) ) : '';
	$login    = isset( $_POST['log'] ) ? sanitize_text_field( wp_unslash( $_POST['log'] ) ) : '';
	ob_start();
	?>
	<form method="post" action="<?php echo esc_url( mdv_login_page_url() ); ?>" class="mdv-auth-form">
		<input type="hidden" name="mdv_auth" value="login">
		<?php wp_nonce_field( 'mdv_auth_login', '_mdv_auth_nonce' ); ?>
		<input type="hidden" name="redirect_to" value="<?php echo esc_attr( $redirect ); ?>">
		<label class="mdv-label"><?php esc_html_e( 'Email or username', 'mdv-safety' ); ?>
			<input type="text" name="log" required class="mdv-input" autocomplete="username" value="<?php echo esc_attr( $login ); ?>" placeholder="alex@example.com">
		</label>
		<label class="mdv-label"><?php esc_html_e( 'Password', 'mdv-safety' ); ?>
			<input type="password" name="pwd" required class="mdv-input" autocomplete="current-password">
		</label>
		<div style="display:flex;justify-content:space-between;align-items:center;margin:0.25rem 0 1rem;font-size:0.875rem;">
			<label style="display:flex;align-items:center;gap:0.4rem;cursor:pointer;"><input type="checkbox" name="rememberme" value="1"> <?php esc_html_e( 'Remember me', 'mdv-safety' ); ?></label>
			<a href="<?php echo esc_url( mdv_login_page_url( array( 'view' => 'forgot' ) ) ); ?>" style="color:var(--ig-primary, #0d1b4c);font-weight:600;"><?php esc_html_e( 'Forgot password?', 'mdv-safety' ); ?></a>
		</div>
		<?php echo function_exists( 'mdv_render_captcha_field' ) ? mdv_render_captcha_field( 'login' ) : ''; ?>
		<button type="submit" class="mdv-btn mdv-btn-primary" style="width:100%;"><?php esc_html_e( 'Sign in', 'mdv-safety' ); ?></button>
	</form>
	<?php
	return ob_get_clean();
}

function mdv_auth_forgot_reset_html( $view ) {
	ob_start();
	?>
	<section class="ig-hero-wrap" style="padding:4rem 0 6rem;">
		<div class="mdv-container" style="max-width:28rem;">
			<div class="ig-card-surface" style="padding:2rem;">
				<div style="text-align:center;margin-bottom:1.25rem;"><?php echo mdv_brand_logo_svg( 50 ); ?></div>
				<?php echo mdv_auth_notice_html(); ?>
				<?php if ( 'reset' === $view ) :
					$key   = sanitize_text_field( wp_unslash( $_REQUEST['key'] ?? '' ) );
					$login = sanitize_user( wp_unslash( $_REQUEST['login'] ?? '' ) );
					$valid = ! is_wp_error( check_password_reset_key( $key, $login ) ); ?>
					<h1 style="font-size:1.5rem;margin:0 0 0.5rem;text-align:center;"><?php esc_html_e( 'Set a new password', 'mdv-safety' ); ?></h1>
					<?php if ( ! $valid ) : ?>
						<p style="text-align:center;color:var(--ig-muted-fg);"><?php esc_html_e( 'This link is invalid or has expired.', 'mdv-safety' ); ?></p>
						<a class="mdv-btn mdv-btn-primary" style="width:100%;" href="<?php echo esc_url( mdv_login_page_url( array( 'view' => 'forgot' ) ) ); ?>"><?php esc_html_e( 'Request a new link', 'mdv-safety' ); ?></a>
					<?php else : ?>
						<form method="post" action="<?php echo esc_url( mdv_login_page_url( array( 'view' => 'reset' ) ) ); ?>">
							<input type="hidden" name="mdv_auth" value="reset">
							<?php wp_nonce_field( 'mdv_auth_reset', '_mdv_auth_nonce' ); ?>
							<input type="hidden" name="key" value="<?php echo esc_attr( $key ); ?>">
							<input type="hidden" name="login" value="<?php echo esc_attr( $login ); ?>">
							<label class="mdv-label"><?php esc_html_e( 'New password', 'mdv-safety' ); ?>
								<input type="password" name="pass1" required minlength="8" class="mdv-input" autocomplete="new-password">
							</label>
							<label class="mdv-label"><?php esc_html_e( 'Confirm new password', 'mdv-safety' ); ?>
								<input type="password" name="pass2" required minlength="8" class="mdv-input" autocomplete="new-password">
							</label>
							<button type="submit" class="mdv-btn mdv-btn-primary" style="width:100%;"><?php esc_html_e( 'Save password', 'mdv-safety' ); ?></button>
						</form>
					<?php endif; ?>
				<?php else : ?>
					<h1 style="font-size:1.5rem;margin:0 0 0.5rem;text-align:center;"><?php esc_html_e( 'Forgot your password?', 'mdv-safety' ); ?></h1>
					<p style="text-align:center;color:var(--ig-muted-fg);font-size:0.9rem;margin:0 0 1.25rem;"><?php esc_html_e( 'Enter your email or username and we will send you a link to set a new one.', 'mdv-safety' ); ?></p>
					<form method="post" action="<?php echo esc_url( mdv_login_page_url( array( 'view' => 'forgot' ) ) ); ?>">
						<input type="hidden" name="mdv_auth" value="forgot">
						<?php wp_nonce_field( 'mdv_auth_forgot', '_mdv_auth_nonce' ); ?>
						<label class="mdv-label"><?php esc_html_e( 'Email or username', 'mdv-safety' ); ?>
							<input type="text" name="user_login" required class="mdv-input" autocomplete="username">
						</label>
						<button type="submit" class="mdv-btn mdv-btn-primary" style="width:100%;"><?php esc_html_e( 'Send reset link', 'mdv-safety' ); ?></button>
					</form>
				<?php endif; ?>
				<p style="text-align:center;margin:1.25rem 0 0;font-size:0.875rem;"><a href="<?php echo esc_url( mdv_login_page_url() ); ?>" style="color:var(--ig-primary, #0d1b4c);font-weight:600;">← <?php esc_html_e( 'Back to sign in', 'mdv-safety' ); ?></a></p>
			</div>
		</div>
	</section>
	<?php
	return ob_get_clean();
}
