<?php
/**
 * Facts about a shipping package used by the conditions and costs.
 *
 * @package Beziworld\TableRateShipping
 */

namespace Beziworld\TableRateShipping\Rules;

defined( 'ABSPATH' ) || exit;

/**
 * Immutable snapshot of one package (or a part of it).
 *
 * Every product lookup happens once when the context is built, so
 * evaluating any number of rules never queries the database again.
 * Aggregates are computed lazily and memoised.
 */
class Context {

	/**
	 * Normalised items.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private $items;

	/**
	 * Facts shared by every part of the package.
	 *
	 * @var array<string, mixed>
	 */
	private $shared;

	/**
	 * Memoised aggregates.
	 *
	 * @var array<string, mixed>
	 */
	private $memo = array();

	/**
	 * Constructor.
	 *
	 * @param array<int, array<string, mixed>> $items  Items, see ContextFactory::item().
	 * @param array<string, mixed>             $shared Destination, coupons, user, time, currency rate, raw package.
	 */
	public function __construct( array $items, array $shared ) {
		$this->items  = array_values( $items );
		$this->shared = array_merge(
			array(
				'country'     => '',
				'state'       => '',
				'postcode'    => '',
				'city'        => '',
				'coupons'     => array(),
				'free_coupon' => false,
				'user_id'     => 0,
				'roles'       => array( 'guest' ),
				'timestamp'   => time(),
				'timezone'    => 'UTC',
				'rate'        => 1.0,
				'package'     => array(),
				'label'       => '',
			),
			$shared
		);
	}

	/**
	 * Context for a subset of the items, keeping the shared facts.
	 *
	 * @param array<int, array<string, mixed>> $items Items.
	 * @param string                           $label Description of the part, for example a class name.
	 * @return Context
	 */
	public function with_items( array $items, string $label = '' ): Context {
		return new self( $items, array_merge( $this->shared, array( 'label' => $label ) ) );
	}

	/**
	 * Context with extra or replaced shared facts.
	 *
	 * @param array<string, mixed> $facts Facts.
	 * @return Context
	 */
	public function with_shared( array $facts ): Context {
		return new self( $this->items, array_merge( $this->shared, $facts ) );
	}

	/**
	 * Items.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function items(): array {
		return $this->items;
	}

	/**
	 * Shared fact.
	 *
	 * @param string $key     Key.
	 * @param mixed  $default Fallback.
	 * @return mixed
	 */
	public function get( string $key, $default = null ) {
		return array_key_exists( $key, $this->shared ) ? $this->shared[ $key ] : $default;
	}

	/**
	 * Label of the part of the package this context describes.
	 *
	 * @return string
	 */
	public function label(): string {
		return (string) $this->shared['label'];
	}

	/**
	 * Converts an amount configured in the store currency into the currency
	 * of the cart.
	 *
	 * @param float $amount Amount in the store currency.
	 * @return float
	 */
	public function money( float $amount ): float {
		return $amount * (float) $this->shared['rate'];
	}

	/**
	 * Memoised sum of an item field.
	 *
	 * @param string $field Field.
	 * @return float
	 */
	private function sum( string $field ): float {
		$key = 'sum_' . $field;
		if ( ! isset( $this->memo[ $key ] ) ) {
			$total = 0.0;
			foreach ( $this->items as $item ) {
				$total += (float) ( $item[ $field ] ?? 0 );
			}
			$this->memo[ $key ] = round( $total, 6 );
		}
		return $this->memo[ $key ];
	}

	/**
	 * Total weight in the store weight unit.
	 *
	 * @return float
	 */
	public function weight(): float {
		return $this->sum( 'weight' );
	}

	/**
	 * Number of pieces.
	 *
	 * @return float
	 */
	public function quantity(): float {
		return $this->sum( 'quantity' );
	}

	/**
	 * Number of distinct cart lines.
	 *
	 * @return int
	 */
	public function lines(): int {
		return count( $this->items );
	}

	/**
	 * Total volume in the store dimension unit, cubed.
	 *
	 * @return float
	 */
	public function volume(): float {
		return $this->sum( 'volume' );
	}

	/**
	 * Value of the items.
	 *
	 * @param string $basis after_discount or before_discount.
	 * @param string $tax   incl or excl.
	 * @return float
	 */
	public function value( string $basis = 'after_discount', string $tax = 'incl' ): float {
		$field = 'before_discount' === $basis ? 'subtotal' : 'total';
		$value = $this->sum( $field );
		if ( 'incl' === $tax ) {
			$value += $this->sum( $field . '_tax' );
		}
		return round( $value, 6 );
	}

	/**
	 * Largest dimension of one item.
	 *
	 * @param string $side length, width, height or longest.
	 * @return float
	 */
	public function max_dimension( string $side = 'longest' ): float {
		$max = 0.0;
		foreach ( $this->items as $item ) {
			$dims  = array( (float) $item['length'], (float) $item['width'], (float) $item['height'] );
			$value = 'longest' === $side ? max( $dims ) : (float) ( $item[ $side ] ?? 0 );
			$max   = max( $max, $value );
		}
		return $max;
	}

	/**
	 * Sum of length, width and height of the largest item (girth helpers use it).
	 *
	 * @return float
	 */
	public function max_overall_dimensions(): float {
		$max = 0.0;
		foreach ( $this->items as $item ) {
			$max = max( $max, (float) $item['length'] + (float) $item['width'] + (float) $item['height'] );
		}
		return $max;
	}

	/**
	 * Distinct values of a list field over the items.
	 *
	 * @param string $field Field holding an array or a scalar.
	 * @return array<int, string>
	 */
	public function distinct( string $field ): array {
		$key = 'distinct_' . $field;
		if ( ! isset( $this->memo[ $key ] ) ) {
			$values = array();
			foreach ( $this->items as $item ) {
				foreach ( (array) ( $item[ $field ] ?? array() ) as $value ) {
					$values[ (string) $value ] = true;
				}
			}
			$this->memo[ $key ] = array_map( 'strval', array_keys( $values ) );
		}
		return $this->memo[ $key ];
	}

	/**
	 * Per-item value lists of a field, used by the "all items" operators.
	 *
	 * @param string $field Field.
	 * @return array<int, array<int, string>>
	 */
	public function per_item( string $field ): array {
		$out = array();
		foreach ( $this->items as $item ) {
			$out[] = array_map( 'strval', (array) ( $item[ $field ] ?? array() ) );
		}
		return $out;
	}

	/**
	 * Local date and time of the calculation.
	 *
	 * @return \DateTimeImmutable
	 */
	public function now(): \DateTimeImmutable {
		try {
			$zone = new \DateTimeZone( (string) $this->shared['timezone'] );
		} catch ( \Exception $e ) {
			$zone = new \DateTimeZone( 'UTC' );
		}
		return ( new \DateTimeImmutable( '@' . (int) $this->shared['timestamp'] ) )->setTimezone( $zone );
	}

	/**
	 * Amount of a cost basis.
	 *
	 * @param string $basis value, weight, quantity, lines or volume.
	 * @param string $value_basis Value basis of the method.
	 * @param string $value_tax   Value tax mode of the method.
	 * @return float
	 */
	public function amount( string $basis, string $value_basis = 'after_discount', string $value_tax = 'incl' ): float {
		switch ( $basis ) {
			case 'weight':
				return $this->weight();
			case 'quantity':
				return $this->quantity();
			case 'lines':
				return (float) $this->lines();
			case 'volume':
				return $this->volume();
			case 'value':
				return $this->value( $value_basis, $value_tax );
			default:
				/**
				 * Filters the amount of a custom cost basis registered by an add-on.
				 *
				 * @param float   $amount  Default 0.
				 * @param string  $basis   Basis key.
				 * @param Context $context Context.
				 */
				return (float) apply_filters( 'bwts/basis_amount', 0.0, $basis, $this );
		}
	}

	/**
	 * Serialisable summary for the debug view and the simulator.
	 *
	 * @return array<string, mixed>
	 */
	public function summary(): array {
		return array(
			'items'           => $this->quantity(),
			'lines'           => $this->lines(),
			'weight'          => $this->weight(),
			'volume'          => $this->volume(),
			'value_incl'      => $this->value( 'after_discount', 'incl' ),
			'value_excl'      => $this->value( 'after_discount', 'excl' ),
			'subtotal_incl'   => $this->value( 'before_discount', 'incl' ),
			'subtotal_excl'   => $this->value( 'before_discount', 'excl' ),
			'max_dimension'   => $this->max_dimension(),
			'country'         => (string) $this->shared['country'],
			'postcode'        => (string) $this->shared['postcode'],
			'coupons'         => array_values( (array) $this->shared['coupons'] ),
			'roles'           => array_values( (array) $this->shared['roles'] ),
			'time'            => $this->now()->format( 'Y-m-d H:i' ),
		);
	}
}
