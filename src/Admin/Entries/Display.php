<?php
/**
 * Entry presentation and bounded extension context.
 *
 * @package LogicalForms\Admin\Entries
 */

namespace LogicalForms\Admin\Entries;

use LogicalForms\Fields\Registry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Keep display extensions independent of stored answers and authorization.
 */
final class Display {

	/**
	 * Available field providers.
	 *
	 * @var Registry
	 */
	private Registry $fields;

	/**
	 * Receive the existing field registry.
	 *
	 * @param Registry $fields Field providers.
	 */
	public function __construct( Registry $fields ) {
		$this->fields = $fields;
	}

	/**
	 * Apply global then owning-form filters with the same documented payload.
	 *
	 * @param string $hook Hook name.
	 * @param mixed  $value Initial value.
	 * @param int    $form_id Owning form, or zero for all forms.
	 * @param mixed  ...$args Documented contextual arguments.
	 *
	 * @return mixed Extension result, validated by its caller.
	 */
	public static function filter( string $hook, $value, int $form_id, ...$args ) {
		$value = apply_filters( $hook, $value, ...$args );
		return $form_id ? apply_filters( $hook . '_' . $form_id, $value, ...$args ) : $value;
	}

	/**
	 * Dispatch authorized integration slots globally then for the owning form.
	 *
	 * @param string $hook Hook name.
	 * @param int    $form_id Owning form, or zero.
	 * @param mixed  ...$args Documented contextual arguments.
	 *
	 * @return void
	 */
	public static function action( string $hook, int $form_id, ...$args ): void {
		do_action( $hook, ...$args );

		if ( $form_id ) {
			do_action( $hook . '_' . $form_id, ...$args );
		}
	}

	/**
	 * Restrict extension display fragments to passive text markup.
	 *
	 * @param mixed $html Candidate HTML.
	 *
	 * @return string Safe passive fragment.
	 */
	public static function html( $html ): string {
		return is_string( $html ) ? wp_kses(
			$html,
			[
				'a'      => [
					'href'  => true,
					'title' => true,
					'rel'   => true,
				],
				'br'     => [],
				'p'      => [],
				'span'   => [
					'class' => true,
				],
				'strong' => [],
				'em'     => [],
				'code'   => [],
				'ul'     => [],
				'ol'     => [],
				'li'     => [],
			]
		) : '';
	}

	/**
	 * Format current configuration without revalidating historical answers.
	 *
	 * @param mixed $value Saved answer.
	 * @param array $field Current field.
	 * @param array $entry Saved entry.
	 * @param array $form Current form.
	 * @param array $context Bounded surface information.
	 *
	 * @return string Safe display HTML.
	 */
	public function value( $value, array $field, array $entry, array $form, array $context ): string {
		$provider = $this->fields->get( $field['type'] ?? '' );
		$html     = esc_html( is_string( $value ) ? $value : '' );

		if ( $provider ) {
			try {
				$html = $provider->format_value( $value, $field, 'html' );
			} catch ( \Throwable $error ) {
				$html .= '<small>' . esc_html__( 'Field formatting is unavailable; showing the saved value.', 'logical-forms' ) . '</small>';
			}
		} else {
			$html .= '<small>' . esc_html__( 'Field provider unavailable; showing the saved value.', 'logical-forms' ) . '</small>';
		}

		$filtered = self::filter( 'logical_forms_entry_display_value', $html, $form['id'], $value, $field, $entry, $form, $context );
		return self::html( is_string( $filtered ) ? $filtered : $html );
	}

	/**
	 * Display stored UTC dates using the site's current timezone and formats.
	 *
	 * @param string $utc Saved timestamp.
	 *
	 * @return string Site-local date and time.
	 */
	public static function date( string $utc ): string {
		return get_date_from_gmt( $utc, get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) );
	}
}
