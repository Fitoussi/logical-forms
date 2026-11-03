<?php
/**
 * Pure configuration and lookup rules shared by choice providers and editors.
 *
 * @package LogicalForms\Fields
 */

namespace LogicalForms\Fields;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Keep saved values independent of labels, array positions and extra identities.
 */
final class Choices {

	/**
	 * Validate the shared native choice-list setting shape.
	 *
	 * @param mixed $choices Candidate rows.
	 *
	 * @return bool Whether the list is valid.
	 */
	public static function valid( $choices ): bool {
		return \LogicalForms\Settings\Schema::valid_choices( $choices );
	}

	/**
	 * Accept an exact native choice value.
	 *
	 * @param mixed $value Candidate value.
	 *
	 * @return bool Whether the identity round-trips.
	 */
	public static function valid_value( $value ): bool {
		return \LogicalForms\Settings\Schema::valid_choice_value( $value );
	}

	/**
	 * Validate the common default-list setting without assuming cardinality.
	 *
	 * @param mixed $defaults Candidate saved values.
	 *
	 * @return bool Whether the list is well formed and unique.
	 */
	public static function valid_defaults( $defaults ): bool {
		if ( ! is_array( $defaults ) || ! array_is_list( $defaults ) ) {
			return false;
		}

		$seen = [];

		foreach ( $defaults as $value ) {
			if ( ! self::valid_value( $value ) || isset( $seen[ 'v:' . $value ] ) ) {
				return false;
			}

			$seen[ 'v:' . $value ] = true;
		}

		return true;
	}

	/**
	 * Find a label without casting numeric identities or comparing loosely.
	 *
	 * @param string $value Saved identity.
	 * @param array  $choices Prepared rows.
	 *
	 * @return string|null Current label or an unavailable value.
	 */
	public static function label( string $value, array $choices ): ?string {
		foreach ( $choices as $choice ) {
			if ( $choice['value'] === $value ) {
				return $choice['label'];
			}
		}

		return null;
	}
}
