<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Kintlora_REST_API {

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
	}

	public static function register_routes() {
		register_rest_route( 'kintlora/v1', '/returns/photos', array(
			'methods' => WP_REST_Server::CREATABLE,
			'callback' => array( __CLASS__, 'upload_photo' ),
			'permission_callback' => array( 'Kintlora_Security', 'permission_check_photo_upload' ),
		) );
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

		// Intentionally public endpoint: initiates one-time email verification for guest shoppers,
		// discloses zero order data (returns a uniform generic response), mutates zero store records,
		// and enforces honeypot, optional Turnstile, per-IP rate limiting, and per-order email cooldowns.
		register_rest_route(
			'kintlora/v1',
			'/verification/send',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'send_verification_code' ),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			'kintlora/v1',
			'/orders/lookup',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'lookup_order' ),
				'permission_callback' => array( 'Kintlora_Security', 'permission_check_portal_lookup' ),
			)
		);

		register_rest_route(
			'kintlora/v1',
			'/returns/submit',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'submit_return' ),
				'permission_callback' => array( 'Kintlora_Security', 'permission_check_portal_submit' ),
			)
		);

		register_rest_route(
			'kintlora/v1',
			'/returns/accept-credit',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'accept_instant_credit' ),
				'permission_callback' => array( 'Kintlora_Security', 'permission_check_credit_offer' ),
			)
		);
	}

	/**
	 * Send a one-time 6-digit verification code to the order's actual billing email if matched.
	 * Always returns a uniform response so callers cannot enumerate valid order IDs or emails.
	 */
	public static function send_verification_code( WP_REST_Request $request ) {
		$guard = Kintlora_Security::guard_public_request( $request, 'verify_send', 8, 300, true );
		if ( is_wp_error( $guard ) ) {
			return $guard;
		}

		$order_id = absint( $request->get_param( 'order_id' ) );
		$email    = sanitize_email( (string) $request->get_param( 'email' ) );
		$scope    = Kintlora_Security::normalize_scope( (string) $request->get_param( 'scope' ) );

		if ( ! $order_id || empty( $email ) ) {
			return new WP_Error(
				'invalid_input',
				__( 'Order number and billing email are required.', 'kintlora-for-woocommerce' ),
				array( 'status' => 400 )
			);
		}

		$order = wc_get_order( $order_id );
		if ( $order instanceof WC_Order && strtolower( (string) $order->get_billing_email() ) === strtolower( $email ) ) {
			Kintlora_Security::send_order_verification_code( $order, $scope );
		}

		return rest_ensure_response(
			array(
				'sent'    => true,
				'message' => __( 'If a matching order was found for that email address, a 6-digit verification code has been sent to your billing email. Please enter it below to continue.', 'kintlora-for-woocommerce' ),
			)
		);
	}

	public static function list_returns( WP_REST_Request $request ) {
		global $wpdb;
		$table = $wpdb->prefix . 'kintlora_returns';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows  = $wpdb->get_results(
			$wpdb->prepare( 'SELECT ' . Kintlora_Installer::RETURN_COLUMNS . ' FROM %i ORDER BY created_at DESC LIMIT %d', $table, 200 ),
			ARRAY_A
		);

		return rest_ensure_response( array( 'data' => $rows ) );
	}

	/**
	 * Step 1: Return WISMO order status, shipment tracking, existing return status,
	 * and selectable line items after cryptographic ownership verification in permission_callback.
	 */
	public static function lookup_order( WP_REST_Request $request ) {
		$order_id = absint( $request->get_param( 'order_id' ) );
		$email    = sanitize_email( (string) $request->get_param( 'email' ) );

		if ( ! $order_id || empty( $email ) ) {
			return new WP_Error( 'invalid_input', __( 'Order number and billing email are required.', 'kintlora-for-woocommerce' ), array( 'status' => 400 ) );
		}

		$order = wc_get_order( $order_id );
		if ( ! $order || strtolower( (string) $order->get_billing_email() ) !== strtolower( $email ) ) {
			return new WP_Error( 'order_not_found', __( 'Order not found for this email address.', 'kintlora-for-woocommerce' ), array( 'status' => 404 ) );
		}

		$window_days  = (int) get_option( 'kintlora_return_window_days', 30 );
		$order_date   = $order->get_date_completed() ? $order->get_date_completed() : $order->get_date_created();
		$days_since   = $order_date ? (int) floor( ( time() - $order_date->getTimestamp() ) / DAY_IN_SECONDS ) : 0;
		$created_date = $order->get_date_created() ? $order->get_date_created()->date_i18n( 'Y-m-d' ) : '';

		$order_status       = (string) $order->get_status();
		$order_status_label = function_exists( 'wc_get_order_status_name' ) ? wc_get_order_status_name( $order_status ) : ucfirst( $order_status );

		$ship_parts = array_filter(
			array(
				$order->get_shipping_city() ? $order->get_shipping_city() : $order->get_billing_city(),
				$order->get_shipping_country() ? $order->get_shipping_country() : $order->get_billing_country(),
			)
		);
		$shipping_destination = implode( ', ', $ship_parts );
		$tracking_items       = Kintlora_Tracking::get_order_tracking( $order );

		global $wpdb;
		$table = $wpdb->prefix . 'kintlora_returns';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$existing_row = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT id, status, resolution_type, return_amount, refund_id, created_at FROM %i WHERE order_id = %d ORDER BY id DESC LIMIT 1',
				$table,
				$order_id
			),
			ARRAY_A
		);

		$existing_return = null;
		$has_active_ret  = false;
		if ( is_array( $existing_row ) && ! empty( $existing_row['id'] ) ) {
			$existing_status = (string) $existing_row['status'];
			$status_labels   = array(
				'pending'             => __( 'Pending Review', 'kintlora-for-woocommerce' ),
				'approved'            => __( 'Approved', 'kintlora-for-woocommerce' ),
				'store_credit_issued' => __( 'Store Credit Issued', 'kintlora-for-woocommerce' ),
				'refunded'            => __( 'Refunded', 'kintlora-for-woocommerce' ),
				'rejected'            => __( 'Declined', 'kintlora-for-woocommerce' ),
			);
			$existing_return = array(
				'id'              => (int) $existing_row['id'],
				'status'          => $existing_status,
				'status_label'    => $status_labels[ $existing_status ] ?? ucfirst( str_replace( '_', ' ', $existing_status ) ),
				'resolution_type' => (string) $existing_row['resolution_type'],
				'return_amount'   => null !== $existing_row['return_amount'] ? round( (float) $existing_row['return_amount'], 2 ) : null,
				'refund_id'       => ! empty( $existing_row['refund_id'] ) ? (int) $existing_row['refund_id'] : null,
				'created_at'      => (string) $existing_row['created_at'],
			);
			$has_active_ret  = in_array( $existing_status, array( 'pending', 'approved', 'store_credit_issued', 'refunded' ), true );
		}

		$items = array();
		foreach ( $order->get_items( 'line_item' ) as $item_id => $item ) {
			$orig_qty      = max( 1, (int) $item->get_quantity() );
			$refunded_qty  = abs( (int) $order->get_qty_refunded_for_item( $item_id ) );
			$available_qty = max( 0, $orig_qty - $refunded_qty );
			$line_total    = round( (float) $item->get_total() + (float) $item->get_total_tax(), 2 );
			$unit_total    = round( $line_total / $orig_qty, 2 );

			if ( $available_qty > 0 ) {
				$items[] = array(
					'item_id'    => (int) $item_id,
					'name'       => $item->get_name(),
					'quantity'   => $available_qty,
					'line_total' => round( $unit_total * $available_qty, 2 ),
					'unit_total' => $unit_total,
				);
			}
		}

		$can_request_return       = true;
		$return_ineligible_reason = '';

		if ( $has_active_ret ) {
			$can_request_return       = false;
			$return_ineligible_reason = __( 'A return or refund request for this order is already on file above.', 'kintlora-for-woocommerce' );
		} elseif ( in_array( $order_status, array( 'refunded', 'cancelled', 'failed' ), true ) || empty( $items ) ) {
			$can_request_return       = false;
			$return_ineligible_reason = __( 'This order has no remaining returnable items.', 'kintlora-for-woocommerce' );
		} elseif ( $days_since > $window_days ) {
			$can_request_return       = false;
			$return_ineligible_reason = sprintf(
				/* translators: %d: number of days in return window */
				__( 'This order is outside the %d-day return window.', 'kintlora-for-woocommerce' ),
				$window_days
			);
		}

		return rest_ensure_response(
			array(
				'order_id'                 => $order_id,
				'order_status'             => $order_status,
				'order_status_label'       => $order_status_label,
				'order_date'               => $created_date,
				'shipping_destination'     => $shipping_destination,
				'tracking_items'           => $tracking_items,
				'existing_return'          => $existing_return,
				'can_request_return'       => $can_request_return,
				'photo_available'          => $can_request_return && Kintlora_Cloud_Bridge::photo_available(),
				'merchant_photo_available' => $can_request_return && Kintlora_Installer::has_photo_storage(),
				'photo_upload_limit'       => Kintlora_Return_Photos::upload_limit(),
				'photo_upload_help'        => Kintlora_Return_Photos::upload_help(),
				'return_ineligible_reason' => $return_ineligible_reason,
				'currency'                 => $order->get_currency(),
				'order_total'              => round( (float) $order->get_total(), 2 ),
				'days_since'               => $days_since,
				'return_window_days'       => $window_days,
				'credit_bonus_pct'         => (int) get_option( 'kintlora_credit_bonus_pct', 10 ),
				'auto_approve_enabled'     => Kintlora_Return_Policy::auto_approve_enabled(),
				'allow_instant_credit'     => Kintlora_Return_Policy::instant_credit_enabled(),
				'max_auto_amount'          => (float) get_option( 'kintlora_max_auto_amount', 50 ),
				'restocking_fee_type'      => sanitize_key( (string) get_option( 'kintlora_restocking_fee_type', 'none' ) ),
				'restocking_fee_value'     => max( 0.0, (float) get_option( 'kintlora_restocking_fee_value', 0 ) ),
				'items'                    => $items,
				'access_token'             => Kintlora_Security::get_issued_session_token( $request ),
			)
		);
	}

	/**
	 * Step 2: Submit a full or item-level return request, run guardrails / cloud evaluation, and optionally offer instant credit.
	 */
	public static function submit_return( WP_REST_Request $request ) {
		return self::with_order_lock( $request, array( __CLASS__, 'record_return' ) );
	}

	public static function upload_photo( WP_REST_Request $request ) {
		return self::with_order_lock( $request, array( 'Kintlora_Return_Photos', 'stage_upload' ) );
	}

	private static function with_order_lock( WP_REST_Request $request, $callback ) {
		global $wpdb;
		$order_id = absint( $request->get_param( 'order_id' ) );
		$lock = 'kl_return_' . substr( hash( 'sha256', DB_NAME . ':' . $wpdb->prefix . ':' . $order_id ), 0, 48 );
		$acquired = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 0)', $lock ) );
		if ( null === $acquired ) {
			return new WP_Error( 'return_unavailable', __( 'Your return could not be saved. Please retry.', 'kintlora-for-woocommerce' ), array( 'status' => 503 ) );
		}
		if ( '1' !== (string) $acquired ) {
			return new WP_Error( 'return_busy', __( 'This return is being processed. Please retry shortly.', 'kintlora-for-woocommerce' ), array( 'status' => 409 ) );
		}
		try {
			return call_user_func( $callback, $request );
		} finally {
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
		}
	}

	private static function record_return( WP_REST_Request $request ) {
		$order_id      = absint( $request->get_param( 'order_id' ) );
		$email         = sanitize_email( (string) $request->get_param( 'email' ) );
		$reason        = sanitize_text_field( (string) $request->get_param( 'reason' ) );
		$note          = sanitize_textarea_field( (string) $request->get_param( 'note' ) );
		$raw_items     = $request->get_param( 'items' );

		if ( ! $order_id || empty( $email ) || empty( $reason ) ) {
			return new WP_Error( 'invalid_input', __( 'Order ID, email, and reason are required.', 'kintlora-for-woocommerce' ), array( 'status' => 400 ) );
		}

		$order = wc_get_order( $order_id );
		if ( ! $order || strtolower( (string) $order->get_billing_email() ) !== strtolower( $email ) ) {
			return new WP_Error( 'order_not_found', __( 'Order not found for this email address.', 'kintlora-for-woocommerce' ), array( 'status' => 404 ) );
		}

		if ( in_array( (string) $order->get_status(), array( 'refunded', 'cancelled', 'failed' ), true ) ) {
			return new WP_Error( 'order_ineligible', __( 'This order is not eligible for a new return request.', 'kintlora-for-woocommerce' ), array( 'status' => 422 ) );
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
				"SELECT id FROM %i WHERE order_id = %d AND status IN ('pending', 'approved', 'store_credit_issued', 'refunded') LIMIT 1",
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

		// Calculate return amount server-side from selected order items (never trusting client prices).
		$selected_items = array();
		$return_amount  = 0.0;
		$order_items    = $order->get_items( 'line_item' );

		if ( is_array( $raw_items ) && ! empty( $raw_items ) ) {
			foreach ( $raw_items as $sel ) {
				if ( ! is_array( $sel ) ) {
					continue;
				}
				$item_id = isset( $sel['item_id'] ) ? absint( $sel['item_id'] ) : 0;
				$req_qty = isset( $sel['qty'] ) ? absint( $sel['qty'] ) : 0;
				if ( ! $item_id || $req_qty <= 0 || ! isset( $order_items[ $item_id ] ) ) {
					continue;
				}
				$wc_item       = $order_items[ $item_id ];
				$max_qty       = max( 1, (int) $wc_item->get_quantity() );
				$refunded_qty  = abs( (int) $order->get_qty_refunded_for_item( $item_id ) );
				$available_qty = max( 0, $max_qty - $refunded_qty );
				if ( $available_qty <= 0 ) {
					continue;
				}
				$clamped_qty = min( $req_qty, $available_qty );
				$line_total  = (float) $wc_item->get_total() + (float) $wc_item->get_total_tax();
				$item_amount = round( ( $line_total / $max_qty ) * $clamped_qty, 2 );

				$return_amount    += $item_amount;
				$selected_items[]  = array(
					'item_id' => $item_id,
					'name'    => $wc_item->get_name(),
					'qty'     => $clamped_qty,
					'amount'  => $item_amount,
				);
			}

			if ( empty( $selected_items ) ) {
				return new WP_Error( 'no_items_selected', __( 'Please select at least one item to return.', 'kintlora-for-woocommerce' ), array( 'status' => 400 ) );
			}
			$return_amount = round( $return_amount, 2 );
		} else {
			foreach ( $order_items as $item_id => $wc_item ) {
				$max_qty       = max( 1, (int) $wc_item->get_quantity() );
				$refunded_qty  = abs( (int) $order->get_qty_refunded_for_item( $item_id ) );
				$available_qty = max( 0, $max_qty - $refunded_qty );
				if ( $available_qty <= 0 ) {
					continue;
				}
				$line_total  = (float) $wc_item->get_total() + (float) $wc_item->get_total_tax();
				$item_amount = round( ( $line_total / $max_qty ) * $available_qty, 2 );

				$return_amount    += $item_amount;
				$selected_items[]  = array(
					'item_id' => (int) $item_id,
					'name'    => $wc_item->get_name(),
					'qty'     => $available_qty,
					'amount'  => $item_amount,
				);
			}
			if ( empty( $selected_items ) ) {
				return new WP_Error( 'no_items_selected', __( 'This order has no remaining returnable items.', 'kintlora-for-woocommerce' ), array( 'status' => 422 ) );
			}
			$return_amount = round( $return_amount, 2 );
		}

		$payload = array(
			'order_id' => $order_id, 'order_total' => $return_amount, 'original_order_total' => (float) $order->get_total(),
			'currency' => $order->get_currency(), 'days_since_order' => $days_since, 'return_window_days' => $window_days,
			'reason' => $reason, 'customer_note' => $note,
			'locale' => substr( sanitize_text_field( (string) ( $request->get_param( 'locale' ) ?: get_locale() ) ), 0, 40 ),
		);
		$photos = Kintlora_Return_Photos::for_return( $request, $order_id );
		if ( is_wp_error( $photos ) ) {
			return $photos;
		}
		if ( $photos['cloud'] ) {
			$payload['damage_photo'] = 1 === count( $photos['cloud'] ) ? $photos['cloud'][0] : $photos['cloud'];
		}
		// Only the verified order, stored shop settings and validated evidence determine eligibility.
		$has_photos = ! empty( $photos['group'] ) || ! empty( $photos['merchant'] ) || ! empty( $photos['cloud'] );
		$payload['auto_approve_allowed'] = ! $has_photos && Kintlora_Return_Policy::can_auto_approve( $order, $return_amount );
		$payload['instant_credit_allowed'] = $payload['auto_approve_allowed'] && Kintlora_Return_Policy::instant_credit_enabled();
		$identity = $payload;
		if ( count( $photos['cloud'] ) > 1 ) {
			// Fingerprint a gallery without allocating another request-sized JSON string.
			$identity['damage_photo'] = array_map( static function ( $photo ) {
				return array( 'mime' => $photo['mime'], 'sha256' => hash( 'sha256', $photo['data'] ) );
			}, $photos['cloud'] );
		}
		$payload['request_id'] = hash( 'sha256', wp_json_encode( array( $identity, $selected_items ) ) );
		$eval = ! empty( $photos['manual'] )
			? array( 'mode' => 'photo_manual', 'billed' => false, 'resolution_type' => 'manual_review', 'message' => __( 'Your original photos were sent to the store for manual review. An AI review copy could not be prepared.', 'kintlora-for-woocommerce' ) )
			: Kintlora_Cloud_Bridge::evaluate_return( $payload );
		if ( is_wp_error( $eval ) ) {
			if ( ! empty( $photos['group'] ) ) {
				Kintlora_Return_Photos::discard_group( $photos['group'] );
			}
			return $eval;
		}

		if ( ! empty( $eval['evaluation_id'] ) ) {
			$eval['cloud_store_id'] = (string) get_option( 'kintlora_cloud_store_id' );
		}

		$resolution_type = sanitize_text_field( (string) ( $eval['resolution_type'] ?? 'manual_review' ) );
		$quote = null;
		if ( $payload['instant_credit_allowed'] && in_array( $resolution_type, array( 'offer_store_credit', 'auto_approve_return' ), true ) ) {
			$quote = Kintlora_Credit_Issuer::instant_quote( $return_amount, (int) get_option( 'kintlora_credit_bonus_pct', 10 ), $eval['recommended_credit_amount'] ?? null );
			if ( null === $quote ) {
				$resolution_type = 'manual_review';
				$eval['resolution_type'] = $resolution_type;
				$eval['recommended_credit_amount'] = null;
				$eval['message'] = __( 'Return request received for merchant review.', 'kintlora-for-woocommerce' );
			}
		}
		$approved = in_array( $resolution_type, array( 'auto_approve_return', 'auto_approve_exchange' ), true );

		$row = array(
			'order_id'          => $order_id,
			'customer_email'    => $email,
			'reason'            => $reason,
			'customer_note'     => $note,
			'return_amount'     => $return_amount,
			'items_json'        => wp_json_encode( $selected_items ),
			'status'            => $approved ? 'approved' : 'pending',
			'resolution_type'   => $resolution_type,
			'ai_recommendation' => wp_json_encode( $eval ),
		);
		$formats = array( '%d', '%s', '%s', '%s', '%f', '%s', '%s', '%s', '%s' );
		$return_id = Kintlora_Return_Photos::save_return( $table, $row, $formats, $photos );
		if ( ! $return_id ) {
			return new WP_Error( 'return_save_failed', __( 'Your return could not be saved. Please retry.', 'kintlora-for-woocommerce' ), array( 'status' => 503 ) );
		}

		// Revoke one-time session token once return request is recorded.
		Kintlora_Security::revoke_request_session_token( $request );

		$summary_parts = array();
		foreach ( $selected_items as $si ) {
			$summary_parts[] = $si['name'] . ' x' . $si['qty'];
		}
		Kintlora_Credit_Issuer::notify_merchant_new_return( $order, $return_id, $reason, $return_amount, implode( ', ', $summary_parts ) );
		if ( $approved ) {
			Kintlora_Credit_Issuer::notify_customer_status( $row, 'auto_approved' );
		}

		// Build optional instant self-service store credit offer when within merchant's auto-approve guardrail.
		$credit_offer = null;
		if ( null !== $quote ) {
			try {
				$accept_token = bin2hex( random_bytes( 32 ) );
			} catch ( \Throwable $e ) {
				$accept_token = wp_generate_password( 48, false, false );
			}
			set_transient(
				'kintlora_offer_' . $return_id,
				$quote + array(
					'token_hash' => hash( 'sha256', $accept_token ),
					'email'      => strtolower( $email ),
				),
				HOUR_IN_SECONDS
			);

			$credit_offer = $quote + array(
				'return_id'     => $return_id,
				'return_amount' => $return_amount,
				'currency'      => $order->get_currency(),
				'accept_token'  => $accept_token,
			);
		}

		return rest_ensure_response(
			array(
				'return_id'       => $return_id,
				'return_amount'   => $return_amount,
				'status'          => $row['status'],
				'resolution_type' => $resolution_type,
				'message'         => $eval['message'] ?? __( 'Return request submitted successfully.', 'kintlora-for-woocommerce' ),
				'credit_offer'    => $credit_offer,
			)
		);
	}

	/**
	 * Step 3: Buyer clicks "Accept Store Credit" in the self-service portal to mint their instant coupon.
	 * Cryptographic accept_token verification is enforced in permission_check_credit_offer().
	 */
	public static function accept_instant_credit( WP_REST_Request $request ) {
		$return_id    = absint( $request->get_param( 'return_id' ) );
		$email        = sanitize_email( (string) $request->get_param( 'email' ) );
		$accept_token = sanitize_text_field( (string) $request->get_param( 'accept_token' ) );

		if ( ! $return_id || empty( $email ) || empty( $accept_token ) ) {
			return new WP_Error( 'invalid_input', __( 'Invalid store credit offer parameters.', 'kintlora-for-woocommerce' ), array( 'status' => 400 ) );
		}

		$transient_key = 'kintlora_offer_' . $return_id;
		$offer         = get_transient( $transient_key );
		if (
			! is_array( $offer )
			|| empty( $offer['token_hash'] )
			|| empty( $offer['email'] )
			|| strtolower( $email ) !== (string) $offer['email']
			|| ! hash_equals( (string) $offer['token_hash'], hash( 'sha256', $accept_token ) )
			|| ! delete_transient( $transient_key )
		) {
			return new WP_Error( 'invalid_token', __( 'This instant store credit offer is invalid, expired, or was already used.', 'kintlora-for-woocommerce' ), array( 'status' => 403 ) );
		}

		global $wpdb;
		$table = $wpdb->prefix . 'kintlora_returns';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT ' . Kintlora_Installer::RETURN_COLUMNS . ' FROM %i WHERE id = %d LIMIT 1', $table, $return_id ), ARRAY_A );

		if ( ! $row || ( 'pending' !== $row['status'] && ! ( 'approved' === $row['status'] && 'auto_approve_return' === $row['resolution_type'] ) ) ) {
			return new WP_Error( 'already_processed', __( 'This return request has already been processed.', 'kintlora-for-woocommerce' ), array( 'status' => 409 ) );
		}

		$order = wc_get_order( (int) $row['order_id'] );
		if ( ! $order ) {
			return new WP_Error( 'order_not_found', __( 'Associated order could not be found.', 'kintlora-for-woocommerce' ), array( 'status' => 404 ) );
		}
		$quote = $offer;
		if ( ! isset( $quote['credit_amount'] ) ) {
			// Offers made before the exact amount was stored retain their original local bonus and Cloud decision.
			$evaluation = json_decode( (string) $row['ai_recommendation'], true );
			$cloud_amount = 'local' === ( $evaluation['mode'] ?? 'local' ) ? null : ( $evaluation['recommended_credit_amount'] ?? null );
			$quote = Kintlora_Credit_Issuer::instant_quote( (float) $row['return_amount'], $offer['bonus_pct'] ?? (int) get_option( 'kintlora_credit_bonus_pct', 10 ), $cloud_amount );
		}
		if ( null === $quote || ! Kintlora_Return_Policy::instant_credit_enabled() || ! Kintlora_Return_Policy::can_auto_approve( $order, (float) $row['return_amount'] ) ) {
			return new WP_Error( 'credit_offer_unavailable', __( 'Instant store credit is no longer available for this return. You can check its status in the returns portal.', 'kintlora-for-woocommerce' ), array( 'status' => 409 ) );
		}

		$issued = Kintlora_Credit_Issuer::issue_coupon( $row, $order, $quote['bonus_pct'], $quote['credit_amount'] );

		return rest_ensure_response(
			array(
				'coupon_code'   => $issued['coupon_code'],
				'credit_amount' => $issued['credit_total'],
				'bonus_pct'     => $issued['bonus_pct'],
				'currency'      => $issued['currency'],
				'message'       => sprintf(
					/* translators: 1: coupon code, 2: currency code, 3: formatted credit amount */
					__( 'Instant store credit issued! Use code %1$s at checkout for %2$s %3$s. A copy has also been emailed to you.', 'kintlora-for-woocommerce' ),
					$issued['coupon_code'],
					$issued['currency'],
					number_format( (float) $issued['credit_total'], 2 )
				),
			)
		);
	}
}
