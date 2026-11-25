<?php
/**
 * Test calculations outside the cart.
 *
 * @package Beziworld\TableRateShipping
 */

namespace Beziworld\TableRateShipping\Shipping;

use Beziworld\TableRateShipping\Front\Debug;

defined( 'ABSPATH' ) || exit;

/**
 * Builds a package from products and an address and runs a method
 * configuration on it, for the editor test panel, WP-CLI and REST.
 */
class Simulator {

	/**
	 * Builds a package.
	 *
	 * @param array<int, array<string, mixed>> $items   Items: product_id (or sku), quantity.
	 * @param array<string, mixed>             $address country, state, postcode, city.
	 * @param array<int, string>               $coupons Coupon codes.
	 * @return array<string, mixed>
	 */
	public static function package( array $items, array $address, array $coupons = array() ): array {
		$contents = array();
		foreach ( $items as $index => $item ) {
			$product_id = (int) ( $item['product_id'] ?? 0 );
			if ( ! $product_id && ! empty( $item['sku'] ) ) {
				$product_id = (int) wc_get_product_id_by_sku( (string) $item['sku'] );
			}
			$product = $product_id ? wc_get_product( $product_id ) : null;
			if ( ! $product instanceof \WC_Product ) {
				continue;
			}
			$quantity = max( 1, (float) ( $item['quantity'] ?? 1 ) );
			$excl     = (float) wc_get_price_excluding_tax( $product, array( 'qty' => $quantity ) );
			$incl     = (float) wc_get_price_including_tax( $product, array( 'qty' => $quantity ) );
			$key      = 'sim' . $index . '_' . $product_id;

			$contents[ $key ] = array(
				'key'               => $key,
				'product_id'        => $product->get_parent_id() ? $product->get_parent_id() : $product->get_id(),
				'variation_id'      => $product->get_parent_id() ? $product->get_id() : 0,
				'quantity'          => $quantity,
				'data'              => $product,
				'line_subtotal'     => $excl,
				'line_subtotal_tax' => max( 0.0, $incl - $excl ),
				'line_total'        => $excl,
				'line_tax'          => max( 0.0, $incl - $excl ),
			);
		}
		return array(
			'contents'        => $contents,
			'contents_cost'   => array_sum( wp_list_pluck( $contents, 'line_total' ) ),
			'applied_coupons' => array_values( array_filter( array_map( 'wc_format_coupon_code', $coupons ) ) ),
			'user'            => array( 'ID' => 0 ),
			'destination'     => array(
				'country'   => strtoupper( sanitize_text_field( (string) ( $address['country'] ?? '' ) ) ),
				'state'     => sanitize_text_field( (string) ( $address['state'] ?? '' ) ),
				'postcode'  => sanitize_text_field( (string) ( $address['postcode'] ?? '' ) ),
				'city'      => sanitize_text_field( (string) ( $address['city'] ?? '' ) ),
				'address'   => '',
				'address_2' => '',
			),
		);
	}

	/**
	 * Runs a configuration on a package.
	 *
	 * @param array<string, mixed>     $config  Raw or sanitised configuration.
	 * @param array<string, mixed>     $package Package.
	 * @param array<int, string>       $roles   Roles to simulate, empty for a guest.
	 * @param int                      $instance_id Instance id for the output.
	 * @return array<string, mixed> { result, debug }.
	 */
	public static function run( array $config, array $package, array $roles = array(), int $instance_id = 0 ): array {
		$config  = MethodConfig::sanitize( $config, bwts()->conditions() );
		$context = bwts()->contexts()->from_package( $package );
		if ( $roles ) {
			$context = $context->with_shared( array( 'roles' => array_values( array_map( 'sanitize_key', $roles ) ) ) );
		}
		$result = bwts()->calculator()->calculate( $config, $context );
		return array(
			'result' => $result,
			'debug'  => Debug::format( $instance_id, (string) $config['title'], $result ),
		);
	}
}
