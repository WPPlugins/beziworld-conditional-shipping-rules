<?php
/**
 * Free shipping progress notice.
 *
 * @package Beziworld\TableRateShipping
 */

namespace Beziworld\TableRateShipping\Front;

use Beziworld\TableRateShipping\Settings\Settings;
use Beziworld\TableRateShipping\Shipping\TableRateMethod;
use Beziworld\TableRateShipping\Support\Templates;

defined( 'ABSPATH' ) || exit;

/**
 * Tells the customer how much is missing to free shipping, in the classic
 * cart, mini cart and checkout, after adding a product, and (through the
 * Store API) in the cart and checkout blocks.
 *
 * The notice is computed from the current cart on every render and is
 * never stored in the customer session.
 */
class FreeShippingNotice {

	/**
	 * Whether a product was added in this request.
	 *
	 * @var bool
	 */
	private static $added = false;

	/**
	 * Registers the hooks.
	 */
	public static function register(): void {
		add_action( 'woocommerce_before_cart_totals', array( self::class, 'cart' ) );
		add_action( 'woocommerce_widget_shopping_cart_before_buttons', array( self::class, 'mini_cart' ) );
		add_action( 'woocommerce_review_order_before_payment', array( self::class, 'checkout' ) );
		add_action( 'woocommerce_add_to_cart', array( self::class, 'mark_added' ) );
		add_action( 'wp_loaded', array( self::class, 'after_add_to_cart' ), 30 );
	}

	/**
	 * Notice data for the current cart, or null when nothing should be shown.
	 *
	 * @return array<string, mixed>|null
	 */
	public static function data(): ?array {
		if ( ! Settings::get( 'notice_enabled', true ) || ! function_exists( 'WC' ) || ! WC()->cart || WC()->cart->is_empty() || ! WC()->cart->needs_shipping() ) {
			return null;
		}
		$packages = WC()->cart->get_shipping_packages();
		$package  = is_array( $packages ) && $packages ? (array) reset( $packages ) : array();
		if ( empty( $package['contents'] ) ) {
			return null;
		}
		return self::for_package( $package );
	}

	/**
	 * Notice data for a package.
	 *
	 * @param array<string, mixed> $package Package.
	 * @return array<string, mixed>|null
	 */
	public static function for_package( array $package ): ?array {
		$zone = \WC_Shipping_Zones::get_zone_matching_package( $package );
		$best = null;
		foreach ( $zone->get_shipping_methods( true ) as $method ) {
			if ( TableRateMethod::ID !== $method->id ) {
				continue;
			}
			$instance_id = (int) $method->instance_id;
			$config      = bwts()->methods()->get( $instance_id );
			if ( empty( $config['notice'] ) || '' === (string) $config['free_threshold'] ) {
				continue;
			}
			$result = bwts()->rates()->result( $instance_id, $package, $config );
			if ( empty( $result['available'] ) ) {
				continue;
			}
			$threshold = (float) $result['threshold'];
			$value     = (float) $result['value'];
			$entry     = array(
				'state'       => $result['free'] ? 'reached' : 'progress',
				'instance_id' => $instance_id,
				'method'      => (string) $config['title'],
				'threshold'   => $threshold,
				'value'       => $value,
				'remaining'   => $result['free'] ? 0.0 : max( 0.0, (float) $result['remaining'] ),
				'percent'     => $threshold > 0 ? (int) min( 100, floor( $value / $threshold * 100 ) ) : 100,
			);
			if ( null === $best || ( 'reached' === $entry['state'] && 'reached' !== $best['state'] ) || ( $entry['state'] === $best['state'] && $entry['remaining'] < $best['remaining'] ) ) {
				$best = $entry;
			}
		}
		if ( null === $best ) {
			return null;
		}
		$best['message']    = self::message( $best );
		$best['bar']        = (bool) Settings::get( 'notice_bar', true );
		$best['button']     = (bool) Settings::get( 'notice_button', true ) && 'progress' === $best['state'];
		$best['shop_url']   = (string) wc_get_page_permalink( 'shop' );
		$best['shop_label'] = __( 'Continue shopping', 'beziworld-conditional-shipping-rules' );

		/**
		 * Filters the free shipping notice data before it is rendered or
		 * sent to the cart and checkout blocks.
		 *
		 * @param array $best    Data: state, method, threshold, value, remaining, percent, message.
		 * @param array $package Package.
		 */
		$best = apply_filters( 'bwts/free_shipping_notice', $best, $package );
		return is_array( $best ) ? $best : null;
	}

	/**
	 * Plain text message of the notice.
	 *
	 * @param array<string, mixed> $data Notice data.
	 * @return string
	 */
	public static function message( array $data ): string {
		$remaining = self::price( (float) $data['remaining'] );
		$threshold = self::price( (float) $data['threshold'] );
		$method    = (string) $data['method'];
		if ( 'reached' === $data['state'] ) {
			$custom = (string) Settings::get( 'notice_reached', '' );
			/* translators: %s: shipping method name. */
			$text = '' !== $custom ? $custom : __( 'Good news: your order ships free with %s.', 'beziworld-conditional-shipping-rules' );
		} else {
			$custom = (string) Settings::get( 'notice_text', '' );
			/* translators: 1: missing amount, 2: shipping method name. */
			$text = '' !== $custom ? $custom : __( 'Add %1$s more to your cart to get free shipping with %2$s.', 'beziworld-conditional-shipping-rules' );
		}
		if ( '' !== $custom ) {
			return strtr(
				$text,
				array(
					'{remaining}' => $remaining,
					'{threshold}' => $threshold,
					'{method}'    => $method,
				)
			);
		}
		return 'reached' === $data['state'] ? sprintf( $text, $method ) : sprintf( $text, $remaining, $method );
	}

	/**
	 * Price as plain text in the cart currency.
	 *
	 * @param float $amount Amount.
	 * @return string
	 */
	public static function price( float $amount ): string {
		return html_entity_decode( wp_strip_all_tags( wc_price( $amount ) ), ENT_QUOTES, 'UTF-8' );
	}

	/**
	 * Renders the notice.
	 *
	 * @param string $location cart, mini-cart or checkout.
	 */
	public static function render( string $location ): void {
		$data = self::data();
		if ( null === $data ) {
			return;
		}
		Templates::render(
			'front/free-shipping-notice.php',
			array(
				'data'     => $data,
				'location' => $location,
			)
		);
	}

	/**
	 * Classic cart.
	 */
	public static function cart(): void {
		if ( Settings::get( 'notice_cart', true ) ) {
			self::render( 'cart' );
		}
	}

	/**
	 * Classic mini cart.
	 */
	public static function mini_cart(): void {
		if ( Settings::get( 'notice_minicart', true ) ) {
			self::render( 'mini-cart' );
		}
	}

	/**
	 * Classic checkout, refreshed with the order review.
	 */
	public static function checkout(): void {
		if ( Settings::get( 'notice_checkout', true ) ) {
			self::render( 'checkout' );
		}
	}

	/**
	 * Remembers that a product was added.
	 */
	public static function mark_added(): void {
		self::$added = true;
	}

	/**
	 * Adds the notice to the WooCommerce notices after a product was added
	 * without AJAX.
	 */
	public static function after_add_to_cart(): void {
		if ( ! self::$added || ! Settings::get( 'notice_added', false ) || wp_doing_ajax() || ! function_exists( 'WC' ) || ! WC()->cart ) {
			return;
		}
		WC()->cart->calculate_totals();
		$data = self::data();
		if ( null !== $data && 'progress' === $data['state'] ) {
			wc_add_notice( esc_html( (string) $data['message'] ), 'notice' );
		}
	}
}
