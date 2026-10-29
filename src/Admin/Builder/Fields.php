<?php
/**
 * Server-side draft field preparation and rendering for the builder.
 *
 * @package LogicalForms\Admin\Builder
 */

namespace LogicalForms\Admin\Builder;

use LogicalForms\Forms;
use LogicalForms\Forms\Definition;
use LogicalForms\Forms\FieldIds;
use LogicalForms\Fields\Processor;
use LogicalForms\Fields\Registry;
use LogicalForms\Admin\Settings\UI\Controls;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reuse PHP providers without saving the form on each editor operation.
 */
final class Fields {

	/**
	 * Shared configuration store and allocator.
	 *
	 * @var Forms
	 */
	private Forms $forms;

	/**
	 * Shared field lifecycle.
	 *
	 * @var Processor
	 */
	private Processor $processor;

	/**
	 * Registered provider definitions.
	 *
	 * @var Registry
	 */
	private Registry $registry;

	/**
	 * Compose the same services used by the editor and frontend.
	 *
	 * @param Forms     $forms Form storage.
	 * @param Processor $processor Field lifecycle.
	 * @param Registry  $registry Field providers.
	 */
	public function __construct( Forms $forms, Processor $processor, Registry $registry ) {
		$this->forms     = $forms;
		$this->processor = $processor;
		$this->registry  = $registry;
	}

	/**
	 * Prepare a new instance or refresh an existing unsaved instance.
	 *
	 * @param int   $form_id Owning form.
	 * @param array $body Native JSON command.
	 * @param bool  $create Reserve a new identity rather than refresh markup.
	 *
	 * @return array|\WP_Error Field configuration, allocation proof and markup.
	 */
	public function request( int $form_id, array $body, bool $create ) {
		$form = $this->forms->get( $form_id );

		if ( is_wp_error( $form ) ) {
			return $form;
		}

		$allowed_body_keys = [
			'version',
			'field',
			'field_id',
			'token',
			'definition',
			'title',
		];

		if (
			! is_int( $body['version'] ?? null )
			|| $body['version'] < 1
			|| ! is_array( $body['field'] ?? null )
			|| array_diff( array_keys( $body ), $allowed_body_keys )
			|| ( $create && ( isset( $body['field_id'] ) || isset( $body['token'] ) ) )
		) {
			return $this->error( 'logical_forms_request', __( 'Send a valid field command and edit version.', 'logical-forms' ) );
		}

		if ( $body['version'] !== $form['version'] || 'trash' === $form['status'] ) {
			return $this->error( 'logical_forms_conflict', __( 'This form changed. Your draft was retained; reload before trying again.', 'logical-forms' ), 409 );
		}

		if ( isset( $body['title'] ) && ! is_string( $body['title'] ) ) {
			return $this->error( 'logical_forms_request', __( 'Invalid draft title.', 'logical-forms' ) );
		}

		$context          = $form;
		$context['title'] = sanitize_text_field( $body['title'] ?? $form['title'] );

		if ( isset( $body['definition'] ) ) {
			if ( ! Definition::readable( $body['definition'] ) ) {
				return $this->error( 'logical_forms_request', __( 'Invalid draft form context.', 'logical-forms' ) );
			}

			$context['definition'] = $body['definition'];
		}

		$field = $this->processor->prepare( $body['field'] );

		if ( is_wp_error( $field ) ) {
			$field->add_data(
				array_merge(
					(array) $field->get_error_data(),
					[ 'status' => 400 ]
				)
			);
			return $field;
		}

		if ( $create ) {
			$allocation = $this->forms->allocate_field_id( $form_id, $body['version'] );

			if ( is_wp_error( $allocation ) ) {
				return $allocation;
			}

			$id = $allocation['field_id'];
		} else {
			$id = $body['field_id'] ?? null;

			if ( ! FieldIds::valid( $id ) || ( ! isset( $form['definition']['fields'][ $id ] ) && ! FieldIds::verified( $form_id, $id, $body['token'] ?? null ) ) || $id >= $form['next_field_id'] ) {
				return $this->error( 'logical_forms_field_id', __( 'Use an allocated field ID from this form.', 'logical-forms' ) );
			}
		}

		return $this->markup( $form_id, $id, $field, $context );
	}

	/**
	 * Render actual instance settings through the provider on initial load or REST.
	 *
	 * @param int   $form_id Form identity.
	 * @param int   $id Field identity.
	 * @param array $field Field settings.
	 * @param array $form Current draft context, not assumed saved.
	 *
	 * @return array|\WP_Error Rendered instance or provider failure.
	 */
	public function markup( int $form_id, int $id, array $field, array $form ) {
		// Extensions see draft context but never storage metadata or allocation tokens.
		$context                                = [
			'id'         => $form_id,
			'title'      => $form['title'],
			'definition' => $form['definition'],
		];
		$context['definition']['fields'][ $id ] = $field;
		$preview                                = $this->processor->render(
			$id,
			$field,
			'',
			[
				'id_prefix' => 'lforms-builder-' . $form_id,
				'surface'   => 'builder_preview',
				'form'      => $context,
			]
		);

		if ( is_wp_error( $preview ) ) {
			return $this->error( 'logical_forms_render_failed', $preview->get_error_message() );
		}

		$definition = $this->registry->definitions()[ $field['type'] ] ?? null;
		$options    = new FieldOptionsRenderer();

		if ( ! $definition || ! $options->supports( $definition['settings'] ) ) {
			return $this->error( 'logical_forms_option_renderer', __( 'This field needs a supported option editor.', 'logical-forms' ) );
		}

		$ui = new Controls(
			[
				'prefix'   => LFORMS_PREFIX,
				'instance' => 'builder-field-' . $id,
			]
		);
		ob_start();
		try {
			$options->render( $ui, (string) $id, $definition['settings'], $field['settings'] );
			$html = ob_get_contents();
		} finally {
			ob_end_clean();
		}

		return [
			'field_id' => $id,
			'field'    => $field,
			'token'    => FieldIds::token( $form_id, $id ),
			'preview'  => $preview,
			'options'  => $html,
		];
	}

	/**
	 * Return an actionable builder error without exposing server internals.
	 *
	 * @param string $code Stable error code.
	 * @param string $message Safe translated message.
	 * @param int    $status HTTP status.
	 *
	 * @return \WP_Error Command failure.
	 */
	private function error( string $code, string $message, int $status = 400 ): \WP_Error {
		return new \WP_Error(
			$code,
			$message,
			[
				'status' => $status,
			]
		);
	}
}
