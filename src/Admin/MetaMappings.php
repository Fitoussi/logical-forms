<?php
/**
 * Shared destination and value mapping controls for add-on feed editors.
 *
 * @package LogicalForms\Admin
 */

namespace LogicalForms\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Own presentation and HTTP shape; providers retain destination and value policy.
 */
final class MetaMappings {

	/**
	 * Render existing key choices and independent field/custom-value modes.
	 *
	 * @param array $args Native control identity and saved rows.
	 * @param array $form Owning form.
	 * @param array $fields Compatible source references and labels.
	 * @param array $keys Writable destination key names, never stored values.
	 * @param array $options Provider labels, limits and merge-tag surface.
	 * @return string Escaped control markup.
	 */
	public static function render( array $args, array $form, array $fields, array $keys, array $options = [] ): string {
		$options += [
			'key_label'       => __( 'Custom field', 'logical-forms' ),
			'key_placeholder' => __( 'Choose a custom field', 'logical-forms' ),
			'key_max'         => 128,
			'row_max'         => 20,
			'surface'         => 'meta_mapping',
		];
		$rows     = $args['value'] ? $args['value'] : [ [] ];
		$html     = '<fieldset class="logical-forms-meta-mappings" data-meta-mappings data-mapping-limit="' . esc_attr( (string) $options['row_max'] ) . '" data-mapping-no-results="' . esc_attr__( 'No matching options', 'logical-forms' ) . '"><legend class="screen-reader-text">' . esc_html( $args['label'] ) . '</legend>';
		$html    .= '<input type="hidden" name="' . esc_attr( $args['name'] ) . '[]" value=""><div data-mapping-rows>';

		foreach ( $rows as $index => $row ) {
			$html .= self::row( $args['name'] . '[' . $index . ']', $args['id'] . '-' . $index, $row, $fields, $keys, $options );
		}

		$html .= '</div><template data-mapping-template>' . self::row( $args['name'] . '[__index__]', $args['id'] . '-__index__', [], $fields, $keys, $options ) . '</template>';
		$html .= self::button( 'add', __( 'Add mapping', 'logical-forms' ), '+' );
		ob_start();
		MergeTags::render( $form, '__value_id__', $options['surface'] );
		$html .= '<template data-mapping-tags>' . ob_get_clean() . '</template></fieldset>';
		SettingControls::enqueue();
		MergeTags::enqueue_action_picker();
		$file = 'build/css/meta-mappings.min.css';
		wp_enqueue_style( 'logical-forms-meta-mappings', LFORMS_URL . $file, [], (string) filemtime( LFORMS_PATH . $file ) );
		return $html;
	}

	/**
	 * Render the PHP-owned row template with only active inputs submitted.
	 *
	 * @param string $name Native input prefix.
	 * @param string $id Unique identity prefix.
	 * @param array  $row Saved mapping.
	 * @param array  $fields Eligible source fields.
	 * @param array  $keys Writable key catalog.
	 * @param array  $options Labels and limits.
	 * @return string Escaped row markup.
	 */
	private static function row( string $name, string $id, array $row, array $fields, array $keys, array $options ): string {
		$key    = $row['key'] ?? '';
		$field  = $row['field'] ?? '';
		$value  = $row['value'] ?? '';
		$manual = '' !== $key && '' === $field;
		$html   = '<div class="logical-forms-meta-mapping" data-mapping-row><div class="logical-forms-meta-column" data-mapping-column><div data-mapping-choice><label for="' . esc_attr( $id . '-key' ) . '">' . esc_html( $options['key_label'] );
		$html  .= '<select id="' . esc_attr( $id . '-key' ) . '" name="' . esc_attr( $name . '[key]' ) . '" data-mapping-key>' . self::option( '', $options['key_placeholder'], $key );

		foreach ( $keys as $available ) {
			$html .= self::option( $available, $available, $key );
		}

		if ( '' !== $key && ! in_array( $key, $keys, true ) ) {
			$html .= self::option( $key, $key, $key );
		}

		$html .= '</select></label>' . self::mode( 'manual', __( 'Enter new', 'logical-forms' ) ) . '</div><div data-mapping-manual hidden><label for="' . esc_attr( $id . '-new-key' ) . '">' . esc_html( $options['key_label'] );
		$html .= '<input type="text" maxlength="' . esc_attr( (string) $options['key_max'] ) . '" id="' . esc_attr( $id . '-new-key' ) . '" name="' . esc_attr( $name . '[key]' ) . '" disabled required></label>' . self::mode( 'choice', __( 'Cancel', 'logical-forms' ) );
		$html .= '</div></div><div class="logical-forms-meta-column" data-mapping-column><div data-mapping-choice' . ( $manual ? ' hidden' : '' ) . '><label for="' . esc_attr( $id . '-field' ) . '">' . esc_html__( 'Value', 'logical-forms' );
		$html .= '<select id="' . esc_attr( $id . '-field' ) . '" name="' . esc_attr( $name . '[field]' ) . '" data-mapping-source' . disabled( $manual, true, false ) . '>' . self::option( '', __( 'Choose a form field', 'logical-forms' ), $field );

		foreach ( $fields as $reference => $label ) {
			$html .= self::option( (string) $reference, $label, $field );
		}

		if ( '' !== $field && ! isset( $fields[ $field ] ) ) {
			$html .= self::option( $field, __( 'Unavailable saved field', 'logical-forms' ), $field );
		}

		$html .= '</select></label>' . self::mode( 'manual', __( 'Enter custom value', 'logical-forms' ) ) . '</div><div data-mapping-manual' . ( $manual ? '' : ' hidden' ) . '><label for="' . esc_attr( $id . '-value' ) . '">' . esc_html__( 'Value', 'logical-forms' ) . '</label>';
		$html .= '<div class="logical-forms-meta-value" data-action-merge-field><input type="text" id="' . esc_attr( $id . '-value' ) . '" maxlength="2000" name="' . esc_attr( $name . '[value]' ) . '" value="' . esc_attr( $value ) . '" data-mapping-value' . disabled( ! $manual, true, false ) . '></div>';
		$html .= self::mode( 'choice', __( 'Cancel', 'logical-forms' ) ) . '</div></div><div class="logical-forms-meta-actions">';
		$html .= self::button( 'insert', __( 'Add mapping', 'logical-forms' ), '+' ) . self::button( 'remove', __( 'Remove mapping', 'logical-forms' ), '−' );
		return $html . '</div></div>';
	}

	/**
	 * Render a native escaped option.
	 *
	 * @param string $value Option identity.
	 * @param string $label Visible label.
	 * @param string $current Selected identity.
	 * @return string Escaped option.
	 */
	private static function option( string $value, string $label, string $current ): string {
		return '<option value="' . esc_attr( $value ) . '"' . selected( $value, $current, false ) . '>' . esc_html( $label ) . '</option>';
	}

	/**
	 * Render the local choice/text toggle.
	 *
	 * @param string $mode Target input mode.
	 * @param string $text Visible and accessible label.
	 * @return string Escaped button.
	 */
	private static function mode( string $mode, string $text ): string {
		$icon = 'manual' === $mode ? '<span aria-hidden="true">+</span> ' : '';
		return '<button type="button" class="logical-forms-meta-mode" data-mapping-mode="' . esc_attr( $mode ) . '" hidden>' . $icon . esc_html( $text ) . '</button>';
	}

	/**
	 * Render an accessible row command.
	 *
	 * @param string $command Local command.
	 * @param string $label Accessible name.
	 * @param string $glyph Visible glyph.
	 * @return string Escaped button.
	 */
	private static function button( string $command, string $label, string $glyph ): string {
		return '<button type="button" class="logical-forms-meta-button" data-mapping-' . esc_attr( $command ) . ' hidden aria-label="' . esc_attr( $label ) . '" title="' . esc_attr( $label ) . '"><span aria-hidden="true">' . esc_html( $glyph ) . '</span></button>';
	}

	/**
	 * Validate HTTP shape without selecting a provider's writable destinations.
	 *
	 * @param mixed $raw Submitted rows, with only active inputs.
	 * @param int   $limit Provider row limit.
	 * @return array|\WP_Error Canonical key/field/value triples or error.
	 */
	public static function submitted( $raw, int $limit = 20 ) {
		$error   = new \WP_Error( 'logical_forms_meta_mappings', __( 'Review the mapping rows before saving.', 'logical-forms' ), [ 'status' => 400 ] );
		$rows    = [];
		$allowed = [ 'key', 'field', 'value' ];

		if ( ! is_array( $raw ) || count( $raw ) > $limit + 1 ) {
			return $error;
		}

		foreach ( $raw as $row ) {
			if ( '' === $row ) {
				continue;
			}

			if ( ! is_array( $row ) || ! is_string( $row['key'] ?? null ) || array_diff( array_keys( $row ), $allowed ) ) {
				return $error;
			}

			$has_field = array_key_exists( 'field', $row );
			$has_value = array_key_exists( 'value', $row );
			$field     = $has_field ? $row['field'] : '';
			$value     = $has_value ? $row['value'] : '';

			if ( $has_field === $has_value || ! is_string( $field ) || ! is_string( $value ) ) {
				return $error;
			}

			if ( '' === $row['key'] ) {
				continue;
			}

			if ( '' === trim( $row['key'] ) || ( $has_field && '' === $field ) || count( $rows ) >= $limit ) {
				return $error;
			}

			$rows[] = [
				'field' => $field,
				'value' => $value,
				'key'   => trim( $row['key'] ),
			];
		}

		return $rows;
	}
}
