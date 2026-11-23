<?php
/**
 * One explicit agreement checkbox with a stable acceptance value.
 *
 * @package LogicalForms\Fields
 */

namespace LogicalForms\Fields;

use LogicalForms\Fields\Support\HtmlText;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Keep acceptance independent of editable agreement wording and never precheck it.
 */
class Consent extends Field {

	/**
	 * Acceptance and the wording presented with it belong to one entry value.
	 *
	 * @var string
	 */
	protected string $value_type = 'object';

	/**
	 * Stable registered type.
	 *
	 * @var string
	 */
	protected string $type = 'consent';

	/**
	 * Builder order within its palette category.
	 *
	 * @var int
	 */
	protected int $priority = 110;

	/**
	 * Shared palette artwork.
	 *
	 * @var string
	 */
	protected string $icon = 'logical-forms-icon-check';

	/**
	 * Return the translated palette title.
	 *
	 * @return string Type title.
	 */
	public function get_title(): string {
		return __( 'Consent', 'logical-forms' );
	}

	/**
	 * Capture independent agreements in repeating rows through the normal pipeline.
	 *
	 * @return bool Whether this field can repeat.
	 */
	public function supports_repeater(): bool {
		return true;
	}

	/**
	 * Declare agreement text with no initial acceptance or visibility control.
	 *
	 * @return array Native setting declarations.
	 */
	public function get_settings_fields(): array {
		$settings = $this->common_settings( $this->get_title() );
		unset( $settings['visibility'] );
		$settings['required']['default']             = true;
		$settings['description_position']['default'] = 'below';
		$settings['help']['type']                    = 'editor';
		$settings['help']['sanitize']                = false;
		$settings['help']['max_bytes']               = 65536;
		$settings['help']['tooltip']                 = __( 'Optional agreement details, shown in a separate block. Links and basic formatting are supported; shortcodes do not run.', 'logical-forms' );
		$settings['help']['attributes']              = [
			'data-builder-editor' => 'true',
			'data-editor-code'    => __( 'Code', 'logical-forms' ),
			'data-editor-media'   => 'false',
		];
		$settings['agreement']                       = $this->text_setting(
			[
				'label'    => __( 'Checkbox label', 'logical-forms' ),
				'default'  => __( 'I agree to the terms and privacy policy.', 'logical-forms' ),
				'sanitize' => false,
				'tooltip'  => __( 'Basic links and emphasis are supported. The checkbox is never selected by default.', 'logical-forms' ),
				'rules'    => [
					'required'   => true,
					'max_length' => 16000,
				],
			]
		);
		// Keep the short acceptance text adjacent to its longer description.
		$ordered = [];
		$order   = [ 'label', 'agreement', 'help', 'required' ];

		foreach ( $order as $key ) {
			$ordered[ $key ] = $settings[ $key ];
		}

		$settings = $ordered + $settings;
		return $settings;
	}

	/**
	 * Allow inline agreement formatting without arbitrary application markup.
	 *
	 * @return array WordPress KSES policy shared with the local preview.
	 */
	public function agreement_html(): array {
		return [
			'a'      => [
				'href'  => true,
				'title' => true,
				'rel'   => true,
			],
			'strong' => [],
			'em'     => [],
			'br'     => [],
		];
	}

	/**
	 * Keep longer agreement text passive, with the formatting offered by the editor.
	 *
	 * @return array WordPress KSES policy, also used by local previews.
	 */
	public function description_html(): array {
		return $this->agreement_html() + [
			'p'          => [],
			'ul'         => [],
			'ol'         => [],
			'li'         => [],
			'blockquote' => [],
			'h3'         => [],
			'h4'         => [],
		];
	}

	/**
	 * Sanitize administrator-authored agreement markup before storage.
	 *
	 * @param array $settings Candidate settings.
	 *
	 * @return array Settings with safe inline agreement HTML.
	 */
	public function normalize_settings( array $settings ): array {
		if ( is_string( $settings['agreement'] ?? null ) ) {
			$settings['agreement'] = wp_kses( $settings['agreement'], $this->agreement_html() );
		}

		if ( is_string( $settings['help'] ?? null ) ) {
			$settings['help'] = wp_kses( wpautop( $settings['help'] ), $this->description_html() );
		}

		return $settings;
	}

	/**
	 * Reject empty agreement text even when it contains formatting tags.
	 *
	 * @param array $settings Prepared settings.
	 *
	 * @return true|\WP_Error Configuration result.
	 */
	public function validate_settings( array $settings ) {
		return '' !== trim( wp_strip_all_tags( $settings['agreement'] ) ) ? true : new \WP_Error( 'logical_forms_consent_agreement', __( 'Enter the agreement text.', 'logical-forms' ) );
	}

	/**
	 * Accept only the checkbox's stable value or the ordinary absent value.
	 *
	 * @param mixed $raw Unslashed visitor/API candidate.
	 *
	 * @return string|array|\WP_Error Native token, saved snapshot or a value error.
	 */
	public function normalize_value( $raw ) {
		if ( '' === $raw || '1' === $raw || $this->valid_snapshot( $raw ) ) {
			return $raw;
		}

		return new \WP_Error( 'logical_forms_consent_value', __( 'Select the agreement checkbox.', 'logical-forms' ) );
	}

	/**
	 * Accept the native checkbox token and canonical values supplied by entry APIs.
	 *
	 * @param mixed $value Submitted token or saved value.
	 *
	 * @return bool Whether this provider can normalize the candidate.
	 */
	public function accepts_input( $value ): bool {
		return is_string( $value ) || $this->valid_snapshot( $value );
	}

	/**
	 * Limit stored values to complete snapshots, including explicit unknown history.
	 *
	 * @param mixed $value Normalized candidate.
	 *
	 * @return bool Whether the canonical value can be stored.
	 */
	public function accepts_value( $value ): bool {
		return $this->valid_snapshot( $value );
	}

	/**
	 * Attach server-owned wording once; never replace a saved entry's snapshot.
	 *
	 * @param mixed $value Normalized token or saved value from the protected API.
	 * @param array $form Current form configuration.
	 * @param array $context Submission/API context, including repeating row identity.
	 *
	 * @return array|\WP_Error Processed field with its acceptance projection.
	 */
	public function process_normalized( $value, array $form = [], array $context = [] ) {
		if ( ! empty( $context['submission'] ) && is_array( $value ) ) {
			return new \WP_Error( 'logical_forms_consent_value', __( 'Select the agreement checkbox.', 'logical-forms' ) );
		}

		if ( is_string( $value ) ) {
			if ( '' !== $value && '1' !== $value ) {
				return new \WP_Error( 'logical_forms_consent_value', __( 'Select the agreement checkbox.', 'logical-forms' ) );
			}

			$value = [
				'accepted'       => '1' === $value,
				'label'          => $this->label,
				'checkbox_label' => $this->get_setting( 'agreement' ),
				'description'    => $this->get_setting( 'help' ),
			];
		}

		return parent::process_normalized( $value, $form, $context );
	}

	/**
	 * Check the saved shape independently of later form settings.
	 *
	 * Null wording denotes old development entries whose historical text is unknown.
	 *
	 * @param mixed $value Candidate saved value.
	 *
	 * @return bool Whether acceptance and wording have the canonical shape.
	 */
	private function valid_snapshot( $value ): bool {
		$keys = [ 'accepted', 'label', 'checkbox_label', 'description' ];

		if ( ! is_array( $value ) || count( $value ) !== 4 || array_diff( array_keys( $value ), $keys ) || ! is_bool( $value['accepted'] ?? null ) ) {
			return false;
		}

		$wording = [ $value['label'], $value['checkbox_label'], $value['description'] ];
		return [ null, null, null ] === $wording || ( is_string( $wording[0] ) && is_string( $wording[1] ) && is_string( $wording[2] ) && Values::valid( $value ) );
	}

	/**
	 * Keep an unchecked agreement empty even though its snapshot contains text.
	 *
	 * @param mixed $value Native token or saved snapshot.
	 *
	 * @return bool Whether no acceptance was supplied.
	 */
	public function is_empty( $value ): bool {
		return '1' !== $this->get_condition_value( $value );
	}

	/**
	 * Compare acceptance only, independently of recorded wording.
	 *
	 * @param mixed  $value Native token or saved snapshot.
	 * @param string $input Unused named input; wording is not a condition source.
	 *
	 * @return string Stable accepted/unchecked token.
	 */
	public function get_condition_value( $value, string $input = '' ) {
		return ( '1' === $value || ( is_array( $value ) && true === ( $value['accepted'] ?? false ) ) ) ? '1' : '';
	}

	/**
	 * Index acceptance without adding policy text to answer searches.
	 *
	 * @param mixed $value Saved Consent value.
	 *
	 * @return array Existing text-index descriptor.
	 */
	public function get_query_values( $value ) {
		return parent::get_query_values( $this->get_condition_value( $value ) );
	}

	/**
	 * A fieldset separates the field title from the checkbox's agreement label.
	 *
	 * @return bool Whether to use a legend.
	 */
	public function is_group(): bool {
		return true;
	}

	/**
	 * Offer acceptance as a choice source; unchecked is represented by is empty.
	 *
	 * @return array Conditional source metadata.
	 */
	public function get_condition_inputs(): array {
		return [
			'' => [
				'label'         => $this->label,
				'type'          => 'choice',
				'normalization' => 'none',
				'choices'       => [
					[
						'label' => __( 'Accepted', 'logical-forms' ),
						'value' => '1',
					],
				],
			],
		];
	}

	/**
	 * Render a native, initially unchecked checkbox that also works without JS.
	 *
	 * @param mixed $value Current acceptance value.
	 * @param array $attributes Owned native attributes.
	 * @param array $context Rendering context.
	 *
	 * @return string Checkbox with sanitized agreement text.
	 */
	public function render_input( $value, array $attributes, array $context = [] ): string {
		$attributes['id']     .= '-accept';
		$attributes['type']    = 'checkbox';
		$attributes['value']   = '1';
		$attributes['checked'] = ! $this->is_empty( $value );
		return '<label class="logical-forms-consent-choice" for="' . esc_attr( $attributes['id'] ) . '"><input' . $this->attributes( $attributes ) . '><span data-consent-agreement data-content-tags="' . esc_attr( wp_json_encode( $this->agreement_html() ) ) . '">' . wp_kses( $this->get_setting( 'agreement' ), $this->agreement_html() ) . '</span></label>';
	}

	/**
	 * Render the existing Description as a separate, accessible agreement block.
	 *
	 * @param string $id Field's native ID prefix.
	 * @param bool   $bindings Whether to retain local builder bindings.
	 *
	 * @return string Passive agreement HTML, empty when no details were configured.
	 */
	protected function render_description( string $id, bool $bindings ): string {
		return '<div class="logical-forms-field-description logical-forms-consent-description"' . ( $bindings ? ' data-preview-description data-consent-description data-content-tags="' . esc_attr( wp_json_encode( $this->description_html() ) ) . '"' : '' ) . ' id="' . esc_attr( $id . '-description' ) . '">' . wp_kses( $this->get_setting( 'help', '' ), $this->description_html() ) . '</div>';
	}

	/**
	 * Display an acceptance status rather than the internal checkbox token.
	 *
	 * @param mixed  $value Stored Consent snapshot.
	 * @param string $context Caller-owned output context.
	 *
	 * @return string Localized status, escaped for HTML callers.
	 */
	public function format_value( $value, string $context = 'text' ): string {
		$text  = $this->is_empty( $value ) ? __( 'Not accepted', 'logical-forms' ) : __( 'Accepted', 'logical-forms' );
		$label = is_array( $value ) ? ( $value['checkbox_label'] ?? '' ) : '';
		$text .= '' !== $label ? ' — ' . html_entity_decode( wp_strip_all_tags( $label ), ENT_QUOTES, 'UTF-8' ) : '';
		return 'html' === $context ? esc_html( $text ) : $text;
	}

	/**
	 * Show recorded wording in entry details without consulting today's settings.
	 *
	 * @param mixed  $value Canonical saved value.
	 * @param string $heading Visible entry field heading, if present.
	 *
	 * @return string Safe compact status plus the original agreement details.
	 */
	public function format_entry_value( $value, string $heading = '' ): string {
		$html = $this->format_value( $value, 'html' );

		if ( ! is_array( $value ) ) {
			return $html;
		}

		if ( null === $value['checkbox_label'] ) {
			return $html . '<div class="logical-forms-entry-muted">' . esc_html__( 'Historical agreement wording is unavailable.', 'logical-forms' ) . '</div>';
		}

		if ( '' !== $value['label'] && $heading !== $value['label'] ) {
			$html .= '<div class="logical-forms-entry-consent-label">' . esc_html( $value['label'] ) . '</div>';
		}

		if ( '' !== $value['description'] ) {
			$html .= '<div class="logical-forms-entry-consent-description">' . wp_kses( $value['description'], $this->description_html() ) . '</div>';
		}

		return $html;
	}

	/**
	 * Declare independent acceptance and historical agreement columns.
	 *
	 * @return array Snapshot member labels.
	 */
	public function get_export_columns(): array {
		return [
			'accepted'       => __( 'Accepted', 'logical-forms' ),
			'label'          => __( 'Recorded label', 'logical-forms' ),
			'checkbox_label' => __( 'Recorded checkbox label', 'logical-forms' ),
			'description'    => __( 'Recorded agreement', 'logical-forms' ),
		];
	}

	/**
	 * Export recorded wording, never the current agreement configuration.
	 *
	 * @param mixed  $value Saved snapshot.
	 * @param string $column Selected snapshot member.
	 *
	 * @return string Acceptance or plain historical wording.
	 */
	public function get_export_value( $value, string $column = '' ): string {
		if ( 'accepted' === $column ) {
			return $this->is_empty( $value ) ? '0' : '1';
		}

		return is_array( $value ) && null !== ( $value[ $column ] ?? null ) ? HtmlText::plain_text( $value[ $column ] ) : __( 'Historical agreement wording is unavailable.', 'logical-forms' );
	}

	/**
	 * Expose agreement description to merge tags without extra browser inputs.
	 *
	 * @return array Named description metadata.
	 */
	public function get_inputs(): array {
		return [
			'description' => [
				'label'   => __( 'Agreement description', 'logical-forms' ),
				'enabled' => true,
			],
		];
	}

	/**
	 * Resolve explicit agreement-description tags from the saved snapshot.
	 *
	 * @param mixed  $value Saved Consent value.
	 * @param string $input Requested named component.
	 * @param string $context Output destination.
	 *
	 * @return string Plain description or escaped HTML text.
	 */
	public function format_input_value( $value, string $input, string $context = 'text' ): string {
		$text = 'description' === $input && is_array( $value ) ? HtmlText::plain_text( $value['description'] ?? '' ) : '';
		return 'html' === $context ? esc_html( $text ) : $text;
	}
}
