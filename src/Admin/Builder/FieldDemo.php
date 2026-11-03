<?php
/**
 * Small development panel proving field options without a form builder.
 *
 * @package LogicalForms\Admin\Builder
 */

namespace LogicalForms\Admin\Builder;

use LogicalForms\Admin\Settings\UI\Controls;
use LogicalForms\Fields\Registry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Keep demo HTTP commands and persistence separate from the Field API.
 */
final class FieldDemo {

	/**
	 * Available field behaviors.
	 *
	 * @var Registry
	 */
	private Registry $registry;


	/**
	 * Isolated development storage.
	 *
	 * @var FieldDemoStore
	 */
	private FieldDemoStore $store;


	/**
	 * Receive explicit collaborators without changing the shared UI module.
	 *
	 * @param Registry       $registry  Field registry.
	 * @param FieldDemoStore $store     Demo-only persistence.
	 */
	public function __construct( Registry $registry, FieldDemoStore $store ) {
		$this->registry = $registry;
		$this->store    = $store;
	}

	/**
	 * Build a URL to one fixed development instance.
	 *
	 * @param string $key Instance key.
	 *
	 * @return string Local development URL.
	 */
	public function url( string $key ): string {
		return add_query_arg(
			[
				'page'         => LFORMS_SLUG . '-fields',
				'lforms_field' => $key,
			],
			admin_url( 'admin.php' )
		);
	}

	/**
	 * Prepare the page and handle explicit commands before output.
	 *
	 * @param array $route Registered shell route.
	 *
	 * @return array|\WP_Error Shared-shell view data or a failure.
	 */
	public function load( array $route ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- Shared shell loader contract.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Exact allowlist validation below; do not rename an invalid instance.
		$key = isset( $_GET['lforms_field'] ) ? wp_unslash( $_GET['lforms_field'] ) : 'email';

		if ( ! is_string( $key ) || ! isset( $this->store->seeds()[ $key ] ) ) {
			return new \WP_Error( 'settings_not_found', __( 'Unknown development field instance.', 'logical-forms' ) );
		}

		$state = $this->store->load( $key );

		if ( is_wp_error( $state ) ) {
			return $state;
		}

		$state_values = [
			'key'           => $key,
			'errors'        => [],
			'command_error' => null,
			'test_error'    => null,
			'candidate'     => '',
			'result'        => null,
		];
		$state        = array_merge( $state, $state_values );
		wp_enqueue_style( 'lforms-field-demo', LFORMS_URL . 'build/css/field-demo.min.css', [], LFORMS_VERSION . '-' . filemtime( LFORMS_PATH . 'build/css/field-demo.min.css' ) );
		\LogicalForms\Admin\SettingControls::enqueue();
		wp_enqueue_script( 'lforms-field-demo', LFORMS_URL . 'build/js/field-demo.min.js', [ 'logical-forms-setting-controls' ], LFORMS_VERSION . '-' . filemtime( LFORMS_PATH . 'build/js/field-demo.min.js' ), true );

		if ( 'POST' === sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? '' ) ) ) {
			// The complete command is checked for capability, shape, route-bound nonce and held version below.
			$state = $this->command( $state, wp_unslash( $_POST ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		}

		return [
			'data' => $state,
		];
	}

	/**
	 * Dispatch only this panel's save/test actions.
	 *
	 * @param array $state Fresh saved snapshot.
	 * @param array $post  Unslashed candidate command.
	 *
	 * @return array Request-only view state.
	 */
	private function command( array $state, array $post ): array {
		$key             = $state['key'];
		$action          = $post['lforms_field_action'] ?? '';
		$nonce           = $post['lforms_field_nonce'] ?? '';
		$version         = $post['lforms_field_version'] ?? '';
		$allowed_actions = [
			'save',
			'test',
		];

		if (
			! current_user_can( 'manage_options' )
			|| ! is_string( $action )
			|| ! in_array( $action, $allowed_actions, true )
			|| ! is_string( $nonce )
			|| ! is_string( $version )
			|| ! wp_verify_nonce( $nonce, 'lforms_field_demo:' . $key . ':' . $action )
		) {
			$state['command_error'] = new \WP_Error( 'logical_forms_demo_nonce', __( 'This field request could not be verified. Reload before trying again.', 'logical-forms' ) );
			return $state;
		}

		if ( $state['provider_error'] ) {
			$state['command_error'] = $state['provider_error'];
			return $state;
		}

		if ( 'save' === $action ) {
			$input = $post['settings'] ?? null;

			if ( ! is_array( $input ) || array_keys( $input ) !== [ $key ] || ! is_array( $input[ $key ] ) ) {
				$state['command_error'] = new \WP_Error( 'logical_forms_option_input', __( 'Invalid field options request.', 'logical-forms' ) );
				return $state;
			}

			$schema = $this->registry->definitions()[ $state['field']['type'] ]['settings'];
			$native = $this->registry->get( $state['field']['type'] )->submitted_settings( $input[ $key ] );
			$result = is_wp_error( $native ) ? $native : $this->store->save( $key, $native, $version );

			if ( true === $result ) {
				wp_safe_redirect( add_query_arg( 'lforms_field_saved', '1', $this->url( $key ) ) );
				exit;
			}

			$state['version']       = $version;
			$state['submitted']     = $input[ $key ];
			$state['command_error'] = $result;
			$data                   = $result->get_error_data();
			$state['errors']        = is_array( $data ) && is_array( $data['fields'] ?? null ) ? $data['fields'] : [];
			return $state;
		}

		$input        = $post['logical_forms'] ?? null;
		$field_values = is_array( $input ) ? ( $input['fields'] ?? null ) : null;

		if ( ! is_array( $field_values ) || array_keys( $field_values ) !== [ $key ] || ! hash_equals( $state['version'], $version ) ) {
			$state['command_error'] = new \WP_Error( 'logical_forms_demo_test', __( 'The saved options changed or the test request is invalid. Reload before testing.', 'logical-forms' ) );
			return $state;
		}

		$state['candidate'] = is_string( $field_values[ $key ] ) ? $field_values[ $key ] : '';
		$instance           = $this->registry->create( $key, $state['field'] );
		$result             = is_wp_error( $instance ) ? $instance : $instance->process( $field_values[ $key ] );

		if ( is_wp_error( $result ) ) {
			$state['test_error'] = $result;
		} else {
			$state['result'] = $result;
		}

		return $state;
	}

	/**
	 * Render generated option controls and a separate server-value exercise.
	 *
	 * @param array    $view Shared shell view.
	 * @param Controls $ui   Scoped generic presentation helpers.
	 *
	 * @return void
	 */
	public function render( array $view, Controls $ui ): void {
		$state = $view['data'];
		$key   = $state['key'];
		$field = $state['field'];
		echo '<nav class="lforms-tabs" aria-label="' . esc_attr__( 'Development field instances', 'logical-forms' ) . '">';

		$target_labels = [
			'text'      => __( 'Text', 'logical-forms' ),
			'email'     => __( 'Email', 'logical-forms' ),
			'reference' => __( 'Case reference', 'logical-forms' ),
			'invoice'   => __( 'Invoice reference', 'logical-forms' ),
		];

		foreach ( $target_labels as $target => $label ) {
			echo '<a href="' . esc_url( $this->url( $target ) ) . '"' . ( $target === $key ? ' aria-current="page"' : '' ) . '>' . esc_html( $label ) . '</a>';
		}

		echo '</nav>';
		$ui->notice( __( 'Development panel: options are saved only to its dedicated demo option. Test values are processed for this response and are not stored as entries.', 'logical-forms' ) );

		if ( $state['provider_error'] ) {
			$ui->notice( $state['provider_error']->get_error_message(), 'error' );
			echo '<pre>' . esc_html( wp_json_encode( $field, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE ) ) . '</pre>';
			return;
		}

		if ( $state['command_error'] ) {
			$ui->notice( $state['command_error']->get_error_message(), 'error' );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Cosmetic feedback after the separately verified POST/redirect command.
		if ( '1' === sanitize_text_field( wp_unslash( $_GET['lforms_field_saved'] ?? '' ) ) ) {
			$ui->notice( __( 'Field options saved.', 'logical-forms' ), 'success' );
		}

		$schema = $this->registry->definitions()[ $field['type'] ]['settings'];
		echo '<div class="lforms-field-demo" data-field-demo data-field-key="' . esc_attr( $key ) . '" data-field-settings="' . esc_attr( wp_json_encode( $field['settings'] ) ) . '">';
		$ui->grid_start();
		$ui->panel_start(
			[
				'title' => __( 'Field options', 'logical-forms' ),
			]
		);
		echo '<p>' . esc_html__( 'These controls come from the field declaration.', 'logical-forms' ) . ' <code>' . esc_html( $field['type'] ) . '</code></p>';
		echo '<form method="post" action="' . esc_url( $this->url( $key ) ) . '" data-settings-form data-field-options>';
		$this->metadata( $state, 'save' );
		$editor_field             = $field;
		$editor_field['settings'] = $state['submitted'] ?? $field['settings'];
		$class                    = get_class( $this->registry->get( $field['type'] ) );
		$editor                   = new $class( $key, $editor_field );
		$editor->render_builder_settings( $ui, $state['errors'] );
		echo '<div class="lforms-save"><span data-settings-dirty class="lforms-unsaved" role="status" hidden>' . esc_html__( 'Unsaved changes', 'logical-forms' ) . '</span><button class="button button-primary lforms-button" type="submit"' . ( $this->registry->get( $field['type'] )->supports_builder_settings() ? '' : ' disabled' ) . '>' . esc_html__( 'Save field options', 'logical-forms' ) . '</button></div></form>';
		$ui->panel_end();
		$ui->panel_start(
			[
				'title' => __( 'Try the saved field', 'logical-forms' ),
			]
		);
		echo '<p>' . esc_html__( 'Save options before testing. This calls the field lifecycle without creating a form submission.', 'logical-forms' ) . '</p>';
		echo '<form method="post" action="' . esc_url( $this->url( $key ) ) . '" novalidate data-field-test>';
		$this->metadata( $state, 'test' );
		$instance = $this->registry->create( $key, $field );
		$html     = is_wp_error( $instance ) ? $instance : $instance->render(
			$state['candidate'],
			[
				'id_prefix' => $ui->id( 'value' ),
				'error'     => $state['test_error'] ? $state['test_error']->get_error_message() : '',
			]
		);

		if ( is_wp_error( $html ) ) {
			$ui->notice( $html->get_error_message(), 'error' );
		} else {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Configured Field renderer owns escaping.
			echo $html;
			echo '<p><button class="button lforms-button" type="submit" data-settings-disable-when-dirty>' . esc_html__( 'Test saved field', 'logical-forms' ) . '</button></p>';
		}

		echo '</form>';

		if ( $state['result'] ) {
			$ui->notice( __( 'The value passed field validation.', 'logical-forms' ), 'success' );
			$provider = $this->registry->get( $field['type'] );
			echo '<p>' . esc_html__( 'Canonical value', 'logical-forms' ) . '</p><pre data-canonical-value>' . esc_html( wp_json_encode( $state['result']['value'], JSON_UNESCAPED_UNICODE ) ) . '</pre>';
			echo '<p>' . esc_html__( 'Text formatter', 'logical-forms' ) . '</p><pre>' . esc_html( $this->registry->format( $state['result']['value'], $field, 'text' ) ) . '</pre>';
			echo '<details><summary>' . esc_html__( 'Query descriptors', 'logical-forms' ) . '</summary><pre data-query-values>' . esc_html( wp_json_encode( $state['result']['query_values'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE ) ) . '</pre></details>';
		}

		$ui->panel_end();
		$ui->grid_end();
		echo '<details><summary>' . esc_html__( 'Draft option values', 'logical-forms' ) . '</summary><pre data-draft-settings>' . esc_html( wp_json_encode( $state['submitted'] ?? $field['settings'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE ) ) . '</pre></details>';
		echo '<details><summary>' . esc_html__( 'Saved field configuration', 'logical-forms' ) . '</summary><pre data-saved-field>' . esc_html( wp_json_encode( $field, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE ) ) . '</pre></details>';
		echo '</div>';
	}

	/**
	 * Print route-bound command metadata outside generated field options.
	 *
	 * @param array  $state  Current held snapshot.
	 * @param string $action Save or test.
	 *
	 * @return void
	 */
	private function metadata( array $state, string $action ): void {
		echo '<input type="hidden" name="lforms_field_action" value="' . esc_attr( $action ) . '"><input type="hidden" name="lforms_field_version" value="' . esc_attr( $state['version'] ) . '">';
		wp_nonce_field( 'lforms_field_demo:' . $state['key'] . ':' . $action, 'lforms_field_nonce' );
	}
}
