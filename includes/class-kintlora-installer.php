<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Kintlora_Installer {

	const DB_VERSION = '0.2.4';

	public static function activate() {
		self::create_or_update_table();
		add_option( 'kintlora_return_window_days', 30 );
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
		update_option( 'kintlora_db_version', self::DB_VERSION );
	}

	public static function maybe_upgrade() {
		if ( get_option( 'kintlora_db_version' ) !== self::DB_VERSION ) {
			self::activate();
		}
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
			created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			KEY order_id (order_id),
			KEY status (status)
		) {$charset};";
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );
	}
}
