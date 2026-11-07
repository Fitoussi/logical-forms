<?php
/**
 * Authoritative scalar uniqueness checks inside the owning form transaction.
 *
 * @package LogicalForms\Entries
 */

namespace LogicalForms\Entries;

use LogicalForms\Database\Installer;
use LogicalForms\Fields\Field;
use LogicalForms\Fields\Registry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Current reads under the existing form-row write lock.

/**
 * Share create, value-edit and accepted-state restore checks without reservations.
 *
 * @internal Final acceptance uses the owning form lock; page checks never reserve values.
 */
final class Duplicates {

	/**
	 * Collect configured providers for retained values during an accepted restore.
	 *
	 * @param Registry $registry Configured field factory.
	 * @param array    $form Current form definition.
	 * @param array    $values Existing canonical field values.
	 *
	 * @return array|\WP_Error Enabled configured scalar providers.
	 */
	public static function fields( Registry $registry, array $form, array $values ) {
		$fields = [];

		foreach ( array_intersect_key( $form['definition']['fields'], $values ) as $id => $configuration ) {
			if ( empty( $configuration['settings']['unique'] ) ) {
				continue;
			}

			$field = $registry->create_from_saved( $id, $configuration );

			if ( is_wp_error( $field ) ) {
				return $field;
			}

			if ( $field->supports_unique_values() ) {
				$fields[ $id ] = $field;
			}
		}

		return $fields;
	}

	/**
	 * Reject conflicting nonblank values before entries, indexes or tasks are written.
	 *
	 * @param array $form Version-checked form definition.
	 * @param array $values Canonical candidate values.
	 * @param array $fields Configured unique providers.
	 * @param bool  $is_test Test/live partition.
	 * @param int   $entry_id Current entry to exclude, or zero for creation.
	 * @param array $unchanged Existing values to skip during ordinary value edits.
	 * @param bool  $lock Whether the caller holds the final-write form lock.
	 *
	 * @return true|\WP_Error Field-keyed validation result.
	 */
	public static function check( array $form, array $values, array $fields, bool $is_test, int $entry_id = 0, array $unchanged = [], bool $lock = true ) {
		$errors = [];

		foreach ( $fields as $id => $field ) {
			$value = $values[ $id ] ?? '';

			if ( ! is_string( $value ) || '' === $value || ( array_key_exists( $id, $unchanged ) && $value === $unchanged[ $id ] ) ) {
				continue;
			}

			$duplicate = self::exists( $field, $value, $form['id'], $is_test, $entry_id, $lock );

			if ( is_wp_error( $duplicate ) ) {
				return $duplicate;
			}

			$duplicate = apply_filters( 'logical_forms_field_is_duplicate', $duplicate, $field, $value, $form, $entry_id, $is_test );

			if ( $duplicate ) {
				$message       = $field->get_setting( 'duplicate_message', '' );
				$errors[ $id ] = [
					'code'    => 'logical_forms_duplicate_value',
					'message' => '' !== trim( $message ) ? $message : __( 'This value has already been used. Enter a different value.', 'logical-forms' ),
				];
			}
		}

		return $errors ? new \WP_Error(
			'logical_forms_duplicate_value',
			__( 'Please review the highlighted fields.', 'logical-forms' ),
			[
				'status' => 422,
				'fields' => $errors,
			]
		) : true;
	}

	/**
	 * Use existing projections and full equality; a form lock serializes all writers.
	 *
	 * @param Field  $field Configured scalar provider.
	 * @param string $value Canonical scalar value.
	 * @param int    $form_id Owning form.
	 * @param bool   $is_test Test/live partition.
	 * @param int    $entry_id Excluded current entry.
	 * @param bool   $lock Whether to use a current locking read for final acceptance.
	 *
	 * @return bool|\WP_Error Whether an accepted equivalent exists.
	 */
	private static function exists( Field $field, string $value, int $form_id, bool $is_test, int $entry_id, bool $lock ) {
		global $wpdb;
		$comparison = $field->get_duplicate_comparison( $value );
		$sql        = $wpdb->prepare(
			"SELECT v.value_text FROM %i v INNER JOIN %i e ON e.id=v.entry_id WHERE v.form_id=%d AND v.field_id=%d AND v.component=%s AND v.ordinal=0 AND e.status='accepted' AND e.is_test=%d AND e.id<>%d",
			Installer::index_table(),
			Installer::entries_table(),
			$form_id,
			$field->get_id(),
			$comparison['component'],
			(int) $is_test,
			$entry_id
		);

		if ( 'projected' === $comparison['kind'] ) {
			$predicates = [];

			foreach ( $comparison['values'] as $candidate ) {
				$predicates[] = $wpdb->prepare( 'v.value_text=%s', $candidate );
			}

			$projection_filter = ' AND (' . implode( ' OR ', $predicates ) . ')' . ( $lock ? ' FOR UPDATE' : '' );
			// Fetch original presentations only for this base number, then compare extensions.
			$originals = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT original.value_text FROM %i original INNER JOIN %i v ON v.entry_id=original.entry_id AND v.field_id=original.field_id INNER JOIN %i e ON e.id=v.entry_id WHERE v.form_id=%d AND v.field_id=%d AND v.component=%s AND v.ordinal=0 AND original.component='' AND original.ordinal=0 AND e.status='accepted' AND e.is_test=%d AND e.id<>%d",
					Installer::index_table(),
					Installer::index_table(),
					Installer::entries_table(),
					$form_id,
					$field->get_id(),
					$comparison['component'],
					(int) $is_test,
					$entry_id
				) . $projection_filter // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Base and each predicate prepared above.
			);

			if ( $wpdb->last_error ) {
				return Storage::error();
			}

			foreach ( $originals as $original ) {
				if ( $field->duplicate_values_match( $value, $original ) ) {
					return true;
				}
			}

			return false;
		}

		if ( 'number' === $comparison['kind'] ) {
			$sql .= $wpdb->prepare( ' AND v.value_number=CAST(%s AS DECIMAL(65,30))', $value );
		} elseif ( 'exact' === $comparison['kind'] ) {
			$sql .= $wpdb->prepare( ' AND v.value_hash=%s AND BINARY v.value_text=BINARY %s', hash( 'sha256', $value ), $value );
		} else {
			$sql .= $wpdb->prepare( ' AND v.value_text COLLATE utf8mb4_unicode_ci=%s', $value );
		}

		$found = $wpdb->get_var( $sql . ' LIMIT 1' . ( $lock ? ' FOR UPDATE' : '' ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Built exclusively with prepare above.
		return $wpdb->last_error ? Storage::error() : null !== $found;
	}
}
