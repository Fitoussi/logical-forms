<?php
/**
 * One international Address field with fixed input rows.
 *
 * @package LogicalForms\Fields
 */

namespace LogicalForms\Fields;

use LogicalForms\Admin\SettingControls;
use LogicalForms\Data\Countries;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Own country choices, Address formatting and fixed presentation.
 */
class Address extends Compound {

	/**
	 * Require an allowed country while retaining ordinary text-part normalization.
	 *
	 * @param mixed $raw Partial initial address map.
	 *
	 * @return array|\WP_Error Initial values or country/shape failure.
	 */
	public function normalize_prefill_value( $raw ) {
		$value = parent::normalize_prefill_value( $raw );

		if ( is_wp_error( $value ) ) {
			return $value;
		}

		$countries = $this->get_country_choices( [ 'surface' => 'prefill' ] );

		if ( '' !== $value['country'] && ! isset( $countries[ $value['country'] ] ) ) {
			return new \WP_Error( 'logical_forms_prefill_country', __( 'Choose an allowed country.', 'logical-forms' ) );
		}

		return $value;
	}

	/**
	 * Stable provider identity.
	 *
	 * @var string
	 */
	protected string $type = 'address';

	/**
	 * Builder order within its palette category.
	 *
	 * @var int
	 */
	protected int $priority = 40;

	/**
	 * Personal-information palette category.
	 *
	 * @var string
	 */
	protected string $category = 'personal';

	/**
	 * Shared palette artwork.
	 *
	 * @var string
	 */
	protected string $icon = 'logical-forms-icon-location';

	/**
	 * Return the translated palette title.
	 *
	 * @return string Type title.
	 */
	public function get_title(): string {
		return __( 'Address', 'logical-forms' );
	}

	/**
	 * Declare stable inputs in their fixed visual order.
	 *
	 * @return array Initial input settings.
	 */
	public static function input_defaults(): array {
		$labels = [
			'line1'       => __( 'Address line 1', 'logical-forms' ),
			'line2'       => __( 'Address line 2', 'logical-forms' ),
			'city'        => __( 'City', 'logical-forms' ),
			'state'       => __( 'State / Province / Region', 'logical-forms' ),
			'postal_code' => __( 'ZIP / Postal code', 'logical-forms' ),
			'country'     => __( 'Country', 'logical-forms' ),
		];
		$inputs = [];

		foreach ( $labels as $key => $label ) {
			$inputs[] = [
				'key'         => $key,
				'enabled'     => true,
				'label'       => $label,
				'required'    => false,
				'placeholder' => '',
				'default'     => '',
				'description' => '',
			];
		}

		return $inputs;
	}

	/**
	 * Register the fixed-order editor through the existing settings adapter.
	 *
	 * @return void
	 */
	public static function register_control(): void {
		SettingControls::register( 'address_inputs', [ self::class, 'render_inputs_setting' ], [ self::class, 'submitted_inputs' ] );
		SettingControls::register( 'address_countries', [ self::class, 'render_countries_setting' ], [ self::class, 'submitted_countries' ] );
	}

	/**
	 * Read the native multiple-select transport, including an empty selection.
	 *
	 * @param mixed $raw Selected country codes.
	 * @param array $option Setting declaration.
	 *
	 * @return mixed Native candidate list.
	 */
	public static function submitted_countries( $raw, array $option ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- Shared setting adapter signature.
		return null === $raw ? [] : $raw;
	}

	/**
	 * Render allowed countries without changing the shared native select contract.
	 *
	 * @param array $args Owned control arguments.
	 * @param array $option Setting declaration with choices.
	 * @param array $context Settings surface.
	 *
	 * @return string Escaped multiple-select markup.
	 */
	public static function render_countries_setting( array $args, array $option, array $context ): string { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- Shared setting adapter signature.
		$field      = new self( $context['field_id'] ?? 0, $context['field'] ?? [] );
		$identity   = [
			'id'                      => $args['id'],
			'name'                    => $args['name'] . '[]',
			'multiple'                => true,
			'size'                    => 6,
			'data-country-search'     => __( 'Search countries', 'logical-forms' ),
			/* translators: %s: Label of the selected item. */
			'data-country-remove'     => __( 'Remove %s', 'logical-forms' ),
			'data-country-no-results' => __( 'No matching countries.', 'logical-forms' ),
		];
		$attributes = array_replace( $args['attributes'], $identity );
		ob_start();
		$context['ui']->label( $args );
		$label_html = ob_get_clean();
		$html       = '<div class="logical-forms-settings-field">' . $label_html . '<select' . $field->attributes( $attributes ) . '>';

		foreach ( $field->get_countries( $context ) as $code => $label ) {
			$html .= '<option value="' . esc_attr( $code ) . '"' . selected( in_array( $code, $args['value'], true ), true, false ) . '>' . esc_html( $label ) . '</option>';
		}

		$html .= '</select>';

		if ( '' !== $args['description'] ) {
			$html .= '<p class="description">' . esc_html( $args['description'] ) . '</p>';
		}

		if ( '' !== $args['error'] ) {
			$html .= '<p class="logical-forms-builder-option-error">' . esc_html( $args['error'] ) . '</p>';
		}

		return $html . '</div>';
	}

	/**
	 * Decode only the settings transport; shared/provider validation follows.
	 *
	 * @param mixed $raw JSON or native input list.
	 * @param array $option Setting declaration.
	 *
	 * @return mixed Native candidate.
	 */
	public static function submitted_inputs( $raw, array $option ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- Shared setting adapter signature.
		return is_string( $raw ) ? json_decode( $raw, true ) : $raw;
	}

	/**
	 * Render one bound JSON control with the field's effective country catalog.
	 *
	 * @param array $args Owned control arguments.
	 * @param array $option Setting declaration.
	 * @param array $context Settings context including configured field.
	 *
	 * @return string Escaped editor scaffold.
	 */
	public static function render_inputs_setting( array $args, array $option, array $context ): string { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- Shared setting adapter signature.
		$field = new self( $context['field_id'] ?? 0, $context['field'] ?? [] );
		return $field->render_inputs_editor( $args, $context, false );
	}

	/**
	 * Use the effective country catalog for Country's default setting.
	 *
	 * @param array $input Configured input.
	 * @param array $context Owning settings surface.
	 *
	 * @return array Native input setting declarations.
	 */
	protected function get_input_settings_fields( array $input, array $context ): array {
		$settings = parent::get_input_settings_fields( $input, $context );

		if ( 'country' === $input['key'] ) {
			$settings['default'] = $this->select_setting(
				[
					'label'   => __( 'Default value', 'logical-forms' ),
					'options' => [ '' => '' ] + $this->get_countries( $context ),
				]
			);
		}

		return $settings;
	}

	/**
	 * Declare input settings and country policy beside common field metadata.
	 *
	 * @return array Native settings declarations.
	 */
	public function get_settings_fields(): array {
		$settings                      = parent::get_settings_fields();
		$settings['help']['label']     = __( 'Description', 'logical-forms' );
		$settings['inputs']            = [
			'type'       => 'address_inputs',
			'value_type' => 'array',
			'label'      => __( 'Address inputs', 'logical-forms' ),
			'default'    => self::input_defaults(),
		];
		$settings['allowed_countries'] = [
			'type'       => 'address_countries',
			'value_type' => 'string_list',
			'label'      => __( 'Allowed countries', 'logical-forms' ),
			'tooltip'    => __( 'Leave empty to allow all countries and territories.', 'logical-forms' ),
			'default'    => [],
		];
		$settings['enhanced_country']  = $this->checkbox_setting(
			[
				'label'   => __( 'Enhanced country control', 'logical-forms' ),
				'group'   => 'appearance',
				'tooltip' => __( 'Allow searching the Country dropdown. A native select remains available without JavaScript.', 'logical-forms' ),
			]
		);

		$settings['admin_label']['priority'] = 50;
		$settings['visibility']['priority']  = 60;

		return $settings;
	}

	/**
	 * Normalize country codes without applying defaults to submitted values.
	 *
	 * @param array $settings Candidate settings.
	 *
	 * @return array Normalized settings.
	 */
	public function normalize_settings( array $settings ): array {
		$settings = parent::normalize_settings( $settings );

		foreach ( $settings['inputs'] ?? [] as $index => $input ) {
			if ( 'country' === ( $input['key'] ?? null ) && is_string( $input['default'] ?? null ) ) {
				$settings['inputs'][ $index ]['default'] = strtolower( $input['default'] );
			}
		}

		return $settings;
	}

	/**
	 * Check fixed order and country-default membership after common settings.
	 *
	 * @param array $settings Prepared settings.
	 *
	 * @return true|\WP_Error Settings outcome.
	 */
	public function validate_settings( array $settings ) {
		$result = parent::validate_settings( $settings );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		if ( array_column( $settings['inputs'], 'key' ) !== array_column( self::input_defaults(), 'key' ) ) {
			return $this->invalid_settings();
		}

		$countries = $this->get_countries( [ 'surface' => 'settings_validation' ] );
		$allowed   = $settings['allowed_countries'];
		$default   = $settings['inputs'][5]['default'];

		if ( array_diff( $allowed, array_keys( $countries ) ) || ( '' !== $default && ( ! isset( $countries[ $default ] ) || ( $allowed && ! in_array( $default, $allowed, true ) ) ) ) ) {
			return new \WP_Error( 'logical_forms_address_country_settings', __( 'Choose an available country default included in Allowed countries.', 'logical-forms' ), [ 'fields' => [ 'inputs' => __( 'Check the Country default and allowed countries.', 'logical-forms' ) ] ] );
		}

		return true;
	}

	/**
	 * Supply translated country labels keyed by stable lowercase codes.
	 *
	 * @param array $context Calling surface and form when available.
	 *
	 * @return array Country catalog before per-field restrictions.
	 */
	public function get_countries( array $context = [] ): array {
		$context += [ 'field_id' => $this->id ];
		return apply_filters( 'logical_forms_address_countries', Countries::all(), $this->to_array(), $context );
	}

	/**
	 * Restrict the effective catalog for new selections.
	 *
	 * @param array $context Render or processing context.
	 *
	 * @return array Allowed country choices.
	 */
	public function get_country_choices( array $context = [] ): array {
		$countries = $this->get_countries( $context );
		$allowed   = $this->get_setting( 'allowed_countries', [] );
		return $allowed ? array_intersect_key( $countries, array_flip( $allowed ) ) : $countries;
	}

	/**
	 * Keep country codes independent of label language and input casing.
	 *
	 * @param string $value Submitted text.
	 * @param string $key Input key.
	 *
	 * @return string Canonical text or country code.
	 */
	protected function normalize_input( string $value, string $key ): string {
		$value = parent::normalize_input( $value, $key );
		return 'country' === $key ? strtolower( $value ) : $value;
	}

	/**
	 * Expose Country's stable codes rather than treating it as free text.
	 *
	 * @return array Enabled condition sources and country choices.
	 */
	public function get_condition_inputs(): array {
		$inputs = parent::get_condition_inputs();

		if ( isset( $inputs['country'] ) ) {
			$inputs['country']['type']    = 'choice';
			$inputs['country']['choices'] = [];

			foreach ( $this->get_country_choices( [ 'surface' => 'conditions' ] ) as $code => $label ) {
				$inputs['country']['choices'][] = [
					'label' => $label,
					'value' => $code,
				];
			}
		}

		return $inputs;
	}

	/**
	 * Validate nonblank country membership, without postal deliverability checks.
	 *
	 * @param mixed $value Canonical Address map.
	 * @param array $form Current form.
	 *
	 * @return true|\WP_Error Content outcome.
	 */
	public function validate( $value, array $form ) {
		$result = parent::validate( $value, $form );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$context   = [
			'form'    => $form,
			'surface' => 'validation',
		];
		$countries = $this->get_country_choices( $context );

		if ( '' !== $value['country'] && ! isset( $countries[ $value['country'] ] ) ) {
			return new \WP_Error(
				'logical_forms_address_country',
				__( 'Choose an allowed country.', 'logical-forms' ),
				[
					'inputs' => [
						'country' => [
							'code'    => 'logical_forms_address_country',
							'message' => __( 'Choose an allowed country.', 'logical-forms' ),
						],
					],
				]
			);
		}

		return true;
	}

	/**
	 * Format a readable whole address without changing the saved map.
	 *
	 * @param mixed  $value Saved Address map.
	 * @param string $context Formatting destination.
	 *
	 * @return string Plain text or escaped HTML.
	 */
	public function format_value( $value, string $context = 'text' ): string {
		$parts     = [];
		$countries = $this->get_countries( [ 'surface' => 'display' ] );

		foreach ( $this->get_inputs() as $key => $input ) {
			$part = $this->format_input_value( $value, $key );

			if ( '' !== $part ) {
				$parts[] = 'country' === $key ? ( $countries[ $part ] ?? $part ) : $part;
			}
		}

		$text = apply_filters( 'logical_forms_address_format', implode( "\n", $parts ), $value, $this->to_array(), [ 'surface' => $context ] );
		return 'html' === $context ? nl2br( esc_html( $text ) ) : $text;
	}

	/**
	 * Render fixed rows; a lone enabled member fills its pair's row.
	 *
	 * @param mixed $value Display Address map.
	 * @param array $attributes Shared parent attributes.
	 * @param array $context Render context.
	 *
	 * @return string Escaped compound markup.
	 */
	public function render_input( $value, array $attributes, array $context = [] ): string {
		$rows    = [ [ 'line1' ], [ 'line2' ], [ 'city', 'state' ], [ 'postal_code', 'country' ] ];
		$inputs  = $this->render_inputs( $context );
		$catalog = 'builder_preview' === ( $context['surface'] ?? '' ) ? ' data-address-countries="' . esc_attr( wp_json_encode( $this->get_countries( $context ) ) ) . '"' : '';
		$html    = '<div class="logical-forms-address-inputs"' . $catalog . '>';

		foreach ( $rows as $row ) {
			$html .= '<div class="logical-forms-address-row">';

			foreach ( $row as $key ) {
				if ( $inputs[ $key ]['enabled'] ) {
					$html .= $this->render_address_input( $key, $inputs[ $key ], $value[ $key ] ?? '', $attributes, $context );
				}
			}

			$html .= '</div>';
		}

		return $html . '</div>';
	}

	/**
	 * Render one text input or native Country select within its fixed row.
	 *
	 * @param string $key Stable part key.
	 * @param array  $input Part settings.
	 * @param string $value Display value.
	 * @param array  $attributes Parent attributes.
	 * @param array  $context Render context.
	 *
	 * @return string Escaped input markup.
	 */
	protected function render_address_input( string $key, array $input, string $value, array $attributes, array $context ): string {
		$autocomplete = [
			'line1'       => 'address-line1',
			'line2'       => 'address-line2',
			'city'        => 'address-level2',
			'state'       => 'address-level1',
			'postal_code' => 'postal-code',
			'country'     => 'country',
		];
		$id           = $attributes['id'] . '-' . $key;
		$error        = $context['input_errors'][ $key ]['message'] ?? '';
		$described    = trim( ( $attributes['aria-describedby'] ?? '' ) . ( '' !== $input['description'] ? ' ' . $id . '-description' : '' ) . ( '' !== $error ? ' ' . $id . '-error' : '' ) );
		$identity     = [
			'type'               => 'country' === $key ? null : 'text',
			'id'                 => $id,
			'name'               => $attributes['name'] . '[' . $key . ']',
			'value'              => 'country' === $key ? null : $value,
			'placeholder'        => 'country' === $key ? null : $input['placeholder'],
			'autocomplete'       => $autocomplete[ $key ],
			'required'           => $input['required'],
			'aria-invalid'       => '' !== $error ? 'true' : null,
			'aria-describedby'   => '' !== $described ? $described : null,
			'data-address-input' => $key,
		];
		$owned        = $this->input_attributes( $attributes, $identity, $key, $context );
		$html         = '';

		if ( 'country' === $key ) {
			$owned['data-choice-enhanced']   = $this->get_setting( 'enhanced_country' ) ? 'true' : null;
			$owned['data-choice-search']     = __( 'Search countries…', 'logical-forms' );
			$owned['data-choice-no-results'] = __( 'No countries match your search.', 'logical-forms' );
			$html                           .= '<select' . $this->attributes( $owned ) . '><option value="">' . esc_html( $input['placeholder'] ) . '</option>';

			foreach ( $this->get_country_choices( $context ) as $code => $label ) {
				$html .= '<option value="' . esc_attr( $code ) . '"' . selected( $value, $code, false ) . '>' . esc_html( $label ) . '</option>';
			}

			$html .= '</select>';
		} else {
			$html .= '<input' . $this->attributes( $owned ) . '>';
		}

		return '<div class="logical-forms-address-input" data-address-part="' . esc_attr( $key ) . '">' . $this->input_content( $id, $input, $html, $error, $context ) . '</div>';
	}
}
