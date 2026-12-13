<?php
/**
 * Keep array literals out of control expressions and array operations.
 *
 * @package LogicalForms\Tools
 */

namespace LogicalFormsCS\Sniffs\Formatting;

use PHP_CodeSniffer\Files\File;
use PHP_CodeSniffer\Sniffs\Sniff;
use PHP_CodeSniffer\Util\Tokens;
use PHPCSUtils\Tokens\Collections;
use PHPCSUtils\Utils\Arrays;
use PHPCSUtils\Utils\PassedParameters;

// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Fixed PHPCS APIs.

/**
 * Require named multi-item arrays; never move evaluated expressions automatically.
 */
final class ArrayExpressionSniff implements Sniff {

	/**
	 * Observe actual array declarations rather than array access brackets.
	 *
	 * @return array Array opener tokens.
	 */
	public function register() {
		return Collections::arrayOpenTokensBC();
	}

	/**
	 * Report extraction work and safely compact small single-item/callback arrays.
	 *
	 * @param File $file Current source.
	 * @param int  $ptr  Array opener.
	 *
	 * @return void
	 */
	public function process( File $file, $ptr ) {
		$tokens = $file->getTokens();
		$bounds = Arrays::getOpenClose( $file, $ptr );

		// PHPCS can tokenize list destructuring with the same opener as an array literal.
		if ( false === $bounds ) {
			return;
		}

		$items = PassedParameters::getParameters( $file, $ptr );

		if ( ! $items ) {
			return;
		}

		$boundary = 0;
		$functions = [ T_FUNCTION, T_CLOSURE ];

		foreach ( $tokens[ $ptr ]['conditions'] as $condition => $code ) {
			if ( in_array( $code, $functions, true ) ) {
				$boundary = $condition;
			}
		}

		$arrow = $file->findPrevious( T_FN, $ptr - 1 );

		if ( false !== $arrow && ( $tokens[ $arrow ]['scope_closer'] ?? 0 ) > $ptr ) {
			$boundary = max( $boundary, $arrow );
		}

		$parents = $tokens[ $ptr ]['nested_parenthesis'] ?? [];
		$nearest = $parents ? max( array_keys( $parents ) ) : 0;
		$outer = $file->findPrevious( Collections::arrayOpenTokensBC(), $ptr - 1 );

		if ( false !== $outer && $outer > $nearest && ( $tokens[ $outer ]['bracket_closer'] ?? 0 ) > $ptr ) {
			return;
		}

		$structures = [ T_IF, T_ELSEIF, T_FOREACH, T_WHILE ];
		$callbacks  = [ 'add_action', 'add_filter', 'remove_action', 'remove_filter', 'has_action', 'has_filter', 'is_callable', 'call_user_func', 'call_user_func_array' ];
		$context    = false;
		$callback   = false;

		foreach ( array_reverse( $parents, true ) as $open => $close ) {
			if ( $open < $boundary ) {
				continue;
			}

			$owner = $tokens[ $open ]['parenthesis_owner'] ?? $file->findPrevious( T_WHITESPACE, $open - 1, null, true );

			if ( false === $owner ) {
				continue;
			}

			if ( in_array( $tokens[ $owner ]['code'], $structures, true ) ) {
				$context = true;
				break;
			}

			$name = strtolower( $tokens[ $owner ]['content'] );
            $callback_positions = [
				'array_map'            => 1,
				'array_filter'         => 2,
				'array_reduce'         => 2,
				'array_walk'           => 2,
				'array_walk_recursive' => 2,
			];

			if ( isset( $callback_positions[ $name ] ) ) {
				$position = 1;

				foreach ( PassedParameters::getParameters( $file, $owner ) as $parameter ) {
					if ( $position === $callback_positions[ $name ] && $ptr >= $parameter['start'] && $ptr <= $parameter['end'] ) {
						$callback = true;
					}

					++$position;
				}
			}

			if ( T_STRING === $tokens[ $owner ]['code'] && ( 'in_array' === $name || str_starts_with( $name, 'array_' ) ) ) {
				$context = true;
				break;
			}

			if ( in_array( $name, $callbacks, true ) ) {
				$callback = true;
			}
		}

		if ( ! $context ) {
			return;
		}

		if ( count( $items ) > 1 && ! ( $callback && 2 === count( $items ) ) ) {
			$file->addError( 'Declare this multi-item array in a descriptively named variable before the expression; preserve evaluation order and leave a blank line before its control block.', $ptr, 'ExtractArray' );
			return;
		}

		for ( $index = $ptr + 1; $index < $bounds['closer']; ++$index ) {
			if ( T_OPEN_SHORT_ARRAY !== $tokens[ $index ]['code'] ) {
				continue;
			}

			$nested = Arrays::getOpenClose( $file, $index );

			if ( false === $nested ) {
				continue;
			}

			$nested_items = PassedParameters::getParameters( $file, $index );

			if ( count( $nested_items ) > 1 && false !== $file->findNext( T_DOUBLE_ARROW, $index + 1, $nested['closer'] ) ) {
				$file->addError( 'Extract this nested keyed configuration before the expression.', $ptr, 'ExtractArray' );
				return;
			}
		}

		$last    = $file->findPrevious( T_WHITESPACE, $bounds['closer'] - 1, $ptr, true );
		$content = '';

		for ( $index = $bounds['opener'] + 1; $index < $bounds['closer']; ++$index ) {
			if ( isset( Tokens::$commentTokens[ $tokens[ $index ]['code'] ] ) ) {
				$file->addError( 'Extract this commented array before the expression rather than moving or dropping its comments automatically.', $ptr, 'CommentedArray' );
				return;
			}

			if ( $index === $last && T_COMMA === $tokens[ $index ]['code'] ) {
				continue;
			}

			$content .= T_WHITESPACE === $tokens[ $index ]['code'] ? ' ' : $tokens[ $index ]['content'];
		}

		$compact  = '[ ' . trim( $content ) . ' ]';
		$original = $file->getTokensAsString( $ptr, $bounds['closer'] - $ptr + 1 );

		if ( ! str_contains( $original, "\n" ) || $compact === $original ) {
			return;
		}

		if ( $file->addFixableError( 'Keep single-item arrays and ordinary callback pairs inline in expressions.', $ptr, 'InlineArray' ) ) {
			$file->fixer->beginChangeset();
			$file->fixer->replaceToken( $ptr, $compact );

			for ( $index = $ptr + 1; $index <= $bounds['closer']; ++$index ) {
				$file->fixer->replaceToken( $index, '' );
			}

			$file->fixer->endChangeset();
		}
	}
}
