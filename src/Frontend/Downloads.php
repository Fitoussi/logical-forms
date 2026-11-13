<?php
/**
 * Native downloads for committed Logical Forms uploads.
 *
 * @package LogicalForms\Frontend
 */

namespace LogicalForms\Frontend;

use LogicalForms\Uploads;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Serve retained files by opaque link without exposing the private directory.
 */
final class Downloads {

	/**
	 * Handle downloads before the theme or attachment redirects emit output.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'template_redirect', [ $this, 'serve' ], -1 );
	}

	/**
	 * Verify committed ownership and stream with bounded memory, including no-JS GETs.
	 *
	 * @return void
	 */
	public function serve(): void {
		if ( ! isset( $_GET['logical_forms_file'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only bearer downloads intentionally have no user session or nonce.

			if ( is_attachment() && Uploads::hidden_attachment( get_queried_object_id() ) ) {
				$this->not_found();
			}

			return;
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Token is a per-file bearer credential, not a browser submission nonce.
		$id      = isset( $_GET['logical_forms_file'] ) && is_string( $_GET['logical_forms_file'] ) ? sanitize_text_field( wp_unslash( $_GET['logical_forms_file'] ) ) : '';
		$token   = isset( $_GET['key'] ) && is_string( $_GET['key'] ) ? sanitize_text_field( wp_unslash( $_GET['key'] ) ) : '';
		$method  = isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : '';
		$methods = [
			'GET',
			'HEAD',
		];
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		if ( ! preg_match( '/^[1-9][0-9]*$/D', $id ) || ! preg_match( '/^[a-f0-9]{64}$/D', $token ) || ! in_array( $method, $methods, true ) ) {
			$this->not_found();
		}

		$file   = Uploads::download( (int) $id, $token );
		$stream = $file ? fopen( $file['path'], 'rb' ) : false; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Stream an already validated local file without loading it into memory.

		if ( ! $stream ) {
			$this->not_found();
		}

		$stat = fstat( $stream );

		if ( false === $stat ) {
			fclose( $stream ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close the owned streaming handle.
			$this->not_found();
		}

		while ( ob_get_level() ) {
			ob_end_clean();
		}

		nocache_headers();
		status_header( 200 );
		header( 'Cache-Control: private, no-store, max-age=0' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'X-Robots-Tag: noindex, nofollow' );
		header( 'Referrer-Policy: no-referrer' );
		header( 'Content-Type: application/octet-stream' );
		header( 'Content-Length: ' . $stat['size'] );
		header( 'Content-Disposition: attachment; filename="download"; filename*=UTF-8\'\'' . rawurlencode( $file['name'] ) );

		if ( 'HEAD' !== $method ) {
			while ( ! feof( $stream ) && ! connection_aborted() ) {
				$chunk = fread( $stream, 65536 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread -- Bounded local streaming, not a full-file read.

				if ( false === $chunk ) {
					break;
				}

				echo $chunk; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Deliberately emit validated file bytes as an attachment, never HTML.
				flush();
			}
		}

		fclose( $stream ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close the owned streaming handle.
		exit;
	}

	/**
	 * Return the same response for unknown files, temporary files and invalid links.
	 *
	 * @return never
	 */
	private function not_found(): void {
		nocache_headers();
		header( 'Cache-Control: private, no-store, max-age=0' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'X-Robots-Tag: noindex, nofollow' );
		wp_die( esc_html__( 'File not found.', 'logical-forms' ), '', [ 'response' => 404 ] );
		exit;
	}
}
