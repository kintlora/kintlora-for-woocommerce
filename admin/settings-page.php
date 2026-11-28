<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Kintlora_Admin_Settings {

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'add_menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
	}

	public static function add_menu() {
		add_submenu_page(
			'woocommerce',
			__( 'Kintlora Settings', 'kintlora-for-woocommerce' ),
			__( 'Kintlora', 'kintlora-for-woocommerce' ),
			'manage_woocommerce',
			'kintlora-settings',
			array( __CLASS__, 'render_page' )
		);
	}

	public static function register_settings() {
		register_setting( 'kintlora_settings_group', 'kintlora_return_window_days', array( 'type' => 'integer', 'sanitize_callback' => 'absint' ) );
		register_setting( 'kintlora_settings_group', 'kintlora_max_auto_amount', array( 'type' => 'number', 'sanitize_callback' => 'floatval' ) );
		register_setting( 'kintlora_settings_group', 'kintlora_cloud_store_id', array( 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field' ) );
		register_setting( 'kintlora_settings_group', 'kintlora_cloud_secret', array( 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field' ) );
	}

	public static function render_page() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		?>
		<div class="wrap">
			<h1><?php echo esc_html__( 'Kintlora for WooCommerce', 'kintlora-for-woocommerce' ); ?></h1>
			<p><?php echo esc_html__( 'Place [kintlora_portal] on your returns page and/or [kintlora_eu_withdrawal] on your EU statutory withdrawal page.', 'kintlora-for-woocommerce' ); ?></p>
			<form method="post" action="options.php">
				<?php settings_fields( 'kintlora_settings_group' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="kintlora_return_window_days"><?php echo esc_html__( 'Return Window (Days)', 'kintlora-for-woocommerce' ); ?></label></th>
						<td><input name="kintlora_return_window_days" id="kintlora_return_window_days" type="number" value="<?php echo esc_attr( get_option( 'kintlora_return_window_days', 30 ) ); ?>" class="small-text"></td>
					</tr>
					<tr>
						<th scope="row"><label for="kintlora_max_auto_amount"><?php echo esc_html__( 'Max Auto-Approve Amount', 'kintlora-for-woocommerce' ); ?></label></th>
						<td><input name="kintlora_max_auto_amount" id="kintlora_max_auto_amount" type="number" step="0.01" value="<?php echo esc_attr( get_option( 'kintlora_max_auto_amount', 50 ) ); ?>" class="small-text"></td>
					</tr>
					<tr>
						<th scope="row"><label for="kintlora_cloud_store_id"><?php echo esc_html__( 'Kintlora Cloud Store ID (Optional)', 'kintlora-for-woocommerce' ); ?></label></th>
						<td><input name="kintlora_cloud_store_id" id="kintlora_cloud_store_id" type="text" value="<?php echo esc_attr( get_option( 'kintlora_cloud_store_id', '' ) ); ?>" class="regular-text"></td>
					</tr>
					<tr>
						<th scope="row"><label for="kintlora_cloud_secret"><?php echo esc_html__( 'Kintlora Cloud Secret (Optional)', 'kintlora-for-woocommerce' ); ?></label></th>
						<td><input name="kintlora_cloud_secret" id="kintlora_cloud_secret" type="password" value="<?php echo esc_attr( get_option( 'kintlora_cloud_secret', '' ) ); ?>" class="regular-text"></td>
					</tr>
				</table>
				<?php submit_button(); ?>
			</form>
		</div>
		<?php
	}
}
