<?php
/**
 * Email notification configuration, merge preparation and mail handoff.
 *
 * @package LogicalForms\Actions\Providers
 */

namespace LogicalForms\Actions\Providers;

use LogicalForms\Actions\RunStorage;
use LogicalForms\Actions\TaskAction;
use LogicalForms\Entries\Storage;
use LogicalForms\Fields\FileUpload;
use LogicalForms\Loader;
use LogicalForms\MergeTags\Resolver;
use LogicalForms\Notifications\Mailer;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Keep common notification settings discoverable in one provider.
 */
final class Email extends TaskAction {

	/**
	 * Byte budget for the resolved subject.
	 */
	private const MAX_SUBJECT_BYTES = 255;

	/**
	 * Byte budget for address and sender name templates.
	 */
	private const MAX_HEADER_BYTES = 4000;

	/**
	 * Bound the number of file references retained in a queued email.
	 */
	private const MAX_ATTACHMENT_IDS = 1000;

	/**
	 * Headers that can deliver a copy of the message.
	 */
	private const RECIPIENTS = [ 'to', 'cc', 'bcc' ];

	/**
	 * Registered type identity.
	 *
	 * @var string
	 */
	protected string $type = 'email';

	/**
	 * Dedicated settings area.
	 *
	 * @var string
	 */
	protected string $area = 'notifications';

	/**
	 * Keep saved settings available to add-ons that register again.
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
		return __( 'Email notification', 'logical-forms' );
	}

	/**
	 * Default new notifications to the current site administrator.
	 *
	 * @return array Native settings.
	 */
	public function defaults(): array {
		return [
			'to'         => '{admin_email}',
			'cc'         => '',
			'bcc'        => '',
			'from_name'  => '',
			'from_email' => '',
			'reply_to'   => '',
			'subject'    => __( 'New submission: {form_title}', 'logical-forms' ),
			'message'    => '{all_fields}',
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
		$labels          = [
			'to'         => __( 'Send to', 'logical-forms' ),
			'cc'         => __( 'CC', 'logical-forms' ),
			'bcc'        => __( 'BCC', 'logical-forms' ),
			'from_name'  => __( 'From name', 'logical-forms' ),
			'from_email' => __( 'From email', 'logical-forms' ),
			'reply_to'   => __( 'Reply-To', 'logical-forms' ),
			'subject'    => __( 'Subject', 'logical-forms' ),
			'message'    => __( 'Message', 'logical-forms' ),
		];
		$required_fields = [
			'to',
			'subject',
			'message',
		];
		$fields          = [];

		foreach ( $labels as $key => $label ) {
			$fields[ $key ] = [
				'label'      => $label,
				'value_type' => 'string',
				'type'       => 'message' === $key ? 'editor' : 'text',
				'max_bytes'  => 'message' === $key ? 65536 : self::MAX_HEADER_BYTES,
			];

			if ( in_array( $key, $required_fields, true ) ) {
				$fields[ $key ]['attributes'] = [ 'aria-required' => 'true' ];
			}
		}

		$fields['to']['description']         = __( 'Separate email addresses or merge tags with commas.', 'logical-forms' );
		$fields['reply_to']['description']   = __( 'Enter one email address or insert a merge tag. Leave blank to use the mailer’s default.', 'logical-forms' );
		$fields['from_email']['description'] = __( 'Use a sender allowed by your mail service. Leave blank to use WordPress or SMTP defaults.', 'logical-forms' );

		$uploads = self::upload_choices( $form );

		if ( $uploads ) {
			$fields['attachment_fields'] = [
				'label'       => __( 'Attachments', 'logical-forms' ),
				'description' => __( 'Choose which File Upload fields to attach. Each email can include up to 50 files and 10 MB total. Missing files and files over these limits are skipped.', 'logical-forms' ),
				'type'        => 'checkboxes',
				'value_type'  => 'string_list',
				'default'     => [],
				'options'     => $uploads,
			];
		}

		return $fields;
	}

	/**
	 * List upload fields that can provide files for this notification.
	 *
	 * @param array $form Current form.
	 *
	 * @return array Field IDs and display labels.
	 */
	private static function upload_choices( array $form ): array {
		$choices = [];

		foreach ( $form['definition']['fields'] ?? [] as $id => $configuration ) {
			if ( 'file_upload' !== $configuration['type'] ) {
				continue;
			}

			$field = Loader::fields()->create_from_saved( $id, $configuration );

			if ( $field instanceof FileUpload && 'internal' !== $field->get_visibility() ) {
				$choices[ $id ] = $field->get_admin_label() . ' (#' . $id . ')';
			}
		}

		return $choices;
	}

	/**
	 * Keep a saved notification deliverable when selected upload fields are removed.
	 *
	 * @param array $form Current form.
	 *
	 * @return true|\WP_Error Validation result.
	 */
	public function validate( array $form ) {
		$selected = $this->get_setting( 'attachment_fields', [] );

		if ( ! is_array( $selected ) || ! array_is_list( $selected ) || ! $selected || array_filter( $selected, 'is_string' ) !== $selected ) {
			return parent::validate( $form );
		}

		$available = $this->selected_upload_fields( $form );

		if ( $selected === $available ) {
			return parent::validate( $form );
		}

		$candidate                                = clone $this;
		$candidate->settings['attachment_fields'] = $available;
		$result                                   = $candidate->validated_settings( $form );
		return is_wp_error( $result ) ? $result : true;
	}

	/**
	 * Return the saved selection that can still supply files.
	 *
	 * @param array $form Current form.
	 *
	 * @return string[] Selected field IDs.
	 */
	private function selected_upload_fields( array $form ): array {
		$fields = $this->get_setting( 'attachment_fields', [] );

		if ( ! is_array( $fields ) || ! $fields ) {
			return [];
		}

		$choices  = self::upload_choices( $form );
		$selected = [];

		foreach ( $fields as $field ) {
			if ( is_string( $field ) && isset( $choices[ $field ] ) ) {
				$selected[] = $field;
			}
		}

		return $selected;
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
	 * Validate literal addresses and defer merge tag values until preparation.
	 *
	 * @param array $settings Complete settings.
	 * @param array $form Current form.
	 *
	 * @return true|\WP_Error Result.
	 */
	public function validate_settings( array $settings, array $form ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- Shared provider context.
		$defaults = $this->defaults();
		$settings = array_intersect_key( $settings, $defaults );

		if ( count( $settings ) !== count( $defaults ) ) {
			return self::invalid();
		}

		foreach ( $settings as $key => $value ) {
			if ( ! is_string( $value ) || ( 'message' !== $key && preg_match( '/[\r\n\x00]/', $value ) ) ) {
				return self::invalid();
			}
		}

		$address_keys     = [
			'to',
			'cc',
			'bcc',
			'reply_to',
			'from_email',
		];
		$fixed_recipients = [];

		foreach ( $address_keys as $key ) {
			$template = trim( $settings[ $key ] );
			$list     = in_array( $key, self::RECIPIENTS, true );

			if ( '' === $template && 'to' !== $key ) {
				continue;
			}

			$parts   = array_map( 'trim', explode( ',', $template ) );
			$maximum = $list ? 25 : 1;

			if ( count( $parts ) > $maximum ) {
				return self::invalid();
			}

			foreach ( $parts as $part ) {
				if ( preg_match( Resolver::TOKEN_PATTERN, $part ) ) {
					continue;
				}

				if ( ! is_email( $part ) ) {
					return self::invalid();
				}

				if ( $list ) {
					$fixed_recipients[] = $part;
				}
			}
		}

		if (
			preg_match( '/[<>"\\\\]/', $settings['from_name'] )
			|| strlen( $settings['from_name'] ) > 255
			|| '' === trim( $settings['subject'] )
			|| strlen( $settings['subject'] ) > self::MAX_SUBJECT_BYTES
			|| '' === trim( $settings['message'] )
			|| strlen( $settings['message'] ) > 65536
		) {
			return self::invalid();
		}

		return count( array_unique( $fixed_recipients ) ) <= 25 ? true : self::invalid();
	}

	/**
	 * Parse a bounded comma-separated address list without silent removal.
	 *
	 * @param string $value Raw address list.
	 *
	 * @return array|false Valid addresses or invalid input.
	 */
	public static function addresses( string $value ) {
		if ( preg_match( '/[\r\n\x00]/', $value ) || preg_match( Resolver::TOKEN_PATTERN, $value ) ) {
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
	 * Freeze canonical field values and resolved recipients without external I/O.
	 *
	 * @param array $entry Accepted entry.
	 * @param array $form Accepted private form context.
	 * @param array $context Optional notification event context.
	 *
	 * @return array|\WP_Error Prepared email.
	 */
	public function prepare( array $entry, array $form, array $context = [] ) {
		$settings = $this->get_settings();
		$message  = [];
		$headers  = [
			'to',
			'cc',
			'bcc',
			'reply_to',
			'from_name',
			'from_email',
		];

		foreach ( $headers as $key ) {
			$value = '';

			foreach ( Resolver::chunks( $settings[ $key ], $entry, $form, 'email_' . $key, false, $context ) as $chunk ) {
				if ( strlen( $value ) + strlen( $chunk ) > self::MAX_HEADER_BYTES || preg_match( '/[\r\n\x00]/', $chunk ) ) {
					return self::invalid();
				}

				$value .= $chunk;
			}

			$value           = trim( $value );
			$message[ $key ] = in_array( $key, self::RECIPIENTS, true ) ? ( '' === $value ? [] : self::addresses( $value ) ) : $value;
		}

		$message['subject'] = self::subject( $settings['subject'], $entry, $form, $context );
		$message['message'] = self::body( $settings['message'], $entry, $form, $context );
		$attachment_ids     = $this->attachment_ids( $entry, $form );

		if ( $attachment_ids ) {
			$message['attachment_ids'] = $attachment_ids;
		}

		$body    = $message['message'];
		$encoded = wp_json_encode( $message );

		if ( null === $body || ( false !== $encoded && strlen( $encoded ) > RunStorage::MAX_PAYLOAD_BYTES ) ) {
			/* translators: %d: Entry ID. */
			$message['message'] = esc_html( sprintf( __( 'The submission was received, but its content exceeds the email size limit. See entry #%d for the complete submission.', 'logical-forms' ), $entry['id'] ) );
		} elseif ( '' === trim( $body ) ) {
			/* translators: %d: Entry ID. */
			$message['message'] = esc_html( sprintf( __( 'A new submission was received. See entry #%d for details.', 'logical-forms' ), $entry['id'] ) );
		}

		$valid = $this->validate_payload( $message );
		return true === $valid ? $message : $valid;
	}

	/**
	 * Freeze file IDs from the selected fields of the accepted entry.
	 *
	 * @param array $entry Accepted entry.
	 * @param array $form Accepted form.
	 *
	 * @return int[] Attachment IDs.
	 */
	private function attachment_ids( array $entry, array $form ): array {
		$ids = [];

		foreach ( $this->selected_upload_fields( $form ) as $field ) {
			foreach ( $entry['field_values'][ $field ] ?? [] as $id ) {
				$ids[ $id ] = (int) $id;

				if ( count( $ids ) >= self::MAX_ATTACHMENT_IDS ) {
					return array_values( $ids );
				}
			}
		}

		return array_values( $ids );
	}

	/**
	 * Identify final recipients that the configuration did not fix to an address.
	 *
	 * @param array $payload Validated message after preparation filters.
	 *
	 * @return array Addresses subject to submission limits.
	 */
	public function submission_recipients( array $payload ): array {
		$settings = $this->get_settings();
		$variable = [];

		foreach ( self::RECIPIENTS as $key ) {
			$fixed = [];

			foreach ( explode( ',', $settings[ $key ] ) as $part ) {
				$part = trim( $part );

				if ( '{admin_email}' === $part ) {
					$fixed[] = strtolower( (string) get_option( 'admin_email' ) );
				} elseif ( ! preg_match( Resolver::TOKEN_PATTERN, $part ) ) {
					$fixed[] = strtolower( $part );
				}
			}

			$variable = array_merge( $variable, array_diff( array_map( 'strtolower', $payload[ $key ] ), $fixed ) );
		}

		return array_values( array_unique( $variable ) );
	}

	/**
	 * Fold control characters and keep complete UTF-8 characters in the subject.
	 *
	 * @param string $template Saved subject template.
	 * @param array  $entry Accepted entry.
	 * @param array  $form Accepted form.
	 * @param array  $context Notification event context.
	 *
	 * @return string Safe subject within the byte limit.
	 */
	private static function subject( string $template, array $entry, array $form, array $context ): string {
		$subject = '';

		foreach ( Resolver::chunks( $template, $entry, $form, 'email_subject', false, $context ) as $chunk ) {
			$chunk     = preg_replace( '/[\p{Cc}\p{Zl}\p{Zp}]+/u', ' ', $chunk ) ?? '';
			$remaining = self::MAX_SUBJECT_BYTES - strlen( $subject );

			if ( strlen( $chunk ) > $remaining ) {
				$chunk = substr( $chunk, 0, $remaining );

				while ( 1 !== preg_match( '//u', $chunk ) ) {
					$chunk = substr( $chunk, 0, -1 );
				}

				$subject .= $chunk;
				break;
			}

			$subject .= $chunk;
		}

		return '' === trim( $subject ) ? __( 'New submission', 'logical-forms' ) : $subject;
	}

	/**
	 * Stop expansion when the body alone cannot fit the action payload.
	 *
	 * @param string $template Saved message template.
	 * @param array  $entry Accepted entry.
	 * @param array  $form Accepted form.
	 * @param array  $context Notification event context.
	 *
	 * @return string|null Sanitized body or null when over budget.
	 */
	private static function body( string $template, array $entry, array $form, array $context ): ?string {
		$body = '';

		foreach ( Resolver::chunks( $template, $entry, $form, 'email_body', true, $context ) as $chunk ) {
			if ( strlen( $body ) + strlen( $chunk ) > RunStorage::MAX_PAYLOAD_BYTES ) {
				return null;
			}

			$body .= $chunk;
		}

		return wp_kses_post( trim( wpautop( $body ) ) );
	}

	/**
	 * Validate the typed envelope after trusted PHP filters and at execution.
	 *
	 * Body HTML is sanitized during preparation. Do not re-sanitize or compare
	 * stored markup here: WordPress can normalize equivalent entities differently.
	 *
	 * @param array $payload Frozen email.
	 *
	 * @return true|\WP_Error Validation result.
	 */
	public function validate_payload( array $payload ) {
		$ids = array_key_exists( 'attachment_ids', $payload ) ? $payload['attachment_ids'] : [];

		if ( ! is_array( $ids ) || ! array_is_list( $ids ) || count( $ids ) > self::MAX_ATTACHMENT_IDS ) {
			return self::invalid();
		}

		foreach ( $ids as $id ) {
			if ( ! is_int( $id ) || $id < 1 ) {
				return self::invalid();
			}
		}

		$required = [
			'to'         => true,
			'from_name'  => true,
			'from_email' => true,
			'reply_to'   => true,
			'cc'         => true,
			'bcc'        => true,
			'subject'    => true,
			'message'    => true,
		];
		$allowed  = $required + [ 'attachment_ids' => true ];

		if ( array_diff_key( $required, $payload ) || array_diff_key( $payload, $allowed ) ) {
			return self::invalid();
		}

		foreach ( self::RECIPIENTS as $key ) {
			if ( ! is_array( $payload[ $key ] ) || ! array_is_list( $payload[ $key ] ) || count( $payload[ $key ] ) > 25 || ( 'to' === $key && ! $payload[ $key ] ) ) {
				return self::invalid();
			}

			foreach ( $payload[ $key ] as $address ) {
				if ( ! is_string( $address ) || self::addresses( $address ) !== [ $address ] ) {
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
			if ( '' !== $payload[ $key ] && self::addresses( $payload[ $key ] ) !== [ $payload[ $key ] ] ) {
				return self::invalid();
			}
		}

		if (
			preg_match( '/[<>"\\\\]/', $payload['from_name'] )
			|| strlen( $payload['from_name'] ) > 255
			|| '' === trim( $payload['subject'] )
			|| strlen( $payload['subject'] ) > self::MAX_SUBJECT_BYTES
			|| '' === trim( $payload['message'] )
			|| count( array_unique( array_merge( $payload['to'], $payload['cc'], $payload['bcc'] ) ) ) > 25
			|| strlen( wp_json_encode( $payload ) ) > RunStorage::MAX_PAYLOAD_BYTES
		) {
			return self::invalid();
		}

		return true;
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
