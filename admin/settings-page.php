<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Kintlora_Admin_Settings {

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'add_menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_styles' ) );
		add_filter( 'option_page_capability_kintlora_settings_group', static function () { return 'manage_woocommerce'; } );
		add_action( 'admin_post_kintlora_test_connection', array( __CLASS__, 'handle_test_connection' ) );
		add_action( 'admin_post_kintlora_repair_eu_page', array( __CLASS__, 'handle_repair_eu_page' ) );
	}

	public static function enqueue_styles( $hook ) {
		if ( 'woocommerce_page_kintlora-settings' === $hook ) {
			wp_enqueue_style( 'kintlora-settings', KINTLORA_PLUGIN_URL . 'assets/css/kintlora-settings.css', array(), KINTLORA_VERSION );
		}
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

	public static function sanitize_restocking_type( $val ) {
		$key = sanitize_key( (string) $val );
		return in_array( $key, array( 'none', 'percent', 'fixed' ), true ) ? $key : 'none';
	}

	public static function sanitize_non_negative_float( $val ) {
		return max( 0.0, round( (float) $val, 2 ) );
	}

	public static function register_settings() {
		register_setting( 'kintlora_settings_group', 'kintlora_return_window_days', array( 'type' => 'integer', 'sanitize_callback' => 'absint' ) );
		register_setting( 'kintlora_settings_group', 'kintlora_auto_approve_enabled', array( 'type' => 'integer', 'sanitize_callback' => array( __CLASS__, 'sanitize_checkbox' ) ) );
		register_setting( 'kintlora_settings_group', 'kintlora_max_auto_amount', array( 'type' => 'number', 'sanitize_callback' => array( __CLASS__, 'sanitize_non_negative_float' ) ) );
		register_setting( 'kintlora_settings_group', 'kintlora_credit_bonus_pct', array( 'type' => 'integer', 'sanitize_callback' => array( __CLASS__, 'sanitize_bonus_pct' ) ) );
		register_setting( 'kintlora_settings_group', 'kintlora_allow_instant_credit', array( 'type' => 'integer', 'sanitize_callback' => array( __CLASS__, 'sanitize_checkbox' ) ) );
		register_setting( 'kintlora_settings_group', 'kintlora_refund_restock', array( 'type' => 'integer', 'sanitize_callback' => array( __CLASS__, 'sanitize_checkbox' ) ) );
		register_setting( 'kintlora_settings_group', 'kintlora_refund_gateway', array( 'type' => 'integer', 'sanitize_callback' => array( __CLASS__, 'sanitize_checkbox' ) ) );
		register_setting( 'kintlora_settings_group', 'kintlora_restocking_fee_type', array( 'type' => 'string', 'sanitize_callback' => array( __CLASS__, 'sanitize_restocking_type' ) ) );
		register_setting( 'kintlora_settings_group', 'kintlora_restocking_fee_value', array( 'type' => 'number', 'sanitize_callback' => array( __CLASS__, 'sanitize_non_negative_float' ) ) );
		register_setting( 'kintlora_settings_group', 'kintlora_eu_page_id', array( 'type' => 'integer', 'sanitize_callback' => 'absint' ) );
		register_setting( 'kintlora_settings_group', 'kintlora_eu_show_footer_bar', array( 'type' => 'integer', 'sanitize_callback' => array( __CLASS__, 'sanitize_checkbox' ) ) );
		register_setting( 'kintlora_settings_group', 'kintlora_eu_show_in_emails', array( 'type' => 'integer', 'sanitize_callback' => array( __CLASS__, 'sanitize_checkbox' ) ) );
		register_setting( 'kintlora_settings_group', 'kintlora_eu_show_in_account', array( 'type' => 'integer', 'sanitize_callback' => array( __CLASS__, 'sanitize_checkbox' ) ) );
		register_setting( 'kintlora_settings_group', 'kintlora_eu_refund_shipping', array( 'type' => 'integer', 'sanitize_callback' => array( __CLASS__, 'sanitize_checkbox' ) ) );
		register_setting( 'kintlora_settings_group', 'kintlora_eu_label_start', array( 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field' ) );
		register_setting( 'kintlora_settings_group', 'kintlora_eu_label_confirm', array( 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field' ) );
		register_setting( 'kintlora_settings_group', 'kintlora_eu_exclude_virtual', array( 'type' => 'integer', 'sanitize_callback' => array( __CLASS__, 'sanitize_checkbox' ) ) );
		register_setting( 'kintlora_settings_group', 'kintlora_eu_excluded_cats', array( 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field' ) );
		register_setting( 'kintlora_settings_group', 'kintlora_notify_email', array( 'type' => 'string', 'sanitize_callback' => 'sanitize_email' ) );
		register_setting( 'kintlora_settings_group', 'kintlora_turnstile_site_key', array( 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field' ) );
		register_setting( 'kintlora_settings_group', 'kintlora_turnstile_secret_key', array( 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field' ) );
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

	/**
	 * Secure POST-only action to create or repair the dedicated EU Directive 2023/2673 withdrawal page.
	 */
	public static function handle_repair_eu_page() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'kintlora-for-woocommerce' ) );
		}
		check_admin_referer( 'kintlora_repair_eu_page' );

		$page_id = absint( get_option( 'kintlora_eu_page_id', 0 ) );
		$post    = $page_id > 0 ? get_post( $page_id ) : null;

		if ( ! ( $post instanceof WP_Post ) || 'page' !== $post->post_type || 'trash' === $post->post_status ) {
			$existing = get_page_by_path( 'withdraw-from-contract' );
			if ( $existing instanceof WP_Post && 'trash' !== $existing->post_status ) {
				$post = $existing;
			} else {
				$post = null;
			}
		}

		if ( $post instanceof WP_Post ) {
			$content      = (string) $post->post_content;
			$needs_update = false;
			$update_args  = array( 'ID' => (int) $post->ID );

			if ( 'publish' !== $post->post_status ) {
				$update_args['post_status'] = 'publish';
				$needs_update               = true;
			}
			if ( ! has_shortcode( $content, 'kintlora_eu_withdrawal' ) ) {
				$update_args['post_content'] = trim( $content . "\n\n[kintlora_eu_withdrawal]" );
				$needs_update                = true;
			}

			if ( $needs_update ) {
				wp_update_post( $update_args );
			}
			update_option( 'kintlora_eu_page_id', (int) $post->ID );
			$result = array(
				'ok'      => true,
				'message' => __( 'EU Withdrawal page is now published and linked with [kintlora_eu_withdrawal].', 'kintlora-for-woocommerce' ),
			);
		} else {
			$new_id = wp_insert_post(
				array(
					'post_title'   => __( 'Withdraw from Contract', 'kintlora-for-woocommerce' ),
					'post_name'    => 'withdraw-from-contract',
					'post_content' => '[kintlora_eu_withdrawal]',
					'post_status'  => 'publish',
					'post_type'    => 'page',
				)
			);
			if ( ! is_wp_error( $new_id ) && $new_id > 0 ) {
				update_option( 'kintlora_eu_page_id', (int) $new_id );
				$result = array(
					'ok'      => true,
					'message' => __( 'Created and published a new EU Withdrawal page with [kintlora_eu_withdrawal].', 'kintlora-for-woocommerce' ),
				);
			} else {
				$result = array(
					'ok'      => false,
					'message' => __( 'Could not create the EU Withdrawal page. Please create a page with [kintlora_eu_withdrawal] manually.', 'kintlora-for-woocommerce' ),
				);
			}
		}

		set_transient( 'kintlora_conn_test_' . get_current_user_id(), $result, 60 );
		wp_safe_redirect( admin_url( 'admin.php?page=kintlora-settings#kintlora-eu-section' ) );
		exit;
	}

	/**
	 * Evaluate local EU Directive 2023/2673 (§ 356a BGB) configuration readiness without any cron overhead.
	 *
	 * @return array
	 */
	private static function get_eu_compliance_readiness() {
		$page_id        = absint( get_option( 'kintlora_eu_page_id', 0 ) );
		$footer_enabled = (bool) (int) get_option( 'kintlora_eu_show_footer_bar', 1 );
		$email_enabled  = (bool) (int) get_option( 'kintlora_eu_show_in_emails', 1 );
		// Setting EU Withdrawal Page to 0 disables all automatic EU entry points in Kintlora_EU_Withdrawal.
		$is_disabled    = ( 0 === $page_id );

		$post          = $page_id > 0 ? get_post( $page_id ) : null;
		$page_ok       = ( $post instanceof WP_Post && 'page' === $post->post_type && 'publish' === $post->post_status && has_shortcode( (string) $post->post_content, 'kintlora_eu_withdrawal' ) );
		$page_url      = $page_ok ? get_permalink( $post ) : '';
		$elapsed_count = 0;

		global $wpdb;
		$table = $wpdb->prefix . 'kintlora_returns';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$open_eu_rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, reason, resolution_type, status, ai_recommendation, created_at FROM %i WHERE status IN ('pending', 'approved') AND (reason = %s OR resolution_type = %s) ORDER BY id ASC LIMIT %d",
				$table,
				'eu_statutory_withdrawal',
				'eu_withdrawal',
				200
			),
			ARRAY_A
		);

		if ( is_array( $open_eu_rows ) && class_exists( 'Kintlora_Returns_Dashboard' ) ) {
			foreach ( $open_eu_rows as $eu_row ) {
				$sla = Kintlora_Returns_Dashboard::get_eu_sla_info( $eu_row );
				if ( is_array( $sla ) && 'elapsed' === $sla['state'] ) {
					$elapsed_count++;
				}
			}
		}

		return array(
			'is_disabled'    => $is_disabled,
			'page_id'        => $page_id,
			'page_ok'        => $page_ok,
			'page_url'       => $page_url,
			'footer_enabled' => $footer_enabled,
			'email_enabled'  => $email_enabled,
			'elapsed_count'  => $elapsed_count,
		);
	}

	public static function render_page() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		$test_notice = get_transient( 'kintlora_conn_test_' . get_current_user_id() );
		if ( is_array( $test_notice ) ) {
			delete_transient( 'kintlora_conn_test_' . get_current_user_id() );
		}

		$wc_policy_url = Kintlora_Portal_Shortcode::get_wc_returns_policy_url();
		$fee_type      = sanitize_key( (string) get_option( 'kintlora_restocking_fee_type', 'none' ) );
		$fee_value     = (float) get_option( 'kintlora_restocking_fee_value', 0 );
		$shared        = Kintlora_Returns_Store_Connection::configured();
		$manual_paused = Kintlora_Returns_Store_Connection::manual_paused();
		?>
		<div class="wrap">
			<h1><?php echo esc_html__( 'Kintlora for WooCommerce', 'kintlora-for-woocommerce' ); ?></h1>
			<p><?php echo esc_html__( 'Place [kintlora_portal] on your returns page and/or [kintlora_eu_withdrawal] on your EU statutory withdrawal page.', 'kintlora-for-woocommerce' ); ?></p>

			<div style="margin:12px 0 18px;padding:12px 16px;background:#ffffff;border:1px solid #d1d5db;border-left:4px solid #2563eb;font-size:13px;">
				<strong><?php echo esc_html__( 'WooCommerce 11.3 Returns Policy Page:', 'kintlora-for-woocommerce' ); ?></strong>
				<?php if ( ! empty( $wc_policy_url ) ) : ?>
					<?php echo esc_html__( 'Detected and linked automatically at the bottom of [kintlora_portal].', 'kintlora-for-woocommerce' ); ?>
					<a href="<?php echo esc_url( $wc_policy_url ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html__( 'View Policy Page', 'kintlora-for-woocommerce' ); ?></a>
				<?php else : ?>
					<?php echo esc_html__( 'Not configured yet.', 'kintlora-for-woocommerce' ); ?>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=wc-settings&tab=advanced' ) ); ?>"><?php echo esc_html__( 'Configure under WooCommerce -> Settings -> Advanced -> Page setup', 'kintlora-for-woocommerce' ); ?></a>
				<?php endif; ?>
			</div>

			<?php if ( is_array( $test_notice ) && ! empty( $test_notice['message'] ) ) : ?>
				<div class="notice <?php echo esc_attr( ! empty( $test_notice['ok'] ) ? 'notice-success' : 'notice-error' ); ?> is-dismissible">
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
						<th scope="row" id="kintlora-auto-approve"><?php echo esc_html__( 'Auto-Approve', 'kintlora-for-woocommerce' ); ?></th>
						<td>
							<label>
								<input name="kintlora_auto_approve_enabled" id="kintlora_auto_approve_enabled" type="checkbox" role="switch" value="1" <?php checked( Kintlora_Return_Policy::auto_approve_enabled() ); ?> aria-describedby="kintlora-auto-approve-help">
								<?php echo esc_html__( 'Enable Auto-Approve', 'kintlora-for-woocommerce' ); ?>
							</label>
							<p class="description" id="kintlora-auto-approve-help"><?php echo esc_html__( 'Leave off to review every return yourself. Turn on to automatically approve eligible returns on paid orders up to the amount below. You still issue cash refunds yourself.', 'kintlora-for-woocommerce' ); ?></p>
						</td>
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
								<?php echo esc_html__( 'When Auto-Approve is on, let eligible buyers accept an instant store credit coupon in the returns portal.', 'kintlora-for-woocommerce' ); ?>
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
						<th scope="row"><label for="kintlora_restocking_fee_type"><?php echo esc_html__( 'Restocking / Return Fee (Optional)', 'kintlora-for-woocommerce' ); ?></label></th>
						<td>
							<select name="kintlora_restocking_fee_type" id="kintlora_restocking_fee_type">
								<option value="none" <?php selected( $fee_type, 'none' ); ?>><?php echo esc_html__( 'No fee (0)', 'kintlora-for-woocommerce' ); ?></option>
								<option value="percent" <?php selected( $fee_type, 'percent' ); ?>><?php echo esc_html__( 'Percentage of returned items (%)', 'kintlora-for-woocommerce' ); ?></option>
								<option value="fixed" <?php selected( $fee_type, 'fixed' ); ?>><?php echo esc_html__( 'Flat amount (store currency)', 'kintlora-for-woocommerce' ); ?></option>
							</select>
							<input name="kintlora_restocking_fee_value" id="kintlora_restocking_fee_value" type="number" min="0" step="0.01" value="<?php echo esc_attr( $fee_value ); ?>" class="small-text" style="margin-left:6px;">
							<p class="description"><?php echo esc_html__( 'Applies to standard cash refunds only (helps offset non-refundable Stripe/PayPal processing fees or return handling). Store Credit offers remain 0-fee, and statutory EU 2023/2673 withdrawals are ALWAYS exempt from fees.', 'kintlora-for-woocommerce' ); ?></p>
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
						<th scope="row"><?php esc_html_e( 'WooCommerce store connection', 'kintlora-for-woocommerce' ); ?></th>
						<td>
							<a href="<?php echo esc_url( admin_url( 'admin.php?page=kintlora-store-connection' ) ); ?>"><?php echo $shared || $manual_paused ? esc_html__( 'Manage Kintlora connection', 'kintlora-for-woocommerce' ) : esc_html__( 'Connect this site to Kintlora', 'kintlora-for-woocommerce' ); ?></a>
							<p class="description">
								<?php if ( $manual_paused ) : ?>
									<?php esc_html_e( 'Manual connections are paused. Use a new key or choose Resume manual connections on the connection page.', 'kintlora-for-woocommerce' ); ?>
								<?php elseif ( $shared ) : ?>
									<?php esc_html_e( 'A shared key is saved. Check the connection page to see whether Returns is enabled for this store.', 'kintlora-for-woocommerce' ); ?>
								<?php else : ?>
									<?php esc_html_e( 'Local returns work without a Cloud account. For Cloud features, enable Returns in WooCommerce stores and connect WordPress with one key.', 'kintlora-for-woocommerce' ); ?>
								<?php endif; ?>
							</p>
							<details>
								<summary><?php esc_html_e( 'Manual credentials for older connections (optional)', 'kintlora-for-woocommerce' ); ?></summary>
								<p><label for="kintlora_cloud_endpoint"><?php esc_html_e( 'Kintlora Cloud Endpoint (Optional)', 'kintlora-for-woocommerce' ); ?></label><br>
									<input name="kintlora_cloud_endpoint" id="kintlora_cloud_endpoint" type="url" value="<?php echo esc_attr( get_option( 'kintlora_cloud_endpoint', 'https://api.kintlora.com' ) ); ?>" class="regular-text"></p>
								<p><label for="kintlora_cloud_store_id"><?php esc_html_e( 'Kintlora Cloud Store ID (Optional)', 'kintlora-for-woocommerce' ); ?></label><br>
									<input name="kintlora_cloud_store_id" id="kintlora_cloud_store_id" type="text" value="<?php echo esc_attr( get_option( 'kintlora_cloud_store_id', '' ) ); ?>" class="regular-text"></p>
								<p><label for="kintlora_cloud_secret"><?php esc_html_e( 'Kintlora Cloud Secret (Optional)', 'kintlora-for-woocommerce' ); ?></label><br>
									<input name="kintlora_cloud_secret" id="kintlora_cloud_secret" type="password" autocomplete="new-password" value="<?php echo esc_attr( get_option( 'kintlora_cloud_secret', '' ) ); ?>" class="regular-text"></p>
							</details>
						</td>
					</tr>
				</table>

				<hr style="margin:24px 0;">
				<h2 id="kintlora-eu-section"><?php echo esc_html__( 'EU Directive 2023/2673 Withdrawal Button (Article 11a)', 'kintlora-for-woocommerce' ); ?></h2>
				<p><?php echo esc_html__( 'Configure permanent visibility, localized statutory button labels, and Article 16 exemptions for EU consumers.', 'kintlora-for-woocommerce' ); ?></p>

				<?php $eu_check = self::get_eu_compliance_readiness(); ?>
				<?php if ( $eu_check['is_disabled'] ) : ?>
					<div style="margin:12px 0 16px;padding:12px 16px;background:#f9fafb;border:1px solid #d1d5db;border-left:4px solid #6b7280;border-radius:4px;max-width:760px;font-size:13px;color:#374151;">
						<strong><?php echo esc_html__( 'EU Compliance Status:', 'kintlora-for-woocommerce' ); ?></strong>
						<?php echo esc_html__( 'Disabled (suitable for non-EU stores). If you sell to EU consumers, you can create and link the withdrawal page in one click:', 'kintlora-for-woocommerce' ); ?>
						<button type="submit" form="kintlora-repair-eu-page-form" class="button button-small" style="margin-left:8px;"><?php echo esc_html__( 'Create EU Withdrawal Page', 'kintlora-for-woocommerce' ); ?></button>
						<?php if ( $eu_check['elapsed_count'] > 0 ) : ?>
							<div style="margin-top:8px;color:#b91c1c;">
								&#9888;
								<?php
								echo esc_html(
									sprintf(
										/* translators: %d: count of open EU withdrawals past 14 days */
										_n(
											'%d open EU withdrawal request is past the 14-day reference clock — verify return receipt / Art. 13(3) status.',
											'%d open EU withdrawal requests are past the 14-day reference clock — verify return receipt / Art. 13(3) status.',
											$eu_check['elapsed_count'],
											'kintlora-for-woocommerce'
										),
										$eu_check['elapsed_count']
									)
								);
								?>
								<a href="<?php echo esc_url( admin_url( 'admin.php?page=kintlora-returns' ) ); ?>"><?php echo esc_html__( 'Open Kintlora Returns', 'kintlora-for-woocommerce' ); ?></a>
							</div>
						<?php endif; ?>
					</div>
				<?php else : ?>
					<?php
					$eu_all_green = ( $eu_check['page_ok'] && $eu_check['footer_enabled'] && $eu_check['email_enabled'] && 0 === $eu_check['elapsed_count'] );
					$eu_border    = $eu_all_green ? '#059669' : '#d97706';
					?>
					<div style="margin:12px 0 16px;padding:14px 18px;background:#ffffff;border:1px solid #d1d5db;border-left:4px solid <?php echo esc_attr( $eu_border ); ?>;border-radius:4px;max-width:760px;font-size:13px;">
						<div style="font-weight:700;margin-bottom:8px;color:#111827;">
							<?php echo esc_html__( 'EU 2023/2673 (§ 356a BGB) Technical Readiness Check', 'kintlora-for-woocommerce' ); ?>
						</div>
						<ul style="margin:0;padding:0;list-style:none;display:grid;gap:6px;">
							<li>
								<?php if ( $eu_check['page_ok'] ) : ?>
									<span style="color:#047857;font-weight:600;">&#10003;</span>
									<?php echo esc_html__( 'Withdrawal page is published and contains [kintlora_eu_withdrawal].', 'kintlora-for-woocommerce' ); ?>
									<a href="<?php echo esc_url( $eu_check['page_url'] ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html__( 'View Page', 'kintlora-for-woocommerce' ); ?></a>
								<?php else : ?>
									<span style="color:#b45309;font-weight:600;">&#9888;</span>
									<?php echo esc_html__( 'Withdrawal page is missing, unpublished, or missing the [kintlora_eu_withdrawal] shortcode.', 'kintlora-for-woocommerce' ); ?>
									<button type="submit" form="kintlora-repair-eu-page-form" class="button button-small" style="margin-left:6px;"><?php echo esc_html__( 'Create / Repair Page', 'kintlora-for-woocommerce' ); ?></button>
								<?php endif; ?>
							</li>
							<li>
								<?php if ( $eu_check['footer_enabled'] ) : ?>
									<span style="color:#047857;font-weight:600;">&#10003;</span>
									<?php echo esc_html__( 'Storefront footer withdrawal bar is enabled.', 'kintlora-for-woocommerce' ); ?>
								<?php else : ?>
									<span style="color:#b45309;font-weight:600;">&#9888;</span>
									<?php echo esc_html__( 'Storefront footer withdrawal bar is disabled (enable below for permanent EU / § 356a BGB visibility).', 'kintlora-for-woocommerce' ); ?>
								<?php endif; ?>
							</li>
							<li>
								<?php if ( $eu_check['email_enabled'] ) : ?>
									<span style="color:#047857;font-weight:600;">&#10003;</span>
									<?php echo esc_html__( 'Direct withdrawal link in customer order emails is enabled.', 'kintlora-for-woocommerce' ); ?>
								<?php else : ?>
									<span style="color:#b45309;font-weight:600;">&#9888;</span>
									<?php echo esc_html__( 'Order email withdrawal link is disabled (recommended for guest convenience).', 'kintlora-for-woocommerce' ); ?>
								<?php endif; ?>
							</li>
							<li>
								<?php if ( 0 === $eu_check['elapsed_count'] ) : ?>
									<span style="color:#047857;font-weight:600;">&#10003;</span>
									<?php echo esc_html__( 'No open EU withdrawal requests older than 14 days.', 'kintlora-for-woocommerce' ); ?>
								<?php else : ?>
									<span style="color:#b91c1c;font-weight:600;">&#9888;</span>
									<?php
									echo esc_html(
										sprintf(
											/* translators: %d: count of open EU withdrawals past 14 days */
											_n(
												'%d open EU withdrawal request is past the 14-day reference clock — verify return receipt / Art. 13(3) status.',
												'%d open EU withdrawal requests are past the 14-day reference clock — verify return receipt / Art. 13(3) status.',
												$eu_check['elapsed_count'],
												'kintlora-for-woocommerce'
											),
											$eu_check['elapsed_count']
										)
									);
									?>
									<a href="<?php echo esc_url( admin_url( 'admin.php?page=kintlora-returns' ) ); ?>"><?php echo esc_html__( 'Open Kintlora Returns', 'kintlora-for-woocommerce' ); ?></a>
								<?php endif; ?>
							</li>
						</ul>
					</div>
				<?php endif; ?>

				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="kintlora_eu_page_id"><?php echo esc_html__( 'EU Withdrawal Page', 'kintlora-for-woocommerce' ); ?></label></th>
						<td>
							<?php
							wp_dropdown_pages(
								array(
									'name'              => 'kintlora_eu_page_id',
									'id'                => 'kintlora_eu_page_id',
									'selected'          => absint( get_option( 'kintlora_eu_page_id', 0 ) ),
									'show_option_none'  => esc_html__( '— Disabled (manual shortcode only) —', 'kintlora-for-woocommerce' ),
									'option_none_value' => '0',
								)
							);
							?>
							<p class="description"><?php echo esc_html__( 'Select the published page containing [kintlora_eu_withdrawal]. Automatically created on activation.', 'kintlora-for-woocommerce' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php echo esc_html__( 'Prominent Entry Points', 'kintlora-for-woocommerce' ); ?></th>
						<td>
							<label for="kintlora_eu_show_footer_bar" style="display:block;margin-bottom:8px;">
								<input name="kintlora_eu_show_footer_bar" id="kintlora_eu_show_footer_bar" type="checkbox" value="1" <?php checked( 1, (int) get_option( 'kintlora_eu_show_footer_bar', 1 ) ); ?>>
								<?php echo esc_html__( 'Display prominent withdrawal bar in the storefront footer (recommended for EU / German § 356a BGB compliance)', 'kintlora-for-woocommerce' ); ?>
							</label>
							<label for="kintlora_eu_show_in_emails" style="display:block;margin-bottom:8px;">
								<input name="kintlora_eu_show_in_emails" id="kintlora_eu_show_in_emails" type="checkbox" value="1" <?php checked( 1, (int) get_option( 'kintlora_eu_show_in_emails', 1 ) ); ?>>
								<?php echo esc_html__( 'Include direct electronic withdrawal link in customer WooCommerce order emails', 'kintlora-for-woocommerce' ); ?>
							</label>
							<label for="kintlora_eu_show_in_account" style="display:block;margin-bottom:8px;">
								<input name="kintlora_eu_show_in_account" id="kintlora_eu_show_in_account" type="checkbox" value="1" <?php checked( 1, (int) get_option( 'kintlora_eu_show_in_account', 1 ) ); ?>>
								<?php echo esc_html__( 'Show withdrawal button in My Account -> Orders and Thank-You order details (within 14 days)', 'kintlora-for-woocommerce' ); ?>
							</label>
							<label for="kintlora_eu_refund_shipping" style="display:block;">
								<input name="kintlora_eu_refund_shipping" id="kintlora_eu_refund_shipping" type="checkbox" value="1" <?php checked( 1, (int) get_option( 'kintlora_eu_refund_shipping', 1 ) ); ?>>
								<?php echo esc_html__( 'Include original outbound shipping when executing "Refund & Restock" on a full-order EU statutory withdrawal', 'kintlora-for-woocommerce' ); ?>
							</label>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="kintlora_eu_label_start"><?php echo esc_html__( 'Step 1 Button Label', 'kintlora-for-woocommerce' ); ?></label></th>
						<td>
							<input name="kintlora_eu_label_start" id="kintlora_eu_label_start" type="text" value="<?php echo esc_attr( get_option( 'kintlora_eu_label_start', 'Withdraw from contract here' ) ); ?>" class="regular-text">
							<p class="description"><?php echo esc_html__( 'Statutory examples — EN: "Withdraw from contract here" · DE: "Vertrag widerrufen" · FR: "Résilier le contrat" · IT: "Recedere dal contratto" · ES: "Desistir del contrato" · NL: "Overeenkomst herroepen"', 'kintlora-for-woocommerce' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="kintlora_eu_label_confirm"><?php echo esc_html__( 'Step 2 Confirmation Label', 'kintlora-for-woocommerce' ); ?></label></th>
						<td>
							<input name="kintlora_eu_label_confirm" id="kintlora_eu_label_confirm" type="text" value="<?php echo esc_attr( get_option( 'kintlora_eu_label_confirm', 'Confirm withdrawal' ) ); ?>" class="regular-text">
							<p class="description"><?php echo esc_html__( 'Statutory examples — EN: "Confirm withdrawal" · DE: "Widerruf bestätigen" · FR: "Confirmer la résiliation" · IT: "Conferma il recesso" · ES: "Confirmar desistimiento"', 'kintlora-for-woocommerce' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php echo esc_html__( 'Article 16 Exemptions', 'kintlora-for-woocommerce' ); ?></th>
						<td>
							<label for="kintlora_eu_exclude_virtual" style="display:block;margin-bottom:8px;">
								<input name="kintlora_eu_exclude_virtual" id="kintlora_eu_exclude_virtual" type="checkbox" value="1" <?php checked( 1, (int) get_option( 'kintlora_eu_exclude_virtual', 0 ) ); ?>>
								<?php echo esc_html__( 'Exclude virtual & downloadable products (digital content waiver under Article 16(m))', 'kintlora-for-woocommerce' ); ?>
							</label>
							<label for="kintlora_eu_excluded_cats" style="display:block;margin-bottom:4px;font-weight:600;"><?php echo esc_html__( 'Excluded Product Category Slugs (comma-separated)', 'kintlora-for-woocommerce' ); ?></label>
							<input name="kintlora_eu_excluded_cats" id="kintlora_eu_excluded_cats" type="text" value="<?php echo esc_attr( get_option( 'kintlora_eu_excluded_cats', '' ) ); ?>" placeholder="custom-made, perishable, hygiene" class="regular-text">
							<p class="description"><?php echo esc_html__( 'Items in these categories will be shown as exempt under EU Directive Article 16 (e.g. bespoke, perishable, or sealed hygiene goods).', 'kintlora-for-woocommerce' ); ?></p>
						</td>
					</tr>
				</table>

				<hr style="margin:24px 0;">
				<h2><?php echo esc_html__( 'Order Verification & Anti-Bot Protection', 'kintlora-for-woocommerce' ); ?></h2>
				<p><?php echo esc_html__( 'All order lookups, returns, and EU withdrawals require cryptographic ownership proof (logged-in customer account, WooCommerce order key link, or a single-use 6-digit email verification code) plus built-in IP rate limiting and invisible honeypot traps. Optionally enable Cloudflare Turnstile below for high-traffic stores.', 'kintlora-for-woocommerce' ); ?></p>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="kintlora_turnstile_site_key"><?php echo esc_html__( 'Cloudflare Turnstile Site Key (Optional)', 'kintlora-for-woocommerce' ); ?></label></th>
						<td><input name="kintlora_turnstile_site_key" id="kintlora_turnstile_site_key" type="text" value="<?php echo esc_attr( get_option( 'kintlora_turnstile_site_key', '' ) ); ?>" class="regular-text"></td>
					</tr>
					<tr>
						<th scope="row"><label for="kintlora_turnstile_secret_key"><?php echo esc_html__( 'Cloudflare Turnstile Secret Key (Optional)', 'kintlora-for-woocommerce' ); ?></label></th>
						<td>
							<input name="kintlora_turnstile_secret_key" id="kintlora_turnstile_secret_key" type="password" value="<?php echo esc_attr( get_option( 'kintlora_turnstile_secret_key', '' ) ); ?>" class="regular-text">
							<p class="description"><?php echo esc_html__( 'Leave both fields blank to keep public forms 100% local with no Cloudflare network requests.', 'kintlora-for-woocommerce' ); ?></p>
						</td>
					</tr>
				</table>
				<?php submit_button(); ?>
			</form>

			<form id="kintlora-repair-eu-page-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:none;">
				<?php wp_nonce_field( 'kintlora_repair_eu_page' ); ?>
				<input type="hidden" name="action" value="kintlora_repair_eu_page">
			</form>

			<hr style="margin:24px 0;">
			<h2><?php echo esc_html__( 'WordPress Abilities API (WooCommerce 11.3+ MCP Standard)', 'kintlora-for-woocommerce' ); ?></h2>
			<div style="padding:14px 18px;background:#ffffff;border:1px solid #d1d5db;border-radius:4px;max-width:760px;">
				<p style="margin:0 0 8px;">
					<strong><?php echo esc_html__( 'Runtime Status:', 'kintlora-for-woocommerce' ); ?></strong>
					<?php if ( Kintlora_Abilities::is_supported() ) : ?>
						<span style="color:#047857;font-weight:600;"><?php echo esc_html__( 'Active — Kintlora read-only abilities registered for WordPress MCP Adapter.', 'kintlora-for-woocommerce' ); ?></span>
					<?php else : ?>
						<span style="color:#4b5563;"><?php echo esc_html__( 'Waiting for WordPress 6.9+ Abilities API (plugin runs normally without it).', 'kintlora-for-woocommerce' ); ?></span>
					<?php endif; ?>
				</p>
				<p style="margin:0 0 6px;font-size:13px;color:#4b5563;"><?php echo esc_html__( 'Registered least-privilege abilities (require manage_woocommerce; read-only with deterministic guardrails):', 'kintlora-for-woocommerce' ); ?></p>
				<ul style="margin:0;padding-left:18px;font-size:13px;">
					<?php foreach ( Kintlora_Abilities::get_ability_names() as $ability_name ) : ?>
						<li><code><?php echo esc_html( $ability_name ); ?></code></li>
					<?php endforeach; ?>
				</ul>
			</div>

			<hr style="margin:24px 0;">
			<h2><?php echo esc_html__( 'Cloud Connection Check', 'kintlora-for-woocommerce' ); ?></h2>
			<p><?php echo esc_html__( 'Verify your Kintlora Cloud store connection without using any monthly evaluation quota.', 'kintlora-for-woocommerce' ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( 'kintlora_test_connection' ); ?>
				<input type="hidden" name="action" value="kintlora_test_connection">
				<button type="submit" class="button button-secondary"><?php echo esc_html__( 'Test Cloud Connection', 'kintlora-for-woocommerce' ); ?></button>
			</form>
		</div>
		<?php
	}
}
