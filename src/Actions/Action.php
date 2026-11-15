<?php
/**
 * Configurable behavior shared by registered form action types.
 *
 * @package LogicalForms\Actions
 */

namespace LogicalForms\Actions;

use LogicalForms\Entries\Storage;
use LogicalForms\Settings\Schema;
use LogicalForms\Conditions;
use LogicalForms\Forms\Layout;
use LogicalForms\Loader;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Keep provider settings and behavior independent of storage and page routing.
 */
abstract class Action {

	/**
	 * Registered type identity.
	 *
	 * @var string
	 */
	protected string $type = '';

	/**
	 * Type title, independent of a configured action's name.
	 *
	 * @var string
	 */
	protected string $title = '';

	/**
	 * Administration area owning this type.
	 *
	 * @var string
	 */
	protected string $area = '';

	/**
	 * Supported lifecycle events.
	 *
	 * @var array
	 */
	protected array $events = [ 'submission.accepted' ];

	/**
	 * Execution policy supplied by the response/task base.
	 *
	 * @var string
	 */
	protected string $execution = '';

	/**
	 * Form-local configured identity; zero represents an unconfigured type.
	 *
	 * @var int
	 */
	protected int $id = 0;

	/**
	 * Configured name shown in the owning form.
	 *
	 * @var string
	 */
	protected string $name = '';

	/**
	 * Configured participation state.
	 *
	 * @var bool
	 */
	protected bool $enabled = true;

	/**
	 * Configured lifecycle event.
	 *
	 * @var string
	 */
	protected string $event = 'submission.accepted';

	/**
	 * Native settings owned only by this instance.
	 *
	 * @var array
	 */
	protected array $settings = [];

	/**
	 * Whether saved options without active declarations can be retained.
	 *
	 * @var bool
	 */
	protected bool $retain_unavailable_settings = false;

	/**
	 * Optional configured predicate; null preserves an unconfigured saved item.
	 *
	 * @var array|null
	 */
	protected ?array $conditional_logic = null;

	/**
	 * Bind candidate configuration without normalization, hooks or I/O.
	 *
	 * @param array $configuration Native configuration checked by Registry.
	 */
	public function __construct( array $configuration = [] ) {
		$this->id                = $configuration['id'] ?? 0;
		$this->name              = $configuration['name'] ?? '';
		$this->enabled           = $configuration['enabled'] ?? true;
		$this->event             = $configuration['event'] ?? 'submission.accepted';
		$this->settings          = $configuration['settings'] ?? [];
		$this->conditional_logic = $configuration['conditional_logic'] ?? null;
	}

	/**
	 * Return this configured action's form-local identity.
	 *
	 * @return int Configured identity.
	 */
	public function get_id(): int {
		return $this->id;
	}

	/**
	 * Return the registered type identity.
	 *
	 * @return string Type slug.
	 */
	public function get_type(): string {
		return $this->type;
	}

	/**
	 * Return the type title independently of configured names.
	 *
	 * @return string Type title.
	 */
	public function get_title(): string {
		return $this->title;
	}

	/**
	 * Return the configured action name.
	 *
	 * @return string Configured name.
	 */
	public function get_name(): string {
		return $this->name;
	}

	/**
	 * Read one setting without changing its native value.
	 *
	 * @param string $key Setting identity.
	 * @param mixed  $fallback Missing-setting fallback.
	 *
	 * @return mixed Native setting or fallback.
	 */
	public function get_setting( string $key, $fallback = null ) {
		return $this->settings[ $key ] ?? $fallback;
	}

	/**
	 * Return this instance's native settings.
	 *
	 * @return array Native settings.
	 */
	public function get_settings(): array {
		return $this->settings;
	}

	/**
	 * Collect intrinsic type metadata without duplicate declaration state.
	 *
	 * @return array Native metadata without executable client configuration.
	 */
	public function definition(): array {
		return [
			'type'      => $this->type,
			'label'     => $this->get_title(),
			'area'      => $this->area,
			'events'    => $this->events,
			'execution' => $this->execution,
		];
	}

	/**
	 * Return native configured data without saving or preparing it.
	 *
	 * @return array Configured action item.
	 */
	public function to_array(): array {
		$item = [
			'id'       => $this->id,
			'type'     => $this->type,
			'area'     => $this->area,
			'name'     => $this->name,
			'enabled'  => $this->enabled,
			'event'    => $this->event,
			'settings' => $this->settings,
		];

		if ( null !== $this->conditional_logic ) {
			$item['conditional_logic'] = $this->conditional_logic;
		}

		return $item;
	}

	/**
	 * Read the configured predicate without inventing a field visibility command.
	 *
	 * @return array Native predicate.
	 */
	public function get_conditional_logic(): array {
		return $this->conditional_logic ?? self::condition_defaults();
	}

	/**
	 * Supply unconditional eligibility for an unconfigured action.
	 *
	 * @return array Disabled predicate.
	 */
	public static function condition_defaults(): array {
		return [
			'enabled'  => false,
			'relation' => 'all',
			'rules'    => [],
		];
	}

	/**
	 * Validate the predicate through the shared field-rule structural contract.
	 *
	 * @param mixed $group Native predicate candidate.
	 *
	 * @return array|\WP_Error Prepared predicate.
	 */
	public static function prepare_conditions( $group ) {
		if ( ! is_array( $group ) || count( $group ) !== 3 || array_key_exists( 'action', $group ) ) {
			return Storage::error( 'logical_forms_action_conditions', __( 'Complete the action conditions.', 'logical-forms' ), 400 );
		}

		$prepared = Conditions::prepare( $group + [ 'action' => 'show' ] );

		if ( ! is_wp_error( $prepared ) ) {
			unset( $prepared['action'] );
		}

		return $prepared;
	}

	/**
	 * Check known typed sources without fetching or changing entry values.
	 *
	 * @param array $fields Configured field objects from the owning snapshot.
	 *
	 * @return true|\WP_Error Predicate validation result.
	 */
	public function validate_conditions( array $fields ) {
		$group = self::prepare_conditions( $this->get_conditional_logic() );
		return is_wp_error( $group ) ? $group : Conditions::validate_rules( $group, $fields );
	}

	/**
	 * Match available accepted values using shared operators and input adapters.
	 *
	 * @param array $field_values Available normalized values.
	 * @param array $fields Configured source field objects.
	 * @param array $form Accepted form snapshot.
	 *
	 * @return bool Whether this action is eligible.
	 */
	public function matches_conditions( array $field_values, array $fields, array $form = [] ): bool {
		$group = $this->get_conditional_logic();
		return ! $group['enabled'] || true === apply_filters( 'logical_forms_match_action_conditions', false, $group, $field_values, $fields, $form );
	}

	/**
	 * Whether the extension that evaluates action rules is loaded.
	 *
	 * @return bool Whether conditional actions and confirmation alternatives can run.
	 */
	public static function conditional_actions_available(): bool {
		return false !== has_filter( 'logical_forms_match_action_conditions' );
	}

	/**
	 * Build condition source objects from a loaded snapshot without database reads.
	 *
	 * @param array $form Current loaded form.
	 *
	 * @return array Available configured fields; missing providers remain unavailable.
	 */
	public static function condition_fields( array $form ): array {
		$fields   = [];
		$registry = Loader::fields();

		foreach ( $form['definition']['fields'] as $id => $configuration ) {
			$parent = Layout::parent( $form['definition']['layout'], (int) $id );

			if ( null !== $parent && 'repeater' === $form['definition']['fields'][ $parent ]['type'] ) {
				continue;
			}

			$field = $registry->create_from_saved( $id, $configuration );

			if ( ! is_wp_error( $field ) ) {
				$fields[ $id ] = $field;
			}
		}

		return $fields;
	}

	/**
	 * Declare settings and controls together, using native scalar value types.
	 *
	 * @param array $form Current form context.
	 *
	 * @return array Named control/schema declarations.
	 */
	abstract public function settings_fields( array $form ): array;

	/**
	 * Compose form-dependent declarations and validate extension output.
	 *
	 * @param array $form Current form context.
	 *
	 * @return array|\WP_Error Valid declarations.
	 */
	public function get_settings_fields( array $form ) {
		$fields = apply_filters(
			'logical_forms_action_settings_fields',
			$this->settings_fields( $form ),
			$this->type,
			$form,
			[ 'area' => $this->area ]
		);

		if ( ! is_array( $fields ) || count( $fields ) > 50 ) {
			return Storage::error( 'logical_forms_action_schema', __( 'Invalid action settings declarations.', 'logical-forms' ), 400 );
		}

		foreach ( $fields as $key => $field ) {
			if ( is_array( $field ) ) {
				if ( is_int( $field['max_bytes'] ?? null ) && $field['max_bytes'] > Responses::MAX_MESSAGE_BYTES ) {
					return Storage::error( 'logical_forms_action_schema', __( 'An action setting exceeds the supported size limit.', 'logical-forms' ), 400 );
				}

				$fields[ $key ] = array_replace( [ 'max_bytes' => 4000 ], $field );
			}
		}

		return Schema::declarations( $fields );
	}

	/**
	 * Canonicalize candidate settings only at the explicit settings-save boundary.
	 *
	 * @param array $form Current form context.
	 *
	 * @return array|\WP_Error Canonical settings or retained-data error.
	 */
	public function prepare_settings( array $form ) {
		return $this->prepare_settings_values( $form );
	}

	/**
	 * Prepare an existing action using the stored values to verify unavailable settings.
	 *
	 * @internal
	 *
	 * @param array $form Current form context.
	 * @param array $previous Settings from the saved action.
	 *
	 * @return array|\WP_Error Canonical settings or validation error.
	 */
	public function prepare_updated_settings( array $form, array $previous ) {
		return $this->retain_unavailable_settings ? $this->prepare_settings_values( $form, $previous ) : $this->prepare_settings( $form );
	}

	/**
	 * Prepare an imported action with bounded data for unavailable settings.
	 *
	 * @internal
	 *
	 * @param array $form Current form context.
	 *
	 * @return array|\WP_Error Canonical settings or validation error.
	 */
	public function prepare_imported_settings( array $form ) {
		return $this->retain_unavailable_settings ? $this->prepare_settings_values( $form, null, true ) : $this->prepare_settings( $form );
	}

	/**
	 * Validate active settings and retain unavailable values when allowed.
	 *
	 * @param array      $form Current form context.
	 * @param array|null $previous Saved settings when retention applies.
	 * @param bool       $portable Retain bounded unavailable values from an import.
	 *
	 * @return array|\WP_Error Canonical settings or validation error.
	 */
	private function prepare_settings_values( array $form, ?array $previous = null, bool $portable = false ) {
		try {
			$settings = $this->normalize_settings( $this->settings, $form );
			$fields   = $this->get_settings_fields( $form );
			$retained = [];

			if ( is_wp_error( $fields ) ) {
				return $fields;
			}

			if ( $portable ) {
				$retained = array_diff_key( $settings, $fields );

				if ( ! Schema::json_value( $retained ) ) {
					return Schema::error( __( 'Invalid unavailable action settings.', 'logical-forms' ) );
				}

				foreach ( array_keys( $retained ) as $key ) {
					if ( ! Schema::valid_key( $key ) ) {
						return Schema::error( __( 'Invalid unavailable action settings.', 'logical-forms' ) );
					}
				}
			} elseif ( null !== $previous ) {
				$retained    = array_diff_key( $previous, $fields );
				$unavailable = array_diff_key( $settings, $fields );

				foreach ( $unavailable as $key => $value ) {
					if ( ! array_key_exists( $key, $retained ) || $retained[ $key ] !== $value ) {
						return Schema::error( __( 'An unavailable action setting cannot be added or changed.', 'logical-forms' ) );
					}
				}
			}

			$settings = Schema::values( array_diff_key( $settings, $retained ), $fields );

			if ( is_wp_error( $settings ) ) {
				return $settings;
			}

			$valid = $this->validate_settings( $settings, $form );

			if ( true !== $valid ) {
				return is_wp_error( $valid ) ? $valid : Storage::error( 'logical_forms_action_settings', __( 'Invalid provider validation result.', 'logical-forms' ), 400 );
			}

			$this->settings = $settings + $retained;
			return $this->settings;
		} catch ( \Throwable $failure ) {
			return Storage::error( 'logical_forms_action_settings', __( 'The provider could not prepare its settings. Nothing was saved.', 'logical-forms' ), 400 );
		}
	}

	/**
	 * Validate the settings of a saved action.
	 *
	 * @param array $form Current form context.
	 *
	 * @return true|\WP_Error Validation outcome.
	 */
	public function validate( array $form ) {
		$settings = $this->validated_settings( $form );
		return is_wp_error( $settings ) ? $settings : true;
	}

	/**
	 * Return validated settings for use without changing the stored action.
	 *
	 * @param array $form Current form context.
	 *
	 * @return array|\WP_Error Valid settings or validation error.
	 */
	protected function validated_settings( array $form ) {
		$fields = $this->get_settings_fields( $form );

		if ( is_wp_error( $fields ) ) {
			return $fields;
		}

		$settings = $this->retain_unavailable_settings ? array_intersect_key( $this->settings, $fields ) : $this->settings;
		$settings = Schema::values( $settings, $fields );

		if ( is_wp_error( $settings ) ) {
			return $settings;
		}

		$result = $this->validate_settings( $settings, $form );

		if ( true === $result ) {
			return $settings;
		}

		return is_wp_error( $result ) ? $result : Storage::error( 'logical_forms_action_settings', __( 'Invalid provider validation result.', 'logical-forms' ), 400 );
	}

	/**
	 * Supply the initial complete settings for this type.
	 *
	 * @return array Native settings.
	 */
	abstract public function defaults(): array;

	/**
	 * Normalize provider-owned content before final schema and behavior validation.
	 *
	 * @param array $settings Candidate settings.
	 * @param array $form Current form context.
	 *
	 * @return array Native canonical settings.
	 */
	public function normalize_settings( array $settings, array $form ): array { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- Shared provider context.
		return $settings;
	}

	/**
	 * Validate settings after shared native schema checks.
	 *
	 * @param array $settings Native settings.
	 * @param array $form Current form context.
	 *
	 * @return true|\WP_Error Validation outcome.
	 */
	abstract public function validate_settings( array $settings, array $form );

	/**
	 * Prepare a bounded payload without writes, external I/O or output.
	 *
	 * @param array $entry Newly accepted entry.
	 * @param array $form Accepted form context.
	 *
	 * @return array|\WP_Error Prepared payload.
	 */
	abstract public function prepare( array $entry, array $form );

	/**
	 * Identify numeric field references used by these settings.
	 *
	 * @return array Referenced field IDs, without executing the action.
	 */
	public function references(): array {
		return [];
	}
}
