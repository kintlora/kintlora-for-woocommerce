<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Security, cryptographic order-ownership authorization, anti-bot, and rate-limiting guard
 * for Kintlora REST API endpoints and shortcodes.
 *
 * Authorization model for order-scoped REST endpoints:
 * 1. Authenticated WordPress user who owns the order (customer_id === current user) or manages WooCommerce.
 * 2. Cryptographic WooCommerce order key (wc_order_...) paired with the order's billing email.
 * 3. One-time 6-digit email verification code (OTP) sent to the order's billing email, exchanged for
 *    a short-lived, scope-bound, server-verified session token.
 */
class Kintlora_Security {

	const HONEYPOT_FIELD      = 'kintlora_website';
	const OTP_TTL_SECONDS     = 900;  // 15 minutes.
	const OTP_MAX_ATTEMPTS    = 5;
	const OTP_RESEND_COOLDOWN = 60;   // 60 seconds between codes per order.
	const OTP_HOURLY_LIMIT    = 5;    // Max verification emails per hour per order.
	const SESSION_TTL_SECONDS = 1800; // 30 minutes.

	/**
	 * Per-request map of freshly minted session tokens (keyed by spl_object_id( $request )).
	 *
	 * @var array<int, string>
	 */
	private static $issued_session_tokens = array();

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
	 * Uses REMOTE_ADDR by default so untrusted proxy headers cannot spoof rate limits.
	 *
	 * @return string
	 */
	public static function get_client_ip() {
		$ip = 'unknown';
		if ( ! empty( $_SERVER['REMOTE_ADDR'] ) ) {
			$raw = trim( sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) );
			if ( filter_var( $raw, FILTER_VALIDATE_IP ) ) {
				$ip = $raw;
			}
		}

		/**
		 * Filter the resolved client IP used for Kintlora rate limiting.
		 * Sites explicitly behind a trusted reverse proxy (e.g. Cloudflare) may override this safely.
		 *
		 * @param string $ip Sanitized client IP address.
		 */
		$filtered = apply_filters( 'kintlora_client_ip', $ip );
		if ( is_string( $filtered ) && filter_var( trim( $filtered ), FILTER_VALIDATE_IP ) ) {
			return trim( $filtered );
		}

		return $ip;
	}

	/**
	 * Compute an HMAC-SHA256 digest of a secret credential using WordPress auth salt.
	 *
	 * @param string $secret Raw secret value.
	 * @return string
	 */
	private static function hash_secret( $secret ) {
		return hash_hmac( 'sha256', (string) $secret, wp_salt( 'auth' ) );
	}

	/**
	 * Normalize authorization scope string.
	 *
	 * @param string $scope Raw scope.
	 * @return string
	 */
	public static function normalize_scope( $scope ) {
		$clean = sanitize_key( (string) $scope );
		return 'eu_withdrawal' === $clean ? 'eu_withdrawal' : 'portal';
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
		$key      = 'kintlora_rl_' . substr( hash( 'sha256', $bucket . '|' . $ip ), 0, 20 );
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
			$res    = wp_safe_remote_post(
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
	 * Generate and email a one-time 6-digit verification code to the order's actual billing email.
	 * Enforces per-order cooldown and hourly caps silently to prevent email flooding or enumeration.
	 *
	 * @param WC_Order $order WooCommerce order.
	 * @param string   $scope Authorization scope ('portal' or 'eu_withdrawal').
	 * @return bool Whether an email was dispatched.
	 */
	public static function send_order_verification_code( WC_Order $order, $scope = 'portal' ) {
		$order_id    = (int) $order->get_id();
		$order_email = sanitize_email( (string) $order->get_billing_email() );
		$scope       = self::normalize_scope( $scope );

		if ( ! $order_id || '' === $order_email ) {
			return false;
		}

		// Per-order cooldown (60 seconds), per-order hourly cap, and per-email cooldown/hourly cap.
		$cd_key = 'kintlora_otp_cd_' . $order_id;
		if ( false !== get_transient( $cd_key ) ) {
			return false;
		}

		$hr_key   = 'kintlora_otp_hr_' . $order_id;
		$hr_count = (int) get_transient( $hr_key );
		if ( $hr_count >= self::OTP_HOURLY_LIMIT ) {
			return false;
		}

		$email_hash  = substr( hash( 'sha256', strtolower( $order_email ) ), 0, 20 );
		$em_cd_key   = 'kintlora_otp_ecd_' . $email_hash;
		$em_hr_key   = 'kintlora_otp_ehr_' . $email_hash;
		$em_hr_count = (int) get_transient( $em_hr_key );
		if ( false !== get_transient( $em_cd_key ) || $em_hr_count >= ( self::OTP_HOURLY_LIMIT * 2 ) ) {
			return false;
		}

		try {
			$code = str_pad( (string) random_int( 0, 999999 ), 6, '0', STR_PAD_LEFT );
		} catch ( \Throwable $e ) {
			self::log_exception( 'otp_random_int', $e );
			return false;
		}

		$otp_key = 'kintlora_otp_' . $order_id . '_' . $scope;
		set_transient(
			$otp_key,
			array(
				'code_hash'  => self::hash_secret( $code ),
				'email'      => strtolower( $order_email ),
				'attempts'   => 0,
				'expires_at' => time() + self::OTP_TTL_SECONDS,
			),
			self::OTP_TTL_SECONDS
		);

		set_transient( $cd_key, 1, self::OTP_RESEND_COOLDOWN );
		set_transient( $hr_key, $hr_count + 1, HOUR_IN_SECONDS );
		set_transient( $em_cd_key, 1, 30 );
		set_transient( $em_hr_key, $em_hr_count + 1, HOUR_IN_SECONDS );

		$site_name = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$purpose   = 'eu_withdrawal' === $scope
			? __( 'EU contract withdrawal request', 'kintlora-for-woocommerce' )
			: __( 'order tracking / return request', 'kintlora-for-woocommerce' );

		$subject = sprintf(
			/* translators: 1: site name, 2: WooCommerce order ID */
			__( '[%1$s] Your Verification Code for Order #%2$d', 'kintlora-for-woocommerce' ),
			$site_name,
			$order_id
		);

		$body = sprintf(
			/* translators: 1: request purpose, 2: order ID, 3: 6-digit verification code, 4: minutes valid, 5: site name */
			__( "Hello,\n\nUse the following 6-digit verification code to continue your %1\$s for Order #%2\$d:\n\n%3\$s\n\nThis code is single-use and expires in %4\$d minutes.\n\nIf you did not request this code, you can safely ignore this email — no changes have been made to your order.\n\nBest regards,\n%5\$s", 'kintlora-for-woocommerce' ),
			$purpose,
			$order_id,
			$code,
			(int) ( self::OTP_TTL_SECONDS / 60 ),
			$site_name
		);

		return (bool) wp_mail( $order_email, $subject, $body );
	}

	/**
	 * Issue a short-lived, cryptographically random, scope-bound session token for a verified order.
	 *
	 * @param int    $order_id Order ID.
	 * @param string $email    Billing email.
	 * @param string $scope    Scope ('portal' or 'eu_withdrawal').
	 * @return string
	 */
	public static function issue_order_session_token( $order_id, $email, $scope ) {
		$order_id = absint( $order_id );
		$email    = strtolower( sanitize_email( (string) $email ) );
		$scope    = self::normalize_scope( $scope );

		try {
			$token = bin2hex( random_bytes( 32 ) );
		} catch ( \Throwable $e ) {
			$token = wp_generate_password( 48, false, false );
		}

		$transient_key = 'kintlora_sess_' . substr( hash( 'sha256', $token ), 0, 24 );
		set_transient(
			$transient_key,
			array(
				'token_hash' => self::hash_secret( $token ),
				'order_id'   => $order_id,
				'email'      => $email,
				'scope'      => $scope,
			),
			self::SESSION_TTL_SECONDS
		);

		return $token;
	}

	/**
	 * Verify a short-lived order session token against order ID, billing email, and scope.
	 *
	 * @param string $token    Raw access token.
	 * @param int    $order_id Order ID.
	 * @param string $email    Billing email.
	 * @param string $scope    Scope ('portal' or 'eu_withdrawal').
	 * @return bool
	 */
	public static function verify_order_session_token( $token, $order_id, $email, $scope ) {
		$token = trim( (string) $token );
		if ( strlen( $token ) < 32 ) {
			return false;
		}

		$transient_key = 'kintlora_sess_' . substr( hash( 'sha256', $token ), 0, 24 );
		$record        = get_transient( $transient_key );
		if ( ! is_array( $record ) || empty( $record['token_hash'] ) ) {
			return false;
		}

		$expected_order = absint( $order_id );
		$expected_email = strtolower( sanitize_email( (string) $email ) );
		$expected_scope = self::normalize_scope( $scope );

		return (int) ( $record['order_id'] ?? 0 ) === $expected_order
			&& (string) ( $record['email'] ?? '' ) === $expected_email
			&& (string) ( $record['scope'] ?? '' ) === $expected_scope
			&& hash_equals( (string) $record['token_hash'], self::hash_secret( $token ) );
	}

	/**
	 * Extract access token from either the X-Kintlora-Token header or access_token param.
	 *
	 * @param WP_REST_Request $request Incoming REST request.
	 * @return string
	 */
	private static function extract_access_token( WP_REST_Request $request ) {
		$header = trim( (string) $request->get_header( 'X-Kintlora-Token' ) );
		if ( '' !== $header ) {
			return sanitize_text_field( $header );
		}
		return sanitize_text_field( (string) $request->get_param( 'access_token' ) );
	}

	/**
	 * Return the session token minted during permission_callback for this REST request, if any.
	 *
	 * @param WP_REST_Request $request Current REST request.
	 * @return string
	 */
	public static function get_issued_session_token( WP_REST_Request $request ) {
		$id = spl_object_id( $request );
		return isset( self::$issued_session_tokens[ $id ] ) ? (string) self::$issued_session_tokens[ $id ] : '';
	}

	/**
	 * Revoke the session token attached to a completed write request so it cannot be reused.
	 *
	 * @param WP_REST_Request $request Current REST request.
	 */
	public static function revoke_request_session_token( WP_REST_Request $request ) {
		$token = self::extract_access_token( $request );
		if ( strlen( $token ) >= 32 ) {
			delete_transient( 'kintlora_sess_' . substr( hash( 'sha256', $token ), 0, 24 ) );
		}
	}

	/**
	 * Verify cryptographic order ownership inside a REST route permission_callback.
	 * Never trusts order_id + billing_email alone.
	 *
	 * @param WP_REST_Request $request        Incoming REST request.
	 * @param string          $scope          Scope ('portal' or 'eu_withdrawal').
	 * @param bool            $allow_otp_mint Whether a 6-digit OTP may be redeemed and exchanged for a session token.
	 * @param string          $rate_bucket    Rate-limit bucket name.
	 * @param int             $rate_limit     Max requests per 60s window.
	 * @return true|WP_Error
	 */
	private static function verify_order_request_permission( WP_REST_Request $request, $scope, $allow_otp_mint, $rate_bucket, $rate_limit ) {
		$scope             = self::normalize_scope( $scope );
		$verification_code = (string) preg_replace( '/\D+/', '', (string) $request->get_param( 'verification_code' ) );
		$access_token      = self::extract_access_token( $request );
		$order_key         = sanitize_text_field( (string) $request->get_param( 'order_key' ) );

		// When Turnstile is enabled, verify on direct lookup attempts that did not already pass Turnstile via /verification/send.
		$verify_turnstile = $allow_otp_mint && '' === $verification_code && '' === $access_token;
		$guard            = self::guard_public_request( $request, $rate_bucket, $rate_limit, 60, $verify_turnstile );
		if ( is_wp_error( $guard ) ) {
			return $guard;
		}

		$order_id = absint( $request->get_param( 'order_id' ) );
		$email    = sanitize_email( (string) $request->get_param( 'email' ) );

		if ( ! $order_id || '' === $email ) {
			return new WP_Error(
				'invalid_input',
				__( 'Order number and billing email are required.', 'kintlora-for-woocommerce' ),
				array( 'status' => 400 )
			);
		}

		$order         = wc_get_order( $order_id );
		$email_matches = ( $order instanceof WC_Order ) && strtolower( (string) $order->get_billing_email() ) === strtolower( $email );

		// 1. Authenticated WooCommerce store manager.
		if ( is_user_logged_in() && current_user_can( 'manage_woocommerce' ) ) {
			if ( $allow_otp_mint && $email_matches ) {
				self::$issued_session_tokens[ spl_object_id( $request ) ] = self::issue_order_session_token( $order_id, $email, $scope );
			}
			return true;
		}

		// 2. Authenticated WordPress customer who owns this WooCommerce order.
		if ( is_user_logged_in() && $email_matches && (int) $order->get_customer_id() === get_current_user_id() ) {
			if ( $allow_otp_mint ) {
				self::$issued_session_tokens[ spl_object_id( $request ) ] = self::issue_order_session_token( $order_id, $email, $scope );
			}
			return true;
		}

		// 3. WooCommerce native cryptographic order key (from customer email / Thank-You page link).
		if ( '' !== $order_key ) {
			$expected_key = $order instanceof WC_Order ? (string) $order->get_order_key() : '';
			if ( $email_matches && '' !== $expected_key && hash_equals( $expected_key, $order_key ) ) {
				if ( $allow_otp_mint ) {
					self::$issued_session_tokens[ spl_object_id( $request ) ] = self::issue_order_session_token( $order_id, $email, $scope );
				}
				return true;
			}

			return new WP_Error(
				'kintlora_invalid_credentials',
				__( 'Invalid or expired verification credentials. Please request a verification code sent to your billing email.', 'kintlora-for-woocommerce' ),
				array( 'status' => 403 )
			);
		}

		// 4. Short-lived server-verified session token (issued after OTP / order-key verification).
		if ( '' !== $access_token ) {
			if ( $email_matches && self::verify_order_session_token( $access_token, $order_id, $email, $scope ) ) {
				return true;
			}

			return new WP_Error(
				'kintlora_session_expired',
				__( 'Your verification session has expired. Please request a new verification code.', 'kintlora-for-woocommerce' ),
				array( 'status' => 403 )
			);
		}

		// 5. One-time 6-digit email verification code (OTP) sent to the order's billing email.
		if ( $allow_otp_mint && '' !== $verification_code ) {
			$otp_key = 'kintlora_otp_' . $order_id . '_' . $scope;
			$record  = get_transient( $otp_key );

			if ( ! is_array( $record ) || empty( $record['code_hash'] ) || empty( $record['email'] ) ) {
				return new WP_Error(
					'kintlora_invalid_code',
					__( 'Invalid or expired verification code. Please request a new code.', 'kintlora-for-woocommerce' ),
					array( 'status' => 403 )
				);
			}

			$attempts = (int) ( $record['attempts'] ?? 0 );
			if ( $attempts >= self::OTP_MAX_ATTEMPTS ) {
				delete_transient( $otp_key );
				return new WP_Error(
					'kintlora_code_locked',
					__( 'Too many invalid verification attempts. Please request a new code.', 'kintlora-for-woocommerce' ),
					array( 'status' => 403 )
				);
			}

			$code_valid = $email_matches
				&& strtolower( $email ) === (string) $record['email']
				&& hash_equals( (string) $record['code_hash'], self::hash_secret( $verification_code ) );

			if ( ! $code_valid ) {
				$attempts++;
				if ( $attempts >= self::OTP_MAX_ATTEMPTS ) {
					delete_transient( $otp_key );
					return new WP_Error(
						'kintlora_code_locked',
						__( 'Too many invalid verification attempts. Please request a new code.', 'kintlora-for-woocommerce' ),
						array( 'status' => 403 )
					);
				}

				$record['attempts'] = $attempts;
				$remaining_ttl      = max( 1, (int) ( $record['expires_at'] ?? ( time() + 60 ) ) - time() );
				set_transient( $otp_key, $record, $remaining_ttl );

				return new WP_Error(
					'kintlora_invalid_code',
					__( 'Invalid or expired verification code. Please check the code and try again.', 'kintlora-for-woocommerce' ),
					array( 'status' => 403 )
				);
			}

			// Single-use OTP verified: delete OTP and mint short-lived session token.
			delete_transient( $otp_key );
			self::$issued_session_tokens[ spl_object_id( $request ) ] = self::issue_order_session_token( $order_id, $email, $scope );
			return true;
		}

		// Uniform non-enumerating denial when no valid secret credential was supplied.
		return new WP_Error(
			'kintlora_verification_required',
			__( 'Order verification is required. Please enter the 6-digit verification code sent to your billing email.', 'kintlora-for-woocommerce' ),
			array( 'status' => 403 )
		);
	}

	/**
	 * REST permission_callback for POST /kintlora/v1/orders/lookup.
	 *
	 * @param WP_REST_Request $request Incoming REST request.
	 * @return true|WP_Error
	 */
	public static function permission_check_portal_lookup( WP_REST_Request $request ) {
		return self::verify_order_request_permission( $request, 'portal', true, 'portal_lookup', 15 );
	}

	/**
	 * REST permission_callback for POST /kintlora/v1/returns/submit.
	 *
	 * @param WP_REST_Request $request Incoming REST request.
	 * @return true|WP_Error
	 */
	public static function permission_check_portal_submit( WP_REST_Request $request ) {
		return self::verify_order_request_permission( $request, 'portal', false, 'portal_submit', 10 );
	}

	public static function permission_check_photo_upload( WP_REST_Request $request ) {
		$post_limit = wp_convert_hr_to_bytes( ini_get( 'post_max_size' ) );
		if ( $post_limit > 0 && (int) $request->get_header( 'content_length' ) > $post_limit ) {
			return Kintlora_Return_Photos::size_error();
		}
		return self::verify_order_request_permission( $request, 'portal', false, 'portal_photo', 10 * Kintlora_Return_Photos::MAX_FILES );
	}

	/**
	 * REST permission_callback for POST /kintlora/v1/eu-withdrawal/lookup.
	 *
	 * @param WP_REST_Request $request Incoming REST request.
	 * @return true|WP_Error
	 */
	public static function permission_check_eu_lookup( WP_REST_Request $request ) {
		return self::verify_order_request_permission( $request, 'eu_withdrawal', true, 'eu_lookup', 15 );
	}

	/**
	 * REST permission_callback for POST /kintlora/v1/eu-withdrawal.
	 *
	 * @param WP_REST_Request $request Incoming REST request.
	 * @return true|WP_Error
	 */
	public static function permission_check_eu_submit( WP_REST_Request $request ) {
		return self::verify_order_request_permission( $request, 'eu_withdrawal', false, 'eu_submit', 10 );
	}

	/**
	 * REST permission_callback for POST /kintlora/v1/returns/accept-credit.
	 * Verifies the cryptographic single-use accept_token issued after an authenticated return submission.
	 *
	 * @param WP_REST_Request $request Incoming REST request.
	 * @return true|WP_Error
	 */
	public static function permission_check_credit_offer( WP_REST_Request $request ) {
		$guard = self::guard_public_request( $request, 'portal_credit', 10, 60, false );
		if ( is_wp_error( $guard ) ) {
			return $guard;
		}

		$return_id    = absint( $request->get_param( 'return_id' ) );
		$email        = sanitize_email( (string) $request->get_param( 'email' ) );
		$accept_token = sanitize_text_field( (string) $request->get_param( 'accept_token' ) );

		if ( ! $return_id || '' === $email || '' === $accept_token ) {
			return new WP_Error(
				'invalid_input',
				__( 'Invalid store credit offer parameters.', 'kintlora-for-woocommerce' ),
				array( 'status' => 400 )
			);
		}

		$offer = get_transient( 'kintlora_offer_' . $return_id );
		if (
			! is_array( $offer )
			|| empty( $offer['token_hash'] )
			|| empty( $offer['email'] )
			|| strtolower( $email ) !== (string) $offer['email']
			|| ! hash_equals( (string) $offer['token_hash'], hash( 'sha256', $accept_token ) )
		) {
			return new WP_Error(
				'invalid_token',
				__( 'This instant store credit offer is invalid, expired, or was already used.', 'kintlora-for-woocommerce' ),
				array( 'status' => 403 )
			);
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
