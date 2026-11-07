<?php
/**
 * Honeypot settings, generic layout attributes and public rendering filters.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Loader;
use LogicalForms\Forms\Settings;
use LogicalForms\Admin\Forms\Settings\FormSettings;
use LogicalForms\Submissions\Browser;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'gmwdev.local' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	exit;
}

$rc_fixture = json_decode( file_get_contents( LFORMS_PATH . '.cache/choices/fixtures.json' ), true );
$rc_id = $rc_fixture['form_id'];
$rc_checks = [];
$rc_hooks = [];
$rc_cookie = $_COOKIE[ Browser::COOKIE ] ?? null;
$_COOKIE[ Browser::COOKIE ] = str_repeat( 'c', 64 );
$rc_ok = static function ( $result ) {
	if ( is_wp_error( $result ) ) {
		throw new RuntimeException( $result->get_error_code() . ': ' . $result->get_error_message() );
	}

	return $result;
};
$rc_assert = static function ( $valid, $label ) use ( &$rc_checks ): void {
	if ( ! $valid ) {
		throw new RuntimeException( $label );
	}

	$rc_checks[] = $label;
};
$rc_hook = static function ( $name, $callback, $args ) use ( &$rc_hooks ): void {
	add_filter( $name, $callback, 10, $args );
	$rc_hooks[] = [ $name, $callback ];
};
$rc_clear = static function () use ( &$rc_hooks ): void {
	foreach ( $rc_hooks as $registered ) {
		remove_filter( $registered[0], $registered[1], 10 );
	}

	$rc_hooks = [];
};
$rc_request = static function ( $form, $website = '' ) use ( $rc_ok ) {
	$request = $rc_ok( Browser::issue( $form ) );
	$request['complete'] = $request['token'];

	if ( null !== $website ) {
		$request['website'] = $website;
	}

	return $request;
};

try {
	$rc_form = $rc_ok( API::get_form( $rc_id ) );
	$rc_assert( true === Settings::defaults()['honeypot'] && true === $rc_form['definition']['settings']['honeypot'], 'New forms enable the native honeypot setting' );
	$rc_assert( is_wp_error( Settings::prepare( [ 'honeypot' => 'false' ] ) ) && is_wp_error( Settings::prepare( [ 'honeypot' => 0 ] ) ), 'Honeypot requires a native boolean through the shared settings API' );
	$rc_html = $rc_ok( API::render_form( $rc_id ) );
	$rc_assert( str_contains( $rc_html, 'name="logical_forms[website]"' ), 'Enabled honeypot renders its empty control' );
	$rc_assert( str_contains( $rc_ok( Loader::renderer()->preview( $rc_id ) ), 'name="logical_forms[website]"' ), 'Active saved Preview includes the public form’s honeypot controls' );
	$rc_assert( ! str_contains( $rc_ok( Loader::renderer()->preview( $rc_id, true ) ), 'name="logical_forms[website]"' ), 'Appearance preview stays read-only without submission controls' );
	$rc_snapshot = $rc_form;
	$rc_seen = [];
	$rc_hook( 'logical_forms_field_wrapper_attributes', static function ( $attributes, $field, $form, $context ) use ( &$rc_seen, $rc_id ) {
		if ( $form['id'] === $rc_id ) {
			$rc_seen[] = [ 'wrapper', $field['type'], $form, $context ];
			$attributes['class'] .= ' extension-column';
			$attributes['data-extension'] = 'present';
			$attributes['title'] = 'Quotes " & <tag>';
			$attributes['id'] = 'attempted-identity-change';
			$attributes['data-field-id'] = '999';
		}

		return $attributes;
	}, 4 );
	$rc_hook( 'logical_forms_field_markup', static function ( $html, $field, $value, $form, $context ) use ( &$rc_seen, $rc_id ) {
		if ( $form['id'] === $rc_id ) {
			$rc_seen[] = [ 'field', $field['type'], $form, $context, $value ];
			$html .= '<!-- field-extension -->';
		}

		return $html;
	}, 5 );
	$rc_hook( 'logical_forms_form_markup', static function ( $html, $form, $context ) use ( &$rc_seen, $rc_id ) {
		if ( $form['id'] === $rc_id ) {
			$rc_seen[] = [ 'form', '', $form, $context ];
			$html .= '<!-- form-extension -->';
		}

		return $html;
	}, 3 );
	$rc_html = $rc_ok( API::render_form( $rc_id ) );
	$rc_preview = $rc_ok( Loader::renderer()->preview( $rc_id ) );
	$rc_assert( 3 === substr_count( $rc_html, 'extension-column' ) && 3 === substr_count( $rc_preview, 'data-extension="present"' ), 'Wrapper filter customizes frontend and saved Preview without another layout wrapper' );
	$rc_assert( str_contains( $rc_html, 'logical-forms-span-12 logical-forms-row-start extension-column' ) && ! str_contains( $rc_html, ' style=' ), 'Renderer supplies the existing layout classes without inline styles' );
	$rc_assert( str_contains( $rc_html, 'id="logical-forms-' . $rc_id . '-3-field"' ) && ! str_contains( $rc_html, 'attempted-identity-change' ) && ! str_contains( $rc_html, 'data-field-id="999"' ), 'Wrapper identity stays bound to the saved field after attribute filtering' );
	$rc_assert( str_contains( $rc_html, 'title="Quotes &quot; &amp; &lt;tag&gt;"' ), 'Generic wrapper attributes are escaped as attributes' );
	$rc_assert( 3 === substr_count( $rc_html, '<!-- field-extension -->' ) && str_ends_with( $rc_html, '<!-- form-extension -->' ) && str_ends_with( $rc_preview, '<!-- form-extension -->' ), 'Field and final form markup filters run on both public rendering surfaces' );
	$rc_assert( 14 === count( $rc_seen ), 'Each render filters three wrappers, three fields and one complete form' );
	$rc_private = false;
	$rc_preview_seen = false;
	$rc_field_ids = [];

	foreach ( $rc_seen as $rc_call ) {
		$rc_private = $rc_private || isset( $rc_call[2]['definition']['actions'] ) || isset( $rc_call[2]['created_by'] );
		$rc_preview_seen = $rc_preview_seen || true === $rc_call[3]['preview'];

		if ( 'form' !== $rc_call[0] ) {
			$rc_field_ids[] = $rc_call[3]['field_id'];
		}
	}

	$rc_assert( ! $rc_private && $rc_preview_seen, 'Filters receive bounded public configuration and explicit Preview context' );
	$rc_assert( [ 1, 2, 3 ] === array_values( array_unique( $rc_field_ids ) ), 'Renderer supplies numeric field identity to field filter context' );
	$rc_field = $rc_ok( API::get_form_object( $rc_id ) )->get_field( 3 );
	$rc_before_calls = count( $rc_seen );
	$rc_builder = $rc_ok( $rc_field->render( '', [
		'surface' => 'builder_preview',
		'form'    => $rc_ok( Loader::forms()->get_public( $rc_id ) ),
	] ) );
	$rc_assert( $rc_before_calls === count( $rc_seen ) && str_contains( $rc_builder, 'data-preview-label' ), 'New public rendering filters leave builder editing markup unchanged' );
	$rc_clear();
	$rc_generic = $rc_ok( $rc_field->render( '', [ 'wrapper_attributes' => [ 'class' => 'alternate-layout-column' ] ] ) );
	$rc_assert( str_contains( $rc_generic, 'logical-forms-field-text alternate-layout-column' ) && ! str_contains( $rc_generic, 'logical-forms-span-' ), 'Standalone Field accepts another layout class without knowing grid geometry' );
	$rc_assert( is_wp_error( $rc_field->render( '', [ 'wrapper_attributes' => 'invalid' ] ) ), 'Wrapper context requires an attribute array' );
	$rc_assert( $rc_snapshot === API::get_form( $rc_id ), 'Rendering and class assembly never mutate saved field settings or form versions' );
	$rc_failures = [
		'logical_forms_field_wrapper_attributes' => 4,
		'logical_forms_field_markup'             => 5,
		'logical_forms_form_markup'              => 3,
	];

	foreach ( $rc_failures as $rc_name => $rc_arguments ) {
		$rc_hook( $rc_name, static function () {
			return false;
		}, $rc_arguments );
		$rc_assert( is_wp_error( API::render_form( $rc_id ) ), 'Invalid filter output returns a controlled render failure: ' . $rc_name );
		$rc_clear();
		$rc_hook( $rc_name, static function () {
			throw new RuntimeException( 'QA render interruption' );
		}, $rc_arguments );
		$rc_assert( is_wp_error( Loader::renderer()->preview( $rc_id ) ), 'Filter exceptions return a controlled Preview failure: ' . $rc_name );
		$rc_clear();
	}

	$rc_values = [
		1 => 'design',
		2 => '0',
		3 => 'Honeypot API QA',
	];
	$rc_missing = Loader::submissions()->submit( $rc_request( $rc_form, null ), $rc_values );
	$rc_assert( is_wp_error( $rc_missing ), 'Enabled honeypot rejects a missing control' );
	$rc_dirty = Loader::submissions()->submit( $rc_request( $rc_form, 'bot value' ), $rc_values );
	$rc_assert( is_wp_error( $rc_dirty ) && 'logical_forms_submission_spam' === $rc_dirty->get_error_code(), 'Filled enabled honeypot rejects submission before persistence' );
	$rc_hook( 'logical_forms_submission_is_spam', '__return_false', 1 );
	$rc_assert( is_wp_error( Loader::submissions()->submit( $rc_request( $rc_form, 'bot value' ), $rc_values ) ), 'A spam filter cannot bypass the enabled honeypot result' );
	$rc_clear();
	$rc_enabled = $rc_ok( Loader::submissions()->submit( $rc_request( $rc_form ), $rc_values ) );
	$rc_assert( isset( $rc_enabled['confirmation'] ), 'Empty enabled honeypot accepts a valid signed submission' );
	$rc_held = $rc_form['version'];
	$rc_form = $rc_ok( API::update_form_settings( $rc_id, [ 'settings' => [ 'honeypot' => false ] ], $rc_held ) );
	$rc_assert( false === $rc_form['definition']['settings']['honeypot'] && $rc_held + 1 === $rc_form['version'], 'Honeypot changes use the existing versioned settings writer' );
	$rc_assert( is_wp_error( API::update_form_settings( $rc_id, [ 'settings' => [ 'honeypot' => true ] ], $rc_held ) ), 'Stale honeypot edits retain the existing conflict check' );
	$rc_assert( ! str_contains( $rc_ok( API::render_form( $rc_id ) ), 'name="logical_forms[website]"' ), 'Disabled honeypot omits its control from public markup' );
	$rc_request_off = $rc_request( $rc_form, null );
	$rc_off = $rc_ok( Loader::submissions()->submit( $rc_request_off, $rc_values ) );
	$rc_assert( isset( $rc_off['confirmation'] ) && $rc_off === $rc_ok( Loader::submissions()->submit( $rc_request_off, $rc_values ) ), 'Disabled honeypot accepts absent controls and preserves identical retries' );
	$rc_changed = $rc_values;
	$rc_changed[3] = 'Changed retry';
	$rc_assert( is_wp_error( Loader::submissions()->submit( $rc_request_off, $rc_changed ) ), 'Changed retry values still conflict with the accepted attempt' );
	$rc_assert( isset( $rc_ok( Loader::submissions()->submit( $rc_request( $rc_form, 'ignored while disabled' ), $rc_values ) )['confirmation'] ), 'Disabled honeypot does not reject an otherwise valid request for a supplied trap value' );
	$rc_tampered = $rc_request( $rc_form, null );
	$rc_tampered['token'] = str_repeat( '0', 64 );
	$rc_assert( is_wp_error( Loader::submissions()->submit( $rc_tampered, $rc_values ) ), 'Disabling honeypot never disables signed browser verification' );
	$rc_hook( 'logical_forms_submission_is_spam', '__return_true', 1 );
	$rc_assert( is_wp_error( Loader::submissions()->submit( $rc_request( $rc_form, null ), $rc_values ) ), 'External spam filters still run when honeypot is disabled' );
	$rc_clear();
	$rc_native = [
		'form_id'  => (string) $rc_id,
		'version'  => (string) $rc_form['version'],
		'nonce'    => wp_create_nonce( 'lforms_general:' . $rc_id ),
		'complete' => '1',
		'title'    => $rc_form['title'],
		'status'   => $rc_form['status'],
		'settings' => [
			'description'      => $rc_form['definition']['settings']['description'],
			'show_title'       => '1',
			'show_description' => '1',
			'honeypot'         => '1',
			'form_class'       => $rc_form['definition']['settings']['form_class'],
		],
	];
	$rc_restored = $rc_ok( ( new FormSettings() )->process( $rc_native, $rc_id ) );
	$rc_assert( true === $rc_restored['definition']['settings']['honeypot'] && $rc_form['definition']['actions'] === $rc_restored['definition']['actions'], 'Native General Settings saves honeypot without changing action configuration' );
	$rc_assert( null !== Loader::fields()->get( 'acme_reference' ), 'Local development Reference opt-in preserves the provider' );
} finally {
	$rc_clear();

	if ( null === $rc_cookie ) {
		unset( $_COOKIE[ Browser::COOKIE ] );
	} else {
		$_COOKIE[ Browser::COOKIE ] = $rc_cookie;
	}

	file_put_contents( LFORMS_PATH . 'artifacts/rendering-cleanup/integration.json', wp_json_encode( $rc_checks, JSON_PRETTY_PRINT ) );
}

echo 'Rendering cleanup: ' . count( $rc_checks ) . " checks passed.\n";
