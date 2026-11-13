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
 * Repeat configured children without creating child entries or field identities.
 */
class Repeater extends Group {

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
	private array $children = [];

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
	 * Declare ordinary builder settings for row count and buttons.
	 *
	 * @return array Settings declarations.
	 */
	public function get_settings_fields(): array {
		$settings = $this->common_settings( $this->get_title() );
		unset( $settings['required'], $settings['visibility'], $settings['admin_label'] );

		$counts = [
			'initial_rows' => 1,
			'min_rows'     => 1,
			'max_rows'     => 10,
		];
		$labels = [
			'initial_rows' => __( 'Initial rows', 'logical-forms' ),
			'min_rows'     => __( 'Minimum rows', 'logical-forms' ),
			'max_rows'     => __( 'Maximum rows', 'logical-forms' ),
		];

		foreach ( $counts as $key => $default ) {
			$settings[ $key ] = $this->text_setting(
				[
					'type'       => 'number',
					'label'      => $labels[ $key ],
					'default'    => (string) $default,
					'attributes' => [
						'min'  => 1,
						'max'  => 100,
						'step' => 1,
					],
				]
			);
		}

		$settings['add_label']    = $this->text_setting(
			[
				'label'   => __( 'Add row text', 'logical-forms' ),
				'default' => __( 'Add row', 'logical-forms' ),
			]
		);
		$settings['remove_label'] = $this->text_setting(
			[
				'label'   => __( 'Remove row text', 'logical-forms' ),
				'default' => __( 'Remove row', 'logical-forms' ),
			]
		);
		return $settings;
	}

	/**
	 * Pair the row limits and the two button captions in the Builder.
	 *
	 * @return array Compact builder collections.
	 */
	protected function get_builder_setting_rows(): array {
		return [
			'row_limits'  => [
				'label'  => __( 'Row limits', 'logical-forms' ),
				'layout' => 'pair',
				'rows'   => [
					'min_rows' => __( 'Min', 'logical-forms' ),
					'max_rows' => __( 'Max', 'logical-forms' ),
				],
			],
			'row_buttons' => [
				'label'  => __( 'Row button text', 'logical-forms' ),
				'layout' => 'pair',
				'rows'   => [
					'add_label'    => __( 'Add row', 'logical-forms' ),
					'remove_label' => __( 'Remove row', 'logical-forms' ),
				],
			],
		];
	}

	/**
	 * Keep configured counts finite and consistent.
	 *
	 * @param array $settings Prepared settings.
	 *
	 * @return true|\WP_Error Settings outcome.
	 */
	public function validate_settings( array $settings ) {
		$counts = [ 'initial_rows', 'min_rows', 'max_rows' ];

		foreach ( $counts as $key ) {
			if ( 1 !== preg_match( '/^[1-9][0-9]{0,2}$/D', $settings[ $key ] ) || (int) $settings[ $key ] > 100 ) {
				return new \WP_Error( 'logical_forms_repeater_settings', __( 'Use row counts between 1 and 100.', 'logical-forms' ) );
			}
		}

		if (
			(int) $settings['min_rows'] > (int) $settings['initial_rows']
			|| (int) $settings['initial_rows'] > (int) $settings['max_rows']
			|| '' === trim( $settings['add_label'] )
			|| '' === trim( $settings['remove_label'] )
		) {
			return new \WP_Error( 'logical_forms_repeater_settings', __( 'Initial rows must be between the minimum and maximum; enter both button labels.', 'logical-forms' ) );
		}

		return parent::validate_settings( $settings );
	}

	/**
	 * Repeated columns cannot be ambiguous top-level condition sources.
	 *
	 * @return array No scalar operands.
	 */
	public function get_condition_inputs(): array {
		return [];
	}

	/**
	 * Use a fieldset and legend for the complete repeated collection.
	 *
	 * @return bool Whether this is a grouped input.
	 */
	public function is_group(): bool {
		return true;
	}

	/**
	 * Supply a native empty collection without synthesizing submitted rows.
	 *
	 * @return array Empty row collection.
	 */
	public function empty_value() {
		return [ 'rows' => [] ];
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
	 * Accept the bounded named tree before provider normalization.
	 *
	 * @param mixed $value Submitted or saved tree.
	 *
	 * @return bool Whether it uses a native object shape.
	 */
	public function accepts_input( $value ): bool {
		return Values::matches( $value, 'object' );
	}

	/**
	 * Normalize keyed browser rows and ordered API rows to the same representation.
	 *
	 * @param mixed $raw Native row collection.
	 *
	 * @return array|\WP_Error Canonical row structure, retaining incomplete children.
	 */
	public function normalize_value( $raw ) {
		if ( ! is_array( $raw ) ) {
			return new \WP_Error( 'logical_forms_repeater_value', __( 'Send a valid collection of repeating rows.', 'logical-forms' ) );
		}

		// Browser names are compact; the entry API retains the explicit saved tree.
		if ( ! array_key_exists( 'rows', $raw ) ) {
			$browser_rows = [];

			foreach ( $raw as $id => $fields ) {
				if ( ! is_array( $fields ) || ( isset( $fields['_row'] ) && (string) $id !== $fields['_row'] ) ) {
					return new \WP_Error( 'logical_forms_repeater_value', __( 'Check the repeating row identities and fields.', 'logical-forms' ) );
				}

				unset( $fields['_row'] );
				$browser_rows[] = [
					'id'     => (string) $id,
					'fields' => $fields,
				];
			}

			$raw = [ 'rows' => $browser_rows ];
		}

		if ( array_keys( $raw ) !== [ 'rows' ] || ! is_array( $raw['rows'] ) || count( $raw['rows'] ) > 100 ) {
			return new \WP_Error( 'logical_forms_repeater_value', __( 'Send a valid collection of repeating rows.', 'logical-forms' ) );
		}

		$rows = [];
		$seen = [];
		$keys = [ 'id', 'fields' ];

		foreach ( $raw['rows'] as $row ) {
			if (
				! is_array( $row )
				|| array_diff( array_keys( $row ), $keys )
				|| ! is_string( $row['id'] ?? null )
				|| ! preg_match( '/^[1-9][0-9]{0,8}$/D', $row['id'] )
				|| isset( $seen[ $row['id'] ] )
				|| ! is_array( $row['fields'] ?? null )
				|| array_diff_key( $row['fields'], $this->children )
			) {
				return new \WP_Error( 'logical_forms_repeater_value', __( 'Check the repeating row identities and fields.', 'logical-forms' ) );
			}

			$seen[ $row['id'] ] = true;
			$rows[]             = $row;
		}

		return [ 'rows' => $rows ];
	}

	/**
	 * Process each child using its normal provider and row-aware hook context.
	 *
	 * @param mixed $value Normalized collection.
	 * @param array $form Form snapshot.
	 * @param array $context Submission/API operation context.
	 *
	 * @return array|\WP_Error Validated parent value and child projections.
	 */
	public function process_normalized( $value, array $form = [], array $context = [] ) {
		$count_result = $this->validate( $value, $form );

		if ( is_wp_error( $count_result ) ) {
			return $count_result;
		}

		$rows        = [];
		$errors      = [];
		$projections = [];

		foreach ( $value['rows'] as $row ) {
			$fields = [];

			foreach ( $this->children as $id => $child ) {
				$row_context   = [
					'field_id'    => $id,
					'repeater_id' => $this->id,
					'row_id'      => $row['id'],
					'row_path'    => $this->id . '/' . $row['id'],
				];
				$child_context = array_replace( $context, $row_context );
				$result        = $child->process( $row['fields'][ $id ] ?? $child->empty_value(), $form, $child_context );

				if ( is_wp_error( $result ) ) {
					$errors[ $row['id'] ][ $id ] = [
						'code'    => $result->get_error_code(),
						'message' => $result->get_error_message(),
						'inputs'  => $result->get_error_data()['inputs'] ?? [],
					];
					continue;
				}

				$fields[ $id ] = $result['value'];

				foreach ( $result['query_values'] as $descriptor ) {
					$descriptor['row_path'] = $this->id . '/' . $row['id'];
					$projections[ $id ][]   = $descriptor;
				}
			}

			$rows[] = [
				'id'     => $row['id'],
				'fields' => $fields,
			];
		}

		if ( $errors ) {
			return new \WP_Error( 'logical_forms_repeater_validation', __( 'Check the highlighted fields in the repeating rows.', 'logical-forms' ), [ 'rows' => $errors ] );
		}

		$result = parent::process_normalized( [ 'rows' => $rows ], $form, $context );

		if ( ! is_wp_error( $result ) ) {
			$result['child_query_values'] = $projections;
		}

		return $result;
	}

	/**
	 * Enforce complete collection bounds on PHP, including no-JS submissions.
	 *
	 * @param mixed $value Canonical collection.
	 * @param array $form Current form.
	 *
	 * @return true|\WP_Error Count outcome.
	 */
	public function validate( $value, array $form ) {
		$count = count( $value['rows'] );

		if ( $count < (int) $this->get_setting( 'min_rows' ) || $count > (int) $this->get_setting( 'max_rows' ) ) {
			return new \WP_Error( 'logical_forms_repeater_count', __( 'Use the configured minimum and maximum number of rows.', 'logical-forms' ) );
		}

		return true;
	}

	/**
	 * Children own the searchable leaf projections.
	 *
	 * @param mixed $value Canonical collection.
	 *
	 * @return array No aggregate scalar index.
	 */
	public function get_query_values( $value ) {
		return [];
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

			foreach ( $this->children as $id => $child ) {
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
	 * Render native collection controls with supplied child markup.
	 *
	 * @param mixed $value Saved collection.
	 * @param array $attributes Native attributes.
	 * @param array $context Rendering context.
	 *
	 * @return string Collection markup.
	 */
	public function render_input( $value, array $attributes, array $context = [] ): string {
		if ( 'builder_preview' === ( $context['surface'] ?? '' ) ) {
			return '<div class="logical-forms-fields logical-forms-section-fields" data-group-fields>' . ( $context['children_html'] ?? '' ) . '</div><div class="logical-forms-builder-repeater-actions" data-repeater-preview-actions><button type="button" disabled data-repeater-preview-add>' . esc_html( $this->get_setting( 'add_label' ) ) . '</button><button type="button" disabled data-repeater-preview-remove>' . esc_html( $this->get_setting( 'remove_label' ) ) . '</button></div>';
		}

		return '<div class="logical-forms-repeater" data-repeater data-repeater-id="' . esc_attr( (string) $this->id ) . '" data-min-rows="' . esc_attr( $this->get_setting( 'min_rows' ) ) . '" data-max-rows="' . esc_attr( $this->get_setting( 'max_rows' ) ) . '">' . ( $context['children_html'] ?? '' ) . '</div>';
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
			if ( ! $fields[ $parent ] instanceof self ) {
				continue;
			}

			foreach ( Layout::ids( $layout, $parent, false ) as $id ) {
				$child = $fields[ $id ];

				if (
					! $child->supports_repeater()
					|| $child->get_conditional_logic()['enabled']
					|| $child->get_setting( 'unique', false )
					|| $child->get_setting( 'confirmation', false )
					|| 'none' !== $child->get_setting( 'prefill_source', 'none' )
					|| 'internal' === $child->get_visibility()
				) {
					return new \WP_Error( 'logical_forms_repeater_child', __( 'This field or its enabled features cannot be used inside a Repeater yet. Move it outside or disable its conditions, prefill, confirmation and No duplicates options.', 'logical-forms' ) );
				}

				$repeated[ $id ] = true;
			}
		}

		foreach ( $fields as $field ) {
			$groups = [ $field->get_conditional_logic(), $field->get_setting( 'next_button_logic', [] ) ];

			foreach ( $groups as $conditions ) {
				foreach ( $conditions['rules'] ?? [] as $rule ) {
					if ( isset( $repeated[ $rule['field'] ] ) && ! empty( $conditions['enabled'] ) ) {
						return new \WP_Error( 'logical_forms_repeater_source', __( 'Fields inside a Repeater cannot be used in conditional logic. Choose a field outside the Repeater.', 'logical-forms' ) );
					}
				}
			}
		}

		return true;
	}
}
