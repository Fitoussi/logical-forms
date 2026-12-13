<?php
/**
 * Ordered repeating rows owned by one submitted entry.
 *
 * @package LogicalForms\Fields
 */

namespace LogicalForms\Fields;

use LogicalForms\Forms\Layout;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Share saved row formatting and layout rules across editions.
 */
abstract class RepeaterField extends Group {

	/**
	 * Registered field type.
	 *
	 * @var string
	 */
	protected string $type = 'repeater';

	/**
	 * Row collections are named structured values, never selection sets.
	 *
	 * @var string
	 */
	protected string $value_type = 'object';

	/**
	 * Builder palette group.
	 *
	 * @var string
	 */
	protected string $category = 'layout';

	/**
	 * Shared artwork.
	 *
	 * @var string
	 */
	protected string $icon = 'logical-forms-icon-repeat';

	/**
	 * Configured children for this form snapshot only.
	 *
	 * @var array
	 */
	protected array $children = [];

	/**
	 * Attach configured children without loading another form or database record.
	 *
	 * @param array $children Configured fields keyed by numeric identity.
	 *
	 * @return void
	 */
	public function set_children( array $children ): void {
		$this->children = $children;
	}

	/**
	 * Supply the palette label.
	 *
	 * @return string Translated title.
	 */
	public function get_title(): string {
		return __( 'Repeater', 'logical-forms' );
	}

	/**
	 * Treat a collection as empty when every configured child value is empty.
	 *
	 * @param mixed $value Saved or normalized collection.
	 *
	 * @return bool Whether there is no meaningful child value.
	 */
	public function is_empty( $value ): bool {
		foreach ( $value['rows'] ?? [] as $row ) {
			foreach ( $row['fields'] as $id => $saved ) {
				$empty = isset( $this->children[ $id ] ) ? $this->children[ $id ]->is_empty( $saved ) : '' === Values::text( $saved );

				if ( ! $empty ) {
					return false;
				}
			}
		}

		return true;
	}

	/**
	 * Format the whole collection for details, mail and merge tags.
	 *
	 * @param mixed  $value Saved collection, never revalidated as a new submission.
	 * @param string $context Output context.
	 *
	 * @return string Safe HTML or plain text.
	 */
	public function format_value( $value, string $context = 'text' ): string {
		$rows = [];

		foreach ( $value['rows'] ?? [] as $row ) {
			$parts = [];

			foreach ( $row['fields'] as $id => $saved ) {
				$child   = $this->children[ $id ] ?? null;
				$label   = $child ? $child->get_admin_label() : '#' . $id;
				$parts[] = $label . ': ' . ( $child ? $child->format_value( $saved, 'text' ) : Values::text( $saved ) );
			}

			$rows[] = implode( '; ', $parts );
		}

		$text = implode( "\n", $rows );
		return 'html' === $context ? nl2br( esc_html( $text ) ) : $text;
	}

	/**
	 * Export ordered repetitions as readable row blocks.
	 *
	 * @param mixed  $value Current collection.
	 * @param string $column Relative export column, unused for collections.
	 *
	 * @return string Plain collection cell.
	 */
	public function get_export_value( $value, string $column = '' ): string {
		$rows = [];

		foreach ( $value['rows'] ?? [] as $index => $row ) {
			/* translators: %d: repetition position. */
			$lines = [ sprintf( __( 'Row %d', 'logical-forms' ), $index + 1 ) ];

			foreach ( array_keys( $this->children + $row['fields'] ) as $id ) {
				$child = $this->children[ $id ] ?? null;

				if ( null === $child ) {
					$lines[] = '#' . $id . ': ' . Values::text( $row['fields'][ $id ] );
					continue;
				}

				$parts = [];

				foreach ( $child->get_export_columns() as $key => $label ) {
					$part    = array_key_exists( $id, $row['fields'] ) ? $child->get_export_value( $row['fields'][ $id ], (string) $key ) : '';
					$parts[] = '' === (string) $key ? $part : $label . ': ' . $part;
				}

				$lines[] = $child->get_admin_label() . ': ' . implode( '; ', $parts );
			}

			$rows[] = implode( "\n", $lines );
		}

		return implode( "\n\n", $rows );
	}

	/**
	 * Validate the supported one-level child contract before saving any definition.
	 *
	 * @param array $fields Configured fields.
	 * @param array $layout Prepared form layout.
	 *
	 * @return true|\WP_Error Supported layout outcome.
	 */
	public static function validate_children( array $fields, array $layout ) {
		$repeated = [];

		foreach ( $layout['groups'] ?? [] as $parent => $group ) {
			$container = $fields[ $parent ];

			if ( 'repeater' !== $container->get_type() ) {
				continue;
			}

			foreach ( Layout::ids( $layout, $parent, false ) as $id ) {
				$child = $fields[ $id ];

				if (
					! $child->supports_repeater()
					|| $child->get_setting( 'unique', false )
					|| $child->get_setting( 'confirmation', false )
					|| 'none' !== $child->get_setting( 'prefill_source', 'none' )
					|| 'internal' === $child->get_visibility()
				) {
					return new \WP_Error( 'logical_forms_repeater_child', __( 'This field or its enabled features cannot be used inside a Repeater yet. Move it outside or disable its prefill, confirmation and No duplicates options.', 'logical-forms' ) );
				}

				$repeated[ $id ] = $parent;
			}
		}

		foreach ( $fields as $id => $field ) {
			$parent = $repeated[ $id ] ?? null;
			$groups = [ $field->get_conditional_logic(), $field->get_setting( 'next_button_logic', [] ) ];

			foreach ( $groups as $conditions ) {
				foreach ( $conditions['rules'] ?? [] as $rule ) {
					if ( isset( $repeated[ $rule['field'] ] ) && $repeated[ $rule['field'] ] !== $parent && ! empty( $conditions['enabled'] ) ) {
						return new \WP_Error( 'logical_forms_repeater_source', __( 'Choose an ordinary form field or a field in this same Repeater row for conditional logic.', 'logical-forms' ) );
					}
				}
			}
		}

		return true;
	}
}
