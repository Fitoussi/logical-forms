<?php
/**
 * Shared twelve-column row geometry, independent of field providers and storage.
 *
 * @package LogicalForms\Forms
 */

namespace LogicalForms\Forms;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Validate explicit field-ID-to-span maps and supply equal-width input defaults.
 */
final class Grid {

	/**
	 * Resolve equal widths for new row input that omits an explicit map.
	 *
	 * @param array $row Readable row with one to four fields.
	 *
	 * @return array Field-ID-to-integer column spans.
	 */
	public static function spans( array $row ): array {
		return $row['spans'] ?? array_fill_keys( $row['fields'], (int) ( 12 / count( $row['fields'] ) ) );
	}

	/**
	 * Enforce complete maps, whole columns and bounded row capacity.
	 *
	 * @param array $row Structurally readable row.
	 *
	 * @return bool Whether its explicit or implicit widths are valid.
	 */
	public static function valid( array $row ): bool {
		if ( ! array_key_exists( 'spans', $row ) ) {
			return true;
		}

		$spans = $row['spans'];

		if ( ! is_array( $spans ) || count( $spans ) !== count( $row['fields'] ) || array_diff( array_keys( $spans ), $row['fields'] ) ) {
			return false;
		}

		foreach ( $spans as $span ) {
			if ( ! is_int( $span ) || $span < 3 || $span > 12 ) {
				return false;
			}
		}

		return array_sum( $spans ) <= 12;
	}

	/**
	 * Insert a field at its preferred width, using spare space before shrinking neighbors.
	 *
	 * @param array $row Readable destination with fewer than four fields.
	 * @param int   $id Newly allocated field identity.
	 * @param int   $position Insertion index.
	 * @param int   $desired Preferred width, bounded by remaining minimum widths.
	 *
	 * @return array Row with canonical explicit spans and the new reference.
	 */
	public static function insert( array $row, int $id, int $position, int $desired = 3 ): array {
		$spans     = self::spans( $row );
		$desired   = min( $desired, 12 - 3 * count( $row['fields'] ) );
		$need      = max( 0, array_sum( $spans ) + $desired - 12 );
		$neighbors = array_merge( array_slice( $row['fields'], $position ), array_reverse( array_slice( $row['fields'], 0, $position ) ) );

		foreach ( $neighbors as $neighbor ) {
			$take                = min( $need, $spans[ $neighbor ] - 3 );
			$spans[ $neighbor ] -= $take;
			$need               -= $take;
		}

		array_splice(
			$row['fields'],
			$position,
			0,
			[ $id ]
		);
		$spans[ $id ] = $desired;
		$row['spans'] = array_replace( array_fill_keys( $row['fields'], 3 ), $spans );
		return $row;
	}

	/**
	 * Remove a field while leaving every remaining width and spare column intact.
	 *
	 * @param array      $row Readable source row.
	 * @param int|string $id Removed field identity.
	 *
	 * @return array Row, possibly empty for its caller to discard.
	 */
	public static function remove( array $row, $id ): array {
		$id    = Identifier::coerce( $id );
		$spans = self::spans( $row );
		unset( $spans[ $id ] );
		$row['fields'] = array_values(
			array_diff(
				$row['fields'],
				[ $id ]
			)
		);
		$row['spans']  = $spans;
		return $row;
	}
}
