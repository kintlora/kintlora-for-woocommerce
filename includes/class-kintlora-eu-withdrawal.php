<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * EU Directive 2023/2673 compliant no-login two-step electronic withdrawal flow.
 * Shortcode: [kintlora_eu_withdrawal]
 */
class Kintlora_EU_Withdrawal {

	public static function init() {
		add_shortcode( 'kintlora_eu_withdrawal', array( __CLASS__, 'render_shortcode' ) );
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
	}

	public static function register_routes() {
		register_rest_route(
			'kintlora/v1',
			'/eu-withdrawal',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'handle_withdrawal' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	public static function handle_withdrawal( WP_REST_Request $request ) {
		$order_id      = absint( $request->get_param( 'order_id' ) );
		$email         = sanitize_email( (string) $request->get_param( 'email' ) );
		$customer_name = sanitize_text_field( (string) $request->get_param( 'customer_name' ) );
		$confirmed     = (bool) $request->get_param( 'confirmed' );

		if ( ! $confirmed ) {
			return new WP_Error( 'confirmation_required', __( 'Please confirm your withdrawal declaration.', 'kintlora-for-woocommerce' ), array( 'status' => 400 ) );
		}

		if ( ! $order_id || empty( $email ) || empty( $customer_name ) ) {
			return new WP_Error( 'missing_fields', __( 'Order number, billing email, and full name are required.', 'kintlora-for-woocommerce' ), array( 'status' => 400 ) );
		}

		$order = wc_get_order( $order_id );
		if ( ! $order || strtolower( (string) $order->get_billing_email() ) !== strtolower( $email ) ) {
			return new WP_Error( 'order_not_found', __( 'No matching order found for this email address.', 'kintlora-for-woocommerce' ), array( 'status' => 404 ) );
		}

		// Calculate cooling-off window from completion/delivery date first, falling back to created date.
		$ref_date   = $order->get_date_completed() ? $order->get_date_completed() : $order->get_date_created();
		$days_since = $ref_date ? (int) floor( ( time() - $ref_date->getTimestamp() ) / DAY_IN_SECONDS ) : 0;

		if ( $days_since > 14 ) {
			return new WP_Error(
				'eu_window_expired',
				__( 'The statutory 14-day EU withdrawal period for this order has expired. Please contact support for assistance.', 'kintlora-for-woocommerce' ),
				array( 'status' => 422 )
			);
		}

		global $wpdb;
		$table = $wpdb->prefix . 'kintlora_returns';

		// Prevent duplicate active withdrawal or return declarations for the same order.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$existing_id = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT id FROM %i WHERE order_id = %d AND status IN ('pending', 'approved', 'store_credit_issued') LIMIT 1",
				$table,
				$order_id
			)
		);
		if ( $existing_id ) {
			return new WP_Error(
				'duplicate_request',
				__( 'A withdrawal or return request for this order has already been submitted.', 'kintlora-for-woocommerce' ),
				array( 'status' => 409 )
			);
		}

		$declared_at = gmdate( 'Y-m-d H:i:s \U\T\C' );
		$record_meta = array(
			'directive'     => 'EU 2023/2673',
			'customer_name' => $customer_name,
			'declared_at'   => $declared_at,
			'days_since'    => $days_since,
		);

		$return_amount = round( (float) $order->get_total(), 2 );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$wpdb->insert(
			$table,
			array(
				'order_id'          => $order_id,
				'customer_email'    => $email,
				'reason'            => 'eu_statutory_withdrawal',
				'customer_note'     => sprintf( 'EU 2023/2673 withdrawal declared by %s at %s', $customer_name, $declared_at ),
				'return_amount'     => $return_amount,
				'status'            => 'pending',
				'resolution_type'   => 'eu_withdrawal',
				'ai_recommendation' => wp_json_encode( $record_meta ),
			),
			array( '%d', '%s', '%s', '%s', '%f', '%s', '%s', '%s' )
		);

		$reference_id = (int) $wpdb->insert_id;

		Kintlora_Credit_Issuer::notify_merchant_new_return(
			$order,
			$reference_id,
			'eu_statutory_withdrawal',
			$return_amount,
			__( 'Full order (EU 2023/2673 Withdrawal)', 'kintlora-for-woocommerce' )
		);

		$order->add_order_note(
			sprintf(
				/* translators: 1: reference ID, 2: customer name, 3: UTC timestamp */
				__( 'Kintlora EU 2023/2673 Withdrawal Declaration #%1$d received from %2$s at %3$s.', 'kintlora-for-woocommerce' ),
				$reference_id,
				$customer_name,
				$declared_at
			)
		);

		// Mandatory durable-medium email acknowledgement under EU Directive 2023/2673.
		$site_name = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$subject   = sprintf(
			/* translators: 1: site name, 2: order ID */
			__( '[%1$s] Confirmation of Contract Withdrawal — Order #%2$d', 'kintlora-for-woocommerce' ),
			$site_name,
			$order_id
		);
		$body = sprintf(
			/* translators: 1: customer name, 2: reference ID, 3: order ID, 4: UTC timestamp, 5: site name */
			__( "Hello %1\$s,\n\nThis email confirms that we have received your electronic withdrawal declaration under EU Directive 2023/2673.\n\nReference ID: #%2\$d\nOrder Number: #%3\$d\nDate & Time Received: %4\$s\n\nOur team will process your return and refund according to our return policy.\n\nBest regards,\n%5\$s", 'kintlora-for-woocommerce' ),
			$customer_name,
			$reference_id,
			$order_id,
			$declared_at,
			$site_name
		);

		wp_mail( $email, $subject, $body );

		return rest_ensure_response(
			array(
				'reference_id' => $reference_id,
				'declared_at'  => $declared_at,
				'message'      => __( 'Your withdrawal declaration has been confirmed. An official confirmation email has been sent to your billing address.', 'kintlora-for-woocommerce' ),
			)
		);
	}

	public static function render_shortcode() {
		wp_enqueue_script(
			'kintlora-frontend',
			KINTLORA_PLUGIN_URL . 'assets/js/kintlora-frontend.js',
			array(),
			KINTLORA_VERSION,
			true
		);

		ob_start();
		?>
		<div class="kintlora-eu-withdrawal" style="max-width:520px;margin:24px auto;padding:24px;border:1px solid #d1d5db;border-radius:8px;">
			<h3 style="margin-top:0;"><?php echo esc_html__( 'Withdraw from Contract (EU Statutory Right)', 'kintlora-for-woocommerce' ); ?></h3>
			<p style="font-size:14px;color:#4b5563;"><?php echo esc_html__( 'No account login required. You may declare your withdrawal within 14 days of receiving your order.', 'kintlora-for-woocommerce' ); ?></p>

			<div id="kl-eu-step-1">
				<button type="button" id="kl-eu-start-btn" style="padding:10px 18px;background:#111827;color:#ffffff;border:none;border-radius:6px;cursor:pointer;">
					<?php echo esc_html__( 'Withdraw from contract here', 'kintlora-for-woocommerce' ); ?>
				</button>
			</div>

			<form
				id="kl-eu-step-2"
				style="display:none;margin-top:16px;"
				data-endpoint="<?php echo esc_url( rest_url( 'kintlora/v1/eu-withdrawal' ) ); ?>"
				data-submitting="<?php echo esc_attr__( 'Submitting withdrawal declaration...', 'kintlora-for-woocommerce' ); ?>"
				data-error="<?php echo esc_attr__( 'Unable to submit right now. Please try again.', 'kintlora-for-woocommerce' ); ?>"
			>
				<p>
					<label for="kl-eu-name"><?php echo esc_html__( 'Full Name', 'kintlora-for-woocommerce' ); ?></label><br>
					<input id="kl-eu-name" name="customer_name" type="text" required style="width:100%;padding:8px;">
				</p>
				<p>
					<label for="kl-eu-order"><?php echo esc_html__( 'Order Number', 'kintlora-for-woocommerce' ); ?></label><br>
					<input id="kl-eu-order" name="order_id" type="number" required style="width:100%;padding:8px;">
				</p>
				<p>
					<label for="kl-eu-email"><?php echo esc_html__( 'Billing Email', 'kintlora-for-woocommerce' ); ?></label><br>
					<input id="kl-eu-email" name="email" type="email" required style="width:100%;padding:8px;">
				</p>
				<button type="submit" style="padding:10px 18px;background:#1d4ed8;color:#ffffff;border:none;border-radius:6px;cursor:pointer;">
					<?php echo esc_html__( 'Confirm withdrawal', 'kintlora-for-woocommerce' ); ?>
				</button>
				<p id="kl-eu-msg" style="margin-top:12px;font-size:14px;"></p>
			</form>
		</div>
		<?php
		return ob_get_clean();
	}
}
