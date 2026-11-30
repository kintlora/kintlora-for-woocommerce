<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Kintlora_Installer {

	const DB_VERSION = '0.2.1';

	public static function activate() {
		self::create_or_update_table();
		add_option( 'kintlora_return_window_days', 30 );
		add_option( 'kintlora_max_auto_amount', 50 );
		add_option( 'kintlora_credit_bonus_pct', 10 );
		add_option( 'kintlora_allow_instant_credit', 1 );
		add_option( 'kintlora_refund_restock', 1 );
		add_option( 'kintlora_refund_gateway', 0 );
		add_option( 'kintlora_notify_email', get_option( 'admin_email', '' ) );
		add_option( 'kintlora_cloud_endpoint', 'https://api.kintlora.com' );
		update_option( 'kintlora_db_version', self::DB_VERSION );
	}

	public static function maybe_upgrade() {
		if ( get_option( 'kintlora_db_version' ) !== self::DB_VERSION ) {
			self::activate();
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
			created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
			PRIMARY KEY (id),
			KEY order_id (order_id),
			KEY status (status)
		) {$charset};";
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );
	}
}
