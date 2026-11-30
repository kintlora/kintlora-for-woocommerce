<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Shared helper for issuing store-credit coupons, processing optional native WooCommerce refunds
 * with automatic restock, and sending merchant/customer notifications.
 */
class Kintlora_Credit_Issuer {

	/**
	 * Issue a single-use, email-restricted WooCommerce store credit coupon for a return row.
	 *
	 * @param array      $row                Return database row.
	 * @param WC_Order   $order              WooCommerce order.
	 * @param float|null $override_bonus_pct Optional bonus percentage override.
	 * @return array
	 */
	public static function issue_coupon( array $row, WC_Order $order, $override_bonus_pct = null ) {
		$bonus_pct   = null !== $override_bonus_pct ? (float) $override_bonus_pct : (float) get_option( 'kintlora_credit_bonus_pct', 10 );
		$base_amount = isset( $row['return_amount'] ) && (float) $row['return_amount'] > 0
			? (float) $row['return_amount']
			: (float) $order->get_total();

		$credit_total = round( $base_amount * ( 1 + $bonus_pct / 100 ), 2 );
		$coupon_code  = 'KL-CREDIT-' . (int) $row['order_id'] . '-' . strtoupper( wp_generate_password( 4, false, false ) );

		$coupon = new WC_Coupon();
		$coupon->set_code( $coupon_code );
		$coupon->set_discount_type( 'fixed_cart' );
		$coupon->set_amount( $credit_total );
		$coupon->set_individual_use( true );
		$coupon->set_usage_limit( 1 );
		$coupon->set_email_restrictions( array( $row['customer_email'] ) );
		$coupon->save();

		global $wpdb;
		$table = $wpdb->prefix . 'kintlora_returns';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->update(
			$table,
			array(
				'status'          => 'store_credit_issued',
				'resolution_type' => 'offer_store_credit',
			),
			array( 'id' => (int) $row['id'] ),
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
		update_option( 'kintlora_retained_revenue_total', round( $saved + $base_amount, 2 ) );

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
				(int) round( $bonus_pct )
			)
		);

		return array(
			'coupon_code'  => $coupon_code,
			'credit_total' => $credit_total,
			'base_amount'  => $base_amount,
			'bonus_pct'    => (int) round( $bonus_pct ),
			'currency'     => $order->get_currency(),
		);
	}

	/**
	 * Create a native WooCommerce refund via wc_create_refund() with proportional line-item restock
	 * and optional payment-gateway refund.
	 *
	 * @param array    $row   Return database row.
	 * @param WC_Order $order WooCommerce order.
	 * @return array{ok:bool,message:string,refund_id?:int,amount?:float,restocked?:bool,gateway_refunded?:bool}
	 */
	public static function process_refund( array $row, WC_Order $order ) {
		if ( 'refunded' === (string) ( $row['status'] ?? '' ) || ! empty( $row['refund_id'] ) ) {
			return array(
				'ok'      => false,
				'message' => __( 'This return request has already been refunded.', 'kintlora-for-woocommerce' ),
			);
		}

		$remaining = round( (float) $order->get_remaining_refund_amount(), 2 );
		if ( $remaining <= 0 ) {
			return array(
				'ok'      => false,
				'message' => __( 'This WooCommerce order has no remaining refundable balance.', 'kintlora-for-woocommerce' ),
			);
		}

		$target_amount = isset( $row['return_amount'] ) && (float) $row['return_amount'] > 0
			? round( (float) $row['return_amount'], 2 )
			: $remaining;
		$refund_amount = min( $target_amount, $remaining );

		$restock_enabled = (bool) get_option( 'kintlora_refund_restock', 1 );
		$gateway_opt_in  = (bool) get_option( 'kintlora_refund_gateway', 0 );

		// Build exact WooCommerce line_items array from stored partial items so inventory restocks accurately.
		$line_items   = array();
		$order_items  = $order->get_items( 'line_item' );
		$stored_items = ! empty( $row['items_json'] ) ? json_decode( (string) $row['items_json'], true ) : array();
		$computed_sum = 0.0;

		if ( is_array( $stored_items ) && ! empty( $stored_items ) ) {
			foreach ( $stored_items as $sel ) {
				$item_id = isset( $sel['item_id'] ) ? absint( $sel['item_id'] ) : 0;
				$req_qty = isset( $sel['qty'] ) ? absint( $sel['qty'] ) : 0;
				if ( ! $item_id || $req_qty <= 0 || ! isset( $order_items[ $item_id ] ) ) {
					continue;
				}
				/** @var WC_Order_Item_Product $wc_item */
				$wc_item        = $order_items[ $item_id ];
				$orig_qty       = max( 1, (int) $wc_item->get_quantity() );
				$already_ref    = abs( (int) $order->get_qty_refunded_for_item( $item_id ) );
				$available_qty  = max( 0, $orig_qty - $already_ref );
				$refund_qty     = min( $req_qty, $available_qty );

				if ( $refund_qty <= 0 ) {
					continue;
				}

				$ratio         = $refund_qty / $orig_qty;
				$item_net      = round( (float) $wc_item->get_total() * $ratio, wc_get_price_decimals() );
				$raw_taxes     = $wc_item->get_taxes();
				$refund_taxes  = array();
				$item_tax_sum  = 0.0;

				if ( ! empty( $raw_taxes['total'] ) && is_array( $raw_taxes['total'] ) ) {
					foreach ( $raw_taxes['total'] as $tax_rate_id => $tax_amount ) {
						$t = round( (float) $tax_amount * $ratio, wc_get_price_decimals() );
						$refund_taxes[ $tax_rate_id ] = $t;
						$item_tax_sum                += $t;
					}
				}

				$computed_sum           += $item_net + $item_tax_sum;
				$line_items[ $item_id ]  = array(
					'qty'          => $refund_qty,
					'refund_total' => $item_net,
					'refund_tax'   => $refund_taxes,
				);
			}
		}

		if ( ! empty( $line_items ) && $computed_sum > 0 ) {
			$refund_amount = min( round( $computed_sum, 2 ), $remaining );
		}

		// Check if payment gateway supports API refunds when merchant opted into automatic gateway refund.
		$attempt_gateway_refund = false;
		if ( $gateway_opt_in && function_exists( 'WC' ) && WC()->payment_gateways() ) {
			$payment_method = $order->get_payment_method();
			$gateways       = WC()->payment_gateways()->payment_gateways();
			if ( ! empty( $payment_method ) && isset( $gateways[ $payment_method ] ) && $gateways[ $payment_method ]->supports( 'refunds' ) ) {
				$attempt_gateway_refund = true;
			}
		}

		$reason_text = sprintf(
			/* translators: 1: Kintlora return ID, 2: return reason */
			__( 'Kintlora Return #%1$d (%2$s)', 'kintlora-for-woocommerce' ),
			(int) $row['id'],
			sanitize_text_field( (string) ( $row['reason'] ?? 'return' ) )
		);

		$refund_args = array(
			'amount'         => $refund_amount,
			'reason'         => $reason_text,
			'order_id'       => $order->get_id(),
			'line_items'     => $line_items,
			'refund_payment' => $attempt_gateway_refund,
			'restock_items'  => $restock_enabled && ! empty( $line_items ),
		);

		$refund = wc_create_refund( $refund_args );
		if ( is_wp_error( $refund ) ) {
			return array(
				'ok'      => false,
				'message' => sprintf(
					/* translators: %s: WooCommerce refund error message */
					__( 'WooCommerce refund failed: %s', 'kintlora-for-woocommerce' ),
					$refund->get_error_message()
				),
			);
		}

		$refund_id = (int) $refund->get_id();

		global $wpdb;
		$table = $wpdb->prefix . 'kintlora_returns';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->update(
			$table,
			array(
				'status'          => 'refunded',
				'resolution_type' => $attempt_gateway_refund ? 'wc_gateway_refund' : 'wc_manual_refund',
				'refund_id'       => $refund_id,
			),
			array( 'id' => (int) $row['id'] ),
			array( '%s', '%s', '%d' ),
			array( '%d' )
		);

		$order->add_order_note(
			sprintf(
				/* translators: 1: refund ID, 2: currency, 3: amount, 4: restock detail, 5: gateway detail */
				__( 'Kintlora created WooCommerce Refund #%1$d (%2$s %3$s). %4$s %5$s', 'kintlora-for-woocommerce' ),
				$refund_id,
				$order->get_currency(),
				number_format( $refund_amount, 2 ),
				( $restock_enabled && ! empty( $line_items ) )
					? __( 'Returned items restocked.', 'kintlora-for-woocommerce' )
					: __( 'Stock unchanged.', 'kintlora-for-woocommerce' ),
				$attempt_gateway_refund
					? __( 'Gateway refund executed automatically.', 'kintlora-for-woocommerce' )
					: __( 'Recorded as manual refund (payout via gateway if applicable).', 'kintlora-for-woocommerce' )
			)
		);

		self::notify_customer_status( $row, 'refunded', $order->get_currency(), $refund_amount );

		return array(
			'ok'               => true,
			'refund_id'        => $refund_id,
			'amount'           => $refund_amount,
			'restocked'        => $restock_enabled && ! empty( $line_items ),
			'gateway_refunded' => $attempt_gateway_refund,
			'message'          => sprintf(
				/* translators: 1: refund ID, 2: currency, 3: amount, 4: restock note, 5: gateway note */
				__( 'Created WooCommerce Refund #%1$d (%2$s %3$s). %4$s %5$s', 'kintlora-for-woocommerce' ),
				$refund_id,
				$order->get_currency(),
				number_format( $refund_amount, 2 ),
				( $restock_enabled && ! empty( $line_items ) )
					? __( 'Items restocked.', 'kintlora-for-woocommerce' )
					: '',
				$attempt_gateway_refund
					? __( 'Payment gateway refunded automatically.', 'kintlora-for-woocommerce' )
					: __( 'Recorded as manual WooCommerce refund.', 'kintlora-for-woocommerce' )
			),
		);
	}

	/**
	 * Send an email alert to the merchant when a new return or EU withdrawal is submitted.
	 *
	 * @param WC_Order $order         WooCommerce order.
	 * @param int      $return_id     Inserted return row ID.
	 * @param string   $reason        Return reason key.
	 * @param float    $return_amount Calculated return value.
	 * @param string   $items_summary Human-readable list of returned items.
	 */
	public static function notify_merchant_new_return( WC_Order $order, $return_id, $reason, $return_amount, $items_summary = '' ) {
		$to = sanitize_email( (string) get_option( 'kintlora_notify_email', get_option( 'admin_email', '' ) ) );
		if ( empty( $to ) ) {
			return;
		}

		$site_name = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$dash_url  = admin_url( 'admin.php?page=kintlora-returns' );
		$subject   = sprintf(
			/* translators: 1: site name, 2: return ID, 3: order ID */
			__( '[%1$s] New Return Request #%2$d — Order #%3$d', 'kintlora-for-woocommerce' ),
			$site_name,
			(int) $return_id,
			(int) $order->get_id()
		);

		$items_line = ! empty( $items_summary ) ? $items_summary : __( 'Full order', 'kintlora-for-woocommerce' );
		$body       = sprintf(
			/* translators: 1: return ID, 2: order ID, 3: customer email, 4: reason, 5: items summary, 6: currency, 7: formatted amount, 8: admin dashboard URL */
			__( "A new return request has been submitted.\n\nRequest ID: #%1\$d\nOrder: #%2\$d\nCustomer: %3\$s\nReason: %4\$s\nItems: %5\$s\nReturn Value: %6\$s %7\$s\n\nReview and manage this request in WooCommerce:\n%8\$s", 'kintlora-for-woocommerce' ),
			(int) $return_id,
			(int) $order->get_id(),
			(string) $order->get_billing_email(),
			$reason,
			$items_line,
			$order->get_currency(),
			number_format( (float) $return_amount, 2 ),
			$dash_url
		);

		wp_mail( $to, $subject, $body );
	}

	/**
	 * Send a status update email to the customer when a merchant approves, refunds, or rejects a return.
	 *
	 * @param array  $row      Return database row.
	 * @param string $status   New status ('approved', 'rejected', or 'refunded').
	 * @param string $currency Optional currency code for refund notifications.
	 * @param float  $amount   Optional refund amount for refund notifications.
	 */
	public static function notify_customer_status( array $row, $status, $currency = '', $amount = 0.0 ) {
		$email = sanitize_email( (string) ( $row['customer_email'] ?? '' ) );
		if ( empty( $email ) ) {
			return;
		}

		$site_name = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$order_id  = (int) ( $row['order_id'] ?? 0 );

		if ( 'approved' === $status ) {
			$subject = sprintf(
				/* translators: 1: site name, 2: order ID */
				__( '[%1$s] Your Return Request for Order #%2$d Has Been Approved', 'kintlora-for-woocommerce' ),
				$site_name,
				$order_id
			);
			$body = sprintf(
				/* translators: 1: order ID, 2: site name */
				__( "Hello,\n\nGood news! Your return request for Order #%1\$d has been approved by our team.\n\nWe will follow up shortly with return instructions and refund confirmation.\n\nBest regards,\n%2\$s", 'kintlora-for-woocommerce' ),
				$order_id,
				$site_name
			);
		} elseif ( 'refunded' === $status ) {
			$subject = sprintf(
				/* translators: 1: site name, 2: order ID */
				__( '[%1$s] Your Refund for Order #%2$d Has Been Processed', 'kintlora-for-woocommerce' ),
				$site_name,
				$order_id
			);
			$body = sprintf(
				/* translators: 1: currency code, 2: formatted refund amount, 3: order ID, 4: site name */
				__( "Hello,\n\nYour refund of %1\$s %2\$s for Order #%3\$d has been processed in WooCommerce.\n\nDepending on your payment provider, funds typically appear on your original payment method within 3-10 business days.\n\nBest regards,\n%4\$s", 'kintlora-for-woocommerce' ),
				$currency ? $currency : 'USD',
				number_format( (float) $amount, 2 ),
				$order_id,
				$site_name
			);
		} elseif ( 'rejected' === $status ) {
			$subject = sprintf(
				/* translators: 1: site name, 2: order ID */
				__( '[%1$s] Update on Your Return Request for Order #%2$d', 'kintlora-for-woocommerce' ),
				$site_name,
				$order_id
			);
			$body = sprintf(
				/* translators: 1: order ID, 2: site name */
				__( "Hello,\n\nWe reviewed your return request for Order #%1\$d and were unable to approve it under our current return policy.\n\nIf you have questions or additional details to share, please reply to this email and our support team will be happy to help.\n\nBest regards,\n%2\$s", 'kintlora-for-woocommerce' ),
				$order_id,
				$site_name
			);
		} else {
			return;
		}

		wp_mail( $email, $subject, $body );
	}
}
