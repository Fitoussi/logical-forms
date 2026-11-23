<?php
/**
 * Shared presentation for logged-in users' frontend lists.
 *
 * @package LogicalForms
 */

namespace LogicalForms\Frontend;

use LogicalForms\UI\Icons;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Render consistent table headers, actions, and pagination.
 */
final class OwnerList {

	/**
	 * Enqueue the shared list stylesheet and icons.
	 *
	 * @return void
	 */
	public static function enqueue(): void {
		Icons::enqueue();
		$file = 'build/css/owner-list.min.css';
		wp_enqueue_style( 'logical-forms-owner-list', LFORMS_URL . $file, [ 'logical-forms-icons' ], LFORMS_VERSION . '-' . filemtime( LFORMS_PATH . $file ) );
	}

	/**
	 * Open a labelled table and its body.
	 *
	 * @param string $label Accessible table name.
	 * @param array  $columns Column labels in order.
	 * @return string Escaped table markup.
	 */
	public static function table_start( string $label, array $columns ): string {
		$html = '<table class="logical-forms-owner-list__table" role="table" aria-label="' . esc_attr( $label ) . '">'
			. '<thead role="rowgroup"><tr role="row">';

		foreach ( $columns as $column ) {
			$html .= '<th role="columnheader" scope="col">' . esc_html( $column ) . '</th>';
		}

		return $html . '</tr></thead><tbody role="rowgroup">';
	}

	/**
	 * Render a compact icon link with a visible tooltip and accessible name.
	 *
	 * @param string $url Link destination.
	 * @param string $label Translated, row-specific action label.
	 * @param string $icon Shared Logical Forms icon class.
	 * @return string Escaped action link.
	 */
	public static function action( string $url, string $label, string $icon ): string {
		return '<a href="' . esc_url( $url ) . '" title="' . esc_attr( $label ) . '" aria-label="' . esc_attr( $label ) . '">'
			. Icons::render( $icon ) . '</a>';
	}

	/**
	 * Show navigation when the list spans more than one page.
	 *
	 * @param string $label Accessible navigation name.
	 * @param int    $page Current page.
	 * @param string $previous Previous page URL, if any.
	 * @param string $next Next page URL, if any.
	 * @return string Escaped pagination markup or an empty string.
	 */
	public static function pagination( string $label, int $page, string $previous, string $next ): string {
		if ( '' === $previous && '' === $next ) {
			return '';
		}

		$html = '<nav class="logical-forms-owner-list__pagination" aria-label="' . esc_attr( $label ) . '">';

		if ( '' !== $previous ) {
			$html .= '<a href="' . esc_url( $previous ) . '" rel="prev">' . esc_html__( 'Previous', 'logical-forms' ) . '</a>';
		}

		$html .= '<span aria-current="page">' . esc_html( number_format_i18n( $page ) ) . '</span>';

		if ( '' !== $next ) {
			$html .= '<a href="' . esc_url( $next ) . '" rel="next">' . esc_html__( 'Next', 'logical-forms' ) . '</a>';
		}

		return $html . '</nav>';
	}
}
