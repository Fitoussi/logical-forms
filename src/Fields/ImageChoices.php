<?php
/**
 * Image cards with shared choices, defaults and selection validation.
 *
 * @package LogicalForms\Fields
 */

namespace LogicalForms\Fields;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Keep a stable selection-list contract for both radio and checkbox cards.
 */
class ImageChoices extends Choice {

	/**
	 * Keep single-mode initial selections representable by one native radio.
	 *
	 * @param mixed $raw Initial saved choice values.
	 *
	 * @return array|\WP_Error Canonical selection list or cardinality failure.
	 */
	public function normalize_prefill_value( $raw ) {
		$value = parent::normalize_prefill_value( $raw );

		if ( ! is_wp_error( $value ) && 'single' === $this->get_setting( 'selection_mode' ) && count( $value ) > 1 ) {
			return new \WP_Error( 'logical_forms_prefill_choice', __( 'Choose at most one initial option for single selection.', 'logical-forms' ) );
		}

		return $value;
	}

	/**
	 * Stable provider identity.
	 *
	 * @var string
	 */
	protected string $type = 'image_choices';

	/**
	 * Shared image icon.
	 *
	 * @var string
	 */
	protected string $icon = 'logical-forms-icon-image';

	/**
	 * Single mode stores zero or one selected value in the same list shape.
	 *
	 * @var string
	 */
	protected string $value_type = 'string_list';

	/**
	 * Supply the palette title.
	 *
	 * @return string Translated title.
	 */
	public function get_title(): string {
		return __( 'Image choices', 'logical-forms' );
	}

	/**
	 * Use the shared list processing and indexing contract in both modes.
	 *
	 * @return bool Whether values use a selection list.
	 */
	public function allows_multiple(): bool {
		return true;
	}

	/**
	 * Request a fieldset and legend for the native card controls.
	 *
	 * @return bool Whether controls have a shared label.
	 */
	public function is_group(): bool {
		return true;
	}

	/**
	 * Declare image-specific presentation beside shared choice settings.
	 *
	 * @return array Setting declarations.
	 */
	public function get_settings_fields(): array {
		$settings         = parent::get_settings_fields();
		$choices_setting  = $settings['choices'];
		$defaults_setting = $settings['defaults'];
		unset( $settings['choices'], $settings['defaults'] );
		$settings['selection_mode']                              = $this->select_setting(
			[
				'label'   => __( 'Selection', 'logical-forms' ),
				'default' => 'single',
				'options' => [
					'single'   => __( 'Select one', 'logical-forms' ),
					'multiple' => __( 'Select multiple', 'logical-forms' ),
				],
			]
		);
		$settings['choices']                                     = $choices_setting;
		$settings['defaults']                                    = $defaults_setting;
		$settings['choices']['attributes']['data-choice-images'] = 'true';
		$settings['show_clear_selection']                        = $this->checkbox_setting(
			[
				'label'   => __( 'Show clear selection', 'logical-forms' ),
				'tooltip' => __( 'Offer a Clear selection button when this optional single-selection field has a selected choice. Required fields do not show it.', 'logical-forms' ),
			]
		);
		$settings['show_labels']                                 = $this->checkbox_setting(
			[
				'label'   => __( 'Show choice labels', 'logical-forms' ),
				'default' => true,
				'group'   => 'appearance',
				'tooltip' => __( 'Labels remain available to assistive technology when visually hidden. Choices without an image keep a visible label.', 'logical-forms' ),
			]
		);
		$settings['image_size']                                  = $this->select_setting(
			[
				'label'   => __( 'Card size', 'logical-forms' ),
				'default' => 'medium',
				'group'   => 'appearance',
				'options' => [
					'small'  => __( 'Small', 'logical-forms' ),
					'medium' => __( 'Medium', 'logical-forms' ),
					'large'  => __( 'Large', 'logical-forms' ),
				],
			]
		);
		return $settings;
	}

	/**
	 * Validate selection mode, defaults and configured attachment references.
	 *
	 * @param array $settings Prepared settings.
	 *
	 * @return true|\WP_Error Configuration result.
	 */
	public function validate_settings( array $settings ) {
		if ( 'single' === $settings['selection_mode'] && count( $settings['defaults'] ) > 1 ) {
			return new \WP_Error( 'logical_forms_choice_defaults', __( 'Choose at most one default for single selection.', 'logical-forms' ) );
		}

		foreach ( $settings['choices'] as $choice ) {
			$image_id = $choice['image_id'] ?? 0;

			if ( $image_id && get_post( $image_id ) && ! wp_attachment_is_image( $image_id ) ) {
				return new \WP_Error( 'logical_forms_choice_image', __( 'Choose an image from the Media Library.', 'logical-forms' ) );
			}
		}

		return parent::validate_settings( $this->selection_settings( $settings ) );
	}

	/**
	 * Ignore dormant multiple-selection bounds while single selection is active.
	 *
	 * @param array $settings Configured settings.
	 *
	 * @return array Effective selection bounds.
	 */
	protected function selection_settings( array $settings ): array {
		if ( 'single' === $settings['selection_mode'] ) {
			$settings['min_selections'] = '';
			$settings['max_selections'] = '1';
		}

		return $settings;
	}

	/**
	 * Apply effective bounds through shared membership and cardinality validation.
	 *
	 * @param array $value Canonical selected values.
	 * @param array $settings Current settings.
	 *
	 * @return true|\WP_Error Selection outcome.
	 */
	protected function validate_selection_limits( array $value, array $settings ) {
		if ( 'single' === $settings['selection_mode'] && count( Values::selection( $value ) ) > 1 ) {
			return new \WP_Error( 'logical_forms_max_selections', __( 'Select only one option.', 'logical-forms' ) );
		}

		return parent::validate_selection_limits( $value, $this->selection_settings( $settings ) );
	}

	/**
	 * Publish the same effective bound to browser validation.
	 *
	 * @return array Browser constraints.
	 */
	public function get_validation_options(): array {
		$options = parent::get_validation_options();

		if ( 'single' === $this->get_setting( 'selection_mode' ) ) {
			$options['min_selections']         = '';
			$options['max_selections']         = '1';
			$options['max_selections_message'] = __( 'Select only one option.', 'logical-forms' );
		}

		return $options;
	}

	/**
	 * Use card classes without inline layout styles.
	 *
	 * @return array Control container classes.
	 */
	public function control_classes(): array {
		$classes = [ 'logical-forms-image-choices', 'logical-forms-image-cards-' . $this->get_setting( 'image_size' ) ];

		if ( ! $this->get_setting( 'show_labels' ) ) {
			$classes[] = 'logical-forms-image-labels-hidden';
		}

		return $classes;
	}

	/**
	 * Render WordPress responsive images beside native named selection controls.
	 *
	 * @param mixed $value Selected values.
	 * @param array $attributes Owned input attributes.
	 * @param array $context Rendering surface.
	 *
	 * @return string Escaped card markup.
	 */
	public function render_input( $value, array $attributes, array $context = [] ): string {
		$html = '';

		foreach ( $this->get_render_choices( $context ) as $index => $choice ) {
			$input            = $attributes;
			$input['id']     .= '-choice-' . $index;
			$input['name']   .= '[]';
			$input['type']    = 'single' === $this->get_setting( 'selection_mode' ) ? 'radio' : 'checkbox';
			$input['value']   = $choice['value'];
			$input['checked'] = in_array( $choice['value'], $value, true );
			unset( $input['required'] );
			$input            = $this->choice_attributes( $input, $choice, $context );
			$image_id         = $choice['image_id'] ?? 0;
			$image_attributes = [
				'class'                => 'logical-forms-choice-image',
				'alt'                  => '',
				'data-choice-image-id' => $image_id,
			];
			/**
			 * Filter image presentation; native choice identity remains unchanged.
			 *
			 * @param array $image_attributes Image attributes escaped by WordPress.
			 * @param array $choice Current choice.
			 * @param ImageChoices $field Configured field.
			 * @param array $context Rendering surface.
			 */
			$image_attributes = apply_filters( 'logical_forms_image_choice_attributes', $image_attributes, $choice, $this, $context );
			$image            = $image_id && wp_attachment_is_image( $image_id ) ? wp_get_attachment_image( $image_id, 'medium', false, $image_attributes ) : '';
			$classes          = 'logical-forms-image-choice' . ( $image ? ' has-image' : '' );
			$html            .= '<label class="' . esc_attr( $classes ) . '" for="' . esc_attr( $input['id'] ) . '"><input' . $this->attributes( $input ) . '>' . $image . '<span class="logical-forms-image-choice-label">' . esc_html( $choice['label'] ) . '</span></label>';
		}

		if ( 'single' === $this->get_setting( 'selection_mode' ) && $this->get_setting( 'show_clear_selection', false ) && ! $this->get_setting( 'required' ) ) {
			$html .= '<button type="button" class="logical-forms-clear-choice" data-clear-choice' . ( ! empty( $attributes['disabled'] ) ? ' disabled' : ' hidden' ) . '>' . esc_html__( 'Clear selection', 'logical-forms' ) . '</button>';
		}

		return $html . $this->render_choices_summary( $context );
	}
}
