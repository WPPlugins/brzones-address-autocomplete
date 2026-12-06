<?php
/**
 * The checkout side: a REST route the browser asks (postcode -> state and city) and the script that fills the fields.
 *
 * The browser never talks to brzones.com: it asks this site (/wp-json/brzones-aa/v1/lookup), which asks BRZones with
 * the store key. Answers are kept for a day per country and postcode, so a postcode is looked up once a day at most.
 *
 * @package BRZones_Address_Autocomplete
 */

defined( 'ABSPATH' ) || exit;

/**
 * Lookups and the checkout script.
 */
class BRZones_AA_Lookup {

	const OPT_ENABLED = 'brzones_aa_enabled';
	const OPT_HINT    = 'brzones_aa_hint';
	const OPT_ORDER   = 'brzones_aa_postcode_first';

	/** Field priority that moves the postcode up: after the country (40), before the street (50) on the classic checkout; the Checkout block keeps name and street together and puts it before city and state. */
	const POSTCODE_PRIORITY = 45;

	/** Lookups one buyer (IP address) may make per minute. */
	const PER_MINUTE = 30;

	/** Seconds to wait for BRZones: the buyer is typing, so a slow answer is no answer. */
	const TIMEOUT = 5;

	/** Hooks. */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_filter( 'woocommerce_default_address_fields', array( __CLASS__, 'postcode_first_fields' ), 20 );
		add_filter( 'woocommerce_get_country_locale', array( __CLASS__, 'postcode_first_locale' ), 20 );
	}

	/**
	 * True when the postcode should come right after the country (so the buyer picks a country, types the postcode and
	 * the state and city are already there when they get to them).
	 *
	 * @return bool
	 */
	public static function postcode_first() {
		return 'yes' === get_option( self::OPT_ORDER, 'yes' ) && self::active();
	}

	/**
	 * Default address fields (classic checkout, My account, and the Checkout block's defaults): postcode after country.
	 *
	 * @param array $fields Fields.
	 * @return array
	 */
	public static function postcode_first_fields( $fields ) {
		if ( is_array( $fields ) && isset( $fields['postcode'] ) && self::postcode_first() ) {
			$fields['postcode']['priority'] = self::POSTCODE_PRIORITY;
		}
		return $fields;
	}

	/**
	 * Per-country field order: the postcode comes after the country in every country that has a postcode (the Checkout
	 * block takes the order from here, not from the default fields). Countries with their own order (Japan, Austria ...)
	 * keep the rest of it.
	 *
	 * @param array $locale Country locales.
	 * @return array
	 */
	public static function postcode_first_locale( $locale ) {
		if ( ! is_array( $locale ) || ! self::postcode_first() ) {
			return $locale;
		}
		foreach ( array_keys( WC()->countries->get_countries() ) as $country ) {
			if ( ! isset( $locale[ $country ] ) || ! is_array( $locale[ $country ] ) ) {
				$locale[ $country ] = array();
			}
			if ( empty( $locale[ $country ]['postcode']['hidden'] ) ) {
				$locale[ $country ]['postcode']['priority'] = self::POSTCODE_PRIORITY;
			}
		}
		return $locale;
	}

	/**
	 * True when lookups are switched on and a key is saved.
	 *
	 * @return bool
	 */
	public static function active() {
		return 'yes' === get_option( self::OPT_ENABLED, 'yes' ) && BRZones_AA_API::connected();
	}

	/** GET /wp-json/brzones-aa/v1/lookup?country=AU&postcode=2000 (public: buyers are not signed in). */
	public static function routes() {
		register_rest_route(
			'brzones-aa/v1',
			'/lookup',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'rest_lookup' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'country'  => array(
						'type'              => 'string',
						'required'          => true,
						'sanitize_callback' => 'sanitize_text_field',
					),
					'postcode' => array(
						'type'              => 'string',
						'required'          => true,
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);
	}

	/**
	 * A postcode as looked up: upper case, single spaces, letters, digits, spaces and dashes only.
	 *
	 * @param string $postcode Raw value.
	 * @return string Empty when it cannot be a postcode.
	 */
	public static function clean_postcode( $postcode ) {
		$p = strtoupper( trim( preg_replace( '/\s+/', ' ', (string) $postcode ) ) );
		return preg_match( '/^[A-Z0-9][A-Z0-9 \-]{1,11}$/', $p ) ? $p : '';
	}

	/**
	 * REST handler.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function rest_lookup( $request ) {
		$result = self::lookup( (string) $request->get_param( 'country' ), (string) $request->get_param( 'postcode' ), true );
		$status = isset( $result['code'] ) && 'rate_limited' === $result['code'] ? 429 : 200;
		$res    = new WP_REST_Response( $result, $status );
		$res->header( 'Cache-Control', ! empty( $result['ok'] ) ? 'private, max-age=3600' : 'no-store' );
		return $res;
	}

	/**
	 * Looks a postcode up: the saved answer, else BRZones.
	 *
	 * @param string $country  ISO country code.
	 * @param string $postcode Postcode.
	 * @param bool   $limit    Apply the per-buyer budget (the REST route; not the settings page's try box).
	 * @return array {ok, code?, country, postcode, state (WooCommerce state code or ''), stateName, city, cities}
	 */
	public static function lookup( $country, $postcode, $limit ) {
		if ( ! self::active() ) {
			return array(
				'ok'   => false,
				'code' => 'off',
			);
		}
		$country  = strtoupper( trim( (string) $country ) );
		$postcode = self::clean_postcode( $postcode );
		if ( ! preg_match( '/^[A-Z]{2}$/', $country ) || '' === $postcode ) {
			return array(
				'ok'   => false,
				'code' => 'input',
			);
		}
		$key   = 'brzones_aa_pc_' . md5( $country . '|' . $postcode );
		$saved = get_transient( $key );
		if ( is_array( $saved ) ) {
			return $saved;
		}
		if ( $limit && ! self::take_budget() ) {
			return array(
				'ok'   => false,
				'code' => 'rate_limited',
			);
		}
		if ( get_transient( 'brzones_aa_down' ) ) {
			return array(
				'ok'   => false,
				'code' => 'unavailable',
			);
		}
		$res = BRZones_AA_API::request(
			'POST',
			'/api/woocommerce/v1/address',
			array(
				'country'  => $country,
				'postcode' => $postcode,
				'buyer'    => substr( wp_hash( self::buyer_ip() ), 0, 16 ),
			),
			true,
			self::TIMEOUT
		);
		if ( is_wp_error( $res ) ) {
			$status = (int) ( is_array( $res->get_error_data() ) && isset( $res->get_error_data()['_status'] ) ? $res->get_error_data()['_status'] : 0 );
			if ( 429 === $status ) {
				return array(
					'ok'   => false,
					'code' => 'rate_limited',
				);
			}
			// Network trouble or a server error: do not make buyers wait on it again for a minute.
			if ( 0 === $status || $status >= 500 ) {
				set_transient( 'brzones_aa_down', 1, MINUTE_IN_SECONDS );
			}
			return array(
				'ok'   => false,
				'code' => 'unavailable',
			);
		}
		if ( empty( $res['ok'] ) ) {
			$out = array(
				'ok'       => false,
				'code'     => isset( $res['code'] ) ? sanitize_key( $res['code'] ) : 'not_found',
				'country'  => $country,
				'postcode' => $postcode,
			);
			if ( 'not_found' === $out['code'] ) {
				set_transient( $key, $out, HOUR_IN_SECONDS );
			}
			return $out;
		}
		$cities = array();
		if ( isset( $res['cities'] ) && is_array( $res['cities'] ) ) {
			foreach ( $res['cities'] as $c ) {
				$c = sanitize_text_field( (string) $c );
				if ( '' !== $c && ! in_array( $c, $cities, true ) && count( $cities ) < 50 ) {
					$cities[] = $c;
				}
			}
		}
		$state_name = isset( $res['state'] ) ? sanitize_text_field( (string) $res['state'] ) : '';
		$out        = array(
			'ok'        => true,
			'country'   => $country,
			'postcode'  => $postcode,
			'state'     => self::state_code( $country, isset( $res['stateCode'] ) ? (string) $res['stateCode'] : '', $state_name, isset( $res['province'] ) ? (string) $res['province'] : '' ),
			'stateName' => $state_name,
			'city'      => isset( $res['city'] ) ? sanitize_text_field( (string) $res['city'] ) : '',
			'cities'    => $cities,
		);
		set_transient( $key, $out, DAY_IN_SECONDS );
		return $out;
	}

	/**
	 * Folds a name for matching: lower case letters and digits only.
	 *
	 * @param string $s Text.
	 * @return string
	 */
	private static function fold( $s ) {
		return preg_replace( '/[^a-z0-9]/', '', strtolower( remove_accents( (string) $s ) ) );
	}

	/**
	 * The WooCommerce state code for what BRZones found ('' when the country has no state list or nothing matches).
	 *
	 * @param string $country    ISO country code.
	 * @param string $code       State code from BRZones (NSW, CA ...).
	 * @param string $name       State name from BRZones.
	 * @param string $province   Province name from BRZones (as Shopify shows it).
	 * @return string
	 */
	public static function state_code( $country, $code, $name, $province ) {
		$states = WC()->countries->get_states( $country );
		if ( ! is_array( $states ) || empty( $states ) ) {
			return '';
		}
		$code = strtoupper( trim( $code ) );
		if ( '' !== $code && isset( $states[ $code ] ) ) {
			return $code;
		}
		$want = array_filter( array( self::fold( $name ), self::fold( $province ), self::fold( $code ) ) );
		foreach ( $states as $k => $label ) {
			$have = array( self::fold( $k ), self::fold( html_entity_decode( (string) $label, ENT_QUOTES, 'UTF-8' ) ) );
			if ( array_intersect( $want, $have ) ) {
				return (string) $k;
			}
		}
		return '';
	}

	/**
	 * The buyer's IP address (for the per-minute budget only; it is not sent to BRZones, only a hash of it).
	 *
	 * @return string
	 */
	private static function buyer_ip() {
		return class_exists( 'WC_Geolocation' ) ? (string) WC_Geolocation::get_ip_address() : '';
	}

	/**
	 * Takes one lookup from this buyer's budget for the current minute.
	 *
	 * @return bool False when the budget is used up.
	 */
	private static function take_budget() {
		$key = 'brzones_aa_rl_' . md5( self::buyer_ip() . '|' . gmdate( 'YmdHi' ) );
		$n   = (int) get_transient( $key );
		if ( $n >= self::PER_MINUTE ) {
			return false;
		}
		set_transient( $key, $n + 1, 2 * MINUTE_IN_SECONDS );
		return true;
	}

	/** The checkout script: on checkout pages (block or shortcode) and on My account address forms. */
	public static function enqueue() {
		if ( ! self::active() ) {
			return;
		}
		if ( ! ( function_exists( 'is_checkout' ) && is_checkout() ) && ! ( function_exists( 'is_wc_endpoint_url' ) && is_wc_endpoint_url( 'edit-address' ) ) ) {
			return;
		}
		wp_enqueue_script(
			'brzones-address-autocomplete',
			plugins_url( 'assets/brzones-address-autocomplete.js', BRZONES_AA_FILE ),
			array(),
			BRZONES_AA_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
		wp_localize_script(
			'brzones-address-autocomplete',
			'brzonesAddressAutocomplete',
			array(
				'url'  => esc_url_raw( rest_url( 'brzones-aa/v1/lookup' ) ),
				'hint' => 'yes' === get_option( self::OPT_HINT, 'yes' ),
				't'    => array(
					'found'  => __( 'Filled in from the postcode', 'brzones-address-autocomplete' ),
					/* translators: %d: number of places that share the postcode */
					'places' => __( '%d places use this postcode: pick the city', 'brzones-address-autocomplete' ),
				),
			)
		);
		wp_register_style( 'brzones-address-autocomplete', false, array(), BRZONES_AA_VERSION );
		wp_enqueue_style( 'brzones-address-autocomplete' );
		wp_add_inline_style( 'brzones-address-autocomplete', '.brzones-aa-hint{font-size:.875em;margin:4px 0 0;opacity:.8}' );
	}
}
