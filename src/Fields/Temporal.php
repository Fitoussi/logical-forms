<?php
/**
 * Canonical scalar parsing shared by field providers, conditions and entries.
 *
 * @package LogicalForms\Fields
 */

namespace LogicalForms\Fields;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Normalize calendar dates and wall-clock times without timezone conversion.
 */
final class Temporal {

	/**
	 * Parse ISO or the selected numeric format without rollover or guessing.
	 *
	 * @param mixed  $raw Candidate string.
	 * @param string $format Explicit display format.
	 *
	 * @return string|null Canonical date, blank or invalid.
	 */
	public static function date( $raw, string $format = 'Y-m-d' ): ?string {
		if ( ! is_string( $raw ) ) {
			return null;
		}

		$value = trim( $raw );

		if ( '' === $value ) {
			return '';
		}

		if ( preg_match( '/^([0-9]{4})-([0-9]{1,2})-([0-9]{1,2})$/D', $value, $parts ) ) {
			$year  = (int) $parts[1];
			$month = (int) $parts[2];
			$day   = (int) $parts[3];
		} elseif ( ( 'm/d/Y' === $format || 'd/m/Y' === $format ) && preg_match( '/^([0-9]{1,2})\/([0-9]{1,2})\/([0-9]{4})$/D', $value, $parts ) ) {
			$year  = (int) $parts[3];
			$month = (int) $parts[ 'm/d/Y' === $format ? 1 : 2 ];
			$day   = (int) $parts[ 'm/d/Y' === $format ? 2 : 1 ];
		} else {
			return null;
		}

		return $year > 0 && checkdate( $month, $day, $year ) ? sprintf( '%04d-%02d-%02d', $year, $month, $day ) : null;
	}

	/**
	 * Parse an explicit clock without accepting seconds, offsets or rollover.
	 *
	 * @param mixed  $raw Candidate string.
	 * @param string $format Explicit display format.
	 *
	 * @return string|null Canonical time, blank or invalid.
	 */
	public static function time( $raw, string $format = 'H:i' ): ?string {
		if ( ! is_string( $raw ) ) {
			return null;
		}

		$value = trim( $raw );

		if ( '' === $value ) {
			return '';
		}

		if ( preg_match( '/^([0-9]{1,2}):([0-9]{2})$/D', $value, $parts ) ) {
			$hour   = (int) $parts[1];
			$minute = (int) $parts[2];
		} elseif ( 'g:i A' === $format && preg_match( '/^([0-9]{1,2}):([0-9]{2})[ ]*([AP]M)$/iD', $value, $parts ) && (int) $parts[1] >= 1 && (int) $parts[1] <= 12 ) {
			$hour   = (int) $parts[1] % 12 + ( 'PM' === strtoupper( $parts[3] ) ? 12 : 0 );
			$minute = (int) $parts[2];
		} else {
			return null;
		}

		return $hour <= 23 && $minute <= 59 ? sprintf( '%02d:%02d', $hour, $minute ) : null;
	}
}
