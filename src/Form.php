<?php
/**
 * Configured form snapshot with locally resolved fields and actions.
 *
 * @package LogicalForms
 */

namespace LogicalForms;

use LogicalForms\Actions\Registry as ActionRegistry;
use LogicalForms\Forms\Layout;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Expose loaded configuration without owning persistence or submission execution.
 */
class Form {

	/**
	 * Authoritative native snapshot, including only columns the loader supplied.
	 *
	 * @var array
	 */
	protected array $data;

	/**
	 * Shared registered field types.
	 *
	 * @var Fields\Registry
	 */
	private Fields\Registry $field_registry;

	/**
	 * Shared registered action types.
	 *
	 * @var ActionRegistry
	 */
	private ActionRegistry $action_registry;

	/**
	 * Derived field objects local to this snapshot.
	 *
	 * @var array
	 */
	private array $fields = [];

	/**
	 * Derived action objects local to this snapshot.
	 *
	 * @var array
	 */
	private array $actions = [];

	/**
	 * Whether this frontend snapshot omits unavailable fields.
	 *
	 * @var bool
	 */
	private bool $has_unavailable_fields = false;

	/**
	 * Bind an already loaded record without hooks, queries or normalization.
	 *
	 * @param array           $data    Native record or public projection.
	 * @param Fields\Registry $fields  Existing field registry.
	 * @param ActionRegistry  $actions Existing action registry.
	 */
	public function __construct( array $data, Fields\Registry $fields, ActionRegistry $actions ) {
		$this->data            = $data;
		$this->field_registry  = $fields;
		$this->action_registry = $actions;
	}

	/**
	 * Build a request-only view of the fields the registry can provide.
	 *
	 * @internal
	 *
	 * @param bool $public_only Strip administrative metadata and actions from the result.
	 *
	 * @return self Renderable snapshot.
	 */
	public function for_frontend( bool $public_only = false ): self {
		$definition  = $this->data['definition'];
		$omitted     = [];
		$unavailable = false;

		foreach ( $definition['fields'] as $id => $field ) {
			$disabled = 'repeater' === $field['type'] && true === ( $field['settings']['disabled'] ?? false );

			if ( ! $disabled && $this->field_registry->get( $field['type'] ) ) {
				continue;
			}

			$omitted[ $id ] = true;
			$unavailable    = $unavailable || ! $disabled;

			foreach ( Layout::ids( $definition['layout'], $id ) as $child_id ) {
				$omitted[ $child_id ] = true;
			}
		}

		if ( ! $omitted ) {
			return $public_only ? new self( $this->to_public_array(), $this->field_registry, $this->action_registry ) : $this;
		}

		foreach ( array_keys( $omitted ) as $id ) {
			$definition['layout'] = Layout::remove( $definition['layout'], $id );
			unset( $definition['fields'][ $id ] );
		}

		$data               = $this->data;
		$data['definition'] = $definition;
		$model              = new self( $data, $this->field_registry, $this->action_registry );

		if ( $public_only ) {
			$model->data = $model->to_public_array();
		}

		$model->has_unavailable_fields = $unavailable;

		return $model;
	}

	/**
	 * Tell whether unavailable fields were omitted from this frontend snapshot.
	 *
	 * @return bool Whether the preview should explain omitted fields.
	 */
	public function has_unavailable_fields(): bool {
		return $this->has_unavailable_fields;
	}

	/**
	 * Return the saved form identity.
	 *
	 * @return int Form ID.
	 */
	public function get_id(): int {
		return $this->data['id'];
	}

	/**
	 * Return the configured title.
	 *
	 * @return string Form title.
	 */
	public function get_title(): string {
		return $this->data['title'];
	}

	/**
	 * Read status only when the loading path supplied it.
	 *
	 * @return string|null Saved status, absent from public projections.
	 */
	public function get_status(): ?string {
		return $this->data['status'] ?? null;
	}

	/**
	 * Return this snapshot's edit version.
	 *
	 * @return int Loaded version.
	 */
	public function get_version(): int {
		return $this->data['version'];
	}

	/**
	 * Read form settings without revalidating or filling defaults.
	 *
	 * @return array Loaded settings.
	 */
	public function get_settings(): array {
		return $this->data['definition']['settings'];
	}

	/**
	 * Read a single form setting.
	 *
	 * @param string $key      Setting name.
	 * @param mixed  $fallback Value for an absent setting.
	 *
	 * @return mixed Loaded setting or fallback.
	 */
	public function get_setting( string $key, $fallback = null ) {
		return $this->data['definition']['settings'][ $key ] ?? $fallback;
	}

	/**
	 * Return explicit saved rows and widths.
	 *
	 * @return array Native layout.
	 */
	public function get_layout(): array {
		return $this->data['definition']['layout'];
	}

	/**
	 * Read derived pages without loading another record or assigning field ownership.
	 *
	 * @return array|\WP_Error Page records in visual order.
	 */
	public function get_pages() {
		$fields   = $this->get_fields();
		$settings = Forms\Pages::settings( array_intersect_key( $this->get_setting( 'pagination', [] ), Forms\Pages::controls() ) );

		if ( is_wp_error( $fields ) ) {
			return $fields;
		}

		if ( is_wp_error( $settings ) ) {
			return $settings;
		}

		return Forms\Pages::derive( $fields, $this->get_layout(), $settings );
	}

	/**
	 * Find a page using its stable boundary ID, not its changing display number.
	 *
	 * @param int $id First-page zero or Page Break field ID.
	 *
	 * @return array|\WP_Error Derived page or failure.
	 */
	public function get_page( int $id ) {
		$pages = $this->get_pages();
		return is_wp_error( $pages ) ? $pages : ( $pages[ $id ] ?? new \WP_Error( 'logical_forms_page_not_found', __( 'Page not found.', 'logical-forms' ), [ 'status' => 404 ] ) );
	}

	/**
	 * Find a field's derived page, including fields inside Sections.
	 *
	 * @param int $id Field identity.
	 *
	 * @return int|\WP_Error Stable page boundary or failure.
	 */
	public function get_field_page( int $id ) {
		$pages = $this->get_pages();

		if ( is_wp_error( $pages ) ) {
			return $pages;
		}

		foreach ( $pages as $page ) {
			if ( in_array( $id, $page['field_ids'], true ) ) {
				return $page['id'];
			}
		}

		return new \WP_Error( 'logical_forms_field_not_found', __( 'Field not found.', 'logical-forms' ), [ 'status' => 404 ] );
	}

	/**
	 * Read a container's detached child layout.
	 *
	 * @param int $group_id Container identity.
	 *
	 * @return array|\WP_Error Child rows or missing container.
	 */
	public function get_group_layout( int $group_id ) {
		return $this->get_layout()['groups'][ $group_id ] ?? new \WP_Error( 'logical_forms_group_not_found', __( 'Section not found in this form.', 'logical-forms' ), [ 'status' => 404 ] );
	}

	/**
	 * Resolve independent child objects in visual order.
	 *
	 * @param int $group_id Container identity.
	 *
	 * @return array|\WP_Error Configured children or failure.
	 */
	public function get_group_fields( int $group_id ) {
		$layout = $this->get_group_layout( $group_id );

		if ( is_wp_error( $layout ) ) {
			return $layout;
		}

		$fields = [];

		foreach ( Forms\Layout::ids( $this->get_layout(), $group_id ) as $id ) {
			$field = $this->get_field( $id );

			if ( is_wp_error( $field ) ) {
				return $field;
			}

			$fields[ $id ] = $field;
		}

		return $fields;
	}

	/**
	 * Find a field's layout owner without duplicating stored membership.
	 *
	 * @param int $field_id Field identity.
	 *
	 * @return int|null|\WP_Error Section ID, main layout or missing field.
	 */
	public function get_field_parent( int $field_id ) {
		if ( ! isset( $this->data['definition']['fields'][ $field_id ] ) ) {
			return new \WP_Error( 'logical_forms_field_not_found', __( 'Field not found in this form.', 'logical-forms' ), [ 'status' => 404 ] );
		}

		return Forms\Layout::parent( $this->get_layout(), $field_id );
	}

	/**
	 * Read depth-first visual order independently of catalog insertion order.
	 *
	 * @return array Numeric field IDs.
	 */
	public function get_field_order(): array {
		return Forms\Layout::ids( $this->get_layout() );
	}

	/**
	 * Resolve current applicability without saving or filtering historical values.
	 *
	 * @param array $field_values Candidate values keyed by field ID.
	 *
	 * @return array|\WP_Error Field-ID visibility map or configuration failure.
	 */
	public function get_field_visibility( array $field_values ) {
		$fields = $this->get_fields();
		$result = is_wp_error( $fields ) ? $fields : Conditions::resolve( $fields, $field_values, $this->to_public_array() );
		return is_wp_error( $result ) ? $result : $result['visibility'];
	}

	/**
	 * Resolve a configured field once per snapshot.
	 *
	 * @param int $id Form-local field ID.
	 *
	 * @return Fields\Field|\WP_Error Configured object or retained-data failure.
	 */
	public function get_field( int $id ) {
		if ( ! isset( $this->data['definition']['fields'][ $id ] ) ) {
			return new \WP_Error( 'logical_forms_field_not_found', __( 'Field not found in this form.', 'logical-forms' ), [ 'status' => 404 ] );
		}

		if ( ! isset( $this->fields[ $id ] ) ) {
			$field = $this->field_registry->create_from_saved( $id, $this->data['definition']['fields'][ $id ], $this->data );

			if ( is_wp_error( $field ) ) {
				return $field;
			}

			$this->fields[ $id ] = $field;
		}

		return $this->fields[ $id ];
	}

	/**
	 * Resolve all fields without silently omitting an unavailable provider.
	 *
	 * @return array|\WP_Error ID-keyed configured fields or failure.
	 */
	public function get_fields() {
		$fields = [];

		foreach ( $this->data['definition']['fields'] as $id => $configuration ) {
			$field = $this->get_field( $id );

			if ( is_wp_error( $field ) ) {
				return $field;
			}

			$fields[ $id ] = $field;
		}

		return $fields;
	}

	/**
	 * Resolve an action without normalizing settings or executing it.
	 *
	 * @param int $id Form-local action ID.
	 *
	 * @return Actions\Action|\WP_Error Configured action or failure.
	 */
	public function get_action( int $id ) {
		if ( ! isset( $this->data['definition']['actions']['items'][ $id ] ) ) {
			return new \WP_Error( 'logical_forms_action_not_found', __( 'Action not found in this form.', 'logical-forms' ), [ 'status' => 404 ] );
		}

		if ( ! isset( $this->actions[ $id ] ) ) {
			$action = $this->action_registry->create( $this->data['definition']['actions']['items'][ $id ] );

			if ( is_wp_error( $action ) ) {
				return $action;
			}

			$this->actions[ $id ] = $action;
		}

		return $this->actions[ $id ];
	}

	/**
	 * Resolve loaded actions in saved area order, including disabled configurations.
	 *
	 * @param string|null $area Optional confirmations, notifications or integrations.
	 *
	 * @return array|\WP_Error ID-keyed configured actions or failure; public objects have none.
	 */
	public function get_actions( ?string $area = null ) {
		$order   = $this->data['definition']['actions']['order'] ?? [];
		$groups  = null === $area ? $order : [ $order[ $area ] ?? [] ];
		$actions = [];

		foreach ( $groups as $ids ) {
			foreach ( $ids as $id ) {
				$action = $this->get_action( $id );

				if ( is_wp_error( $action ) ) {
					return $action;
				}

				$actions[ $id ] = $action;
			}
		}

		return $actions;
	}

	/**
	 * Return the predictable form element identity.
	 *
	 * @return string HTML ID.
	 */
	public function get_html_id(): string {
		return 'logical-forms-form-' . $this->get_id();
	}

	/**
	 * Return a field's predictable input or grouped-field identity.
	 *
	 * @param int $id Form-local field ID.
	 *
	 * @return string HTML ID; individual choice inputs append their existing suffix.
	 */
	public function get_field_html_id( int $id ): string {
		return 'logical-forms-' . $this->get_id() . '-' . $id;
	}

	/**
	 * Export exactly the loaded snapshot without merging derived objects.
	 *
	 * @return array Native record, retaining unknown providers and metadata.
	 */
	public function to_array(): array {
		return $this->data;
	}

	/**
	 * Export only the existing visitor-visible form configuration.
	 *
	 * @return array Public identity, fields, layout and supported display settings.
	 */
	public function to_public_array(): array {
		return [
			'id'         => $this->get_id(),
			'version'    => $this->get_version(),
			'title'      => $this->get_title(),
			'definition' => [
				'fields'   => $this->data['definition']['fields'],
				'layout'   => $this->get_layout(),
				'settings' => Forms\Settings::public_values( $this->get_settings() ),
			],
		];
	}
}
