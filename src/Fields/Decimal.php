<?php
/**
 * Exact decimal strings shared by Number fields and numeric query operands.
 *
 * @package LogicalForms\Fields
 */

namespace LogicalForms\Fields;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Match DECIMAL(65,30) without binary floats or an optional PHP extension.
 */
final class Decimal {

	/**
	 * Normalize an ordinary decimal, retaining blank and rejecting excess precision.
	 *
	 * @param mixed $raw Candidate string.
	 *
	 * @return string|null Canonical string, blank, or null for invalid input.
	 */
	public static function normalize( $raw ): ?string {
		if ( ! is_string( $raw ) ) {
			return null;
		}

		$value = trim( $raw );

		if ( '' === $value ) {
			return '';
		}

		if ( 1 !== preg_match( '/^[+-]?(?:[0-9]+(?:\.[0-9]*)?|\.[0-9]+)$/D', $value ) ) {
			return null;
		}

		$negative = str_starts_with( $value, '-' );
		$parts    = explode( '.', ltrim( $value, '+-' ), 2 );
		$integer  = ltrim( $parts[0], '0' );
		$fraction = rtrim( $parts[1] ?? '', '0' );

		if ( strlen( $integer ) > 35 || strlen( $fraction ) > 30 ) {
			return null;
		}

		$integer = '' === $integer ? '0' : $integer;
		$sign    = $negative && ( '0' !== $integer || '' !== $fraction ) ? '-' : '';
		return $sign . $integer . ( '' !== $fraction ? '.' . $fraction : '' );
	}

	/**
	 * Compare two nonempty canonical decimals exactly.
	 *
	 * @param string $left First decimal.
	 * @param string $right Second decimal.
	 *
	 * @return int Negative, zero or positive comparison.
	 */
	public static function compare( string $left, string $right ): int {
		$left_negative  = str_starts_with( $left, '-' );
		$right_negative = str_starts_with( $right, '-' );

		if ( $left_negative !== $right_negative ) {
			return $left_negative ? -1 : 1;
		}

		$result = self::compare_digits( self::digits( $left ), self::digits( $right ) );
		return $left_negative ? -$result : $result;
	}

	/**
	 * Check whether the distance from the base is divisible by a positive step.
	 *
	 * @param string $value Canonical candidate.
	 * @param string $step Positive canonical step.
	 * @param string $base Canonical configured step base.
	 *
	 * @return bool Whether the value is an exact step increment.
	 */
	public static function on_step( string $value, string $step, string $base ): bool {
		$left    = self::digits( $value );
		$right   = self::digits( $base );
		$divisor = self::digits( $step );

		if ( str_starts_with( $value, '-' ) !== str_starts_with( $base, '-' ) ) {
			$distance = self::add( $left, $right );
		} elseif ( self::compare_digits( $left, $right ) >= 0 ) {
			$distance = self::subtract( $left, $right );
		} else {
			$distance = self::subtract( $right, $left );
		}

		$remainder = '0';

		// Decimal long division keeps every intermediate value as an integer string.
		foreach ( str_split( $distance ) as $digit ) {
			$remainder = ltrim( $remainder . $digit, '0' );
			$remainder = '' === $remainder ? '0' : $remainder;

			while ( self::compare_digits( $remainder, $divisor ) >= 0 ) {
				$remainder = self::subtract( $remainder, $divisor );
			}
		}

		return '0' === $remainder;
	}

	/**
	 * Scale the absolute decimal to a thirty-place unsigned integer string.
	 *
	 * @param string $value Nonempty canonical decimal.
	 *
	 * @return string Scaled digits without redundant leading zeroes.
	 */
	private static function digits( string $value ): string {
		$parts  = explode( '.', ltrim( $value, '-' ), 2 );
		$digits = ltrim( $parts[0] . str_pad( $parts[1] ?? '', 30, '0' ), '0' );
		return '' === $digits ? '0' : $digits;
	}

	/**
	 * Compare unsigned integers without PHP's numeric-string coercion.
	 *
	 * @param string $left First integer.
	 * @param string $right Second integer.
	 *
	 * @return int Signed comparison.
	 */
	private static function compare_digits( string $left, string $right ): int {
		$length_comparison = strlen( $left ) <=> strlen( $right );
		return 0 !== $length_comparison ? $length_comparison : strcmp( $left, $right );
	}

	/**
	 * Add unsigned integers using single-digit arithmetic.
	 *
	 * @param string $left First integer.
	 * @param string $right Second integer.
	 *
	 * @return string Sum.
	 */
	private static function add( string $left, string $right ): string {
		$length = max( strlen( $left ), strlen( $right ) );
		$left   = str_pad( $left, $length, '0', STR_PAD_LEFT );
		$right  = str_pad( $right, $length, '0', STR_PAD_LEFT );
		$carry  = 0;
		$result = '';

		for ( $index = $length - 1; $index >= 0; --$index ) {
			$sum    = (int) $left[ $index ] + (int) $right[ $index ] + $carry;
			$result = (string) ( $sum % 10 ) . $result;
			$carry  = intdiv( $sum, 10 );
		}

		return $carry ? '1' . $result : $result;
	}

	/**
	 * Subtract unsigned integers, with left greater than or equal to right.
	 *
	 * @param string $left Larger integer.
	 * @param string $right Smaller integer.
	 *
	 * @return string Difference.
	 */
	private static function subtract( string $left, string $right ): string {
		$right  = str_pad( $right, strlen( $left ), '0', STR_PAD_LEFT );
		$borrow = 0;
		$result = '';

		for ( $index = strlen( $left ) - 1; $index >= 0; --$index ) {
			$digit  = (int) $left[ $index ] - (int) $right[ $index ] - $borrow;
			$borrow = $digit < 0 ? 1 : 0;
			$result = (string) ( $digit + 10 * $borrow ) . $result;
		}

		$result = ltrim( $result, '0' );
		return '' === $result ? '0' : $result;
	}
}
