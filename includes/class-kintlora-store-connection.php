<?php
/** Shared by the Returns and Postlora plugins. Both installations use the same site option. */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Kintlora_Store_Connection {
	private const OPTION   = 'kintlora_wc_connection_v1';
	private const ENDPOINT = 'https://kintlora.com/api/v1/woocommerce-stores/connection';

	public static function configured() {
		return (bool) get_option( self::OPTION, '' );
	}

	private static function seal( $value ) {
		if ( ! function_exists( 'sodium_crypto_secretbox' ) ) {
			return new WP_Error( 'encryption', __( 'WordPress could not encrypt the connection key.', 'kintlora-for-woocommerce' ) );
		}
		$nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		$key   = hash( 'sha256', wp_salt( 'auth' ) . self::OPTION, true );
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Encodes binary libsodium ciphertext for storage in wp_options/transients.
		return base64_encode( $nonce . sodium_crypto_secretbox( $value, $nonce, $key ) );
	}

	private static function open( $value ) {
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Decodes binary libsodium ciphertext stored in wp_options/transients.
		$raw = base64_decode( $value, true );
		if ( ! $raw || ! function_exists( 'sodium_crypto_secretbox_open' ) || strlen( $raw ) < SODIUM_CRYPTO_SECRETBOX_NONCEBYTES + SODIUM_CRYPTO_SECRETBOX_MACBYTES ) {
			return false;
		}
		$n = SODIUM_CRYPTO_SECRETBOX_NONCEBYTES;
		return sodium_crypto_secretbox_open( substr( $raw, $n ), substr( $raw, 0, $n ), hash( 'sha256', wp_salt( 'auth' ) . self::OPTION, true ) );
	}

	private static function cache_id( $key ) {
		return 'kintlora_wc_config_' . hash( 'sha256', home_url( '/' ) . $key );
	}

	private static function request( $key, $disconnect = false ) {
		$res = wp_safe_remote_post(
			self::ENDPOINT,
			array(
				'timeout'     => 8,
				'redirection' => 0,
				'headers'     => array(
					'Authorization' => 'Bearer ' . $key,
					'Content-Type'  => 'application/json',
				),
				'body'        => wp_json_encode(
					array(
						'site_url'   => home_url( '/' ),
						'disconnect' => $disconnect,
					)
				),
			)
		);
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$data = json_decode( wp_remote_retrieve_body( $res ), true );
		if ( 200 !== wp_remote_retrieve_response_code( $res ) ) {
			return new WP_Error( 'connection', sanitize_text_field( $data['error'] ?? __( 'Could not connect to Kintlora.', 'kintlora-for-woocommerce' ) ) );
		}
		if ( $disconnect ) {
			return true;
		}
		foreach ( array( 'returns', 'postlora' ) as $product ) {
			$row = $data[ $product ] ?? array();
			if ( ! in_array( $row['status'] ?? '', array( 'enabled', 'disabled', 'legacy' ), true ) ||
				( 'enabled' === $row['status'] && ( empty( $row['id'] ) || empty( $row['secret'] ) ) ) ) {
				return new WP_Error( 'connection', __( 'Kintlora returned an incomplete store configuration.', 'kintlora-for-woocommerce' ) );
			}
		}
		$cache = self::seal( wp_json_encode( $data ) );
		if ( is_wp_error( $cache ) ) {
			return $cache;
		}
		set_transient( self::cache_id( $key ), $cache, MINUTE_IN_SECONDS );
		return $data;
	}

	/** Null preserves separately configured installations. An empty array means this product is unavailable. */
	public static function credentials( $product, $refresh = false ) {
		$saved = get_option( self::OPTION, '' );
		if ( ! $saved ) {
			return null;
		}
		$key = self::open( $saved );
		if ( ! $key ) {
			return array();
		}
		$cache_id = self::cache_id( $key );
		$cached   = $refresh ? false : get_transient( $cache_id );
		if ( 'unavailable' === $cached ) {
			return array();
		}
		$data = $cached ? json_decode( (string) self::open( $cached ), true ) : null;
		if ( ! is_array( $data ) ) {
			$data = self::request( $key );
			if ( is_wp_error( $data ) ) {
				set_transient( $cache_id, 'unavailable', 15 );
				return array();
			}
		}
		$row = $data[ $product ];
		if ( 'legacy' === $row['status'] ) {
			return null;
		}
		return 'enabled' === $row['status'] ? $row : array();
	}

	public static function menu() {
		add_submenu_page(
			'woocommerce',
			__( 'Kintlora connection', 'kintlora-for-woocommerce' ),
			__( 'Kintlora connection', 'kintlora-for-woocommerce' ),
			'manage_woocommerce',
			'kintlora-store-connection',
			array( __CLASS__, 'settings' )
		);
	}

	public static function settings() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		$message = '';
		$error   = false;
		if ( isset( $_SERVER['REQUEST_METHOD'] ) && 'POST' === $_SERVER['REQUEST_METHOD'] ) {
			check_admin_referer( 'kintlora_connect_store' );
			if ( isset( $_POST['kintlora_connection_disconnect'] ) ) {
				$key = self::open( get_option( self::OPTION, '' ) );
				if ( $key ) {
					$result = self::request( $key, true );
					$error  = is_wp_error( $result );
					delete_transient( self::cache_id( $key ) );
				}
				delete_option( self::OPTION );
				$message = $error
					? __( 'Key removed from WordPress. Check the connection in Kintlora Cloud.', 'kintlora-for-woocommerce' )
					: __( 'WordPress disconnected.', 'kintlora-for-woocommerce' );
			} elseif ( isset( $_POST['kintlora_connection_save'] ) ) {
				$key = isset( $_POST['kintlora_store_key'] ) ? sanitize_text_field( wp_unslash( $_POST['kintlora_store_key'] ) ) : '';
				if ( '' === $key ) {
					$key = self::open( get_option( self::OPTION, '' ) );
				}
				$data  = $key && preg_match( '/^kwc_[0-9a-f]{64}$/D', $key )
					? self::request( $key )
					: new WP_Error( 'key', __( 'Enter the connection key from WooCommerce stores in Kintlora Cloud.', 'kintlora-for-woocommerce' ) );
				$saved = is_wp_error( $data ) ? $data : self::seal( $key );
				$error = is_wp_error( $saved );
				if ( $error ) {
					$message = $saved->get_error_message();
				} else {
					update_option( self::OPTION, $saved, false );
					$message = __( 'WordPress connected. Enabled products can use this store connection.', 'kintlora-for-woocommerce' );
				}
			}
		}
		?>
		<div class="wrap"><h1><?php esc_html_e( 'Kintlora connection', 'kintlora-for-woocommerce' ); ?></h1>
			<?php if ( $message ) : ?><div class="notice <?php echo $error ? 'notice-error' : 'notice-success'; ?>"><p><?php echo esc_html( $message ); ?></p></div><?php endif; ?>
			<p>
				<?php
				echo wp_kses(
					sprintf(
						/* translators: %s: link to Kintlora WooCommerce stores dashboard */
						__( 'Connect this WooCommerce site once for Kintlora Returns Cloud and Postlora Managed AI. Manage products in %s.', 'kintlora-for-woocommerce' ),
						'<a href="https://kintlora.com/console/stores" target="_blank" rel="noopener noreferrer">' . esc_html__( 'WooCommerce stores', 'kintlora-for-woocommerce' ) . '</a>'
					),
					array(
						'a' => array(
							'href'   => array(),
							'target' => array(),
							'rel'    => array(),
						),
					)
				);
				?>
			</p>
			<form method="post">
				<?php wp_nonce_field( 'kintlora_connect_store' ); ?>
				<label for="kintlora-store-key"><?php esc_html_e( 'Store connection key', 'kintlora-for-woocommerce' ); ?></label>
				<input type="password" id="kintlora-store-key" name="kintlora_store_key" class="regular-text" autocomplete="new-password" <?php echo self::configured() ? '' : 'required'; ?> />
				<?php if ( self::configured() ) : ?><p class="description"><?php esc_html_e( 'A key is saved. Leave this field blank to refresh the connection.', 'kintlora-for-woocommerce' ); ?></p><?php endif; ?>
				<?php submit_button( self::configured() ? __( 'Refresh connection', 'kintlora-for-woocommerce' ) : __( 'Connect store', 'kintlora-for-woocommerce' ), 'primary', 'kintlora_connection_save' ); ?>
				<?php
				if ( self::configured() ) {
					submit_button( __( 'Disconnect WordPress', 'kintlora-for-woocommerce' ), 'secondary', 'kintlora_connection_disconnect' );
				}
				?>
			</form>
		</div>
		<?php
	}
}

add_action( 'admin_menu', array( 'Kintlora_Store_Connection', 'menu' ) );
