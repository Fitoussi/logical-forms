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
	 * Apply bounded signed arithmetic at 31 decimal places.
	 *
	 * @param string $left First decimal.
	 * @param string $right Second decimal.
	 * @param string $operator Compiled binary operator.
	 *
	 * @return string|null Intermediate decimal or overflow.
	 */
	public static function operate( string $left, string $right, string $operator ): ?string {
		if ( '-' === $operator ) {
			$right = self::negate( $right );
		}

		$a        = self::digits( $left, 31 );
		$b        = self::digits( $right, 31 );
		$negative = str_starts_with( $left, '-' );
		$opposite = str_starts_with( $right, '-' ) !== $negative;

		if ( '*' === $operator ) {
			$digits   = substr( self::multiply_digits( $a, $b ), 0, -31 );
			$negative = $opposite;
		} elseif ( '/' === $operator ) {
			if ( '0' === $b ) {
				return null;
			}

			$digits   = self::divide_digits( $a . str_repeat( '0', 31 ), $b );
			$negative = $opposite;
		} elseif ( ! $opposite ) {
			$digits = self::add( $a, $b );
		} elseif ( self::compare_digits( $a, $b ) >= 0 ) {
			$digits = self::subtract( $a, $b );
		} else {
			$digits   = self::subtract( $b, $a );
			$negative = ! $negative;
		}

		return self::from_digits( $digits, 31, $negative );
	}

	/**
	 * Reverse the sign while keeping zero canonical.
	 *
	 * @param string $value Nonempty decimal.
	 *
	 * @return string Signed decimal.
	 */
	public static function negate( string $value ): string {
		if ( '0' === $value ) {
			return $value;
		}

		return str_starts_with( $value, '-' ) ? substr( $value, 1 ) : '-' . $value;
	}

	/**
	 * Round ties away from zero at the selected output scale.
	 *
	 * @param string $value Intermediate decimal.
	 * @param int    $places Output precision from zero to 30.
	 *
	 * @return string|null Canonical result or overflow.
	 */
	public static function round( string $value, int $places ): ?string {
		$digits = str_pad( self::digits( $value, 31 ), 32, '0', STR_PAD_LEFT );
		$cut    = strlen( $digits ) - 31 + $places;
		$result = substr( $digits, 0, $cut );

		if ( (int) $digits[ $cut ] >= 5 ) {
			$result = self::add( $result, '1' );
		}

		return self::from_digits( $result, $places, str_starts_with( $value, '-' ) );
	}

	/**
	 * Format a scaled integer with the existing Number magnitude limit.
	 *
	 * @param string $digits Unsigned scaled digits.
	 * @param int    $scale Number of fractional places.
	 * @param bool   $negative Sign of the value.
	 *
	 * @return string|null Canonical decimal or overflow.
	 */
	private static function from_digits( string $digits, int $scale, bool $negative ): ?string {
		$digits = str_pad( ltrim( $digits, '0' ), $scale + 1, '0', STR_PAD_LEFT );
		$split  = strlen( $digits ) - $scale;

		if ( $split > 35 ) {
			return null;
		}

		$integer  = substr( $digits, 0, $split );
		$fraction = rtrim( substr( $digits, $split ), '0' );
		$sign     = $negative && ( '0' !== $integer || '' !== $fraction ) ? '-' : '';
		return $sign . $integer . ( '' === $fraction ? '' : '.' . $fraction );
	}

	/**
	 * Multiply unsigned integers using digit products.
	 *
	 * @param string $left First integer.
	 * @param string $right Second integer.
	 *
	 * @return string Product.
	 */
	private static function multiply_digits( string $left, string $right ): string {
		$size   = strlen( $left ) + strlen( $right );
		$digits = array_fill( 0, $size, 0 );

		for ( $a = strlen( $left ) - 1; $a >= 0; --$a ) {
			for ( $b = strlen( $right ) - 1; $b >= 0; --$b ) {
				$digits[ $a + $b + 1 ] += (int) $left[ $a ] * (int) $right[ $b ];
			}
		}

		for ( $i = $size - 1; $i > 0; --$i ) {
			$digits[ $i - 1 ] += intdiv( $digits[ $i ], 10 );
			$digits[ $i ]     %= 10;
		}

		return implode( '', $digits );
	}

	/**
	 * Divide unsigned integers, truncating the remainder.
	 *
	 * @param string $dividend Unsigned numerator.
	 * @param string $divisor Positive denominator.
	 *
	 * @return string Integer quotient.
	 */
	private static function divide_digits( string $dividend, string $divisor ): string {
		$remainder = '0';
		$quotient  = '';

		foreach ( str_split( $dividend ) as $digit ) {
			$remainder = ltrim( $remainder . $digit, '0' );
			$remainder = '' === $remainder ? '0' : $remainder;
			$value     = 0;

			while ( self::compare_digits( $remainder, $divisor ) >= 0 ) {
				$remainder = self::subtract( $remainder, $divisor );
				++$value;
			}

			$quotient .= (string) $value;
		}

		return $quotient;
	}

	/**
	 * Scale the absolute decimal to an unsigned integer string.
	 *
	 * @param string $value Nonempty canonical decimal.
	 * @param int    $scale Number of fractional places.
	 *
	 * @return string Scaled digits without redundant leading zeroes.
	 */
	private static function digits( string $value, int $scale = 30 ): string {
		$parts  = explode( '.', ltrim( $value, '-' ), 2 );
		$digits = ltrim( $parts[0] . str_pad( $parts[1] ?? '', $scale, '0' ), '0' );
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
