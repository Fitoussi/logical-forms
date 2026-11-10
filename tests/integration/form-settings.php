<?php
/**
 * General Settings acceptance with a disposable browser fixture ledger.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Admin\Forms\Settings\FormSettings;
use LogicalForms\Forms\Settings;
use LogicalForms\Database\Installer;
use LogicalForms\Loader;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'gmwdev.local' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	exit;
}

global $wpdb;
$ledger = LFORMS_PATH . '.cache/form-settings-fixture.json';
$mode   = getenv( 'LFORMS_GENERAL_QA_MODE' );
$ok     = static function ( $result ) {
	if ( is_wp_error( $result ) ) {
		throw new RuntimeException( $result->get_error_code() . ': ' . $result->get_error_message() );
	}

	return $result;
};

if ( 'cleanup' === $mode ) {
	$fixture = json_decode( file_get_contents( $ledger ), true );
	$wpdb->delete( \LogicalForms\Actions\RunStorage::table(), [ 'form_id' => $fixture['form_id'] ] );
	$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE form_id=%d', Installer::index_table(), $fixture['form_id'] ) );
	$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE form_id=%d', Installer::entries_table(), $fixture['form_id'] ) );
	$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE id=%d', Installer::table(), $fixture['form_id'] ) );

	if ( ! empty( $fixture['page_id'] ) ) {
		wp_delete_post( $fixture['page_id'], true );
	}

	unlink( $ledger );
	echo "Removed only the General Settings fixtures.\n";
	return;
}

if ( file_exists( $ledger ) ) {
	throw new RuntimeException( 'General Settings fixture ledger already exists; clean it explicitly first.' );
}

$checks  = [];
$assert  = static function ( $condition, $label ) use ( &$checks ) {
	if ( ! $condition ) {
		throw new RuntimeException( $label );
	}

	$checks[] = $label;
};
$form    = $ok(
	API::create_form(
		[
			'title'      => 'General Settings QA',
			'status'     => 'active',
			'definition' => [
				'fields' => [
					1 => [
						'type'     => 'email',
						'settings' => [
							'label'    => 'Email',
							'required' => true,
						],
					],
					2 => [
						'type'     => 'paragraph',
						'settings' => [
							'label' => 'Message',
						],
					],
				],
				'layout' => [
					'rows' => [
						[
							'id'     => 'qa_row',
							'fields' => [
								1,
								2,
							],
						],
					],
				],
			],
		]
	)
);
$fixture = [
	'form_id' => $form['id'],
];
file_put_contents( $ledger, wp_json_encode( $fixture ) );
$id = $form['id'];
// Creation prepares nested Appearance defaults before storage.
$defaults = $ok( Settings::prepare( Settings::defaults() ) );
$assert( $form['definition']['settings'] === $defaults, 'New forms resolve the prepared shared native defaults' );
$settings = $ok( API::get_form_settings( $id ) );
$assert( $settings['version'] === $form['version'] && $settings['title'] === $form['title'], 'Settings read exposes the held version and canonical identity' );
$same = $ok( API::update_form_settings( $id, [], $form['version'] ) );
$assert( $same['version'] === $form['version'], 'Canonical no-op retains the form version' );
$layout = $form['definition']['layout'];
$fields = $form['definition']['fields'];
$form   = $ok(
	API::update_form_settings(
		$id,
		[
			'settings' => [
				'description'      => "Question & value\nSecond line",
				'show_title'       => false,
				'form_class'       => 'qa-form   custom_form qa-form',
				'button_class'     => 'qa-submit',
				'submit_label'     => 'Send QA',
				'processing_label' => 'Sending QA…',
			],
		],
		$form['version']
	)
);
$assert( $fields === $form['definition']['fields'] && $layout === $form['definition']['layout'] && 3 === $form['next_field_id'], 'Settings patches preserve fields, layout and server allocation' );
$assert( 'qa-form custom_form' === $form['definition']['settings']['form_class'], 'CSS class tokens normalize spacing and duplicates' );
$assert( 'logical_forms_conflict' === API::update_form_settings( $id, [], $form['version'] - 1 )->get_error_code(), 'Stale settings versions fail before writing' );

$invalids = [
	[
		'show_title' => 'false',
	],
	[
		'submit_label' => '',
	],
	[
		'processing_label' => [],
	],
	[
		'form_class' => 'a" onclick="alert(1)',
	],
	[
		'unknown' => 'unsupported',
	],
	[
		'description' => str_repeat( 'x', 10001 ),
	],
];

foreach ( $invalids as $invalid ) {
	$result = API::update_form_settings(
		$id,
		[
			'settings' => $invalid,
		],
		$form['version']
	);
	$assert( is_wp_error( $result ) && API::get_form( $id )['version'] === $form['version'], 'Invalid native settings rejected: ' . array_key_first( $invalid ) );
}

$html = $ok( Loader::renderer()->preview( $id ) );
$assert( str_contains( $html, 'logical-forms-title--hidden' ) && str_contains( $html, 'aria-labelledby=' ), 'Hidden visual title retains the accessible form name' );
$assert( str_contains( $html, 'Question &amp; value' ) && str_contains( $html, 'qa-form custom_form' ) && str_contains( $html, 'class="qa-submit"' ), 'Shared frontend rendering applies escaped description and CSS classes' );
$assert( str_contains( $html, '>Send QA</button>' ) && str_contains( $html, 'type="submit"' ), 'Saved Preview applies labels to the real submit control' );
$form = $ok(
	API::update_form_settings(
		$id,
		[
			'settings' => [
				'show_description' => false,
			],
		],
		$form['version']
	)
);
$assert( ! str_contains( $ok( Loader::renderer()->preview( $id ) ), '<p class="logical-forms-description"' ), 'Description visibility is respected' );
$form['definition']['fields'][1]['settings']['label'] = 'Your email';
$form = $ok(
	API::update_form(
		$id,
		[
			'definition' => $form['definition'],
		],
		$form['version']
	)
);
$assert( 'Send QA' === $form['definition']['settings']['submit_label'], 'Builder-shaped saves retain General Settings' );
$guard = static function () {
	return new WP_Error( 'qa_veto', 'QA veto' );
};
add_filter( 'logical_forms_form_settings_validation', $guard );
$assert( 'qa_veto' === API::update_form_settings( $id, [], $form['version'] )->get_error_code(), 'Settings validation extension can veto a save' );
remove_filter( 'logical_forms_form_settings_validation', $guard );
$screen            = new FormSettings();
$additional_values = [
	'description',
	'show_title',
	'show_description',
	'honeypot',
	'require_login',
	'login_message',
	'submission_method',
	'description_position',
	'validation_position',
	'sub_label_position',
	'form_class',
];
$input                                 = [
	'form_id'  => (string) $id,
	'version'  => (string) $form['version'],
	'nonce'    => wp_create_nonce( 'lforms_general:' . $id ),
	'complete' => '1',
	'title'    => 'General Settings QA',
	'status'   => 'active',
	'settings' => array_map(
		static function ( $value ) {
			return is_bool( $value ) ? ( $value ? '1' : '0' ) : (string) $value;
		},
		array_intersect_key( $form['definition']['settings'], array_flip( $additional_values ) )
	),
];
$input['settings']['show_title']       = '1';
$input['settings']['show_description'] = '1';
$button_before                         = array_diff_key( $form['definition']['settings'], $input['settings'] );
$form                                  = $ok( $screen->process( $input, $id ) );
$assert( $button_before === array_intersect_key( $form['definition']['settings'], $button_before ), 'General POST preserves every builder-owned setting without resubmitting it' );
$assert( true === $form['definition']['settings']['show_title'], 'Native POST converts explicit checkbox values through the same API' );
$input['version']                = (string) $form['version'];
$bad                             = $input;
$bad['settings']['submit_label'] = 'Forged General button';
$assert( is_wp_error( $screen->process( $bad, $id ) ) && API::get_form( $id )['version'] === $form['version'], 'General POST rejects builder-owned keys without writing' );

$keys = [
	'nonce',
	'form_id',
	'complete',
	'version',
];

foreach ( $keys as $key ) {
	$bad = $input;
	unset( $bad[ $key ] );
	$assert( is_wp_error( $screen->process( $bad, $id ) ), 'Missing request guard rejected: ' . $key );
}

$bad          = $input;
$bad['nonce'] = wp_create_nonce( 'lforms_general:' . ( $id + 1 ) );
$assert( is_wp_error( $screen->process( $bad, $id ) ), 'Nonce cannot be moved to another form' );
$user = get_current_user_id();
wp_set_current_user( 0 );
$api_denied    = API::update_form_settings( $id, [], $form['version'] );
$screen_denied = $screen->process( $input, $id );
$assert( is_wp_error( $api_denied ) && 403 === $api_denied->get_error_data()['status'], 'Anonymous PHP cannot save form settings through the API' );
$assert( is_wp_error( $screen_denied ) && 'logical_forms_settings_forbidden' === $screen_denied->get_error_code(), 'Anonymous requests cannot save form settings through the native POST handler' );
wp_set_current_user( $user );

// Optional settings use their shared defaults without rewriting stored records.
$complete               = $form['definition'];
$incomplete             = $complete;
$incomplete['settings'] = [
	'submit_label' => 'Incomplete stored settings',
];
$wpdb->update(
	Installer::table(),
	[
		'definition' => wp_json_encode( $incomplete ),
	],
	[
		'id' => $id,
	]
);
$before = $wpdb->get_var( $wpdb->prepare( 'SELECT definition FROM %i WHERE id=%d', Installer::table(), $id ) );
wp_set_current_user( 0 );
$defaulted = $ok( API::get_form_settings( $id ) );
$assert( 'Incomplete stored settings' === $defaulted['settings']['submit_label'] && 'ajax' === $defaulted['settings']['submission_method'], 'Omitted optional settings use shared defaults while retaining saved values' );
$assert( $before === $wpdb->get_var( $wpdb->prepare( 'SELECT definition FROM %i WHERE id=%d', Installer::table(), $id ) ), 'Defaulted reads leave stored settings untouched' );
wp_set_current_user( $user );
$wpdb->update(
	Installer::table(),
	[
		'definition' => wp_json_encode( $complete ),
	],
	[
		'id' => $id,
	]
);
$read  = $ok( API::get_form_settings( $id ) );
$form  = $ok(
	API::update_form_settings(
		$id,
		[
			'settings' => [
				'description' => 'Disposable General Settings browser fixture.',
			],
		],
		$read['version']
	)
);
$entry = $ok(
	API::create_entry(
		$id,
		[
			1 => 'qa@example.test',
			2 => 'Retained value',
		],
		$form['version']
	)
);
$form  = $ok(
	API::update_form_settings(
		$id,
		[
			'status' => 'inactive',
		],
		$form['version']
	)
);
$assert( is_wp_error( API::render_form( $id ) ) && API::get_entry( $entry['id'] )['field_values'][2] === 'Retained value', 'Inactive setting blocks public rendering without deleting entries' );
$form                = $ok(
	API::update_form_settings(
		$id,
		[
			'status' => 'active',
		],
		$form['version']
	)
);
$fixture['entry_id'] = $entry['id'];
$fixture['page_id']  = $ok(
	wp_insert_post(
		[
			'post_title'   => 'General Settings QA',
			'post_status'  => 'publish',
			'post_type'    => 'page',
			'post_content' => '[logical_forms id="' . $id . '"]',
		],
		true
	)
);
$fixture['url']      = FormSettings::url( $id );
$fixture['page_url'] = get_permalink( $fixture['page_id'] );
file_put_contents( $ledger, wp_json_encode( $fixture ) );
file_put_contents( LFORMS_PATH . 'artifacts/form-settings/integration.json', wp_json_encode( $checks, JSON_PRETTY_PRINT ) );
echo wp_json_encode(
	[
		'passed'      => count( $checks ),
		'fixture_url' => $fixture['url'],
		'page_url'    => $fixture['page_url'],
	]
);
