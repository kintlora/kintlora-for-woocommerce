<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WooCommerce Admin Returns & Store-Credit Retention Dashboard.
 * Includes free CSV export, one-click store credit coupon generation,
 * and optional native WooCommerce refund + automatic restock.
 */
class Kintlora_Returns_Dashboard {

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'add_menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_admin_assets' ) );
		add_action( 'admin_post_kintlora_return_action', array( __CLASS__, 'handle_return_action' ) );
		add_action( 'admin_post_kintlora_export_csv', array( __CLASS__, 'handle_export_csv' ) );
	}

	public static function enqueue_admin_assets( $hook ) {
		if ( 'woocommerce_page_kintlora-returns' !== $hook ) {
			return;
		}
		wp_enqueue_script(
			'kintlora-admin',
			KINTLORA_PLUGIN_URL . 'assets/js/kintlora-admin.js',
			array(),
			KINTLORA_VERSION,
			true
		);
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

	private static function set_admin_notice( $ok, $message ) {
		set_transient(
			'kintlora_dash_notice_' . get_current_user_id(),
			array(
				'ok'      => (bool) $ok,
				'message' => (string) $message,
			),
			60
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
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $table, $return_id ), ARRAY_A );

		if ( ! $row ) {
			wp_safe_redirect( admin_url( 'admin.php?page=kintlora-returns' ) );
			exit;
		}

		$order = wc_get_order( (int) $row['order_id'] );

		if ( 'issue_credit' === $action && $order ) {
			delete_transient( 'kintlora_offer_' . $return_id );
			$issued = Kintlora_Credit_Issuer::issue_coupon( $row, $order );
			self::set_admin_notice(
				true,
				sprintf(
					/* translators: 1: coupon code, 2: currency, 3: amount */
					__( 'Issued store credit coupon %1$s (%2$s %3$s) and emailed the customer.', 'kintlora-for-woocommerce' ),
					$issued['coupon_code'],
					$issued['currency'],
					number_format( (float) $issued['credit_total'], 2 )
				)
			);
		} elseif ( 'refund_restock' === $action && $order ) {
			delete_transient( 'kintlora_offer_' . $return_id );
			$res = Kintlora_Credit_Issuer::process_refund( $row, $order );
			self::set_admin_notice( ! empty( $res['ok'] ), $res['message'] ?? __( 'Refund request processed.', 'kintlora-for-woocommerce' ) );
		} elseif ( 'approve' === $action ) {
			delete_transient( 'kintlora_offer_' . $return_id );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->update( $table, array( 'status' => 'approved' ), array( 'id' => $return_id ), array( '%s' ), array( '%d' ) );
			Kintlora_Credit_Issuer::notify_customer_status( $row, 'approved' );
			self::set_admin_notice( true, __( 'Return request approved and customer notified. You can now click "Refund & Restock" once the returned package arrives.', 'kintlora-for-woocommerce' ) );
		} elseif ( 'reject' === $action ) {
			delete_transient( 'kintlora_offer_' . $return_id );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->update( $table, array( 'status' => 'rejected' ), array( 'id' => $return_id ), array( '%s' ), array( '%d' ) );
			Kintlora_Credit_Issuer::notify_customer_status( $row, 'rejected' );
			self::set_admin_notice( true, __( 'Return request rejected and customer notified.', 'kintlora-for-woocommerce' ) );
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
		$rows = $wpdb->get_results(
			$wpdb->prepare( 'SELECT id, order_id, customer_email, return_amount, reason, status, resolution_type, refund_id, created_at FROM %i ORDER BY created_at DESC', $table ),
			ARRAY_A
		);

		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=kintlora-returns-' . gmdate( 'Y-m-d' ) . '.csv' );

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo self::format_csv_row( array( 'ID', 'Order ID', 'Customer Email', 'Return Amount', 'Reason', 'Status', 'Resolution Type', 'WC Refund ID', 'Created At' ) );
		foreach ( $rows as $r ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo self::format_csv_row( $r );
		}
		exit;
	}

	private static function format_items_cell( array $row ) {
		if ( ! empty( $row['items_json'] ) ) {
			$items = json_decode( (string) $row['items_json'], true );
			if ( is_array( $items ) && ! empty( $items ) ) {
				$parts = array();
				foreach ( $items as $item ) {
					$name    = isset( $item['name'] ) ? (string) $item['name'] : '';
					$qty     = isset( $item['qty'] ) ? (int) $item['qty'] : 1;
					$parts[] = $name . ' × ' . $qty;
				}
				return implode( ', ', $parts );
			}
		}
		return __( 'Full order', 'kintlora-for-woocommerce' );
	}

	public static function render_dashboard() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		$notice = get_transient( 'kintlora_dash_notice_' . get_current_user_id() );
		if ( is_array( $notice ) ) {
			delete_transient( 'kintlora_dash_notice_' . get_current_user_id() );
		}

		global $wpdb;
		$table      = $wpdb->prefix . 'kintlora_returns';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows       = $wpdb->get_results(
			$wpdb->prepare( 'SELECT * FROM %i ORDER BY created_at DESC LIMIT %d', $table, 100 ),
			ARRAY_A
		);
		$retained   = (float) get_option( 'kintlora_retained_revenue_total', 0 );
		$bonus_pct  = (int) get_option( 'kintlora_credit_bonus_pct', 10 );
		$credit_pct = 100 + $bonus_pct;
		$restock_on = (bool) get_option( 'kintlora_refund_restock', 1 );
		$csv_url    = wp_nonce_url( admin_url( 'admin-post.php?action=kintlora_export_csv' ), 'kintlora_export_csv' );
		?>
		<div class="wrap">
			<h1 class="wp-heading-inline"><?php echo esc_html__( 'Kintlora Returns & Retention', 'kintlora-for-woocommerce' ); ?></h1>
			<a href="<?php echo esc_url( $csv_url ); ?>" class="page-title-action"><?php echo esc_html__( 'Export CSV (Free)', 'kintlora-for-woocommerce' ); ?></a>
			<hr class="wp-header-end">

			<?php if ( is_array( $notice ) && ! empty( $notice['message'] ) ) : ?>
				<div class="notice <?php echo ! empty( $notice['ok'] ) ? 'notice-success' : 'notice-error'; ?> is-dismissible">
					<p><?php echo esc_html( $notice['message'] ); ?></p>
				</div>
			<?php endif; ?>

			<div style="margin:16px 0;padding:16px 20px;background:#ffffff;border:1px solid #d1d5db;border-left:4px solid #0d9488;">
				<strong><?php echo esc_html__( 'Cash Flow Retained via Store Credit:', 'kintlora-for-woocommerce' ); ?></strong>
				<span style="font-size:18px;margin-left:8px;"><?php echo wp_kses_post( wc_price( $retained ) ); ?></span>
			</div>

			<table class="widefat fixed striped">
				<thead>
					<tr>
						<th style="width:52px;"><?php echo esc_html__( 'ID', 'kintlora-for-woocommerce' ); ?></th>
						<th style="width:82px;"><?php echo esc_html__( 'Order', 'kintlora-for-woocommerce' ); ?></th>
						<th><?php echo esc_html__( 'Customer', 'kintlora-for-woocommerce' ); ?></th>
						<th><?php echo esc_html__( 'Items & Value', 'kintlora-for-woocommerce' ); ?></th>
						<th style="width:130px;"><?php echo esc_html__( 'Reason', 'kintlora-for-woocommerce' ); ?></th>
						<th style="width:135px;"><?php echo esc_html__( 'Status', 'kintlora-for-woocommerce' ); ?></th>
						<th style="width:340px;"><?php echo esc_html__( 'Actions', 'kintlora-for-woocommerce' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php if ( empty( $rows ) ) : ?>
						<tr><td colspan="7"><?php echo esc_html__( 'No return or EU withdrawal requests yet.', 'kintlora-for-woocommerce' ); ?></td></tr>
					<?php else : ?>
						<?php foreach ( $rows as $r ) : ?>
							<?php
							$wc_order       = wc_get_order( (int) $r['order_id'] );
							$order_edit_url = $wc_order ? $wc_order->get_edit_order_url() : '';
							$amount_val     = isset( $r['return_amount'] ) && (float) $r['return_amount'] > 0
								? (float) $r['return_amount']
								: ( $wc_order ? (float) $wc_order->get_total() : 0.0 );
							$currency_code  = $wc_order ? $wc_order->get_currency() : get_woocommerce_currency();
							$confirm_refund = sprintf(
								/* translators: 1: order ID, 2: currency, 3: formatted amount, 4: restock detail */
								__( 'Create a native WooCommerce refund for Order #%1$d (%2$s %3$s)? %4$s', 'kintlora-for-woocommerce' ),
								(int) $r['order_id'],
								$currency_code,
								number_format( $amount_val, 2 ),
								$restock_on
									? __( 'Returned item quantities will also be restocked.', 'kintlora-for-woocommerce' )
									: __( 'Stock levels will not be changed.', 'kintlora-for-woocommerce' )
							);
							?>
							<tr>
								<td>#<?php echo esc_html( $r['id'] ); ?></td>
								<td>
									<?php if ( ! empty( $order_edit_url ) ) : ?>
										<a href="<?php echo esc_url( $order_edit_url ); ?>"><strong>#<?php echo esc_html( $r['order_id'] ); ?></strong></a>
									<?php else : ?>
										#<?php echo esc_html( $r['order_id'] ); ?>
									<?php endif; ?>
								</td>
								<td><?php echo esc_html( $r['customer_email'] ); ?></td>
								<td>
									<div><?php echo esc_html( self::format_items_cell( $r ) ); ?></div>
									<?php if ( isset( $r['return_amount'] ) && (float) $r['return_amount'] > 0 ) : ?>
										<small style="color:#4b5563;"><?php echo wp_kses_post( wc_price( (float) $r['return_amount'] ) ); ?></small>
									<?php endif; ?>
								</td>
								<td><?php echo esc_html( $r['reason'] ); ?></td>
								<td>
									<strong><?php echo esc_html( $r['status'] ); ?></strong>
									<?php if ( ! empty( $r['refund_id'] ) ) : ?>
										<div><small style="color:#047857;">WC Refund #<?php echo esc_html( $r['refund_id'] ); ?></small></div>
									<?php endif; ?>
								</td>
								<td>
									<?php if ( 'pending' === $r['status'] || 'approved' === $r['status'] ) : ?>
										<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline-flex;flex-wrap:wrap;gap:6px;">
											<?php wp_nonce_field( 'kintlora_return_action_' . (int) $r['id'] ); ?>
											<input type="hidden" name="action" value="kintlora_return_action">
											<input type="hidden" name="return_id" value="<?php echo esc_attr( $r['id'] ); ?>">
											<button type="submit" name="kl_action" value="issue_credit" class="button button-primary">
												<?php
												echo esc_html(
													sprintf(
														/* translators: %d: total credit percentage such as 110 */
														__( 'Issue %d%% Credit', 'kintlora-for-woocommerce' ),
														$credit_pct
													)
												);
												?>
											</button>
											<button
												type="submit"
												name="kl_action"
												value="refund_restock"
												class="button"
												data-kintlora-confirm="<?php echo esc_attr( $confirm_refund ); ?>"
											>
												<?php echo esc_html( $restock_on ? __( 'Refund & Restock', 'kintlora-for-woocommerce' ) : __( 'Refund Order', 'kintlora-for-woocommerce' ) ); ?>
											</button>
											<?php if ( 'pending' === $r['status'] ) : ?>
												<button type="submit" name="kl_action" value="approve" class="button"><?php echo esc_html__( 'Approve', 'kintlora-for-woocommerce' ); ?></button>
												<button type="submit" name="kl_action" value="reject" class="button"><?php echo esc_html__( 'Reject', 'kintlora-for-woocommerce' ); ?></button>
											<?php endif; ?>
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
