<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Kintlora_Installer {

	const DB_VERSION = '0.2.6.2';
	// Metadata used by lists, financial actions and exports. Private image bytes are fetched separately.
	const RETURN_COLUMNS = 'id, order_id, customer_email, reason, customer_note, return_amount, items_json, status, resolution_type, refund_id, ai_recommendation, created_at, updated_at';

	public static function activate() {
		$photo_storage_ready = self::create_or_update_table();
		add_option( 'kintlora_return_window_days', 30 );
		add_option( 'kintlora_auto_approve_enabled', 0 );
		add_option( 'kintlora_max_auto_amount', 50 );
		add_option( 'kintlora_credit_bonus_pct', 10 );
		add_option( 'kintlora_allow_instant_credit', 1 );
		add_option( 'kintlora_refund_restock', 1 );
		add_option( 'kintlora_refund_gateway', 0 );
		add_option( 'kintlora_restocking_fee_type', 'none' );
		add_option( 'kintlora_restocking_fee_value', 0 );
		add_option( 'kintlora_notify_email', get_option( 'admin_email', '' ) );
		add_option( 'kintlora_cloud_endpoint', 'https://api.kintlora.com' );

		// Optional Cloudflare Turnstile protection for public forms (disabled by default — zero external requests).
		add_option( 'kintlora_turnstile_site_key', '' );
		add_option( 'kintlora_turnstile_secret_key', '' );

		// EU Directive 2023/2673 (Article 11a) compliance defaults.
		add_option( 'kintlora_eu_show_footer_bar', 1 );
		add_option( 'kintlora_eu_show_in_emails', 1 );
		add_option( 'kintlora_eu_show_in_account', 1 );
		add_option( 'kintlora_eu_refund_shipping', 1 );
		add_option( 'kintlora_eu_label_start', 'Withdraw from contract here' );
		add_option( 'kintlora_eu_label_confirm', 'Confirm withdrawal' );
		add_option( 'kintlora_eu_exclude_virtual', 0 );
		add_option( 'kintlora_eu_excluded_cats', '' );

		self::maybe_create_eu_withdrawal_page();
		if ( ! $photo_storage_ready ) {
			return;
		}
		if ( ! wp_next_scheduled( 'kintlora_expire_return_photos' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'hourly', 'kintlora_expire_return_photos' );
		}
		update_option( 'kintlora_db_version', self::DB_VERSION );
	}

	public static function maybe_upgrade() {
		if ( ! self::has_photo_storage() ) {
			self::activate();
		}
	}

	public static function has_photo_storage() {
		return self::DB_VERSION === get_option( 'kintlora_db_version' );
	}

	public static function has_photo_gallery() {
		return version_compare( (string) get_option( 'kintlora_db_version' ), '0.2.6.1', '>=' );
	}

	/**
	 * Create a dedicated EU Withdrawal page containing [kintlora_eu_withdrawal] once if none is configured.
	 */
	private static function maybe_create_eu_withdrawal_page() {
		if ( false !== get_option( 'kintlora_eu_page_id', false ) ) {
			return;
		}

		$existing = get_page_by_path( 'withdraw-from-contract' );
		if ( $existing instanceof WP_Post && 'trash' !== $existing->post_status ) {
			update_option( 'kintlora_eu_page_id', (int) $existing->ID );
			return;
		}

		$page_id = wp_insert_post(
			array(
				'post_title'   => __( 'Withdraw from Contract', 'kintlora-for-woocommerce' ),
				'post_name'    => 'withdraw-from-contract',
				'post_content' => '[kintlora_eu_withdrawal]',
				'post_status'  => 'publish',
				'post_type'    => 'page',
			)
		);

		if ( ! is_wp_error( $page_id ) && $page_id > 0 ) {
			update_option( 'kintlora_eu_page_id', (int) $page_id );
		} else {
			add_option( 'kintlora_eu_page_id', 0 );
		}
	}

	private static function create_or_update_table() {
		global $wpdb;
		$table   = $wpdb->prefix . 'kintlora_returns';
		$charset = $wpdb->get_charset_collate();
		$sql     = "CREATE TABLE {$table} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			order_id BIGINT UNSIGNED NOT NULL,
			customer_email VARCHAR(190) NOT NULL,
			reason VARCHAR(100) NOT NULL,
			customer_note TEXT NULL,
			return_amount DECIMAL(10,2) NULL,
			items_json LONGTEXT NULL,
			status VARCHAR(40) NOT NULL DEFAULT 'pending',
			resolution_type VARCHAR(40) NOT NULL DEFAULT 'manual_review',
			refund_id BIGINT UNSIGNED NULL,
			ai_recommendation LONGTEXT NULL,
			merchant_photo MEDIUMBLOB NULL,
			merchant_photo_group CHAR(36) NULL,
			merchant_photo_expires_at DATETIME NULL,
			created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			KEY order_id (order_id),
			KEY status (status),
			KEY merchant_photo_expires_at (merchant_photo_expires_at)
		) {$charset};";
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );
		$photos = $wpdb->prefix . 'kintlora_return_photos';
		dbDelta( "CREATE TABLE {$photos} (
			gallery_id CHAR(36) NOT NULL,
			position TINYINT UNSIGNED NOT NULL,
			image_data MEDIUMBLOB NOT NULL,
			draft_order BIGINT UNSIGNED NULL,
			original_size BIGINT UNSIGNED NOT NULL DEFAULT 0,
			original_mime VARCHAR(32) NULL,
			ai_review TINYINT UNSIGNED NOT NULL DEFAULT 0,
			ready TINYINT UNSIGNED NOT NULL DEFAULT 1,
			expires_at DATETIME NOT NULL,
			PRIMARY KEY  (gallery_id,position),
			KEY draft_order (draft_order),
			KEY expires_at (expires_at)
		) {$charset};" );
		$chunks = $wpdb->prefix . 'kintlora_photo_chunks';
		dbDelta( "CREATE TABLE {$chunks} (
			gallery_id CHAR(36) NOT NULL,
			position TINYINT UNSIGNED NOT NULL,
			part INT UNSIGNED NOT NULL,
			image_data MEDIUMBLOB NOT NULL,
			PRIMARY KEY  (gallery_id,position,part)
		) {$charset};" );
		$columns = $wpdb->get_col( $wpdb->prepare(
			'SHOW COLUMNS FROM %i WHERE Field IN (%s, %s, %s)', $table, 'merchant_photo', 'merchant_photo_group', 'merchant_photo_expires_at'
		) );
		$photo_columns = $wpdb->get_col( $wpdb->prepare( 'SHOW COLUMNS FROM %i', $photos ) );
		$chunk_columns = $wpdb->get_col( $wpdb->prepare( 'SHOW COLUMNS FROM %i', $chunks ) );
		return 3 === count( $columns )
			&& ! array_diff( array( 'gallery_id', 'position', 'image_data', 'draft_order', 'original_size', 'original_mime', 'ai_review', 'ready', 'expires_at' ), $photo_columns )
			&& ! array_diff( array( 'gallery_id', 'position', 'part', 'image_data' ), $chunk_columns );
	}
}
