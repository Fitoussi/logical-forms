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
use LogicalForms\Forms\FieldIds;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Keep the complete first Confirmation provider in one approachable class.
 */
class Confirmation extends ResponseAction {

	/**
	 * Declare the response type and its dedicated administration area.
	 *
	 * @return array Provider metadata.
	 */
	public function definition(): array {
		return [
			'type'      => 'confirmation',
			'label'     => __( 'Confirmation', 'logical-forms' ),
			'area'      => 'confirmations',
			'events'    => [
				'submission.accepted',
			],
			'execution' => 'response',
		];
	}

	/**
	 * Supply the existing generic response for new forms.
	 *
	 * @return array Initial message settings.
	 */
	public function defaults(): array {
		return [
			'mode'    => 'message',
			'format'  => 'text',
			'message' => Responses::fallback()['message'],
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
				'control'    => 'select',
				'value_type' => 'string',
				'label'      => __( 'Confirmation type', 'logical-forms' ),
				'options'    => [
					'message'  => __( 'Message', 'logical-forms' ),
					'page'     => __( 'Page', 'logical-forms' ),
					'redirect' => __( 'Redirect URL', 'logical-forms' ),
				],
			],
			'format'           => [
				'control'    => 'select',
				'value_type' => 'string',
				'label'      => __( 'Message format', 'logical-forms' ),
				'options'    => [
					'text' => __( 'Plain text', 'logical-forms' ),
					'html' => __( 'Basic HTML', 'logical-forms' ),
				],
			],
			'message'          => [
				'control'    => 'editor',
				'value_type' => 'string',
				'max_bytes'  => Responses::MAX_MESSAGE_BYTES,
				'label'      => __( 'Confirmation message', 'logical-forms' ),
			],
			'page_id'          => [
				'control'    => 'text',
				'value_type' => 'integer',
				'label'      => __( 'Page', 'logical-forms' ),
			],
			'url'              => [
				'control'    => 'text',
				'value_type' => 'string',
				'label'      => __( 'Redirect URL', 'logical-forms' ),
			],
			'query_parameters' => [
				'control'    => 'text',
				'value_type' => 'string',
				'max_bytes'  => QueryParameters::MAX_BYTES,
				'label'      => __( 'Query parameters (optional)', 'logical-forms' ),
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
	 * @param array $settings Native complete configuration.
	 * @param array $form Current saved/candidate form.
	 *
	 * @return true|\WP_Error Configuration result.
	 */
	public function validate_settings( array $settings, array $form ) {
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

		if (
			'message' !== $mode
			|| count( $settings ) !== 3
			|| ! isset( $settings['format'], $settings['message'] )
			|| ! is_string( $settings['message'] )
			|| ! in_array( $settings['format'], $allowed_formats, true )
		) {
			return $this->invalid();
		}

		$validated = Responses::validate(
			[
				'type'    => 'message',
				'format'  => $settings['format'],
				'message' => $settings['message'],
			]
		);

		if ( is_wp_error( $validated ) || $validated['message'] !== $settings['message'] ) {
			return $this->invalid();
		}

		return true;
	}

	/**
	 * Return referenced field identities without formatting answers.
	 *
	 * @param array $settings Complete configuration.
	 *
	 * @return array Unique field IDs.
	 */
	public function references( array $settings ): array {
		$templates = ( is_string( $settings['message'] ?? null ) ? $settings['message'] : '' ) . "\n" . ( is_string( $settings['query_parameters'] ?? null ) ? $settings['query_parameters'] : '' );
		preg_match_all( '/\{field:([1-9][0-9]*)\}/', $templates, $matches );
		return array_values( array_unique( array_map( 'intval', $matches[1] ) ) );
	}

	/**
	 * Resolve canonical text values with destination escaping before final KSES.
	 *
	 * @param array $settings Saved configuration.
	 * @param array $entry Newly accepted entry.
	 * @param array $form Accepted form snapshot.
	 *
	 * @return array|\WP_Error Prepared response descriptor.
	 */
	public function prepare( array $settings, array $entry, array $form ) {
		$valid = $this->validate_settings( $settings, $form );

		if ( true !== $valid ) {
			return $valid;
		}

		if ( 'message' !== $settings['mode'] ) {
			$url                 = 'page' === $settings['mode'] ? Responses::page( $settings['page_id'] ) : $settings['url'];
			$resolve_query_value = static function ( $tag ) use ( $entry, $form ) {
				return self::merge_value( $tag, $entry, $form );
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

		$html    = 'html' === $settings['format'];
		$message = preg_replace_callback(
			'/\{([^{}]+)\}/',
			static function ( $tag_match ) use ( $entry, $form, $html ): string {
				$tag   = $tag_match[1];
				$value = self::merge_value( $tag, $entry, $form );
				return $html ? esc_html( $value ) : $value;
			},
			$settings['message']
		);
		return [
			'type'    => 'message',
			'format'  => $settings['format'],
			'message' => $message,
		];
	}

	/**
	 * Resolve the same canonical text for message and query-value merge tags.
	 *
	 * @param string $tag Candidate merge tag.
	 * @param array  $entry Accepted entry.
	 * @param array  $form Accepted form snapshot.
	 *
	 * @return string Canonical text; missing fields are empty, unknown tags stay literal.
	 */
	private static function merge_value( string $tag, array $entry, array $form ): string {
		$allowed_tags = [
			'form_title',
			'entry_id',
		];

		if ( ! in_array( $tag, $allowed_tags, true ) && ( ! preg_match( '/^field:([1-9][0-9]*)$/', $tag, $match ) || ! FieldIds::valid( (int) $match[1] ) || (string) (int) $match[1] !== $match[1] ) ) {
			return '{' . $tag . '}';
		}

		$value = 'form_title' === $tag ? $form['title'] : ( 'entry_id' === $tag ? (string) $entry['id'] : ( isset( $form['definition']['fields'][ (int) substr( $tag, 6 ) ] ) ? ( $entry['answers'][ (int) substr( $tag, 6 ) ] ?? '' ) : '' ) );
		return is_string( $value ) ? $value : '';
	}

	/**
	 * Return validated data; never emit headers or execute external work.
	 *
	 * @param array $payload Prepared descriptor.
	 * @param array $context Verified submission context.
	 *
	 * @return array|\WP_Error Final response.
	 */
	public function respond( array $payload, array $context ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- Shared response contract.
		return Responses::validate( $payload );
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
