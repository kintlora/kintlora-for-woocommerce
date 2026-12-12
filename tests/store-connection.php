<?php
/**
 * Offline regression suite. Run php tests/store-connection.php, optionally passing
 * the companion plugin directory to test both plugins sharing the same options.
 * For upgrades, pass an unpacked older plugin, then rerun with --companion-first
 * to exercise its original entry point and shared class in both load orders.
 */
if ( 'cli' !== PHP_SAPI || defined( 'ABSPATH' ) ) {
	exit;
}
define( 'ABSPATH', __DIR__ );
define( 'MINUTE_IN_SECONDS', 60 );

function check( $condition, $message ) {
	if ( ! $condition ) {
		throw new RuntimeException( $message );
	}
}
class WP_Error {
	public function __construct( public $code, public $message ) {}
	public function get_error_message() { return $this->message; }
}
function is_wp_error( $value ) { return $value instanceof WP_Error; }
function plugin_dir_path( $file ) { return dirname( $file ) . '/'; }
function plugin_dir_url( $file ) { return 'https://shop.example/plugins/' . basename( dirname( $file ) ) . '/'; }
function register_activation_hook() {}
function register_deactivation_hook() {}
function add_action( $hook, $callable, $priority = 10 ) { $GLOBALS['actions'][ $hook ][ $priority ][] = $callable; }
function remove_action( $hook, $callable, $priority = 10 ) {
	foreach ( $GLOBALS['actions'][ $hook ][ $priority ] ?? array() as $index => $registered ) {
		if ( $registered === $callable ) {
			unset( $GLOBALS['actions'][ $hook ][ $priority ][ $index ] );
		}
	}
}
function add_submenu_page( $parent, $title, $name, $cap, $slug, $callable ) {
	check( 'woocommerce' === $parent && ! empty( $GLOBALS['woocommerce_menu'] ), 'WooCommerce parent menu must already exist' );
	check( 'kintlora-store-connection' === $slug && 'manage_woocommerce' === $cap, 'Shared menu slug and permissions' );
	$GLOBALS['menus'][] = $callable;
}
function current_user_can( $cap ) { return 'manage_woocommerce' === $cap; }
function check_admin_referer( $action ) { check( 'kintlora_connect_store' === $action, 'Nonce action' ); }
function wp_nonce_field() {}
function submit_button( $label ) { echo $label; }
function esc_html_e( $value ) { echo $value; }
function wp_kses( $value ) { return $value; }
function __( $value ) { return $value; }
function esc_html__( $value ) { return $value; }
function esc_html( $value ) { return $value; }
function wp_unslash( $value ) { return $value; }
function sanitize_text_field( $value ) { return $value; }
function home_url() { return 'https://shop.example/'; }
function wp_salt() { return 'this-is-an-offline-fixture'; }
function get_option( $key, $default = '' ) { return $GLOBALS['options'][ $key ] ?? $default; }
function update_option( $key, $value ) { $GLOBALS['options'][ $key ] = $value; }
function delete_option( $key ) { unset( $GLOBALS['options'][ $key ] ); }
function set_transient( $key, $value ) { $GLOBALS['cache'][ $key ] = $value; }
function get_transient( $key ) { return $GLOBALS['cache'][ $key ] ?? false; }
function delete_transient( $key ) { unset( $GLOBALS['cache'][ $key ] ); }
function wp_json_encode( $value, $flags = 0 ) { return json_encode( $value, $flags ); }
function wp_remote_retrieve_body( $value ) { return json_encode( $value ); }
function wp_remote_retrieve_response_code() { return 200; }
function wp_safe_remote_post( $url, $args ) {
	$body = json_decode( $args['body'], true );
	check( 'https://kintlora.com/api/v1/woocommerce-stores/connection' === $url, 'Unexpected network request' );
	check( 2 === $body['connection_version'] && home_url() === $body['site_url'], 'Connection protocol' );
	check( $body['disconnect'] === isset( $_POST['kintlora_connection_disconnect'] ), 'Disconnect flag' );
	check( 'Bearer ' . $GLOBALS['key'] === $args['headers']['Authorization'], 'Connection key' );
	++$GLOBALS['requests'];
	return $GLOBALS['response'];
}

function form( $plugin, $action = '', $key = '' ) {
	$_SERVER['REQUEST_METHOD'] = $action ? 'POST' : 'GET';
	$_POST = $action ? array( 'kintlora_connection_' . $action => '1', 'kintlora_store_key' => $key ) : array();
	ob_start();
	$plugin::settings();
	$html = ob_get_clean();
	$_POST = array();
	check( ! str_contains( $html, $GLOBALS['key'] ) && ! str_contains( $html, 'fixture-secret' ), 'Do not render credentials' );
	return $html;
}

function check_products( $returns, $postlora ) {
	if ( class_exists( 'Kintlora_Cloud_Bridge' ) ) {
		check( $returns === Kintlora_Cloud_Bridge::store_id(), 'Unexpected Returns store' );
		check( (bool) $returns === Kintlora_Cloud_Bridge::connected(), 'Returns connection' );
	}
	if ( class_exists( 'Postlora_Security' ) ) {
		$ticket = Postlora_Security::sign_managed_payload( array( 'ping' => true ) );
		$store  = $ticket ? json_decode( base64_decode( strtr( $ticket['data'], '-_', '+/' ) ), true )['store_id'] : '';
		check( $postlora === $store, 'Unexpected Postlora signing key' );
	}
}

$dirs = array_merge( array( dirname( __DIR__ ) ), array_diff( array_slice( $argv, 1 ), array( '--companion-first' ) ) );
foreach ( in_array( '--companion-first', $argv, true ) ? array_reverse( $dirs ) : $dirs as $dir ) {
	if ( file_exists( $dir . '/postlora-for-woocommerce.php' ) ) {
		require_once $dir . '/postlora-for-woocommerce.php';
	} else {
		require_once $dir . '/kintlora-for-woocommerce.php';
	}
}
// Older Postlora packages used both the original shared name and a plugin-specific name.
$plugins = array_values( array_filter(
	array( 'Kintlora_Returns_Store_Connection', 'Postlora_Store_Connection' ),
	static fn( $class ) => method_exists( $class, 'manual_paused' )
) );
$local = file_exists( __DIR__ . '/../postlora-for-woocommerce.php' ) ? 'Postlora_Store_Connection' : 'Kintlora_Returns_Store_Connection';
check( in_array( $local, $plugins, true ), 'Load the local v2 connection class' );
add_action( 'admin_menu', static function () { $GLOBALS['woocommerce_menu'] = true; }, 10 );
ksort( $actions['admin_menu'] );
foreach ( array_keys( $actions['admin_menu'] ) as $priority ) {
	foreach ( $actions['admin_menu'][ $priority ] as $callback ) {
		$callback();
	}
}
check( array( array( $plugins[0], 'settings' ) ) === $menus, 'Exactly one shared menu owned by the current connection class' );
foreach ( $plugins as $plugin ) {
	$options = array(
		'kintlora_cloud_store_id'     => 'old-returns',
		'kintlora_cloud_secret'       => 'fixture-secret',
		'postlora_managed_endpoint'   => 'https://custom.postlora.example',
		'postlora_managed_store_id'   => 'old-postlora',
		'postlora_managed_secret_enc' => class_exists( 'Postlora_Security' ) ? Postlora_Security::encrypt_secret( 'fixture-secret' ) : '',
		'postlora_ai_mode'            => 'managed',
		'postlora_managed_opt_in'     => '1',
	);
	$manual   = $options;
	$requests = 0;
	$cache    = array();
	$key      = 'kwc_' . str_repeat( 'a', 64 );
	$returns  = array( 'status' => 'enabled', 'id' => 'new-returns', 'secret' => 'fixture-secret' );
	$postlora = array( 'status' => 'enabled', 'id' => 'new-postlora', 'secret' => 'fixture-secret' );
	$response = array( 'returns' => $returns, 'postlora' => array( 'status' => 'pending' ) );

	check_products( 'old-returns', 'old-postlora' );
	check( 0 === $requests, 'Manual settings must remain local' );
	$html = form( $plugin, 'save', $key );
	check( $plugin::configured() && str_contains( $html, 'Retry setup' ) && str_contains( $html, 'Enabled' ), 'Show independent setup states' );
	check_products( 'new-returns', '' );
	check( 1 === $requests, 'Reuse shared cache' );

	// A v1 companion could have cached a pending product as disabled.
	$old = array( 'returns' => $returns, 'postlora' => array( 'status' => 'disabled' ) );
	$nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
	$secret = hash( 'sha256', wp_salt( 'auth' ) . 'kintlora_wc_connection_v1', true );
	$cache[ array_key_first( $cache ) ] = base64_encode( $nonce . sodium_crypto_secretbox( wp_json_encode( $old ), $nonce, $secret ) );
	check( str_contains( form( $plugin ), 'Retry setup' ) && 2 === $requests, 'Refresh legacy cache once' );
	check_products( 'new-returns', '' );

	$response['postlora'] = $postlora;
	form( $plugin, 'save' );
	check_products( 'new-returns', 'new-postlora' );
	check( 3 === $requests, 'Refresh an existing key without re-entry' );
	$response['returns'] = array( 'status' => 'pending' );
	$plugin::credentials( 'returns', true );
	check_products( '', 'new-postlora' );
	$response = array( 'returns' => array( 'status' => 'legacy' ), 'postlora' => array( 'status' => 'disabled' ) );
	form( $plugin, 'save' );
	check_products( 'old-returns', '' );
	$response = array( 'returns' => array( 'status' => 'disabled' ), 'postlora' => array( 'status' => 'legacy' ) );
	form( $plugin, 'save' );
	check_products( '', 'old-postlora' );
	if ( in_array( 'Postlora_Store_Connection', $plugins, true ) ) {
		check( 'https://custom.postlora.example' === Postlora_Security::managed_endpoint(), 'Legacy mode uses configured endpoint' );
	}

	$response = array( 'returns' => $returns, 'postlora' => $postlora );
	form( $plugin, 'save' );
	if ( in_array( 'Postlora_Store_Connection', $plugins, true ) ) {
		check( POSTLORA_MANAGED_DEFAULT_ENDPOINT === Postlora_Security::managed_endpoint(), 'Enabled mode uses default endpoint' );
	}
	$invalid = form( $plugin, 'save', 'not-a-valid-key' );
	check( str_contains( $invalid, 'Enabled' ) && ! str_contains( $invalid, 'Unavailable' ), 'Invalid replacement key preserves active status display' );
	form( $plugin, 'resume_manual' );
	check_products( 'new-returns', 'new-postlora' );
	$response = array( 'disconnected' => true );
	$html = form( $plugin, 'disconnect' );
	check( ! $plugin::configured() && $plugin::manual_paused() && str_contains( $html, 'Resume manual connections' ), 'Explicit disconnect' );
	check_products( '', '' );
	check( empty( $cache ), 'Disconnect clears cached credentials' );
	$before = $requests;
	if ( class_exists( 'Kintlora_Cloud_Bridge' ) ) {
		check( ! Kintlora_Cloud_Bridge::test_connection()['ok'], 'Paused connection test' );
	}
	if ( in_array( 'Postlora_Store_Connection', $plugins, true ) ) {
		check( '' === Postlora_Security::managed_endpoint(), 'Paused Managed AI endpoint' );
	}
	form( $plugin, 'resume_manual' );
	check_products( 'old-returns', 'old-postlora' );
	check( $manual === $options && $requests === $before, 'Retain manual settings without contacting Cloud' );

	$response = array( 'returns' => $returns, 'postlora' => $postlora );
	form( $plugin, 'save', $key );
	$response = new WP_Error( 'offline', 'Offline' );
	form( $plugin, 'disconnect' );
	check_products( '', '' );
	form( $plugin, 'save', $key );
	check_products( '', '' );
	$key = 'kwc_' . str_repeat( 'b', 64 );
	$response = array( 'returns' => $returns, 'postlora' => $postlora );
	form( $plugin, 'save', $key );
	check_products( 'new-returns', 'new-postlora' );
	check( ! $plugin::manual_paused() && str_contains( form( $plugin ), 'Disable Returns' ), 'Reconnect and show cleanup instructions' );
	echo $plugin . " passed\n";
}
