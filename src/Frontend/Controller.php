<?php
/**
 * WordPress shortcode and private saved-form preview adapters.
 *
 * @package LogicalForms\Frontend
 */

namespace LogicalForms\Frontend;

use LogicalForms\Actions\Responses;
use LogicalForms\Admin\Forms\Screen as FormsScreen;
use LogicalForms\Submissions;
use LogicalForms\Submissions\Browser;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Keep HTTP routing and page chrome outside the shared form/field renderer.
 */
final class Controller {

	/**
	 * One renderer for public shortcode and authorized preview.
	 *
	 * @var Renderer
	 */
	private Renderer $renderer;

	/**
	 * Verified visitor workflow.
	 *
	 * @var Submissions|null
	 */
	private ?Submissions $submissions;

	/**
	 * Receive the same initialized rendering service used by the PHP API.
	 *
	 * @param Renderer         $renderer Form markup service.
	 * @param Submissions|null $submissions Verified visitor workflow.
	 */
	public function __construct( Renderer $renderer, ?Submissions $submissions = null ) {
		$this->submissions = $submissions;
		$this->renderer    = $renderer;
	}

	/**
	 * Register public rendering/submission and protected saved-form Preview.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'template_redirect', [ $this, 'request' ], 0 );
		add_shortcode( 'logical_forms', [ $this, 'shortcode' ] );
		add_action( 'wp_enqueue_scripts', [ $this, 'content_assets' ] );
	}

	/**
	 * Route private Preview and handle native form requests.
	 *
	 * @return void
	 */
	public function request(): void {
		global $post;
		// phpcs:disable WordPress.Security.NonceVerification -- Browser-bound signatures verified by the submission service.
		$method = sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? 'GET' ) );

		if ( isset( $_GET['lforms_preview'] ) ) {
			$requested = is_string( $_GET['lforms_preview'] ) ? sanitize_text_field( wp_unslash( $_GET['lforms_preview'] ) ) : '';
			$this->preview( ctype_digit( $requested ) ? (int) $requested : 0, $method );
			return;
		}

		$posted = isset( $_POST['logical_forms'] ) || ( 'POST' === $method && isset( $_GET['logical_forms_submit'] ) );

		/**
		 * Let an extension take ownership of its native form POST.
		 *
		 * @param bool $handle Whether core should process this submission.
		 */
		$handle = ! $posted || apply_filters( 'logical_forms_handle_native_submission', true );

		if ( ! $handle ) {
			return;
		}

		if ( ! $posted && ! isset( $_GET['lforms_receipt'] ) && ! ( $post instanceof \WP_Post && has_shortcode( $post->post_content, 'logical_forms' ) ) ) {
			return;
		}

		$this->browser_request( $method, $posted );
		// phpcs:enable WordPress.Security.NonceVerification
	}

	/**
	 * Process native requests and confirmations for the current surface.
	 *
	 * @param string $method Verified HTTP request method.
	 * @param bool   $posted Whether to process a native form envelope.
	 * @param int    $preview_id Authorized Preview target, or zero for public forms.
	 *
	 * @return void
	 */
	private function browser_request( string $method, bool $posted, int $preview_id = 0 ): void {
		// phpcs:disable WordPress.Security.NonceVerification -- Browser-bound signatures verified by the submission service.
		$receipt = isset( $_GET['lforms_receipt'] ) && is_string( $_GET['lforms_receipt'] ) ? sanitize_text_field( wp_unslash( $_GET['lforms_receipt'] ) ) : null;

		Browser::start();

		if ( null !== $receipt ) {
			$safe   = is_string( $receipt ) && preg_match( '/^[a-f0-9]{32}$/D', $receipt );
			$result = $safe ? get_transient( Browser::receipt_key( $receipt ) ) : false;

			if ( is_array( $result ) && isset( $result['form_id'], $result['confirmation'] ) ) {
				$this->renderer->response( $result['form_id'], $result );
			}
		}

		if ( ! $posted || null === $this->submissions ) {
			return;
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Shared Field API normalizes and validates native field values; do not sanitize twice.
		$input         = isset( $_POST['logical_forms'] ) ? wp_unslash( $_POST['logical_forms'] ) : [];
		$request       = is_array( $input ) ? $input : [];
		$readable      = is_array( $input ) && ( ! array_key_exists( 'fields', $input ) || is_array( $input['fields'] ) ) && ( ! array_key_exists( 'confirmations', $input ) || is_array( $input['confirmations'] ) );
		$field_values  = $readable ? ( $input['fields'] ?? [] ) : [];
		$confirmations = $readable ? ( $input['confirmations'] ?? [] ) : [];
		$id            = isset( $request['form_id'] ) && is_string( $request['form_id'] ) && ctype_digit( $request['form_id'] ) ? (int) $request['form_id'] : 0;
		$multipart     = str_starts_with( strtolower( sanitize_text_field( wp_unslash( $_SERVER['CONTENT_TYPE'] ?? '' ) ) ), 'multipart/form-data' );
		$oversized     = ! $multipart && absint( wp_unslash( $_SERVER['CONTENT_LENGTH'] ?? '0' ) ) > 2097152;
		$fallback_id   = $preview_id > 0 ? $preview_id : absint( $_GET['logical_forms_submit'] ?? 0 );
		$id            = $id ? $id : $fallback_id;

		if ( $multipart && empty( $_POST ) && absint( wp_unslash( $_SERVER['CONTENT_LENGTH'] ?? '0' ) ) ) {
			$result = new \WP_Error( 'logical_forms_upload_size', __( 'The uploaded files exceed this server’s request limit. Choose smaller files and try again.', 'logical-forms' ), [ 'status' => 413 ] );
		} elseif ( 'POST' !== $method || $oversized || ! $readable ) {
			$result = new \WP_Error(
				'logical_forms_submission_arguments',
				__( 'The submission could not be read. Review the form and try again.', 'logical-forms' ),
				[ 'status' => 400 ]
			);
		} else {
			if ( $preview_id > 0 && $preview_id !== $id ) {
				wp_die( esc_html__( 'Invalid submission target.', 'logical-forms' ), '', [ 'response' => 403 ] );
			}

			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Native PHP file records are verified by Uploads before reading or moving them.
			$files    = is_array( $_FILES['logical_forms'] ?? null ) ? $_FILES['logical_forms'] : [];
			$feedback = $this->submissions->request( $input, $files );
			$result   = $feedback['error'] ?? $feedback;

			if ( empty( $feedback['accepted'] ) ) {
				$status = $feedback['status'] ?? ( is_wp_error( $result ) ? ( $result->get_error_data()['status'] ?? 422 ) : 200 );
				status_header( (int) $status );
				$this->renderer->response( $id, $feedback );
				return;
			}
		}

		if ( is_wp_error( $result ) ) {
			status_header( (int) ( $result->get_error_data()['status'] ?? 422 ) );
			$this->renderer->response(
				$id,
				[
					'error'         => $result,
					'values'        => $field_values,
					'confirmations' => $confirmations,
					'request'       => $request,
				]
			);
			return;
		}

		if ( 'redirect' === ( $result['confirmation']['type'] ?? '' ) && Responses::url( $result['confirmation']['url'] ?? null ) ) {
			// The validated saved/filter response explicitly authorizes this target only.
			// phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- Static administrator-configured HTTP(S) URL validated after provider/filter processing; no global host bypass.
			wp_redirect( $result['confirmation']['url'], 303, 'Logical Forms' );
			exit;
		}

		$result['form_id'] = $id;
		$receipt           = bin2hex( random_bytes( 16 ) );
		$stored            = set_transient( Browser::receipt_key( $receipt ), $result, 10 * MINUTE_IN_SECONDS );

		if ( ! $stored ) {
			// Acceptance is durable even if temporary receipt storage fails.
			$this->renderer->response( $id, $result );
			return;
		}

		$url = wp_validate_redirect( remove_query_arg( 'lforms_receipt', esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ?? '/' ) ) ), home_url( '/' ) );
		wp_safe_redirect( add_query_arg( 'lforms_receipt', $receipt, $url ), 303 );
		exit;
		// phpcs:enable WordPress.Security.NonceVerification
	}

	/**
	 * Enqueue early for ordinary shortcode posts; dynamic calls also enqueue.
	 *
	 * @return void
	 */
	public function content_assets(): void {
		global $post;

		if ( $post instanceof \WP_Post && has_shortcode( $post->post_content, 'logical_forms' ) ) {
			Renderer::enqueue();
		} elseif ( defined( 'SHOW_CT_BUILDER' ) && defined( 'OXYGEN_IFRAME' ) ) {
			// Oxygen Classic renders shortcode elements after loading its canvas document.
			Renderer::enqueue_styles();
		}
	}

	/**
	 * Build a private preview URL for the saved version, never the unsaved draft.
	 *
	 * @param int  $id Saved form identity.
	 * @param bool $appearance Whether to open the read-only Appearance iframe.
	 *
	 * @return string Nonced frontend URL.
	 */
	public static function preview_url( int $id, bool $appearance = false ): string {
		$args = [
			'lforms_preview' => $id,
			'_wpnonce'       => wp_create_nonce( 'lforms_preview_' . $id ),
		];

		if ( $appearance ) {
			$args['lforms_appearance_preview'] = '1';
		}

		return add_query_arg( $args, home_url( '/' ) );
	}

	/**
	 * Render an active form or a generic notice without disclosing private errors.
	 *
	 * @param array|string $attributes Shortcode arguments.
	 *
	 * @return string Safe component markup.
	 */
	public function shortcode( $attributes ): string {
		$attributes = shortcode_atts(
			[
				'id'           => '0',
				'field_values' => '',
			],
			is_array( $attributes ) ? $attributes : [],
			'logical_forms'
		);
		$id         = $attributes['id'];

		if ( ! is_string( $id ) || ! ctype_digit( $id ) || (int) $id < 1 ) {
			return '';
		}

		$field_values = [];

		if ( is_string( $attributes['field_values'] ) ) {
			parse_str( html_entity_decode( $attributes['field_values'], ENT_QUOTES, 'UTF-8' ), $field_values );
		}

		$html = $this->renderer->render( (int) $id, $field_values );

		if ( is_wp_error( $html ) ) {
			Renderer::enqueue();
			return '<p class="logical-forms-notice" role="status">' . esc_html__( 'This form is currently unavailable.', 'logical-forms' ) . '</p>';
		}

		return $html;
	}

	/**
	 * Serve a no-cache preview only after capability, method and nonce checks.
	 *
	 * @param int    $id Requested form identity.
	 * @param string $method Current HTTP method.
	 *
	 * @return void
	 */
	private function preview( int $id, string $method ): void {
		Browser::no_cache();
		header( 'X-Robots-Tag: noindex, nofollow', true );
		header( 'Referrer-Policy: same-origin', true );
		$appearance = isset( $_GET['lforms_appearance_preview'] );
		$methods    = $appearance ? [ 'GET' ] : [ 'GET', 'POST' ];

		if ( ! current_user_can( 'manage_options' ) || ! in_array( $method, $methods, true ) ) {
			wp_die(
				esc_html__( 'You cannot preview this form.', 'logical-forms' ),
				'',
				[ 'response' => 403 ]
			);
		}

		$nonce = isset( $_GET['_wpnonce'] ) && is_string( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : '';

		if ( $id < 1 || ! wp_verify_nonce( $nonce, 'lforms_preview_' . $id ) ) {
			wp_die(
				esc_html__( 'This preview link is invalid or expired. Open Preview again from the builder.', 'logical-forms' ),
				'',
				[ 'response' => 403 ]
			);
		}

		status_header( 200 );

		if ( ! $appearance ) {
			$this->browser_request( $method, 'POST' === $method, $id );
		}

		$html = $this->renderer->preview( $id, $appearance );

		if ( is_wp_error( $html ) ) {
			wp_die(
				esc_html( $html->get_error_message() ),
				'',
				[ 'response' => (int) ( $html->get_error_data()['status'] ?? 422 ) ]
			);
		}

		show_admin_bar( false );
		?>
		<!doctype html>
		<html class="logical-forms-preview-document" <?php language_attributes(); ?>>
		<head><meta charset="<?php echo esc_attr( get_bloginfo( 'charset' ) ); ?>"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex,nofollow"><title><?php esc_html_e( 'Form preview — Logical Forms', 'logical-forms' ); ?></title><?php wp_head(); ?></head>
		<body class="logical-forms-preview-page">
		<?php wp_body_open(); ?>
		<header class="logical-forms-preview-header">
			<div class="logical-forms-preview-header-inner">
				<strong><?php esc_html_e( 'Logical Forms', 'logical-forms' ); ?></strong>
				<span><?php esc_html_e( 'Preview · saved version', 'logical-forms' ); ?></span>
				<a href="<?php echo esc_url( FormsScreen::editor_url( $id ) ); ?>"><?php esc_html_e( 'Edit form', 'logical-forms' ); ?></a>
			</div>
		</header>
		<main class="logical-forms-preview-canvas"><?php echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Renderer escapes saved values; registered providers own their markup. ?></main>
		<?php wp_footer(); ?>
		</body></html>
		<?php
		exit;
	}
}
