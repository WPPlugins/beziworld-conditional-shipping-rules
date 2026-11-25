<?php
/**
 * Multi-currency support.
 *
 * @package Beziworld\TableRateShipping
 */

namespace Beziworld\TableRateShipping\Currency;

use Beziworld\TableRateShipping\Settings\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Converts amounts entered in the store currency (costs, thresholds, cart
 * value limits) into the currency the customer shops in.
 *
 * Known switchers are detected automatically: WPML WooCommerce Multilingual,
 * Aelia Currency Switcher, FOX (WOOCS) and CURCY. Any other switcher can
 * provide the rate through the bwts/currency_rate filter.
 */
class Currency {

	/**
	 * Request cache of the rate.
	 *
	 * @var float|null
	 */
	private $rate = null;

	/**
	 * Exchange rate from the store currency to the active currency.
	 *
	 * @return float
	 */
	public function rate(): float {
		if ( null !== $this->rate ) {
			return $this->rate;
		}
		$rate = 1.0;
		if ( 'off' !== Settings::get( 'currency', 'auto' ) ) {
			$rate = $this->detect();
		}

		/**
		 * Filters the exchange rate from the store currency to the currency
		 * of the cart. Amounts configured in the rules are multiplied by it.
		 *
		 * @param float  $rate     Rate, 1 when the cart uses the store currency.
		 * @param string $currency Active currency code.
		 */
		$rate       = (float) apply_filters( 'bwts/currency_rate', $rate, get_woocommerce_currency() );
		$this->rate = $rate > 0 ? $rate : 1.0;
		return $this->rate;
	}

	/**
	 * Converts an amount.
	 *
	 * @param float $amount Amount in the store currency.
	 * @return float
	 */
	public function convert( float $amount ): float {
		return $amount * $this->rate();
	}

	/**
	 * Forgets the cached rate.
	 */
	public function reset(): void {
		$this->rate = null;
	}

	/**
	 * Rate of a detected currency switcher.
	 *
	 * @return float
	 */
	private function detect(): float {
		$base   = (string) get_option( 'woocommerce_currency' );
		$active = (string) get_woocommerce_currency();
		if ( '' === $base || $base === $active ) {
			return 1.0;
		}
		if ( has_filter( 'wcml_raw_price_amount' ) ) {
			// WooCommerce Multilingual documents this filter for converting raw amounts.
			return (float) apply_filters( 'wcml_raw_price_amount', 1.0, $active ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Third-party filter.
		}
		if ( has_filter( 'wc_aelia_cs_convert' ) ) {
			return (float) apply_filters( 'wc_aelia_cs_convert', 1.0, $base, $active ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Third-party filter.
		}
		if ( has_filter( 'woocs_exchange_value' ) ) {
			return (float) apply_filters( 'woocs_exchange_value', 1.0 ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Third-party filter.
		}
		if ( function_exists( 'wmc_get_price' ) ) {
			return (float) wmc_get_price( 1.0, $active );
		}
		return 1.0;
	}
}
