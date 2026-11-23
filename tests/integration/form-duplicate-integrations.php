<?php
/**
 * Verify copied integrations require local review before account or post work.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Loader;
use LogicalFormsCreatePosts\Authority as PostAuthority;
use LogicalFormsCreatePosts\CreatePost;
use LogicalFormsUserRegistration\Authority as RegistrationAuthority;
use LogicalFormsUserRegistration\FeedSettings;
use LogicalFormsUserRegistration\RegisterUser;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || '127.0.0.1' !== wp_parse_url( home_url(), PHP_URL_HOST ) || ! current_user_can( 'manage_options' ) ) {
	exit( 'Disposable loopback administrator only.' );
}

$forms = [];
$checks = [];
$ok = static function ( $result ) {
	if ( is_wp_error( $result ) ) {
		throw new RuntimeException( $result->get_error_code() . ': ' . $result->get_error_message() );
	}

	return $result;
};
$assert = static function ( bool $condition, string $message ) use ( &$checks ): void {
	if ( ! $condition ) {
		throw new RuntimeException( $message );
	}

	$checks[] = $message;
	WP_CLI::log( 'PASS ' . $message );
};

try {
	$source = $ok( API::create_form( [ 'title' => 'Matrix integration duplication' ] ) );
	$forms[] = $source['id'];
	$source = $ok( API::add_field( $source['id'], [ 'type' => 'email' ], [], $source['version'] ) )['form'];
	$settings = FeedSettings::defaults();
	$settings['email'] = '1';
	$settings['activation'] = 'immediate';
	$added = $ok( API::add_form_action( $source['id'], [
		'type'     => RegisterUser::TYPE,
		'name'     => 'Register copied account',
		'enabled'  => true,
		'settings' => $settings,
	], $source['version'] ) );
	$source = $added['form'];
	$registration_id = $added['action_id'];
	$settings = ( new CreatePost() )->defaults();
	$settings['author'] = 'registered';
	$settings['title_template'] = 'Copied account post';
	$added = $ok( API::add_form_action( $source['id'], [
		'type'     => CreatePost::TYPE,
		'name'     => 'Create copied post',
		'enabled'  => true,
		'settings' => $settings,
	], $source['version'] ) );
	$source = $added['form'];
	$post_id = $added['action_id'];
	$copy = $ok( Loader::forms()->duplicate( $source ) );
	$forms[] = $copy['id'];
	$actions = $copy['definition']['actions']['items'];
	$assert( 'inactive' === $copy['status'] && $source['id'] !== $copy['id'], 'Copied form has its own inactive identity' );
	$assert( ! $actions[ $registration_id ]['enabled'] && ! $actions[ $post_id ]['enabled'], 'Copied registration and post integrations require explicit review' );
	$assert( $source['definition']['actions']['items'][1] === $actions[1] && $source['definition']['actions']['items'][2] === $actions[2], 'Confirmation and Notification states and settings are preserved' );
	$assert( $source === $ok( API::get_form( $source['id'] ) ), 'Duplication leaves the source form and approved integrations unchanged' );
	$assert( $source['definition']['fields'] === $copy['definition']['fields'] && $source['definition']['layout'] === $copy['definition']['layout'], 'Copied fields and layout are preserved' );
	$assert( '1' === $actions[ $registration_id ]['settings']['email'] && 'registered' === $actions[ $post_id ]['settings']['author'], 'Integration mappings are retained for local review' );
	$copy = $ok( API::update_form( $copy['id'], [ 'status' => 'active' ], $copy['version'] ) );
	$assert( ! $copy['definition']['actions']['items'][ $registration_id ]['enabled'] && ! $copy['definition']['actions']['items'][ $post_id ]['enabled'], 'Activating the form does not enable copied integrations' );
	$copy = $ok( API::update_form_action( $copy['id'], $registration_id, [ 'enabled' => true ], $copy['version'] ) )['form'];
	$copy = $ok( API::update_form_action( $copy['id'], $post_id, [ 'enabled' => true ], $copy['version'] ) )['form'];
	$actions = $copy['definition']['actions']['items'];
	$assert( 1 === RegistrationAuthority::approver( $actions[ $registration_id ]['settings'], $copy['id'], $registration_id ), 'Reviewed registration has approval bound to the copied form' );
	$assert( 1 === PostAuthority::approver( $actions[ $post_id ]['settings'], $copy['id'], $post_id ), 'Reviewed post action has approval bound to the copied form' );
	$assert( 0 === $ok( API::query_entries( [ 'form_id' => $copy['id'] ] ) )['total'], 'Review does not create entries, accounts or posts' );
	$bundle = $ok( API::export_forms( [ $source['id'] ] ) );
	$review = $ok( API::inspect_form_import( $bundle ) );
	$preview = $review['forms'][0];
	$actions = $preview['candidate']['definition']['actions']['items'];
	$assert( [] === $preview['errors'] && ! $actions[ $registration_id ]['enabled'] && ! $actions[ $post_id ]['enabled'], 'Import preview requires the same integration review as duplication' );
	$result = $ok( API::import_forms( $bundle ) );
	$imported = $result['created'][0];
	$forms[] = $imported['id'];
	$actions = $imported['definition']['actions']['items'];
	$assert( ! $result['failed'] && ! $actions[ $registration_id ]['enabled'] && ! $actions[ $post_id ]['enabled'], 'Imported integrations remain disabled until their local review' );
	$assert( 'active' === $imported['status'] && $source['id'] !== $imported['id'], 'Import preserves form status while assigning a new identity' );
	$imported = $ok( API::update_form_action( $imported['id'], $registration_id, [ 'enabled' => true ], $imported['version'] ) )['form'];
	$imported = $ok( API::update_form_action( $imported['id'], $post_id, [ 'enabled' => true ], $imported['version'] ) )['form'];
	$actions = $imported['definition']['actions']['items'];
	$assert( 1 === RegistrationAuthority::approver( $actions[ $registration_id ]['settings'], $imported['id'], $registration_id ), 'Reviewed imported registration has fresh local approval' );
	$assert( 1 === PostAuthority::approver( $actions[ $post_id ]['settings'], $imported['id'], $post_id ), 'Reviewed imported post action has fresh local approval' );
} catch ( \Throwable $failure ) {
	WP_CLI::warning( $failure->getMessage() );
	throw $failure;
} finally {
	foreach ( $forms as $id ) {
		$form = $ok( API::get_form( $id ) );
		$form = $ok( API::update_form( $id, [ 'status' => 'trash' ], $form['version'] ) );
		$ok( Loader::forms()->delete_trashed( $id, $form['version'], 0 ) );
	}
}

WP_CLI::success( count( $checks ) . ' integration duplication checks passed.' );
