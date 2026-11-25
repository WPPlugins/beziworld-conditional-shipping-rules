<?php
/**
 * Configuration of one table rate method instance.
 *
 * @package Beziworld\TableRateShipping
 */

namespace Beziworld\TableRateShipping\Shipping;

use Beziworld\TableRateShipping\Rules\ConditionRegistry;

defined( 'ABSPATH' ) || exit;

/**
 * Defaults and sanitisation of the method configuration and its rules.
 */
class MethodConfig {

	/**
	 * Calculation modes.
	 *
	 * @return array<string, string>
	 */
	public static function calculations(): array {
		return array(
			'sum'     => __( 'Sum of all matching rules', 'beziworld-conditional-shipping-rules' ),
			'first'   => __( 'First matching rule', 'beziworld-conditional-shipping-rules' ),
			'lowest'  => __( 'Lowest matching rule', 'beziworld-conditional-shipping-rules' ),
			'highest' => __( 'Highest matching rule', 'beziworld-conditional-shipping-rules' ),
		);
	}

	/**
	 * Calculation scopes.
	 *
	 * @return array<string, string>
	 */
	public static function scopes(): array {
		return array(
			'package'   => __( 'Whole package', 'beziworld-conditional-shipping-rules' ),
			'per_class' => __( 'Each shipping class separately, then add up', 'beziworld-conditional-shipping-rules' ),
			'per_item'  => __( 'Each cart line separately, then add up', 'beziworld-conditional-shipping-rules' ),
		);
	}

	/**
	 * Cost bases of the per unit steps.
	 *
	 * @return array<string, string>
	 */
	public static function bases(): array {
		$weight = (string) get_option( 'woocommerce_weight_unit', 'kg' );
		$dim    = (string) get_option( 'woocommerce_dimension_unit', 'cm' );
		/**
		 * Filters the cost bases of the per unit steps. Provide the amount of
		 * a custom basis with the bwts/basis_amount filter.
		 *
		 * @param array $bases Basis => label.
		 */
		return (array) apply_filters(
			'bwts/cost_bases',
			array(
				/* translators: %s: weight unit. */
				'weight'   => sprintf( __( 'Weight (%s)', 'beziworld-conditional-shipping-rules' ), $weight ),
				'quantity' => __( 'Items', 'beziworld-conditional-shipping-rules' ),
				'lines'    => __( 'Cart lines', 'beziworld-conditional-shipping-rules' ),
				'value'    => __( 'Cart value', 'beziworld-conditional-shipping-rules' ),
				/* translators: %s: dimension unit. */
				'volume'   => sprintf( __( 'Volume (%s³)', 'beziworld-conditional-shipping-rules' ), $dim ),
			)
		);
	}

	/**
	 * Rule actions.
	 *
	 * @return array<string, string>
	 */
	public static function actions(): array {
		return array(
			'none'   => __( 'Add the cost', 'beziworld-conditional-shipping-rules' ),
			'stop'   => __( 'Add the cost and stop checking further rules', 'beziworld-conditional-shipping-rules' ),
			'free'   => __( 'Make the method free', 'beziworld-conditional-shipping-rules' ),
			'cancel' => __( 'Hide this method', 'beziworld-conditional-shipping-rules' ),
		);
	}

	/**
	 * Default configuration.
	 *
	 * @return array<string, mixed>
	 */
	public static function defaults(): array {
		$defaults = array(
			'title'             => __( 'Shipping', 'beziworld-conditional-shipping-rules' ),
			'tax_status'        => 'taxable',
			'description'       => '',
			'delivery_time'     => '',
			'calculation'       => 'sum',
			'scope'             => 'package',
			'no_match'          => 'hide',
			'handling'          => '',
			'value_basis'       => 'after_discount',
			'value_tax'         => 'incl',
			'free_threshold'    => '',
			'free_coupon'       => true,
			'requires_coupon'   => false,
			'free_label'        => '',
			'hide_others'       => 'no',
			'min_cost'          => '',
			'max_cost'          => '',
			'rounding'          => 'none',
			'rounding_step'     => '0.01',
			'costs_include_tax' => false,
			'notice'            => true,
			'rules'             => array(),
		);

		/**
		 * Filters the default configuration of a method instance.
		 *
		 * @param array $defaults Defaults.
		 */
		return (array) apply_filters( 'bwts/method_defaults', $defaults );
	}

	/**
	 * Default rule.
	 *
	 * @return array<string, mixed>
	 */
	public static function rule_defaults(): array {
		return array(
			'id'         => '',
			'enabled'    => true,
			'label'      => '',
			'match'      => 'all',
			'conditions' => array( array( 'type' => 'always' ) ),
			'cost'       => array(
				'fixed'   => '',
				'percent' => '',
				'steps'   => array(),
				'min'     => '',
				'max'     => '',
			),
			'action'     => 'none',
		);
	}

	/**
	 * Decimal string or empty.
	 *
	 * @param mixed $value Value.
	 * @param bool  $allow_negative Whether negative numbers are kept.
	 * @return string
	 */
	public static function decimal( $value, bool $allow_negative = false ): string {
		if ( ! is_scalar( $value ) ) {
			return '';
		}
		$value = str_replace( array( ',', ' ' ), array( '.', '' ), trim( (string) $value ) );
		if ( '' === $value || ! is_numeric( $value ) ) {
			return '';
		}
		if ( ! $allow_negative && (float) $value < 0 ) {
			return '';
		}
		return (string) wc_format_decimal( $value );
	}

	/**
	 * Boolean of form or JSON input.
	 *
	 * @param mixed $value Value.
	 * @return bool
	 */
	private static function bool( $value ): bool {
		if ( is_string( $value ) ) {
			return in_array( strtolower( $value ), array( '1', 'yes', 'true', 'on' ), true );
		}
		return ! empty( $value );
	}

	/**
	 * Allowed value or the default.
	 *
	 * @param mixed                $value   Value.
	 * @param array<int, string>   $allowed Allowed values.
	 * @param string               $default Default.
	 * @return string
	 */
	private static function choice( $value, array $allowed, string $default ): string {
		$value = is_scalar( $value ) ? sanitize_key( (string) $value ) : '';
		return in_array( $value, $allowed, true ) ? $value : $default;
	}

	/**
	 * Sanitises a whole configuration.
	 *
	 * @param array<string, mixed> $raw        Raw configuration.
	 * @param ConditionRegistry    $conditions Conditions.
	 * @return array<string, mixed>
	 */
	public static function sanitize( array $raw, ConditionRegistry $conditions ): array {
		$d = self::defaults();
		$c = array();

		$c['title']             = isset( $raw['title'] ) && '' !== trim( (string) $raw['title'] ) ? sanitize_text_field( (string) $raw['title'] ) : (string) $d['title'];
		$c['tax_status']        = self::choice( $raw['tax_status'] ?? $d['tax_status'], array( 'taxable', 'none' ), 'taxable' );
		$c['description']       = wp_kses_post( (string) ( $raw['description'] ?? '' ) );
		$c['delivery_time']     = sanitize_text_field( (string) ( $raw['delivery_time'] ?? '' ) );
		$c['calculation']       = self::choice( $raw['calculation'] ?? '', array_keys( self::calculations() ), 'sum' );
		$c['scope']             = self::choice( $raw['scope'] ?? '', array_keys( self::scopes() ), 'package' );
		$c['no_match']          = self::choice( $raw['no_match'] ?? '', array( 'hide', 'zero' ), 'hide' );
		$c['handling']          = self::decimal( $raw['handling'] ?? '' );
		$c['value_basis']       = self::choice( $raw['value_basis'] ?? '', array( 'after_discount', 'before_discount' ), 'after_discount' );
		$c['value_tax']         = self::choice( $raw['value_tax'] ?? '', array( 'incl', 'excl' ), 'incl' );
		$c['free_threshold']    = self::decimal( $raw['free_threshold'] ?? '' );
		$c['free_coupon']       = self::bool( $raw['free_coupon'] ?? $d['free_coupon'] );
		$c['requires_coupon']   = self::bool( $raw['requires_coupon'] ?? false );
		$c['free_label']        = sanitize_text_field( (string) ( $raw['free_label'] ?? '' ) );
		$c['hide_others']       = self::choice( $raw['hide_others'] ?? '', array( 'no', 'all', 'keep_pickup' ), 'no' );
		$c['min_cost']          = self::decimal( $raw['min_cost'] ?? '' );
		$c['max_cost']          = self::decimal( $raw['max_cost'] ?? '' );
		$c['rounding']          = self::choice( $raw['rounding'] ?? '', array( 'none', 'up', 'down', 'nearest' ), 'none' );
		$step                   = self::decimal( $raw['rounding_step'] ?? '0.01' );
		$c['rounding_step']     = '' === $step || (float) $step <= 0 ? '0.01' : $step;
		$c['costs_include_tax'] = self::bool( $raw['costs_include_tax'] ?? false );
		$c['notice']            = self::bool( $raw['notice'] ?? $d['notice'] );

		$c['rules'] = array();
		foreach ( array_values( (array) ( $raw['rules'] ?? array() ) ) as $rule ) {
			if ( is_array( $rule ) ) {
				$c['rules'][] = self::sanitize_rule( $rule, $conditions );
			}
		}

		/**
		 * Filters a sanitised method configuration before it is saved.
		 *
		 * @param array $c   Sanitised configuration.
		 * @param array $raw Raw input.
		 */
		return (array) apply_filters( 'bwts/sanitize_method', $c, $raw );
	}

	/**
	 * Sanitises one rule.
	 *
	 * @param array<string, mixed> $raw        Raw rule.
	 * @param ConditionRegistry    $conditions Conditions.
	 * @return array<string, mixed>
	 */
	public static function sanitize_rule( array $raw, ConditionRegistry $conditions ): array {
		$rule            = self::rule_defaults();
		$id              = isset( $raw['id'] ) ? preg_replace( '/[^a-z0-9_]/', '', strtolower( (string) $raw['id'] ) ) : '';
		$rule['id']      = '' !== $id ? substr( (string) $id, 0, 32 ) : 'r' . strtolower( wp_generate_password( 8, false, false ) );
		$rule['enabled'] = self::bool( $raw['enabled'] ?? true );
		$rule['label']   = sanitize_text_field( (string) ( $raw['label'] ?? '' ) );
		$rule['match']   = self::choice( $raw['match'] ?? 'all', array( 'all', 'any' ), 'all' );
		$rule['action']  = self::choice( $raw['action'] ?? 'none', array_keys( self::actions() ), 'none' );

		$rule['conditions'] = array();
		foreach ( (array) ( $raw['conditions'] ?? array() ) as $condition ) {
			if ( ! is_array( $condition ) ) {
				continue;
			}
			$type   = sanitize_key( (string) ( $condition['type'] ?? '' ) );
			$object = $conditions->get( $type );
			if ( null === $object ) {
				continue;
			}
			$clean = array_merge( array( 'type' => $type ), $object->sanitize( $condition ) );
			if ( 'always' !== $type && self::bool( $condition['negate'] ?? false ) ) {
				$clean['negate'] = true;
			}
			$rule['conditions'][] = $clean;
		}
		if ( empty( $rule['conditions'] ) ) {
			$rule['conditions'][] = array( 'type' => 'always' );
		}

		$cost         = (array) ( $raw['cost'] ?? array() );
		$rule['cost'] = array(
			'fixed'   => self::decimal( $cost['fixed'] ?? '', true ),
			'percent' => self::decimal( $cost['percent'] ?? '', true ),
			'steps'   => array(),
			'min'     => self::decimal( $cost['min'] ?? '' ),
			'max'     => self::decimal( $cost['max'] ?? '' ),
		);
		foreach ( (array) ( $cost['steps'] ?? array() ) as $step ) {
			if ( ! is_array( $step ) ) {
				continue;
			}
			$amount = self::decimal( $step['amount'] ?? '', true );
			if ( '' === $amount ) {
				continue;
			}
			$per                     = self::decimal( $step['per'] ?? '1' );
			$rule['cost']['steps'][] = array(
				'amount' => $amount,
				'per'    => '' === $per || (float) $per <= 0 ? '1' : $per,
				'basis'  => self::choice( $step['basis'] ?? 'weight', array_keys( self::bases() ), 'weight' ),
				'mode'   => self::choice( $step['mode'] ?? 'started', array( 'started', 'full', 'exact' ), 'started' ),
				'above'  => self::decimal( $step['above'] ?? '' ),
			);
		}

		/**
		 * Filters a sanitised rule.
		 *
		 * @param array $rule Rule.
		 * @param array $raw  Raw rule.
		 */
		return (array) apply_filters( 'bwts/sanitize_rule', $rule, $raw );
	}

	/**
	 * Example rules for a new method: a weight table with free shipping above a value.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function starter_rules(): array {
		$rule = self::rule_defaults();
		$unit = (string) get_option( 'woocommerce_weight_unit', 'kg' );
		return array(
			array_merge(
				$rule,
				array(
					'id'         => 'r1',
					/* translators: %s: weight unit. */
					'label'      => sprintf( __( 'Up to 5 %s', 'beziworld-conditional-shipping-rules' ), $unit ),
					'conditions' => array(
						array(
							'type' => 'weight',
							'min'  => '',
							'max'  => '5',
						),
					),
					'cost'       => array_merge( $rule['cost'], array( 'fixed' => '12' ) ),
				)
			),
			array_merge(
				$rule,
				array(
					'id'         => 'r2',
					/* translators: %s: weight unit. */
					'label'      => sprintf( __( 'Over 5 %s', 'beziworld-conditional-shipping-rules' ), $unit ),
					'conditions' => array(
						array(
							'type' => 'weight',
							'min'  => '5.001',
							'max'  => '',
						),
					),
					'cost'       => array_merge(
						$rule['cost'],
						array(
							'fixed' => '12',
							'steps' => array(
								array(
									'amount' => '2',
									'per'    => '1',
									'basis'  => 'weight',
									'mode'   => 'started',
									'above'  => '5',
								),
							),
						)
					),
				)
			),
		);
	}
}
