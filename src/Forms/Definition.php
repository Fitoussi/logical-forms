<?php
/**
 * One server-side form-definition contract for the editor and public PHP API.
 *
 * @package LogicalForms\Forms
 */

namespace LogicalForms\Forms;

use LogicalForms\Settings\Schema;
use LogicalForms\Fields\Registry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Validate field settings and explicit rows without owning UI or persistence.
 */
final class Definition {

	/**
	 * Current document format, independent of database and edit versions.
	 *
	 * @var int
	 */
	const VERSION = 5;

	/**
	 * Shared field lifecycle.
	 *
	 * @var Registry
	 */
	private Registry $fields;

	/**
	 * Shared action providers; reads never invoke them.
	 *
	 * @var \LogicalForms\Actions\Registry
	 */
	private \LogicalForms\Actions\Registry $actions;

	/**
	 * Receive the registered field lifecycle.
	 *
	 * @param Registry                            $fields Field settings validator.
	 * @param \LogicalForms\Actions\Registry|null $actions Shared action providers.
	 */
	public function __construct( Registry $fields, ?\LogicalForms\Actions\Registry $actions = null ) {
		$this->fields  = $fields;
		$this->actions = $actions ?? \LogicalForms\Actions\Registry::core();
	}

	/**
	 * Prepare one field through the same lifecycle before allocating its identity.
	 *
	 * @param array $field Candidate instance.
	 *
	 * @return array|\WP_Error Canonical field or validation failure.
	 */
	public function field( array $field ) {
		$instance = $this->fields->create( 0, $field );
		return is_wp_error( $instance ) ? $instance : $instance->to_array();
	}

	/**
	 * Inspect references without invoking response execution.
	 *
	 * @param string $type Registered type.
	 * @param array  $settings Saved configuration.
	 *
	 * @return array Referenced field IDs.
	 */
	public function action_references( string $type, array $settings ): array {
		$instance = $this->actions->create(
			[
				'type'     => $type,
				'settings' => $settings,
			]
		);
		return is_wp_error( $instance ) ? [] : $instance->references();
	}

	/**
	 * Resolve defaults and enforce field/row references before any write.
	 *
	 * @param array      $input Candidate document with fields, layout, settings and actions.
	 * @param array|null $previous Prior definition for retained provider configuration.
	 * @param array      $form Candidate root metadata.
	 * @param bool       $portable Whether to retain unavailable options on an imported or copied form.
	 *
	 * @return array|\WP_Error Canonical definition or associated errors.
	 */
	public function prepare( array $input, ?array $previous = null, array $form = [], bool $portable = false ) {
		$allowed_input_keys = [
			'fields',
			'layout',
			'settings',
			'actions',
		];

		if (
			array_diff( array_keys( $input ), $allowed_input_keys )
			|| ! isset( $input['fields'], $input['layout'] )
			|| ! is_array( $input['fields'] )
			|| ! is_array( $input['layout'] )
			|| ! is_array( $input['layout']['rows'] ?? null )
			|| ! array_is_list( $input['layout']['rows'] )
		) {
			return $this->error( __( 'Invalid form definition.', 'logical-forms' ) );
		}

		$fields    = [];
		$instances = [];
		$errors    = [];

		foreach ( $input['fields'] as $key => $field ) {
			if ( ! FieldIds::valid( $key ) || ! is_array( $field ) ) {
				return $this->error( __( 'Invalid field identity or configuration.', 'logical-forms' ) );
			}

			$prepared = $this->fields->prepare_configuration( $key, $field, $previous['fields'] ?? [], $portable );

			if ( is_wp_error( $prepared ) ) {
				$data           = $prepared->get_error_data();
				$errors[ $key ] = [
					'message'  => $prepared->get_error_message(),
					'settings' => is_array( $data ) && is_array( $data['fields'] ?? null ) ? $data['fields'] : [],
				];
			} else {
				$fields[ $key ]    = $prepared['field'];
				$instances[ $key ] = $prepared['instance'];
			}
		}

		if ( ! $errors ) {
			try {
				/**
				 * Validate settings that depend on other fields in the same form.
				 *
				 * @param array $errors Field-ID map of message and keyed settings errors.
				 * @param array $fields Normalized field configurations keyed by field ID.
				 */
				$errors = apply_filters( 'logical_forms_form_field_settings_errors', $errors, $fields );
			} catch ( \Throwable $failure ) {
				return $this->error( __( 'An extension could not validate the field settings.', 'logical-forms' ) );
			}

			if ( ! is_array( $errors ) ) {
				return $this->error( __( 'An extension returned invalid field settings errors.', 'logical-forms' ) );
			}
		}

		if ( $errors ) {
			return new \WP_Error(
				'logical_forms_fields_invalid',
				__( 'Check the highlighted field options.', 'logical-forms' ),
				[
					'status' => 400,
					'fields' => $errors,
				]
			);
		}

		$limits = $this->fields->validate_instance_limits( $fields );

		if ( is_wp_error( $limits ) ) {
			return $limits;
		}

		$layout = Layout::prepare( $input['layout'], $fields, $instances );

		if ( is_wp_error( $layout ) ) {
			return $layout;
		}

		$order      = \LogicalForms\Conditions::order( $instances, $layout );
		$repetition = \LogicalForms\Fields\Repeater::validate_children( $instances, $layout );

		if ( is_wp_error( $repetition ) ) {
			return $repetition;
		}

		if ( is_wp_error( $order ) ) {
			return $order;
		}

		$settings = array_key_exists( 'settings', $input ) ? $input['settings'] : [];

		if ( ! is_array( $settings ) ) {
			return $this->error( __( 'Invalid form settings.', 'logical-forms' ) );
		}

		$settings = Settings::prepare( $settings );

		if ( is_wp_error( $settings ) ) {
			return $settings;
		}

		$core     = Settings::core_keys();
		$document = [
			'fields'   => $fields,
			'layout'   => $layout,
			'settings' => $settings,
		];
		$groups   = SettingsRegistry::prepare(
			array_diff_key( $settings, $core ),
			null === $previous ? null : array_diff_key( $previous['settings'], $core ),
			array_replace( $form, [ 'definition' => $document ] )
		);

		if ( is_wp_error( $groups ) ) {
			return $groups;
		}

		$document['settings'] = array_intersect_key( $settings, $core ) + $groups;

		$pages = Pages::validate( $instances, $layout, $settings['pagination'] ?? [] );

		if ( ! is_wp_error( $pages ) ) {
			$pages = \LogicalForms\Fields\Captcha::validate_form( $instances, $layout, $settings['pagination'] ?? [] );
		}

		if ( is_wp_error( $pages ) ) {
			return $pages;
		}

		if ( $previous && ! array_key_exists( 'actions', $input ) ) {
			return $this->error( __( 'The retained action collection is required when replacing a form definition.', 'logical-forms' ) );
		}

		$collection = array_key_exists( 'actions', $input ) ? $input['actions'] : \LogicalForms\Actions\Configuration::defaults();

		if ( ! is_array( $collection ) ) {
			return $this->error( __( 'Invalid action collection.', 'logical-forms' ) );
		}

		$document['actions'] = \LogicalForms\Actions\Configuration::prepare(
			$this->actions,
			$collection,
			array_replace(
				$form,
				[ 'definition' => $document ]
			),
			$previous['actions'] ?? null
		);
		return is_wp_error( $document['actions'] ) ? $document['actions'] : $document;
	}

	/**
	 * Check saved structure without running or requiring field providers.
	 *
	 * @param mixed $document Decoded saved definition.
	 *
	 * @return bool Whether the editor can safely project its structure.
	 */
	public static function readable( $document ): bool {
		if (
			! is_array( $document )
			|| ! isset( $document['fields'], $document['layout']['rows'], $document['settings'] )
			|| ! is_array( $document['fields'] )
			|| ! is_array( $document['layout']['rows'] )
			|| ! array_is_list( $document['layout']['rows'] )
			|| ! is_array( $document['settings'] )
		) {
			return false;
		}

		// Presentation settings have defaults; adding an option must not invalidate
		// a saved document or require rewriting it during an ordinary read.
		// Public projection separately omits unrelated private settings.
		$core     = Settings::core_keys();
		$settings = array_intersect_key( $document['settings'], $core );
		$groups   = array_filter( array_diff_key( $document['settings'], $core ), 'is_array' );
		unset( $settings['pagination'] );

		if ( ! \LogicalForms\Actions\Configuration::readable( $document['actions'] ?? null ) || ! SettingsRegistry::readable( $groups ) || is_wp_error( Settings::prepare( $settings ) ) ) {
			return false;
		}

		foreach ( $document['fields'] as $key => $field ) {
			if (
				! FieldIds::valid( $key )
				|| ! is_array( $field )
				|| ! is_string( $field['type'] ?? null )
				|| ! is_array( $field['settings'] ?? null )
				|| ! is_string( $field['settings']['label'] ?? null )
				|| ! is_array( $field['conditional_logic'] ?? null )
			) {
				return false;
			}
		}

		return ! is_wp_error( Layout::prepare( $document['layout'], $document['fields'], null, true ) );
	}

	/**
	 * Encode maps as objects, including the empty field catalog.
	 *
	 * @param array $definition Prepared definition.
	 *
	 * @return string|false JSON document or encoding failure.
	 */
	public static function json( array $definition ) {
		$definition['fields']           = (object) $definition['fields'];
		$definition['layout']['groups'] = (object) $definition['layout']['groups'];

		if ( isset( $definition['actions']['items'] ) ) {
			$definition['actions']['items'] = (object) $definition['actions']['items'];
		}

		return wp_json_encode( $definition, JSON_UNESCAPED_UNICODE );
	}

	/**
	 * Return a predictable definition error.
	 *
	 * @param string $message Safe diagnostic.
	 *
	 * @return \WP_Error Failure with HTTP context for transport adapters.
	 */
	private function error( string $message ): \WP_Error {
		return new \WP_Error(
			'logical_forms_definition_invalid',
			$message,
			[
				'status' => 400,
			]
		);
	}
}
