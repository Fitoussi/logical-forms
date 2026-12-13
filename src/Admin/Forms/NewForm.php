<?php
/**
 * Native starter selection and explicit form creation.
 *
 * @package LogicalForms\Admin\Forms
 */

namespace LogicalForms\Admin\Forms;

use LogicalForms\Forms;
use LogicalForms\Forms\Templates;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Keep browsing read-only and create through the existing Forms service.
 */
final class NewForm {

	/**
	 * Authorized canonical form writer.
	 *
	 * @var Forms
	 */
	private Forms $forms;

	/**
	 * Receive the existing form service without loading saved forms.
	 *
	 * @param Forms $forms Canonical form operations.
	 */
	public function __construct( Forms $forms ) {
		$this->forms = $forms;
	}

	/**
	 * Link both creation entry points to the same screen.
	 *
	 * @return string Local admin URL.
	 */
	public static function url(): string {
		return admin_url( 'admin.php?page=logical-forms-new' );
	}

	/**
	 * Check the native request and create one independent configured form.
	 *
	 * @param array $input Unslashed POST controls.
	 * @param array $templates Current server-owned catalog.
	 *
	 * @return array|\WP_Error Saved form or native validation error.
	 */
	public function create( array $input, array $templates ) {
		if (
			! current_user_can( 'manage_options' )
			|| ! is_string( $input['lforms_create_nonce'] ?? null )
			|| ! wp_verify_nonce( sanitize_text_field( $input['lforms_create_nonce'] ), 'lforms_create_form' )
		) {
			return new \WP_Error( 'logical_forms_create_request', __( 'This form request could not be verified. Reload and try again.', 'logical-forms' ) );
		}

		if ( ! is_string( $input['template'] ?? null ) || ! isset( $templates[ $input['template'] ] ) || ! is_string( $input['title'] ?? null ) ) {
			return new \WP_Error( 'logical_forms_create_template', __( 'Choose an available starter and enter a valid form name.', 'logical-forms' ) );
		}

		$template = $templates[ $input['template'] ];
		$title    = sanitize_text_field( $input['title'] );
		return $this->forms->create(
			[
				'title'      => '' === trim( $title ) ? $template['name'] : $title,
				'definition' => $template['definition'],
			]
		);
	}

	/**
	 * Prepare a read-only chooser or retain the failed native POST draft.
	 *
	 * @return array Shared screen data.
	 */
	public function load(): array {
		$templates = Templates::all();
		$data      = [
			'templates' => $templates,
			'title'     => '',
			'selected'  => 'blank',
			'error'     => null,
		];

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Fixed native request method comparison; controls are validated below.
		if ( 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
			$keys = [
				'lforms_create_nonce',
				'template',
				'title',
			];
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- create() verifies capability and the native nonce before writing.
			$input  = wp_unslash( array_intersect_key( $_POST, array_flip( $keys ) ) );
			$result = $this->create( $input, $templates );

			if ( ! is_wp_error( $result ) ) {
				wp_safe_redirect( Screen::editor_url( $result['id'] ), 303 );
				exit;
			}

			$data['title']    = is_string( $input['title'] ?? null ) ? $input['title'] : '';
			$data['selected'] = is_string( $input['template'] ?? null ) ? $input['template'] : '';
			$data['error']    = $result;
		}

		add_filter( 'admin_body_class', [ $this, 'body_class' ] );
		wp_enqueue_style( 'logical-forms-forms', LFORMS_URL . 'build/css/forms.min.css', [], (string) filemtime( LFORMS_PATH . 'build/css/forms.min.css' ) );
		wp_enqueue_script( 'logical-forms-new-form', LFORMS_URL . 'build/js/new-form.min.js', [ 'jquery' ], (string) filemtime( LFORMS_PATH . 'build/js/new-form.min.js' ), true );
		return [ 'data' => $data ];
	}

	/**
	 * Scope the shared Forms surface and new chooser styling to this route.
	 *
	 * @param string $classes Existing admin classes.
	 *
	 * @return string Scoped classes.
	 */
	public function body_class( string $classes ): string {
		return $classes . ' logical-forms-management-screen logical-forms-new-form-screen';
	}

	/**
	 * Render PHP-owned cards and controls inside the compact product shell.
	 *
	 * @param array $view Shared screen data.
	 *
	 * @return void
	 */
	public function render( array $view ): void {
		$data = $view['data'];
		require LFORMS_PATH . 'templates/admin/new-form.php';
	}
}
