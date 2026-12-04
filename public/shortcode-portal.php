<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Kintlora_Portal_Shortcode {

	public static function init() {
		add_shortcode( 'kintlora_portal', array( __CLASS__, 'render' ) );
	}

	/**
	 * Resolve WooCommerce 11.3+ native Refund & Returns Policy page URL if configured and published.
	 *
	 * @return string
	 */
	public static function get_wc_returns_policy_url() {
		$page_id = 0;
		if ( function_exists( 'wc_get_page_id' ) ) {
			$wc_id = (int) wc_get_page_id( 'refund_returns' );
			if ( $wc_id > 0 ) {
				$page_id = $wc_id;
			}
		}
		if ( ! $page_id ) {
			$page_id = absint( get_option( 'woocommerce_refund_returns_page_id', 0 ) );
		}
		if ( $page_id > 0 && 'publish' === get_post_status( $page_id ) ) {
			$url = get_permalink( $page_id );
			return $url ? (string) $url : '';
		}
		return '';
	}

	public static function enqueue_assets() {
		Kintlora_Security::enqueue_turnstile_if_enabled();
		wp_enqueue_script(
			'kintlora-frontend',
			KINTLORA_PLUGIN_URL . 'assets/js/kintlora-frontend.js',
			array(),
			KINTLORA_VERSION . '.' . filemtime( KINTLORA_PLUGIN_DIR . 'assets/js/kintlora-frontend.js' ),
			true
		);
	}

	public static function render() {
		self::enqueue_assets();
		$policy_url = self::get_wc_returns_policy_url();

		// Convenience prefill for logged-in customers or verified ?kintlora_order=123&kintlora_key=... links.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$prefill_order = isset( $_GET['kintlora_order'] ) ? absint( wp_unslash( $_GET['kintlora_order'] ) ) : 0;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$prefill_key   = isset( $_GET['kintlora_key'] ) ? sanitize_text_field( wp_unslash( $_GET['kintlora_key'] ) ) : '';
		$prefill_email = '';
		$logged_in     = is_user_logged_in();
		$wp_nonce      = '';
		if ( $logged_in ) {
			$u             = wp_get_current_user();
			$prefill_email = sanitize_email( (string) $u->user_email );
			$wp_nonce      = wp_create_nonce( 'wp_rest' );
		}

		$direct_auth  = $logged_in || '' !== $prefill_key;
		$label_send   = __( 'Send Verification Code', 'kintlora-for-woocommerce' );
		$label_verify = __( 'Verify Code & Continue', 'kintlora-for-woocommerce' );
		$label_lookup = __( 'Track Order / Start Return', 'kintlora-for-woocommerce' );

		ob_start();
		?>
		<div
			class="kintlora-portal"
			id="kintlora-portal-root"
			style="max-width:580px;margin:24px auto;padding:24px;border:1px solid #e5e7eb;border-radius:10px;background:#ffffff;"
			data-verify-endpoint="<?php echo esc_url( rest_url( 'kintlora/v1/verification/send' ) ); ?>"
			data-lookup-endpoint="<?php echo esc_url( rest_url( 'kintlora/v1/orders/lookup' ) ); ?>"
			data-submit-endpoint="<?php echo esc_url( rest_url( 'kintlora/v1/returns/submit' ) ); ?>"
			data-photo-endpoint="<?php echo esc_url( rest_url( 'kintlora/v1/returns/photos' ) ); ?>"
			data-accept-endpoint="<?php echo esc_url( rest_url( 'kintlora/v1/returns/accept-credit' ) ); ?>"
			data-wp-nonce="<?php echo esc_attr( $wp_nonce ); ?>"
			data-logged-in="<?php echo esc_attr( $logged_in ? '1' : '0' ); ?>"
			data-order-key="<?php echo esc_attr( $prefill_key ); ?>"
			data-sending-code="<?php echo esc_attr__( 'Sending 6-digit verification code to your billing email...', 'kintlora-for-woocommerce' ); ?>"
			data-photo-size-error="<?php echo esc_attr__( 'The photo exceeds this store’s upload limit.', 'kintlora-for-woocommerce' ); ?>"
			data-photo-progress="<?php /* translators: 1: photo number, 2: total photos. */ echo esc_attr__( 'Uploading photo %1$d of %2$d…', 'kintlora-for-woocommerce' ); ?>"
			data-photo-read-error="<?php echo esc_attr__( 'Could not read the photo.', 'kintlora-for-woocommerce' ); ?>"
			data-photo-consent-error="<?php echo esc_attr__( 'To attach photos, agree to store review or remove them from your request.', 'kintlora-for-woocommerce' ); ?>"
			data-photo-count-error="<?php echo esc_attr__( 'Choose up to 5 photos per return.', 'kintlora-for-woocommerce' ); ?>"
			data-photo-remove="<?php echo esc_attr__( 'Remove photo', 'kintlora-for-woocommerce' ); ?>"
			data-photo-keep="<?php echo esc_attr__( 'Keep the photos already selected', 'kintlora-for-woocommerce' ); ?>"
			data-photo-skip="<?php echo esc_attr__( 'Continue without photos', 'kintlora-for-woocommerce' ); ?>"
			data-looking-up="<?php echo esc_attr__( 'Looking up your order & shipment status...', 'kintlora-for-woocommerce' ); ?>"
			data-submitting="<?php echo esc_attr__( 'Submitting return request...', 'kintlora-for-woocommerce' ); ?>"
			data-issuing="<?php echo esc_attr__( 'Issuing your instant store credit coupon...', 'kintlora-for-woocommerce' ); ?>"
			data-return-approved="<?php echo esc_attr__( 'Your return request has been approved.', 'kintlora-for-woocommerce' ); ?>"
			data-manual-review="<?php echo esc_attr__( 'Return request received for merchant review.', 'kintlora-for-woocommerce' ); ?>"
			data-credit-title="<?php /* translators: 1: currency code, 2: credit amount, 3: bonus percentage. */ echo esc_attr__( 'Store credit offer: %1$s %2$s (+%3$d%% bonus)', 'kintlora-for-woocommerce' ); ?>"
			data-credit-amount-title="<?php /* translators: 1: currency code, 2: credit amount, 3: bonus amount. */ echo esc_attr__( 'Store credit offer: %1$s %2$s (includes %1$s %3$s bonus)', 'kintlora-for-woocommerce' ); ?>"
			data-credit-description="<?php echo esc_attr__( 'Choose store credit to receive a single-use coupon for this shop.', 'kintlora-for-woocommerce' ); ?>"
			data-credit-fee-note="<?php echo esc_attr__( 'Store credit offers are exempt from this fee.', 'kintlora-for-woocommerce' ); ?>"
			data-label-send="<?php echo esc_attr( $label_send ); ?>"
			data-label-verify="<?php echo esc_attr( $label_verify ); ?>"
			data-label-lookup="<?php echo esc_attr( $label_lookup ); ?>"
			data-error="<?php echo esc_attr__( 'Unable to process request right now. Please try again.', 'kintlora-for-woocommerce' ); ?>"
		>
			<h3 style="margin-top:0;"><?php echo esc_html__( 'Track Your Order or Request a Return', 'kintlora-for-woocommerce' ); ?></h3>
			<p style="font-size:14px;color:#4b5563;margin-top:0;">
				<?php echo esc_html__( 'Logged-in customers can look up their own orders directly. Guest orders are verified with a one-time 6-digit code sent to your billing email.', 'kintlora-for-woocommerce' ); ?>
			</p>

			<form id="kl-lookup-form">
				<?php Kintlora_Security::render_honeypot_field( 'kl-portal-lookup' ); ?>
				<?php if ( '' !== $prefill_key ) : ?>
					<p id="kl-portal-key-hint" style="margin:0 0 12px;padding:8px 12px;border-radius:6px;background:#ecfdf5;border:1px solid #a7f3d0;color:#065f46;font-size:13px;">
						<?php echo esc_html__( 'Verified order link detected — enter your billing email to continue.', 'kintlora-for-woocommerce' ); ?>
					</p>
				<?php endif; ?>
				<p>
					<label for="kl-order-id"><?php echo esc_html__( 'Order Number', 'kintlora-for-woocommerce' ); ?></label><br>
					<input id="kl-order-id" name="order_id" type="number" required value="<?php echo esc_attr( $prefill_order > 0 ? (string) $prefill_order : '' ); ?>" style="width:100%;padding:8px;">
				</p>
				<p>
					<label for="kl-email"><?php echo esc_html__( 'Billing Email', 'kintlora-for-woocommerce' ); ?></label><br>
					<input id="kl-email" name="email" type="email" required value="<?php echo esc_attr( $prefill_email ); ?>" style="width:100%;padding:8px;">
				</p>
				<div id="kl-portal-otp-wrap" style="display:none;margin:12px 0;padding:12px;border-radius:6px;background:#f8fafc;border:1px solid #cbd5e1;">
					<label for="kl-portal-code" style="display:block;font-weight:600;margin-bottom:6px;"><?php echo esc_html__( '6-Digit Email Verification Code', 'kintlora-for-woocommerce' ); ?></label>
					<input id="kl-portal-code" name="verification_code" type="text" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" placeholder="000000" style="width:100%;padding:8px;letter-spacing:0.2em;font-family:monospace;font-size:16px;">
					<div style="margin-top:8px;display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;">
						<span style="font-size:12px;color:#4b5563;"><?php echo esc_html__( 'Check your billing email inbox for the 6-digit code (valid 15 min).', 'kintlora-for-woocommerce' ); ?></span>
						<button type="button" id="kl-portal-resend-btn" style="padding:4px 10px;background:#ffffff;color:#111827;border:1px solid #d1d5db;border-radius:4px;font-size:12px;cursor:pointer;">
							<?php echo esc_html__( 'Resend Code', 'kintlora-for-woocommerce' ); ?>
						</button>
					</div>
				</div>
				<?php Kintlora_Security::render_turnstile_widget(); ?>
				<button type="submit" id="kl-lookup-submit" style="padding:10px 18px;background:#111827;color:#ffffff;border:none;border-radius:6px;cursor:pointer;">
					<?php echo esc_html( $direct_auth ? $label_lookup : $label_send ); ?>
				</button>
			</form>

			<div id="kl-order-panel" style="display:none;">
				<div id="kl-wismo-card" style="padding:16px;border:1px solid #e5e7eb;border-radius:8px;background:#f8fafc;margin-bottom:16px;">
					<div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;margin-bottom:8px;">
						<strong id="kl-order-summary" style="font-size:15px;color:#111827;"></strong>
						<span id="kl-order-status-badge" style="display:inline-block;padding:3px 10px;border-radius:999px;font-size:12px;font-weight:700;background:#d1fae5;color:#065f46;"></span>
					</div>
					<div id="kl-order-meta" style="font-size:13px;color:#4b5563;margin-bottom:10px;"></div>
					<div id="kl-tracking-section">
						<div style="font-size:12px;font-weight:700;text-transform:uppercase;letter-spacing:0.04em;color:#6b7280;margin-bottom:6px;">
							<?php echo esc_html__( 'Shipment Tracking', 'kintlora-for-woocommerce' ); ?>
						</div>
						<div id="kl-tracking-list" style="display:flex;flex-direction:column;gap:6px;"></div>
					</div>
				</div>

				<div id="kl-existing-return-box" style="display:none;padding:14px 16px;border-radius:8px;background:#eff6ff;border:1px solid #bfdbfe;color:#1e40af;font-size:14px;margin-bottom:16px;"></div>

				<div id="kl-ineligible-box" style="display:none;padding:14px 16px;border-radius:8px;background:#f9fafb;border:1px solid #e5e7eb;color:#374151;font-size:14px;margin-bottom:14px;">
					<p id="kl-ineligible-text" style="margin:0 0 12px;"></p>
					<button type="button" id="kl-back-ineligible-btn" style="padding:8px 14px;background:#ffffff;color:#111827;border:1px solid #d1d5db;border-radius:6px;cursor:pointer;">
						<?php echo esc_html__( 'Look Up Another Order', 'kintlora-for-woocommerce' ); ?>
					</button>
				</div>

				<form id="kintlora-return-form" style="display:none;">
					<?php Kintlora_Security::render_honeypot_field( 'kl-portal-return' ); ?>
					<div style="margin:12px 0 16px;">
						<strong style="display:block;margin-bottom:8px;"><?php echo esc_html__( 'Need to return an item? Select items below', 'kintlora-for-woocommerce' ); ?></strong>
						<div id="kl-items-list" style="display:flex;flex-direction:column;gap:8px;"></div>
						<div id="kl-selected-total" style="margin-top:10px;font-weight:600;font-size:14px;color:#065f46;"></div>
					</div>
					<p>
						<label for="kl-reason"><?php echo esc_html__( 'Reason', 'kintlora-for-woocommerce' ); ?></label><br>
						<select id="kl-reason" name="reason" required style="width:100%;padding:8px;">
							<option value="wrong_size"><?php echo esc_html__( 'Wrong size / fit', 'kintlora-for-woocommerce' ); ?></option>
							<option value="damaged"><?php echo esc_html__( 'Arrived damaged', 'kintlora-for-woocommerce' ); ?></option>
							<option value="not_as_expected"><?php echo esc_html__( 'Not as expected', 'kintlora-for-woocommerce' ); ?></option>
							<option value="late_delivery"><?php echo esc_html__( 'Delayed / missing package', 'kintlora-for-woocommerce' ); ?></option>
						</select>
					</p>
					<p>
						<label for="kl-note"><?php echo esc_html__( 'Details (optional)', 'kintlora-for-woocommerce' ); ?></label><br>
						<textarea id="kl-note" name="note" rows="3" style="width:100%;padding:8px;"></textarea>
					</p>
					<div id="kl-photo-field" hidden style="margin-bottom:1em;">
						<label for="kl-damage-photo"><?php esc_html_e( 'Damage photos (optional)', 'kintlora-for-woocommerce' ); ?></label><br>
						<input id="kl-damage-photo" type="file" multiple accept="image/jpeg,image/png,image/webp" aria-describedby="kl-photo-help kl-photo-error" data-max-files="<?php echo (int) Kintlora_Return_Photos::MAX_FILES; ?>">
						<br><small id="kl-photo-help"><?php echo esc_html( Kintlora_Return_Photos::upload_help() ); ?></small>
						<span id="kl-photo-error" role="alert" style="display:block;"></span>
						<button type="button" id="kl-dismiss-photo-error" hidden></button>
						<ol id="kl-photo-list" hidden></ol>
						<small id="kl-photo-cloud-note" hidden><?php esc_html_e( 'Cloud AI reviews copies of your photos and keeps private copies for up to 30 days for merchant review and dispute evidence. Unsubmitted photos expire after one hour.', 'kintlora-for-woocommerce' ); ?></small>
						<span id="kl-photo-sharing" hidden><br>
							<label><input id="kl-share-photo" type="checkbox">
								<?php esc_html_e( 'I agree that this store may keep my attached photos privately for up to 30 days so its returns team can review them.', 'kintlora-for-woocommerce' ); ?>
							</label>
						</span>
					</div>
					<div style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;">
						<button type="submit" style="padding:10px 18px;background:#111827;color:#ffffff;border:none;border-radius:6px;cursor:pointer;">
							<?php echo esc_html__( 'Submit Return Request', 'kintlora-for-woocommerce' ); ?>
						</button>
						<button type="button" id="kl-back-btn" style="padding:10px 14px;background:#f3f4f6;color:#111827;border:1px solid #d1d5db;border-radius:6px;cursor:pointer;">
							<?php echo esc_html__( 'Back', 'kintlora-for-woocommerce' ); ?>
						</button>
					</div>
				</form>
			</div>

			<div id="kl-credit-offer-box" style="display:none;margin-top:16px;padding:18px;border-radius:8px;background:#ecfdf5;border:1px solid #a7f3d0;">
				<strong id="kl-offer-title" style="display:block;font-size:16px;color:#065f46;margin-bottom:6px;"></strong>
				<p id="kl-offer-desc" style="margin:0 0 14px;font-size:14px;color:#047857;"></p>
				<div style="display:flex;gap:10px;flex-wrap:wrap;align-items:center;">
					<button type="button" id="kl-accept-credit-btn" style="padding:10px 18px;background:#059669;color:#ffffff;border:none;border-radius:6px;font-weight:600;cursor:pointer;">
						<?php echo esc_html__( 'Accept Instant Store Credit', 'kintlora-for-woocommerce' ); ?>
					</button>
					<button type="button" id="kl-decline-credit-btn" style="padding:8px 12px;background:transparent;color:#374151;border:none;text-decoration:underline;cursor:pointer;">
						<?php echo esc_html__( 'Continue without store credit', 'kintlora-for-woocommerce' ); ?>
					</button>
				</div>
			</div>

			<div id="kl-coupon-result-box" style="display:none;margin-top:16px;padding:18px;border-radius:8px;background:#f0fdfa;border:2px solid #0d9488;">
				<div style="font-size:13px;color:#0f766e;margin-bottom:6px;"><?php echo esc_html__( 'Your Instant Store Credit Code', 'kintlora-for-woocommerce' ); ?></div>
				<div id="kl-coupon-code" style="font-family:monospace;font-size:22px;font-weight:700;color:#111827;letter-spacing:0.04em;"></div>
				<p id="kl-coupon-desc" style="margin:8px 0 0;font-size:14px;color:#374151;"></p>
			</div>

			<p id="kl-feedback" style="margin-top:14px;font-size:14px;"></p>

			<?php if ( ! empty( $policy_url ) ) : ?>
				<p style="margin-top:14px;padding-top:12px;border-top:1px solid #f3f4f6;font-size:12px;color:#6b7280;">
					<a href="<?php echo esc_url( $policy_url ); ?>" target="_blank" rel="noopener noreferrer" style="color:#374151;text-decoration:underline;">
						<?php echo esc_html__( 'View our Refund & Returns Policy', 'kintlora-for-woocommerce' ); ?>
					</a>
				</p>
			<?php endif; ?>
		</div>
		<?php
		return ob_get_clean();
	}
}
