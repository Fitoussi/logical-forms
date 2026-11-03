<?php
/**
 * Extension maps, typed storage, retry identities and structured-value cleanup.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Loader;
use LogicalForms\Fields\Text;
use LogicalForms\Fields\Values;
use LogicalForms\Fields\Name;
use LogicalForms\Database\Installer;
use LogicalForms\Submissions\Browser;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'gmwdev.local' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	exit;
}

/**
 * Demonstrate an extension-owned native map without Name-specific restrictions.
 */
class StructuredValuesQa extends Text {

	/**
	 * Test-only provider identity.
	 *
	 * @var string
	 */
	protected string $type = 'qa_structured';

	/**
	 * Native map contract.
	 *
	 * @var string
	 */
	protected string $value_type = 'object';

	/**
	 * Keep JSON leaves native for storage testing.
	 *
	 * @param mixed $raw Native candidate.
	 *
	 * @return mixed Canonical candidate.
	 */
	public function normalize_value( $raw ) {
		return $raw;
	}

	/**
	 * Own map validation rather than inheriting Text's scalar character rules.
	 *
	 * @param mixed $value Native test map.
	 * @param array $form Owning test form.
	 *
	 * @return true Test maps pass after shared native-tree checks.
	 */
	public function validate( $value, array $form ) {
		return true;
	}

	/**
	 * Projections remain provider-owned and may be absent.
	 *
	 * @param mixed $value Canonical map.
	 *
	 * @return array No derived rows.
	 */
	public function get_query_values( $value ): array {
		return [];
	}
}

global $wpdb;
$checks = [];
$form = null;
$ok = static function ( $result ) {
	if ( is_wp_error( $result ) ) {
		throw new RuntimeException( $result->get_error_code() . ': ' . $result->get_error_message() );
	}

	return $result;
};
$assert = static function ( $valid, $label ) use ( &$checks ) {
	if ( ! $valid ) {
		throw new RuntimeException( $label );
	}

	$checks[] = $label;
};
$cookie = $_COOKIE[ Browser::COOKIE ] ?? null;
$_COOKIE[ Browser::COOKIE ] = str_repeat( 'c', 64 );
$ok( Loader::fields()->register( new StructuredValuesQa() ) );

try {
	$actions = \LogicalForms\Actions\Configuration::defaults();
	$actions['items'][2]['enabled'] = false;
	$form = $ok( API::create_form( [
		'title'      => 'Structured values QA ' . wp_generate_uuid4(),
		'status'     => 'active',
		'definition' => [
			'fields'  => [
				1 => [ 'type' => 'qa_structured' ],
				2 => [ 'type' => 'name' ]
			],
			'layout'  => [
				'rows' => [
					[
						'id'     => 'qa_structured',
						'fields' => [ 1, 2 ],
					],
				],
			],
			'actions' => $actions,
		],
	] ) );
	$tree = [
		'point'  => [
			'lat' => 1.5,
			'lng' => -2
		],
		'active' => true,
		'empty'  => null,
		'items'  => [ 'b', 'a', 'a' ]
	];
	$values = [
		1 => $tree,
		2 => [
			'first' => 'Ada',
			'last'  => 'Lovelace'
		]
	];
	$options = [ 'request_key' => wp_generate_uuid4() ];
	$entry = $ok( API::create_entry( $form['id'], $values, $form['version'], $options ) );
	$assert( $tree == API::get_entry( $entry['id'] )['field_values'][1], 'Extension maps round-trip nested maps, ordered lists, booleans, numbers and null' );
	$permuted = $tree;
	$permuted['point'] = [
		'lng' => -2,
		'lat' => 1.5
	];
	$permuted = array_reverse( $permuted, true );
	$values[1] = $permuted;
	$assert( $entry['id'] === $ok( API::create_entry( $form['id'], $values, $form['version'], $options ) )['id'], 'Recursively permuted map keys reuse the accepted API entry' );
	$values[1]['items'] = [ 'a', 'b', 'a' ];
	$assert( is_wp_error( API::create_entry( $form['id'], $values, $form['version'], $options ) ), 'Nested ordered-list permutations conflict instead of being treated as a choice set' );
	$request = $ok( Browser::issue( $form ) );
	$request['complete'] = $request['token'];
	$request['website'] = '';
	$values[1] = $tree;
	$assert( ! is_wp_error( Loader::submissions()->submit( $request, $values ) ), 'Public submission orchestration accepts extension-owned structured maps' );
	$values[1] = $permuted;
	$assert( ! is_wp_error( Loader::submissions()->submit( $request, $values ) ), 'Public retries canonicalize nested named keys identically' );
	$values[1]['items'] = [ 'a', 'b', 'a' ];
	$assert( is_wp_error( Loader::submissions()->submit( $request, $values ) ), 'Public retries retain nested list ordering in the fingerprint' );
	$deep = [ 'leaf' => 'x' ];

	for ( $level = 0; $level < 20; ++$level ) {
		$deep = [ 'node' => $deep ];
	}

	$assert( ! Values::valid( $deep ) && ! Values::valid( [ 'number' => INF ] ) && ! Values::valid( [ 'text' => "\xFF" ] ), 'Structured trees reject excessive nesting, nonfinite numbers and invalid UTF-8' );
	$side_effect = new class() implements JsonSerializable {
		public bool $called = false;
		public function jsonSerialize(): mixed {
			$this->called = true;
			return 'unexpected';
		}
	};
	$assert( is_wp_error( API::create_entry( $form['id'], [ 1 => [ 'object' => $side_effect ] ], $form['version'] ) ) && ! $side_effect->called, 'Object rejection happens before serialization can execute object code' );
	$inputs = Name::input_defaults();
	$inputs[2]['enabled'] = false;
	$form = $ok( API::update_field( $form['id'], 2, [ 'settings' => [ 'inputs' => $inputs ] ], $form['version'] ) )['form'];
	$assert( 'Lovelace' === API::get_entry( $entry['id'] )['field_values'][2]['last'], 'Hiding an input leaves historical stored parts intact' );
	$field = $ok( Loader::fields()->create( 2, $form['definition']['fields'][2] ) );
	$assert( 'Ada Lovelace' === $field->format_value( $entry['field_values'][2] ) && 'Lovelace' === $field->format_input_value( $entry['field_values'][2], 'last' ), 'Hidden historical parts remain available to whole and named-input formatting' );
	$display = new \LogicalForms\Admin\Entries\Display( Loader::fields() );
	$detail = $display->value( $entry['field_values'][2], $form['definition']['fields'][2], $entry, $form, [ 'surface' => 'detail' ] );
	$summary = $display->value( $entry['field_values'][2], $form['definition']['fields'][2], $entry, $form, [ 'surface' => 'list' ] );
	$assert( str_contains( $detail, 'First name:' ) && str_contains( $detail, 'Last name:' ) && 'Ada Lovelace' === $summary, 'Entry details label saved Name parts while list summaries remain compact' );
	$assert( $display->is_empty( $field->empty_value(), $form['definition']['fields'][2] ) && ! $display->is_empty( $entry['field_values'][2], $form['definition']['fields'][2] ), 'Entry detail empty-state handling uses the field provider semantics' );
	$mail_settings = ( new \LogicalForms\Actions\Providers\Email() )->defaults();
	$mail_settings['message'] = '<p>{field:2.first}</p>{all_fields}';
	$mail_provider = new \LogicalForms\Actions\Providers\Email( [ 'settings' => $mail_settings ] );
	$payload = $ok( $mail_provider->prepare( $entry, $form ) );
	$captured = null;
	$capture = static function ( $previous, $mail ) use ( &$captured ) {
		$captured = $mail;
		return true;
	};
	add_filter( 'pre_wp_mail', $capture, 10, 2 );
	try {
		$outcome = $mail_provider->execute( $payload, [ 'run_id' => 0 ] );
	} finally {
		remove_filter( 'pre_wp_mail', $capture, 10 );
	}
	$assert( 'sent' === $outcome['status'] && str_contains( $captured['message'], '<p>Ada</p>' ) && str_contains( $captured['message'], 'Ada Lovelace' ), 'WordPress mail receives the frozen structured-value message through a captured handoff without sending' );
	$cleared = $ok( API::update_entry( $entry['id'], [ 'field_values' => [ 2 => [] ] ], $entry['version'], $form['version'] ) );
	$assert( $field->empty_value() === $cleared['field_values'][2] && '0' === $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE entry_id=%d AND field_id=2', Installer::index_table(), $entry['id'] ) ), 'An explicit empty optional map clears all parts and derived Name projections' );
	$deleted = $ok( API::delete_field( $form['id'], 1, $form['version'], [ 'confirm_delete_fields' => [ 1 ] ] ) );
	$form = $deleted['form'];
	$assert( ! isset( API::get_entry( $entry['id'] )['field_values'][1] ), 'Confirmed field deletion removes the entire extension map even without index rows' );
	$hook = static function ( $attributes, $key ) {
		$attributes['data-qa-part'] = $key;
		$attributes['id'] = 'forged';
		return $attributes;
	};
	add_filter( 'logical_forms_field_input_attributes', $hook, 10, 2 );
	$html = $field->render( $field->empty_value(), [ 'id_prefix' => 'qa-name' ] );
	remove_filter( 'logical_forms_field_input_attributes', $hook, 10 );
	$assert( str_contains( $html, 'data-qa-part="first"' ) && str_contains( $html, 'id="qa-name-2-first"' ) && ! str_contains( $html, 'id="forged"' ), 'Input attribute filters extend parts while retaining core identity' );
	$validation = static function () {
		return new WP_Error( 'qa_input', 'Check first', [
			'inputs' => [
				'first' => [
					'code'    => 'qa_input',
					'message' => 'First is invalid',
				],
			],
		] );
	};
	add_filter( 'logical_forms_field_validation', $validation );
	$error = $field->process( [ 'first' => 'Ada' ], $form );
	remove_filter( 'logical_forms_field_validation', $validation );
	$assert( is_wp_error( $error ) && isset( $error->get_error_data()['inputs']['first'] ), 'Existing field validation hooks can return named-input error details' );
	file_put_contents( LFORMS_PATH . 'artifacts/name-field/structured.json', wp_json_encode( [
		'passed' => count( $checks ),
		'checks' => $checks
	], JSON_PRETTY_PRINT ) );
	echo count( $checks ) . " structured extension checks passed.\n";
} finally {
	if ( $form ) {
		foreach ( array_reverse( Installer::tables() ) as $table ) {
			$wpdb->delete( $table, [ Installer::table() === $table ? 'id' : 'form_id' => $form['id'] ] );
		}
	}

	if ( null === $cookie ) {
		unset( $_COOKIE[ Browser::COOKIE ] );
	} else {
		$_COOKIE[ Browser::COOKIE ] = $cookie;
	}
}
