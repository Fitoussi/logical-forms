<?php
/**
 * Shared settings, provider validation and versioned persistence acceptance.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Loader;
use LogicalForms\Settings\Schema;
use LogicalForms\Admin\SettingControls as Controls;
use LogicalForms\Tests\SettingDeclarations;
use LogicalForms\Tests\FieldOperations;
use LogicalForms\Actions\Registry;
use LogicalForms\Admin\SettingControls;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'gmwdev.local' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	exit;
}

require_once WP_PLUGIN_DIR . '/logical-forms/tests/support/Fields.php';

$checks = [];
$assert = static function ( $condition, $label ) use ( &$checks ) {
	if ( ! $condition ) {
		throw new RuntimeException( $label );
	}

	$checks[] = $label;
};
$ok = static function ( $value ) {
	if ( is_wp_error( $value ) ) {
		throw new RuntimeException( $value->get_error_code() . ': ' . $value->get_error_message() );
	}

	return $value;
};
$path = LFORMS_PATH . '.cache/choices/fixtures.json';
$fixture = json_decode( file_get_contents( $path ), true );
$form = $ok( API::get_form( $fixture['form_id'] ) );
$definition = Loader::fields()->definitions()['qa_extension'];
$option = $definition['settings']['location'];
$schema = $ok( Schema::declarations( [ 'location' => $option ] ) );
$assert( $schema['location']['provider'] === $option['provider'], 'Nested extension metadata survives the common declaration contract' );
$assert( Controls::supports( 'qa_settings' ), 'Named PHP control registers before field providers' );
$assert( is_wp_error( SettingDeclarations::values( [ 'text' => "\xFF" ], [ 'text' => SettingDeclarations::make( 'text', [ [ 'label' => 'UTF-8 text' ] ] ) ] ) ), 'Invalid UTF-8 is rejected before ordinary text normalization' );
$assert( is_wp_error( Controls::register( 'qa_settings', [ LogicalFormsExtensionQa::class, 'render' ], [ LogicalFormsExtensionQa::class, 'submitted' ] ) ), 'Duplicate controls fail without replacing the registered adapter' );
$assert( is_wp_error( Controls::register( 'text', [ LogicalFormsExtensionQa::class, 'render' ], [ LogicalFormsExtensionQa::class, 'submitted' ] ) ), 'Custom registrations cannot replace core control adapters' );
$assert( is_wp_error( Schema::register_rule( 'required', [ LogicalFormsExtensionQa::class, 'rule_declaration' ], [ LogicalFormsExtensionQa::class, 'rule_value' ] ) ), 'Core validation rules cannot be replaced' );
$bad = $option;
$bad['rules'] = [ 'unregistered_rule' => true ];
$assert( is_wp_error( Schema::declarations( [ 'location' => $bad ] ) ), 'Unimplemented rules are rejected rather than silently ignored' );
$bad['rules'] = [ 'qa_country' => [] ];
$assert( is_wp_error( Schema::declarations( [ 'location' => $bad ] ) ), 'Custom declaration validation rejects malformed rule arguments' );
$bad = $option;
$bad['provider'] = new stdClass();
$assert( is_wp_error( Schema::declarations( [ 'location' => $bad ] ) ), 'Metadata rejects PHP objects even when JSON encoding could succeed' );
$assert( is_wp_error( SettingControls::submitted( [ 'location' => '{bad' ], $schema ) ), 'A throwing custom transport parser fails safely' );
$assert( is_wp_error( SettingControls::submitted( [ 'unexpected' => 'x' ], $schema ) ), 'Custom adapters do not accept undeclared request settings' );
$native = $ok( SettingControls::submitted( [ 'location' => '{"country":"US","limit":4}' ], $schema ) );
$assert( [
	'country' => 'US',
	'limit'   => 4
] === $native['location'], 'HTTP custom control converts JSON text to a native settings map' );
$assert( is_wp_error( Schema::values( [
	'location' => [
		'country' => 'GB',
		'limit'   => 4
	]
], $schema ) ), 'Custom native-value rules run for API callers without a browser' );
$processor = new FieldOperations( Loader::fields() );
$field = $ok( $processor->prepare( [
	'type'     => 'qa_extension',
	'settings' => [
		'location' => [
			'country' => ' us ',
			'limit'   => 4
		]
	]
] ) );
$assert( 'US' === $field['settings']['location']['country'], 'Field provider normalization runs before shared validation' );
$assert( is_wp_error( $processor->prepare( [
	'type'     => 'qa_extension',
	'settings' => [
		'location' => [
			'country' => 'US',
			'limit'   => 9
		]
	]
] ) ), 'Field provider validates relationships after common shape/rule checks' );
$assert( is_wp_error( $processor->prepare( [
	'type'     => 'qa_extension',
	'settings' => [ 'location' => '{"country":"US"}' ]
] ) ), 'Native APIs do not interpret transport JSON strings as structured values' );
$assert( is_wp_error( $processor->process( $field, [ 'country' => 'US' ] ) ), 'This milestone does not enable structured submitted values' );
$registry = Registry::core();
$ok( $registry->register( new LogicalFormsExtensionQaAction() ) );
$action_schema = $ok( $registry->get( 'qa_settings_task' )->get_settings_fields( $form ) );
$assert( $action_schema['location']['provider'] === $option['provider'], 'Actions retain the same custom declaration metadata as Fields' );
$action_settings = $ok( $ok( $registry->create( [
	'type'     => 'qa_settings_task',
	'settings' => [
		'location' => [
			'country' => ' us ',
			'limit'   => 5
		]
	],
] ) )->prepare_settings( $form ) );
$assert( 'US' === $action_settings['location']['country'], 'Actions normalize and validate structured settings through the shared contract' );
$assert( is_wp_error( $ok( $registry->create( [
	'type'     => 'qa_settings_task',
	'settings' => [
		'location' => [
			'country' => 'US',
			'limit'   => 9
		]
	],
] ) )->prepare_settings( $form ) ), 'Action provider validation remains authoritative' );
$assert( is_wp_error( $ok( $registry->create( [
	'type'     => 'qa_settings_task',
	'settings' => [ 'extra' => 'x' ]
] ) )->prepare_settings( $form ) ), 'Action APIs reject undeclared settings' );
$invalid_default = [
	'bad' => [
		'type'       => 'text',
		'value_type' => 'integer',
		'label'      => 'Bad',
		'default'    => '3'
	]
];
$assert( is_wp_error( Schema::declarations( $invalid_default ) ), 'Default values require their declared native shape' );
$required_declaration = [
	'needed' => [
		'type'       => 'text',
		'value_type' => 'string',
		'label'      => 'Required',
		'rules'      => [ 'required' => true ]
	]
];
$assert( is_wp_error( Schema::values( [], $ok( Schema::declarations( $required_declaration ) ) ) ), 'Required settings without defaults cannot disappear silently' );

$native_values = [
	'integer'     => 4,
	'number'      => 4.5,
	'array'       => [ [ 'position' => 1 ], [ 'position' => 1 ] ],
	'object'      => [
		'lat' => 21.3,
		'lng' => -157.8
	],
	'string_list' => [ 'a', 'a' ]
];

foreach ( $native_values as $type => $value ) {
	$declaration = [
		'type'       => 'headless_custom',
		'value_type' => $type,
		'label'      => 'Native setting',
		'default'    => $value
	];
	$prepared = $ok( Schema::declarations( [ 'native' => $declaration ] ) );
	$assert( $ok( Schema::values( [], $prepared ) )['native'] === $value, 'Native setting preserves shape, order and duplicates: ' . $type );
}

$headless = SettingDeclarations::make( 'text', [
	[
		'type'  => 'headless_custom',
		'label' => 'Retained setting'
	],
] );
$assert( true === SettingDeclarations::schema( [ 'native' => $headless ] ), 'A missing UI adapter does not prevent headless settings validation' );
$assert( is_wp_error( SettingControls::submitted( [ 'native' => 'change' ], [ 'native' => $headless ] ) ), 'An unavailable UI adapter blocks form saves instead of resetting data' );

if ( ! isset( $fixture['extension_field_id'] ) ) {
	$added = $ok( API::add_field( $form['id'], $field, [], $form['version'] ) );
	$fixture['extension_field_id'] = $added['field_id'];
	$form = $added['form'];
	file_put_contents( $path, wp_json_encode( $fixture ) );
}

$field_id = $fixture['extension_field_id'];
$held = $form['version'];
$saved = $ok( API::update_field( $form['id'], $field_id, [
	'settings' => [
		'location' => [
			'country' => ' us ',
			'limit'   => 5
		]
	]
], $held ) );
$form = $ok( API::get_form( $form['id'] ) );
$assert( [
	'country' => 'US',
	'limit'   => 5
] === $form['definition']['fields'][ $field_id ]['settings']['location'], 'Versioned field save round-trips native structured settings through the database' );
$assert( is_wp_error( API::update_field( $form['id'], $field_id, [
	'settings' => [
		'location' => [
			'country' => 'US',
			'limit'   => 6
		]
	]
], $held ) ), 'Stale versions cannot overwrite custom settings' );
$assert( is_wp_error( API::update_field( $form['id'], $field_id, [
	'settings' => [
		'location' => [
			'country' => 'US',
			'limit'   => 9
		]
	]
], $form['version'] ) ), 'Invalid provider settings do not reach persistence' );
$assert( $form === API::get_form( $form['id'] ), 'Validation and stale failures preserve the complete saved form/version' );
$existing = array_filter( $form['definition']['actions']['items'], static function ( $item ) { return 'qa_settings_task' === $item['type']; } );
$task_configuration = [
	'type'     => 'qa_settings_task',
	'name'     => 'Disabled settings fixture',
	'enabled'  => false,
	'settings' => $action_settings
];

if ( ! $existing ) {
	$ok( API::add_form_action( $form['id'], $task_configuration, $form['version'] ) );
}

$form = $ok( API::get_form( $form['id'] ) );
$found = array_filter( $form['definition']['actions']['items'], static function ( $item ) { return 'qa_settings_task' === $item['type']; } );
$assert( count( $found ) === 1 && reset( $found )['settings']['location']['limit'] === 5, 'Action instances round-trip structured settings without queuing execution' );
$before = $form;
$user = get_current_user_id();
wp_set_current_user( 0 );
$assert( is_wp_error( API::update_field( $form['id'], $field_id, [ 'settings' => [ 'label' => 'Denied' ] ], $form['version'] ) ), 'Custom settings retain management capability guards' );
wp_set_current_user( $user );
$assert( $before === API::get_form( $form['id'] ), 'Unauthorized writes leave saved settings and versions unchanged' );
file_put_contents( LFORMS_PATH . 'artifacts/settings-extension/integration.json', wp_json_encode( [
	'passed' => count( $checks ),
	'checks' => $checks
], JSON_PRETTY_PRINT ) );
echo count( $checks ) . " settings extension checks passed.\n";
