<?php
/**
 * Verify form JSON transfer across add-on deactivation and reactivation.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Export\Forms as FormExport;
use LogicalForms\Forms\SettingsRegistry;
use LogicalForms\Loader;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'lf-form-import.test' !== wp_parse_url( home_url(), PHP_URL_HOST ) || ! current_user_can( 'manage_options' ) ) {
	throw new RuntimeException( 'Run as an administrator on the isolated Form Import QA site.' );
}

$checks = 0;
$assert = static function ( bool $passed, string $message ) use ( &$checks ): void {
	if ( ! $passed ) {
		throw new RuntimeException( $message );
	}

	++$checks;
};
$ok     = static function ( $result ) {
	if ( is_wp_error( $result ) ) {
		throw new RuntimeException( $result->get_error_code() . ': ' . $result->get_error_message() );
	}

	return $result;
};
$phase  = $args[0] ?? '';
$option = 'lf_qa_form_import_records';
$state  = get_option( $option, [] );
$group  = [ 'qa_duplicate_choice' => 'saved' ];
$export = static function ( int $id ) use ( $ok ): array {
	$exporter = new FormExport( Loader::forms() );
	$json     = $ok( $exporter->encode( $ok( API::export_forms( [ $id ] ) ) ) );
	return json_decode( $json, true, 64, JSON_THROW_ON_ERROR );
};
$reject = static function ( array $bundle, string $message ) use ( $assert, $ok ): void {
	$before = $ok( API::query_forms() )['total'];
	$review = $ok( API::inspect_form_import( $bundle ) )['forms'][0];
	$result = $ok( API::import_forms( $bundle ) );
	$assert( $review['errors'] && [] === $result['created'] && isset( $result['failed'][0] ) && $before === $ok( API::query_forms() )['total'], $message );
};

if ( 'active' === $phase ) {
	$assert( [] === $state && is_array( SettingsRegistry::get( 'qa_duplicate' ) ), 'Start with the QA add-on active on a fresh site.' );
	$form = $ok( API::create_form( [ 'title' => 'Form import retention QA' ] ) );
	$id   = $form['id'];
	$form = $ok( API::add_field( $id, [ 'type' => 'text' ], [], $form['version'] ) )['form'];
	$form = $ok( API::update_field( $id, 1, [ 'settings' => [ 'qa_duplicate_field' => 'Field option' ] ], $form['version'] ) )['form'];
	$form = $ok( API::update_form_settings( $id, [ 'settings' => [ 'qa_duplicate' => $group ] ], $form['version'] ) );
	$form = $ok( API::update_form_action( $id, 1, [ 'settings' => [ 'qa_duplicate_action' => 'Confirmation option' ] ], $form['version'] ) )['form'];
	$form = $ok( API::update_form_action( $id, 2, [ 'settings' => [ 'qa_duplicate_action' => 'Email option' ] ], $form['version'] ) )['form'];
	$assert( $group === $form['definition']['settings']['qa_duplicate'], 'Save the declared add-on setting.' );
	$entry = $ok( API::create_entry( $id, [ 1 => 'Source entry' ], $form['version'] ) );
	update_option(
		$option,
		[
			'source' => $id,
			'entry'  => $entry['id'],
		],
		false
	);
} elseif ( 'inactive' === $phase ) {
	$assert( ! SettingsRegistry::get( 'qa_duplicate' ) && ! function_exists( 'logical_forms_qa_duplicate_choices' ), 'WordPress deactivated the add-on.' );
	$form   = $ok( API::get_form( $state['source'] ) );
	$bundle = $export( $form['id'] );
	$assert( $form['definition'] === $bundle['forms'][0]['definition'], 'The actual export encoding includes the complete definition while the add-on is inactive.' );
	$review = $ok( API::inspect_form_import( $bundle ) )['forms'][0];
	$assert( [] === $review['errors'] && $form['definition'] === $review['candidate']['definition'], 'Import review validates the definition and retains inactive settings.' );
	$result = $ok( API::import_forms( $bundle ) );
	$assert( [] === $result['failed'] && isset( $result['created'][0] ), 'Import creates the reviewed form.' );
	$copy = $ok( API::get_form( $result['created'][0]['id'] ) );
	$assert( $form['id'] !== $copy['id'] && $form['status'] === $copy['status'] && 1 === $copy['version'] && $form['definition'] === $copy['definition'], 'The new record retains the saved form, field, Confirmation and Notification settings.' );
	$assert( 0 === $ok( API::query_entries( [ 'form_id' => $copy['id'] ] ) )['total'], 'The imported form has no entries.' );
	$assert( $form === $ok( API::get_form( $form['id'] ) ) && $state['entry'] === $ok( API::get_entry( $state['entry'] ) )['id'], 'The source form and entry remain intact.' );
	$assert( $copy['definition'] === $export( $copy['id'] )['forms'][0]['definition'], 'The imported definition can be exported again while the add-on is inactive.' );
	$state['copy'] = $copy['id'];
	update_option( $option, $state, false );

	$bad_email = $bundle;
	$bad_email['forms'][0]['definition']['actions']['items'][2]['settings']['to'] = 'invalid-address';
	$reject( $bad_email, 'Reject an invalid current email recipient in review and import.' );
	$bad_confirmation = $bundle;
	$bad_confirmation['forms'][0]['definition']['actions']['items'][1]['settings']['message'] = '';
	$reject( $bad_confirmation, 'Reject an empty current confirmation message in review and import.' );
	$bad_field = $bundle;
	$bad_field['forms'][0]['definition']['fields'][1]['settings']['required'] = 'invalid';
	$reject( $bad_field, 'Reject an invalid current field setting in review and import.' );
	$bad_key = $bundle;
	$bad_key['forms'][0]['definition']['actions']['items'][1]['settings']['QA-invalid-key'] = 'invalid';
	$reject( $bad_key, 'Reject an invalid key for unavailable action settings.' );

	$before     = $ok( API::query_forms() )['total'];
	$invalidate = static function ( array $candidate ): array {
		$candidate['definition']['actions']['items'][2]['settings']['to'] = 'invalid-address';
		return $candidate;
	};
	add_filter( 'logical_forms_form_before_save', $invalidate );

	try {
		$result = $ok( API::import_forms( $bundle ) );
		$assert( [] === $result['created'] && isset( $result['failed'][0] ) && $before === $ok( API::query_forms() )['total'], 'The final writer also rejects invalid current settings introduced after review.' );
	} finally {
		remove_filter( 'logical_forms_form_before_save', $invalidate );
	}
} elseif ( 'reactivated' === $phase ) {
	$assert( is_array( SettingsRegistry::get( 'qa_duplicate' ) ), 'WordPress reactivated the add-on.' );
	$copy     = $ok( API::get_form( $state['copy'] ) );
	$document = $copy['definition'];
	$assert( $group === $document['settings']['qa_duplicate'] && 'Field option' === $document['fields'][1]['settings']['qa_duplicate_field'], 'Reactivation exposes the imported form and field values.' );
	$assert( 'Confirmation option' === $document['actions']['items'][1]['settings']['qa_duplicate_action'] && 'Email option' === $document['actions']['items'][2]['settings']['qa_duplicate_action'], 'Reactivation exposes the imported action values.' );
	$bundle = $export( $copy['id'] );
	$bundle['forms'][0]['definition']['settings']['qa_duplicate']['qa_removed_setting'] = 'Unavailable option';
	$review = $ok( API::inspect_form_import( $bundle ) )['forms'][0];
	$assert( [] === $review['errors'] && 'Unavailable option' === $review['candidate']['definition']['settings']['qa_duplicate']['qa_removed_setting'], 'Retain an unavailable setting inside a still-registered tab.' );
	update_option( 'lf_qa_duplicate_remove_choice', true, false );
	$reject( $bundle, 'Reject an unavailable choice for an actively declared form setting.' );
	$review = $ok( API::inspect_form_import( $bundle ) )['forms'][0];
	$assert( false !== strpos( implode( "\n", $review['errors'] ), 'qa_duplicate_choice' ), 'Review identifies the specific setting that failed validation.' );
	delete_option( 'lf_qa_duplicate_remove_choice' );
} else {
	throw new RuntimeException( 'Choose active, inactive or reactivated.' );
}

WP_CLI::success( "Form Import retention ($phase): $checks checks passed." );
