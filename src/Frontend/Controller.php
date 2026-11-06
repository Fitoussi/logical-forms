<?php
/**
 * WordPress shortcode and private saved-form preview adapters.
 *
 * @package LogicalForms\Frontend
 */

namespace LogicalForms\Frontend;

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
	 * Receive the same initialized rendering service used by the PHP API.
	 *
	 * @param Renderer         $renderer Form markup service.
	 * @param Submissions|null $submissions Verified visitor workflow.
	 */
	public function __construct( Renderer $renderer, private ?Submissions $submissions = null ) {
		$this->renderer = $renderer;
	}

	/**
	 * Register public rendering/submission and protected read-only preview.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action(
			'template_redirect',
			[
				$this,
				'public_request',
			],
			1
		);
		add_shortcode(
			'logical_forms',
			[
				$this,
				'shortcode',
			]
		);
		add_action(
			'template_redirect',
			[
				$this,
				'preview',
			],
			0
		);
		add_action(
			'wp_enqueue_scripts',
			[
				$this,
				'content_assets',
			]
		);
	}

	/**
	 * Prepare no-cache form pages, handle native POSTs, and display receipts.
	 *
	 * @return void
	 */
	public function public_request(): void {
		global $post;
		// phpcs:disable WordPress.Security.NonceVerification -- Browser-bound signatures verified by the submission service.
		if ( isset( $_GET['lforms_preview'] ) ) {
			return;
		}

		$method  = sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? 'GET' ) );
		$posted  = isset( $_POST['logical_forms'] ) || ( 'POST' === $method && isset( $_GET['logical_forms_submit'] ) );
		$receipt = isset( $_GET['lforms_receipt'] ) && is_string( $_GET['lforms_receipt'] ) ? sanitize_text_field( wp_unslash( $_GET['lforms_receipt'] ) ) : null;

		if ( ! $posted && null === $receipt && ! ( $post instanceof \WP_Post && has_shortcode( $post->post_content, 'logical_forms' ) ) ) {
			return;
		}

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

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Verify exact signed scalars in Browser, without changing their meaning.
		$request = is_array( $_POST['logical_forms'] ?? null ) ? wp_unslash( $_POST['logical_forms'] ) : [];
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Shared Field API normalizes and validates native field values; do not sanitize twice.
		$input         = isset( $_POST['logical_forms'] ) ? wp_unslash( $_POST['logical_forms'] ) : [];
		$readable      = is_array( $input ) && ( ! array_key_exists( 'fields', $input ) || is_array( $input['fields'] ) ) && ( ! array_key_exists( 'confirmations', $input ) || is_array( $input['confirmations'] ) );
		$field_values  = $readable ? ( $input['fields'] ?? [] ) : [];
		$confirmations = $readable ? ( $input['confirmations'] ?? [] ) : [];
		$id            = isset( $request['form_id'] ) && is_string( $request['form_id'] ) && ctype_digit( $request['form_id'] ) ? (int) $request['form_id'] : 0;
		$method        = sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? 'GET' ) );
		$multipart     = str_starts_with( strtolower( sanitize_text_field( wp_unslash( $_SERVER['CONTENT_TYPE'] ?? '' ) ) ), 'multipart/form-data' );
		$oversized     = ! $multipart && absint( wp_unslash( $_SERVER['CONTENT_LENGTH'] ?? '0' ) ) > 2097152;
		$id            = $id ? $id : absint( $_GET['logical_forms_submit'] ?? 0 );

		if ( $multipart && empty( $_POST ) && absint( wp_unslash( $_SERVER['CONTENT_LENGTH'] ?? '0' ) ) ) {
			$result = new \WP_Error( 'logical_forms_upload_size', __( 'The uploaded files exceed this server’s request limit. Choose smaller files and try again.', 'logical-forms' ), [ 'status' => 413 ] );
		} elseif ( 'POST' !== $method || $oversized || ! $readable ) {
			$result = new \WP_Error(
				'logical_forms_submission_arguments',
				__( 'The submission could not be read. Review the form and try again.', 'logical-forms' ),
				[
					'status' => 400,
				]
			);
		} else {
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

		if ( 'redirect' === ( $result['confirmation']['type'] ?? '' ) && \LogicalForms\Actions\Responses::url( $result['confirmation']['url'] ?? null ) ) {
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
		}
	}

	/**
	 * Build a private preview URL for the saved version, never the unsaved draft.
	 *
	 * @param int $id Saved form identity.
	 *
	 * @return string Nonced frontend URL.
	 */
	public static function preview_url( int $id ): string {
		return add_query_arg(
			[
				'lforms_preview' => $id,
				'_wpnonce'       => wp_create_nonce( 'lforms_preview_' . $id ),
			],
			home_url( '/' )
		);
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
	 * @return void
	 */
	public function preview(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nonce and capability verified below before any form read.
		if ( ! isset( $_GET['lforms_preview'] ) ) {
			return;
		}

		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow', true );
		header( 'Referrer-Policy: same-origin', true );
		$method = sanitize_text_field( wp_unslash( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? 'GET' ) ) ) );

		if ( ! current_user_can( 'manage_options' ) || 'GET' !== $method ) {
			wp_die(
				esc_html__( 'You cannot preview this form.', 'logical-forms' ),
				'',
				[ 'response' => 403 ]
			);
		}

		$requested = is_string( $_GET['lforms_preview'] ) ? sanitize_text_field( wp_unslash( $_GET['lforms_preview'] ) ) : '';
		$id        = ctype_digit( $requested ) ? (int) $requested : 0;
		$nonce     = isset( $_GET['_wpnonce'] ) && is_string( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : '';

		if ( $id < 1 || ! wp_verify_nonce( $nonce, 'lforms_preview_' . $id ) ) {
			wp_die(
				esc_html__( 'This preview link is invalid or expired. Open Preview again from the builder.', 'logical-forms' ),
				'',
				[ 'response' => 403 ]
			);
		}

		$html = $this->renderer->preview( $id );

		if ( is_wp_error( $html ) ) {
			wp_die(
				esc_html( $html->get_error_message() ),
				'',
				[ 'response' => (int) ( $html->get_error_data()['status'] ?? 422 ) ]
			);
		}

		Renderer::enqueue();
		show_admin_bar( false );
		status_header( 200 );
		?>
		<!doctype html>
		<html class="lforms-preview-document" <?php language_attributes(); ?>>
		<head><meta charset="<?php echo esc_attr( get_bloginfo( 'charset' ) ); ?>"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex,nofollow"><title><?php esc_html_e( 'Form preview — Logical Forms', 'logical-forms' ); ?></title><?php wp_head(); ?></head>
		<body class="lforms-preview-page">
		<?php wp_body_open(); ?>
		<header class="lforms-preview-header"><strong><?php esc_html_e( 'Logical Forms', 'logical-forms' ); ?></strong><span><?php esc_html_e( 'Preview · saved version', 'logical-forms' ); ?></span><a href="<?php echo esc_url( FormsScreen::editor_url( $id ) ); ?>"><?php esc_html_e( 'Edit form', 'logical-forms' ); ?></a></header>
		<main class="lforms-preview-canvas"><?php echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Renderer escapes saved values; registered providers own their markup. ?></main>
		<?php wp_footer(); ?>
		</body></html>
		<?php
		exit;
	}
}
