<?php
/**
 * Plugin Uninstall Handler
 *
 * Fired when the plugin is uninstalled.
 * Cleans up all plugin data from the database.
 *
 * @package COD_Express_Checkout
 */

// Exit if not called from WordPress.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Clean up plugin data on uninstall.
 *
 * Only runs when the plugin is deleted (not deactivated).
 * Removes all options and transients created by the plugin.
 */
function cod_express_checkout_uninstall() {
	global $wpdb;

	// Check if we should delete data.
	// Uncomment the following lines to preserve data on uninstall by default.
	// $options = get_option( 'cod_express_checkout_settings', array() );
	// if ( empty( $options['delete_data_on_uninstall'] ) ) {
	//     return;
	// }

	// Delete plugin options.
	delete_option( 'cod_express_checkout_settings' );
	delete_option( 'cod_express_checkout_version' );

	// Delete transients.
	delete_transient( 'cod_express_checkout_cod_enabled' );

	// Delete rate limiting transients (pattern-based).
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Direct query required for pattern-based transient cleanup on uninstall.
	$wpdb->query(
		$wpdb->prepare(
			"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
			$wpdb->esc_like( '_transient_cod_express_rate_' ) . '%'
		)
	);

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Direct query required for pattern-based transient cleanup on uninstall.
	$wpdb->query(
		$wpdb->prepare(
			"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
			$wpdb->esc_like( '_transient_timeout_cod_express_rate_' ) . '%'
		)
	);

	// Note: We intentionally do NOT delete order meta (_cod_express_order)
	// as this would remove important order tracking information.
	// Orders should retain their metadata for historical records.

	/**
	 * Fires after plugin data cleanup.
	 *
	 * Use this hook to clean up any additional data added by extensions.
	 *
	 * @since 1.0.0
	 */
	do_action( 'cod_express_checkout_uninstalled' );

	// Clear any cached data.
	wp_cache_flush();
}

// Run uninstall.
cod_express_checkout_uninstall();
