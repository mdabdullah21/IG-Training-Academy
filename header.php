<?php
/**
 * Theme Header - Exact I&G Training Academy Header (Elementor Header Support)
 *
 * @package MDV_Safety_Training
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?><!doctype html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<?php wp_body_open(); ?>

<?php
if ( function_exists( 'elementor_theme_do_location' ) && elementor_theme_do_location( 'header' ) ) {
	// Rendered via Elementor Theme Builder
} else {
	$courses_url  = get_post_type_archive_link( 'hs_course' ) ?: home_url( '/courses/' );
	$business_url = home_url( '/business-portal/' );
	$about_url    = home_url( '/about/' );
	$contact_url  = home_url( '/contact/' );
	$login_url    = home_url( '/login/' );
	$portal_url   = is_user_logged_in() && function_exists( 'mdv_account_url_for_user' ) ? mdv_account_url_for_user( wp_get_current_user() ) : $login_url;
	?>
	<header class="mdv-site-header" id="mdv-site-header">
		<div class="mdv-container mdv-header-inner">
			<a href="<?php echo esc_url( home_url( '/' ) ); ?>" class="mdv-brand" aria-label="<?php esc_attr_e( 'I&G Training Academy Home', 'mdv-safety' ); ?>">
				<?php
				if ( has_custom_logo() ) {
					the_custom_logo();
				} else {
					echo mdv_brand_logo_svg( 56 );
				}
				?>
			</a>

			<nav class="mdv-nav" id="mdv-primary-nav" aria-label="<?php esc_attr_e( 'Primary Menu', 'mdv-safety' ); ?>">
				<?php
				if ( has_nav_menu( 'primary' ) ) {
					wp_nav_menu( array(
						'theme_location' => 'primary',
						'container'      => false,
						'depth'          => 1,
					) );
				} else {
					?>
					<ul>
						<li><a href="<?php echo esc_url( home_url( '/' ) ); ?>"<?php echo is_front_page() ? ' aria-current="page"' : ''; ?>><?php esc_html_e( 'Home', 'mdv-safety' ); ?></a></li>
						<li><a href="<?php echo esc_url( $courses_url ); ?>"<?php echo ( is_post_type_archive( 'hs_course' ) || is_singular( 'hs_course' ) ) ? ' aria-current="page"' : ''; ?>><?php esc_html_e( 'Courses', 'mdv-safety' ); ?></a></li>
						<li><a href="<?php echo esc_url( $business_url ); ?>"<?php echo is_page( array( 'business-portal', 'businesses' ) ) ? ' aria-current="page"' : ''; ?>><?php esc_html_e( 'For Businesses', 'mdv-safety' ); ?></a></li>
						<li><a href="<?php echo esc_url( $about_url ); ?>"<?php echo is_page( 'about' ) ? ' aria-current="page"' : ''; ?>><?php esc_html_e( 'About Us', 'mdv-safety' ); ?></a></li>
						<li><a href="<?php echo esc_url( $contact_url ); ?>"<?php echo is_page( 'contact' ) ? ' aria-current="page"' : ''; ?>><?php esc_html_e( 'Contact', 'mdv-safety' ); ?></a></li>
					</ul>
					<?php
				}
				?>
			</nav>

			<div class="mdv-header-actions">
				<a href="<?php echo esc_url( $portal_url ); ?>" class="mdv-btn mdv-btn-outline">
					<?php echo is_user_logged_in() ? esc_html__( 'Portal', 'mdv-safety' ) : esc_html__( 'Login', 'mdv-safety' ); ?>
				</a>
				<a href="<?php echo esc_url( $courses_url ); ?>" class="mdv-btn mdv-btn-primary">
					<?php esc_html_e( 'Browse Courses', 'mdv-safety' ); ?>
				</a>
			</div>

			<button type="button" id="mdv-mobile-menu-btn" class="mdv-mobile-toggle" aria-expanded="false" aria-controls="mdv-mobile-drawer" aria-label="<?php esc_attr_e( 'Open menu', 'mdv-safety' ); ?>">
				<span class="mdv-burger" aria-hidden="true"><span></span><span></span><span></span></span>
				<span class="mdv-burger-label"><?php esc_html_e( 'Menu', 'mdv-safety' ); ?></span>
			</button>
		</div>

		<div class="mdv-mobile-drawer" id="mdv-mobile-drawer" hidden>
			<a href="<?php echo esc_url( $courses_url ); ?>" class="mdv-btn mdv-btn-primary" style="width:100%;">
				<?php echo mdv_icon( 'search' ); ?>
				<span><?php esc_html_e( 'Find a course', 'mdv-safety' ); ?></span>
			</a>
			<?php
			if ( has_nav_menu( 'primary' ) ) {
				wp_nav_menu( array(
					'theme_location' => 'primary',
					'container'      => false,
					'depth'          => 1,
				) );
			} else {
				?>
				<ul>
					<li><a href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( 'Home', 'mdv-safety' ); ?></a></li>
					<li><a href="<?php echo esc_url( $courses_url ); ?>"><?php esc_html_e( 'Courses', 'mdv-safety' ); ?></a></li>
					<li><a href="<?php echo esc_url( $business_url ); ?>"><?php esc_html_e( 'For Businesses', 'mdv-safety' ); ?></a></li>
					<li><a href="<?php echo esc_url( $about_url ); ?>"><?php esc_html_e( 'About Us', 'mdv-safety' ); ?></a></li>
					<li><a href="<?php echo esc_url( $contact_url ); ?>"><?php esc_html_e( 'Contact', 'mdv-safety' ); ?></a></li>
				</ul>
				<?php
			}
			?>
			<a href="<?php echo esc_url( $portal_url ); ?>" class="mdv-btn mdv-btn-outline" style="width:100%;">
				<?php echo is_user_logged_in() ? esc_html__( 'Portal', 'mdv-safety' ) : esc_html__( 'Login', 'mdv-safety' ); ?>
			</a>
		</div>
	</header>
	<?php
}
?>
