<?php
/**
 * Open the native page editor with a saved form ready to embed.
 *
 * @package LogicalForms\Admin\Forms
 */

namespace LogicalForms\Admin\Forms;

use LogicalForms\Forms;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Keep page permissions and writes at the native WordPress boundaries.
 */
final class Embed {

	/**
	 * Shortcode to append to the main Classic Editor instance.
	 *
	 * @var string
	 */
	private string $classic_shortcode = '';

	/**
	 * Saved form service.
	 *
	 * @var Forms
	 */
	private Forms $forms;

	/**
	 * Receive the existing form service.
	 *
	 * @param Forms $forms Saved form service.
	 */
	public function __construct( Forms $forms ) {
		$this->forms = $forms;
	}

	/**
	 * Register the protected builder action and page-editor handoff.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'admin_post_lforms_embed', [ $this, 'submit' ] );
		add_action( 'admin_enqueue_scripts', [ $this, 'prepare_editor' ] );
	}

	/**
	 * Enqueue the builder's Embed dialog.
	 *
	 * @return void
	 */
	public static function enqueue(): void {
		$file = 'build/js/embed.min.js';
		wp_enqueue_script( 'logical-forms-embed', LFORMS_URL . $file, [ 'jquery', 'wp-api-fetch' ], (string) filemtime( LFORMS_PATH . $file ), true );
	}

	/**
	 * Render the chooser for a saved form.
	 *
	 * @param int $form_id Saved form ID.
	 * @return void
	 */
	public static function render( int $form_id ): void {
		$page_type  = get_post_type_object( 'page' );
		$can_edit   = current_user_can( $page_type->cap->edit_posts );
		$can_create = current_user_can( $page_type->cap->create_posts );
		$shortcode  = self::shortcode( $form_id );
		$nonce      = wp_create_nonce( 'lforms_embed_' . $form_id );
		require LFORMS_PATH . 'templates/admin/embed.php';
	}

	/**
	 * Build a shortcode using the saved numeric form ID.
	 *
	 * @param int $form_id Saved form ID.
	 * @return string Shortcode text.
	 */
	private static function shortcode( int $form_id ): string {
		return '[logical_forms id="' . $form_id . '"]';
	}

	/**
	 * Validate the builder POST and redirect to the target page editor.
	 *
	 * @return void
	 */
	public function submit(): void {
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Only compared to a fixed method.
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You cannot embed this form.', 'logical-forms' ), '', [ 'response' => 403 ] );
		}

		$form_id = isset( $_POST['form_id'] ) && is_string( $_POST['form_id'] ) ? absint( wp_unslash( $_POST['form_id'] ) ) : 0;
		$nonce   = isset( $_POST['lforms_embed_nonce'] ) && is_string( $_POST['lforms_embed_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['lforms_embed_nonce'] ) ) : '';

		if ( ! wp_verify_nonce( $nonce, 'lforms_embed_' . $form_id ) ) {
			wp_die( esc_html__( 'This embed request has expired. Open Embed again and retry.', 'logical-forms' ), '', [ 'response' => 403 ] );
		}

		$intent = isset( $_POST['intent'] ) && is_string( $_POST['intent'] ) ? sanitize_key( wp_unslash( $_POST['intent'] ) ) : '';
		$form   = $this->forms->get( $form_id );

		if ( is_wp_error( $form ) || 'trash' === $form['status'] ) {
			wp_die( esc_html__( 'This form is unavailable.', 'logical-forms' ), '', [ 'response' => 404 ] );
		}

		if ( 'new' === $intent ) {
			$title   = isset( $_POST['title'] ) && is_string( $_POST['title'] ) ? sanitize_text_field( wp_unslash( $_POST['title'] ) ) : '';
			$page_id = $this->create_page( $form_id, $title );
			$url     = is_wp_error( $page_id ) ? $page_id : get_edit_post_link( $page_id, 'raw' );
		} elseif ( 'existing' === $intent ) {
			$page_id = isset( $_POST['page_id'] ) && is_string( $_POST['page_id'] ) ? absint( wp_unslash( $_POST['page_id'] ) ) : 0;
			$url     = $this->existing_page_url( $form_id, $page_id );
		} else {
			$url = new \WP_Error( 'lforms_embed_intent', __( 'Choose how to embed your form.', 'logical-forms' ) );
		}

		if ( is_wp_error( $url ) || ! $url ) {
			$message = is_wp_error( $url ) ? $url->get_error_message() : __( 'The page editor could not be opened.', 'logical-forms' );
			wp_die(
				esc_html( $message ),
				'',
				[
					'response'  => 400,
					'back_link' => true,
				]
			);
		}

		wp_safe_redirect( $url, 303 );
		exit;
	}

	/**
	 * Create an editable page draft containing the form.
	 *
	 * @param int    $form_id Saved form ID.
	 * @param string $title Sanitized page title.
	 * @return int|\WP_Error New draft ID or a validation/write error.
	 */
	private function create_page( int $form_id, string $title ) {
		$page_type = get_post_type_object( 'page' );

		if ( ! current_user_can( $page_type->cap->create_posts ) ) {
			return new \WP_Error( 'lforms_embed_create', __( 'You cannot create pages.', 'logical-forms' ) );
		}

		if ( '' === $title ) {
			return new \WP_Error( 'lforms_embed_title', __( 'Enter a title for the new page.', 'logical-forms' ) );
		}

		$content = self::shortcode( $form_id );

		if ( use_block_editor_for_post_type( 'page' ) ) {
			$content = get_comment_delimited_block_content( 'core/shortcode', [], $content );
		}

		$page = [
			'post_type'    => 'page',
			'post_status'  => 'draft',
			'post_title'   => $title,
			'post_content' => $content,
		];

		return wp_insert_post( wp_slash( $page ), true );
	}

	/**
	 * Link to the editor with an insertion request scoped to this form and page.
	 *
	 * @param int $form_id Saved form ID.
	 * @param int $page_id Selected page ID.
	 * @return string|\WP_Error Native editor URL or permission error.
	 */
	private function existing_page_url( int $form_id, int $page_id ) {
		$page = $page_id ? get_post( $page_id ) : null;

		if ( ! $this->can_edit_page( $page ) ) {
			return new \WP_Error( 'lforms_embed_page', __( 'Choose a page you can edit.', 'logical-forms' ) );
		}

		$args = [
			'lforms_embed'       => $form_id,
			'lforms_embed_nonce' => wp_create_nonce( 'lforms_embed_page_' . $form_id . '_' . $page_id ),
		];

		return add_query_arg( $args, get_edit_post_link( $page_id, 'raw' ) );
	}

	/**
	 * Check the actual page and its current WordPress permissions.
	 *
	 * @param \WP_Post|null $page Target page.
	 * @return bool Whether the page can accept editor content.
	 */
	private function can_edit_page( ?\WP_Post $page ): bool {
		$excluded = [ 'trash', 'auto-draft' ];

		return $page && 'page' === $page->post_type && ! in_array( $page->post_status, $excluded, true )
			&& (int) get_option( 'page_for_posts' ) !== $page->ID && current_user_can( 'edit_post', $page->ID );
	}

	/**
	 * Stage the shortcode in the editor for a verified handoff.
	 *
	 * @param string $hook Current admin screen hook.
	 * @return void
	 */
	public function prepare_editor( string $hook ): void {
		global $post;

		if ( 'post.php' !== $hook || ! isset( $_GET['lforms_embed'], $_GET['lforms_embed_nonce'] ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$form_id = is_string( $_GET['lforms_embed'] ) ? absint( wp_unslash( $_GET['lforms_embed'] ) ) : 0;
		$nonce   = is_string( $_GET['lforms_embed_nonce'] ) ? sanitize_text_field( wp_unslash( $_GET['lforms_embed_nonce'] ) ) : '';

		if ( ! $this->can_edit_page( $post ) || ! wp_verify_nonce( $nonce, 'lforms_embed_page_' . $form_id . '_' . $post->ID ) ) {
			return;
		}

		$form = $this->forms->get( $form_id );

		if ( is_wp_error( $form ) || 'trash' === $form['status'] ) {
			return;
		}

		$shortcode = self::shortcode( $form_id );

		if ( ! get_current_screen()->is_block_editor() ) {
			if ( ! $this->has_form( $post->post_content, $form_id ) ) {
				$this->classic_shortcode = $shortcode;
				add_filter( 'wp_editor_settings', [ $this, 'target_classic_editor' ], 10, 2 );
			}

			return;
		}

		$file         = 'build/js/embed-editor.min.js';
		$dependencies = [ 'wp-blocks', 'wp-data', 'wp-dom-ready', 'wp-edit-post', 'wp-notices', 'shortcode' ];
		wp_enqueue_script( 'logical-forms-embed-editor', LFORMS_URL . $file, $dependencies, (string) filemtime( LFORMS_PATH . $file ), true );
		wp_localize_script(
			'logical-forms-embed-editor',
			'logicalFormsEmbed',
			[
				'pageId'    => $post->ID,
				'formId'    => $form_id,
				'shortcode' => $shortcode,
				'added'     => __( 'Form inserted. Save the page when you are ready.', 'logical-forms' ),
				'exists'    => __( 'This form is already on the page.', 'logical-forms' ),
				'blocked'   => __( 'This editor does not allow inserting a Shortcode block here. Use Copy shortcode to place the form manually.', 'logical-forms' ),
			]
		);
	}

	/**
	 * Target only the main Classic Editor, leaving other editors alone.
	 *
	 * @param array  $settings WordPress editor settings.
	 * @param string $editor_id Editor instance ID.
	 * @return array Unmodified editor settings.
	 */
	public function target_classic_editor( array $settings, string $editor_id ): array {
		if ( 'content' === $editor_id ) {
			remove_filter( 'wp_editor_settings', [ $this, 'target_classic_editor' ], 10 );
			add_filter( 'the_editor_content', [ $this, 'append_classic_shortcode' ], 9 );
		}

		return $settings;
	}

	/**
	 * Append to the editor buffer before WordPress formats its textarea.
	 *
	 * @param string $content Main editor content.
	 * @return string Content to show before saving.
	 */
	public function append_classic_shortcode( string $content ): string {
		remove_filter( 'the_editor_content', [ $this, 'append_classic_shortcode' ], 9 );
		return '' === $content ? $this->classic_shortcode : $content . "\n\n" . $this->classic_shortcode;
	}

	/**
	 * Recognize an existing shortcode for this form, including alternate quote styles.
	 *
	 * @param string $content Existing page content.
	 * @param int    $form_id Saved form ID.
	 * @return bool Whether the content already embeds the form.
	 */
	private function has_form( string $content, int $form_id ): bool {
		preg_match_all( '/' . get_shortcode_regex( [ 'logical_forms' ] ) . '/s', $content, $matches, PREG_SET_ORDER );

		foreach ( $matches as $match ) {
			$attributes = shortcode_parse_atts( $match[3] );
			$id         = $attributes['id'] ?? '';

			if ( ! ( '[' === $match[1] && ']' === $match[6] ) && ctype_digit( $id ) && $form_id === (int) $id ) {
				return true;
			}
		}

		return false;
	}
}
