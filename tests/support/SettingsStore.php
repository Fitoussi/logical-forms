<?php
/**
 * Test-only storage for integration fixture values only.
 *
 * @package LogicalForms\Admin
 */

namespace LogicalForms\Tests;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Exercise the UI callback contract without registering a product screen.
 */
final class SettingsStore {

	/**
	 * Dedicated option, replaceable with a unique owned key by integration tests.
	 *
	 * @var string
	 */
	private string $option;

	/**
	 * Configure the isolated fixture store.
	 *
	 * @param string $option Owned option name.
	 */
	public function __construct( string $option ) {
		$this->option = $option;
	}

	/**
	 * Supply unsaved fixture values without creating an option on page load.
	 *
	 * @return array Known groups and defaults.
	 */
	private function defaults(): array {
		return [
			'general'              => [
				'name'          => 'Example workspace',
				'contact_email' => 'fixture@example.test',
				'website'       => '',
				'priority'      => 'standard',
				'enabled'       => false,
			],
			'emails_sender'        => [
				'sender_name'  => 'Logical Forms Fixture',
				'sender_email' => 'fixture@example.test',
			],
			'emails_notifications' => [
				'enabled' => false,
				'subject' => 'Example notification',
				'message' => "This is a settings preview.\nNo notification will be sent.",
			],
			'controls'             => [
				'amount'     => '10.50',
				'date'       => '',
				'categories' => [
					'design',
					'support',
				],
				'notes'      => "Example notes\non two lines.",
			],
		];
	}

	/**
	 * Read a fresh database value so CAS and the held digest describe one snapshot.
	 *
	 * @return array|\WP_Error Raw option and decoded groups.
	 */
	private function read() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Read the exact current value used by the fixture's compare-and-swap command.
		$raw = $wpdb->get_var( $wpdb->prepare( 'SELECT option_value FROM %i WHERE option_name=%s', $wpdb->options, $this->option ) );

		if ( $wpdb->last_error ) {
			return new \WP_Error( 'fixture_storage', __( 'Fixture settings could not be read.', 'logical-forms' ) );
		}

		$values = null === $raw ? [] : maybe_unserialize( $raw );

		if ( ! is_array( $values ) ) {
			return new \WP_Error( 'fixture_storage', __( 'Fixture settings have an unexpected format.', 'logical-forms' ) );
		}

		return [
			'raw'    => $raw,
			'groups' => $values,
		];
	}

	/**
	 * Load one group and its held digest from the same snapshot.
	 *
	 * @param string $group Known fixture group.
	 *
	 * @return array|\WP_Error Values and version.
	 */
	public function load( string $group ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return new \WP_Error( 'fixture_forbidden', __( 'You cannot view these settings.', 'logical-forms' ) );
		}

		$defaults = $this->defaults();

		if ( ! isset( $defaults[ $group ] ) ) {
			return new \WP_Error( 'fixture_group', __( 'Unknown fixture settings group.', 'logical-forms' ) );
		}

		$snapshot = $this->read();

		if ( is_wp_error( $snapshot ) ) {
			return $snapshot;
		}

		$values = array_replace( $defaults[ $group ], is_array( $snapshot['groups'][ $group ] ?? null ) ? $snapshot['groups'][ $group ] : [] );
		return [
			'values'  => $values,
			'version' => hash( 'sha256', wp_json_encode( $values ) ),
		];
	}

	/**
	 * Validate one group, preserve other groups and refuse stale/competing writes.
	 *
	 * @param string $group   Known group.
	 * @param array  $input   Untrusted unslashed values.
	 * @param string $version Digest held by the submitted form.
	 *
	 * @return true|\WP_Error Committed result.
	 */
	public function save( string $group, array $input, string $version ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return new \WP_Error( 'fixture_forbidden', __( 'You cannot change these settings.', 'logical-forms' ) );
		}

		$values = $this->validate( $group, $input );

		if ( is_wp_error( $values ) ) {
			return $values;
		}

		$snapshot = $this->read();

		if ( is_wp_error( $snapshot ) ) {
			return $snapshot;
		}

		$defaults = $this->defaults();
		$current  = array_replace( $defaults[ $group ], is_array( $snapshot['groups'][ $group ] ?? null ) ? $snapshot['groups'][ $group ] : [] );

		if ( ! hash_equals( hash( 'sha256', wp_json_encode( $current ) ), $version ) ) {
			return new \WP_Error( 'fixture_conflict', __( 'These fixture settings changed in another session. Reload to review the saved values.', 'logical-forms' ) );
		}

		$next           = $snapshot['groups'];
		$next[ $group ] = $values;
		$serialized     = maybe_serialize( $next );

		if ( $serialized === $snapshot['raw'] ) {
			return true;
		}

		if ( null === $snapshot['raw'] ) {
			$written = add_option( $this->option, $next, '', false );
		} else {
			global $wpdb;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Atomic CAS on this fixture-owned option; no generic framework persistence.
			$written = 1 === $wpdb->query( $wpdb->prepare( 'UPDATE %i SET option_value=%s WHERE option_name=%s AND BINARY option_value=%s', $wpdb->options, $serialized, $this->option, $snapshot['raw'] ) );
			wp_cache_delete( $this->option, 'options' );
			wp_cache_delete( 'alloptions', 'options' );
			wp_cache_delete( 'notoptions', 'options' );
		}

		if ( ! $written ) {
			return new \WP_Error( 'fixture_write_failed', __( 'Fixture settings could not be saved. Another save may have intervened; reload before retrying.', 'logical-forms' ) );
		}

		return true;
	}

	/**
	 * Apply the fixture's own value rules, outside the reusable Settings folder.
	 *
	 * @param string $group Known group.
	 * @param array  $input Untrusted values.
	 *
	 * @return array|\WP_Error Canonical values or field errors.
	 */
	private function validate( string $group, array $input ) {
		$defaults = $this->defaults();

		if ( ! isset( $defaults[ $group ] ) || array_diff( array_keys( $input ), array_keys( $defaults[ $group ] ) ) ) {
			return new \WP_Error( 'fixture_invalid_input', __( 'Unknown fixture setting.', 'logical-forms' ) );
		}

		$values       = [];
		$errors       = [];
		$allowed_raws = [
			'0',
			'1',
		];
		$allowed_keys = [
			'message',
			'notes',
		];

		foreach ( $defaults[ $group ] as $key => $default ) {
			$raw = $input[ $key ] ?? ( is_bool( $default ) ? '0' : '' );

			if ( is_bool( $default ) ) {
				if ( ! in_array( $raw, $allowed_raws, true ) ) {
					$errors[ $key ] = __( 'Choose a valid checkbox value.', 'logical-forms' );
				}

				$values[ $key ] = '1' === $raw;
			} elseif ( is_array( $default ) ) {
				$raw = '' === $raw ? [] : $raw;

				if (
					! is_array( $raw )
					|| array_filter(
						$raw,
						static function ( $value ) {
							// phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition -- This initializes a callback-local list, not its enclosing condition.
							$allowed_values = [
								'design',
								'support',
								'development',
								'content',
								'research',
							];

							return ! is_string( $value ) || ! in_array( $value, $allowed_values, true );
						}
					)
				) {
					$errors[ $key ] = __( 'Choose available categories.', 'logical-forms' );
					$raw            = [];
				}

				$values[ $key ] = array_values( array_unique( $raw ) );
			} elseif ( ! is_string( $raw ) ) {
				$errors[ $key ] = __( 'Enter a text value.', 'logical-forms' );
				$values[ $key ] = '';
			} else {
				$values[ $key ] = in_array( $key, $allowed_keys, true ) ? sanitize_textarea_field( $raw ) : sanitize_text_field( $raw );
			}
		}

		$keys = [
			'name',
			'sender_name',
			'subject',
			'message',
		];

		foreach ( $keys as $key ) {
			if ( array_key_exists( $key, $values ) && '' === trim( $values[ $key ] ) ) {
				$errors[ $key ] = __( 'This example field is required.', 'logical-forms' );
			}
		}

		$keys_2 = [
			'contact_email',
			'sender_email',
		];

		foreach ( $keys_2 as $key ) {
			if ( isset( $values[ $key ] ) && ! is_email( $values[ $key ] ) ) {
				$errors[ $key ] = __( 'Enter a valid email address.', 'logical-forms' );
			}
		}

		$allowed_priorities = [
			'standard',
			'priority',
		];

		if ( isset( $values['priority'] ) && ! in_array( $values['priority'], $allowed_priorities, true ) ) {
			$errors['priority'] = __( 'Choose an available priority.', 'logical-forms' );
		}

		if ( ! empty( $values['website'] ) ) {
			$parts           = wp_parse_url( $values['website'] );
			$allowed_schemes = [
				'http',
				'https',
			];

			if ( ! is_array( $parts ) || empty( $parts['host'] ) || ! in_array( $parts['scheme'] ?? '', $allowed_schemes, true ) ) {
				$errors['website'] = __( 'Use a complete HTTP or HTTPS URL.', 'logical-forms' );
			}
		}

		if ( isset( $values['amount'] ) ) {
			$number = $values['amount'];
			$parts  = explode( '.', $number );
			$cents  = (int) $parts[0] * 100 + (int) str_pad( $parts[1] ?? '', 2, '0' );

			if ( ! preg_match( '/^[0-9]{1,3}(?:\.[0-9]{1,2})?$/D', $number ) || $cents > 50000 || 0 !== $cents % 25 ) {
				$errors['amount'] = __( 'Enter an amount from 0 to 500 in steps of 0.25.', 'logical-forms' );
			}
		}

		if ( ! empty( $values['date'] ) ) {
			$date = \DateTimeImmutable::createFromFormat( '!Y-m-d', $values['date'] );

			if ( ! $date || $date->format( 'Y-m-d' ) !== $values['date'] ) {
				$errors['date'] = __( 'Enter a valid date.', 'logical-forms' );
			}
		}

		if ( $errors ) {
			return new \WP_Error(
				'fixture_validation',
				__( 'Please check the highlighted fixture fields.', 'logical-forms' ),
				[
					'fields' => $errors,
				]
			);
		}

		return $values;
	}
}
