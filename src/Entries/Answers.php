<?php
/**
 * Canonical answers and query projections from the existing Field API.
 *
 * @package LogicalForms\Entries
 */

namespace LogicalForms\Entries;

use LogicalForms\Fields\Processor;
use LogicalForms\Forms\FieldIds;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Shared validated answer preparation for protected APIs and browser submissions.
 *
 * @internal
 */
final class Answers {

	/**
	 * Prepare canonical values and projections before opening a transaction.
	 *
	 * @param Processor $processor Existing registered field lifecycle.
	 * @param array     $answers Unslashed native strings keyed by numeric field ID.
	 * @param array     $form Current definition.
	 * @param bool      $partial Process only explicit answer changes.
	 *
	 * @return array|\WP_Error Frozen candidate or field errors.
	 */
	public static function prepare( Processor $processor, array $answers, array $form, bool $partial = false ) {
		if ( array_diff_key( $answers, $form['definition']['fields'] ) ) {
			return self::arguments();
		}

		foreach ( $answers as $id => $value ) {
			if ( ! FieldIds::valid( $id ) || ! is_string( $value ) || 1 !== preg_match( '//u', $value ) ) {
				return self::arguments();
			}
		}

		$raw_json = wp_json_encode( (object) $answers );

		if ( false === $raw_json || strlen( $raw_json ) > 1048576 ) {
			return self::arguments();
		}

		$fields      = $partial ? array_intersect_key( $form['definition']['fields'], $answers ) : $form['definition']['fields'];
		$canonical   = [];
		$values      = [];
		$errors      = [];
		$bytes       = 0;
		$descriptors = 0;

		foreach ( $fields as $id => $field ) {
			$result = $processor->process( $field, $answers[ $id ] ?? '', $form );

			if ( is_wp_error( $result ) ) {
				$errors[ $id ] = [
					'code'    => $result->get_error_code(),
					'message' => $result->get_error_message(),
				];
				continue;
			}

			if ( ! array_key_exists( $id, $answers ) ) {
				continue;
			}

			$canonical[ $id ] = $result['value'];
			$values[ $id ]    = $result['query_values'];
			$bytes           += strlen( $result['value'] );

			foreach ( $result['query_values'] as $descriptor ) {
				$bytes += strlen( $descriptor['value'] );
				++$descriptors;
			}
		}

		if ( $errors ) {
			return new \WP_Error(
				'logical_forms_entry_validation',
				__( 'Some entry values are invalid.', 'logical-forms' ),
				[
					'status' => 422,
					'fields' => $errors,
				]
			);
		}

		$json = wp_json_encode( (object) $canonical );

		if ( false === $json || strlen( $json ) > 1048576 || $bytes > 2097152 || $descriptors > 2000 ) {
			return self::arguments();
		}

		return [
			'answers' => $canonical,
			'values'  => $values,
			'json'    => $json,
		];
	}


	/**
	 * Reject unsupported native answer shapes.
	 *
	 * @return \WP_Error Argument failure.
	 */
	private static function arguments(): \WP_Error {
		return Storage::error( 'logical_forms_entry_arguments', __( 'Send valid entry arguments using the supported field IDs and native value types.', 'logical-forms' ), 400 );
	}
}
