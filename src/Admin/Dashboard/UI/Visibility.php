<?php
/**
 * Normalize bounded presentation conditions without owning settings or validation.
 *
 * @package LogicalForms\Admin\Dashboard\UI
 */

namespace LogicalForms\Admin\Dashboard\UI;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Keep condition metadata independent of product parameters and DOM selectors.
 */
final class Visibility {

	/**
	 * Prepare one explicit control-ID condition, or leave the element unconditional.
	 *
	 * @param mixed $condition Optional visible_when declaration.
	 *
	 * @return array|null Normalized condition; invalid declarations fail open.
	 */
	public static function normalize( $condition ): ?array {
		$allowed_keys = [
			'field',
			'operator',
			'value',
		];
		$operators    = [
			'checked',
			'equals',
			'not_equals',
			'in',
		];

		if ( ! is_array( $condition ) || array_diff( array_keys( $condition ), $allowed_keys ) ) {
			return null;
		}

		$field    = $condition['field'] ?? null;
		$operator = $condition['operator'] ?? null;

		if ( ! is_string( $field ) || '' === $field || preg_match( '/[\s"\'<>]/', $field ) || ! in_array( $operator, $operators, true ) ) {
			return null;
		}

		if ( 'checked' === $operator ) {
			$value = $condition['value'] ?? true;

			if ( ! is_bool( $value ) || ( array_key_exists( 'value', $condition ) && null === $condition['value'] ) ) {
				return null;
			}
		} elseif ( 'in' === $operator ) {
			if ( empty( $condition['value'] ) || ! is_array( $condition['value'] ) ) {
				return null;
			}

			$value = [];

			foreach ( $condition['value'] as $item ) {
				if ( ! self::is_value( $item ) ) {
					return null;
				}

				$value[] = (string) $item;
			}

			$value = array_values( array_unique( $value ) );
		} else {
			if ( ! array_key_exists( 'value', $condition ) || ! self::is_value( $condition['value'] ) ) {
				return null;
			}

			$value = (string) $condition['value'];
		}

		return [
			'field'    => $field,
			'operator' => $operator,
			'value'    => $value,
		];
	}

	/**
	 * Restrict comparison values to finite scalars representable by native controls.
	 *
	 * @param mixed $value Declared comparison value.
	 *
	 * @return bool Whether the value has an unambiguous native string form.
	 */
	private static function is_value( $value ): bool {
		return is_scalar( $value ) && ( ! is_float( $value ) || is_finite( $value ) );
	}
}
