<?php
/**
 * Verify the native Duplicate command across add-on deactivation and reactivation.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\Admin\Forms\Screen;
use LogicalForms\API;
use LogicalForms\Database\Installer;
use LogicalForms\Forms\Definition;
use LogicalForms\Forms\SettingsRegistry;
use LogicalForms\Loader;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'lf-form-duplicate.test' !== wp_parse_url( home_url(), PHP_URL_HOST ) || ! current_user_can( 'manage_options' ) ) {
	throw new RuntimeException( 'Run as an administrator on the isolated Form Duplicate QA site.' );
}

global $wpdb;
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
$screen = new Screen( Loader::forms() );
$copy   = static function ( array $form ) use ( $screen ) {
	return $screen->process(
		[
			'command'  => 'duplicate',
			'form_id'  => $form['id'],
			'version'  => $form['version'],
			'_wpnonce' => wp_create_nonce( 'lforms_form_duplicate_' . $form['id'] . '_' . $form['version'] ),
		]
	);
};
$option = 'lf_qa_duplicate_records';
$ids    = get_option( $option, [] );
$group  = [ 'qa_duplicate_choice' => 'saved' ];

if ( 'active' === $phase ) {
	$assert( [] === $ids && is_array( SettingsRegistry::get( 'qa_duplicate' ) ), 'Start with the add-on active on a fresh site.' );
	$form = $ok( API::create_form( [ 'title' => 'Duplicate retention QA' ] ) );
	$id   = $form['id'];
	$form = $ok( API::add_field( $id, [ 'type' => 'text' ], [], $form['version'] ) )['form'];
	$form = $ok( API::update_field( $id, 1, [ 'settings' => [ 'qa_duplicate_field' => 'Field option' ] ], $form['version'] ) )['form'];
	$form = $ok( API::update_form_settings( $id, [ 'settings' => [ 'qa_duplicate' => $group ] ], $form['version'] ) );
	$form = $ok( API::update_form_action( $id, 1, [ 'settings' => [ 'qa_duplicate_action' => 'Confirmation option' ] ], $form['version'] ) )['form'];
	$form = $ok( API::update_form_action( $id, 2, [ 'settings' => [ 'qa_duplicate_action' => 'Email option' ] ], $form['version'] ) )['form'];
	$assert( $group === $form['definition']['settings']['qa_duplicate'], 'Store the declared per-form setting.' );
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
	$form      = $ok( API::get_form( $ids['source'] ) );
	$result    = $ok( $copy( $form ) );
	$duplicate = $ok( API::get_form( $result['created_id'] ) );
	$assert( $form['id'] !== $duplicate['id'] && 'inactive' === $duplicate['status'] && 1 === $duplicate['version'], 'Duplicate creates a separate inactive form at version one.' );
	$assert( $form['definition'] === $duplicate['definition'], 'Duplicate preserves the full definition including inactive form, field, Confirmation and Notification settings.' );
	$assert( $form === $ok( API::get_form( $form['id'] ) ) && $ids['entry'] === $ok( API::get_entry( $ids['entry'] ) )['id'], 'The source form and entry remain available.' );
	$assert( 0 === $ok( API::query_entries( [ 'form_id' => $duplicate['id'] ] ) )['total'], 'Duplicate has no copied entries.' );
	$ids['copy'] = $duplicate['id'];
	update_option( $option, $ids, false );

	$invalid = $form['definition'];
	$invalid['actions']['items'][2]['settings']['to'] = '';
	$assert( 1 === $wpdb->update( Installer::table(), [ 'definition' => Definition::json( $invalid ) ], [ 'id' => $form['id'] ] ), 'Seed an invalid declared notification setting in the saved source.' );
	$before = $ok( API::query_forms() )['total'];
	$error  = $copy( $form );
	$assert( is_wp_error( $error ) && $before === $ok( API::query_forms() )['total'], 'Reject the copy before insertion when a current notification setting fails validation.' );
	$assert( $invalid === $ok( API::get_form( $form['id'] ) )['definition'], 'A rejected copy leaves the source definition intact.' );
} elseif ( 'reactivated' === $phase ) {
	$assert( is_array( SettingsRegistry::get( 'qa_duplicate' ) ), 'WordPress reactivated the add-on.' );
	$duplicate = $ok( API::get_form( $ids['copy'] ) );
	$document  = $duplicate['definition'];
	$assert( $group === $document['settings']['qa_duplicate'] && 'Field option' === $document['fields'][1]['settings']['qa_duplicate_field'], 'The reactivated add-on can read the copied form and field values.' );
	$assert( 'Confirmation option' === $document['actions']['items'][1]['settings']['qa_duplicate_action'] && 'Email option' === $document['actions']['items'][2]['settings']['qa_duplicate_action'], 'The reactivated add-on can read both copied action values.' );
	$before = $ok( API::query_forms() )['total'];
	update_option( 'lf_qa_duplicate_remove_choice', true, false );
	$error = $copy( $duplicate );
	$assert( is_wp_error( $error ) && 'logical_forms_settings_invalid' === $error->get_error_code() && $before === $ok( API::query_forms() )['total'], 'Revalidate an unchanged saved choice against the active add-on before inserting a copy.' );
	delete_option( 'lf_qa_duplicate_remove_choice' );
	$result = $ok( $copy( $duplicate ) );
	$assert( $document === $ok( API::get_form( $result['created_id'] ) )['definition'], 'Copy succeeds once the active choice is available again.' );
} else {
	throw new RuntimeException( 'Choose active, inactive or reactivated.' );
}

WP_CLI::success( "Form Duplicate retention ($phase): $checks checks passed." );
