<?php
/**
 * Compile the small shared Text mask grammar into literal and input positions.
 *
 * @package LogicalForms\Fields\Support
 */

namespace LogicalForms\Fields\Support;

use LogicalForms\Fields\Field;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Keep presets, browser editing and PHP acceptance on one pattern contract.
 */
final class InputMask {

	/**
	 * Return filterable shortcuts; only their expressions are saved with a field.
	 *
	 * @param Field $field Configured Text provider.
	 *
	 * @return array Named label/pattern shortcuts.
	 */
	public static function presets( Field $field ): array {
		$presets = [
			'zip'     => [
				'label'   => __( 'US ZIP code', 'logical-forms' ),
				'pattern' => '99999',
			],
			'zip4'    => [
				'label'   => __( 'US ZIP + 4', 'logical-forms' ),
				'pattern' => '99999[-9999]',
			],
			'ssn'     => [
				'label'   => __( 'SSN', 'logical-forms' ),
				'pattern' => '999-99-9999',
			],
			'product' => [
				'label'   => __( 'Product code', 'logical-forms' ),
				'pattern' => 'aa-9999',
			],
		];
		$presets = apply_filters( 'logical_forms_input_masks', $presets, $field );
		$result  = [];

		if ( ! is_array( $presets ) ) {
			return $result;
		}

		foreach ( $presets as $key => $preset ) {
			if (
				is_string( $key )
				&& is_array( $preset )
				&& is_string( $preset['label'] ?? null )
				&& is_string( $preset['pattern'] ?? null )
				&& '' !== $preset['pattern']
				&& ! is_wp_error( self::compile( $preset['pattern'] ) )
			) {
				$result[ $key ] = $preset;
			}
		}

		return $result;
	}

	/**
	 * Compile 9/a/*, escaped literals and one optional trailing group.
	 *
	 * The browser receives these same positions, not a separately interpreted regex.
	 * Literal escaping in the vendor pattern prevents its extra syntax taking effect.
	 *
	 * @param string $pattern Configured expression; blank disables the mask.
	 *
	 * @return array|\WP_Error Compiled positions or a configuration error.
	 */
	public static function compile( string $pattern ) {
		$compiled = [
			'tokens'   => [],
			'required' => 0,
			'mask'     => '',
			'example'  => '',
			'numeric'  => true,
		];

		if ( '' === $pattern ) {
			return $compiled;
		}

		$characters     = preg_split( '//u', $pattern, -1, PREG_SPLIT_NO_EMPTY );
		$escaped        = false;
		$optional       = false;
		$closed         = false;
		$required_input = false;
		$optional_input = false;
		$types          = [ '9', 'a', '*' ];

		if ( false === $characters ) {
			return self::invalid();
		}

		foreach ( $characters as $character ) {
			if ( $closed ) {
				return self::invalid();
			}

			if ( ! $escaped && '\\' === $character ) {
				$escaped = true;
				continue;
			}

			if ( ! $escaped && '[' === $character ) {
				if ( $optional || ! $required_input ) {
					return self::invalid();
				}

				$optional          = true;
				$compiled['mask'] .= '[';
				continue;
			}

			if ( ! $escaped && ']' === $character ) {
				if ( ! $optional || ! $optional_input ) {
					return self::invalid();
				}

				$closed            = true;
				$compiled['mask'] .= ']';
				continue;
			}

			$type                 = ! $escaped && in_array( $character, $types, true ) ? $character : 'literal';
			$compiled['tokens'][] = [
				'type'  => $type,
				'value' => $character,
			];
			$compiled['mask']    .= 'literal' === $type ? '\\' . $character : $character;
			$compiled['example'] .= 'literal' === $type ? $character : ( '9' === $type ? '0' : 'A' );

			if ( ! $optional ) {
				++$compiled['required'];
			}

			if ( 'literal' !== $type ) {
				$compiled['numeric'] = $compiled['numeric'] && '9' === $type;
				$required_input      = $required_input || ! $optional;
				$optional_input      = $optional_input || $optional;
			}

			$escaped = false;
		}

		if ( $escaped || ( $optional && ! $closed ) || ! $required_input ) {
			return self::invalid();
		}

		return $compiled;
	}

	/**
	 * Require the mandatory prefix or complete optional suffix without coercion.
	 *
	 * @param array  $compiled Prepared positions.
	 * @param string $value Normalized formatted string.
	 *
	 * @return bool Whether the whole candidate matches; Required owns blanks.
	 */
	public static function valid( array $compiled, string $value ): bool {
		if ( '' === $value || ! $compiled['tokens'] ) {
			return true;
		}

		$characters = preg_split( '//u', $value, -1, PREG_SPLIT_NO_EMPTY );
		$length     = count( $characters );
		$patterns   = [
			'9' => '/\A[0-9]\z/',
			'a' => '/\A[a-zA-Z]\z/',
			'*' => '/\A[a-zA-Z0-9]\z/',
		];

		if ( $compiled['required'] !== $length && count( $compiled['tokens'] ) !== $length ) {
			return false;
		}

		foreach ( $characters as $index => $character ) {
			$token = $compiled['tokens'][ $index ];

			if ( 'literal' === $token['type'] ? $character !== $token['value'] : 1 !== preg_match( $patterns[ $token['type'] ], $character ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Explain grammar errors at the actual setting rather than during typing.
	 *
	 * @return \WP_Error Settings failure.
	 */
	private static function invalid(): \WP_Error {
		$message = __( 'Use 9 for digits, a for letters and * for letters or digits, with at most one optional trailing […] group.', 'logical-forms' );
		return new \WP_Error( 'logical_forms_settings_invalid', $message, [ 'fields' => [ 'input_mask' => $message ] ] );
	}
}
