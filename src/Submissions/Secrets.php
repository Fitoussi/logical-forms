<?php
/**
 * Request-local credential validation and deliberate integration handoff.
 *
 * @package LogicalForms\Submissions
 */

namespace LogicalForms\Submissions;

use LogicalForms\Conditions;
use LogicalForms\Fields\Password;
use LogicalForms\Fields\Registry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Never place credentials in an entry, action payload or ordinary hook context.
 */
final class Secrets implements \JsonSerializable {

	/**
	 * Validated passwords, retained only until their explicit consumer runs.
	 *
	 * @var array
	 */
	private array $values = [];

	/**
	 * Browser-only confirmation for successful native page navigation.
	 *
	 * @var array
	 */
	private array $confirmations = [];

	/**
	 * Prevent construction of an unvalidated secret container.
	 */
	private function __construct() {}

	/**
	 * Check active Password fields independently of ordinary answer processing.
	 *
	 * @param Registry   $registry Current registered providers.
	 * @param array      $form Current form definition.
	 * @param array      $answers Nonsecret condition sources.
	 * @param array      $input Dedicated browser secret envelope.
	 * @param array|null $scope Page field IDs or null for final submission.
	 * @return self|\WP_Error Validated request-only credentials or safe field errors.
	 */
	public static function prepare( Registry $registry, array $form, array $answers, array $input, ?array $scope = null ) {
		$secrets   = new self();
		$fields    = [];
		$passwords = false;

		foreach ( $form['definition']['fields'] as $definition ) {
			if ( $registry->get( $definition['type'] ) instanceof Password ) {
				$passwords = true;
				break;
			}
		}

		if ( ! $passwords && ! $input ) {
			return $secrets;
		}

		foreach ( $form['definition']['fields'] as $id => $definition ) {
			$field = $registry->create_from_saved( $id, $definition, $form );

			if ( is_wp_error( $field ) ) {
				return $field;
			}

			$fields[ $id ] = $field;
		}

		foreach ( $input as $id => $pair ) {
			$keys = [ 'value', 'confirmation' ];

			if ( ! isset( $fields[ $id ] ) || ! $fields[ $id ] instanceof Password || ! is_array( $pair ) || array_diff( array_keys( $pair ), $keys ) ) {
				return new \WP_Error( 'logical_forms_secret_arguments', __( 'The password input could not be read. Please enter it again.', 'logical-forms' ) );
			}

			$value        = $fields[ $id ]->normalize_value( $pair['value'] ?? '' );
			$confirmation = $fields[ $id ]->normalize_value( $pair['confirmation'] ?? '' );

			if ( is_wp_error( $value ) || is_wp_error( $confirmation ) ) {
				return new \WP_Error( 'logical_forms_secret_arguments', __( 'The password input could not be read. Please enter it again.', 'logical-forms' ) );
			}

			$secrets->values[ $id ]        = $value;
			$secrets->confirmations[ $id ] = $confirmation;
		}

		$resolved = Conditions::resolve( $fields, $answers, $form );

		if ( is_wp_error( $resolved ) ) {
			return $resolved;
		}

		$errors = [];

		foreach ( $fields as $id => $field ) {
			if ( ! $field instanceof Password ) {
				continue;
			}

			if ( ! ( $resolved['visibility'][ $id ] ?? false ) ) {
				unset( $secrets->values[ $id ], $secrets->confirmations[ $id ] );
				continue;
			}

			if ( null !== $scope && ! in_array( $id, $scope, true ) ) {
				continue;
			}

			$pair   = $input[ $id ] ?? [];
			$value  = $pair['value'] ?? '';
			$result = $field->validate_secret( $value, $pair['confirmation'] ?? '' );

			if ( is_wp_error( $result ) ) {
				$errors[ $id ] = [
					'code'    => $result->get_error_code(),
					'message' => $result->get_error_message(),
				];
			} elseif ( '' !== $value ) {
				$secrets->values[ $id ] = $value;
			}
		}

		return $errors ? new \WP_Error(
			'logical_forms_entry_validation',
			__( 'Please review the highlighted fields.', 'logical-forms' ),
			[
				'fields' => $errors,
				'status' => 422,
			]
		) : $secrets;
	}

	/**
	 * Refuse passwords sent through ordinary field maps before generic hooks run.
	 *
	 * @param Registry $registry Registered provider catalog.
	 * @param array    $form Current form definition.
	 * @param array    $answers Ordinary answer map.
	 * @return true|\WP_Error Whether the ordinary channel is credential-free.
	 */
	public static function check_answers( Registry $registry, array $form, array $answers ) {
		foreach ( $answers as $id => $value ) {
			$provider = $registry->get( $form['definition']['fields'][ $id ]['type'] ?? '' );

			if ( $provider && $provider->is_sensitive() ) {
				return new \WP_Error( 'logical_forms_secret_storage', __( 'Passwords cannot be saved as entry answers.', 'logical-forms' ) );
			}
		}

		return true;
	}

	/**
	 * Deliver one password once to an explicitly registered credential consumer.
	 *
	 * @param int $field_id Configured Password field identity.
	 * @return string|null Password, or null when absent or already consumed.
	 */
	public function take( int $field_id ): ?string {
		$value = $this->values[ $field_id ] ?? null;
		unset( $this->values[ $field_id ] );
		return $value;
	}

	/**
	 * Test presence without exposing or consuming credential bytes.
	 *
	 * @param int $field_id Configured sensitive field.
	 * @return bool Whether a nonempty credential remains available.
	 */
	public function has_value( int $field_id ): bool {
		return isset( $this->values[ $field_id ] ) && '' !== $this->values[ $field_id ];
	}

	/**
	 * Drop unused credentials after the dedicated handoff finishes.
	 *
	 * @return void
	 */
	public function clear(): void {
		$this->values        = [];
		$this->confirmations = [];
	}

	/**
	 * Carry current browser inputs only after successful native page navigation.
	 *
	 * Failed submissions never supply this container to the renderer. REST output
	 * omits it entirely, and no saved/default account password is ever populated.
	 *
	 * Run after ordinary markup filters so those hooks receive only empty inputs.
	 *
	 * @param string $html Final native response markup.
	 * @return string Current browser controls, with no retained copy.
	 * @internal
	 */
	public function populate_markup( string $html ): string {
		$tags = new \WP_HTML_Tag_Processor( $html );

		while ( $tags->next_tag( 'INPUT' ) ) {
			$name = $tags->get_attribute( 'name' );

			if ( 'password' !== $tags->get_attribute( 'type' ) || ! is_string( $name ) || ! preg_match( '/^logical_forms\[secrets\]\[([1-9][0-9]*)\]\[(value|confirmation)\]$/D', $name, $match ) ) {
				continue;
			}

			$id    = (int) $match[1];
			$value = 'confirmation' === $match[2] ? ( $this->confirmations[ $id ] ?? null ) : ( $this->values[ $id ] ?? null );

			if ( null !== $value ) {
				$tags->set_attribute( 'value', $value );
			}
		}

		$this->clear();
		return $tags->get_updated_html();
	}

	/**
	 * Keep JSON-based logging and payloads free of credentials.
	 *
	 * @return array Empty public representation.
	 */
	public function jsonSerialize(): array {
		return [];
	}

	/**
	 * Redact debug output, including exceptional integration diagnostics.
	 *
	 * @return array Empty debug representation.
	 */
	public function __debugInfo(): array {
		return [];
	}

	// phpcs:disable Squiz.Commenting.FunctionComment.InvalidNoReturn -- This security boundary always throws.
	/**
	 * Reject accidental PHP persistence rather than serializing private properties.
	 *
	 * @return array Never returned.
	 * @throws \LogicException When a caller attempts persistence.
	 */
	public function __serialize(): array {
		throw new \LogicException( 'Request-only credentials cannot be serialized.' );
	}
	// phpcs:enable Squiz.Commenting.FunctionComment.InvalidNoReturn
}
