<?php
/**
 * Cost calculation of a table rate method.
 *
 * @package Beziworld\TableRateShipping
 */

namespace Beziworld\TableRateShipping\Rules;

defined( 'ABSPATH' ) || exit;

/**
 * Evaluates the rules of a method against a package context and returns
 * the cost together with a full trace of every rule and condition.
 */
class Calculator {

	/**
	 * Conditions.
	 *
	 * @var ConditionRegistry
	 */
	private $conditions;

	/**
	 * Constructor.
	 *
	 * @param ConditionRegistry $conditions Conditions.
	 */
	public function __construct( ConditionRegistry $conditions ) {
		$this->conditions = $conditions;
	}

	/**
	 * Calculates a method for a package.
	 *
	 * @param array<string, mixed> $config  Sanitised method configuration.
	 * @param Context              $context Package context.
	 * @return array<string, mixed> Result: available, cost, free, free_reason, reason, parts, remaining, summary.
	 */
	public function calculate( array $config, Context $context ): array {
		$context = $context->with_shared(
			array(
				'value_basis' => (string) ( $config['value_basis'] ?? 'after_discount' ),
				'value_tax'   => (string) ( $config['value_tax'] ?? 'incl' ),
			)
		);
		$result  = array(
			'available'   => true,
			'cost'        => 0.0,
			'raw_cost'    => 0.0,
			'free'        => false,
			'free_reason' => '',
			'reason'      => '',
			'parts'       => array(),
			'remaining'   => null,
			'threshold'   => null,
			'value'       => $context->value( (string) $config['value_basis'], (string) $config['value_tax'] ),
			'summary'     => $context->summary(),
		);

		if ( ! empty( $config['requires_coupon'] ) && ! $context->get( 'free_coupon', false ) ) {
			$result['available'] = false;
			$result['reason']    = 'requires_coupon';
			return $this->finish( $result, $config, $context );
		}

		$total     = 0.0;
		$rule_free = false;
		foreach ( $this->parts( (string) $config['scope'], $context ) as $part ) {
			$outcome             = $this->evaluate( (array) $config['rules'], (string) $config['calculation'], $part );
			$result['parts'][]   = $outcome;
			if ( 'cancel' === $outcome['status'] ) {
				$result['available'] = false;
				$result['reason']    = 'cancel';
				return $this->finish( $result, $config, $context );
			}
			if ( 'no_match' === $outcome['status'] && 'hide' === $config['no_match'] ) {
				$result['available'] = false;
				$result['reason']    = 'no_match';
				return $this->finish( $result, $config, $context );
			}
			$total    += (float) $outcome['cost'];
			$rule_free = $rule_free || ! empty( $outcome['free'] );
		}

		if ( '' !== (string) $config['handling'] ) {
			$total += $context->money( (float) $config['handling'] );
		}
		$result['raw_cost'] = $total;

		if ( '' !== (string) $config['free_threshold'] ) {
			$threshold           = $context->money( (float) $config['free_threshold'] );
			$result['threshold'] = $threshold;
			if ( $result['value'] + 0.000001 >= $threshold ) {
				$result['free']        = true;
				$result['free_reason'] = 'threshold';
			} else {
				$result['remaining'] = round( $threshold - $result['value'], wc_get_price_decimals() );
			}
		}
		if ( ! $result['free'] && ! empty( $config['free_coupon'] ) && $context->get( 'free_coupon', false ) ) {
			$result['free']        = true;
			$result['free_reason'] = 'coupon';
		}
		if ( ! $result['free'] && $rule_free ) {
			$result['free']        = true;
			$result['free_reason'] = 'rule';
		}

		if ( $result['free'] ) {
			$total = 0.0;
		} else {
			if ( '' !== (string) $config['min_cost'] ) {
				$total = max( $total, $context->money( (float) $config['min_cost'] ) );
			}
			if ( '' !== (string) $config['max_cost'] ) {
				$total = min( $total, $context->money( (float) $config['max_cost'] ) );
			}
			$total = self::round( $total, (string) $config['rounding'], (float) $config['rounding_step'] );
		}
		$result['cost'] = max( 0.0, $total );
		return $this->finish( $result, $config, $context );
	}

	/**
	 * Applies the final filter.
	 *
	 * @param array<string, mixed> $result  Result.
	 * @param array<string, mixed> $config  Configuration.
	 * @param Context              $context Context.
	 * @return array<string, mixed>
	 */
	private function finish( array $result, array $config, Context $context ): array {
		/**
		 * Filters the calculation result of a method: availability, cost,
		 * free shipping and the trace shown in debug mode.
		 *
		 * @param array   $result  Result.
		 * @param array   $config  Method configuration.
		 * @param Context $context Package context.
		 */
		return (array) apply_filters( 'bwts/calculation_result', $result, $config, $context );
	}

	/**
	 * Parts of the package according to the scope.
	 *
	 * @param string  $scope   package, per_class or per_item.
	 * @param Context $context Context.
	 * @return array<int, Context>
	 */
	public function parts( string $scope, Context $context ): array {
		if ( 'per_item' === $scope ) {
			$parts = array();
			foreach ( $context->items() as $item ) {
				$parts[] = $context->with_items( array( $item ), (string) $item['name'] );
			}
			return $parts ? $parts : array( $context );
		}
		if ( 'per_class' === $scope ) {
			$groups = array();
			foreach ( $context->items() as $item ) {
				$groups[ (string) ( $item['class'][0] ?? '0' ) ][] = $item;
			}
			$parts = array();
			foreach ( $groups as $class_id => $items ) {
				$term    = $class_id ? get_term( (int) $class_id, 'product_shipping_class' ) : null;
				$label   = $term instanceof \WP_Term ? $term->name : __( 'No shipping class', 'beziworld-conditional-shipping-rules' );
				$parts[] = $context->with_items( $items, $label );
			}
			return $parts ? $parts : array( $context );
		}
		return array( $context );
	}

	/**
	 * Evaluates the rules against one part.
	 *
	 * @param array<int, array<string, mixed>> $rules       Rules.
	 * @param string                           $calculation sum, first, lowest or highest.
	 * @param Context                          $context     Context.
	 * @return array<string, mixed> status (ok, no_match, cancel), cost, free, label, rules (trace).
	 */
	public function evaluate( array $rules, string $calculation, Context $context ): array {
		$costs   = array();
		$trace   = array();
		$free    = false;
		$stopped = false;
		foreach ( array_values( $rules ) as $index => $rule ) {
			$entry = array(
				'index'      => $index + 1,
				'id'         => (string) ( $rule['id'] ?? '' ),
				'label'      => (string) ( $rule['label'] ?? '' ),
				'enabled'    => ! empty( $rule['enabled'] ),
				'matched'    => false,
				'skipped'    => false,
				'cost'       => null,
				'action'     => (string) ( $rule['action'] ?? 'none' ),
				'conditions' => array(),
			);
			if ( $stopped || empty( $rule['enabled'] ) ) {
				$entry['skipped'] = true;
				$trace[]          = $entry;
				continue;
			}
			list( $matched, $entry['conditions'] ) = $this->rule_matches( $rule, $context );
			$entry['matched']                       = $matched;
			if ( $matched ) {
				switch ( $entry['action'] ) {
					case 'cancel':
						$trace[] = $entry;
						return array(
							'status' => 'cancel',
							'cost'   => 0.0,
							'free'   => false,
							'label'  => $context->label(),
							'rules'  => $trace,
						);
					case 'free':
						$free          = true;
						$entry['cost'] = 0.0;
						$costs[]       = 0.0;
						break;
					default:
						$entry['cost'] = $this->rule_cost( $rule, $context );
						$costs[]       = $entry['cost'];
				}
				if ( 'first' === $calculation || 'stop' === $entry['action'] ) {
					$stopped = true;
				}
			}
			$trace[] = $entry;
		}

		if ( empty( $costs ) ) {
			return array(
				'status' => 'no_match',
				'cost'   => 0.0,
				'free'   => false,
				'label'  => $context->label(),
				'rules'  => $trace,
			);
		}
		switch ( $calculation ) {
			case 'lowest':
				$cost = min( $costs );
				break;
			case 'highest':
				$cost = max( $costs );
				break;
			case 'first':
				$cost = $costs[0];
				break;
			default:
				$cost = array_sum( $costs );
		}
		return array(
			'status' => 'ok',
			'cost'   => (float) $cost,
			'free'   => $free,
			'label'  => $context->label(),
			'rules'  => $trace,
		);
	}

	/**
	 * Whether the conditions of a rule match.
	 *
	 * @param array<string, mixed> $rule    Rule.
	 * @param Context              $context Context.
	 * @return array{0: bool, 1: array<int, array<string, mixed>>}
	 */
	public function rule_matches( array $rule, Context $context ): array {
		$any     = 'any' === ( $rule['match'] ?? 'all' );
		$results = array();
		$trace   = array();
		foreach ( (array) ( $rule['conditions'] ?? array() ) as $params ) {
			$type      = (string) ( $params['type'] ?? '' );
			$condition = $this->conditions->get( $type );
			if ( null === $condition ) {
				$ok      = false;
				$trace[] = array(
					'type'     => $type,
					'label'    => $type,
					'ok'       => false,
					'observed' => __( 'unknown condition', 'beziworld-conditional-shipping-rules' ),
				);
			} else {
				$ok = $condition->matches( (array) $params, $context );
				if ( ! empty( $params['negate'] ) ) {
					$ok = ! $ok;
				}

				/**
				 * Filters the result of one condition.
				 *
				 * @param bool               $ok        Result.
				 * @param array              $params    Parameters.
				 * @param Context            $context   Context.
				 * @param ConditionInterface $condition Condition.
				 */
				$ok      = (bool) apply_filters( 'bwts/condition_matches', $ok, $params, $context, $condition );
				$trace[] = array(
					'type'     => $type,
					'label'    => ( ! empty( $params['negate'] ) ? __( 'Not:', 'beziworld-conditional-shipping-rules' ) . ' ' : '' ) . $condition->label(),
					'ok'       => $ok,
					'observed' => $condition->observed( (array) $params, $context ),
				);
			}
			$results[] = $ok;
		}
		if ( empty( $results ) ) {
			$matched = true;
		} elseif ( $any ) {
			$matched = in_array( true, $results, true );
		} else {
			$matched = ! in_array( false, $results, true );
		}

		/**
		 * Filters whether a rule applies.
		 *
		 * @param bool    $matched Result.
		 * @param array   $rule    Rule.
		 * @param Context $context Context.
		 */
		$matched = (bool) apply_filters( 'bwts/rule_matches', $matched, $rule, $context );
		return array( $matched, $trace );
	}

	/**
	 * Cost of a matching rule.
	 *
	 * @param array<string, mixed> $rule    Rule.
	 * @param Context              $context Context.
	 * @return float
	 */
	public function rule_cost( array $rule, Context $context ): float {
		$cost  = (array) ( $rule['cost'] ?? array() );
		$basis = (string) $context->get( 'value_basis', 'after_discount' );
		$tax   = (string) $context->get( 'value_tax', 'incl' );
		$total = 0.0;
		if ( '' !== (string) ( $cost['fixed'] ?? '' ) ) {
			$total += $context->money( (float) $cost['fixed'] );
		}
		if ( '' !== (string) ( $cost['percent'] ?? '' ) ) {
			$total += $context->value( $basis, $tax ) * (float) $cost['percent'] / 100;
		}
		foreach ( (array) ( $cost['steps'] ?? array() ) as $step ) {
			$total += $this->step_cost( (array) $step, $context );
		}
		if ( '' !== (string) ( $cost['min'] ?? '' ) ) {
			$total = max( $total, $context->money( (float) $cost['min'] ) );
		}
		if ( '' !== (string) ( $cost['max'] ?? '' ) ) {
			$total = min( $total, $context->money( (float) $cost['max'] ) );
		}

		/**
		 * Filters the cost of a matching rule.
		 *
		 * @param float   $total   Cost.
		 * @param array   $rule    Rule.
		 * @param Context $context Context.
		 */
		return (float) apply_filters( 'bwts/rule_cost', $total, $rule, $context );
	}

	/**
	 * Cost of a per unit step: amount for every (started, full or exact) "per" units above a threshold.
	 *
	 * @param array<string, mixed> $step    Step.
	 * @param Context              $context Context.
	 * @return float
	 */
	public function step_cost( array $step, Context $context ): float {
		$basis  = (string) ( $step['basis'] ?? 'weight' );
		$amount = $context->amount( $basis, (string) $context->get( 'value_basis', 'after_discount' ), (string) $context->get( 'value_tax', 'incl' ) );
		$money  = 'value' === $basis;
		$above  = '' === (string) ( $step['above'] ?? '' ) ? 0.0 : (float) $step['above'];
		$per    = max( 0.000001, (float) ( $step['per'] ?? 1 ) );
		if ( $money ) {
			$above = $context->money( $above );
			$per   = $context->money( $per );
		}
		$units = round( ( $amount - $above ) / $per, 6 );
		if ( $units <= 0 ) {
			return 0.0;
		}
		switch ( (string) ( $step['mode'] ?? 'started' ) ) {
			case 'full':
				$units = floor( $units );
				break;
			case 'exact':
				break;
			default:
				$units = ceil( $units );
		}
		return $units * $context->money( (float) ( $step['amount'] ?? 0 ) );
	}

	/**
	 * Rounds a cost to a step.
	 *
	 * @param float  $cost Cost.
	 * @param string $mode none, up, down or nearest.
	 * @param float  $step Step, for example 0.5 or 1.
	 * @return float
	 */
	public static function round( float $cost, string $mode, float $step ): float {
		if ( 'none' === $mode || $step <= 0 ) {
			return $cost;
		}
		$units = round( $cost / $step, 6 );
		switch ( $mode ) {
			case 'up':
				$units = ceil( $units );
				break;
			case 'down':
				$units = floor( $units );
				break;
			default:
				$units = round( $units );
		}
		$decimals = max( 0, (int) strlen( substr( (string) strrchr( rtrim( number_format( $step, 6, '.', '' ), '0' ), '.' ), 1 ) ) );
		return round( $units * $step, $decimals );
	}
}
