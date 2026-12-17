<?php
/**
 * Premium licence, checked against the Lemon Squeezy License API.
 *
 * activate   → POST /v1/licenses/activate   (license_key, instance_name)
 * validate   → POST /v1/licenses/validate   (license_key, instance_id)  — once a day
 * deactivate → POST /v1/licenses/deactivate (license_key, instance_id)
 *
 * A key only counts if Lemon Squeezy says it belongs to our store and product.
 * If the API can't be reached, an active licence keeps working for a grace period.
 *
 * @package GhostDashboard
 */

defined( 'ABSPATH' ) || exit;

final class GD_License {

	const OPTION = 'ghost_dashboard_license';
	const API    = 'https://api.lemonsqueezy.com/v1/licenses/';
	const GRACE  = 14 * DAY_IN_SECONDS;

	public static function data() {
		$data = get_option( self::OPTION, array() );
		return wp_parse_args(
			is_array( $data ) ? $data : array(),
			array(
				'key'         => '',
				'instance_id' => '',
				'status'      => '',
				'last_ok'     => 0,
				'checked'     => 0,
				'customer'    => '',
				'expires'     => '',
				'error'       => '',
			)
		);
	}

	private static function save( $data ) {
		update_option( self::OPTION, $data, false );
	}

	/** Local development unlock: define( 'GHOST_DASHBOARD_DEV_PRO', true ) in wp-config.php. */
	public static function is_dev() {
		return defined( 'GHOST_DASHBOARD_DEV_PRO' ) && GHOST_DASHBOARD_DEV_PRO;
	}

	public static function is_valid() {
		if ( self::is_dev() ) {
			return true;
		}
		$d = self::data();
		return 'active' === $d['status'] && ( time() - (int) $d['last_ok'] ) < self::GRACE;
	}

	public static function is_configured() {
		return (int) GHOST_DASHBOARD_LS_STORE_ID > 0 && (int) GHOST_DASHBOARD_LS_PRODUCT_ID > 0;
	}

	public static function masked_key() {
		$key = self::data()['key'];
		return $key ? substr( $key, 0, 4 ) . str_repeat( '•', 8 ) . substr( $key, -4 ) : '';
	}

	/**
	 * @return array{code:int,body:array}|WP_Error
	 */
	private static function request( $endpoint, $args ) {
		$res = wp_remote_post(
			self::API . $endpoint,
			array(
				'timeout' => 15,
				'headers' => array( 'Accept' => 'application/json' ),
				'body'    => $args,
			)
		);
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$body = json_decode( wp_remote_retrieve_body( $res ), true );
		if ( ! is_array( $body ) ) {
			return new WP_Error( 'gd_license_http', __( 'The licence server sent an unexpected reply. Try again in a minute.', 'ghost-dashboard' ) );
		}
		return array(
			'code' => (int) wp_remote_retrieve_response_code( $res ),
			'body' => $body,
		);
	}

	private static function belongs_to_us( $body ) {
		$meta = isset( $body['meta'] ) && is_array( $body['meta'] ) ? $body['meta'] : array();
		return isset( $meta['store_id'], $meta['product_id'] )
			&& (int) $meta['store_id'] === (int) GHOST_DASHBOARD_LS_STORE_ID
			&& (int) $meta['product_id'] === (int) GHOST_DASHBOARD_LS_PRODUCT_ID;
	}

	/** @return true|WP_Error */
	public static function activate( $key ) {
		$key = trim( sanitize_text_field( $key ) );
		if ( '' === $key ) {
			return new WP_Error( 'gd_license_empty', __( 'Paste your licence key first.', 'ghost-dashboard' ) );
		}
		if ( ! self::is_configured() ) {
			return new WP_Error( 'gd_license_config', __( 'Premium licensing is not set up on this copy yet (store and product IDs are missing in includes/config.php).', 'ghost-dashboard' ) );
		}

		$res = self::request(
			'activate',
			array(
				'license_key'   => $key,
				'instance_name' => wp_parse_url( home_url(), PHP_URL_HOST ) . wp_parse_url( home_url(), PHP_URL_PATH ),
			)
		);
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$body = $res['body'];

		if ( empty( $body['activated'] ) ) {
			$msg = ! empty( $body['error'] ) ? sanitize_text_field( $body['error'] ) : __( 'That licence key could not be activated.', 'ghost-dashboard' );
			return new WP_Error( 'gd_license_refused', $msg );
		}

		if ( ! self::belongs_to_us( $body ) ) {
			// Give the activation slot back to whoever owns that key.
			if ( ! empty( $body['instance']['id'] ) ) {
				self::request(
					'deactivate',
					array(
						'license_key' => $key,
						'instance_id' => $body['instance']['id'],
					)
				);
			}
			return new WP_Error( 'gd_license_foreign', __( 'That key is not a Ghost Dashboard Pro licence.', 'ghost-dashboard' ) );
		}

		self::save(
			array(
				'key'         => $key,
				'instance_id' => sanitize_text_field( $body['instance']['id'] ),
				'status'      => sanitize_key( $body['license_key']['status'] ),
				'last_ok'     => time(),
				'checked'     => time(),
				'customer'    => isset( $body['meta']['customer_name'] ) ? sanitize_text_field( $body['meta']['customer_name'] ) : '',
				'expires'     => isset( $body['license_key']['expires_at'] ) ? sanitize_text_field( (string) $body['license_key']['expires_at'] ) : '',
				'error'       => '',
			)
		);
		return true;
	}

	/** Daily re-check. Network trouble never revokes; an explicit "not valid" does. */
	public static function validate() {
		$d = self::data();
		if ( ! $d['key'] || ! $d['instance_id'] ) {
			return;
		}
		$res        = self::request(
			'validate',
			array(
				'license_key' => $d['key'],
				'instance_id' => $d['instance_id'],
			)
		);
		$d['checked'] = time();

		if ( is_wp_error( $res ) || $res['code'] >= 500 ) {
			$d['error'] = __( 'Could not reach the licence server; Pro keeps working while it retries.', 'ghost-dashboard' );
			self::save( $d );
			return;
		}

		$body = $res['body'];
		if ( ! empty( $body['valid'] ) && self::belongs_to_us( $body ) ) {
			$d['status']  = sanitize_key( $body['license_key']['status'] );
			$d['last_ok'] = time();
			$d['expires'] = isset( $body['license_key']['expires_at'] ) ? sanitize_text_field( (string) $body['license_key']['expires_at'] ) : '';
			$d['error']   = '';
		} else {
			$d['status'] = isset( $body['license_key']['status'] ) ? sanitize_key( $body['license_key']['status'] ) : 'invalid';
			if ( 'active' === $d['status'] ) {
				$d['status'] = 'invalid';
			}
			$d['error'] = ! empty( $body['error'] ) ? sanitize_text_field( $body['error'] ) : __( 'This licence is no longer valid.', 'ghost-dashboard' );
		}
		self::save( $d );
	}

	/** @return true|WP_Error */
	public static function deactivate() {
		$d = self::data();
		if ( $d['key'] && $d['instance_id'] ) {
			$res = self::request(
				'deactivate',
				array(
					'license_key' => $d['key'],
					'instance_id' => $d['instance_id'],
				)
			);
			if ( is_wp_error( $res ) ) {
				return $res; // Keep the local licence so the slot isn't lost.
			}
		}
		delete_option( self::OPTION );
		return true;
	}
}
