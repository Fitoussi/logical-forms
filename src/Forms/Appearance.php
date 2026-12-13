<?php
/**
 * Form-wide presentation values and scoped CSS, independent of field storage.
 *
 * @package LogicalForms\Forms
 */

namespace LogicalForms\Forms;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Keep presets in the shared stylesheet and emit only explicit form overrides.
 */
final class Appearance {

	/**
	 * CSS already attached during this request, including repeated form embeds.
	 *
	 * @var array
	 */
	private static array $styles = [];

	/**
	 * Declare the small native settings contract and its editor labels.
	 *
	 * Empty overrides inherit the preset; numeric values are whole CSS pixels.
	 *
	 * @return array Setting declarations, with optional bounds and CSS variable.
	 */
	public static function fields(): array {
		return [
			'preset'            => [
				'label'   => __( 'Style preset', 'logical-forms' ),
				'group'   => 'preset',
				'options' => [
					'clean' => __( 'Clean', 'logical-forms' ),
					'soft'  => __( 'Soft', 'logical-forms' ),
				],
			],
			'font_size'         => [
				'label' => __( 'Base font size (px)', 'logical-forms' ),
				'group' => 'sizing',
				'min'   => 12,
				'max'   => 24,
			],
			'control_size'      => [
				'label'   => __( 'Control size', 'logical-forms' ),
				'group'   => 'sizing',
				'options' => [
					''            => __( 'Use preset', 'logical-forms' ),
					'compact'     => __( 'Compact', 'logical-forms' ),
					'standard'    => __( 'Standard', 'logical-forms' ),
					'comfortable' => __( 'Comfortable', 'logical-forms' ),
				],
			],
			'radius'            => [
				'label' => __( 'Corner radius (px)', 'logical-forms' ),
				'group' => 'sizing',
				'min'   => 0,
				'max'   => 24,
			],
			'border_width'      => [
				'label' => __( 'Input border width (px)', 'logical-forms' ),
				'group' => 'sizing',
				'min'   => 0,
				'max'   => 4,
			],
			'row_gap'           => [
				'label' => __( 'Row spacing (px)', 'logical-forms' ),
				'group' => 'spacing',
				'min'   => 0,
				'max'   => 64,
			],
			'column_gap'        => [
				'label' => __( 'Column spacing (px)', 'logical-forms' ),
				'group' => 'spacing',
				'min'   => 0,
				'max'   => 64,
			],
			'max_width'         => [
				'label' => __( 'Form maximum width (px)', 'logical-forms' ),
				'group' => 'spacing',
				'min'   => 240,
				'max'   => 2000,
			],
			'alignment'         => [
				'label'   => __( 'Form alignment', 'logical-forms' ),
				'group'   => 'spacing',
				'options' => [
					''       => __( 'Use preset', 'logical-forms' ),
					'left'   => __( 'Left', 'logical-forms' ),
					'center' => __( 'Center', 'logical-forms' ),
					'right'  => __( 'Right', 'logical-forms' ),
				],
			],
			'accent'            => [
				'label' => __( 'Accent color', 'logical-forms' ),
				'group' => 'colors',
			],
			'text'              => [
				'label' => __( 'Text color', 'logical-forms' ),
				'group' => 'colors',
			],
			'label'             => [
				'label' => __( 'Label color', 'logical-forms' ),
				'group' => 'colors',
			],
			'muted'             => [
				'label' => __( 'Description color', 'logical-forms' ),
				'group' => 'colors',
			],
			'input_background'  => [
				'label' => __( 'Input background', 'logical-forms' ),
				'group' => 'colors',
			],
			'border'            => [
				'label' => __( 'Border color', 'logical-forms' ),
				'group' => 'colors',
			],
			'button_background' => [
				'label' => __( 'Button background', 'logical-forms' ),
				'group' => 'buttons',
			],
			'button_text'       => [
				'label' => __( 'Button text color', 'logical-forms' ),
				'group' => 'buttons',
			],
			'button_padding_x'  => [
				'label' => __( 'Button horizontal padding (px)', 'logical-forms' ),
				'group' => 'buttons',
				'min'   => 8,
				'max'   => 48,
			],
			'button_padding_y'  => [
				'label' => __( 'Button vertical padding (px)', 'logical-forms' ),
				'group' => 'buttons',
				'min'   => 4,
				'max'   => 24,
			],
		];
	}

	/**
	 * Resolve defaults without copying preset colors into each saved form.
	 *
	 * @return array Native defaults; blank means inherit.
	 */
	public static function defaults(): array {
		$defaults           = array_fill_keys( array_keys( self::fields() ), '' );
		$defaults['preset'] = 'clean';
		return $defaults;
	}

	/**
	 * Validate native API values; browser string conversion belongs to its adapter.
	 *
	 * @param array $input Complete or partial appearance settings.
	 *
	 * @return array|\WP_Error Prepared overrides or keyed errors.
	 */
	public static function prepare( array $input ) {
		$fields = self::fields();
		$values = array_replace( self::defaults(), $input );
		$errors = [];

		if ( array_diff_key( $input, $fields ) ) {
			$errors['preset'] = __( 'Unknown appearance setting.', 'logical-forms' );
		}

		foreach ( $fields as $key => $field ) {
			$value = $values[ $key ];

			if ( isset( $field['options'] ) ) {
				$valid = is_string( $value ) && array_key_exists( $value, $field['options'] );
			} elseif ( isset( $field['min'] ) ) {
				$valid = '' === $value || ( is_int( $value ) && $value >= $field['min'] && $value <= $field['max'] );
			} else {
				$valid = is_string( $value ) && ( '' === $value || 1 === preg_match( '/^#[a-f0-9]{6}$/iD', $value ) );
			}

			if ( ! $valid ) {
				$errors[ $key ] = __( 'Choose a supported value, a whole number within the shown range, or a six-digit hex color.', 'logical-forms' );
			} elseif ( is_string( $value ) && str_starts_with( $value, '#' ) ) {
				$values[ $key ] = strtolower( $value );
			}
		}

		return $errors ? new \WP_Error(
			'logical_forms_appearance_invalid',
			__( 'Check the highlighted appearance settings.', 'logical-forms' ),
			[
				'status'   => 400,
				'settings' => $errors,
			]
		) : $values;
	}

	/**
	 * Translate prepared overrides to the public CSS variable API.
	 *
	 * @param array $values Prepared appearance settings.
	 *
	 * @return array Variable names and safe CSS values.
	 */
	public static function variables( array $values ): array {
		$variables = [];

		foreach ( self::fields() as $key => $field ) {
			$value = $values[ $key ] ?? '';

			if ( '' === $value || 'preset' === $key ) {
				continue;
			}

			if ( 'control_size' === $key ) {
				$sizes                                        = [
					'compact'     => [ 5, 10, 36 ],
					'standard'    => [ 7, 12, 40 ],
					'comfortable' => [ 10, 14, 46 ],
				];
				$variables['--logical-forms-input-padding-y'] = $sizes[ $value ][0] . 'px';
				$variables['--logical-forms-input-padding-x'] = $sizes[ $value ][1] . 'px';
				$variables['--logical-forms-input-height']    = $sizes[ $value ][2] . 'px';
			} elseif ( 'alignment' === $key ) {
				$variables['--logical-forms-margin-start'] = 'left' === $value ? '0' : 'auto';
				$variables['--logical-forms-margin-end']   = 'right' === $value ? '0' : 'auto';
			} else {
				$variables[ '--logical-forms-' . str_replace( '_', '-', $key ) ] = $value . ( isset( $field['min'] ) ? 'px' : '' );
			}
		}

		return $variables;
	}

	/**
	 * Attach safe overrides once, even when rendering happens after wp_head.
	 *
	 * @param int   $id Saved form identity.
	 * @param array $values Prepared appearance settings.
	 *
	 * @return string Native style output when the shared stylesheet already printed.
	 */
	public static function enqueue( int $id, array $values ): string {
		$declarations = '';

		foreach ( self::variables( $values ) as $name => $value ) {
			$declarations .= $name . ':' . $value . ';';
		}

		$key = $id . ':' . $declarations;

		if ( '' === $declarations || isset( self::$styles[ $key ] ) ) {
			return '';
		}

		self::$styles[ $key ] = true;
		$css                  = '.logical-forms.logical-forms-form-' . $id . '{' . $declarations . '}';
		$handle               = 'logical-forms-appearance-' . $id . '-' . md5( $declarations );
		wp_register_style( $handle, false, [ 'logical-forms-frontend' ], LFORMS_VERSION );
		wp_enqueue_style( $handle );
		wp_add_inline_style( $handle, $css );

		if ( ! wp_style_is( 'logical-forms-frontend', 'done' ) ) {
			return '';
		}

		ob_start();
		wp_print_styles( [ $handle ] );
		return (string) ob_get_clean();
	}
}
