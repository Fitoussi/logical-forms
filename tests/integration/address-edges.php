<?php
/**
 * Address extension attributes, disabled inputs and saved-field cleanup.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Loader;
use LogicalForms\Fields\Address;
use LogicalForms\Database\Installer;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'gmwdev.local' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	exit;
}

$checks = [];
$assert = static function ( $valid, $message ) use ( &$checks ) {
	if ( ! $valid ) {
		throw new RuntimeException( $message );
	}

	$checks[] = $message;
};
$registry = Loader::fields();
$inputs = Address::input_defaults();
$inputs[5]['default'] = 'us';
$inputs[5]['enabled'] = false;
$field = $registry->create( 12, [
	'type'     => 'address',
	'settings' => [ 'inputs' => $inputs ]
] );
$assert( $field->default_value()['country'] === '' && $field->process( [ 'city' => 'Paris' ] )['value']['country'] === '', 'Disabling Country does not invent a fixed country from its saved default' );
$assert( is_wp_error( $field->process( [ 'country' => 'us' ] ) ), 'Disabled Country rejects forged hidden content' );
$assert( str_contains( $field->format_value( [
	'city'    => 'Boston',
	'country' => 'us'
] ), 'United States' ), 'Previously saved hidden Country remains readable without new-value validation' );

foreach ( $inputs as &$input ) {
	$input['enabled'] = false;
}

unset( $input );
$assert( is_wp_error( $registry->create( 12, [
	'type'     => 'address',
	'settings' => [ 'inputs' => $inputs ]
] ) ), 'Address requires at least one enabled input' );
$assert( is_wp_error( $registry->create( 12, [
	'type'     => 'address',
	'settings' => [ 'allowed_countries' => [ 'zz' ] ]
] ) ), 'Unknown country codes cannot enter the allowed list through the API' );

/**
 * Prove compound input extension callbacks retain identity and native values.
 */
class LogicalFormsAddressEdgeHooks {

	/**
	 * Add a normal data attribute while attempting to replace protected identity.
	 *
	 * @param array $attributes Native attributes.
	 * @param string $key Stable input key.
	 *
	 * @return array Extended attributes.
	 */
	public static function attributes( array $attributes, string $key ): array {
		$attributes['data-address-extension'] = $key;
		$attributes['id'] = 'unrelated-id';
		return $attributes;
	}

	/**
	 * Return a part-specific business-validation error.
	 *
	 * @param bool $valid Current validation result.
	 * @param array $value Canonical value map.
	 *
	 * @return true|WP_Error Validation outcome.
	 */
	public static function validation( bool $valid, array $value ) {
		return 'Blocked' === ( $value['city'] ?? '' ) ? new WP_Error( 'address_business', 'City is unavailable.', [
			'inputs' => [
				'city' => [
					'code'    => 'address_business',
					'message' => 'City is unavailable.',
				],
			],
		] ) : $valid;
	}

}

$field = $registry->create( 12, [ 'type' => 'address' ] );
add_filter( 'logical_forms_field_input_attributes', [ LogicalFormsAddressEdgeHooks::class, 'attributes' ], 10, 2 );
$html = $field->render( [], [ 'id_prefix' => 'address-hooks' ] );
remove_filter( 'logical_forms_field_input_attributes', [ LogicalFormsAddressEdgeHooks::class, 'attributes' ] );
$assert( str_contains( $html, 'data-address-extension="city"' ) && str_contains( $html, 'id="address-hooks-12-city"' ) && ! str_contains( $html, 'unrelated-id' ), 'Input attribute extensions cannot replace protected IDs' );
add_filter( 'logical_forms_field_validation', [ LogicalFormsAddressEdgeHooks::class, 'validation' ], 10, 2 );
$error = $field->process( [ 'city' => 'Blocked' ] );
remove_filter( 'logical_forms_field_validation', [ LogicalFormsAddressEdgeHooks::class, 'validation' ] );
$assert( is_wp_error( $error ) && isset( $error->get_error_data()['inputs']['city'] ), 'Shared validation hooks receive the map and return Address part errors' );

$display = new \LogicalForms\Admin\Entries\Display( $registry );
$saved = [
	'line1'       => '<unsafe>',
	'city'        => 'Boston',
	'postal_code' => '00123',
	'country'     => 'us',
];
$detail = $display->value( $saved, $field->to_array(), [], [ 'id' => 1 ], [ 'surface' => 'detail' ] );
$assert( str_contains( $detail, 'Address line 1:' ) && str_contains( $detail, 'ZIP / Postal code:' ) && str_contains( $detail, '&lt;unsafe&gt;' ), 'Entry details label Address parts and escape historical values' );
$summary = wp_html_excerpt( $display->value( $saved, $field->to_array(), [], [ 'id' => 1 ], [ 'surface' => 'list' ] ), 160 );
$assert( str_contains( $summary, '00123' ) && str_contains( $summary, 'United States' ) && ! str_contains( $summary, '<br' ), 'Entry list excerpts retain a compact Address and resolved country label' );

$fixture = json_decode( file_get_contents( LFORMS_PATH . '.cache/choices/fixtures.json' ), true );
$form = API::get_form( $fixture['form_id'] );
$id = $fixture['address_id'];
$entry = API::get_entry( $fixture['address_entry_id'] );
$preserved_text = $entry['field_values'][3];
$assert( is_wp_error( API::delete_field( $form['id'], $id, $form['version'] ) ), 'Saved Address deletion requires the existing explicit data-erasure acknowledgment' );
$deleted = API::delete_field( $form['id'], $id, $form['version'], [ 'confirm_delete_fields' => [ $id ] ] );
$assert( ! is_wp_error( $deleted ) && ! isset( $deleted['form']['definition']['fields'][ $id ] ), 'Confirmed field deletion removes the Address configuration' );
$entry = API::get_entry( $entry['id'] );
$assert( ! isset( $entry['field_values'][ $id ] ) && $entry['field_values'][3] === $preserved_text, 'Deleting Address removes its full map and preserves other saved fields' );
global $wpdb;
$assert( '0' === $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE form_id=%d AND field_id=%d', Installer::index_table(), $form['id'], $id ) ), 'Field deletion removes whole and part index projections' );
$assert( true === API::delete_entry( $entry['id'], $entry['version'] ), 'Permanent entry deletion still accepts the current version after Address cleanup' );
file_put_contents( LFORMS_PATH . 'artifacts/address-field/edges.json', wp_json_encode( [
	'passed' => count( $checks ),
	'checks' => $checks
] ) );
echo count( $checks ) . " Address edge checks passed.\n";
