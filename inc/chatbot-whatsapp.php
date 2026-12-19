<?php
/**
 * Global Overlays: Native <dialog> Booking Modal, Fiscal Receipt Viewer, Circular WhatsApp & AI Training Assistant
 *
 * @package MDV_Safety_Training
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function mdv_render_global_overlays() {
	$wa_number = preg_replace( '/[^0-9]/', '', get_option( 'mdv_whatsapp_number', '35699764900' ) );
	$wa_text   = rawurlencode( "Hi I&G Training Academy, I'd like to ask about a course." );
	?>
	<!-- Native <dialog> Booking & Stripe / Google Pay Modal -->
	<dialog id="mdv-booking-modal" class="ig-dialog" closedby="any" aria-labelledby="mdv-modal-title">
		<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:1rem;">
			<h2 id="mdv-modal-title" style="margin:0;font-size:1.25rem;"><?php esc_html_e( 'Course Booking & Payment', 'mdv-safety' ); ?></h2>
			<button type="button" onclick="window.mdvCloseBookingModal()" aria-label="<?php esc_attr_e( 'Close dialog', 'mdv-safety' ); ?>" style="background:none;border:none;color:var(--ig-muted-fg);cursor:pointer;padding:4px;">
				<?php echo mdv_icon( 'x' ); ?>
			</button>
		</div>

		<div id="mdv-booking-form-wrap">
			<div style="background:var(--ig-secondary);border:1px solid var(--ig-border);border-radius:var(--ig-radius-lg);padding:0.9rem 1rem;margin-bottom:1rem;font-size:0.875rem;">
				<strong id="mdv-summary-course" style="color:var(--ig-navy);"></strong>
				<div id="mdv-summary-session" style="color:var(--ig-muted-fg);margin-top:4px;"></div>
				<div id="mdv-summary-totals" style="margin-top:8px;font-variant-numeric:tabular-nums;"></div>
			</div>

			<form id="mdv-checkout-form" onsubmit="return window.mdvSubmitBooking(event)">
				<label class="mdv-label"><?php esc_html_e( 'Full Name / Company Contact', 'mdv-safety' ); ?>
					<input type="text" id="mdv-bk-name" required class="mdv-input" placeholder="Matteo Borg" autofocus>
				</label>
				<label class="mdv-label"><?php esc_html_e( 'Email for Fiscal Receipt & Course Link', 'mdv-safety' ); ?>
					<input type="email" id="mdv-bk-email" required class="mdv-input" placeholder="matteo@company.com">
				</label>
				<label class="mdv-label"><?php esc_html_e( 'Payment Method (Stripe)', 'mdv-safety' ); ?>
					<select id="mdv-bk-method" class="mdv-input">
						<option value="stripe_card"><?php esc_html_e( 'Visa / Mastercard (Stripe)', 'mdv-safety' ); ?></option>
						<option value="google_pay"><?php esc_html_e( 'Google Pay (Stripe)', 'mdv-safety' ); ?></option>
					</select>
				</label>
				<div id="mdv-stripe-card-element" style="padding:0.75rem 0.9rem;border:1px solid var(--ig-border);border-radius:var(--ig-radius-lg);margin-bottom:1rem;font-size:0.82rem;color:var(--ig-muted-fg);background:var(--ig-bg);">
					<?php esc_html_e( 'Secured by Stripe Payment Element (Card & Google Pay)', 'mdv-safety' ); ?>
				</div>
				<div id="mdv-booking-error" style="display:none;color:#dc2626;font-size:0.85rem;margin-bottom:0.75rem;"></div>
				<button type="submit" id="mdv-pay-btn" class="mdv-btn mdv-btn-gold" style="width:100%;">
					<?php esc_html_e( 'Complete Payment & Issue Fiscal Receipt', 'mdv-safety' ); ?>
				</button>
			</form>
		</div>

		<div id="mdv-receipt-view" hidden>
			<div style="border:1px solid var(--ig-border);border-radius:var(--ig-radius-xl);padding:1.25rem;background:var(--ig-secondary);">
				<div style="display:flex;justify-content:space-between;align-items:center;border-bottom:1px solid var(--ig-border);padding-bottom:0.75rem;margin-bottom:0.75rem;">
					<strong><?php esc_html_e( 'FISCAL RECEIPT', 'mdv-safety' ); ?></strong>
					<span id="mdv-rc-number" style="font-family:'IBM Plex Mono',monospace;font-size:0.82rem;"></span>
				</div>
				<div id="mdv-rc-details" style="font-size:0.875rem;display:grid;gap:0.4rem;"></div>
				<div style="margin-top:1rem;display:flex;gap:0.65rem;flex-wrap:wrap;">
					<a id="mdv-rc-access-link" href="#" class="mdv-btn mdv-btn-primary"><?php esc_html_e( 'Open Course / Session Link', 'mdv-safety' ); ?></a>
					<button type="button" onclick="window.print()" class="mdv-btn mdv-btn-outline"><?php esc_html_e( 'Print / Save PDF Receipt', 'mdv-safety' ); ?></button>
				</div>
			</div>
		</div>
	</dialog>

	<?php
	// When the Softvence AI Chat plugin is switched on, it replaces this built-in assistant.
	if ( function_exists( 'svchat_is_active' ) && svchat_is_active() ) {
		return;
	}
	?>
	<!-- Floating Bottom-Right Circular Training Assistant & WhatsApp Buttons -->
	<div class="mdv-floating-dock">
		<div id="mdv-ai-drawer" class="mdv-ai-drawer" hidden>
			<div class="ig-ai-header">
				<span style="display:inline-flex;align-items:center;gap:0.5rem;font-size:0.9rem;font-weight:700;">
					<span style="color:var(--ig-gold);display:inline-flex;"><?php echo mdv_icon( 'sparkles' ); ?></span>
					<?php esc_html_e( 'Training assistant', 'mdv-safety' ); ?>
				</span>
				<button type="button" onclick="document.getElementById('mdv-ai-drawer').hidden=true" aria-label="<?php esc_attr_e( 'Close training assistant', 'mdv-safety' ); ?>" style="background:none;border:none;color:#ffffff;cursor:pointer;display:inline-flex;padding:2px;">
					<?php echo mdv_icon( 'x' ); ?>
				</button>
			</div>
			<div id="mdv-ai-messages" class="mdv-ai-messages">
				<div class="mdv-ai-msg is-bot"><?php echo esc_html( function_exists( 'mdv_ai_settings' ) ? mdv_ai_settings()['greeting'] : '' ); ?></div>
				<div class="ig-ai-prompts" id="mdv-ai-prompts">
					<button type="button" class="ig-ai-prompt-pill" onclick="window.mdvQuickAsk(this.textContent)"><?php esc_html_e( 'Which courses are online?', 'mdv-safety' ); ?></button>
					<button type="button" class="ig-ai-prompt-pill" onclick="window.mdvQuickAsk(this.textContent)"><?php esc_html_e( 'How do I book for my team?', 'mdv-safety' ); ?></button>
					<button type="button" class="ig-ai-prompt-pill" onclick="window.mdvQuickAsk(this.textContent)"><?php esc_html_e( 'Do I get a certificate?', 'mdv-safety' ); ?></button>
					<button type="button" class="ig-ai-prompt-pill" onclick="window.mdvQuickAsk(this.textContent)"><?php esc_html_e( 'Talk to a person', 'mdv-safety' ); ?></button>
				</div>
			</div>
			<form onsubmit="return window.mdvSendAiMessage(event)" class="ig-ai-form">
				<input type="text" id="mdv-ai-input" required maxlength="400" placeholder="<?php esc_attr_e( 'Ask about a course...', 'mdv-safety' ); ?>" aria-label="<?php esc_attr_e( 'Ask about a course', 'mdv-safety' ); ?>">
				<button type="submit" class="ig-ai-send" aria-label="<?php esc_attr_e( 'Send message', 'mdv-safety' ); ?>">
					<?php echo mdv_icon( 'send' ); ?>
				</button>
			</form>
		</div>

		<div class="ig-fab-row">
			<button type="button" class="ig-fab ig-fab-ai" aria-label="<?php esc_attr_e( 'Open Training Assistant', 'mdv-safety' ); ?>" onclick="var d=document.getElementById('mdv-ai-drawer');d.hidden=!d.hidden;">
				<?php echo mdv_icon( 'sparkles' ); ?>
			</button>
			<a href="https://wa.me/<?php echo esc_attr( $wa_number ); ?>?text=<?php echo esc_attr( $wa_text ); ?>" target="_blank" rel="noopener noreferrer" class="ig-fab ig-fab-wa" aria-label="<?php esc_attr_e( 'Chat on WhatsApp', 'mdv-safety' ); ?>">
				<?php echo mdv_icon( 'whatsapp' ); ?>
			</a>
		</div>
	</div>
	<?php
}
