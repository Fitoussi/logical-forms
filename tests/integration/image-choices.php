<?php
/**
 * Image Choices acceptance using disposable forms, entries and media only.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Loader;
use LogicalForms\Database\Installer;
use LogicalForms\Admin\Forms\Builder\FormBuilder;

use function LogicalForms\Tests\javascript_fixture_path;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || ( ! defined( 'LFORMS_JS_FIXTURE_ROOT' ) && 'gmwdev.local' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) ) {
	exit;
}

require_once dirname( __DIR__ ) . '/support/JavaScriptFixtures.php';

umask( 0077 );
$directory = dirname( javascript_fixture_path( '.cache/image-choices/fixture.json' ) ) . '/';
$path = $directory . 'fixture.json';
$mode = getenv( 'LFORMS_IMAGE_QA_MODE' );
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
	if ( file_exists( $path ) && empty( json_decode( file_get_contents( $path ), true )['cleaned'] ) ) {
		throw new RuntimeException( 'Fixture already exists.' );
	}

	$form = $ok( API::create_form( [ 'title' => 'Image Choices QA 2026-10-31' ] ) );
	$fixture = [
		'form_id' => $form['id'],
		'media'   => [],
	];
	file_put_contents( $path, wp_json_encode( $fixture ) );
	$definition = $form['definition'];
	$definition['actions']['items'][2]['enabled'] = false;
	$form = $ok( API::update_form( $form['id'], [ 'definition' => $definition ], $form['version'] ) );
	require_once ABSPATH . 'wp-admin/includes/image.php';

	$colors = [
		'blue',
		'orange',
	];

	foreach ( $colors as $color ) {
		$image = imagecreatetruecolor( 120, 120 );
		$fill = 'blue' === $color ? imagecolorallocate( $image, 55, 95, 155 ) : imagecolorallocate( $image, 205, 75, 35 );
		imagefill( $image, 0, 0, $fill );
		ob_start();
		imagepng( $image );
		$bytes = ob_get_clean();
		$upload = wp_upload_bits( 'lforms-image-qa-' . $form['id'] . '-' . $color . '.png', null, $bytes );

		if ( $upload['error'] ) {
			throw new RuntimeException( $upload['error'] );
		}

		$id = $ok( wp_insert_attachment( [
			'post_title'     => 'Image Choices QA ' . $color,
			'post_mime_type' => 'image/png',
		], $upload['file'], 0, true ) );
		wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $upload['file'] ) );
		$fixture['media'][] = $id;
		file_put_contents( $path, wp_json_encode( $fixture ) );
	}

	$choices = [
		[
			'label'    => 'Blue & calm',
			'value'    => '0',
			'image_id' => $fixture['media'][0],
		],
		[
			'label'    => 'Orange',
			'value'    => 'orange',
			'image_id' => $fixture['media'][1],
		],
		[
			'label'    => 'Text fallback',
			'value'    => 'fallback',
			'image_id' => 0,
		],
	];
    $selections = [
		'single',
		'multiple',
	];

	foreach ( $selections as $selection ) {
		$added = $ok( API::add_field( $form['id'], [
			'type'     => 'image_choices',
			'settings' => [
				'label'          => ucfirst( $selection ) . ' image choices',
				'selection_mode' => $selection,
				'choices'        => $choices,
				'defaults'       => 'single' === $selection ? [ '0' ] : [ '0', 'orange' ],
				'required'       => true,
				'show_labels'    => 'single' === $selection,
				'min_selections' => 'multiple' === $selection ? '2' : '',
				'max_selections' => 'multiple' === $selection ? '2' : '',
			],
		], [], $form['version'] ) );
		$form = $added['form'];
	}

	$page = $ok( wp_insert_post( [
		'post_type'    => 'page',
		'post_status'  => 'publish',
		'post_title'   => 'Image Choices QA ' . $form['id'],
		'post_name'    => 'lforms-image-qa-' . $form['id'],
		'post_content' => '[logical_forms id="' . $form['id'] . '"]',
	], true ) );
	$fixture['page'] = $page;
	$fixture['url'] = get_permalink( $page );

	if ( ! defined( 'LFORMS_JS_FIXTURE_ROOT' ) ) {
		$admins = get_users( [ 'role' => 'administrator' ] );
		$user = $admins[0];
		$expiration = time() + HOUR_IN_SECONDS;
		$fixture['user_id'] = $user->ID;
		$fixture['session'] = WP_Session_Tokens::get_instance( $user->ID )->create( $expiration );
		$fixture['cookies'] = [
			[
				'name'     => LOGGED_IN_COOKIE,
				'value'    => wp_generate_auth_cookie( $user->ID, $expiration, 'logged_in', $fixture['session'] ),
				'domain'   => 'gmwdev.local',
				'path'     => '/',
				'httpOnly' => true,
				'secure'   => true,
			],
			[
				'name'     => SECURE_AUTH_COOKIE,
				'value'    => wp_generate_auth_cookie( $user->ID, $expiration, 'secure_auth', $fixture['session'] ),
				'domain'   => 'gmwdev.local',
				'path'     => '/wp-admin',
				'httpOnly' => true,
				'secure'   => true,
			],
		];
	}

	file_put_contents( $path, wp_json_encode( $fixture ) );
	echo 'Disposable form ' . $form['id'] . ' and owned media/page created.';
	return;
}

$fixture = json_decode( file_get_contents( $path ), true );
$form = $ok( API::get_form( $fixture['form_id'] ) );

if ( 'Image Choices QA 2026-10-31' !== $form['title'] || ! empty( $fixture['cleaned'] ) ) {
	throw new RuntimeException( 'Fixture ownership check failed.' );
}

if ( 'cleanup' === $mode ) {
	global $wpdb;
	$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE form_id=%d', Installer::entries_table(), $form['id'] ) );

	foreach ( $ids as $id ) {
		$entry = $ok( API::get_entry( (int) $id ) );
		$ok( API::delete_entry( (int) $id, $entry['version'] ) );
	}

	foreach ( $fixture['media'] as $id ) {
		wp_delete_attachment( $id, true );
	}

	if ( isset( $fixture['page'] ) ) {
		wp_delete_post( $fixture['page'], true );
	}

	if ( isset( $fixture['session'] ) ) {
		WP_Session_Tokens::get_instance( $fixture['user_id'] )->destroy( $fixture['session'] );
	}

	if ( false === $wpdb->delete( Installer::table(), [ 'id' => $form['id'] ] ) ) {
		throw new RuntimeException( 'Cannot remove the Image Choices fixture form.' );
	}

	unset( $fixture['session'], $fixture['cookies'] );
	$fixture['cleaned'] = true;
	file_put_contents( $path, wp_json_encode( $fixture ) );
	echo 'Owned Image Choices fixtures removed.';
	return;
}

$registry = Loader::fields();
$current_user = get_current_user_id();
wp_set_current_user( 0 );
$denied = API::update_form( $form['id'], [], $form['version'] );
wp_set_current_user( $current_user );
$assert( is_wp_error( $denied ) && 'logical_forms_forbidden' === $denied->get_error_code(), 'Unauthenticated management remains forbidden' );
$single = $ok( $registry->create( 1, $form['definition']['fields'][1] ) );
$multiple = $ok( $registry->create( 2, $form['definition']['fields'][2] ) );
$assert( [] === $registry->errors(), 'All providers register successfully' );
$assert( 'string_list' === $single->definition()['value_type'] && [ '0' ] === $single->default_value(), 'Single image selection has a stable list value including zero' );
$assert( [ '0' ] === $ok( $single->process( [ '0', '0' ], $form ) )['value'], 'Duplicate request identities canonicalize as shared choices' );
$assert( is_wp_error( $single->process( [], $form ) ), 'Required single selections reject empty values' );
$assert( is_wp_error( $single->process( [ '0', 'orange' ], $form ) ), 'PHP rejects forged multiple selections in single mode' );
$assert( is_wp_error( $single->process( '0', $form ) ), 'Entry API requires the declared list shape' );
$assert( is_wp_error( $single->process( [ 'unknown' ], $form ) ), 'Unknown choices fail shared membership validation' );
$assert( is_wp_error( $multiple->process( [ '0' ], $form ) ), 'PHP enforces the multiple-selection minimum' );
$assert( is_wp_error( $multiple->process( [ '0', 'orange', 'fallback' ], $form ) ), 'PHP enforces the multiple-selection maximum' );
$assert( 2 === count( $ok( $multiple->process( [ 'orange', '0' ], $form ) )['query_values'] ), 'Each selected identity gets an existing text index descriptor' );
$bad_images = [ -1, '4', null, false, [], 1.5 ];

foreach ( $bad_images as $image ) {
	$field = $form['definition']['fields'][1];
	$field['settings']['choices'][0]['image_id'] = $image;
	$assert( is_wp_error( $registry->create( 1, $field ) ), 'Invalid image metadata fails: ' . wp_json_encode( $image ) );
}

$field = $form['definition']['fields'][1];
$field['settings']['defaults'] = [ '0', 'orange' ];
$assert( is_wp_error( $registry->create( 1, $field ) ), 'Single mode rejects multiple configured defaults' );
$field['settings']['selection_mode'] = 'multiple';
$assert( ! is_wp_error( $registry->create( 1, $field ) ), 'Multiple mode supports multiple defaults' );
$field['settings']['choices'][0]['image_id'] = $fixture['page'];
$assert( is_wp_error( $registry->create( 1, $field ) ), 'Existing non-image posts cannot be configured as images' );
$field['settings']['choices'][0]['image_id'] = 2147483000;
$field['settings']['show_labels'] = false;
$missing = $ok( $registry->create( 1, $field ) );
$missing_html = $missing->render( [ '0' ], [ 'form_id' => $form['id'] ] );
$assert( ! str_contains( $missing_html, 'data-choice-image-id="2147483000"' ) && str_contains( $missing_html, 'Blue &amp; calm' ), 'Missing attachments keep usable text choices' );
$html = $ok( Loader::renderer()->render( $form['id'] ) );
$assert( str_contains( $html, 'type="radio"' ) && str_contains( $html, 'type="checkbox"' ), 'Both modes use native inputs' );
$assert( str_contains( $html, 'logical_forms[fields][1][]' ) && str_contains( $html, 'logical_forms[fields][2][]' ), 'Native names preserve form-scoped list transport' );
$assert( str_contains( $html, 'logical-forms-image-labels-hidden' ) && str_contains( $html, 'Text fallback' ), 'Hidden captions retain accessible labels and text fallback' );
$assert( ! str_contains( $html, 'style=' ), 'Cards use CSS classes without inline styles' );
$assert( 'Blue & calm, Orange' === $multiple->format_value( [ '0', 'orange' ] ), 'Merge/entry text uses current labels rather than images' );
$condition_rule = [
	'operator' => 'is',
	'value'    => 'orange',
];
$condition_input = $multiple->get_condition_inputs()[''];
$assert( 'multiple' === $condition_input['type'] && \LogicalForms\Conditions::compare( $multiple->get_condition_value( [ 'orange' ] ), $condition_rule, $condition_input ), 'Conditions compare selected image identities using shared membership semantics' );
$assert( ! \LogicalForms\Conditions::compare( $single->get_condition_value( [ '0' ] ), $condition_rule, $single->get_condition_inputs()[''] ), 'A different selected image does not match the condition' );
$values = [
	1 => [ '0' ],
	2 => [ 'orange', '0' ],
];
$options = [ 'request_key' => wp_generate_uuid4() ];
$entry = $ok( API::create_entry( $form['id'], $values, $form['version'], $options ) );
$assert( [ '0' ] === $entry['field_values'][1] && [ '0', 'orange' ] === $entry['field_values'][2], 'Entry API stores only stable selected values in both modes' );
$assert( $entry['id'] === $ok( API::create_entry( $form['id'], $values, $form['version'], $options ) )['id'], 'Identical accepted retries return the original entry' );
$assert( is_wp_error( API::update_field( $form['id'], 1, [ 'settings' => [ 'label' => 'Stale' ] ], $form['version'] - 1 ) ), 'Field edits retain version checks' );
$query = $ok( API::query_entries( [
	'form_id'     => $form['id'],
	'field_query' => [
		'relation' => 'AND',
		'clauses'  => [
			[
				'field'   => 2,
				'compare' => '=',
				'value'   => 'orange',
			],
		],
	],
] ) );
$assert( $query['total'] >= 1, 'Existing entry search matches image-choice saved values' );
$edited = $ok( API::update_entry( $entry['id'], [ 'field_values' => [ 1 => [ 'orange' ] ] ], $entry['version'], $form['version'] ) );
$assert( [ 'orange' ] === $edited['field_values'][1] && [ '0', 'orange' ] === $edited['field_values'][2], 'Entry answer edits retain untouched image selections' );
$assert( is_wp_error( API::update_entry( $entry['id'], [ 'field_values' => [ 1 => [ '0' ] ] ], $entry['version'], $form['version'] ) ), 'Entry answer edits reject stale entry versions' );
$assert( is_wp_error( API::update_entry( $entry['id'], [ 'field_values' => [ 1 => [ '0', 'orange' ] ] ], $edited['version'], $form['version'] ) ), 'Entry answer edits enforce single-mode bounds' );
$field = $form['definition']['fields'][1];

for ( $number = 0; $number < 6; $number++ ) {
	$field['settings']['choices'][] = [
		'label' => 'Extra ' . $number,
		'value' => 'extra-' . $number,
	];
}

$long = $ok( $registry->create( 1, $field ) );
$preview = $long->render( [ '0' ], [ 'surface' => 'builder_preview' ] );
$full = $long->render( [ '0' ] );
$assert( 5 === substr_count( $preview, 'type="radio"' ) && 9 === substr_count( $full, 'type="radio"' ), 'Only the builder preview limits long image-choice lists' );
$image_hook = static function ( $attributes, $choice, $configured, $context ) use ( $assert ) {
	$assert( $configured instanceof \LogicalForms\Fields\ImageChoices && is_array( $choice ) && is_array( $context ), 'Image attributes hook receives configured field and render context' );
	$attributes['data-image-qa'] = 'filtered';
	return $attributes;
};
add_filter( 'logical_forms_image_choice_attributes', $image_hook, 10, 4 );
try {
	$filtered = $single->render( [ '0' ] );
} finally {
	remove_filter( 'logical_forms_image_choice_attributes', $image_hook, 10 );
}
$assert( str_contains( $filtered, 'data-image-qa="filtered"' ), 'WordPress escapes and renders filtered image attributes' );
$radio = $ok( $registry->create( 3, [ 'type' => 'radio' ] ) );
$checkboxes = $ok( $registry->create( 4, [ 'type' => 'checkboxes' ] ) );
$assert( 'string' === $radio->definition()['value_type'] && 'first' === $ok( $radio->process( 'first' ) )['value'], 'Ordinary Radio keeps its scalar contract' );
$assert( [ 'first' ] === $ok( $checkboxes->process( [ 'first' ] ) )['value'], 'Ordinary Checkboxes keeps its list contract' );

if ( 'deleted-media' === $mode ) {
	wp_delete_attachment( $fixture['media'][1], true );
	$after_delete = $ok( Loader::renderer()->render( $form['id'] ) );
	$assert( ! str_contains( $after_delete, 'data-choice-image-id="' . $fixture['media'][1] . '"' ) && str_contains( $after_delete, '>Orange</span>' ), 'Actually deleted media falls back to its retained choice label' );
	$assert( [ 'orange' ] === $ok( API::get_entry( $edited['id'] ) )['field_values'][1], 'Deleting media does not rewrite stored selected identities' );
}

file_put_contents( $directory . 'frontend.html', $html );
\LogicalForms\Frontend\Renderer::localize_validation();
file_put_contents( $directory . 'frontend-config.js', wp_scripts()->get_data( 'logical-forms-frontend', 'data' ) );
wp_register_script( 'logical-forms-form-builder', '', [], false, true );
$builder = new FormBuilder( $registry, Loader::forms() );
ob_start();
$builder->render( [ 'data' => [ 'form' => $form ] ] );
$builder_html = ob_get_clean();
file_put_contents( $directory . 'builder.html', $builder_html );
file_put_contents( $directory . 'config.js', implode( "\n", wp_scripts()->get_data( 'logical-forms-form-builder', 'before' ) ) );
file_put_contents( $directory . 'php-results.json', wp_json_encode( $checks, JSON_PRETTY_PRINT ) );
echo count( $checks ) . ' Image Choices PHP checks passed.';
