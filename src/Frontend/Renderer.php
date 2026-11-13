<?php
/**
 * One saved-form HTML renderer shared by shortcodes, PHP and private preview.
 *
 * @package LogicalForms\Frontend
 */

namespace LogicalForms\Frontend;

use LogicalForms\Actions\Responses;
use LogicalForms\Calculations\Fields as Calculations;
use LogicalForms\Conditions;
use LogicalForms\Fields;
use LogicalForms\Form;
use LogicalForms\Forms;
use LogicalForms\Forms\Appearance;
use LogicalForms\Forms\Grid;
use LogicalForms\Forms\Pages;
use LogicalForms\Forms\Settings;
use LogicalForms\Http\Routes;
use LogicalForms\Submissions\Browser;
use LogicalForms\Submissions\Navigation;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Compose registered providers in saved row order without processing submissions.
 */
final class Renderer {

	/**
	 * Request-local feedback supplied by the verified HTTP adapter.
	 *
	 * @var array
	 */
	private array $responses = [];

	/**
	 * Forms whose asset hook has fired in each rendering context.
	 *
	 * @var array
	 */
	private array $enqueued_forms = [];

	/**
	 * Public condition configuration collected once per form during this request.
	 *
	 * @var array
	 */
	private static array $condition_forms = [];

	/**
	 * Public validation overrides collected once per rendered form in this request.
	 *
	 * @var array
	 */
	private static array $validation_forms = [];

	/**
	 * Editor settings indexed by saved form and field, without visitor values.
	 *
	 * @var array
	 */
	private static array $editor_forms = [];

	/**
	 * Shared upload strings are identical across rendered form instances.
	 *
	 * @var bool
	 */
	private static bool $upload_assets = false;

	/**
	 * Whether the shared frontend submission settings have been attached.
	 *
	 * @var bool
	 */
	private static bool $submission_localized = false;

	/**
	 * Print all collected editor configurations before the enhancement script.
	 *
	 * @return void
	 */
	public static function localize_editors(): void {
		wp_localize_script( 'logical-forms-rich-text', 'logicalFormsRichText', self::$editor_forms );
	}

	/**
	 * Print common messages and collected field constraints before frontend scripts.
	 *
	 * @return void
	 */
	public static function localize_validation(): void {
		$configuration = [
			'defaults' => Fields\Field::validation_defaults(),
			'forms'    => (object) self::$validation_forms,
		];
		wp_localize_script( 'logical-forms-frontend', 'logicalFormsValidation', $configuration );
	}

	/**
	 * Localize all rendered forms before the shared footer script is printed.
	 *
	 * @return void
	 */
	public static function localize_conditions(): void {
		wp_localize_script( 'logical-forms-frontend', 'logicalFormsConditions', self::$condition_forms );
	}

	/**
	 * Keep response state out of saved forms and ordinary unprocessed POST data.
	 *
	 * @param int   $id Target form identity.
	 * @param array $response Verified adapter feedback.
	 *
	 * @return void
	 *
	 * @internal
	 */
	public function response( int $id, array $response ): void {
		$this->responses[ $id ] = $response;
	}

	/**
	 * Authorized reads and active-only public projection.
	 *
	 * @var Forms
	 */
	private Forms $forms;

	/**
	 * Receive existing services instead of creating another provider registry.
	 *
	 * @param Forms $forms Form read service.
	 */
	public function __construct( Forms $forms ) {
		$this->forms = $forms;
	}

	/**
	 * Render only an active saved form without exposing administrative metadata.
	 *
	 * @param int   $id Form identity.
	 * @param array $field_values Initial embed values keyed by configured parameter name.
	 *
	 * @return string|\WP_Error Scoped frontend markup or failure.
	 */
	public function render( int $id, array $field_values = [] ) {
		if ( isset( $this->responses[ $id ]['confirmation'] ) ) {
			return self::confirmation( $this->responses[ $id ]['confirmation'] );
		}

		$form = $this->forms->get_public_object( $id );

		if ( is_wp_error( $form ) && 'logical_forms_login_required' === $form->get_error_code() ) {
			Browser::no_cache();
			// Keep the destination local and omit any previous submission receipt.
			$destination = wp_validate_redirect( remove_query_arg( 'lforms_receipt', esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ?? '/' ) ) ), home_url( '/' ) );
			$html        = '<div class="logical-forms logical-forms-login-required" role="status"><div>' . nl2br( esc_html( $form->get_error_message() ) ) . '</div><a href="' . esc_url( wp_login_url( $destination ) ) . '">' . esc_html__( 'Log in', 'logical-forms' ) . '</a></div>';

			/**
			 * Customize the logged-out notice without changing the access requirement.
			 *
			 * @param string $html Escaped message and WordPress login link.
			 * @param int    $id Form identity.
			 * @param string $destination Local return URL.
			 */
			return apply_filters( 'logical_forms_login_required_html', $html, $id, $destination );
		}

		return is_wp_error( $form ) ? $form : $this->markup( $form, false, $field_values );
	}

	/**
	 * Render saved active/inactive forms only for an authorized administrator.
	 *
	 * @param int  $id Form identity.
	 * @param bool $appearance Whether the iframe only displays appearance.
	 *
	 * @return string|\WP_Error Same frontend markup or protected read failure.
	 */
	public function preview( int $id, bool $appearance = false ) {
		$form = $this->forms->get_object( $id );

		if ( is_wp_error( $form ) ) {
			return $form;
		}

		if ( 'trash' === $form->get_status() ) {
			return new \WP_Error(
				'logical_forms_not_found',
				__( 'Form not found.', 'logical-forms' ),
				[ 'status' => 404 ]
			);
		}

		return $this->markup( $form, true, [], $appearance || 'active' !== $form->get_status() );
	}

	/**
	 * Render a validated message confirmation on either surface.
	 *
	 * @param array $confirmation Confirmation from the submission pipeline.
	 *
	 * @return string Safe confirmation markup.
	 */
	private static function confirmation( array $confirmation ): string {
		self::enqueue();
		$response = Responses::validate( $confirmation );
		$response = is_wp_error( $response ) || 'message' !== $response['type'] ? Responses::fallback() : $response;
		$html     = 'html' === $response['format'] ? wp_kses(
			trim( wpautop( $response['message'] ) ),
			Responses::tags(),
			wp_allowed_protocols()
		) : '<p>' . nl2br( esc_html( $response['message'] ) ) . '</p>';
		return '<div class="logical-forms logical-forms-confirmation logical-forms-confirmation--' . esc_attr( $response['format'] ) . '" role="status">' . $html . '</div>';
	}

	/**
	 * Enqueue the shared frontend stylesheet for form rendering and builder canvases.
	 *
	 * @return void
	 */
	public static function enqueue_styles(): void {
		$file = 'build/css/frontend.min.css';
		wp_enqueue_style( 'logical-forms-frontend', LFORMS_URL . $file, [], LFORMS_VERSION . '-' . filemtime( LFORMS_PATH . $file ) );
	}

	/**
	 * Enqueue shared frontend assets and attach the submission settings once.
	 *
	 * @return void
	 */
	public static function enqueue(): void {
		self::enqueue_styles();
		$file = 'build/js/frontend.min.js';
		wp_enqueue_script( 'logical-forms-frontend', LFORMS_URL . $file, [ 'jquery' ], LFORMS_VERSION . '-' . filemtime( LFORMS_PATH . $file ), true );

		if ( ! self::$submission_localized ) {
			self::$submission_localized = wp_localize_script(
				'logical-forms-frontend',
				'logicalFormsSubmission',
				[
					'url'    => Routes::url( 'forms/' ),
					'nonce'  => is_user_logged_in() ? wp_create_nonce( 'wp_rest' ) : '',
					'failed' => __( 'The request could not be completed. Please try again.', 'logical-forms' ),
				]
			);
		}
	}

	/**
	 * Render transport-independent feedback grouped by saved page boundaries.
	 *
	 * @param Form      $model Configured form.
	 * @param \WP_Error $error Validation or request failure.
	 *
	 * @return string Escaped summary with links to applicable public controls.
	 */
	public function error_summary( Form $model, \WP_Error $error ): string {
		$data  = $error->get_error_data() ?? [];
		$pages = $model->get_pages();
		$html  = '<div class="logical-forms-errors" role="alert" tabindex="-1"><div>' . esc_html( $error->get_error_message() ) . '</div>';

		foreach ( is_array( $pages ) ? $pages : [] as $page ) {
			$items = '';

			foreach ( $page['field_ids'] as $id ) {
				$details = $data['fields'][ $id ] ?? null;
				$field   = $model->get_field( $id );

				if ( ! $details || is_wp_error( $field ) || 'visible' !== $field->get_visibility() || 'hidden' === $field->get_type() ) {
					continue;
				}

				$target = $model->get_field_html_id( $id );

				foreach ( $field->get_inputs() as $key => $input ) {
					if ( isset( $details['inputs'][ $key ] ) && ! empty( $input['enabled'] ) ) {
						$target .= '-' . $key;
						break;
					}
				}

				$label  = $field->get_settings()['label'] ?? '';
				$items .= '<li><button type="submit" name="logical_forms[review_page]" value="' . esc_attr( (string) $page['number'] ) . '" data-error-field="' . esc_attr( (string) $id ) . '" data-error-target="' . esc_attr( $target ) . '" formnovalidate>' . esc_html( ( '' !== $label ? $label . ': ' : '' ) . $details['message'] ) . '</button></li>';
			}

			if ( $items ) {
				/* translators: %d: Page display number. */
				$title = $page['title'] ? $page['title'] : sprintf( __( 'Page %d', 'logical-forms' ), $page['number'] );
				$html .= '<div data-error-page="' . esc_attr( (string) $page['number'] ) . '">' . ( count( $pages ) > 1 ? '<h4>' . esc_html( $title ) . '</h4>' : '' ) . '<ul>' . $items . '</ul></div>';
			}
		}

		foreach ( $data['messages'] ?? [] as $message ) {
			$html .= '<div data-error-general>' . esc_html( $message ) . '</div>';
		}

		return $html . '</div>';
	}

	/**
	 * Build the same visitor markup on both authorized rendering surfaces.
	 *
	 * @param Form  $model Loaded form snapshot.
	 * @param bool  $preview Whether this is private Preview.
	 * @param array $field_values Initial embed values keyed by configured parameter name.
	 * @param bool  $read_only Whether to render without submission controls.
	 *
	 * @return string|\WP_Error Complete component or failure, never partial output.
	 */
	private function markup( Form $model, bool $preview = false, array $field_values = [], bool $read_only = false ) {
		$response = $read_only ? [] : ( $this->responses[ $model->get_id() ] ?? [] );

		if ( isset( $response['confirmation'] ) ) {
			return self::confirmation( $response['confirmation'] );
		}

		$form     = $model->to_public_array();
		$settings = Settings::prepare( $form['definition']['settings'] );

		if ( is_wp_error( $settings ) ) {
			return new \WP_Error(
				'logical_forms_render_settings',
				__( 'The form settings could not be rendered.', 'logical-forms' ),
				[ 'status' => 422 ]
			);
		}

		$label        = $settings['submit_label'];
		$id_prefix    = 'logical-forms-' . $model->get_id();
		$error        = $response['error'] ?? null;
		$data         = is_wp_error( $error ) && is_array( $error->get_error_data() ) ? $error->get_error_data() : [];
		$errors       = is_array( $data ) ? ( $data['fields'] ?? [] ) : [];
		$request      = null;
		$upload_owner = '';

		if ( ! $read_only ) {
			$request = isset( $response['request'] ) ? Browser::controls( $response['request'] ) : null;

			if ( ! is_array( $request ) || is_wp_error( Browser::verify( $request ) ) || (int) $request['form_id'] !== $form['id'] || (int) $request['version'] !== $form['version'] ) {
				$request = Browser::issue( $form );
			} else {
				$upload_owner = Browser::key( $request['attempt'] );
			}

			if ( is_wp_error( $request ) ) {
				return $request;
			}
		}

		$description = $settings['show_description'] && '' !== $settings['description'];
		$fields      = $model->get_fields();

		if ( is_wp_error( $fields ) ) {
			return $fields;
		}

		$initial = [] === $response;

		if ( $initial ) {
			$values = Prefill::resolve( $model, $field_values, $preview );

			if ( is_wp_error( $values ) ) {
				return $values;
			}

			$response['values'] = $values;
		}

		$conditional = $settings['submit_button_logic']['enabled'];
		$pages       = $model->get_pages();
		$pagination  = Pages::settings( $settings['pagination'] ?? [] );

		if ( is_wp_error( $pages ) || is_wp_error( $pagination ) ) {
			return is_wp_error( $pages ) ? $pages : $pagination;
		}

		$paged = count( $pages ) > 1;
		$state = $paged ? Navigation::state( $model, $response['values'] ?? [], $initial ) : [ 'eligible' => [ 1 ] ];

		if ( is_wp_error( $state ) ) {
			return $state;
		}

		$plan = Calculations::plan( $form['definition']['fields'] );

		if ( is_wp_error( $plan ) ) {
			return $plan;
		}

		if ( $plan ) {
			$resolved = $state['resolved'] ?? Conditions::resolve( $fields, $response['values'] ?? [], $form );

			if ( is_wp_error( $resolved ) ) {
				return $resolved;
			}

			foreach ( Calculations::evaluate( $plan, $resolved, $fields, $form ) as $id => $value ) {
				$response['values'][ $id ] = is_wp_error( $value ) ? '' : $value;
			}
		}

		$current_page = (int) ( $response['page'] ?? $state['eligible'][0] );
		$last_page    = end( $state['eligible'] );

		foreach ( $fields as $field ) {
			$conditional = $conditional || ( 'internal' !== $field->get_visibility() && $field->get_conditional_logic()['enabled'] );
		}

		foreach ( $pages as $page ) {
			$conditional = $conditional || ( $paged && $page['next_button_logic']['enabled'] );
		}

		$manifest             = null;
		$condition_attributes = '';
		$page_attributes      = ' data-current-page="' . esc_attr( (string) $current_page ) . '" data-submission-method="' . esc_attr( $settings['submission_method'] ) . '"';
		$page_attributes     .= $paged ? ' data-pagination="' . esc_attr( wp_json_encode( $pagination ) ) . '"' : '';

		if ( $conditional ) {
			$manifest = [
				'fields' => (object) Conditions::manifest( $fields, $model->get_layout() ),
				'rows'   => [],
			];

			if ( $settings['submit_button_logic']['enabled'] ) {
				$manifest['submit'] = Conditions::public_group( $settings['submit_button_logic'], $fields );
			}

			$rows = array_merge( $model->get_layout()['rows'], ...array_column( $model->get_layout()['groups'] ?? [], 'rows' ) );

			foreach ( $rows as $row ) {
				$manifest['rows'][] = $row['fields'];
			}

			$next_groups = [];

			foreach ( $pages as $page ) {
				if ( $paged && $page['next_button_logic']['enabled'] ) {
					$next_groups[ $page['id'] ] = Conditions::public_group( $page['next_button_logic'], $fields );
				}
			}

			if ( $next_groups ) {
				$manifest['pages'] = (object) $next_groups;
			}

			$condition_attributes = ' data-conditions';
		}

		$tag               = $read_only ? 'div' : 'form';
		$upload_attributes = '';

		foreach ( $fields as $upload_field ) {
			if ( $upload_field instanceof Fields\FileUpload && 'internal' !== $upload_field->get_visibility() && ! $read_only ) {
				$upload_attributes = ' enctype="multipart/form-data" action="' . esc_url( add_query_arg( 'logical_forms_submit', $form['id'], remove_query_arg( 'lforms_receipt' ) ) ) . '"';

				self::enqueue_upload();

				break;
			}
		}

		$appearance_class = 'logical-forms logical-forms-form-' . $form['id'] . ' logical-forms-theme-' . $settings['appearance']['preset'];
		$html             = '<' . $tag . ' id="' . esc_attr( $model->get_html_id() ) . '" class="' . esc_attr( trim( $appearance_class . ' ' . $settings['form_class'] ) ) . '" aria-labelledby="' . esc_attr( $id_prefix . '-title' ) . '"' . ( $description ? ' aria-describedby="' . esc_attr( $id_prefix . '-description' ) . '"' : '' ) . ' data-logical-form="' . esc_attr( (string) $form['id'] ) . '"' . ( $read_only ? ' role="form"' : ' method="post" novalidate data-processing-label="' . esc_attr( $settings['processing_label'] ) . '"' ) . $condition_attributes . $page_attributes . '>';

		if ( $upload_attributes ) {
			$html = str_replace( ' method="post"', ' method="post"' . $upload_attributes, $html );
		}

		$html .= '<h2 class="logical-forms-title' . ( $settings['show_title'] ? '' : ' logical-forms-title--hidden' ) . '" id="' . esc_attr( $id_prefix . '-title' ) . '">' . esc_html( $form['title'] ) . '</h2>';

		if ( $preview && ! $read_only ) {
			$html .= '<p class="logical-forms-availability">' . esc_html__( 'Submitting this preview creates a real entry and runs the form’s configured actions, including email notifications.', 'logical-forms' ) . '</p>';
		}

		if ( $description ) {
			$html .= '<p class="logical-forms-description" id="' . esc_attr( $id_prefix . '-description' ) . '">' . esc_html( $settings['description'] ) . '</p>';
		}

		$html .= '<div data-submission-feedback>' . ( is_wp_error( $error ) ? $this->error_summary( $model, $error ) : '' ) . '</div>';

		if ( ! $read_only ) {
			$allowed_names = [
				'complete',
				'website',
			];

			foreach ( $request as $name => $value ) {
				if ( in_array( $name, $allowed_names, true ) ) {
					continue;
				}

				$html .= '<input type="hidden" name="logical_forms[' . esc_attr( $name ) . ']" value="' . esc_attr( $value ) . '">';
			}

			if ( $settings['honeypot'] ) {
				$html .= '<div class="logical-forms-honeypot" aria-hidden="true"><label>Leave this field empty<input type="text" name="logical_forms[website]" value="" tabindex="-1" autocomplete="off"></label></div>';
			}

			$html .= '<input type="hidden" name="logical_forms[page]" value="' . esc_attr( (string) $current_page ) . '">';
		}

		$context = [
			'id_prefix'    => $id_prefix,
			'surface'      => 'frontend',
			'initial'      => $initial,
			'preview'      => $preview,
			'read_only'    => $read_only,
			'form'         => $form,
			'upload_owner' => $upload_owner,
			'calculations' => $plan,
		];

		if ( $paged ) {
			$html .= $this->progress( $pages, $pagination, $form, $current_page, $state['eligible'], array_keys( $errors ) );
		}

		foreach ( $pages as $page ) {
			$page_context = array_replace( $context, [ 'page_id' => $page['id'] ] );
			$content      = $this->render_rows( $model, $page['rows'], $response, $errors, $page_context );

			if ( is_wp_error( $content ) ) {
				return $content;
			}

			$content = '<div class="logical-forms-fields">' . $content . '</div>';

			if ( $paged ) {
				$page_id    = $id_prefix . '-page-' . $page['id'];
				$attributes = [
					'id'                => $page_id,
					'class'             => trim( 'logical-forms-page ' . $page['css_class'] ),
					'data-logical-page' => (string) $page['id'],
					'data-page-title'   => $page['title'],
					'aria-labelledby'   => $page_id . '-title',
				];
				$attributes = apply_filters( 'logical_forms_page_attributes', $attributes, $page, $form, $page_context );

				if ( ! is_array( $attributes ) ) {
					return new \WP_Error( 'logical_forms_render_failed', __( 'Page attributes must be an array.', 'logical-forms' ) );
				}

				$attributes['data-logical-page'] = (string) $page['id'];
				$attributes['data-page-title']   = $page['title'];
				$wrapper                         = '';

				foreach ( $attributes as $key => $value ) {
					if ( preg_match( '/^(?:id|class|aria-[a-z-]+|data-[a-z-]+)$/D', $key ) && is_scalar( $value ) ) {
						$wrapper .= ' ' . $key . '="' . esc_attr( (string) $value ) . '"';
					}
				}

				$title_class = $pagination['show_page_titles'] && '' !== $page['title'] ? '' : ' logical-forms-title--hidden';
				/* translators: %d: Page display number. */
				$accessible_title = '' !== $page['title'] ? $page['title'] : sprintf( __( 'Page %d', 'logical-forms' ), $page['number'] );
				$content          = '<section' . $wrapper . ( $page['number'] !== $current_page ? ' hidden' : '' ) . '><h3 tabindex="-1" class="logical-forms-page-title' . $title_class . '" id="' . esc_attr( $page_id . '-title' ) . '">' . esc_html( $accessible_title ) . '</h3>' . $content;
				// Keep a no-JS route to evaluate newly entered gate values on PHP.
				$content .= '<div data-page-navigation class="logical-forms-page-navigation logical-forms-navigation-' . esc_attr( $pagination['button_alignment'] ) . '"><button type="submit" name="logical_forms[intent]" value="previous" formnovalidate data-page-previous' . ( $current_page === $state['eligible'][0] ? ' hidden' : '' ) . '>' . esc_html( $page['previous_label'] ) . '</button><button type="submit" name="logical_forms[intent]" value="next" data-page-next' . ( $page['number'] === $last_page ? ' hidden' : '' ) . '>' . esc_html( $page['next_label'] ) . '</button></div></section>';
				$content  = apply_filters( 'logical_forms_page_html', $content, $page, $form, $page_context );
			}

			$html .= $content;
		}

		$actions_class = 'logical-forms-actions logical-forms-button-' . $settings['button_alignment'] . ' logical-forms-button-span-' . $settings['button_span'];

		if ( $read_only ) {
			$html .= '<div class="' . esc_attr( $actions_class ) . '"><button class="' . esc_attr( $settings['button_class'] ) . '" type="button" disabled>' . esc_html( $label ) . '</button><p class="logical-forms-availability">' . esc_html__( 'Preview only. Submissions are disabled.', 'logical-forms' ) . '</p></div></div>';
		} else {
			// Last control detects PHP input truncation before any field values are saved.
			$html .= '<input type="hidden" name="logical_forms[complete]" value="' . esc_attr( $request['token'] ) . '"><div class="' . esc_attr( $actions_class ) . '"' . ( $current_page !== $last_page ? ' hidden' : '' ) . '><button type="submit" name="logical_forms[intent]" value="submit" class="' . esc_attr( $settings['button_class'] ) . '">' . esc_html( $label ) . '</button></div></form>';
		}

		try {
			$html = apply_filters( 'logical_forms_form_markup', $html, $form, [ 'preview' => $preview ] );
		} catch ( \Throwable $failure ) {
			return new \WP_Error( 'logical_forms_render_failed', __( 'The form markup could not be prepared.', 'logical-forms' ) );
		}

		if ( is_wp_error( $html ) ) {
			return $html;
		}

		if ( ! is_string( $html ) ) {
			return new \WP_Error( 'logical_forms_render_failed', __( 'The form markup filter must return HTML or an error.', 'logical-forms' ) );
		}

		return $this->enqueue_form_assets( $form, $fields, $settings['appearance'], $html, $manifest, $preview );
	}

	/**
	 * Queue the shared upload enhancement for a form that accepts files.
	 *
	 * @return void
	 */
	private static function enqueue_upload(): void {
		if ( self::$upload_assets ) {
			return;
		}

		self::$upload_assets = true;
		wp_enqueue_script( 'logical-forms-upload', LFORMS_URL . 'build/js/file-upload.min.js', [ 'logical-forms-frontend' ], LFORMS_VERSION . '-' . filemtime( LFORMS_PATH . 'build/js/file-upload.min.js' ), true );
		wp_localize_script(
			'logical-forms-upload',
			'logicalFormsUploads',
			[
				'url'     => Routes::url( 'forms/' ),
				'nonce'   => is_user_logged_in() ? wp_create_nonce( 'wp_rest' ) : '',
				'remove'  => __( 'Remove', 'logical-forms' ),
				'retry'   => __( 'Retry', 'logical-forms' ),
				'failed'  => __( 'Upload failed. Please try again.', 'logical-forms' ),
				'pending' => __( 'Wait for uploads to finish, or remove failed files.', 'logical-forms' ),
				'limits'  => __( 'Choose an allowed file type within the size and file-count limits.', 'logical-forms' ),
			]
		);
	}

	/**
	 * Queue assets for the rendered form and prepend any late appearance styles.
	 *
	 * @param array      $form Public form configuration.
	 * @param array      $fields Configured field providers.
	 * @param array      $appearance Prepared appearance settings.
	 * @param string     $html Filtered form markup.
	 * @param array|null $manifest Public conditional rules, when enabled.
	 * @param bool       $preview Whether this is private Preview.
	 *
	 * @return string Form markup with any late appearance styles.
	 */
	private function enqueue_form_assets( array $form, array $fields, array $appearance, string $html, ?array $manifest, bool $preview ): string {
		self::enqueue();
		$html = Appearance::enqueue( $form['id'], $appearance ) . $html;

		if ( ! self::$validation_forms ) {
			add_action( 'wp_print_footer_scripts', [ self::class, 'localize_validation' ], 1, 0 );
		}

		self::$validation_forms[ $form['id'] ] = (object) $this->validation_options( $fields );

		foreach ( $fields as $field_id => $editor_field ) {
			if ( ! $editor_field instanceof Fields\RichText || 'internal' === $editor_field->get_visibility() ) {
				continue;
			}

			if ( ! self::$editor_forms ) {
				add_action( 'wp_print_footer_scripts', [ self::class, 'localize_editors' ], 1, 0 );
			}

			self::$editor_forms[ $form['id'] ][ $field_id ] = $editor_field->editor_settings(
				[
					'surface' => 'frontend',
					'form'    => $form,
				]
			);
			wp_enqueue_editor();
			wp_enqueue_style( 'editor-buttons' );
			$file = 'build/js/rich-text.min.js';
			wp_enqueue_script( 'logical-forms-rich-text', LFORMS_URL . $file, [ 'logical-forms-frontend', 'editor' ], LFORMS_VERSION . '-' . filemtime( LFORMS_PATH . $file ), true );
		}

		$masked = str_contains( $html, 'data-input-mask="' );

		if ( $masked ) {
			$file = 'build/js/input-mask.min.js';
			wp_enqueue_script( 'logical-forms-input-mask', LFORMS_URL . $file, [ 'logical-forms-frontend' ], LFORMS_VERSION . '-' . filemtime( LFORMS_PATH . $file ), true );
		}

		if ( str_contains( $html, 'data-temporal-enhanced="true"' ) ) {
			$file = 'build/js/temporal-picker.min.js';
			wp_enqueue_script( 'logical-forms-temporal-picker', LFORMS_URL . $file, [ 'logical-forms-frontend' ], LFORMS_VERSION . '-' . filemtime( LFORMS_PATH . $file ), true );
			$file = 'build/css/temporal-picker.min.css';
			wp_enqueue_style( 'logical-forms-temporal-picker', LFORMS_URL . $file, [ 'logical-forms-frontend' ], LFORMS_VERSION . '-' . filemtime( LFORMS_PATH . $file ) );
		}

		if ( null !== $manifest ) {
			if ( ! self::$condition_forms ) {
				add_action( 'wp_print_footer_scripts', [ self::class, 'localize_conditions' ], 1, 0 );
			}

			self::$condition_forms[ $form['id'] ] = $manifest;
			$dependencies                         = [ 'logical-forms-frontend' ];

			if ( $masked ) {
				$dependencies[] = 'logical-forms-input-mask';
			}

			if ( str_contains( $html, 'data-temporal-enhanced="true"' ) ) {
				$dependencies[] = 'logical-forms-temporal-picker';
			}

			if ( str_contains( $html, 'data-choice-enhanced="true"' ) ) {
				$dependencies[] = 'logical-forms-choice-select';
			}

			$file = 'build/js/conditional-logic.min.js';
			wp_enqueue_script( 'logical-forms-conditions', LFORMS_URL . $file, $dependencies, LFORMS_VERSION . '-' . filemtime( LFORMS_PATH . $file ), true );
		}

		if ( str_contains( $html, 'data-choice-enhanced="true"' ) ) {
			$file = 'build/js/choice-select.min.js';
			wp_enqueue_script( 'logical-forms-choice-select', LFORMS_URL . $file, [ 'logical-forms-frontend' ], LFORMS_VERSION . '-' . filemtime( LFORMS_PATH . $file ), true );
		}

		$surface = $preview ? 'preview' : 'frontend';

		if ( ! isset( $this->enqueued_forms[ $surface ][ $form['id'] ] ) ) {
			$this->enqueued_forms[ $surface ][ $form['id'] ] = true;

			/**
			 * Enqueue add-on assets after the rendered form's assets are queued.
			 *
			 * @param array $form Public form configuration.
			 * @param array $context Rendering surface and saved-preview flag.
			 */
			do_action(
				'logical_forms_enqueue_form_assets',
				$form,
				[
					'surface' => $surface,
					'preview' => $preview,
				]
			);
		}

		return $html;
	}

	/**
	 * Keep active constraints and provider overrides without changing field APIs.
	 *
	 * @param array $fields Configured fields from the rendered form snapshot.
	 *
	 * @return array Compact public field metadata keyed by numeric field ID.
	 */
	private function validation_options( array $fields ): array {
		$result   = [];
		$defaults = Fields\Field::validation_defaults();
		$bounds   = [
			'min_length'     => 'min_message',
			'max_length'     => 'max_message',
			'min_selections' => 'min_selections_message',
			'max_selections' => 'max_selections_message',
		];

		foreach ( $fields as $id => $field ) {
			if ( $field->is_display_only() || 'internal' === $field->get_visibility() ) {
				continue;
			}

			$options = $field->get_validation_options();

			foreach ( $bounds as $key => $message ) {
				$masked_length = ! empty( $options['input_mask']['tokens'] ) && ( 'min_length' === $key || 'max_length' === $key );

				if ( ! isset( $options[ $key ] ) || '' === $options[ $key ] || $masked_length ) {
					unset( $options[ $key ], $options[ $message ] );
				}
			}

			foreach ( $defaults as $key => $default ) {
				if ( array_key_exists( $key, $options ) && $default === $options[ $key ] ) {
					unset( $options[ $key ] );
				}
			}

			$result[ $id ] = (object) $options;
		}

		return $result;
	}

	/**
	 * Render a progressively enhanced indicator without clickable page shortcuts.
	 *
	 * @param array $pages Derived pages.
	 * @param array $settings Pagination preferences.
	 * @param array $form Public form context.
	 * @param int   $current Current display number.
	 * @param array $eligible Eligible display numbers.
	 * @param array $errors Field IDs with outstanding errors.
	 *
	 * @return string Filtered indicator markup.
	 */
	private function progress( array $pages, array $settings, array $form, int $current, array $eligible, array $errors ): string {
		$position = (int) array_search( $current, $eligible, true ) + 1;
		$html     = '<div' . ( 'none' === $settings['progress'] ? ' hidden' : '' ) . ' data-page-progress class="logical-forms-progress" aria-label="' . esc_attr__( 'Form progress', 'logical-forms' ) . '">';

		if ( 'bar' === $settings['progress'] ) {
			$html .= '<progress max="' . count( $eligible ) . '" value="' . $position . '" aria-label="' . esc_attr__( 'Form progress', 'logical-forms' ) . '"></progress>';
		} elseif ( 'steps' === $settings['progress'] ) {
			$html .= '<ol>';

			foreach ( $pages as $page ) {
				/* translators: %d: Page display number. */
				$accessible_title = '' !== $page['title'] ? $page['title'] : sprintf( __( 'Page %d', 'logical-forms' ), $page['number'] );
				$step_title       = '' !== $page['title'] ? $page['title'] : (string) $page['number'];
				$html            .= '<li data-page-step="' . esc_attr( (string) $page['id'] ) . '" aria-label="' . esc_attr( $accessible_title ) . '"' . ( ! in_array( $page['number'], $eligible, true ) ? ' hidden' : '' ) . ( $page['number'] === $current ? ' aria-current="step"' : '' ) . ( array_intersect( $page['field_ids'], $errors ) ? ' class="has-errors"' : '' ) . '>' . esc_html( $step_title ) . '</li>';
			}

			$html .= '</ol>';
		}

		/* translators: 1: Current eligible step, 2: Total eligible steps. */
		$html .= '<span data-page-status role="status" aria-live="polite" data-format="' . esc_attr__( 'Step %1$d of %2$d', 'logical-forms' ) . '">' . esc_html( sprintf( __( 'Step %1$d of %2$d', 'logical-forms' ), $position, count( $eligible ) ) ) . '</span></div>';
		return apply_filters( 'logical_forms_pagination_html', $html, $pages, $form, [ 'settings' => $settings ] );
	}
	/**
	 * Render a layout collection while preserving each child's field lifecycle.
	 *
	 * @param Form  $model Loaded form snapshot.
	 * @param array $rows Main or child rows.
	 * @param array $response Prior submitted values.
	 * @param array $errors Field validation errors.
	 * @param array $context Public render context.
	 *
	 * @return string|\WP_Error Complete collection or field failure.
	 */
	private function render_rows( Form $model, array $rows, array $response, array $errors, array $context ) {
		$html = '';

		foreach ( $rows as $row ) {
			$spans = Grid::spans( $row );
			$first = true;

			foreach ( $row['fields'] as $id ) {
				$field = $model->get_field( $id );

				if ( is_wp_error( $field ) ) {
					return $field;
				}

				$classes = 'logical-forms-span-' . $spans[ $id ];

				if ( $first && 'visible' === $field->get_visibility() ) {
					$classes .= ' logical-forms-row-start';
					$first    = false;
				}

				$attributes    = [
					'initial_value_resolved' => ! empty( $context['initial'] ) && array_key_exists( $id, $response['values'] ?? [] ),
					'calculation_program'    => $context['calculations'][ $id ]['program'] ?? null,
					'field_id'               => $id,
					'group_id'               => $model->get_field_parent( $id ),
					'error'                  => $errors[ $id ]['message'] ?? '',
					'error_code'             => $errors[ $id ]['code'] ?? '',
					'input_errors'           => $errors[ $id ]['inputs'] ?? [],
					'confirmation'           => $response['confirmations'][ $id ] ?? '',
					'wrapper_attributes'     => [ 'class' => $classes ],
				];
				$field_context = array_replace( $context, $attributes );

				if ( isset( $context['repeater_name'] ) ) {
					$field_context['input_name'] = $context['repeater_name'] . '[' . $id . ']';
				}

				if ( $field->supports_children() ) {
					$children = $field instanceof Fields\Repeater
						? $this->render_repeater( $model, $field, $response, $errors, $context )
						: $this->render_rows( $model, $model->get_layout()['groups'][ $id ]['rows'], $response, $errors, $context );
					$output   = is_wp_error( $children ) ? $children : $field->render_group( $children, $field_context );
				} else {
					$output = $field->render( $response['values'][ $id ] ?? '', $field_context );
				}

				if ( is_wp_error( $output ) ) {
					return $output;
				}

				$html .= $output;
			}
		}

		return $html;
	}

	/**
	 * Render real rows and one inert PHP template using the ordinary child renderer.
	 *
	 * @param Form            $model Form snapshot.
	 * @param Fields\Repeater $field Configured repeater.
	 * @param array           $response Current or recovered submission state.
	 * @param array           $errors Field validation errors.
	 * @param array           $context Render context.
	 *
	 * @return string|\WP_Error Complete repeating-row body.
	 */
	private function render_repeater( Form $model, Fields\Repeater $field, array $response, array $errors, array $context ) {
		$id     = $field->get_id();
		$layout = $model->get_layout()['groups'][ $id ]['rows'];
		$value  = $field->normalize_value( $response['values'][ $id ] ?? $field->empty_value() );
		$rows   = is_wp_error( $value ) ? [] : $value['rows'];
		$rows   = is_array( $rows ) ? array_slice( $rows, 0, 100 ) : [];

		if ( ! empty( $context['initial'] ) ) {
			$initial_count = (int) $field->get_setting( 'initial_rows' );

			for ( $index = 1; $index <= $initial_count; ++$index ) {
				$rows[] = [
					'id'     => (string) $index,
					'fields' => [],
				];
			}
		}

		$html              = '<div data-repeater-rows>';
		$button_attributes = ! empty( $context['read_only'] ) ? ' disabled' : ' hidden';
		$rows[]            = [
			'id'     => 'rowtemplate',
			'fields' => [],
		];

		foreach ( $rows as $row ) {
			$row_id   = $row['id'] ?? '';
			$template = 'rowtemplate' === $row_id;

			if ( ! $template && ( ! is_string( $row_id ) || ! preg_match( '/^[1-9][0-9]{0,8}$/D', $row_id ) ) ) {
				continue;
			}

			$row_attributes = [
				'repeater_id'   => $id,
				'row_id'        => $row_id,
				'row_path'      => $id . '/' . $row_id,
				'repeater_name' => 'logical_forms[fields][' . $id . '][' . $row_id . ']',
			];
			$row_context    = array_replace( $context, $row_attributes );

			if ( $template ) {
				$row_context['initial'] = true;
			}

			$row_errors = $errors[ $id ]['rows'][ $row_id ] ?? [];
			$children   = $this->render_rows( $model, $layout, [ 'values' => $row['fields'] ?? [] ], $row_errors, $row_context );

			if ( is_wp_error( $children ) ) {
				return $children;
			}

			if ( $template ) {
				$html .= '</div><template data-repeater-template>';
			}

			$html .= '<fieldset class="logical-forms-repeater-row" data-repeater-row="' . esc_attr( $row_id ) . '"><legend class="screen-reader-text">' . esc_html__( 'Repeating row', 'logical-forms' ) . '</legend><input type="hidden" data-repeater-identity name="logical_forms[fields][' . esc_attr( (string) $id ) . '][' . esc_attr( $row_id ) . '][_row]" value="' . esc_attr( $row_id ) . '"><div class="logical-forms-fields">' . $children . '</div><div class="logical-forms-repeater-actions"><button type="button" data-repeater-add' . $button_attributes . '>' . esc_html( $field->get_setting( 'add_label' ) ) . '</button><button type="button" data-repeater-remove' . $button_attributes . '>' . esc_html( $field->get_setting( 'remove_label' ) ) . '</button></div></fieldset>';

			if ( $template ) {
				$html .= '</template>';
			}
		}

		return $html . '<span class="screen-reader-text" data-repeater-status aria-live="polite"></span>';
	}
}
