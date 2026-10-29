<?php
/**
 * Keep consecutive local declarations together without removing section comments.
 *
 * @package LogicalForms\Tools
 */

namespace LogicalFormsCS\Sniffs\Formatting;

use PHP_CodeSniffer\Files\File;
use PHP_CodeSniffer\Sniffs\Sniff;

/**
 * Group adjacent simple local assignments; control-block separation stays explicit.
 */
final class DeclarationSpacingSniff implements Sniff {

	/**
	 * Observe local variables at the beginning of assignment statements.
	 *
	 * @return array Variable token.
	 */
	public function register() {
		return [ T_VARIABLE ];
	}

	/**
	 * Remove only extra empty lines between adjacent declaration statements.
	 *
	 * @param File $file Current source.
	 * @param int  $ptr  Candidate variable.
	 *
	 * @return void
	 */
	public function process( File $file, $ptr ) {
		$tokens = $file->getTokens();
		$equal = $file->findNext( T_WHITESPACE, $ptr + 1, null, true );
		$previous = $file->findPrevious( T_WHITESPACE, $ptr - 1, null, true );

		if ( false === $equal || T_EQUAL !== $tokens[ $equal ]['code'] || false === $previous || T_SEMICOLON !== $tokens[ $previous ]['code'] ) {
			return;
		}

		$start = $file->findStartOfStatement( $previous - 1 );

		if ( false === $start || T_VARIABLE !== $tokens[ $start ]['code'] ) {
			return;
		}

		$before_equal = $file->findNext( T_WHITESPACE, $start + 1, $previous, true );

		if ( false === $before_equal || T_EQUAL !== $tokens[ $before_equal ]['code'] ) {
			return;
		}

		$gap = $file->getTokensAsString( $previous + 1, $ptr - $previous - 1 );

		if ( trim( $gap ) !== '' || substr_count( $gap, "\n" ) < 2 ) {
			return;
		}

		$last_break = strrpos( $gap, "\n" );
		$desired = "\n" . substr( $gap, $last_break + 1 );

		if ( $file->addFixableError( 'Group consecutive local declarations without an empty line between them.', $ptr, 'Group' ) ) {
			$file->fixer->beginChangeset();
			$file->fixer->addContent( $previous, $desired );

			for ( $index = $previous + 1; $index < $ptr; ++$index ) {
				$file->fixer->replaceToken( $index, '' );
			}

			$file->fixer->endChangeset();
		}
	}
}
