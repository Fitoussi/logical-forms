<?php
/**
 * Keep ordinary array-operation calls compact after named-array extraction.
 *
 * @package LogicalForms\Tools
 */

namespace LogicalFormsCS\Sniffs\Formatting;

use PHP_CodeSniffer\Files\File;
use PHP_CodeSniffer\Sniffs\Sniff;
use PHP_CodeSniffer\Util\Tokens;

// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Fixed PHPCS APIs.

/**
 * Fold whitespace only when arguments contain no declarations, comments or literals.
 */
final class CompactArrayCallSniff implements Sniff {

	/**
	 * Observe native function calls.
	 *
	 * @return array Function-name token.
	 */
	public function register() {
		return [ T_STRING ];
	}

	/**
	 * Keep in_array/array_diff and related simple argument lists on one line.
	 *
	 * @param File $file Current file.
	 * @param int  $ptr  Function name.
	 *
	 * @return void
	 */
	public function process( File $file, $ptr ) {
		$tokens = $file->getTokens();
		$name = strtolower( $tokens[ $ptr ]['content'] );

		if ( 'in_array' !== $name && ! str_starts_with( $name, 'array_' ) ) {
			return;
		}

		$open = $file->findNext( T_WHITESPACE, $ptr + 1, null, true );

		if ( false === $open || T_OPEN_PARENTHESIS !== $tokens[ $open ]['code'] || ! isset( $tokens[ $open ]['parenthesis_closer'] ) ) {
			return;
		}

		$close = $tokens[ $open ]['parenthesis_closer'];
		$excluded = [ T_OPEN_SHORT_ARRAY, T_ARRAY, T_CLOSURE, T_FN, T_FUNCTION, T_START_HEREDOC ];
		$content = '';

		for ( $index = $open + 1; $index < $close; ++$index ) {
			$token = $tokens[ $index ];

			if ( in_array( $token['code'], $excluded, true ) || isset( Tokens::$commentTokens[ $token['code'] ] ) ) {
				return;
			}

			if ( T_WHITESPACE !== $token['code'] && str_contains( $token['content'], "\n" ) ) {
				return;
			}

			$content .= T_WHITESPACE === $token['code'] ? ' ' : $token['content'];
		}

		$desired = '' === trim( $content ) ? '()' : '( ' . trim( $content ) . ' )';

		if ( $desired === $file->getTokensAsString( $open, $close - $open + 1 ) ) {
			return;
		}

		if ( $file->addFixableError( 'Keep ordinary named-argument array operations inline.', $ptr, 'InlineCall' ) ) {
			$file->fixer->beginChangeset();
			$file->fixer->replaceToken( $open, $desired );

			for ( $index = $open + 1; $index <= $close; ++$index ) {
				$file->fixer->replaceToken( $index, '' );
			}

			$file->fixer->endChangeset();
		}
	}
}
