<?php
/**
 * Safe saved-value privacy projections without provider execution.
 *
 * @package LogicalForms\Privacy
 */

namespace LogicalForms\Privacy;

use LogicalForms\Loader;
use LogicalForms\Uploads;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Exclude secrets, internal notes, raw envelopes and bearer download URLs.
 */
final class Projection {

	/**
	 * Produce one WordPress privacy item.
	 *
	 * @param string $group Group identity.
	 * @param string $id Stable item identity.
	 * @param array  $data Label/value pairs.
	 * @return array Native export item.
	 */
	public static function item( string $group, string $id, array $data ): array {
		return [
			'group_id'    => 'logical-forms-' . $group,
			'group_label' => __( 'Logical Forms', 'logical-forms' ) . ' — ' . $group,
			'item_id'     => 'logical-forms-' . $group . '-' . $id,
			'data'        => $data,
		];
	}

	/**
	 * Export selected saved values without current defaults or calculations.
	 *
	 * @param array $entry Saved entry.
	 * @param array $form Current form labels/definitions.
	 * @param array $policy Explicit privacy policy.
	 * @return array Native item.
	 */
	public static function entry( array $entry, array $form, array $policy ): array {
		$data = [
			[
				'name'  => __( 'Form', 'logical-forms' ),
				'value' => wp_strip_all_tags( $form['title'] ),
			],
			[
				'name'  => __( 'Entry ID', 'logical-forms' ),
				'value' => (string) $entry['id'],
			],
			[
				'name'  => __( 'Submitted (UTC)', 'logical-forms' ),
				'value' => $entry['created_at'],
			],
			[
				'name'  => __( 'Status', 'logical-forms' ),
				'value' => $entry['status'],
			],
		];

		foreach ( $entry['field_values'] as $id => $value ) {
			self::field( $data, $form, (int) $id, $value, '', $policy['export_fields'], (int) $entry['id'] );
		}

		$data[] = [
			'name'  => __( 'Scope', 'logical-forms' ),
			'value' => __( 'Internal staff notes and raw action payloads are excluded. Files are listed without download access. Native profiles, custom user metadata, posts, copied media, locations, remote services, sent email and backups require separate review.', 'logical-forms' ),
		];
		return self::item( 'entries', (string) $entry['id'], $data );
	}

	/**
	 * Flatten saved components and repeated rows with explicit labels.
	 *
	 * @param array  $data Output items.
	 * @param array  $form Definitions.
	 * @param int    $id Field identity.
	 * @param mixed  $value Saved native value.
	 * @param string $prefix Row label.
	 * @param array  $selected Explicit selected field IDs, empty means all.
	 * @param int    $entry_id Owning entry identity for file checks.
	 * @return void
	 */
	private static function field( array &$data, array $form, int $id, $value, string $prefix, array $selected, int $entry_id ): void {
		$definition = $form['definition']['fields'][ $id ] ?? [];
		$type       = $definition['type'] ?? '';
		$provider   = Loader::fields()->get( $type );

		if ( 'password' === $type || ( $provider && ( $provider->is_sensitive() || $provider->is_display_only() ) ) ) {
			return;
		}

		$label    = $prefix . wp_strip_all_tags( $definition['settings']['label'] ?? ( 'Field #' . $id ) );
		$included = ! $selected || in_array( (string) $id, $selected, true );

		if ( 'repeater' === $type && is_array( $value ) ) {
			foreach ( $value['rows'] ?? [] as $offset => $row ) {
				foreach ( $row['fields'] ?? [] as $child => $answer ) {
					self::field( $data, $form, (int) $child, $answer, $label . ' / ' . ( $offset + 1 ) . ' / ', $included ? [] : $selected, $entry_id );
				}
			}

			return;
		}

		if ( ! $included ) {
			return;
		}

		if ( 'file_upload' === $type ) {
			$files = [];

			foreach ( (array) $value as $attachment ) {
				$file = Uploads::entry_file( (int) $attachment, $entry_id, (int) $form['id'] );

				if ( $file ) {
					$files[] = $file['name'] . ' (' . filesize( $file['path'] ) . ' bytes)';
				}
			}

			$value = implode( ', ', $files );
		} elseif ( is_array( $value ) ) {
			$value = wp_json_encode( $value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		}

		$data[] = [
			'name'  => $label,
			'value' => wp_strip_all_tags( (string) $value ),
		];
	}
}
