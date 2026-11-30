<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Order status & shipment tracking (WISMO) helper.
 * Reads standard tracking meta from WooCommerce Shipment Tracking, Advanced Shipment Tracking (AST),
 * AfterShip, generic custom meta, and Kintlora's built-in HPOS-compatible order tracking metabox.
 */
class Kintlora_Tracking {

	const META_NUMBER   = '_kintlora_tracking_number';
	const META_PROVIDER = '_kintlora_tracking_provider';
	const META_URL      = '_kintlora_tracking_url';
	const META_SHIPPED  = '_kintlora_date_shipped';

	public static function init() {
		add_action( 'add_meta_boxes', array( __CLASS__, 'register_meta_box' ) );
		add_action( 'woocommerce_process_shop_order_meta', array( __CLASS__, 'save_meta_box' ), 20, 2 );
	}

	/**
	 * Register lightweight HPOS-compatible shipment tracking metabox on WooCommerce order edit screens.
	 */
	public static function register_meta_box() {
		$screens = array( 'shop_order' );
		if ( class_exists( '\Automattic\WooCommerce\Internal\DataStores\Orders\CustomOrdersTableController' ) && function_exists( 'wc_get_page_screen_id' ) ) {
			$hpos_screen = wc_get_page_screen_id( 'shop-order' );
			if ( ! empty( $hpos_screen ) ) {
				$screens[] = $hpos_screen;
			}
		}

		foreach ( array_unique( $screens ) as $screen ) {
			add_meta_box(
				'kintlora_shipment_tracking',
				__( 'Kintlora Shipment Tracking (WISMO)', 'kintlora-for-woocommerce' ),
				array( __CLASS__, 'render_meta_box' ),
				$screen,
				'side',
				'default'
			);
		}
	}

	/**
	 * Render side metabox on both legacy CPT and HPOS order edit screens.
	 *
	 * @param WP_Post|WC_Order $post_or_order Order object or post.
	 */
	public static function render_meta_box( $post_or_order ) {
		$order = $post_or_order instanceof WC_Order ? $post_or_order : wc_get_order( $post_or_order->ID );
		if ( ! $order ) {
			return;
		}

		$provider = (string) $order->get_meta( self::META_PROVIDER, true );
		$number   = (string) $order->get_meta( self::META_NUMBER, true );
		$url      = (string) $order->get_meta( self::META_URL, true );
		$shipped  = (string) $order->get_meta( self::META_SHIPPED, true );

		wp_nonce_field( 'kintlora_save_tracking_meta', 'kintlora_tracking_nonce' );
		?>
		<p style="margin-top:0;font-size:12px;color:#4b5563;">
			<?php echo esc_html__( 'Shown to buyers inside [kintlora_portal]. Also auto-reads WooCommerce Shipment Tracking, AST, and AfterShip.', 'kintlora-for-woocommerce' ); ?>
		</p>
		<p>
			<label for="kintlora_tracking_provider"><strong><?php echo esc_html__( 'Carrier / Provider', 'kintlora-for-woocommerce' ); ?></strong></label><br>
			<input type="text" id="kintlora_tracking_provider" name="kintlora_tracking_provider" value="<?php echo esc_attr( $provider ); ?>" placeholder="UPS, FedEx, DHL, USPS, Yamato..." style="width:100%;">
		</p>
		<p>
			<label for="kintlora_tracking_number"><strong><?php echo esc_html__( 'Tracking Number', 'kintlora-for-woocommerce' ); ?></strong></label><br>
			<input type="text" id="kintlora_tracking_number" name="kintlora_tracking_number" value="<?php echo esc_attr( $number ); ?>" style="width:100%;">
		</p>
		<p>
			<label for="kintlora_tracking_url"><strong><?php echo esc_html__( 'Custom Tracking URL (Optional)', 'kintlora-for-woocommerce' ); ?></strong></label><br>
			<input type="url" id="kintlora_tracking_url" name="kintlora_tracking_url" value="<?php echo esc_attr( $url ); ?>" placeholder="https://..." style="width:100%;">
		</p>
		<p style="margin-bottom:0;">
			<label for="kintlora_date_shipped"><strong><?php echo esc_html__( 'Shipped Date (Optional)', 'kintlora-for-woocommerce' ); ?></strong></label><br>
			<input type="date" id="kintlora_date_shipped" name="kintlora_date_shipped" value="<?php echo esc_attr( $shipped ); ?>" style="width:100%;">
		</p>
		<?php
	}

	/**
	 * Save tracking fields using WC_Order CRUD so it works cleanly on both HPOS and legacy post meta.
	 *
	 * @param int           $order_id Order ID.
	 * @param WC_Order|null $order    Order object (passed by HPOS / WC 8+).
	 */
	public static function save_meta_box( $order_id, $order = null ) {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		if ( ! isset( $_POST['kintlora_tracking_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['kintlora_tracking_nonce'] ) ), 'kintlora_save_tracking_meta' ) ) {
			return;
		}

		$wc_order = $order instanceof WC_Order ? $order : wc_get_order( $order_id );
		if ( ! $wc_order ) {
			return;
		}

		$provider = isset( $_POST['kintlora_tracking_provider'] ) ? sanitize_text_field( wp_unslash( $_POST['kintlora_tracking_provider'] ) ) : '';
		$number   = isset( $_POST['kintlora_tracking_number'] ) ? sanitize_text_field( wp_unslash( $_POST['kintlora_tracking_number'] ) ) : '';
		$url      = isset( $_POST['kintlora_tracking_url'] ) ? esc_url_raw( wp_unslash( $_POST['kintlora_tracking_url'] ) ) : '';
		$shipped  = isset( $_POST['kintlora_date_shipped'] ) ? sanitize_text_field( wp_unslash( $_POST['kintlora_date_shipped'] ) ) : '';

		if ( '' !== $number ) {
			$wc_order->update_meta_data( self::META_PROVIDER, $provider );
			$wc_order->update_meta_data( self::META_NUMBER, $number );
			$wc_order->update_meta_data( self::META_URL, $url );
			$wc_order->update_meta_data( self::META_SHIPPED, $shipped );
		} else {
			$wc_order->delete_meta_data( self::META_PROVIDER );
			$wc_order->delete_meta_data( self::META_NUMBER );
			$wc_order->delete_meta_data( self::META_URL );
			$wc_order->delete_meta_data( self::META_SHIPPED );
		}

		$wc_order->save_meta_data();
	}

	/**
	 * Build a carrier tracking URL from provider name + tracking number when no custom URL is stored.
	 *
	 * @param string $provider        Carrier name.
	 * @param string $tracking_number Tracking code.
	 * @param string $custom_url      Explicit tracking link if stored.
	 * @return string
	 */
	public static function build_tracking_url( $provider, $tracking_number, $custom_url = '' ) {
		if ( ! empty( $custom_url ) && preg_match( '#^https?://#i', $custom_url ) ) {
			return esc_url_raw( $custom_url );
		}

		$num = rawurlencode( trim( (string) $tracking_number ) );
		if ( '' === $num ) {
			return '';
		}

		$p = strtolower( trim( (string) $provider ) );

		if ( false !== strpos( $p, 'ups' ) ) {
			return 'https://www.ups.com/track?tracknum=' . $num;
		}
		if ( false !== strpos( $p, 'fedex' ) ) {
			return 'https://www.fedex.com/fedextrack/?trknbr=' . $num;
		}
		if ( false !== strpos( $p, 'usps' ) ) {
			return 'https://tools.usps.com/go/TrackConfirmAction?tLabels=' . $num;
		}
		if ( false !== strpos( $p, 'dhl' ) ) {
			return 'https://www.dhl.com/global-en/home/tracking.html?tracking-id=' . $num;
		}
		if ( false !== strpos( $p, 'royal' ) ) {
			return 'https://www.royalmail.com/track-your-item#/tracking-results/' . $num;
		}
		if ( false !== strpos( $p, 'yamato' ) || false !== strpos( $p, 'kuroneko' ) ) {
			return 'https://jizen.kuronekoyamato.co.jp/jizen/servlet/crjz.b.NQ0010?id=' . $num;
		}
		if ( false !== strpos( $p, 'japan post' ) || false !== strpos( $p, 'jp post' ) ) {
			return 'https://trackings.post.japanpost.jp/services/srv/search/?requestNo1=' . $num . '&locale=en';
		}
		if ( false !== strpos( $p, 'sagawa' ) ) {
			return 'https://k2k.sagawa-exp.co.jp/p/web/okurijosearch.do?okurijoNo=' . $num;
		}
		if ( false !== strpos( $p, 'canada' ) ) {
			return 'https://www.canadapost-postescanada.ca/track-reperage/en#/search?searchFor=' . $num;
		}
		if ( false !== strpos( $p, 'australia' ) || false !== strpos( $p, 'auspost' ) ) {
			return 'https://auspost.com.au/mypost/track/#/details/' . $num;
		}
		if ( false !== strpos( $p, 'dpd' ) ) {
			return 'https://tracking.dpd.de/status/en_US/parcel/' . $num;
		}
		if ( false !== strpos( $p, 'evri' ) || false !== strpos( $p, 'hermes' ) ) {
			return 'https://www.evri.com/track-a-parcel/' . $num;
		}

		return '';
	}

	/**
	 * Collect normalized tracking items from common WooCommerce tracking plugins + Kintlora meta.
	 *
	 * @param WC_Order $order WooCommerce order.
	 * @return array<int, array<string, string>>
	 */
	public static function get_order_tracking( WC_Order $order ) {
		$items = array();
		$seen  = array();

		$add_item = function ( $provider, $number, $url = '', $date_shipped = '' ) use ( &$items, &$seen ) {
			$clean_num = sanitize_text_field( (string) $number );
			if ( '' === $clean_num ) {
				return;
			}
			$key = strtolower( $clean_num );
			if ( isset( $seen[ $key ] ) ) {
				return;
			}
			$seen[ $key ]   = true;
			$clean_provider = sanitize_text_field( (string) $provider );
			if ( '' === $clean_provider ) {
				$clean_provider = __( 'Carrier', 'kintlora-for-woocommerce' );
			}

			$clean_date = '';
			if ( is_numeric( $date_shipped ) && (int) $date_shipped > 0 ) {
				$clean_date = gmdate( 'Y-m-d', (int) $date_shipped );
			} elseif ( ! empty( $date_shipped ) ) {
				$clean_date = sanitize_text_field( (string) $date_shipped );
			}

			$items[] = array(
				'provider'        => $clean_provider,
				'tracking_number' => $clean_num,
				'tracking_url'    => self::build_tracking_url( $clean_provider, $clean_num, (string) $url ),
				'date_shipped'    => $clean_date,
			);
		};

		// 1. Official WooCommerce Shipment Tracking & Advanced Shipment Tracking (AST / Zorem).
		$wc_st = $order->get_meta( '_wc_shipment_tracking_items', true );
		if ( is_array( $wc_st ) ) {
			foreach ( $wc_st as $entry ) {
				if ( ! is_array( $entry ) ) {
					continue;
				}
				$provider = ! empty( $entry['custom_tracking_provider'] )
					? $entry['custom_tracking_provider']
					: ( $entry['tracking_provider'] ?? '' );
				$add_item(
					$provider,
					$entry['tracking_number'] ?? '',
					$entry['custom_tracking_link'] ?? '',
					$entry['date_shipped'] ?? ''
				);
			}
		}

		// 2. AfterShip WooCommerce plugin meta.
		$aftership_items = $order->get_meta( '_aftership_tracking_items', true );
		if ( is_array( $aftership_items ) ) {
			foreach ( $aftership_items as $entry ) {
				if ( ! is_array( $entry ) ) {
					continue;
				}
				$add_item(
					$entry['slug'] ?? ( $entry['tracking_provider_name'] ?? '' ),
					$entry['tracking_number'] ?? '',
					$entry['tracking_link'] ?? '',
					$entry['date_shipped'] ?? ''
				);
			}
		}
		$aftership_single = $order->get_meta( '_aftership_tracking_number', true );
		if ( ! empty( $aftership_single ) ) {
			$add_item(
				$order->get_meta( '_aftership_tracking_provider_name', true ),
				$aftership_single,
				'',
				''
			);
		}

		// 3. Kintlora built-in order tracking fields.
		$kl_num = $order->get_meta( self::META_NUMBER, true );
		if ( ! empty( $kl_num ) ) {
			$add_item(
				$order->get_meta( self::META_PROVIDER, true ),
				$kl_num,
				$order->get_meta( self::META_URL, true ),
				$order->get_meta( self::META_SHIPPED, true )
			);
		}

		// 4. Generic custom tracking meta fallback.
		$generic_num = $order->get_meta( '_tracking_number', true );
		if ( ! empty( $generic_num ) ) {
			$add_item(
				$order->get_meta( '_tracking_provider', true ),
				$generic_num,
				$order->get_meta( '_tracking_url', true ),
				''
			);
		}

		/**
		 * Filter the normalized shipment tracking list displayed inside [kintlora_portal].
		 *
		 * @param array    $items Normalized tracking entries.
		 * @param WC_Order $order WooCommerce order.
		 */
		return apply_filters( 'kintlora_order_tracking_items', $items, $order );
	}
}
