<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Kintlora_Return_Photos {
	const RETENTION_DAYS = 30;
	const MAX_FILES = 5;
	const REVIEW_COPY_BYTES = 2 * MB_IN_BYTES;
	const CHUNK_BYTES = 256 * KB_IN_BYTES;
	const MIME_TYPES = array( 'image/jpeg', 'image/png', 'image/webp' );

	public static function init() {
		add_action( 'kintlora_expire_return_photos', array( __CLASS__, 'delete_expired' ) );
		add_action( 'admin_post_kintlora_return_photo', array( __CLASS__, 'show_photo' ) );
		add_action( 'admin_post_nopriv_kintlora_return_photo', array( __CLASS__, 'show_photo' ) );
	}

	/** A null limit means PHP and WordPress allow uploads without a byte ceiling. Zero may be a network quota. */
	public static function upload_limit() {
		if ( ! filter_var( ini_get( 'file_uploads' ), FILTER_VALIDATE_BOOLEAN ) ) {
			return 0;
		}
		$upload = wp_convert_hr_to_bytes( ini_get( 'upload_max_filesize' ) );
		$post = wp_convert_hr_to_bytes( ini_get( 'post_max_size' ) );
		if ( $upload > 0 && $post > 0 ) {
			$limit = wp_max_upload_size();
		} else {
			// An unlimited PHP setting must not hide a finite setting or a multisite quota.
			$limits = array_filter( array( $upload, $post ), static function ( $value ) { return $value > 0; } );
			$limit = apply_filters( 'upload_size_limit', $limits ? min( $limits ) : PHP_INT_MAX, $upload, $post );
		}
		return $limit >= PHP_INT_MAX || $limit < 0 ? null : (int) $limit;
	}

	public static function upload_help() {
		$limit = self::upload_limit();
		if ( 0 === $limit ) {
			return __( 'This store currently has no upload space available.', 'kintlora-for-woocommerce' );
		}
		if ( null === $limit ) {
			return __( 'Up to 5 photos. JPEG, PNG or WebP.', 'kintlora-for-woocommerce' );
		}
		/* translators: %s: upload limit reported by this WordPress site. */
		return sprintf( __( 'Up to 5 photos. JPEG, PNG or WebP. This store accepts up to %s per photo.', 'kintlora-for-woocommerce' ), size_format( $limit, $limit % MB_IN_BYTES ? 1 : 0 ) );
	}

	public static function size_error() {
		return new WP_Error( 'photo_too_large', self::upload_help(), array( 'status' => 413 ) );
	}

	private static function storage_error() {
		return new WP_Error( 'photo_storage_unavailable', __( 'The store cannot save these photos right now. Please retry later or remove them.', 'kintlora-for-woocommerce' ), array( 'status' => 503 ) );
	}

	private static function draft_error() {
		return new WP_Error( 'photo_draft_invalid', __( 'The photo selection has expired or changed. Please submit the selected photos again.', 'kintlora-for-woocommerce' ), array( 'status' => 409 ) );
	}

	private static function invalid_photo() {
		return new WP_Error( 'invalid_photo', __( 'Invalid image.', 'kintlora-for-woocommerce' ), array( 'status' => 400 ) );
	}

	private static function consent_error() {
		return new WP_Error( 'photo_consent_required', __( 'To attach photos, agree to store review or remove them from your request.', 'kintlora-for-woocommerce' ), array( 'status' => 400 ) );
	}

	private static function review_error() {
		return new WP_Error( 'photo_review_copy_failed', __( 'A review copy could not be prepared. To submit the originals for manual review, agree to share them with the store.', 'kintlora-for-woocommerce' ), array( 'status' => 422 ) );
	}

	/** Create an inference/display copy. Its size budget never restricts the merchant's original. */
	private static function review_copy( $path, $size ) {
		if ( $size <= self::REVIEW_COPY_BYTES ) {
			return file_get_contents( $path );
		}
		wp_raise_memory_limit( 'image' );
		$info = wp_getimagesize( $path );
		$memory = wp_convert_hr_to_bytes( ini_get( 'memory_limit' ) );
		// Some WordPress editors load both the compressed file and the bitmap into PHP memory.
		if ( ! $info || ( $memory > 0 && $size + $info[0] * $info[1] * 8 > $memory - memory_get_usage( true ) ) ) {
			return false;
		}
		$editor = wp_get_image_editor( $path );
		if ( is_wp_error( $editor ) ) {
			return false;
		}
		$dir = trailingslashit( sys_get_temp_dir() ) . 'kintlora-' . wp_generate_uuid4();
		if ( ! mkdir( $dir, 0700 ) ) {
			return false;
		}
		try {
			$editor->maybe_exif_rotate();
			foreach ( array( 1600, 1000, 640 ) as $edge ) {
				$dims = $editor->get_size();
				if ( max( $dims['width'], $dims['height'] ) > $edge && is_wp_error( $editor->resize( $edge, $edge, false ) ) ) {
					return false;
				}
				$editor->set_quality( 80 );
				$saved = $editor->save( $dir . '/review.jpg', 'image/jpeg' );
				if ( is_wp_error( $saved ) ) {
					return false;
				}
				$file = $saved['path'];
				clearstatcache( true, $file );
				$copy = filesize( $file ) <= self::REVIEW_COPY_BYTES && in_array( wp_get_image_mime( $file ), self::MIME_TYPES, true ) ? file_get_contents( $file ) : false;
				wp_delete_file( $file );
				if ( $copy ) {
					return $copy;
				}
			}
			return false;
		} finally {
			foreach ( glob( $dir . '/*' ) ?: array() as $leftover ) {
				wp_delete_file( $leftover );
			}
			rmdir( $dir );
		}
	}

	private static function write_slot( $group, $position, $order_id, $expiry, $path, $mime, $size, $share, $ai, $copy ) {
		global $wpdb;
		$table = $wpdb->prefix . 'kintlora_return_photos';
		$where = array( 'gallery_id' => $group, 'position' => $position );
		$row = $where + array( 'draft_order' => $order_id, 'original_size' => $share ? $size : 0, 'original_mime' => $share ? $mime : null,
			'ai_review' => (int) $ai, 'ready' => 0, 'image_data' => $copy ?: '', 'expires_at' => $expiry );
		if ( false === $wpdb->insert( $table, $row ) ) {
			return false;
		}
		if ( $share ) {
			$stream = fopen( $path, 'rb' );
			if ( ! $stream ) {
				return false;
			}
			$written = 0;
			$part = 0;
			try {
				while ( $written < $size ) {
					$bytes = fread( $stream, self::CHUNK_BYTES );
					if ( false === $bytes || '' === $bytes ) {
						return false;
					}
					// An expired or discarded draft must never acquire another unowned chunk.
					$inserted = $wpdb->query( $wpdb->prepare(
						'INSERT INTO %i (gallery_id,position,part,image_data) SELECT gallery_id,position,%d,%s
						 FROM %i WHERE gallery_id=%s AND position=%d AND ready=0',
						$wpdb->prefix . 'kintlora_photo_chunks', $part++, $bytes, $table, $group, $position
					) );
					if ( 1 !== $inserted ) {
						return false;
					}
					$written += strlen( $bytes );
				}
			} finally {
				fclose( $stream );
			}
		}
		return 1 === $wpdb->update( $table, array( 'ready' => 1 ), $where );
	}

	public static function discard_group( $group ) {
		global $wpdb;
		return false !== $wpdb->query( $wpdb->prepare(
			'DELETE p,c FROM %i AS p LEFT JOIN %i AS c ON c.gallery_id=p.gallery_id AND c.position=p.position WHERE p.gallery_id=%s',
			$wpdb->prefix . 'kintlora_return_photos', $wpdb->prefix . 'kintlora_photo_chunks', $group
		) );
	}

	public static function stage_upload( WP_REST_Request $request ) {
		global $wpdb;
		if ( ! Kintlora_Installer::has_photo_storage() ) {
			return self::storage_error();
		}
		$order_id = absint( $request->get_param( 'order_id' ) );
		$files = $request->get_file_params();
		$file = $files['photo'] ?? null;
		if ( ! is_array( $file ) || count( $files ) !== 1 ) {
			return self::invalid_photo();
		}
		if ( in_array( $file['error'] ?? null, array( UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE ), true ) ) {
			return self::size_error();
		}
		if ( UPLOAD_ERR_OK !== ( $file['error'] ?? null ) || ! is_string( $file['tmp_name'] ?? null ) || ! is_uploaded_file( $file['tmp_name'] ) ) {
			return new WP_Error( 'photo_upload_failed', __( 'The photo upload did not finish. Please try again.', 'kintlora-for-woocommerce' ), array( 'status' => 400 ) );
		}
		$path = $file['tmp_name'];
		$size = filesize( $path );
		$limit = self::upload_limit();
		if ( null !== $limit && $size > $limit ) {
			return self::size_error();
		}
		$mime = wp_get_image_mime( $path );
		if ( ! $size || ! in_array( $mime, self::MIME_TYPES, true ) || ! wp_getimagesize( $path ) ) {
			return self::invalid_photo();
		}
		$share = '1' === $request->get_param( 'share_with_store' );
		$ai = '1' === $request->get_param( 'cloud_review' );
		if ( ! $share && ! $ai ) {
			return self::consent_error();
		}
		$table = $wpdb->prefix . 'kintlora_return_photos';
		$group = $request->get_param( 'photo_group' );
		$position = filter_var( $request->get_param( 'position' ), FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 1, 'max_range' => self::MAX_FILES ) ) );
		if ( false === $position ) {
			return new WP_Error( 'too_many_photos', __( 'Choose up to 5 photos per return.', 'kintlora-for-woocommerce' ), array( 'status' => 400 ) );
		}
		if ( 1 === $position && empty( $group ) ) {
			$lookup = Kintlora_REST_API::lookup_order( $request );
			if ( is_wp_error( $lookup ) ) {
				return $lookup;
			}
			$order = $lookup->get_data();
			if ( ! $order['can_request_return'] ) {
				return new WP_Error( 'order_ineligible', $order['return_ineligible_reason'], array( 'status' => 422 ) );
			}
			if ( $ai && ! $order['photo_available'] ) {
				return new WP_Error( 'photo_unavailable', __( 'Photo verification is unavailable.', 'kintlora-for-woocommerce' ), array( 'status' => 503 ) );
			}
			// Only one unpublished selection per verified order. An obsolete tab cannot claim a replacement.
			$old = $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT gallery_id FROM %i WHERE draft_order=%d', $table, $order_id ) );
			foreach ( $old as $group_id ) {
				if ( ! self::discard_group( $group_id ) ) {
					return self::storage_error();
				}
			}
			$group = wp_generate_uuid4();
		} else {
			if ( ! is_string( $group ) || ! wp_is_uuid( $group, 4 ) ) {
				return self::draft_error();
			}
			$staged = (int) $wpdb->get_var( $wpdb->prepare(
				'SELECT COUNT(*) FROM %i WHERE gallery_id=%s AND draft_order=%d AND ready=1 AND expires_at>UTC_TIMESTAMP() AND (original_size>0)=%d AND ai_review=%d',
				$table, $group, $order_id, (int) $share, (int) $ai
			) );
			if ( $position < 2 || $staged !== $position - 1 ) {
				return self::draft_error();
			}
		}
		$expiry = gmdate( 'Y-m-d H:i:s', time() + HOUR_IN_SECONDS );
		$copy = self::review_copy( $path, $size );
		if ( ! $copy && ! $share ) {
			self::discard_group( $group );
			return self::review_error();
		}
		if ( ! self::write_slot( $group, $position, $order_id, $expiry, $path, $mime, $size, $share, $ai, $copy )
			|| false === $wpdb->update( $table, array( 'expires_at' => $expiry ), array( 'gallery_id' => $group, 'draft_order' => $order_id ) ) ) {
			self::discard_group( $group );
			return self::storage_error();
		}
		return rest_ensure_response( array( 'photo_group' => $group, 'position' => $position ) );
	}

	public static function for_return( WP_REST_Request $request, $order_id ) {
		$group = $request->get_param( 'photo_group' );
		if ( null === $group && null === $request->get_param( 'photo_count' ) ) {
			return self::parse_uploads( $request->get_param( 'damage_photo' ) );
		}
		if ( ! is_string( $group ) || ! wp_is_uuid( $group, 4 ) || null !== $request->get_param( 'damage_photo' ) || ! Kintlora_Installer::has_photo_storage() ) {
			return self::draft_error();
		}
		$count = filter_var( $request->get_param( 'photo_count' ), FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 1, 'max_range' => self::MAX_FILES ) ) );
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare(
			'SELECT position, ready, original_size, ai_review, CASE WHEN ai_review=1 THEN image_data END AS review_copy FROM %i
			 WHERE gallery_id=%s AND draft_order=%d AND expires_at>UTC_TIMESTAMP() ORDER BY position',
			$wpdb->prefix . 'kintlora_return_photos', $group, $order_id
		), ARRAY_A );
		if ( ! $rows || $count !== count( $rows ) ) {
			return self::draft_error();
		}
		$result = array( 'group' => $group, 'count' => $count, 'order_id' => $order_id, 'shared' => (int) $rows[0]['original_size'] > 0, 'cloud' => array() );
		foreach ( $rows as $index => $row ) {
			if ( ! $row['ready'] || (int) $row['position'] !== $index + 1 ) {
				return self::draft_error();
			}
			if ( $row['ai_review'] ) {
				if ( ! $row['review_copy'] ) {
					$result['manual'] = true;
					continue;
				}
				$info = getimagesizefromstring( $row['review_copy'] );
				$result['cloud'][] = array( 'mime' => $info['mime'], 'data' => base64_encode( $row['review_copy'] ) );
			}
		}
		return $result;
	}

	/** Accept the JSON form used by previously cached portals. New portals use native file uploads. */
	public static function parse_uploads( $input ) {
		$result = array( 'merchant' => array(), 'cloud' => array() );
		if ( null === $input ) {
			return $result;
		}
		$photos = is_array( $input ) && $input === array_values( $input ) ? $input : array( $input );
		if ( count( $photos ) > self::MAX_FILES ) {
			return new WP_Error( 'too_many_photos', __( 'Choose up to 5 photos per return.', 'kintlora-for-woocommerce' ), array( 'status' => 400 ) );
		}
		$limit = self::upload_limit();
		$all_shared = true;
		foreach ( $photos as $photo ) {
			if ( ! is_array( $photo ) || ! is_string( $photo['data'] ?? null ) ) {
				return self::invalid_photo();
			}
			if ( null !== $limit && strlen( $photo['data'] ) > 4 * ceil( $limit / 3 ) ) {
				return self::size_error();
			}
			$bytes = base64_decode( $photo['data'], true );
			$size = is_string( $bytes ) ? strlen( $bytes ) : 0;
			if ( null !== $limit && $size > $limit ) {
				return self::size_error();
			}
			$info = $size ? @getimagesizefromstring( $bytes ) : false;
			if ( ! $info || ! in_array( $info['mime'], self::MIME_TYPES, true ) ) {
				return self::invalid_photo();
			}
			$share = $photo['share_with_store'] ?? false;
			$ai = array_key_exists( 'cloud_review', $photo ) ? $photo['cloud_review'] : ! $share;
			if ( ! is_bool( $share ) || ! is_bool( $ai ) || ( ! $share && ! $ai ) ) {
				return self::consent_error();
			}
			$file = tmpfile();
			if ( ! $file || fwrite( $file, $bytes ) !== $size ) {
				return self::storage_error();
			}
			unset( $bytes );
			$path = stream_get_meta_data( $file )['uri'];
			$copy = self::review_copy( $path, $size );
			if ( $share ) {
				$result['merchant'][] = array( 'file' => $file, 'size' => $size, 'mime' => $info['mime'], 'copy' => $copy );
			} else {
				$all_shared = false;
			}
			if ( $ai && ! $copy ) {
				if ( ! $share ) {
					return self::review_error();
				}
				$result['manual'] = true;
			} elseif ( $ai ) {
				$copy_info = getimagesizefromstring( $copy );
				$result['cloud'][] = array( 'mime' => $copy_info['mime'], 'data' => base64_encode( $copy ) );
			}
		}
		if ( ! empty( $result['manual'] ) && ! $all_shared ) {
			return self::review_error();
		}
		return $result['merchant'] && ! Kintlora_Installer::has_photo_storage() ? self::storage_error() : $result;
	}

	public static function save_return( $table, $row, $formats, $photos ) {
		global $wpdb;
		$expiry = gmdate( 'Y-m-d H:i:s', time() + self::RETENTION_DAYS * DAY_IN_SECONDS );
		$group = $photos['group'] ?? null;
		if ( $group && $photos['shared'] ) {
			$promoted = $wpdb->query( $wpdb->prepare(
				'UPDATE %i SET draft_order=NULL, ai_review=0, expires_at=%s WHERE gallery_id=%s AND draft_order=%d AND ready=1 AND expires_at>UTC_TIMESTAMP()',
				$wpdb->prefix . 'kintlora_return_photos', $expiry, $group, $photos['order_id']
			) );
			if ( $promoted !== $photos['count'] ) {
				self::discard_group( $group );
				return false;
			}
		} elseif ( $group ) {
			if ( ! self::discard_group( $group ) ) {
				return false;
			}
			$group = null;
		} elseif ( ! empty( $photos['merchant'] ) ) {
			$group = wp_generate_uuid4();
			foreach ( $photos['merchant'] as $index => $photo ) {
				$path = stream_get_meta_data( $photo['file'] )['uri'];
				if ( ! self::write_slot( $group, $index + 1, null, $expiry, $path, $photo['mime'], $photo['size'], true, false, $photo['copy'] ) ) {
					self::discard_group( $group );
					return false;
				}
			}
		}
		if ( $group ) {
			$row['merchant_photo_group'] = $group;
			$row['merchant_photo_expires_at'] = $expiry;
			$formats[] = '%s';
			$formats[] = '%s';
		}
		if ( false === $wpdb->insert( $table, $row, $formats ) ) {
			if ( $group ) {
				self::discard_group( $group );
			}
			return false;
		}
		return (int) $wpdb->insert_id;
	}

	public static function delete_expired() {
		self::purge( false );
	}

	private static function purge( $all ) {
		global $wpdb;
		$clear_group = '';
		if ( Kintlora_Installer::has_photo_gallery() ) {
			$photo_where = $all ? '' : ' WHERE expires_at <= UTC_TIMESTAMP()';
			if ( Kintlora_Installer::has_photo_storage() ) {
				$deleted = $wpdb->query( $wpdb->prepare(
					'DELETE p,c FROM %i AS p LEFT JOIN %i AS c ON c.gallery_id=p.gallery_id AND c.position=p.position' . $photo_where,
					$wpdb->prefix . 'kintlora_return_photos', $wpdb->prefix . 'kintlora_photo_chunks'
				) );
			} else {
				$deleted = $wpdb->query( $wpdb->prepare( 'DELETE FROM %i' . $photo_where, $wpdb->prefix . 'kintlora_return_photos' ) );
			}
			if ( false === $deleted ) {
				return;
			}
			$clear_group = 'merchant_photo_group=NULL, ';
		} elseif ( '0.2.6' !== get_option( 'kintlora_db_version' ) ) {
			return;
		}
		$where = $all ? 'merchant_photo_expires_at IS NOT NULL' : 'merchant_photo_expires_at <= UTC_TIMESTAMP()';
		$wpdb->query( $wpdb->prepare(
			'UPDATE %i SET ' . $clear_group . 'merchant_photo=NULL, merchant_photo_expires_at=NULL, updated_at=updated_at WHERE ' . $where,
			$wpdb->prefix . 'kintlora_returns'
		) );
	}

	public static function deactivate( $network_wide = false ) {
		if ( ! $network_wide || ! is_multisite() ) {
			self::clear_site_photos();
			return;
		}
		$offset = 0;
		do {
			$sites = get_sites( array( 'network_id' => get_current_network_id(), 'fields' => 'ids', 'number' => 100, 'offset' => $offset ) );
			foreach ( $sites as $site_id ) {
				switch_to_blog( (int) $site_id );
				try {
					self::clear_site_photos();
				} finally {
					restore_current_blog();
				}
			}
			$offset += count( $sites );
		} while ( 100 === count( $sites ) );
	}

	private static function clear_site_photos() {
		wp_clear_scheduled_hook( 'kintlora_expire_return_photos' );
		// A disabled plugin cannot run its expiry job.
		self::purge( true );
	}

	public static function show_photo() {
		nocache_headers();
		header( 'Cache-Control: private, no-store, max-age=0' );
		send_nosniff_header();
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			status_header( 403 );
			exit;
		}
		$return_id = isset( $_GET['return_id'] ) ? absint( wp_unslash( $_GET['return_id'] ) ) : 0;
		check_admin_referer( 'kintlora_return_photo_' . $return_id );
		$position = isset( $_GET['photo'] ) ? filter_var( wp_unslash( $_GET['photo'] ), FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 1, 'max_range' => self::MAX_FILES ) ) ) : 1;
		if ( false === $position ) {
			status_header( 404 );
			exit;
		}
		global $wpdb;
		$bytes = null;
		$row = null;
		$preview = isset( $_GET['preview'] ) && '1' === sanitize_text_field( wp_unslash( $_GET['preview'] ) );
		if ( Kintlora_Installer::has_photo_gallery() ) {
			$original = Kintlora_Installer::has_photo_storage() ? 'p.original_mime, p.original_size' : 'NULL AS original_mime, 0 AS original_size';
			$row = $wpdb->get_row( $wpdb->prepare(
				'SELECT CASE WHEN r.merchant_photo_group IS NULL AND %d=1 THEN r.merchant_photo ELSE p.image_data END
				 AS thumbnail, r.merchant_photo_group AS gallery, ' . $original . '
				 FROM %i AS r LEFT JOIN %i AS p ON p.gallery_id=r.merchant_photo_group AND p.position=%d AND p.expires_at > UTC_TIMESTAMP()
				 WHERE r.id=%d AND r.merchant_photo_expires_at > UTC_TIMESTAMP()',
				$position, $wpdb->prefix . 'kintlora_returns', $wpdb->prefix . 'kintlora_return_photos', $position, $return_id
			), ARRAY_A );
			$bytes = $row['thumbnail'] ?? null;
		} elseif ( 1 === $position && '0.2.6' === get_option( 'kintlora_db_version' ) ) {
			$bytes = $wpdb->get_var( $wpdb->prepare(
				'SELECT merchant_photo FROM %i WHERE id=%d AND merchant_photo_expires_at > UTC_TIMESTAMP()',
				$wpdb->prefix . 'kintlora_returns', $return_id
			) );
		}
		$stream = $row && (int) $row['original_size'] > 0 && ! $preview;
		if ( $preview && $row && $row['original_size'] && ! $bytes ) {
			wp_safe_redirect( includes_url( 'images/media/default.png' ) );
			exit;
		}
		$info = $stream ? array( 'mime' => $row['original_mime'] ) : ( $bytes ? getimagesizefromstring( $bytes ) : false );
		if ( ! $info || ! in_array( $info['mime'], self::MIME_TYPES, true ) ) {
			status_header( 404 );
			exit;
		}
		header( 'Content-Type: ' . $info['mime'] );
		header( 'Content-Disposition: inline' );
		header( 'Cross-Origin-Resource-Policy: same-origin' );
		header( "Content-Security-Policy: default-src 'none'; sandbox" );
		if ( $stream ) {
			$size = (int) $row['original_size'];
			header( 'Content-Length: ' . $size );
			for ( $part = 0, $sent = 0; $sent < $size; $part++ ) {
				$chunk = $wpdb->get_var( $wpdb->prepare( 'SELECT image_data FROM %i WHERE gallery_id=%s AND position=%d AND part=%d',
					$wpdb->prefix . 'kintlora_photo_chunks', $row['gallery'], $position, $part ) );
				if ( ! is_string( $chunk ) || '' === $chunk ) {
					exit;
				}
				echo $chunk; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				$sent += strlen( $chunk );
				flush();
			}
			exit;
		}
		// The body is a validated image; HTML escaping would corrupt it.
		echo $bytes; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		exit;
	}
}
