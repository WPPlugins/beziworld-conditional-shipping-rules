<?php
/**
 * Cart and checkout blocks integration.
 *
 * @package Beziworld\TableRateShipping
 */

namespace Beziworld\TableRateShipping\Blocks;

use Beziworld\TableRateShipping\Front\Debug;
use Beziworld\TableRateShipping\Front\FreeShippingNotice;
use Beziworld\TableRateShipping\Settings\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Adds the free shipping notice and the debug view to the Store API cart
 * response (namespace "bwts") and registers the script rendering them in
 * the cart and checkout blocks. The rates themselves need no integration:
 * the blocks read them, with description and delivery time, from the
 * Store API like any other shipping method.
 */
class StoreApi {

	public const SCRIPT = 'bwts-blocks';

	/**
	 * Registers the hooks.
	 */
	public static function register(): void {
		if ( did_action( 'woocommerce_blocks_loaded' ) ) {
			self::extend();
		} else {
			add_action( 'woocommerce_blocks_loaded', array( self::class, 'extend' ) );
		}
		add_action( 'woocommerce_blocks_cart_block_registration', array( self::class, 'integration' ) );
		add_action( 'woocommerce_blocks_checkout_block_registration', array( self::class, 'integration' ) );
	}

	/**
	 * Registers the endpoint data.
	 */
	public static function extend(): void {
		if ( ! function_exists( 'woocommerce_store_api_register_endpoint_data' ) ) {
			return;
		}
		woocommerce_store_api_register_endpoint_data(
			array(
				'endpoint'        => \Automattic\WooCommerce\StoreApi\Schemas\V1\CartSchema::IDENTIFIER,
				'namespace'       => 'bwts',
				'data_callback'   => array( self::class, 'data' ),
				'schema_callback' => array( self::class, 'schema' ),
				'schema_type'     => ARRAY_A,
			)
		);
	}

	/**
	 * Data added to the cart response.
	 *
	 * @return array<string, mixed>
	 */
	public static function data(): array {
		$notice = FreeShippingNotice::data();
		return array(
			'notice'   => null === $notice ? null : array(
				'state'      => (string) $notice['state'],
				'message'    => (string) $notice['message'],
				'percent'    => (int) $notice['percent'],
				'bar'        => (bool) $notice['bar'],
				'button'     => (bool) $notice['button'],
				'shop_url'   => (string) $notice['shop_url'],
				'shop_label' => (string) $notice['shop_label'],
			),
			'cart'     => (bool) Settings::get( 'notice_cart', true ),
			'checkout' => (bool) Settings::get( 'notice_checkout', true ),
			'debug'    => Debug::active() ? Debug::entries() : array(),
		);
	}

	/**
	 * Schema of the endpoint data.
	 *
	 * @return array<string, mixed>
	 */
	public static function schema(): array {
		return array(
			'notice'   => array(
				'description' => __( 'Free shipping progress notice.', 'beziworld-conditional-shipping-rules' ),
				'type'        => array( 'object', 'null' ),
				'context'     => array( 'view', 'edit' ),
				'readonly'    => true,
			),
			'cart'     => array(
				'description' => __( 'Whether the notice is shown in the cart.', 'beziworld-conditional-shipping-rules' ),
				'type'        => 'boolean',
				'context'     => array( 'view', 'edit' ),
				'readonly'    => true,
			),
			'checkout' => array(
				'description' => __( 'Whether the notice is shown in the checkout.', 'beziworld-conditional-shipping-rules' ),
				'type'        => 'boolean',
				'context'     => array( 'view', 'edit' ),
				'readonly'    => true,
			),
			'debug'    => array(
				'description' => __( 'Rule debug entries, only for store managers in debug mode.', 'beziworld-conditional-shipping-rules' ),
				'type'        => 'array',
				'context'     => array( 'view', 'edit' ),
				'readonly'    => true,
			),
		);
	}

	/**
	 * Registers the block integration.
	 *
	 * @param mixed $registry Integration registry.
	 */
	public static function integration( $registry ): void {
		if ( is_object( $registry ) && method_exists( $registry, 'register' ) && interface_exists( '\Automattic\WooCommerce\Blocks\Integrations\IntegrationInterface' ) && ! $registry->is_registered( 'bwts' ) ) {
			$registry->register( new Integration() );
		}
	}
}
