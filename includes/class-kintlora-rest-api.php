<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Kintlora_REST_API {

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
	}

	public static function register_routes() {
		register_rest_route(
			'kintlora/v1',
			'/returns',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'list_returns' ),
				'permission_callback' => function () {
					return current_user_can( 'manage_woocommerce' );
				},
			)
		);

		register_rest_route(
			'kintlora/v1',
			'/returns/submit',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'submit_return' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	public static function list_returns( WP_REST_Request $request ) {
		global $wpdb;
		$table = $wpdb->prefix . 'kintlora_returns';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows  = $wpdb->get_results(
			$wpdb->prepare( 'SELECT * FROM %i ORDER BY created_at DESC LIMIT %d', $table, 200 ),
			ARRAY_A
		);

		return rest_ensure_response( array( 'data' => $rows ) );
	}

	public static function submit_return( WP_REST_Request $request ) {
		$order_id = absint( $request->get_param( 'order_id' ) );
		$email    = sanitize_email( (string) $request->get_param( 'email' ) );
		$reason   = sanitize_text_field( (string) $request->get_param( 'reason' ) );
		$note     = sanitize_textarea_field( (string) $request->get_param( 'note' ) );

		if ( ! $order_id || empty( $email ) || empty( $reason ) ) {
			return new WP_Error( 'invalid_input', __( 'Order ID, email, and reason are required.', 'kintlora-for-woocommerce' ), array( 'status' => 400 ) );
		}

		$order = wc_get_order( $order_id );
		if ( ! $order || strtolower( (string) $order->get_billing_email() ) !== strtolower( $email ) ) {
			return new WP_Error( 'order_not_found', __( 'Order not found for this email address.', 'kintlora-for-woocommerce' ), array( 'status' => 404 ) );
		}

		$window_days = (int) get_option( 'kintlora_return_window_days', 30 );
		// Calculate return window from completion/delivery date first to avoid penalizing shipping transit days.
		$order_date  = $order->get_date_completed() ? $order->get_date_completed() : $order->get_date_created();
		$days_since  = $order_date ? (int) floor( ( time() - $order_date->getTimestamp() ) / DAY_IN_SECONDS ) : 0;

		if ( $days_since > $window_days ) {
			return new WP_Error( 'window_expired', __( 'This order is outside the return window.', 'kintlora-for-woocommerce' ), array( 'status' => 422 ) );
		}

		global $wpdb;
		$table = $wpdb->prefix . 'kintlora_returns';

		// Prevent duplicate active return requests for the same order.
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
				__( 'A return request for this order is already on file.', 'kintlora-for-woocommerce' ),
				array( 'status' => 409 )
			);
		}

		$eval = Kintlora_Cloud_Bridge::evaluate_return(
			array(
				'order_id'           => $order_id,
				'order_total'        => (float) $order->get_total(),
				'currency'           => $order->get_currency(),
				'days_since_order'   => $days_since,
				'return_window_days' => $window_days,
				'reason'             => $reason,
				'customer_note'      => $note,
			)
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$wpdb->insert(
			$table,
			array(
				'order_id'          => $order_id,
				'customer_email'    => $email,
				'reason'            => $reason,
				'customer_note'     => $note,
				'status'            => 'pending',
				'resolution_type'   => sanitize_text_field( $eval['resolution_type'] ?? 'manual_review' ),
				'ai_recommendation' => wp_json_encode( $eval ),
			),
			array( '%d', '%s', '%s', '%s', '%s', '%s', '%s' )
		);

		return rest_ensure_response(
			array(
				'return_id'       => (int) $wpdb->insert_id,
				'resolution_type' => $eval['resolution_type'] ?? 'manual_review',
				'message'         => $eval['message'] ?? __( 'Return request submitted successfully.', 'kintlora-for-woocommerce' ),
			)
		);
	}
}
