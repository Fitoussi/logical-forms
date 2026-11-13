<?php
/**
 * Run the active, inactive and reactivated phases on isolated WordPress.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Actions\Responses;
use LogicalForms\Admin\Forms\Settings\ActionSettings;
use LogicalForms\Admin\Forms\Settings\Confirmations;
use LogicalForms\Database\Installer;
use LogicalForms\Forms\Definition;
use LogicalForms\Loader;
use LogicalForms\Submissions\Browser;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'lf-confirmations.test' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	throw new RuntimeException( 'Run only on the isolated Confirmation QA site.' );
}

global $wpdb;
$phase  = $args[0] ?? '';
$phases = [ 'active', 'inactive', 'reactivated' ];
$admin  = get_current_user_id();
$checks = 0;
$assert = static function ( bool $passed, string $label ) use ( &$checks ): void {
	if ( ! $passed ) {
		throw new RuntimeException( $label );
	}

	++$checks;
};
$ok     = static function ( $result ) {
	if ( is_wp_error( $result ) ) {
		throw new RuntimeException( $result->get_error_code() . ': ' . $result->get_error_message() );
	}

	return $result;
};

$assert( $admin > 0 && in_array( $phase, $phases, true ), 'Choose a test phase and an administrator.' );
$active       = 'inactive' !== $phase;
$addon_loaded = false !== has_filter( 'logical_forms_action_settings_fields', 'logical_forms_qa_confirmation_fields' );
$assert( $active === $addon_loaded, 'The test add-on is loaded in the correct phase.' );

add_filter( 'pre_schedule_event', '__return_false' );
add_filter( 'pre_wp_mail', '__return_true', PHP_INT_MAX );

$state = get_option( 'lf_qa_confirmation_state', [] );

if ( 'active' === $phase ) {
	$assert( [] === $state, 'Start on a fresh test site.' );
	$page  = $ok(
		wp_insert_post(
			[
				'post_title'  => 'Confirmation QA target',
				'post_type'   => 'page',
				'post_status' => 'publish',
			],
			true
		)
	);
	$state = [ 'page_id' => $page ];
}

$page_url         = Responses::page( $state['page_id'] );
$redirect_url     = 'https://example.test/confirmation?source=qa';
$editor           = new ActionSettings();
$native_save      = static function ( array $form, array $settings ) use ( $editor ) {
	$id   = $form['id'];
	$data = $editor->prepare(
		[
			'form'    => $form,
			'section' => 'confirmations',
			'tab'     => Confirmations::screen(),
		],
		'1'
	);
	$post = [
		'_wpnonce'  => wp_create_nonce( 'lforms_action_settings:' . $id . ':confirmations:1:save' ),
		'action_id' => '1',
		'version'   => (string) $form['version'],
		'command'   => 'save',
		'name'      => $data['item']['name'],
		'enabled'   => '1',
		'complete'  => '1',
		'settings'  => $settings,
	];
	return $editor->process( $post, $data );
};
$settings_by_mode = [
	'message'  => [
		'mode'    => 'message',
		'format'  => 'html',
		'message' => '<p>Thanks, {field:1}.</p>',
	],
	'page'     => [
		'mode'             => 'page',
		'page_id'          => (string) $state['page_id'],
		'query_parameters' => 'reference={form_id}',
	],
	'redirect' => [
		'mode'             => 'redirect',
		'url'              => $redirect_url,
		'query_parameters' => 'reference={form_id}',
	],
];
$invalid_settings = [
	'message'  => [ 'message' => '' ],
	'page'     => [ 'page_id' => '0' ],
	'redirect' => [ 'url' => 'javascript:alert(1)' ],
];

foreach ( $settings_by_mode as $mode => $settings ) {
	if ( 'active' === $phase ) {
		$form           = $ok( API::create_form( [ 'title' => 'Confirmation QA ' . $mode ] ) );
		$form           = $ok( API::add_field( $form['id'], [ 'type' => 'text' ], [], $form['version'] ) )['form'];
		$form           = $ok( API::update_form_action( $form['id'], 2, [ 'enabled' => false ], $form['version'] ) )['form'];
		$id             = $form['id'];
		$state[ $mode ] = $id;

		$document                                             = $form['definition'];
		$document['actions']['items'][1]['settings']['qa_unused'] = [ 'keep' => $mode ];
		// Seed an already-saved value whose declaration is no longer available.
		$assert( 1 === $wpdb->update( Installer::table(), [ 'definition' => Definition::json( $document ) ], [ 'id' => $id ] ), "Seed the extra saved key for $mode." );
		$form = $ok( API::get_form( $id ) );
		$form = $ok( $native_save( $form, $settings + [ 'qa_confirmation_variant' => 'saved' ] ) )['form'];
	} else {
		$id   = $state[ $mode ];
		$form = $ok( API::get_form( $id ) );
	}

	$fields = $ok( Loader::actions()->fields( $id, 1 ) );
	$assert( $active === isset( $fields['qa_confirmation_variant'] ) && ! isset( $fields['qa_unused'] ), "Only declared controls appear for $mode." );

	if ( 'inactive' === $phase ) {
		// Exercise the normal editor while inactive, including replacing core mode fields.
		$other_mode = 'message' === $mode ? 'page' : 'message';
		$form       = $ok( $native_save( $form, $settings_by_mode[ $other_mode ] ) )['form'];
		$form       = $ok( $native_save( $form, $settings ) )['form'];
		$document   = $form['definition'];
		$document['actions']['items'][1]['settings'] = array_intersect_key( $document['actions']['items'][1]['settings'], $fields );
		$form = $ok( API::update_form( $id, [ 'definition' => $document ], $form['version'] ) );
	}

	$saved             = $form['definition']['actions']['items'][1]['settings'];
	$expected_settings = $settings;

	if ( 'page' === $mode ) {
		$expected_settings['page_id'] = $state['page_id'];
	}

	$expected_settings['qa_confirmation_variant'] = 'saved';
	$expected_settings['qa_unused']               = [ 'keep' => $mode ];
	ksort( $saved );
	ksort( $expected_settings );
	$assert( $expected_settings === $saved, "Only the selected core mode and retained values are stored for $mode." );

	$result = $native_save( $form, array_replace( $settings, $invalid_settings[ $mode ] ) );
	$assert( is_wp_error( $result ) && $form === $ok( API::get_form( $id ) ), "Reject an invalid core response for $mode." );

	$rejected = [
		'qa_unused'               => 'changed',
		'qa_forged'               => 'new',
		'qa_confirmation_variant' => 'invalid',
	];

	foreach ( $rejected as $key => $value ) {
		$result = API::update_form_action( $id, 1, [ 'settings' => [ $key => $value ] ], $form['version'] );
		$assert( is_wp_error( $result ) && $form === $ok( API::get_form( $id ) ), "Reject an invalid patch to $key for $mode." );
	}

	wp_set_current_user( 0 );
	$_COOKIE[ Browser::COOKIE ] = str_repeat( 'c', 64 );

	try {
		$request             = $ok( Browser::issue( $form ) );
		$request['complete'] = $request['token'];
		$request['website']  = '';
		$request['fields']   = [ 1 => 'QA visitor' ];
		$result              = Loader::submissions()->request( $request );
	} finally {
		wp_set_current_user( $admin );
	}

	$assert( ! empty( $result['accepted'] ), "Accept the signed submission for $mode." );

	if ( 'message' === $mode ) {
		$expected = [
			'type'    => 'message',
			'format'  => 'html',
			'message' => '<p>Thanks, QA visitor.</p>',
		];
	} else {
		$url      = 'page' === $mode ? $page_url : $redirect_url;
		$expected = [
			'type' => 'redirect',
			'url'  => add_query_arg( 'reference', $id, $url ),
		];
	}

	$assert( $expected === $result['confirmation'], "Return the configured response for $mode." );
}

update_option( 'lf_qa_confirmation_state', $state );
WP_CLI::success( "Confirmation retention ($phase): $checks checks passed." );
