<?php
/**
 * Plugin Name:       Kintlora for WooCommerce
 * Plugin URI:        https://kintlora.com/products/woocommerce-returns
 * Description:       Open-source self-service returns portal, live order & shipment tracking (WISMO), EU 2023/2673 withdrawal compliance, 110% store-credit retention, native WooCommerce refund & restock, and WordPress Abilities API (WC 11.3 MCP) support.
 * Version:           0.2.9
 * Requires at least: 6.4
 * Requires PHP:      8.0
 * Author:            Kintlora
 * Author URI:        https://kintlora.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       kintlora-for-woocommerce
 * Domain Path:       /languages
 * Requires Plugins:  woocommerce
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'KINTLORA_VERSION', '0.2.9' );
define( 'KINTLORA_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'KINTLORA_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

if ( ! class_exists( 'Kintlora_Store_Connection', false ) ) {
	require_once KINTLORA_PLUGIN_DIR . 'includes/class-kintlora-store-connection.php';
}
require_once KINTLORA_PLUGIN_DIR . 'includes/class-kintlora-installer.php';
require_once KINTLORA_PLUGIN_DIR . 'includes/class-kintlora-return-photos.php';
require_once KINTLORA_PLUGIN_DIR . 'includes/class-kintlora-security.php';
require_once KINTLORA_PLUGIN_DIR . 'includes/class-kintlora-tracking.php';
require_once KINTLORA_PLUGIN_DIR . 'includes/class-kintlora-return-policy.php';
require_once KINTLORA_PLUGIN_DIR . 'includes/class-kintlora-credit-issuer.php';
require_once KINTLORA_PLUGIN_DIR . 'includes/class-kintlora-cloud-bridge.php';
require_once KINTLORA_PLUGIN_DIR . 'includes/class-kintlora-rest-api.php';
require_once KINTLORA_PLUGIN_DIR . 'includes/class-kintlora-eu-withdrawal.php';
require_once KINTLORA_PLUGIN_DIR . 'includes/class-kintlora-abilities.php';
require_once KINTLORA_PLUGIN_DIR . 'public/shortcode-portal.php';
require_once KINTLORA_PLUGIN_DIR . 'admin/settings-page.php';
require_once KINTLORA_PLUGIN_DIR . 'admin/returns-dashboard.php';

register_activation_hook( __FILE__, array( 'Kintlora_Installer', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Kintlora_Return_Photos', 'deactivate' ) );

// Declare WooCommerce HPOS (High-Performance Order Storage) compatibility.
add_action( 'before_woocommerce_init', function () {
	if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
	}
} );

add_action( 'init', function () {
	load_plugin_textdomain( 'kintlora-for-woocommerce', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
}, 0 );

add_action( 'plugins_loaded', function () {
	Kintlora_Return_Photos::init();
	if ( ! class_exists( 'WooCommerce' ) ) {
		return;
	}
	add_action( 'init', array( 'Kintlora_Installer', 'maybe_upgrade' ) );
	Kintlora_Tracking::init();
	Kintlora_REST_API::init();
	Kintlora_EU_Withdrawal::init();
	Kintlora_Abilities::init();
	Kintlora_Portal_Shortcode::init();
	Kintlora_Admin_Settings::init();
	Kintlora_Returns_Dashboard::init();
} );
