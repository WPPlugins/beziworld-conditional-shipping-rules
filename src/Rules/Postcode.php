<?php
/**
 * Postcode pattern matching.
 *
 * @package Beziworld\TableRateShipping
 */

namespace Beziworld\TableRateShipping\Rules;

defined( 'ABSPATH' ) || exit;

/**
 * Matches a postcode against a list of patterns: exact codes, wildcards
 * (* for any characters, ? for one character) and ranges written as
 * "30-000...34-999". Spaces and dashes are ignored, letters are compared
 * without case.
 */
class Postcode {

	/**
	 * Splits a pattern list (lines, commas or semicolons).
	 *
	 * @param string $list Patterns.
	 * @return array<int, string>
	 */
	public static function patterns( string $list ): array {
		$parts = preg_split( '/[\r\n,;]+/', $list );
		return array_values( array_filter( array_map( 'trim', is_array( $parts ) ? $parts : array() ), 'strlen' ) );
	}

	/**
	 * Normalised form of a postcode.
	 *
	 * @param string $code Code.
	 * @return string
	 */
	public static function normalize( string $code ): string {
		return strtoupper( (string) preg_replace( '/[\s\-]+/', '', $code ) );
	}

	/**
	 * Whether a postcode matches one pattern.
	 *
	 * @param string $postcode Postcode.
	 * @param string $pattern  Pattern.
	 * @return bool
	 */
	public static function matches( string $postcode, string $pattern ): bool {
		$code = self::normalize( $postcode );
		if ( '' === $code ) {
			return false;
		}
		if ( false !== strpos( $pattern, '...' ) ) {
			list( $from, $to ) = array_map( array( self::class, 'normalize' ), explode( '...', $pattern, 2 ) );
			if ( '' === $from || '' === $to ) {
				return false;
			}
			if ( ctype_digit( $from ) && ctype_digit( $to ) && ctype_digit( $code ) ) {
				return strlen( $code ) === strlen( $from ) && (int) $code >= (int) $from && (int) $code <= (int) $to;
			}
			return strcmp( $code, $from ) >= 0 && strcmp( $code, $to ) <= 0;
		}
		$pattern = self::normalize( $pattern );
		if ( false !== strpbrk( $pattern, '*?' ) ) {
			$regex = '/^' . str_replace( array( '\*', '\?' ), array( '.*', '.' ), preg_quote( $pattern, '/' ) ) . '$/';
			return 1 === preg_match( $regex, $code );
		}
		return $code === $pattern;
	}

	/**
	 * Whether a postcode matches any pattern of a list.
	 *
	 * @param string $postcode Postcode.
	 * @param string $list     Patterns.
	 * @return bool
	 */
	public static function matches_any( string $postcode, string $list ): bool {
		foreach ( self::patterns( $list ) as $pattern ) {
			if ( self::matches( $postcode, $pattern ) ) {
				return true;
			}
		}
		return false;
	}
}
