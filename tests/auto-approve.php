<?php
// Run with wp eval-file tests/auto-approve.php on a WooCommerce test installation.
if ( 'cli' !== PHP_SAPI || ! defined( 'ABSPATH' ) ) {
	exit;
}

( static function () {
	global $wpdb;
	$table = $wpdb->prefix . 'kintlora_returns';
	$test_endpoint = 'https://' . wp_parse_url( home_url(), PHP_URL_HOST );
	$options = array( 'auto_approve_enabled' => 0, 'allow_instant_credit' => 1, 'max_auto_amount' => 50, 'credit_bonus_pct' => 10,
		'cloud_store_id' => '', 'cloud_secret' => 'fixture', 'cloud_endpoint' => $test_endpoint );
	foreach ( array_keys( $options ) as $key ) {
		add_filter( 'pre_option_kintlora_' . $key, static function () use ( &$options, $key ) { return $options[ $key ]; } );
	}
	add_filter( 'pre_wp_mail', '__return_true' );
	add_filter( 'pre_update_option_kintlora_retained_revenue_total', static function ( $new, $old ) { return $old; }, 10, 2 );
	$check = static function ( $ok, $message ) {
		if ( ! $ok ) {
			throw new RuntimeException( $message );
		}
	};
	$cloud_resolution = 'auto_approve_exchange';
	$cloud_amount = null;
	$signed_payload = array();
	add_filter( 'pre_http_request', static function ( $response, $args, $url ) use ( &$cloud_resolution, &$cloud_amount, &$signed_payload, $test_endpoint ) {
		if ( $test_endpoint . '/v1/agent/evaluate-return' !== $url ) {
			return new WP_Error( 'unexpected_test_http', 'No network calls in this fixture.' );
		}
		$signed_payload = json_decode( $args['body'], true );
		return array( 'response' => array( 'code' => 200 ), 'body' => wp_json_encode( array(
			'mode' => 'cloud', 'resolution_type' => $cloud_resolution, 'message' => 'Fixture decision.', 'evaluation_id' => 'fixture',
			'recommended_credit_amount' => $cloud_amount,
		) ) );
	}, 10, 3 );

	$order = wc_create_order();
	$return_ids = array();
	$coupons = array();
	try {
		$order->set_billing_email( 'auto-approve-fixture@example.test' );
		$item = new WC_Order_Item_Product();
		$item->set_name( 'Auto-Approve fixture' );
		$item->set_quantity( 1 );
		$item->set_total( 50 );
		$item->set_subtotal( 50 );
		$order->add_item( $item );
		$order->calculate_totals( false );
		$order->set_status( 'completed' );
		$order->save();
		$request = new WP_REST_Request( 'POST' );
		$request->set_param( 'order_id', $order->get_id() );
		$request->set_param( 'email', $order->get_billing_email() );
		$request->set_param( 'reason', 'wrong_size' );
		$submit = static function ( $expected_status, $expected_resolution, $expected_offer ) use ( $request, $order, $table, $wpdb, $check, &$return_ids ) {
			$wpdb->delete( $table, array( 'order_id' => $order->get_id() ) );
			$result = Kintlora_REST_API::submit_return( $request );
			$check( ! is_wp_error( $result ), is_wp_error( $result ) ? $result->get_error_message() : '' );
			$receipt = $result->get_data();
			$return_ids[] = $receipt['return_id'];
			$check( $expected_status === $receipt['status'] && $expected_resolution === $receipt['resolution_type'], 'Buyer received the expected decision.' );
			$check( $expected_offer === ! empty( $receipt['credit_offer'] ), 'Instant credit follows store policy.' );
			$saved = Kintlora_REST_API::lookup_order( $request )->get_data();
			$check( $expected_status === $saved['existing_return']['status'], 'Persist the same decision in the order lookup.' );
			return $receipt['credit_offer'];
		};
		$redeem = static function ( $offer ) use ( $order ) {
			$req = new WP_REST_Request( 'POST' );
			$req->set_param( 'return_id', $offer['return_id'] );
			$req->set_param( 'email', $order->get_billing_email() );
			$req->set_param( 'accept_token', $offer['accept_token'] );
			return Kintlora_REST_API::accept_instant_credit( $req );
		};

		$submit( 'pending', 'manual_review', false );
		$options['auto_approve_enabled'] = 1;
		$offer = $submit( 'approved', 'auto_approve_return', true );
		$options['auto_approve_enabled'] = 0;
		$check( 'credit_offer_unavailable' === $redeem( $offer )->get_error_code(), 'Turning off blocks an outstanding offer.' );
		$options['auto_approve_enabled'] = 1;
		$options['max_auto_amount'] = 49.99;
		$submit( 'pending', 'manual_review', false );
		$options['max_auto_amount'] = 50;
		$options['allow_instant_credit'] = 0;
		$submit( 'approved', 'auto_approve_return', false );
		$options['allow_instant_credit'] = 1;
		$order->update_status( 'on-hold' );
		$submit( 'pending', 'manual_review', false );
		$order->update_status( 'completed' );
		$offer = $submit( 'approved', 'auto_approve_return', true );
		$coupon = $redeem( $offer )->get_data();
		$coupons[] = new WC_Coupon( $coupon['coupon_code'] );
		$check( 55.0 === (float) $coupon['credit_amount'] && 'invalid_token' === $redeem( $offer )->get_error_code(), 'Issue the eligible coupon once.' );

		$options['cloud_store_id'] = 'test';
		$options['auto_approve_enabled'] = 0;
		$submit( 'pending', 'manual_review', false );
		$check( false === $signed_payload['auto_approve_allowed'], 'Send the shop decision to Cloud.' );
		$options['auto_approve_enabled'] = 1;
		$submit( 'approved', 'auto_approve_exchange', false );
		$cloud_resolution = 'manual_review';
		$submit( 'pending', 'manual_review', false );
		$cloud_resolution = 'offer_store_credit';
		$cloud_amount = 52.50;
		foreach ( array( false, true ) as $legacy_offer ) {
			$offer = $submit( 'pending', 'offer_store_credit', true );
			$check( 52.50 === $offer['credit_amount'] && 5.0 === $offer['bonus_pct'] && 2.50 === $offer['bonus_amount'], 'Quote the Cloud amount within the store bonus ceiling.' );
			if ( $legacy_offer ) {
				$key = 'kintlora_offer_' . $offer['return_id'];
				$record = get_transient( $key );
				unset( $record['credit_amount'], $record['bonus_amount'] );
				$record['bonus_pct'] = 10;
				set_transient( $key, $record, HOUR_IN_SECONDS );
			}
			$options['credit_bonus_pct'] = 0;
			$coupon = $redeem( $offer )->get_data();
			$wc_coupon = new WC_Coupon( $coupon['coupon_code'] );
			$coupons[] = $wc_coupon;
			$check( 52.50 === (float) $wc_coupon->get_amount() && 52.50 === $coupon['credit_amount'] && 5.0 === $coupon['bonus_pct'], 'Honor the exact original quote when redeemed.' );
			$metadata = json_decode( $wpdb->get_var( $wpdb->prepare( 'SELECT ai_recommendation FROM %i WHERE id=%d', $table, $offer['return_id'] ) ), true );
			$check( 52.50 === $metadata['credit_resolution']['credit_amount'], 'Record the same amount on the merchant receipt.' );
			$options['credit_bonus_pct'] = 10;
		}
		$cloud_amount = 60.0;
		$offer = $submit( 'pending', 'offer_store_credit', true );
		$check( 55.0 === $offer['credit_amount'] && 10 === $offer['bonus_pct'], 'Apply the lower local bonus.' );
		$cloud_amount = 49.99;
		$submit( 'pending', 'manual_review', false );
		$cloud_amount = null;
		$options['allow_instant_credit'] = 0;
		$submit( 'pending', 'manual_review', false );
		$check( true === $signed_payload['auto_approve_allowed'] && false === $signed_payload['instant_credit_allowed'], 'Send separate credit and exchange choices.' );
		$check( 0.0 === (float) $order->get_total_refunded(), 'An automatic approval never issues a cash refund.' );
		echo "Auto-Approve return, Cloud, coupon and cash-refund checks passed.\n";
	} finally {
		foreach ( $return_ids as $id ) {
			delete_transient( 'kintlora_offer_' . $id );
		}
		foreach ( $coupons as $coupon ) {
			$coupon->delete( true );
		}
		$wpdb->delete( $table, array( 'order_id' => $order->get_id() ) );
		$order->delete( true );
	}
} )();
