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
 * Keep display extensions independent of stored field values and authorization.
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
	 * Use the optional admin label without changing stored values or frontend text.
	 *
	 * @param array  $field Current configured field array.
	 * @param string $fallback Label used when no provider label is available.
	 *
	 * @return string Administrative display label.
	 */
	public function label( array $field, string $fallback = '' ): string {
		$label = $field['settings']['admin_label'] ?? '';

		if ( is_string( $label ) && '' !== trim( $label ) ) {
			return $label;
		}

		$label = $field['settings']['label'] ?? '';
		return '' !== trim( $label ) ? $label : $fallback;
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
				'a'          => [
					'href'  => true,
					'title' => true,
					'rel'   => true,
				],
				'br'         => [],
				'p'          => [],
				'span'       => [
					'class' => true,
				],
				'strong'     => [],
				'em'         => [],
				'b'          => [],
				'i'          => [],
				'u'          => [],
				's'          => [],
				'del'        => [],
				'blockquote' => [],
				'h2'         => [],
				'h3'         => [],
				'h4'         => [],
				'h5'         => [],
				'h6'         => [],
				'pre'        => [],
				'hr'         => [],
				'code'       => [],
				'ul'         => [ 'class' => true ],
				'ol'         => [ 'class' => true ],
				'li'         => [],
				'div'        => [ 'class' => true ],
				'dl'         => [ 'class' => true ],
				'dt'         => [],
				'dd'         => [],
			]
		) : '';
	}

	/**
	 * Format current configuration without revalidating historical field values.
	 *
	 * @param mixed $value Saved field value.
	 * @param array $field Current field.
	 * @param array $entry Saved entry.
	 * @param array $form Current form.
	 * @param array $context Bounded surface information.
	 *
	 * @return string Safe display HTML.
	 */
	public function value( $value, array $field, array $entry, array $form, array $context ): string {
		$provider = $this->fields->get( $field['type'] ?? '' );
		$html     = esc_html( \LogicalForms\Fields\Values::text( $value ) );

		if ( $provider ) {
			try {
				$html     = $this->fields->format( $value, $field, 'html', $form, (int) ( $context['field_id'] ?? 0 ) );
				$class    = get_class( $provider );
				$instance = new $class( 0, $field );

				if ( 'detail' === ( $context['surface'] ?? '' ) && $instance instanceof \LogicalForms\Fields\Consent ) {
					$html = $instance->format_entry_value( $value );
				} elseif ( 'detail' === ( $context['surface'] ?? '' ) && $instance instanceof \LogicalForms\Fields\Repeater ) {
					$html = $this->repeater_value( $value, $entry, $form, $context );
				} elseif ( 'detail' === ( $context['surface'] ?? '' ) && $instance->get_inputs() ) {
					$parts = '';

					foreach ( $instance->get_inputs() as $key => $input ) {
						$part = $instance->format_input_value( $value, $key );

						if ( '' !== $part ) {
							$parts .= '<li><strong>' . esc_html( $input['label'] ) . ':</strong> ' . esc_html( $part ) . '</li>';
						}
					}

					$html = $parts ? '<ul class="lforms-entry-input-values">' . $parts . '</ul>' : '<span class="lforms-entry-muted">' . esc_html__( 'Empty value', 'logical-forms' ) . '</span>';
				}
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
	 * Present each saved repetition as a compact card using normal child formatters.
	 *
	 * @param array $value Saved collection, without revalidating historical values.
	 * @param array $entry Saved entry.
	 * @param array $form Current form configuration.
	 * @param array $context Owning Repeater and detail surface.
	 *
	 * @return string Safe row cards with separate labels and values.
	 */
	private function repeater_value( array $value, array $entry, array $form, array $context ): string {
		$rows = '';

		foreach ( $value['rows'] ?? [] as $row ) {
			$children = '';

			foreach ( $row['fields'] as $id => $saved ) {
				$field         = $form['definition']['fields'][ $id ] ?? [];
				$row_context   = [
					'field_id'    => $id,
					'repeater_id' => $context['field_id'],
					'row_id'      => $row['id'],
					'row_path'    => $context['field_id'] . '/' . $row['id'],
				];
				$child_context = array_replace( $context, $row_context );
				$html          = $this->value( $saved, $field, $entry, $form, $child_context );
				$children     .= '<div><dt>' . esc_html( $this->label( $field, '#' . $id ) ) . '</dt><dd>' . $html . '</dd></div>';
			}

			$rows .= '<li><dl class="lforms-entry-repeater-values">' . $children . '</dl></li>';
		}

		return $rows ? '<ol class="lforms-entry-repeater">' . $rows . '</ol>' : '<span class="lforms-entry-muted">' . esc_html__( 'Empty value', 'logical-forms' ) . '</span>';
	}

	/**
	 * Use the configured provider's empty-value semantics without validating history.
	 *
	 * @param mixed $value Saved value.
	 * @param array $field Current field configuration.
	 * @param array $form Optional owning snapshot for repeating child semantics.
	 * @param int   $id Field identity in that snapshot.
	 *
	 * @return bool Whether the detail row represents an empty value.
	 */
	public function is_empty( $value, array $field, array $form = [], int $id = 0 ): bool {
		$provider = $this->fields->get( $field['type'] ?? '' );

		// Recorded nonacceptance is meaningful history, rather than a missing answer.
		if ( $provider instanceof \LogicalForms\Fields\Consent && is_array( $value ) ) {
			return false;
		}

		if ( $provider ) {
			try {
				$class    = get_class( $provider );
				$instance = 'repeater' === $provider->get_type() ? $this->fields->create( $id, $field, $form ) : new $class( $id, $field );
				return ! is_wp_error( $instance ) && $instance->is_empty( $value );
			} catch ( \Throwable $error ) {
				return '' === $value;
			}
		}

		return '' === $value || [] === $value;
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
