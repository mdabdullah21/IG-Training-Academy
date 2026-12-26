<?php
/**
 * Theme Footer - Exact I&G Training Academy Footer + Floating AI & WhatsApp
 *
 * @package MDV_Safety_Training
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( function_exists( 'elementor_theme_do_location' ) && elementor_theme_do_location( 'footer' ) ) {
	// Rendered via Elementor Theme Builder
} else {
	$courses_url  = get_post_type_archive_link( 'hs_course' ) ?: home_url( '/courses/' );
	$wa_display   = get_option( 'mdv_whatsapp_display', '+356 9976 4900' );
	$wa_tel       = preg_replace( '/[^0-9+]/', '', $wa_display );
	?>
	<footer class="mdv-site-footer">
		<div class="mdv-container">
			<div class="mdv-footer-grid">
				<div>
					<a href="<?php echo esc_url( home_url( '/' ) ); ?>" class="ig-footer-logo-card" aria-label="<?php esc_attr_e( 'I&G Training Academy', 'mdv-safety' ); ?>">
						<?php echo mdv_brand_logo_svg( 64 ); ?>
					</a>
					<p style="font-size:0.875rem;line-height:1.6;color:oklch(97% 0.01 255 / 0.8);max-width:21rem;margin:0 0 1.25rem;">
						<?php esc_html_e( 'Professional Health & Safety training for individuals and businesses — face-to-face, live online and on demand.', 'mdv-safety' ); ?>
					</p>
					<p style="font-size:0.85rem;font-weight:700;color:#ffffff;margin:0 0 0.65rem;"><?php esc_html_e( 'Get new course announcements', 'mdv-safety' ); ?></p>
					<form class="mdv-subscribe-form" onsubmit="return window.mdvHandleSubscribe(event, this)">
						<div class="ig-subscribe-row">
							<input type="email" name="email" required placeholder="you@company.com" class="ig-subscribe-input" aria-label="<?php esc_attr_e( 'Email address', 'mdv-safety' ); ?>">
							<button type="submit" class="mdv-btn mdv-btn-gold" style="padding:0.65rem 1.25rem;font-size:0.85rem;"><?php esc_html_e( 'Subscribe', 'mdv-safety' ); ?></button>
						</div>
						<label style="display:flex;align-items:flex-start;gap:0.5rem;font-size:0.75rem;color:oklch(97% 0.01 255 / 0.72);margin-top:0.65rem;max-width:22rem;cursor:pointer;">
							<input type="checkbox" required style="margin-top:2px;">
							<span><?php esc_html_e( 'I agree to receive training updates and can unsubscribe at any time.', 'mdv-safety' ); ?></span>
						</label>
					</form>
				</div>

				<div>
					<h3><?php esc_html_e( 'Training', 'mdv-safety' ); ?></h3>
					<ul>
						<li><a href="<?php echo esc_url( $courses_url ); ?>"><?php esc_html_e( 'All courses', 'mdv-safety' ); ?></a></li>
						<li><a href="<?php echo esc_url( home_url( '/how-it-works/' ) ); ?>"><?php esc_html_e( 'How it works', 'mdv-safety' ); ?></a></li>
						<li><a href="<?php echo esc_url( home_url( '/business-portal/' ) ); ?>"><?php esc_html_e( 'For businesses', 'mdv-safety' ); ?></a></li>
						<li><a href="<?php echo esc_url( home_url( '/faqs/' ) ); ?>"><?php esc_html_e( 'FAQs', 'mdv-safety' ); ?></a></li>
					</ul>
				</div>

				<div>
					<h3><?php esc_html_e( 'Account', 'mdv-safety' ); ?></h3>
					<ul>
						<li><a href="<?php echo esc_url( home_url( '/login/' ) ); ?>"><?php esc_html_e( 'Login / Register', 'mdv-safety' ); ?></a></li>
						<li><a href="<?php echo esc_url( home_url( '/dashboard/' ) ); ?>"><?php esc_html_e( 'Student dashboard', 'mdv-safety' ); ?></a></li>
						<li><a href="<?php echo esc_url( home_url( '/business-portal/' ) ); ?>"><?php esc_html_e( 'Business portal', 'mdv-safety' ); ?></a></li>
						<li><a href="<?php echo esc_url( home_url( '/admin-dashboard/' ) ); ?>"><?php esc_html_e( 'Admin', 'mdv-safety' ); ?></a></li>
					</ul>
				</div>

				<div>
					<h3><?php esc_html_e( 'Contact', 'mdv-safety' ); ?></h3>
					<ul>
						<li class="ig-footer-contact-item"><?php echo mdv_icon( 'phone' ); ?> <a href="tel:<?php echo esc_attr( $wa_tel ); ?>"><?php echo esc_html( $wa_display ); ?></a></li>
						<li class="ig-footer-contact-item"><?php echo mdv_icon( 'mail' ); ?> <a href="mailto:hello@igacademy.mt">hello@igacademy.mt</a></li>
						<li class="ig-footer-contact-item"><?php echo mdv_icon( 'mail' ); ?> <a href="mailto:admin@igacademy.mt">admin@igacademy.mt</a></li>
						<li class="ig-footer-contact-item"><?php echo mdv_icon( 'map-pin' ); ?> <a href="https://maps.app.goo.gl/PgjP6JNN7Cg9BXQz6" target="_blank" rel="noopener noreferrer">Triq il-Bizantini, Qrendi, Malta</a></li>
					</ul>
				</div>
			</div>

			<div class="mdv-footer-bottom">
				<span>&copy; <?php echo esc_html( wp_date( 'Y' ) ); ?> <?php esc_html_e( 'I&G Training Academy. Initiative to Grow.', 'mdv-safety' ); ?></span>
				<span style="display:flex;gap:1.25rem;flex-wrap:wrap;">
					<a href="<?php echo esc_url( home_url( '/privacy-policy/' ) ); ?>"><?php esc_html_e( 'Privacy', 'mdv-safety' ); ?></a>
					<a href="<?php echo esc_url( home_url( '/terms/' ) ); ?>"><?php esc_html_e( 'Terms', 'mdv-safety' ); ?></a>
					<a href="<?php echo esc_url( home_url( '/cookies/' ) ); ?>"><?php esc_html_e( 'Cookies', 'mdv-safety' ); ?></a>
					<a href="https://wearemdv.com" target="_blank" rel="noopener"><?php esc_html_e( 'Crafted by MDV', 'mdv-safety' ); ?></a>
				</span>
			</div>
		</div>
	</footer>
	<?php
}

mdv_render_global_overlays();

wp_footer();
?>
</body>
</html>
