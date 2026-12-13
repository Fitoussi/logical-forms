<?php
/**
 * Render internal admin controls without owning settings or persistence.
 *
 * @package LogicalForms\Admin\Dashboard\UI
 */

namespace LogicalForms\Admin\Dashboard\UI;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Small rendering API for caller-owned admin form values and labels.
 */
final class Controls {

	/**
	 * CSS namespace for this copy of the rendering folder.
	 *
	 * @var string
	 */
	private $prefix;

	/**
	 * Validated instance colors.
	 *
	 * @var array
	 */
	private $theme;

	/**
	 * Independent DOM and asset identity.
	 *
	 * @var string
	 */
	private $instance;

	/**
	 * Host-translated shared labels.
	 *
	 * @var array
	 */
	private $strings;

	/**
	 * Configure one immutable rendering scope.
	 *
	 * @param array $context Prefix, instance and optional translated strings.
	 *
	 * @throws \InvalidArgumentException For an invalid scope identity.
	 */
	public function __construct( array $context ) {
		$prefix   = $context['prefix'] ?? '';
		$instance = $context['instance'] ?? 'main';

		if ( ! is_string( $prefix ) || ! preg_match( '/^[a-z][a-z0-9_-]{0,39}$/D', $prefix ) || ! is_string( $instance ) || ! preg_match( '/^[a-z][a-z0-9_-]{0,39}$/D', $instance ) ) {
			throw new \InvalidArgumentException( 'Settings scopes require valid prefix and instance keys.' );
		}

		$this->theme = $context['theme'] ?? [];

		if ( ! Assets::valid_theme( $this->theme ) ) {
			throw new \InvalidArgumentException( 'Invalid Settings theme.' );
		}

		$this->prefix   = $prefix;
		$this->instance = $instance;
		$this->strings  = Assets::strings( $context['strings'] ?? [] );
	}

	/**
	 * Build an ID without changing a caller's native input name.
	 *
	 * @param string $key Unique control key inside this scope.
	 *
	 * @throws \InvalidArgumentException For an invalid control key.
	 *
	 * @return string Scoped DOM identity.
	 */
	public function id( string $key ): string {
		if ( ! preg_match( '/^[a-z][a-z0-9_-]*$/D', $key ) ) {
			throw new \InvalidArgumentException( 'Use a stable machine key for control IDs.' );
		}

		return $this->prefix . '-' . $this->instance . '-' . $key;
	}

	/**
	 * Load the same isolated assets for a standalone control scope.
	 *
	 * @param array $assets Built asset path, URL and version.
	 *
	 * @return bool Whether the assets are available.
	 */
	public function enqueue( array $assets ): bool {
		return Assets::enqueue( $this->prefix, $this->instance, $assets, $this->theme );
	}

	/**
	 * Open the ownership boundary used by styles and JavaScript.
	 *
	 * @param bool $embedded Whether this is a panel inside another page.
	 *
	 * @return void
	 */
	public function scope_start( bool $embedded = false ): void {
		$classes = ( $embedded ? '' : 'wrap ' ) . $this->css_class( 'app' ) . ' ' . $this->css_class( 'settings-ui' ) . ( $embedded ? ' ' . $this->css_class( 'app--embedded' ) : '' );
		echo '<div class="' . esc_attr( $classes ) . '" data-settings-owner="' . esc_attr( $this->prefix . '-' . $this->instance ) . '" data-settings-prefix="' . esc_attr( $this->prefix ) . '" data-settings-strings="' . esc_attr( wp_json_encode( $this->strings ) ) . '">';
	}

	/**
	 * Close this ownership boundary.
	 *
	 * @return void
	 */
	public function scope_end(): void {
		echo '</div>';
	}

	/**
	 * Open the common two-column responsive grid.
	 *
	 * @return void
	 */
	public function grid_start(): void {
		echo '<div class="' . esc_attr( $this->css_class( 'settings-grid' ) ) . '">';
	}

	/**
	 * Close the common panel grid.
	 *
	 * @return void
	 */
	public function grid_end(): void {
		echo '</div>';
	}

	/**
	 * Open a titled panel without accepting arbitrary markup.
	 *
	 * @param array $args Optional title, description, description_id, allowed HTML, width and compact/row appearance.
	 *
	 * @return void
	 */
	public function panel_start( array $args ): void {
		$width       = 'full' === ( $args['width'] ?? 'half' ) ? 'full' : 'half';
		$classes     = $this->css_class( 'panel' ) . ' ' . $this->css_class( 'panel--' . $width );
		$appearances = [
			'compact',
			'row',
		];

		if ( in_array( $args['appearance'] ?? '', $appearances, true ) ) {
			$classes .= ' ' . $this->css_class( 'panel--' . $args['appearance'] );
		}

		if ( is_string( $args['wrapper_class'] ?? null ) && '' !== trim( $args['wrapper_class'] ) ) {
			$classes .= ' ' . $args['wrapper_class'];
		}

		echo '<section class="' . esc_attr( $classes ) . '"';
		$this->container_attributes( $args );
		$this->visibility_attributes( $args['visible_when'] ?? null );
		echo '>';

		if ( isset( $args['title'] ) && is_string( $args['title'] ) ) {
			echo '<h2>' . esc_html( $args['title'] ) . '</h2>';
		}

		$description  = isset( $args['description'] ) && is_string( $args['description'] ) ? esc_html( $args['description'] ) : '';
		$allowed_html = isset( $args['description_allowed_html'] ) && is_array( $args['description_allowed_html'] ) ? $args['description_allowed_html'] : [];

		if ( isset( $args['description_html'] ) && is_string( $args['description_html'] ) ) {
			$description .= wp_kses( $args['description_html'], $allowed_html );
		}

		if ( '' !== $description ) {
			$id = $args['description_id'] ?? '';
			echo '<div class="' . esc_attr( $this->css_class( 'panel-description' ) ) . '"';

			if ( is_string( $id ) && preg_match( '/^[a-zA-Z][a-zA-Z0-9_:.-]*$/D', $id ) ) {
				echo ' id="' . esc_attr( $id ) . '"';
			}

			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Plain text is escaped and rich text uses the explicit HTML policy above.
			echo '>' . $description . '</div>';
		}
	}

	/**
	 * Close a panel.
	 *
	 * @return void
	 */
	public function panel_end(): void {
		echo '</section>';
	}

	/**
	 * Open a reusable field group using the common panel and responsive field grid.
	 *
	 * @param array $args Panel arguments; group width defaults to full.
	 *
	 * @return void
	 */
	public function group_start( array $args = [] ): void {
		$args['width'] = 'half' === ( $args['width'] ?? '' ) ? 'half' : 'full';
		$this->panel_start( $args );
		$this->field_grid_start( is_array( $args['grid'] ?? null ) ? $args['grid'] : [] );
	}

	/**
	 * Close a group without introducing a form, field names or stored values.
	 *
	 * @return void
	 */
	public function group_end(): void {
		$this->field_grid_end();
		$this->panel_end();
	}

	/**
	 * Open a two-column field layout, usable inside a group or on its own.
	 *
	 * @param array $args Optional id, wrapper_class and bounded data attributes.
	 *
	 * @return void
	 */
	public function field_grid_start( array $args = [] ): void {
		$classes = $this->css_class( 'field-grid' );

		if ( 'dependent' === ( $args['appearance'] ?? '' ) ) {
			$classes .= ' ' . $this->css_class( 'field-grid--dependent' );
		}

		if ( is_string( $args['wrapper_class'] ?? null ) && '' !== trim( $args['wrapper_class'] ) ) {
			$classes .= ' ' . $args['wrapper_class'];
		}

		echo '<div class="' . esc_attr( $classes ) . '"';
		$this->container_attributes( $args );
		$this->visibility_attributes( $args['visible_when'] ?? null );
		echo '>';
	}

	/**
	 * Open a native disclosure with optional caller-owned choice preview.
	 *
	 * The caller renders the original controls between this method and its close.
	 *
	 * @param array $args Plain title, preview, image URL, action and wrapper classes.
	 *
	 * @return void
	 */
	public function disclosure_start( array $args ): void {
		$classes = $this->css_class( 'disclosure' );
		$title   = is_string( $args['title'] ?? null ) ? $args['title'] : '';
		$preview = is_string( $args['preview'] ?? null ) ? $args['preview'] : '';
		$image   = is_string( $args['image'] ?? null ) ? $args['image'] : '';
		$action  = is_string( $args['action'] ?? null ) ? $args['action'] : '';

		if ( is_string( $args['wrapper_class'] ?? null ) ) {
			$classes .= ' ' . $args['wrapper_class'];
		}

		echo '<details class="' . esc_attr( $classes ) . '" data-settings-disclosure="true"';
		$this->container_attributes( $args );
		echo ! empty( $args['open'] ) ? ' open="open">' : '>';
		echo '<summary><span class="' . esc_attr( $this->css_class( 'disclosure-title' ) ) . '">' . esc_html( $title ) . '</span>';
		echo '<span class="' . esc_attr( $this->css_class( 'disclosure-preview' ) ) . '">';
		echo '<img data-settings-disclosure-image="true" alt="" src="' . esc_url( $image ) . '"' . ( '' === $image ? ' hidden="hidden"' : '' ) . '>';
		echo '<span data-settings-disclosure-preview="true">' . esc_html( $preview ) . '</span></span>';
		echo '<span class="' . esc_attr( $this->css_class( 'disclosure-action' ) ) . '">' . esc_html( $action ) . '</span></summary>';
	}

	/**
	 * Close a disclosure without adding controls or changing their native values.
	 *
	 * @return void
	 */
	public function disclosure_end(): void {
		echo '</details>';
	}

	/**
	 * Carry host identities on existing roots without accepting handlers or ownership overrides.
	 *
	 * @param array $args Optional id and data map; shared settings metadata is reserved.
	 *
	 * @return void
	 */
	private function container_attributes( array $args ): void {
		$id   = $args['id'] ?? '';
		$data = is_array( $args['data'] ?? null ) ? $args['data'] : [];

		if ( is_string( $id ) && '' !== $id && ! preg_match( '/[\s"\'<>]/', $id ) ) {
			echo ' id="' . esc_attr( $id ) . '"';
		}

		foreach ( $data as $name => $value ) {
			if ( ! is_string( $name ) || ! preg_match( '/^[a-z][a-z0-9_-]*$/D', $name ) || 0 === strpos( $name, 'settings-' ) || ! is_scalar( $value ) ) {
				continue;
			}

			echo ' data-' . esc_attr( $name ) . '="' . esc_attr( is_bool( $value ) ? ( $value ? 'true' : 'false' ) : (string) $value ) . '"';
		}
	}

	/**
	 * Close a field layout.
	 *
	 * @return void
	 */
	public function field_grid_end(): void {
		echo '</div>';
	}

	/**
	 * Print an escaped, scoped feedback message.
	 *
	 * @param string $message Plain message.
	 * @param string $type    Info, success, warning or error.
	 *
	 * @return void
	 */
	public function notice( string $message, string $type = 'info' ): void {
		$allowed_types = [
			'info',
			'success',
			'warning',
			'error',
		];
		$type          = in_array( $type, $allowed_types, true ) ? $type : 'info';
		echo '<div class="' . esc_attr( $this->css_class( 'notice' ) . ' ' . $this->css_class( 'notice--' . $type ) ) . '" role="' . ( 'error' === $type ? 'alert' : 'status' ) . '"><p>' . esc_html( $message ) . '</p></div>';
	}

	/**
	 * Render a text, email, URL, search, password or number input.
	 *
	 * @param array $args Prepared control arguments; see the parent Settings README.
	 *
	 * @return void
	 */
	public function input( array $args ): void {
		$type            = $args['type'] ?? 'text';
		$allowed_types_2 = [
			'text',
			'email',
			'url',
			'search',
			'password',
			'number',
			'date',
		];

		if ( ! in_array( $type, $allowed_types_2, true ) ) {
			$type = 'text';
		}

		$this->render( $type, $args );
	}

	/**
	 * Render a single or multiple select with optional progressive enhancement.
	 *
	 * @param array $args Prepared control arguments; searchable defaults to false.
	 *
	 * @return void
	 */
	public function select( array $args ): void {
		$this->render( 'select', $args );
	}

	/**
	 * Render a labelled group of radio buttons or checkboxes.
	 *
	 * @param array $args Prepared control arguments with choices keyed by value.
	 *
	 * @return void
	 */
	public function choice_group( array $args ): void {
		$type = 'radio' === ( $args['type'] ?? '' ) ? 'radio' : 'checkboxes';
		$this->render( $type, $args );
	}

	/**
	 * Render a checkbox and its optional unchecked submission value.
	 *
	 * @param array $args Prepared control arguments. Set name to null for a local control.
	 *
	 * @return void
	 */
	public function checkbox( array $args ): void {
		$this->render( 'checkbox', $args );
	}

	/**
	 * Render an on/off switch using the existing native checkbox transport.
	 *
	 * @param array $args Prepared control arguments. Set name to null for a local control.
	 *
	 * @return void
	 */
	public function toggle( array $args ): void {
		$this->render( 'toggle', $args );
	}

	/**
	 * Render a shared label and optional plain or explicitly sanitized help.
	 *
	 * @param array $args Control ID, label, attributes and optional tooltip/tooltip_html policy.
	 *
	 * @return void
	 */
	public function label( array $args ): void {
		$defaults = [
			'id'           => '',
			'label'        => '',
			'label_hidden' => false,
			'label_mode'   => 'control',
			'tooltip'      => '',
		];
		$control  = array_replace( $defaults, $args );

		if ( ! is_string( $control['id'] ) || '' === trim( $control['id'] ) || preg_match( '/[\s"\'<>]/', $control['id'] ) || ! is_string( $control['label'] ) || '' === trim( $control['label'] ) ) {
			return;
		}

		$control['tooltip']      = is_string( $control['tooltip'] ) ? $control['tooltip'] : '';
		$control['tooltip_html'] = $this->tooltip_html( $control );
		$control['label_mode']   = 'group' === $control['label_mode'] ? 'group' : 'control';
		$shared_templates        = __DIR__ . '/templates/shared';
		require $shared_templates . '/label.php';
	}

	/**
	 * Print label text and mark native or ARIA required controls.
	 *
	 * @param array $control Prepared label or control arguments.
	 *
	 * @return void
	 */
	private function label_text( array $control ): void {
		$attributes = $control['attributes'] ?? [];
		$native     = 'checkboxes' !== ( $control['type'] ?? '' ) && true === ( $attributes['required'] ?? false );
		$aria       = $attributes['aria-required'] ?? false;

		echo esc_html( $control['label'] );

		if ( $native || true === $aria || 'true' === $aria ) {
			echo ' <span class="' . esc_attr( $this->css_class( 'field-required' ) ) . '">' . esc_html( $this->strings['required'] ) . '</span>';
		}
	}

	/**
	 * Render help for a labelled group of controls.
	 *
	 * @param string $id      Group identity used for the help disclosure.
	 * @param string $label   Group label used by assistive technology.
	 * @param string $tooltip Plain help text.
	 *
	 * @return void
	 */
	public function tooltip( string $id, string $label, string $tooltip ): void {
		$control = [
			'id'           => $id,
			'label'        => $label,
			'tooltip'      => $tooltip,
			'tooltip_html' => '',
		];
		require __DIR__ . '/templates/shared/tooltip.php';
	}

	/**
	 * Render a multiline plain-text control.
	 *
	 * @param array $args Prepared control arguments.
	 *
	 * @return void
	 */
	public function textarea( array $args ): void {
		$this->render( 'textarea', $args );
	}

	/**
	 * Render a complete field around a caller-owned control callback.
	 *
	 * The callback prints its control HTML and receives prepared field metadata.
	 * Its return value is ignored; the caller owns control escaping and behavior.
	 *
	 * @param array    $args Existing field arguments and optional wrapper_class.
	 * @param callable $render_control Trusted callback accepting one control array.
	 *
	 * @return void
	 */
	public function field( array $args, callable $render_control ): void {
		$this->render( 'callback', $args, $render_control );
	}

	/**
	 * Prepare one control and include only a template selected by a named method.
	 *
	 * @param string        $type Allowlisted control type and template filename.
	 * @param array         $args Caller-owned labels, values and supported attributes.
	 * @param callable|null $render_control Optional caller-owned control renderer.
	 *
	 * @return void
	 */
	private function render( string $type, array $args, ?callable $render_control = null ): void {
		$boolean_control = 'checkbox' === $type || 'toggle' === $type;
		$control_values  = [
			'id'                       => '',
			'name'                     => '',
			'label'                    => '',
			'value'                    => $boolean_control ? '1' : '',
			'options'                  => [],
			'disabled_options'         => [],
			'attributes'               => [],
			'description'              => '',
			'tooltip'                  => '',
			'tooltip_html'             => '',
			'tooltip_allowed_html'     => [],
			'width'                    => '',
			'layout'                   => '',
			'visible_when'             => null,
			'description_links'        => [],
			'description_html'         => '',
			'description_allowed_html' => [],
			'wrapper_class'            => '',
			'label_hidden'             => false,
			'label_mode'               => 'control',
			'error'                    => '',
			'checked'                  => false,
			'unchecked_value'          => '0',
			'empty_name'               => '',
			'searchable'               => false,
		];
		$control         = array_replace( $control_values, $args );
		$unnamed         = $boolean_control && null === $control['name'];
		// A caller may supply presentation data, never a different template path.
		$control['type'] = $type;

		if ( ! is_string( $control['id'] ) || '' === trim( $control['id'] ) || preg_match( '/[\s"\'<>]/', $control['id'] ) ) {
			return;
		}

		if ( ! $unnamed && ( ! is_string( $control['name'] ) || '' === $control['name'] ) ) {
			return;
		}

		$keys = [
			'label',
			'description',
			'tooltip',
			'description_html',
			'wrapper_class',
			'error',
		];

		foreach ( $keys as $key ) {
			$control[ $key ] = is_string( $control[ $key ] ) ? $control[ $key ] : '';
		}

		if ( '' === trim( $control['label'] ) ) {
			return;
		}

		$choice_group          = 'radio' === $type || 'checkboxes' === $type;
		$control['label_mode'] = $choice_group || ( 'callback' === $type && 'group' === $control['label_mode'] ) ? 'group' : 'control';
		$widths                = [
			'half',
			'full',
		];
		$control['width']      = in_array( $control['width'], $widths, true ) ? $control['width'] : '';
		$layouts               = [
			'inline-toggle',
			'action',
		];
		$control['layout']     = in_array( $control['layout'], $layouts, true ) ? $control['layout'] : '';

		$control['description_allowed_html'] = is_array( $control['description_allowed_html'] ) ? $control['description_allowed_html'] : [];
		$control['tooltip_html']             = $this->tooltip_html( $control );

		if ( '' !== $control['description_html'] ) {
			$control['description_html'] = wp_kses( $control['description_html'], $control['description_allowed_html'] );
		}

		$control['attributes']        = is_array( $control['attributes'] ) ? $control['attributes'] : [];
		$control['options']           = is_array( $control['options'] ) ? $control['options'] : [];
		$control['disabled_options']  = is_array( $control['disabled_options'] ) ? array_filter( $control['disabled_options'], 'is_scalar' ) : [];
		$control['description_links'] = is_array( $control['description_links'] ) ? array_filter(
			$control['description_links'],
			static function ( $link ) {
				return is_array( $link ) && isset( $link['url'], $link['label'] ) && is_string( $link['url'] ) && is_string( $link['label'] );
			}
		) : [];

		if ( ( 'select' === $type || 'checkboxes' === $type ) && is_array( $control['value'] ) ) {
			$control['value'] = array_filter( $control['value'], 'is_scalar' );
		} elseif ( 'callback' !== $type && ! is_scalar( $control['value'] ) ) {
			$control['value'] = '';
		}

		if ( 'password' === $type ) {
			$control['value'] = '';
		}

		if ( $unnamed || ! is_scalar( $control['unchecked_value'] ) ) {
			$control['unchecked_value'] = null;
		}

		$attributes         = $this->supported_attributes( $control['attributes'] );
		$attributes['id']   = $control['id'];
		$attributes['name'] = $control['name'];
		$description        = '' !== $control['description'] || '' !== $control['description_html'] || ! empty( $control['description_links'] );
		$described_by       = preg_split( '/\s+/', trim( (string) ( $attributes['aria-describedby'] ?? '' ) ), -1, PREG_SPLIT_NO_EMPTY );

		if ( $description ) {
			$described_by[] = $control['id'] . '-help';
		}

		if ( '' !== $control['error'] ) {
			$described_by[]             = $control['id'] . '-error';
			$attributes['aria-invalid'] = 'true';
		}

		if ( $described_by ) {
			$attributes['aria-describedby'] = implode( ' ', array_unique( $described_by ) );
		}

		if ( ! $choice_group && 'select' !== $type && 'textarea' !== $type && 'callback' !== $type ) {
			$attributes['value'] = $control['value'];
		}

		if ( $boolean_control ) {
			$attributes['checked'] = true === $control['checked'];

			if ( 'toggle' === $type ) {
				$attributes['role'] = 'switch';
			}

			if ( ! isset( $attributes['aria-label'] ) && ! isset( $attributes['aria-labelledby'] ) ) {
				// Checkbox help is a description rather than part of its name.
				$attributes['aria-labelledby'] = $control['id'] . '-label';
			}
		}

		if ( 'select' === $type && true === $control['searchable'] ) {
			$attributes['data-settings-ui-searchable'] = 'true';
		}

		$control['attributes'] = $attributes;
		$shared_templates      = __DIR__ . '/templates/shared';

		if ( null !== $render_control ) {
			$callback_html = $this->capture_control( $render_control, $control );
		}

		// The selected type owns all markup; shared partials are optional.
		$template_type = $type;

		if ( $choice_group ) {
			$template_type = 'choice-group';
		} elseif ( 'toggle' === $type ) {
			$template_type = 'checkbox';
		}

		require __DIR__ . '/templates/' . $template_type . '.php';
	}

	/**
	 * Build shared field classes while keeping unconfigured native output unchanged.
	 *
	 * @param array  $control Prepared field metadata.
	 * @param string $type Template-owned field type.
	 *
	 * @return string Scoped field classes and optional half/full grid span.
	 */
	private function field_classes( array $control, string $type ): string {
		$classes = $this->css_class( 'settings-field' ) . ' ' . $this->css_class( 'settings-field--' . $type );

		if ( '' !== $control['width'] ) {
			$classes .= ' ' . $this->css_class( 'settings-field--' . $control['width'] );
		}

		if ( '' !== ( $control['layout'] ?? '' ) ) {
			$classes .= ' ' . $this->css_class( 'settings-field--' . $control['layout'] );
		}

		return $classes;
	}

	/**
	 * Add opt-in visibility metadata to the existing wrapper, never another element.
	 *
	 * @param mixed $condition Optional presentation-only condition.
	 *
	 * @return void
	 */
	private function visibility_attributes( $condition ): void {
		if ( null === $condition ) {
			return;
		}

		$condition = Visibility::normalize( $condition );

		if ( null !== $condition ) {
			echo ' data-settings-visible-when="' . esc_attr( wp_json_encode( $condition ) ) . '"';
		}
	}

	/**
	 * Sanitize optional interactive help with a caller-owned HTML policy.
	 *
	 * @param array $control Field or label arguments.
	 *
	 * @return string Safe rich help, or an empty string for the plain fallback.
	 */
	private function tooltip_html( array $control ): string {
		$html    = $control['tooltip_html'] ?? '';
		$allowed = is_array( $control['tooltip_allowed_html'] ?? null ) ? $control['tooltip_allowed_html'] : [];

		return is_string( $html ) && '' !== $html ? wp_kses( $html, $allowed ) : '';
	}

	/**
	 * Capture control output before printing its field, cleaning up on failure.
	 *
	 * @param callable $render_control Trusted control renderer.
	 * @param array    $control Prepared field metadata.
	 *
	 * @throws \RuntimeException If the callback leaves its output buffers unbalanced.
	 *
	 * @return string Caller-rendered control HTML.
	 */
	private function capture_control( callable $render_control, array $control ): string {
		$buffer_level = ob_get_level();
		ob_start();

		try {
			$render_control( $control );

			if ( ob_get_level() !== $buffer_level + 1 ) {
				throw new \RuntimeException( 'Control renderers must leave output buffers balanced.' );
			}

			return (string) ob_get_contents();
		} finally {
			while ( ob_get_level() > $buffer_level ) {
				ob_end_clean();
			}
		}
	}

	/**
	 * Accept native control attributes and inert data/ARIA metadata.
	 *
	 * Identity, values, checked state and enhancement markers belong to the API.
	 * Event handlers, inline styles and form submission overrides are excluded.
	 *
	 * @param array $attributes Requested attributes.
	 *
	 * @return array
	 */
	private function supported_attributes( array $attributes ): array {
		$allowed = [
			'class',
			'title',
			'autocomplete',
			'placeholder',
			'min',
			'max',
			'step',
			'minlength',
			'maxlength',
			'pattern',
			'inputmode',
			'spellcheck',
			'rows',
			'cols',
			'size',
			'disabled',
			'readonly',
			'required',
			'multiple',
			'tabindex',
		];
		$result  = [];

		foreach ( $attributes as $name => $value ) {
			if (
				! is_string( $name )
				|| in_array( $name, [ 'data-settings-ui-searchable' ], true )
				|| ( ! in_array( $name, $allowed, true ) && ! preg_match( '/^(?:data|aria)-[a-z][a-z0-9_-]*$/D', $name ) )
				|| ! is_scalar( $value )
			) {
				continue;
			}

			$result[ $name ] = $value;
		}

		return $result;
	}

	/**
	 * Build one module-owned class; templates escape it for the output context.
	 *
	 * @param string $suffix Internal class suffix without the prefix.
	 *
	 * @return string
	 */
	private function css_class( string $suffix ): string {
		return $this->prefix . '-' . $suffix;
	}

	/**
	 * Print validated attribute names and context-escaped scalar values.
	 *
	 * @param array $attributes Prepared attributes from this class's templates.
	 *
	 * @return void
	 */
	private function attributes( array $attributes ): void {
		$allowed_names = [
			'disabled',
			'readonly',
			'required',
			'multiple',
			'checked',
		];

		foreach ( $attributes as $name => $value ) {
			if ( in_array( $name, $allowed_names, true ) ) {
				if ( true === $value ) {
					echo ' ' . esc_attr( $name );
				}
			} elseif ( is_scalar( $value ) ) {
				echo ' ' . esc_attr( $name ) . '="' . esc_attr( is_bool( $value ) ? ( $value ? 'true' : 'false' ) : (string) $value ) . '"';
			}
		}
	}
}
