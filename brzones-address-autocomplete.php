<?php
/**
 * Plugin Name:          BRZones Address Autocomplete
 * Plugin URI:           https://www.brzones.com/woocommerce/connect?product=address
 * Description:          Fills in the state and city at WooCommerce checkout as soon as the buyer types a postcode. Works with the Checkout block and the classic checkout.
 * Version:              1.0.1
 * Requires at least:    6.3
 * Requires PHP:         7.4
 * Author:               BRZones
 * Author URI:           https://www.brzones.com
 * License:              GPLv2 or later
 * License URI:          https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:          brzones-address-autocomplete
 * WC requires at least: 8.0
 * WC tested up to:      11.3
 * Requires Plugins:     woocommerce
 *
 * @package BRZones_Address_Autocomplete
 */

defined( 'ABSPATH' ) || exit;

define( 'BRZONES_AA_VERSION', '1.0.1' );
define( 'BRZONES_AA_FILE', __FILE__ );
define( 'BRZONES_AA_DIR', plugin_dir_path( __FILE__ ) );

/*
 * The BRZones site the plugin talks to. Stores use https://www.brzones.com; a test site can be set in wp-config.php
 * with define( 'BRZONES_ADDRESS_API_BASE', 'https://...' ) or the brzones_address_autocomplete_api_base filter.
 */
if ( ! defined( 'BRZONES_ADDRESS_API_BASE' ) ) {
	define( 'BRZONES_ADDRESS_API_BASE', 'https://www.brzones.com' );
}

// HPOS (custom order tables) and the Cart / Checkout blocks: the plugin only fills address fields, so both work.
add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', BRZONES_AA_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', BRZONES_AA_FILE, true );
		}
	}
);

add_action(
	'plugins_loaded',
	function () {
		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action(
				'admin_notices',
				function () {
					echo '<div class="notice notice-error"><p>' . esc_html__( 'BRZones Address Autocomplete needs WooCommerce to be installed and active.', 'brzones-address-autocomplete' ) . '</p></div>';
				}
			);
			return;
		}
		require_once BRZONES_AA_DIR . 'includes/class-brzones-aa-api.php';
		require_once BRZONES_AA_DIR . 'includes/class-brzones-aa-lookup.php';
		require_once BRZONES_AA_DIR . 'includes/class-brzones-aa-admin.php';
		BRZones_AA_Lookup::init();
		BRZones_AA_Admin::init();
	}
);

add_filter(
	'plugin_action_links_' . plugin_basename( __FILE__ ),
	function ( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=brzones-address' ) ) . '">' . esc_html__( 'Settings', 'brzones-address-autocomplete' ) . '</a>' );
		return $links;
	}
);
