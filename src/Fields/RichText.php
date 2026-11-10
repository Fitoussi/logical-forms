<?php
/**
 * Visitor-authored formatted text with a scalar HTML value.
 *
 * @package LogicalForms\Fields
 */

namespace LogicalForms\Fields;

use LogicalForms\Messages;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reuse Paragraph settings while owning HTML sanitation and readable text.
 */
class RichText extends Paragraph {

	/**
	 * Stable field type.
	 *
	 * @var string
	 */
	protected string $type = 'rich_text';

	/**
	 * Compare readable content instead of markup.
	 *
	 * @var string
	 */
	protected string $condition_normalization = 'rich_text';

	/**
	 * Advanced palette placement.
	 *
	 * @var string
	 */
	protected string $category = 'advanced';

	/**
	 * Bound HTML independently of the administrator's character limits.
	 *
	 * @var int
	 */
	public const MAX_BYTES = 131072;

	/**
	 * Return the translated field title.
	 *
	 * @return string Palette title.
	 */
	public function get_title(): string {
		return __( 'Rich Text', 'logical-forms' );
	}

	/**
	 * Offer text-oriented controls without plain-input masks or autocomplete.
	 *
	 * @return array Setting declarations.
	 */
	public function get_settings_fields(): array {
		$settings = parent::get_settings_fields();
		unset( $settings['placeholder'], $settings['autocomplete'] );
		$settings['default']['type']       = 'editor';
		$settings['default']['sanitize']   = false;
		$settings['default']['max_bytes']  = self::MAX_BYTES;
		$settings['default']['attributes'] = [
			'data-builder-editor' => 'true',
			'data-editor-code'    => __( 'Code', 'logical-forms' ),
			'data-editor-media'   => 'false',
		];
		$settings['toolbar']               = $this->select_setting(
			[
				'label'   => __( 'Toolbar', 'logical-forms' ),
				'default' => 'basic',
				'group'   => 'appearance',
				'options' => [
					'basic' => __( 'Basic', 'logical-forms' ),
					'full'  => __( 'Full', 'logical-forms' ),
				],
			]
		);
		$settings['show_code']             = $this->checkbox_setting(
			[
				'label'   => __( 'Show Code tab', 'logical-forms' ),
				'group'   => 'appearance',
				'tooltip' => __( 'Allows editing supported HTML. Scripts, media, forms and shortcodes are not executed.', 'logical-forms' ),
			]
		);
		return $settings;
	}

	/**
	 * Expose a passive, filterable text policy; active elements stay excluded.
	 *
	 * @param array $context Current use.
	 *
	 * @return array WordPress KSES policy.
	 */
	public function allowed_html( array $context = [] ): array {
		$tags     = [
			'p'          => [],
			'br'         => [],
			'strong'     => [],
			'em'         => [],
			'b'          => [],
			'i'          => [],
			'u'          => [],
			's'          => [],
			'del'        => [],
			'ul'         => [],
			'ol'         => [],
			'li'         => [],
			'blockquote' => [],
			'h2'         => [],
			'h3'         => [],
			'h4'         => [],
			'h5'         => [],
			'h6'         => [],
			'pre'        => [],
			'code'       => [],
			'hr'         => [],
			'a'          => [
				'href'  => true,
				'title' => true,
				'rel'   => true,
			],
		];
		$filtered = apply_filters( 'logical_forms_rich_text_allowed_html', $tags, $this, $context );
		$tags     = is_array( $filtered ) ? $filtered : $tags;
		$excluded = [ 'script', 'style', 'form', 'input', 'button', 'select', 'option', 'optgroup', 'textarea', 'fieldset', 'legend', 'iframe', 'object', 'embed', 'svg', 'math', 'img', 'video', 'audio', 'source', 'link', 'meta', 'base' ];

		foreach ( $excluded as $tag ) {
			unset( $tags[ $tag ] );
		}

		foreach ( $tags as $tag => $attributes ) {
			if ( ! is_array( $attributes ) ) {
				unset( $tags[ $tag ] );
				continue;
			}

			foreach ( $attributes as $name => $definition ) {
				if ( str_starts_with( strtolower( $name ), 'on' ) || 'id' === $name || 'name' === $name || 'style' === $name ) {
					unset( $tags[ $tag ][ $name ] );
				}
			}
		}

		return $tags;
	}

	/**
	 * Canonicalize visitor/API HTML without executing shortcodes or content filters.
	 *
	 * @param mixed $raw Unslashed candidate.
	 *
	 * @return string|\WP_Error Safe HTML or shape/resource failure.
	 */
	public function normalize_value( $raw ) {
		if ( ! is_string( $raw ) || strlen( $raw ) > self::MAX_BYTES ) {
			return new \WP_Error( 'logical_forms_rich_text_invalid', Messages::get( 'rich_text_invalid', __( 'Enter a text value within the supported editor size.', 'logical-forms' ) ) );
		}

		$raw  = preg_replace( '#<(script|style|iframe|object|embed|form|textarea|button|select)\b[^>]*>.*?</\1\s*>#is', '', $raw );
		$html = wp_kses( force_balance_tags( wpautop( $raw ) ), $this->allowed_html( [ 'surface' => 'value' ] ), [ 'http', 'https', 'mailto' ] );
		return '' === self::plain_text( $html ) ? '' : $html;
	}

	/**
	 * Decode entities and collapse block/Unicode whitespace for every text surface.
	 *
	 * @param string $html Sanitized HTML.
	 *
	 * @return string Readable text, without markup characters in the length count.
	 */
	public static function plain_text( string $html ): string {
		$html = preg_replace( '#<(script|style|iframe|object|embed|form|textarea|button|select)\b[^>]*>.*?</\1\s*>#is', '', $html );
		$html = preg_replace( '#<br\b[^>]*>|</(?:p|div|h[1-6]|li|blockquote|pre)>#i', ' ', $html );
		$text = html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		return trim( preg_replace( '/[\s\x{00a0}]+/u', ' ', $text ) ?? '' );
	}

	/**
	 * Normalize author defaults through the same value policy.
	 *
	 * @param array $settings Candidate settings.
	 *
	 * @return array Prepared defaults; validation owns errors.
	 */
	public function normalize_settings( array $settings ): array {
		if ( is_string( $settings['default'] ?? null ) ) {
			$value = $this->normalize_value( $settings['default'] );

			if ( is_string( $value ) ) {
				$settings['default'] = $value;
			}
		}

		return $settings;
	}

	/**
	 * Apply inherited Unicode limits to readable text rather than HTML bytes.
	 *
	 * @param string $value Canonical HTML.
	 * @param array  $settings Configured limits.
	 *
	 * @return true|\WP_Error Character-limit result.
	 */
	protected function validate_character_limits( string $value, array $settings ) {
		return parent::validate_character_limits( self::plain_text( $value ), $settings );
	}

	/**
	 * Treat formatting-only content as empty.
	 *
	 * @param mixed $value Canonical HTML.
	 *
	 * @return bool Whether readable text is absent.
	 */
	public function is_empty( $value ): bool {
		return '' === self::plain_text( $value );
	}

	/**
	 * Compare readable source text in PHP, matching the public JS normalization.
	 *
	 * @param mixed  $value Canonical HTML.
	 * @param string $input Whole-field component.
	 *
	 * @return string Readable text.
	 */
	public function get_condition_value( $value, string $input = '' ) {
		return self::plain_text( $value );
	}

	/**
	 * Share the independent HTML resource bound with the browser validator.
	 *
	 * @return array Provider validation options.
	 */
	public function get_validation_options(): array {
		$options                   = parent::get_validation_options();
		$options['max_html_bytes'] = self::MAX_BYTES;
		return $options;
	}

	/**
	 * Describe the public editor without passing saved values into its settings.
	 *
	 * @param array $context Rendering context.
	 *
	 * @return array WordPress editor settings.
	 */
	public function editor_settings( array $context = [] ): array {
		$toolbar = 'bold,italic,bullist,numlist,link,unlink,undo,redo,removeformat';

		if ( 'full' === $this->get_setting( 'toolbar' ) ) {
			$toolbar = 'formatselect,' . $toolbar . ',underline,strikethrough,blockquote,hr';
		}

		$settings = [
			'mediaButtons' => false,
			'tinymce'      => [
				'wpautop'       => false,
				'height'        => max( 120, min( 1000, $this->get_setting( 'rows' ) * 24 ) ),
				'toolbar1'      => $toolbar,
				'toolbar2'      => '',
				'block_formats' => 'Paragraph=p;Heading 2=h2;Heading 3=h3;Heading 4=h4;Preformatted=pre',
				'paste_as_text' => true,
			],
			'quicktags'    => $this->get_setting( 'show_code' ),
		];
		$filtered = apply_filters( 'logical_forms_rich_text_editor_settings', $settings, $this, $context );
		return is_array( $filtered ) ? $filtered : $settings;
	}

	/**
	 * Render one native textarea; the frontend adapter progressively enhances it.
	 *
	 * @param mixed $value Canonical HTML.
	 * @param array $attributes Protected native identity and accessibility.
	 * @param array $context Surface.
	 *
	 * @return string Escaped native fallback.
	 */
	public function render_input( $value, array $attributes, array $context = [] ): string {
		$attributes['data-rich-text'] = '';
		return parent::render_input( $value, $attributes, $context );
	}

	/**
	 * Keep draggable builder previews inert and safe.
	 *
	 * @param mixed $value Default or candidate HTML.
	 * @param array $attributes Protected attributes.
	 * @param array $context Builder surface.
	 *
	 * @return string Passive preview.
	 */
	public function render_builder_input( $value, array $attributes, array $context = [] ): string {
		$html = $this->normalize_value( $this->get_setting( 'default', '' ) );
		return '<div class="logical-forms-rich-text-preview" data-preview-rich-text data-content-tags="' . esc_attr( wp_json_encode( $this->allowed_html() ) ) . '" data-content-empty="' . esc_attr__( 'Write formatted text…', 'logical-forms' ) . '">' . ( is_string( $html ) && '' !== $html ? $html : esc_html__( 'Write formatted text…', 'logical-forms' ) ) . '</div>';
	}

	/**
	 * Keep HTML exclusive to intentional rich display contexts.
	 *
	 * @param mixed  $value Saved HTML.
	 * @param string $context Destination format.
	 *
	 * @return string Safe HTML or plain text.
	 */
	public function format_value( $value, string $context = 'text' ): string {
		if ( 'html' === $context ) {
			$html = $this->normalize_value( $value );
			return is_string( $html ) ? $html : '';
		}

		return self::plain_text( is_string( $value ) ? $value : '' );
	}

	/**
	 * Search readable text through the existing entry index.
	 *
	 * @param mixed $value Canonical HTML.
	 *
	 * @return array Plain-text index projection.
	 */
	public function get_query_values( $value ) {
		return parent::get_query_values( self::plain_text( $value ) );
	}
}
