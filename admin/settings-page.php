<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Kintlora_Admin_Settings {

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'add_menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_action( 'admin_post_kintlora_test_connection', array( __CLASS__, 'handle_test_connection' ) );
	}

	public static function add_menu() {
		add_submenu_page(
			'woocommerce',
			__( 'Kintlora Settings', 'kintlora-for-woocommerce' ),
			__( 'Kintlora', 'kintlora-for-woocommerce' ),
			'manage_woocommerce',
			'kintlora-settings',
			array( __CLASS__, 'render_page' )
		);
	}

	public static function sanitize_bonus_pct( $val ) {
		$num = absint( $val );
		return min( 50, $num );
	}

	public static function sanitize_checkbox( $val ) {
		return empty( $val ) ? 0 : 1;
	}

	public static function register_settings() {
		register_setting( 'kintlora_settings_group', 'kintlora_return_window_days', array( 'type' => 'integer', 'sanitize_callback' => 'absint' ) );
		register_setting( 'kintlora_settings_group', 'kintlora_max_auto_amount', array( 'type' => 'number', 'sanitize_callback' => 'floatval' ) );
		register_setting( 'kintlora_settings_group', 'kintlora_credit_bonus_pct', array( 'type' => 'integer', 'sanitize_callback' => array( __CLASS__, 'sanitize_bonus_pct' ) ) );
		register_setting( 'kintlora_settings_group', 'kintlora_allow_instant_credit', array( 'type' => 'integer', 'sanitize_callback' => array( __CLASS__, 'sanitize_checkbox' ) ) );
		register_setting( 'kintlora_settings_group', 'kintlora_refund_restock', array( 'type' => 'integer', 'sanitize_callback' => array( __CLASS__, 'sanitize_checkbox' ) ) );
		register_setting( 'kintlora_settings_group', 'kintlora_refund_gateway', array( 'type' => 'integer', 'sanitize_callback' => array( __CLASS__, 'sanitize_checkbox' ) ) );
		register_setting( 'kintlora_settings_group', 'kintlora_notify_email', array( 'type' => 'string', 'sanitize_callback' => 'sanitize_email' ) );
		register_setting( 'kintlora_settings_group', 'kintlora_cloud_endpoint', array( 'type' => 'string', 'sanitize_callback' => 'esc_url_raw' ) );
		register_setting( 'kintlora_settings_group', 'kintlora_cloud_store_id', array( 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field' ) );
		register_setting( 'kintlora_settings_group', 'kintlora_cloud_secret', array( 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field' ) );
	}

	public static function handle_test_connection() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'kintlora-for-woocommerce' ) );
		}
		check_admin_referer( 'kintlora_test_connection' );

		$result = Kintlora_Cloud_Bridge::test_connection();
		set_transient( 'kintlora_conn_test_' . get_current_user_id(), $result, 60 );

		wp_safe_redirect( admin_url( 'admin.php?page=kintlora-settings&conn_tested=1' ) );
		exit;
	}

	public static function render_page() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		$test_notice = get_transient( 'kintlora_conn_test_' . get_current_user_id() );
		if ( is_array( $test_notice ) ) {
			delete_transient( 'kintlora_conn_test_' . get_current_user_id() );
		}
		?>
		<div class="wrap">
			<h1><?php echo esc_html__( 'Kintlora for WooCommerce', 'kintlora-for-woocommerce' ); ?></h1>
			<p><?php echo esc_html__( 'Place [kintlora_portal] on your returns page and/or [kintlora_eu_withdrawal] on your EU statutory withdrawal page.', 'kintlora-for-woocommerce' ); ?></p>

			<?php if ( is_array( $test_notice ) && ! empty( $test_notice['message'] ) ) : ?>
				<div class="notice <?php echo ! empty( $test_notice['ok'] ) ? 'notice-success' : 'notice-error'; ?> is-dismissible">
					<p><?php echo esc_html( $test_notice['message'] ); ?></p>
				</div>
			<?php endif; ?>

			<form method="post" action="options.php">
				<?php settings_fields( 'kintlora_settings_group' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="kintlora_return_window_days"><?php echo esc_html__( 'Return Window (Days)', 'kintlora-for-woocommerce' ); ?></label></th>
						<td><input name="kintlora_return_window_days" id="kintlora_return_window_days" type="number" min="1" max="365" value="<?php echo esc_attr( get_option( 'kintlora_return_window_days', 30 ) ); ?>" class="small-text"></td>
					</tr>
					<tr>
						<th scope="row"><label for="kintlora_max_auto_amount"><?php echo esc_html__( 'Max Auto-Approve Amount', 'kintlora-for-woocommerce' ); ?></label></th>
						<td>
							<input name="kintlora_max_auto_amount" id="kintlora_max_auto_amount" type="number" min="0" step="0.01" value="<?php echo esc_attr( get_option( 'kintlora_max_auto_amount', 50 ) ); ?>" class="small-text">
							<p class="description"><?php echo esc_html__( 'Returns above this amount always require manual review and cannot receive instant self-service credit.', 'kintlora-for-woocommerce' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="kintlora_credit_bonus_pct"><?php echo esc_html__( 'Store Credit Bonus (%)', 'kintlora-for-woocommerce' ); ?></label></th>
						<td>
							<input name="kintlora_credit_bonus_pct" id="kintlora_credit_bonus_pct" type="number" min="0" max="50" value="<?php echo esc_attr( get_option( 'kintlora_credit_bonus_pct', 10 ) ); ?>" class="small-text">
							<p class="description"><?php echo esc_html__( 'Example: 10 issues a 110% store credit coupon to retain cash flow.', 'kintlora-for-woocommerce' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php echo esc_html__( 'Instant Self-Service Credit', 'kintlora-for-woocommerce' ); ?></th>
						<td>
							<label for="kintlora_allow_instant_credit">
								<input name="kintlora_allow_instant_credit" id="kintlora_allow_instant_credit" type="checkbox" value="1" <?php checked( 1, (int) get_option( 'kintlora_allow_instant_credit', 1 ) ); ?>>
								<?php echo esc_html__( 'Allow eligible buyers (within Max Auto-Approve Amount) to accept an instant store credit coupon directly in [kintlora_portal]', 'kintlora-for-woocommerce' ); ?>
							</label>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php echo esc_html__( 'Native Refund & Restock', 'kintlora-for-woocommerce' ); ?></th>
						<td>
							<label for="kintlora_refund_restock" style="display:block;margin-bottom:8px;">
								<input name="kintlora_refund_restock" id="kintlora_refund_restock" type="checkbox" value="1" <?php checked( 1, (int) get_option( 'kintlora_refund_restock', 1 ) ); ?>>
								<?php echo esc_html__( 'Automatically restock returned item quantities when clicking "Refund & Restock"', 'kintlora-for-woocommerce' ); ?>
							</label>
							<label for="kintlora_refund_gateway" style="display:block;">
								<input name="kintlora_refund_gateway" id="kintlora_refund_gateway" type="checkbox" value="1" <?php checked( 1, (int) get_option( 'kintlora_refund_gateway', 0 ) ); ?>>
								<?php echo esc_html__( 'Attempt automatic payment-gateway refund via WooCommerce (Stripe, PayPal, etc.)', 'kintlora-for-woocommerce' ); ?>
							</label>
							<p class="description"><?php echo esc_html__( 'When unchecked (default), "Refund & Restock" creates a native WooCommerce refund record and restocks items without charging your payment gateway API. Gateways that do not support API refunds automatically fall back to manual WooCommerce refund records.', 'kintlora-for-woocommerce' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="kintlora_notify_email"><?php echo esc_html__( 'Merchant Notification Email', 'kintlora-for-woocommerce' ); ?></label></th>
						<td>
							<input name="kintlora_notify_email" id="kintlora_notify_email" type="email" value="<?php echo esc_attr( get_option( 'kintlora_notify_email', get_option( 'admin_email', '' ) ) ); ?>" class="regular-text">
							<p class="description"><?php echo esc_html__( 'Receives an email alert whenever a buyer submits a return or EU withdrawal. Leave blank to disable.', 'kintlora-for-woocommerce' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="kintlora_cloud_endpoint"><?php echo esc_html__( 'Kintlora Cloud Endpoint (Optional)', 'kintlora-for-woocommerce' ); ?></label></th>
						<td><input name="kintlora_cloud_endpoint" id="kintlora_cloud_endpoint" type="url" value="<?php echo esc_attr( get_option( 'kintlora_cloud_endpoint', 'https://api.kintlora.com' ) ); ?>" class="regular-text"></td>
					</tr>
					<tr>
						<th scope="row"><label for="kintlora_cloud_store_id"><?php echo esc_html__( 'Kintlora Cloud Store ID (Optional)', 'kintlora-for-woocommerce' ); ?></label></th>
						<td><input name="kintlora_cloud_store_id" id="kintlora_cloud_store_id" type="text" value="<?php echo esc_attr( get_option( 'kintlora_cloud_store_id', '' ) ); ?>" class="regular-text"></td>
					</tr>
					<tr>
						<th scope="row"><label for="kintlora_cloud_secret"><?php echo esc_html__( 'Kintlora Cloud Secret (Optional)', 'kintlora-for-woocommerce' ); ?></label></th>
						<td><input name="kintlora_cloud_secret" id="kintlora_cloud_secret" type="password" value="<?php echo esc_attr( get_option( 'kintlora_cloud_secret', '' ) ); ?>" class="regular-text"></td>
					</tr>
				</table>
				<?php submit_button(); ?>
			</form>

			<hr style="margin:24px 0;">
			<h2><?php echo esc_html__( 'Cloud Connection Check', 'kintlora-for-woocommerce' ); ?></h2>
			<p><?php echo esc_html__( 'Verify your Kintlora Cloud Store ID and Secret without using any monthly evaluation quota.', 'kintlora-for-woocommerce' ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( 'kintlora_test_connection' ); ?>
				<input type="hidden" name="action" value="kintlora_test_connection">
				<button type="submit" class="button button-secondary"><?php echo esc_html__( 'Test Cloud Connection', 'kintlora-for-woocommerce' ); ?></button>
			</form>
		</div>
		<?php
	}
}
