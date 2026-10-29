<?php
/**
 * Numeric field identities and short-lived proof of server allocation.
 *
 * @package LogicalForms\Forms
 */

namespace LogicalForms\Forms;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Keep one field identity while protecting whole-document draft saves.
 */
final class FieldIds {

	/**
	 * Match the largest integer represented exactly by JavaScript.
	 *
	 * @var int
	 */
	const MAX = 9007199254740991;

	/**
	 * Check numeric map keys without coercing arbitrary strings.
	 *
	 * @param mixed $id Candidate identity.
	 *
	 * @return bool Whether this is a positive supported native integer.
	 */
	public static function valid( $id ): bool {
		return is_int( $id ) && $id > 0 && $id < self::MAX;
	}

	/**
	 * Prove this form allocated an ID, without storing another field identifier.
	 *
	 * Tokens are transport-only and allow unsaved additions and Undo. They grant
	 * no access: form capability and edit-version checks apply separately.
	 *
	 * @param int $form_id Owning form.
	 * @param int $id Allocated field ID.
	 *
	 * @return string Allocation proof, never saved inside the definition.
	 */
	public static function token( int $form_id, int $id ): string {
		return hash_hmac( 'sha256', 'field:' . $form_id . ':' . $id, wp_salt( 'nonce' ) );
	}

	/**
	 * Validate draft proof before accepting a newly introduced field identity.
	 *
	 * @param int   $form_id Owning form.
	 * @param int   $id Allocated field ID.
	 * @param mixed $token Submitted proof.
	 *
	 * @return bool Whether the allocation proof matches.
	 */
	public static function verified( int $form_id, int $id, $token ): bool {
		return self::valid( $id ) && is_string( $token ) && hash_equals( self::token( $form_id, $id ), $token );
	}
}
