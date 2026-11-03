<?php
/**
 * Additional portability, settings failure and accepted-copy verification.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Notifications\Delivery;
use LogicalForms\Captcha\Settings as CaptchaSettings;

if ( ! defined( 'WP_CLI' ) || 'gmwdev.local' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	exit;
}

$path = LFORMS_PATH . '.cache/transfer/fixture.json';
$fixture = json_decode( file_get_contents( $path ), true );
$bundle = json_decode( file_get_contents( LFORMS_PATH . '.cache/transfer/forms.json' ), true );
$checks = [];
$ok = static function ( $value ) {
	if ( is_wp_error( $value ) ) {
		throw new RuntimeException( $value->get_error_message() );
	}

	return $value;
};
$assert = static function ( $value, $message ) use ( &$checks ) {
	if ( ! $value ) {
		throw new RuntimeException( $message );
	}

	$checks[] = $message;
};
$remember = static function ( $result ) use ( &$fixture, $path, $ok ) {
	$result = $ok( $result );

	foreach ( $result['created'] as $form ) {
		$fixture['forms'][] = $form['id'];
	}

	file_put_contents( $path, wp_json_encode( $fixture ) );
	return $result;
};
$advanced = $bundle;
$advanced['forms'] = [ $bundle['forms'][0] ];
$logic = [
	'enabled'  => true,
	'relation' => 'all',
	'rules'    => [
		[
			'field'    => 1,
			'input'    => '',
			'operator' => 'is',
			'value'    => 'show'
		],
	],
];
$definition = &$advanced['forms'][0]['definition'];
$definition['fields'][7]['conditional_logic'] = [ 'action' => 'show' ] + $logic;
$definition['fields'][7]['settings']['next_button_logic'] = [ 'action' => 'show' ] + $logic;
$alternative = $definition['actions']['items'][1];
$alternative['id'] = 3;
$alternative['name'] = 'Transfer QA conditional response';
$alternative['conditional_logic'] = $logic;
$alternative['settings']['message'] = '<p>Transfer QA alternate</p>';
$definition['actions']['items'][3] = $alternative;
$definition['actions']['order']['confirmations'] = [ 3, 1 ];
$definition['actions']['next_id'] = 4;
$definition['actions']['items'][2]['conditional_logic'] = $logic;
$definition['actions']['items'][2]['enabled'] = true;
unset( $definition );
$result = $remember( API::import_forms( $advanced ) );
$copy = $result['created'][0] ?? null;
$assert( $copy && [] === $result['failed'], 'Page and Next predicates plus multiple confirmations and conditional Email import together' );
$assert( $copy['definition'] === $advanced['forms'][0]['definition'], 'Advanced conditional configuration retains exact internal IDs, priority and values' );
$dispatcher = new LogicalForms\Actions\Dispatcher( LogicalForms\Loader::action_types() );
$entry = [
	'id'           => 0,
	'field_values' => [ 1 => 'show' ]
];
$response = $dispatcher->after_submission( $entry, $copy, [], $copy['definition']['actions'] );
$assert( str_contains( $response['message'], 'Transfer QA alternate' ), 'The imported matching confirmation takes priority over its default' );
$entry['field_values'][1] = 'other';
$response = $dispatcher->after_submission( $entry, $copy, [], $copy['definition']['actions'] );
$assert( str_contains( $response['message'], 'Transfer QA accepted' ), 'The imported unmatched confirmation falls back to its default' );
$email = $ok( LogicalForms\Loader::action_types()->create( $copy['definition']['actions']['items'][2] ) );
$fields = LogicalForms\Actions\Action::condition_fields( $copy );
$assert( $email->matches_conditions( [ 1 => 'show' ], $fields, $copy ) && ! $email->matches_conditions( [ 1 => 'other' ], $fields, $copy ), 'Imported Email uses the shared predicate without sending mail' );
$images = get_posts( [
	'post_type'      => 'attachment',
	'post_mime_type' => 'image',
	'numberposts'    => 1,
	'fields'         => 'ids'
] );

if ( $images ) {
	$image = $images[0];
	$advanced['forms'][0]['definition']['fields'][8]['settings']['choices'][0]['image_id'] = $image;
	$advanced['forms'][0]['resources']['images'][ $image ] = [ 'url' => wp_get_attachment_url( $image ) ];
	$review = $ok( API::inspect_form_import( $advanced ) );
	$assert( $image === $review['forms'][0]['candidate']['definition']['fields'][8]['settings']['choices'][0]['image_id'], 'A real same-site attachment resolves by its URL without downloading or modifying it' );
}

$originals = [
	Delivery::OPTION        => get_option( Delivery::OPTION, null ),
	'logical_forms_captcha' => get_option( 'logical_forms_captcha', null )
];
$expected = $originals;
$block = static function ( $next, $old ) {
	return $old;
};

try {
	$settings = $ok( API::export_settings() );
	$version = $ok( Delivery::settings() )['version'];
	$settings['settings']['email']['mode'] = 'background' === Delivery::mode() ? 'synchronous' : 'background';
	$settings['settings']['captcha']['site_key'] = 'TransferQaBlockedWrite';
	add_filter( 'pre_update_option_logical_forms_captcha', $block, 10, 2 );
	$result = API::import_settings( $settings );
	remove_filter( 'pre_update_option_logical_forms_captcha', $block );
	$expected = [
		Delivery::OPTION        => get_option( Delivery::OPTION, null ),
		'logical_forms_captcha' => get_option( 'logical_forms_captcha', null )
	];
	$assert( is_wp_error( $result ) && [ 'email' ] === $result->get_error_data()['applied'] && Delivery::settings()['version'] === $version + 1, 'A later settings write failure reports the applied Email mode and retains destination versioning' );
	$settings = $ok( API::export_settings() );
	$settings['settings']['captcha']['site_key'] = 'TransferQaSite';
	$settings['settings']['captcha']['secret_key'] = 'TransferQaSecret';
	$ok( API::import_settings( $settings ) );
	$expected = [
		Delivery::OPTION        => get_option( Delivery::OPTION, null ),
		'logical_forms_captcha' => get_option( 'logical_forms_captcha', null )
	];
	$patch = CaptchaSettings::get();
	$patch['secret_key'] = '';
	$ok( CaptchaSettings::save( $patch ) );
	$assert( 'TransferQaSecret' === CaptchaSettings::get()['secret_key'], 'Ordinary CAPTCHA Save still retains a blank password; only complete import clears it' );
	$throw = static function () {
		throw new RuntimeException( 'Transfer QA preparation rejection' );
	};
	add_filter( 'logical_forms_settings_import_prepare', $throw );
	$assert( is_wp_error( API::import_settings( $settings ) ), 'A throwing preparation filter reports failure before either settings write' );
	remove_filter( 'logical_forms_settings_import_prepare', $throw );
} finally {
	remove_filter( 'pre_update_option_logical_forms_captcha', $block );

	foreach ( $originals as $option => $original ) {
		if ( get_option( $option, null ) !== $expected[ $option ] ) {
			throw new RuntimeException( 'Concurrent settings edit preserved; restore stopped.' );
		}

		if ( null === $original ) {
			delete_option( $option );
		} else {
			update_option( $option, $original, false );
		}
	}
}

global $wpdb;

foreach ( $fixture['flows'] as $method => $flow ) {
	$entries = $ok( API::query_entries( [ 'form_id' => $flow['id'] ] ) );
	$assert( 2 === $entries['total'], $method . ': exactly one accepted entry per JS/no-JS submission' );
	$assert( 0 === (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE form_id=%d', LogicalForms\Actions\RunStorage::table(), $flow['id'] ) ), $method . ': disabled source notifications stay disabled after import' );
}

file_put_contents( LFORMS_PATH . '.cache/transfer/final-checks.json', wp_json_encode( $checks, JSON_PRETTY_PRINT ) );
echo count( $checks ) . " transfer portability and settings failure checks passed.\n";
