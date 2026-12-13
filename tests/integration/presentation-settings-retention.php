<?php
/**
 * Verify Appearance and Pagination saves and transfer on isolated WordPress.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Admin\Forms\Settings\FormSettings;
use LogicalForms\Database\Installer;
use LogicalForms\Export\Forms as FormExport;
use LogicalForms\Forms\Appearance;
use LogicalForms\Forms\Definition;
use LogicalForms\Http\Routes;
use LogicalForms\Loader;
use LogicalForms\Settings\Schema;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'lf-presentation.test' !== wp_parse_url( home_url(), PHP_URL_HOST ) || ! current_user_can( 'manage_options' ) ) {
	throw new RuntimeException( 'Run as an administrator on the isolated presentation QA site.' );
}

global $wpdb;
$checks = 0;
$assert = static function ( bool $passed, string $message ) use ( &$checks ): void {
	if ( ! $passed ) {
		throw new RuntimeException( $message );
	}

	++$checks;
};
$ok     = static function ( $result ) {
	if ( is_wp_error( $result ) ) {
		throw new RuntimeException( $result->get_error_message() );
	}

	return $result;
};
$form   = $ok(
	API::create_form(
		[
			'title'  => 'Presentation settings QA',
			'status' => 'active',
		]
	)
);
$id     = $form['id'];

for ( $index = 0; $index < 2; ++$index ) {
	$form = $ok( API::add_field( $id, [ 'type' => 'text' ], [], $form['version'] ) )['form'];
}

$placement = [
	'kind'   => 'row',
	'before' => $form['definition']['layout']['rows'][1]['id'],
];
$form      = $ok( API::add_field( $id, [ 'type' => 'page_break' ], $placement, $form['version'] ) )['form'];
$settings  = [
	'appearance' => [
		'preset' => 'soft',
		'accent' => '#246546',
	],
	'pagination' => [
		'first_page_title' => 'Start here',
		'progress'         => 'bar',
	],
];
$form      = $ok( API::update_form_settings( $id, [ 'settings' => $settings ], $form['version'] ) );
$document  = $form['definition'];
$unused    = [
	'appearance' => [ 'qa_unused_appearance' => [ 'value' => '<style>qa-only</style>' ] ],
	'pagination' => [ 'qa_unused_pagination' => null ],
];

foreach ( $unused as $section => $values ) {
	$document['settings'][ $section ] += $values;
}

// Model a saved form with extra keys that the current editors do not declare.
$assert( 1 === $wpdb->update( Installer::table(), [ 'definition' => Definition::json( $document ) ], [ 'id' => $id ] ), 'Seed the unused values on the disposable form.' );
$form            = $ok( API::get_form( $id ) );
$check_retention = static function ( array $form ) use ( $unused, $assert ): void {
	foreach ( $unused as $section => $values ) {
		$saved = $form['definition']['settings'][ $section ];
		$assert( $values === array_intersect_key( $saved, $values ), "Preserve the exact unused values for $section." );
	}
};
$check_retention( $form );
$assert( $document['settings'] === $ok( API::get_form_settings( $id ) )['settings'], 'Trusted PHP settings remain readable with unused saved keys.' );
$model = $ok( API::get_form_object( $id ) );
$pages = $ok( $model->get_pages() );
$assert( 2 === count( $pages ) && 'Start here' === $pages[0]['title'], 'The saved form still derives its two pages.' );
$assert( is_string( $ok( Loader::renderer()->preview( $id, true ) ) ), 'The saved Appearance preview still renders.' );

$editor          = new FormSettings( 'appearance' );
$_GET['form_id'] = (string) $id;
$view            = $ok( $editor->load() )['data'];
$assert( '#246546' === $view['values']['accent'], 'The Appearance page loads the saved control values.' );
$native = [
	'form_id'  => (string) $id,
	'version'  => (string) $form['version'],
	'nonce'    => wp_create_nonce( 'lforms_appearance:' . $id ),
	'complete' => '1',
	'settings' => array_replace(
		array_intersect_key( $view['values'], Appearance::fields() ),
		[ 'font_size' => '18' ]
	),
];
$form   = $ok( $editor->process( $native, $id ) );
$assert( 18 === $form['definition']['settings']['appearance']['font_size'], 'The native Appearance Save stores a typed control value.' );
$check_retention( $form );
$assert( is_wp_error( $editor->process( $native, $id ) ), 'The Appearance editor rejects a stale save.' );
$native['version']               = (string) $form['version'];
$native['settings']['qa_forged'] = 'new';
$assert( is_wp_error( $editor->process( $native, $id ) ), 'The native editor rejects a forged control.' );

$builder_save = static function ( array $form, array $definition ): WP_REST_Response {
	$request = new WP_REST_Request( 'PUT', '/' . Routes::API_NAMESPACE . '/forms/' . $form['id'] );
	$body    = [
		'version'    => $form['version'],
		'definition' => $definition,
	];
	$request->set_header( 'Content-Type', 'application/json' );
	$request->set_body( wp_json_encode( $body ) );
	return rest_do_request( $request );
};
$definition = $form['definition'];
$definition['settings']['pagination']['first_page_title'] = 'Updated first page';
$response   = $builder_save( $form, $definition );
$assert( 200 === $response->get_status(), 'Builder Save accepts an unchanged unused key echoed in the draft.' );
$assert( 409 === $builder_save( $form, $definition )->get_status(), 'Builder Save rejects a stale version.' );
$form       = $ok( API::get_form( $id ) );
$assert( 'Updated first page' === $form['definition']['settings']['pagination']['first_page_title'], 'Builder Save persists the new first-page title.' );
$check_retention( $form );
$assert( $response->get_data()['version'] === $form['version'], 'The builder response has the current edit version.' );

$definition = $form['definition'];
unset( $definition['settings']['pagination']['qa_unused_pagination'], $definition['settings']['appearance']['qa_unused_appearance'] );
$definition['settings']['pagination']['next_label'] = 'Continue to details';
$assert( 200 === $builder_save( $form, $definition )->get_status(), 'Builder Save accepts a draft omitting unused keys.' );
$form = $ok( API::get_form( $id ) );
$check_retention( $form );

$invalid = [
	'appearance' => [
		'font_size'            => 25,
		'qa_unused_appearance' => 'changed',
	],
	'pagination' => [
		'show_page_titles'     => '1',
		'qa_unused_pagination' => 'changed',
	],
];

foreach ( $invalid as $section => $values ) {
	$values['qa_forged'] = 'new';

	foreach ( $values as $key => $value ) {
		$definition = $form['definition'];
		$definition['settings'][ $section ][ $key ] = $value;
		$assert( 400 === $builder_save( $form, $definition )->get_status(), "Builder Save rejects $section.$key." );
		$assert( $form === $ok( API::get_form( $id ) ), 'A rejected save leaves the form and version untouched.' );
	}
}

$assert( is_wp_error( Schema::values( [ 'qa_forged' => 'new' ], [] ) ), 'Schema::values() still rejects an undeclared setting.' );
$admin = get_current_user_id();
wp_set_current_user( 0 );
$public = $ok( Loader::forms()->get_public( $id ) );
$html   = $ok( Loader::renderer()->render( $id ) );
$assert( ! isset( $public['definition']['settings']['appearance']['qa_unused_appearance'] ) && ! array_key_exists( 'qa_unused_pagination', $public['definition']['settings']['pagination'] ), 'The visitor projection omits both unused keys.' );
$assert( str_contains( $html, 'Updated first page' ) && str_contains( $html, 'Continue to details' ) && ! str_contains( $html, 'qa_unused' ), 'Visitor markup uses the saved edits without exposing unused data.' );

wp_set_current_user( $admin );
$definition = $form['definition'];
unset( $definition['settings']['pagination'] );
$assert( 200 === $builder_save( $form, $definition )->get_status(), 'A complete save can omit the optional Pagination block.' );
$form = $ok( API::get_form( $id ) );
$check_retention( $form );

$exporter = new FormExport( Loader::forms() );
$json     = $ok( $exporter->encode( $ok( API::export_forms( [ $id ] ) ) ) );
$bundle   = json_decode( $json, true, 64, JSON_THROW_ON_ERROR );
$assert( $form['definition'] === $bundle['forms'][0]['definition'], 'Export retains current and unused presentation settings in JSON.' );
$review = $ok( API::inspect_form_import( $bundle ) )['forms'][0];
$assert( [] === $review['errors'] && $form['definition'] === $review['candidate']['definition'], 'Review accepts the exported presentation settings without losing unused values.' );
$result = $ok( API::import_forms( $bundle ) );
$assert( [] === $result['failed'] && isset( $result['created'][0] ), 'Import saves the exported two-page form.' );
$copy = $ok( API::get_form( $result['created'][0]['id'] ) );
$assert( $id !== $copy['id'] && $form['definition'] === $copy['definition'], 'The independent copy stores the exact current and unused settings.' );
$assert( $form === $ok( API::get_form( $id ) ), 'Import leaves the original form intact.' );

$invalid_imports = [
	'appearance' => [ 'font_size' => 25 ],
	'pagination' => [
		'show_page_titles' => '1',
		'Invalid-key'      => 'Invalid unused key',
	],
];
$before = $ok( API::query_forms() )['total'];

foreach ( $invalid_imports as $section => $settings ) {
	foreach ( $settings as $key => $value ) {
		$bad = $bundle;
		$bad['forms'][0]['definition']['settings'][ $section ][ $key ] = $value;
		$review = $ok( API::inspect_form_import( $bad ) )['forms'][0];
		$result = $ok( API::import_forms( $bad ) );
		$assert( $review['errors'] && [] === $result['created'] && isset( $result['failed'][0] ) && $before === $ok( API::query_forms() )['total'], "Invalid $section.$key blocks review and import." );
	}
}

$invalidate = static function ( array $candidate ): array {
	$candidate['definition']['settings']['pagination']['progress'] = 'unsupported';
	return $candidate;
};
add_filter( 'logical_forms_form_before_save', $invalidate );

try {
	$result = $ok( API::import_forms( $bundle ) );
	$assert( [] === $result['created'] && isset( $result['failed'][0] ) && $before === $ok( API::query_forms() )['total'], 'The writer revalidates current Pagination settings after review.' );
} finally {
	remove_filter( 'logical_forms_form_before_save', $invalidate );
}

WP_CLI::success( "Presentation settings retention: $checks checks passed." );
