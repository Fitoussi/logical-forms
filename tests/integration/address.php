<?php
/**
 * Address settings, native values, hooks and isolated persistence acceptance.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Loader;
use LogicalForms\MergeTags\Resolver;
use LogicalForms\Fields\Address;
use LogicalForms\Fields\Compound;
use LogicalForms\Data\Countries;
use LogicalForms\Actions\Providers\Confirmation;
use LogicalForms\Actions\Providers\Email;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'gmwdev.local' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	exit;
}

$checks = [];
$assert = static function ( $valid, $label ) use ( &$checks ) {
	if ( ! $valid ) {
		throw new RuntimeException( $label );
	}

	$checks[] = $label;
};
$ok = static function ( $result ) {
	if ( is_wp_error( $result ) ) {
		throw new RuntimeException( $result->get_error_code() . ': ' . $result->get_error_message() );
	}

	return $result;
};
$registry = Loader::fields();
$field = $ok( $registry->create( 12, [ 'type' => 'address' ] ) );
$assert( $field instanceof Compound && $registry->create( 13, [ 'type' => 'name' ] ) instanceof Compound, 'Name and Address share Compound without creating input objects' );
$assert( count( Countries::all() ) === 257, 'The existing licensed country catalog is reused without losing entries' );
$assert( count( $field->get_inputs() ) === 6 && $field->empty_value() === $field->default_value(), 'Address has six initially enabled optional inputs with blank defaults' );
$value = [
	'line1'       => ' 12 Rue École ',
	'city'        => 'Paris',
	'state'       => 'Île-de-France',
	'postal_code' => '00123',
	'country'     => 'FR'
];
$canonical = $ok( $field->process( $value ) )['value'];
$assert( $canonical['line1'] === '12 Rue École' && $canonical['country'] === 'fr' && $canonical['postal_code'] === '00123', 'Text normalizes while Unicode and leading zeros survive and country casing canonicalizes' );
$assert( $ok( $field->process( [] ) )['value'] === $field->empty_value(), 'An optional empty Address stays blank without injecting defaults' );

$invalid_values = [
	[ 'city' => null ],
	[ 'city' => 123 ],
	[ 'city' => [] ],
	[ 'unknown' => 'value' ],
	[ 'country' => 'zz' ],
];

foreach ( $invalid_values as $bad ) {
	$assert( is_wp_error( $field->process( $bad ) ), 'Malformed or unknown input is rejected: ' . wp_json_encode( $bad ) );
}

$assert( is_wp_error( $field->process( [ 'line1' => str_repeat( 'é', 256 ) ] ) ), 'Text parts retain the shared length bound' );
$assert( str_contains( $field->format_value( $canonical ), 'France' ) && $field->format_input_value( $canonical, 'country' ) === 'fr', 'Whole Address shows the country label while individual Country returns the stable code' );
$inputs = Address::input_defaults();
$inputs[0]['required'] = true;
$inputs[0]['default'] = 'Display default';
$inputs[0]['description'] = 'Street description';
$inputs[5]['default'] = 'US';
$settings = [
	'inputs'            => $inputs,
	'allowed_countries' => [ 'us', 'ca' ],
	'enhanced_country'  => true
];
$restricted = $ok( $registry->create( 12, [
	'type'     => 'address',
	'settings' => $settings
] ) );
$assert( $restricted->default_value()['country'] === 'us' && $restricted->get_setting( 'required' ), 'Country defaults canonicalize and parent Required derives from enabled parts' );
$errors = $restricted->process( [] );
$assert( is_wp_error( $errors ) && isset( $errors->get_error_data()['inputs']['line1'] ), 'Missing values produce part errors instead of restoring display defaults' );
$errors = $restricted->process( [
	'line1'   => 'A',
	'country' => 'gb'
] );
$assert( is_wp_error( $errors ) && isset( $errors->get_error_data()['inputs']['country'] ), 'A disallowed country produces a Country input error' );
$assert( ! is_wp_error( $restricted->process( [
	'line1'       => 'A',
	'country'     => 'CA',
	'postal_code' => 'K1A 0B1'
] ) ), 'International postal text remains valid without a US-only pattern' );
$bad_settings = $settings;
$bad_settings['allowed_countries'] = [ 'ca' ];
$assert( is_wp_error( $registry->create( 12, [
	'type'     => 'address',
	'settings' => $bad_settings
] ) ), 'A conflicting country default is reported rather than silently replaced' );
$bad_settings = $settings;
$bad_settings['inputs'] = array_reverse( $inputs );
$assert( is_wp_error( $registry->create( 12, [
	'type'     => 'address',
	'settings' => $bad_settings
] ) ), 'API settings cannot reorder the fixed Address inputs' );
$bad_settings['inputs'] = Address::input_defaults();
$bad_settings['inputs'][3]['enabled'] = false;
$hidden = $ok( $registry->create( 12, [
	'type'     => 'address',
	'settings' => $bad_settings
] ) );
$assert( is_wp_error( $hidden->process( [ 'state' => 'Injected' ] ) ), 'Disabled parts accept no new hidden content' );
$html = $restricted->render( $canonical, [ 'id_prefix' => 'logical-forms-99' ] );
$assert( str_contains( $html, '<fieldset' ) && str_contains( $html, '<legend' ) && str_contains( $html, 'logical_forms[fields][12][postal_code]' ), 'One semantic Address group uses predictable IDs and namespaced part names' );
$assert( substr_count( $html, 'class="logical-forms-address-row"' ) === 4 && ! str_contains( $html, 'style=' ), 'Four fixed rows use classes without inline layout styles' );
$assert( str_contains( $html, 'autocomplete="postal-code"' ) && str_contains( $html, '-line1-description' ), 'Autocomplete and descriptions remain associated with actual inputs' );
$assert( str_contains( $html, 'data-choice-enhanced="true"' ) && ! str_contains( $html, '<option value="fr"' ), 'Country select uses the existing enhancement adapter and restricted options' );
ob_start();
$restricted->render_builder_settings( new \LogicalForms\Admin\Dashboard\UI\Controls( [ 'prefix' => 'address-qa' ] ) );
$editor = ob_get_clean();
$assert( str_contains( $editor, 'data-address-inputs-editor' ) && ! str_contains( $editor, 'data-setting-key="required"' ), 'Address editor has one inputs control and no competing parent Required setting' );

/**
 * Named test callbacks also exercise public extension signatures.
 */
class LogicalFormsAddressChecks {

	/**
	 * Restrict the effective country catalog.
	 *
	 * @param array $countries Available countries.
	 *
	 * @return array Smaller catalog.
	 */
	public static function countries( array $countries ): array {
		return array_intersect_key( $countries, [ 'us' => true ] );
	}

	/**
	 * Supply plain text to test destination escaping.
	 *
	 * @param string $text Formatted Address.
	 *
	 * @return string Custom plain text.
	 */
	public static function format( string $text ): string {
		return '<b>' . $text . '</b>';
	}

}

add_filter( 'logical_forms_address_countries', [ LogicalFormsAddressChecks::class, 'countries' ] );
$assert( is_wp_error( $field->process( $value ) ) && count( $field->get_country_choices() ) === 1, 'Country filter affects both rendering choices and new-value validation' );
$assert( str_contains( $field->format_value( $canonical ), 'fr' ), 'Historical country values fall back to their saved code after a catalog restriction' );
remove_filter( 'logical_forms_address_countries', [ LogicalFormsAddressChecks::class, 'countries' ] );
add_filter( 'logical_forms_address_format', [ LogicalFormsAddressChecks::class, 'format' ] );
$assert( str_contains( $field->format_value( $canonical, 'html' ), '&lt;b&gt;' ), 'Address format filtering occurs before HTML escaping' );
remove_filter( 'logical_forms_address_format', [ LogicalFormsAddressChecks::class, 'format' ] );

$fixture_path = LFORMS_PATH . '.cache/choices/fixtures.json';
$fixture = json_decode( file_get_contents( $fixture_path ), true );
$form = $ok( API::get_form( $fixture['form_id'] ) );
$added = $ok( API::add_field( $form['id'], [
	'type'     => 'address',
	'settings' => $settings
], [], $form['version'] ) );
$id = $added['field_id'];
$form = $added['form'];
$fixture['address_id'] = $id;
file_put_contents( $fixture_path, wp_json_encode( $fixture ) );
$values = [
	1   => 'design',
	2   => '0',
	3   => 'Address QA',
	$id => [
		'line1'       => '12 Example',
		'city'        => 'Boston',
		'postal_code' => '00123',
		'country'     => 'us'
	]
];

if ( isset( $fixture['name_id'] ) ) {
	$values[ $fixture['name_id'] ] = [
		'first' => 'Ada',
		'last'  => 'Lovelace'
	];
}

$options = [ 'request_key' => wp_generate_uuid4() ];
$entry = $ok( API::create_entry( $form['id'], $values, $form['version'], $options ) );
$assert( $entry['field_values'][ $id ]['postal_code'] === '00123' && count( $entry['field_values'][ $id ] ) === 6, 'Entry JSON round-trips a complete native Address map' );
$assert( $ok( API::create_entry( $form['id'], $values, $form['version'], $options ) )['id'] === $entry['id'], 'Accepted Address API retries reuse the existing entry' );
$assert( Resolver::value( 'field:' . $id . '.country', $entry, $form ) === 'us' && str_contains( Resolver::value( 'field:' . $id, $entry, $form ), 'United States' ), 'Existing whole and part merge tags support Address' );
$query = $ok( API::query_entries( [
	'form_id'     => $form['id'],
	'field_query' => [
		'clauses' => [
			[
				'field'     => $id,
				'component' => 'postal_code',
				'compare'   => '=',
				'value'     => '00123',
			],
		],
	],
] ) );
$assert( $query['total'] === 1, 'The existing projection table searches Address parts without JSON scanning' );
$redirect = $ok( ( new Confirmation( [
	'settings' => [
		'mode'             => 'redirect',
		'url'              => 'https://example.com/thanks/',
		'query_parameters' => 'country={field:' . $id . '.country}',
	],
] ) )->prepare( $entry, $form ) );
$assert( $redirect['url'] === 'https://example.com/thanks/?country=us', 'Address part tags work in redirect query parameters' );
$mail = ( new Email() )->defaults();
$mail['message'] = '{all_fields}';
$payload = $ok( ( new Email( [ 'settings' => $mail ] ) )->prepare( $entry, $form ) );
$assert( str_contains( $payload['message'], 'United States' ) && str_contains( $payload['message'], '00123' ), 'Frozen email payloads include formatted Address without sending mail' );
$updated = $ok( API::update_entry( $entry['id'], [ 'field_values' => [ $id => [ 'line1' => 'New street' ] ] ], $entry['version'], $form['version'] ) );
$assert( $updated['field_values'][ $id ]['country'] === '' && $updated['field_values'][3] === 'Address QA', 'Address updates replace only the supplied field, without injecting its country default' );
$assert( is_wp_error( API::update_entry( $entry['id'], [ 'field_values' => [ $id => [] ] ], $entry['version'], $form['version'] ) ), 'Address updates retain stale-entry protection' );
$assert( is_wp_error( API::update_entry( $entry['id'], [ 'field_values' => [ $id => $values[ $id ] ] ], $updated['version'], $form['version'] - 1 ) ), 'Address updates retain stale-form protection' );
$trashed = $ok( API::trash_entry( $entry['id'], $updated['version'] ) );
$restored = $ok( API::restore_entry( $entry['id'], 'accepted', $trashed['version'] ) );
$assert( $restored['field_values'][ $id ] === $updated['field_values'][ $id ], 'Trash and restore preserve the native Address map' );
$fixture['address_entry_id'] = $entry['id'];
file_put_contents( $fixture_path, wp_json_encode( $fixture ) );
file_put_contents( LFORMS_PATH . 'artifacts/address-field/integration.json', wp_json_encode( [
	'passed' => count( $checks ),
	'checks' => $checks
] ) );
echo count( $checks ) . " Address checks passed.\n";
