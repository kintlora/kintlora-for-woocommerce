<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WooCommerce Admin Returns & Store-Credit Retention Dashboard.
 * Includes free CSV export and one-click store credit coupon generation.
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
			delete_transient( 'kintlora_offer_' . $return_id );
			Kintlora_Credit_Issuer::issue_coupon( $row, $order );
		} elseif ( 'approve' === $action ) {
			delete_transient( 'kintlora_offer_' . $return_id );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->update( $table, array( 'status' => 'approved' ), array( 'id' => $return_id ), array( '%s' ), array( '%d' ) );
			Kintlora_Credit_Issuer::notify_customer_status( $row, 'approved' );
		} elseif ( 'reject' === $action ) {
			delete_transient( 'kintlora_offer_' . $return_id );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->update( $table, array( 'status' => 'rejected' ), array( 'id' => $return_id ), array( '%s' ), array( '%d' ) );
			Kintlora_Credit_Issuer::notify_customer_status( $row, 'rejected' );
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
			$wpdb->prepare( 'SELECT id, order_id, customer_email, return_amount, reason, status, resolution_type, created_at FROM %i ORDER BY created_at DESC', $table ),
			ARRAY_A
		);

		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=kintlora-returns-' . gmdate( 'Y-m-d' ) . '.csv' );

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo self::format_csv_row( array( 'ID', 'Order ID', 'Customer Email', 'Return Amount', 'Reason', 'Status', 'Resolution Type', 'Created At' ) );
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
		$csv_url    = wp_nonce_url( admin_url( 'admin-post.php?action=kintlora_export_csv' ), 'kintlora_export_csv' );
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
						<th style="width:54px;"><?php echo esc_html__( 'ID', 'kintlora-for-woocommerce' ); ?></th>
						<th style="width:74px;"><?php echo esc_html__( 'Order', 'kintlora-for-woocommerce' ); ?></th>
						<th><?php echo esc_html__( 'Customer', 'kintlora-for-woocommerce' ); ?></th>
						<th><?php echo esc_html__( 'Items & Value', 'kintlora-for-woocommerce' ); ?></th>
						<th style="width:140px;"><?php echo esc_html__( 'Reason', 'kintlora-for-woocommerce' ); ?></th>
						<th style="width:130px;"><?php echo esc_html__( 'Status', 'kintlora-for-woocommerce' ); ?></th>
						<th style="width:270px;"><?php echo esc_html__( 'Actions', 'kintlora-for-woocommerce' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php if ( empty( $rows ) ) : ?>
						<tr><td colspan="7"><?php echo esc_html__( 'No return or EU withdrawal requests yet.', 'kintlora-for-woocommerce' ); ?></td></tr>
					<?php else : ?>
						<?php foreach ( $rows as $r ) : ?>
							<tr>
								<td>#<?php echo esc_html( $r['id'] ); ?></td>
								<td>#<?php echo esc_html( $r['order_id'] ); ?></td>
								<td><?php echo esc_html( $r['customer_email'] ); ?></td>
								<td>
									<div><?php echo esc_html( self::format_items_cell( $r ) ); ?></div>
									<?php if ( isset( $r['return_amount'] ) && (float) $r['return_amount'] > 0 ) : ?>
										<small style="color:#4b5563;"><?php echo wp_kses_post( wc_price( (float) $r['return_amount'] ) ); ?></small>
									<?php endif; ?>
								</td>
								<td><?php echo esc_html( $r['reason'] ); ?></td>
								<td><strong><?php echo esc_html( $r['status'] ); ?></strong></td>
								<td>
									<?php if ( 'pending' === $r['status'] ) : ?>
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
