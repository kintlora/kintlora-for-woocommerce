<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * EU Directive (EU) 2023/2673 (Article 11a) compliant no-login two-step electronic withdrawal flow.
 * Supports prominent site-wide footer bar, order email & My Account links, partial-item withdrawal,
 * Art. 16 exemptions (virtual/downloadable + excluded categories), customizable statutory labels,
 * SHA-256 audit hash, and mandatory durable-medium confirmation email.
 * Shortcode: [kintlora_eu_withdrawal]
 */
class Kintlora_EU_Withdrawal {

	public static function init() {
		add_shortcode( 'kintlora_eu_withdrawal', array( __CLASS__, 'render_shortcode' ) );
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );

		// Prominent global & post-purchase entry points required under EU Directive 2023/2673.
		add_action( 'wp_footer', array( __CLASS__, 'render_footer_bar' ), 20 );
		add_action( 'woocommerce_email_after_order_table', array( __CLASS__, 'render_email_link' ), 25, 4 );
		add_filter( 'woocommerce_my_account_my_orders_actions', array( __CLASS__, 'add_my_account_order_action' ), 20, 2 );
		add_action( 'woocommerce_order_details_after_order_table', array( __CLASS__, 'render_order_details_button' ), 20 );
	}

	public static function register_routes() {
		register_rest_route(
			'kintlora/v1',
			'/eu-withdrawal/lookup',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'lookup_order_for_withdrawal' ),
				'permission_callback' => array( 'Kintlora_Security', 'permission_check_eu_lookup' ),
			)
		);

		register_rest_route(
			'kintlora/v1',
			'/eu-withdrawal',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'handle_withdrawal' ),
				'permission_callback' => array( 'Kintlora_Security', 'permission_check_eu_submit' ),
			)
		);
	}

	/**
	 * Get configured EU withdrawal page URL, or empty string if disabled.
	 *
	 * @param int    $order_id  Optional order ID to append for prefill convenience.
	 * @param string $order_key Optional WooCommerce secret order key for verified direct links (emails / order details).
	 * @return string
	 */
	public static function get_withdrawal_page_url( $order_id = 0, $order_key = '' ) {
		$page_id = absint( get_option( 'kintlora_eu_page_id', 0 ) );
		if ( ! $page_id || 'publish' !== get_post_status( $page_id ) ) {
			return '';
		}
		$url = get_permalink( $page_id );
		if ( ! $url ) {
			return '';
		}
		if ( $order_id > 0 ) {
			$args = array( 'kintlora_order' => (int) $order_id );
			if ( '' !== trim( (string) $order_key ) ) {
				$args['kintlora_key'] = sanitize_text_field( (string) $order_key );
			}
			$url = add_query_arg( $args, $url );
		}
		return $url;
	}

	public static function get_start_label() {
		$label = trim( (string) get_option( 'kintlora_eu_label_start', '' ) );
		return '' !== $label ? $label : __( 'Withdraw from contract here', 'kintlora-for-woocommerce' );
	}

	public static function get_confirm_label() {
		$label = trim( (string) get_option( 'kintlora_eu_label_confirm', '' ) );
		return '' !== $label ? $label : __( 'Confirm withdrawal', 'kintlora-for-woocommerce' );
	}

	/**
	 * Render a clean, clearly labeled withdrawal bar in the storefront footer so the button is
	 * permanently and prominently accessible (required by EU 2023/2673 / German § 356a BGB).
	 */
	public static function render_footer_bar() {
		try {
			if ( is_admin() || ! (bool) get_option( 'kintlora_eu_show_footer_bar', 1 ) ) {
				return;
			}
			$url = self::get_withdrawal_page_url();
			if ( empty( $url ) ) {
				return;
			}
			$page_id = absint( get_option( 'kintlora_eu_page_id', 0 ) );
			if ( $page_id > 0 && is_page( $page_id ) ) {
				return;
			}
			?>
			<div class="kintlora-eu-footer-bar" role="region" aria-label="<?php echo esc_attr__( 'Statutory EU Contract Withdrawal', 'kintlora-for-woocommerce' ); ?>" style="width:100%;padding:12px 20px;background:#f8fafc;border-top:1px solid #e2e8f0;text-align:center;font-size:14px;">
				<a
					href="<?php echo esc_url( $url ); ?>"
					style="display:inline-block;padding:8px 18px;border:1px solid #111827;border-radius:6px;background:#ffffff;color:#111827;font-weight:600;text-decoration:none;"
				>
					<?php echo esc_html( self::get_start_label() ); ?>
				</a>
			</div>
			<?php
		} catch ( \Throwable $e ) {
			Kintlora_Security::log_exception( 'eu_render_footer_bar', $e );
		}
	}

	/**
	 * Append electronic withdrawal link to customer WooCommerce order confirmation emails.
	 *
	 * @param WC_Order $order         WooCommerce order.
	 * @param bool     $sent_to_admin Whether email is for admin.
	 * @param bool     $plain_text    Whether plain-text email.
	 * @param WC_Email $email         Email instance.
	 */
	public static function render_email_link( $order, $sent_to_admin, $plain_text, $email = null ) {
		try {
			if ( $sent_to_admin || ! ( $order instanceof WC_Order ) || ! (bool) get_option( 'kintlora_eu_show_in_emails', 1 ) ) {
				return;
			}
			$url = self::get_withdrawal_page_url( $order->get_id(), (string) $order->get_order_key() );
			if ( empty( $url ) ) {
				return;
			}
			$label = self::get_start_label();

			if ( $plain_text ) {
				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Plain-text email URL; esc_url() encodes ampersands as HTML entities.
				echo "\n" . esc_html( $label ) . ': ' . esc_url_raw( $url ) . "\n";
				return;
			}
			?>
			<div style="margin:20px 0;padding:14px 16px;border:1px solid #d1d5db;border-radius:6px;background:#f9fafb;">
				<p style="margin:0 0 8px;font-size:13px;color:#374151;">
					<?php echo esc_html__( 'EU Statutory Right of Withdrawal (14 days, no login required):', 'kintlora-for-woocommerce' ); ?>
				</p>
				<a href="<?php echo esc_url( $url ); ?>" style="display:inline-block;padding:8px 14px;background:#111827;color:#ffffff;text-decoration:none;border-radius:5px;font-weight:600;font-size:13px;">
					<?php echo esc_html( $label ); ?>
				</a>
			</div>
			<?php
		} catch ( \Throwable $e ) {
			Kintlora_Security::log_exception( 'eu_render_email_link', $e );
		}
	}

	/**
	 * Add direct EU withdrawal action button in My Account -> Orders for orders within the 14-day window.
	 *
	 * @param array    $actions Existing order row actions.
	 * @param WC_Order $order   WooCommerce order.
	 * @return array
	 */
	public static function add_my_account_order_action( $actions, $order ) {
		try {
			if ( ! is_array( $actions ) || ! ( $order instanceof WC_Order ) || ! (bool) get_option( 'kintlora_eu_show_in_account', 1 ) ) {
				return $actions;
			}
			$url = self::get_withdrawal_page_url( $order->get_id() );
			if ( empty( $url ) ) {
				return $actions;
			}
			if ( self::is_order_within_eu_window( $order ) ) {
				$actions['kintlora_eu_withdraw'] = array(
					'url'  => $url,
					'name' => self::get_start_label(),
				);
			}
		} catch ( \Throwable $e ) {
			Kintlora_Security::log_exception( 'eu_my_account_action', $e );
		}
		return $actions;
	}

	/**
	 * Show prominent withdrawal button on the Order Received (Thank-You) and My Account View Order pages.
	 *
	 * @param WC_Order $order WooCommerce order.
	 */
	public static function render_order_details_button( $order ) {
		try {
			if ( ! ( $order instanceof WC_Order ) || ! (bool) get_option( 'kintlora_eu_show_in_account', 1 ) ) {
				return;
			}
			$url = self::get_withdrawal_page_url( $order->get_id(), (string) $order->get_order_key() );
			if ( empty( $url ) || ! self::is_order_within_eu_window( $order ) ) {
				return;
			}
			?>
			<p class="kintlora-eu-order-cta" style="margin:18px 0;">
				<a href="<?php echo esc_url( $url ); ?>" class="button" style="display:inline-block;">
					<?php echo esc_html( self::get_start_label() ); ?>
				</a>
			</p>
			<?php
		} catch ( \Throwable $e ) {
			Kintlora_Security::log_exception( 'eu_order_details_button', $e );
		}
	}

	/**
	 * Check whether an order is currently inside the 14-day statutory cooling-off period and not cancelled/refunded.
	 *
	 * @param WC_Order $order WooCommerce order.
	 * @return bool
	 */
	private static function is_order_within_eu_window( WC_Order $order ) {
		if ( in_array( $order->get_status(), array( 'cancelled', 'refunded', 'failed' ), true ) ) {
			return false;
		}
		$ref_date   = $order->get_date_completed() ? $order->get_date_completed() : $order->get_date_created();
		$days_since = $ref_date ? (int) floor( ( time() - $ref_date->getTimestamp() ) / DAY_IN_SECONDS ) : 0;
		return $days_since <= 14;
	}

	/**
	 * Evaluate line items against Art. 16 statutory exemptions (virtual/downloadable or excluded categories)
	 * and already-refunded quantities.
	 *
	 * @param WC_Order $order WooCommerce order.
	 * @return array<int, array<string, mixed>>
	 */
	public static function inspect_order_items( WC_Order $order ) {
		$exclude_virtual = (bool) get_option( 'kintlora_eu_exclude_virtual', 0 );
		$raw_cats        = (string) get_option( 'kintlora_eu_excluded_cats', '' );
		$excluded_slugs  = array_filter(
			array_map(
				function ( $s ) {
					return sanitize_title( trim( $s ) );
				},
				explode( ',', $raw_cats )
			)
		);

		$items = array();
		foreach ( $order->get_items( 'line_item' ) as $item_id => $wc_item ) {
			$orig_qty      = max( 1, (int) $wc_item->get_quantity() );
			$refunded_qty  = abs( (int) $order->get_qty_refunded_for_item( $item_id ) );
			$available_qty = max( 0, $orig_qty - $refunded_qty );
			$line_total    = round( (float) $wc_item->get_total() + (float) $wc_item->get_total_tax(), 2 );
			$unit_total    = round( $line_total / $orig_qty, 2 );

			$exempt        = false;
			$exempt_reason = '';
			$product       = is_callable( array( $wc_item, 'get_product' ) ) ? $wc_item->get_product() : null;

			if ( $product instanceof WC_Product ) {
				if ( $exclude_virtual && ( $product->is_virtual() || $product->is_downloadable() ) ) {
					$exempt        = true;
					$exempt_reason = __( 'Exempt under EU Art. 16 (digital / virtual content)', 'kintlora-for-woocommerce' );
				}
				if ( ! $exempt && ! empty( $excluded_slugs ) ) {
					$check_product_id = $product->get_parent_id() ? $product->get_parent_id() : $product->get_id();
					$terms            = get_the_terms( $check_product_id, 'product_cat' );
					if ( is_array( $terms ) ) {
						foreach ( $terms as $term ) {
							if ( in_array( $term->slug, $excluded_slugs, true ) || in_array( (string) $term->term_id, $excluded_slugs, true ) ) {
								$exempt        = true;
								$exempt_reason = __( 'Exempt under EU Art. 16 (excluded category)', 'kintlora-for-woocommerce' );
								break;
							}
						}
					}
				}
			}

			if ( $available_qty <= 0 ) {
				continue;
			}

			$items[] = array(
				'item_id'       => (int) $item_id,
				'name'          => $wc_item->get_name(),
				'quantity'      => $available_qty,
				'unit_total'    => $unit_total,
				'line_total'    => round( $unit_total * $available_qty, 2 ),
				'eligible'      => ! $exempt,
				'exempt_reason' => $exempt_reason,
			);
		}

		return $items;
	}

	/**
	 * Step 2A: Return eligible items for full or partial EU withdrawal after cryptographic ownership
	 * verification in permission_check_eu_lookup().
	 */
	public static function lookup_order_for_withdrawal( WP_REST_Request $request ) {
		$order_id      = absint( $request->get_param( 'order_id' ) );
		$email         = sanitize_email( (string) $request->get_param( 'email' ) );
		$customer_name = sanitize_text_field( (string) $request->get_param( 'customer_name' ) );

		if ( ! $order_id || empty( $email ) || empty( $customer_name ) ) {
			return new WP_Error( 'missing_fields', __( 'Full name, order number, and billing email are required.', 'kintlora-for-woocommerce' ), array( 'status' => 400 ) );
		}

		$order = wc_get_order( $order_id );
		if ( ! $order || strtolower( (string) $order->get_billing_email() ) !== strtolower( $email ) ) {
			return new WP_Error( 'order_not_found', __( 'No matching order found for this email address.', 'kintlora-for-woocommerce' ), array( 'status' => 404 ) );
		}

		if ( in_array( (string) $order->get_status(), array( 'cancelled', 'refunded', 'failed' ), true ) ) {
			return new WP_Error(
				'eu_order_ineligible',
				__( 'This order is already cancelled, failed, or refunded and cannot be withdrawn.', 'kintlora-for-woocommerce' ),
				array( 'status' => 422 )
			);
		}

		$ref_date   = $order->get_date_completed() ? $order->get_date_completed() : $order->get_date_created();
		$days_since = $ref_date ? (int) floor( ( time() - $ref_date->getTimestamp() ) / DAY_IN_SECONDS ) : 0;

		if ( $days_since > 14 ) {
			return new WP_Error(
				'eu_window_expired',
				__( 'The statutory 14-day EU withdrawal period for this order has expired. Please contact support for assistance.', 'kintlora-for-woocommerce' ),
				array( 'status' => 422 )
			);
		}

		global $wpdb;
		$table = $wpdb->prefix . 'kintlora_returns';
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
				__( 'A withdrawal or return request for this order has already been submitted.', 'kintlora-for-woocommerce' ),
				array( 'status' => 409 )
			);
		}

		$items          = self::inspect_order_items( $order );
		$eligible_items = array_values(
			array_filter(
				$items,
				function ( $item ) {
					return ! empty( $item['eligible'] );
				}
			)
		);

		if ( empty( $eligible_items ) ) {
			return new WP_Error(
				'eu_items_exempt',
				__( 'No items in this order are eligible for EU 14-day statutory withdrawal (items may already be refunded or exempt under Article 16).', 'kintlora-for-woocommerce' ),
				array( 'status' => 422 )
			);
		}

		return rest_ensure_response(
			array(
				'order_id'     => $order_id,
				'currency'     => $order->get_currency(),
				'order_total'  => round( (float) $order->get_total(), 2 ),
				'days_since'   => $days_since,
				'items'        => $items,
				'access_token' => Kintlora_Security::get_issued_session_token( $request ),
			)
		);
	}

	/**
	 * Step 2B: Confirm electronic withdrawal (full or partial), log SHA-256 audit hash, and email durable receipt.
	 * Cryptographic order ownership is enforced in permission_check_eu_submit().
	 */
	public static function handle_withdrawal( WP_REST_Request $request ) {
		$order_id      = absint( $request->get_param( 'order_id' ) );
		$email         = sanitize_email( (string) $request->get_param( 'email' ) );
		$customer_name = sanitize_text_field( (string) $request->get_param( 'customer_name' ) );
		$confirmed     = (bool) $request->get_param( 'confirmed' );
		$raw_items     = $request->get_param( 'items' );

		if ( ! $confirmed ) {
			return new WP_Error( 'confirmation_required', __( 'Please confirm your withdrawal declaration.', 'kintlora-for-woocommerce' ), array( 'status' => 400 ) );
		}

		if ( ! $order_id || empty( $email ) || empty( $customer_name ) ) {
			return new WP_Error( 'missing_fields', __( 'Order number, billing email, and full name are required.', 'kintlora-for-woocommerce' ), array( 'status' => 400 ) );
		}

		$order = wc_get_order( $order_id );
		if ( ! $order || strtolower( (string) $order->get_billing_email() ) !== strtolower( $email ) ) {
			return new WP_Error( 'order_not_found', __( 'No matching order found for this email address.', 'kintlora-for-woocommerce' ), array( 'status' => 404 ) );
		}

		if ( in_array( (string) $order->get_status(), array( 'cancelled', 'refunded', 'failed' ), true ) ) {
			return new WP_Error(
				'eu_order_ineligible',
				__( 'This order is already cancelled, failed, or refunded and cannot be withdrawn.', 'kintlora-for-woocommerce' ),
				array( 'status' => 422 )
			);
		}

		$ref_date   = $order->get_date_completed() ? $order->get_date_completed() : $order->get_date_created();
		$days_since = $ref_date ? (int) floor( ( time() - $ref_date->getTimestamp() ) / DAY_IN_SECONDS ) : 0;

		if ( $days_since > 14 ) {
			return new WP_Error(
				'eu_window_expired',
				__( 'The statutory 14-day EU withdrawal period for this order has expired. Please contact support for assistance.', 'kintlora-for-woocommerce' ),
				array( 'status' => 422 )
			);
		}

		global $wpdb;
		$table = $wpdb->prefix . 'kintlora_returns';

		// Prevent duplicate active withdrawal or return declarations for the same order.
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
				__( 'A withdrawal or return request for this order has already been submitted.', 'kintlora-for-woocommerce' ),
				array( 'status' => 409 )
			);
		}

		// Map eligible items server-side (enforcing Art. 16 exemptions & available quantities).
		$inspected    = self::inspect_order_items( $order );
		$eligible_map = array();
		foreach ( $inspected as $it ) {
			if ( ! empty( $it['eligible'] ) ) {
				$eligible_map[ (int) $it['item_id'] ] = $it;
			}
		}

		if ( empty( $eligible_map ) ) {
			return new WP_Error(
				'eu_items_exempt',
				__( 'No items in this order are eligible for EU 14-day statutory withdrawal under Article 16.', 'kintlora-for-woocommerce' ),
				array( 'status' => 422 )
			);
		}

		$selected_items = array();
		$return_amount  = 0.0;

		if ( is_array( $raw_items ) && ! empty( $raw_items ) ) {
			foreach ( $raw_items as $sel ) {
				if ( ! is_array( $sel ) ) {
					continue;
				}
				$item_id = isset( $sel['item_id'] ) ? absint( $sel['item_id'] ) : 0;
				$req_qty = isset( $sel['qty'] ) ? absint( $sel['qty'] ) : 0;
				if ( ! $item_id || $req_qty <= 0 || ! isset( $eligible_map[ $item_id ] ) ) {
					continue;
				}
				$info        = $eligible_map[ $item_id ];
				$clamped_qty = min( $req_qty, (int) $info['quantity'] );
				$item_amount = round( (float) $info['unit_total'] * $clamped_qty, 2 );

				$return_amount    += $item_amount;
				$selected_items[]  = array(
					'item_id' => $item_id,
					'name'    => (string) $info['name'],
					'qty'     => $clamped_qty,
					'amount'  => $item_amount,
				);
			}
			if ( empty( $selected_items ) ) {
				return new WP_Error( 'no_items_selected', __( 'Please select at least one eligible item to withdraw.', 'kintlora-for-woocommerce' ), array( 'status' => 400 ) );
			}
			$return_amount = round( $return_amount, 2 );
		} else {
			foreach ( $eligible_map as $info ) {
				$return_amount    += (float) $info['line_total'];
				$selected_items[]  = array(
					'item_id' => (int) $info['item_id'],
					'name'    => (string) $info['name'],
					'qty'     => (int) $info['quantity'],
					'amount'  => (float) $info['line_total'],
				);
			}
			$return_amount = round( $return_amount, 2 );
		}

		$declared_at = gmdate( 'Y-m-d H:i:s \U\T\C' );
		$items_json  = wp_json_encode( $selected_items );
		$audit_hash  = hash( 'sha256', implode( '|', array( 'EU2023/2673', $order_id, strtolower( $email ), $declared_at, (string) $items_json ) ) );

		$record_meta = array(
			'directive'     => 'EU 2023/2673',
			'customer_name' => $customer_name,
			'declared_at'   => $declared_at,
			'days_since'    => $days_since,
			'audit_hash'    => $audit_hash,
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$wpdb->insert(
			$table,
			array(
				'order_id'          => $order_id,
				'customer_email'    => $email,
				'reason'            => 'eu_statutory_withdrawal',
				'customer_note'     => sprintf( 'EU 2023/2673 withdrawal declared by %s at %s (SHA-256: %s)', $customer_name, $declared_at, substr( $audit_hash, 0, 16 ) ),
				'return_amount'     => $return_amount,
				'items_json'        => $items_json,
				'status'            => 'pending',
				'resolution_type'   => 'eu_withdrawal',
				'ai_recommendation' => wp_json_encode( $record_meta ),
			),
			array( '%d', '%s', '%s', '%s', '%f', '%s', '%s', '%s', '%s' )
		);

		$reference_id = (int) $wpdb->insert_id;

		// Revoke one-time session token once withdrawal declaration is recorded.
		Kintlora_Security::revoke_request_session_token( $request );

		$summary_parts = array();
		foreach ( $selected_items as $si ) {
			$summary_parts[] = $si['name'] . ' x' . $si['qty'];
		}
		$items_summary = implode( ', ', $summary_parts );

		Kintlora_Credit_Issuer::notify_merchant_new_return(
			$order,
			$reference_id,
			'eu_statutory_withdrawal',
			$return_amount,
			$items_summary
		);

		$order->add_order_note(
			sprintf(
				/* translators: 1: reference ID, 2: customer name, 3: UTC timestamp, 4: items summary, 5: short audit hash */
				__( 'Kintlora EU 2023/2673 Withdrawal Declaration #%1$d received from %2$s at %3$s (%4$s). Audit SHA-256: %5$s', 'kintlora-for-woocommerce' ),
				$reference_id,
				$customer_name,
				$declared_at,
				$items_summary,
				substr( $audit_hash, 0, 16 )
			)
		);

		// Mandatory durable-medium email acknowledgement under EU Directive 2023/2673 Article 11a.
		$site_name = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$subject   = sprintf(
			/* translators: 1: site name, 2: order ID */
			__( '[%1$s] Confirmation of Contract Withdrawal — Order #%2$d', 'kintlora-for-woocommerce' ),
			$site_name,
			$order_id
		);
		$body = sprintf(
			/* translators: 1: customer name, 2: reference ID, 3: order ID, 4: items summary, 5: currency, 6: formatted amount, 7: UTC timestamp, 8: audit hash, 9: site name */
			__( "Hello %1\$s,\n\nThis email confirms that we have received your electronic withdrawal declaration under EU Directive 2023/2673 (Article 11a).\n\nReference ID: #%2\$d\nOrder Number: #%3\$d\nWithdrawn Items: %4\$s\nEstimated Value: %5\$s %6\$s\nDate & Time Received: %7\$s\nVerification Hash (SHA-256): %8\$s\n\nOur team will process your return and refund according to our statutory obligations.\n\nBest regards,\n%9\$s", 'kintlora-for-woocommerce' ),
			$customer_name,
			$reference_id,
			$order_id,
			$items_summary,
			$order->get_currency(),
			number_format( $return_amount, 2 ),
			$declared_at,
			$audit_hash,
			$site_name
		);

		wp_mail( $email, $subject, $body );

		return rest_ensure_response(
			array(
				'reference_id' => $reference_id,
				'declared_at'  => $declared_at,
				'audit_hash'   => $audit_hash,
				'items'        => $selected_items,
				'amount'       => $return_amount,
				'message'      => __( 'Your withdrawal declaration has been confirmed. An official durable-medium confirmation email with timestamp has been sent to your billing address.', 'kintlora-for-woocommerce' ),
			)
		);
	}

	public static function render_shortcode() {
		Kintlora_Security::enqueue_turnstile_if_enabled();
		wp_enqueue_script(
			'kintlora-frontend',
			KINTLORA_PLUGIN_URL . 'assets/js/kintlora-frontend.js',
			array(),
			KINTLORA_VERSION,
			true
		);

		// Convenience prefill for logged-in users or ?kintlora_order=123&kintlora_key=... links (100% guest-accessible without login).
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$prefill_order = isset( $_GET['kintlora_order'] ) ? absint( wp_unslash( $_GET['kintlora_order'] ) ) : 0;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$prefill_key   = isset( $_GET['kintlora_key'] ) ? sanitize_text_field( wp_unslash( $_GET['kintlora_key'] ) ) : '';
		$prefill_name  = '';
		$prefill_email = '';
		$logged_in     = is_user_logged_in();
		$wp_nonce      = '';
		if ( $logged_in ) {
			$u             = wp_get_current_user();
			$prefill_name  = trim( (string) $u->display_name );
			$prefill_email = sanitize_email( (string) $u->user_email );
			$wp_nonce      = wp_create_nonce( 'wp_rest' );
		}

		$direct_auth   = $logged_in || '' !== $prefill_key;
		$start_label   = self::get_start_label();
		$confirm_label = self::get_confirm_label();
		$label_send    = __( 'Send Verification Code', 'kintlora-for-woocommerce' );
		$label_verify  = __( 'Verify Code & Continue', 'kintlora-for-woocommerce' );
		$label_cont    = __( 'Continue to Withdrawal Summary', 'kintlora-for-woocommerce' );

		ob_start();
		?>
		<div
			class="kintlora-eu-withdrawal"
			id="kintlora-eu-root"
			style="max-width:560px;margin:24px auto;padding:24px;border:1px solid #d1d5db;border-radius:10px;background:#ffffff;"
			data-verify-endpoint="<?php echo esc_url( rest_url( 'kintlora/v1/verification/send' ) ); ?>"
			data-lookup-endpoint="<?php echo esc_url( rest_url( 'kintlora/v1/eu-withdrawal/lookup' ) ); ?>"
			data-submit-endpoint="<?php echo esc_url( rest_url( 'kintlora/v1/eu-withdrawal' ) ); ?>"
			data-wp-nonce="<?php echo esc_attr( $wp_nonce ); ?>"
			data-logged-in="<?php echo esc_attr( $logged_in ? '1' : '0' ); ?>"
			data-order-key="<?php echo esc_attr( $prefill_key ); ?>"
			data-sending-code="<?php echo esc_attr__( 'Sending 6-digit verification code to your billing email...', 'kintlora-for-woocommerce' ); ?>"
			data-looking-up="<?php echo esc_attr__( 'Verifying order eligibility...', 'kintlora-for-woocommerce' ); ?>"
			data-submitting="<?php echo esc_attr__( 'Confirming withdrawal declaration...', 'kintlora-for-woocommerce' ); ?>"
			data-label-send="<?php echo esc_attr( $label_send ); ?>"
			data-label-verify="<?php echo esc_attr( $label_verify ); ?>"
			data-label-continue="<?php echo esc_attr( $label_cont ); ?>"
			data-error="<?php echo esc_attr__( 'Unable to submit right now. Please try again.', 'kintlora-for-woocommerce' ); ?>"
		>
			<h3 style="margin-top:0;"><?php echo esc_html__( 'Withdraw from Contract (EU Statutory Right)', 'kintlora-for-woocommerce' ); ?></h3>
			<p style="font-size:14px;color:#4b5563;">
				<?php echo esc_html__( 'No account login required. You may declare a full or partial withdrawal within 14 days of receiving your order under EU Directive 2023/2673. Guest requests are protected with a one-time email verification code or verified order link.', 'kintlora-for-woocommerce' ); ?>
			</p>

			<div id="kl-eu-step-1">
				<button type="button" id="kl-eu-start-btn" style="padding:10px 18px;background:#111827;color:#ffffff;border:none;border-radius:6px;font-weight:600;cursor:pointer;">
					<?php echo esc_html( $start_label ); ?>
				</button>
			</div>

			<form id="kl-eu-lookup-form" style="display:none;margin-top:16px;">
				<?php Kintlora_Security::render_honeypot_field( 'kl-eu-lookup' ); ?>
				<?php if ( '' !== $prefill_key ) : ?>
					<p id="kl-eu-key-hint" style="margin:0 0 12px;padding:8px 12px;border-radius:6px;background:#ecfdf5;border:1px solid #a7f3d0;color:#065f46;font-size:13px;">
						<?php echo esc_html__( 'Verified order link detected — enter your full name and billing email to continue.', 'kintlora-for-woocommerce' ); ?>
					</p>
				<?php endif; ?>
				<p>
					<label for="kl-eu-name"><?php echo esc_html__( 'Full Name', 'kintlora-for-woocommerce' ); ?></label><br>
					<input id="kl-eu-name" name="customer_name" type="text" required value="<?php echo esc_attr( $prefill_name ); ?>" style="width:100%;padding:8px;">
				</p>
				<p>
					<label for="kl-eu-order"><?php echo esc_html__( 'Order Number', 'kintlora-for-woocommerce' ); ?></label><br>
					<input id="kl-eu-order" name="order_id" type="number" required value="<?php echo esc_attr( $prefill_order > 0 ? (string) $prefill_order : '' ); ?>" style="width:100%;padding:8px;">
				</p>
				<p>
					<label for="kl-eu-email"><?php echo esc_html__( 'Billing Email', 'kintlora-for-woocommerce' ); ?></label><br>
					<input id="kl-eu-email" name="email" type="email" required value="<?php echo esc_attr( $prefill_email ); ?>" style="width:100%;padding:8px;">
				</p>
				<div id="kl-eu-otp-wrap" style="display:none;margin:12px 0;padding:12px;border-radius:6px;background:#f8fafc;border:1px solid #cbd5e1;">
					<label for="kl-eu-code" style="display:block;font-weight:600;margin-bottom:6px;"><?php echo esc_html__( '6-Digit Email Verification Code', 'kintlora-for-woocommerce' ); ?></label>
					<input id="kl-eu-code" name="verification_code" type="text" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" placeholder="000000" style="width:100%;padding:8px;letter-spacing:0.2em;font-family:monospace;font-size:16px;">
					<div style="margin-top:8px;display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;">
						<span style="font-size:12px;color:#4b5563;"><?php echo esc_html__( 'Check your billing email inbox for the 6-digit code (valid 15 min).', 'kintlora-for-woocommerce' ); ?></span>
						<button type="button" id="kl-eu-resend-btn" style="padding:4px 10px;background:#ffffff;color:#111827;border:1px solid #d1d5db;border-radius:4px;font-size:12px;cursor:pointer;">
							<?php echo esc_html__( 'Resend Code', 'kintlora-for-woocommerce' ); ?>
						</button>
					</div>
				</div>
				<?php Kintlora_Security::render_turnstile_widget(); ?>
				<button type="submit" id="kl-eu-lookup-submit" style="padding:10px 18px;background:#111827;color:#ffffff;border:none;border-radius:6px;font-weight:600;cursor:pointer;">
					<?php echo esc_html( $direct_auth ? $label_cont : $label_send ); ?>
				</button>
			</form>

			<form id="kl-eu-confirm-form" style="display:none;margin-top:16px;">
				<?php Kintlora_Security::render_honeypot_field( 'kl-eu-confirm' ); ?>
				<p id="kl-eu-summary" style="font-size:14px;font-weight:600;color:#111827;margin:0 0 10px;"></p>
				<div style="margin:10px 0 14px;">
					<strong style="display:block;margin-bottom:8px;font-size:14px;"><?php echo esc_html__( 'Select items to withdraw (full or partial):', 'kintlora-for-woocommerce' ); ?></strong>
					<div id="kl-eu-items-list" style="display:flex;flex-direction:column;gap:8px;"></div>
					<div id="kl-eu-selected-total" style="margin-top:10px;font-weight:600;font-size:14px;color:#1d4ed8;"></div>
				</div>
				<div style="display:flex;gap:10px;flex-wrap:wrap;align-items:center;">
					<button type="submit" style="padding:10px 18px;background:#1d4ed8;color:#ffffff;border:none;border-radius:6px;font-weight:600;cursor:pointer;">
						<?php echo esc_html( $confirm_label ); ?>
					</button>
					<button type="button" id="kl-eu-back-btn" style="padding:10px 14px;background:#f3f4f6;color:#111827;border:1px solid #d1d5db;border-radius:6px;cursor:pointer;">
						<?php echo esc_html__( 'Back', 'kintlora-for-woocommerce' ); ?>
					</button>
				</div>
			</form>

			<div id="kl-eu-receipt-box" style="display:none;margin-top:16px;padding:16px;border-radius:8px;background:#ecfdf5;border:1px solid #a7f3d0;color:#065f46;font-size:14px;"></div>
			<p id="kl-eu-msg" style="margin-top:12px;font-size:14px;"></p>
		</div>
		<?php
		return ob_get_clean();
	}
}
