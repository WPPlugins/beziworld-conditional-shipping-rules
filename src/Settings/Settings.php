<?php
/**
 * Global plugin settings.
 *
 * @package Beziworld\TableRateShipping
 */

namespace Beziworld\TableRateShipping\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Reads, sanitises and stores the global settings in one option.
 * Settings of a single shipping method live with that method instance.
 */
class Settings {

	public const OPTION = 'bwts_settings';

	/**
	 * Request cache.
	 *
	 * @var array<string, mixed>|null
	 */
	private static $cache = null;

	/**
	 * Default values.
	 *
	 * @return array<string, mixed>
	 */
	public static function defaults(): array {
		$defaults = array(
			'debug'            => false,
			'notice_enabled'   => true,
			'notice_cart'      => true,
			'notice_minicart'  => true,
			'notice_checkout'  => true,
			'notice_added'     => false,
			'notice_bar'       => true,
			'notice_button'    => true,
			'notice_text'      => '',
			'notice_reached'   => '',
			'show_details'     => true,
			'currency'         => 'auto',
			'keep_data'        => true,
		);

		/**
		 * Filters the default global settings.
		 *
		 * @param array $defaults Defaults.
		 */
		return (array) apply_filters( 'bwts/default_settings', $defaults );
	}

	/**
	 * All settings merged with defaults.
	 *
	 * @return array<string, mixed>
	 */
	public static function all(): array {
		if ( null === self::$cache ) {
			$stored      = get_option( self::OPTION, array() );
			self::$cache = array_merge( self::defaults(), is_array( $stored ) ? $stored : array() );
		}
		return self::$cache;
	}

	/**
	 * One setting.
	 *
	 * @param string $key     Key.
	 * @param mixed  $default Fallback.
	 * @return mixed
	 */
	public static function get( string $key, $default = null ) {
		$all = self::all();
		return array_key_exists( $key, $all ) ? $all[ $key ] : $default;
	}

	/**
	 * Sanitises raw form or API input.
	 *
	 * @param array<string, mixed> $raw Raw values.
	 * @return array<string, mixed>
	 */
	public static function sanitize( array $raw ): array {
		$current = self::all();
		$clean   = array();
		foreach ( array( 'debug', 'notice_enabled', 'notice_cart', 'notice_minicart', 'notice_checkout', 'notice_added', 'notice_bar', 'notice_button', 'show_details', 'keep_data' ) as $key ) {
			$clean[ $key ] = array_key_exists( $key, $raw ) ? ! empty( $raw[ $key ] ) && '0' !== (string) $raw[ $key ] : (bool) $current[ $key ];
		}
		foreach ( array( 'notice_text', 'notice_reached' ) as $key ) {
			$clean[ $key ] = array_key_exists( $key, $raw ) ? sanitize_text_field( (string) $raw[ $key ] ) : (string) $current[ $key ];
		}
		$currency          = array_key_exists( 'currency', $raw ) ? sanitize_key( (string) $raw['currency'] ) : (string) $current['currency'];
		$clean['currency'] = in_array( $currency, array( 'auto', 'off' ), true ) ? $currency : 'auto';

		/**
		 * Filters sanitised settings before they are saved. Add-ons sanitise
		 * their own keys here.
		 *
		 * @param array $clean Sanitised values.
		 * @param array $raw   Raw input.
		 */
		return (array) apply_filters( 'bwts/sanitize_settings', $clean, $raw );
	}

	/**
	 * Saves settings.
	 *
	 * @param array<string, mixed> $raw Raw values.
	 * @return array<string, mixed> Saved values.
	 */
	public static function save( array $raw ): array {
		$clean = self::sanitize( $raw );
		update_option( self::OPTION, $clean, true );
		self::$cache = null;
		if ( class_exists( 'WC_Cache_Helper' ) ) {
			\WC_Cache_Helper::get_transient_version( 'shipping', true );
		}
		return self::all();
	}

	/**
	 * Clears the request cache.
	 */
	public static function flush(): void {
		self::$cache = null;
	}
}
