<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Lightweight anti-bot & rate-limiting guard for public REST endpoints and shortcodes.
 * Always enforces IP transient rate limiting and hidden honeypot checks locally with zero external requests.
 * Optionally supports Cloudflare Turnstile verification only when merchant configures both Site Key and Secret Key.
 */
class Kintlora_Security {

	const HONEYPOT_FIELD = 'kl_website';

	/**
	 * Whether optional Cloudflare Turnstile verification is configured by the merchant.
	 *
	 * @return bool
	 */
	public static function is_turnstile_enabled() {
		$site_key   = trim( (string) get_option( 'kintlora_turnstile_site_key', '' ) );
		$secret_key = trim( (string) get_option( 'kintlora_turnstile_secret_key', '' ) );
		return '' !== $site_key && '' !== $secret_key;
	}

	/**
	 * Return configured Cloudflare Turnstile site key.
	 *
	 * @return string
	 */
	public static function get_turnstile_site_key() {
		return trim( (string) get_option( 'kintlora_turnstile_site_key', '' ) );
	}

	/**
	 * Enqueue official Cloudflare Turnstile script only when enabled by the merchant.
	 */
	public static function enqueue_turnstile_if_enabled() {
		if ( ! self::is_turnstile_enabled() ) {
			return;
		}
		// phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion
		wp_enqueue_script(
			'kintlora-cf-turnstile',
			'https://challenges.cloudflare.com/turnstile/v0/api.js',
			array(),
			null,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
	}

	/**
	 * Render an off-screen honeypot input invisible to human shoppers.
	 *
	 * @param string $id_prefix Unique prefix for the input ID.
	 */
	public static function render_honeypot_field( $id_prefix = 'kl' ) {
		$input_id = sanitize_html_class( $id_prefix . '-website-hp' );
		?>
		<div style="position:absolute;left:-9999px;top:auto;width:1px;height:1px;overflow:hidden;" aria-hidden="true">
			<label for="<?php echo esc_attr( $input_id ); ?>"><?php echo esc_html__( 'Website', 'kintlora-for-woocommerce' ); ?></label>
			<input id="<?php echo esc_attr( $input_id ); ?>" name="<?php echo esc_attr( self::HONEYPOT_FIELD ); ?>" type="text" value="" tabindex="-1" autocomplete="off">
		</div>
		<?php
	}

	/**
	 * Render Cloudflare Turnstile widget container when configured.
	 */
	public static function render_turnstile_widget() {
		if ( ! self::is_turnstile_enabled() ) {
			return;
		}
		?>
		<div class="kintlora-turnstile-wrap" style="margin:12px 0;">
			<div class="cf-turnstile" data-sitekey="<?php echo esc_attr( self::get_turnstile_site_key() ); ?>"></div>
		</div>
		<?php
	}

	/**
	 * Resolve a sanitized client IP string for rate-limit bucketing.
	 *
	 * @return string
	 */
	public static function get_client_ip() {
		$candidates = array();
		if ( ! empty( $_SERVER['HTTP_CF_CONNECTING_IP'] ) ) {
			$candidates[] = sanitize_text_field( wp_unslash( $_SERVER['HTTP_CF_CONNECTING_IP'] ) );
		}
		if ( ! empty( $_SERVER['REMOTE_ADDR'] ) ) {
			$candidates[] = sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) );
		}

		foreach ( $candidates as $raw ) {
			$ip = trim( $raw );
			if ( filter_var( $ip, FILTER_VALIDATE_IP ) ) {
				return $ip;
			}
		}

		return 'unknown';
	}

	/**
	 * Validate honeypot, per-IP transient rate limit, and optional Cloudflare Turnstile token.
	 *
	 * @param WP_REST_Request $request          Incoming REST request.
	 * @param string          $bucket           Rate-limit bucket name.
	 * @param int             $max_requests     Maximum requests per window.
	 * @param int             $window_seconds   Window duration in seconds.
	 * @param bool            $verify_turnstile Whether to verify Turnstile when configured.
	 * @return true|WP_Error
	 */
	public static function guard_public_request( WP_REST_Request $request, $bucket = 'default', $max_requests = 15, $window_seconds = 60, $verify_turnstile = false ) {
		// 1. Honeypot check: human users never fill this off-screen field.
		$honeypot = trim( (string) $request->get_param( self::HONEYPOT_FIELD ) );
		if ( '' !== $honeypot ) {
			return new WP_Error(
				'kintlora_bot_detected',
				__( 'Unable to process this request.', 'kintlora-for-woocommerce' ),
				array( 'status' => 400 )
			);
		}

		// 2. Lightweight per-IP transient rate limiting.
		$ip       = self::get_client_ip();
		$key      = 'kl_rl_' . substr( md5( $bucket . '|' . $ip ), 0, 20 );
		$record   = get_transient( $key );
		$now      = time();
		$window   = max( 10, (int) $window_seconds );
		$limit    = max( 1, (int) $max_requests );
		$count    = 0;
		$reset_at = $now + $window;

		if ( is_array( $record ) && isset( $record['count'], $record['reset_at'] ) && (int) $record['reset_at'] > $now ) {
			$count    = (int) $record['count'];
			$reset_at = (int) $record['reset_at'];
		}

		if ( $count >= $limit ) {
			return new WP_Error(
				'kintlora_rate_limited',
				__( 'Too many requests. Please wait a minute and try again.', 'kintlora-for-woocommerce' ),
				array( 'status' => 429 )
			);
		}

		set_transient(
			$key,
			array(
				'count'    => $count + 1,
				'reset_at' => $reset_at,
			),
			max( 1, $reset_at - $now )
		);

		// 3. Optional Cloudflare Turnstile verification (only when both keys are saved by merchant).
		if ( $verify_turnstile && self::is_turnstile_enabled() ) {
			$token = sanitize_text_field( (string) $request->get_param( 'turnstile_token' ) );
			if ( '' === $token ) {
				return new WP_Error(
					'kintlora_turnstile_missing',
					__( 'Please complete the security verification check and try again.', 'kintlora-for-woocommerce' ),
					array( 'status' => 400 )
				);
			}

			$secret = trim( (string) get_option( 'kintlora_turnstile_secret_key', '' ) );
			$res    = wp_remote_post(
				'https://challenges.cloudflare.com/turnstile/v0/siteverify',
				array(
					'timeout' => 10,
					'body'    => array(
						'secret'   => $secret,
						'response' => $token,
						'remoteip' => 'unknown' !== $ip ? $ip : '',
					),
				)
			);

			if ( is_wp_error( $res ) ) {
				return new WP_Error(
					'kintlora_turnstile_unavailable',
					__( 'Security verification could not be completed right now. Please try again.', 'kintlora-for-woocommerce' ),
					array( 'status' => 503 )
				);
			}

			$body = json_decode( (string) wp_remote_retrieve_body( $res ), true );
			if ( ! is_array( $body ) || empty( $body['success'] ) ) {
				return new WP_Error(
					'kintlora_turnstile_failed',
					__( 'Security verification failed. Please refresh and try again.', 'kintlora-for-woocommerce' ),
					array( 'status' => 403 )
				);
			}
		}

		return true;
	}

	/**
	 * Safely log unexpected runtime errors to WooCommerce logger without breaking storefront/checkout flows.
	 *
	 * @param string    $context Context label.
	 * @param Throwable $e       Thrown exception/error.
	 */
	public static function log_exception( $context, $e ) {
		if ( function_exists( 'wc_get_logger' ) ) {
			wc_get_logger()->error(
				sprintf( '[%s] %s', (string) $context, $e->getMessage() ),
				array( 'source' => 'kintlora-for-woocommerce' )
			);
		}
	}
}
