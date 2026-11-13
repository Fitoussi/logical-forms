<?php
/**
 * Exercise internal notes with an owned disposable form and entries.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Entries\Activity;
use LogicalForms\Entries\Notes;
use LogicalForms\Loader;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'gmwdev.local' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	exit;
}

$assert = static function ( bool $condition, string $message ): void {
	if ( ! $condition ) {
		throw new RuntimeException( $message );
	}
};
$ok     = static function ( $result ) {
	if ( is_wp_error( $result ) ) {
		throw new RuntimeException( $result->get_error_message() );
	}

	return $result;
};
$user   = get_current_user_id();
$form   = $ok( API::create_form( [ 'title' => 'Internal notes QA' ] ) );

try {
	$form   = $ok( API::add_field( $form['id'], [ 'type' => 'text' ], [], $form['version'] ) )['form'];
	$first  = $ok( API::create_entry( $form['id'], [ 1 => 'First submitted value' ], $form['version'] ) );
	$second = $ok( API::create_entry( $form['id'], [ 1 => 'Second submitted value' ], $form['version'] ) );
	$before = $ok( API::get_entry( $first['id'] ) );
	$key    = bin2hex( random_bytes( 16 ) );
	$body   = "Follow up\nwith the customer.";
	$ok( Notes::add( $first['id'], $form['id'], $body, $key ) );
	$ok( Notes::add( $first['id'], $form['id'], $body, $key ) );
	$notes = $ok( Notes::for_entry( $first['id'] ) );
	$assert( 1 === count( $notes ) && $body === $notes[0]['body'] && $user === (int) $notes[0]['user_id'], 'Identical note retries keep one note with its author and original text' );
	$activity = $ok( Activity::for_entry( $first['id'], $form['id'], 1 ) )['rows'];
	$assert( 1 === count( $activity ) && 'api' === $activity[0]['kind'], 'API entry creation records a single system event independently of staff notes' );
	$assert( $before === API::get_entry( $first['id'] ), 'Adding a note leaves submitted values and the entry version untouched' );
	$assert( is_wp_error( Notes::add( $first['id'], $form['id'], 'Different text', $key ) ), 'A reused key cannot silently change the saved note' );
	$assert( is_wp_error( Notes::add( $first['id'], $form['id'] + 1, $body, $key ) ), 'The note operation requires the actual owning form' );
	$assert( is_wp_error( Notes::add( $first['id'], $form['id'], str_repeat( 'a', Notes::MAX_LENGTH + 1 ), $key ) ), 'The server rejects oversized note text' );
	$ok( Notes::delete( $second['id'], $form['id'], (int) $notes[0]['id'] ) );
	$assert( $notes === Notes::for_entry( $first['id'] ), 'Deleting on a different entry cannot remove the note' );
	wp_set_current_user( 0 );
	$assert( is_wp_error( Notes::for_entry( $first['id'] ) ) && is_wp_error( Notes::add( $first['id'], $form['id'], $body, $key ) ), 'Anonymous requests cannot read or write notes' );
	wp_set_current_user( $user );
	$ok( Notes::add( $second['id'], $form['id'], $body, $key ) );
	$ok( API::trash_entry( $first['id'], $first['version'] ) );
	$trashed = $ok( API::get_entry( $first['id'] ) );
	$assert( $activity === Activity::for_entry( $first['id'], $form['id'], 1 )['rows'], 'Trashing the entry retains its activity' );
	$ok( API::restore_entry( $first['id'], 'accepted', $trashed['version'] ) );
	$restored = $ok( API::get_entry( $first['id'] ) );
	$assert( $activity === Activity::for_entry( $first['id'], $form['id'], 1 )['rows'], 'Restoring the entry retains its activity' );
	$ok( API::delete_entry( $first['id'], $restored['version'] ) );
	$assert( [] === Notes::for_entry( $first['id'] ) && 1 === count( Notes::for_entry( $second['id'] ) ), 'Permanent entry deletion removes only its own notes' );
	$assert( [] === Activity::for_entry( $first['id'], $form['id'], 1 )['rows'] && 1 === count( Activity::for_entry( $second['id'], $form['id'], 1 )['rows'] ), 'Permanent entry deletion removes only its own activity' );

	$third = $ok( API::create_entry( $form['id'], [ 1 => 'Separate note and activity deletion' ], $form['version'] ) );
	$ok( Notes::add( $third['id'], $form['id'], $body, $key ) );
	$note    = $ok( Notes::for_entry( $third['id'] ) )[0];
	$history = $ok( Activity::for_entry( $third['id'], $form['id'], 1 ) )['rows'];
	$ok( Notes::delete( $third['id'], $form['id'], (int) $note['id'] ) );
	$assert( [] === Notes::for_entry( $third['id'] ) && $history === Activity::for_entry( $third['id'], $form['id'], 1 )['rows'], 'Deleting a note leaves activity intact' );
	$ok( Notes::add( $third['id'], $form['id'], $body, $key ) );
	$ok( Activity::delete( $third['id'], $form['id'], (int) $history[0]['id'] ) );
	$assert( [] === Activity::for_entry( $third['id'], $form['id'], 1 )['rows'] && 1 === count( Notes::for_entry( $third['id'] ) ), 'Deleting an activity event leaves notes intact' );
} finally {
	wp_set_current_user( $user );
	$form  = $ok( API::update_form( $form['id'], [ 'status' => 'trash' ], $form['version'] ) );
	$count = $ok( Loader::forms()->deletion_entry_count( $form['id'] ) );
	$ok( Loader::forms()->delete_trashed( $form['id'], $form['version'], $count ) );
}

$assert( [] === Notes::for_entry( $second['id'] ), 'Permanent form deletion removes all of its entry notes' );
$assert( [] === Activity::for_entry( $second['id'], $form['id'], 1 )['rows'], 'Permanent form deletion removes its entry activity' );
echo "Internal note and activity checks passed, including Trash, restoration and permanent deletion.\n";
