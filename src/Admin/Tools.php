<?php
/**
 * Native configuration downloads, form review and direct settings import.
 *
 * @package LogicalForms\Admin
 */

namespace LogicalForms\Admin;

use LogicalForms\Http\RequestFields;
use LogicalForms\Admin\Dashboard\UI\Controls;
use LogicalForms\API;
use LogicalForms\Admin\Forms\Screen as FormsScreen;
use LogicalForms\Export;
use LogicalForms\Loader;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Keep upload/HTTP concerns outside configuration services.
 */
final class Tools {

	/**
	 * Register the download and final import commands once in the admin bootstrap.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'admin_post_lforms_tools', [ $this, 'handle' ] );
	}

	/**
	 * Build the native Tools destination.
	 *
	 * @param string $tab Registered Tools tab.
	 * @param string $section Optional export child tab.
	 *
	 * @return string Local admin URL.
	 */
	public static function url( string $tab = 'import', string $section = '' ): string {
		$args = [
			'page'       => 'logical-forms-tools',
			'lforms_tab' => $tab,
		];

		if ( 'export' === $tab && '' !== $section ) {
			$args['lforms_subtab'] = $section;
		}

		return add_query_arg( $args, admin_url( 'admin.php' ) );
	}

	/**
	 * Parse a bounded configuration upload or the escaped review document.
	 *
	 * @param array $input Unslashed submitted controls.
	 * @param array $files Native uploaded files.
	 *
	 * @return array|\WP_Error Decoded JSON object or safe file error.
	 */
	public static function document( array $input, array $files ) {
		$limit = min( Export::MAX_BYTES, wp_max_upload_size() );

		if ( isset( $input['payload'] ) ) {
			$json = $input['payload'];
		} else {
			$file = $files['configuration'] ?? [];

			if (
				! is_array( $file )
				|| UPLOAD_ERR_OK !== ( $file['error'] ?? null )
				|| ! is_string( $file['name'] ?? null )
				|| 'json' !== strtolower( pathinfo( $file['name'], PATHINFO_EXTENSION ) )
				|| ! is_string( $file['tmp_name'] ?? null )
				|| ! is_uploaded_file( $file['tmp_name'] )
			) {
				return new \WP_Error( 'logical_forms_import_file', __( 'Choose a readable .json configuration file.', 'logical-forms' ) );
			}

			if ( filesize( $file['tmp_name'] ) > $limit ) {
				return new \WP_Error( 'logical_forms_import_size', __( 'The configuration file exceeds the upload limit (maximum 1 MB).', 'logical-forms' ) );
			}

			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Read only PHP's verified temporary upload, with a byte bound.
			$json = file_get_contents( $file['tmp_name'], false, null, 0, $limit + 1 );
		}

		if ( ! is_string( $json ) || strlen( $json ) > $limit ) {
			return new \WP_Error( 'logical_forms_import_size', __( 'The configuration file exceeds the upload limit (maximum 1 MB).', 'logical-forms' ) );
		}

		$json   = preg_replace( '/^\xEF\xBB\xBF/', '', $json );
		$bundle = json_decode( $json, true, 64 );
		return JSON_ERROR_NONE === json_last_error() && is_array( $bundle ) ? $bundle : new \WP_Error( 'logical_forms_import_json', __( 'Choose a valid JSON configuration file.', 'logical-forms' ) );
	}

	/**
	 * Verify every native command before reading files or using feature services.
	 *
	 * @param array $input Unslashed controls.
	 *
	 * @return bool Whether the user and nonce are valid.
	 */
	private static function authorized( array $input ): bool {
		return current_user_can( 'manage_options' ) && is_string( $input['nonce'] ?? null ) && false !== wp_verify_nonce( sanitize_text_field( $input['nonce'] ), 'lforms_tools' );
	}

	/**
	 * Load the shell's native review or receipt without persisting the upload.
	 *
	 * @return array Tools view data.
	 */
	public static function load(): array {
		if ( ! current_user_can( 'manage_options' ) ) {
			return [ 'error' => __( 'You cannot manage configuration transfers.', 'logical-forms' ) ];
		}

		$keys = [
			'command',
			'nonce',
			'payload',
		];
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- authorized() verifies the action nonce before file reads or writes.
		$input = wp_unslash( array_intersect_key( $_POST, array_flip( $keys ) ) );

		if ( 'upload' === ( $input['command'] ?? '' ) ) {
			if ( ! self::authorized( $input ) ) {
				return [ 'error' => __( 'This import request could not be verified. Reload and try again.', 'logical-forms' ) ];
			}

			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.NonceVerification.Missing -- authorized() checked the nonce; document() verifies PHP upload origin.
			$bundle = self::document( $input, $_FILES );

			if ( is_wp_error( $bundle ) ) {
				return [ 'error' => $bundle->get_error_message() ];
			}

			if ( 'settings' === ( $bundle['kind'] ?? '' ) ) {
				$result = API::import_settings( $bundle );
				self::finish( is_wp_error( $result ) ? [ 'error' => $result->get_error_message() ] : [ 'settings' => true ] );
			}

			$review = API::inspect_form_import( $bundle );
			return is_wp_error( $review ) ? [ 'error' => $review->get_error_message() ] : [
				'bundle' => $bundle,
				'review' => $review,
			];
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Opaque user-bound read-only result, never an instruction to write.
		$token   = RequestFields::query( 'transfer_receipt' );
		$token   = null === $token ? '' : sanitize_key( $token );
		$receipt = $token ? get_transient( 'lforms_transfer_' . hash( 'sha256', $token ) ) : false;
		return is_array( $receipt ) && get_current_user_id() === $receipt['user'] ? $receipt['result'] : [];
	}

	/**
	 * Store only a short-lived result and redirect so Refresh cannot reimport.
	 *
	 * @param array  $result Credential-free operation feedback.
	 * @param string $tab Destination Tools tab.
	 * @param string $section Optional export child tab.
	 *
	 * @return void
	 */
	private static function finish( array $result, string $tab = 'import', string $section = '' ): void {
		$token = wp_generate_password( 32, false, false );
		set_transient(
			'lforms_transfer_' . hash( 'sha256', strtolower( $token ) ),
			[
				'user'   => get_current_user_id(),
				'result' => $result,
			],
			300
		);
		wp_safe_redirect( add_query_arg( 'transfer_receipt', strtolower( $token ), self::url( $tab, $section ) ), 303 );
		exit;
	}

	/**
	 * Handle explicit exports and final form imports through protected services.
	 *
	 * @return void
	 */
	public function handle(): void {
		$keys = [
			'command',
			'nonce',
			'payload',
			'form_ids',
			'form_indexes',
			'pages',
			'columns',
			'form_id',
			'context',
			'view',
			'paged',
			'per_page',
			'orderby',
			'order',
			'search',
			'field',
			'compare',
			'after',
			'before',
			'search_choice',
			'choice_field',
			'search_fields',
			'is_test',
		];
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- authorized() checks capability and nonce immediately below.
		$input = wp_unslash( array_intersect_key( $_POST, array_flip( $keys ) ) );

		if ( ! self::authorized( $input ) ) {
			wp_die( esc_html__( 'This Tools request could not be verified.', 'logical-forms' ), '', [ 'response' => 403 ] );
		}

		$command = $input['command'] ?? '';

		if ( 'process_pending_actions' === $command ) {
			$result = API::process_pending_actions();
			self::finish( is_wp_error( $result ) ? [ 'error' => $result->get_error_message() ] : [ 'processed' => $result['processed'] ], 'maintenance' );
		}

		if ( 'export_entries' === $command ) {
			$request = self::entry_request( $input );

			if ( ! is_wp_error( $request ) ) {
				$exporter = new Export\Entries( Loader::forms(), Loader::entries(), Loader::fields() );
				$request  = $exporter->download(
					[
						'form_id' => $request['state']['form_id'],
						'args'    => [
							'columns' => $input['columns'] ?? [],
							'query'   => $request['query'],
						],
					]
				);
			}

			self::finish( [ 'error' => $request->get_error_message() ], 'export', 'entries' );
		}

		if ( 'export_settings' === $command || 'export_forms' === $command ) {
			$exporter = 'export_settings' === $command ? new Export\Settings() : new Export\Forms( Loader::forms() );
			$data     = 'export_settings' === $command ? $exporter->data() : $exporter->data( self::numbers( $input['form_ids'] ?? [] ) );

			if ( ! is_wp_error( $data ) ) {
				$data = $exporter->download( $data );
			}

			self::finish( [ 'error' => $data->get_error_message() ], 'export', 'export_settings' === $command ? 'settings' : 'forms' );
		}

		if ( 'import_forms' !== $command ) {
			self::finish( [ 'error' => __( 'Unknown transfer command.', 'logical-forms' ) ] );
		}

		$bundle   = self::document( $input, [] );
		$mappings = [];

		foreach ( is_array( $input['pages'] ?? null ) ? $input['pages'] : [] as $index => $pages ) {
			foreach ( is_array( $pages ) ? $pages : [] as $source => $target ) {
				if ( is_string( $target ) && ctype_digit( $target ) && (int) $target > 0 ) {
					$mappings[ $index ]['pages'][ $source ] = (int) $target;
				}
			}
		}

		$result = is_wp_error( $bundle ) ? $bundle : API::import_forms(
			$bundle,
			[
				'forms'    => self::numbers( $input['form_indexes'] ?? [] ),
				'mappings' => $mappings,
			]
		);

		if ( is_wp_error( $result ) ) {
			self::finish( [ 'error' => $result->get_error_message() ] );
		}

		$created = [];

		foreach ( $result['created'] as $index => $form ) {
			$created[ $index ] = [
				'id'    => $form['id'],
				'title' => $form['title'],
			];
		}

		self::finish(
			[
				'created' => $created,
				'failed'  => $result['failed'],
			]
		);
	}

	/**
	 * Parse native numeric selections without silently accepting malformed IDs.
	 *
	 * @param mixed $values Native checkbox list.
	 *
	 * @return array Integer selections, or empty on malformed input.
	 */
	private static function numbers( $values ): array {
		if ( ! is_array( $values ) || ! array_is_list( $values ) ) {
			return [];
		}

		$result = [];

		foreach ( $values as $value ) {
			if ( ! is_string( $value ) || ! ctype_digit( $value ) ) {
				return [];
			}

			$result[] = (int) $value;
		}

		return $result;
	}

	/**
	 * Render native file/select controls within the existing compact shell.
	 *
	 * @param array $view Shared shell view with feature data.
	 *
	 * @return void
	 */
	public static function render( array $view ): void {
		$data = $view['data'] ?? [];
		$tab  = $view['route']['tabs'][0] ?? 'import';
		echo '<section class="logical-forms-plugin-settings logical-forms-transfer">';

		if ( isset( $data['error'] ) ) {
			echo '<div class="notice notice-error"><p>' . esc_html( $data['error'] ) . '</p></div>';
		}

		if ( ! empty( $data['settings'] ) ) {
			echo '<div class="notice notice-success"><p>' . esc_html__( 'Settings imported.', 'logical-forms' ) . ' <a href="' . esc_url( admin_url( 'admin.php?page=logical-forms-settings' ) ) . '">' . esc_html__( 'Open Settings', 'logical-forms' ) . '</a></p></div>';
		}

		if ( isset( $data['processed'] ) ) {
			$count = $data['processed'];
			/* translators: %s: number of pending actions processed. */
			$message = sprintf( _n( '%s pending action processed.', '%s pending actions processed.', $count, 'logical-forms' ), number_format_i18n( $count ) );
			echo '<div class="notice notice-success"><p>' . esc_html( $message ) . '</p></div>';
		}

		foreach ( $data['created'] ?? [] as $form ) {
			echo '<div class="notice notice-success"><p>' . esc_html( $form['title'] ) . ': <a href="' . esc_url( FormsScreen::editor_url( $form['id'] ) ) . '">' . esc_html__( 'Build', 'logical-forms' ) . '</a> · <a href="' . esc_url( add_query_arg( 'view', 'settings', FormsScreen::editor_url( $form['id'] ) ) ) . '">' . esc_html__( 'Settings', 'logical-forms' ) . '</a></p></div>';
		}

		foreach ( $data['failed'] ?? [] as $index => $messages ) {
			/* translators: %d: position in an imported file. */
			echo '<div class="notice notice-error"><p>' . esc_html( sprintf( __( 'Form %d was not imported:', 'logical-forms' ), $index + 1 ) . ' ' . implode( ' ', $messages ) ) . '</p></div>';
		}

		if ( isset( $data['review'] ) ) {
			self::review( $data );
		} elseif ( 'export' === $tab ) {
			self::export_controls( $view['route']['tabs'][1] );
		} elseif ( 'maintenance' === $tab ) {
			echo '<h2 class="logical-forms-plugin-title">' . esc_html__( 'Maintenance', 'logical-forms' ) . '</h2>';
			echo '<section class="logical-forms-plugin-section" aria-labelledby="logical-forms-action-queue-title"><h3 id="logical-forms-action-queue-title">' . esc_html__( 'Action queue', 'logical-forms' ) . '</h3><div>';
			echo '<p>' . esc_html__( 'Process a batch of actions due across this site, including queued email notifications.', 'logical-forms' ) . '</p>';
			HelpLinks::render(
				[
					[
						'label' => __( 'About processing pending actions', 'logical-forms' ),
						'url'   => 'https://logicalforms.io/docs/maintenance-pending-actions/',
					],
				]
			);
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
			self::hidden( 'process_pending_actions' );
			echo '<button class="button logical-forms-button" type="submit">' . esc_html__( 'Process pending actions', 'logical-forms' ) . '</button></form></div></section>';
		} else {
			echo '<h2 class="logical-forms-plugin-title">' . esc_html__( 'Import configuration', 'logical-forms' ) . '</h2><p>' . esc_html__( 'Form files import as new forms. Settings files replace transferable Logical Forms settings and preserve this site’s Turnstile secret key.', 'logical-forms' ) . '</p>';
			HelpLinks::render(
				[
					[
						'label' => __( 'About form imports', 'logical-forms' ),
						'url'   => 'https://logicalforms.io/docs/import-forms/',
					],
					[
						'label' => __( 'About site settings imports', 'logical-forms' ),
						'url'   => 'https://logicalforms.io/docs/transfer-site-settings/#import',
					],
				]
			);
			echo '<section class="logical-forms-plugin-section" aria-labelledby="logical-forms-import-file-title"><h3 id="logical-forms-import-file-title">' . esc_html__( 'Configuration file', 'logical-forms' ) . '</h3><div>';
			echo '<form method="post" enctype="multipart/form-data" action="' . esc_url( self::url() ) . '">';
			self::hidden( 'upload' );
			echo '<div class="logical-forms-settings-field"><label for="logical-forms-configuration">' . esc_html__( 'Configuration file (.json, up to 1 MB)', 'logical-forms' ) . '</label><input id="logical-forms-configuration" type="file" name="configuration" accept=".json,application/json" required></div><div class="logical-forms-save"><button type="submit" class="button button-primary logical-forms-button">' . esc_html__( 'Import', 'logical-forms' ) . '</button></div></form>';
			echo '</div></section>';
		}

		echo '</section>';
	}

	/**
	 * Render the form-only dependency/resource review with the original payload.
	 *
	 * @param array $data Original bundle and inspected candidates.
	 *
	 * @return void
	 */
	private static function review( array $data ): void {
		echo '<h2 class="logical-forms-plugin-title">' . esc_html__( 'Review forms', 'logical-forms' ) . '</h2><p>' . esc_html__( 'Select forms to import as new copies. Images are not downloaded. Resolve Page destinations before importing.', 'logical-forms' ) . '</p><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		self::hidden( 'import_forms' );
		echo '<input type="hidden" name="payload" value="' . esc_attr( wp_json_encode( $data['bundle'], JSON_UNESCAPED_UNICODE ) ) . '">';
		echo '<section class="logical-forms-plugin-section" aria-labelledby="logical-forms-import-forms-title"><h3 id="logical-forms-import-forms-title">' . esc_html__( 'Forms', 'logical-forms' ) . '</h3><div>';

		foreach ( $data['review']['forms'] as $item ) {
			echo '<fieldset class="logical-forms-transfer-item"><legend><label><input type="checkbox" name="form_indexes[]" value="' . esc_attr( (string) $item['index'] ) . '" checked> ' . esc_html( $item['title'] ) . '</label></legend>';
			/* translators: %s: Number of fields in the form. */
			echo '<p>' . esc_html( sprintf( _n( '%s field', '%s fields', $item['count'], 'logical-forms' ), number_format_i18n( $item['count'] ) ) ) . '</p>';

			foreach ( array_merge( $item['errors'], $item['warnings'] ) as $message ) {
				echo '<p>' . esc_html( $message ) . '</p>';
			}

			foreach ( $item['pages'] as $source => $url ) {
				$name = 'pages[' . $item['index'] . '][' . $source . ']';
				$id   = 'logical-forms-page-' . $item['index'] . '-' . $source;
				echo '<div class="logical-forms-settings-field"><label for="' . esc_attr( $id ) . '">' . esc_html__( 'Destination Page', 'logical-forms' ) . ' ' . esc_html( $url ) . '</label>';
				wp_dropdown_pages(
					[
						'name'              => esc_attr( $name ),
						'id'                => esc_attr( $id ),
						'show_option_none'  => esc_html__( 'Select a page', 'logical-forms' ),
						'option_none_value' => '0',
						'post_status'       => 'publish',
					]
				);
				echo '</div>';
			}

			echo '</fieldset>';
		}

		echo '<div class="logical-forms-save"><button class="button button-primary logical-forms-button" type="submit">' . esc_html__( 'Import forms', 'logical-forms' ) . '</button></div></div></section></form>';
	}

	/**
	 * Render independent native export forms with ordinary saved-form pagination.
	 *
	 * @param string $section Registered export child tab.
	 *
	 * @return void
	 */
	private static function export_controls( string $section ): void {
		if ( 'settings' !== $section ) {
			wp_enqueue_script( 'logical-forms-tools-export', LFORMS_URL . 'build/js/tools-export.min.js', [], (string) filemtime( LFORMS_PATH . 'build/js/tools-export.min.js' ), true );
		}

		if ( 'entries' === $section ) {
			self::entry_controls();
			return;
		}

		if ( 'settings' === $section ) {
			echo '<h2 class="logical-forms-plugin-title" id="logical-forms-export-settings">' . esc_html__( 'Export settings', 'logical-forms' ) . '</h2><p>' . esc_html__( 'Copy Logical Forms settings to another site. The file excludes the Turnstile secret key and includes extension settings marked for transfer. Configure the destination site’s secret in CAPTCHA settings.', 'logical-forms' ) . '</p>';
			echo '<section class="logical-forms-plugin-section" aria-labelledby="logical-forms-export-settings-title"><h3 id="logical-forms-export-settings-title">' . esc_html__( 'Site settings', 'logical-forms' ) . '</h3><div><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
			self::hidden( 'export_settings' );
			echo '<button class="button button-primary logical-forms-button" type="submit">' . esc_html__( 'Export settings', 'logical-forms' ) . '</button></form></div></section>';
			return;
		}

		echo '<div id="logical-forms-export-forms">';
		echo '<h2 class="logical-forms-plugin-title">' . esc_html__( 'Export forms', 'logical-forms' ) . '</h2><p>' . esc_html__( 'Download saved form configuration. Entries and unsaved builder edits are not included.', 'logical-forms' ) . '</p>';
		echo '<section class="logical-forms-plugin-section" aria-labelledby="logical-forms-export-forms-title"><h3 id="logical-forms-export-forms-title">' . esc_html__( 'Forms', 'logical-forms' ) . '</h3><div><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="logical-forms-transfer-selection">';
		self::hidden( 'export_forms' );
		echo '<p class="logical-forms-export-select-all" hidden><label><input type="checkbox" data-export-forms-select-all> ' . esc_html__( 'Select all', 'logical-forms' ) . '</label></p>';
		$page = 1;

		do {
			$result = API::query_forms(
				[
					'page'     => $page,
					'per_page' => 100,
				]
			);

			if ( is_wp_error( $result ) ) {
				echo '<p>' . esc_html( $result->get_error_message() ) . '</p>';
				break;
			}

			foreach ( $result['items'] as $form ) {
				echo '<p><label><input type="checkbox" name="form_ids[]" value="' . esc_attr( (string) $form['id'] ) . '"> ' . esc_html( $form['title'] ) . '</label></p>';
			}

			++$page;
		} while ( ( $page - 1 ) * 100 < $result['total'] );

		echo '<div class="logical-forms-save"><button class="button button-primary logical-forms-button" type="submit">' . esc_html__( 'Export forms', 'logical-forms' ) . '</button></div></form></div></section></div>';
	}

	/**
	 * Include native action identity and a scoped nonce.
	 *
	 * @param string $command Tools command.
	 *
	 * @return void
	 */
	public static function hidden( string $command ): void {
		echo '<input type="hidden" name="action" value="lforms_tools"><input type="hidden" name="command" value="' . esc_attr( $command ) . '">';
		wp_nonce_field( 'lforms_tools', 'nonce' );
	}

	/**
	 * Open the CSV editor with the current search identities frozen in the URL.
	 *
	 * @param array $state Validated list state.
	 * @param array $form Selected saved form.
	 *
	 * @return string Local export URL.
	 */
	public static function entry_url( array $state, array $form ): string {
		$keys                  = [ 'form_id', 'view', 'search', 'field', 'compare', 'after', 'before' ];
		$args                  = array_intersect_key( $state, array_flip( $keys ) );
		$args['search_fields'] = Entries\Screen::columns( $form );

		return add_query_arg( rawurlencode_deep( $args ), self::url( 'export', 'entries' ) );
	}

	/**
	 * Translate native filters using the same date/search rules as Entries.
	 *
	 * @param array $input Unslashed GET or authorized POST controls.
	 *
	 * @return array|\WP_Error Form, state and fixed protected query.
	 */
	public static function entry_request( array $input ) {
		$state = Entries\Screen::state( $input );

		if ( is_wp_error( $state ) || ! $state['form_id'] ) {
			return Entries\Screen::invalid();
		}

		$form = API::get_form( $state['form_id'] );

		if ( is_wp_error( $form ) ) {
			return $form;
		}

		$search_fields = array_keys( $form['definition']['fields'] );

		if ( isset( $input['search_fields'] ) ) {
			$search_fields = [];

			foreach ( is_array( $input['search_fields'] ) ? $input['search_fields'] : [ null ] as $id ) {
				$id = Entries\Screen::integer( $id );

				if ( ! $id || ! isset( $form['definition']['fields'][ $id ] ) ) {
					return Entries\Screen::invalid();
				}

				$search_fields[] = $id;
			}
		}

		$searchable = [];

		foreach ( $search_fields as $id ) {
			$provider = Loader::fields()->get( $form['definition']['fields'][ $id ]['type'] );

			if ( null === $provider || ! $provider->is_display_only() ) {
				$searchable[] = $id;
			}
		}

		$query       = Entries\Screen::query_args( $state, $form, $searchable );
		$test_values = [ '', '1' ];

		if ( is_wp_error( $query ) || ! is_string( $input['is_test'] ?? '' ) || ! in_array( $input['is_test'] ?? '', $test_values, true ) ) {
			return Entries\Screen::invalid();
		}

		$query['is_test'] = '1' === ( $input['is_test'] ?? '' );
		$query['page']    = 1;
		return [
			'state'         => $state,
			'form'          => $form,
			'query'         => $query,
			'search_fields' => $searchable,
		];
	}

	/**
	 * Render a PHP-owned Entries editor with native form selection and filters.
	 *
	 * @return void
	 */
	private static function entry_controls(): void {
		$keys = [
			'form_id',
			'context',
			'view',
			'paged',
			'per_page',
			'orderby',
			'order',
			'search',
			'field',
			'compare',
			'after',
			'before',
			'search_choice',
			'choice_field',
			'search_fields',
			'is_test',
		];
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only editor; Screen::state validates every filter and services check permissions.
		$input      = wp_unslash( array_intersect_key( $_GET, array_flip( $keys ) ) );
		$request    = isset( $input['form_id'] ) ? self::entry_request( $input ) : null;
		$columns    = is_array( $request ) ? API::get_entry_export_columns( $request['state']['form_id'] ) : [];
		$projection = [
			'include'  => 'summary',
			'per_page' => 1,
		];
		$matches    = is_array( $request ) ? API::query_entries( array_replace( $request['query'], $projection ) ) : null;
		$ui         = new Controls(
			[
				'prefix'   => LFORMS_SLUG,
				'instance' => 'entry-export',
			]
		);
		require LFORMS_PATH . 'templates/admin/entries-export.php';
	}
}
