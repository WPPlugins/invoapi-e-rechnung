<?php
/**
 * Removes the plugin's settings. Invoices and their order data stay: they have to
 * be kept for the statutory retention period (§ 147 AO, § 14b UStG).
 *
 * @package InvoapiERechnung
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

global $wpdb;
$invoapi_wc_options = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( 'invoapi_wc_' ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
foreach ( $invoapi_wc_options as $invoapi_wc_option ) {
	// The invoice counter stays, so a reinstall continues the sequence instead of reusing numbers.
	if ( 'invoapi_wc_number_next' !== $invoapi_wc_option ) {
		delete_option( $invoapi_wc_option );
	}
}
