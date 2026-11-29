<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Shared helper for issuing store-credit coupons and sending merchant/customer notifications.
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
	 * Send a status update email to the customer when a merchant approves or rejects a return.
	 *
	 * @param array  $row    Return database row.
	 * @param string $status New status ('approved' or 'rejected').
	 */
	public static function notify_customer_status( array $row, $status ) {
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
