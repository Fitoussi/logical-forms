<?php
/**
 * Exercise selection contracts and builder configuration on owned disposable data.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Loader;
use LogicalForms\Fields\Field;
use LogicalForms\Admin\Forms\Builder\FormBuilder;
use LogicalForms\Database\Installer;

use function LogicalForms\Tests\javascript_fixture_path;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || ( ! defined( 'LFORMS_JS_FIXTURE_ROOT' ) && 'gmwdev.local' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) ) {
	exit;
}

require_once dirname( __DIR__ ) . '/support/JavaScriptFixtures.php';

$directory = dirname( javascript_fixture_path( '.cache/editor-batch/fixture.json' ) ) . '/';
$path = $directory . 'fixture.json';
$mode = getenv( 'LFORMS_EDITOR_QA_MODE' );
$checks = [];
$assert = static function ( $valid, $message ) use ( &$checks ): void {
	if ( ! $valid ) {
		throw new RuntimeException( $message );
	}

	$checks[] = $message;
};
$ok = static function ( $result ) {
	if ( is_wp_error( $result ) ) {
		throw new RuntimeException( $result->get_error_code() . ': ' . $result->get_error_message() );
	}

	return $result;
};

if ( 'setup' === $mode ) {
	if ( file_exists( $path ) ) {
		throw new RuntimeException( 'Fixture already exists.' );
	}

	$form = $ok( API::create_form( [ 'title' => 'Editor batch QA 2026-10-31' ] ) );
	file_put_contents( $path, wp_json_encode( [ 'form_id' => $form['id'] ] ) );
	$definition = $form['definition'];
	$definition['actions']['items'][2]['enabled'] = false;
	$form = $ok( API::update_form( $form['id'], [ 'definition' => $definition ], $form['version'] ) );
	$types = [ 'checkboxes', 'multiselect', 'content', 'name' ];

	foreach ( $types as $type ) {
		$settings = [];

		if ( 'checkboxes' === $type || 'multiselect' === $type ) {
			$settings = [
				'min_selections' => '2',
				'max_selections' => '2',
			];
		}

		$result = $ok( API::add_field( $form['id'], [
			'type'     => $type,
			'settings' => $settings,
		], [], $form['version'] ) );
		$form = $result['form'];
	}

	$page = $ok( wp_insert_post( [
		'post_type'    => 'page',
		'post_status'  => 'publish',
		'post_title'   => 'Editor batch QA',
		'post_name'    => 'lforms-editor-qa-' . wp_generate_password( 8, false, false ),
		'post_content' => '[logical_forms id="' . $form['id'] . '"]',
	], true ) );
	file_put_contents( $path, wp_json_encode( [
		'form_id' => $form['id'],
		'page'    => $page,
		'url'     => get_permalink( $page ),
	] ) );
	echo file_get_contents( $path );
	return;
}

$fixture = json_decode( file_get_contents( $path ), true );
$form = $ok( API::get_form( $fixture['form_id'] ) );

if ( 'Editor batch QA 2026-10-31' !== $form['title'] || ! empty( $fixture['cleaned'] ) ) {
	throw new RuntimeException( 'Fixture ownership check failed.' );
}

if ( 'cleanup' === $mode ) {
	global $wpdb;
	$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE form_id=%d', Installer::entries_table(), $form['id'] ) );

	foreach ( $ids as $id ) {
		$entry = $ok( API::get_entry( (int) $id ) );
		$ok( API::delete_entry( (int) $id, $entry['version'] ) );
	}

	if ( isset( $fixture['page'] ) ) {
		wp_delete_post( $fixture['page'], true );
	}

	if ( false === $wpdb->delete( Installer::table(), [ 'id' => $form['id'] ] ) ) {
		throw new RuntimeException( 'Cannot remove the editor fixture form.' );
	}

	$fixture['cleaned'] = true;
	file_put_contents( $path, wp_json_encode( $fixture ) );
	echo 'Owned editor fixtures removed.';
	return;
}

$types = [ 'checkboxes', 'multiselect' ];
$vectors = [];

foreach ( $types as $type ) {
	$field = $ok( Loader::fields()->create( 1, [
		'type'     => $type,
		'settings' => [
			'min_selections' => '2',
			'max_selections' => '2',
		],
	] ) );
	$cases = [
		[ [], '' ],
		[ [ 'first' ], 'logical_forms_min_selections' ],
		[ [ 'first', 'second' ], '' ],
		[ [ 'first', 'second', 'third' ], 'logical_forms_max_selections' ],
		[ [ 'first', 'first' ], 'logical_forms_min_selections' ],
		[ [ 'forged' ], 'logical_forms_choice_invalid' ],
	];

	foreach ( $cases as $case ) {
		$result = $field->process( $case[0] );
		$code = is_wp_error( $result ) ? $result->get_error_code() : '';
		$assert( $code === $case[1], $type . ' validates ' . wp_json_encode( $case[0] ) );
		$vectors[] = [ $field->get_validation_options(), $case[0], $case[1] ];
	}

	$invalid_settings = [
		[ 'min_selections' => '-1' ],
		[ 'max_selections' => '1.5' ],
		[
			'min_selections' => '3',
			'max_selections' => '2'
		],
		[ 'min_selections' => '4' ],
		[
			'required'       => true,
			'max_selections' => '0'
		],
		[
			'min_selections' => '2',
			'defaults'       => [ 'first' ]
		],
		[
			'max_selections' => '1',
			'defaults'       => [ 'first', 'second' ]
		],
	];

	foreach ( $invalid_settings as $settings ) {
		$assert( is_wp_error( Loader::fields()->create( 1, [
			'type'     => $type,
			'settings' => $settings
		] ) ), $type . ' rejects settings ' . wp_json_encode( $settings ) );
	}

	$required = $ok( Loader::fields()->create( 1, [
		'type'     => $type,
		'settings' => [
			'required'         => true,
			'required_message' => 'Choose an option.'
		]
	] ) );
	$assert( 'Choose an option.' === $required->process( [] )->get_error_message(), $type . ' retains Required semantics' );
	$custom = $ok( Loader::fields()->create( 1, [
		'type'     => $type,
		'settings' => [
			'max_selections'  => '1',
			'invalid_message' => 'Choose fewer.'
		]
	] ) );
	$assert( 'Choose fewer.' === $custom->process( [ 'first', 'second' ] )->get_error_message(), $type . ' honors custom invalid message' );
	$zero = $ok( Loader::fields()->create( 1, [
		'type'     => $type,
		'settings' => [
			'min_selections' => '1',
			'choices'        => [
				[
					'label' => 'Zero',
					'value' => '0'
				],
			],
		]
	] ) );
	$assert( ! is_wp_error( $zero->process( [ '0' ] ) ), $type . ' counts zero as a value' );
	$assert( ! is_wp_error( Loader::fields()->create( 1, [
		'type'     => $type,
		'settings' => [
			'required'       => true,
			'min_selections' => '2'
		]
	] ) ), $type . ' allows empty defaults on a Required field' );
}

$invalid = API::create_entry( $form['id'], [ 1 => [ 'first' ] ], $form['version'] );
$assert( is_wp_error( $invalid ), 'Entry creation rejects an under-limit selection' );
$entry = $ok( API::create_entry( $form['id'], [
	1 => [ 'first', 'second' ],
	2 => [ 'first', 'second' ]
], $form['version'] ) );
$assert( [ 'first', 'second' ] === $entry['field_values'][1], 'Stored values retain the existing string-list contract' );
$rejected_edit = API::update_entry( $entry['id'], [ 'field_values' => [ 1 => [ 'third' ] ] ], $entry['version'], $form['version'] );
$assert( is_wp_error( $rejected_edit ), 'Answer editing rejects a count below the current minimum' );
$assert( [ 'first', 'second' ] === $ok( API::get_entry( $entry['id'] ) )['field_values'][1], 'Rejected answer edits preserve saved values' );
$stale = API::create_entry( $form['id'], [], $form['version'] - 1 );
$assert( is_wp_error( $stale ), 'Stale form versions remain rejected' );
$assert( is_wp_error( API::update_field( $form['id'], 1, [ 'settings' => [ 'max_selections' => '1' ] ], $form['version'] - 1 ) ), 'Stale field patches remain rejected' );
$assert( ! isset( $ok( Loader::fields()->create( 1, [ 'type' => 'radio' ] ) )->get_settings_fields()['min_selections'] ), 'Single choice fields do not gain selection limits' );

wp_register_script( 'logical-forms-form-builder', '', [], false, true );
$builder = new FormBuilder( Loader::fields(), Loader::forms() );
ob_start();
$builder->render( [ 'data' => [ 'form' => $form ] ] );
$html = ob_get_clean();
$script = implode( "\n", wp_scripts()->get_data( 'logical-forms-form-builder', 'before' ) );
file_put_contents( $directory . 'builder.html', $html );
file_put_contents( $directory . 'config.js', $script );
file_put_contents( $directory . 'vectors.json', wp_json_encode( $vectors ) );
file_put_contents( $directory . 'frontend.html', $ok( Loader::renderer()->render( $form['id'] ) ) );
\LogicalForms\Frontend\Renderer::localize_validation();
file_put_contents( $directory . 'frontend-config.js', wp_scripts()->get_data( 'logical-forms-frontend', 'data' ) );
$assert( ! str_contains( $html, 'data-drag-config=' ) && str_contains( $html, 'data-builder-config=' ), 'The builder root carries only a small configuration key' );
$assert( 4 === substr_count( $html, '<template data-builder-field-preview=' ) && 4 === substr_count( $html, '<template data-builder-field-options=' ), 'Each saved field has inert PHP preview and settings templates' );
$assert( str_contains( $script, 'window.logicalFormsBuilderConfig' ) && ! str_contains( $script, '<template' ), 'WordPress script data contains configuration without HTML templates' );

// Compare the same held owner-form configuration without reading or writing it again.
$before_path = $directory . 'builder-before.html';

if ( file_exists( $before_path ) ) {
	$before = file_get_contents( $before_path );
	preg_match( '/data-drag-config="([^"]+)"/', $before, $match );
	$old_config = json_decode( html_entity_decode( $match[1], ENT_QUOTES, 'UTF-8' ), true );
	wp_scripts()->add_data( 'logical-forms-form-builder', 'before', [] );
	ob_start();
	$builder->render( [ 'data' => [ 'form' => $old_config['form'] ] ] );
	$after = ob_get_clean();
	$after_script = implode( "\n", wp_scripts()->get_data( 'logical-forms-form-builder', 'before' ) );
	file_put_contents( $directory . 'size-results.json', wp_json_encode( [
		'before_html_bytes'      => strlen( $before ),
		'before_attribute_bytes' => strlen( $match[1] ),
		'after_html_bytes'       => strlen( $after ),
		'after_script_bytes'     => strlen( $after_script ),
		'after_total_bytes'      => strlen( $after ) + strlen( $after_script ),
	], JSON_PRETTY_PRINT ) );
	$assert( strlen( $after ) + strlen( $after_script ) < strlen( $before ), 'The same held form has a smaller uncompressed builder payload' );
}

$unsafe_form = $form;
$unsafe_form['title'] = '</script><script>alert("unsafe")</script>';
wp_scripts()->add_data( 'logical-forms-form-builder', 'before', [] );
ob_start();
$builder->render( [ 'data' => [ 'form' => $unsafe_form ] ] );
ob_end_clean();
$unsafe_script = implode( "\n", wp_scripts()->get_data( 'logical-forms-form-builder', 'before' ) );
$assert( ! str_contains( $unsafe_script, '</script>' ) && str_contains( $unsafe_script, '\\u003C' ), 'Inline configuration escapes HTML/script boundaries' );
file_put_contents( $directory . 'php-results.json', wp_json_encode( $checks, JSON_PRETTY_PRINT ) );
echo count( $checks ) . " editor/selection PHP checks passed.\n";
