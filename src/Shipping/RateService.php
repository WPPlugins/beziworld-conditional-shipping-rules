<?php
/**
 * Calculates rates with caching and records traces for the debug view.
 *
 * @package Beziworld\TableRateShipping
 */

namespace Beziworld\TableRateShipping\Shipping;

use Beziworld\TableRateShipping\Rules\Calculator;
use Beziworld\TableRateShipping\Rules\ContextFactory;

defined( 'ABSPATH' ) || exit;

/**
 * Turns a method configuration and a package into a result.
 *
 * Results are memoised per instance and package fingerprint, so the many
 * calls WooCommerce makes while rendering a cart, the shipping calculator
 * and the Store API compute every package once per request. Across
 * requests WooCommerce keeps the rates in the session; the fingerprint the
 * plugin adds to each package (see Front\Hooks) invalidates that cache when
 * rules depend on the time of the day.
 */
class RateService {

	/**
	 * Repository.
	 *
	 * @var MethodRepository
	 */
	private $methods;

	/**
	 * Context factory.
	 *
	 * @var ContextFactory
	 */
	private $contexts;

	/**
	 * Calculator.
	 *
	 * @var Calculator
	 */
	private $calculator;

	/**
	 * Memoised results.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private $memo = array();

	/**
	 * Results of this request for the debug view.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private $log = array();

	/**
	 * Number of real calculations, for tests and diagnostics.
	 *
	 * @var int
	 */
	public $computed = 0;

	/**
	 * Constructor.
	 *
	 * @param MethodRepository $methods    Repository.
	 * @param ContextFactory   $contexts   Context factory.
	 * @param Calculator       $calculator Calculator.
	 */
	public function __construct( MethodRepository $methods, ContextFactory $contexts, Calculator $calculator ) {
		$this->methods    = $methods;
		$this->contexts   = $contexts;
		$this->calculator = $calculator;
	}

	/**
	 * Calculation result of an instance for a package.
	 *
	 * @param int                  $instance_id Instance id.
	 * @param array<string, mixed> $package     Package.
	 * @param array<string, mixed>|null $config Configuration, loaded when null.
	 * @return array<string, mixed>
	 */
	public function result( int $instance_id, array $package, ?array $config = null ): array {
		$config = null === $config ? $this->methods->get( $instance_id ) : $config;
		$key    = $instance_id . ':' . self::fingerprint( $package, $config );
		if ( ! isset( $this->memo[ $key ] ) ) {
			++$this->computed;
			$context            = $this->contexts->from_package( $package );
			$this->memo[ $key ] = $this->calculator->calculate( $config, $context );
		}
		$result                                     = $this->memo[ $key ];
		$this->log[ $instance_id . ':' . md5( $key ) ] = array(
			'instance_id' => $instance_id,
			'title'       => (string) $config['title'],
			'result'      => $result,
		);
		return $result;
	}

	/**
	 * Arguments for WC_Shipping_Method::add_rate(), or null when the method is not available.
	 *
	 * @param TableRateMethod      $method  Method instance.
	 * @param array<string, mixed> $package Package.
	 * @return array<string, mixed>|null
	 */
	public function rate_args( TableRateMethod $method, array $package ): ?array {
		$config = $this->methods->get( (int) $method->instance_id );
		$result = $this->result( (int) $method->instance_id, $package, $config );
		if ( empty( $result['available'] ) ) {
			return null;
		}
		$cost  = (float) $result['cost'];
		$label = (string) $config['title'];
		if ( $result['free'] && '' !== (string) $config['free_label'] ) {
			$label = (string) $config['free_label'];
		}
		$args = array(
			'id'        => $method->get_rate_id(),
			'label'     => $label,
			'cost'      => $cost,
			'package'   => $package,
			'meta_data' => array(),
		);
		if ( $cost > 0 && ! empty( $config['costs_include_tax'] ) && 'taxable' === $config['tax_status'] && wc_tax_enabled() ) {
			$taxes         = \WC_Tax::calc_tax( $cost, \WC_Tax::get_shipping_tax_rates(), true );
			$args['cost']  = $cost - array_sum( $taxes );
			$args['taxes'] = $taxes;
		}

		/**
		 * Filters the rate arguments of a table rate method before the rate is added.
		 *
		 * @param array           $args    add_rate() arguments.
		 * @param array           $result  Calculation result.
		 * @param array           $config  Configuration.
		 * @param TableRateMethod $method  Method.
		 * @param array           $package Package.
		 */
		return (array) apply_filters( 'bwts/rate_args', $args, $result, $config, $method, $package );
	}

	/**
	 * Fingerprint of everything a calculation depends on.
	 *
	 * @param array<string, mixed> $package Package.
	 * @param array<string, mixed> $config  Configuration.
	 * @return string
	 */
	public static function fingerprint( array $package, array $config ): string {
		$lines = array();
		foreach ( (array) ( $package['contents'] ?? array() ) as $key => $line ) {
			$product = $line['data'] ?? null;
			$lines[] = array(
				(string) $key,
				(int) ( $line['product_id'] ?? 0 ),
				(int) ( $line['variation_id'] ?? 0 ),
				(float) ( $line['quantity'] ?? 0 ),
				(float) ( $line['line_subtotal'] ?? 0 ),
				(float) ( $line['line_subtotal_tax'] ?? 0 ),
				(float) ( $line['line_total'] ?? 0 ),
				(float) ( $line['line_tax'] ?? 0 ),
				$product instanceof \WC_Product ? array( $product->get_weight(), $product->get_length(), $product->get_width(), $product->get_height(), $product->get_shipping_class_id(), $product->get_stock_status() ) : null,
			);
		}
		$parts = array(
			$lines,
			(array) ( $package['destination'] ?? array() ),
			(array) ( $package['applied_coupons'] ?? array() ),
			(int) ( $package['user']['ID'] ?? 0 ),
			$config,
			get_woocommerce_currency(),
			self::time_bucket( $config ),
			(string) ( $package['bwts_debug'] ?? '' ),
		);
		return md5( (string) wp_json_encode( $parts ) );
	}

	/**
	 * Time component of the fingerprint: empty unless rules use dates or times.
	 *
	 * @param array<string, mixed> $config Configuration.
	 * @return string
	 */
	public static function time_bucket( array $config ): string {
		$precision = '';
		foreach ( (array) ( $config['rules'] ?? array() ) as $rule ) {
			if ( empty( $rule['enabled'] ) ) {
				continue;
			}
			foreach ( (array) ( $rule['conditions'] ?? array() ) as $condition ) {
				$type = (string) ( $condition['type'] ?? '' );
				if ( 'time' === $type ) {
					$precision = 'Y-m-d H:i';
					break 2;
				}
				if ( in_array( $type, array( 'day_of_week', 'date' ), true ) ) {
					$precision = 'Y-m-d';
				}
			}
		}
		return '' === $precision ? '' : wp_date( $precision );
	}

	/**
	 * Whether any table rate instance uses a time dependent condition.
	 *
	 * @param array<int, array<string, mixed>> $configs Configurations.
	 * @return string Combined bucket.
	 */
	public static function buckets( array $configs ): string {
		$bucket = '';
		foreach ( $configs as $config ) {
			$bucket = max( $bucket, self::time_bucket( $config ) );
		}
		return $bucket;
	}

	/**
	 * Results recorded during this request.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public function log(): array {
		return $this->log;
	}

	/**
	 * Clears memoised results and the request log.
	 */
	public function reset(): void {
		$this->memo     = array();
		$this->log      = array();
		$this->computed = 0;
	}
}
