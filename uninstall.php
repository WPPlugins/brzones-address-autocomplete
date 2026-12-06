<?php
/**
 * Removes the plugin's options when it is deleted. Saved postcode answers expire on their own within a day.
 *
 * @package BRZones_Address_Autocomplete
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

foreach ( array( 'brzones_aa_key_id', 'brzones_aa_secret', 'brzones_aa_account', 'brzones_aa_connected_at', 'brzones_aa_enabled', 'brzones_aa_hint', 'brzones_aa_postcode_first' ) as $brzones_aa_option ) {
	delete_option( $brzones_aa_option );
}
delete_transient( 'brzones_aa_down' );
