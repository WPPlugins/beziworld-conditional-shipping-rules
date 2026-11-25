<?php
/**
 * Registry of the rule conditions.
 *
 * @package Beziworld\TableRateShipping
 */

namespace Beziworld\TableRateShipping\Rules;

defined( 'ABSPATH' ) || exit;

/**
 * Holds the built-in conditions and those added by add-ons.
 */
class ConditionRegistry {

	/**
	 * Conditions by id.
	 *
	 * @var array<string, ConditionInterface>|null
	 */
	private $conditions = null;

	/**
	 * All conditions.
	 *
	 * @return array<string, ConditionInterface>
	 */
	public function all(): array {
		if ( null === $this->conditions ) {
			$list = array();
			foreach ( $this->builtin() as $condition ) {
				$list[ $condition->id() ] = $condition;
			}

			/**
			 * Filters the available conditions. Add an object implementing
			 * ConditionInterface (or a CallbackCondition) under its id.
			 *
			 * @param array<string, ConditionInterface> $list Conditions.
			 */
			$list             = (array) apply_filters( 'bwts/conditions', $list );
			$this->conditions = array_filter(
				$list,
				static function ( $condition ) {
					return $condition instanceof ConditionInterface;
				}
			);
		}
		return $this->conditions;
	}

	/**
	 * One condition.
	 *
	 * @param string $id Id.
	 * @return ConditionInterface|null
	 */
	public function get( string $id ): ?ConditionInterface {
		$all = $this->all();
		return $all[ $id ] ?? null;
	}

	/**
	 * Groups of the editor.
	 *
	 * @return array<string, string>
	 */
	public function groups(): array {
		/**
		 * Filters the condition groups shown in the editor.
		 *
		 * @param array $groups Group id => label.
		 */
		return (array) apply_filters(
			'bwts/condition_groups',
			array(
				'cart'        => __( 'Cart', 'beziworld-conditional-shipping-rules' ),
				'products'    => __( 'Products', 'beziworld-conditional-shipping-rules' ),
				'customer'    => __( 'Customer', 'beziworld-conditional-shipping-rules' ),
				'destination' => __( 'Destination', 'beziworld-conditional-shipping-rules' ),
				'time'        => __( 'Date and time', 'beziworld-conditional-shipping-rules' ),
			)
		);
	}

	/**
	 * Whether a value lies in an inclusive range; empty bounds are open.
	 *
	 * @param float $value Value.
	 * @param mixed $min   Lower bound or empty.
	 * @param mixed $max   Upper bound or empty.
	 * @return bool
	 */
	public static function in_range( float $value, $min, $max ): bool {
		$epsilon = 0.000001;
		if ( '' !== (string) $min && null !== $min && $value < (float) $min - $epsilon ) {
			return false;
		}
		if ( '' !== (string) $max && null !== $max && $value > (float) $max + $epsilon ) {
			return false;
		}
		return true;
	}

	/**
	 * List operator over the items.
	 *
	 * @param string                         $operator any, all or none.
	 * @param array<int, array<int, string>> $per_item Values of every item.
	 * @param array<int, string>             $selected Selected values.
	 * @return bool
	 */
	public static function list_match( string $operator, array $per_item, array $selected ): bool {
		$selected = array_map( 'strval', $selected );
		$hits     = 0;
		foreach ( $per_item as $values ) {
			if ( array_intersect( $values, $selected ) ) {
				++$hits;
			}
		}
		switch ( $operator ) {
			case 'all':
				return count( $per_item ) > 0 && count( $per_item ) === $hits;
			case 'none':
				return 0 === $hits;
			default:
				return $hits > 0;
		}
	}

	/**
	 * Number formatted for the debug view.
	 *
	 * @param float $value Value.
	 * @return string
	 */
	private static function num( float $value ): string {
		return (string) wc_format_localized_decimal( (string) round( $value, 4 ) );
	}

	/**
	 * Fields of a min/max range.
	 *
	 * @param string $unit Unit label.
	 * @return array<int, array<string, mixed>>
	 */
	private function range_fields( string $unit ): array {
		return array(
			array(
				'key'   => 'min',
				'type'  => 'number',
				'label' => __( 'From (inclusive)', 'beziworld-conditional-shipping-rules' ),
				'unit'  => $unit,
			),
			array(
				'key'   => 'max',
				'type'  => 'number',
				'label' => __( 'To (inclusive)', 'beziworld-conditional-shipping-rules' ),
				'unit'  => $unit,
			),
		);
	}

	/**
	 * Operator field of the list conditions.
	 *
	 * @return array<string, mixed>
	 */
	private function list_operator(): array {
		return array(
			'key'     => 'operator',
			'type'    => 'select',
			'label'   => __( 'Match', 'beziworld-conditional-shipping-rules' ),
			'default' => 'any',
			'options' => array(
				'any'  => __( 'At least one item', 'beziworld-conditional-shipping-rules' ),
				'all'  => __( 'Every item', 'beziworld-conditional-shipping-rules' ),
				'none' => __( 'No item', 'beziworld-conditional-shipping-rules' ),
			),
		);
	}

	/**
	 * A list condition over an item field.
	 *
	 * @param string $id     Id.
	 * @param string $label  Label.
	 * @param string $field  Item field.
	 * @param string $source Option source of the editor.
	 * @return CallbackCondition
	 */
	private function list_condition( string $id, string $label, string $field, string $source ): CallbackCondition {
		return new CallbackCondition(
			array(
				'id'       => $id,
				'label'    => $label,
				'group'    => 'products',
				'fields'   => array(
					$this->list_operator(),
					array(
						'key'    => 'values',
						'type'   => 'multiselect',
						'label'  => $label,
						'source' => $source,
					),
				),
				'matches'  => static function ( array $p, Context $c ) use ( $field ): bool {
					return self::list_match( (string) ( $p['operator'] ?? 'any' ), $c->per_item( $field ), (array) ( $p['values'] ?? array() ) );
				},
				'observed' => static function ( array $p, Context $c ) use ( $field, $source ): string {
					return implode( ', ', array_map( array( self::class, 'value_label' ), array_fill( 0, count( $c->distinct( $field ) ), $source ), $c->distinct( $field ) ) );
				},
			)
		);
	}

	/**
	 * Built-in conditions.
	 *
	 * @return array<int, ConditionInterface>
	 */
	private function builtin(): array {
		$weight_unit = (string) get_option( 'woocommerce_weight_unit', 'kg' );
		$dim_unit    = (string) get_option( 'woocommerce_dimension_unit', 'cm' );
		$currency    = function_exists( 'get_woocommerce_currency_symbol' ) ? html_entity_decode( get_woocommerce_currency_symbol( (string) get_option( 'woocommerce_currency' ) ), ENT_QUOTES, 'UTF-8' ) : '';

		$list = array();

		$list[] = new CallbackCondition(
			array(
				'id'      => 'always',
				'label'   => __( 'Always', 'beziworld-conditional-shipping-rules' ),
				'group'   => 'cart',
				'matches' => '__return_true',
			)
		);

		$list[] = new CallbackCondition(
			array(
				'id'       => 'cart_value',
				'label'    => __( 'Cart value', 'beziworld-conditional-shipping-rules' ),
				'group'    => 'cart',
				'fields'   => array_merge(
					$this->range_fields( $currency ),
					array(
						array(
							'key'     => 'basis',
							'type'    => 'select',
							'label'   => __( 'Value', 'beziworld-conditional-shipping-rules' ),
							'default' => 'method',
							'options' => array(
								'method'          => __( 'As set for the method', 'beziworld-conditional-shipping-rules' ),
								'after_discount'  => __( 'After discounts', 'beziworld-conditional-shipping-rules' ),
								'before_discount' => __( 'Before discounts', 'beziworld-conditional-shipping-rules' ),
							),
						),
						array(
							'key'     => 'tax',
							'type'    => 'select',
							'label'   => __( 'Tax', 'beziworld-conditional-shipping-rules' ),
							'default' => 'method',
							'options' => array(
								'method' => __( 'As set for the method', 'beziworld-conditional-shipping-rules' ),
								'incl'   => __( 'Including tax', 'beziworld-conditional-shipping-rules' ),
								'excl'   => __( 'Excluding tax', 'beziworld-conditional-shipping-rules' ),
							),
						),
					)
				),
				'matches'  => static function ( array $p, Context $c ): bool {
					$value = self::cart_value( $p, $c );
					$min   = '' === (string) ( $p['min'] ?? '' ) ? '' : $c->money( (float) $p['min'] );
					$max   = '' === (string) ( $p['max'] ?? '' ) ? '' : $c->money( (float) $p['max'] );
					return self::in_range( $value, $min, $max );
				},
				'observed' => static function ( array $p, Context $c ): string {
					return self::num( self::cart_value( $p, $c ) );
				},
			)
		);

		$scalar = array(
			'weight'   => array( __( 'Weight', 'beziworld-conditional-shipping-rules' ), $weight_unit, 'weight' ),
			'quantity' => array( __( 'Number of items', 'beziworld-conditional-shipping-rules' ), __( 'pcs', 'beziworld-conditional-shipping-rules' ), 'quantity' ),
			'lines'    => array( __( 'Number of cart lines', 'beziworld-conditional-shipping-rules' ), '', 'lines' ),
			'volume'   => array( __( 'Volume', 'beziworld-conditional-shipping-rules' ), $dim_unit . '³', 'volume' ),
		);
		foreach ( $scalar as $id => $def ) {
			$basis  = $def[2];
			$unit   = $def[1];
			$list[] = new CallbackCondition(
				array(
					'id'       => $id,
					'label'    => $def[0],
					'group'    => 'cart',
					'fields'   => $this->range_fields( $def[1] ),
					'matches'  => static function ( array $p, Context $c ) use ( $basis ): bool {
						return self::in_range( $c->amount( $basis ), $p['min'] ?? '', $p['max'] ?? '' );
					},
					'observed' => static function ( array $p, Context $c ) use ( $basis, $unit ): string {
						return trim( self::num( $c->amount( $basis ) ) . ' ' . $unit );
					},
				)
			);
		}

		$list[] = new CallbackCondition(
			array(
				'id'       => 'dimension',
				'label'    => __( 'Largest item dimension', 'beziworld-conditional-shipping-rules' ),
				'group'    => 'products',
				'fields'   => array_merge(
					array(
						array(
							'key'     => 'side',
							'type'    => 'select',
							'label'   => __( 'Dimension', 'beziworld-conditional-shipping-rules' ),
							'default' => 'longest',
							'options' => array(
								'longest' => __( 'Longest side', 'beziworld-conditional-shipping-rules' ),
								'length'  => __( 'Length', 'beziworld-conditional-shipping-rules' ),
								'width'   => __( 'Width', 'beziworld-conditional-shipping-rules' ),
								'height'  => __( 'Height', 'beziworld-conditional-shipping-rules' ),
							),
						),
					),
					$this->range_fields( $dim_unit )
				),
				'matches'  => static function ( array $p, Context $c ): bool {
					return self::in_range( $c->max_dimension( (string) ( $p['side'] ?? 'longest' ) ), $p['min'] ?? '', $p['max'] ?? '' );
				},
				'observed' => static function ( array $p, Context $c ): string {
					return self::num( $c->max_dimension( (string) ( $p['side'] ?? 'longest' ) ) );
				},
			)
		);

		$list[] = new CallbackCondition(
			array(
				'id'       => 'overall_dimensions',
				'label'    => __( 'Length + width + height of the largest item', 'beziworld-conditional-shipping-rules' ),
				'group'    => 'products',
				'fields'   => $this->range_fields( $dim_unit ),
				'matches'  => static function ( array $p, Context $c ): bool {
					return self::in_range( $c->max_overall_dimensions(), $p['min'] ?? '', $p['max'] ?? '' );
				},
				'observed' => static function ( array $p, Context $c ): string {
					return self::num( $c->max_overall_dimensions() );
				},
			)
		);

		$list[] = new CallbackCondition(
			array(
				'id'       => 'dim_weight',
				'label'    => __( 'Dimensional weight', 'beziworld-conditional-shipping-rules' ),
				'group'    => 'cart',
				'fields'   => array_merge(
					$this->range_fields( $weight_unit ),
					array(
						array(
							'key'     => 'divisor',
							'type'    => 'number',
							'label'   => __( 'Divisor', 'beziworld-conditional-shipping-rules' ),
							'default' => '5000',
						),
					)
				),
				'matches'  => static function ( array $p, Context $c ): bool {
					return self::in_range( self::dim_weight( $p, $c ), $p['min'] ?? '', $p['max'] ?? '' );
				},
				'observed' => static function ( array $p, Context $c ): string {
					return self::num( self::dim_weight( $p, $c ) );
				},
			)
		);

		$list[] = $this->list_condition( 'shipping_class', __( 'Shipping class', 'beziworld-conditional-shipping-rules' ), 'class', 'classes' );
		$list[] = $this->list_condition( 'product', __( 'Product', 'beziworld-conditional-shipping-rules' ), 'ids', 'products' );
		$list[] = $this->list_condition( 'category', __( 'Product category', 'beziworld-conditional-shipping-rules' ), 'categories', 'categories' );
		$list[] = $this->list_condition( 'tag', __( 'Product tag', 'beziworld-conditional-shipping-rules' ), 'tags', 'tags' );
		$list[] = $this->list_condition( 'stock_status', __( 'Stock status', 'beziworld-conditional-shipping-rules' ), 'stock', 'stock' );

		$list[] = new CallbackCondition(
			array(
				'id'       => 'coupon',
				'label'    => __( 'Coupon', 'beziworld-conditional-shipping-rules' ),
				'group'    => 'customer',
				'fields'   => array(
					array(
						'key'     => 'operator',
						'type'    => 'select',
						'label'   => __( 'Match', 'beziworld-conditional-shipping-rules' ),
						'default' => 'any',
						'options' => array(
							'any'         => __( 'One of these coupons is applied', 'beziworld-conditional-shipping-rules' ),
							'none'        => __( 'None of these coupons is applied', 'beziworld-conditional-shipping-rules' ),
							'any_coupon'  => __( 'Any coupon is applied', 'beziworld-conditional-shipping-rules' ),
							'no_coupon'   => __( 'No coupon is applied', 'beziworld-conditional-shipping-rules' ),
							'free_coupon' => __( 'A free shipping coupon is applied', 'beziworld-conditional-shipping-rules' ),
						),
					),
					array(
						'key'   => 'codes',
						'type'  => 'text',
						'label' => __( 'Coupon codes, comma separated', 'beziworld-conditional-shipping-rules' ),
					),
				),
				'matches'  => static function ( array $p, Context $c ): bool {
					$applied = (array) $c->get( 'coupons', array() );
					$codes   = array_filter( array_map( 'wc_format_coupon_code', array_map( 'trim', explode( ',', (string) ( $p['codes'] ?? '' ) ) ) ) );
					switch ( (string) ( $p['operator'] ?? 'any' ) ) {
						case 'none':
							return ! array_intersect( $applied, $codes );
						case 'any_coupon':
							return ! empty( $applied );
						case 'no_coupon':
							return empty( $applied );
						case 'free_coupon':
							return (bool) $c->get( 'free_coupon', false );
						default:
							return (bool) array_intersect( $applied, $codes );
					}
				},
				'observed' => static function ( array $p, Context $c ): string {
					return implode( ', ', (array) $c->get( 'coupons', array() ) );
				},
			)
		);

		$list[] = new CallbackCondition(
			array(
				'id'       => 'user_role',
				'label'    => __( 'User role', 'beziworld-conditional-shipping-rules' ),
				'group'    => 'customer',
				'fields'   => array(
					array(
						'key'     => 'operator',
						'type'    => 'select',
						'label'   => __( 'Match', 'beziworld-conditional-shipping-rules' ),
						'default' => 'is',
						'options' => array(
							'is'     => __( 'Has one of the roles', 'beziworld-conditional-shipping-rules' ),
							'is_not' => __( 'Has none of the roles', 'beziworld-conditional-shipping-rules' ),
						),
					),
					array(
						'key'    => 'values',
						'type'   => 'multiselect',
						'label'  => __( 'Roles', 'beziworld-conditional-shipping-rules' ),
						'source' => 'roles',
					),
				),
				'matches'  => static function ( array $p, Context $c ): bool {
					$hit = (bool) array_intersect( (array) $c->get( 'roles', array() ), array_map( 'strval', (array) ( $p['values'] ?? array() ) ) );
					return 'is_not' === ( $p['operator'] ?? 'is' ) ? ! $hit : $hit;
				},
				'observed' => static function ( array $p, Context $c ): string {
					return implode( ', ', (array) $c->get( 'roles', array() ) );
				},
			)
		);

		$list[] = new CallbackCondition(
			array(
				'id'       => 'postcode',
				'label'    => __( 'Postcode', 'beziworld-conditional-shipping-rules' ),
				'group'    => 'destination',
				'fields'   => array(
					array(
						'key'     => 'operator',
						'type'    => 'select',
						'label'   => __( 'Match', 'beziworld-conditional-shipping-rules' ),
						'default' => 'in',
						'options' => array(
							'in'     => __( 'Matches one of the patterns', 'beziworld-conditional-shipping-rules' ),
							'not_in' => __( 'Matches none of the patterns', 'beziworld-conditional-shipping-rules' ),
						),
					),
					array(
						'key'   => 'patterns',
						'type'  => 'textarea',
						'label' => __( 'Postcodes, one per line: 31-000, 30-*, 30-000...34-999', 'beziworld-conditional-shipping-rules' ),
					),
				),
				'matches'  => static function ( array $p, Context $c ): bool {
					$hit = Postcode::matches_any( (string) $c->get( 'postcode', '' ), (string) ( $p['patterns'] ?? '' ) );
					return 'not_in' === ( $p['operator'] ?? 'in' ) ? ! $hit : $hit;
				},
				'observed' => static function ( array $p, Context $c ): string {
					return (string) $c->get( 'postcode', '' );
				},
			)
		);

		$list[] = new CallbackCondition(
			array(
				'id'       => 'city',
				'label'    => __( 'City', 'beziworld-conditional-shipping-rules' ),
				'group'    => 'destination',
				'fields'   => array(
					array(
						'key'     => 'operator',
						'type'    => 'select',
						'label'   => __( 'Match', 'beziworld-conditional-shipping-rules' ),
						'default' => 'in',
						'options' => array(
							'in'     => __( 'Is one of', 'beziworld-conditional-shipping-rules' ),
							'not_in' => __( 'Is none of', 'beziworld-conditional-shipping-rules' ),
						),
					),
					array(
						'key'   => 'cities',
						'type'  => 'textarea',
						'label' => __( 'Cities, one per line', 'beziworld-conditional-shipping-rules' ),
					),
				),
				'matches'  => static function ( array $p, Context $c ): bool {
					$city   = self::fold( (string) $c->get( 'city', '' ) );
					$cities = array_map( array( self::class, 'fold' ), Postcode::patterns( (string) ( $p['cities'] ?? '' ) ) );
					$hit    = '' !== $city && in_array( $city, $cities, true );
					return 'not_in' === ( $p['operator'] ?? 'in' ) ? ! $hit : $hit;
				},
				'observed' => static function ( array $p, Context $c ): string {
					return (string) $c->get( 'city', '' );
				},
			)
		);

		$list[] = new CallbackCondition(
			array(
				'id'       => 'day_of_week',
				'label'    => __( 'Day of the week', 'beziworld-conditional-shipping-rules' ),
				'group'    => 'time',
				'fields'   => array(
					array(
						'key'    => 'days',
						'type'   => 'multiselect',
						'label'  => __( 'Days', 'beziworld-conditional-shipping-rules' ),
						'source' => 'days',
					),
				),
				'matches'  => static function ( array $p, Context $c ): bool {
					return in_array( $c->now()->format( 'N' ), array_map( 'strval', (array) ( $p['days'] ?? array() ) ), true );
				},
				'observed' => static function ( array $p, Context $c ): string {
					return $c->now()->format( 'l' );
				},
			)
		);

		$list[] = new CallbackCondition(
			array(
				'id'       => 'time',
				'label'    => __( 'Time of the day', 'beziworld-conditional-shipping-rules' ),
				'group'    => 'time',
				'fields'   => array(
					array(
						'key'   => 'from',
						'type'  => 'time',
						'label' => __( 'From', 'beziworld-conditional-shipping-rules' ),
					),
					array(
						'key'   => 'to',
						'type'  => 'time',
						'label' => __( 'Until (exclusive)', 'beziworld-conditional-shipping-rules' ),
					),
				),
				'matches'  => static function ( array $p, Context $c ): bool {
					return self::time_match( $c->now()->format( 'H:i' ), (string) ( $p['from'] ?? '' ), (string) ( $p['to'] ?? '' ) );
				},
				'observed' => static function ( array $p, Context $c ): string {
					return $c->now()->format( 'H:i' );
				},
			)
		);

		$list[] = new CallbackCondition(
			array(
				'id'       => 'date',
				'label'    => __( 'Date', 'beziworld-conditional-shipping-rules' ),
				'group'    => 'time',
				'fields'   => array(
					array(
						'key'   => 'from',
						'type'  => 'date',
						'label' => __( 'From (inclusive)', 'beziworld-conditional-shipping-rules' ),
					),
					array(
						'key'   => 'to',
						'type'  => 'date',
						'label' => __( 'To (inclusive)', 'beziworld-conditional-shipping-rules' ),
					),
				),
				'matches'  => static function ( array $p, Context $c ): bool {
					$today = $c->now()->format( 'Y-m-d' );
					$from  = (string) ( $p['from'] ?? '' );
					$to    = (string) ( $p['to'] ?? '' );
					return ( '' === $from || $today >= $from ) && ( '' === $to || $today <= $to );
				},
				'observed' => static function ( array $p, Context $c ): string {
					return $c->now()->format( 'Y-m-d' );
				},
			)
		);

		return $list;
	}

	/**
	 * Readable name of a value of a list condition, for the debug view.
	 *
	 * @param string $source Option source (classes, categories, tags, products, stock).
	 * @param string $value  Stored value.
	 * @return string
	 */
	public static function value_label( string $source, string $value ): string {
		$taxonomies = array(
			'classes'    => 'product_shipping_class',
			'categories' => 'product_cat',
			'tags'       => 'product_tag',
		);
		if ( 'classes' === $source && '0' === $value ) {
			return __( 'No shipping class', 'beziworld-conditional-shipping-rules' );
		}
		if ( isset( $taxonomies[ $source ] ) ) {
			$term = get_term( (int) $value, $taxonomies[ $source ] );
			return $term instanceof \WP_Term ? $term->name : $value;
		}
		if ( 'stock' === $source ) {
			$labels = wc_get_product_stock_status_options();
			return (string) ( $labels[ $value ] ?? $value );
		}
		return $value;
	}

	/**
	 * Cart value as configured by a condition.
	 *
	 * @param array<string, mixed> $p Parameters.
	 * @param Context              $c Context.
	 * @return float
	 */
	public static function cart_value( array $p, Context $c ): float {
		$basis = (string) ( $p['basis'] ?? 'method' );
		$tax   = (string) ( $p['tax'] ?? 'method' );
		if ( 'method' === $basis ) {
			$basis = (string) $c->get( 'value_basis', 'after_discount' );
		}
		if ( 'method' === $tax ) {
			$tax = (string) $c->get( 'value_tax', 'incl' );
		}
		return $c->value( $basis, $tax );
	}

	/**
	 * Dimensional weight of the items.
	 *
	 * @param array<string, mixed> $p Parameters.
	 * @param Context              $c Context.
	 * @return float
	 */
	private static function dim_weight( array $p, Context $c ): float {
		$divisor = (float) ( $p['divisor'] ?? 5000 );
		return $divisor > 0 ? round( $c->volume() / $divisor, 4 ) : 0.0;
	}

	/**
	 * Whether a time lies in a window; the window may pass midnight.
	 *
	 * @param string $now  Current H:i.
	 * @param string $from Start or empty.
	 * @param string $to   End (exclusive) or empty.
	 * @return bool
	 */
	public static function time_match( string $now, string $from, string $to ): bool {
		$norm = static function ( string $time ): string {
			return '' === $time ? '' : str_pad( $time, 5, '0', STR_PAD_LEFT );
		};
		$now  = $norm( $now );
		$from = $norm( $from );
		$to   = $norm( $to );
		if ( '' === $from && '' === $to ) {
			return true;
		}
		if ( '' === $from ) {
			return $now < $to;
		}
		if ( '' === $to ) {
			return $now >= $from;
		}
		if ( $from <= $to ) {
			return $now >= $from && $now < $to;
		}
		return $now >= $from || $now < $to;
	}

	/**
	 * Case and accent insensitive form of a text.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function fold( string $text ): string {
		return function_exists( 'mb_strtolower' ) ? mb_strtolower( remove_accents( trim( $text ) ) ) : strtolower( remove_accents( trim( $text ) ) );
	}
}
