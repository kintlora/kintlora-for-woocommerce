<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Kintlora_Cloud_Bridge {

	private static function credentials( $refresh = false ) {
		$shared = Kintlora_Returns_Store_Connection::credentials( 'returns', $refresh );
		if ( null !== $shared ) {
			return array( $shared['id'] ?? '', $shared['secret'] ?? '', 'https://api.kintlora.com' );
		}
		return array( (string) get_option( 'kintlora_cloud_store_id', '' ), (string) get_option( 'kintlora_cloud_secret', '' ),
			rtrim( (string) get_option( 'kintlora_cloud_endpoint', 'https://api.kintlora.com' ), '/' ) );
	}

	public static function store_id() {
		return self::credentials()[0];
	}

	public static function connected() {
		list( $id, $secret ) = self::credentials();
		return '' !== $id && '' !== $secret;
	}

	public static function post( $path, array $payload ) {
		list( $store_id, $secret, $endpoint ) = self::credentials();
		if ( '' === $store_id || '' === $secret || 'https' !== wp_parse_url( $endpoint, PHP_URL_SCHEME ) || ! wp_http_validate_url( $endpoint ) ) {
			return new WP_Error( 'cloud_unavailable', __( 'Cloud connection unavailable.', 'kintlora-for-woocommerce' ) );
		}
		$body = wp_json_encode( $payload, JSON_UNESCAPED_SLASHES );
		$ts   = (string) time();
		$signature = hash_init( 'sha256', HASH_HMAC, $secret );
		hash_update( $signature, $ts . '.' );
		hash_update( $signature, $body );
		$res  = wp_safe_remote_post( $endpoint . $path, array(
			'timeout' => 35,
			'redirection' => 0,
			'headers' => array(
				'Content-Type' => 'application/json',
				'X-Kintlora-Store-Id' => $store_id,
				'X-Kintlora-Timestamp' => $ts,
				'X-Kintlora-Signature' => hash_final( $signature ),
			),
			'body' => $body,
		) );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		$data = json_decode( wp_remote_retrieve_body( $res ), true );
		if ( $code < 200 || $code >= 300 || ! is_array( $data ) ) {
			return new WP_Error( 'cloud_request_failed', sanitize_text_field( $data['error'] ?? __( 'Cloud request failed.', 'kintlora-for-woocommerce' ) ), array( 'status' => $code >= 400 && $code <= 599 ? $code : 502 ) );
		}
		return $data;
	}

	public static function photo_available() {
		if ( ! self::connected() ) {
			return false;
		}
		$key = 'kintlora_photo_' . md5( self::store_id() );
		$cached = get_transient( $key );
		if ( false === $cached ) {
			$ping = self::post( '/v1/agent/ping', array( 'ping' => true ) );
			$cached = ! is_wp_error( $ping ) && ! empty( $ping['photo_verification_allowed'] ) ? 'yes' : 'no';
			set_transient( $key, $cached, MINUTE_IN_SECONDS );
		}
		return 'yes' === $cached;
	}

	public static function evaluate_return( array $payload ) {
		$manual = array( 'mode' => 'local', 'resolution_type' => 'manual_review', 'billed' => false,
			'message' => __( 'Return request received for merchant review.', 'kintlora-for-woocommerce' ) );
		if ( ! self::connected() ) {
			if ( isset( $payload['damage_photo'] ) ) {
				return new WP_Error( 'photo_unavailable', __( 'Photo verification is unavailable.', 'kintlora-for-woocommerce' ), array( 'status' => 503 ) );
			}
			if ( ! empty( $payload['auto_approve_allowed'] ) ) {
				return array( 'mode' => 'local', 'resolution_type' => 'auto_approve_return', 'billed' => false,
					'message' => __( 'Your return request has been approved.', 'kintlora-for-woocommerce' ) );
			}
			return $manual;
		}
		$data = self::post( '/v1/agent/evaluate-return', $payload );
		if ( is_wp_error( $data ) ) {
			if ( isset( $payload['damage_photo'] ) ) {
				return $data;
			}
			$manual['mode'] = 'cloud_unavailable';
			$manual['message'] = __( 'Your return was sent for merchant review. The AI service was unavailable.', 'kintlora-for-woocommerce' );
			return $manual;
		}
		if ( ! empty( $data['quota_exceeded'] ) ) {
			if ( isset( $payload['damage_photo'] ) ) {
				return new WP_Error( 'photo_quota', __( 'Photo checks are unavailable this month. Remove the photos to request a manual review.', 'kintlora-for-woocommerce' ), array( 'status' => 422 ) );
			}
			$data['message'] = $manual['message'];
		}
		// Keep local policy authoritative even when connected to an older Cloud service.
		$resolution = $data['resolution_type'] ?? '';
		$allowed = in_array( $resolution, array( 'manual_review', 'escalate_human' ), true )
			|| ( 'auto_approve_exchange' === $resolution && ! empty( $payload['auto_approve_allowed'] ) )
			|| ( 'offer_store_credit' === $resolution && ! empty( $payload['instant_credit_allowed'] ) );
		if ( ! $allowed || ! empty( $data['quota_exceeded'] ) ) {
			$data['resolution_type'] = 'manual_review';
			$data['recommended_credit_amount'] = null;
			$data['message'] = $manual['message'];
		}
		return $data;
	}

	/**
	 * Verify HMAC credentials against Kintlora Cloud without consuming monthly evaluation quota.
	 *
	 * @return array{ok:bool,message:string}
	 */
	public static function test_connection() {
		if ( Kintlora_Returns_Store_Connection::manual_paused() ) {
			return array(
				'ok'      => false,
				'message' => __( 'WordPress is disconnected. Connect with a new key or resume manual connections under WooCommerce → Kintlora connection.', 'kintlora-for-woocommerce' ),
			);
		}
		list( $store_id, $secret, $endpoint ) = self::credentials( true );

		if ( empty( $store_id ) || empty( $secret ) ) {
			return array(
				'ok'      => false,
				'message' => Kintlora_Returns_Store_Connection::configured()
					? __( 'Check the connection under WooCommerce → Kintlora connection and confirm Returns is enabled for this store in Kintlora Cloud.', 'kintlora-for-woocommerce' )
					: __( 'Connect this site under WooCommerce → Kintlora connection, or save a Store ID and Secret for manual setup.', 'kintlora-for-woocommerce' ),
			);
		}

		if ( ! wp_http_validate_url( $endpoint ) ) {
			return array(
				'ok'      => false,
				'message' => __( 'Please enter a valid HTTPS Cloud Endpoint URL.', 'kintlora-for-woocommerce' ),
			);
		}

		$body = wp_json_encode( array( 'ping' => true ) );
		$ts   = (string) time();
		$sig  = hash_hmac( 'sha256', $ts . '.' . $body, $secret );

		$res = wp_safe_remote_post(
			$endpoint . '/v1/agent/ping',
			array(
				'timeout' => 15,
				'headers' => array(
					'Content-Type'         => 'application/json',
					'X-Kintlora-Store-Id'  => $store_id,
					'X-Kintlora-Timestamp' => $ts,
					'X-Kintlora-Signature' => $sig,
				),
				'body'    => $body,
			)
		);

		if ( is_wp_error( $res ) ) {
			return array(
				'ok'      => false,
				'message' => sprintf(
					/* translators: %s: error message */
					__( 'Connection failed: %s', 'kintlora-for-woocommerce' ),
					$res->get_error_message()
				),
			);
		}

		$code = (int) wp_remote_retrieve_response_code( $res );
		$data = json_decode( wp_remote_retrieve_body( $res ), true );

		if ( 200 === $code && is_array( $data ) && ! empty( $data['ok'] ) ) {
			$store_name = sanitize_text_field( (string) ( $data['store_name'] ?? 'Kintlora Cloud' ) );
			$usage_text = '';
			if ( isset( $data['usage']['monthly_used'], $data['usage']['monthly_limit'] ) ) {
				$usage_text = sprintf(
					/* translators: 1: monthly used count, 2: monthly limit */
					__( ' (%1$d / %2$d evaluations used this month)', 'kintlora-for-woocommerce' ),
					(int) $data['usage']['monthly_used'],
					(int) $data['usage']['monthly_limit']
				);
			}

			return array(
				'ok'      => true,
				'message' => sprintf(
					/* translators: 1: connected store name, 2: optional usage string */
					__( 'Connected to Kintlora Cloud store "%1$s"%2$s.', 'kintlora-for-woocommerce' ),
					$store_name,
					$usage_text
				),
			);
		}

		$err = is_array( $data ) && ! empty( $data['error'] ) ? sanitize_text_field( (string) $data['error'] ) : 'HTTP ' . $code;
		return array(
			'ok'      => false,
			'message' => sprintf(
				/* translators: %s: API error message */
				__( 'Cloud rejected credentials: %s', 'kintlora-for-woocommerce' ),
				$err
			),
		);
	}
}
