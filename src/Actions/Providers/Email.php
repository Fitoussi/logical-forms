<?php
/**
 * Email notification configuration, merge preparation and mail handoff.
 *
 * @package LogicalForms\Actions\Providers
 */

namespace LogicalForms\Actions\Providers;

use LogicalForms\Actions\TaskAction;
use LogicalForms\Actions\Responses;
use LogicalForms\Entries\Storage;
use LogicalForms\Forms\FieldIds;
use LogicalForms\Notifications\Mailer;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Keep common notification settings discoverable in one provider.
 */
final class Email extends TaskAction {

	/**
	 * Declare the task provider.
	 *
	 * @return array Registry metadata.
	 */
	public function definition(): array {
		return [
			'type'            => 'email',
			'label'           => __( 'Email notification', 'logical-forms' ),
			'area'            => 'notifications',
			'events'          => [
				'submission.accepted',
			],
			'execution'       => 'background',
			'payload_version' => 1,
		];
	}

	/**
	 * Default new notifications to the current site administrator.
	 *
	 * @return array Native settings.
	 */
	public function defaults(): array {
		return [
			'to_source'      => 'admin',
			'to_emails'      => '',
			'to_field_id'    => 0,
			'from_name'      => '',
			'from_email'     => '',
			'reply_source'   => 'none',
			'reply_email'    => '',
			'reply_field_id' => 0,
			'subject'        => __( 'New submission: {form_title}', 'logical-forms' ),
			'message'        => '{all_fields}',
			'cc'             => '',
			'bcc'            => '',
		];
	}

	/**
	 * Declare native controls shared by PHP APIs and administration.
	 *
	 * @param array $form Current form.
	 *
	 * @return array Control declarations.
	 */
	public function settings_fields( array $form ): array {
		$labels = [
			'to_source'      => __( 'Send to', 'logical-forms' ),
			'to_emails'      => __( 'Email addresses', 'logical-forms' ),
			'to_field_id'    => __( 'Recipient Email field', 'logical-forms' ),
			'from_name'      => __( 'From name', 'logical-forms' ),
			'from_email'     => __( 'From address', 'logical-forms' ),
			'reply_source'   => __( 'Reply-To source', 'logical-forms' ),
			'reply_email'    => __( 'Reply-To address', 'logical-forms' ),
			'reply_field_id' => __( 'Reply-To Email field', 'logical-forms' ),
			'subject'        => __( 'Subject', 'logical-forms' ),
			'message'        => __( 'Message', 'logical-forms' ),
			'cc'             => __( 'CC', 'logical-forms' ),
			'bcc'            => __( 'BCC', 'logical-forms' ),
		];
		$fields = [];

		foreach ( $labels as $key => $label ) {
			$fields[ $key ] = [
				'label'      => $label,
				'value_type' => str_ends_with( $key, '_id' ) ? 'integer' : 'string',
				'control'    => 'message' === $key ? 'editor' : 'text',
				'max_bytes'  => 'message' === $key ? 65536 : 4000,
			];
		}

		$fields['to_source']['control']    = 'select';
		$fields['reply_source']['control'] = 'select';
		$fields['to_source']['options']    = [
			'admin'  => __( 'Site administrator', 'logical-forms' ),
			'static' => __( 'Email addresses', 'logical-forms' ),
			'field'  => __( 'Email field', 'logical-forms' ),
		];
		$fields['reply_source']['options'] = [
			'none'   => __( 'Default', 'logical-forms' ),
			'static' => __( 'Email address', 'logical-forms' ),
			'field'  => __( 'Email field', 'logical-forms' ),
		];

		$field_reference_keys = [
			'to_field_id',
			'reply_field_id',
		];

		foreach ( $field_reference_keys as $key ) {
			$fields[ $key ]['control'] = 'select';
			$fields[ $key ]['options'] = [
				0 => __( 'Choose an Email field', 'logical-forms' ),
			];

			foreach ( $form['definition']['fields'] as $id => $field ) {
				if ( 'email' === $field['type'] ) {
					$fields[ $key ]['options'][ $id ] = $field['settings']['label'] . ' (#' . $id . ')';
				}
			}
		}

		return $fields;
	}

	/**
	 * Sanitize configured markup before final validation.
	 *
	 * @param array $settings Candidate settings.
	 * @param array $form Current form.
	 *
	 * @return array Native sanitized settings.
	 */
	public function normalize_settings( array $settings, array $form ): array {
		if ( is_string( $settings['message'] ?? null ) && strlen( $settings['message'] ) <= 65536 ) {
			$settings['message'] = wp_kses_post( $settings['message'] );
		}

		return $settings;
	}

	/**
	 * Enforce recipient sources, header safety and context-valid tags.
	 *
	 * @param array $settings Complete settings.
	 * @param array $form Current form.
	 *
	 * @return true|\WP_Error Result.
	 */
	public function validate_settings( array $settings, array $form ) {
		if ( count( $settings ) !== count( $this->defaults() ) || array_diff_key( $settings, $this->defaults() ) ) {
			return self::invalid();
		}

		foreach ( $settings as $key => $value ) {
			if ( is_string( $value ) && ( 'message' !== $key && preg_match( '/[\r\n\x00]/', $value ) ) ) {
				return self::invalid();
			}
		}

		$prefixes          = [
			'to',
			'reply',
		];
		$allowed_sources   = [
			'admin',
			'static',
			'field',
		];
		$allowed_sources_2 = [
			'none',
			'static',
			'field',
		];

		foreach ( $prefixes as $prefix ) {
			$source = $settings[ $prefix . '_source' ];

			if ( ! in_array( $source, 'to' === $prefix ? $allowed_sources : $allowed_sources_2, true ) ) {
				return self::invalid();
			}

			$address = $settings[ 'to' === $prefix ? 'to_emails' : 'reply_email' ];

			if ( 'static' === $source && ! self::addresses( $address ) ) {
				return self::invalid();
			}

			if ( 'field' === $source && 'email' !== ( $form['definition']['fields'][ $settings[ $prefix . '_field_id' ] ]['type'] ?? null ) ) {
				return self::invalid();
			}

			if ( 'reply' === $prefix && 'static' === $source && 1 !== count( self::addresses( $address ) ) ) {
				return self::invalid();
			}
		}

		$static_address_keys = [
			'from_email',
			'cc',
			'bcc',
		];

		foreach ( $static_address_keys as $key ) {
			if ( '' !== $settings[ $key ] && ! self::addresses( $settings[ $key ] ) ) {
				return self::invalid();
			}
		}

		if (
			( $settings['from_email'] && 1 !== count( self::addresses( $settings['from_email'] ) ) )
			|| preg_match( '/[<>"\\\\]/', $settings['from_name'] )
			|| strlen( $settings['from_name'] ) > 255
			|| '' === trim( $settings['subject'] )
			|| strlen( $settings['subject'] ) > 255
			|| '' === trim( $settings['message'] )
			|| strlen( $settings['message'] ) > 65536
		) {
			return self::invalid();
		}

		$addresses = array_merge( ( $settings['cc'] ? self::addresses( $settings['cc'] ) : [] ), ( $settings['bcc'] ? self::addresses( $settings['bcc'] ) : [] ), 'static' === $settings['to_source'] ? self::addresses( $settings['to_emails'] ) : [] );
		return count( array_unique( $addresses ) ) <= 25 ? true : self::invalid();
	}

	/**
	 * Parse a bounded comma-separated static address list without silent removal.
	 *
	 * @param string $value Raw address list.
	 *
	 * @return array|false Valid addresses or invalid input.
	 */
	public static function addresses( string $value ) {
		if ( preg_match( '/[\r\n\x00]/', $value ) ) {
			return false;
		}

		$items = array_map( 'trim', explode( ',', $value ) );

		if ( count( $items ) > 25 || in_array( '', $items, true ) ) {
			return false;
		}

		foreach ( $items as $item ) {
			if ( ! is_email( $item ) ) {
				return false;
			}
		}

		return array_values( array_unique( $items ) );
	}

	/**
	 * Freeze canonical answers and resolved recipients without external I/O.
	 *
	 * @param array $settings Saved settings.
	 * @param array $entry Accepted entry.
	 * @param array $form Accepted private form context.
	 *
	 * @return array|\WP_Error Prepared email.
	 */
	public function prepare( array $settings, array $entry, array $form ) {
		$resolve    = static function ( string $prefix ) use ( $settings, $entry, $form ): string {
			$field_type = $form['definition']['fields'][ $settings[ $prefix . '_field_id' ] ]['type'] ?? null;
			$source     = $settings[ $prefix . '_source' ];

			if ( 'admin' === $source ) {
				return (string) get_option( 'admin_email' );
			} elseif ( 'static' === $source ) {
				return $settings[ 'to' === $prefix ? 'to_emails' : 'reply_email' ];
			} elseif ( 'field' === $source ) {
				return 'email' === $field_type ? ( $entry['answers'][ $settings[ $prefix . '_field_id' ] ] ?? '' ) : '';
			} else {
				return '';
			}
		};
		$merge      = static function ( string $template, bool $html ) use ( $entry, $form ): string {
			return preg_replace_callback(
				'/\{([^{}]+)\}/',
				static function ( $tag_match ) use ( $entry, $form, $html ): string {
					$tag = $tag_match[1];

					if ( 'all_fields' === $tag && $html ) {
						$output = '<table>';

						foreach ( $form['definition']['fields'] as $id => $field ) {
							$value   = $entry['answers'][ $id ] ?? '';
							$output .= '<tr><th>' . esc_html( $field['settings']['label'] ) . '</th><td>' . nl2br( esc_html( is_string( $value ) ? $value : '' ) ) . '</td></tr>';
						}

						return $output . '</table>';
					}

					$id           = str_starts_with( $tag, 'field:' ) ? substr( $tag, 6 ) : '';
					$allowed_tags = [
						'form_title',
						'entry_id',
					];

					if ( ! in_array( $tag, $allowed_tags, true ) && ( ! ctype_digit( $id ) || ! FieldIds::valid( (int) $id ) || (string) (int) $id !== $id ) ) {
						return $tag_match[0];
					}

					if ( 'form_title' === $tag ) {
						$value = $form['title'];
					} elseif ( 'entry_id' === $tag ) {
						$value = (string) $entry['id'];
					} else {
						$value = isset( $form['definition']['fields'][ (int) substr( $tag, 6 ) ] ) ? ( $entry['answers'][ (int) substr( $tag, 6 ) ] ?? '' ) : '';
					}

					$value = is_string( $value ) ? $value : '';
					return $html ? esc_html( $value ) : $value;
				},
				$template
			);
		};
		$recipients = self::addresses( $resolve( 'to' ) );
		$message    = [
			'to'         => false === $recipients ? [] : $recipients,
			'from_name'  => $settings['from_name'],
			'from_email' => $settings['from_email'],
			'reply_to'   => $resolve( 'reply' ),
			'cc'         => $settings['cc'] ? self::addresses( $settings['cc'] ) : [],
			'bcc'        => $settings['bcc'] ? self::addresses( $settings['bcc'] ) : [],
			'subject'    => $merge( $settings['subject'], false ),
			'message'    => wp_kses_post( $merge( $settings['message'], true ) ),
		];
		$valid      = is_array( $message ) ? $this->validate_payload( $message ) : self::invalid();
		return true === $valid ? $message : $valid;
	}

	/**
	 * Validate resolved typed mail data after filters and again at execution.
	 *
	 * @param array $payload Frozen email.
	 *
	 * @return true|\WP_Error Validation result.
	 */
	public function validate_payload( array $payload ) {
		$keys = [
			'to',
			'from_name',
			'from_email',
			'reply_to',
			'cc',
			'bcc',
			'subject',
			'message',
		];

		if ( count( $payload ) !== count( $keys ) || array_diff( array_keys( $payload ), $keys ) ) {
			return self::invalid();
		}

		$recipient_keys = [
			'to',
			'cc',
			'bcc',
		];

		foreach ( $recipient_keys as $key ) {
			if ( ! is_array( $payload[ $key ] ) || ! array_is_list( $payload[ $key ] ) || ( 'to' === $key && ! $payload[ $key ] ) ) {
				return self::invalid();
			}

			foreach ( $payload[ $key ] as $address ) {
				if ( ! is_string( $address ) || ! self::addresses( $address ) || 1 !== count( self::addresses( $address ) ) ) {
					return self::invalid();
				}
			}
		}

		$message_keys = [
			'from_name',
			'from_email',
			'reply_to',
			'subject',
			'message',
		];

		foreach ( $message_keys as $key ) {
			if ( ! is_string( $payload[ $key ] ) || 1 !== preg_match( '//u', $payload[ $key ] ) || ( 'message' !== $key && preg_match( '/[\r\n\x00]/', $payload[ $key ] ) ) ) {
				return self::invalid();
			}
		}

		$header_address_keys = [
			'from_email',
			'reply_to',
		];

		foreach ( $header_address_keys as $key ) {
			if ( $payload[ $key ] && ( ! self::addresses( $payload[ $key ] ) || 1 !== count( self::addresses( $payload[ $key ] ) ) ) ) {
				return self::invalid();
			}
		}

		return ! preg_match( '/[<>"\\\\]/', $payload['from_name'] ) && strlen( $payload['from_name'] ) <= 255 && '' !== trim( $payload['subject'] ) && strlen( $payload['subject'] ) <= 255 && '' !== trim( $payload['message'] ) && wp_kses_post( $payload['message'] ) === $payload['message'] && count( array_unique( array_merge( $payload['to'], $payload['cc'], $payload['bcc'] ) ) ) <= 25 && strlen( wp_json_encode( $payload ) ) <= 262144 ? true : self::invalid();
	}

	/**
	 * Execute the validated envelope using WordPress transport.
	 *
	 * @param array $payload Prepared mail.
	 * @param array $context Run identity.
	 *
	 * @return array Safe handoff result.
	 */
	public function execute( array $payload, array $context ) {
		return Mailer::send( $payload, $context );
	}

	/**
	 * Return a safe error that never echoes addresses or message content.
	 *
	 * @return \WP_Error Invalid mail configuration/data.
	 */
	private static function invalid(): \WP_Error {
		return Storage::error( 'logical_forms_email_invalid', __( 'Check the notification recipients, headers, subject and message.', 'logical-forms' ), 400 );
	}
}
