<?php
/**
 * Calls to brzones.com, signed with the store key.
 *
 * Every call carries X-BRZones-Key (key id), X-BRZones-Timestamp (Unix seconds) and X-BRZones-Signature =
 * base64( HMAC-SHA256( secret, "{timestamp}\n{path}\n{body}" ) ).
 *
 * @package BRZones_Address_Autocomplete
 */

defined( 'ABSPATH' ) || exit;

/**
 * BRZones API client.
 */
class BRZones_AA_API {

	const OPT_KEY_ID    = 'brzones_aa_key_id';
	const OPT_SECRET    = 'brzones_aa_secret';
	const OPT_ACCOUNT   = 'brzones_aa_account';
	const OPT_CONNECTED = 'brzones_aa_connected_at';

	/**
	 * The BRZones site, without a trailing slash.
	 *
	 * @return string
	 */
	public static function base() {
		return untrailingslashit( apply_filters( 'brzones_address_autocomplete_api_base', BRZONES_ADDRESS_API_BASE ) );
	}

	/**
	 * True when a store key is saved.
	 *
	 * @return bool
	 */
	public static function connected() {
		return '' !== (string) get_option( self::OPT_KEY_ID, '' ) && '' !== (string) get_option( self::OPT_SECRET, '' );
	}

	/**
	 * Saves a store key.
	 *
	 * @param string $key_id  Public key id.
	 * @param string $secret  Signing secret.
	 * @param string $account Account e-mail shown in the settings.
	 */
	public static function save_key( $key_id, $secret, $account = '' ) {
		update_option( self::OPT_KEY_ID, sanitize_text_field( $key_id ), false );
		update_option( self::OPT_SECRET, sanitize_text_field( $secret ), false );
		update_option( self::OPT_ACCOUNT, sanitize_text_field( $account ), false );
		update_option( self::OPT_CONNECTED, time(), false );
		delete_transient( 'brzones_aa_down' );
	}

	/** Forgets the store key. */
	public static function forget_key() {
		delete_option( self::OPT_KEY_ID );
		delete_option( self::OPT_SECRET );
		delete_option( self::OPT_ACCOUNT );
		delete_option( self::OPT_CONNECTED );
	}

	/**
	 * Sends a request. Signed unless $signed is false.
	 *
	 * @param string     $method  HTTP method.
	 * @param string     $path    Path on brzones.com, e.g. /api/woocommerce/v1/address.
	 * @param array|null $data    JSON body.
	 * @param bool       $signed  Sign with the store key.
	 * @param int        $timeout Seconds to wait.
	 * @return array|WP_Error     Decoded JSON (with '_status') or an error.
	 */
	public static function request( $method, $path, $data = null, $signed = true, $timeout = 15 ) {
		$body    = null === $data ? '' : wp_json_encode( $data );
		$headers = array(
			'Accept'     => 'application/json',
			'User-Agent' => 'BRZones-Address-Autocomplete-WooCommerce/' . BRZONES_AA_VERSION . '; ' . home_url(),
		);
		if ( '' !== $body ) {
			$headers['Content-Type'] = 'application/json';
		}
		if ( $signed ) {
			if ( ! self::connected() ) {
				return new WP_Error( 'brzones_not_connected', __( 'Connect a BRZones account first.', 'brzones-address-autocomplete' ) );
			}
			$ts                             = time();
			$headers['X-BRZones-Key']       = (string) get_option( self::OPT_KEY_ID );
			$headers['X-BRZones-Timestamp'] = (string) $ts;
			$headers['X-BRZones-Signature'] = base64_encode( hash_hmac( 'sha256', $ts . "\n" . $path . "\n" . $body, (string) get_option( self::OPT_SECRET ), true ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- the signature format.
		}
		$args = array(
			'method'  => $method,
			'timeout' => $timeout,
			'headers' => $headers,
		);
		if ( '' !== $body ) {
			$args['body'] = $body;
		}
		$res = wp_remote_request( self::base() . $path, $args );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		$json = json_decode( wp_remote_retrieve_body( $res ), true );
		if ( ! is_array( $json ) ) {
			/* translators: %d: HTTP status code */
			return new WP_Error( 'brzones_bad_answer', sprintf( __( 'BRZones answered with HTTP %d.', 'brzones-address-autocomplete' ), $code ) );
		}
		$json['_status'] = $code;
		if ( $code >= 400 ) {
			$message = isset( $json['message'] ) ? (string) $json['message'] : sprintf( 'HTTP %d', $code );
			return new WP_Error( 'brzones_http_' . $code, $message, $json );
		}
		return $json;
	}
}
