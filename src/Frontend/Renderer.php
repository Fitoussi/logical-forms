<?php
/**
 * One saved-form HTML renderer shared by shortcodes, PHP and private preview.
 *
 * @package LogicalForms\Frontend
 */

namespace LogicalForms\Frontend;

use LogicalForms\Fields\Processor;
use LogicalForms\Forms;
use LogicalForms\Forms\Settings;
use LogicalForms\Forms\Grid;
use LogicalForms\Submissions\Browser;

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
	 * Existing field rendering and settings validation.
	 *
	 * @var Processor
	 */
	private Processor $fields;

	/**
	 * Receive existing services instead of creating another provider registry.
	 *
	 * @param Forms     $forms Form read service.
	 * @param Processor $fields Registered field lifecycle.
	 */
	public function __construct( Forms $forms, Processor $fields ) {
		$this->forms  = $forms;
		$this->fields = $fields;
	}

	/**
	 * Render only an active saved form without exposing administrative metadata.
	 *
	 * @param int $id Form identity.
	 *
	 * @return string|\WP_Error Scoped frontend markup or failure.
	 */
	public function render( int $id ) {
		if ( isset( $this->responses[ $id ]['confirmation'] ) ) {
			self::enqueue();
			$response = \LogicalForms\Actions\Responses::validate( $this->responses[ $id ]['confirmation'] );
			$response = is_wp_error( $response ) || 'message' !== $response['type'] ? \LogicalForms\Actions\Responses::fallback() : $response;
			$html     = 'html' === ( $response['format'] ?? 'text' ) ? wp_kses(
				$response['message'],
				\LogicalForms\Actions\Responses::tags(),
				wp_allowed_protocols()
			) : '<p>' . nl2br( esc_html( $response['message'] ) ) . '</p>';
			return '<div class="logical-forms logical-forms-confirmation" role="status">' . $html . '</div>';
		}

		$form = $this->forms->get_public( $id );
		return is_wp_error( $form ) ? $form : $this->markup( $form );
	}

	/**
	 * Render saved active/inactive forms only for an authorized administrator.
	 *
	 * @param int $id Form identity.
	 *
	 * @return string|\WP_Error Same frontend markup or protected read failure.
	 */
	public function preview( int $id ) {
		$form = $this->forms->get( $id );

		if ( is_wp_error( $form ) ) {
			return $form;
		}

		if ( 'trash' === $form['status'] ) {
			return new \WP_Error(
				'logical_forms_not_found',
				__( 'Form not found.', 'logical-forms' ),
				[
					'status' => 404,
				]
			);
		}

		// Field extensions receive the same bounded context on both surfaces.
		return $this->markup(
			[
				'id'         => $form['id'],
				'version'    => $form['version'],
				'title'      => $form['title'],
				'definition' => [
					'fields'   => $form['definition']['fields'],
					'layout'   => $form['definition']['layout'],
					'settings' => array_intersect_key( $form['definition']['settings'], Settings::defaults() ),
				],
			],
			true
		);
	}

	/**
	 * Enqueue frontend-only styles; WordPress deduplicates repeated instances.
	 *
	 * @return void
	 */
	public static function enqueue(): void {
		$file = 'build/css/frontend.min.css';
		wp_enqueue_style( 'logical-forms-frontend', LFORMS_URL . $file, [], LFORMS_VERSION . '-' . filemtime( LFORMS_PATH . $file ) );
		$file = 'build/js/frontend.min.js';
		wp_enqueue_script( 'logical-forms-frontend', LFORMS_URL . $file, [], LFORMS_VERSION . '-' . filemtime( LFORMS_PATH . $file ), true );
	}

	/**
	 * Build the same visitor markup on both authorized rendering surfaces.
	 *
	 * @param array $form Bounded saved form context.
	 * @param bool  $preview Keep private Preview read-only.
	 *
	 * @return string|\WP_Error Complete component or failure, never partial output.
	 */
	private function markup( array $form, bool $preview = false ) {
		$settings = Settings::prepare( $form['definition']['settings'] );

		if ( is_wp_error( $settings ) ) {
			return new \WP_Error(
				'logical_forms_render_settings',
				__( 'The form settings could not be rendered.', 'logical-forms' ),
				[
					'status' => 422,
				]
			);
		}

		$label    = $settings['submit_label'];
		$instance = wp_unique_id( 'lforms-form-' );
		$response = $preview ? [] : ( $this->responses[ $form['id'] ] ?? [] );
		$error    = $response['error'] ?? null;
		$data     = is_wp_error( $error ) && is_array( $error->get_error_data() ) ? $error->get_error_data() : [];
		$errors   = is_array( $data ) ? ( $data['fields'] ?? [] ) : [];
		$request  = null;

		if ( ! $preview ) {
			$request = $response['request'] ?? null;

			if ( ! is_array( $request ) || (int) $request['version'] !== $form['version'] || is_wp_error( Browser::verify( $request ) ) ) {
				$request = Browser::issue( $form );
			}

			if ( is_wp_error( $request ) ) {
				return $request;
			}
		}

		$description = $settings['show_description'] && '' !== $settings['description'];
		$tag         = $preview ? 'div' : 'form';
		$html        = '<' . $tag . ' class="' . esc_attr( trim( 'logical-forms ' . $settings['form_class'] ) ) . '" aria-labelledby="' . esc_attr( $instance . '-title' ) . '"' . ( $description ? ' aria-describedby="' . esc_attr( $instance . '-description' ) . '"' : '' ) . ' data-logical-form="' . esc_attr( (string) $form['id'] ) . '"' . ( $preview ? ' role="form"' : ' method="post" novalidate data-processing-label="' . esc_attr( $settings['processing_label'] ) . '"' ) . '>';
		$html       .= '<h2 class="logical-forms-title' . ( $settings['show_title'] ? '' : ' logical-forms-title--hidden' ) . '" id="' . esc_attr( $instance . '-title' ) . '">' . esc_html( $form['title'] ) . '</h2>';

		if ( $description ) {
			$html .= '<p class="logical-forms-description" id="' . esc_attr( $instance . '-description' ) . '">' . esc_html( $settings['description'] ) . '</p>';
		}

		if ( is_wp_error( $error ) ) {
			$html .= '<div class="logical-forms-errors" role="alert" tabindex="-1"><p>' . esc_html( $error->get_error_message() ) . '</p><ul>';

			foreach ( $errors as $id => $field_error ) {
				$html .= '<li><a href="#' . esc_attr( $instance . '-' . $id ) . '">' . esc_html( ( $form['definition']['fields'][ $id ]['settings']['label'] ?? '' ) . ': ' . $field_error['message'] ) . '</a></li>';
			}

			foreach ( $data['messages'] ?? [] as $message ) {
				$html .= '<li>' . esc_html( $message ) . '</li>';
			}

			$html .= '</ul></div>';
		}

		if ( ! $preview ) {
			$allowed_names = [
				'complete',
				'website',
			];

			foreach ( $request as $name => $value ) {
				if ( in_array( $name, $allowed_names, true ) ) {
					continue;
				}

				$html .= '<input type="hidden" name="lforms[' . esc_attr( $name ) . ']" value="' . esc_attr( $value ) . '">';
			}

			$html .= '<div class="logical-forms-honeypot" aria-hidden="true"><label>Leave this field empty<input type="text" name="lforms[website]" value="" tabindex="-1" autocomplete="off"></label></div>';
		}

		foreach ( $form['definition']['layout']['rows'] as $row ) {
			$html .= '<div class="logical-forms-row logical-forms-columns-' . count( $row['fields'] ) . '">';
			$spans = Grid::spans( $row );

			foreach ( $row['fields'] as $key ) {
				$field = $this->fields->render(
					$key,
					$form['definition']['fields'][ $key ],
					$response['values'][ $key ] ?? '',
					[
						'id_prefix' => $instance,
						'surface'   => 'frontend',
						'error'     => $errors[ $key ]['message'] ?? '',
						'form'      => $form,
					]
				);

				if ( is_wp_error( $field ) ) {
					return $field;
				}

				$html .= '<div class="logical-forms-cell logical-forms-span-' . (int) $spans[ $key ] . '">' . $field . '</div>';
			}

			$html .= '</div>';
		}

		$actions_class = 'logical-forms-actions logical-forms-button-' . $settings['button_alignment'] . ' logical-forms-button-span-' . $settings['button_span'];

		if ( $preview ) {
			$html .= '<div class="' . esc_attr( $actions_class ) . '"><button class="' . esc_attr( $settings['button_class'] ) . '" type="button" disabled>' . esc_html( $label ) . '</button><p class="logical-forms-availability">' . esc_html__( 'Preview only. Submissions are disabled.', 'logical-forms' ) . '</p></div></div>';
		} else {
			// Last control detects PHP input truncation before any answers are saved.
			$html .= '<input type="hidden" name="lforms[complete]" value="' . esc_attr( $request['token'] ) . '"><div class="' . esc_attr( $actions_class ) . '"><button type="submit" class="' . esc_attr( $settings['button_class'] ) . '">' . esc_html( $label ) . '</button></div></form>';
		}

		self::enqueue();
		return $html;
	}
}
