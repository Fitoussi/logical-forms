<?php
/**
 * Core form-owned message, local-page and static-redirect response.
 *
 * @package LogicalForms\Actions\Providers
 */

namespace LogicalForms\Actions\Providers;

use LogicalForms\Actions\ResponseAction;
use LogicalForms\Actions\Responses;
use LogicalForms\Actions\QueryParameters;
use LogicalForms\Entries\Storage;
use LogicalForms\MergeTags\Resolver;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Keep the complete first Confirmation provider in one approachable class.
 */
class Confirmation extends ResponseAction {

	/**
	 * Registered type identity.
	 *
	 * @var string
	 */
	protected string $type = 'confirmation';

	/**
	 * Dedicated settings area.
	 *
	 * @var string
	 */
	protected string $area = 'confirmations';

	/**
	 * Preserve saved values when their setting declarations are unavailable.
	 *
	 * @var bool
	 */
	protected bool $retain_unavailable_settings = true;

	/**
	 * Return the translated type title independently of configured names.
	 *
	 * @return string Type title.
	 */
	public function get_title(): string {
		return __( 'Confirmation', 'logical-forms' );
	}

	/**
	 * Supply the existing generic response for new forms.
	 *
	 * @return array Initial message settings.
	 */
	public function defaults(): array {
		return [
			'mode'       => 'message',
			'format'     => 'text',
			'appearance' => 'plain',
			'message'    => Responses::fallback()['message'],
		];
	}

	/**
	 * Describe native values independently of the page adapter.
	 *
	 * @param array $form Current form context.
	 *
	 * @return array Native schema and control declarations.
	 */
	public function settings_fields( array $form ): array { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- Shared provider contract.
		return [
			'mode'             => [
				'type'       => 'select',
				'value_type' => 'string',
				'label'      => __( 'Confirmation type', 'logical-forms' ),
				'attributes' => [ 'aria-required' => 'true' ],
				'options'    => [
					'message'  => __( 'Message', 'logical-forms' ),
					'page'     => __( 'Page', 'logical-forms' ),
					'redirect' => __( 'Redirect URL', 'logical-forms' ),
				],
			],
			'format'           => [
				'type'       => 'select',
				'value_type' => 'string',
				'label'      => __( 'Message format', 'logical-forms' ),
				'options'    => [
					'text' => __( 'Plain text', 'logical-forms' ),
					'html' => __( 'Basic HTML', 'logical-forms' ),
				],
			],
			'appearance'       => [
				'type'        => 'select',
				'value_type'  => 'string',
				'label'       => __( 'Message appearance', 'logical-forms' ),
				'description' => sprintf(
					/* translators: %s: Example HTML for a notice around part of a confirmation. */
					__( 'Plain has no surrounding box. Notice styles the whole message. With Plain, use %s in the Code editor to style one section, then place {all_fields} below it.', 'logical-forms' ),
					'<div class="logical-forms-confirmation-notice">Thank you!</div>'
				),
				'options'     => [
					'plain'  => __( 'Plain', 'logical-forms' ),
					'notice' => __( 'Notice', 'logical-forms' ),
				],
			],
			'message'          => [
				'type'       => 'editor',
				'value_type' => 'string',
				'max_bytes'  => Responses::MAX_MESSAGE_BYTES,
				'label'      => __( 'Confirmation message', 'logical-forms' ),
				'attributes' => [ 'aria-required' => 'true' ],
			],
			'page_id'          => [
				'type'       => 'text',
				'value_type' => 'integer',
				'label'      => __( 'Page', 'logical-forms' ),
				'attributes' => [ 'aria-required' => 'true' ],
			],
			'url'              => [
				'type'       => 'text',
				'value_type' => 'string',
				'label'      => __( 'Redirect URL', 'logical-forms' ),
				'attributes' => [ 'aria-required' => 'true' ],
			],
			'query_parameters' => [
				'type'        => 'text',
				'value_type'  => 'string',
				'max_bytes'   => QueryParameters::MAX_BYTES,
				'label'       => __( 'Query parameters (optional)', 'logical-forms' ),
				'description' => __( 'Example: source=contact&reference={entry_id}. Merge tags are supported in values. A matching key replaces its existing URL values.', 'logical-forms' ),
			],
		];
	}

	/**
	 * Apply ordinary WordPress post-content filtering for explicitly configured HTML messages.
	 *
	 * @param array $settings Candidate settings.
	 * @param array $form Current form context.
	 *
	 * @return array Canonical settings, retaining oversized input for rejection.
	 */
	public function normalize_settings( array $settings, array $form ): array { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- Shared provider context.

		if ( 'html' === ( $settings['format'] ?? null ) && is_string( $settings['message'] ?? null ) && strlen( $settings['message'] ) <= Responses::MAX_MESSAGE_BYTES ) {
			$settings['message'] = wp_kses( $settings['message'], Responses::tags(), wp_allowed_protocols() );
		}

		if ( '' === ( $settings['query_parameters'] ?? null ) ) {
			unset( $settings['query_parameters'] );
		}

		return $settings;
	}

	/**
	 * Require one closed settings mode and safe content or destination.
	 *
	 * @param array $settings Validated core and add-on settings.
	 * @param array $form Current saved/candidate form.
	 *
	 * @return true|\WP_Error Configuration result.
	 */
	public function validate_settings( array $settings, array $form ) {
		$settings      = array_intersect_key( $settings, $this->settings_fields( $form ) );
		$mode          = $settings['mode'] ?? '';
		$allowed_modes = [
			'page',
			'redirect',
		];

		if ( in_array( $mode, $allowed_modes, true ) ) {
			$key                   = 'page' === $mode ? 'page_id' : 'url';
			$allowed_settings_keys = [
				'mode',
				$key,
				'query_parameters',
			];

			if ( array_diff( array_keys( $settings ), $allowed_settings_keys ) || ! isset( $settings[ $key ] ) ) {
				return $this->invalid();
			}

			$url = 'page' === $mode ? Responses::page( $settings[ $key ] ) : $settings[ $key ];

			if ( ! is_string( $url ) || ! Responses::url( $url ) ) {
				return $this->invalid();
			}

			$query = QueryParameters::append( $url, array_key_exists( 'query_parameters', $settings ) ? $settings['query_parameters'] : '', '__return_empty_string' );
			return is_wp_error( $query ) ? $query : true;
		}

		$allowed_formats = [
			'text',
			'html',
		];
		$message_keys    = [
			'mode',
			'format',
			'appearance',
			'message',
		];

		if (
			'message' !== $mode
			|| array_diff( array_keys( $settings ), $message_keys )
			|| ! isset( $settings['format'], $settings['message'] )
			|| ! is_string( $settings['message'] )
			|| ! in_array( $settings['format'], $allowed_formats, true )
		) {
			return $this->invalid();
		}

		$validated = Responses::validate(
			[
				'type'       => 'message',
				'format'     => $settings['format'],
				'appearance' => array_key_exists( 'appearance', $settings ) ? $settings['appearance'] : 'plain',
				'message'    => $settings['message'],
			]
		);

		if ( is_wp_error( $validated ) || $validated['message'] !== $settings['message'] ) {
			return $this->invalid();
		}

		return true;
	}

	/**
	 * Return referenced field identities without formatting field values.
	 *
	 * @return array Unique field IDs.
	 */
	public function references(): array {
		$settings  = $this->get_settings();
		$templates = ( is_string( $settings['message'] ?? null ) ? $settings['message'] : '' ) . "\n" . ( is_string( $settings['query_parameters'] ?? null ) ? $settings['query_parameters'] : '' );
		preg_match_all( '/\{field:([1-9][0-9]*)(?:\.[a-z][a-z0-9_]{0,63})?\}/', $templates, $matches );
		return array_values( array_unique( array_map( 'intval', $matches[1] ) ) );
	}

	/**
	 * Resolve canonical text values with destination escaping before final KSES.
	 *
	 * @param array $entry Newly accepted entry.
	 * @param array $form Accepted form snapshot.
	 *
	 * @return array|\WP_Error Prepared response descriptor.
	 */
	public function prepare( array $entry, array $form ) {
		$settings = $this->validated_settings( $form );

		if ( is_wp_error( $settings ) ) {
			return $settings;
		}

		if ( 'message' !== $settings['mode'] ) {
			$url                 = 'page' === $settings['mode'] ? Responses::page( $settings['page_id'] ) : $settings['url'];
			$resolve_query_value = static function ( $tag ) use ( $entry, $form ) {
				return Resolver::value( $tag, $entry, $form, [ 'surface' => 'query_parameters' ] );
			};
			$url                 = QueryParameters::append( $url, array_key_exists( 'query_parameters', $settings ) ? $settings['query_parameters'] : '', $resolve_query_value );

			if ( is_wp_error( $url ) ) {
				return $url;
			}

			return [
				'type' => 'redirect',
				'url'  => $url,
			];
		}

		return [
			'type'       => 'message',
			'format'     => $settings['format'],
			'appearance' => $settings['appearance'] ?? 'plain',
			'message'    => Resolver::replace( $settings['message'], $entry, $form, 'confirmation', 'html' === $settings['format'] ),
		];
	}

	/**
	 * Return a bounded configuration error.
	 *
	 * @return \WP_Error Safe failure.
	 */
	private function invalid(): \WP_Error {
		return Storage::error( 'logical_forms_confirmation_settings', __( 'Check the confirmation type, message formatting and destination.', 'logical-forms' ), 400 );
	}
}
