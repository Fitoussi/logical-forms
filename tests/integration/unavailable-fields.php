<?php
/**
 * Exercise missing Pro fields through the same isolated form in both editions.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\Actions\RunStorage;
use LogicalForms\Admin\Entries\Display;
use LogicalForms\API;
use LogicalForms\Fields\Text;
use LogicalForms\Forms\Templates;
use LogicalForms\Loader;
use LogicalForms\Submissions\Browser;
use LogicalForms\Uploads;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || '127.0.0.1' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	exit;
}

$fixture_path = getenv( 'LFORMS_AVAILABILITY_FIXTURE' );
$mode         = getenv( 'LFORMS_AVAILABILITY_MODE' );
$checks       = 0;
$assert       = static function ( bool $valid, string $message ) use ( &$checks ): void {
	if ( ! $valid ) {
		throw new RuntimeException( $message );
	}

	++$checks;
};
$ok = static function ( $result ) {
	if ( is_wp_error( $result ) ) {
		throw new RuntimeException( $result->get_error_code() . ': ' . $result->get_error_message() );
	}

	return $result;
};
$same_record = static function ( array $expected, array $stored ): bool {
	ksort( $expected );
	ksort( $stored );

	return $expected === $stored;
};
$group = static function ( int $source, string $value ): array {
	return [
		'enabled'  => true,
		'action'   => 'show',
		'relation' => 'all',
		'rules'    => [
			[
				'field'    => $source,
				'input'    => '',
				'operator' => 'is',
				'value'    => $value,
			],
		],
	];
};

if ( 'setup' === $mode ) {
	$assert( null !== Loader::fields()->get( 'date' ) && null !== Loader::fields()->get( 'page_break' ), 'Setup requires Pro' );
	$assert( $fixture_path && ! file_exists( $fixture_path ), 'Setup requires a new fixture path' );
	$ok( Loader::fields()->register(
		new class() extends Text {

			/**
			 * Field available only during fixture creation.
			 *
			 * @var string
			 */
			protected string $type = 'availability_test';
		}
	) );
	$fixtures = [];
	$cases    = [ 'optional', 'required', 'dependent', 'page_gate', 'action_gate', 'third_party' ];

	foreach ( $cases as $case ) {
		$fields     = [
			1 => Templates::field( 'text', 'First answer', [ 'required' => true ] ),
			2 => Templates::field( 'date', 'Pro date', [ 'required' => 'required' === $case ] ),
			3 => Templates::field( 'page_break', 'Second page' ),
			4 => Templates::field( 'text', 'Second answer', [ 'required' => true ] ),
			5 => Templates::field( 'file_upload', 'Available upload' ),
		];

		if ( 'third_party' === $case ) {
			$fields[6] = Templates::field( 'availability_test', 'Other provider', [ 'required' => true ] );
		}

		$definition = Templates::definition( $fields, 'Send test', 'Availability test received.', 'Availability test' );
		$definition['actions']['items'][2]['enabled'] = false;
		$definition['settings']['submission_method'] = 'reload';

		if ( 'dependent' === $case ) {
			$definition['fields'][4]['conditional_logic'] = $group( 2, '2026-10-01' );
		} elseif ( 'page_gate' === $case ) {
			$definition['fields'][3]['settings']['next_button_logic'] = $group( 1, 'go' );
		} elseif ( 'action_gate' === $case ) {
			$definition['actions']['items'][2]['enabled']           = true;
			$definition['actions']['items'][2]['conditional_logic'] = $group( 2, '2026-10-01' );
			unset( $definition['actions']['items'][2]['conditional_logic']['action'] );
		}

		$form = $ok( API::create_form( [
			'title'      => 'Unavailable field QA ' . $case,
			'definition' => $definition,
		] ) );
		$post = $ok( wp_insert_post( [
			'post_type'    => 'page',
			'post_status'  => 'publish',
			'post_title'   => $form['title'],
			'post_content' => '[logical_forms id="' . $form['id'] . '"]',
		], true ) );
		$fixtures[ $case ] = [
			'form' => $form,
			'url'  => get_permalink( $post ),
		];
	}

	$optional = $fixtures['optional']['form'];
	$entry    = $ok( API::create_entry( $optional['id'], [
		1 => 'Existing first answer',
		2 => '2026-10-01',
		4 => 'Existing second answer',
	], $optional['version'] ) );
	$fixtures['optional']['entry'] = $entry;
	$assert( false !== file_put_contents( $fixture_path, wp_json_encode( $fixtures ) ), 'Save isolated fixture' );
	echo "Unavailable field fixtures created.\n";
	return;
}

$editions = [ 'free', 'pro' ];
$assert( $fixture_path && is_readable( $fixture_path ) && in_array( $mode, $editions, true ), 'Check mode requires the isolated fixtures' );
$fixtures = json_decode( file_get_contents( $fixture_path ), true );
$pro      = 'pro' === $mode;
$_COOKIE[ Browser::COOKIE ] = bin2hex( random_bytes( 32 ) );
$assert( $pro === ( null !== Loader::fields()->get( 'date' ) ), 'Expected edition is loaded' );

foreach ( $fixtures as $case => $fixture ) {
	$form    = $fixture['form'];
	$id      = $form['id'];
	$model   = $ok( Loader::forms()->get_public_object( $id ) );
	$missing = ! $pro || 'third_party' === $case;
	$preview = $ok( Loader::renderer()->preview( $id ) );
	$public  = $ok( API::render_form( $id ) );

	$assert( $model->has_unavailable_fields() === $missing, $case . ' missing-provider state' );
	$assert( ( $pro ? [ 1, 2, 3, 4, 5 ] : [ 1, 4, 5 ] ) === $model->get_field_order(), $case . ' rendered field order' );
	$assert( ( $pro ? 2 : 1 ) === count( $ok( $model->get_pages() ) ), $case . ' page layout' );
	$assert( str_contains( $preview, 'First answer' ) && str_contains( $public, 'First answer' ), $case . ' available field renders' );
	$assert( $pro === str_contains( $public, 'Pro date' ) && $pro === str_contains( $preview, 'Pro date' ), $case . ' only available date renders' );
	$assert( $missing === str_contains( $preview, 'Unavailable fields are omitted' ) && ! str_contains( $public, 'Unavailable fields are omitted' ), $case . ' omission notice stays private' );
	$assert( str_contains( $public, 'name="logical_forms[token]"' ) && str_contains( $preview, 'name="logical_forms[token]"' ), $case . ' both forms can submit' );
	$assert( $pro === str_contains( $public, 'data-pagination=' ), $case . ' pagination only when Page Break is available' );
	$assert( ! str_contains( $ok( Loader::renderer()->preview( $id, true ) ), 'name="logical_forms[token]"' ), $case . ' Appearance Preview remains read-only' );
	$assert( ! isset( $model->to_array()['definition']['actions'] ), $case . ' private actions stay out of render context' );

	if ( $missing ) {
		$request = $ok( Browser::issue( $form ) );
		$request['complete'] = $request['token'];
		$request['website']  = '';
		$missing_id = $pro ? 6 : 2;
		$forged     = Loader::submissions()->submit( $request, [ $missing_id => '2026-10-01' ] );
		$assert( is_wp_error( $forged ) && 'logical_forms_entry_arguments' === $forged->get_error_code(), $case . ' rejects an omitted field value' );
		$invalid = Loader::submissions()->submit( $request, [] );
		$assert( is_wp_error( $invalid ) && isset( $invalid->get_error_data()['fields'][1] ), $case . ' still validates an available required field' );

		$request['intent'] = 'submit';
		$request['fields'] = [
			1 => 'First submitted answer',
			4 => 'Second submitted answer',
		];
		$result = Loader::submissions()->request( $request );
		$assert( true === ( $result['accepted'] ?? false ), $case . ' accepts the available fields through the browser workflow' );

		$query = $ok( API::query_entries( [ 'form_id' => $id ] ) );
		$entry = $ok( API::get_entry( $query['items'][0]['id'] ) );
		$assert( ! array_key_exists( $missing_id, $entry['field_values'] ), $case . ' omits the unavailable field from the saved entry' );
		$assert( 'First submitted answer' === $entry['field_values'][1], $case . ' stores the available field value' );
		$target = $ok( Uploads::target( $id, 5, $form['version'], true ) );
		$assert( 5 === $target['field']->get_id(), $case . ' still resolves the available upload field' );

		if ( 'dependent' === $case ) {
			$assert( ! array_key_exists( 4, $entry['field_values'] ), 'A field rule referencing an omitted source does not match' );
		}

		if ( 'action_gate' === $case ) {
			global $wpdb;
			$status = $wpdb->get_var( $wpdb->prepare( 'SELECT status FROM %i WHERE entry_id = %d AND action_id = %d', RunStorage::table(), $entry['id'], 2 ) );
			$assert( 'skipped' === $status, 'An action rule referencing an omitted source does not match' );
		}
	}

	$assert( $same_record( $form, $ok( API::get_form( $id ) ) ), $case . ' preserves the full saved form' );
}

$original = $fixtures['optional']['entry'];
$assert( $same_record( $original, $ok( API::get_entry( $original['id'] ) ) ), 'Preserves the earlier entry and its Pro date value' );

if ( ! $pro ) {
	$display = new Display( Loader::fields() );
	$form    = $fixtures['optional']['form'];
	$field   = $form['definition']['fields'][2];
	$value   = $original['field_values'][2];
	$list    = [
		'surface'  => 'list',
		'field_id' => 2,
	];
	$detail  = array_replace( $list, [ 'surface' => 'detail' ] );

	$assert( '' === $display->value( '', $field, $original, $form, $list ), 'An unavailable field with no value leaves the list cell blank' );
	$assert( $value === $display->value( $value, $field, $original, $form, $list ), 'The list shows only the saved value for an unavailable field' );
	$assert( str_contains( $display->value( $value, $field, $original, $form, $detail ), 'Field provider unavailable' ), 'Entry details explain why a saved value is unformatted' );
}

echo $checks . ' unavailable field checks passed in ' . $mode . ".\n";
