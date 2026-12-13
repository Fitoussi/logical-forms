<?php
/**
 * Administrator-authored presentation content without a submitted value.
 *
 * @package LogicalForms\Fields
 */

namespace LogicalForms\Fields;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Share WordPress's editor and presentation HTML policy without running form inputs.
 */
class Content extends Field {

	/**
	 * Stable registered type.
	 *
	 * @var string
	 */
	protected string $type = 'content';

	/**
	 * Builder order within its palette category.
	 *
	 * @var int
	 */
	protected int $priority = 20;

	/**
	 * Presentation fields never collect an entry value.
	 *
	 * @var bool
	 */
	protected bool $display_only = true;

	/**
	 * Builder palette group.
	 *
	 * @var string
	 */
	protected string $category = 'layout';

	/**
	 * Shared field icon.
	 *
	 * @var string
	 */
	protected string $icon = 'logical-forms-icon-paragraph';

	/**
	 * Return the translated palette name.
	 *
	 * @return string Field title.
	 */
	public function get_title(): string {
		return __( 'Content', 'logical-forms' );
	}

	/**
	 * Declare only the settings relevant to authored display content.
	 *
	 * @return array Native setting declarations.
	 */
	public function get_settings_fields(): array {
		return [
			'label'     => $this->label_setting( $this->get_title() ),
			'content'   => $this->textarea_setting(
				[
					'type'       => 'editor',
					'label'      => __( 'Content', 'logical-forms' ),
					'attributes' => [
						'data-builder-editor' => 'true',
						'data-editor-code'    => __( 'Code', 'logical-forms' ),
					],
				]
			),
			'css_class' => $this->text_setting(
				[
					'label'   => __( 'CSS classes', 'logical-forms' ),
					'group'   => 'appearance',
					'tooltip' => __( 'Classes for the content wrapper, separated by spaces.', 'logical-forms' ),
				]
			),
		];
	}

	/**
	 * Resolve extensible presentation HTML, excluding executable and form markup.
	 *
	 * @param array $context Rendering or settings context.
	 *
	 * @return array WordPress-compatible HTML policy.
	 */
	public function allowed_html( array $context = [] ): array {
		$tags     = apply_filters( 'logical_forms_content_allowed_html', wp_kses_allowed_html( 'post' ), $this, $context );
		$excluded = [
			'form',
			'input',
			'button',
			'select',
			'option',
			'optgroup',
			'textarea',
			'fieldset',
			'legend',
			'iframe',
			'script',
			'style',
			'object',
			'embed',
		];

		foreach ( $excluded as $tag ) {
			unset( $tags[ $tag ] );
		}

		return $tags;
	}

	/**
	 * Filter configured HTML before storage, retaining unknown literal tokens.
	 *
	 * @param array $settings Candidate settings.
	 *
	 * @return array Sanitized settings; shape validation remains in the shared schema.
	 */
	public function normalize_settings( array $settings ): array {
		if ( is_string( $settings['content'] ?? null ) ) {
			$settings['content'] = wp_kses( $settings['content'], $this->allowed_html( [ 'surface' => 'settings' ] ) );
		}

		return $settings;
	}

	/**
	 * Bound authored content using the same byte convention as message editors.
	 *
	 * @param array $settings Prepared native settings.
	 *
	 * @return true|\WP_Error Settings validation result.
	 */
	public function validate_settings( array $settings ) {
		return strlen( $settings['content'] ) <= 65536 ? true : new \WP_Error( 'logical_forms_content_size', __( 'Content must be no larger than 64 KiB.', 'logical-forms' ) );
	}

	/**
	 * Reject attempts to treat configured display content as an entry value.
	 *
	 * @param mixed $raw Unused candidate.
	 *
	 * @return \WP_Error Display-only failure.
	 */
	public function normalize_value( $raw ) {
		return new \WP_Error( 'logical_forms_display_only', __( 'This field does not store a value.', 'logical-forms' ) );
	}

	/**
	 * Display-only content has no entry value to inspect.
	 *
	 * @param mixed $value Unused entry candidate.
	 *
	 * @return bool Always empty as an entry value.
	 */
	public function is_empty( $value ): bool {
		return true;
	}

	/**
	 * Process a caption with WordPress's caption renderer, without other shortcodes.
	 *
	 * @param array $parts WordPress shortcode-regex match.
	 *
	 * @return string Caption output or escaped shortcode literal.
	 */
	public function render_caption( array $parts ): string {
		if ( '[' === $parts[1] && ']' === $parts[6] ) {
			return substr( $parts[0], 1, -1 );
		}

		$attributes = shortcode_parse_atts( $parts[3] );
		return img_caption_shortcode( is_array( $attributes ) ? $attributes : [], $parts[5] ?? '' );
	}

	/**
	 * Render restricted content; shortcode execution is an explicit frontend opt-in.
	 *
	 * @param mixed $value Unused visitor value.
	 * @param array $attributes Unused input attributes.
	 * @param array $context Rendering context.
	 *
	 * @return string Presentation HTML.
	 */
	public function render_input( $value, array $attributes, array $context = [] ): string {
		$content = $this->get_setting( 'content', '' );
		$builder = 'builder_preview' === ( $context['surface'] ?? '' );

		if ( ! $builder && apply_filters( 'logical_forms_content_shortcodes', false, $this, $context ) ) {
			$content = do_shortcode( $content );
		} else {
			$content = preg_replace_callback( '/' . get_shortcode_regex( [ 'caption' ] ) . '/s', [ $this, 'render_caption' ], $content );
		}

		$content = wp_kses( wpautop( $content ), $this->allowed_html( $context ) );

		if ( ! $builder ) {
			return $content;
		}

		$empty = __( 'Add text, links or images.', 'logical-forms' );
		return '<div data-preview-content data-content-tags="' . esc_attr( wp_json_encode( $this->allowed_html( $context ) ) ) . '" data-content-empty="' . esc_attr( $empty ) . '">' . ( '' === trim( $content ) ? esc_html( $empty ) : $content ) . '</div>';
	}
}
