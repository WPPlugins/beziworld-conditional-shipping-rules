<?php
/**
 * Uninstall cleanup.
 *
 * Methods and rules are kept unless the merchant switched off "Keep
 * methods and rules when the plugin is deleted". Then every table rate
 * instance is removed from the shipping zones together with its settings,
 * and the options of the plugin are deleted.
 *
 * @package Beziworld\TableRateShipping
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Removes the plugin data of the current site when the merchant asked for it.
 */
function bwts_uninstall_site() {
	global $wpdb;

	$settings = get_option( 'bwts_settings', array() );
	$keep     = ! is_array( $settings ) || ! array_key_exists( 'keep_data', $settings ) || ! empty( $settings['keep_data'] );
	if ( $keep ) {
		return;
	}

	$table = $wpdb->prefix . 'woocommerce_shipping_zone_methods';
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- WooCommerce may be inactive during uninstall, so its API is not available.
	$exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
	if ( $exists === $table ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Reading the instances of the plugin method.
		$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT instance_id FROM %i WHERE method_id = %s', $table, 'bwts_table_rate' ) );
		foreach ( (array) $ids as $bwts_id ) {
			delete_option( 'woocommerce_bwts_table_rate_' . (int) $bwts_id . '_settings' );
			delete_option( 'bwts_method_' . (int) $bwts_id );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Removing the plugin method from the zones.
		$wpdb->delete( $table, array( 'method_id' => 'bwts_table_rate' ) );
	}

	foreach ( array( 'bwts_settings', 'bwts_version', 'bwts_time_precision' ) as $bwts_option ) {
		delete_option( $bwts_option );
	}

	// Rule options of instances removed together with a whole zone, which WooCommerce deletes without a per-method hook.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Listing the plugin options by prefix during uninstall.
	$orphans = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( 'bwts_method_' ) . '%' ) );
	foreach ( (array) $orphans as $bwts_option ) {
		delete_option( (string) $bwts_option );
	}

	$uploads = wp_upload_dir( null, false );
	$exports = trailingslashit( (string) $uploads['basedir'] ) . 'beziworld-conditional-shipping-rules';
	if ( is_dir( $exports ) ) {
		global $wp_filesystem;
		if ( ! function_exists( 'WP_Filesystem' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		if ( WP_Filesystem() && $wp_filesystem ) {
			$wp_filesystem->rmdir( $exports, true );
		}
	}
	if ( class_exists( 'WC_Cache_Helper' ) ) {
		WC_Cache_Helper::get_transient_version( 'shipping', true );
	}
}

if ( is_multisite() ) {
	$bwts_sites = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);
	foreach ( $bwts_sites as $bwts_site_id ) {
		switch_to_blog( (int) $bwts_site_id );
		bwts_uninstall_site();
		restore_current_blog();
	}
} else {
	bwts_uninstall_site();
}
