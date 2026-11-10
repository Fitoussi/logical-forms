<?php
/**
 * Exercise the field settings filter with the standalone Geolocation example.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Admin\Forms\Screen;
use LogicalForms\Database\Installer;
use LogicalForms\Fields\Registry;
use LogicalForms\Fields\Text;
use LogicalForms\Loader;
use LogicalForms\Submissions\Browser;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'gmwdev.local' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	exit;
}

global $wpdb;
$phase   = $args[0] ?? '';
$id      = (int) ( $args[1] ?? 0 );
$prefix  = 'QA field settings declarations ';
$option  = 'ext_geo_autocomplete';
$checks  = 0;
$assert  = static function ( bool $passed, string $message ) use ( &$checks ): void {
	if ( ! $passed ) {
		throw new RuntimeException( $message );
	}

	++$checks;
};
$ok      = static function ( $result ) {
	if ( is_wp_error( $result ) ) {
		throw new RuntimeException( $result->get_error_message() );
	}

	return $result;
};
$request = static function ( string $method, string $route, array $body ): WP_REST_Response {
	$request = new WP_REST_Request( $method, '/logical-forms/v1/forms/' . $route );
	$request->set_header( 'Content-Type', 'application/json' );
	$request->set_body( wp_json_encode( $body ) );
	return rest_do_request( $request );
};
$render  = static function ( array $form, int $field_id ) use ( $request ): WP_REST_Response {
	return $request(
		'POST',
		$form['id'] . '/builder/render',
		[
			'version'  => $form['version'],
			'field_id' => $field_id,
			'field'    => $form['definition']['fields'][ $field_id ],
		]
	);
};
$save    = static function ( array $form, array $definition ) use ( $request ): WP_REST_Response {
	return $request(
		'PUT',
		(string) $form['id'],
		[
			'version'    => $form['version'],
			'definition' => $definition,
		]
	);
};

try {
	if ( 'enabled' === $phase ) {
		$catalog = Loader::fields()->definitions();
		$assert( isset( $catalog['text']['settings'][ $option ], $catalog['address']['settings'][ $option ] ) && ! isset( $catalog['email']['settings'][ $option ] ), 'The example is scoped to Text and Address.' );
		$hook     = 'logical_forms_field_settings_declarations';
		$probe    = static function ( array $settings ): array {
			$settings['label']['label'] = 'Custom field label setting';
			$settings['geo_autocomplete'] = $settings['ext_geo_autocomplete'];
			return $settings;
		};
		$registry = new Registry();
		add_filter( $hook, $probe, 20 );
		$result = $registry->register( new Text() );
		remove_filter( $hook, $probe, 20 );
		$settings = $registry->definitions()['text']['settings'] ?? [];
		$assert( true === $result && 'Custom field label setting' === $settings['label']['label'], 'The filter can edit a declaration.' );
		$assert( isset( $settings['geo_autocomplete'] ), 'An ordinary setting key needs no reserved prefix.' );

		$form    = $ok( API::create_form( [ 'title' => $prefix . wp_generate_uuid4() ] ) );
		$id      = $form['id'];
		$added   = $ok( API::add_field( $id, [ 'type' => 'text' ], [], $form['version'] ) );
		$form    = $added['form'];
		$added   = $ok( API::add_field( $id, [ 'type' => 'address' ], [], $form['version'] ) );
		$form    = $added['form'];
		$address = $added['field_id'];
		$fields  = [ 1, $address ];

		foreach ( $fields as $field_id ) {
			$response = $render( $form, $field_id );
			$data     = $response->get_data();
			$assert( 200 === $response->get_status() && false === $data['field']['settings'][ $option ], 'Builder returns the native default.' );
			$html = $data['options'];
			$assert( 1 === preg_match( '/data-setting-group="geo_example"[^>]*>(.*?)(?=<details class="logical-forms-builder-settings-group"|$)/s', $html, $group ), 'The builder renders the example group.' );
			$assert( str_contains( $group[1], 'Enable address autocomplete' ) && str_contains( $group[1], 'Connected geocoder' ), 'The contributed controls appear in the group.' );
			$assert( str_contains( $group[1], 'data-setting-control="checkboxes"' ) && str_contains( $group[1], '[ext_geo_components][]' ), 'The builder renders a checkbox group with one shared binding.' );
		}

		$definition = $form['definition'];
		$definition['fields'][1]['settings'][ $option ] = 'true';
		$assert( 400 === $save( $form, $definition )->get_status() && $form === $ok( API::get_form( $id ) ), 'REST rejects a string in the boolean setting without writing.' );
		$definition['fields'][1]['settings'][ $option ] = true;
		$definition['fields'][ $address ]['settings'][ $option ] = true;
		$definition['fields'][1]['settings']['ext_geo_components'] = [ 'unavailable' ];
		$assert( 400 === $save( $form, $definition )->get_status() && $form === $ok( API::get_form( $id ) ), 'REST rejects an unavailable checkbox choice.' );
		$components = [
			'city',
			'country',
		];
		$definition['fields'][1]['settings']['ext_geo_components'] = $components;
		$assert( 200 === $save( $form, $definition )->get_status(), 'The ordinary builder Save route accepts both field options.' );
		$assert( true === $ok( API::get_field( $id, 1 ) )['settings'][ $option ] && true === $ok( API::get_field( $id, $address ) )['settings'][ $option ], 'Both booleans are stored under the original field settings.' );
		$form = $ok( API::get_form( $id ) );
		$assert( $components === $form['definition']['fields'][1]['settings']['ext_geo_components'], 'The builder stores checked options as a string list.' );
		$definition = $form['definition'];
		$definition['fields'][1]['settings']['ext_geo_components'] = [];
		$definition['actions']['items'][2]['enabled'] = false;
		$assert( 200 === $save( $form, $definition )->get_status() && [] === $ok( API::get_field( $id, 1 ) )['settings']['ext_geo_components'], 'The builder stores an explicitly cleared group as an empty list.' );
	} elseif ( 'connections' === $phase ) {
		$fixtures = [];

		try {
			$form       = $ok( API::create_form( [ 'title' => $prefix . wp_generate_uuid4() ] ) );
			$id         = $form['id'];
			$fixtures[] = $id;
			$type       = 'geo_example_geocoder';
			$added      = $ok( API::add_field( $id, [ 'type' => 'text' ], [], $form['version'] ) );
			$form       = $added['form'];
			$added      = $ok( API::add_field( $id, [ 'type' => $type ], [], $form['version'] ) );
			$target     = $added['field_id'];
			$form       = $added['form'];
			$added      = $ok( API::add_field( $id, [ 'type' => 'address' ], [], $form['version'] ) );
			$address    = $added['field_id'];
			$form       = $added['form'];
			$key        = 'ext_geo_geocoder';
			$definition = $form['definition'];
			$definition['fields'][1]['settings'][ $key ] = $address;
			$response = $save( $form, $definition );
			$errors   = $response->get_data()['data']['fields'] ?? [];
			$assert( 400 === $response->get_status() && isset( $errors[1]['settings'][ $key ] ), 'The form rejects a reference to a non-Geocoder and identifies the setting.' );
			$assert( $form === $ok( API::get_form( $id ) ), 'Invalid references leave the original form unchanged.' );
			$definition['fields'][1]['settings'][ $key ] = $target;
			$definition['fields'][ $address ]['settings'][ $key ] = $target;
			$assert( 200 === $save( $form, $definition )->get_status(), 'Text and Address can connect to the same Geocoder through REST.' );
			$form     = $ok( API::get_form( $id ) );
			$response = $render( $form, 1 );
			$data     = $response->get_data();
			$assert( 200 === $response->get_status() && $target === $data['field']['settings'][ $key ] && str_contains( $data['options'], 'Connected geocoder' ), 'Builder reload renders the select and returns the saved numeric field ID.' );
			$command = [
				'command'  => 'duplicate',
				'form_id'  => (string) $id,
				'version'  => (string) $form['version'],
				'_wpnonce' => wp_create_nonce( 'lforms_form_duplicate_' . $id . '_' . $form['version'] ),
			];
			$duplicated = $ok( ( new Screen( Loader::forms() ) )->process( $command ) );
			$fixtures[] = $duplicated['created_id'];
			$bundle     = $ok( API::export_forms( [ $id ] ) );
			$bundle     = json_decode( wp_json_encode( $bundle ), true );
			$import     = $ok( API::import_forms( $bundle ) );
			$assert( isset( $import['created'][0]['id'] ), 'The form imports as a new record.' );
			$fixtures[] = $import['created'][0]['id'];
			$copies     = array_slice( $fixtures, 1 );

			foreach ( $copies as $copy_id ) {
				$copy   = $ok( API::get_form( $copy_id ) );
				$fields = $copy['definition']['fields'];
				$assert( $copy_id !== $id && $type === $fields[ $target ]['type'] && $target === $fields[1]['settings'][ $key ] && $target === $fields[ $address ]['settings'][ $key ], 'The connection points to the Geocoder in the new form.' );
			}

			$broken = $bundle;
			$broken['forms'][0]['definition']['fields'][1]['settings'][ $key ] = $address;
			$review = $ok( API::inspect_form_import( $broken ) );
			$assert( ! empty( $review['forms'][0]['errors'] ), 'Import review rejects an invalid connection before writing.' );
			$removed = API::delete_field( $id, $target, $form['version'] );
			$assert( is_wp_error( $removed ) && isset( $removed->get_error_data()['fields'][1]['settings'][ $key ], $removed->get_error_data()['fields'][ $address ]['settings'][ $key ] ), 'Deleting a referenced Geocoder flags both dependent settings.' );
			$assert( $form === $ok( API::get_form( $id ) ), 'The flagged deletion preserves the saved definition.' );
			$definition = $form['definition'];
			$definition['fields'][1]['settings'][ $key ] = 0;
			$definition['fields'][ $address ]['settings'][ $key ] = 0;
			$assert( 200 === $save( $form, $definition )->get_status(), 'Selecting None clears both connections.' );
			$form    = $ok( API::get_form( $id ) );
			$removed = $ok( API::delete_field( $id, $target, $form['version'] ) );
			$assert( ! isset( $removed['form']['definition']['fields'][ $target ] ), 'The disconnected Geocoder can be deleted.' );
		} finally {
			foreach ( $fixtures as $fixture ) {
				$saved = $ok( API::get_form( $fixture ) );
				$assert( str_starts_with( $saved['title'], $prefix ) && 1 === $wpdb->delete( Installer::table(), [ 'id' => $fixture ] ), 'The disposable connection fixture is removed.' );
			}
		}
	} else {
		$form = $ok( API::get_form( $id ) );
		$assert( str_starts_with( $form['title'], $prefix ), 'Only the disposable fixture is touched.' );

		if ( 'disabled' === $phase ) {
			$assert( ! isset( Loader::fields()->definitions()['text']['settings'][ $option ] ), 'The Geolocation declaration is unavailable in this request.' );
			$html = $ok( API::render_form( $id ) );
			$assert( str_contains( $html, 'logical_forms[fields][1]' ) && ! str_contains( $html, $option ), 'The public form renders its original control without unavailable options.' );
			$object = $ok( API::get_form_object( $id ) );
			$assert( null === $ok( $object->get_field( 1 ) )->get_setting( $option ), 'The configured field uses only declared options.' );
			$entry_field = Loader::fields()->for_saved_value( 1, $form['definition']['fields'][1] );
			$assert( null === $entry_field->get_setting( $option ), 'Entry formatting also omits unavailable options.' );
			$values = [ 1 => 'Field settings QA' ];
			$page   = [ 'field_ids' => $object->get_field_order() ];
			$assert( true === Loader::submissions()->validate_page( $form, $values, [], $page, [] ), 'The submission page validator accepts the form with Geolocation inactive.' );
			$user = get_current_user_id();
			$cookie = $_COOKIE[ Browser::COOKIE ] ?? null;
			wp_set_current_user( 0 );
			$_COOKIE[ Browser::COOKIE ] = bin2hex( random_bytes( 32 ) );

			try {
				$controls             = $ok( Browser::issue( $form ) );
				$controls['complete'] = $controls['token'];
				$controls['website']  = '';
				$submission          = $ok( Loader::submissions()->submit( $controls, $values ) );
				$assert( true === $submission['accepted'], 'A guest can submit the form without Geolocation.' );
				$assert( 1 === (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE form_id=%d', Installer::entries_table(), $id ) ), 'The accepted guest submission saves an entry.' );
			} finally {
				wp_set_current_user( $user );

				if ( null === $cookie ) {
					unset( $_COOKIE[ Browser::COOKIE ] );
				} else {
					$_COOKIE[ Browser::COOKIE ] = $cookie;
				}

				$wpdb->delete( Installer::index_table(), [ 'form_id' => $id ] );
				$wpdb->delete( Installer::entries_table(), [ 'form_id' => $id ] );
			}

			$response = $render( $form, 1 );
			$data     = $response->get_data();
			$assert( 200 === $response->get_status() && ! str_contains( $data['options'], 'geo_example' ) && true === $data['field']['settings'][ $option ], 'The builder renders the core options and carries the saved value.' );
			$definition = $form['definition'];
			$definition['fields'][1]['settings'][ $option ] = false;
			$assert( 400 === $save( $form, $definition )->get_status() && $form === $ok( API::get_form( $id ) ), 'REST rejects changing an unavailable option.' );
			$definition = $form['definition'];
			$definition['fields'][1]['settings']['unknown_option'] = true;
			$assert( 400 === $save( $form, $definition )->get_status(), 'An ordinary save cannot introduce an undeclared option.' );
			$definition = $form['definition'];
			unset( $definition['fields'][1]['settings'][ $option ], $definition['fields'][1]['settings']['ext_geo_components'] );
			$definition['fields'][1]['settings']['label'] = 'Edited without Geolocation';
			$assert( 200 === $save( $form, $definition )->get_status(), 'A regular builder save can edit a core option while Geolocation is inactive.' );
			$form     = $ok( API::get_form( $id ) );
			$settings = $form['definition']['fields'][1]['settings'];
			$assert( 'Edited without Geolocation' === $settings['label'] && true === $settings[ $option ] && [] === $settings['ext_geo_components'], 'Omitted unavailable values stay saved, including an empty list.' );

			$bundle = $ok( API::export_forms( [ $id ] ) );
			$bundle = json_decode( wp_json_encode( $bundle ), true );
			$malformed = $bundle;
			$malformed['forms'][0]['definition']['fields'][1]['settings']['Invalid key'] = true;
			$review = $ok( API::inspect_form_import( $malformed ) );
			$assert( ! empty( $review['forms'][0]['errors'] ), 'Import review rejects malformed unavailable option keys.' );
			$import = $ok( API::import_forms( $bundle ) );
			$assert( isset( $import['created'][0]['id'] ), 'The form imports while Geolocation is inactive.' );
			$copy_id = $import['created'][0]['id'];

			try {
				$copy = $ok( API::get_form( $copy_id ) );
				$assert( $form['definition']['fields'] === $copy['definition']['fields'], 'Transfer preserves field settings for both Text and Address.' );
				$assert( is_string( $ok( API::render_form( $copy_id ) ) ), 'The imported form also renders.' );
			} finally {
				$wpdb->delete( Installer::table(), [ 'id' => $copy_id ] );
			}

			$response = $request(
				'POST',
				$id . '/builder/fields',
				[
					'version' => $form['version'],
					'field'   => $form['definition']['fields'][1],
				]
			);
			$data = $response->get_data();
			$assert( 201 === $response->get_status() && true === $data['field']['settings'][ $option ], 'The builder can duplicate a saved field with unavailable options.' );
			$definition = $form['definition'];
			$copy_id = $data['field_id'];
			$definition['fields'][ $copy_id ] = $data['field'];
			$definition['layout']['rows'][] = [
				'id'     => 'r_inactive_copy',
				'fields' => [ $copy_id ],
			];
			$response = $request(
				'PUT',
				(string) $id,
				[
					'version'      => $form['version'],
					'definition'   => $definition,
					'field_tokens' => [ $copy_id => $data['token'] ],
				]
			);
			$assert( 200 === $response->get_status() && true === $ok( API::get_field( $id, $copy_id ) )['settings'][ $option ], 'The copied value stays saved without an active declaration.' );

			$registry = new Registry();
			$ok( $registry->register( new Text() ) );
			$unknown = [
				'type'     => 'text',
				'settings' => [ 'unknown_option' => true ],
			];
			$field = $registry->create( 1, $unknown );
			$assert( is_wp_error( $field ), 'Unknown unprefixed keys still fail schema validation.' );
		} elseif ( 'restored' === $phase ) {
			$response = $render( $form, 1 );
			$data     = $response->get_data();
			$assert( 200 === $response->get_status() && str_contains( $data['options'], $option ) && true === $data['field']['settings'][ $option ] && 'Edited without Geolocation' === $data['field']['settings']['label'], 'The restored builder shows the saved Geolocation option and the edit made while it was inactive.' );
		} elseif ( 'cleanup' === $phase ) {
			$assert( 1 === $wpdb->delete( Installer::table(), [ 'id' => $id ] ), 'The disposable form is removed.' );
		} else {
			throw new RuntimeException( 'Unknown test phase.' );
		}
	}
} catch ( Throwable $failure ) {
	WP_CLI::error( $failure->getMessage() . ' Fixture ID: ' . $id );
}

WP_CLI::success( $phase . ' passed ' . $checks . ' checks for fixture ' . $id );
