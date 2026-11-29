<?php
/**
 * Native prepared-body, trusted-filter and frozen-envelope regression checks.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Actions\Providers\Email;
use LogicalForms\Actions\RunStorage;
use LogicalForms\Loader;
use LogicalForms\Notifications\Delivery;
use LogicalForms\Submissions\Browser;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || rtrim( ABSPATH, '/' ) !== getenv( 'LFORMS_EMAIL_PAYLOAD_SITE' ) || DB_NAME !== getenv( 'LFORMS_EMAIL_PAYLOAD_DB' ) || ! current_user_can( 'manage_options' ) ) {
	exit( 'Explicit owned fixture and administrator required.' );
}

/**
 * Capture mail locally and exercise the two trusted preparation filters.
 */
final class LogicalFormsEmailPayloadFixture {

	/**
	 * Captured native WordPress mail arguments.
	 *
	 * @var array
	 */
	public array $messages = [];

	/**
	 * Select one narrow filter case.
	 *
	 * @var string
	 */
	public string $mode = '';

	/**
	 * Capture instead of invoking a real transport.
	 *
	 * @param mixed $pre Previous transport override.
	 * @param array $mail Prepared WordPress message.
	 *
	 * @return bool Local successful handoff.
	 */
	public function capture( $pre, array $mail ): bool { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- WordPress filter signature.
		$this->messages[] = $mail;
		return true;
	}

	/**
	 * Supply trusted HTML or an invalid header after normal body preparation.
	 *
	 * @param array $message Typed envelope.
	 *
	 * @return array Filtered envelope.
	 */
	public function email( array $message ): array {
		if ( 'html' === $this->mode ) {
			$message['message'] = '<div class="custom-mail"><a href="https://example.invalid/?a=1&#038;b=2">Custom template</a></div>';
		} elseif ( 'header' === $this->mode ) {
			$message['to'] = [ "qa@example.invalid\r\nBcc: injected@example.invalid" ];
		}

		return $message;
	}

	/**
	 * Preserve trusted HTML through the general task preparation filter too.
	 *
	 * @param array $message Typed envelope.
	 *
	 * @return array Filtered envelope.
	 */
	public function payload( array $message ): array {
		if ( 'html' === $this->mode ) {
			$message['message'] .= '<p>Trusted task filter footer.</p>';
		}

		return $message;
	}
}

$checks = [];
$form = null;
$admin = get_current_user_id();
$server = $_SERVER;
$cookies = $_COOKIE;
$delivery = get_option( Delivery::OPTION, null );
$fixture = new LogicalFormsEmailPayloadFixture();
$ok = static function ( $value ) {
	if ( is_wp_error( $value ) ) {
		throw new RuntimeException( $value->get_error_code() );
	}

	return $value;
};
$assert = static function ( bool $passed, string $label ) use ( &$checks ): void {
	if ( ! $passed ) {
		throw new RuntimeException( $label );
	}

	$checks[] = $label;
};
$provider = new Email();
$envelope = [
	'to'         => [ 'qa@example.invalid' ],
	'cc'         => [],
	'bcc'        => [],
	'from_name'  => '',
	'from_email' => '',
	'reply_to'   => '',
	'subject'    => 'Frozen notification',
	'message'    => '<p><a href="https://example.invalid/?a=1&#038;b=2">Saved link</a></p>',
];
$assert( true === $provider->validate_payload( $envelope ), 'A safe frozen numeric entity is accepted without rewriting its body' );
$invalid = [
	'to'             => [ 'not-an-address' ],
	'subject'        => "Subject\r\nBcc: injected@example.invalid",
	'from_name'      => "Sender\nInjected",
	'reply_to'       => "qa@example.invalid\r\nInjected",
	'attachment_ids' => [ -1 ],
	'message'        => [ 'wrong type' ],
];

foreach ( $invalid as $key => $value ) {
	$bad = $envelope;
	$bad[ $key ] = $value;
	$assert( is_wp_error( $provider->validate_payload( $bad ) ), 'Invalid typed envelope is still rejected: ' . $key );
}

$envelope['message'] = str_repeat( 'x', RunStorage::MAX_PAYLOAD_BYTES + 1 );
$assert( is_wp_error( $provider->validate_payload( $envelope ) ), 'Oversized prepared envelope is still rejected' );
add_filter( 'pre_wp_mail', [ $fixture, 'capture' ], PHP_INT_MAX, 2 );

try {
	$preference = $ok( Delivery::settings() );
	$ok( Delivery::update( 'background', $preference['version'] ) );
	$form = $ok( API::create_form( [ 'title' => 'Owned email payload regression' ] ) );
	$added = $ok( API::add_field( $form['id'], [ 'type' => 'text' ], [], $form['version'] ) );
	$form = $added['form'];
	$settings = $form['definition']['actions']['items'][2]['settings'];
	$settings['to'] = 'qa@example.invalid';
	$settings['message'] = '<h2>Prepared message</h2><script>window.savedUnsafe = true;</script><p>{all_fields}</p>';
	$form = $ok( API::update_form_action( $form['id'], 2, [ 'settings' => $settings ], $form['version'] ) )['form'];
	$assert( false === strpos( $form['definition']['actions']['items'][2]['settings']['message'], '<script>' ), 'Saved notification content retains normal WordPress HTML sanitation' );
	$email_hook = 'logical_forms_email_message_' . $form['id'];
	$payload_hook = 'logical_forms_action_payload_' . $form['id'];
	add_filter( $email_hook, [ $fixture, 'email' ] );
	add_filter( $payload_hook, [ $fixture, 'payload' ] );
	$modes = [ 'prepared', 'html', 'header' ];

	foreach ( $modes as $mode ) {
		$fixture->mode = $mode;
		wp_set_current_user( 0 );
		unset( $_COOKIE[ LOGGED_IN_COOKIE ] );
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_SERVER['HTTP_ORIGIN'] = untrailingslashit( home_url( '/' ) );
		$_SERVER['HTTP_REFERER'] = home_url( '/' );
		$request = $ok( Browser::issue( $form ) );
		$request['complete'] = $request['token'];
		$request['website'] = '';
		$ok( Loader::submissions()->submit( $request, [ $added['field_id'] => '<script>window.visitorUnsafe = true;</script>Visitor & answer' ] ) );
		wp_set_current_user( $admin );
		$runs = $ok( API::query_action_runs( [ 'form_id' => $form['id'] ] ) );
		$run = $ok( RunStorage::get( $runs['items'][0]['id'] ) );
		$count = count( $fixture->messages );

		if ( 'header' === $mode ) {
			$assert( 'failed' === $run['status'] && null === $run['payload'], 'A trusted filter cannot queue a malformed recipient/header envelope' );
			Loader::runner()->batch( [ $run['id'] ] );
			$assert( $count === count( $fixture->messages ), 'Malformed filtered headers never reach WordPress mail' );
			continue;
		}

		$assert( 'queued' === $run['status'], 'Native submission queues its prepared envelope: ' . $mode );
		$body = $run['payload']['message'];

		if ( 'prepared' === $mode ) {
			$assert( false === strpos( $body, '<script>' ) && false !== strpos( $body, 'Visitor &amp; answer' ), 'Submitted values are escaped and resolved body HTML is sanitized before queueing' );
		} else {
			$assert( false !== strpos( $body, '&#038;' ) && false !== strpos( $body, 'Trusted task filter footer.' ), 'Both trusted PHP preparation hooks retain their custom HTML unchanged' );
		}

		Loader::runner()->batch( [ $run['id'] ] );
		$after = $ok( API::get_action_run( $run['id'] ) );
		$assert( 'sent' === $after['status'] && $count + 1 === count( $fixture->messages ), 'Prepared envelope reaches one local WordPress mail handoff: ' . $mode );
		$assert( $body === $fixture->messages[ $count ]['message'], 'Worker sends the exact frozen body without sanitation or normalization: ' . $mode );
		$assert( null === $ok( RunStorage::get( $run['id'] ) )['payload'], 'Successful handoff purges the private envelope: ' . $mode );
		$assert( 0 === Loader::runner()->batch( [ $run['id'] ] )['processed'], 'Repeated worker execution cannot send the same job twice: ' . $mode );
	}
} finally {
	wp_set_current_user( $admin );
	$_SERVER = $server;
	$_COOKIE = $cookies;
	remove_filter( 'pre_wp_mail', [ $fixture, 'capture' ], PHP_INT_MAX );

	if ( null === $delivery ) {
		delete_option( Delivery::OPTION );
	} else {
		update_option( Delivery::OPTION, $delivery, false );
	}

	if ( $form ) {
		remove_filter( 'logical_forms_email_message_' . $form['id'], [ $fixture, 'email' ] );
		remove_filter( 'logical_forms_action_payload_' . $form['id'], [ $fixture, 'payload' ] );
		$current = $ok( API::get_form( $form['id'] ) );
		$current = $ok( API::update_form( $form['id'], [ 'status' => 'trash' ], $current['version'] ) );
		$ok( Loader::forms()->delete_trashed( $form['id'], $current['version'], $ok( Loader::forms()->deletion_entry_count( $form['id'] ) ) ) );
	}
}

echo wp_json_encode( [
	'wordpress'                 => get_bloginfo( 'version' ),
	'php'                       => PHP_VERSION,
	'checks'                    => $checks,
	'messages_captured_locally' => count( $fixture->messages ),
] ) . "\n";
