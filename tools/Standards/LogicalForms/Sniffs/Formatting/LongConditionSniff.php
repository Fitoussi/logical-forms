<?php
/**
 * Whitespace-only layout for readable short and long control conditions.
 *
 * @package LogicalForms\Tools
 */

namespace LogicalFormsCS\Sniffs\Formatting;

use PHP_CodeSniffer\Files\File;
use PHP_CodeSniffer\Sniffs\Sniff;
use PHP_CodeSniffer\Util\Tokens;

// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- PHPCS exposes fixed camelCase token/configuration APIs.

/**
 * Keep short checks inline; wrap genuinely long compound checks without reordering.
 */
final class LongConditionSniff implements Sniff {

	/**
	 * A readable medium condition remains inline after its calls are compacted.
	 *
	 * @var int
	 */
	public $line_limit = 200;

	/**
	 * Observe conditions without changing their evaluation or loop behavior.
	 *
	 * @return array Control tokens.
	 */
	public function register() {
		return [ T_IF, T_ELSEIF, T_WHILE ];
	}

	/**
	 * Reflow only whitespace, preserving every operand and parenthesis.
	 *
	 * @param File $file Current source.
	 * @param int  $ptr  Control token.
	 *
	 * @return void
	 */
	public function process( File $file, $ptr ) {
		$tokens = $file->getTokens();

		if ( ! isset( $tokens[ $ptr ]['parenthesis_opener'], $tokens[ $ptr ]['parenthesis_closer'] ) ) {
			return;
		}

		$open = $tokens[ $ptr ]['parenthesis_opener'];
		$close = $tokens[ $ptr ]['parenthesis_closer'];
		$operators = [ T_BOOLEAN_OR, T_BOOLEAN_AND, T_LOGICAL_OR, T_LOGICAL_AND, T_LOGICAL_XOR ];
		$boundaries = [ T_CLOSURE, T_FN, T_FUNCTION, T_START_HEREDOC, T_END_HEREDOC ];
		$parts = [ '' ];
		$depth = 0;

		for ( $index = $open + 1; $index < $close; ++$index ) {
			$token = $tokens[ $index ];

			if ( isset( Tokens::$commentTokens[ $token['code'] ] ) || in_array( $token['code'], $boundaries, true ) ) {
				return;
			}

			if ( T_WHITESPACE !== $token['code'] && str_contains( $token['content'], "\n" ) ) {
				return;
			}

			if ( T_OPEN_SHORT_ARRAY === $token['code'] && $token['line'] !== $tokens[ $token['bracket_closer'] ]['line'] ) {
				return;
			}

			if ( 0 === $depth && in_array( $token['code'], $operators, true ) ) {
				$parts[] = $token['content'];
				continue;
			}

			if ( T_OPEN_PARENTHESIS === $token['code'] || T_OPEN_SQUARE_BRACKET === $token['code'] || T_OPEN_SHORT_ARRAY === $token['code'] ) {
				++$depth;
			} elseif ( T_CLOSE_PARENTHESIS === $token['code'] || T_CLOSE_SQUARE_BRACKET === $token['code'] || T_CLOSE_SHORT_ARRAY === $token['code'] ) {
				--$depth;
			}

			$parts[ count( $parts ) - 1 ] .= T_WHITESPACE === $token['code'] ? ' ' : $token['content'];
		}

		$parts = array_map( 'trim', $parts );
		$flat = implode( ' ', $parts );
		$first = $file->findFirstOnLine( [], $ptr, true );
		$indent = false !== $first && T_WHITESPACE === $tokens[ $first ]['code'] ? $tokens[ $first ]['content'] : '';
		$desired = '( ' . $flat . ' )';

		if ( strlen( $indent ) + strlen( $desired ) + 3 > $this->line_limit ) {
			if ( count( $parts ) < 2 ) {
				return;
			}

			$width = $file->config->tabWidth > 0 ? $file->config->tabWidth : 4;
			$inner = $indent . str_repeat( ' ', $width );
			$desired = '(' . $file->eolChar . $inner . implode( $file->eolChar . $inner, $parts ) . $file->eolChar . $indent . ')';
		}

		if ( $desired === $file->getTokensAsString( $open, $close - $open + 1 ) ) {
			return;
		}

		if ( $file->addFixableError( 'Keep readable conditions inline; wrap long compound checks with leading operators and compact calls.', $ptr, 'Layout' ) ) {
			$file->fixer->beginChangeset();
			$file->fixer->replaceToken( $open, $desired );

			for ( $index = $open + 1; $index <= $close; ++$index ) {
				$file->fixer->replaceToken( $index, '' );
			}

			$file->fixer->endChangeset();
		}
	}
}
