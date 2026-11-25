<?php
/**
 * Contract of a rule condition.
 *
 * @package Beziworld\TableRateShipping
 */

namespace Beziworld\TableRateShipping\Rules;

defined( 'ABSPATH' ) || exit;

/**
 * A condition decides whether a rule applies to a package. Add-ons register
 * their own conditions with the bwts/conditions filter.
 */
interface ConditionInterface {

	/**
	 * Unique key stored in the rule.
	 *
	 * @return string
	 */
	public function id(): string;

	/**
	 * Label shown in the rule editor.
	 *
	 * @return string
	 */
	public function label(): string;

	/**
	 * Group of the condition in the editor (cart, products, customer, destination, time).
	 *
	 * @return string
	 */
	public function group(): string;

	/**
	 * Editor fields. Each field: key, type (number, select, multiselect,
	 * text, textarea, time, date), label, options or source, unit.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function fields(): array;

	/**
	 * Sanitises the stored parameters of the condition.
	 *
	 * @param array<string, mixed> $raw Raw parameters.
	 * @return array<string, mixed>
	 */
	public function sanitize( array $raw ): array;

	/**
	 * Evaluates the condition.
	 *
	 * @param array<string, mixed> $params  Parameters.
	 * @param Context              $context Package context.
	 * @return bool
	 */
	public function matches( array $params, Context $context ): bool;

	/**
	 * Short text with the value the condition looked at, for the debug view.
	 *
	 * @param array<string, mixed> $params  Parameters.
	 * @param Context              $context Package context.
	 * @return string
	 */
	public function observed( array $params, Context $context ): string;
}
