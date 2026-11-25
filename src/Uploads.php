<?php
/**
 * Owned WordPress attachment staging and entry lifecycle.
 *
 * @package LogicalForms
 */

namespace LogicalForms;

use LogicalForms\Database\Installer;
use LogicalForms\Database\Transaction;
use LogicalForms\Entries\Storage;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.SlowDBQuery -- Owned attachment claims share the form transaction; indexed post_id/meta_key identify WordPress metadata rows.

/**
 * Keep uploads outside pure Field normalization and visitor-only actions.
 */
final class Uploads {

	/**
	 * Ownership metadata, JSON rather than executable serialized input.
	 *
	 * @var string
	 */
	private const META = '_logical_forms_upload';

	/**
	 * Storage locations managed by Logical Forms.
	 *
	 * @var string[]
	 */
	private const STORAGE_MODES = [ 'uploads', 'private' ];

	/**
	 * Connect lifecycle cleanup without scanning files on unrelated page loads.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'logical_forms_upload_cleanup', [ self::class, 'cleanup' ] );
		add_action( 'logical_forms_entry_updated', [ self::class, 'entry_changed' ], 10, 2 );
		add_action( 'logical_forms_entry_deleted', [ self::class, 'entry_deleted' ] );
		add_action( 'logical_forms_form_updated', [ self::class, 'form_changed' ], 10, 2 );
		add_filter( 'posts_where', [ self::class, 'exclude_public_records' ], 10, 2 );
		add_filter( 'rest_pre_dispatch', [ self::class, 'protect_media_request' ], 10, 3 );
		add_filter( 'rest_prepare_attachment', [ self::class, 'protect_media_response' ], 10, 2 );
		add_filter( 'oembed_response_data', [ self::class, 'protect_embed' ], 10, 2 );
		add_filter( 'wp_get_attachment_url', [ self::class, 'attachment_url' ], 10, 2 );
	}

	/**
	 * Remove only the owned cleanup schedule when the plugin is deactivated.
	 *
	 * @return void
	 */
	public static function unschedule(): void {
		wp_clear_scheduled_hook( 'logical_forms_upload_cleanup' );
	}

	/**
	 * Expand WordPress MIME aliases while excluding executable/active web formats.
	 *
	 * @return array Extension-to-MIME map.
	 */
	public static function mimes(): array {
		$excluded = [ 'php', 'php3', 'php4', 'php5', 'php7', 'php8', 'phtml', 'phar', 'html', 'htm', 'shtml', 'js', 'mjs', 'svg', 'svgz', 'swf' ];
		$result   = [];

		foreach ( get_allowed_mime_types() as $extensions => $mime ) {
			foreach ( explode( '|', $extensions ) as $extension ) {
				if ( preg_match( '/^[a-z0-9]+$/D', $extension ) && ! in_array( $extension, $excluded, true ) ) {
					$result[ $extension ] = $mime;
				}
			}
		}

		ksort( $result );
		return $result;
	}

	/**
	 * Scope developer staging to the authenticated account.
	 *
	 * @return string Non-secret owner identity.
	 */
	public static function api_owner(): string {
		return hash( 'sha256', 'api:' . get_current_blog_id() . ':' . get_current_user_id() );
	}

	/**
	 * Identify an upload source independently of form and browser credentials.
	 *
	 * Use the server's client address for anonymous uploads. Normalize mapped
	 * IPv4 addresses and group IPv6 addresses by their first 64 bits.
	 *
	 * @return string|null Site-scoped source hash or unavailable address.
	 */
	private static function staging_source(): ?string {
		$user_id  = get_current_user_id();
		$identity = 'account:' . $user_id;

		if ( 0 === $user_id ) {
			$address = filter_var( wp_unslash( $_SERVER['REMOTE_ADDR'] ?? '' ), FILTER_VALIDATE_IP );
			$network = false === $address ? false : inet_pton( $address );

			if ( false === $network ) {
				return null;
			}

			if ( 16 === strlen( $network ) ) {
				$mapped  = str_repeat( "\0", 10 ) . "\xff\xff";
				$network = str_starts_with( $network, $mapped ) ? substr( $network, 12 ) : substr( $network, 0, 8 );
			}

			$identity = 'network:' . $network;
		}

		return hash_hmac( 'sha256', 'upload-source:' . get_current_blog_id() . ':' . $identity, wp_salt( 'nonce' ) );
	}

	/**
	 * Restrict temporary removal to its declared form and field as well as owner.
	 *
	 * @param int    $id Attachment identity.
	 * @param int    $form_id Expected form.
	 * @param int    $field_id Expected field.
	 * @param string $owner Verified owner.
	 *
	 * @return true|\WP_Error Removal result.
	 */
	public static function delete_temporary( int $id, int $form_id, int $field_id, string $owner ) {
		$meta = self::metadata( $id, false, true );

		if ( ! $meta || $meta['form_id'] !== $form_id || $meta['field_id'] !== $field_id ) {
			return self::error( __( 'Invalid upload target.', 'logical-forms' ), 403 );
		}

		return self::remove( $id, $owner );
	}

	/**
	 * Sign a staged file reference independently of browser cookies.
	 *
	 * @param int   $id Attachment identity.
	 * @param array $meta Stored ownership and expiry.
	 * @param int   $expires Original signed expiry, retained for accepted retries.
	 * @return string Expiry and authentication code.
	 */
	private static function reference( int $id, array $meta, int $expires ): string {
		$identity = [
			get_current_blog_id(),
			$id,
			$meta['form_id'],
			$meta['field_id'],
			$meta['owner'],
			$expires,
		];
		$data     = implode( '|', $identity );
		return $expires . '.' . hash_hmac( 'sha256', 'upload|' . $data, wp_salt( 'nonce' ) );
	}

	/**
	 * Verify the signed file, form, field, attempt and original expiry together.
	 *
	 * @param int    $id Attachment identity.
	 * @param int    $form_id Expected form.
	 * @param int    $field_id Expected field.
	 * @param string $owner Verified attempt key.
	 * @param mixed  $reference Privately returned upload reference.
	 * @param bool   $submit Whether an accepted retry may reference a claimed file.
	 * @return bool Whether this exact file reference is authorized.
	 */
	public static function verify_reference( int $id, int $form_id, int $field_id, string $owner, $reference, bool $submit = false ): bool {
		if ( ! is_string( $reference ) || ! preg_match( '/^([1-9][0-9]{0,15})\.[a-f0-9]{64}$/D', $reference, $parts ) ) {
			return false;
		}

		$meta    = self::metadata( $id, false, true );
		$expires = (int) $parts[1];

		if ( ! $meta || $meta['form_id'] !== $form_id || $meta['field_id'] !== $field_id || ! hash_equals( $meta['owner'], $owner ) || ! empty( $meta['deleting'] ) ) {
			return false;
		}

		if ( $meta['entry_id'] ? ! $submit : ( $expires < time() || $expires !== $meta['expires'] ) ) {
			return false;
		}

		return hash_equals( self::reference( $id, $meta, $expires ), $reference );
	}

	/**
	 * Read owned metadata for formatting, without returning server paths.
	 *
	 * @param int $id Attachment ID.
	 *
	 * @return array|null Safe descriptor or missing resource.
	 */
	public static function descriptor( int $id ): ?array {
		$meta = self::metadata( $id, false, true );

		if ( ! $meta || 'attachment' !== get_post_type( $id ) || ! empty( $meta['deleting'] ) ) {
			return null;
		}

		return [
			'id'        => $id,
			'name'      => $meta['name'],
			'mime'      => $meta['mime'],
			'extension' => $meta['extension'],
			'size'      => $meta['size'],
			'url'       => self::file_url( $id, $meta ),
			'reference' => $meta['entry_id'] ? '' : self::reference( $id, $meta, (int) $meta['expires'] ),
		];
	}

	/**
	 * Read display details only for the current browser's pending selections.
	 *
	 * @param Fields\FileUpload $field Configured upload field.
	 * @param mixed             $value References retained by the form response.
	 * @param int               $form_id Owning form.
	 * @param string            $owner Verified browser attempt owner.
	 *
	 * @return array Display details keyed by attachment ID in selection order.
	 */
	public static function browser_files( Fields\FileUpload $field, $value, int $form_id, string $owner ): array {
		if ( '' === $owner || ! is_array( $value ) || count( $value ) > $field->file_limit() ) {
			return [];
		}

		$ids = $field->normalize_value( $value );
		return is_wp_error( $ids ) ? [] : self::browser_references( $ids, $form_id, $field->get_id(), $owner );
	}

	/**
	 * Read a bounded batch of browser references directly from current metadata.
	 *
	 * @param array  $ids Normalized IDs checked against the configured count.
	 * @param int    $form_id Expected form.
	 * @param int    $field_id Expected field.
	 * @param string $owner Verified attempt owner.
	 * @param bool   $submit Whether final receipt replay may use already claimed IDs.
	 *
	 * @return array Authorized display details and claim state keyed by ID.
	 */
	private static function browser_references( array $ids, int $form_id, int $field_id, string $owner, bool $submit = false ): array {
		if ( ! $ids ) {
			return [];
		}

		global $wpdb;
		$slots      = implode( ', ', array_fill( 0, count( $ids ), '%d' ) );
		$files      = array_fill_keys( $ids, null );
		$now        = time();
		$parameters = [ $wpdb->postmeta, $wpdb->posts, 'attachment', self::META, ...$ids ];
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Each generated %d placeholder has one ID in the parameter array.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT m.post_id, m.meta_value FROM %i AS m JOIN %i AS p ON p.ID=m.post_id AND p.post_type=%s WHERE m.meta_key=%s AND m.post_id IN ($slots)", $parameters ), ARRAY_A );

		foreach ( $rows as $row ) {
			$meta = self::decode_metadata( $row['meta_value'] );

			if (
				! $meta
				|| ! in_array( $meta['storage'] ?? '', self::STORAGE_MODES, true )
				|| $form_id !== $meta['form_id']
				|| $field_id !== $meta['field_id']
				|| ! is_string( $meta['owner'] )
				|| ! hash_equals( $meta['owner'], $owner )
				|| ! empty( $meta['deleting'] )
				|| ( $meta['entry_id'] ? ! $submit : $meta['expires'] < $now )
			) {
				continue;
			}

			$files[ $row['post_id'] ] = [
				'entry_id'  => $meta['entry_id'],
				'name'      => $meta['name'],
				'size'      => $meta['size'],
				'reference' => $meta['entry_id'] ? '' : self::reference( (int) $row['post_id'], $meta, (int) $meta['expires'] ),
			];
		}

		return array_filter( $files );
	}

	/**
	 * Decode plugin-authored metadata, optionally using a fresh locked read.
	 *
	 * @param int  $id Attachment ID.
	 * @param bool $locked Whether the caller owns the form transaction.
	 * @param bool $fresh Whether to bypass the metadata cache for access checks.
	 *
	 * @return array|null Ownership record.
	 */
	private static function metadata( int $id, bool $locked = false, bool $fresh = false ): ?array {
		global $wpdb;
		$json = $locked || $fresh ? $wpdb->get_var( $wpdb->prepare( 'SELECT meta_value FROM %i WHERE post_id=%d AND meta_key=%s', $wpdb->postmeta, $id, self::META ) . ( $locked ? ' FOR UPDATE' : '' ) ) : get_post_meta( $id, self::META, true );
		return self::decode_metadata( $json );
	}

	/**
	 * Decode one plugin-authored attachment record.
	 *
	 * @param mixed $json Stored metadata.
	 *
	 * @return array|null Ownership record.
	 */
	private static function decode_metadata( $json ): ?array {
		$meta = is_string( $json ) ? json_decode( $json, true ) : null;
		return is_array( $meta ) && isset( $meta['form_id'], $meta['field_id'], $meta['owner'], $meta['entry_id'], $meta['expires'], $meta['name'], $meta['mime'], $meta['extension'], $meta['size'] ) ? $meta : null;
	}

	/**
	 * Load a current upload target through the appropriate form permission path.
	 *
	 * @param int  $form_id Form identity.
	 * @param int  $field_id Field identity.
	 * @param int  $version Held form version.
	 * @param bool $browser Whether browser credentials were already checked.
	 *
	 * @return array|\WP_Error Form and configured upload provider.
	 */
	public static function target( int $form_id, int $field_id, int $version, bool $browser = false ) {
		if ( ! $browser && ! current_user_can( 'manage_options' ) ) {
			return self::error( __( 'You cannot manage uploads.', 'logical-forms' ), 403 );
		}

		$model = $browser ? Loader::forms()->get_public_object( $form_id ) : Loader::forms()->get( $form_id );

		if ( is_wp_error( $model ) ) {
			return $model;
		}

		$form = $browser ? $model->to_array() : $model;

		if ( $form['version'] !== $version || ( ! $browser && 'trash' === $form['status'] ) ) {
			return self::error( __( 'The form changed. Reload it before uploading.', 'logical-forms' ), 409 );
		}

		$config = $form['definition']['fields'][ $field_id ] ?? null;
		$field  = $config ? Loader::fields()->create_from_saved( $field_id, $config ) : null;

		if ( ! $field instanceof Fields\FileUpload || ( $browser && 'internal' === $field->get_visibility() ) ) {
			return self::error( __( 'This field cannot receive uploads.', 'logical-forms' ), 403 );
		}

		return [
			'form'  => $form,
			'field' => $field,
		];
	}

	/**
	 * Stage an actual PHP HTTP upload; never accept paths or remote URLs as values.
	 *
	 * @param array  $target Verified form/provider pair.
	 * @param array  $file PHP upload record.
	 * @param string $owner Verified browser attempt or API actor.
	 * @param bool   $browser Whether identical accepted browser retries may reuse a file.
	 * @param bool   $entry_edit Whether a verified editor may stage replacements alongside its current draft.
	 *
	 * @return array|\WP_Error Safe descriptor or upload failure.
	 */
	public static function stage( array $target, array $file, string $owner, bool $browser = false, bool $entry_edit = false ) {
		if ( $browser ) {
			$access = Forms::check_public_access( $target['form'] );

			if ( is_wp_error( $access ) ) {
				return $access;
			}
		}

		$field      = $target['field'];
		$form       = $target['form'];
		$context    = [
			'owner'   => $owner,
			'surface' => $entry_edit ? 'entry_edit' : ( $browser ? 'submission' : 'api' ),
		];
		$permission = apply_filters( 'logical_forms_upload_permission', true, $field, $form, $context );

		if ( true !== $permission ) {
			return is_wp_error( $permission ) ? $permission : self::error( __( 'Uploading is unavailable. Try again later.', 'logical-forms' ), 429 );
		}

		if (
			! isset( $file['tmp_name'], $file['name'], $file['error'] )
			|| ! is_string( $file['tmp_name'] )
			|| ! is_string( $file['name'] )
			|| UPLOAD_ERR_OK !== $file['error']
			|| ! is_uploaded_file( $file['tmp_name'] )
		) {
			return self::error( $field->upload_message( 'upload_failed', __( 'The file could not be uploaded. Check the server upload limit and try again.', 'logical-forms' ) ) );
		}

		$name      = sanitize_file_name( $file['name'] );
		$extension = strtolower( pathinfo( $name, PATHINFO_EXTENSION ) );
		$bytes     = filesize( $file['tmp_name'] );
		$mimes     = self::mimes();
		$check     = wp_check_filetype_and_ext( $file['tmp_name'], $name, $mimes );

		if (
			! $bytes
			|| $bytes > $field->byte_limit()
			|| ! in_array( $extension, $field->get_setting( 'allowed_types' ), true )
			|| empty( $check['ext'] )
			|| empty( $check['type'] )
			|| ! isset( $mimes[ $extension ] )
			|| $check['type'] !== $mimes[ $extension ]
		) {
			return self::error( $field->upload_message( 'upload_limits', __( 'Choose an allowed file type within the maximum file size.', 'logical-forms' ) ) );
		}

		$result = apply_filters(
			'logical_forms_upload_validation',
			true,
			[
				'name' => $name,
				'size' => $bytes,
				'mime' => $check['type'],
			],
			$field,
			$form,
			$context
		);

		if ( true !== $result ) {
			return is_wp_error( $result ) ? $result : self::error( __( 'This file could not be accepted.', 'logical-forms' ) );
		}

		$storage = defined( 'LFORMS_UPLOAD_PRIVATE_DIR' ) ? 'private' : 'uploads';
		$root    = 'private' === $storage ? self::private_directory() : self::uploads_directory( true );

		if ( is_wp_error( $root ) ) {
			return $root;
		}

		if ( '' === $root ) {
			return self::error( __( 'Upload storage is temporarily unavailable. Please try again.', 'logical-forms' ), 503 );
		}

		self::cleanup();
		$started = Transaction::begin();

		if ( is_wp_error( $started ) ) {
			return $started;
		}

		global $wpdb;
		$committed  = false;
		$quota_lock = '';
		$id         = 0;
		$path       = '';
		$digest     = hash_file( 'sha256', $file['tmp_name'] );
		try {
			$version = $wpdb->get_var( $wpdb->prepare( 'SELECT version FROM %i WHERE id=%d AND status<>%s FOR UPDATE', Installer::table(), $form['id'], $browser ? 'inactive' : 'trash' ) );

			if ( (int) $version !== $form['version'] ) {
				return self::error( __( 'The form changed. Reload it before uploading.', 'logical-forms' ), 409 );
			}

			$pending = 0;
			$ids     = $wpdb->get_col( $wpdb->prepare( 'SELECT post_id FROM %i WHERE meta_key=%s AND meta_value LIKE %s', $wpdb->postmeta, self::META, '%' . $wpdb->esc_like( '"owner":"' . $owner . '"' ) . '%' ) );

			foreach ( $ids as $existing_id ) {
				$meta = self::metadata( (int) $existing_id, true );

				if ( ! $meta || $meta['form_id'] !== $form['id'] || $meta['field_id'] !== $field->get_id() || ! empty( $meta['deleting'] ) || ( ! $meta['entry_id'] && $meta['expires'] < time() ) ) {
					continue;
				}

				if ( $meta['digest'] === $digest && $meta['name'] === $name && ( $browser || ! $meta['entry_id'] ) && is_file( get_attached_file( (int) $existing_id ) ) ) {
					return self::descriptor( (int) $existing_id );
				}

				if ( ! $meta['entry_id'] ) {
					++$pending;
				} elseif ( $browser ) {
					return self::error( __( 'This submission has already been received.', 'logical-forms' ), 409 );
				}
			}

			$pending_limit = $field->file_limit() * ( $entry_edit ? 2 : 1 );

			if ( $pending >= $pending_limit ) {
				return self::error( __( 'Remove a selected file before uploading another.', 'logical-forms' ) );
			}

			$source = self::staging_source();

			if ( null === $source ) {
				return self::error( __( 'The upload source could not be verified. Please try again later.', 'logical-forms' ), 503 );
			}

			$lock = 'logical_forms_upload_' . substr( hash( 'sha256', $wpdb->dbname . '|' . $wpdb->prefix ), 0, 40 );

			if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s,2)', $lock ) ) ) {
				return self::error( __( 'Upload storage is busy. Please try again.', 'logical-forms' ), 503 );
			}

			$quota_lock = $lock;
			$available  = self::check_staging_quota( $bytes, $source );

			if ( is_wp_error( $available ) ) {
				return $available;
			}

			$available = self::check_storage_quota( $bytes );

			if ( is_wp_error( $available ) ) {
				return $available;
			}

			require_once ABSPATH . 'wp-admin/includes/file.php';
			require_once ABSPATH . 'wp-admin/includes/image.php';
			$file['name']    = bin2hex( random_bytes( 16 ) ) . '.' . $extension;
			$file['type']    = $check['type'];
			$directory       = new self();
			$directory->root = $root;
			add_filter( 'upload_dir', [ $directory, 'directory' ] );
			try {
				$uploaded = wp_handle_upload(
					$file,
					[
						'test_form' => false,
						'mimes'     => $mimes,
					]
				);
			} finally {
				remove_filter( 'upload_dir', [ $directory, 'directory' ] );
			}

			if ( isset( $uploaded['error'] ) ) {
				return self::error( __( 'The file could not be stored. Please try again.', 'logical-forms' ), 503 );
			}

			$path = $uploaded['file'];

			if ( wp_normalize_path( (string) realpath( dirname( $path ) ) ) !== $root ) {
				return self::error( __( 'The upload storage was redirected outside its protected directory. Please contact the site administrator.', 'logical-forms' ), 503 );
			}

			// Keep files in the optional private directory owner-only.
			if ( 'private' === $storage && ! chmod( $path, 0600 ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod -- Native owned upload path, no remote filesystem credentials.
				return self::error( __( 'The upload storage could not be secured. Please contact the site administrator.', 'logical-forms' ), 503 );
			}

			$id = wp_insert_attachment(
				[
					'post_title'     => $name,
					'post_mime_type' => $uploaded['type'],
					'post_status'    => 'private',
				],
				$path,
				0,
				true
			);

			if ( is_wp_error( $id ) ) {
				$id = 0;
				return self::error( __( 'The file could not be stored. Please try again.', 'logical-forms' ), 503 );
			}

			$lifetime = (int) apply_filters( 'logical_forms_upload_temporary_lifetime', DAY_IN_SECONDS, $field, $form );
			$expires  = time() + max( 60, min( WEEK_IN_SECONDS, $lifetime ) );
			$meta     = [
				'form_id'        => $form['id'],
				'field_id'       => $field->get_id(),
				'owner'          => $owner,
				'entry_id'       => 0,
				'expires'        => $expires,
				'name'           => $name,
				'mime'           => $uploaded['type'],
				'extension'      => $extension,
				'size'           => (int) $bytes,
				'digest'         => $digest,
				'storage'        => $storage,
				'root'           => $root,
				'file'           => basename( $path ),
				'token'          => bin2hex( random_bytes( 32 ) ),
				'staging_source' => $source,
			];

			if (
				! add_post_meta( $id, self::META, wp_slash( wp_json_encode( $meta ) ), true )
				|| ! add_post_meta( $id, '_logical_forms_upload_expiry', $expires, true )
				|| ! add_post_meta( $id, '_logical_forms_upload_form', $form['id'], true )
			) {
				return self::error( __( 'The file could not be stored. Please try again.', 'logical-forms' ), 503 );
			}

			$committed = Transaction::commit();
		} catch ( \Throwable $failure ) {
			return self::error( __( 'The file could not be stored. Please try again.', 'logical-forms' ), 503 );
		} finally {
			try {
				if ( ! $committed ) {
					Transaction::rollback();

					if ( $id ) {
						clean_post_cache( $id );
					}

					if ( $path && is_file( $path ) && self::within( (string) realpath( $path ), $root ) ) {
						wp_delete_file( $path );
					}
				}
			} finally {
				if ( '' !== $quota_lock ) {
					$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $quota_lock ) );
				}
			}
		}

		if ( ! $committed ) {
			return self::error( __( 'The file could not be stored. Please try again.', 'logical-forms' ), 503 );
		}

		self::schedule_cleanup();
		$descriptor = self::descriptor( $id );
		self::notify( 'logical_forms_upload_staged', $descriptor, $field, $form, $context );
		return $descriptor;
	}

	/**
	 * Keep a scheduled retry for staged files and committed deletions.
	 *
	 * @return void
	 */
	private static function schedule_cleanup(): void {
		if ( ! wp_next_scheduled( 'logical_forms_upload_cleanup' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'hourly', 'logical_forms_upload_cleanup' );
		}
	}

	/**
	 * Check the site and source staging budgets while holding the site upload lock.
	 *
	 * The expiry marker is written with a staged file and removed on claim or
	 * deletion. Expired files still use storage until cleanup removes them.
	 *
	 * @param int    $bytes Actual incoming file size.
	 * @param string $source Site-scoped source hash.
	 *
	 * @return true|\WP_Error Available capacity or a retryable failure.
	 */
	private static function check_staging_quota( int $bytes, string $source ) {
		global $wpdb;
		$max_files        = defined( 'LFORMS_UPLOAD_STAGING_MAX_FILES' ) ? max( 1, (int) LFORMS_UPLOAD_STAGING_MAX_FILES ) : 1000;
		$remaining        = defined( 'LFORMS_UPLOAD_STAGING_MAX_BYTES' ) ? max( 1, (int) LFORMS_UPLOAD_STAGING_MAX_BYTES ) : 512 * MB_IN_BYTES;
		$source_files     = defined( 'LFORMS_UPLOAD_SOURCE_MAX_FILES' ) ? max( 1, (int) LFORMS_UPLOAD_SOURCE_MAX_FILES ) : 25;
		$source_remaining = defined( 'LFORMS_UPLOAD_SOURCE_MAX_BYTES' ) ? max( 1, (int) LFORMS_UPLOAD_SOURCE_MAX_BYTES ) : 64 * MB_IN_BYTES;
		$pending          = $wpdb->get_col(
			$wpdb->prepare(
				'SELECT m.meta_value FROM %i AS expiry INNER JOIN %i AS m ON m.post_id=expiry.post_id AND m.meta_key=%s WHERE expiry.meta_key=%s LIMIT %d',
				$wpdb->postmeta,
				$wpdb->postmeta,
				self::META,
				'_logical_forms_upload_expiry',
				$max_files
			)
		);

		if ( $wpdb->last_error ) {
			return self::error( __( 'Upload storage is temporarily unavailable. Please try again.', 'logical-forms' ), 503 );
		}

		if ( count( $pending ) >= $max_files ) {
			return self::quota_full();
		}

		foreach ( $pending as $json ) {
			$meta      = self::decode_metadata( $json );
			$size      = $meta['size'] ?? null;
			$staged_by = $meta['staging_source'] ?? null;

			if ( ! is_int( $size ) || $size < 1 ) {
				return self::error( __( 'Upload storage is temporarily unavailable. Please try again.', 'logical-forms' ), 503 );
			}

			if ( $size > $remaining ) {
				return self::quota_full();
			}

			$remaining -= $size;

			if ( $staged_by === $source ) {
				--$source_files;
				$source_remaining -= $size;
			}
		}

		if ( $bytes > $remaining ) {
			return self::quota_full();
		}

		if ( $source_files < 1 || $bytes > $source_remaining ) {
			return new \WP_Error( 'logical_forms_upload_quota', __( 'This upload exceeds your temporary upload allowance. Remove a file or try again later.', 'logical-forms' ), [ 'status' => 429 ] );
		}

		return true;
	}

	/**
	 * Check the total recorded upload bytes while holding the site upload lock.
	 *
	 * Ownership metadata stays in place on claim and until successful removal.
	 * Read it in batches to bound memory regardless of the attachment count.
	 *
	 * @param int $bytes Actual incoming file size.
	 *
	 * @return true|\WP_Error Available capacity or a storage failure.
	 */
	private static function check_storage_quota( int $bytes ) {
		global $wpdb;
		$limit     = defined( 'LFORMS_UPLOAD_STORAGE_MAX_BYTES' ) ? max( 1, (int) LFORMS_UPLOAD_STORAGE_MAX_BYTES ) : 2 * GB_IN_BYTES;
		$remaining = $limit - $bytes;
		$last_id   = 0;
		$page_size = 250;

		if ( $remaining < 0 ) {
			return self::quota_full( false );
		}

		do {
			$uploads = $wpdb->get_results(
				$wpdb->prepare( 'SELECT meta_id, meta_value FROM %i WHERE meta_key=%s AND meta_id>%d ORDER BY meta_id LIMIT %d', $wpdb->postmeta, self::META, $last_id, $page_size ),
				ARRAY_A
			);

			if ( $wpdb->last_error ) {
				return self::error( __( 'Upload storage is temporarily unavailable. Please try again.', 'logical-forms' ), 503 );
			}

			foreach ( $uploads as $upload ) {
				$meta = self::decode_metadata( $upload['meta_value'] );
				$size = $meta['size'] ?? null;

				if ( ! is_int( $size ) || $size < 1 ) {
					return self::error( __( 'Upload storage is temporarily unavailable. Please try again.', 'logical-forms' ), 503 );
				}

				if ( $size > $remaining ) {
					return self::quota_full( false );
				}

				$remaining -= $size;
				$last_id    = (int) $upload['meta_id'];
			}

			$count = count( $uploads );
		} while ( $count === $page_size );

		return true;
	}

	/**
	 * Return a retryable capacity error without exposing site usage.
	 *
	 * @param bool $staging Whether the temporary quota is full.
	 *
	 * @return \WP_Error Upload quota rejection.
	 */
	private static function quota_full( bool $staging = true ): \WP_Error {
		$message = $staging ? __( 'Temporary upload storage is full. Please try again later.', 'logical-forms' ) : __( 'Upload storage is full. Please contact the site administrator.', 'logical-forms' );
		return new \WP_Error( 'logical_forms_upload_quota', $message, [ 'status' => 429 ] );
	}

	/**
	 * Protected root for the current upload operation.
	 *
	 * @var string
	 */
	private string $root = '';

	/**
	 * Give WordPress the checked storage path without publishing a storage URL.
	 *
	 * @param array $directory WordPress directory mapping.
	 *
	 * @return array Scoped upload mapping.
	 */
	public function directory( array $directory ): array {
		$directory['subdir']  = '';
		$directory['basedir'] = $this->root;
		$directory['path']    = $this->root;
		$directory['baseurl'] = '';
		$directory['url']     = '';
		$directory['error']   = false;
		return $directory;
	}

	/**
	 * Resolve the Logical Forms directory in this site's WordPress uploads.
	 *
	 * @param bool $create Whether to create the directory for an incoming upload.
	 *
	 * @return string Canonical storage directory or an empty string on failure.
	 */
	private static function uploads_directory( bool $create = false ): string {
		$uploads = wp_get_upload_dir();
		$base    = realpath( $uploads['basedir'] );

		if ( ! $base && $create && wp_mkdir_p( $uploads['basedir'] ) ) {
			$base = realpath( $uploads['basedir'] );
		}

		if ( ! $base ) {
			return '';
		}

		$root = trailingslashit( wp_normalize_path( $base ) ) . 'logical-forms';

		if ( is_link( $root ) || ( $create && ( ! wp_mkdir_p( $root ) || ! wp_is_writable( $root ) ) ) ) {
			return '';
		}

		return is_dir( $root ) && wp_normalize_path( (string) realpath( $root ) ) === $root ? $root : '';
	}

	/**
	 * Resolve the configured private root before moving any uploaded bytes.
	 *
	 * @return string|\WP_Error Canonical protected directory or configuration failure.
	 */
	private static function private_directory() {
		$root    = LFORMS_UPLOAD_PRIVATE_DIR;
		$message = __( 'The configured upload directory is unavailable. Contact the site administrator to check LFORMS_UPLOAD_PRIVATE_DIR.', 'logical-forms' );

		if ( ! is_string( $root ) || ! path_is_absolute( $root ) || wp_is_stream( $root ) || preg_match( '#(?:^|[\\\\/])\.\.(?:[\\\\/]|$)#', $root ) ) {
			return self::error( $message, 503 );
		}

		$root     = untrailingslashit( wp_normalize_path( $root ) );
		$ancestor = $root;
		$parts    = [];

		while ( ! is_dir( $ancestor ) && dirname( $ancestor ) !== $ancestor ) {
			array_unshift( $parts, basename( $ancestor ) );
			$ancestor = dirname( $ancestor );
		}

		$canonical = realpath( $ancestor );
		$candidate = $canonical ? wp_normalize_path( $canonical ) . ( $parts ? '/' . implode( '/', $parts ) : '' ) : '';
		$existing  = is_dir( $candidate );

		if ( ! $candidate || ! self::safe_root( $candidate ) || ! wp_mkdir_p( $candidate ) || ! self::safe_root( $candidate ) || ! wp_is_writable( $candidate ) ) {
			return self::error( $message, 503 );
		}

		if ( ! $existing && ! chmod( $candidate, 0700 ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod -- Restrict only a newly created owned directory, never an existing host directory.
			return self::error( $message, 503 );
		}

		clearstatcache( true, $candidate );

		if ( 0 !== ( fileperms( $candidate ) & 0077 ) ) {
			return self::error( $message, 503 );
		}

		return wp_normalize_path( realpath( $candidate ) );
	}

	/**
	 * Reject roots mapped into any public filesystem tree known to WordPress.
	 *
	 * @param string $root Absolute storage root or candidate.
	 *
	 * @return bool Whether this root is outside the known public trees.
	 */
	private static function safe_root( string $root ): bool {
		$uploads  = wp_upload_dir( null, false );
		$public   = [
			ABSPATH,
			WP_CONTENT_DIR,
			$uploads['basedir'],
			isset( $_SERVER['DOCUMENT_ROOT'] ) && is_string( $_SERVER['DOCUMENT_ROOT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['DOCUMENT_ROOT'] ) ) : '',
		];
		$resolved = realpath( $root );
		$root     = $resolved ? $resolved : $root;

		foreach ( $public as $directory ) {
			$path = $directory ? realpath( $directory ) : false;

			if ( $path && ( self::within( $root, $path ) || self::within( $path, $root ) ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Compare canonical paths on a directory boundary, including Windows casing.
	 *
	 * @param string $path Candidate path.
	 * @param string $root Directory boundary.
	 *
	 * @return bool Whether the path is the root or its descendant.
	 */
	private static function within( string $path, string $root ): bool {
		$path = wp_normalize_path( $path );
		$root = untrailingslashit( wp_normalize_path( $root ) );

		if ( '\\' === DIRECTORY_SEPARATOR ) {
			$path = strtolower( $path );
			$root = strtolower( $root );
		}

		return $path === $root || str_starts_with( $path, $root . '/' );
	}

	/**
	 * Produce a stable bearer link only for a claimed protected file.
	 *
	 * @param int   $id Attachment identity.
	 * @param array $meta Current ownership record, possibly inside its claim transaction.
	 *
	 * @return string Download URL or empty temporary URL.
	 */
	private static function file_url( int $id, array $meta ): string {
		if (
			! in_array( $meta['storage'] ?? '', self::STORAGE_MODES, true )
			|| ! $meta['entry_id']
			|| ! empty( $meta['deleting'] )
			|| ! is_string( $meta['token'] ?? null )
			|| ! preg_match( '/^[a-f0-9]{64}$/D', $meta['token'] )
		) {
			return '';
		}

		return add_query_arg(
			[
				'logical_forms_file' => $id,
				'key'                => $meta['token'],
			],
			home_url( '/' )
		);
	}

	/**
	 * Keep standard attachment URL consumers away from protected filesystem paths.
	 *
	 * @param string $url WordPress attachment URL.
	 * @param int    $id Attachment identity.
	 *
	 * @return string Original URL for ordinary media, or the protected upload URL if available.
	 */
	public static function attachment_url( string $url, int $id ): string {
		if ( ! metadata_exists( 'post', $id, self::META ) ) {
			return $url;
		}

		$meta = self::metadata( $id );
		return $meta ? self::file_url( $id, $meta ) : '';
	}

	/**
	 * Resolve a committed download without trusting cached claims or entry values.
	 *
	 * @param int    $id Attachment identity.
	 * @param string $token Opaque file token supplied by the link holder.
	 *
	 * @return array|null Internal path and safe descriptor, or a missing resource.
	 */
	public static function download( int $id, string $token ): ?array {
		$meta = self::metadata( $id, false, true );

		if ( ! is_string( $meta['token'] ?? null ) || ! hash_equals( $meta['token'], $token ) ) {
			return null;
		}

		return self::committed_file( $id, $meta );
	}

	/**
	 * Resolve a committed file for a server-side operation on its owning entry.
	 *
	 * @internal
	 *
	 * @param int $id Attachment identity.
	 * @param int $entry_id Owning entry identity.
	 * @param int $form_id Owning form identity.
	 *
	 * @return array|null Internal path and original name, or a missing resource.
	 */
	public static function entry_file( int $id, int $entry_id, int $form_id ): ?array {
		$meta = self::metadata( $id, false, true );

		if ( ! $meta || $entry_id !== $meta['entry_id'] || $form_id !== $meta['form_id'] ) {
			return null;
		}

		return self::committed_file( $id, $meta );
	}

	/**
	 * Check retained ownership and the configured storage location.
	 *
	 * @param int   $id Attachment identity.
	 * @param array $meta Fresh ownership record.
	 *
	 * @return array|null Internal path and original name, or a missing resource.
	 */
	private static function committed_file( int $id, array $meta ): ?array {
		if (
			! in_array( $meta['storage'] ?? '', self::STORAGE_MODES, true )
			|| ! $meta['entry_id']
			|| ! empty( $meta['deleting'] )
			|| ! is_string( $meta['root'] ?? null )
			|| ! is_string( $meta['file'] ?? null )
			|| basename( $meta['file'] ) !== $meta['file']
		) {
			return null;
		}

		global $wpdb;
		$entry  = $wpdb->get_var( $wpdb->prepare( 'SELECT field_values FROM %i WHERE id=%d AND form_id=%d', Installer::entries_table(), $meta['entry_id'], $meta['form_id'] ) );
		$values = is_string( $entry ) ? json_decode( $entry, true ) : [];
		$ids    = $values[ $meta['field_id'] ] ?? [];
		$root   = realpath( $meta['root'] );
		$path   = $root ? realpath( $root . '/' . $meta['file'] ) : false;

		if (
			! is_array( $ids )
			|| ! in_array( (string) $id, $ids, true )
			|| ! $root
			|| ( 'private' === $meta['storage'] ? ! self::safe_root( $root ) : self::uploads_directory() !== wp_normalize_path( $root ) )
			|| ! $path
			|| ! self::within( $path, $root )
			|| ! is_file( $path )
			|| ! is_readable( $path )
		) {
			return null;
		}

		return [
			'path' => $path,
			'name' => $meta['name'],
		];
	}

	/**
	 * Exclude owned attachments from public WordPress collection/discovery queries.
	 *
	 * @param string    $where Existing SQL conditions.
	 * @param \WP_Query $query Current query.
	 *
	 * @return string Conditions excluding owned files for non-managers.
	 */
	public static function exclude_public_records( string $where, \WP_Query $query ): string {
		$types = (array) $query->get( 'post_type' );

		if ( current_user_can( 'manage_options' ) || ( ! $query->is_attachment() && ! in_array( 'attachment', $types, true ) && ! in_array( 'any', $types, true ) ) ) {
			return $where;
		}

		global $wpdb;
		return $where . $wpdb->prepare( ' AND NOT EXISTS (SELECT 1 FROM %i AS lforms_owned WHERE lforms_owned.post_id=%i.ID AND lforms_owned.meta_key=%s)', $wpdb->postmeta, $wpdb->posts, self::META );
	}

	/**
	 * Reject direct Media REST requests independently of attachment post status.
	 *
	 * @param mixed            $result Existing short-circuit result.
	 * @param \WP_REST_Server  $server REST server.
	 * @param \WP_REST_Request $request Current request.
	 *
	 * @return mixed Existing result or a nondisclosing error.
	 */
	public static function protect_media_request( $result, \WP_REST_Server $server, \WP_REST_Request $request ) {
		if ( ! current_user_can( 'manage_options' ) && preg_match( '#^/wp/v2/media/([1-9][0-9]*)(?:/|$)#', $request->get_route(), $matches ) && self::metadata( (int) $matches[1], false, true ) ) {
			return new \WP_Error( 'rest_post_invalid_id', __( 'Invalid post ID.' ), [ 'status' => 404 ] );
		}

		return $result;
	}

	/**
	 * Apply the same boundary to embedded or internally dispatched Media responses.
	 *
	 * @param mixed    $response Prepared Media response.
	 * @param \WP_Post $post Attachment record.
	 *
	 * @return mixed Original response or a nondisclosing error.
	 */
	public static function protect_media_response( $response, \WP_Post $post ) {
		return ! current_user_can( 'manage_options' ) && self::metadata( $post->ID, false, true ) ? new \WP_Error( 'rest_post_invalid_id', __( 'Invalid post ID.' ), [ 'status' => 404 ] ) : $response;
	}

	/**
	 * Suppress attachment embeds without affecting ordinary public media.
	 *
	 * @param array|false $data Prepared embed information.
	 * @param \WP_Post    $post Embedded post.
	 *
	 * @return array|false Original data or no public embed.
	 */
	public static function protect_embed( $data, \WP_Post $post ) {
		return ! current_user_can( 'manage_options' ) && 'attachment' === $post->post_type && self::metadata( $post->ID, false, true ) ? false : $data;
	}

	/**
	 * Check a direct attachment page without exposing its title or URL.
	 *
	 * @param int $id Queried attachment identity.
	 *
	 * @return bool Whether public discovery must stop.
	 */
	public static function hidden_attachment( int $id ): bool {
		return ! current_user_can( 'manage_options' ) && null !== self::metadata( $id, false, true );
	}

	/**
	 * Claim verified files inside the entry caller's existing transaction.
	 *
	 * @param array  $entry Candidate entry, including assigned ID.
	 * @param array  $form Locked current form.
	 * @param string $owner Verified staging owner.
	 *
	 * @return array|\WP_Error Newly claimed IDs or ownership failure.
	 */
	public static function claim( array $entry, array $form, string $owner ) {
		global $wpdb;
		$claimed = [];

		foreach ( $form['definition']['fields'] as $field_id => $field ) {
			if ( 'file_upload' !== $field['type'] ) {
				continue;
			}

			foreach ( $entry['field_values'][ $field_id ] ?? [] as $id ) {
				$meta = self::metadata( (int) $id, true );

				if (
					! $meta
					|| ! in_array( $meta['storage'] ?? '', self::STORAGE_MODES, true )
					|| $meta['form_id'] !== $form['id']
					|| $meta['field_id'] !== $field_id
					|| ! empty( $meta['deleting'] )
					|| ( $meta['entry_id'] && $meta['entry_id'] !== $entry['id'] )
					|| ( ! $meta['entry_id'] && ( ! hash_equals( $meta['owner'], $owner ) || $meta['expires'] < time() ) )
				) {
					return self::error( __( 'A selected upload is unavailable or belongs to another submission.', 'logical-forms' ), 403 );
				}

				if ( $meta['entry_id'] ) {
					continue;
				}

				unset( $meta['staging_source'] );
				$meta['entry_id'] = $entry['id'];
				$meta['expires']  = 0;
				$ownership_row    = [
					'post_id'  => (int) $id,
					'meta_key' => self::META,
				];
				$expiry_row       = [
					'post_id'  => (int) $id,
					'meta_key' => '_logical_forms_upload_expiry',
				];

				if ( false === $wpdb->update( $wpdb->postmeta, [ 'meta_value' => wp_json_encode( $meta ) ], $ownership_row ) || false === $wpdb->delete( $wpdb->postmeta, $expiry_row ) ) {
					return Storage::error();
				}

				$claimed[] = (int) $id;
			}
		}

		return $claimed;
	}

	/**
	 * Flush only successfully committed ownership and publish its event.
	 *
	 * @param array $ids Newly claimed IDs.
	 * @param array $entry Committed entry.
	 *
	 * @param array $form Committed owning form.
	 *
	 * @return void
	 */
	public static function committed( array $ids, array $entry, array $form ): void {
		foreach ( $ids as $id ) {
			clean_post_cache( $id );
			$meta  = self::metadata( $id );
			$field = Loader::fields()->create_from_saved( $meta['field_id'], $form['definition']['fields'][ $meta['field_id'] ] );
			self::notify( 'logical_forms_upload_attached', self::descriptor( $id ), $entry, $field, $form );
		}
	}

	/**
	 * Remove an unreferenced owned file after a locked tombstone commit.
	 *
	 * @param int         $id Attachment identity.
	 * @param string|null $owner Optional required staging owner.
	 * @param string      $reason Deletion reason.
	 *
	 * @return true|\WP_Error Deletion outcome.
	 */
	public static function remove( int $id, ?string $owner = null, string $reason = 'removed' ) {
		$meta = self::metadata( $id );

		if ( ! $meta || ( null !== $owner && ( $meta['entry_id'] || ! hash_equals( $meta['owner'], $owner ) ) ) ) {
			return self::error( __( 'You cannot remove this file.', 'logical-forms' ), 403 );
		}

		$started = Transaction::begin();

		if ( is_wp_error( $started ) ) {
			return $started;
		}

		global $wpdb;
		$committed = false;
		try {
			$wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE id=%d FOR UPDATE', Installer::table(), $meta['form_id'] ) );
			$meta = self::metadata( $id, true );

			if ( ! $meta || ( null !== $owner && ( $meta['entry_id'] || ! hash_equals( $meta['owner'], $owner ) ) ) ) {
				return self::error( __( 'You cannot remove this file.', 'logical-forms' ), 403 );
			}

			if ( $meta['entry_id'] ) {
				$json   = $wpdb->get_var( $wpdb->prepare( 'SELECT field_values FROM %i WHERE id=%d', Installer::entries_table(), $meta['entry_id'] ) );
				$values = is_string( $json ) ? json_decode( $json, true ) : [];

				if ( in_array( (string) $id, $values[ $meta['field_id'] ] ?? [], true ) ) {
					return self::error( __( 'This file still belongs to an entry.', 'logical-forms' ), 409 );
				}
			}

			$meta['deleting'] = true;
			$ownership_row    = [
				'post_id'  => $id,
				'meta_key' => self::META,
			];

			if ( false === $wpdb->update( $wpdb->postmeta, [ 'meta_value' => wp_json_encode( $meta ) ], $ownership_row ) ) {
				return Storage::error();
			}

			$committed = Transaction::commit();
		} finally {
			if ( ! $committed ) {
				Transaction::rollback();
			}
		}

		if ( ! $committed ) {
			return Storage::error();
		}

		clean_post_cache( $id );
		update_post_meta( $id, '_logical_forms_upload_expiry', time() );
		$path = get_attached_file( $id );

		if ( $path && is_file( $path ) ) {
			wp_delete_file( $path );

			if ( is_file( $path ) ) {
				return self::error( __( 'The file could not be removed. Cleanup will retry.', 'logical-forms' ), 503 );
			}
		}

		if ( ! wp_delete_attachment( $id, true ) ) {
			return Storage::error();
		}

		self::notify(
			'logical_forms_upload_deleted',
			[
				'id'   => $id,
				'name' => $meta['name'],
			],
			$reason,
			[
				'form_id'  => $meta['form_id'],
				'field_id' => $meta['field_id'],
				'entry_id' => $meta['entry_id'],
			]
		);
		return true;
	}

	/**
	 * Queue owned uploads for removal inside the locked form transaction.
	 *
	 * @param int $form_id Owning form.
	 *
	 * @return array|\WP_Error Owned attachment IDs or storage failure.
	 *
	 * @internal
	 */
	public static function queue_form_deletion( int $form_id ) {
		global $wpdb;
		$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT post_id FROM %i WHERE meta_key=%s AND meta_value=%s', $wpdb->postmeta, '_logical_forms_upload_form', (string) $form_id ) );

		if ( $wpdb->last_error ) {
			return Storage::error();
		}

		if ( ! $ids ) {
			return [];
		}

		$owned = [];

		foreach ( $ids as $id ) {
			$id   = (int) $id;
			$meta = self::metadata( $id, true );

			if ( $wpdb->last_error ) {
				return Storage::error();
			}

			if ( ! $meta || $form_id !== $meta['form_id'] ) {
				continue;
			}

			$expiry = [
				'post_id'  => $id,
				'meta_key' => '_logical_forms_upload_expiry',
			];

			if ( false === $wpdb->delete( $wpdb->postmeta, $expiry ) || false === $wpdb->insert( $wpdb->postmeta, $expiry + [ 'meta_value' => time() ] ) ) {
				return Storage::error();
			}

			$owned[] = $id;
		}

		return $owned;
	}

	/**
	 * Remove a first batch after commit. The cleanup schedule handles the rest.
	 *
	 * @param array $ids Queued attachment IDs.
	 *
	 * @return bool Whether any uploads still need cleanup.
	 *
	 * @internal
	 */
	public static function finish_form_deletion( array $ids ): bool {
		if ( ! $ids ) {
			return false;
		}

		self::schedule_cleanup();
		$pending = count( $ids ) > 20;

		foreach ( array_slice( $ids, 0, 20 ) as $id ) {
			try {
				if ( is_wp_error( self::remove( $id, null, 'form_deleted' ) ) ) {
					$pending = true;
				}
			} catch ( \Throwable $failure ) {
				$pending = true;
			}
		}

		return $pending;
	}

	/**
	 * Expire a bounded batch on upload requests and cron, with fresh claim checks.
	 *
	 * @return void
	 */
	public static function cleanup(): void {
		global $wpdb;
		$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT post_id FROM %i WHERE meta_key=%s AND CAST(meta_value AS UNSIGNED)<=%d ORDER BY meta_id LIMIT 20', $wpdb->postmeta, '_logical_forms_upload_expiry', time() ) );

		foreach ( $ids as $id ) {
			self::remove( (int) $id, null, 'expired' );
		}
	}

	/**
	 * Clean removed values only after an entry change commits.
	 *
	 * @param array $entry Current entry.
	 * @param array $previous Previous entry.
	 *
	 * @return void
	 */
	public static function entry_changed( array $entry, array $previous ): void {
		if ( $entry['field_values'] !== $previous['field_values'] ) {
			self::reconcile_form( $entry['form_id'], 'entry_updated' );
		}
	}

	/**
	 * Clean files belonging to a permanently deleted entry.
	 *
	 * @param array $entry Deleted entry.
	 *
	 * @return void
	 */
	public static function entry_deleted( array $entry ): void {
		self::reconcile_form( $entry['form_id'], 'entry_deleted' );
	}

	/**
	 * Clean saved field/group removals, without acting on unsaved builder edits.
	 *
	 * @param array $form Current form.
	 * @param array $previous Previous form.
	 *
	 * @return void
	 */
	public static function form_changed( array $form, array $previous ): void {
		if ( array_diff_key( $previous['definition']['fields'], $form['definition']['fields'] ) ) {
			self::reconcile_form( $form['id'], 'field_deleted' );
		}
	}

	/**
	 * Reconcile owned accepted attachments with committed entry references.
	 *
	 * @param int    $form_id Owning form.
	 * @param string $reason Deletion reason.
	 *
	 * @return void
	 */
	private static function reconcile_form( int $form_id, string $reason ): void {
		global $wpdb;
		$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT post_id FROM %i WHERE meta_key=%s AND meta_value=%s', $wpdb->postmeta, '_logical_forms_upload_form', (string) $form_id ) );

		foreach ( $ids as $id ) {
			$meta = self::metadata( (int) $id );

			if ( $meta && $meta['entry_id'] ) {
				self::remove( (int) $id, null, $reason );
			}
		}
	}

	/**
	 * Read and stage native multipart input for a verified browser attempt.
	 *
	 * @param Form  $model Current public form.
	 * @param array $context Verified form identity, version and upload owner from navigation.
	 * @param array $values Field map, updated with authorized references.
	 * @param array $files PHP logical_forms file tree.
	 * @param array $references Completed upload references.
	 * @param array $removed Native removal references.
	 * @param bool  $submit Whether to allow final receipt replay.
	 * @param array $proofs Signed references keyed by attachment ID.
	 *
	 * @return true|\WP_Error Field errors or successful adaptation.
	 *
	 * @internal
	 */
	public static function receive( Form $model, array $context, array &$values, array $files, array $references, array $removed, bool $submit, array $proofs = [] ) {
		$owner     = $context['upload_owner'];
		$names     = $files['name']['fields'] ?? [];
		$form      = $model->to_public_array();
		$providers = $model->get_fields();
		$batches   = [];
		$errors    = [];

		if ( ! is_array( $names ) || $context['form_id'] !== $form['id'] || $context['form_version'] !== $form['version'] ) {
			return self::error( __( 'Invalid upload input.', 'logical-forms' ) );
		}

		if ( is_wp_error( $providers ) ) {
			return $providers;
		}

		foreach ( $providers as $field_id => $field ) {
			if ( $field instanceof Fields\FileUpload && array_key_exists( $field_id, $values ) ) {
				$references += [ $field_id => $values[ $field_id ] ];
				unset( $values[ $field_id ] );
			}
		}

		$fields = array_unique( array_merge( array_keys( $references ), array_keys( $removed ), array_keys( $names ) ) );

		foreach ( $fields as $field_id ) {
			if ( ! Forms\FieldIds::valid( $field_id ) ) {
				return self::error( __( 'Invalid upload input.', 'logical-forms' ) );
			}

			$field = $providers[ $field_id ] ?? null;

			if ( ! $field instanceof Fields\FileUpload || 'internal' === $field->get_visibility() ) {
				return self::error( __( 'Invalid upload target.', 'logical-forms' ), 403 );
			}

			$ids         = $references[ $field_id ] ?? [];
			$deletions   = $removed[ $field_id ] ?? [];
			$field_names = $names[ $field_id ] ?? [];
			$limit       = $field->file_limit();

			if ( ! is_array( $ids ) || ! is_array( $deletions ) || ! is_array( $field_names ) ) {
				return self::error( __( 'Invalid upload input.', 'logical-forms' ) );
			}

			if ( count( $ids ) > $limit || count( $deletions ) > $limit || count( $field_names ) > $limit ) {
				return self::error( $field->upload_message( 'upload_count', __( 'Too many files selected.', 'logical-forms' ) ) );
			}

			$ids       = $field->normalize_value( $ids );
			$deletions = $field->normalize_value( $deletions );

			if ( is_wp_error( $ids ) || is_wp_error( $deletions ) ) {
				return self::error( __( 'Invalid upload input.', 'logical-forms' ) );
			}

			$batches[ $field_id ] = [
				'ids'       => $ids,
				'deletions' => $deletions,
				'names'     => $field_names,
			];
		}

		foreach ( $batches as $field_id => $batch ) {
			$ids = array_values( array_unique( array_merge( $batch['ids'], $batch['deletions'] ) ) );

			foreach ( $ids as $id ) {
				if ( ! self::verify_reference( (int) $id, $form['id'], (int) $field_id, $owner, $proofs[ $id ] ?? null, $submit ) ) {
					return self::error( __( 'A selected upload could not be verified. Select the file again.', 'logical-forms' ), 403 );
				}
			}

			$owned = self::browser_references( $ids, $form['id'], $field_id, $owner, $submit );

			if ( count( $owned ) !== count( $ids ) ) {
				return self::error( __( 'A selected upload is unavailable or belongs to another submission.', 'logical-forms' ), 403 );
			}

			foreach ( $batch['deletions'] as $id ) {
				if ( $owned[ $id ]['entry_id'] ) {
					return self::error( __( 'You cannot remove this file.', 'logical-forms' ), 403 );
				}
			}
		}

		foreach ( $batches as $field_id => $batch ) {
			$deletions = $batch['deletions'];
			$target    = [
				'form'  => $form,
				'field' => $providers[ $field_id ],
			];

			foreach ( $deletions as $id ) {
				$result = self::remove( (int) $id, $owner );

				if ( is_wp_error( $result ) ) {
					return $result;
				}
			}

			$values[ $field_id ] = array_values( array_diff( $batch['ids'], $deletions ) );

			foreach ( $batch['names'] as $index => $name ) {
				$error = $files['error']['fields'][ $field_id ][ $index ] ?? UPLOAD_ERR_NO_FILE;

				if ( UPLOAD_ERR_NO_FILE === $error ) {
					continue;
				}

				$file   = [
					'name'     => $name,
					'tmp_name' => $files['tmp_name']['fields'][ $field_id ][ $index ] ?? '',
					'error'    => $error,
					'size'     => $files['size']['fields'][ $field_id ][ $index ] ?? 0,
				];
				$result = self::stage( $target, $file, $owner, true );

				if ( is_wp_error( $result ) ) {
					$errors[ $field_id ] = [
						'code'    => $result->get_error_code(),
						'message' => $result->get_error_message(),
					];
				} else {
					$values[ $field_id ][] = (string) $result['id'];
				}
			}

			$values[ $field_id ] = array_values( array_unique( $values[ $field_id ] ) );
		}

		return $errors ? new \WP_Error(
			'logical_forms_entry_validation',
			__( 'Please review the highlighted files.', 'logical-forms' ),
			[
				'status' => 422,
				'fields' => $errors,
			]
		) : true;
	}

	/**
	 * Isolate post-operation extension failures from committed resources.
	 *
	 * @param string $hook Event name.
	 * @param mixed  ...$args Public event arguments.
	 *
	 * @return void
	 */
	private static function notify( string $hook, ...$args ): void {
		try {
			do_action( $hook, ...$args );
		} catch ( \Throwable $failure ) {
			// The resource is already committed; an observer cannot undo the operation.
			return;
		}
	}

	/**
	 * Return a safe public upload error without exposing storage paths.
	 *
	 * @param string $message Visitor-facing message.
	 * @param int    $status HTTP status.
	 *
	 * @return \WP_Error Error.
	 */
	private static function error( string $message, int $status = 422 ): \WP_Error {
		return new \WP_Error( 'logical_forms_upload_invalid', $message, [ 'status' => $status ] );
	}
}
