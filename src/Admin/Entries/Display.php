<?php
/**
 * Entry presentation and bounded extension context.
 *
 * @package LogicalForms\Admin\Entries
 */

namespace LogicalForms\Admin\Entries;

use LogicalForms\Fields\Consent;
use LogicalForms\Fields\FileUpload;
use LogicalForms\Fields\Registry;
use LogicalForms\Fields\Values;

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
	 * Apply a WordPress presentation filter globally, then for a known form.
	 *
	 * A nonzero form ID adds the {$hook}_{$form_id} tag. Both calls receive the
	 * same context arguments, with the global result becoming the scoped value.
	 * WP_Error does not short-circuit this presentation helper; callers validate
	 * results and own fallbacks. Exceptions keep their existing propagation.
	 *
	 * @param string $hook Reviewed logical_forms_* base name documented at the caller.
	 * @param mixed  $value Initial value.
	 * @param int    $form_id Owning form, or zero for all forms.
	 * @param mixed  ...$args Documented contextual arguments.
	 *
	 * @return mixed Extension result, validated by its caller.
	 */
	public static function apply_filters( string $hook, $value, int $form_id, ...$args ) {
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- Reviewed logical_forms_* base names are documented at their callers.
		$value = apply_filters( $hook, $value, ...$args );
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- Only a known typed form ID is appended to the reviewed base.
		return $form_id ? apply_filters( $hook . '_' . $form_id, $value, ...$args ) : $value;
	}

	/**
	 * Dispatch a WordPress integration action globally, then for a known form.
	 *
	 * A nonzero form ID also dispatches {$hook}_{$form_id}. Context arguments and
	 * order stay identical for both calls. This helper adds no exception handling
	 * or authorization; its caller owns the documented authorized event boundary.
	 *
	 * @param string $hook Reviewed logical_forms_* base name documented at the caller.
	 * @param int    $form_id Owning form, or zero.
	 * @param mixed  ...$args Documented contextual arguments.
	 *
	 * @return void
	 */
	public static function do_action( string $hook, int $form_id, ...$args ): void {
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- Reviewed logical_forms_* base names are documented at their callers.
		do_action( $hook, ...$args );

		if ( $form_id ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- Only the typed owning form ID is appended to the reviewed base.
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
		$type             = $field['type'] ?? '';
		$provider         = $this->fields->get( $type );
		$html             = esc_html( Values::text( $value ) );
		$surface          = $context['surface'] ?? '';
		$print            = 'print' === $surface;
		$detail           = 'detail' === $surface || $print;
		$id               = (int) ( $context['field_id'] ?? 0 );
		$bulleted_choices = [
			'checkboxes',
			'multiselect',
		];

		if ( 'repeater' === $type && is_array( $value ) && $detail ) {
			$html = $this->repeater_value( $value, $entry, $form, $context );
		} elseif ( $provider || 'repeater' === $type ) {
			try {
				$format = 'html';

				if ( $print && $provider instanceof FileUpload ) {
					$format = 'print';
				} elseif ( $detail && in_array( $type, $bulleted_choices, true ) ) {
					$format = 'html_list';
				}

				$html     = $this->fields->format( $value, $field, $format, $form, $id );
				$instance = null;

				if ( $provider && $detail ) {
					$class    = get_class( $provider );
					$instance = new $class( 0, $field );
				}

				if ( $detail && $instance instanceof Consent ) {
					$html = $instance->format_entry_value( $value, $this->label( $field, '#' . $id ) );
				} elseif ( $detail && $instance && $instance->get_inputs() ) {
					$parts = '';

					foreach ( $instance->get_inputs() as $key => $input ) {
						$part = $instance->format_input_value( $value, $key );

						if ( '' !== $part ) {
							$parts .= '<li><strong>' . esc_html( $input['label'] ) . ':</strong> ' . esc_html( $part ) . '</li>';
						}
					}

					$html = $parts ? '<ul class="logical-forms-entry-input-values">' . $parts . '</ul>' : '<span class="logical-forms-entry-muted">' . esc_html__( 'Empty value', 'logical-forms' ) . '</span>';
				}
			} catch ( \Throwable $error ) {
				$html .= '<small>' . esc_html__( 'Field formatting is unavailable; showing the saved value.', 'logical-forms' ) . '</small>';
			}
		} elseif ( 'list' !== $surface && '' !== $html ) {
			$html .= '<small>' . esc_html__( 'Field provider unavailable; showing the saved value.', 'logical-forms' ) . '</small>';
		}

		/**
		 * Filter provider-formatted HTML before passive HTML sanitization and string fallback.
		 *
		 * Hooks: logical_forms_entry_display_value and
		 * logical_forms_entry_display_value_{$form_id}; global first.
		 * Scoped runs for nonzero form IDs only.
		 *
		 * @param string $html Formatted display value.
		 * @param mixed $value Native field value.
		 * @param array $field Field definition.
		 * @param array $entry Current entry.
		 * @param array $form Owning form.
		 * @param array $context Display context.
		 */
		$filtered = self::apply_filters( 'logical_forms_entry_display_value', $html, $form['id'], $value, $field, $entry, $form, $context );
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
		$rows     = '';
		$position = 0;
		$print    = 'print' === $context['surface'];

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
				$empty         = $print && $this->is_empty( $saved, $field, $form, (int) $id, true );
				$html          = $empty ? esc_html__( 'Empty value', 'logical-forms' ) : $this->value( $saved, $field, $entry, $form, $child_context );
				$children     .= '<div' . ( $empty ? ' class="logical-forms-entry-empty-child"' : '' ) . '><dt>' . esc_html( $this->label( $field, '#' . $id ) ) . '</dt><dd>' . $html . '</dd></div>';
			}

			/* translators: %s: displayed row number in a Repeater entry value. */
			$label = sprintf( __( 'Row %s', 'logical-forms' ), number_format_i18n( ++$position ) );
			$rows .= '<li><span class="logical-forms-entry-repeater-label">' . esc_html( $label ) . '</span><dl class="logical-forms-entry-repeater-values">' . $children . '</dl></li>';
		}

		return $rows ? '<ol class="logical-forms-entry-repeater">' . $rows . '</ol>' : '<span class="logical-forms-entry-muted">' . esc_html__( 'Empty value', 'logical-forms' ) . '</span>';
	}

	/**
	 * Use the configured provider's empty-value semantics without validating history.
	 *
	 * @param mixed $value Saved value.
	 * @param array $field Current field configuration.
	 * @param array $form Optional owning snapshot for repeating child semantics.
	 * @param int   $id Field identity in that snapshot.
	 * @param bool  $for_print Whether to evaluate repeated values for print visibility.
	 *
	 * @return bool Whether the detail row represents an empty value.
	 */
	public function is_empty( $value, array $field, array $form = [], int $id = 0, bool $for_print = false ): bool {
		$provider = $this->fields->get( $field['type'] ?? '' );

		// Recorded nonacceptance is meaningful history, rather than a missing answer.
		if ( $provider instanceof Consent && is_array( $value ) ) {
			return false;
		}

		if ( $for_print && 'repeater' === ( $field['type'] ?? '' ) ) {
			foreach ( $value['rows'] ?? [] as $row ) {
				foreach ( $row['fields'] as $child_id => $saved ) {
					if ( ! $this->is_empty( $saved, $form['definition']['fields'][ $child_id ] ?? [], $form, (int) $child_id, true ) ) {
						return false;
					}
				}
			}

			return true;
		}

		if ( $provider ) {
			try {
				$instance = $this->fields->for_saved_value( $id, $field, $form );
				return $instance && $instance->is_empty( $value );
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
