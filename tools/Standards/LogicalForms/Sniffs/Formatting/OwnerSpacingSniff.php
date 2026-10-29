<?php
/**
 * Owner-specific control-block spacing on top of WordPress standards.
 *
 * @package LogicalForms\Tools
 */

namespace LogicalFormsCS\Sniffs\Formatting;

use PHP_CodeSniffer\Files\File;
use PHP_CodeSniffer\Sniffs\Sniff;
use PHP_CodeSniffer\Util\Tokens;

/**
 * Keep complete if/foreach blocks separated without changing template output.
 */
final class OwnerSpacingSniff implements Sniff {

	/**
	 * Observe the owner's selected control structures.
	 *
	 * @return array Token identities.
	 */
	public function register() {
		return [ T_IF, T_FOREACH ];
	}

	/**
	 * Add whitespace only around complete control blocks.
	 *
	 * @param File $file File under inspection.
	 * @param int  $ptr  Observed token.
	 *
	 * @return void
	 */
	public function process( File $file, $ptr ) {
		$tokens = $file->getTokens();

		if ( ! isset( $tokens[ $ptr ]['scope_closer'] ) ) {
			return;
		}

		// Keep immediately preceding whole-line comments attached to their block.
		$start = $ptr;
		$prev  = $file->findPrevious( T_WHITESPACE, $start - 1, null, true );

		while ( false !== $prev && isset( Tokens::$emptyTokens[ $tokens[ $prev ]['code'] ] ) && T_WHITESPACE !== $tokens[ $prev ]['code'] ) {
			$before = $file->findPrevious( T_WHITESPACE, $prev - 1, null, true );

			if ( false !== $before && $tokens[ $before ]['line'] === $tokens[ $prev ]['line'] ) {
				break;
			}

			$start = $prev;
			$prev  = $before;
		}

		$allowed_codes = [
			T_OPEN_TAG,
			T_OPEN_CURLY_BRACKET,
			T_COLON,
			T_ELSE,
		];

		if ( false !== $prev && ! in_array( $tokens[ $prev ]['code'], $allowed_codes, true ) ) {
			$this->separate( $file, $prev, $start, 2 );
		}

		$end  = $tokens[ $ptr ]['scope_closer'];
		$next = $file->findNext( Tokens::$emptyTokens, $end + 1, null, true );
        $allowed_codes_2 = [
			T_ELSE,
			T_ELSEIF,
		];

		// Include the entire else/elseif chain before requiring a following gap.
		while ( false !== $next && in_array( $tokens[ $next ]['code'], $allowed_codes_2, true ) && isset( $tokens[ $next ]['scope_closer'] ) ) {
			$end  = $tokens[ $next ]['scope_closer'];
			$next = $file->findNext( Tokens::$emptyTokens, $end + 1, null, true );
		}

		$next = $file->findNext( T_WHITESPACE, $end + 1, null, true );
        $allowed_codes_3 = [
			T_CLOSE_CURLY_BRACKET,
			T_CLOSE_TAG,
			T_ELSE,
			T_ELSEIF,
			T_COMMA,
			T_SEMICOLON,
		];

		if ( false !== $next && ! in_array( $tokens[ $next ]['code'], $allowed_codes_3, true ) ) {
			// Keep a trailing same-line comment beside the closing brace.
			if ( isset( Tokens::$emptyTokens[ $tokens[ $next ]['code'] ] ) && $tokens[ $next ]['line'] === $tokens[ $end ]['line'] ) {
				$end  = $next;
				$next = $file->findNext( T_WHITESPACE, $end + 1, null, true );
			}

			if ( false !== $next && T_CLOSE_TAG !== $tokens[ $next ]['code'] && T_CLOSE_CURLY_BRACKET !== $tokens[ $next ]['code'] ) {
				$this->separate( $file, $end, $next, 2 );
			}
		}
	}

	/**
	 * Ensure a gap only inside PHP; never alter literal template HTML.
	 *
	 * @param File $file  File under inspection.
	 * @param int  $left  Preceding meaningful token.
	 * @param int  $right Following meaningful token.
	 * @param int  $lines Minimum newline count.
	 *
	 * @return void
	 */
	private function separate( File $file, int $left, int $right, int $lines ): void {
		$tokens = $file->getTokens();
		$gap    = '';

		for ( $index = $left + 1; $index < $right; ++$index ) {
			if ( T_WHITESPACE !== $tokens[ $index ]['code'] ) {
				return;
			}

			$gap .= $tokens[ $index ]['content'];
		}

		// Comment tokens include their own ending newline.
		$present = substr_count( $gap, "\n" ) + ( str_ends_with( $tokens[ $left ]['content'], "\n" ) ? 1 : 0 );

		if ( $present < $lines && $file->addFixableError( 'Apply the owner array/block spacing convention.', $right, 'Separation' ) ) {
			$file->fixer->addContent( $left, str_repeat( "\n", $lines - $present ) );
		}
	}
}
