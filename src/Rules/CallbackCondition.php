<?php
/**
 * Condition defined by callbacks.
 *
 * @package Beziworld\TableRateShipping
 */

namespace Beziworld\TableRateShipping\Rules;

defined( 'ABSPATH' ) || exit;

/**
 * Lightweight condition built from a definition array, used by the built-in
 * conditions and convenient for add-ons.
 */
class CallbackCondition implements ConditionInterface {

	/**
	 * Definition.
	 *
	 * @var array<string, mixed>
	 */
	private $def;

	/**
	 * Constructor.
	 *
	 * @param array<string, mixed> $def Keys: id, label, group, fields, matches (callable), observed (callable, optional).
	 */
	public function __construct( array $def ) {
		$this->def = array_merge(
			array(
				'id'       => '',
				'label'    => '',
				'group'    => 'cart',
				'fields'   => array(),
				'matches'  => '__return_false',
				'observed' => null,
			),
			$def
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return (string) $this->def['id'];
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return (string) $this->def['label'];
	}

	/**
	 * {@inheritDoc}
	 */
	public function group(): string {
		return (string) $this->def['group'];
	}

	/**
	 * {@inheritDoc}
	 */
	public function fields(): array {
		return (array) $this->def['fields'];
	}

	/**
	 * {@inheritDoc}
	 */
	public function sanitize( array $raw ): array {
		$clean = array();
		foreach ( $this->fields() as $field ) {
			$key   = (string) $field['key'];
			$value = $raw[ $key ] ?? ( $field['default'] ?? '' );
			switch ( $field['type'] ) {
				case 'number':
					$value         = is_scalar( $value ) ? str_replace( ',', '.', trim( (string) $value ) ) : '';
					$clean[ $key ] = '' === $value || ! is_numeric( $value ) ? '' : (string) wc_format_decimal( $value );
					break;
				case 'multiselect':
					$values        = is_array( $value ) ? $value : ( '' === (string) $value ? array() : explode( ',', (string) $value ) );
					$clean[ $key ] = array_values( array_unique( array_filter( array_map( 'sanitize_text_field', array_map( 'strval', $values ) ), 'strlen' ) ) );
					break;
				case 'select':
					$value         = sanitize_key( (string) $value );
					$options       = array_map( 'strval', array_keys( (array) ( $field['options'] ?? array() ) ) );
					$clean[ $key ] = in_array( $value, $options, true ) ? $value : (string) ( $field['default'] ?? ( $options[0] ?? '' ) );
					break;
				case 'time':
					$clean[ $key ] = is_string( $value ) && preg_match( '/^([01]?\d|2[0-3]):[0-5]\d$/', trim( $value ) ) ? trim( $value ) : '';
					break;
				case 'date':
					$clean[ $key ] = is_string( $value ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', trim( $value ) ) ? trim( $value ) : '';
					break;
				case 'textarea':
					$clean[ $key ] = sanitize_textarea_field( is_scalar( $value ) ? (string) $value : '' );
					break;
				default:
					$clean[ $key ] = sanitize_text_field( is_scalar( $value ) ? (string) $value : '' );
			}
		}
		return $clean;
	}

	/**
	 * {@inheritDoc}
	 */
	public function matches( array $params, Context $context ): bool {
		return (bool) call_user_func( $this->def['matches'], $params, $context );
	}

	/**
	 * {@inheritDoc}
	 */
	public function observed( array $params, Context $context ): string {
		return is_callable( $this->def['observed'] ) ? (string) call_user_func( $this->def['observed'], $params, $context ) : '';
	}
}
