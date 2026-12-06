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
		add_action( 'admin_post_kintlora_cloud_dispute', array( __CLASS__, 'handle_cloud_dispute' ) );
		add_action( 'admin_post_kintlora_audit_receipt', array( __CLASS__, 'handle_audit_receipt' ) );
	}

	public static function enqueue_admin_assets( $hook ) {
		if ( 'woocommerce_page_kintlora-returns' !== $hook ) {
			return;
		}
		wp_enqueue_style(
			'kintlora-admin',
			KINTLORA_PLUGIN_URL . 'assets/css/kintlora-admin.css',
			array(),
			KINTLORA_VERSION
		);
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

	public static function handle_cloud_dispute() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'kintlora-for-woocommerce' ) );
		}
		$id = absint( $_POST['return_id'] ?? 0 );
		check_admin_referer( 'kintlora_cloud_dispute_' . $id );
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT ' . Kintlora_Installer::RETURN_COLUMNS . ' FROM %i WHERE id=%d', $wpdb->prefix . 'kintlora_returns', $id ), ARRAY_A );
		$order = $row ? wc_get_order( (int) $row['order_id'] ) : null;
		if ( ! $order ) {
			wp_die( esc_html__( 'Order not found.', 'kintlora-for-woocommerce' ) );
		}
		$meta = json_decode( (string) $row['ai_recommendation'], true ) ?: array();
		$tracks = Kintlora_Tracking::get_order_tracking( $order );
		$policy = Kintlora_Portal_Shortcode::get_wc_returns_policy_url();
		$policy_id = $policy ? url_to_postid( $policy ) : 0;
		$note = trim( (string) $row['customer_note'] );
		$merchant_note = sprintf( 'WooCommerce return #%d recorded %s. Reason: %s.', $id, $row['created_at'], $row['reason'] );
		$currency = $order->get_currency();
		if ( isset( $row['return_amount'] ) ) {
			$merchant_note .= sprintf( "\nReturn requested: %s %s.", $currency, $row['return_amount'] );
		}
		$items = json_decode( (string) $row['items_json'], true );
		foreach ( (array) $items as $item ) {
			if ( ! empty( $item['name'] ) && ! empty( $item['qty'] ) ) {
				$merchant_note .= sprintf( "\n%s × %d", $item['name'], $item['qty'] );
			}
		}
		$recorded_refund = $order->get_total_refunded();
		if ( $recorded_refund > 0 ) {
			$merchant_note .= sprintf( "\nTotal refunded on this WooCommerce order: %s %s.", $currency, $recorded_refund );
		}
		if ( ! empty( $meta['photo_verdict'] ) && ! empty( $meta['photo_observation'] ) ) {
			$merchant_note .= "\nPhoto assessment (" . $meta['photo_verdict'] . '): ' . $meta['photo_observation'];
		}
		$processor = sanitize_key( wp_unslash( $_POST['processor'] ?? 'stripe' ) );
		$payload = array(
			'order_id' => (string) $row['order_id'], 'order_date' => $order->get_date_created() ? $order->get_date_created()->date( 'Y-m-d' ) : '',
			'order_total' => (float) $order->get_total(), 'currency' => $order->get_currency(),
			'customer_name' => trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() ),
			'customer_email' => $row['customer_email'], 'processor' => $processor,
			'evaluation_id' => ( $meta['cloud_store_id'] ?? '' ) === (string) get_option( 'kintlora_cloud_store_id' ) ? ( $meta['evaluation_id'] ?? null ) : null,
			'return_policy_url' => $policy, 'return_window_days' => (int) get_option( 'kintlora_return_window_days', 30 ),
			'policy_snapshot' => $policy_id ? wp_html_excerpt( (string) get_post_field( 'post_content', $policy_id ), 1800, '…' ) : '',
			'shipping_carrier' => $tracks[0]['provider'] ?? '', 'tracking_number' => $tracks[0]['tracking_number'] ?? '',
			'return_status' => (string) $row['status'], 'eu_withdrawal_hash' => $meta['audit_hash'] ?? '',
			'store_credit_code' => $meta['credit_resolution']['coupon_code'] ?? '',
			'refund_amount' => $meta['refund_resolution']['net_refund'] ?? null,
			'customer_communication_summary' => wp_html_excerpt( trim( $note . "\n" . ( $meta['message'] ?? '' ) ), 2800, '…' ),
			'merchant_rebuttal_notes' => wp_html_excerpt( $merchant_note, 2900, '…' ),
			'dispute_reason' => 'eu_statutory_withdrawal' === $row['reason'] ? 'eu_withdrawal' : ( in_array( $row['reason'], array( 'damaged', 'wrong_size', 'wrong_item' ), true ) ? 'not_as_described' : 'credit_not_processed' ),
			'white_label' => true,
		);
		$result = Kintlora_Cloud_Bridge::post( '/v1/chargeback-packs', $payload );
		if ( ! is_wp_error( $result ) && ! empty( $result['pack']['id'] ) ) {
			// The dashboard destination is fixed and read access requires a Cloud merchant session.
			$allow_kintlora_host = static function ( $hosts ) {
				$hosts[] = 'kintlora.com';
				return $hosts;
			};
			add_filter( 'allowed_redirect_hosts', $allow_kintlora_host );
			wp_safe_redirect( 'https://kintlora.com/app/disputes/' . rawurlencode( $result['pack']['id'] ) );
			remove_filter( 'allowed_redirect_hosts', $allow_kintlora_host );
			exit;
		}
		self::set_admin_notice( false, is_wp_error( $result ) ? $result->get_error_message() : __( 'Evidence pack could not be created.', 'kintlora-for-woocommerce' ) );
		wp_safe_redirect( admin_url( 'admin.php?page=kintlora-returns' ) );
		exit;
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

		check_admin_referer( 'kintlora_return_action' );

		$return_id = isset( $_POST['return_id'] ) ? absint( wp_unslash( $_POST['return_id'] ) ) : 0;
		$action    = isset( $_POST['kintlora_action'] ) ? sanitize_key( wp_unslash( $_POST['kintlora_action'] ) ) : '';

		global $wpdb;
		$table = $wpdb->prefix . 'kintlora_returns';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT ' . Kintlora_Installer::RETURN_COLUMNS . ' FROM %i WHERE id = %d', $table, $return_id ), ARRAY_A );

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
			$str = (string) $value;
			if ( preg_match( '/^[=+\-@\t\r]/', $str ) ) {
				$str = "'" . $str;
			}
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

	private static function format_reason_label( $reason ) {
		$labels = array(
			'wrong_size'              => __( 'Wrong size / fit', 'kintlora-for-woocommerce' ),
			'damaged'                 => __( 'Arrived damaged', 'kintlora-for-woocommerce' ),
			'not_as_expected'         => __( 'Not as expected', 'kintlora-for-woocommerce' ),
			'late_delivery'           => __( 'Delayed / missing package', 'kintlora-for-woocommerce' ),
			'eu_statutory_withdrawal' => __( 'EU 2023/2673 Withdrawal', 'kintlora-for-woocommerce' ),
		);
		$key = (string) $reason;
		return isset( $labels[ $key ] ) ? $labels[ $key ] : ucfirst( str_replace( '_', ' ', $key ) );
	}

	/**
	 * Compute the EU Directive 2023/2673 / Art. 13 14-day refund reference clock for unresolved EU withdrawals.
	 * Uses the UTC declared_at timestamp stored in ai_recommendation JSON when available (falling back to created_at)
	 * to avoid server-local timezone drift.
	 *
	 * Note: Under EU Consumer Rights Directive Art. 13(3) / § 357 Abs. 4 BGB, merchants may legally withhold
	 * physical-goods refunds until returned goods or proof of return shipment is received.
	 *
	 * @param array $row Return database row.
	 * @return array|null
	 */
	public static function get_eu_sla_info( array $row ) {
		$is_eu = ( 'eu_statutory_withdrawal' === (string) ( $row['reason'] ?? '' ) || 'eu_withdrawal' === (string) ( $row['resolution_type'] ?? '' ) );
		if ( ! $is_eu ) {
			return null;
		}

		$status = (string) ( $row['status'] ?? '' );
		if ( 'pending' !== $status && 'approved' !== $status ) {
			return null;
		}

		$meta        = ! empty( $row['ai_recommendation'] ) ? json_decode( (string) $row['ai_recommendation'], true ) : array();
		$declared_ts = false;

		if ( is_array( $meta ) && ! empty( $meta['declared_at'] ) ) {
			$declared_ts = strtotime( (string) $meta['declared_at'] );
		}
		if ( false === $declared_ts && ! empty( $row['created_at'] ) ) {
			$raw_created = (string) $row['created_at'];
			$declared_ts = strtotime( $raw_created . ' UTC' );
			if ( false === $declared_ts ) {
				$declared_ts = strtotime( $raw_created );
			}
		}
		if ( false === $declared_ts ) {
			return null;
		}

		$deadline_ts = $declared_ts + ( 14 * DAY_IN_SECONDS );
		$seconds_rem = $deadline_ts - time();
		$days_rem    = (int) ceil( $seconds_rem / DAY_IN_SECONDS );

		if ( $seconds_rem < 0 ) {
			$days_past = max( 1, (int) floor( abs( $seconds_rem ) / DAY_IN_SECONDS ) );
			return array(
				'state'   => 'elapsed',
				'days'    => $days_past,
				'label'   => sprintf(
					/* translators: %d: number of days elapsed past 14-day reference window */
					__( 'EU 14d elapsed (+%dd · check return proof)', 'kintlora-for-woocommerce' ),
					$days_past
				),
				'tooltip' => __( '14 days have passed since withdrawal declaration. Under EU Art. 13(3) / § 357 Abs. 4 BGB, refunds for physical goods may be withheld until returned items or return-shipment proof is received.', 'kintlora-for-woocommerce' ),
				'bg'      => '#fef2f2',
				'border'  => '#fecaca',
				'color'   => '#991b1b',
			);
		}

		if ( $days_rem <= 3 ) {
			return array(
				'state'   => 'soon',
				'days'    => $seconds_rem < DAY_IN_SECONDS ? 0 : $days_rem,
				'label'   => $seconds_rem < DAY_IN_SECONDS
					? __( 'EU 14d clock: Due today', 'kintlora-for-woocommerce' )
					: sprintf(
						/* translators: %d: remaining days in 14-day EU refund window */
						__( 'EU 14d clock: Due in %dd', 'kintlora-for-woocommerce' ),
						$days_rem
					),
				'tooltip' => __( 'EU Directive 2023/2673 & Art. 13 reference refund deadline (for physical goods, may be withheld under Art. 13(3) until goods or return-shipment proof is received).', 'kintlora-for-woocommerce' ),
				'bg'      => '#fffbeb',
				'border'  => '#fde68a',
				'color'   => '#92400e',
			);
		}

		return array(
			'state'   => 'ok',
			'days'    => $days_rem,
			'label'   => sprintf(
				/* translators: %d: remaining days in 14-day EU refund window */
				__( 'EU 14d clock: %dd left', 'kintlora-for-woocommerce' ),
				$days_rem
			),
			'tooltip' => __( 'EU Directive 2023/2673 & Art. 13 reference refund deadline (for physical goods, may be withheld under Art. 13(3) until goods or return-shipment proof is received).', 'kintlora-for-woocommerce' ),
			'bg'      => '#ecfdf5',
			'border'  => '#a7f3d0',
			'color'   => '#065f46',
		);
	}

	/**
	 * Render a clean printable / Save-as-PDF durable-medium audit receipt for EU 2023/2673 (§ 356a BGB)
	 * withdrawals and standard return records (includes SHA-256 audit hash & WISMO shipment tracking).
	 */
	public static function handle_audit_receipt() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'kintlora-for-woocommerce' ) );
		}

		check_admin_referer( 'kintlora_audit_receipt' );

		$return_id = isset( $_GET['return_id'] ) ? absint( wp_unslash( $_GET['return_id'] ) ) : 0;

		global $wpdb;
		$table = $wpdb->prefix . 'kintlora_returns';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT ' . Kintlora_Installer::RETURN_COLUMNS . ' FROM %i WHERE id = %d LIMIT 1', $table, $return_id ), ARRAY_A );
		if ( ! $row ) {
			wp_die( esc_html__( 'Return or withdrawal record not found.', 'kintlora-for-woocommerce' ) );
		}

		$order         = wc_get_order( (int) $row['order_id'] );
		$site_name     = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$site_url      = home_url( '/' );
		$currency      = $order ? (string) $order->get_currency() : get_woocommerce_currency();
		$items         = ! empty( $row['items_json'] ) ? json_decode( (string) $row['items_json'], true ) : array();
		$meta          = ! empty( $row['ai_recommendation'] ) ? json_decode( (string) $row['ai_recommendation'], true ) : array();
		$is_eu         = ( 'eu_statutory_withdrawal' === (string) $row['reason'] || 'eu_withdrawal' === (string) $row['resolution_type'] );
		$customer_name = ( is_array( $meta ) && ! empty( $meta['customer_name'] ) )
			? (string) $meta['customer_name']
			: ( $order ? trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() ) : '' );
		$declared_at   = ( is_array( $meta ) && ! empty( $meta['declared_at'] ) )
			? (string) $meta['declared_at']
			: (string) $row['created_at'] . ' UTC';
		$audit_hash    = ( is_array( $meta ) && ! empty( $meta['audit_hash'] ) )
			? (string) $meta['audit_hash']
			: hash(
				'sha256',
				implode(
					'|',
					array(
						'KINTLORA',
						(int) $row['id'],
						(int) $row['order_id'],
						strtolower( (string) $row['customer_email'] ),
						(string) $row['created_at'],
						(string) ( $row['items_json'] ?? '' ),
					)
				)
			);
		$tracking_list = $order ? Kintlora_Tracking::get_order_tracking( $order ) : array();
		$generated_at  = gmdate( 'Y-m-d H:i:s \U\T\C' );

		wp_register_style(
			'kintlora-audit-print',
			KINTLORA_PLUGIN_URL . 'assets/css/kintlora-audit-print.css',
			array(),
			KINTLORA_VERSION
		);
		wp_register_script(
			'kintlora-admin-print',
			KINTLORA_PLUGIN_URL . 'assets/js/kintlora-admin.js',
			array(),
			KINTLORA_VERSION,
			true
		);

		header( 'Content-Type: text/html; charset=utf-8' );
		?>
		<!DOCTYPE html>
		<html <?php language_attributes(); ?>>
		<head>
			<meta charset="utf-8">
			<meta name="viewport" content="width=device-width, initial-scale=1">
			<title><?php echo esc_html( sprintf( '%s — %s #%d', $site_name, $is_eu ? __( 'EU Withdrawal Audit Receipt', 'kintlora-for-woocommerce' ) : __( 'Return Audit Receipt', 'kintlora-for-woocommerce' ), (int) $row['id'] ) ); ?></title>
			<?php wp_print_styles( 'kintlora-audit-print' ); ?>
		</head>
		<body>
			<div class="toolbar">
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=kintlora-returns' ) ); ?>" class="btn btn-sec">&larr; <?php echo esc_html__( 'Back to Returns', 'kintlora-for-woocommerce' ); ?></a>
				<button type="button" class="btn" data-kintlora-print="1"><?php echo esc_html__( 'Print / Save as PDF', 'kintlora-for-woocommerce' ); ?></button>
			</div>

			<div class="sheet">
				<div style="display:flex;justify-content:space-between;align-items:flex-start;gap:12px;">
					<div>
						<h1><?php echo esc_html( $is_eu ? __( 'Statutory EU Contract Withdrawal Receipt', 'kintlora-for-woocommerce' ) : __( 'Return & Resolution Audit Receipt', 'kintlora-for-woocommerce' ) ); ?></h1>
						<p class="sub"><?php echo esc_html( $site_name ); ?> &middot; <?php echo esc_html( $site_url ); ?></p>
					</div>
					<span class="badge"><?php echo esc_html( $is_eu ? 'EU Directive 2023/2673 · Art. 11a' : 'Kintlora Audit Record' ); ?></span>
				</div>

				<div class="grid">
					<div>
						<div class="kv-label"><?php echo esc_html__( 'Reference ID', 'kintlora-for-woocommerce' ); ?></div>
						<div class="kv-val">#<?php echo esc_html( (string) $row['id'] ); ?></div>
					</div>
					<div>
						<div class="kv-label"><?php echo esc_html__( 'WooCommerce Order', 'kintlora-for-woocommerce' ); ?></div>
						<div class="kv-val">#<?php echo esc_html( (string) $row['order_id'] ); ?><?php if ( $order && $order->get_date_created() ) : ?> (<?php echo esc_html( $order->get_date_created()->date_i18n( 'Y-m-d' ) ); ?>)<?php endif; ?></div>
					</div>
					<div>
						<div class="kv-label"><?php echo esc_html__( 'Customer', 'kintlora-for-woocommerce' ); ?></div>
						<div class="kv-val"><?php echo esc_html( '' !== $customer_name ? $customer_name . ' · ' . $row['customer_email'] : (string) $row['customer_email'] ); ?></div>
					</div>
					<div>
						<div class="kv-label"><?php echo esc_html__( 'Declared / Submitted At', 'kintlora-for-woocommerce' ); ?></div>
						<div class="kv-val"><?php echo esc_html( $declared_at ); ?></div>
					</div>
					<div>
						<div class="kv-label"><?php echo esc_html__( 'Reason / Classification', 'kintlora-for-woocommerce' ); ?></div>
						<div class="kv-val"><?php echo esc_html( self::format_reason_label( $row['reason'] ) ); ?></div>
					</div>
					<div>
						<div class="kv-label"><?php echo esc_html__( 'Current Status & Resolution', 'kintlora-for-woocommerce' ); ?></div>
						<div class="kv-val">
							<?php echo esc_html( (string) $row['status'] ); ?> (<?php echo esc_html( (string) $row['resolution_type'] ); ?>)
							<?php if ( ! empty( $row['refund_id'] ) ) : ?>
								&middot; WC Refund #<?php echo esc_html( (string) $row['refund_id'] ); ?>
							<?php endif; ?>
						</div>
					</div>
				</div>

				<table>
					<thead>
						<tr>
							<th><?php echo esc_html__( 'Item', 'kintlora-for-woocommerce' ); ?></th>
							<th style="width:90px;"><?php echo esc_html__( 'Quantity', 'kintlora-for-woocommerce' ); ?></th>
							<th style="width:140px;"><?php echo esc_html__( 'Estimated Value', 'kintlora-for-woocommerce' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php if ( is_array( $items ) && ! empty( $items ) ) : ?>
							<?php foreach ( $items as $it ) : ?>
								<tr>
									<td><?php echo esc_html( (string) ( $it['name'] ?? __( 'Order Item', 'kintlora-for-woocommerce' ) ) ); ?></td>
									<td><?php echo esc_html( (string) ( $it['qty'] ?? 1 ) ); ?></td>
									<td><?php echo esc_html( $currency . ' ' . number_format( (float) ( $it['amount'] ?? 0 ), 2 ) ); ?></td>
								</tr>
							<?php endforeach; ?>
						<?php else : ?>
							<tr>
								<td><?php echo esc_html__( 'Full order', 'kintlora-for-woocommerce' ); ?></td>
								<td>&mdash;</td>
								<td><?php echo esc_html( $currency . ' ' . number_format( (float) ( $row['return_amount'] ?? 0 ), 2 ) ); ?></td>
							</tr>
						<?php endif; ?>
					</tbody>
				</table>

				<?php
				$credit_res = ( is_array( $meta ) && isset( $meta['credit_resolution'] ) && is_array( $meta['credit_resolution'] ) )
					? $meta['credit_resolution']
					: null;
				$refund_res = ( is_array( $meta ) && isset( $meta['refund_resolution'] ) && is_array( $meta['refund_resolution'] ) )
					? $meta['refund_resolution']
					: null;
				?>

				<?php if ( $credit_res && ! empty( $credit_res['coupon_code'] ) ) : ?>
					<div style="margin-top:14px;padding:12px 14px;background:#f0fdfa;border:1px solid #99f6e4;border-radius:6px;font-size:13px;">
						<div class="kv-label" style="margin-bottom:6px;color:#0f766e;"><?php echo esc_html__( 'Store Credit Coupon Resolution', 'kintlora-for-woocommerce' ); ?></div>
						<div><strong><?php echo esc_html__( 'Coupon Code:', 'kintlora-for-woocommerce' ); ?></strong> <code><?php echo esc_html( (string) $credit_res['coupon_code'] ); ?></code></div>
						<div>
							<strong><?php echo esc_html__( 'Issued Credit Value:', 'kintlora-for-woocommerce' ); ?></strong>
							<?php echo esc_html( (string) ( $credit_res['currency'] ?? $currency ) . ' ' . number_format( (float) ( $credit_res['credit_amount'] ?? 0 ), 2 ) ); ?>
							<?php if ( ! empty( $credit_res['bonus_pct'] ) ) : ?>
								<?php
								$bonus_note = sprintf(
									/* translators: %s: bonus percentage */
									__( 'includes +%s%% retention bonus', 'kintlora-for-woocommerce' ),
									(string) $credit_res['bonus_pct']
								);
								?>
								(<?php echo esc_html( $bonus_note ); ?>)
							<?php endif; ?>
						</div>
						<?php if ( ! empty( $credit_res['issued_at'] ) ) : ?>
							<div><strong><?php echo esc_html__( 'Issued At:', 'kintlora-for-woocommerce' ); ?></strong> <?php echo esc_html( (string) $credit_res['issued_at'] ); ?></div>
						<?php endif; ?>
					</div>
				<?php endif; ?>

				<?php if ( $refund_res ) : ?>
					<?php
					$r_curr          = (string) ( $refund_res['currency'] ?? $currency );
					$r_shipping      = isset( $refund_res['shipping_refunded'] ) ? (float) $refund_res['shipping_refunded'] : 0.0;
					$r_items_sub     = isset( $refund_res['items_subtotal'] )
						? (float) $refund_res['items_subtotal']
						: ( isset( $refund_res['gross_amount'] ) ? max( 0.0, (float) $refund_res['gross_amount'] - $r_shipping ) : null );
					?>
					<div style="margin-top:14px;padding:12px 14px;background:#f8fafc;border:1px solid #cbd5e1;border-radius:6px;font-size:13px;">
						<div class="kv-label" style="margin-bottom:6px;"><?php echo esc_html__( 'WooCommerce Refund Settlement Breakdown', 'kintlora-for-woocommerce' ); ?></div>
						<div><strong><?php echo esc_html__( 'WooCommerce Refund ID:', 'kintlora-for-woocommerce' ); ?></strong> #<?php echo esc_html( (string) ( $refund_res['refund_id'] ?? $row['refund_id'] ) ); ?></div>
						<?php if ( null !== $r_items_sub ) : ?>
							<div><strong><?php echo esc_html__( 'Items Subtotal:', 'kintlora-for-woocommerce' ); ?></strong> <?php echo esc_html( $r_curr . ' ' . number_format( $r_items_sub, 2 ) ); ?></div>
						<?php endif; ?>
						<?php if ( $r_shipping > 0 ) : ?>
							<div><strong><?php echo esc_html__( 'EU Outbound Shipping Included:', 'kintlora-for-woocommerce' ); ?></strong> +<?php echo esc_html( $r_curr . ' ' . number_format( $r_shipping, 2 ) ); ?></div>
						<?php endif; ?>
						<?php if ( ! empty( $refund_res['restocking_fee'] ) && (float) $refund_res['restocking_fee'] > 0 ) : ?>
							<div><strong><?php echo esc_html__( 'Restocking Fee Deducted:', 'kintlora-for-woocommerce' ); ?></strong> -<?php echo esc_html( $r_curr . ' ' . number_format( (float) $refund_res['restocking_fee'], 2 ) ); ?></div>
						<?php endif; ?>
						<div><strong><?php echo esc_html__( 'Net Refund Processed:', 'kintlora-for-woocommerce' ); ?></strong> <?php echo esc_html( $r_curr . ' ' . number_format( (float) ( $refund_res['net_refund'] ?? 0 ), 2 ) ); ?></div>
						<div>
							<strong><?php echo esc_html__( 'Processing Details:', 'kintlora-for-woocommerce' ); ?></strong>
							<?php echo esc_html( ! empty( $refund_res['restocked'] ) ? __( 'Items restocked', 'kintlora-for-woocommerce' ) : __( 'Stock unchanged', 'kintlora-for-woocommerce' ) ); ?>
							&middot;
							<?php echo esc_html( ! empty( $refund_res['gateway_refunded'] ) ? __( 'Automatic payment-gateway refund', 'kintlora-for-woocommerce' ) : __( 'Manual WooCommerce refund record', 'kintlora-for-woocommerce' ) ); ?>
						</div>
						<?php if ( ! empty( $refund_res['refunded_at'] ) ) : ?>
							<div><strong><?php echo esc_html__( 'Processed At:', 'kintlora-for-woocommerce' ); ?></strong> <?php echo esc_html( (string) $refund_res['refunded_at'] ); ?></div>
						<?php endif; ?>
					</div>
				<?php endif; ?>

				<?php if ( ! empty( $tracking_list ) ) : ?>
					<div style="margin-top:14px;">
						<div class="kv-label" style="margin-bottom:6px;"><?php echo esc_html__( 'Shipment Tracking Evidence (WISMO)', 'kintlora-for-woocommerce' ); ?></div>
						<?php foreach ( $tracking_list as $tr ) : ?>
							<div style="font-size:13px;margin-bottom:4px;">
								<strong><?php echo esc_html( $tr['provider'] ); ?>:</strong>
								<code><?php echo esc_html( $tr['tracking_number'] ); ?></code>
								<?php if ( ! empty( $tr['date_shipped'] ) ) : ?>
									(<?php echo esc_html( $tr['date_shipped'] ); ?>)
								<?php endif; ?>
							</div>
						<?php endforeach; ?>
					</div>
				<?php endif; ?>

				<?php if ( ! empty( $row['customer_note'] ) ) : ?>
					<div style="margin-top:14px;font-size:13px;">
						<div class="kv-label"><?php echo esc_html__( 'Declaration / Customer Note', 'kintlora-for-woocommerce' ); ?></div>
						<div style="margin-top:4px;color:#374151;"><?php echo esc_html( (string) $row['customer_note'] ); ?></div>
					</div>
				<?php endif; ?>

				<div class="hash-box">
					<div style="font-family:inherit;font-weight:700;color:#334155;margin-bottom:4px;"><?php echo esc_html__( 'Tamper-Evident Verification Hash (SHA-256)', 'kintlora-for-woocommerce' ); ?></div>
					<?php echo esc_html( $audit_hash ); ?>
				</div>

				<div class="foot">
					<div>
						<?php
						echo esc_html(
							sprintf(
								/* translators: 1: UTC timestamp, 2: Kintlora version */
								__( 'Durable-medium audit record generated at %1$s by Kintlora for WooCommerce v%2$s.', 'kintlora-for-woocommerce' ),
								$generated_at,
								KINTLORA_VERSION
							)
						);
						?>
					</div>
					<div style="margin-top:4px;color:#64748b;">
						<?php echo esc_html__( 'For internal order-resolution and audit documentation only — this receipt is not a formal VAT invoice or statutory credit note.', 'kintlora-for-woocommerce' ); ?>
					</div>
				</div>
			</div>
			<?php wp_print_scripts( 'kintlora-admin-print' ); ?>
		</body>
		</html>
		<?php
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
		$photo_storage_ready = Kintlora_Installer::has_photo_storage();
		$photo_expiry = 'NULL';
		$photo_count = '0';
		if ( Kintlora_Installer::has_photo_gallery() || '0.2.6' === get_option( 'kintlora_db_version' ) ) {
			Kintlora_Return_Photos::delete_expired();
			$photo_expiry = 'CASE WHEN merchant_photo_expires_at > UTC_TIMESTAMP() THEN merchant_photo_expires_at END';
			$photo_count = '1';
		}
		if ( Kintlora_Installer::has_photo_gallery() ) {
			$photo_count = $wpdb->prepare(
				'CASE WHEN merchant_photo_expires_at IS NULL THEN 0 WHEN merchant_photo_group IS NULL THEN 1
				 ELSE (SELECT COUNT(*) FROM %i AS p WHERE p.gallery_id=r.merchant_photo_group AND p.expires_at > UTC_TIMESTAMP()) END',
				$wpdb->prefix . 'kintlora_return_photos'
			);
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows       = $wpdb->get_results(
			$wpdb->prepare( 'SELECT ' . Kintlora_Installer::RETURN_COLUMNS . ', ' . $photo_expiry . ' AS buyer_photo_until, ' . $photo_count . ' AS buyer_photo_count FROM %i AS r ORDER BY created_at DESC, id DESC LIMIT %d', $table, 100 ),
			ARRAY_A
		);

		// Lightweight return insights aggregation (zero extra tables or background cron tasks).
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$reason_stats = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT reason, COUNT(*) AS cnt, COALESCE(SUM(return_amount), 0) AS total_val FROM %i GROUP BY reason ORDER BY cnt DESC LIMIT %d',
				$table,
				6
			),
			ARRAY_A
		);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$recent_items_rows = $wpdb->get_results(
			$wpdb->prepare( 'SELECT items_json FROM %i WHERE items_json IS NOT NULL ORDER BY id DESC LIMIT %d', $table, 250 ),
			ARRAY_A
		);

		$total_requests = 0;
		if ( is_array( $reason_stats ) ) {
			foreach ( $reason_stats as $rs ) {
				$total_requests += (int) $rs['cnt'];
			}
		}

		$product_tally = array();
		if ( is_array( $recent_items_rows ) ) {
			foreach ( $recent_items_rows as $ir ) {
				$decoded = json_decode( (string) ( $ir['items_json'] ?? '' ), true );
				if ( ! is_array( $decoded ) ) {
					continue;
				}
				foreach ( $decoded as $it ) {
					$pname = isset( $it['name'] ) ? trim( (string) $it['name'] ) : '';
					if ( '' === $pname ) {
						continue;
					}
					if ( ! isset( $product_tally[ $pname ] ) ) {
						$product_tally[ $pname ] = array(
							'name'   => $pname,
							'qty'    => 0,
							'amount' => 0.0,
						);
					}
					$product_tally[ $pname ]['qty']    += max( 1, (int) ( $it['qty'] ?? 1 ) );
					$product_tally[ $pname ]['amount'] += (float) ( $it['amount'] ?? 0 );
				}
			}
		}
		uasort(
			$product_tally,
			function ( $a, $b ) {
				return $b['qty'] <=> $a['qty'];
			}
		);
		$top_products = array_slice( array_values( $product_tally ), 0, 5 );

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
			<?php if ( ! $photo_storage_ready ) : ?>
				<div class="notice notice-error"><p><?php esc_html_e( 'The database update for private buyer photos is incomplete. Check the store database permissions.', 'kintlora-for-woocommerce' ); ?></p></div>
			<?php endif; ?>

			<?php if ( is_array( $notice ) && ! empty( $notice['message'] ) ) : ?>
				<div class="notice <?php echo esc_attr( ! empty( $notice['ok'] ) ? 'notice-success' : 'notice-error' ); ?> is-dismissible">
					<p><?php echo esc_html( $notice['message'] ); ?></p>
				</div>
			<?php endif; ?>

			<div class="kintlora-retained-banner">
				<strong><?php echo esc_html__( 'Cash Flow Retained via Store Credit:', 'kintlora-for-woocommerce' ); ?></strong>
				<span style="font-size:18px;"><?php echo wp_kses_post( wc_price( $retained ) ); ?></span>
				<span style="color:#4b5563;font-size:12px;"><?php echo esc_html__( '(Plus saved non-refundable Stripe/PayPal processing fees)', 'kintlora-for-woocommerce' ); ?></span>
			</div>

			<?php if ( $total_requests > 0 ) : ?>
				<div class="kintlora-insights-grid">
					<div style="padding:14px 18px;background:#ffffff;border:1px solid #d1d5db;border-radius:4px;">
						<h3 style="margin:0 0 10px;font-size:14px;"><?php echo esc_html__( 'Return Insights — Top Reasons', 'kintlora-for-woocommerce' ); ?></h3>
						<ul style="margin:0;padding:0;list-style:none;">
							<?php foreach ( $reason_stats as $rs ) : ?>
								<?php $pct = $total_requests > 0 ? round( ( (int) $rs['cnt'] / $total_requests ) * 100 ) : 0; ?>
								<li style="display:flex;justify-content:space-between;gap:8px;padding:4px 0;border-bottom:1px solid #f3f4f6;font-size:13px;">
									<span><?php echo esc_html( self::format_reason_label( $rs['reason'] ) ); ?></span>
									<span><strong><?php echo esc_html( (string) (int) $rs['cnt'] ); ?></strong> (<?php echo esc_html( (string) $pct ); ?>%) &middot; <?php echo wp_kses_post( wc_price( (float) $rs['total_val'] ) ); ?></span>
								</li>
							<?php endforeach; ?>
						</ul>
					</div>
					<div style="padding:14px 18px;background:#ffffff;border:1px solid #d1d5db;border-radius:4px;">
						<h3 style="margin:0 0 10px;font-size:14px;"><?php echo esc_html__( 'Return Insights — Most Returned Items', 'kintlora-for-woocommerce' ); ?></h3>
						<?php if ( empty( $top_products ) ) : ?>
							<p style="margin:0;font-size:13px;color:#6b7280;"><?php echo esc_html__( 'Item-level breakdown will appear once itemized returns are recorded.', 'kintlora-for-woocommerce' ); ?></p>
						<?php else : ?>
							<ul style="margin:0;padding:0;list-style:none;">
								<?php foreach ( $top_products as $tp ) : ?>
									<li style="display:flex;justify-content:space-between;gap:8px;padding:4px 0;border-bottom:1px solid #f3f4f6;font-size:13px;">
										<span style="overflow:hidden;text-overflow:ellipsis;white-space:nowrap;max-width:65%;"><?php echo esc_html( $tp['name'] ); ?></span>
										<span><strong>&times;<?php echo esc_html( (string) (int) $tp['qty'] ); ?></strong> &middot; <?php echo wp_kses_post( wc_price( (float) $tp['amount'] ) ); ?></span>
									</li>
								<?php endforeach; ?>
							</ul>
						<?php endif; ?>
					</div>
				</div>
			<?php endif; ?>

			<div class="kintlora-returns-table-wrap">
			<table class="widefat striped kintlora-returns-table">
				<thead>
					<tr>
						<th class="kintlora-col-id"><?php echo esc_html__( 'ID', 'kintlora-for-woocommerce' ); ?></th>
						<th class="kintlora-col-order"><?php echo esc_html__( 'Order', 'kintlora-for-woocommerce' ); ?></th>
						<th class="kintlora-col-customer"><?php echo esc_html__( 'Customer', 'kintlora-for-woocommerce' ); ?></th>
						<th class="kintlora-col-items"><?php echo esc_html__( 'Items & Value', 'kintlora-for-woocommerce' ); ?></th>
						<th class="kintlora-col-reason"><?php echo esc_html__( 'Reason', 'kintlora-for-woocommerce' ); ?></th>
						<th class="kintlora-col-status"><?php echo esc_html__( 'Status', 'kintlora-for-woocommerce' ); ?></th>
						<th class="kintlora-col-actions"><?php echo esc_html__( 'Actions', 'kintlora-for-woocommerce' ); ?></th>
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
							$fee_preview    = Kintlora_Credit_Issuer::calculate_restocking_fee( $amount_val, (string) $r['reason'], (string) $r['resolution_type'] );
							$net_refund_val = $fee_preview['net_refund'];
							$currency_code  = $wc_order ? $wc_order->get_currency() : get_woocommerce_currency();
							$fee_note       = $fee_preview['fee'] > 0
								? sprintf(
									/* translators: 1: currency, 2: fee amount */
									__( ' (Includes %1$s %2$s restocking fee deduction.)', 'kintlora-for-woocommerce' ),
									$currency_code,
									number_format( $fee_preview['fee'], 2 )
								)
								: '';
							$confirm_refund = sprintf(
								/* translators: 1: order ID, 2: currency, 3: formatted amount, 4: restock detail */
								__( 'Create a native WooCommerce refund for Order #%1$d (%2$s %3$s)? %4$s', 'kintlora-for-woocommerce' ),
								(int) $r['order_id'],
								$currency_code,
								number_format( $net_refund_val, 2 ),
								$restock_on
									? __( 'Returned item quantities will also be restocked.', 'kintlora-for-woocommerce' )
									: __( 'Stock levels will not be changed.', 'kintlora-for-woocommerce' )
							) . $fee_note;
							$receipt_url = wp_nonce_url(
								admin_url( 'admin-post.php?action=kintlora_audit_receipt&return_id=' . (int) $r['id'] ),
								'kintlora_audit_receipt'
							);
							?>
							<tr id="kintlora-return-<?php echo esc_attr( $r['id'] ); ?>">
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
								<td>
									<?php echo esc_html( self::format_reason_label( $r['reason'] ) ); ?>
									<?php if ( ! empty( $r['buyer_photo_until'] ) && $r['buyer_photo_count'] > 0 ) : ?>
										<div style="display:flex;flex-wrap:wrap;gap:8px;margin:6px 0;">
										<?php for ( $position = 1; $position <= (int) $r['buyer_photo_count']; $position++ ) : ?>
										<?php
										$photo_url = add_query_arg( array(
											'action'    => 'kintlora_return_photo',
											'return_id' => (int) $r['id'],
											'photo'     => $position,
											'_wpnonce'  => wp_create_nonce( 'kintlora_return_photo_' . $r['id'] ),
										), admin_url( 'admin-post.php' ) );
										?>
										<a href="<?php echo esc_url( $photo_url ); ?>" target="_blank" rel="noopener" style="display:inline-flex;flex-direction:column;align-items:center;gap:3px;padding:4px;border:1px solid #d1d5db;border-radius:6px;background:#f9fafb;text-decoration:none;font-size:11px;">
											<img src="<?php echo esc_url( add_query_arg( 'preview', 1, $photo_url ) ); ?>" alt="" loading="lazy" decoding="async" style="display:block;width:96px;max-width:100%;height:72px;object-fit:contain;border-radius:3px;background:#ffffff;">
											<?php
											/* translators: %d: position of a photo in the buyer's gallery. */
											printf( esc_html__( 'View photo %d', 'kintlora-for-woocommerce' ), (int) $position );
											?>
										</a>
										<?php endfor; ?>
										</div>
										<small><?php
											/* translators: %s: photo expiry in the store's local date and time. */
											printf( esc_html__( 'Available until %s', 'kintlora-for-woocommerce' ), esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $r['buyer_photo_until'] . ' UTC' ) ) ) );
										?></small>
									<?php endif; ?>
								</td>
								<td>
									<?php
									$row_meta   = ! empty( $r['ai_recommendation'] ) ? json_decode( (string) $r['ai_recommendation'], true ) : array();
									$photo_verdict = is_string( $row_meta['photo_verdict'] ?? null ) ? $row_meta['photo_verdict'] : '';
									$photo_labels  = array(
										'visible_damage'    => __( 'Visible damage', 'kintlora-for-woocommerce' ),
										'no_visible_damage' => __( 'No visible damage', 'kintlora-for-woocommerce' ),
										'inconclusive'      => __( 'Inconclusive', 'kintlora-for-woocommerce' ),
									);
									$row_coupon = ( is_array( $row_meta ) && ! empty( $row_meta['credit_resolution']['coupon_code'] ) )
										? (string) $row_meta['credit_resolution']['coupon_code']
										: '';
									$eu_sla     = self::get_eu_sla_info( $r );
									?>
									<strong><?php echo esc_html( $r['status'] ); ?></strong>
									<?php if ( isset( $photo_labels[ $photo_verdict ] ) && is_string( $row_meta['photo_observation'] ?? null ) && '' !== $row_meta['photo_observation'] ) : ?>
										<details>
											<summary><?php esc_html_e( 'AI photo assessment', 'kintlora-for-woocommerce' ); ?></summary>
											<strong><?php echo esc_html( $photo_labels[ $photo_verdict ] ); ?></strong><br>
											<?php echo esc_html( $row_meta['photo_observation'] ); ?>
										</details>
									<?php endif; ?>
									<?php if ( ! empty( $r['refund_id'] ) ) : ?>
										<div><small style="color:#047857;">WC Refund #<?php echo esc_html( $r['refund_id'] ); ?></small></div>
									<?php endif; ?>
									<?php if ( '' !== $row_coupon ) : ?>
										<div><small style="color:#0f766e;"><code><?php echo esc_html( $row_coupon ); ?></code></small></div>
									<?php endif; ?>
									<?php if ( is_array( $eu_sla ) ) : ?>
										<div style="margin-top:4px;">
											<span
												title="<?php echo esc_attr( $eu_sla['tooltip'] ); ?>"
												style="display:inline-block;padding:2px 6px;border-radius:4px;font-size:11px;line-height:1.35;font-weight:600;background:<?php echo esc_attr( $eu_sla['bg'] ); ?>;border:1px solid <?php echo esc_attr( $eu_sla['border'] ); ?>;color:<?php echo esc_attr( $eu_sla['color'] ); ?>;"
											>
												<?php echo esc_html( $eu_sla['label'] ); ?>
											</span>
										</div>
									<?php endif; ?>
								</td>
								<td>
									<div style="display:flex;flex-wrap:wrap;gap:6px;align-items:center;">
									<?php if ( 'pending' === $r['status'] || 'approved' === $r['status'] ) : ?>
										<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline-flex;flex-wrap:wrap;gap:6px;">
											<?php wp_nonce_field( 'kintlora_return_action' ); ?>
											<input type="hidden" name="action" value="kintlora_return_action">
											<input type="hidden" name="return_id" value="<?php echo esc_attr( $r['id'] ); ?>">
											<button type="submit" name="kintlora_action" value="issue_credit" class="button button-primary">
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
												name="kintlora_action"
												value="refund_restock"
												class="button"
												data-kintlora-confirm="<?php echo esc_attr( $confirm_refund ); ?>"
											>
												<?php echo esc_html( $restock_on ? __( 'Refund & Restock', 'kintlora-for-woocommerce' ) : __( 'Refund Order', 'kintlora-for-woocommerce' ) ); ?>
											</button>
											<?php if ( 'pending' === $r['status'] ) : ?>
												<button type="submit" name="kintlora_action" value="approve" class="button"><?php echo esc_html__( 'Approve', 'kintlora-for-woocommerce' ); ?></button>
												<button type="submit" name="kintlora_action" value="reject" class="button"><?php echo esc_html__( 'Reject', 'kintlora-for-woocommerce' ); ?></button>
											<?php endif; ?>
										</form>
									<?php else : ?>
										<span><?php echo esc_html( $r['resolution_type'] ); ?></span>
									<?php endif; ?>
										<a href="<?php echo esc_url( $receipt_url ); ?>" target="_blank" rel="noopener noreferrer" class="button button-small"><?php echo esc_html__( 'Audit PDF', 'kintlora-for-woocommerce' ); ?></a>
										<?php if ( Kintlora_Cloud_Bridge::connected() ) : ?>
											<form class="kintlora-dispute-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" target="_blank" rel="noopener">
												<?php wp_nonce_field( 'kintlora_cloud_dispute_' . $r['id'] ); ?>
												<input type="hidden" name="action" value="kintlora_cloud_dispute"><input type="hidden" name="return_id" value="<?php echo esc_attr( $r['id'] ); ?>">
												<select aria-label="<?php esc_attr_e( 'Dispute processor', 'kintlora-for-woocommerce' ); ?>" name="processor"><option value="stripe">Stripe / WooPayments</option><option value="paypal">PayPal</option></select>
												<button class="button button-small"><?php esc_html_e( 'Sync Cloud dispute PDF', 'kintlora-for-woocommerce' ); ?></button>
											</form>
										<?php endif; ?>
									</div>
								</td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
				</tbody>
			</table>
			</div>
		</div>
		<?php
	}
}
