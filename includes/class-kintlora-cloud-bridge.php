<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Kintlora_Cloud_Bridge {

	public static function evaluate_return( array $payload ) {
		$store_id = trim( (string) get_option( 'kintlora_cloud_store_id', '' ) );
		$secret   = trim( (string) get_option( 'kintlora_cloud_secret', '' ) );
		$endpoint = rtrim( (string) get_option( 'kintlora_cloud_endpoint', 'https://api.kintlora.com' ), '/' );

		if ( empty( $store_id ) || empty( $secret ) || ! wp_http_validate_url( $endpoint ) ) {
			return array(
				'mode'            => 'local',
				'resolution_type' => 'manual_review',
				'message'         => __( 'Return request received for merchant review.', 'kintlora-for-woocommerce' ),
			);
		}

		$body = wp_json_encode( $payload );
		$ts   = (string) time();
		$sig  = hash_hmac( 'sha256', $ts . '.' . $body, $secret );

		$res = wp_safe_remote_post(
			$endpoint . '/v1/agent/evaluate-return',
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
				'mode'            => 'fallback',
				'resolution_type' => 'manual_review',
				'message'         => __( 'Return request received for merchant review.', 'kintlora-for-woocommerce' ),
			);
		}

		$code = (int) wp_remote_retrieve_response_code( $res );
		$data = json_decode( wp_remote_retrieve_body( $res ), true );
		if ( $code < 200 || $code >= 300 || ! is_array( $data ) ) {
			return array(
				'mode'            => 'fallback',
				'resolution_type' => 'manual_review',
				'message'         => __( 'Return request received for merchant review.', 'kintlora-for-woocommerce' ),
			);
		}

		if ( isset( $payload['order_total'] ) && (float) $payload['order_total'] > (float) get_option( 'kintlora_max_auto_amount', 50 ) ) {
			$data['resolution_type'] = 'escalate_human';
		}

		return $data;
	}

	/**
	 * Verify HMAC credentials against Kintlora Cloud without consuming monthly evaluation quota.
	 *
	 * @return array{ok:bool,message:string}
	 */
	public static function test_connection() {
		$store_id = trim( (string) get_option( 'kintlora_cloud_store_id', '' ) );
		$secret   = trim( (string) get_option( 'kintlora_cloud_secret', '' ) );
		$endpoint = rtrim( (string) get_option( 'kintlora_cloud_endpoint', 'https://api.kintlora.com' ), '/' );

		if ( empty( $store_id ) || empty( $secret ) ) {
			return array(
				'ok'      => false,
				'message' => __( 'Please enter and save both Store ID and Secret before testing the connection.', 'kintlora-for-woocommerce' ),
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
