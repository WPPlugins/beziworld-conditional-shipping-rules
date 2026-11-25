<?php
/**
 * Global helper functions.
 *
 * @package Beziworld\TableRateShipping
 */

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'bwts' ) ) {
	/**
	 * Returns the service container of the plugin.
	 *
	 * @return \Beziworld\TableRateShipping\Plugin
	 */
	function bwts() {
		return \Beziworld\TableRateShipping\Plugin::instance();
	}
}

if ( ! function_exists( 'bwts_is_pro' ) ) {
	/**
	 * Tells whether a paid add-on announced itself through the bwts/is_pro filter.
	 *
	 * The plugin itself never limits a feature by this flag; add-ons may use
	 * it to detect each other.
	 *
	 * @return bool
	 */
	function bwts_is_pro() {
		/**
		 * Filters whether a paid add-on is active.
		 *
		 * @param bool $is_pro Default false.
		 */
		return (bool) apply_filters( 'bwts/is_pro', false );
	}
}
