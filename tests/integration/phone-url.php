<?php
/**
 * Native contact fields, defaults, projections, conditions and guarded API writes.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Loader;
use LogicalForms\MergeTags\Resolver;
use LogicalForms\Database\Installer;

use function LogicalForms\Tests\javascript_fixture_path;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || ( ! defined( 'LFORMS_JS_FIXTURE_ROOT' ) && 'gmwdev.local' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) ) {
	exit;
}

require_once dirname( __DIR__ ) . '/support/JavaScriptFixtures.php';

$checks = [];
$assert = static function ( $valid, $message ) use ( &$checks ) {
	if ( ! $valid ) {
		throw new RuntimeException( $message );
	}

	$checks[] = $message;
};
$ok = static function ( $value ) {
	if ( is_wp_error( $value ) ) {
		throw new RuntimeException( $value->get_error_code() . ': ' . $value->get_error_message() );
	}

	return $value;
};
$registry = Loader::fields();
$phone = $ok( $registry->create( 12, [ 'type' => 'phone' ] ) );
$url = $ok( $registry->create( 13, [ 'type' => 'url' ] ) );
$assert( [] === $registry->errors() && $phone instanceof LogicalForms\Fields\Text && $url instanceof LogicalForms\Fields\Text, 'Both contact providers extend Text and register without errors' );
$assert( 'personal' === $phone->get_category() && 'personal' === $url->get_category() && 'tel' === $phone->get_setting( 'autocomplete' ) && 'url' === $url->get_setting( 'autocomplete' ), 'Personal metadata and autocomplete defaults are native field properties' );
$phone_values = [ '+44 20 7946 0958 ext. 42', '020 7946 0958', '(808) 555-0123 x42', '0033 1 42 68 53 00', '123', '0' ];

foreach ( $phone_values as $raw ) {
	$processed = $ok( $phone->process( ' ' . $raw . ' ' ) );
	$assert( $processed['value'] === $raw && 'text' === $processed['query_values'][1]['kind'], 'Phone preserves string presentation: ' . $raw );
}

$assert( $ok( $phone->process( '(808) 555-0123 x42' ) )['query_values'][1]['value'] === '8085550123', 'Phone digits projection excludes the extension without removing it from the saved value' );
$assert( $ok( $phone->process( '020 7946 0958' ) )['query_values'][1]['value'] === '02079460958', 'Leading zeros remain in text query projections' );
$invalid_phones = [ 'abc', '1abc', '++44', '20+44', '123 ext.', '123 x', '<b>8085550123</b>', "808\n5550123", [], 0, false ];

foreach ( $invalid_phones as $raw ) {
	$assert( is_wp_error( $phone->process( $raw ) ), 'Reject incompatible Phone content: ' . wp_json_encode( $raw ) );
}

$us = $ok( $registry->create( 12, [
	'type'     => 'phone',
	'settings' => [ 'format' => 'us' ]
] ) );
$us_values = [ '8085550123', '(808) 555-0123', '+1 808 555 0123', '1-808-555-0123 ext 42' ];

foreach ( $us_values as $raw ) {
	$assert( ! is_wp_error( $us->process( $raw ) ), 'US accepts national digits and optional country prefix: ' . $raw );
}

$invalid_us = [ '808555012', '80855501234', '+8085550123', '+44 20 7946 0958' ];

foreach ( $invalid_us as $raw ) {
	$assert( is_wp_error( $us->process( $raw ) ), 'US rejects incompatible base digits: ' . $raw );
}

$url_values = [
	'example.com'                           => 'https://example.com',
	' example.com/contact?a=1&b=2#details ' => 'https://example.com/contact?a=1&b=2#details',
	'http://example.com/path'               => 'http://example.com/path',
	'HTTPS://EXAMPLE.COM/path'              => 'HTTPS://EXAMPLE.COM/path',
	'//example.com/path'                    => 'https://example.com/path',
	'example.com:8443/path'                 => 'https://example.com:8443/path',
	'localhost:8000/path'                   => 'https://localhost:8000/path',
	'http://127.0.0.1:8080/'                => 'http://127.0.0.1:8080/',
	'[::1]:8080/'                           => 'https://[::1]:8080/',
	'xn--bcher-kva.example/path'            => 'https://xn--bcher-kva.example/path',
	'example.com/café?q=été#niño'           => 'https://example.com/café?q=été#niño',
	'example.com/a%20b?q=%2Fvalue'          => 'https://example.com/a%20b?q=%2Fvalue',
];
$vectors = [];

foreach ( $url_values as $raw => $expected ) {
	$processed = $ok( $url->process( $raw ) );
	$assert( $expected === $processed['value'] && $expected === $processed['query_values'][0]['value'], 'Normalize and preserve Website content: ' . $raw );
	$vectors[] = [
		'raw'      => $raw,
		'expected' => $expected
	];
}

$invalid_urls = [ 'https://', 'http://', '/relative', 'not a website', 'javascript:alert(1)', 'data:text/html,test', 'mailto:person@example.com', 'tel:+18085550123', 'ftp://example.com', 'https://例え.テスト/', 'http://example.com:99999/', '<b>example.com</b>', "https://example.com/a\nb", [], true, 123 ];

foreach ( $invalid_urls as $raw ) {
	$assert( is_wp_error( $url->process( $raw ) ), 'Reject invalid Website without converting it to a blank: ' . wp_json_encode( $raw ) );

	if ( is_string( $raw ) ) {
		$vectors[] = [
			'raw'      => $raw,
			'expected' => $url->normalize_value( $raw )
		];
	}
}

$vectors[] = [
	'raw'      => " \t\n",
	'expected' => ''
];
$vectors[] = [
	'raw'      => 'javascript:alert(1)',
	'expected' => 'javascript:alert(1)'
];
file_put_contents( javascript_fixture_path( 'artifacts/phone-url/url-vectors.json' ), wp_json_encode( $vectors, JSON_PRETTY_PRINT ) );

if ( defined( 'LFORMS_JS_FIXTURE_ROOT' ) ) {
	return;
}

$required = $ok( $registry->create( 13, [
	'type'     => 'url',
	'settings' => [
		'required' => true,
		'default'  => 'example.com/a%20b'
	]
] ) );
$assert( 'https://example.com/a%20b' === $required->get_setting( 'default' ) && 'https://example.com/a%20b' === $required->default_value(), 'URL default preserves percent escapes and normalizes shorthand' );
$assert( is_wp_error( $required->process( '' ) ) && '' === $ok( $url->process( '' ) )['value'], 'Initial defaults never fill missing required submissions; optional blanks remain blank' );
$bad_defaults = [
	[
		'type'     => 'phone',
		'settings' => [ 'default' => '<b>8085550123</b>' ]
	],
	[
		'type'     => 'phone',
		'settings' => [
			'format'  => 'us',
			'default' => '123'
		]
	],
	[
		'type'     => 'phone',
		'settings' => [ 'format' => 'unknown' ]
	],
	[
		'type'     => 'url',
		'settings' => [ 'default' => 'javascript:alert(1)' ]
	],
	[
		'type'     => 'url',
		'settings' => [ 'default' => false ]
	],
];

foreach ( $bad_defaults as $field ) {
	$assert( is_wp_error( $registry->create( 13, $field ) ), 'Settings reject invalid format/default: ' . wp_json_encode( $field ) );
}

$html = $ok( $url->render( '', [
	'id_prefix' => 'contact-qa',
	'initial'   => true
] ) );
$assert( str_contains( $html, 'type="url"' ) && str_contains( $html, 'data-url-input="true"' ) && str_contains( $html, 'autocomplete="url"' ), 'Website markup uses the existing control wrapper and a native URL input' );
$html = $ok( $phone->render( '', [ 'id_prefix' => 'contact-qa' ] ) );
$assert( str_contains( $html, 'type="tel"' ) && str_contains( $html, 'autocomplete="tel"' ), 'Phone markup uses native telephone semantics' );
$display = $url->format_value( 'https://example.com/?a=1&b=2', 'html' );
$assert( str_contains( $display, '<a href=' ) && ! str_contains( $display, '?a=1&b=2"' ) && 'https://example.com/?a=1&b=2' === $url->format_value( 'https://example.com/?a=1&b=2' ), 'HTML links escape destinations while plain formatting keeps literal URL data' );
$assert( '&lt;b&gt;old&lt;/b&gt;' === $url->format_value( '<b>old</b>', 'html' ), 'Historical malformed URLs remain escaped readable text' );

$seen = [];
$phone_filter = static function ( $result, $value, $field, $form ) use ( &$seen ) {
	$seen = [ $value, $field->get_id(), $form['id'] ?? 0 ];
	return 'extension policy' === $value ? true : $result;
};
add_filter( 'logical_forms_phone_validation', $phone_filter, 10, 4 );

try {
	$assert( ! is_wp_error( $phone->process( 'extension policy', [ 'id' => 99 ] ) ) && [ 'extension policy', 12, 99 ] === $seen, 'Phone filter receives the configured object and can explicitly replace provider policy' );
} finally {
	remove_filter( 'logical_forms_phone_validation', $phone_filter, 10 );
}

$url_filter = static function ( $result, $value, $field, $form ) {
	return new WP_Error( 'contact_policy', 'Blocked by extension.' );
};
add_filter( 'logical_forms_url_validation', $url_filter, 10, 4 );

try {
	$assert( 'contact_policy' === $url->process( 'example.com' )->get_error_code(), 'URL filter can apply an additional provider policy' );
} finally {
	remove_filter( 'logical_forms_url_validation', $url_filter, 10 );
}

$text = $ok( $registry->create( 12, [ 'type' => 'text' ] ) );
$email = $ok( $registry->create( 12, [ 'type' => 'email' ] ) );
$assert( 'a b' === $ok( $text->process( " a\n b %20 " ) )['value'] && is_wp_error( $email->process( 'not email' ) ), 'Existing Text and Email value normalization/validation stay unchanged' );

$path = LFORMS_PATH . '.cache/choices/fixtures.json';
$fixture = json_decode( file_get_contents( $path ), true );
$form = $ok( API::get_form( $fixture['form_id'] ) );

if ( $form['title'] !== $fixture['title'] || ! str_starts_with( $form['title'], 'Choices QA ' ) ) {
	throw new RuntimeException( 'Disposable fixture ownership mismatch.' );
}

$contact_types = [
	'phone',
	'url',
];

foreach ( $contact_types as $type ) {
	$result = $ok( API::add_field( $form['id'], [ 'type' => $type ], [], $form['version'] ) );
	$form = $result['form'];
	$fixture[ $type . '_id' ] = $result['field_id'];
}

$phone_id = $fixture['phone_id'];
$url_id = $fixture['url_id'];
$values = [
	1         => 'support',
	2         => '0',
	3         => 'Phone URL API',
	$phone_id => '+44 20 7946 0958 ext. 42',
	$url_id   => 'example.com/a%20b?q=1&x=2'
];
$options = [ 'request_key' => wp_generate_uuid4() ];
$entry = $ok( API::create_entry( $form['id'], $values, $form['version'], $options ) );
$assert( $entry['id'] === $ok( API::create_entry( $form['id'], $values, $form['version'], $options ) )['id'], 'An identical raw API retry replays the accepted entry' );
$assert( $values[ $phone_id ] === $entry['field_values'][ $phone_id ] && 'https://example.com/a%20b?q=1&x=2' === $entry['field_values'][ $url_id ], 'API storage preserves phone strings and the normalized URL' );
$different = $values;
$different[ $url_id ] = $entry['field_values'][ $url_id ];
$assert( is_wp_error( API::create_entry( $form['id'], $different, $form['version'], $options ) ), 'Raw retry identity is not silently broadened by URL normalization' );
$assert( is_wp_error( API::create_entry( $form['id'], $values, $form['version'] - 1 ) ), 'Contact values retain stale form-version rejection' );
$saved = $ok( API::update_entry( $entry['id'], [ 'field_values' => [ $url_id => 'https://example.com/a%20b?q=1&x=2' ] ], $entry['version'], $form['version'] ) );
$assert( $saved['version'] === $entry['version'], 'Equivalent normalized URL updates do not advance the entry version' );
$saved = $ok( API::update_entry( $entry['id'], [ 'field_values' => [ $phone_id => '(808) 555-0123 x42' ] ], $entry['version'], $form['version'] ) );
$assert( is_wp_error( API::update_entry( $entry['id'], [ 'field_values' => [ $url_id => 'new.example' ] ], $entry['version'], $form['version'] ) ), 'Partial contact updates retain stale entry-version rejection' );
$query = $ok( API::query_entries( [
	'form_id'     => $form['id'],
	'field_query' => [
		'clauses' => [
			[
				'field'     => $phone_id,
				'component' => 'digits',
				'compare'   => '=',
				'value'     => '8085550123',
			],
		],
	],
] ) );
$assert( 1 === $query['total'] && $query['items'][0]['id'] === $entry['id'], 'Phone digit queries find punctuated numbers through the existing text index' );
global $wpdb;
$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT component,value_kind,value_text,value_number FROM %i WHERE entry_id=%d AND field_id=%d ORDER BY component', Installer::index_table(), $entry['id'], $phone_id ), ARRAY_A );
$assert( 2 === count( $rows ) && 'text' === $rows[1]['value_kind'] && null === $rows[1]['value_number'] && '8085550123' === $rows[1]['value_text'], 'Phone indexing uses two ordinary text rows and no numeric column' );
$assert( '(808) 555-0123 x42' === Resolver::value( 'field:' . $phone_id, $saved, $form ) && $saved['field_values'][ $url_id ] === Resolver::value( 'field:' . $url_id, $saved, $form ), 'Whole-field merge tags keep plain string values' );
$mail = ( new LogicalForms\Actions\Providers\Email() )->defaults();
$mail['message'] = '{all_fields}';
$payload = $ok( ( new LogicalForms\Actions\Providers\Email( [ 'settings' => $mail ] ) )->prepare( $saved, $form ) );
$assert( str_contains( $payload['message'], '808' ) && str_contains( $payload['message'], 'example.com' ), 'Notification preparation includes both fields without sending mail' );
$assert( '0' === $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE form_id=%d', LogicalForms\Actions\RunStorage::table(), $form['id'] ) ), 'Direct entry CRUD creates no notification action runs' );

$target = $ok( API::add_field( $form['id'], [
	'type'     => 'text',
	'settings' => [ 'label' => 'Website details' ]
], [], $form['version'] ) );
$form = $target['form'];
$fixture['contact_target_id'] = $target['field_id'];
$logic = [
	'enabled'  => true,
	'action'   => 'show',
	'relation' => 'all',
	'rules'    => [
		[
			'field'    => $url_id,
			'input'    => '',
			'operator' => 'is',
			'value'    => 'https://example.com',
		],
	],
];
$result = $ok( API::update_field( $form['id'], $target['field_id'], [ 'conditional_logic' => $logic ], $form['version'] ) );
$form = $result['form'];
$object = $ok( API::get_form_object( $form['id'] ) );
$visibility = $ok( $object->get_field_visibility( [ $url_id => 'https://example.com' ] ) );
$assert( true === $visibility[ $target['field_id'] ], 'Website fields participate in existing PHP text conditions' );
$fixture['contact_entry_id'] = $entry['id'];
file_put_contents( $path, wp_json_encode( $fixture ) );
file_put_contents( javascript_fixture_path( 'artifacts/phone-url/integration.json' ), wp_json_encode( $checks, JSON_PRETTY_PRINT ) );
echo count( $checks ) . " Phone/URL integration checks passed.\n";
