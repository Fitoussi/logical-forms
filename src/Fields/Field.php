<?php
/**
 * Configured field identity, settings and shared value/rendering lifecycle.
 *
 * @package LogicalForms\Fields
 */

namespace LogicalForms\Fields;

use LogicalForms\Admin\Dashboard\UI\Controls as UI;
use LogicalForms\Admin\Forms\Builder\ChoicesEditor;
use LogicalForms\Admin\SettingControls;
use LogicalForms\Admin\ProPreview;
use LogicalForms\Conditions;
use LogicalForms\Forms\FieldIds;
use LogicalForms\Forms\Identifier;
use LogicalForms\Messages;
use LogicalForms\Settings\Schema;

// phpcs:disable Generic.CodeAnalysis.UnusedFunctionParameter -- Base extension methods declare context for subclasses.

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Own one configured field; entry services retain persistence and form orchestration.
 */
abstract class Field {

	/**
	 * Stable field type.
	 *
	 * @var string
	 */
	protected string $type = '';

	/**
	 * Fallback type title; translated titles may override get_title.
	 *
	 * @var string
	 */
	protected string $title = '';

	/**
	 * Decorative icon CSS classes; extensions may use their own loaded library.
	 *
	 * @var string
	 */
	protected string $icon = 'logical-forms-icon-text';

	/**
	 * Builder palette category, independent of saved values and edition.
	 *
	 * @var string
	 */
	protected string $category = 'basic';

	/**
	 * Builder order within the category; lower numbers appear first.
	 *
	 * @var int
	 */
	protected int $priority = 100;

	/**
	 * Native submitted-value contract.
	 *
	 * @var string
	 */
	protected string $value_type = 'string';

	/**
	 * Search projection kind.
	 *
	 * @var string
	 */
	protected string $value_kind = 'text';

	/**
	 * Display-only fields render configuration without collecting an entry value.
	 *
	 * @var bool
	 */
	protected bool $display_only = false;

	/**
	 * Require a standalone twelve-column layout row.
	 *
	 * @var bool
	 */
	protected bool $full_row = false;

	/**
	 * Maximum configured fields of this type per form; zero means unlimited.
	 *
	 * @var int
	 */
	protected int $max_instances = 0;

	/**
	 * Numeric form-local ID, or a development preview key.
	 *
	 * @var int|string
	 */
	protected $id = 0;

	/**
	 * Configured label, validated before factory publication.
	 *
	 * @var mixed
	 */
	protected $label = '';

	/**
	 * Configured settings excluding the authoritative label property.
	 *
	 * @var array
	 */
	protected array $settings = [];

	/**
	 * Candidate configuration retained only until settings preparation.
	 *
	 * @var array
	 */
	protected array $input = [];

	/**
	 * Registered setting declarations reused by configured builder rendering.
	 *
	 * @var array
	 */
	protected array $settings_fields = [];

	/**
	 * Shared applicability, separate from provider-specific settings.
	 *
	 * @var array
	 */
	protected array $conditional_logic = [];

	/**
	 * Browser equivalent of the provider's source-value normalization.
	 *
	 * @var string
	 */
	protected string $condition_normalization = 'none';

	/**
	 * Bind local configuration without hooks, database access or submitted values.
	 *
	 * @param int|string $id    Form-local identity.
	 * @param array      $field Candidate configuration; Registry validates before publication.
	 */
	public function __construct( $id = 0, array $field = [] ) {
		$this->id                = Identifier::coerce( $id );
		$this->type              = $field['type'] ?? $this->type;
		$this->input             = $field;
		$this->conditional_logic = is_array( $field['conditional_logic'] ?? null ) ? $field['conditional_logic'] : [];
		$this->set_settings( $field['settings'] ?? [] );
	}

	/**
	 * Return this configured field identity.
	 *
	 * @return int|string Field ID.
	 */
	public function get_id() {
		return $this->id;
	}

	/**
	 * Return the stable field type.
	 *
	 * @return string Type identity.
	 */
	public function get_type(): string {
		return $this->type;
	}

	/**
	 * Return the intrinsic Add fields category.
	 *
	 * @return string Category key, including extension-owned keys.
	 */
	public function get_category(): string {
		return $this->category;
	}

	/**
	 * Return the intrinsic Add fields priority within its category.
	 *
	 * @return int Builder display order, independent of provider registration.
	 */
	public function get_priority(): int {
		return $this->priority;
	}

	/**
	 * Read an optional internal label without changing the visitor-facing label.
	 *
	 * @return string Administrative label, configured label or type and identity.
	 */
	public function get_admin_label(): string {
		$label = $this->get_setting( 'admin_label', '' );

		if ( is_string( $label ) && '' !== trim( $label ) ) {
			return $label;
		}

		$label = $this->get_setting( 'label', '' );
		return '' !== trim( $label ) ? $label : $this->get_title() . ( $this->id ? ' #' . $this->id : '' );
	}

	/**
	 * Return the type title used in the field palette.
	 *
	 * @return string Type title, independent of the configured label.
	 */
	public function get_title(): string {
		return $this->title;
	}

	/**
	 * Return the icon classes independently of saved field settings.
	 *
	 * @return string Space-separated CSS classes.
	 */
	public function get_icon(): string {
		return $this->icon;
	}

	/**
	 * Collect intrinsic metadata and setting declarations without duplicate state.
	 *
	 * @return array Native type declaration.
	 */
	public function definition(): array {
		return [
			'type'              => $this->type,
			'label'             => $this->get_title(),
			'icon'              => $this->get_icon(),
			'category'          => $this->get_category(),
			'priority'          => $this->get_priority(),
			'value_type'        => $this->value_type,
			'value_kind'        => $this->value_kind,
			'display_only'      => $this->is_display_only(),
			'sensitive'         => $this->is_sensitive(),
			'full_row'          => $this->is_full_row(),
			'max_instances'     => $this->get_max_instances(),
			'supports_children' => $this->supports_children(),
			'settings'          => $this->get_settings_fields(),
		];
	}

	/**
	 * Report whether submission and entry services must skip value processing.
	 *
	 * @return bool Whether this field only displays configured content.
	 */
	public function is_display_only(): bool {
		return $this->display_only;
	}

	/**
	 * Keep credentials outside ordinary answers, hooks and persistence.
	 *
	 * @return bool Whether this field uses request-only secret processing.
	 */
	public function is_sensitive(): bool {
		return false;
	}

	/**
	 * Report container capability independently of semantic fieldsets.
	 *
	 * @return bool Whether this field owns child layout rows.
	 */
	public function supports_children(): bool {
		return false;
	}

	/**
	 * Opt simple providers into the first repeating-row lifecycle.
	 *
	 * @return bool Whether this provider supports repeated native controls.
	 */
	public function supports_repeater(): bool {
		return false;
	}

	/**
	 * Report intrinsic row geometry without putting grid settings on the field.
	 *
	 * @return bool Whether placement must use a complete row.
	 */
	public function is_full_row(): bool {
		return $this->full_row;
	}

	/**
	 * Return the intrinsic per-form limit, including fields in pages and Sections.
	 *
	 * @return int Maximum configured instances, or zero for unlimited.
	 */
	public function get_max_instances(): int {
		return $this->max_instances;
	}

	/**
	 * Decide whether an input has a visible frontend label and control wrapper.
	 *
	 * @return bool Whether to render ordinary input presentation.
	 */
	protected function has_input_label(): bool {
		return ! $this->is_display_only();
	}

	/**
	 * Declare the settings available to this field type.
	 *
	 * @return array Setting declarations; custom fields may extend them.
	 */
	public function get_settings_fields(): array {
		return $this->common_settings( $this->get_title() );
	}

	/**
	 * Read a configured setting without exposing mutable shared state.
	 *
	 * @param string $key     Setting key.
	 * @param mixed  $fallback Fallback for an absent setting.
	 *
	 * @return mixed Native setting value.
	 */
	public function get_setting( string $key, $fallback = null ) {
		return 'label' === $key ? $this->label : ( $this->settings[ $key ] ?? $fallback );
	}

	/**
	 * Opt a scalar provider into the shared No duplicates rule.
	 *
	 * @return bool Whether the provider defines meaningful scalar equality.
	 */
	public function supports_unique_values(): bool {
		return false;
	}

	/**
	 * Opt a provider into initial dynamic population without changing submissions.
	 *
	 * @return bool Whether this provider can normalize an initial candidate.
	 */
	public function supports_prefill(): bool {
		return false;
	}

	/**
	 * Describe available initial sources without reading request or visitor data.
	 *
	 * @return array Source keys and translated settings labels.
	 */
	public function get_prefill_sources(): array {
		$sources = [
			'none'      => __( 'Disabled', 'logical-forms' ),
			'parameter' => __( 'Parameter', 'logical-forms' ),
		];

		if ( 'object' !== $this->value_type ) {
			$sources['current_user'] = __( 'Current user', 'logical-forms' );
		}

		return $sources;
	}

	/**
	 * List supported properties of the current visitor, never arbitrary user meta.
	 *
	 * @return array WordPress property keys and settings labels.
	 */
	public function get_prefill_user_properties(): array {
		return [
			'user_email'   => __( 'Email', 'logical-forms' ),
			'first_name'   => __( 'First name', 'logical-forms' ),
			'last_name'    => __( 'Last name', 'logical-forms' ),
			'display_name' => __( 'Display name', 'logical-forms' ),
			'user_login'   => __( 'Username', 'logical-forms' ),
			'ID'           => __( 'User ID', 'logical-forms' ),
			'user_url'     => __( 'Website', 'logical-forms' ),
		];
	}

	/**
	 * Normalize an initial value without Required, uniqueness or submission hooks.
	 *
	 * @param mixed $raw Unslashed candidate from a source or prefill filter.
	 *
	 * @return mixed Canonical value or a provider error.
	 */
	public function normalize_prefill_value( $raw ) {
		if ( ! $this->accepts_input( $raw ) ) {
			return new \WP_Error( 'logical_forms_prefill_shape', __( 'The initial value has an unsupported shape.', 'logical-forms' ) );
		}

		return $this->normalize_value( $raw );
	}

	/**
	 * Declare population controls through the ordinary field settings contract.
	 *
	 * @return array Native declarations, empty for providers that have not opted in.
	 */
	protected function prefill_settings(): array {
		if ( ! $this->supports_prefill() ) {
			return [];
		}

		$settings = [
			'prefill_source'    => $this->select_setting(
				[
					'label'   => __( 'Dynamic population', 'logical-forms' ),
					'group'   => 'advanced',
					'default' => 'none',
					'options' => $this->get_prefill_sources(),
					'tooltip' => __( 'Set an initial value when the form opens. Your configured default is the fallback. Submitted values, including cleared inputs, are never replaced.', 'logical-forms' ),
				]
			),
			'prefill_parameter' => $this->text_setting(
				[
					'label'   => __( 'Parameter name', 'logical-forms' ),
					'group'   => 'advanced',
					'rules'   => [ 'max_length' => 100 ],
					'tooltip' => __( 'For example, lf_topic. Use a letter followed by letters, digits or underscores. URL and embed values use this name; it does not change the field ID.', 'logical-forms' ),
				]
			),
		];

		if ( 'object' !== $this->value_type && isset( $this->get_prefill_sources()['current_user'] ) ) {
			$settings['prefill_user_property'] = $this->select_setting(
				[
					'label'   => __( 'User property', 'logical-forms' ),
					'group'   => 'advanced',
					'default' => 'user_email',
					'options' => $this->get_prefill_user_properties(),
					'tooltip' => __( 'Use the current visitor’s WordPress profile. Logged-out visitors keep the configured default. The value remains editable and is not proof of identity.', 'logical-forms' ),
				]
			);
		}

		if ( 'name' === $this->type ) {
			$settings['prefill_source']['tooltip'] .= ' ' . __( 'Current user fills enabled first and last name inputs from the visitor’s WordPress profile; the middle input keeps its configured default.', 'logical-forms' );
		}

		return $settings;
	}

	/**
	 * Check the active population binding independently of provider settings.
	 *
	 * @param array $settings Prepared native settings.
	 *
	 * @return true|\WP_Error Active source configuration outcome.
	 */
	private function validate_prefill_settings( array $settings ) {
		if ( ! $this->supports_prefill() || 'internal' === ( $settings['visibility'] ?? 'visible' ) ) {
			return true;
		}

		$source = $settings['prefill_source'] ?? 'none';
		$errors = [];

		if ( ! isset( $this->get_prefill_sources()[ $source ] ) ) {
			$errors['prefill_source'] = __( 'Choose an available population source.', 'logical-forms' );
		}

		if ( 'parameter' === $source && ! preg_match( '/^[A-Za-z][A-Za-z0-9_]{0,99}$/D', $settings['prefill_parameter'] ?? '' ) ) {
			$errors['prefill_parameter'] = __( 'Enter a parameter name using a letter followed by letters, digits or underscores.', 'logical-forms' );
		}

		if ( 'current_user' === $source && 'object' !== $this->value_type && ! isset( $this->get_prefill_user_properties()[ $settings['prefill_user_property'] ?? '' ] ) ) {
			$errors['prefill_user_property'] = __( 'Choose a supported current-user property.', 'logical-forms' );
		}

		return $errors ? new \WP_Error( 'logical_forms_settings_invalid', reset( $errors ), [ 'fields' => $errors ] ) : true;
	}

	/**
	 * Describe indexed candidates without querying or changing the stored value.
	 *
	 * @param string $value Canonical scalar value.
	 *
	 * @return array Comparison kind, component and candidate values.
	 */
	public function get_duplicate_comparison( string $value ): array {
		return [
			'kind'      => 'number' === $this->value_kind ? 'number' : 'text',
			'component' => '',
			'values'    => [ $value ],
		];
	}

	/**
	 * Verify a candidate when a provider uses a broader index projection.
	 *
	 * @param string $value Canonical submitted value.
	 * @param string $candidate Existing canonical value.
	 *
	 * @return bool Whether the projected candidate is equivalent.
	 */
	public function duplicate_values_match( string $value, string $candidate ): bool {
		return $value === $candidate;
	}

	/**
	 * Declare uniqueness independently of Required and display formatting.
	 *
	 * @return array Native settings, or no controls for unsupported providers.
	 */
	protected function unique_settings(): array {
		if ( ! $this->supports_unique_values() || ! has_filter( 'logical_forms_check_duplicate_values' ) ) {
			return [];
		}

		return [
			'unique'            => $this->checkbox_setting(
				[
					'label'   => __( 'No duplicates', 'logical-forms' ),
					'tooltip' => __( 'Prevent this field’s value from being used in another accepted entry for this form. Blank values are allowed unless Required is enabled.', 'logical-forms' ),
				]
			),
			'duplicate_message' => $this->text_setting(
				[
					'label'   => __( 'Duplicate value message', 'logical-forms' ),
					'group'   => 'advanced',
					'tooltip' => __( 'Leave blank to use the default duplicate value message.', 'logical-forms' ),
					'rules'   => [ 'max_length' => 1000 ],
				]
			),
		];
	}

	/**
	 * Return static presentation independently of conditional applicability.
	 *
	 * @return string Visible, hidden or internal mode.
	 */
	public function get_visibility(): string {
		return $this->get_setting( 'visibility', 'visible' );
	}

	/**
	 * Collect configured values from their authoritative properties.
	 *
	 * @return array Native configuration values.
	 */
	public function get_settings(): array {
		return [ 'label' => $this->label ] + $this->settings;
	}

	/**
	 * Export the existing stored field shape; its ID remains the outer map key.
	 *
	 * @return array Native field data without executable object state.
	 */
	public function to_array(): array {
		return [
			'type'              => $this->type,
			'settings'          => $this->get_settings(),
			'conditional_logic' => $this->get_conditional_logic(),
		];
	}

	/**
	 * Read the configured conditional group without loading submitted values.
	 *
	 * @return array Native group.
	 */
	public function get_conditional_logic(): array {
		return $this->conditional_logic ? $this->conditional_logic : Conditions::defaults();
	}

	/**
	 * Describe supported comparison sources using this configured field's inputs.
	 *
	 * @return array Source metadata; an empty-string key is the whole field, [] means no sources.
	 */
	public function get_condition_inputs(): array {
		if ( $this->is_display_only() || $this->is_sensitive() ) {
			return [];
		}

		$type = 'number' === $this->value_kind ? 'number' : 'text';

		if ( 'object' === $this->value_type ) {
			$type = 'compound';
		} elseif ( isset( $this->settings['choices'] ) ) {
			$type = 'string_list' === $this->value_type ? 'multiple' : 'choice';
		}

		$inputs = [
			'' => [
				'label'         => $this->label,
				'type'          => $type,
				'choices'       => $this->settings['choices'] ?? [],
				'normalization' => $this->condition_normalization,
			],
		];

		foreach ( $this->get_inputs() as $key => $input ) {
			if ( $input['enabled'] ) {
				$inputs[ $key ] = [
					'label'         => $input['label'],
					'type'          => 'text',
					'normalization' => $this->condition_normalization,
				];
			}
		}

		return $inputs;
	}

	/**
	 * Adapt an available normalized value without formatting it or loading an entry.
	 *
	 * @param mixed  $value Normalized source value supplied by the caller.
	 * @param string $input Optional named input.
	 *
	 * @return mixed Native comparison value.
	 */
	public function get_condition_value( $value, string $input = '' ) {
		return '' === $input ? $value : ( $value[ $input ] ?? '' );
	}

	/**
	 * Bind settings with one authoritative configured label.
	 *
	 * @param array $settings Candidate or canonical settings.
	 *
	 * @return void
	 */
	protected function set_settings( array $settings ): void {
		$this->label = $settings['label'] ?? '';
		unset( $settings['label'] );
		$this->settings = $settings;
	}

	/**
	 * Apply native defaults and validate settings independently of admin controls.
	 *
	 * @param array $definition Cached registered type declaration.
	 *
	 * @return true|\WP_Error Settings preparation outcome.
	 */
	public function prepare( array $definition ) {
		$field  = $this->input;
		$schema = $definition['settings'];
		try {
			$defaults = [];

			foreach ( $schema as $key => $option ) {
				$defaults[ $key ] = $option['default'];
			}

			$settings = $this->normalize_settings( array_replace( $defaults, $field['settings'] ?? [] ) );
			$settings = Schema::values( $settings, $schema, true );
		} catch ( \Throwable $failure ) {
			return new \WP_Error( 'logical_forms_settings_interrupted', __( 'The field could not prepare these settings.', 'logical-forms' ) );
		}

		if ( is_wp_error( $settings ) ) {
			return $settings;
		}

		$prefill = $this->validate_prefill_settings( $settings );

		if ( is_wp_error( $prefill ) ) {
			return $prefill;
		}

		try {
			$result = $this->validate_settings( $settings );
		} catch ( \Throwable $error ) {
			$result = new \WP_Error( 'logical_forms_settings_interrupted', __( 'The field could not validate these options.', 'logical-forms' ) );
		}

		if ( true !== $result ) {
			return is_wp_error( $result ) ? $result : new \WP_Error( 'logical_forms_settings_result', __( 'The field returned an invalid settings-validation result.', 'logical-forms' ) );
		}

		$logic = Conditions::prepare( $field['conditional_logic'] ?? Conditions::defaults() );

		if ( is_wp_error( $logic ) ) {
			return $logic;
		}

		$this->conditional_logic = $logic;
		$this->type              = $definition['type'];
		$this->value_type        = $definition['value_type'];
		$this->value_kind        = $definition['value_kind'];
		$this->set_settings( $settings );
		$this->settings_fields = $schema;
		$this->input           = [];
		return true;
	}

	/**
	 * Check native shape using this field's registered value contract.
	 *
	 * @param mixed $value Candidate value.
	 *
	 * @return bool Whether the value fits.
	 */
	public function accepts_value( $value ): bool {
		return ! $this->is_display_only() && Values::matches( $value, $this->value_type );
	}

	/**
	 * Accept raw input separately from the normalized storage value contract.
	 *
	 * @param mixed $value Submitted or redisplayed candidate.
	 *
	 * @return bool Whether the field can read this native input shape.
	 */
	public function accepts_input( $value ): bool {
		return $this->accepts_value( $value );
	}

	/**
	 * Normalize, require, validate and map one active field value.
	 *
	 * @param mixed $raw   Unslashed field value; the caller supplies the missing empty value.
	 * @param array $form  Optional form context, without invoking submission actions.
	 * @param array $context Optional field_id and operation for shared validation hooks.
	 *
	 * @return array|\WP_Error Field/value/query descriptors or a value error.
	 */
	public function process( $raw, array $form = [], array $context = [] ) {
		if ( $this->is_sensitive() ) {
			return new \WP_Error( 'logical_forms_secret_storage', __( 'Passwords cannot be saved as entry answers.', 'logical-forms' ) );
		}

		if ( $this->is_display_only() ) {
			return new \WP_Error( 'logical_forms_display_only', __( 'This field does not store a value.', 'logical-forms' ) );
		}

		try {
			$value = $this->normalize_value( $raw );
			return is_wp_error( $value ) ? $this->validation_error( $value ) : $this->process_normalized( $value, $form, $context );
		} catch ( \Throwable $failure ) {
			return new \WP_Error( 'logical_forms_field_interrupted', __( 'The field could not process this value.', 'logical-forms' ) );
		}
	}

	/**
	 * Validate and project a candidate already normalized by this field once.
	 *
	 * Conditional submission preparation reuses the same candidate that supplied
	 * dependency rules. Ordinary callers should use process() for raw values.
	 *
	 * @param mixed $value Normalized native candidate.
	 * @param array $form Form context.
	 * @param array $context Existing validation-hook context.
	 *
	 * @return array|\WP_Error Validated value and query projections.
	 *
	 * @internal
	 */
	public function process_normalized( $value, array $form = [], array $context = [] ) {
		if ( $this->is_sensitive() ) {
			return new \WP_Error( 'logical_forms_secret_storage', __( 'Passwords cannot be saved as entry answers.', 'logical-forms' ) );
		}

		if ( $this->is_display_only() ) {
			return new \WP_Error( 'logical_forms_display_only', __( 'This field does not store a value.', 'logical-forms' ) );
		}

		$field = $this->to_array();
		try {

			if ( ! $this->accepts_value( $value ) ) {
				return new \WP_Error( 'logical_forms_value_shape', __( 'The field returned a value outside its declared value contract.', 'logical-forms' ) );
			}

			$required = ! empty( $context['submission'] ) && 'internal' === $this->get_visibility() ? true : $this->validate_required( $value );

			if ( true !== $required ) {
				return is_wp_error( $required ) ? $this->validation_error( $required, 'required' ) : new \WP_Error( 'logical_forms_validation_result', __( 'The field returned an invalid required-validation result.', 'logical-forms' ) );
			}

			$result = $this->validate( $value, $form );

			if ( true !== $result ) {
				return is_wp_error( $result ) ? $this->validation_error( $result ) : new \WP_Error( 'logical_forms_validation_result', __( 'The field returned an invalid validation result.', 'logical-forms' ) );
			}

			$rows  = $this->get_query_values( $value );
			$hooks = [ 'logical_forms_field_validation' ];

			if ( isset( $form['id'] ) ) {
				$hooks[] = 'logical_forms_field_validation_' . $form['id'];

				if ( isset( $context['field_id'] ) ) {
					$hooks[] = 'logical_forms_field_validation_' . $form['id'] . '_' . $context['field_id'];
				}
			}

			foreach ( $hooks as $hook ) {
				// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- Fixed logical_forms_field_validation base with optional form/field identifier suffixes.
				$result = apply_filters( $hook, true, $value, $field, $form, $context );

				if ( true !== $result ) {
					return is_wp_error( $result ) ? $result : new \WP_Error( 'logical_forms_validation_result', __( 'The field returned an invalid validation result.', 'logical-forms' ) );
				}
			}

			if ( is_wp_error( $rows ) ) {
				return $rows;
			}

			if ( ! is_array( $rows ) || ! array_is_list( $rows ) ) {
				return new \WP_Error( 'logical_forms_query_shape', __( 'The field returned invalid query descriptors.', 'logical-forms' ) );
			}

			$identities = [];
			$kinds      = [ 'text', 'number' ];

			foreach ( $rows as $row ) {
				if (
					! is_array( $row )
					|| count( $row ) !== 4
					|| ! isset( $row['component'], $row['ordinal'], $row['kind'], $row['value'] )
					|| ! is_string( $row['component'] )
					|| ( '' !== $row['component'] && ! Schema::valid_key( $row['component'] ) )
					|| ! is_int( $row['ordinal'] )
					|| $row['ordinal'] < 0
					|| ! in_array( $row['kind'], $kinds, true )
					|| ! is_string( $row['value'] )
					|| 1 !== preg_match( '//u', $row['value'] )
					|| ( 'number' === $row['kind'] && Decimal::normalize( $row['value'] ) !== $row['value'] )
				) {
					return new \WP_Error( 'logical_forms_query_shape', __( 'The field returned invalid query descriptors.', 'logical-forms' ) );
				}

				$key = $row['component'] . ':' . $row['ordinal'];

				if ( isset( $identities[ $key ] ) ) {
					return new \WP_Error( 'logical_forms_query_shape', __( 'Query descriptor identities must be unique.', 'logical-forms' ) );
				}

				$identities[ $key ] = true;
			}

			return [
				'field'        => $field,
				'value'        => $value,
				'query_values' => $rows,
			];
		} catch ( \Throwable $error ) {
			return new \WP_Error( 'logical_forms_field_interrupted', __( 'The field could not process this value.', 'logical-forms' ) );
		}
	}

	/**
	 * Render a bounded display value using field-owned input markup.
	 *
	 * @param mixed $value   Display value, including a prior string or list.
	 * @param array $context Optional id_prefix, surface, form, error and wrapper_attributes.
	 *
	 * @return string|\WP_Error Label/input/help/error markup or failure.
	 */
	public function render( $value = '', array $context = [] ) {
		$key              = $this->id;
		$field            = $this->to_array();
		$prefix           = $context['id_prefix'] ?? wp_unique_id( 'logical-forms-field-' );
		$surface          = $context['surface'] ?? 'frontend';
		$show_label       = $this->has_input_label() || 'builder_preview' === $surface || ( 'entry_edit' === $surface && $this instanceof Hidden );
		$allowed_surfaces = [
			'frontend',
			'builder_preview',
			'entry_edit',
		];

		if (
			! ( FieldIds::valid( $key ) || Schema::valid_key( $key ) )
			|| ! is_string( $prefix )
			|| ! preg_match( '/^[a-z][a-z0-9_-]*$/D', $prefix )
			|| ! in_array( $surface, $allowed_surfaces, true )
		) {
			return new \WP_Error( 'logical_forms_render_context', __( 'Invalid field render context.', 'logical-forms' ) );
		}

		$wrapper_attributes = $context['wrapper_attributes'] ?? [];

		if ( 'frontend' === $surface && 'internal' === $this->get_visibility() ) {
			return '';
		}

		if ( ! is_array( $wrapper_attributes ) ) {
			return new \WP_Error( 'logical_forms_render_context', __( 'Invalid field wrapper attributes.', 'logical-forms' ) );
		}

		$id           = $prefix . '-' . $key . ( empty( $context['row_id'] ) ? '' : '-' . $context['row_id'] );
		$error        = is_string( $context['error'] ?? null ) ? $context['error'] : '';
		$help         = $this->get_setting( 'help', '' );
		$descriptions = array_merge(
			'' === $help ? [] : [ $id . '-description' ],
			'' === $error ? [] : [ $id . '-error' ]
		);
		$attributes   = [
			'required' => $this->get_setting( 'required', false ),
			'disabled' => 'builder_preview' === $surface,
		];

		if ( '' !== $this->get_setting( 'autocomplete', '' ) ) {
			$attributes['autocomplete'] = $this->get_setting( 'autocomplete' );
		}

		$form = is_array( $context['form'] ?? null ) ? $context['form'] : [];
		try {
			$filtered = apply_filters( 'logical_forms_field_attributes', $attributes, $field, $form, $context );
		} catch ( \Throwable $failure ) {
			return new \WP_Error( 'logical_forms_render_failed', __( 'The field attributes could not be prepared.', 'logical-forms' ) );
		}
		$attributes                     = is_array( $filtered ) ? $filtered : $attributes;
		$attributes['id']               = $id;
		$attributes['name']             = $context['input_name'] ?? 'logical_forms[fields][' . $key . ']';
		$attributes['required']         = $this->get_setting( 'required', false );
		$attributes['disabled']         = 'builder_preview' === $surface;
		$attributes['aria-invalid']     = '' === $error ? null : 'true';
		$attributes['aria-describedby'] = $descriptions ? implode( ' ', $descriptions ) : null;
		try {
			$value           = ! empty( $context['initial'] ) && empty( $context['initial_value_resolved'] ) ? $this->default_value() : $value;
			$value           = $this->accepts_input( $value ) ? $value : $this->empty_value();
			$input           = 'builder_preview' === $surface ? $this->render_builder_input( $value, $attributes, $context ) : $this->render_input( $value, $attributes, $context );
			$group           = $this->is_group();
			$control_classes = array_merge( [ 'logical-forms-control' ], $this->control_classes() );

			foreach ( $control_classes as $class ) {
				if ( ! is_string( $class ) || ! preg_match( '/^[a-zA-Z_][a-zA-Z0-9_-]*$/D', $class ) ) {
					return new \WP_Error( 'logical_forms_render_failed', __( 'Invalid field control classes.', 'logical-forms' ) );
				}
			}

			if ( ! $this->is_display_only() && $show_label ) {
				$input = '<div class="' . esc_attr( implode( ' ', array_unique( $control_classes ) ) ) . '">' . $input . '</div>';
			}
		} catch ( \Throwable $failure ) {
			return new \WP_Error( 'logical_forms_render_failed', __( 'The field could not be rendered.', 'logical-forms' ) );
		}
		$wrapper        = $group ? 'fieldset' : 'div';
		$bindings       = 'builder_preview' === $surface;
		$classes        = 'logical-forms-field logical-forms-field-' . $field['type'];
		$position_kinds = [ 'description', 'validation', 'sub_label' ];

		foreach ( $position_kinds as $kind ) {
			$classes .= ' logical-forms-' . str_replace( '_', '-', $kind ) . '-' . $this->get_text_position( $kind, $context );
		}

		$classes                            .= 'entry_edit' !== $surface && $this->get_setting( 'hide_label', false ) ? ' logical-forms-label-hidden' : '';
		$classes                            .= ' ' . $this->get_setting( 'css_class', '' );
		$wrapper_attributes['class']         = trim( $classes . ' ' . ( is_string( $wrapper_attributes['class'] ?? null ) ? $wrapper_attributes['class'] : '' ) );
		$wrapper_attributes['id']            = $group ? $id : $id . '-field';
		$wrapper_attributes['data-field-id'] = (string) $key;

		if ( ! $this->is_display_only() ) {
			$wrapper_attributes['data-validation'] = $bindings ? wp_json_encode( $this->get_validation_options() ) : '';

			if ( ! empty( $context['error_code'] ) ) {
				$wrapper_attributes['data-validation-error-code'] = $context['error_code'];
			}
		}

		if ( 'frontend' === $surface && 'hidden' === $this->get_visibility() ) {
			$wrapper_attributes['hidden']      = true;
			$wrapper_attributes['aria-hidden'] = 'true';
		}

		try {
			if ( ! $bindings ) {
				$wrapper_attributes = apply_filters( 'logical_forms_field_wrapper_attributes', $wrapper_attributes, $field, $form, $context );
			}

			if ( ! is_array( $wrapper_attributes ) ) {
				return new \WP_Error( 'logical_forms_render_failed', __( 'The field wrapper attributes could not be prepared.', 'logical-forms' ) );
			}
		} catch ( \Throwable $failure ) {
			return new \WP_Error( 'logical_forms_render_failed', __( 'The field wrapper attributes could not be prepared.', 'logical-forms' ) );
		}

		$classes                             = trim( $classes . ' ' . ( is_string( $wrapper_attributes['class'] ?? null ) ? $wrapper_attributes['class'] : '' ) );
		$wrapper_attributes['class']         = implode( ' ', array_unique( preg_split( '/\s+/', $classes ) ) );
		$wrapper_attributes['id']            = $group ? $id : $id . '-field';
		$wrapper_attributes['data-field-id'] = (string) $key;
		$label                               = $group ? '<legend' : '<label for="' . esc_attr( $id ) . '"';
		$label                              .= ' class="logical-forms-label"' . ( $bindings ? ' data-preview-label' : '' ) . '>';
		$html                                = '<' . $wrapper . $this->attributes( $wrapper_attributes ) . '>';

		if ( ! $this->is_display_only() && $show_label ) {
			$label_text = 'entry_edit' === $surface ? $this->get_admin_label() : $field['settings']['label'];
			$html      .= $label . '<span class="logical-forms-label-text"' . ( $bindings ? ' data-preview-label-text' : '' ) . '>' . esc_html( $label_text ) . '</span><span class="logical-forms-required"' . ( $bindings ? ' data-preview-required' : '' ) . ( $this->get_setting( 'required', false ) ? '' : ' hidden' ) . '> *</span>' . ( $group ? '</legend>' : '</label>' );
		}

		$description_html = '';

		if ( ! $this->is_display_only() && $show_label ) {
			$description_html = $this->render_description( $id, $bindings );
		}

		$error_html = '';

		if ( '' !== $error ) {
			$error_html = '<div class="logical-forms-field-error" id="' . esc_attr( $id . '-error' ) . '" role="alert">' . esc_html( $error ) . '</div>';
		}

		$html .= 'above' === $this->get_text_position( 'description', $context ) ? $description_html : '';
		$html .= 'above' === $this->get_text_position( 'validation', $context ) ? $error_html : '';
		$html .= $input;
		$html .= 'below' === $this->get_text_position( 'description', $context ) ? $description_html : '';
		$html .= 'below' === $this->get_text_position( 'validation', $context ) ? $error_html : '';

		if ( ! empty( $context['owner_entry_edit'] ) && empty( $context['repeater_id'] ) && ! $this->is_display_only() ) {
			$html .= '<input type="hidden" data-entry-edit-presence name="logical_forms[present][' . esc_attr( (string) $key ) . ']" value="1">';
		}

		$html .= '</' . $wrapper . '>';

		if ( ! $bindings ) {
			try {
				$html = apply_filters( 'logical_forms_field_markup', $html, $field, $value, $form, $context );
			} catch ( \Throwable $failure ) {
				return new \WP_Error( 'logical_forms_render_failed', __( 'The field markup could not be prepared.', 'logical-forms' ) );
			}
		}

		return is_string( $html ) || is_wp_error( $html ) ? $html : new \WP_Error( 'logical_forms_render_failed', __( 'The field markup filter must return HTML or an error.', 'logical-forms' ) );
	}

	/**
	 * Render ordinary description text; providers can specialize its presentation.
	 *
	 * @param string $id Field's native ID prefix.
	 * @param bool   $bindings Whether to retain local builder bindings.
	 *
	 * @return string Escaped description with its existing accessible identity.
	 */
	protected function render_description( string $id, bool $bindings ): string {
		return '<div class="logical-forms-field-description"' . ( $bindings ? ' data-preview-description' : '' ) . ' id="' . esc_attr( $id . '-description' ) . '">' . esc_html( $this->get_setting( 'help', '' ) ) . '</div>';
	}

	/**
	 * Supply the native empty field value when a control is absent from a submission.
	 *
	 * @return mixed Empty field value independent of configured defaults.
	 */
	public function empty_value() {
		return '';
	}

	/**
	 * Supply initial display state without substituting missing submitted field values.
	 *
	 * @return mixed Initial display field value.
	 */
	public function default_value() {
		return $this->empty_value();
	}

	/**
	 * Select a fieldset and legend for a group of native inputs.
	 *
	 * @return bool Whether the input needs a group wrapper.
	 */
	public function is_group(): bool {
		return false;
	}

	/**
	 * Describe named inputs without creating independently stored fields.
	 *
	 * @return array Input metadata keyed by stable part name.
	 */
	public function get_inputs(): array {
		return [];
	}

	/**
	 * Validate required values before provider-specific content checks.
	 *
	 * @param mixed $value Canonical field value.
	 *
	 * @return true|\WP_Error Required outcome.
	 */
	public function validate_required( $value ) {
		return $this->get_setting( 'required' ) && $this->is_empty( $value ) ? new \WP_Error( 'logical_forms_required', $this->get_validation_message( 'required', __( 'This field is required.', 'logical-forms' ) ) ) : true;
	}

	/**
	 * Resolve optional plain-text visitor feedback without replacing error codes.
	 *
	 * @param string $kind Required or invalid.
	 * @param string $fallback Provider's ordinary message.
	 *
	 * @return string Configured message or the original provider text.
	 */
	public function get_validation_message( string $kind, string $fallback ): string {
		$message = $this->get_setting( $kind . '_message', '' );
		return '' !== $message ? $message : ( 'required' === $kind ? Messages::get( 'required', $fallback ) : $fallback );
	}

	/**
	 * Customize a provider failure while preserving codes and named-input details.
	 *
	 * @param \WP_Error $error Provider validation failure.
	 * @param string    $kind Required or invalid.
	 *
	 * @return \WP_Error Original or customized validation failure.
	 */
	public function validation_error( \WP_Error $error, string $kind = 'invalid' ): \WP_Error {
		$message = $this->get_setting( $kind . '_message', '' );

		if ( 'required' === $kind && '' === $message ) {
			$message = Messages::get( 'required', '' );
		}

		if ( '' === $message || 'logical_forms_field_interrupted' === $error->get_error_code() ) {
			return $error;
		}

		$custom = new \WP_Error();

		foreach ( $error->get_error_codes() as $code ) {
			$data = $error->get_error_data( $code );

			if ( is_array( $data ) && isset( $data['inputs'] ) ) {
				foreach ( $data['inputs'] as &$input ) {
					if ( is_array( $input ) ) {
						$input['message'] = $message;
					} else {
						$input = $message;
					}
				}

				unset( $input );
			}

			$custom->add( $code, $message, $data );
		}

		return $custom;
	}

	/**
	 * Supply browser validation metadata for this configured field only.
	 *
	 * @return array Shared constraints and translated feedback.
	 */
	public function get_validation_options(): array {
		$options                     = self::validation_defaults();
		$options['type']             = $this->get_type();
		$options['required']         = $this->get_setting( 'required', false );
		$options['normalization']    = $this->condition_normalization;
		$options['required_message'] = $this->get_validation_message( 'required', $options['required_message'] );
		$options['invalid_message']  = $this->get_setting( 'invalid_message', '' );
		$options['format']           = $this->get_setting( 'format', '' );
		$message_type                = $this->get_type();

		if ( $this instanceof Choice ) {
			$message_type = 'choice';
		} elseif ( $this instanceof Number ) {
			$message_type = 'number';
		} elseif ( $this instanceof FileUpload ) {
			$message_type = 'upload';
		}

		$options['invalid_format_message'] = Messages::get( $message_type . '_invalid', Messages::get( 'invalid', '' ) );
		return $options;
	}

	/**
	 * Share translated browser defaults once rather than repeating them per field.
	 *
	 * @return array Default validation metadata, without configured field values.
	 */
	public static function validation_defaults(): array {
		return [
			'type'                   => '',
			'required'               => false,
			'normalization'          => 'none',
			'required_message'       => Messages::get( 'required', __( 'This field is required.', 'logical-forms' ) ),
			'invalid_message'        => '',
			'invalid_format_message' => '',
			'invalid_fallback'       => __( 'Enter a valid value.', 'logical-forms' ),
			'format'                 => '',
		];
	}

	/**
	 * Format a declared part from a supplied value without loading an entry.
	 *
	 * @param mixed  $value   Saved field value.
	 * @param string $input   Stable input name.
	 * @param string $context Output destination.
	 *
	 * @return string Formatted part; ordinary fields expose no named inputs.
	 */
	public function format_input_value( $value, string $input, string $context = 'text' ): string {
		$part = isset( $this->get_inputs()[ $input ] ) && is_array( $value ) && is_string( $value[ $input ] ?? null ) ? $value[ $input ] : '';
		return 'html' === $context ? esc_html( $part ) : $part;
	}

	/**
	 * Normalize provider-owned settings before shared native validation.
	 *
	 * @param array $settings Candidate values with declared defaults.
	 *
	 * @return array Canonical settings; validation remains authoritative afterward.
	 */
	public function normalize_settings( array $settings ): array {
		return $settings;
	}

	/**
	 * Extend the standard settings schema checks.
	 *
	 * @param array $settings Prepared native settings.
	 *
	 * @return true|\WP_Error Configuration outcome.
	 */
	public function validate_settings( array $settings ) {
		return true;
	}

	/**
	 * Normalize an unslashed field value without performing writes.
	 *
	 * @param mixed $raw   Candidate field value.
	 *
	 * @return mixed Canonical value or WP_Error.
	 */
	abstract public function normalize_value( $raw );

	/**
	 * Decide empty-value semantics for canonical values.
	 *
	 * @param mixed $value Canonical field value.
	 *
	 * @return bool Whether the value is empty.
	 */
	abstract public function is_empty( $value ): bool;

	/**
	 * Validate a normalized field value after core required checks.
	 *
	 * @param mixed $value Canonical field value.
	 * @param array $form  Form context.
	 *
	 * @return true|\WP_Error Value outcome.
	 */
	public function validate( $value, array $form ) {
		return true;
	}

	/**
	 * Check a browser-only repeated input without changing the stored field value.
	 *
	 * Entry APIs do not require visitor confirmation controls. Submission preparation
	 * calls this only for active fields, after ordinary value validation succeeds.
	 *
	 * @param mixed $value Validated native field value.
	 * @param mixed $confirmation Repeated browser input, or null when absent.
	 *
	 * @return true|\WP_Error Confirmation outcome.
	 */
	public function validate_confirmation( $value, $confirmation ) {
		return true;
	}

	/**
	 * Render escaped input markup within a caller-owned wrapper.
	 *
	 * @param mixed $value      Bounded display value.
	 * @param array $attributes Core identity/accessibility attributes.
	 * @param array $context    Rendering surface.
	 *
	 * @return string Input markup.
	 */
	abstract public function render_input( $value, array $attributes, array $context = [] ): string;

	/**
	 * Render an editable saved value, using the normal field markup by default.
	 *
	 * @param mixed $value Saved value or draft.
	 * @param array $context Entry editor rendering context.
	 *
	 * @return string|\WP_Error Escaped field markup or failure.
	 */
	public function render_edit_input( $value, array $context = [] ) {
		$context['surface'] = 'entry_edit';
		return $this->render( $value, $context );
	}

	/**
	 * Reuse visitor input markup unless a field needs a distinct builder preview.
	 *
	 * @param mixed $value      Initial display value.
	 * @param array $attributes Non-submitting preview attributes.
	 * @param array $context    Builder context.
	 *
	 * @return string Escaped preview input markup.
	 */
	public function render_builder_input( $value, array $attributes, array $context = [] ): string {
		return $this->render_input( $value, $attributes, $context );
	}

	/**
	 * Add provider-specific classes to the shared input-area container.
	 *
	 * @return array Plain class tokens; the processor validates and escapes them.
	 */
	public function control_classes(): array {
		return [];
	}

	/**
	 * Format saved values using the caller-supplied current field configuration.
	 *
	 * @param mixed  $value   Saved field value.
	 * @param string $context Text, email, csv or html.
	 *
	 * @return string Destination-ready string; CSV transport owns cell safety.
	 */
	public function format_value( $value, string $context = 'text' ): string {
		if ( $this->is_display_only() || $this->is_sensitive() ) {
			return '';
		}

		$text = is_string( $value ) ? $value : '';
		return 'html' === $context ? esc_html( $text ) : $text;
	}

	/**
	 * Declare selectable CSV columns relative to this configured field.
	 *
	 * @return array Component keys mapped to labels; empty key means the whole value.
	 */
	public function get_export_columns(): array {
		return $this->is_display_only() || $this->is_sensitive() ? [] : [ '' => $this->get_admin_label() ];
	}

	/**
	 * Format a saved value without defaults or submission validation.
	 *
	 * @param mixed  $value Saved native value.
	 * @param string $column Relative component key.
	 *
	 * @return string Plain cell content; the exporter owns spreadsheet safety.
	 */
	public function get_export_value( $value, string $column = '' ): string {
		return '' === $column ? $this->format_value( $value, 'csv' ) : $this->format_input_value( $value, $column, 'csv' );
	}

	/**
	 * Describe query values without database columns or SQL.
	 *
	 * @param mixed $value Canonical field value.
	 *
	 * @return array|\WP_Error Pure text descriptors for this first value contract.
	 */
	public function get_query_values( $value ) {
		if ( $this->is_display_only() || $this->is_sensitive() ) {
			return [];
		}

		if ( ! is_string( $value ) ) {
			return new \WP_Error( 'logical_forms_query_shape', __( 'A text query value must be a string.', 'logical-forms' ) );
		}

		return [
			[
				'component' => '',
				'ordinal'   => 0,
				'kind'      => 'text',
				'value'     => $value,
			],
		];
	}

	/**
	 * Escape bounded native input attributes.
	 *
	 * @param array $attributes Caller-owned native/data/ARIA attributes.
	 *
	 * @return string Attribute markup including leading spaces.
	 */
	protected function attributes( array $attributes ): string {
		$html         = '';
		$allowed_keys = [
			'id',
			'name',
			'type',
			'value',
			'placeholder',
			'required',
			'disabled',
			'hidden',
			'readonly',
			'class',
			'role',
			'title',
			'lang',
			'dir',
			'autocomplete',
			'autocapitalize',
			'spellcheck',
			'accept',
			'inputmode',
			'maxlength',
			'min',
			'max',
			'step',
			'checked',
			'selected',
			'multiple',
			'size',
			'rows',
		];

		foreach ( $attributes as $key => $value ) {
			if (
				! is_string( $key )
				|| ( ! in_array( $key, $allowed_keys, true ) && ! preg_match( '/^(aria|data)-[a-z0-9_-]+$/D', $key ) )
				|| false === $value
				|| null === $value
				|| ! is_scalar( $value )
			) {
				continue;
			}

			$html .= ' ' . esc_attr( $key ) . '="' . esc_attr( true === $value ? $key : (string) $value ) . '"';
		}

		return $html;
	}

	/**
	 * Declare a single-line string option.
	 *
	 * @param array $args Label, default, description, attributes, group and rules.
	 *
	 * @return array Plain option declaration.
	 */
	protected function text_setting( array $args ): array {
		$control_defaults = [
			'type'        => 'text',
			'value_type'  => 'string',
			'label'       => '',
			'description' => '',
			'tooltip'     => '',
			'attributes'  => [],
			'default'     => '',
			'group'       => 'general',
			'rules'       => [],
		];

		return array_replace( $control_defaults, $args );
	}

	/**
	 * Declare a multiline string option.
	 *
	 * @param array $args Option arguments.
	 *
	 * @return array Plain option declaration.
	 */
	protected function textarea_setting( array $args ): array {
		return $this->text_setting(
			array_replace(
				[ 'type' => 'textarea' ],
				$args
			)
		);
	}

	/**
	 * Declare a boolean option.
	 *
	 * @param array $args Option arguments.
	 *
	 * @return array Plain option declaration.
	 */
	protected function checkbox_setting( array $args ): array {
		$checkbox_defaults = [
			'type'       => 'checkbox',
			'value_type' => 'boolean',
			'default'    => false,
		];

		return $this->text_setting(
			array_replace( $checkbox_defaults, $args )
		);
	}

	/**
	 * Declare an on/off feature switch with ordinary boolean validation/storage.
	 *
	 * @param array $args Setting arguments, including label and optional tooltip.
	 *
	 * @return array Boolean setting declaration.
	 */
	protected function toggle_setting( array $args ): array {
		return $this->checkbox_setting( array_replace( [ 'type' => 'toggle' ], $args ) );
	}

	/**
	 * Declare a selection from explicit stable string values.
	 *
	 * @param array $args Option arguments including choices.
	 *
	 * @return array Plain option declaration.
	 */
	protected function select_setting( array $args ): array {
		$select_defaults = [
			'type'    => 'select',
			'options' => [],
		];

		return $this->text_setting(
			array_replace( $select_defaults, $args )
		);
	}

	/**
	 * Declare the visible field label option.
	 *
	 * @param string $label Label for a new instance.
	 *
	 * @return array Plain option declaration.
	 */
	protected function label_setting( string $label = 'Text' ): array {
		return $this->text_setting(
			[
				'label'   => __( 'Label', 'logical-forms' ),
				'default' => $label,
				'rules'   => [
					'required'   => false,
					'max_length' => 255,
				],
			]
		);
	}

	/**
	 * Declare the field help option.
	 *
	 * @return array Plain option declaration.
	 */
	protected function help_setting(): array {
		return $this->textarea_setting(
			[
				'label' => __( 'Description', 'logical-forms' ),
			]
		);
	}

	/**
	 * Declare required-field value behavior.
	 *
	 * @return array Plain option declaration.
	 */
	protected function required_setting(): array {
		return $this->checkbox_setting(
			[
				'label' => __( 'Required', 'logical-forms' ),
			]
		);
	}

	/**
	 * Declare the native input placeholder option.
	 *
	 * @return array Plain option declaration.
	 */
	protected function placeholder_setting(): array {
		return $this->text_setting(
			[
				'label' => __( 'Placeholder', 'logical-forms' ),
				'group' => 'appearance',
			]
		);
	}

	/**
	 * Declare the opt-in browser autocomplete setting.
	 *
	 * @return array Plain option declaration.
	 */
	protected function autocomplete_setting(): array {
		return $this->text_setting(
			[
				'label'   => __( 'Autocomplete', 'logical-forms' ),
				'group'   => 'advanced',
				'tooltip' => __( 'Use a browser autocomplete token, such as email, organization or off. Leave blank for browser defaults.', 'logical-forms' ),
			]
		);
	}

	/**
	 * Indicate whether this provider exposes component labels that can move.
	 *
	 * @return bool Whether the shared sub-label placement setting applies.
	 */
	public function supports_sub_labels(): bool {
		return false;
	}

	/**
	 * Resolve an explicit field override or the form's text placement default.
	 *
	 * @param string $kind Description, validation or sub_label.
	 * @param array  $context Rendering context containing the owning form.
	 *
	 * @return string Above or below; independent of storage and submitted values.
	 */
	public function get_text_position( string $kind, array $context = [] ): string {
		$key      = $kind . '_position';
		$position = $this->get_setting( $key, 'inherit' );

		if ( 'inherit' === $position ) {
			$position = $context['form']['definition']['settings'][ $key ] ?? 'above';
		}

		return 'below' === $position ? 'below' : 'above';
	}

	/**
	 * Declare appearance overrides only for fields that render labeled inputs.
	 *
	 * @return array Native settings with form inheritance.
	 */
	protected function placement_settings(): array {
		if ( $this->is_display_only() || ! $this->has_input_label() ) {
			return [];
		}

		$labels   = [
			'description' => __( 'Description placement', 'logical-forms' ),
			'validation'  => __( 'Validation message placement', 'logical-forms' ),
		];
		$settings = [];

		if ( $this->supports_sub_labels() ) {
			$labels['sub_label'] = __( 'Sub-label placement', 'logical-forms' );
		}

		foreach ( $labels as $kind => $label ) {
			$settings[ $kind . '_position' ] = $this->select_setting(
				[
					'label'   => $label,
					'group'   => 'appearance',
					'default' => 'inherit',
					'options' => [
						'inherit' => __( 'Inherit from form', 'logical-forms' ),
						'above'   => __( 'Above inputs', 'logical-forms' ),
						'below'   => __( 'Below inputs', 'logical-forms' ),
					],
				]
			);
		}

		return $settings;
	}

	/**
	 * Declare common field settings once for all concrete types.
	 *
	 * @param string $label Initial configured label.
	 *
	 * @return array Common native declarations.
	 */
	protected function common_settings( string $label ): array {
		return $this->placement_settings() + $this->prefill_settings() + $this->unique_settings() + [
			'label'            => $this->label_setting( $label ),
			'help'             => $this->help_setting(),
			'required'         => $this->required_setting(),
			'required_message' => $this->text_setting(
				[
					'label'   => __( 'Required message', 'logical-forms' ),
					'group'   => 'advanced',
					'tooltip' => __( 'Leave blank to use the default required message.', 'logical-forms' ),
					'rules'   => [ 'max_length' => 1000 ],
				]
			),
			'invalid_message'  => $this->text_setting(
				[
					'label'   => __( 'Invalid value message', 'logical-forms' ),
					'group'   => 'advanced',
					'tooltip' => __( 'Leave blank to use the field’s default validation message.', 'logical-forms' ),
					'rules'   => [ 'max_length' => 1000 ],
				]
			),
			'css_class'        => $this->text_setting(
				[
					'label'   => __( 'CSS classes', 'logical-forms' ),
					'tooltip' => __( 'Classes are added to the outer field wrapper so you can target this field with custom CSS. Separate class names with spaces.', 'logical-forms' ),
					'group'   => 'appearance',
				]
			),
			'hide_label'       => $this->checkbox_setting(
				[
					'label'   => __( 'Hide label', 'logical-forms' ),
					'tooltip' => __( 'The label remains available to assistive technology.', 'logical-forms' ),
					'group'   => 'appearance',
				]
			),
			'admin_label'      => $this->text_setting(
				[
					'label'   => __( 'Admin label', 'logical-forms' ),
					'tooltip' => __( 'An internal name for identifying this field in administration. Visitors still see the field label. Leave blank to use the field label.', 'logical-forms' ),
					'group'   => 'advanced',
				]
			),
			'visibility'       => $this->select_setting(
				[
					'label'   => __( 'Visibility', 'logical-forms' ),
					'default' => 'visible',
					'group'   => 'advanced',
					'tooltip' => __( 'Hidden fields remain in the public form. Internal fields are available in entries and are not included in the public form.', 'logical-forms' ),
					'options' => [
						'visible'  => __( 'Visible', 'logical-forms' ),
						'hidden'   => __( 'Hidden', 'logical-forms' ),
						'internal' => __( 'Internal', 'logical-forms' ),
					],
				]
			),
		];
	}

	/**
	 * Decide whether the current renderer can edit a complete schema.
	 *
	 * @return bool Whether all controls have an adapter.
	 */
	public function supports_builder_settings(): bool {
		$schema = $this->settings_fields ? $this->settings_fields : $this->get_settings_fields();

		foreach ( $schema as $option ) {
			if ( ! SettingControls::supports( $option['type'] ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Render any extra field options after the standard builder controls.
	 *
	 * @param UI $ui Scoped presentation helpers.
	 *
	 * @return void
	 */
	public function render_builder_settings_footer( UI $ui ): void {} // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- Optional field override.

	/**
	 * Convert only declared native checkbox transport values to booleans.
	 *
	 * @param array $input  Unslashed settings map.
	 *
	 * @return array|\WP_Error Native settings or transport error.
	 */
	public function submitted_settings( array $input ) {
		if ( ! $this->supports_builder_settings() ) {
			return new \WP_Error( 'logical_forms_option_renderer', __( 'A settings editor is unavailable. Saved values are retained.', 'logical-forms' ) );
		}

		return SettingControls::submitted( $input, $this->settings_fields ? $this->settings_fields : $this->get_settings_fields() );
	}

	/**
	 * Draw declared controls with native names and generic builder bindings.
	 *
	 * @param UI    $ui     Scoped presentation helpers.
	 * @param array $errors Keyed server messages.
	 *
	 * @return void
	 */
	public function render_builder_settings( UI $ui, array $errors = [] ): void {
		$schema     = $this->get_builder_settings_fields();
		$groups     = apply_filters(
			'logical_forms_field_settings_groups',
			[
				'general'    => __( 'General', 'logical-forms' ),
				'appearance' => __( 'Appearance', 'logical-forms' ),
				'advanced'   => __( 'Advanced', 'logical-forms' ),
			],
			$this
		);
		$sections   = [];
		$row_groups = $this->get_builder_setting_rows();

		foreach ( $schema as $key => $option ) {
			$group = $option['group'] ?? 'general';

			if ( ! isset( $groups[ $group ] ) ) {
				$groups[ $group ] = ucwords( str_replace( '_', ' ', $group ) );
			}

			if ( 'choice_defaults' === $option['type'] ) {
				continue;
			}

			$sections[ $group ][ $key ] = $option;
		}

		foreach ( $groups as $group => $label ) {
			$section = $sections[ $group ] ?? [];

			if ( ! $section ) {
				continue;
			}

			if ( 'advanced' === $group ) {
				$limit_keys = [
					'input_mask',
					'min_length',
					'max_length',
					'min_selections',
					'max_selections',
				];
				$limits     = [];

				foreach ( $limit_keys as $key ) {
					if ( isset( $section[ $key ] ) ) {
						$limits[ $key ] = $section[ $key ];
					}
				}

				$section = $limits + $section;
			}

			if ( isset( $section['required'] ) ) {
				$required = $section['required'];
				unset( $section['required'] );
				$section['required'] = $required;
			}

			if ( isset( $section['unique'] ) ) {
				$unique = $section['unique'];
				unset( $section['unique'] );
				$section['unique'] = $unique;
			}

			if ( 'appearance' === $group ) {
				$placeholders = [];
				$remaining    = [];

				foreach ( $section as $key => $option ) {
					if ( 'placeholder' === $key || str_ends_with( $key, '_placeholder' ) ) {
						$placeholders[ $key ] = $option;
					} else {
						$remaining[ $key ] = $option;
					}
				}

				if ( $placeholders && isset( $remaining['hide_label'] ) ) {
					$placeholders['hide_label'] = $remaining['hide_label'];
					unset( $remaining['hide_label'] );
				}

				$section = $placeholders + $remaining;
			}

			if ( array_column( $section, 'priority' ) ) {
				$priorities = [];
				$position   = 10;

				foreach ( $section as $key => $option ) {
					$priorities[ $key ] = $option['priority'] ?? $position;
					$position          += 10;
				}

				asort( $priorities, SORT_NUMERIC );
				// Keep the sorted keys and restore the option declarations.
				$section = array_replace( $priorities, $section );
			}

			echo '<details class="logical-forms-builder-settings-group" data-setting-group="' . esc_attr( $group ) . '"' . ( 'general' === $group ? ' open' : '' ) . '><summary>' . esc_html( $label ) . '</summary><div class="logical-forms-builder-settings-group-content">';

			$rendered_rows = [];

			foreach ( $section as $key => $option ) {
				foreach ( $row_groups as $name => $row_group ) {
					if ( ! isset( $row_group['rows'][ $key ] ) ) {
						continue;
					}

					$rows = array_intersect_key( $row_group['rows'], $section );
					$pair = 'pair' === ( $row_group['layout'] ?? '' );

					if ( $pair && 2 !== count( $rows ) ) {
						continue;
					}

					if ( ! isset( $rendered_rows[ $name ] ) ) {
						if ( $pair ) {
							$this->render_builder_setting_pair( $ui, $name, $row_group['label'], $rows, $schema, $errors );
						} else {
							$this->render_builder_setting_rows( $ui, $row_group['label'], $rows, $schema, $errors );
						}

						$rendered_rows[ $name ] = true;
					}

					continue 2;
				}

				$this->render_builder_setting( $ui, $key, $option, $schema, $errors );
			}

			if ( 'general' === $group && $this->supports_unique_values() && ! isset( $schema['unique'] ) ) {
				$this->render_locked_option( $ui, __( 'No duplicates', 'logical-forms' ), 'unique' );
			}

			echo '</div></details>';
		}
	}

	/**
	 * Declare optional compact rows without changing settings or control adapters.
	 *
	 * @return array Named collections with a label and setting-key/row-label map.
	 */
	protected function get_builder_setting_rows(): array {
		return [];
	}

	/**
	 * Show a Pro option without adding an editable setting to the builder.
	 *
	 * @param UI     $ui Scoped controls.
	 * @param string $label Option label.
	 * @param string $key Saved setting that indicates the option was enabled.
	 * @return void
	 */
	protected function render_locked_option( UI $ui, string $label, string $key ): void {
		$id = $ui->id( 'field-' . $this->id . '-locked-' . $key );
		echo '<a id="' . esc_attr( $id ) . '" href="' . esc_url( ProPreview::action()['url'] ) . '" class="logical-forms-builder-locked-option" data-locked-option="' . esc_attr( $key ) . '" data-logical-forms-modal="pro-' . esc_attr( $key ) . '" aria-haspopup="dialog" aria-controls="logical-forms-modal">';
		echo '<span class="logical-forms-pro-preview-checkbox" aria-hidden="true"></span><span>' . esc_html( $label ) . '</span>';
		echo '<span class="logical-forms-builder-pro-badge" data-locked-option-badge>' . esc_html__( 'Pro', 'logical-forms' ) . '</span>';
		echo '<span class="logical-forms-config-help" data-locked-option-status hidden>' . esc_html__( 'Saved · Inactive', 'logical-forms' ) . '</span>';
		echo '</a>';
	}

	/**
	 * Render two related native settings under a single group heading.
	 *
	 * @param UI     $ui     Scoped controls.
	 * @param string $name   Collection key.
	 * @param string $label  Collection heading.
	 * @param array  $rows   Two setting keys and concise labels in display order.
	 * @param array  $schema Complete editable declarations.
	 * @param array  $errors Current keyed feedback.
	 *
	 * @return void
	 */
	private function render_builder_setting_pair( UI $ui, string $name, string $label, array $rows, array $schema, array $errors ): void {
		$keys           = array_keys( $rows );
		$id             = $ui->id( 'field-' . $this->id . '-pair-' . $name );
		$first_tooltip  = $schema[ $keys[0] ]['tooltip'] ?? '';
		$second_tooltip = $schema[ $keys[1] ]['tooltip'] ?? '';
		$shared_tooltip = $first_tooltip === $second_tooltip ? $first_tooltip : '';
		?>
		<div class="logical-forms-builder-setting-pair" role="group" aria-labelledby="<?php echo esc_attr( $id ); ?>">
			<div class="logical-forms-settings-label-row">
				<span id="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $label ); ?></span>
				<?php $ui->tooltip( $id, $label, $shared_tooltip ); ?>
			</div>
			<div class="logical-forms-builder-setting-pair-controls">
				<?php
				foreach ( $rows as $key => $row_label ) {
					$option          = $schema[ $key ];
					$option['label'] = $row_label;

					if ( '' !== $shared_tooltip ) {
						$option['tooltip'] = '';
					}

					$this->render_builder_setting( $ui, $key, $option, $schema, $errors );
				}
				?>
			</div>
		</div>
		<?php
	}

	/**
	 * Render compact component rows through the normal Settings UI and its filters.
	 *
	 * @param UI     $ui Scoped controls.
	 * @param string $label Collection heading.
	 * @param array  $rows Setting keys and concise component labels in display order.
	 * @param array  $schema Complete editable declarations.
	 * @param array  $errors Current keyed feedback.
	 *
	 * @return void
	 */
	protected function render_builder_setting_rows( UI $ui, string $label, array $rows, array $schema, array $errors ): void {
		echo '<fieldset class="logical-forms-builder-component-settings" data-component-settings><legend class="logical-forms-config-label">' . esc_html( $label ) . '</legend>';

		foreach ( $rows as $key => $row_label ) {
			$option          = $schema[ $key ];
			$option['label'] = $row_label;
			echo '<div class="logical-forms-builder-component-row" data-component-setting-row="' . esc_attr( $key ) . '">';
			$this->render_builder_setting( $ui, $key, $option, $schema, $errors );
			echo '</div>';
		}

		echo '</fieldset>';
	}

	/**
	 * Render one existing control adapter inside its settings section.
	 *
	 * @param UI     $ui Scoped presentation helpers.
	 * @param string $key Setting identity.
	 * @param array  $option Setting declaration.
	 * @param array  $schema Complete editable declarations.
	 * @param array  $errors Keyed server messages.
	 *
	 * @return void
	 */
	protected function render_builder_setting( UI $ui, string $key, array $option, array $schema, array $errors ): void {
		$field_key = (string) $this->id;
		$values    = $this->get_settings();
		$prefill   = str_starts_with( $key, 'prefill_' );

		if ( $prefill ) {
			$source  = $values['prefill_source'] ?? 'none';
			$visible = 'internal' !== $this->get_visibility() && ( 'prefill_source' === $key || ( 'prefill_parameter' === $key ? 'parameter' === $source : 'current_user' === $source ) );
			$class   = 'prefill_source' === $key ? 'logical-forms-builder-prefill-source' : 'logical-forms-builder-dependent-setting';
			echo '<div class="' . esc_attr( $class ) . '" data-prefill-setting="' . esc_attr( $key ) . '"' . ( $visible ? '' : ' hidden' ) . '>';
		}

		if ( 'duplicate_message' === $key ) {
			echo '<div data-duplicate-message' . ( empty( $values['unique'] ) ? ' hidden' : '' ) . '>';
		}

		if ( 'choices' === $option['type'] ) {
			ChoicesEditor::render( $field_key, is_string( $errors[ $key ] ?? null ) ? $errors[ $key ] : '', $option, $schema['defaults']['attributes'] ?? [], count( $values['choices'] ), $values['choices'] );
			return;
		}

		$args = [
			'id'          => $ui->id( ( ctype_digit( $field_key ) ? 'field-' . $field_key : $field_key ) . '-' . $key ),
			'name'        => 'settings[' . $field_key . '][' . $key . ']',
			'label'       => $option['label'],
			'description' => $option['description'],
			'value'       => $values[ $key ] ?? $option['default'],
			'error'       => is_string( $errors[ $key ] ?? null ) ? $errors[ $key ] : '',
			'attributes'  => SettingControls::attributes(
				$option['attributes'] ?? [],
				[
					'data-field-key'   => $field_key,
					'data-setting-key' => $key,
					'data-value-type'  => $option['value_type'],
				]
			),
		];
		SettingControls::render(
			$ui,
			$args,
			$option,
			[
				'surface'  => 'builder',
				'field_id' => $this->id,
				'field'    => $this->to_array(),
			]
		);

		if ( 'label' === $key && $this->has_input_label() && ! $this->is_display_only() ) {
			echo '<p class="logical-forms-builder-label-hint" data-empty-label-hint' . ( '' !== trim( $values['label'] ?? '' ) || 'visible' !== $this->get_visibility() ? ' hidden' : '' ) . '>' . esc_html__( 'A descriptive label helps visitors and screen reader users identify this input. To hide it visually, use Hide label. You can still save with an empty label.', 'logical-forms' ) . '</p>';
		}

		if ( 'duplicate_message' === $key ) {
			echo '</div>';
		}

		if ( $prefill ) {
			echo '</div>';
		}
	}

	/**
	 * Select editable declarations independently of derived configured settings.
	 *
	 * @return array Setting declarations rendered in the builder.
	 */
	protected function get_builder_settings_fields(): array {
		return $this->settings_fields ? $this->settings_fields : $this->get_settings_fields();
	}
}
