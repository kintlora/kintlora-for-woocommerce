<?php
// Run with wp eval-file tests/return-photo-storage.php on a WordPress test installation.
if ( 'cli' !== PHP_SAPI || ! defined( 'ABSPATH' ) ) {
	exit;
}

( static function () {
	global $wpdb;
	$returns = $wpdb->prefix . 'kintlora_returns';
	$gallery = $wpdb->prefix . 'kintlora_return_photos';
	$chunks = $wpdb->prefix . 'kintlora_photo_chunks';
	$created = array();
	$check = static function ( $ok, $message ) {
		if ( ! $ok ) {
			throw new RuntimeException( $message );
		}
	};
	$limit = static function () { return 3 * MB_IN_BYTES; };
	add_filter( 'upload_size_limit', $limit );
	try {
		foreach ( array( $returns, $gallery, $chunks ) as $table ) {
			$ddl = $wpdb->get_row( $wpdb->prepare( 'SHOW CREATE TABLE %i', $table ), ARRAY_N );
			$check( $ddl && false !== $wpdb->query( str_replace( 'CREATE TABLE', 'CREATE TEMPORARY TABLE', $ddl[1] ) ), 'Create isolated test tables.' );
			$created[] = $table;
		}
		$check( 3 * MB_IN_BYTES === Kintlora_Return_Photos::upload_limit(), 'Respect the site filter.' );
		$png = base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAusB9Wl3mSUAAAAASUVORK5CYII=' );
		// A private ancillary chunk makes an exact-size, lossless PNG without a large bitmap.
		$padding = str_repeat( 'x', 3 * MB_IN_BYTES - strlen( $png ) - 12 );
		$ancillary = 'fiXt' . $padding;
		$png = substr( $png, 0, -12 ) . pack( 'N', strlen( $padding ) ) . $ancillary . pack( 'N', crc32( $ancillary ) ) . substr( $png, -12 );
		unset( $padding, $ancillary );
		$input = array( 'data' => base64_encode( $png . 'x' ), 'share_with_store' => true, 'cloud_review' => false );
		$error = Kintlora_Return_Photos::parse_uploads( $input );
		$check( is_wp_error( $error ) && 'photo_too_large' === $error->get_error_code(), 'Reject one byte over the site limit.' );
		$input['data'] = base64_encode( $png );
		$consent_err = Kintlora_Return_Photos::parse_uploads( array( 'data' => base64_encode( $png ), 'share_with_store' => false, 'cloud_review' => true ) );
		$check( is_wp_error( $consent_err ) && 'photo_consent_required' === $consent_err->get_error_code(), 'Require store-review consent even when Cloud AI review is enabled.' );
		$photos = Kintlora_Return_Photos::parse_uploads( $input );
		$check( ! is_wp_error( $photos ) && empty( $photos['cloud'] ), 'Accept at the site limit for private storage.' );
		$row = array( 'order_id' => 1, 'customer_email' => 'test@example.test', 'reason' => 'damaged' );
		$formats = array( '%d', '%s', '%s' );
		$id = Kintlora_Return_Photos::save_return( $returns, $row, $formats, $photos );
		$check( $id > 0, 'Save the complete return.' );
		$parts = $wpdb->get_col( $wpdb->prepare( 'SELECT image_data FROM %i ORDER BY part', $chunks ) );
		$check( count( $parts ) > 1 && $png === implode( '', $parts ), 'Store the original bytes across database rows.' );

		$writes = 0;
		$stop_second_write = static function ( $query ) use ( &$writes, $chunks, $wpdb ) {
			if ( 0 === strpos( $query, $wpdb->prepare( 'INSERT INTO %i ', $chunks ) ) && ++$writes === 2 ) {
				return $wpdb->prepare( 'DELETE FROM %i WHERE 1=0', $chunks );
			}
			return $query;
		};
		add_filter( 'query', $stop_second_write );
		try {
			$check( false === Kintlora_Return_Photos::save_return( $returns, $row, $formats, $photos ), 'Report an interrupted write.' );
		} finally {
			remove_filter( 'query', $stop_second_write );
		}
		$check( count( $parts ) === (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $chunks ) ), 'Discard all chunks of the failed upload.' );
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET expires_at=UTC_TIMESTAMP()', $gallery ) );
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET merchant_photo_expires_at=UTC_TIMESTAMP()', $returns ) );
		Kintlora_Return_Photos::delete_expired();
		$check( 0 === (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $chunks ) ), 'Purge expired image chunks.' );
		$check( 0 === (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $gallery ) ), 'Purge expired previews.' );
		$check( 1 === (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $returns ) ), 'Keep the return record.' );
		echo "WordPress photo limit and private storage regression passed.\n";
	} finally {
		remove_filter( 'upload_size_limit', $limit );
		foreach ( $created as $table ) {
			$wpdb->query( $wpdb->prepare( 'DROP TEMPORARY TABLE %i', $table ) );
		}
	}
} )();
