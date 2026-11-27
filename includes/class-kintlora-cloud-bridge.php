<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

class Kintlora_Cloud_Bridge {
	public static function evaluate_return( array $payload ) {
		$store_id = get_option( 'kintlora_cloud_store_id', '' );
		$secret   = get_option( 'kintlora_cloud_secret', '' );
		$endpoint = rtrim( get_option( 'kintlora_cloud_endpoint', 'https://api.kintlora.com' ), '/' );
		if ( empty( $store_id ) || empty( $secret ) ) {
			return array( 'mode' => 'local', 'resolution_type' => 'manual_review', 'message' => 'Return request received for merchant review.' );
		}
		$body = wp_json_encode( $payload );
		$ts   = (string) time();
		$sig  = hash_hmac( 'sha256', $ts . '.' . $body, $secret );
		$res  = wp_remote_post( $endpoint . '/v1/agent/evaluate-return', array(
			'timeout' => 15,
			'headers' => array(
				'Content-Type'         => 'application/json',
				'X-Kintlora-Store-Id'  => $store_id,
				'X-Kintlora-Timestamp' => $ts,
				'X-Kintlora-Signature' => $sig,
			),
			'body' => $body,
		) );
		if ( is_wp_error( $res ) ) {
			return array( 'mode' => 'fallback', 'resolution_type' => 'manual_review' );
		}
		$data = json_decode( wp_remote_retrieve_body( $res ), true );
		if ( ! is_array( $data ) ) {
			return array( 'mode' => 'fallback', 'resolution_type' => 'manual_review' );
		}
		if ( isset( $payload['order_total'] ) && (float) $payload['order_total'] > (float) get_option( 'kintlora_max_auto_amount', 50 ) ) {
			$data['resolution_type'] = 'escalate_human';
		}
		return $data;
	}
}
