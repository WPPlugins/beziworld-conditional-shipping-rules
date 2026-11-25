<?php
/**
 * Activation and upgrades.
 *
 * @package Beziworld\TableRateShipping
 */

namespace Beziworld\TableRateShipping\Install;

defined( 'ABSPATH' ) || exit;

/**
 * The plugin keeps its data in WooCommerce method options and one
 * settings option, so activation only records the version.
 */
class Installer {

	public const VERSION_OPTION = 'bwts_version';

	/**
	 * Activation hook.
	 */
	public static function activate(): void {
		self::maybe_upgrade();
		if ( class_exists( 'WC_Cache_Helper' ) ) {
			\WC_Cache_Helper::get_transient_version( 'shipping', true );
		}
	}

	/**
	 * Runs upgrade routines when the stored version differs.
	 */
	public static function maybe_upgrade(): void {
		$stored = (string) get_option( self::VERSION_OPTION, '' );
		if ( BWTS_VERSION === $stored ) {
			return;
		}
		if ( false === get_option( 'bwts_settings', false ) ) {
			add_option( 'bwts_settings', array(), '', true );
		}
		update_option( self::VERSION_OPTION, BWTS_VERSION, false );

		/**
		 * Fires after the plugin was installed or upgraded.
		 *
		 * @param string $stored Previous version, empty on a new install.
		 */
		do_action( 'bwts/upgraded', $stored );
	}
}
