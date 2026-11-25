<?php
/**
 * Storefront integration of the rates.
 *
 * @package Beziworld\TableRateShipping
 */

namespace Beziworld\TableRateShipping\Front;

use Beziworld\TableRateShipping\Settings\Settings;
use Beziworld\TableRateShipping\Shipping\TableRateMethod;
use Beziworld\TableRateShipping\Support\Templates;

defined( 'ABSPATH' ) || exit;

/**
 * Package fingerprints, hiding other methods when shipping is free and
 * the method description under the rate.
 */
class Hooks {

	public const PRECISION_OPTION = 'bwts_time_precision';

	/**
	 * Registers the hooks.
	 */
	public static function register(): void {
		add_filter( 'woocommerce_cart_shipping_packages', array( self::class, 'packages' ), 20 );
		add_filter( 'woocommerce_package_rates', array( self::class, 'hide_others' ), 100, 2 );
		add_action( 'woocommerce_after_shipping_rate', array( self::class, 'rate_details' ), 10, 2 );
		add_action( 'bwts/method_saved', array( self::class, 'refresh_precision' ) );
		add_action( 'wp_enqueue_scripts', array( self::class, 'styles' ) );
	}

	/**
	 * Adds the time bucket and the debug marker to every package, so the
	 * rates WooCommerce keeps in the session are recalculated when a time
	 * dependent rule may change its result, and on every request of an
	 * administrator in debug mode.
	 *
	 * @param mixed $packages Packages.
	 * @return mixed
	 */
	public static function packages( $packages ) {
		if ( ! is_array( $packages ) ) {
			return $packages;
		}
		$precision = (string) get_option( self::PRECISION_OPTION, '' );
		$bucket    = '' === $precision ? '' : wp_date( $precision );
		$debug     = Debug::active() ? self::request_marker() : '';
		foreach ( $packages as $index => $package ) {
			if ( ! is_array( $package ) ) {
				continue;
			}
			if ( '' !== $bucket ) {
				$packages[ $index ]['bwts_time'] = $bucket;
			}
			if ( '' !== $debug ) {
				$packages[ $index ]['bwts_debug'] = $debug;
			}
		}
		return $packages;
	}

	/**
	 * Marker that differs between requests but stays the same within one,
	 * so the debug view bypasses the session cache without calculating a
	 * package twice in the same request.
	 *
	 * @return string
	 */
	public static function request_marker(): string {
		static $marker = '';
		if ( '' === $marker ) {
			$marker = uniqid( 'd', true );
		}
		return $marker;
	}

	/**
	 * Recomputes how precise the time bucket of the packages must be.
	 */
	public static function refresh_precision(): void {
		$configs = array();
		foreach ( bwts()->methods()->instances() as $instance ) {
			$configs[] = $instance['config'];
		}
		$precision = '';
		foreach ( $configs as $config ) {
			foreach ( (array) $config['rules'] as $rule ) {
				if ( empty( $rule['enabled'] ) ) {
					continue;
				}
				foreach ( (array) ( $rule['conditions'] ?? array() ) as $condition ) {
					$type = (string) ( $condition['type'] ?? '' );
					if ( 'time' === $type ) {
						$precision = 'Y-m-d H:i';
					} elseif ( '' === $precision && in_array( $type, array( 'day_of_week', 'date' ), true ) ) {
						$precision = 'Y-m-d';
					}
				}
			}
		}
		update_option( self::PRECISION_OPTION, $precision, true );
	}

	/**
	 * Removes other rates when a table rate method with "hide other
	 * methods" is free for the package.
	 *
	 * @param mixed $rates   Rates.
	 * @param mixed $package Package.
	 * @return mixed
	 */
	public static function hide_others( $rates, $package ) {
		if ( ! is_array( $rates ) || empty( $rates ) ) {
			return $rates;
		}
		$mode = 'no';
		$keep = array();
		foreach ( $rates as $rate_id => $rate ) {
			if ( ! $rate instanceof \WC_Shipping_Rate || TableRateMethod::ID !== $rate->get_method_id() ) {
				continue;
			}
			$config = bwts()->methods()->get( (int) $rate->get_instance_id() );
			if ( 'no' === $config['hide_others'] ) {
				continue;
			}
			$result = bwts()->rates()->result( (int) $rate->get_instance_id(), is_array( $package ) ? $package : array(), $config );
			if ( empty( $result['free'] ) ) {
				continue;
			}
			$keep[] = $rate_id;
			$mode   = 'all' === $config['hide_others'] || 'all' === $mode ? 'all' : 'keep_pickup';
		}
		if ( empty( $keep ) ) {
			return $rates;
		}

		/**
		 * Filters the method ids that stay visible next to free table rate
		 * shipping in the "keep local pickup" mode.
		 *
		 * @param array $methods Method ids.
		 */
		$pickup   = (array) apply_filters( 'bwts/pickup_methods', array( 'local_pickup', 'pickup_location' ) );
		$filtered = array();
		foreach ( $rates as $rate_id => $rate ) {
			$method = $rate instanceof \WC_Shipping_Rate ? $rate->get_method_id() : '';
			if ( in_array( $rate_id, $keep, true ) || ( 'keep_pickup' === $mode && in_array( $method, $pickup, true ) ) ) {
				$filtered[ $rate_id ] = $rate;
			}
		}

		/**
		 * Filters the rates left after hiding other methods.
		 *
		 * @param array $filtered Rates kept.
		 * @param array $rates    All rates.
		 * @param array $package  Package.
		 */
		return apply_filters( 'bwts/rates_after_hiding', $filtered, $rates, $package );
	}

	/**
	 * Description and delivery time below a rate in the classic cart and checkout.
	 *
	 * @param mixed $rate  Rate.
	 * @param mixed $index Package index.
	 */
	public static function rate_details( $rate, $index = 0 ): void {
		if ( ! $rate instanceof \WC_Shipping_Rate || TableRateMethod::ID !== $rate->get_method_id() || ! Settings::get( 'show_details', true ) ) {
			return;
		}
		$config = bwts()->methods()->get( (int) $rate->get_instance_id() );
		if ( '' === (string) $config['description'] && '' === (string) $config['delivery_time'] ) {
			return;
		}
		Templates::render(
			'front/rate-details.php',
			array(
				'rate'          => $rate,
				'description'   => (string) $config['description'],
				'delivery_time' => (string) $config['delivery_time'],
			)
		);
	}

	/**
	 * Small stylesheet of the storefront output.
	 */
	public static function styles(): void {
		wp_register_style( 'bwts-front', BWTS_URL . 'assets/front/front.css', array(), BWTS_VERSION );
		wp_enqueue_style( 'bwts-front' );
	}
}
