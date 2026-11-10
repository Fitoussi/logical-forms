<?php
/**
 * Read-only header routing and escaping acceptance using recorded local fixtures.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Admin\Forms\Header as FormHeader;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'gmwdev.local' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	exit;
}

$fixture = json_decode( file_get_contents( LFORMS_PATH . '.cache/entries-admin-fixtures.json' ), true );
$form    = API::get_form( $fixture['forms'][0] );
$checks  = 0;
$assert  = static function ( bool $condition, string $label ) use ( &$checks ): void {
	if ( ! $condition ) {
		throw new RuntimeException( $label );
	}

	++$checks;
	echo 'PASS ' . $label . "\n";
};
$routes  = [
	'general',
	'appearance',
	'confirmations',
	'notifications',
];

foreach ( $routes as $section ) {
	parse_str( wp_parse_url( FormHeader::switch_url( $fixture['forms'][1], 'settings', $section ), PHP_URL_QUERY ), $query );
	$assert( $query['form_id'] === (string) $fixture['forms'][1] && 'settings' === $query['view'] && $section === ( $query['section'] ?? 'general' ), 'Equivalent settings destination: ' . $section );
	$assert( ! isset( $query['confirmation'] ) && ! isset( $query['notification'] ), 'Action instance identity is reset: ' . $section );
}

parse_str( wp_parse_url( FormHeader::switch_url( $fixture['forms'][1], 'entries' ), PHP_URL_QUERY ), $query );
$assert( 'logical-forms-entries' === $query['page'] && 'form' === $query['context'] && 3 === count( $query ), 'Entries starts a clean form-specific list' );
parse_str( wp_parse_url( FormHeader::switch_url( $fixture['forms'][1], 'build' ), PHP_URL_QUERY ), $query );
$assert( 'logical-forms-forms' === $query['page'] && ! isset( $query['view'] ), 'Builder destination uses its native editor route' );

// Rendering uses authorized metadata only; test hostile display text without saving it.
$form['title'] = '<script>alert("header")</script>';
ob_start();
FormHeader::render(
	$form,
	'settings',
	static function () use ( $form ): void {
		FormHeader::preview( $form['id'] );
	},
	'appearance'
);
$html = ob_get_clean();
$assert( ! str_contains( $html, '<script>alert' ) && str_contains( $html, '&lt;script&gt;' ), 'Identity and current switcher title are escaped' );
$assert( 2 === substr_count( $html, 'aria-label="Switch form"' ) && str_contains( $html, '<details class="logical-forms-form-switcher">' ), 'Switcher is native PHP-rendered details with named navigation' );
$assert( str_contains( $html, 'form_id=' . $fixture['forms'][1] ) && str_contains( $html, 'section=appearance' ), 'Other configured forms are linked without fetching their definitions' );
$assert( str_contains( $html, 'logical-forms-icon-preview' ) && str_contains( $html, 'target="_blank" rel="noopener"' ), 'Preview uses the shared decorative icon and safe new-tab link' );
$header = strstr( $html, '</header>', true );
$assert( is_string( $header ) && ! str_contains( $header, '<form ' ) && ! str_contains( $header, 'name=' ), 'Header adds no nested form or successful control to page-owned saves' );

ob_start();
FormHeader::save_button( true );
$button = ob_get_clean();
$assert( str_contains( $button, 'disabled=' ) && str_contains( $button, 'data-general-save-label' ) && str_contains( $button, 'aria-hidden="true"' ), 'Shared Save preserves an unavailable provider and decorative spinner' );
ob_start();
FormHeader::save_status( false, false );
$status = ob_get_clean();
$assert( str_contains( $status, 'aria-live="polite"></span>' ), 'Clean native pages emit an empty live status' );
ob_start();
FormHeader::save_status( true, false );
$status = ob_get_clean();
$assert( str_contains( $status, '>Changes saved</span>' ), 'Verified native success remains readable without JavaScript' );
ob_start();
FormHeader::save_status( true, true );
$status = ob_get_clean();
$assert( str_contains( $status, 'data-state="dirty"' ) && str_contains( $status, '>Unsaved changes</span>' ), 'Retained errors take precedence over success feedback' );

$heading = [
	'title'       => '<script>heading</script>',
	'description' => '<b>description</b>',
];
ob_start();
require LFORMS_PATH . 'templates/admin/form-settings-heading.php';
$html = ob_get_clean();
$assert( str_contains( $html, '&lt;script&gt;' ) && str_contains( $html, '&lt;b&gt;' ) && ! str_contains( $html, '<script>' ), 'Content heading escapes both plain text inputs' );
$assert( ! str_contains( $html, 'logical-forms-settings-heading-actions' ) && ! str_contains( $html, '<form' ), 'Ordinary heading has no action slot or nested form' );
$heading['actions'] = static function (): void {
	echo '<span data-heading-fixture>Trusted title action</span>';
};
ob_start();
require LFORMS_PATH . 'templates/admin/form-settings-heading.php';
$html = ob_get_clean();
$assert( 1 === substr_count( $html, 'data-heading-fixture' ) && str_contains( $html, 'logical-forms-settings-heading-actions' ), 'Optional title action renders exactly once' );

echo $checks . " header and heading checks passed without writes.\n";
