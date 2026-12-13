<?php
/**
 * Selected entry columns and bounded CSV generation.
 *
 * @package LogicalForms\Export
 */

namespace LogicalForms\Export;

use LogicalForms\Fields\Registry;
use LogicalForms\Forms\Layout;
use LogicalForms\Entries as EntryService;
use LogicalForms\Export;
use LogicalForms\Fields\Number;
use LogicalForms\Fields\Values;
use LogicalForms\Forms as FormService;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Keep saved-value formatting separate from CSV transport and query storage.
 */
final class Entries extends Export {

	/**
	 * Configured providers for the current export only.
	 *
	 * @var array
	 */
	private array $instances = [];

	/**
	 * Form identity used in the download name.
	 *
	 * @var int
	 */
	private int $form_id = 0;

	/**
	 * Form reader.
	 *
	 * @var FormService
	 */
	private FormService $forms;

	/**
	 * Entry reader.
	 *
	 * @var EntryService
	 */
	private EntryService $entries;

	/**
	 * Registered providers.
	 *
	 * @var Registry
	 */
	private Registry $fields;

	/**
	 * Receive the existing protected readers and field catalog.
	 *
	 * @param FormService  $forms Form reader.
	 * @param EntryService $entries Entry reader.
	 * @param Registry     $fields Registered providers.
	 */
	public function __construct( FormService $forms, EntryService $entries, Registry $fields ) {
		$this->forms   = $forms;
		$this->entries = $entries;
		$this->fields  = $fields;
	}

	/**
	 * Name the current form's CSV.
	 *
	 * @return string Filename.
	 */
	public function filename(): string {
		return 'logical-forms-entries-' . $this->form_id . '-' . gmdate( 'Y-m-d' ) . '.csv';
	}

	/**
	 * Describe the CSV transport.
	 *
	 * @return string Content type.
	 */
	public function content_type(): string {
		return 'text/csv; charset=utf-8';
	}

	/**
	 * List selectable columns without reading entry payloads.
	 *
	 * @param int $form_id Saved form identity.
	 *
	 * @return array|\WP_Error Stable descriptors or protected read failure.
	 */
	public function columns( int $form_id ) {
		$form = $this->forms->get( $form_id );

		try {
			return is_wp_error( $form ) ? $form : $this->catalog( $form );
		} catch ( \Throwable $error ) {
			return $this->failed();
		}
	}

	/**
	 * Build a fixed catalog from this request's form snapshot.
	 *
	 * @param array $form Complete saved form.
	 *
	 * @return array|\WP_Error Scalar descriptors keyed independently of labels.
	 */
	private function catalog( array $form ) {
		$this->instances = [];
		$labels          = [
			'id'           => __( 'Entry ID', 'logical-forms' ),
			'created_at'   => __( 'Submitted', 'logical-forms' ) . ' (' . wp_timezone_string() . ')',
			'updated_at'   => __( 'Updated', 'logical-forms' ) . ' (' . wp_timezone_string() . ')',
			'status'       => __( 'Status', 'logical-forms' ),
			'is_read'      => __( 'Read', 'logical-forms' ),
			'user_id'      => __( 'User ID', 'logical-forms' ),
			'form_version' => __( 'Form version', 'logical-forms' ),
		];
		$columns         = [];

		foreach ( $labels as $key => $label ) {
			$columns[ 'entry.' . $key ] = [
				'label'   => $label,
				'meta'    => $key,
				'default' => 'id' === $key || 'created_at' === $key,
			];
		}

		foreach ( Layout::ids( $form['definition']['layout'], null, false ) as $id ) {
			$ids = [ $id ];

			if ( 'section' === $form['definition']['fields'][ $id ]['type'] ) {
				$ids = Layout::ids( $form['definition']['layout'], $id, false );
			}

			foreach ( $ids as $field_id ) {
				$definition = $form['definition']['fields'][ $field_id ];

				if ( 'repeater' !== $definition['type'] && ! $this->fields->get( $definition['type'] ) ) {
					$label = $definition['settings']['admin_label'] ?? '';

					if ( '' === $label ) {
						$label = $definition['settings']['label'] ?? '';
					}

					if ( '' === $label ) {
						$label = $definition['type'];
					}

					$columns[ 'field.' . $field_id ] = [
						'label'   => $label . ' [#' . $field_id . ']',
						'field'   => $field_id,
						'input'   => '',
						'default' => true,
					];
					continue;
				}

				$field = 'repeater' === $definition['type']
					? $this->fields->for_saved_value( $field_id, $definition, $form )
					: $this->fields->create_from_saved( $field_id, $definition, $form );

				if ( is_wp_error( $field ) ) {
					/* translators: %d: field identity with an unavailable provider. */
					return new \WP_Error( 'logical_forms_export_provider', sprintf( __( 'Field #%d could not prepare its export columns. Check its field provider.', 'logical-forms' ), $field_id ) );
				}

				$this->instances[ $field_id ] = $field;

				foreach ( $field->get_export_columns() as $input => $label ) {
					$key             = 'field.' . $field_id . ( '' === (string) $input ? '' : '.' . $input );
					$columns[ $key ] = [
						'label'   => $field->get_admin_label() . ' [#' . $field_id . ']' . ( '' === (string) $input ? '' : ' / ' . $label . ' [' . $input . ']' ),
						'field'   => $field_id,
						'input'   => (string) $input,
						'default' => true,
					];
				}
			}
		}

		$columns = apply_filters( 'logical_forms_entry_export_columns', $columns, $form );

		if ( ! is_array( $columns ) || ! $columns ) {
			return $this->invalid();
		}

		foreach ( $columns as $key => $column ) {
			if ( ! is_string( $key ) || ! is_array( $column ) || ! is_string( $column['label'] ?? null ) ) {
				return $this->invalid();
			}
		}

		return $columns;
	}

	/**
	 * Write all matches to a caller-owned stream without headers or mutations.
	 *
	 * @param int      $form_id Form identity.
	 * @param array    $args Optional columns and protected query filters.
	 * @param resource $stream Writable caller-owned stream.
	 *
	 * @return array|\WP_Error Row/column counts or failure; caller owns partial output.
	 */
	public function run( int $form_id, array $args, $stream ) {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Reusable private buffer for one CSV record.
		$row_stream = fopen( 'php://temp', 'w+b' );

		if ( ! $row_stream ) {
			return $this->failed();
		}

		try {
			return $this->generate( $form_id, $args, $stream, $row_stream );
		} catch ( \Throwable $error ) {
			return $this->failed();
		} finally {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close only the exporter's own row buffer.
			fclose( $row_stream );
		}
	}

	/**
	 * Generate CSV while keeping extension errors inside the public result contract.
	 *
	 * @param int      $form_id    Saved form identity.
	 * @param array    $args       Columns and entry query.
	 * @param resource $stream     Caller-owned stream.
	 * @param resource $row_stream Reusable CSV encoding buffer.
	 *
	 * @return array|\WP_Error Counts or failure.
	 */
	private function generate( int $form_id, array $args, $stream, $row_stream ) {
		$form = $this->forms->get( $form_id );

		if ( is_wp_error( $form ) ) {
			return $form;
		}

		$allowed = [ 'columns', 'query' ];

		if ( array_diff( array_keys( $args ), $allowed ) || ! is_array( $args['query'] ?? [] ) || ! is_resource( $stream ) || 'stream' !== get_resource_type( $stream ) ) {
			return $this->invalid();
		}

		$mode = stream_get_meta_data( $stream )['mode'];

		if ( ! strpbrk( $mode, 'waxc+' ) ) {
			return $this->invalid();
		}

		$catalog = $this->catalog( $form );

		if ( is_wp_error( $catalog ) ) {
			return $catalog;
		}

		$defaults = [];

		foreach ( $catalog as $key => $column ) {
			if ( ! empty( $column['default'] ) ) {
				$defaults[] = $key;
			}
		}

		$selected = $args['columns'] ?? $defaults;

		if ( ! is_array( $selected ) || ! array_is_list( $selected ) || ! $selected ) {
			return $this->invalid();
		}

		$columns = [];

		foreach ( $selected as $key ) {
			if ( ! is_string( $key ) || ! isset( $catalog[ $key ] ) || isset( $columns[ $key ] ) ) {
				return $this->invalid();
			}

			$columns[ $key ] = $catalog[ $key ];
		}

		$paging  = [
			'form_id'  => $form_id,
			'orderby'  => 'id',
			'order'    => 'DESC',
			'page'     => 1,
			'per_page' => 1,
			'include'  => 'summary',
		];
		$query   = array_replace( $args['query'] ?? [], $paging );
		$initial = $this->entries->query( $query );

		if ( is_wp_error( $initial ) ) {
			return $initial;
		}

		if ( ! $initial['items'] ) {
			return new \WP_Error( 'logical_forms_export_empty', __( 'No entries match these filters.', 'logical-forms' ) );
		}

		$this->form_id       = $form_id;
		$query['id_through'] = $initial['items'][0]['id'];
		$query['id_after']   = $args['query']['id_after'] ?? 0;
		$query['order']      = 'ASC';
		$query['include']    = 'full';
		$query['per_page']   = 100;
		$headers             = array_column( $columns, 'label' );
		$count               = 0;

		if ( ! $this->write( $stream, "\xEF\xBB\xBF" ) || ! $this->csv_row( $stream, $row_stream, $headers ) ) {
			return $this->failed();
		}

		do {
			$batch = $this->entries->query( $query );

			if ( is_wp_error( $batch ) ) {
				return $batch;
			}

			foreach ( $batch['items'] as $entry ) {
				if ( $entry['id'] <= $query['id_after'] || $entry['id'] > $query['id_through'] || $entry['form_id'] !== $form_id ) {
					return $this->invalid();
				}

				$row     = [];
				$numeric = [];

				foreach ( $columns as $key => $column ) {
					$value = '';

					if ( isset( $column['meta'] ) ) {
						$value = $this->metadata( $entry, $column['meta'] );
					} elseif ( isset( $column['field'] ) && array_key_exists( $column['field'], $entry['field_values'] ) ) {
						$saved    = $entry['field_values'][ $column['field'] ];
						$instance = $this->instances[ $column['field'] ] ?? null;
						$value    = $instance ? $instance->get_export_value( $saved, $column['input'] ?? '' ) : Values::text( $saved );
					}

					$row[ $key ]     = apply_filters( 'logical_forms_entry_export_value', $value, $column, $entry, $form );
					$numeric[ $key ] = isset( $column['field'] ) && ( $this->instances[ $column['field'] ] ?? null ) instanceof Number;
				}

				$row = apply_filters( 'logical_forms_entry_export_row', $row, $entry, $columns, $form );

				if ( ! is_array( $row ) || array_keys( $row ) !== array_keys( $columns ) || ! $this->csv_row( $stream, $row_stream, $row, $numeric ) ) {
					return $this->failed();
				}

				$query['id_after'] = $entry['id'];
				++$count;
			}

			$more = count( $batch['items'] ) === 100;
		} while ( $more );

		return [
			'rows'    => $count,
			'columns' => count( $columns ),
		];
	}

	/**
	 * Convert stored entry metadata to plain, consistently dated cells.
	 *
	 * @param array  $entry Full entry.
	 * @param string $key Metadata key.
	 *
	 * @return string Scalar metadata.
	 */
	private function metadata( array $entry, string $key ): string {
		if ( 'created_at' === $key || 'updated_at' === $key ) {
			return get_date_from_gmt( $entry[ $key ], 'Y-m-d H:i:s' );
		}

		return (string) ( $entry[ $key ] ?? '' );
	}

	/**
	 * Quote cells after filters and neutralize spreadsheet formula prefixes.
	 *
	 * @param resource $stream          Writable stream.
	 * @param resource $row_stream      Reusable CSV encoding buffer.
	 * @param array    $row             Plain strings keyed by descriptors or numeric headings.
	 * @param array    $numeric_columns Provider-owned numeric columns.
	 *
	 * @return bool Complete CSV record written.
	 */
	private function csv_row( $stream, $row_stream, array $row, array $numeric_columns = [] ): bool {
		foreach ( $row as $key => &$value ) {
			if ( ! is_string( $value ) ) {
				return false;
			}

			$value     = html_entity_decode( $value, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
			$is_number = ! empty( $numeric_columns[ $key ] ) && 1 === preg_match( '/^-?(?:0|[1-9][0-9]*)(?:\.[0-9]+)?$/D', $value );

			if ( ! $is_number && preg_match( '/^(?:[\t\r\n]|[\x00-\x20]*[=+@-])/u', $value ) ) {
				$value = "'" . $value;
			}
		}

		unset( $value );

		if ( ! rewind( $row_stream ) ) {
			return false;
		}

		$bytes = fputcsv( $row_stream, array_values( $row ), ',', '"', '' );

		if ( false === $bytes || $bytes < 1 ) {
			return false;
		}

		// Replace only the final LF, preserving newlines inside quoted cells.
		$length = $bytes - 1;
		$record = stream_get_contents( $row_stream, $length, 0 );
		return false !== $record && strlen( $record ) === $length && $this->write( $stream, $record . "\r\n" );
	}

	/**
	 * Generate privately before sending any HTTP attachment headers.
	 *
	 * @param array $data Form identity and export arguments.
	 *
	 * @return \WP_Error Failure; successful downloads end the request.
	 */
	public function download( array $data ) {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Private temporary stream, spilled outside public uploads.
		$stream = fopen( 'php://temp/maxmemory:2097152', 'w+b' );

		if ( ! $stream ) {
			return $this->failed();
		}

		try {
			$result = $this->run( $data['form_id'], $data['args'], $stream );
			$result = is_wp_error( $result ) ? $result : $this->download_stream( $stream );
		} catch ( \Throwable $error ) {
			$result = $this->failed();
		} finally {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- This operation owns its temporary stream.
			fclose( $stream );
		}

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		exit;
	}

	/**
	 * Report invalid selections without writing any records.
	 *
	 * @return \WP_Error Argument error.
	 */
	private function invalid(): \WP_Error {
		return new \WP_Error( 'logical_forms_export_arguments', __( 'Choose valid export columns and filters.', 'logical-forms' ) );
	}

	/**
	 * Report stream or extension failures before the download starts.
	 *
	 * @return \WP_Error Generation error.
	 */
	private function failed(): \WP_Error {
		return new \WP_Error( 'logical_forms_export_write', __( 'The CSV could not be generated. Try a narrower date range or check export extensions.', 'logical-forms' ) );
	}
}
