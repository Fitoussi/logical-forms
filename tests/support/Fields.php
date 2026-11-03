<?php
/**
 * Shared test conveniences for native field results and editor assertions.
 *
 * @package LogicalForms\Tests
 */

namespace LogicalForms\Tests;

use LogicalForms\Fields\Registry;
use LogicalForms\Fields\Select;
use LogicalForms\Fields\Text;
use LogicalForms\Settings\Schema;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Keep existing outcome assertions concise while exercising configured objects.
 */
final class FieldOperations {

	/**
	 * Receive the actual registered catalog.
	 *
	 * @param Registry $registry Field registry.
	 */
	public function __construct( private Registry $registry ) {
	}

	/**
	 * Return native configuration for fixture-building assertions.
	 *
	 * @param array $field Candidate configuration.
	 *
	 * @return array|\WP_Error Prepared native field.
	 */
	public function prepare( array $field ) {
		$instance = $this->registry->create( 0, $field );
		return is_wp_error( $instance ) ? $instance : $instance->to_array();
	}

	/**
	 * Process a candidate through a fresh configured field.
	 *
	 * @param array $field   Configuration.
	 * @param mixed $value   Candidate value.
	 * @param array $form    Form context.
	 * @param array $context Operation context.
	 *
	 * @return array|\WP_Error Field outcome.
	 */
	public function process( array $field, $value, array $form = [], array $context = [] ) {
		$instance = $this->registry->create( $context['field_id'] ?? 0, $field );
		return is_wp_error( $instance ) ? $instance : $instance->process( $value, $form, $context );
	}

	/**
	 * Render a fixture through the configured field API.
	 *
	 * @param int|string $id      Field identity.
	 * @param array      $field   Configuration.
	 * @param mixed      $value   Display value.
	 * @param array      $context Render context.
	 *
	 * @return string|\WP_Error Rendered output.
	 */
	public function render( int|string $id, array $field, $value = '', array $context = [] ) {
		$instance = $this->registry->create( $id, $field );
		return is_wp_error( $instance ) ? $instance : $instance->render( $value, $context );
	}
}

/**
 * Expose protected declaration builders only to test fixtures.
 */
final class SettingDeclarations extends Select {

	/**
	 * Exercise one inherited constructor without a runtime utility facade.
	 *
	 * @param string $method Declaration helper.
	 * @param array  $args   Helper arguments.
	 *
	 * @return array Native declaration.
	 */
	public static function make( string $method, array $args = [] ): array {
		$field = new self();
		return $field->{$method . '_setting'}( ...$args );
	}

	/**
	 * Validate field declaration defaults through the shared data contract.
	 *
	 * @param array $schema Candidate settings.
	 *
	 * @return true|\WP_Error Validation outcome.
	 */
	public static function schema( array $schema ) {
		$prepared = Schema::declarations( $schema );
		return is_wp_error( $prepared ) ? $prepared : Schema::field_defaults( $prepared );
	}

	/**
	 * Prepare native fixture settings.
	 *
	 * @param array $input  Candidate values.
	 * @param array $schema Candidate declarations.
	 *
	 * @return array|\WP_Error Native settings.
	 */
	public static function values( array $input, array $schema ) {
		$prepared = Schema::declarations( $schema );
		return is_wp_error( $prepared ) ? $prepared : Schema::values( $input, $prepared, true );
	}
}

/**
 * Exercise builder output independently of saved configuration.
 */
final class BuilderControls {

	/**
	 * Construct an editor-only fixture with the supplied declarations.
	 *
	 * @param array      $schema Setting declarations.
	 * @param array      $values Values, including rejected transport values.
	 * @param int|string $id     Field identity.
	 *
	 * @return Text Editor fixture.
	 */
	private function field( array $schema, array $values = [], int|string $id = 0 ): Text {
		$field = new class( $id, [ 'settings' => $values ] ) extends Text {

			/**
			 * Fixture-owned declarations.
			 *
			 * @var array
			 */
			public array $schema = [];

			/**
			 * Return the fixture's available settings.
			 *
			 * @return array Native declarations.
			 */
			public function get_settings_fields(): array {
				return $this->schema;
			}
		};
		$field->schema = $schema;
		return $field;
	}

	/**
	 * Check editor availability.
	 *
	 * @param array $schema Setting declarations.
	 *
	 * @return bool Whether widgets are available.
	 */
	public function supports( array $schema ): bool {
		return $this->field( $schema )->supports_builder_settings();
	}

	/**
	 * Convert fixture HTTP settings.
	 *
	 * @param array $input  Unslashed values.
	 * @param array $schema Setting declarations.
	 *
	 * @return array|\WP_Error Native settings.
	 */
	public function submitted( array $input, array $schema ) {
		return $this->field( $schema )->submitted_settings( $input );
	}

	/**
	 * Render fixture controls through Field's builder method.
	 *
	 * @param mixed  $ui     UI helpers.
	 * @param string $id     Field key.
	 * @param array  $schema Declarations.
	 * @param array  $values Candidate settings.
	 * @param array  $errors Field errors.
	 *
	 * @return void
	 */
	public function render( $ui, string $id, array $schema, array $values, array $errors = [] ): void {
		$this->field( $schema, $values, $id )->render_builder_settings( $ui, $errors );
	}
}
