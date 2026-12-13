<?php
/**
 * Bounded entry queries using owned header and field-value indexes.
 *
 * @package LogicalForms\Entries
 */

namespace LogicalForms\Entries;

use LogicalForms\Database\Installer;
use LogicalForms\Fields\Decimal;
use LogicalForms\Fields\Temporal;
use LogicalForms\Forms\FieldIds;
use LogicalForms\Settings\Schema;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Internal uncached query service; Entries enforces permission.

/**
 * Build allowlisted clauses without an SQL extension surface.
 *
 * @internal
 */
final class Query {

	/**
	 * Retrieve summaries or full payloads in one bulk page query.
	 *
	 * MySQL and MariaDB use utf8mb4_unicode_ci. SQLite uses native LOWER()
	 * for ASCII case matching. Default equality ignores trailing spaces.
	 * Strict mode compares complete bytes and can narrow matches by hash.
	 *
	 * @param array $args Native protected query arguments.
	 *
	 * @return array|\WP_Error Items, total and pagination.
	 */
	public function run( array $args ) {
		$defaults = [
			'form_id'            => null,
			'id_after'           => null,
			'id_through'         => null,
			'status'             => 'accepted',
			'is_test'            => false,
			'is_read'            => null,
			'include_read_entry' => null,
			'user_id'            => null,
			'origin'             => null,
			'created_after'      => null,
			'created_before'     => null,
			'field_query'        => [],
			'case_sensitive'     => false,
			'orderby'            => 'created_at',
			'order'              => 'DESC',
			'page'               => 1,
			'per_page'           => 20,
			'include'            => 'summary',
		];

		if ( array_diff_key( $args, $defaults ) ) {
			return $this->invalid();
		}

		$args                 = array_replace( $defaults, $args );
		$allowed_status       = [
			'accepted',
			'spam',
			'trash',
			'all',
		];
		$allowed_order_fields = [
			'created_at',
			'updated_at',
			'id',
		];
		$allowed_orders       = [
			'ASC',
			'DESC',
		];
		$allowed_includes     = [
			'summary',
			'full',
		];
		$allowed_origins      = [
			'submission',
			'api',
		];

		if (
			! is_int( $args['page'] )
			|| $args['page'] < 1
			|| $args['page'] > 1000000
			|| ! is_int( $args['per_page'] )
			|| $args['per_page'] < 1
			|| $args['per_page'] > 100
			|| ! is_bool( $args['is_test'] )
			|| ! is_bool( $args['case_sensitive'] )
			|| ( null !== $args['is_read'] && ! is_bool( $args['is_read'] ) )
			|| ( null !== $args['include_read_entry'] && ( false !== $args['is_read'] || ! is_int( $args['include_read_entry'] ) || $args['include_read_entry'] < 1 ) )
			|| ! in_array( $args['status'], $allowed_status, true )
			|| ! in_array( $args['orderby'], $allowed_order_fields, true )
			|| ! in_array( $args['order'], $allowed_orders, true )
			|| ! in_array( $args['include'], $allowed_includes, true )
			|| ( null !== $args['origin'] && ! in_array( $args['origin'], $allowed_origins, true ) )
			|| ! is_array( $args['field_query'] )
		) {
			return $this->invalid();
		}

		global $wpdb;
		$where     = [
			$wpdb->prepare( 'e.is_test=%d', (int) $args['is_test'] ),
		];
		$id_bounds = [
			'id_after'   => '>',
			'id_through' => '<=',
		];

		foreach ( $id_bounds as $key => $operator ) {
			if ( null !== $args[ $key ] ) {
				if ( ! is_int( $args[ $key ] ) || $args[ $key ] < 0 ) {
					return $this->invalid();
				}

				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Operator from the fixed local map.
				$where[] = $wpdb->prepare( "e.id {$operator} %d", $args[ $key ] );
			}
		}

		$identity_columns = [
			'form_id',
			'user_id',
		];

		foreach ( $identity_columns as $key ) {
			if ( null === $args[ $key ] ) {
				continue;
			}

			if ( ! is_int( $args[ $key ] ) || $args[ $key ] < ( 'form_id' === $key ? 1 : 0 ) ) {
				return $this->invalid();
			}

			$where[] = $wpdb->prepare( 'e.%i=%d', $key, $args[ $key ] );
		}

		if ( 'all' !== $args['status'] ) {
			$where[] = $wpdb->prepare( 'e.status=%s', $args['status'] );
		}

		if ( null !== $args['origin'] ) {
			$where[] = $wpdb->prepare( 'e.origin=%s', $args['origin'] );
		}

		if ( null !== $args['include_read_entry'] ) {
			$where[] = $wpdb->prepare( '(e.is_read=0 OR e.id=%d)', $args['include_read_entry'] );
		} elseif ( null !== $args['is_read'] ) {
			$where[] = $wpdb->prepare( 'e.is_read=%d', (int) $args['is_read'] );
		}

		$operators = [
			'created_after'  => '>=',
			'created_before' => '<',
		];

		foreach ( $operators as $key => $operator ) {
			if ( null === $args[ $key ] ) {
				continue;
			}

			if ( ! is_string( $args[ $key ] ) || ! preg_match( '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/D', $args[ $key ] ) ) {
				return $this->invalid();
			}

			$date = \DateTimeImmutable::createFromFormat( '!Y-m-d H:i:s', $args[ $key ], new \DateTimeZone( 'UTC' ) );

			if ( ! $date || $date->format( 'Y-m-d H:i:s' ) !== $args[ $key ] ) {
				return $this->invalid();
			}

			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Fixed operator from the internal map above.
			$where[] = $wpdb->prepare( "e.created_at {$operator} %s", $args[ $key ] );
		}

		if ( $args['field_query'] ) {
			$fields = $this->fields( $args );

			if ( is_wp_error( $fields ) ) {
				return $fields;
			}

			$where[] = $fields;
		}

		$filter = implode( ' AND ', $where );
		$table  = $wpdb->prepare( '%i', Installer::entries_table() );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- All filter fragments are prepared; operators/columns are allowlisted.
		$total = $wpdb->get_var( "SELECT COUNT(*) FROM {$table} e WHERE {$filter}" );

		if ( $wpdb->last_error ) {
			return Storage::error();
		}

		$columns = 'e.id,e.form_id,e.form_version,e.version,e.schema_version,e.index_version,e.status,e.is_read,e.is_test,e.origin,e.user_id,e.created_by,e.created_at,e.updated_at';

		if ( 'full' === $args['include'] ) {
			$columns .= ',e.field_values';
		}

		$sort  = $wpdb->prepare( 'e.%i', $args['orderby'] ) . ' ' . $args['order'] . ',e.id ' . $args['order'];
		$limit = $wpdb->prepare( 'LIMIT %d OFFSET %d', $args['per_page'], ( $args['page'] - 1 ) * $args['per_page'] );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Prepared clauses and fixed selected columns; no raw caller SQL.
		$rows = $wpdb->get_results( "SELECT {$columns} FROM {$table} e WHERE {$filter} ORDER BY {$sort} {$limit}", ARRAY_A );

		if ( $wpdb->last_error ) {
			return Storage::error();
		}

		$items = [];

		foreach ( $rows as $row ) {
			$record = Storage::decode(
				$row + [
					'field_values' => '{}',
				]
			);

			if ( is_wp_error( $record ) ) {
				return $record;
			}

			if ( 'summary' === $args['include'] ) {
				unset( $record['field_values'] );
			}

			$items[] = $record;
		}

		return [
			'items'    => $items,
			'total'    => (int) $total,
			'page'     => $args['page'],
			'per_page' => $args['per_page'],
		];
	}

	/**
	 * Match each clause with EXISTS so component rows cannot inflate counts.
	 *
	 * @param array $args Validated query header options.
	 *
	 * @return string|\WP_Error Prepared clause group.
	 */
	private function fields( array $args ) {
		$group              = $args['field_query'];
		$allowed_group_keys = [
			'row_scope',
			'relation',
			'clauses',
		];
		$allowed_relations  = [
			'AND',
			'OR',
		];

		if (
			! $args['form_id']
			|| ( isset( $group['row_scope'] ) && ! FieldIds::valid( $group['row_scope'] ) )
			|| array_diff( array_keys( $group ), $allowed_group_keys )
			|| ! in_array( $group['relation'] ?? 'AND', $allowed_relations, true )
			|| ! isset( $group['clauses'] )
			|| ! is_array( $group['clauses'] )
			|| ! array_is_list( $group['clauses'] )
			|| ! $group['clauses']
			|| count( $group['clauses'] ) > 50
		) {
			return $this->invalid();
		}

		global $wpdb;
		$clauses             = [];
		$allowed_clause_keys = [
			'field',
			'component',
			'ordinal',
			'compare',
			'value',
			'type',
		];
		$allowed_compares    = [
			'=',
			'starts_with',
			'contains',
		];
		$numeric_compares    = [ '=', '!=', '>', '>=', '<', '<=' ];
		$types               = [ 'text', 'number', 'date', 'time' ];

		foreach ( $group['clauses'] as $clause ) {
			if (
				! is_array( $clause )
				|| array_diff( array_keys( $clause ), $allowed_clause_keys )
				|| ! FieldIds::valid( $clause['field'] ?? null )
				|| ! isset( $clause['value'] )
				|| ! is_string( $clause['value'] )
				|| strlen( $clause['value'] ) > 65536
				|| 1 !== preg_match( '//u', $clause['value'] )
				|| ! is_string( $clause['component'] ?? '' )
				|| ( '' !== ( $clause['component'] ?? '' ) && ! Schema::valid_key( $clause['component'] ) )
				|| ( array_key_exists( 'ordinal', $clause ) && ( ! is_int( $clause['ordinal'] ) || $clause['ordinal'] < 0 ) )
				|| ! in_array( $clause['type'] ?? 'text', $types, true )
			) {
				return $this->invalid();
			}

			$numeric   = 'number' === ( $clause['type'] ?? 'text' );
			$temporal  = 'date' === ( $clause['type'] ?? '' ) || 'time' === ( $clause['type'] ?? '' );
			$operators = $numeric || $temporal ? $numeric_compares : $allowed_compares;

			if ( ! in_array( $clause['compare'] ?? '=', $operators, true ) ) {
				return $this->invalid();
			}

			$filter = $wpdb->prepare( 'i.entry_id=e.id AND i.form_id=%d AND i.field_id=%d AND i.component=%s', $args['form_id'], $clause['field'], $clause['component'] ?? '' );

			if ( isset( $group['row_scope'] ) ) {
				$filter .= ' AND i.row_path=repeated.row_path';
			}

			if ( isset( $clause['ordinal'] ) ) {
				$filter .= $wpdb->prepare( ' AND i.ordinal=%d', $clause['ordinal'] );
			}

			$compare = $clause['compare'] ?? '=';
			$value   = $clause['value'];

			if ( $numeric ) {
				$value = Decimal::normalize( $value );

				if ( null === $value || '' === $value ) {
					return $this->invalid();
				}

				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Operator is selected from the fixed numeric operator list above; only the bound operand is cast.
				$filter .= $wpdb->prepare( " AND i.value_kind='number' AND i.value_number {$compare} CAST(%s AS DECIMAL(65,30))", $value );
			} elseif ( $temporal ) {
				$canonical = 'date' === $clause['type'] ? Temporal::date( $value ) : Temporal::time( $value );

				if ( '' === $value || $canonical !== $value ) {
					return $this->invalid();
				}

				$pattern = 'date' === $clause['type'] ? '^[0-9]{4}-[0-9]{2}-[0-9]{2}$' : '^[0-9]{2}:[0-9]{2}$';
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Comparison is selected from the fixed ordered-operator list above.
				$filter .= $wpdb->prepare( " AND i.value_kind='text' AND i.value_text REGEXP %s AND BINARY i.value_text {$compare} BINARY %s", $pattern, $value );
			} elseif ( $wpdb instanceof \WP_SQLite_DB && '=' === $compare && ! $args['case_sensitive'] ) {
				$filter .= $wpdb->prepare( ' AND LOWER(RTRIM(i.value_text))=LOWER(RTRIM(%s))', $value );
			} elseif ( '=' === $compare ) {
				if ( $args['case_sensitive'] ) {
					$filter .= $wpdb->prepare( ' AND i.value_hash=%s', hash( 'sha256', $value ) );
				}

				$comparison = $args['case_sensitive'] ? ' AND BINARY i.value_text = BINARY %s' : ' AND CONVERT(i.value_text USING utf8mb4) COLLATE utf8mb4_unicode_ci = CONVERT(%s USING utf8mb4)';
				// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Fixed one-placeholder comparison selected above.
				$filter .= $wpdb->prepare( $comparison, $value );
			} elseif ( $wpdb instanceof \WP_SQLite_DB ) {
				// INSTR treats wildcard characters literally and returns a one-based position.
				$position = $args['case_sensitive'] ? ' AND INSTR(i.value_text,%s)' : ' AND INSTR(LOWER(i.value_text),LOWER(%s))';
				$test     = 'contains' === $compare ? '>0' : '=1';
				// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Fixed one-placeholder position expression selected above.
				$filter .= $wpdb->prepare( $position, $value ) . $test;
			} else {
				$value      = ( 'contains' === $compare ? '%' : '' ) . $wpdb->esc_like( $value ) . '%';
				$comparison = $args['case_sensitive'] ? ' AND BINARY i.value_text LIKE BINARY %s' : ' AND CONVERT(i.value_text USING utf8mb4) COLLATE utf8mb4_unicode_ci LIKE CONVERT(%s USING utf8mb4)';
				// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Fixed one-placeholder comparison selected above.
				$filter .= $wpdb->prepare( $comparison, $value );
			}

			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- All predicate fragments above were prepared.
			$clauses[] = $wpdb->prepare( 'EXISTS (SELECT 1 FROM %i i WHERE ', Installer::index_table() ) . $filter . ')';
		}

		$result = '(' . implode( ' ' . ( $group['relation'] ?? 'AND' ) . ' ', $clauses ) . ')';

		if ( isset( $group['row_scope'] ) ) {
			$result = $wpdb->prepare( 'EXISTS (SELECT 1 FROM %i repeated WHERE repeated.entry_id=e.id AND repeated.form_id=%d AND repeated.row_path LIKE %s AND ', Installer::index_table(), $args['form_id'], $wpdb->esc_like( $group['row_scope'] . '/' ) . '%' ) . $result . ')';
		}

		return $result;
	}

	/**
	 * Return a safe argument failure.
	 *
	 * @return \WP_Error Invalid query.
	 */
	private function invalid(): \WP_Error {
		return Storage::error( 'logical_forms_entry_arguments', __( 'Invalid entry query arguments.', 'logical-forms' ), 400 );
	}
}
