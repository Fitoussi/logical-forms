<?php
/**
 * Field placement and Section membership within the form-owned grid.
 *
 * @package LogicalForms\Forms
 */

namespace LogicalForms\Forms;

use LogicalForms\Settings\Schema;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Keep layout references separate from field settings and entry values.
 */
final class Layout {

	/**
	 * Validate all row collections and return canonical widths.
	 *
	 * @param array      $layout Candidate layout.
	 * @param array      $fields Configurations keyed by field ID.
	 * @param array|null $instances Optional configured providers for save validation.
	 * @param bool       $stored Require explicit saved maps and widths.
	 *
	 * @return array|\WP_Error Prepared layout or failure.
	 */
	public static function prepare( array $layout, array $fields, ?array $instances = null, bool $stored = false ) {
		$allowed_keys     = [ 'rows', 'groups' ];
		$allowed_row_keys = [ 'id', 'fields', 'spans' ];

		if (
			array_diff( array_keys( $layout ), $allowed_keys )
			|| ! is_array( $layout['rows'] ?? null )
			|| ! array_is_list( $layout['rows'] )
			|| ( $stored && ! array_key_exists( 'groups', $layout ) )
		) {
			return self::error();
		}

		$groups = $layout['groups'] ?? [];

		if ( ! is_array( $groups ) ) {
			return self::error();
		}

		// New definition input can omit the map when creating empty containers.
		if ( ! array_key_exists( 'groups', $layout ) && $instances ) {
			foreach ( $instances as $id => $field ) {
				if ( $field->supports_children() ) {
					$groups[ $id ] = [ 'rows' => [] ];
				}
			}
		}

		foreach ( $groups as $id => $group ) {
			if (
				! FieldIds::valid( $id )
				|| ! isset( $fields[ $id ] )
				|| ! is_array( $group )
				|| array_keys( $group ) !== [ 'rows' ]
				|| ! is_array( $group['rows'] )
				|| ! array_is_list( $group['rows'] )
				|| ( null !== $instances && ! $instances[ $id ]->supports_children() )
			) {
				return self::error();
			}
		}

		$collections = [ 0 => [ 'rows' => $layout['rows'] ] ] + $groups;
		$seen        = [];
		$row_ids     = [];

		foreach ( $collections as $parent => &$collection ) {
			foreach ( $collection['rows'] as &$row ) {
				if (
					! is_array( $row )
					|| array_diff( array_keys( $row ), $allowed_row_keys )
					|| ! Schema::valid_key( $row['id'] ?? null )
					|| isset( $row_ids[ $row['id'] ] )
					|| ! is_array( $row['fields'] ?? null )
					|| ! array_is_list( $row['fields'] )
					|| count( $row['fields'] ) < 1
					|| count( $row['fields'] ) > 4
					|| ( $stored && ! isset( $row['spans'] ) )
					|| ! Grid::valid( $row )
				) {
					return self::error();
				}

				$row_ids[ $row['id'] ] = true;
				$row['spans']          = Grid::spans( $row );

				foreach ( $row['fields'] as $id ) {
					if ( ! is_int( $id ) || ! isset( $fields[ $id ] ) || isset( $seen[ $id ] ) ) {
						return self::error();
					}

					$container = isset( $groups[ $id ] );
					$full_row  = $container || ( null !== $instances && $instances[ $id ]->is_full_row() );

					if (
						( $container && 0 !== $parent )
						|| ( $full_row && ( count( $row['fields'] ) !== 1 || 12 !== $row['spans'][ $id ] ) )
						|| ( null !== $instances && $instances[ $id ]->supports_children() !== $container )
					) {
						return self::error();
					}

					$seen[ $id ] = true;
				}
			}

			unset( $row );
		}

		unset( $collection );

		if ( count( $seen ) !== count( $fields ) ) {
			return self::error();
		}

		$main = $collections[0]['rows'];
		unset( $collections[0] );
		return [
			'rows'   => $main,
			'groups' => $collections,
		];
	}

	/**
	 * Read a field's parent, with null indicating the main layout.
	 *
	 * @param array $layout Form layout.
	 * @param int   $id Field ID.
	 *
	 * @return int|null Parent container ID.
	 */
	public static function parent( array $layout, int $id ): ?int {
		foreach ( $layout['groups'] ?? [] as $parent => $group ) {
			foreach ( $group['rows'] as $row ) {
				if ( in_array( $id, $row['fields'], true ) ) {
					return (int) $parent;
				}
			}
		}

		return null;
	}

	/**
	 * Read the column span of a field from its layout collection.
	 *
	 * @param array    $layout Prepared layout.
	 * @param int      $id Field identity.
	 * @param int|null $parent_id Parent container, or null for the main layout.
	 *
	 * @return int Column span or zero when the field is absent.
	 */
	public static function span( array $layout, int $id, ?int $parent_id ): int {
		$rows = null === $parent_id ? $layout['rows'] : $layout['groups'][ $parent_id ]['rows'];

		foreach ( $rows as $row ) {
			if ( isset( $row['spans'][ $id ] ) ) {
				return $row['spans'][ $id ];
			}
		}

		return 0;
	}

	/**
	 * Read fields in visual order, expanding containers when requested.
	 *
	 * @param array    $layout Form layout.
	 * @param int|null $group Optional container ID.
	 * @param bool     $expand Include child rows in main visual order.
	 *
	 * @return array Ordered numeric field IDs.
	 */
	public static function ids( array $layout, ?int $group = null, bool $expand = true ): array {
		$rows = null === $group ? $layout['rows'] : ( $layout['groups'][ $group ]['rows'] ?? [] );
		$ids  = [];

		foreach ( $rows as $row ) {
			foreach ( $row['fields'] as $id ) {
				$ids[] = $id;

				if ( $expand && null === $group && isset( $layout['groups'][ $id ] ) ) {
					$ids = array_merge( $ids, self::ids( $layout, $id, false ) );
				}
			}
		}

		return $ids;
	}

	/**
	 * Remove references without touching independent field configurations.
	 *
	 * @param array $layout Form layout.
	 * @param int   $id Field or container to remove.
	 *
	 * @return array Updated layout.
	 */
	public static function remove( array $layout, int $id ): array {
		$collections = [ 0 => [ 'rows' => $layout['rows'] ] ] + ( $layout['groups'] ?? [] );

		foreach ( $collections as &$collection ) {
			$rows = [];

			foreach ( $collection['rows'] as $row ) {
				$row = Grid::remove( $row, $id );

				if ( $row['fields'] ) {
					$rows[] = $row;
				}
			}

			$collection['rows'] = $rows;
		}

		unset( $collection );
		$main = $collections[0]['rows'];
		unset( $collections[0], $collections[ $id ] );
		return [
			'rows'   => $main,
			'groups' => $collections,
		];
	}

	/**
	 * Place an existing or newly allocated field in one collection.
	 *
	 * @param array $layout Current layout.
	 * @param int   $id Moving field ID.
	 * @param array $placement Row or beside-field target.
	 * @param bool  $full_row Whether the field requires its own complete row.
	 *
	 * @return array|\WP_Error Updated layout or invalid placement.
	 */
	public static function place( array $layout, int $id, array $placement, bool $full_row = false ) {
		$placement = $placement ? $placement : [
			'kind'   => 'row',
			'before' => null,
		];
		$kind      = $placement['kind'] ?? null;
		$parent    = $placement['group'] ?? null;
		$allowed   = 'beside' === $kind ? [ 'kind', 'field', 'side', 'group' ] : [ 'kind', 'before', 'group' ];

		if ( array_diff( array_keys( $placement ), $allowed ) || ( null !== $parent && ( ! FieldIds::valid( $parent ) || ! isset( $layout['groups'][ $parent ] ) ) ) ) {
			return self::error();
		}

		if ( 'beside' === $kind ) {
			$target = $placement['field'] ?? null;
			$sides  = [ 'left', 'right' ];

			if ( ! FieldIds::valid( $target ) || $target === $id || ! in_array( $placement['side'] ?? null, $sides, true ) || $full_row || isset( $layout['groups'][ $target ] ) ) {
				return self::error();
			}

			$target_parent = self::parent( $layout, $target );

			if ( array_key_exists( 'group', $placement ) && $parent !== $target_parent ) {
				return self::error();
			}

			$parent = $target_parent;
		} elseif ( 'row' !== $kind || ! array_key_exists( 'before', $placement ) ) {
			return self::error();
		}

		if ( $full_row && null !== $parent ) {
			return self::error();
		}

		$old_parent = self::parent( $layout, $id );
		$old_rows   = null === $old_parent ? $layout['rows'] : $layout['groups'][ $old_parent ]['rows'];
		$span       = 12;
		$old_row    = null;

		foreach ( $old_rows as $row ) {
			if ( in_array( $id, $row['fields'], true ) ) {
				$span    = Grid::spans( $row )[ $id ];
				$old_row = $row;
			}
		}

		if ( 'row' === $kind && $old_row && $old_parent === $parent && ( $placement['before'] ?? null ) === $old_row['id'] ) {
			return $layout;
		}

		$children = $layout['groups'][ $id ] ?? null;
		$next     = self::remove( $layout, $id );

		if ( null !== $children ) {
			$next['groups'][ $id ] = $children;
		}

		$rows  = null === $parent ? $next['rows'] : $next['groups'][ $parent ]['rows'];
		$found = false;

		foreach ( $rows as $index => $row ) {
			if ( 'beside' === $kind && in_array( $placement['field'], $row['fields'], true ) ) {
				if ( count( $row['fields'] ) >= 4 ) {
					return self::error();
				}

				$position       = array_search( $placement['field'], $row['fields'], true ) + ( 'right' === $placement['side'] ? 1 : 0 );
				$rows[ $index ] = Grid::insert( $row, $id, $position, $old_row ? $span : 3 );
				$found          = true;
				break;
			}
		}

		if ( 'row' === $kind ) {
			$before = $placement['before'];
			$index  = null === $before ? count( $rows ) : array_search( $before, array_column( $rows, 'id' ), true );

			if ( false === $index ) {
				return self::error();
			}

			$new_row = [
				'id'     => $old_row && 1 === count( $old_row['fields'] ) ? $old_row['id'] : 'r_' . str_replace( '-', '', wp_generate_uuid4() ),
				'fields' => [ $id ],
				'spans'  => [ $id => $full_row ? 12 : $span ],
			];
			array_splice( $rows, $index, 0, [ $new_row ] );
			$found = true;
		}

		if ( ! $found ) {
			return self::error();
		}

		if ( null === $parent ) {
			$next['rows'] = $rows;
		} else {
			$next['groups'][ $parent ]['rows'] = $rows;
		}

		return $next;
	}

	/**
	 * Explain a rejected layout without exposing storage internals.
	 *
	 * @return \WP_Error Layout failure.
	 */
	private static function error(): \WP_Error {
		return new \WP_Error( 'logical_forms_field_placement', __( 'Use unique field and row positions, valid widths and a top-level full-width Section.', 'logical-forms' ), [ 'status' => 400 ] );
	}
}
