<?php
/**
 * Shared plain-text field-reference resolution for existing template owners.
 *
 * @package LogicalForms
 */

namespace LogicalForms;

use LogicalForms\Forms\FieldIds;
use LogicalForms\Fields\Values;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Resolve native values once; each caller retains destination escaping.
 *
 * @internal
 */
final class MergeTags {

	/**
	 * Parse a whole field or a direct named input without decimal field identities.
	 *
	 * @param string $tag Tag contents without braces.
	 *
	 * @return array|null Field ID and optional input key.
	 */
	public static function field_reference( string $tag ): ?array {
		if ( ! preg_match( '/^field:([1-9][0-9]*)(?:\.([a-z][a-z0-9_]{0,63}))?$/D', $tag, $match ) || ! FieldIds::valid( (int) $match[1] ) || (string) (int) $match[1] !== $match[1] ) {
			return null;
		}

		return [
			'field_id' => (int) $match[1],
			'input'    => $match[2] ?? '',
		];
	}

	/**
	 * Resolve known fields/parts and leave unsupported references literal.
	 *
	 * @param string $tag Tag contents.
	 * @param array  $entry Saved native entry.
	 * @param array  $form Current bounded form context.
	 * @param array  $context Calling surface.
	 *
	 * @return string Plain text for one destination-owned escaping pass.
	 */
	public static function value( string $tag, array $entry, array $form, array $context = [] ): string {
		$value     = '{' . $tag . '}';
		$reference = self::field_reference( $tag );

		if ( 'form_title' === $tag ) {
			$value = $form['title'];
		} elseif ( 'entry_id' === $tag ) {
			$value = (string) $entry['id'];
		} elseif ( null !== $reference ) {
			$id       = $reference['field_id'];
			$field    = $form['definition']['fields'][ $id ] ?? null;
			$saved    = $entry['field_values'][ $id ] ?? '';
			$registry = Loader::fields();
			$type     = $field ? $registry?->get( $field['type'] ) : null;
			$parent   = $field ? \LogicalForms\Forms\Layout::parent( $form['definition']['layout'], $id ) : null;

			if ( null !== $parent && 'repeater' === $form['definition']['fields'][ $parent ]['type'] ) {
				$parts = [];

				foreach ( $entry['field_values'][ $parent ]['rows'] ?? [] as $row ) {
					$child_entry                        = $entry;
					$child_entry['field_values'][ $id ] = $row['fields'][ $id ] ?? '';
					$child_form                         = $form;
					unset( $child_form['definition']['layout']['groups'][ $parent ] );
					$parts[] = self::value( $tag, $child_entry, $child_form, $context );
				}

				return implode( ', ', $parts );
			}

			if ( ! $field || $type?->is_display_only() ) {
				$value = '';
			} elseif ( '' === $reference['input'] ) {
				$value = $registry?->format( $saved, $field, 'text', $form, $id ) ?? Values::text( $saved );
			} elseif ( $type ) {
				$class    = get_class( $type );
				$instance = new $class( $id, $field );

				if ( isset( $instance->get_inputs()[ $reference['input'] ] ) ) {
					$value = $instance->format_input_value( $saved, $reference['input'] );
				}
			}
		}

		$filtered = apply_filters( 'logical_forms_merge_tag_value', $value, $tag, $entry, $form, $context );
		return is_string( $filtered ) ? $filtered : $value;
	}
}
