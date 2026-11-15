<?php
/**
 * Verify saved Pro field options across an isolated activation cycle.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\Admin\Forms\Builder\Fields;
use LogicalForms\API;
use LogicalForms\Loader;
use LogicalForms\Submissions\Browser;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || '127.0.0.1' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	throw new RuntimeException( 'Run on isolated loopback WordPress only.' );
}

$path = getenv( 'LFORMS_OPTIONS_FIXTURE' );
$mode = getenv( 'LFORMS_OPTIONS_MODE' );
$ok   = static function ( $result ) {
	if ( is_wp_error( $result ) ) {
		throw new RuntimeException( $result->get_error_code() . ': ' . $result->get_error_message() );
	}

	return $result;
};
$check = static function ( $condition, string $message ): void {
	if ( ! $condition ) {
		throw new RuntimeException( $message );
	}

	WP_CLI::log( 'PASS ' . $message );
};

if ( 'setup' === $mode ) {
	$form       = $ok( API::create_form( [
		'title'  => 'Pro field options QA',
		'status' => 'active',
	] ) );
	$definition = $form['definition'];
	$definition['actions']['items'][2]['enabled'] = false;
	$form        = $ok( API::update_form( $form['id'], [ 'definition' => $definition ], $form['version'] ) );
	$text        = $ok( API::add_field( $form['id'], [
		'type'     => 'text',
		'settings' => [
			'label'  => 'Reference',
			'unique' => true,
		],
	], [], $form['version'] ) );
	$source      = $ok( API::add_field( $form['id'], [
		'type'     => 'number',
		'settings' => [ 'label' => 'Quantity' ],
	], [], $text['form']['version'] ) );
	$total       = $ok( API::add_field( $form['id'], [
		'type'     => 'number',
		'settings' => [
			'label'               => 'Estimated total',
			'calculation_enabled' => true,
			'formula'             => '{field:' . $source['field_id'] . '} * 25',
			'required'            => true,
		],
	], [], $source['form']['version'] ) );
	$fixture = [
		'form'   => $form['id'],
		'text'   => $text['field_id'],
		'source' => $source['field_id'],
		'total'  => $total['field_id'],
	];
	$values  = [
		$fixture['text']   => 'same-reference',
		$fixture['source'] => '2',
		$fixture['total']  => '999',
	];
	$entry   = $ok( API::create_entry( $fixture['form'], $values, $total['form']['version'] ) );
	$fixture['entry'] = $entry['id'];
	$fixture['post']  = wp_insert_post( [
		'post_status'  => 'publish',
		'post_type'    => 'page',
		'post_title'   => 'Pro field options QA',
		'post_content' => '[logical_forms id="' . $form['id'] . '"]',
	] );
	file_put_contents( $path, wp_json_encode( $fixture ) );
	$check( '50' === $entry['field_values'][ $fixture['total'] ], 'Pro calculates the authoritative total' );
}

$fixture = json_decode( file_get_contents( $path ), true );
$form    = $ok( API::get_form( $fixture['form'] ) );
$id      = $form['id'];
$text    = $fixture['text'];
$source  = $fixture['source'];
$total   = $fixture['total'];
$values  = [
	$text   => 'same-reference',
	$source => '3',
	$total  => '999',
];
$html    = $ok( API::render_form( $id ) );
$builder = new Fields( Loader::forms(), Loader::fields() );
$options = $ok( $builder->markup( $id, $text, $form['definition']['fields'][ $text ], $form ) );
$formula = $ok( $builder->markup( $id, $total, $form['definition']['fields'][ $total ], $form ) );
$old     = $ok( API::get_entry( $fixture['entry'] ) );
$check( '50' === $old['field_values'][ $total ], 'Historical total is readable' );
$check( true === $form['definition']['fields'][ $text ]['settings']['unique'], 'Saved uniqueness is retained' );
$check( '{field:' . $source . '} * 25' === $form['definition']['fields'][ $total ]['settings']['formula'], 'Saved formula is retained' );

if ( 'free' === $mode ) {
	$check( false !== strpos( wp_json_encode( $options ), 'data-locked-option' ), 'Free shows the locked No duplicates option' );
	$check( false !== strpos( wp_json_encode( $formula ), 'logical-forms-locked-option-row' ), 'Free shows a locked Calculation row' );
	$check( ! class_exists( 'LogicalFormsPro\\Entries\\Duplicates' ), 'Free does not load the duplicate checker' );
	$check( ! class_exists( 'LogicalFormsPro\\Calculations\\Formula' ), 'Free does not load the formula engine' );
	$check( false === strpos( $html, 'Estimated total' ), 'Free hides the calculated output' );
	$check( is_wp_error( API::update_field( $id, $text, [ 'settings' => [ 'unique' => false ] ], $form['version'] ) ), 'Free rejects a forged uniqueness edit' );
	$check( is_wp_error( API::update_field( $id, $total, [ 'settings' => [ 'formula' => '1' ] ], $form['version'] ) ), 'Free rejects a forged formula edit' );
	$saved = $ok( API::update_field( $id, $text, [ 'settings' => [ 'label' => 'Updated reference' ] ], $form['version'] ) );
	$form  = $saved['form'];
	$check( true === $form['definition']['fields'][ $text ]['settings']['unique'], 'Saving an unrelated edit retains the locked value' );
	$entry = $ok( API::create_entry( $id, $values, $form['version'] ) );
	$check( ! isset( $entry['field_values'][ $total ] ), 'Free accepts the duplicate and discards forged totals' );
	$stream = fopen( 'php://temp', 'w+b' );
	$ok( API::export_entries( $id, [ 'columns' => [ 'field.' . $total ] ], $stream ) );
	rewind( $stream );
	$check( false !== strpos( stream_get_contents( $stream ), '50' ), 'Free CSV retains the historical total' );
	fclose( $stream );
	$_COOKIE[ Browser::COOKIE ] = bin2hex( random_bytes( 32 ) );
	$request = $ok( Browser::issue( $form ) );
	$request['complete'] = $request['token'];
	$request['website']  = '';
	$result = $ok( Loader::submissions()->submit( $request, $values ) );
	$check( $result['accepted'], 'Free accepts a public submission with an inactive required calculation' );
} else {
	$check( false !== strpos( wp_json_encode( $formula ), 'data-calculation-editor' ), 'Pro renders the editable formula controls' );
	$check( false !== strpos( $html, 'data-calculation=' ), 'Pro renders the compiled output' );
	$duplicate = API::create_entry( $id, $values, $form['version'] );
	$check( is_wp_error( $duplicate ) && 'logical_forms_duplicate_value' === $duplicate->get_error_code(), 'Pro rejects a duplicate' );
	$values[ $text ] = 'fresh-' . $mode;
	$result          = $ok( API::create_entry( $id, $values, $form['version'] ) );
	$check( '75' === $result['field_values'][ $total ], 'Pro stores the calculated total' );
}
