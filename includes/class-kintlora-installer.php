<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

class Kintlora_Installer {
	public static function activate() {
		global $wpdb;
		$table = $wpdb->prefix . 'kintlora_returns';
		$charset = $wpdb->get_charset_collate();
		$sql = "CREATE TABLE {$table} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			order_id BIGINT UNSIGNED NOT NULL,
			customer_email VARCHAR(190) NOT NULL,
			reason VARCHAR(100) NOT NULL,
			customer_note TEXT NULL,
			status VARCHAR(40) NOT NULL DEFAULT 'pending',
			resolution_type VARCHAR(40) NOT NULL DEFAULT 'manual_review',
			ai_recommendation LONGTEXT NULL,
			created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
			PRIMARY KEY (id),
			KEY order_id (order_id),
			KEY status (status)
		) {$charset};";
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );
		add_option( 'kintlora_return_window_days', 30 );
		add_option( 'kintlora_max_auto_amount', 50 );
		add_option( 'kintlora_cloud_endpoint', 'https://api.kintlora.com' );
	}
}
