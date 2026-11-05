<?php
/**
 * Render internal admin controls without owning settings or persistence.
 *
 * @package LogicalForms\Admin\Settings\UI
 */

namespace LogicalForms\Admin\Settings\UI;

use LogicalForms\Admin\Settings\Assets;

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
		return Assets::enqueue( $this->prefix, $this->instance, $assets );
	}

	/**
	 * Open the ownership boundary used by styles and JavaScript.
	 *
	 * @param bool $embedded Whether this is a panel inside another page.
	 *
	 * @return void
	 */
	public function scope_start( bool $embedded = false ): void {
		echo '<div class="' . esc_attr( ( $embedded ? '' : 'wrap ' ) . $this->css_class( 'app' ) . ( $embedded ? ' ' . $this->css_class( 'app--embedded' ) : '' ) ) . '" data-settings-owner="' . esc_attr( $this->prefix . '-' . $this->instance ) . '" data-settings-prefix="' . esc_attr( $this->prefix ) . '" data-settings-strings="' . esc_attr( wp_json_encode( $this->strings ) ) . '">';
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
	 * @param array $args Plain title and half/full width.
	 *
	 * @return void
	 */
	public function panel_start( array $args ): void {
		$width = 'full' === ( $args['width'] ?? 'half' ) ? 'full' : 'half';
		echo '<section class="' . esc_attr( $this->css_class( 'panel' ) . ' ' . $this->css_class( 'panel--' . $width ) ) . '">';

		if ( isset( $args['title'] ) && is_string( $args['title'] ) ) {
			echo '<h2>' . esc_html( $args['title'] ) . '</h2>';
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
	 * Render a checkbox and its optional unchecked submission value.
	 *
	 * @param array $args Prepared control arguments; checked is a boolean.
	 *
	 * @return void
	 */
	public function checkbox( array $args ): void {
		$this->render( 'checkbox', $args );
	}

	/**
	 * Render an on/off switch using the same native boolean transport as a checkbox.
	 *
	 * @param array $args Prepared control arguments; checked is a boolean.
	 *
	 * @return void
	 */
	public function toggle( array $args ): void {
		$this->render( 'toggle', $args );
	}

	/**
	 * Render a label and optional help disclosure for caller-owned custom controls.
	 *
	 * @param array $args Control ID, plain label, optional tooltip and label_hidden.
	 *
	 * @return void
	 */
	public function label( array $args ): void {
		$label_defaults   = [
			'label_hidden' => false,
			'tooltip'      => '',
		];
		$control          = array_replace( $label_defaults, $args );
		$shared_templates = __DIR__ . '/templates/shared';
		require $shared_templates . '/label.php';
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
			'id'      => $id,
			'label'   => $label,
			'tooltip' => $tooltip,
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
	 * Prepare one control and include only a template selected by a named method.
	 *
	 * @param string $type Allowlisted control type and template filename.
	 * @param array  $args Caller-owned labels, values and supported attributes.
	 *
	 * @return void
	 */
	private function render( string $type, array $args ): void {
		$control_values = [
			'id'                => '',
			'name'              => '',
			'label'             => '',
			'value'             => 'checkbox' === $type || 'toggle' === $type ? '1' : '',
			'options'           => [],
			'disabled_options'  => [],
			'attributes'        => [],
			'description'       => '',
			'tooltip'           => '',
			'description_links' => [],
			'label_hidden'      => false,
			'error'             => '',
			'checked'           => false,
			'unchecked_value'   => '0',
			'searchable'        => false,
		];
		$control        = array_replace( $control_values, $args );
		// A caller may supply presentation data, never a different template path.
		$control['type'] = $type;

		if ( ! is_string( $control['id'] ) || '' === trim( $control['id'] ) || preg_match( '/[\s"\'<>]/', $control['id'] ) || ! is_string( $control['name'] ) || '' === $control['name'] ) {
			return;
		}

		$keys = [
			'label',
			'description',
			'tooltip',
			'error',
		];

		foreach ( $keys as $key ) {
			$control[ $key ] = is_string( $control[ $key ] ) ? $control[ $key ] : '';
		}

		if ( '' === trim( $control['label'] ) ) {
			return;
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

		if ( 'select' === $type && is_array( $control['value'] ) ) {
			$control['value'] = array_filter( $control['value'], 'is_scalar' );
		} elseif ( ! is_scalar( $control['value'] ) ) {
			$control['value'] = '';
		}

		if ( 'password' === $type ) {
			$control['value'] = '';
		}

		if ( ! is_scalar( $control['unchecked_value'] ) && null !== $control['unchecked_value'] ) {
			$control['unchecked_value'] = null;
		}

		$attributes         = $this->supported_attributes( $control['attributes'] );
		$attributes['id']   = $control['id'];
		$attributes['name'] = $control['name'];
		$description        = '' !== $control['description'] || ! empty( $control['description_links'] );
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

		if ( 'select' !== $type && 'textarea' !== $type ) {
			$attributes['value'] = $control['value'];
		}

		if ( 'checkbox' === $type || 'toggle' === $type ) {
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
		// The selected type owns all markup; shared partials are optional.
		$template_type = 'toggle' === $type ? 'checkbox' : $type;
		require __DIR__ . '/templates/' . $template_type . '.php';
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
