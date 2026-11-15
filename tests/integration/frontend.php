<?php
/**
 * Saved frontend rendering, Paragraph behavior and public-read boundaries.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Database\Installer;
use LogicalForms\Fields\Email;
use LogicalForms\Fields\Paragraph;
use LogicalForms\Tests\FieldOperations;
use LogicalForms\Fields\Registry;
use LogicalForms\Fields\Text;

$test_hosts = [ 'gmwdev.local', '127.0.0.1' ];

if ( ! defined( 'ABSPATH' ) || ! defined( 'WP_CLI' ) || ! WP_CLI || ! in_array( wp_parse_url( home_url(), PHP_URL_HOST ), $test_hosts, true ) ) {
	exit;
}

require_once WP_PLUGIN_DIR . '/logical-forms/tests/support/Fields.php';

global $wpdb;
$checks           = [];
$ids              = [];
$user             = get_current_user_id();
$report           = [
	'failure' => null,
];
$assert           = static function ( $condition, string $label ) use ( &$checks ): void {
	if ( ! $condition ) {
		throw new RuntimeException( $label );
	}

	$checks[] = $label;
};
$failed           = static function ( $value, int $status ): bool {
	return is_wp_error( $value ) && $status === ( $value->get_error_data()['status'] ?? null );
};
$create           = static function ( array $args ) use ( &$ids ) {
	$form = API::create_form(
		array_replace(
			[ 'title' => 'LForms frontend QA ' . wp_generate_uuid4() ],
			$args
		)
	);

	if ( is_wp_error( $form ) ) {
		throw new RuntimeException( $form->get_error_message() );
	}

	$ids[] = $form['id'];
	return $form;
};
$attribute_filter = null;

try {
	$registry = new Registry();
	$registry->register( new Text() );
	$registry->register( new Email() );
	$assert( true === $registry->register( new Paragraph() ), 'Paragraph registers through the existing Field API' );
	do_action( 'logical_forms_register_fields', $registry );
	$processor = new FieldOperations( $registry );
	$paragraph = $processor->prepare(
		[
			'type' => 'paragraph',
		]
	);
	$assert( 'Paragraph' === $paragraph['settings']['label'] && false === $paragraph['settings']['required'], 'Paragraph uses the common option declarations and native defaults' );
	$field_value = $processor->process( $paragraph, "First line\n\nSecond line" );
	$assert( "First line\n\nSecond line" === $field_value['value'], 'Paragraph normalization preserves internal line breaks' );
	$assert( $field_value['query_values'][0]['value'] === $field_value['value'], 'Paragraph uses the existing string query-value contract' );
	$assert( is_wp_error( $processor->process( $paragraph, [] ) ) && is_wp_error( $processor->process( $paragraph, false ) ), 'Paragraph rejects incompatible value shapes' );
	$paragraph['settings']['required'] = true;
	$assert( is_wp_error( $processor->process( $paragraph, '' ) ), 'Paragraph participates in the shared required check' );
	$assert( '0' === $processor->process( $paragraph, '0' )['value'], 'Paragraph preserves zero as a nonempty value' );
	$clean = $processor->process( $paragraph, "Hello <b>there</b>\nAnother line" );
	$assert( "Hello there\nAnother line" === $clean['value'], 'Multiline normalization removes markup without flattening lines' );
	$markup = $processor->render(
		'f_message',
		$paragraph,
		'</textarea><script>attack()</script>',
		[
			'id_prefix' => 'paragraph-fixture',
			'error'     => 'Invalid <value>',
		]
	);
	$assert( str_contains( $markup, '<textarea ' ) && str_contains( $markup, ' rows="5"' ) && ! str_contains( $markup, '<script>' ) && str_contains( $markup, '&lt;/textarea&gt;' ), 'Paragraph renders escaped textarea content through the shared wrapper' );
	$assert( str_contains( $markup, 'aria-invalid="true"' ) && str_contains( $markup, 'paragraph-fixture-f_message-error' ) && str_contains( $markup, 'for="paragraph-fixture-f_message"' ), 'Paragraph retains label, required and error associations' );
	$disabled = $processor->render(
		'f_message',
		$paragraph,
		'',
		[
			'surface'   => 'builder_preview',
			'id_prefix' => 'paragraph-builder',
		]
	);
	$assert( str_contains( $disabled, 'disabled' ), 'Paragraph respects the existing non-interactive builder-preview surface' );

	$document = [
		'fields'   => [
			3 => [
				'type'     => 'paragraph',
				'settings' => [
					'label'       => 'Message',
					'help'        => 'Tell us more.',
					'placeholder' => 'Your message',
					'required'    => true,
				],
			],
			2 => [
				'type'     => 'email',
				'settings' => [
					'label'    => 'Contact email',
					'required' => true,
				],
			],
			1 => [
				'type'     => 'text',
				'settings' => [
					'label' => 'Your name',
				],
			],
			4 => [
				'type'     => 'acme_reference',
				'settings' => [
					'label'  => 'Case reference',
					'prefix' => 'CASE-',
				],
			],
		],
		'layout'   => [
			'rows' => [
				[
					'id'     => 'r_identity',
					'fields' => [
						1,
						2,
					],
				],
				[
					'id'     => 'r_reference',
					'fields' => [
						4,
					],
				],
				[
					'id'     => 'r_message',
					'fields' => [
						3,
					],
				],
			],
		],
		'settings' => [
			'submit_label' => 'Send message',
		],
	];
	$form     = $create(
		[
			'definition' => $document,
			'status'     => 'inactive',
		]
	);
	$id       = $form['id'];
	$assert( $failed( API::render_form( $id ), 404 ), 'Inactive saved forms are excluded from public rendering' );
	$assert( ! is_wp_error( LogicalForms\Loader::renderer()->preview( $id ) ), 'Authorized preview renders a saved inactive form' );
	$saved = API::get_form( $id );
	wp_set_current_user( 0 );
	$assert( 'inactive' === $saved['status'] && $saved === API::get_form( $id ) && $failed( API::render_form( $id ), 404 ), 'Anonymous PHP can read inactive form configuration while visitor rendering still excludes it' );
	wp_set_current_user( $user );
	$form = API::update_form(
		$id,
		[
			'status' => 'active',
		],
		$form['version']
	);
	$assert( ! is_wp_error( $form ), 'The existing Forms API activates a saved form for embedding' );
	$saved = API::get_form( $id );
	wp_set_current_user( 0 );
	$html = API::render_form( $id );
	$assert( is_string( $html ) && str_contains( $html, 'data-logical-form="' . $id . '"' ), 'Anonymous visitors can render an active saved form' );
	$assert( $saved === API::get_form( $id ) && $saved['definition']['fields'][2] === API::get_field( $id, 2 ), 'Frontend PHP can read saved form and field configuration' );
	$assert( $failed( API::query_forms(), 403 ), 'Administrative form queries remain protected' );
	$assert( $failed( LogicalForms\Loader::renderer()->preview( $id ), 403 ), 'Preview service independently requires administrator capability' );
	$assert( strpos( $html, 'Your name' ) < strpos( $html, 'Contact email' ) && strpos( $html, 'Contact email' ) < strpos( $html, 'Case reference' ) && strpos( $html, 'Case reference' ) < strpos( $html, 'Message' ), 'Rendered field order follows saved rows rather than field-map insertion order' );
	$assert( str_contains( $html, 'logical-forms-fields' ) && substr_count( $html, 'logical-forms-span-6' ) === 2 && substr_count( $html, 'logical-forms-span-12' ) === 2 && ! str_contains( $html, 'logical-forms-cell' ), 'Saved widths belong to direct grid-item fields without cell wrappers' );
	$assert( str_contains( $html, 'type="email"' ) && str_contains( $html, '<textarea ' ) && str_contains( $html, ' rows="5"' ) && str_contains( $html, 'Your message' ) && str_contains( $html, 'Tell us more.' ), 'Native field types and saved Paragraph options reach frontend markup' );
	$assert( str_contains( $html, 'Send message' ) && str_contains( $html, 'type="submit"' ) && str_contains( $html, 'method="post"' ) && str_contains( $html, 'logical_forms[token]' ), 'Public rendering has a signed native POST form and enabled submission button' );
	$assert( wp_style_is( 'logical-forms-frontend', 'enqueued' ) && ! wp_style_is( 'logical-forms-main-settings', 'enqueued' ), 'Frontend assets are separate from the reusable admin Settings UI' );
	$shortcode = do_shortcode( '[logical_forms id="' . $id . '"]' );
	$assert( str_contains( $shortcode, 'Contact email' ) && str_contains( $shortcode, '<textarea' ), 'Registered shortcode uses the same frontend renderer' );
	$assert( 1 === count( array_filter( wp_styles()->queue, static fn( $handle ) => 'logical-forms-frontend' === $handle ) ), 'Repeated instances enqueue the frontend stylesheet once' );
	preg_match_all( '/\sid="([^"]+)"/', $html . $shortcode, $matches );
	$assert( count( $matches[1] ) === 2 * count( array_unique( $matches[1] ) ) && str_contains( $html, 'id="logical-forms-form-' . $id . '"' ), 'Repeated renders remain allowed and retain predictable saved-form identities' );
	preg_match_all( '/\sfor="([^"]+)"/', $html . $shortcode, $labels );
	$assert( [] === array_diff( $labels[1], $matches[1] ), 'Every rendered label references its predictable field identity' );
	$assert( '' === do_shortcode( '[logical_forms]' ) && '' === do_shortcode( '[logical_forms id="-1"]' ) && '' === do_shortcode( '[logical_forms id="bad"]' ), 'Malformed shortcode identities do not query or emit a form' );
	$assert( $failed( API::render_form( 0 ), 404 ) && $failed( API::render_form( PHP_INT_MAX ), 404 ), 'Missing numeric forms return controlled public errors' );
	$_POST['logical_forms'] = [
		'fields' => [ 3 => 'Should never be reflected' ],
	];
	$assert( ! str_contains( API::render_form( $id ), 'Should never be reflected' ), 'The rendering path ignores unprocessed POST values' );
	unset( $_POST['logical_forms'] );
	wp_set_current_user( $user );
	$assert( $form == API::get_form( $id ), 'Rendering and shortcode reads never mutate the saved form or version' );
	$preview   = LogicalForms\Loader::renderer()->preview( $id );
	$normalize = static fn( $value ) => preg_replace( '/logical-forms-form-\d+/', 'same-instance', $value );
	$assert( str_contains( $preview, 'type="submit"' ) && str_contains( $preview, '<form ' ) && str_contains( $preview, 'name="logical_forms[token]"' ) && str_contains( $preview, 'Your name' ) && str_contains( $preview, 'Your message' ), 'Active saved Preview shares the field markup and uses ordinary submission controls' );
	$url       = LogicalForms\Frontend\Controller::preview_url( $id );
	parse_str( wp_parse_url( $url, PHP_URL_QUERY ), $query );
	$assert( (int) $query['lforms_preview'] === $id && false !== wp_verify_nonce( $query['_wpnonce'], 'lforms_preview_' . $id ), 'Builder preview URLs carry an identity-bound nonce' );

	$seen             = [];
	$attribute_filter = static function ( $attributes, $field, $context_form ) use ( &$seen ) {
		$seen                         = array_keys( $context_form );
		$attributes['data-extension'] = 'present';
		return $attributes;
	};
	add_filter( 'logical_forms_field_attributes', $attribute_filter, 10, 3 );
	$assert(
		str_contains( API::render_form( $id ), 'data-extension="present"' ) && $seen === [
			'id',
			'version',
			'title',
			'definition',
		],
		'Registered field hooks receive bounded form context during frontend rendering'
	);
	remove_filter( 'logical_forms_field_attributes', $attribute_filter );
	$raw                                    = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id=%d', Installer::table(), $id ), ARRAY_A );
	$private                                = $form['definition'];
	$private['settings']['private_fixture'] = 'PRIVATE-SECRET';
	$wpdb->update(
		Installer::table(),
		[
			'definition' => LogicalForms\Forms\Definition::json( $private ),
			'title'      => '<script>Title attack</script>',
		],
		[
			'id' => $id,
		]
	);
	$public = LogicalForms\Loader::forms()->get_public( $id );
	$assert(
		array_keys( $public ) === [
			'id',
			'version',
			'title',
			'definition',
		] && ! isset( $public['definition']['settings']['private_fixture'] ),
		'Public projection excludes administrative metadata and unrelated form settings'
	);
	$escaped = API::render_form( $id );
	$assert( ! str_contains( $escaped, '<script>' ) && str_contains( $escaped, '&lt;script&gt;' ) && ! str_contains( $escaped, 'PRIVATE-SECRET' ), 'Form titles are escaped and unrelated private settings are never output' );
	$wpdb->update(
		Installer::table(),
		[
			'definition' => $raw['definition'],
			'title'      => $raw['title'],
		],
		[
			'id' => $id,
		]
	);
	$missing                      = $form['definition'];
	$missing['fields'][3]['type'] = 'missing_provider';
	$wpdb->update(
		Installer::table(),
		[
			'definition' => LogicalForms\Forms\Definition::json( $missing ),
		],
		[
			'id' => $id,
		]
	);
	$partial = API::render_form( $id );
	$assert( is_string( $partial ) && str_contains( $partial, 'Contact email' ) && ! str_contains( $partial, 'Your message' ), 'Render omits the missing field and keeps the available fields' );
	$embed = do_shortcode( '[logical_forms id="' . $id . '"]' );
	$assert( str_contains( $embed, 'logical_forms[token]' ) && ! str_contains( $embed, 'missing_provider' ) && ! str_contains( $embed, 'Your message' ), 'The public shortcode can submit without the unavailable required field' );
	$wpdb->update(
		Installer::table(),
		[
			'definition' => '{broken',
		],
		[
			'id' => $id,
		]
	);
	$assert( $failed( API::render_form( $id ), 422 ), 'Unreadable saved definitions are retained and refused' );
	$wpdb->update(
		Installer::table(),
		[
			'definition'     => $raw['definition'],
			'schema_version' => 999,
		],
		[
			'id' => $id,
		]
	);
	$assert( $failed( API::render_form( $id ), 422 ), 'Future definition formats cannot be silently rendered as current ones' );
	$wpdb->update(
		Installer::table(),
		[
			'schema_version' => \LogicalForms\Forms\Definition::VERSION,
		],
		[
			'id' => $id,
		]
	);
	$form = API::update_form(
		$id,
		[
			'status' => 'inactive',
		],
		$form['version']
	);
	wp_set_current_user( 0 );
	$assert( $failed( API::render_form( $id ), 404 ) && ! str_contains( do_shortcode( '[logical_forms id="' . $id . '"]' ), 'Contact email' ), 'Deactivation immediately removes a form from public output' );
	wp_set_current_user( $user );
	$form = API::update_form(
		$id,
		[
			'status' => 'trash',
		],
		$form['version']
	);
	$assert( $failed( API::render_form( $id ), 404 ) && $failed( LogicalForms\Loader::renderer()->preview( $id ), 404 ), 'Trashed forms are excluded from public output and preview' );
	$empty = $create(
		[
			'status' => 'active',
		]
	);
	$assert( is_string( API::render_form( $empty['id'] ) ), 'An empty saved definition renders without invalid layout calculations' );
} catch ( Throwable $error ) {
	$report['failure'] = $error->getMessage();
	throw $error;
} finally {
	wp_set_current_user( $user );
	unset( $_POST['logical_forms'] );

	if ( $attribute_filter ) {
		remove_filter( 'logical_forms_field_attributes', $attribute_filter );
	}

	foreach ( $ids as $id ) {
		$wpdb->delete(
			Installer::table(),
			[
				'id' => $id,
			],
			[
				'%d',
			]
		);
	}

	$report['passed']      = count( $checks );
	$report['checks']      = $checks;
	$report['fixture_ids'] = $ids;
	file_put_contents( LFORMS_PATH . 'artifacts/frontend/integration.json', wp_json_encode( $report, JSON_PRETTY_PRINT ) );
}

WP_CLI::success( count( $checks ) . ' frontend checks passed; test-owned form records removed.' );
