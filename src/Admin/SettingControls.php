<?php
/**
 * Product-owned adapters for shared setting declarations.
 *
 * @package LogicalForms\Admin
 */

namespace LogicalForms\Admin;

use LogicalForms\Settings\Schema;
use LogicalForms\Admin\Dashboard\UI\Controls as UI;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Adapt settings declarations to scoped Settings UI controls.
 */
final class SettingControls {

	/**
	 * Enqueue the public custom-control browser adapter before surface scripts.
	 *
	 * @return void
	 */
	public static function enqueue(): void {
		$file = 'build/js/setting-controls.min.js';
		wp_enqueue_script( 'logical-forms-setting-controls', LFORMS_URL . $file, [ 'jquery' ], (string) filemtime( LFORMS_PATH . $file ), true );
	}

	/**
	 * Render a standard or registered control with adapter-owned identity.
	 *
	 * @param UI    $ui      Scoped UI helpers.
	 * @param array $args    Adapter-owned identity and value.
	 * @param array $option  Complete declaration.
	 * @param array $context Surface and provider context.
	 *
	 * @return void
	 */
	public static function render( UI $ui, array $args, array $option, array $context = [] ): void {
		$describe = self::$controls[ $option['type'] ]['describe'] ?? null;

		if ( $describe ) {
			$result = SettingsGroup::render( $ui, $args, $describe, $context );

			if ( is_wp_error( $result ) ) {
				$ui->notice( $result->get_error_message(), 'warning' );
			}

			return;
		}

		$args['tooltip']                            = $option['tooltip'] ?? '';
		$args['attributes']                         = self::attributes( $option['attributes'] ?? [], $args['attributes'] ?? [] );
		$args['attributes']['data-setting-control'] = $option['type'];
		$args['attributes']['data-value-type']      = $option['value_type'];
		$input_types                                = [
			'text',
			'number',
			'email',
			'url',
			'search',
			'date',
		];

		if ( Schema::list_control( $option['type'] ) ) {
			$args['empty_name'] = $args['name'];
			$args['name']      .= '[]';
			$args['value']      = is_array( $args['value'] ) ? $args['value'] : [];
		}

		if ( 'checkbox' === $option['type'] || 'toggle' === $option['type'] ) {
			$args['checked'] = true === $args['value'] || '1' === $args['value'];
			$args['value']   = '1';

			if ( 'toggle' === $option['type'] ) {
				$ui->toggle( $args );
			} else {
				$ui->checkbox( $args );
			}
		} elseif ( 'select' === $option['type'] || 'multiselect' === $option['type'] ) {
			$args['options']                               = $option['options'];
			$args['attributes']['multiple']                = 'multiselect' === $option['type'];
			$args['attributes']['data-setting-searchable'] = ! empty( $option['searchable'] ) ? 'true' : null;
			$ui->select( $args );
		} elseif ( 'radio' === $option['type'] || 'checkboxes' === $option['type'] ) {
			$args['type']    = $option['type'];
			$args['options'] = $option['options'];
			$ui->choice_group( $args );
		} elseif ( 'textarea' === $option['type'] ) {
			$ui->textarea( $args );
		} elseif ( in_array( $option['type'], $input_types, true ) ) {
			$args['type'] = $option['type'];
			unset( $args['attributes']['multiple'] );
			$ui->input( $args );
		} elseif ( 'editor' === $option['type'] ) {
			echo '<div class="logical-forms-settings-field">';
			$ui->label( $args );
			$editor_settings                   = [ 'textarea_name' => $args['name'] ];
			$editor_option                     = $option;
			$editor_option['owned_attributes'] = $args['attributes'];

			if ( 'builder' === ( $context['surface'] ?? '' ) ) {
				$editor_settings['tinymce']         = [ 'wp_skip_init' => true ];
				$editor_settings['textarea_rows']   = 10;
				$editor_settings['media_buttons']   = current_user_can( 'upload_files' ) && 'false' !== ( $option['attributes']['data-editor-media'] ?? '' );
				$editor_option['owned_attributes'] += [
					'data-builder-editor' => 'true',
					'data-editor-code'    => __( 'Code', 'logical-forms' ),
				];
			}

			SettingEditor::render( (string) $args['value'], $args['id'], $editor_settings, $editor_option );
			echo '</div>';
		} else {
			$html = self::render_custom( $args, $option, array_replace( $context, [ 'ui' => $ui ] ) );

			if ( is_wp_error( $html ) ) {
				$ui->notice( $html->get_error_message(), 'warning' );
			} else {
				$surface = $context['surface'] ?? '';

				if ( 'form-settings' === $surface || 'site-settings' === $surface ) {
					self::enqueue();
				}

				echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Registered PHP adapters must escape their output.
			}
		}
	}

	/**
	 * Convert only declared HTTP settings through their control adapters.
	 *
	 * @param array $input  Unslashed request settings.
	 * @param array $schema Prepared declarations.
	 *
	 * @return array|\WP_Error Native settings; domain validation still follows.
	 */
	public static function submitted( array $input, array $schema ) {
		if ( array_diff( array_keys( $input ), array_keys( $schema ) ) ) {
			return Schema::error( __( 'Unknown setting.', 'logical-forms' ) );
		}

		foreach ( $schema as $key => $option ) {
			if ( ! self::supports( $option['type'] ) ) {
				return Schema::error( __( 'A settings editor is unavailable. Saved values are retained.', 'logical-forms' ) );
			}

			if ( ! array_key_exists( $key, $input ) && 'checkbox' !== $option['type'] && 'toggle' !== $option['type'] ) {
				continue;
			}

			$value = self::submitted_value( $input[ $key ] ?? null, $option );

			if ( is_wp_error( $value ) ) {
				return new \WP_Error( 'logical_forms_settings_invalid', $value->get_error_message(), [ 'fields' => [ $key => $value->get_error_message() ] ] );
			}

			$input[ $key ] = $value;
		}

		return $input;
	}

	/**
	 * Custom adapters keyed by control type.
	 *
	 * @var array
	 */
	private static array $controls = [];

	/**
	 * Register an escaped renderer and an unslashed HTTP-input converter.
	 *
	 * @param string   $type      Unique control name.
	 * @param callable $render    Returns HTML from UI arguments, declaration and context.
	 * @param callable $submitted Returns a native value or WP_Error from raw input and declaration.
	 *
	 * @return true|\WP_Error Registration result.
	 */
	public static function register( string $type, callable $render, callable $submitted ) {
		return self::register_adapter(
			$type,
			[
				'render'    => $render,
				'submitted' => $submitted,
			]
		);
	}

	/**
	 * Register an ordered group of controls for one setting's native editor.
	 *
	 * @param string   $type      Unique control name.
	 * @param callable $describe Returns editor items from the current value and surface context.
	 * @param callable $submitted Converts unslashed input to the setting's native value.
	 *
	 * @return true|\WP_Error Registration result.
	 */
	public static function register_group( string $type, callable $describe, callable $submitted ) {
		return self::register_adapter(
			$type,
			[
				'describe'  => $describe,
				'submitted' => $submitted,
			]
		);
	}

	/**
	 * Register an adapter without replacing a built-in or another provider's control.
	 *
	 * @param string $type Unique control name.
	 * @param array  $adapter Renderer or group declaration and its submission callback.
	 *
	 * @return true|\WP_Error Registration result.
	 */
	private static function register_adapter( string $type, array $adapter ) {
		if ( ! Schema::valid_key( $type ) || 'password' === $type || self::native( $type ) || isset( self::$controls[ $type ] ) ) {
			return Schema::error( __( 'Invalid or duplicate settings control.', 'logical-forms' ) );
		}

		self::$controls[ $type ] = $adapter;
		return true;
	}

	/**
	 * Withdraw a custom control from the current request.
	 *
	 * @param string $type Custom control name.
	 *
	 * @return void
	 */
	public static function unregister( string $type ): void {
		unset( self::$controls[ $type ] );
	}

	/**
	 * Identify built-in setting control contracts.
	 *
	 * @param string $type Control identity.
	 *
	 * @return bool Whether core owns the type.
	 */
	public static function native( string $type ): bool {
		return Schema::native_control( $type );
	}

	/**
	 * Check whether an admin surface has an adapter, independently of headless APIs.
	 *
	 * @param string $type Control name.
	 *
	 * @return bool Whether editing is supported.
	 */
	public static function supports( string $type ): bool {
		return self::native( $type ) || isset( self::$controls[ $type ] );
	}

	/**
	 * Check support for a stand-alone setting outside the field builder.
	 *
	 * @param string $type Control name.
	 *
	 * @return bool Whether the shared renderer and submission adapter can handle it.
	 */
	public static function reusable( string $type ): bool {
		return 'choices' !== $type && 'choice_defaults' !== $type && self::supports( $type );
	}

	/**
	 * Render custom HTML; the trusted adapter owns escaping its output.
	 *
	 * @param array $args    Owned ID/name/attributes and current value.
	 * @param array $option  Complete declaration including extension metadata.
	 * @param array $context Surface and scoped UI helpers.
	 *
	 * @return string|\WP_Error Escaped HTML or unavailable-adapter error.
	 */
	public static function render_custom( array $args, array $option, array $context ) {
		try {
			$render = self::$controls[ $option['type'] ]['render'] ?? null;
			$html   = $render ? call_user_func( $render, $args, $option, $context ) : null;
			return is_string( $html ) ? $html : Schema::error( __( 'This settings editor is unavailable. Saved values are retained.', 'logical-forms' ) );
		} catch ( \Throwable $failure ) {
			return Schema::error( __( 'This settings editor could not render. Saved values are retained.', 'logical-forms' ) );
		}
	}

	/**
	 * Convert transport strings without changing the native PHP API contract.
	 *
	 * @param mixed $raw    Unslashed input; null means absent.
	 * @param array $option Valid declaration.
	 *
	 * @return mixed Native value or WP_Error.
	 */
	public static function submitted_value( $raw, array $option ) {
		try {
			if ( isset( self::$controls[ $option['type'] ] ) ) {
				return call_user_func( self::$controls[ $option['type'] ]['submitted'], $raw, $option );
			}

			if ( ! self::native( $option['type'] ) ) {
				return Schema::error( __( 'This settings editor is unavailable. Saved values are retained.', 'logical-forms' ) );
			}

			if ( 'checkbox' === $option['type'] || 'toggle' === $option['type'] ) {
				$allowed = [
					'0',
					'1',
				];

				return null === $raw ? false : ( in_array( $raw, $allowed, true ) ? '1' === $raw : Schema::error( __( 'Invalid checkbox value.', 'logical-forms' ) ) );
			}

			if ( Schema::list_control( $option['type'] ) && '' === $raw ) {
				return [];
			}

			if ( 'integer' === $option['value_type'] && is_string( $raw ) ) {
				$integer = filter_var( $raw, FILTER_VALIDATE_INT );
				return false !== $integer ? $integer : Schema::error( __( 'Enter an integer value.', 'logical-forms' ) );
			}

			if ( 'number' === $option['value_type'] && is_string( $raw ) ) {
				$number = filter_var( $raw, FILTER_VALIDATE_FLOAT );
				return false !== $number && is_finite( $number ) ? $number : Schema::error( __( 'Enter a finite number.', 'logical-forms' ) );
			}

			return $raw;
		} catch ( \Throwable $failure ) {
			return Schema::error( __( 'This settings input could not be read. Nothing was saved.', 'logical-forms' ) );
		}
	}

	/**
	 * Prepare native UI attributes while retaining adapter-owned identities.
	 *
	 * Event handlers, inline styles and form overrides are not presentation metadata.
	 * The UI renderer still owns final escaping and accessibility associations.
	 *
	 * @param array $attributes Valid declaration attributes.
	 * @param array $owned Adapter-owned bindings applied last.
	 *
	 * @return array Supported scalar attributes.
	 */
	public static function attributes( array $attributes, array $owned = [] ): array {
		$allowed  = [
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
		$reserved = [
			'data-settings-ui-searchable',
			'data-setting-key',
			'data-field-key',
			'data-value-type',
			'data-choices-editor',
			'data-choice-field',
			'data-choice-default-attributes',
			'data-confirmation-settings',
			'data-notification-settings',
		];
		$result   = [];

		foreach ( $attributes as $name => $value ) {
			if (
				! is_string( $name )
				|| in_array( $name, $reserved, true )
				|| ( ! in_array( $name, $allowed, true ) && ! preg_match( '/^(?:data|aria)-[a-z][a-z0-9_-]*$/D', $name ) )
				|| ! is_scalar( $value )
			) {
				continue;
			}

			$result[ $name ] = $value;
		}

		return array_replace( $result, $owned );
	}
}
