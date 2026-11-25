<?php
/**
 * Debug view of the rule evaluation.
 *
 * @package Beziworld\TableRateShipping
 */

namespace Beziworld\TableRateShipping\Front;

use Beziworld\TableRateShipping\Plugin;
use Beziworld\TableRateShipping\Settings\Settings;
use Beziworld\TableRateShipping\Support\Templates;

defined( 'ABSPATH' ) || exit;

/**
 * Shows store managers, and only them, why each rule matched or not.
 * Customers never see any of it.
 */
class Debug {

	/**
	 * Registers the hooks.
	 */
	public static function register(): void {
		add_action( 'woocommerce_after_cart_totals', array( self::class, 'classic' ) );
		add_action( 'woocommerce_review_order_before_payment', array( self::class, 'classic' ), 20 );
	}

	/**
	 * Whether the debug view is shown to the current user.
	 *
	 * @return bool
	 */
	public static function active(): bool {
		$active = (bool) Settings::get( 'debug', false ) && is_user_logged_in() && current_user_can( Plugin::capability() );

		/**
		 * Filters whether the rule debug view is shown in this request.
		 *
		 * @param bool $active Default: debug mode on and the user can manage the rules.
		 */
		return (bool) apply_filters( 'bwts/debug_active', $active );
	}

	/**
	 * Debug entries of this request, ready for output.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function entries(): array {
		$out = array();
		foreach ( bwts()->rates()->log() as $entry ) {
			$out[] = self::format( (int) $entry['instance_id'], (string) $entry['title'], (array) $entry['result'] );
		}
		return $out;
	}

	/**
	 * One calculation result prepared for output.
	 *
	 * @param int                  $instance_id Instance id.
	 * @param string               $title       Method title.
	 * @param array<string, mixed> $result      Calculation result.
	 * @return array<string, mixed>
	 */
	public static function format( int $instance_id, string $title, array $result ): array {
		$parts = array();
		foreach ( (array) ( $result['parts'] ?? array() ) as $part ) {
			$rules = array();
			foreach ( (array) $part['rules'] as $rule ) {
				$conditions = array();
				foreach ( (array) $rule['conditions'] as $condition ) {
					$conditions[] = array(
						'label'    => (string) $condition['label'],
						'ok'       => (bool) $condition['ok'],
						'observed' => (string) $condition['observed'],
					);
				}
				$rules[] = array(
					'index'      => (int) $rule['index'],
					'label'      => (string) $rule['label'],
					'matched'    => (bool) $rule['matched'],
					'status'     => self::rule_status( $rule ),
					'cost'       => null === $rule['cost'] ? '' : FreeShippingNotice::price( (float) $rule['cost'] ),
					'conditions' => $conditions,
				);
			}
			$parts[] = array(
				'label'  => (string) $part['label'],
				'status' => (string) $part['status'],
				'cost'   => FreeShippingNotice::price( (float) $part['cost'] ),
				'rules'  => $rules,
			);
		}
		return array(
			'instance_id' => $instance_id,
			'title'       => $title,
			'available'   => ! empty( $result['available'] ),
			'reason'      => self::reason( (string) ( $result['reason'] ?? '' ) ),
			'free'        => ! empty( $result['free'] ) ? self::free_reason( (string) $result['free_reason'] ) : '',
			'cost'        => FreeShippingNotice::price( (float) ( $result['cost'] ?? 0 ) ),
			'summary'     => self::summary( (array) ( $result['summary'] ?? array() ) ),
			'parts'       => $parts,
		);
	}

	/**
	 * Status text of a rule.
	 *
	 * @param array<string, mixed> $rule Trace entry.
	 * @return string
	 */
	private static function rule_status( array $rule ): string {
		if ( empty( $rule['enabled'] ) ) {
			return __( 'disabled', 'beziworld-conditional-shipping-rules' );
		}
		if ( ! empty( $rule['skipped'] ) ) {
			return __( 'not checked (an earlier rule stopped the calculation)', 'beziworld-conditional-shipping-rules' );
		}
		if ( ! $rule['matched'] ) {
			return __( 'does not match', 'beziworld-conditional-shipping-rules' );
		}
		switch ( (string) $rule['action'] ) {
			case 'cancel':
				return __( 'matches: hides the method', 'beziworld-conditional-shipping-rules' );
			case 'free':
				return __( 'matches: free shipping', 'beziworld-conditional-shipping-rules' );
			case 'stop':
				return __( 'matches: stops further rules', 'beziworld-conditional-shipping-rules' );
			default:
				return __( 'matches', 'beziworld-conditional-shipping-rules' );
		}
	}

	/**
	 * Text of an unavailability reason.
	 *
	 * @param string $reason Reason key.
	 * @return string
	 */
	public static function reason( string $reason ): string {
		$map = array(
			'cancel'          => __( 'A rule hides the method.', 'beziworld-conditional-shipping-rules' ),
			'no_match'        => __( 'No rule matches, so the method is hidden.', 'beziworld-conditional-shipping-rules' ),
			'requires_coupon' => __( 'The method needs a free shipping coupon.', 'beziworld-conditional-shipping-rules' ),
		);
		return $map[ $reason ] ?? '';
	}

	/**
	 * Text of a free shipping reason.
	 *
	 * @param string $reason Reason key.
	 * @return string
	 */
	public static function free_reason( string $reason ): string {
		$map = array(
			'threshold' => __( 'Free: the cart reaches the free shipping threshold.', 'beziworld-conditional-shipping-rules' ),
			'coupon'    => __( 'Free: a free shipping coupon is applied.', 'beziworld-conditional-shipping-rules' ),
			'rule'      => __( 'Free: a rule makes the method free.', 'beziworld-conditional-shipping-rules' ),
		);
		return $map[ $reason ] ?? '';
	}

	/**
	 * Package facts as label => value.
	 *
	 * @param array<string, mixed> $s Summary.
	 * @return array<string, string>
	 */
	private static function summary( array $s ): array {
		if ( empty( $s ) ) {
			return array();
		}
		$weight = (string) get_option( 'woocommerce_weight_unit', 'kg' );
		return array(
			__( 'Items', 'beziworld-conditional-shipping-rules' )                   => wc_format_localized_decimal( (string) $s['items'] ),
			__( 'Weight', 'beziworld-conditional-shipping-rules' )                  => wc_format_localized_decimal( (string) $s['weight'] ) . ' ' . $weight,
			__( 'Value after discounts (incl. tax)', 'beziworld-conditional-shipping-rules' ) => FreeShippingNotice::price( (float) $s['value_incl'] ),
			__( 'Value after discounts (excl. tax)', 'beziworld-conditional-shipping-rules' ) => FreeShippingNotice::price( (float) $s['value_excl'] ),
			__( 'Destination', 'beziworld-conditional-shipping-rules' )             => trim( $s['country'] . ' ' . $s['postcode'] ),
			__( 'Coupons', 'beziworld-conditional-shipping-rules' )                 => implode( ', ', (array) $s['coupons'] ),
			__( 'Roles', 'beziworld-conditional-shipping-rules' )                   => implode( ', ', (array) $s['roles'] ),
			__( 'Time', 'beziworld-conditional-shipping-rules' )                    => (string) $s['time'],
		);
	}

	/**
	 * Prints the debug panel in the classic cart and checkout.
	 */
	public static function classic(): void {
		if ( ! self::active() ) {
			return;
		}
		Templates::render( 'front/debug.php', array( 'entries' => self::entries() ) );
	}
}
