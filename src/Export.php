<?php
/**
 * Shared download lifecycle for feature-owned exporters.
 *
 * @package LogicalForms
 */

namespace LogicalForms;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Keep HTTP output separate from each exporter's native data API.
 */
abstract class Export {

	/**
	 * Current configuration file envelope version.
	 *
	 * @var int
	 */
	public const FORMAT_VERSION = 1;

	/**
	 * Bounded configuration upload/download size.
	 *
	 * @var int
	 */
	public const MAX_BYTES = 1048576;

	/**
	 * Return the download filename.
	 *
	 * @return string Safe filename.
	 */
	abstract public function filename(): string;

	/**
	 * Identify the output format independently of its data source.
	 *
	 * @return string HTTP content type.
	 */
	public function content_type(): string {
		return 'application/json; charset=utf-8';
	}

	/**
	 * Encode configuration without sending headers or ending the request.
	 *
	 * @param array $data Prepared native bundle.
	 *
	 * @return string|\WP_Error JSON or encoding error.
	 */
	public function encode( array $data ) {
		$json = wp_json_encode( $data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );

		if ( false === $json || strlen( $json ) > self::MAX_BYTES ) {
			return new \WP_Error( 'logical_forms_export_size', __( 'The configuration file could not be encoded or exceeds the 1 MB limit. Export fewer forms.', 'logical-forms' ) );
		}

		return $json;
	}

	/**
	 * Write an already encoded result to a caller-owned stream.
	 *
	 * @param resource $stream Writable stream.
	 * @param string   $content Encoded output.
	 *
	 * @return bool Whether all bytes were written.
	 */
	public function write( $stream, string $content ): bool {
		$offset = 0;
		$length = strlen( $content );

		while ( $offset < $length ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Caller-owned download stream.
			$written = fwrite( $stream, substr( $content, $offset ) );

			if ( false === $written || 0 === $written ) {
				return false;
			}

			$offset += $written;
		}

		return true;
	}

	/**
	 * Download a prepared bundle after the request adapter authorizes its action.
	 *
	 * @param array $data Prepared export data.
	 *
	 * @return \WP_Error Error before output; successful downloads end the request.
	 */
	public function download( array $data ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return new \WP_Error( 'logical_forms_forbidden', __( 'You cannot export this configuration.', 'logical-forms' ) );
		}

		$content = $this->encode( $data );

		if ( is_wp_error( $content ) ) {
			return $content;
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Bounded private JSON download stream.
		$stream = fopen( 'php://temp', 'w+b' );

		if ( ! $stream ) {
			return new \WP_Error( 'logical_forms_export_stream', __( 'The download could not be prepared.', 'logical-forms' ) );
		}

		try {
			$result = $this->write( $stream, $content ) ? $this->download_stream( $stream ) : new \WP_Error( 'logical_forms_export_stream', __( 'The download could not be prepared.', 'logical-forms' ) );
		} finally {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close only this operation's stream.
			fclose( $stream );
		}

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		exit;
	}

	/**
	 * Send a complete private stream without owning or closing it.
	 *
	 * @param resource $stream Prepared seekable stream.
	 *
	 * @return true|\WP_Error Transfer result; caller closes the stream before exit.
	 */
	protected function download_stream( $stream ) {
		if ( ! current_user_can( 'manage_options' ) || headers_sent() || ! rewind( $stream ) ) {
			return new \WP_Error( 'logical_forms_export_stream', __( 'The download could not be started.', 'logical-forms' ) );
		}

		nocache_headers();
		header( 'Content-Type: ' . $this->content_type() );
		header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( $this->filename() ) . '"' );
		header( 'X-Content-Type-Options: nosniff' );
		fpassthru( $stream );
		return true;
	}
}
