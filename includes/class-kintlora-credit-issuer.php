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
	 * Safely merge additional structured metadata into a return row's ai_recommendation JSON column
	 * without overwriting existing fields such as EU SHA-256 audit hashes or Cloud recommendations.
	 *
	 * @param array $row   Return database row.
	 * @param array $extra Associative array of keys to merge.
	 * @return string JSON string.
	 */
	private static function merge_record_metadata( array $row, array $extra ) {
		$existing = array();
		if ( ! empty( $row['ai_recommendation'] ) ) {
			$decoded = json_decode( (string) $row['ai_recommendation'], true );
			if ( is_array( $decoded ) ) {
				$existing = $decoded;
			} else {
				$existing = array( 'note' => (string) $row['ai_recommendation'] );
			}
		}

		return (string) wp_json_encode( array_merge( $existing, $extra ) );
	}

	/** Apply the shop's bonus ceiling to an optional Cloud quote. Amounts are in the order currency. */
	public static function instant_quote( $base, $store_bonus_pct, $cloud_amount ) {
		$ceiling = round( $base * ( 1 + $store_bonus_pct / 100 ), 2 );
		$local_quote = array( 'credit_amount' => $ceiling, 'bonus_pct' => $store_bonus_pct );
		if ( null === $cloud_amount ) {
			return $local_quote;
		}
		if ( ! is_numeric( $cloud_amount ) || ! is_finite( (float) $cloud_amount ) || round( (float) $cloud_amount, 2 ) < $base || $base <= 0 ) {
			return null;
		}
		$total = round( (float) $cloud_amount, 2 );
		if ( $total >= $ceiling ) {
			return $local_quote;
		}
		// A rounded Cloud amount may correspond to several rates. Show the exact bonus in currency.
		$bonus_amount = round( $total - $base, 2 );
		return array( 'credit_amount' => $total, 'bonus_pct' => round( 100 * $bonus_amount / $base, 2 ), 'bonus_amount' => $bonus_amount );
	}

	/**
	 * Issue a single-use, email-restricted WooCommerce store credit coupon for a return row.
	 *
	 * @param array      $row                Return database row.
	 * @param WC_Order   $order              WooCommerce order.
	 * @param float|null $override_bonus_pct Optional bonus percentage override.
	 * @param float|null $quoted_amount      Exact amount previously offered to the buyer.
	 * @return array
	 */
	public static function issue_coupon( array $row, WC_Order $order, $override_bonus_pct = null, $quoted_amount = null ) {
		$bonus_pct   = null !== $override_bonus_pct ? (float) $override_bonus_pct : (float) get_option( 'kintlora_credit_bonus_pct', 10 );
		$base_amount = isset( $row['return_amount'] ) && (float) $row['return_amount'] > 0
			? (float) $row['return_amount']
			: (float) $order->get_total();

		$credit_total = null === $quoted_amount ? round( $base_amount * ( 1 + $bonus_pct / 100 ), 2 ) : (float) $quoted_amount;
		$coupon_code  = 'KL-CREDIT-' . (int) $row['order_id'] . '-' . strtoupper( wp_generate_password( 4, false, false ) );

		$coupon = new WC_Coupon();
		$coupon->set_code( $coupon_code );
		$coupon->set_discount_type( 'fixed_cart' );
		$coupon->set_amount( $credit_total );
		$coupon->set_individual_use( true );
		$coupon->set_usage_limit( 1 );
		$coupon->set_email_restrictions( array( $row['customer_email'] ) );
		$coupon->save();

		$merged_meta = self::merge_record_metadata(
			$row,
			array(
				'credit_resolution' => array(
					'coupon_code'   => $coupon_code,
					'base_amount'   => round( $base_amount, 2 ),
					'bonus_pct'     => round( $bonus_pct, 2 ),
					'credit_amount' => $credit_total,
					'currency'      => (string) $order->get_currency(),
					'issued_at'     => gmdate( 'Y-m-d H:i:s \U\T\C' ),
				),
			)
		);

		global $wpdb;
		$table = $wpdb->prefix . 'kintlora_returns';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->update(
			$table,
			array(
				'status'            => 'store_credit_issued',
				'resolution_type'   => 'offer_store_credit',
				'ai_recommendation' => $merged_meta,
			),
			array( 'id' => (int) $row['id'] ),
			array( '%s', '%s', '%s' ),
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

		$recipient = sanitize_email( (string) ( $row['customer_email'] ?? '' ) );
		if ( ! empty( $recipient ) ) {
			wp_mail(
				$recipient,
				sprintf(
					/* translators: %d: WooCommerce order ID */
					__( 'Your Instant Store Credit for Order #%d', 'kintlora-for-woocommerce' ),
					(int) $row['order_id']
				),
				sprintf(
						/* translators: 1: coupon code, 2: currency code, 3: formatted credit total, 4: formatted bonus amount in the same currency */
						__( "Hello,\n\nThank you for choosing store credit! Use code %1\$s at checkout for %2\$s %3\$s, including a bonus of %2\$s %4\$s.\n\nThis code is single-use and linked to your email address.", 'kintlora-for-woocommerce' ),
					$coupon_code,
					$order->get_currency(),
					number_format( $credit_total, 2 ),
						number_format( $credit_total - $base_amount, 2 )
				)
			);
		}

		return array(
			'coupon_code'  => $coupon_code,
			'credit_total' => $credit_total,
			'base_amount'  => $base_amount,
			'bonus_pct'    => $bonus_pct,
			'currency'     => $order->get_currency(),
		);
	}

	/**
	 * Calculate optional restocking / return handling fee for standard returns.
	 * Statutory EU 2023/2673 withdrawals are ALWAYS exempt from restocking fees.
	 *
	 * @param float  $base_amount     Gross refundable item total.
	 * @param string $reason          Return reason key.
	 * @param string $resolution_type Resolution type key.
	 * @return array{fee:float,net_refund:float,type:string,value:float}
	 */
	public static function calculate_restocking_fee( $base_amount, $reason = '', $resolution_type = '' ) {
		$gross = max( 0.0, round( (float) $base_amount, 2 ) );
		if ( 'eu_statutory_withdrawal' === (string) $reason || 'eu_withdrawal' === (string) $resolution_type ) {
			return array(
				'fee'        => 0.0,
				'net_refund' => $gross,
				'type'       => 'none',
				'value'      => 0.0,
			);
		}

		$type  = sanitize_key( (string) get_option( 'kintlora_restocking_fee_type', 'none' ) );
		$value = max( 0.0, (float) get_option( 'kintlora_restocking_fee_value', 0 ) );
		$fee   = 0.0;

		if ( 'percent' === $type && $value > 0 ) {
			$pct = min( 50.0, $value );
			$fee = round( $gross * ( $pct / 100 ), 2 );
		} elseif ( 'fixed' === $type && $value > 0 ) {
			$fee = round( min( $value, $gross ), 2 );
		} else {
			$type  = 'none';
			$value = 0.0;
		}

		$fee = min( $fee, $gross );

		return array(
			'fee'        => $fee,
			'net_refund' => max( 0.0, round( $gross - $fee, 2 ) ),
			'type'       => $type,
			'value'      => $value,
		);
	}

	/**
	 * Create a native WooCommerce refund via wc_create_refund() with proportional line-item restock,
	 * WooCommerce 11.3 strict line-item pre-validation safety, EU whole-order outbound shipping support,
	 * optional standard-return restocking fee deduction, and optional payment-gateway refund.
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

		$decimals  = wc_get_price_decimals();
		$remaining = round( (float) $order->get_remaining_refund_amount(), $decimals );
		if ( $remaining <= 0 ) {
			return array(
				'ok'      => false,
				'message' => __( 'This WooCommerce order has no remaining refundable balance.', 'kintlora-for-woocommerce' ),
			);
		}

		$row_reason       = (string) ( $row['reason'] ?? 'return' );
		$row_resolution   = (string) ( $row['resolution_type'] ?? '' );
		$is_eu_withdrawal = ( 'eu_statutory_withdrawal' === $row_reason || 'eu_withdrawal' === $row_resolution );

		$target_amount = isset( $row['return_amount'] ) && (float) $row['return_amount'] > 0
			? round( (float) $row['return_amount'], $decimals )
			: $remaining;

		$restock_enabled     = (bool) get_option( 'kintlora_refund_restock', 1 );
		$gateway_opt_in      = (bool) get_option( 'kintlora_refund_gateway', 0 );
		$eu_refund_shipping  = (bool) get_option( 'kintlora_eu_refund_shipping', 1 );

		// Build exact WooCommerce line_items array clamped to each line's remaining refundable totals (WC 11.3+ safe).
		$line_items          = array();
		$line_caps           = array();
		$order_items         = $order->get_items( 'line_item' );
		$stored_items        = ! empty( $row['items_json'] ) ? json_decode( (string) $row['items_json'], true ) : array();
		$computed_sum        = 0.0;
		$requested_qty_map   = array();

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

				$requested_qty_map[ $item_id ] = $refund_qty;

				$ratio               = $refund_qty / $orig_qty;
				$already_ref_net     = abs( (float) $order->get_total_refunded_for_item( $item_id ) );
				$remaining_item_net  = max( 0.0, round( (float) $wc_item->get_total() - $already_ref_net, $decimals ) );
				$item_net            = min( round( (float) $wc_item->get_total() * $ratio, $decimals ), $remaining_item_net );

				$raw_taxes     = $wc_item->get_taxes();
				$refund_taxes  = array();
				$item_tax_sum  = 0.0;

				if ( ! empty( $raw_taxes['total'] ) && is_array( $raw_taxes['total'] ) ) {
					foreach ( $raw_taxes['total'] as $tax_rate_id => $tax_amount ) {
						$already_ref_tax = abs( (float) $order->get_tax_refunded_for_item( $item_id, $tax_rate_id ) );
						$remaining_tax   = max( 0.0, round( (float) $tax_amount - $already_ref_tax, $decimals ) );
						$t               = min( round( (float) $tax_amount * $ratio, $decimals ), $remaining_tax );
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
				$line_caps[ $item_id ]   = $remaining_item_net;
			}
		}

		// For full-order EU 2023/2673 withdrawals, optionally include remaining standard outbound shipping.
		$shipping_refunded = 0.0;
		if ( $is_eu_withdrawal && $eu_refund_shipping && ! empty( $line_items ) ) {
			$is_full_remaining = true;
			foreach ( $order_items as $oid => $wc_item ) {
				$avail = max( 0, max( 1, (int) $wc_item->get_quantity() ) - abs( (int) $order->get_qty_refunded_for_item( $oid ) ) );
				if ( $avail > 0 && ( ! isset( $requested_qty_map[ $oid ] ) || $requested_qty_map[ $oid ] < $avail ) ) {
					$is_full_remaining = false;
					break;
				}
			}

			if ( $is_full_remaining ) {
				foreach ( $order->get_items( 'shipping' ) as $ship_id => $ship_item ) {
					$already_ship_net = abs( (float) $order->get_total_refunded_for_item( $ship_id, 'shipping' ) );
					$ship_net         = max( 0.0, round( (float) $ship_item->get_total() - $already_ship_net, $decimals ) );
					$ship_raw_taxes   = $ship_item->get_taxes();
					$ship_taxes       = array();
					$ship_tax_sum     = 0.0;

					if ( ! empty( $ship_raw_taxes['total'] ) && is_array( $ship_raw_taxes['total'] ) ) {
						foreach ( $ship_raw_taxes['total'] as $tax_rate_id => $tax_amount ) {
							$already_ship_tax = abs( (float) $order->get_tax_refunded_for_item( $ship_id, $tax_rate_id, 'shipping' ) );
							$st               = max( 0.0, round( (float) $tax_amount - $already_ship_tax, $decimals ) );
							if ( $st > 0 ) {
								$ship_taxes[ $tax_rate_id ] = $st;
								$ship_tax_sum              += $st;
							}
						}
					}

					if ( $ship_net > 0 || $ship_tax_sum > 0 ) {
						$line_items[ $ship_id ] = array(
							'qty'          => 0,
							'refund_total' => $ship_net,
							'refund_tax'   => $ship_taxes,
						);
						$line_caps[ $ship_id ]  = $ship_net;
						$shipping_refunded     += $ship_net + $ship_tax_sum;
						$computed_sum          += $ship_net + $ship_tax_sum;
					}
				}
			}
		}

		// Apply optional restocking fee on standard returns (never on statutory EU withdrawals).
		$gross_target = ( ! empty( $line_items ) && $computed_sum > 0 ) ? round( $computed_sum, $decimals ) : $target_amount;
		$fee_info     = self::calculate_restocking_fee( $gross_target, $row_reason, $row_resolution );
		$fee_applied  = $fee_info['fee'];

		$refund_amount = min( round( $fee_info['net_refund'], $decimals ), $remaining );
		if ( $refund_amount <= 0 ) {
			return array(
				'ok'      => false,
				'message' => __( 'Calculated refund amount after deductions is zero or negative. Please review your restocking fee or order balance.', 'kintlora-for-woocommerce' ),
			);
		}

		// Guarantee WooCommerce 11.3 strict invariant: sum(line_items totals + taxes) never exceeds $refund_amount.
		if ( ! empty( $line_items ) && $computed_sum > 0 && round( $computed_sum, $decimals ) > $refund_amount ) {
			$scale      = $refund_amount / $computed_sum;
			$scaled_sum = 0.0;

			foreach ( $line_items as $lid => &$ldata ) {
				$ldata['refund_total'] = round( (float) $ldata['refund_total'] * $scale, $decimals );
				$scaled_sum           += $ldata['refund_total'];
				if ( ! empty( $ldata['refund_tax'] ) && is_array( $ldata['refund_tax'] ) ) {
					foreach ( $ldata['refund_tax'] as $tid => $tval ) {
						$scaled_t                   = round( (float) $tval * $scale, $decimals );
						$ldata['refund_tax'][ $tid ] = $scaled_t;
						$scaled_sum                += $scaled_t;
					}
				}
			}
			unset( $ldata );

			$diff = round( $refund_amount - $scaled_sum, $decimals );
			if ( 0.0 !== $diff ) {
				foreach ( $line_items as $lid => &$ldata ) {
					$candidate = round( (float) $ldata['refund_total'] + $diff, $decimals );
					$cap       = isset( $line_caps[ $lid ] ) ? (float) $line_caps[ $lid ] : $candidate;
					if ( $candidate >= 0.0 && $candidate <= $cap ) {
						$ldata['refund_total'] = $candidate;
						$diff                  = 0.0;
						break;
					}
				}
				unset( $ldata );
			}

			// Final safety trim if rounding still leaves line sum slightly above $refund_amount.
			if ( $diff < 0.0 ) {
				$excess = abs( $diff );
				foreach ( $line_items as $lid => &$ldata ) {
					if ( $excess <= 0.0 ) {
						break;
					}
					$take                   = min( (float) $ldata['refund_total'], $excess );
					$ldata['refund_total']  = round( (float) $ldata['refund_total'] - $take, $decimals );
					$excess                 = round( $excess - $take, $decimals );
				}
				unset( $ldata );
			}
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

		$reason_parts = array(
			sprintf(
				/* translators: 1: Kintlora return ID, 2: return reason */
				__( 'Kintlora Return #%1$d (%2$s)', 'kintlora-for-woocommerce' ),
				(int) $row['id'],
				sanitize_text_field( $row_reason )
			),
		);
		if ( $fee_applied > 0 ) {
			$reason_parts[] = sprintf(
				/* translators: 1: currency code, 2: formatted fee amount */
				__( 'Less restocking fee %1$s %2$s', 'kintlora-for-woocommerce' ),
				$order->get_currency(),
				number_format( $fee_applied, 2 )
			);
		}
		if ( $shipping_refunded > 0 ) {
			$reason_parts[] = sprintf(
				/* translators: 1: currency code, 2: formatted shipping amount */
				__( 'Includes EU outbound shipping %1$s %2$s', 'kintlora-for-woocommerce' ),
				$order->get_currency(),
				number_format( $shipping_refunded, 2 )
			);
		}
		$reason_text = implode( ' · ', $reason_parts );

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

		$refund_id      = (int) $refund->get_id();
		$items_subtotal = round( max( 0.0, $gross_target - $shipping_refunded ), $decimals );
		$merged_meta    = self::merge_record_metadata(
			$row,
			array(
				'refund_resolution' => array(
					'refund_id'         => $refund_id,
					'items_subtotal'    => $items_subtotal,
					'gross_amount'      => round( $gross_target, $decimals ),
					'shipping_refunded' => round( $shipping_refunded, $decimals ),
					'restocking_fee'    => round( $fee_applied, $decimals ),
					'net_refund'        => round( $refund_amount, $decimals ),
					'currency'          => (string) $order->get_currency(),
					'restocked'         => (bool) ( $restock_enabled && ! empty( $line_items ) ),
					'gateway_refunded'  => (bool) $attempt_gateway_refund,
					'refunded_at'       => gmdate( 'Y-m-d H:i:s \U\T\C' ),
				),
			)
		);

		global $wpdb;
		$table = $wpdb->prefix . 'kintlora_returns';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->update(
			$table,
			array(
				'status'            => 'refunded',
				'resolution_type'   => $attempt_gateway_refund ? 'wc_gateway_refund' : 'wc_manual_refund',
				'refund_id'         => $refund_id,
				'ai_recommendation' => $merged_meta,
			),
			array( 'id' => (int) $row['id'] ),
			array( '%s', '%s', '%d', '%s' ),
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
	 * @param string $status   Notification event ('approved', 'auto_approved', 'rejected', or 'refunded').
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

		if ( 'approved' === $status || 'auto_approved' === $status ) {
			$subject = sprintf(
				/* translators: 1: site name, 2: order ID */
				__( '[%1$s] Your Return Request for Order #%2$d Has Been Approved', 'kintlora-for-woocommerce' ),
				$site_name,
				$order_id
			);
			$body = sprintf(
				'auto_approved' === $status
					/* translators: 1: order ID, 2: site name */
					? __( "Your return request for order #%1\$d has been approved. If you have questions about your return, reply to this email.\n\n%2\$s", 'kintlora-for-woocommerce' )
					/* translators: 1: order ID, 2: site name */
					: __( "Hello,\n\nGood news! Your return request for Order #%1\$d has been approved by our team.\n\nWe will follow up shortly with return instructions and refund confirmation.\n\nBest regards,\n%2\$s", 'kintlora-for-woocommerce' ),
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
