<?php
/**
 * Compile bounded arithmetic into a portable postfix program.
 *
 * @package LogicalForms\Calculations
 */

namespace LogicalForms\Calculations;

use LogicalForms\Fields\Decimal;
use LogicalForms\Forms\FieldIds;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Parse decimal literals, field references and arithmetic operators.
 */
final class Formula {

	/**
	 * Bounded formula tokens.
	 *
	 * @var array
	 */
	private array $tokens;

	/**
	 * Parse one token stream without exposing mutable parser state.
	 *
	 * @param array $tokens Bounded formula tokens.
	 */
	private function __construct( array $tokens ) {
		$this->tokens = $tokens;
	}

	/**
	 * Cursor into the formula tokens.
	 *
	 * @var int
	 */
	private int $position = 0;

	/**
	 * Compile a saved expression for PHP and browser evaluation.
	 *
	 * @param string $formula Expression containing stable field IDs.
	 *
	 * @return array|null Postfix instructions, or null for invalid syntax.
	 */
	public static function compile( string $formula ): ?array {
		if ( strlen( $formula ) > 512 ) {
			return null;
		}

		preg_match_all( '/[ \t\r\n]+|\{field:[1-9][0-9]{0,15}\}|[0-9]+(?:\.[0-9]*)?|\.[0-9]+|./s', $formula, $matches );
		$tokens = [];

		foreach ( $matches[0] as $token ) {
			if ( '' !== trim( $token, " \t\r\n" ) ) {
				$tokens[] = $token;
			}
		}

		if ( count( $tokens ) > 100 ) {
			return null;
		}

		$parser  = new self( $tokens );
		$program = [];

		try {
			$parser->expression( $program, 0 );
		} catch ( \InvalidArgumentException $error ) {
			return null;
		}

		return count( $tokens ) === $parser->position ? $program : null;
	}

	/**
	 * Append operands before their operators in precedence order.
	 *
	 * @param array $program Compiled output.
	 * @param int   $minimum Minimum binary precedence.
	 *
	 * @return void
	 * @throws \InvalidArgumentException If the expression is malformed.
	 */
	private function expression( array &$program, int $minimum ): void {
		$token = $this->tokens[ $this->position++ ] ?? '';
		$digit = Decimal::normalize( $token );

		if ( '(' === $token ) {
			$this->expression( $program, 0 );

			if ( ')' !== ( $this->tokens[ $this->position++ ] ?? '' ) ) {
				throw new \InvalidArgumentException();
			}
		} elseif ( '-' === $token ) {
			$this->expression( $program, 3 );
			$program[] = 'neg';
		} elseif ( str_starts_with( $token, '{field:' ) && FieldIds::valid( (int) substr( $token, 7, -1 ) ) ) {
			$program[] = (int) substr( $token, 7, -1 );
		} elseif ( null !== $digit && '' !== $digit ) {
			$program[] = $digit;
		} else {
			throw new \InvalidArgumentException();
		}

		// A percent suffix divides its operand by 100 before binary arithmetic.
		if ( '-' !== $token && '%' === ( $this->tokens[ $this->position ] ?? '' ) ) {
			++$this->position;
			$program[] = '100';
			$program[] = '/';
		}

		$precedence = [
			'+' => 1,
			'-' => 1,
			'*' => 2,
			'/' => 2,
		];

		while ( isset( $precedence[ $this->tokens[ $this->position ] ?? '' ] ) ) {
			$operator = $this->tokens[ $this->position ];
			$level    = $precedence[ $operator ];

			if ( $level < $minimum ) {
				break;
			}

			++$this->position;
			$this->expression( $program, $level + 1 );
			$program[] = $operator;
		}
	}

	/**
	 * Evaluate a compiled formula using only normalized, applicable inputs.
	 *
	 * @param array $program Compiled postfix instructions.
	 * @param array $values Source values indexed by field ID.
	 * @param int   $places Output precision.
	 *
	 * @return string|\WP_Error Canonical Number value, blank, or arithmetic failure.
	 */
	public static function evaluate( array $program, array $values, int $places ) {
		foreach ( $program as $token ) {
			if ( is_int( $token ) && ( ! is_string( $values[ $token ] ?? null ) || '' === $values[ $token ] ) ) {
				return '';
			}
		}

		$stack = [];

		foreach ( $program as $token ) {
			if ( is_int( $token ) ) {
				$stack[] = $values[ $token ];
			} elseif ( 'neg' === $token ) {
				$stack[] = Decimal::negate( array_pop( $stack ) );
			} elseif ( 1 === strlen( $token ) && str_contains( '+-*/', $token ) ) {
				$right = array_pop( $stack );
				$left  = array_pop( $stack );

				if ( '/' === $token && '0' === $right ) {
					return new \WP_Error( 'logical_forms_calculation_zero', __( 'This calculation divides by zero. Check the values used in the formula.', 'logical-forms' ) );
				}

				$result = Decimal::operate( $left, $right, $token );

				if ( null === $result ) {
					return self::precision_error();
				}

				$stack[] = $result;
			} else {
				$stack[] = $token;
			}
		}

		$result = Decimal::round( $stack[0], $places );
		return null === $result ? self::precision_error() : $result;
	}

	/**
	 * Explain the failure without exposing internal arithmetic details.
	 *
	 * @return \WP_Error Field validation error.
	 */
	private static function precision_error(): \WP_Error {
		return new \WP_Error( 'logical_forms_calculation_precision', __( 'This calculation is outside the supported number range.', 'logical-forms' ) );
	}
}
