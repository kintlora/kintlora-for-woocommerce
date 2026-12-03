<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WordPress Abilities API integration for WooCommerce 11.3+ and the official WordPress MCP Adapter.
 * Exposes read-only, schema-validated, least-privilege capabilities so AI agents and store automation
 * can inspect WISMO tracking, check return/EU withdrawal eligibility, and list return requests safely.
 *
 * Gracefully no-ops on WordPress versions without wp_register_ability().
 */
class Kintlora_Abilities {

	const CATEGORY_SLUG = 'kintlora';

	public static function init() {
		add_action( 'wp_abilities_api_categories_init', array( __CLASS__, 'register_category' ) );
		add_action( 'wp_abilities_api_init', array( __CLASS__, 'register_abilities' ) );
	}

	/**
	 * Check whether the current WordPress runtime provides the Abilities API (WP 6.9+ / WC 11.3 MCP standard).
	 *
	 * @return bool
	 */
	public static function is_supported() {
		return function_exists( 'wp_register_ability' );
	}

	/**
	 * List of registered Kintlora ability identifiers.
	 *
	 * @return array<int, string>
	 */
	public static function get_ability_names() {
		return array(
			'kintlora/lookup-order-tracking',
			'kintlora/list-returns',
			'kintlora/check-return-eligibility',
		);
	}

	/**
	 * Register Kintlora category in the WordPress Abilities registry.
	 */
	public static function register_category() {
		if ( ! function_exists( 'wp_register_ability_category' ) ) {
			return;
		}
		wp_register_ability_category(
			self::CATEGORY_SLUG,
			array(
				'label'       => __( 'Kintlora Returns & WISMO', 'kintlora-for-woocommerce' ),
				'description' => __( 'Read-only order tracking, return/EU withdrawal eligibility evaluation, and return records with deterministic guardrails.', 'kintlora-for-woocommerce' ),
			)
		);
	}

	/**
	 * Register read-only, least-privilege Kintlora abilities.
	 */
	public static function register_abilities() {
		if ( ! function_exists( 'wp_register_ability' ) ) {
			return;
		}

		$readonly_meta = array(
			'show_in_rest' => true,
			'annotations'  => array(
				'readonly'    => true,
				'destructive' => false,
				'idempotent'  => true,
			),
		);

		$permission_cb = function () {
			return current_user_can( 'manage_woocommerce' );
		};

		wp_register_ability(
			'kintlora/lookup-order-tracking',
			array(
				'label'               => __( 'Lookup Order Status & Shipment Tracking (WISMO)', 'kintlora-for-woocommerce' ),
				'description'         => __( 'Returns live WooCommerce order status, destination city/country, and normalized carrier tracking numbers from WooCommerce Shipment Tracking, AST, AfterShip, and Kintlora.', 'kintlora-for-woocommerce' ),
				'category'            => self::CATEGORY_SLUG,
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'order_id'      => array(
							'type'        => 'integer',
							'description' => 'WooCommerce order ID.',
							'minimum'     => 1,
						),
						'billing_email' => array(
							'type'        => 'string',
							'description' => 'Optional billing email to verify ownership before returning details.',
						),
					),
					'required'   => array( 'order_id' ),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'order_id'             => array( 'type' => 'integer' ),
						'order_status'         => array( 'type' => 'string' ),
						'order_date'           => array( 'type' => 'string' ),
						'currency'             => array( 'type' => 'string' ),
						'order_total'          => array( 'type' => 'number' ),
						'shipping_destination' => array( 'type' => 'string' ),
						'tracking_items'       => array( 'type' => 'array' ),
					),
				),
				'permission_callback' => $permission_cb,
				'execute_callback'    => array( __CLASS__, 'execute_lookup_order_tracking' ),
				'meta'                => $readonly_meta,
			)
		);

		wp_register_ability(
			'kintlora/list-returns',
			array(
				'label'               => __( 'List Kintlora Returns & EU Withdrawals', 'kintlora-for-woocommerce' ),
				'description'         => __( 'Lists recent return requests and EU 2023/2673 withdrawal declarations with optional status and type filters.', 'kintlora-for-woocommerce' ),
				'category'            => self::CATEGORY_SLUG,
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'status' => array(
							'type' => 'string',
							'enum' => array( 'pending', 'approved', 'store_credit_issued', 'refunded', 'rejected' ),
						),
						'type'   => array(
							'type'    => 'string',
							'enum'    => array( 'all', 'return', 'eu_withdrawal' ),
							'default' => 'all',
						),
						'limit'  => array(
							'type'    => 'integer',
							'minimum' => 1,
							'maximum' => 50,
							'default' => 20,
						),
					),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'count' => array( 'type' => 'integer' ),
						'items' => array( 'type' => 'array' ),
					),
				),
				'permission_callback' => $permission_cb,
				'execute_callback'    => array( __CLASS__, 'execute_list_returns' ),
				'meta'                => $readonly_meta,
			)
		);

		wp_register_ability(
			'kintlora/check-return-eligibility',
			array(
				'label'               => __( 'Check Return & EU Withdrawal Eligibility', 'kintlora-for-woocommerce' ),
				'description'         => __( 'Evaluates a WooCommerce order against merchant return windows, EU 14-day statutory withdrawal rules, Article 16 exemptions, restocking fees, and instant store-credit guardrails without modifying store data.', 'kintlora-for-woocommerce' ),
				'category'            => self::CATEGORY_SLUG,
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'order_id' => array(
							'type'        => 'integer',
							'description' => 'WooCommerce order ID to evaluate.',
							'minimum'     => 1,
						),
					),
					'required'   => array( 'order_id' ),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'order_id'                       => array( 'type' => 'integer' ),
						'order_status'                   => array( 'type' => 'string' ),
						'days_since'                     => array( 'type' => 'integer' ),
						'return_window_days'             => array( 'type' => 'integer' ),
						'standard_return_eligible'       => array( 'type' => 'boolean' ),
						'eu_withdrawal_eligible'         => array( 'type' => 'boolean' ),
						'instant_store_credit_eligible'  => array( 'type' => 'boolean' ),
						'auto_approve_enabled'           => array( 'type' => 'boolean' ),
						'max_auto_amount'                => array( 'type' => 'number' ),
						'credit_bonus_pct'               => array( 'type' => 'integer' ),
						'remaining_refundable_amount'    => array( 'type' => 'number' ),
						'estimated_restocking_fee'       => array( 'type' => 'number' ),
						'existing_active_return_id'      => array( 'type' => array( 'integer', 'null' ) ),
						'items'                          => array( 'type' => 'array' ),
					),
				),
				'permission_callback' => $permission_cb,
				'execute_callback'    => array( __CLASS__, 'execute_check_return_eligibility' ),
				'meta'                => $readonly_meta,
			)
		);
	}

	/**
	 * Execute kintlora/lookup-order-tracking.
	 *
	 * @param array $input Input arguments.
	 * @return array|WP_Error
	 */
	public static function execute_lookup_order_tracking( $input ) {
		$order_id = isset( $input['order_id'] ) ? absint( $input['order_id'] ) : 0;
		$email    = isset( $input['billing_email'] ) ? sanitize_email( (string) $input['billing_email'] ) : '';

		if ( ! $order_id ) {
			return new WP_Error( 'invalid_order_id', __( 'A valid order_id is required.', 'kintlora-for-woocommerce' ) );
		}

		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return new WP_Error( 'order_not_found', __( 'WooCommerce order not found.', 'kintlora-for-woocommerce' ) );
		}

		if ( '' !== $email && strtolower( (string) $order->get_billing_email() ) !== strtolower( $email ) ) {
			return new WP_Error( 'email_mismatch', __( 'Billing email does not match this order.', 'kintlora-for-woocommerce' ) );
		}

		$ship_parts = array_filter(
			array(
				$order->get_shipping_city() ? $order->get_shipping_city() : $order->get_billing_city(),
				$order->get_shipping_country() ? $order->get_shipping_country() : $order->get_billing_country(),
			)
		);

		return array(
			'order_id'             => $order_id,
			'order_status'         => (string) $order->get_status(),
			'order_date'           => $order->get_date_created() ? $order->get_date_created()->date_i18n( 'Y-m-d' ) : '',
			'currency'             => (string) $order->get_currency(),
			'order_total'          => round( (float) $order->get_total(), 2 ),
			'shipping_destination' => implode( ', ', $ship_parts ),
			'tracking_items'       => Kintlora_Tracking::get_order_tracking( $order ),
		);
	}

	/**
	 * Execute kintlora/list-returns.
	 *
	 * @param array $input Input arguments.
	 * @return array
	 */
	public static function execute_list_returns( $input ) {
		global $wpdb;
		$table = $wpdb->prefix . 'kintlora_returns';

		$status = isset( $input['status'] ) ? sanitize_key( (string) $input['status'] ) : '';
		$type   = isset( $input['type'] ) ? sanitize_key( (string) $input['type'] ) : 'all';
		$limit  = isset( $input['limit'] ) ? min( 50, max( 1, absint( $input['limit'] ) ) ) : 20;

		$allowed_statuses = array( 'pending', 'approved', 'store_credit_issued', 'refunded', 'rejected' );
		if ( '' !== $status && ! in_array( $status, $allowed_statuses, true ) ) {
			$status = '';
		}

		if ( '' !== $status && 'eu_withdrawal' === $type ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					'SELECT id, order_id, customer_email, reason, return_amount, status, resolution_type, refund_id, created_at FROM %i WHERE status = %s AND reason = %s ORDER BY created_at DESC LIMIT %d',
					$table,
					$status,
					'eu_statutory_withdrawal',
					$limit
				),
				ARRAY_A
			);
		} elseif ( '' !== $status && 'return' === $type ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					'SELECT id, order_id, customer_email, reason, return_amount, status, resolution_type, refund_id, created_at FROM %i WHERE status = %s AND reason != %s ORDER BY created_at DESC LIMIT %d',
					$table,
					$status,
					'eu_statutory_withdrawal',
					$limit
				),
				ARRAY_A
			);
		} elseif ( '' !== $status ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					'SELECT id, order_id, customer_email, reason, return_amount, status, resolution_type, refund_id, created_at FROM %i WHERE status = %s ORDER BY created_at DESC LIMIT %d',
					$table,
					$status,
					$limit
				),
				ARRAY_A
			);
		} elseif ( 'eu_withdrawal' === $type ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					'SELECT id, order_id, customer_email, reason, return_amount, status, resolution_type, refund_id, created_at FROM %i WHERE reason = %s ORDER BY created_at DESC LIMIT %d',
					$table,
					'eu_statutory_withdrawal',
					$limit
				),
				ARRAY_A
			);
		} elseif ( 'return' === $type ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					'SELECT id, order_id, customer_email, reason, return_amount, status, resolution_type, refund_id, created_at FROM %i WHERE reason != %s ORDER BY created_at DESC LIMIT %d',
					$table,
					'eu_statutory_withdrawal',
					$limit
				),
				ARRAY_A
			);
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					'SELECT id, order_id, customer_email, reason, return_amount, status, resolution_type, refund_id, created_at FROM %i ORDER BY created_at DESC LIMIT %d',
					$table,
					$limit
				),
				ARRAY_A
			);
		}

		$items = array();
		if ( is_array( $rows ) ) {
			foreach ( $rows as $row ) {
				$items[] = array(
					'id'              => (int) $row['id'],
					'order_id'        => (int) $row['order_id'],
					'customer_email'  => (string) $row['customer_email'],
					'reason'          => (string) $row['reason'],
					'return_amount'   => null !== $row['return_amount'] ? round( (float) $row['return_amount'], 2 ) : 0.0,
					'status'          => (string) $row['status'],
					'resolution_type' => (string) $row['resolution_type'],
					'refund_id'       => ! empty( $row['refund_id'] ) ? (int) $row['refund_id'] : null,
					'created_at'      => (string) $row['created_at'],
				);
			}
		}

		return array(
			'count' => count( $items ),
			'items' => $items,
		);
	}

	/**
	 * Execute kintlora/check-return-eligibility.
	 *
	 * @param array $input Input arguments.
	 * @return array|WP_Error
	 */
	public static function execute_check_return_eligibility( $input ) {
		$order_id = isset( $input['order_id'] ) ? absint( $input['order_id'] ) : 0;
		if ( ! $order_id ) {
			return new WP_Error( 'invalid_order_id', __( 'A valid order_id is required.', 'kintlora-for-woocommerce' ) );
		}

		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return new WP_Error( 'order_not_found', __( 'WooCommerce order not found.', 'kintlora-for-woocommerce' ) );
		}

		$window_days = (int) get_option( 'kintlora_return_window_days', 30 );
		$ref_date    = $order->get_date_completed() ? $order->get_date_completed() : $order->get_date_created();
		$days_since  = $ref_date ? (int) floor( ( time() - $ref_date->getTimestamp() ) / DAY_IN_SECONDS ) : 0;
		$status      = (string) $order->get_status();

		global $wpdb;
		$table = $wpdb->prefix . 'kintlora_returns';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$active_id = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT id FROM %i WHERE order_id = %d AND status IN ('pending', 'approved', 'store_credit_issued', 'refunded') ORDER BY id DESC LIMIT 1",
				$table,
				$order_id
			)
		);

		$items            = Kintlora_EU_Withdrawal::inspect_order_items( $order );
		$has_returnable   = ! empty( $items ) && ! in_array( $status, array( 'cancelled', 'refunded', 'failed' ), true );
		$eu_eligible_item = false;
		$items_total      = 0.0;
		foreach ( $items as $it ) {
			$items_total += (float) ( $it['line_total'] ?? 0 );
			if ( ! empty( $it['eligible'] ) ) {
				$eu_eligible_item = true;
			}
		}

		$no_active         = empty( $active_id );
		$std_eligible      = $no_active && $has_returnable && $days_since <= $window_days;
		$eu_eligible       = $no_active && $eu_eligible_item && ! in_array( $status, array( 'cancelled', 'refunded', 'failed' ), true ) && $days_since <= 14;
		$max_auto_amount   = (float) get_option( 'kintlora_max_auto_amount', 50 );
		$bonus_pct         = (int) get_option( 'kintlora_credit_bonus_pct', 10 );
		$remaining         = round( (float) $order->get_remaining_refund_amount(), 2 );
		$fee_info          = Kintlora_Credit_Issuer::calculate_restocking_fee( round( $items_total, 2 ), 'standard_return', 'manual_review' );
		$instant_eligible  = $std_eligible && Kintlora_Return_Policy::instant_credit_enabled() && Kintlora_Return_Policy::can_auto_approve( $order, $items_total );

		return array(
			'order_id'                      => $order_id,
			'order_status'                  => $status,
			'days_since'                    => $days_since,
			'return_window_days'            => $window_days,
			'standard_return_eligible'      => $std_eligible,
			'eu_withdrawal_eligible'        => $eu_eligible,
			'instant_store_credit_eligible' => $instant_eligible,
			'auto_approve_enabled'          => Kintlora_Return_Policy::auto_approve_enabled(),
			'max_auto_amount'               => $max_auto_amount,
			'credit_bonus_pct'              => $bonus_pct,
			'remaining_refundable_amount'   => $remaining,
			'estimated_restocking_fee'      => $fee_info['fee'],
			'existing_active_return_id'     => ! empty( $active_id ) ? (int) $active_id : null,
			'items'                         => $items,
		);
	}
}
