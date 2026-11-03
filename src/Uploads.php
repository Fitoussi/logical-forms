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
use LogicalForms\Submissions\Browser;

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
	 * Connect lifecycle cleanup without scanning files on unrelated page loads.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'logical_forms_upload_cleanup', [ self::class, 'cleanup' ] );
		add_action( 'logical_forms_entry_updated', [ self::class, 'entry_changed' ], 10, 2 );
		add_action( 'logical_forms_entry_deleted', [ self::class, 'entry_deleted' ] );
		add_action( 'logical_forms_form_updated', [ self::class, 'form_changed' ], 10, 2 );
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
		$meta = self::metadata( $id );

		if ( ! $meta || $meta['form_id'] !== $form_id || $meta['field_id'] !== $field_id ) {
			return self::error( __( 'Invalid upload target.', 'logical-forms' ), 403 );
		}

		return self::remove( $id, $owner );
	}

	/**
	 * Read owned metadata for formatting, without returning server paths.
	 *
	 * @param int $id Attachment ID.
	 *
	 * @return array|null Safe descriptor or missing resource.
	 */
	public static function descriptor( int $id ): ?array {
		$meta = self::metadata( $id );

		if ( ! $meta || 'attachment' !== get_post_type( $id ) || ! empty( $meta['deleting'] ) ) {
			return null;
		}

		$url = wp_get_attachment_url( $id );
		return [
			'id'        => $id,
			'name'      => $meta['name'],
			'mime'      => $meta['mime'],
			'extension' => $meta['extension'],
			'size'      => $meta['size'],
			'url'       => is_string( $url ) ? $url : '',
		];
	}

	/**
	 * Decode plugin-authored metadata, optionally using a fresh locked read.
	 *
	 * @param int  $id Attachment ID.
	 * @param bool $locked Whether the caller owns the form transaction.
	 *
	 * @return array|null Ownership record.
	 */
	private static function metadata( int $id, bool $locked = false ): ?array {
		global $wpdb;
		$json = $locked ? $wpdb->get_var( $wpdb->prepare( 'SELECT meta_value FROM %i WHERE post_id=%d AND meta_key=%s FOR UPDATE', $wpdb->postmeta, $id, self::META ) ) : get_post_meta( $id, self::META, true );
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

		$form = $browser ? Loader::forms()->get_public( $form_id ) : Loader::forms()->get( $form_id );

		if ( is_wp_error( $form ) ) {
			return $form;
		}

		if ( $form['version'] !== $version || ( ! $browser && 'trash' === $form['status'] ) ) {
			return self::error( __( 'The form changed. Reload it before uploading.', 'logical-forms' ), 409 );
		}

		$config = $form['definition']['fields'][ $field_id ] ?? null;
		$field  = $config ? Loader::fields()->create( $field_id, $config ) : null;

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
	 *
	 * @return array|\WP_Error Safe descriptor or upload failure.
	 */
	public static function stage( array $target, array $file, string $owner, bool $browser = false ) {
		if ( $browser ) {
			$access = Forms::check_public_access( $target['form'] );

			if ( is_wp_error( $access ) ) {
				return $access;
			}
		}

		self::cleanup();
		$field      = $target['field'];
		$form       = $target['form'];
		$context    = [
			'owner'   => $owner,
			'surface' => $browser ? 'submission' : 'api',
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

		$started = Transaction::begin();

		if ( is_wp_error( $started ) ) {
			return $started;
		}

		global $wpdb;
		$committed = false;
		$id        = 0;
		$path      = '';
		$digest    = hash_file( 'sha256', $file['tmp_name'] );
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

			if ( $pending >= $field->file_limit() ) {
				return self::error( __( 'Remove a selected file before uploading another.', 'logical-forms' ) );
			}

			require_once ABSPATH . 'wp-admin/includes/file.php';
			require_once ABSPATH . 'wp-admin/includes/image.php';
			$file['name']       = bin2hex( random_bytes( 16 ) ) . '.' . $extension;
			$file['type']       = $check['type'];
			$directory          = new self();
			$directory->form_id = $form['id'];
			$directory->target  = $target;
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
			$id   = wp_insert_attachment(
				[
					'post_title'     => $name,
					'post_mime_type' => $uploaded['type'],
					'post_status'    => 'inherit',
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
				'form_id'   => $form['id'],
				'field_id'  => $field->get_id(),
				'owner'     => $owner,
				'entry_id'  => 0,
				'expires'   => $expires,
				'name'      => $name,
				'mime'      => $uploaded['type'],
				'extension' => $extension,
				'size'      => (int) $bytes,
				'digest'    => $digest,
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
			if ( ! $committed ) {
				Transaction::rollback();

				if ( $id ) {
					clean_post_cache( $id );
				}

				if ( $path && is_file( $path ) ) {
					wp_delete_file( $path );
				}
			}
		}

		if ( ! $committed ) {
			return self::error( __( 'The file could not be stored. Please try again.', 'logical-forms' ), 503 );
		}

		if ( ! wp_next_scheduled( 'logical_forms_upload_cleanup' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'hourly', 'logical_forms_upload_cleanup' );
		}

		$descriptor = self::descriptor( $id );
		self::notify( 'logical_forms_upload_staged', $descriptor, $field, $form, $context );
		return $descriptor;
	}

	/**
	 * Scope WordPress's directory filter to the current file operation.
	 *
	 * @var int
	 */
	private int $form_id = 0;

	/**
	 * Form/provider context for directory extensions.
	 *
	 * @var array
	 */
	private array $target = [];

	/**
	 * Select a plugin-owned directory, not a private-storage claim.
	 *
	 * @param array $directory WordPress directory mapping.
	 *
	 * @return array Scoped upload mapping.
	 */
	public function directory( array $directory ): array {
		$subdirectory        = '/logical-forms/' . $this->form_id;
		$directory['subdir'] = $subdirectory;
		$directory['path']   = $directory['basedir'] . $subdirectory;
		$directory['url']    = $directory['baseurl'] . $subdirectory;
		return apply_filters( 'logical_forms_upload_directory', $directory, $this->target['field'], $this->target['form'], [ 'surface' => 'upload' ] );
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
		$engine  = null;

		foreach ( $form['definition']['fields'] as $field_id => $field ) {
			if ( 'file_upload' !== $field['type'] ) {
				continue;
			}

			foreach ( $entry['field_values'][ $field_id ] ?? [] as $id ) {
				if ( null === $engine ) {
					$engine = $wpdb->get_var( $wpdb->prepare( 'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=%s', $wpdb->postmeta ) );
				}

				$meta = self::metadata( (int) $id, true );

				if (
					'InnoDB' !== $engine
					|| ! $meta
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
			$field = Loader::fields()->create( $meta['field_id'], $form['definition']['fields'][ $meta['field_id'] ] );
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
	 * Read and stage native multipart input after verifying the browser context.
	 *
	 * @param array $request Signed browser controls.
	 * @param array $values Field map, updated with successfully staged references.
	 * @param array $files PHP logical_forms file tree.
	 * @param array $references Completed upload references.
	 * @param array $removed Native removal references.
	 *
	 * @return true|\WP_Error Field errors or successful adaptation.
	 */
	public static function receive( array $request, array &$values, array $files, array $references, array $removed ) {
		$verified = Browser::verify( $request );

		if ( is_wp_error( $verified ) ) {
			return $verified;
		}

		$owner = Browser::key( $request['attempt'] );
		$names = $files['name']['fields'] ?? [];

		if ( ! is_array( $names ) ) {
			return self::error( __( 'Invalid upload input.', 'logical-forms' ) );
		}

		$fields = array_unique( array_merge( array_keys( $references ), array_keys( $removed ), array_keys( $names ) ) );
		$errors = [];

		foreach ( $fields as $field_id ) {
			if ( ! Forms\FieldIds::valid( $field_id ) ) {
				return self::error( __( 'Invalid upload input.', 'logical-forms' ) );
			}

			$target = self::target( $verified['form_id'], $field_id, $verified['form_version'], true );

			if ( is_wp_error( $target ) ) {
				return $target;
			}

			$ids       = $references[ $field_id ] ?? [];
			$deletions = $removed[ $field_id ] ?? [];

			if ( ! is_array( $ids ) || ! is_array( $deletions ) || is_wp_error( $target['field']->normalize_value( $ids ) ) || is_wp_error( $target['field']->normalize_value( $deletions ) ) ) {
				return self::error( __( 'Invalid upload input.', 'logical-forms' ) );
			}

			foreach ( $deletions as $id ) {
				$result = self::remove( (int) $id, $owner );

				if ( is_wp_error( $result ) ) {
					return $result;
				}
			}

			$values[ $field_id ] = array_values( array_diff( $ids, $deletions ) );

			$field_names = $names[ $field_id ] ?? [];

			if ( ! is_array( $field_names ) ) {
				return self::error( __( 'Invalid upload input.', 'logical-forms' ) );
			}

			foreach ( $field_names as $index => $name ) {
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
