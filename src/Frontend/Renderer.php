<?php
/**
 * One saved-form HTML renderer shared by shortcodes, PHP and private preview.
 *
 * @package LogicalForms\Frontend
 */

namespace LogicalForms\Frontend;

use LogicalForms\Http\RequestFields;
use LogicalForms\Actions\Responses;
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
use LogicalForms\Submissions\Secrets;
use LogicalForms\UI\Icons;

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

		$form  = $this->forms->get_public_object( $id );
		$error = is_wp_error( $form ) ? $form : ( $this->responses[ $id ]['error'] ?? null );

		if ( is_wp_error( $error ) && 'logical_forms_form_closed' === $error->get_error_code() ) {
			return self::availability_notice( $error );
		}

		if ( is_wp_error( $form ) && 'logical_forms_signed_in' === $form->get_error_code() ) {
			Browser::no_cache();
			return '<div class="logical-forms logical-forms-signed-in" role="status">' . nl2br( esc_html( $form->get_error_message() ) ) . '</div>';
		}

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
	 * Render an entry already authorized by the caller using the public layout.
	 *
	 * @param Form  $model Public rendering snapshot for the entry.
	 * @param array $edit Authorized values, visibility, editable IDs, feedback and save controls.
	 * @return string|\WP_Error Complete editor markup or failure.
	 */
	public function render_entry_edit( Form $model, array $edit ) {
		return $this->markup( $model, false, [], false, $edit );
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

		$read_only    = $appearance || 'active' !== $form->get_status();
		$availability = $read_only || isset( $this->responses[ $id ]['confirmation'] ) ? true : Forms::check_availability( $form->to_array() );
		$html         = $this->markup( $form->for_frontend(), true, [], $read_only || is_wp_error( $availability ) );

		return is_wp_error( $availability ) && is_string( $html ) ? self::availability_notice( $availability ) . $html : $html;
	}

	/**
	 * Display the visitor message while an availability rule closes a form.
	 *
	 * @param \WP_Error $closure Public closure reason.
	 * @return string Escaped visitor notice.
	 */
	private static function availability_notice( \WP_Error $closure ): string {
		Browser::no_cache();
		self::enqueue();
		return '<div class="logical-forms logical-forms-unavailable" role="status"><p>' . nl2br( esc_html( $closure->get_error_message() ) ) . '</p></div>';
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
		$notice   = 'notice' === $response['appearance'] ? ' logical-forms-confirmation-notice' : '';
		return '<div class="logical-forms logical-forms-confirmation logical-forms-confirmation--' . esc_attr( $response['format'] ) . $notice . '" role="status">' . $html . '</div>';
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
	 * Deliver the pending-form rule only when JavaScript is disabled.
	 *
	 * @return string Native late stylesheet output, or an empty string before printing.
	 */
	private static function enqueue_nojs_styles(): string {
		$file   = 'build/css/frontend-nojs.min.css';
		$handle = 'logical-forms-frontend-nojs';
		add_filter( 'style_loader_tag', [ self::class, 'nojs_style_tag' ], 10, 2 );
		wp_enqueue_style( $handle, LFORMS_URL . $file, [ 'logical-forms-frontend' ], LFORMS_VERSION . '-' . filemtime( LFORMS_PATH . $file ) );

		if ( ! wp_style_is( 'logical-forms-frontend', 'done' ) ) {
			return '';
		}

		ob_start();
		wp_print_styles( [ $handle ] );
		return (string) ob_get_clean();
	}

	/**
	 * Keep the native pending-form stylesheet inactive in JavaScript-enabled pages.
	 *
	 * @param string $html Native stylesheet link.
	 * @param string $handle Registered stylesheet handle.
	 *
	 * @return string Original link or its no-JavaScript wrapper.
	 */
	public static function nojs_style_tag( string $html, string $handle ): string {
		if ( 'logical-forms-frontend-nojs' !== $handle ) {
			return $html;
		}

		return '<noscript>' . $html . '</noscript>';
	}

	/**
	 * Enqueue shared frontend assets and attach the submission settings once.
	 *
	 * @return void
	 */
	public static function enqueue(): void {
		self::enqueue_controls();

		if ( ! self::$submission_localized ) {
			self::$submission_localized = wp_localize_script(
				'logical-forms-frontend',
				'logicalFormsSubmission',
				[
					'url'           => Routes::url( 'forms/' ),
					'nonce'         => is_user_logged_in() ? wp_create_nonce( 'wp_rest' ) : '',
					'failed'        => __( 'The request could not be completed. Please try again.', 'logical-forms' ),
					'sessionFailed' => Browser::error_message(),
				]
			);
		}
	}

	/**
	 * Enqueue shared field controls without enabling public form submission.
	 *
	 * @param string $html Rendered field controls for optional enhancements.
	 *
	 * @return void
	 */
	public static function enqueue_controls( string $html = '' ): void {
		self::enqueue_styles();
		$file         = 'build/js/frontend.min.js';
		$dependencies = [ 'jquery' ];

		if ( str_contains( $html, 'data-password-strength="true"' ) ) {
			wp_enqueue_script( 'password-strength-meter' );
			$dependencies[] = 'password-strength-meter';
		}

		if ( str_contains( $html, 'data-password-primary=' ) ) {
			Icons::enqueue();
		}

		wp_enqueue_script( 'logical-forms-frontend', LFORMS_URL . $file, $dependencies, LFORMS_VERSION . '-' . filemtime( LFORMS_PATH . $file ), true );

		if ( str_contains( $html, 'data-input-mask="' ) ) {
			$file = 'build/js/input-mask.min.js';
			wp_enqueue_script( 'logical-forms-input-mask', LFORMS_URL . $file, [ 'logical-forms-frontend' ], LFORMS_VERSION . '-' . filemtime( LFORMS_PATH . $file ), true );
		}

		if ( str_contains( $html, 'data-temporal-enhanced="true"' ) ) {
			$file = 'build/js/temporal-picker.min.js';
			wp_enqueue_script( 'logical-forms-temporal-picker', LFORMS_URL . $file, [ 'logical-forms-frontend' ], LFORMS_VERSION . '-' . filemtime( LFORMS_PATH . $file ), true );
			$file = 'build/css/temporal-picker.min.css';
			wp_enqueue_style( 'logical-forms-temporal-picker', LFORMS_URL . $file, [ 'logical-forms-frontend' ], LFORMS_VERSION . '-' . filemtime( LFORMS_PATH . $file ) );
		}

		if ( str_contains( $html, 'data-choice-enhanced="true"' ) ) {
			$file = 'build/js/choice-select.min.js';
			wp_enqueue_script( 'logical-forms-choice-select', LFORMS_URL . $file, [ 'logical-forms-frontend' ], LFORMS_VERSION . '-' . filemtime( LFORMS_PATH . $file ), true );
		}
	}

	/**
	 * Supply the settings needed by enhanced field controls on the current screen.
	 *
	 * @param int    $form_id Form identity used by the rendered controls.
	 * @param array  $fields Configured field providers keyed by ID.
	 * @param string $footer_hook Hook before the screen prints its footer scripts.
	 *
	 * @return void
	 */
	public static function enqueue_control_settings( int $form_id, array $fields, string $footer_hook = 'wp_print_footer_scripts' ): void {
		add_action( $footer_hook, [ self::class, 'localize_validation' ], 1, 0 );
		self::$validation_forms[ $form_id ] = (object) self::validation_options( $fields );
	}

	/**
	 * Share the conditional runtime and scoped metadata with frontend and staff editors.
	 *
	 * @param array  $manifest Public field/row metadata.
	 * @param string $key Unique form instance key.
	 * @param string $html Rendered controls used to order enhancement dependencies.
	 * @param string $footer_hook Current surface's script footer.
	 *
	 * @return void
	 */
	public static function enqueue_conditions( array $manifest, string $key, string $html, string $footer_hook = 'wp_print_footer_scripts' ): void {
		add_action( $footer_hook, [ self::class, 'localize_conditions' ], 1, 0 );
		self::$condition_forms[ $key ] = $manifest;
		$dependencies                  = [ 'logical-forms-frontend' ];
		$enhancements                  = [
			'data-input-mask="'             => 'logical-forms-input-mask',
			'data-temporal-enhanced="true"' => 'logical-forms-temporal-picker',
			'data-choice-enhanced="true"'   => 'logical-forms-choice-select',
		];

		foreach ( $enhancements as $attribute => $handle ) {
			if ( str_contains( $html, $attribute ) ) {
				$dependencies[] = $handle;
			}
		}

		$file = 'build/js/conditional-logic.min.js';
		wp_enqueue_script( 'logical-forms-conditions', LFORMS_URL . $file, $dependencies, LFORMS_VERSION . '-' . filemtime( LFORMS_PATH . $file ), true );
	}

	/**
	 * Render transport-independent feedback grouped by saved page boundaries.
	 *
	 * @param Form      $model Configured form.
	 * @param \WP_Error $error Validation or request failure.
	 * @param string    $edit_prefix Unique field prefix for an owner edit.
	 *
	 * @return string Escaped summary with links to applicable public controls.
	 */
	public function error_summary( Form $model, \WP_Error $error, string $edit_prefix = '' ): string {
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

				$target = '' === $edit_prefix ? $model->get_field_html_id( $id ) : $edit_prefix . '-' . $id;

				foreach ( $field->get_inputs() as $key => $input ) {
					if ( isset( $details['inputs'][ $key ] ) && ! empty( $input['enabled'] ) ) {
						$target .= '-' . $key;
						break;
					}
				}

				$label = $field->get_settings()['label'] ?? '';
				$text  = esc_html( ( '' !== $label ? $label . ': ' : '' ) . $details['message'] );

				if ( '' !== $edit_prefix && 1 === count( $pages ) ) {
					$items .= '<li><a href="#' . esc_attr( $target ) . '">' . $text . '</a></li>';
				} else {
					$items .= '<li><button type="submit" name="logical_forms[review_page]" value="' . esc_attr( (string) $page['number'] ) . '" data-error-field="' . esc_attr( (string) $id ) . '" data-error-target="' . esc_attr( $target ) . '" formnovalidate>' . $text . '</button></li>';
				}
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
	 * Render only the requested review with the same resolved values across transports.
	 *
	 * @param Form   $model Current public form.
	 * @param array  $page Destination page.
	 * @param array  $resolved Current visibility and normalized values.
	 * @param string $upload_owner Verified browser upload owner.
	 *
	 * @return string Escaped summary markup.
	 */
	public function review_html( Form $model, array $page, array $resolved, string $upload_owner ): string {
		$field = $model->get_field( $page['review_id'] ?? 0 );

		if ( ! $field instanceof Fields\ReviewStep ) {
			return '';
		}

		try {
			return $field->render_review( $model, $resolved, $upload_owner );
		} catch ( \Throwable $failure ) {
			return '<p>' . esc_html__( 'The answers could not be prepared for review.', 'logical-forms' ) . '</p>';
		}
	}

	/**
	 * Build the same visitor markup on both authorized rendering surfaces.
	 *
	 * @param Form  $model Loaded form snapshot.
	 * @param bool  $preview Whether this is private Preview.
	 * @param array $field_values Initial embed values keyed by configured parameter name.
	 * @param bool  $read_only Whether to render without submission controls.
	 * @param array $edit Owner edit state, or empty for a new submission.
	 *
	 * @return string|\WP_Error Complete component or failure, never partial output.
	 */
	private function markup( Form $model, bool $preview = false, array $field_values = [], bool $read_only = false, array $edit = [] ) {
		$owner_edit = (bool) $edit;
		$response   = $edit['response'] ?? ( $read_only ? [] : ( $this->responses[ $model->get_id() ] ?? [] ) );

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

		$label        = $owner_edit ? __( 'Save changes', 'logical-forms' ) : $settings['submit_label'];
		$id_prefix    = $owner_edit ? wp_unique_id( 'logical-forms-owner-edit-' ) : 'logical-forms-' . $model->get_id();
		$error        = $response['error'] ?? null;
		$data         = is_wp_error( $error ) && is_array( $error->get_error_data() ) ? $error->get_error_data() : [];
		$errors       = is_array( $data ) ? ( $data['fields'] ?? [] ) : [];
		$request      = null;
		$upload_owner = '';
		$pending      = false;

		if ( ! $read_only && ! $owner_edit ) {
			$request = isset( $response['request'] ) ? Browser::controls( $response['request'] ) : null;

			if (
				! is_array( $request )
				|| is_wp_error( Browser::verify( $request ) )
				|| (int) $request['form_id'] !== $form['id']
				|| (int) $request['version'] !== $form['version']
				|| ( '1' === ( $request['preview'] ?? '' ) ) !== $preview
			) {
				$method = sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? '' ) );
				// phpcs:ignore WordPress.Security.NonceVerification.Missing -- This public read issues a new private form without accepting answers or performing account effects.
				$opening = RequestFields::post_text( 'logical_forms_open' );
				$opened  = 'POST' === $method && $opening === (string) $form['id'];
				$pending = ! is_user_logged_in() && ! $preview && ! $opened && ! isset( $response['request'] );
				$request = $pending ? [
					'form_id' => (string) $form['id'],
					'version' => (string) $form['version'],
					'attempt' => '',
					'expires' => '',
					'token'   => '',
				] : Browser::issue( $form, $preview );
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

		$initial = ! $owner_edit && [] === $response;

		if ( $initial ) {
			$values = Prefill::resolve( $model, $field_values, $preview );

			if ( is_wp_error( $values ) ) {
				return $values;
			}

			foreach ( $fields as $id => $field ) {
				if ( ! $field instanceof Fields\RepeaterField ) {
					continue;
				}

				$children = $model->get_group_fields( $id );
				$row      = [];
				$count    = (int) $field->get_setting( 'initial_rows' );

				foreach ( $children as $child_id => $child ) {
					$row[ $child_id ] = $child->default_value();
				}

				for ( $index = 1; $index <= $count; ++$index ) {
					$values[ $id ]['rows'][] = [
						'id'     => (string) $index,
						'fields' => $row,
					];
				}
			}

			$response['values'] = $values;
		}

		$conditional = $owner_edit || $settings['submit_button_logic']['enabled'];
		$pages       = $model->get_pages();
		$pagination  = Pages::settings( $settings['pagination'] ?? [] );

		if ( is_wp_error( $pages ) || is_wp_error( $pagination ) ) {
			return is_wp_error( $pages ) ? $pages : $pagination;
		}

		$paged = count( $pages ) > 1;

		if ( $owner_edit ) {
			$state = [
				'eligible' => Navigation::eligible_pages( $pages, $fields, $edit['resolved']['visibility'], true ),
				'resolved' => $edit['resolved'],
			];
		} else {
			$state = $paged || isset( $pages[0]['review_id'] ) ? Navigation::state( $model, $response['values'] ?? [], $initial ) : [ 'eligible' => [ 1 ] ];
		}

		if ( is_wp_error( $state ) ) {
			return $state;
		}

		$plan = apply_filters( 'logical_forms_calculation_plan', [], $form['definition']['fields'], $form['definition']['layout'] );

		if ( is_wp_error( $plan ) ) {
			return $plan;
		}

		if ( $plan ) {
			$resolved = $owner_edit ? $edit['resolved'] : ( $state['resolved'] ?? Conditions::resolve( $fields, $response['values'] ?? [], $form ) );

			if ( is_wp_error( $resolved ) ) {
				return $resolved;
			}

			foreach ( apply_filters( 'logical_forms_evaluate_calculations', [], $plan, $resolved, $fields, $form ) as $id => $value ) {
				$response['values'][ $id ] = is_wp_error( $value ) ? '' : $value;
			}
		}

		$current_page = (int) ( $response['page'] ?? $state['eligible'][0] );

		if ( $owner_edit ) {
			if ( ! in_array( $current_page, $state['eligible'], true ) ) {
				$current_page = $state['eligible'][0];
			}

			foreach ( $pages as $page ) {
				if ( in_array( $page['number'], $state['eligible'], true ) && array_intersect_key( $errors, array_fill_keys( $page['field_ids'], true ) ) ) {
					$current_page = $page['number'];
					break;
				}
			}
		}

		$last_page     = end( $state['eligible'] );
		$has_review    = $paged && (bool) array_column( $pages, 'review_id' );
		$review_return = $response['review_return'] ?? 0;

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
				'fields' => (object) Conditions::manifest( $fields, $model->get_layout(), $owner_edit ),
				'rows'   => [],
			];

			if ( ! $owner_edit && $settings['submit_button_logic']['enabled'] ) {
				$manifest['submit'] = Conditions::public_group( $settings['submit_button_logic'], $fields );
			}

			$rows = array_merge( $model->get_layout()['rows'], ...array_column( $model->get_layout()['groups'] ?? [], 'rows' ) );

			foreach ( $rows as $row ) {
				$manifest['rows'][] = $row['fields'];
			}

			$next_groups = [];

			foreach ( $pages as $page ) {
				if ( $paged && $page['next_button_logic']['enabled'] ) {
					$next_groups[ $page['id'] ] = Conditions::public_group( $page['next_button_logic'], $fields, $owner_edit );
				}
			}

			if ( $next_groups ) {
				$manifest['pages'] = (object) $next_groups;
			}

			$condition_attributes = ' data-conditions';

			if ( $owner_edit ) {
				$condition_attributes .= ' data-condition-key="' . esc_attr( $id_prefix ) . '" data-preserve-condition-values';
			}
		}

		$tag               = $read_only ? 'div' : 'form';
		$upload_attributes = '';

		foreach ( $fields as $upload_field ) {
			if ( $upload_field instanceof Fields\FileUpload && 'internal' !== $upload_field->get_visibility() && ! $read_only && ! $owner_edit ) {
				$upload_attributes = ' enctype="multipart/form-data" action="' . esc_url( add_query_arg( 'logical_forms_submit', $form['id'], remove_query_arg( 'lforms_receipt' ) ) ) . '"';

				self::enqueue_upload();

				break;
			}
		}

		$appearance_class = 'logical-forms logical-forms-form-' . $form['id'] . ' logical-forms-theme-' . $settings['appearance']['preset'];
		$identity         = $owner_edit ? $id_prefix : $model->get_html_id();

		if ( $owner_edit ) {
			$appearance_class .= ' lforms-owner-editor';
		}

		$html = '<' . $tag . ' id="' . esc_attr( $identity ) . '" class="' . esc_attr( trim( $appearance_class . ' ' . $settings['form_class'] ) ) . '" aria-labelledby="' . esc_attr( $id_prefix . '-title' ) . '"' . ( $description ? ' aria-describedby="' . esc_attr( $id_prefix . '-description' ) . '"' : '' ) . ' data-logical-form="' . esc_attr( (string) $form['id'] ) . '"';

		if ( $owner_edit ) {
			$enctype = empty( $edit['saved_uploads'] ) ? '' : ' enctype="multipart/form-data"';
			$html   .= ' method="post"' . $enctype . ' novalidate data-entry-edit action="' . esc_url( $edit['url'] ) . '"';
		} elseif ( $read_only ) {
			$html .= ' role="form"';
		} else {
			$html .= ' method="post" novalidate data-processing-label="' . esc_attr( $settings['processing_label'] ) . '"';
		}

		$html .= ( $pending ? ' data-attempt-pending' : '' ) . $condition_attributes . $page_attributes . '>';

		if ( $upload_attributes ) {
			$html = str_replace( ' method="post"', ' method="post"' . $upload_attributes, $html );
		}

		$html .= '<h2 class="logical-forms-title' . ( $settings['show_title'] ? '' : ' logical-forms-title--hidden' ) . '" id="' . esc_attr( $id_prefix . '-title' ) . '">' . esc_html( $form['title'] ) . '</h2>';

		if ( $owner_edit ) {
			$html .= '<p>' . esc_html__( 'Edit your submission', 'logical-forms' ) . '</p>';
		}

		if ( $preview && $model->has_unavailable_fields() ) {
			$html .= '<p class="logical-forms-notice" role="status">' . esc_html__( 'Unavailable fields are omitted from this preview. Reactivate the plugins that provide them to see the complete form.', 'logical-forms' ) . '</p>';
		}

		if ( $preview && ! $read_only ) {
			$html .= '<p class="logical-forms-availability">' . esc_html__( 'Submitting this preview creates a real entry and runs the form’s configured actions, including email notifications.', 'logical-forms' ) . '</p>';
		}

		if ( $description ) {
			$html .= '<p class="logical-forms-description" id="' . esc_attr( $id_prefix . '-description' ) . '">' . esc_html( $settings['description'] ) . '</p>';
		}

		$html .= '<div data-submission-feedback>' . ( is_wp_error( $error ) ? $this->error_summary( $model, $error, $owner_edit ? $id_prefix : '' ) : '' ) . '</div>';

		if ( $owner_edit ) {
			if ( ! empty( $edit['saved'] ) ) {
				$html .= '<p class="logical-forms-notice" role="status">' . esc_html__( 'Changes saved.', 'logical-forms' ) . '</p>';
			}

			foreach ( $edit['hidden'] as $name => $value ) {
				$html .= '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( (string) $value ) . '">';
			}
		} elseif ( ! $read_only ) {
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
		}

		if ( ! $read_only ) {
			$html .= '<input type="hidden" name="logical_forms[page]" value="' . esc_attr( (string) $current_page ) . '">';

			if ( $has_review ) {
				$html .= '<input type="hidden" name="logical_forms[review_return]" value="' . esc_attr( (string) $review_return ) . '">';
			}
		}

		$context = [
			'id_prefix'             => $id_prefix,
			'surface'               => 'frontend',
			'initial'               => $initial,
			'preview'               => $preview,
			'read_only'             => $read_only,
			'form'                  => $form,
			'upload_owner'          => $upload_owner,
			'calculations'          => $plan,
			'row_conditions'        => $resolved['rows'] ?? $state['resolved']['rows'] ?? [],
			'inactive_calculations' => $owner_edit || has_filter( 'logical_forms_calculation_plan' ) ? [] : array_filter( $form['definition']['fields'], [ Fields\Number::class, 'has_saved_formula' ] ),
		];

		if ( $owner_edit ) {
			$context['owner_entry_edit'] = true;
		}

		if ( $paged ) {
			$html .= $this->progress( $pages, $pagination, $form, $current_page, $state['eligible'], array_keys( $errors ) );
		}

		foreach ( $pages as $page ) {
			$page_context = array_replace( $context, [ 'page_id' => $page['id'] ] );

			if ( isset( $page['review_id'] ) && $page['number'] === $current_page && ! $read_only && isset( $state['resolved'] ) ) {
				$page_context['review_html'] = $this->review_html( $model, $page, $state['resolved'], $upload_owner );
			}

			$content = self::render_rows( $model, $page['rows'], $response, $errors, $page_context, $edit );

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

				if ( Pages::is_empty_final_page( $page, $pages ) && ( ! empty( $state['resolved']['visibility'][ $page['id'] ] ) || $fields[ $page['id'] ]->get_conditional_logic()['enabled'] ) ) {
					$attributes['data-page-submit-only'] = 'true';
				}

				$wrapper = '';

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
				$content .= '<div data-page-navigation class="logical-forms-page-navigation logical-forms-navigation-' . esc_attr( $pagination['button_alignment'] ) . '"><button type="submit" name="logical_forms[intent]" value="previous" formnovalidate data-page-previous' . ( $current_page === $state['eligible'][0] ? ' hidden' : '' ) . '>' . esc_html( $page['previous_label'] ) . '</button><button type="submit" name="logical_forms[intent]" value="next" data-page-next' . ( $page['number'] === $last_page ? ' hidden' : '' ) . '>' . esc_html( $page['next_label'] ) . '</button>';

				if ( $has_review && ! $read_only ) {
					$content .= '<button type="submit" name="logical_forms[intent]" value="return_review" data-review-return' . ( $review_return > $page['number'] ? '' : ' hidden' ) . '>' . esc_html__( 'Return to review', 'logical-forms' ) . '</button>';
				}

				$content .= '</div>';

				$content = apply_filters( 'logical_forms_page_html', $content . '</section>', $page, $form, $page_context );
			}

			$html .= $content;
		}

		$actions_class = 'logical-forms-actions logical-forms-button-' . $settings['button_alignment'] . ' logical-forms-button-span-' . $settings['button_span'];

		if ( $read_only ) {
			$html .= '<div class="' . esc_attr( $actions_class ) . '"><button class="' . esc_attr( $settings['button_class'] ) . '" type="button" disabled>' . esc_html( $label ) . '</button><p class="logical-forms-availability">' . esc_html__( 'Preview only. Submissions are disabled.', 'logical-forms' ) . '</p></div></div>';
		} elseif ( $owner_edit ) {
			$html .= '<input type="hidden" name="logical_forms[complete]" value="1"><div class="' . esc_attr( $actions_class ) . '"' . ( $current_page !== $last_page ? ' hidden' : '' ) . '>';

			if ( ! empty( $edit['save_notice'] ) ) {
				$html .= '<p class="logical-forms-entry-edit-notice">' . esc_html( $edit['save_notice'] ) . '</p>';
			}

			$html .= '<button type="submit" name="logical_forms[intent]" value="submit" class="' . esc_attr( $settings['button_class'] ) . '">' . esc_html( $label ) . '</button></div><p class="logical-forms-entry-edit-cancel"><a href="' . esc_url( $edit['cancel'] ) . '">' . esc_html__( 'Cancel', 'logical-forms' ) . '</a></p></form>';
		} else {
			// Last control detects PHP input truncation before any field values are saved.
			$html .= '<input type="hidden" name="logical_forms[complete]" value="' . esc_attr( $request['token'] ) . '"><div class="' . esc_attr( $actions_class ) . '"' . ( $current_page !== $last_page ? ' hidden' : '' ) . '><button type="submit" name="logical_forms[intent]" value="submit" class="' . esc_attr( $settings['button_class'] ) . '">' . esc_html( $label ) . '</button></div></form>';
		}

		try {
			$html = apply_filters( 'logical_forms_form_markup', $html, $form, [ 'preview' => $preview ] + array_intersect_key( $context, [ 'owner_entry_edit' => true ] ) );
		} catch ( \Throwable $failure ) {
			return new \WP_Error( 'logical_forms_render_failed', __( 'The form markup could not be prepared.', 'logical-forms' ) );
		}

		if ( is_wp_error( $html ) ) {
			return $html;
		}

		if ( ! is_string( $html ) ) {
			return new \WP_Error( 'logical_forms_render_failed', __( 'The form markup filter must return HTML or an error.', 'logical-forms' ) );
		}

		if ( ( $response['secrets'] ?? null ) instanceof Secrets ) {
			$html = $response['secrets']->populate_markup( $html );
		}

		if ( $pending ) {
			$html  = self::enqueue_nojs_styles() . $html;
			$html .= '<noscript><form method="post" class="logical-forms"><p>' . esc_html__( 'Open the form to continue without JavaScript.', 'logical-forms' ) . '</p><button type="submit" name="logical_forms_open" value="' . esc_attr( (string) $form['id'] ) . '">' . esc_html__( 'Open form', 'logical-forms' ) . '</button></form></noscript>';
		}

		$assets = $owner_edit ? [
			'owner_entry_edit' => true,
			'condition_key'    => $id_prefix,
		] : [];
		return $this->enqueue_form_assets( $form, $fields, $settings['appearance'], $html, $manifest, $preview, $assets );
	}

	/**
	 * Queue the shared upload enhancement for a form that accepts files.
	 *
	 * @return void
	 */
	private static function enqueue_upload(): void {
		wp_enqueue_script( 'logical-forms-upload', LFORMS_URL . 'build/js/file-upload.min.js', [ 'logical-forms-frontend' ], LFORMS_VERSION . '-' . filemtime( LFORMS_PATH . 'build/js/file-upload.min.js' ), true );

		if ( self::$upload_assets ) {
			return;
		}

		self::$upload_assets = true;
		wp_localize_script(
			'logical-forms-upload',
			'logicalFormsUploads',
			[
				'url'     => Routes::url( 'forms/' ),
				'nonce'   => is_user_logged_in() ? wp_create_nonce( 'wp_rest' ) : '',
				'remove'  => __( 'Remove', 'logical-forms' ),
				'replace' => __( 'Replace file', 'logical-forms' ),
				'retry'   => __( 'Retry', 'logical-forms' ),
				'failed'  => __( 'Upload failed. Please try again.', 'logical-forms' ),
				'full'    => __( 'File limit reached. Remove a file to add another.', 'logical-forms' ),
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
	 * @param array      $context Extra asset flags for the current render.
	 *
	 * @return string Form markup with any late appearance styles.
	 */
	private function enqueue_form_assets( array $form, array $fields, array $appearance, string $html, ?array $manifest, bool $preview, array $context = [] ): string {
		self::enqueue();
		self::enqueue_controls( $html );
		$html = Appearance::enqueue( $form['id'], $appearance ) . $html;

		if ( ! empty( $context['owner_entry_edit'] ) && str_contains( $html, 'data-upload-owner-url=' ) ) {
			self::enqueue_upload();
		}

		self::enqueue_control_settings( $form['id'], $fields );

		if ( null !== $manifest ) {
			self::enqueue_conditions( $manifest, (string) ( $context['condition_key'] ?? $form['id'] ), $html );
		}

		$surface   = $preview ? 'preview' : 'frontend';
		$asset_key = ! empty( $context['owner_entry_edit'] ) ? 'owner_entry_edit' : $surface;

		if ( ! isset( $this->enqueued_forms[ $asset_key ][ $form['id'] ] ) ) {
			$this->enqueued_forms[ $asset_key ][ $form['id'] ] = true;

			/**
			 * Enqueue add-on assets after the rendered form's assets are queued.
			 *
			 * @param array $form Public form configuration.
			 * @param array $context Rendering surface, saved-preview flag and any owner editor flags.
			 * @param array $fields Configured field providers keyed by field ID.
			 */
			do_action(
				'logical_forms_enqueue_form_assets',
				$form,
				[
					'surface' => $surface,
					'preview' => $preview,
				] + $context,
				$fields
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
	private static function validation_options( array $fields ): array {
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
	 * @param array $edit Owner edit visibility and rendering policy.
	 *
	 * @return string|\WP_Error Complete collection or field failure.
	 */
	private static function render_rows( Form $model, array $rows, array $response, array $errors, array $context, array $edit = [] ) {
		$html      = '';
		$dashboard = 'entry_edit' === ( $context['surface'] ?? '' );
		$editing   = $dashboard || ! empty( $context['owner_entry_edit'] );

		foreach ( $rows as $row ) {
			$spans = Grid::spans( $row );
			$first = true;

			foreach ( $row['fields'] as $id ) {
				if ( isset( $context['inactive_calculations'][ $id ] ) ) {
					continue;
				}

				$field = $model->get_field( $id );

				if ( is_wp_error( $field ) ) {
					return $field;
				}

				if ( $editing && $field->is_sensitive() ) {
					continue;
				}

				$visibility    = $field->get_visibility();
				$hidden_number = 'number' === $field->get_type() && 'hidden' === $visibility;

				if ( $edit && ( ( 'visible' !== $visibility && ! $hidden_number ) || 'captcha' === $field->get_type() ) ) {
					continue;
				}

				$row_visible = $context['row_visibility'][ $id ] ?? true;
				$active      = $row_visible && ( ! $edit || ! empty( $edit['resolved']['visibility'][ $id ] ) );
				$visible     = 'visible' === $visibility && $active;
				$classes     = 'logical-forms-span-' . $spans[ $id ];

				if ( $first && $visible ) {
					$classes .= ' logical-forms-row-start';
					$first    = false;
				}

				$attributes = [
					'initial_value_resolved' => $editing || ( ! empty( $context['initial'] ) && array_key_exists( $id, $response['values'] ?? [] ) ),
					'calculation_program'    => $context['calculations'][ $id ]['program'] ?? null,
					'field_id'               => $id,
					'group_id'               => $model->get_field_parent( $id ),
					'error'                  => $errors[ $id ]['message'] ?? '',
					'error_code'             => $errors[ $id ]['code'] ?? '',
					'input_errors'           => $errors[ $id ]['inputs'] ?? [],
					'confirmation'           => $response['confirmations'][ $id ] ?? '',
					'wrapper_attributes'     => [ 'class' => $classes ],
				];

				if ( $edit || isset( $context['row_visibility'] ) ) {
					$attributes['wrapper_attributes']['class']      .= $active ? '' : ' logical-forms-condition-hidden';
					$attributes['wrapper_attributes']['aria-hidden'] = $visible ? 'false' : 'true';
				}

				$field_context = array_replace( $context, $attributes );
				$value         = $response['values'][ $id ] ?? ( $editing ? $field->empty_value() : '' );

				if ( isset( $edit['saved_uploads'][ $id ] ) ) {
					$field_context['owner_saved_uploads'] = $edit['saved_uploads'][ $id ];
					$field_context['owner_upload_url']    = $edit['upload_urls'][ $id ] ?? '';
				}

				if ( isset( $context['repeater_name'] ) ) {
					$field_context['input_name'] = $context['repeater_name'] . '[' . $id . ']';
				}

				if ( $edit && ! isset( $edit['editable'][ $id ] ) && ( $field instanceof Fields\RepeaterField || ( ! $field->supports_children() && ! $field->is_display_only() ) ) ) {
					if ( $field instanceof Fields\RepeaterField && $context['calculations'] ) {
						$field_context['calculation_rows'] = self::render_calculation_rows( $model, $field, $value, $context );
					}

					$output = call_user_func( $edit['read_only'], $field, $value, $field_context );
				} elseif ( $field->supports_children() ) {
					$children = $field instanceof Fields\RepeaterField
						? self::render_repeater( $model, $field, $response, $errors, $context )
						: self::render_rows( $model, $model->get_layout()['groups'][ $id ]['rows'], $response, $errors, $context, $edit );

					if ( $edit && '' === $children ) {
						continue;
					}

					$output = is_wp_error( $children ) ? $children : $field->render_group( $children, $field_context );
				} else {
					$output = $dashboard
						? $field->render_edit_input( $value, $field_context )
						: $field->render( $value, $field_context );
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
	 * Render a saved Repeater with the shared row controls in the entry editor.
	 *
	 * @param Form                 $model Form snapshot.
	 * @param Fields\RepeaterField $field Configured repeater.
	 * @param array                $value Saved collection or submitted draft.
	 * @param array                $error Validation errors for this collection.
	 * @param array                $context Entry editor rendering context.
	 *
	 * @return string|\WP_Error Field markup or render failure.
	 */
	public static function render_entry_repeater( Form $model, Fields\RepeaterField $field, array $value, array $error, array $context ) {
		$id       = $field->get_id();
		$children = self::render_repeater( $model, $field, [ 'values' => [ $id => $value ] ], [ $id => $error ], $context );

		return is_wp_error( $children ) ? $children : $field->render_group( $children, $context );
	}

	/**
	 * Render real rows and one inert PHP template using the ordinary child renderer.
	 *
	 * @param Form                 $model Form snapshot.
	 * @param Fields\RepeaterField $field Configured repeater.
	 * @param array                $response Current or recovered submission state.
	 * @param array                $errors Field validation errors.
	 * @param array                $context Render context.
	 *
	 * @return string|\WP_Error Complete repeating-row body.
	 */
	private static function render_repeater( Form $model, Fields\RepeaterField $field, array $response, array $errors, array $context ) {
		$id                = $field->get_id();
		$layout            = $model->get_layout()['groups'][ $id ]['rows'];
		$value             = $field->normalize_value( $response['values'][ $id ] ?? $field->empty_value() );
		$rows              = is_wp_error( $value ) ? [] : $value['rows'];
		$rows              = is_array( $rows ) ? array_slice( $rows, 0, 100 ) : [];
		$entry_edit        = 'entry_edit' === ( $context['surface'] ?? '' );
		$owner_edit        = ! empty( $context['owner_entry_edit'] );
		$html              = '<div data-repeater-rows data-calculation-columns="' . esc_attr( wp_json_encode( array_keys( self::calculation_columns( $model, $id ) ) ) ) . '">';
		$button_attributes = ! empty( $context['read_only'] ) ? ' disabled' : ' hidden';

		if ( $entry_edit ) {
			$button_attributes .= ' class="button logical-forms-button"';
		}

		$rows[] = [
			'id'     => 'rowtemplate',
			'fields' => [],
		];

		foreach ( $rows as $row ) {
			$row_id   = $row['id'] ?? '';
			$template = 'rowtemplate' === $row_id;

			if ( ! $template && ( ! is_string( $row_id ) || ! preg_match( '/^[1-9][0-9]{0,8}$/D', $row_id ) ) ) {
				continue;
			}

			$row_attributes                = [
				'repeater_id'   => $id,
				'row_id'        => $row_id,
				'row_path'      => $id . '/' . $row_id,
				'repeater_name' => 'logical_forms[fields][' . $id . '][' . $row_id . ']',
			];
			$row_context                   = array_replace( $context, $row_attributes );
			$row_context['row_visibility'] = $context['row_conditions'][ $id ][ $row_id ]['visibility'] ?? [];

			if ( $template && ! $entry_edit && ! $owner_edit ) {
				$row_context['initial'] = true;
			}

			$row_errors = $errors[ $id ]['rows'][ $row_id ] ?? [];
			$children   = self::render_rows( $model, $layout, [ 'values' => $row['fields'] ?? [] ], $row_errors, $row_context );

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

		if ( $entry_edit || $owner_edit ) {
			$html .= '<div class="logical-forms-repeater-actions" data-repeater-empty hidden><button type="button" class="button logical-forms-button" data-repeater-add>' . esc_html( $field->get_setting( 'add_label' ) ) . '</button></div>';
		}

		return $html . '<span class="screen-reader-text" data-repeater-status aria-live="polite"></span>';
	}

	/**
	 * Identify public numeric children for browser calculation operands.
	 *
	 * @param Form $model Form snapshot.
	 * @param int  $id Repeater identity.
	 *
	 * @return array Public Number providers keyed by identity, including Hidden.
	 */
	private static function calculation_columns( Form $model, int $id ): array {
		$columns = [];

		foreach ( $model->get_group_fields( $id ) as $child_id => $child ) {
			if ( $child instanceof Fields\Number && 'number' === $child->get_type() && 'internal' !== $child->get_visibility() ) {
				$columns[ $child_id ] = $child;
			}
		}

		return $columns;
	}

	/**
	 * Supply unnamed numeric operands when an owner's collection is not editable.
	 *
	 * Keep the existing read-only display while allowing dependent totals to react
	 * to ordinary form inputs. File data and nonpublic children are never emitted.
	 *
	 * @param Form                 $model Form snapshot.
	 * @param Fields\RepeaterField $field Read-only collection.
	 * @param mixed                $value Saved row values.
	 * @param array                $context Public rendering context.
	 *
	 * @return string Inert numeric controls without successful submission names.
	 */
	private static function render_calculation_rows( Form $model, Fields\RepeaterField $field, $value, array $context ): string {
		$columns = self::calculation_columns( $model, $field->get_id() );
		$rows    = $field->normalize_value( $value );
		$html    = '<div hidden data-calculation-columns="' . esc_attr( wp_json_encode( array_keys( $columns ) ) ) . '">';

		foreach ( is_wp_error( $rows ) ? [] : $rows['rows'] as $row ) {
			$html .= '<div data-repeater-row="' . esc_attr( $row['id'] ) . '">';

			foreach ( $model->get_group_fields( $field->get_id() ) as $id => $child ) {
				if ( isset( $columns[ $id ] ) || 'visible' !== $child->get_visibility() || ! $child->get_condition_inputs() || ! $child->accepts_value( $row['fields'][ $id ] ?? null ) ) {
					continue;
				}

				$fixed = $child->get_condition_value( $row['fields'][ $id ] );
				$html .= '<div class="logical-forms-field" data-field-id="' . esc_attr( (string) $id ) . '" data-condition-fixed-value="' . esc_attr( wp_json_encode( $fixed ) ) . '"></div>';
			}

			foreach ( $columns as $id => $child ) {
				$context['field_id']               = $id;
				$context['row_id']                 = $row['id'];
				$context['repeater_id']            = $field->get_id();
				$context['initial_value_resolved'] = true;
				$context['calculation_read_only']  = true;
				$context['calculation_program']    = $context['calculations'][ $id ]['program'] ?? null;
				$html                             .= $child->render( $row['fields'][ $id ] ?? '', $context );
			}

			$html .= '</div>';
		}

		return $html . '</div>';
	}
}
