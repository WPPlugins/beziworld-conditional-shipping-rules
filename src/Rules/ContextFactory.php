<?php
/**
 * Builds contexts from WooCommerce shipping packages.
 *
 * @package Beziworld\TableRateShipping
 */

namespace Beziworld\TableRateShipping\Rules;

use Beziworld\TableRateShipping\Currency\Currency;

defined( 'ABSPATH' ) || exit;

/**
 * Reads every product fact once per package.
 */
class ContextFactory {

	/**
	 * Currency service.
	 *
	 * @var Currency
	 */
	private $currency;

	/**
	 * Term ids with their ancestors, per term id.
	 *
	 * @var array<int, array<int, int>>
	 */
	private $ancestors = array();

	/**
	 * Constructor.
	 *
	 * @param Currency $currency Currency service.
	 */
	public function __construct( Currency $currency ) {
		$this->currency = $currency;
	}

	/**
	 * Context of a package.
	 *
	 * @param array<string, mixed> $package WooCommerce package.
	 * @return Context
	 */
	public function from_package( array $package ): Context {
		$items = array();
		foreach ( (array) ( $package['contents'] ?? array() ) as $key => $line ) {
			$item = $this->item( (string) $key, (array) $line );
			if ( null !== $item ) {
				$items[] = $item;
			}
		}

		$destination = (array) ( $package['destination'] ?? array() );
		$coupons     = array_values( array_filter( array_map( 'wc_format_coupon_code', array_map( 'strval', (array) ( $package['applied_coupons'] ?? array() ) ) ) ) );
		$user_id     = (int) ( $package['user']['ID'] ?? get_current_user_id() );

		$shared = array(
			'country'     => strtoupper( (string) ( $destination['country'] ?? '' ) ),
			'state'       => strtoupper( (string) ( $destination['state'] ?? '' ) ),
			'postcode'    => (string) ( $destination['postcode'] ?? '' ),
			'city'        => (string) ( $destination['city'] ?? '' ),
			'coupons'     => $coupons,
			'free_coupon' => $this->has_free_shipping_coupon( $coupons ),
			'user_id'     => $user_id,
			'roles'       => $this->roles( $user_id ),
			'timestamp'   => time(),
			'timezone'    => wp_timezone_string(),
			'rate'        => $this->currency->rate(),
			'package'     => $package,
		);

		/**
		 * Filters the shared facts of a package context: destination,
		 * coupons, user, time and currency rate.
		 *
		 * @param array $shared  Facts.
		 * @param array $package Package.
		 */
		$shared = (array) apply_filters( 'bwts/context_shared', $shared, $package );

		/**
		 * Filters the normalised items of a package context.
		 *
		 * @param array $items   Items.
		 * @param array $package Package.
		 */
		$items = (array) apply_filters( 'bwts/context_items', $items, $package );

		return new Context( $items, $shared );
	}

	/**
	 * Normalised item of a package line.
	 *
	 * @param string               $key  Cart item key.
	 * @param array<string, mixed> $line Cart line.
	 * @return array<string, mixed>|null
	 */
	public function item( string $key, array $line ): ?array {
		$product = $line['data'] ?? null;
		if ( ! $product instanceof \WC_Product ) {
			return null;
		}
		$quantity  = max( 0.0, (float) ( $line['quantity'] ?? 1 ) );
		$parent_id = (int) $product->get_parent_id();
		$base_id   = $parent_id ? $parent_id : (int) $product->get_id();
		$length    = (float) wc_format_decimal( $product->get_length() );
		$width     = (float) wc_format_decimal( $product->get_width() );
		$height    = (float) wc_format_decimal( $product->get_height() );
		$weight    = (float) wc_format_decimal( $product->get_weight() );

		$categories = array();
		foreach ( wc_get_product_term_ids( $base_id, 'product_cat' ) as $term_id ) {
			foreach ( $this->with_ancestors( (int) $term_id, 'product_cat' ) as $id ) {
				$categories[ $id ] = $id;
			}
		}

		$item = array(
			'key'          => $key,
			'name'         => $product->get_name(),
			'product_id'   => (int) $product->get_id(),
			'parent_id'    => $parent_id,
			'ids'          => array_values( array_unique( array_filter( array( (int) $product->get_id(), $parent_id ) ) ) ),
			'quantity'     => $quantity,
			'weight'       => round( $weight * $quantity, 6 ),
			'unit_weight'  => $weight,
			'volume'       => round( $length * $width * $height * $quantity, 6 ),
			'length'       => $length,
			'width'        => $width,
			'height'       => $height,
			'class'        => array( (string) (int) $product->get_shipping_class_id() ),
			'categories'   => array_values( $categories ),
			'tags'         => array_map( 'intval', wc_get_product_term_ids( $base_id, 'product_tag' ) ),
			'stock'        => array( (string) $product->get_stock_status() ),
			'subtotal'     => (float) ( $line['line_subtotal'] ?? 0 ),
			'subtotal_tax' => (float) ( $line['line_subtotal_tax'] ?? 0 ),
			'total'        => (float) ( $line['line_total'] ?? 0 ),
			'total_tax'    => (float) ( $line['line_tax'] ?? 0 ),
		);

		/**
		 * Filters one normalised item, for example to change the weight of
		 * bundles or composite products.
		 *
		 * @param array       $item    Item.
		 * @param array       $line    Cart line.
		 * @param \WC_Product $product Product.
		 */
		return (array) apply_filters( 'bwts/context_item', $item, $line, $product );
	}

	/**
	 * Term id with its ancestors, so rules on a parent category match its children.
	 *
	 * @param int    $term_id  Term id.
	 * @param string $taxonomy Taxonomy.
	 * @return array<int, int>
	 */
	private function with_ancestors( int $term_id, string $taxonomy ): array {
		if ( ! isset( $this->ancestors[ $term_id ] ) ) {
			$this->ancestors[ $term_id ] = array_merge( array( $term_id ), array_map( 'intval', get_ancestors( $term_id, $taxonomy, 'taxonomy' ) ) );
		}
		return $this->ancestors[ $term_id ];
	}

	/**
	 * Roles of a user; guests get the pseudo role "guest".
	 *
	 * @param int $user_id User id.
	 * @return array<int, string>
	 */
	private function roles( int $user_id ): array {
		if ( $user_id <= 0 ) {
			return array( 'guest' );
		}
		$user = get_userdata( $user_id );
		return $user && ! empty( $user->roles ) ? array_values( array_map( 'strval', (array) $user->roles ) ) : array( 'guest' );
	}

	/**
	 * Whether one of the coupons grants free shipping.
	 *
	 * @param array<int, string> $codes Coupon codes.
	 * @return bool
	 */
	private function has_free_shipping_coupon( array $codes ): bool {
		foreach ( $codes as $code ) {
			$coupon = new \WC_Coupon( $code );
			if ( $coupon->get_id() && $coupon->get_free_shipping() ) {
				return true;
			}
		}
		return false;
	}
}
