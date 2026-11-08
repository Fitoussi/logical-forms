<?php
/**
 * Shared plain-text field-reference resolution for existing template owners.
 *
 * @package LogicalForms\MergeTags
 */

namespace LogicalForms\MergeTags;

use LogicalForms\Forms\FieldIds;
use LogicalForms\Forms\Layout;
use LogicalForms\Fields\Values;
use LogicalForms\Loader;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Resolve native values once; each caller retains destination escaping.
 *
 * @internal
 */
final class Resolver {

	/**
	 * Register core plain-value tags before extensions.
	 *
	 * @param Registry $registry Shared tag catalog.
	 * @return void
	 */
	public static function register_core( Registry $registry ): void {
		$groups = [
			__( 'Form', 'logical-forms' )  => [
				'form_title' => __( 'Form title', 'logical-forms' ),
				'form_id'    => __( 'Form ID', 'logical-forms' ),
			],
			__( 'Entry', 'logical-forms' ) => [
				'entry_id'        => __( 'Entry ID', 'logical-forms' ),
				'entry_date'      => __( 'Entry date', 'logical-forms' ),
				'entry_admin_url' => __( 'Admin entry URL', 'logical-forms' ),
			],
			__( 'Site', 'logical-forms' )  => [
				'site_name'   => __( 'Site name', 'logical-forms' ),
				'site_url'    => __( 'Site URL', 'logical-forms' ),
				'admin_email' => __( 'Site administrator email', 'logical-forms' ),
			],
		];

		foreach ( $groups as $group => $tags ) {
			foreach ( $tags as $name => $label ) {
				$definition = [
					'label'   => $label,
					'group'   => $group,
					'resolve' => self::core_value( ... ),
				];

				if ( 'entry_admin_url' === $name ) {
					$definition['surfaces'] = [
						'email_subject',
						'email_body',
					];
				}

				$registry->register( $name, $definition );
			}
		}
	}

	/**
	 * Resolve core values using the accepted form, entry and site settings.
	 *
	 * @param array  $form Accepted form.
	 * @param array  $entry Saved entry.
	 * @param array  $context Template destination.
	 * @param string $tag Core tag name.
	 * @return string Plain value.
	 */
	private static function core_value( array $form, array $entry, array $context, string $tag ): string { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- Shared resolver contract.

		if ( 'form_title' === $tag ) {
			return $form['title'] ?? '';
		} elseif ( 'form_id' === $tag ) {
			return (string) ( $form['id'] ?? '' );
		} elseif ( 'entry_id' === $tag ) {
			return (string) ( $entry['id'] ?? '' );
		} elseif ( 'entry_date' === $tag ) {
			$created = $entry['created_at'] ?? '';
			return '' === $created ? '' : get_date_from_gmt( $created, get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) );
		} elseif ( 'entry_admin_url' === $tag ) {
			return empty( $entry['id'] ) ? '' : \LogicalForms\Admin\Entries\Screen::url( [ 'form_id' => $form['id'] ], (int) $entry['id'] );
		} elseif ( 'site_name' === $tag ) {
			return wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		} elseif ( 'site_url' === $tag ) {
			return home_url();
		}

		return (string) get_option( 'admin_email' );
	}

	/**
	 * Parse a whole field or a direct named input without decimal field identities.
	 *
	 * @param string $tag Tag contents without braces.
	 *
	 * @return array|null Field ID and optional input key.
	 */
	public static function field_reference( string $tag ): ?array {
		if ( ! preg_match( '/^field:([1-9][0-9]*)(?:\.([a-z][a-z0-9_]{0,63}))?$/D', $tag, $match ) || ! FieldIds::valid( (int) $match[1] ) || (string) (int) $match[1] !== $match[1] ) {
			return null;
		}

		return [
			'field_id' => (int) $match[1],
			'input'    => $match[2] ?? '',
		];
	}

	/**
	 * Resolve known fields/parts and leave unsupported references literal.
	 *
	 * @param string $tag Tag contents.
	 * @param array  $entry Saved native entry.
	 * @param array  $form Current bounded form context.
	 * @param array  $context Calling surface.
	 *
	 * @return string Plain text for one destination-owned escaping pass.
	 */
	public static function value( string $tag, array $entry, array $form, array $context = [] ): string {
		$value     = Loader::merge_tags()?->value( $tag, $form, $entry, $context ) ?? '{' . $tag . '}';
		$reference = self::field_reference( $tag );

		if ( null !== $reference ) {
			$id       = $reference['field_id'];
			$field    = $form['definition']['fields'][ $id ] ?? null;
			$saved    = $entry['field_values'][ $id ] ?? '';
			$registry = Loader::fields();
			$type     = $field ? $registry?->get( $field['type'] ) : null;
			$parent   = $field ? Layout::parent( $form['definition']['layout'], $id ) : null;

			if ( null !== $parent && 'repeater' === $form['definition']['fields'][ $parent ]['type'] ) {
				$parts = [];

				foreach ( $entry['field_values'][ $parent ]['rows'] ?? [] as $row ) {
					$child_entry                        = $entry;
					$child_entry['field_values'][ $id ] = $row['fields'][ $id ] ?? '';
					$child_form                         = $form;
					unset( $child_form['definition']['layout']['groups'][ $parent ] );
					$parts[] = self::value( $tag, $child_entry, $child_form, $context );
				}

				return implode( ', ', $parts );
			}

			if ( ! $field || $type?->is_display_only() ) {
				$value = '';
			} elseif ( '' === $reference['input'] ) {
				$value = $registry?->format( $saved, $field, 'text', $form, $id ) ?? Values::text( $saved );
			} elseif ( $type ) {
				$class    = get_class( $type );
				$instance = new $class( $id, $field );

				if ( isset( $instance->get_inputs()[ $reference['input'] ] ) ) {
					$value = $instance->format_input_value( $saved, $reference['input'] );
				}
			}
		}

		$filtered = apply_filters( 'logical_forms_merge_tag_value', $value, $tag, $entry, $form, $context );
		return is_string( $filtered ) ? $filtered : $value;
	}

	/**
	 * Identify destinations that accept a submission summary.
	 *
	 * @param string $surface Template destination.
	 * @return bool Whether the destination accepts a summary.
	 */
	public static function supports_summary( string $surface ): bool {
		return 'email_body' === $surface || 'confirmation' === $surface;
	}

	/**
	 * Expand a message or subject with the destination's output rules.
	 *
	 * @param string $template Saved template.
	 * @param array  $entry Accepted entry.
	 * @param array  $form Accepted form.
	 * @param string $surface Template destination.
	 * @param bool   $html Whether the destination accepts HTML.
	 * @return string Expanded content.
	 */
	public static function replace( string $template, array $entry, array $form, string $surface, bool $html ): string {
		$output = '';

		foreach ( self::chunks( $template, $entry, $form, $surface, $html ) as $chunk ) {
			$output .= $chunk;
		}

		return $output;
	}

	/**
	 * Expand one part at a time so a destination can stop at its byte limit.
	 *
	 * @param string $template Saved template.
	 * @param array  $entry Accepted entry.
	 * @param array  $form Accepted form.
	 * @param string $surface Template destination.
	 * @param bool   $html Whether the destination accepts HTML.
	 *
	 * @return \Generator<int, string> Literal content and resolved merge tags in order.
	 */
	public static function chunks( string $template, array $entry, array $form, string $surface, bool $html ): \Generator {
		$summary = self::supports_summary( $surface ) && str_contains( $template, '{all_fields}' );
		$context = [ 'surface' => $surface ];

		// WordPress splits HTML into alternating text and markup. Only text can receive a table.
		$parts = $html && $summary ? wp_html_split( $template ) : [ $template ];

		foreach ( $parts as $index => $part ) {
			$allow_summary = $summary && 0 === $index % 2;
			$offset        = 0;

			while ( preg_match( '/\{([^{}]+)\}/', $part, $token, PREG_OFFSET_CAPTURE, $offset ) ) {
				yield substr( $part, $offset, $token[0][1] - $offset );

				$tag    = $token[1][0];
				$offset = $token[0][1] + strlen( $token[0][0] );

				if ( 'all_fields' === $tag && $allow_summary ) {
					yield self::summary( $entry, $form, $surface, $html );
				} else {
					$value = self::value( $tag, $entry, $form, $context );
					yield $html ? esc_html( $value ) : $value;
				}
			}

			yield substr( $part, $offset );
		}
	}

	/**
	 * Format one submission summary using the field providers.
	 *
	 * @param array  $entry Accepted entry.
	 * @param array  $form Accepted form.
	 * @param string $surface Message destination.
	 * @param bool   $html Whether to render a table.
	 * @return string Formatted summary.
	 */
	private static function summary( array $entry, array $form, string $surface, bool $html ): string {
		$fields   = $form['definition']['fields'];
		$layout   = $form['definition']['layout'];
		$registry = Loader::fields();
		$public   = 'confirmation' === $surface;
		$rows     = [];

		foreach ( $fields as $id => $field ) {
			$parent = Layout::parent( $layout, (int) $id );

			if ( null !== $parent && 'repeater' === $fields[ $parent ]['type'] ) {
				continue;
			}

			if ( ! self::summary_field( $field, $public ) || $registry?->get( $field['type'] )?->is_display_only() ) {
				continue;
			}

			$saved = $entry['field_values'][ $id ] ?? ( 'file_upload' === $field['type'] ? [] : '' );

			if ( $public && 'repeater' === $field['type'] ) {
				foreach ( $saved['rows'] ?? [] as $index => $row ) {
					foreach ( array_keys( $row['fields'] ) as $child ) {
						if ( ! isset( $fields[ $child ] ) || ! self::summary_field( $fields[ $child ], true ) ) {
							unset( $saved['rows'][ $index ]['fields'][ $child ] );
						}
					}
				}
			}

			$rich  = $html && ( 'rich_text' === $field['type'] || 'file_upload' === $field['type'] );
			$value = $registry?->format( $saved, $field, $rich ? 'html' : 'text', $form, (int) $id ) ?? Values::text( $saved );
			$label = $field['settings']['label'] ?? '';

			if ( $html ) {
				$display = $rich ? wp_kses_post( $value ) : nl2br( esc_html( $value ) );
				$rows[]  = '<tr><th>' . esc_html( $label ) . '</th><td>' . $display . '</td></tr>';
			} else {
				$rows[] = $label . ': ' . $value;
			}
		}

		return $html ? '<table>' . implode( '', $rows ) . '</table>' : implode( "\n", $rows );
	}

	/**
	 * Keep internal values out of summaries and private fields out of visitor recaps.
	 *
	 * @param array $field Configured field.
	 * @param bool  $visitor_recap Whether the summary is a visitor-facing recap.
	 * @return bool Whether to include the field.
	 */
	private static function summary_field( array $field, bool $visitor_recap ): bool {
		$visibility = $field['settings']['visibility'] ?? 'visible';
		return 'internal' !== $visibility && ( ! $visitor_recap || ( 'hidden' !== $visibility && 'hidden' !== $field['type'] && 'file_upload' !== $field['type'] ) );
	}
}
