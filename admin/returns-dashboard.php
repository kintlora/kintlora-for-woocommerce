<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WooCommerce Admin Returns & Store-Credit Retention Dashboard.
 * Includes free CSV export and one-click 110% store credit coupon generation.
 */
class Kintlora_Returns_Dashboard {

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'add_menu' ) );
		add_action( 'admin_post_kintlora_return_action', array( __CLASS__, 'handle_return_action' ) );
		add_action( 'admin_post_kintlora_export_csv', array( __CLASS__, 'handle_export_csv' ) );
	}

	public static function add_menu() {
		add_submenu_page(
			'woocommerce',
			__( 'Kintlora Returns', 'kintlora-for-woocommerce' ),
			__( 'Kintlora Returns', 'kintlora-for-woocommerce' ),
			'manage_woocommerce',
			'kintlora-returns',
			array( __CLASS__, 'render_dashboard' )
		);
	}

	public static function handle_return_action() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'kintlora-for-woocommerce' ) );
		}

		$return_id = isset( $_POST['return_id'] ) ? absint( $_POST['return_id'] ) : 0;
		$action    = isset( $_POST['kl_action'] ) ? sanitize_key( wp_unslash( $_POST['kl_action'] ) ) : '';
		check_admin_referer( 'kintlora_return_action_' . $return_id );

		global $wpdb;
		$table = $wpdb->prefix . 'kintlora_returns';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$row   = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $table, $return_id ), ARRAY_A );

		if ( ! $row ) {
			wp_safe_redirect( admin_url( 'admin.php?page=kintlora-returns' ) );
			exit;
		}

		$order = wc_get_order( (int) $row['order_id'] );

		if ( 'issue_credit' === $action && $order ) {
			$bonus_pct    = (float) get_option( 'kintlora_credit_bonus_pct', 10 );
			$credit_total = round( (float) $order->get_total() * ( 1 + $bonus_pct / 100 ), 2 );
			$coupon_code  = 'KL-CREDIT-' . $row['order_id'] . '-' . strtoupper( wp_generate_password( 4, false, false ) );

			$coupon = new WC_Coupon();
			$coupon->set_code( $coupon_code );
			$coupon->set_discount_type( 'fixed_cart' );
			$coupon->set_amount( $credit_total );
			$coupon->set_individual_use( true );
			$coupon->set_usage_limit( 1 );
			$coupon->set_email_restrictions( array( $row['customer_email'] ) );
			$coupon->save();

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->update(
				$table,
				array(
					'status'          => 'store_credit_issued',
					'resolution_type' => 'offer_store_credit',
				),
				array( 'id' => $return_id ),
				array( '%s', '%s' ),
				array( '%d' )
			);

			$order->add_order_note(
				sprintf(
					/* translators: 1: coupon code, 2: currency code, 3: formatted credit total */
					__( 'Kintlora issued store credit coupon %1$s (%2$s %3$s) to retain order revenue.', 'kintlora-for-woocommerce' ),
					$coupon_code,
					$order->get_currency(),
					number_format( $credit_total, 2 )
				)
			);

			$saved = (float) get_option( 'kintlora_retained_revenue_total', 0 );
			update_option( 'kintlora_retained_revenue_total', $saved + (float) $order->get_total() );

			wp_mail(
				$row['customer_email'],
				sprintf(
					/* translators: %d: WooCommerce order ID */
					__( 'Your Instant Store Credit for Order #%d', 'kintlora-for-woocommerce' ),
					(int) $row['order_id']
				),
				sprintf(
					/* translators: 1: coupon code, 2: currency code, 3: formatted credit total, 4: bonus percentage */
					__( "Hello,\n\nThank you for choosing store credit! Use code %1\$s at checkout for %2\$s %3\$s (includes your %4\$d%% bonus).\n\nThis code is single-use and linked to your email address.", 'kintlora-for-woocommerce' ),
					$coupon_code,
					$order->get_currency(),
					number_format( $credit_total, 2 ),
					(int) $bonus_pct
				)
			);
		} elseif ( 'approve' === $action ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->update( $table, array( 'status' => 'approved' ), array( 'id' => $return_id ), array( '%s' ), array( '%d' ) );
		} elseif ( 'reject' === $action ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->update( $table, array( 'status' => 'rejected' ), array( 'id' => $return_id ), array( '%s' ), array( '%d' ) );
		}

		wp_safe_redirect( admin_url( 'admin.php?page=kintlora-returns&updated=1' ) );
		exit;
	}

	private static function format_csv_row( array $fields ) {
		$escaped = array();
		foreach ( $fields as $value ) {
			$str       = (string) $value;
			$str       = str_replace( '"', '""', $str );
			$escaped[] = '"' . $str . '"';
		}
		return implode( ',', $escaped ) . "\r\n";
	}

	public static function handle_export_csv() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'kintlora-for-woocommerce' ) );
		}
		check_admin_referer( 'kintlora_export_csv' );

		global $wpdb;
		$table = $wpdb->prefix . 'kintlora_returns';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows  = $wpdb->get_results(
			$wpdb->prepare( 'SELECT id, order_id, customer_email, reason, status, resolution_type, created_at FROM %i ORDER BY created_at DESC', $table ),
			ARRAY_A
		);

		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=kintlora-returns-' . gmdate( 'Y-m-d' ) . '.csv' );

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo self::format_csv_row( array( 'ID', 'Order ID', 'Customer Email', 'Reason', 'Status', 'Resolution Type', 'Created At' ) );
		foreach ( $rows as $r ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo self::format_csv_row( $r );
		}
		exit;
	}

	public static function render_dashboard() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		global $wpdb;
		$table    = $wpdb->prefix . 'kintlora_returns';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows     = $wpdb->get_results(
			$wpdb->prepare( 'SELECT * FROM %i ORDER BY created_at DESC LIMIT %d', $table, 100 ),
			ARRAY_A
		);
		$retained = (float) get_option( 'kintlora_retained_revenue_total', 0 );
		$csv_url  = wp_nonce_url( admin_url( 'admin-post.php?action=kintlora_export_csv' ), 'kintlora_export_csv' );
		?>
		<div class="wrap">
			<h1 class="wp-heading-inline"><?php echo esc_html__( 'Kintlora Returns & Retention', 'kintlora-for-woocommerce' ); ?></h1>
			<a href="<?php echo esc_url( $csv_url ); ?>" class="page-title-action"><?php echo esc_html__( 'Export CSV (Free)', 'kintlora-for-woocommerce' ); ?></a>
			<hr class="wp-header-end">

			<div style="margin:16px 0;padding:16px 20px;background:#ffffff;border:1px solid #d1d5db;border-left:4px solid #0d9488;">
				<strong><?php echo esc_html__( 'Cash Flow Retained via Store Credit:', 'kintlora-for-woocommerce' ); ?></strong>
				<span style="font-size:18px;margin-left:8px;"><?php echo wp_kses_post( wc_price( $retained ) ); ?></span>
			</div>

			<table class="widefat fixed striped">
				<thead>
					<tr>
						<th style="width:64px;"><?php echo esc_html__( 'ID', 'kintlora-for-woocommerce' ); ?></th>
						<th style="width:84px;"><?php echo esc_html__( 'Order', 'kintlora-for-woocommerce' ); ?></th>
						<th><?php echo esc_html__( 'Customer', 'kintlora-for-woocommerce' ); ?></th>
						<th><?php echo esc_html__( 'Reason', 'kintlora-for-woocommerce' ); ?></th>
						<th style="width:150px;"><?php echo esc_html__( 'Status', 'kintlora-for-woocommerce' ); ?></th>
						<th style="width:290px;"><?php echo esc_html__( 'Actions', 'kintlora-for-woocommerce' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php if ( empty( $rows ) ) : ?>
						<tr><td colspan="6"><?php echo esc_html__( 'No return or EU withdrawal requests yet.', 'kintlora-for-woocommerce' ); ?></td></tr>
					<?php else : ?>
						<?php foreach ( $rows as $r ) : ?>
							<tr>
								<td>#<?php echo esc_html( $r['id'] ); ?></td>
								<td>#<?php echo esc_html( $r['order_id'] ); ?></td>
								<td><?php echo esc_html( $r['customer_email'] ); ?></td>
								<td><?php echo esc_html( $r['reason'] ); ?></td>
								<td><strong><?php echo esc_html( $r['status'] ); ?></strong></td>
								<td>
									<?php if ( 'pending' === $r['status'] ) : ?>
										<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline-flex;flex-wrap:wrap;gap:6px;">
											<?php wp_nonce_field( 'kintlora_return_action_' . (int) $r['id'] ); ?>
											<input type="hidden" name="action" value="kintlora_return_action">
											<input type="hidden" name="return_id" value="<?php echo esc_attr( $r['id'] ); ?>">
											<button type="submit" name="kl_action" value="issue_credit" class="button button-primary"><?php echo esc_html__( 'Issue 110% Credit', 'kintlora-for-woocommerce' ); ?></button>
											<button type="submit" name="kl_action" value="approve" class="button"><?php echo esc_html__( 'Approve', 'kintlora-for-woocommerce' ); ?></button>
											<button type="submit" name="kl_action" value="reject" class="button"><?php echo esc_html__( 'Reject', 'kintlora-for-woocommerce' ); ?></button>
										</form>
									<?php else : ?>
										<span><?php echo esc_html( $r['resolution_type'] ); ?></span>
									<?php endif; ?>
								</td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
				</tbody>
			</table>
		</div>
		<?php
	}
}
