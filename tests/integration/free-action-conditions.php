<?php
/**
 * Exercise a saved Pro-era form across independent plugin activation states.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Forms\Templates;
use LogicalForms\Loader;
use LogicalForms\Notifications\Delivery;
use LogicalForms\Submissions\Browser;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'lf_free_conditions_qa' !== DB_NAME || ! current_user_can( 'manage_options' ) ) {
	throw new RuntimeException( 'Run only on the disposable action-condition database as an administrator.' );
}

$phase = getenv( 'LF_CONDITION_PHASE' );
$check = static function ( $result, string $message ): void {
	if ( ! $result ) {
		throw new RuntimeException( $message );
	}
};
$ok = static function ( $result ) {
	if ( is_wp_error( $result ) ) {
		throw new RuntimeException( $result->get_error_message() );
	}

	return $result;
};
$pro   = is_plugin_active( 'logical-forms-pro/logical-forms-pro.php' );
$group = [
	'enabled'  => true,
	'relation' => 'all',
	'rules'    => [
		[
			'field'    => 1,
			'input'    => '',
			'operator' => 'is',
			'value'    => 'Sales',
		],
	],
];

if ( 'seed' === $phase ) {
	$check( $pro && ! get_option( 'lf_qa_existing_action_form' ), 'Seed once with the original Pro-active installation.' );
	$form = $ok( API::create_form( [
		'title'      => 'Existing conditional sales enquiry',
		'status'     => 'active',
		'definition' => Templates::definition( [
			1 => [
				'type'     => 'text',
				'settings' => [ 'label' => 'Department' ],
			],
		] ),
	] ) );
	$form = $ok( API::update_form_action( $form['id'], 1, [ 'settings' => [ 'message' => 'Default response' ] ], $form['version'] ) )['form'];
	$form = $ok( API::update_form_action( $form['id'], 2, [
		'settings'          => [
			'to'      => 'sales@example.invalid',
			'subject' => 'Sales enquiry',
			'message' => 'Department: {field:1}',
		],
		'conditional_logic' => $group,
	], $form['version'] ) )['form'];
	$form = $ok( API::add_form_action( $form['id'], [
		'type'              => 'confirmation',
		'name'              => 'Sales response',
		'settings'          => [ 'message' => 'Sales response' ],
		'conditional_logic' => $group,
	], $form['version'] ) )['form'];
	$ok( Delivery::update( 'synchronous', $ok( Delivery::settings() )['version'] ) );
	add_option( 'lf_qa_existing_action_form', [
		'id'      => $form['id'],
		'version' => $form['version'],
		'actions' => $form['definition']['actions'],
	] );
	echo "Existing conditional form saved.\n";
	return;
}

$expected = [ 'free', 'pro' ];
$check( in_array( $phase, $expected, true ) && $pro === ( 'pro' === $phase ), 'Unexpected Pro activation state.' );
$saved = get_option( 'lf_qa_existing_action_form' );
$form  = $ok( API::get_form( $saved['id'] ) );
$check( $form['version'] === $saved['version'] && $form['definition']['actions'] === $saved['actions'], 'Existing form version, rules and order must survive unchanged.' );
$admin = get_current_user_id();
$mail  = [];
add_filter( 'pre_wp_mail', static function ( $result, $attributes ) use ( &$mail ) {
	$mail[] = $attributes;
	return true;
}, 100, 2 );
wp_set_current_user( 0 );
$_SERVER['REQUEST_METHOD']   = 'POST';
$_COOKIE[ Browser::COOKIE ] = str_repeat( 'a', 64 );
$cases = [
	'Sales'   => 'Sales response',
	'Support' => 'Default response',
];

foreach ( $cases as $value => $message ) {
	wp_set_current_user( $admin );
	$entry_query = [ 'form_id' => $form['id'] ];
	$entry_count = $ok( API::query_entries( $entry_query ) )['total'];
	wp_set_current_user( 0 );
	$request             = $ok( Browser::issue( $form ) );
	$request['complete'] = $request['token'];
	$request['website']  = '';
	$before              = count( $mail );
	$accepted            = $ok( Loader::submissions()->submit( $request, [ 1 => $value ] ) );
	$check( $accepted['accepted'] && $message === $accepted['confirmation']['message'], 'Incorrect confirmation for ' . $value );
	$check( count( $mail ) === $before + ( 'Sales' === $value ? 1 : 0 ), 'Unexpected email count for ' . $value );

	if ( 'Sales' === $value ) {
		$check( in_array( 'sales@example.invalid', (array) $mail[ $before ]['to'], true ) && 'Sales enquiry' === $mail[ $before ]['subject'], 'Wrong sales email.' );
	}

	$replay = $ok( Loader::submissions()->submit( $request, [ 1 => $value ] ) );
	$check( $replay['accepted'] && 1 === count( $mail ), 'Replay sent email.' );
	wp_set_current_user( $admin );
	$entries = $ok( API::query_entries( $entry_query ) );
	$check( $entry_count + 1 === $entries['total'], 'Submission and replay must create one entry.' );
	$runs   = $ok( API::query_action_runs( [ 'entry_id' => $entries['items'][0]['id'] ] ) );
	$status = 'Sales' === $value ? 'sent' : 'skipped';
	$check( 1 === $runs['total'] && $status === $runs['items'][0]['status'], 'Unexpected persisted notification outcome for ' . $value );
	wp_set_current_user( 0 );
}

echo "Saved form passed with Pro $phase. Sales sent once, Support skipped, confirmations and replays verified.\n";
