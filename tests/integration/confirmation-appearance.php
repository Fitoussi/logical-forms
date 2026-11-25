<?php
/**
 * Exercise confirmation appearance through guarded settings and response rendering.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Actions\Dispatcher;
use LogicalForms\Actions\Registry;
use LogicalForms\Actions\Responses;
use LogicalForms\Admin\Forms\Settings\ActionSettings;
use LogicalForms\Admin\Forms\Settings\Confirmations;
use LogicalForms\Frontend\Renderer;
use LogicalForms\Loader;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || '127.0.0.1' !== wp_parse_url( home_url(), PHP_URL_HOST ) || ! current_user_can( 'manage_options' ) ) {
	exit( 'Disposable loopback administrator only.' );
}

$checks = [];
$forms = [];
$assert = static function ( bool $passed, string $label ) use ( &$checks ): void {
	if ( ! $passed ) {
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
$native_save = static function ( array $form, array $settings, bool $valid_nonce = true ) {
	$editor = new ActionSettings();
	$data = $editor->prepare(
		[
			'form'    => $form,
			'section' => 'confirmations',
			'tab'     => Confirmations::screen(),
		],
		'1'
	);
	$post = [
		'_wpnonce'  => $valid_nonce ? wp_create_nonce( 'lforms_action_settings:' . $form['id'] . ':confirmations:1:save' ) : 'invalid',
		'action_id' => '1',
		'version'   => (string) $form['version'],
		'command'   => 'save',
		'name'      => $data['item']['name'],
		'enabled'   => '1',
		'complete'  => '1',
		'settings'  => $settings,
	];
	return $editor->process( $post, $data );
};

try {
	$form = $ok( API::create_form( [ 'title' => 'Confirmation appearance regression' ] ) );
	$forms[] = $form['id'];
	$assert( 'plain' === $form['definition']['actions']['items'][1]['settings']['appearance'], 'New confirmations default to Plain' );
	$field = [
		'type'     => 'text',
		'settings' => [ 'label' => 'Name' ],
	];
	$form = $ok( API::add_field( $form['id'], $field, [], $form['version'] ) )['form'];
	$form = $ok( API::update_form_action( $form['id'], 2, [ 'enabled' => false ], $form['version'] ) )['form'];
	$settings = [
		'mode'    => 'message',
		'format'  => 'html',
		'message' => '<p>Thank you, {field:1}.</p>',
	];
	$form = $ok( $native_save( $form, $settings ) )['form'];
	$definition = $form['definition'];
	unset( $definition['actions']['items'][1]['settings']['appearance'] );
	$form = $ok( API::update_form( $form['id'], [ 'definition' => $definition ], $form['version'] ) );
	$assert( ! isset( $form['definition']['actions']['items'][1]['settings']['appearance'] ), 'Omitted appearance needs no stored conversion' );
	$fields = $ok( Loader::actions()->fields( $form['id'], 1 ) );
	$assert( isset( $fields['appearance']['options']['plain'], $fields['appearance']['options']['notice'] ), 'The shared settings schema exposes both appearances' );
	$entry = $ok( API::create_entry( $form['id'], [ 1 => 'Visitor & friend' ], $form['version'] ) );
	$public = Loader::forms()->get_public( $form['id'] );
	$dispatcher = new Dispatcher( Registry::core() );
	$response = $dispatcher->after_submission( $entry, $public, [], $form['definition']['actions'] );
	$assert( 'plain' === $response['appearance'], 'An omitted saved appearance resolves to Plain' );
	$assert( str_contains( $response['message'], 'Visitor &amp; friend' ), 'HTML field substitutions remain escaped' );
	$renderer = new Renderer( Loader::forms() );
	$renderer->response( $form['id'], [ 'confirmation' => $response ] );
	$html = $renderer->render( $form['id'] );
	$assert( ! str_contains( $html, 'logical-forms-confirmation-notice' ) && str_contains( $html, 'role="status"' ), 'Plain keeps the accessible container without the notice class' );
	$settings['appearance'] = 'notice';
	$form = $ok( $native_save( $form, $settings ) )['form'];
	$assert( 'notice' === $form['definition']['actions']['items'][1]['settings']['appearance'], 'Native Save retains explicit Notice' );
	$public = Loader::forms()->get_public( $form['id'] );
	$response = $dispatcher->after_submission( $entry, $public, [], $form['definition']['actions'] );
	$renderer->response( $form['id'], [ 'confirmation' => $response ] );
	$assert( str_contains( $renderer->render( $form['id'] ), 'logical-forms-confirmation--html logical-forms-confirmation-notice' ), 'Whole-message Notice uses the shared class on the outer wrapper' );
	$assert( is_wp_error( $native_save( $form, $settings, false ) ) && $form === $ok( API::get_form( $form['id'] ) ), 'Forged native Save cannot change the confirmation' );
	$invalid_appearances = [
		'unknown',
		'notice" onclick="alert(1)',
		[],
		null,
		true,
	];

	foreach ( $invalid_appearances as $appearance ) {
		$candidate = $settings;
		$candidate['appearance'] = $appearance;
		$result = API::update_form_action( $form['id'], 1, [ 'settings' => $candidate ], $form['version'] );
		$assert( is_wp_error( $result ) && $form === $ok( API::get_form( $form['id'] ) ), 'Invalid appearance cannot change saved configuration: ' . wp_json_encode( $appearance ) );
		$candidate = $response;
		$candidate['appearance'] = $appearance;
		$assert( is_wp_error( Responses::validate( $candidate ) ), 'Invalid final response appearance is rejected: ' . wp_json_encode( $appearance ) );
	}

	$settings['appearance'] = 'plain';
	$settings['message'] = '<div class="logical-forms-confirmation-notice" onclick="alert(1)"><h2>Received</h2><p><a href="javascript:alert(1)">Thanks</a>, {field:1}.</p></div><p>Submitted answers:</p>{all_fields}';
	$form = $ok( $native_save( $form, $settings ) )['form'];
	$stored = $form['definition']['actions']['items'][1]['settings']['message'];
	$assert( str_contains( $stored, 'class="logical-forms-confirmation-notice"' ), 'WordPress filtering preserves the documented class' );
	$assert( ! str_contains( $stored, 'onclick' ) && ! str_contains( $stored, 'javascript:' ), 'Selective notices do not weaken HTML filtering' );
	$public = Loader::forms()->get_public( $form['id'] );
	$response = $dispatcher->after_submission( $entry, $public, [], $form['definition']['actions'] );
	$renderer->response( $form['id'], [ 'confirmation' => $response ] );
	$document = new DOMDocument();
	$document->loadHTML( '<!doctype html><html><body>' . $renderer->render( $form['id'] ) . '</body></html>' );
	$xpath = new DOMXPath( $document );
	$notices = $xpath->query( '//div[contains(concat(" ", normalize-space(@class), " "), " logical-forms-confirmation-notice ")]' );
	$assert( 1 === $notices->length && 'Received' === $xpath->query( './/h2', $notices->item( 0 ) )->item( 0 )->textContent, 'Only the chosen section receives the notice class' );
	$assert( 0 === $xpath->query( './/table', $notices->item( 0 ) )->length && 1 === $xpath->query( '//table' )->length, 'The all-fields recap remains outside the selective notice' );
	$plain = [
		'type'    => 'message',
		'format'  => 'text',
		'message' => "Thanks <b>visitor</b>\nNext step",
	];
	$validated = $ok( Responses::validate( $plain ) );
	$assert( 'plain' === $validated['appearance'] && 'plain' === Responses::fallback()['appearance'], 'Response and generic fallback defaults are Plain' );
	$validated['appearance'] = 'notice';
	$renderer->response( $form['id'], [ 'confirmation' => $validated ] );
	$assert( str_contains( $renderer->render( $form['id'] ), 'logical-forms-confirmation--text logical-forms-confirmation-notice' ), 'Plain-text messages can also select Notice' );
	$copy = $ok( Loader::forms()->duplicate( $form ) );
	$forms[] = $copy['id'];
	$assert( $copy['definition']['actions']['items'][1]['settings'] === $form['definition']['actions']['items'][1]['settings'], 'Duplication retains appearance and selective HTML' );
	$bundle = $ok( API::export_forms( [ $form['id'] ] ) );
	$import = $ok( API::import_forms( $bundle ) );
	$imported = $import['created'][0];
	$forms[] = $imported['id'];
	$assert( $imported['definition']['actions']['items'][1]['settings'] === $form['definition']['actions']['items'][1]['settings'], 'Export/import retains appearance and selective HTML' );
	$page_settings = [
		'mode'       => 'redirect',
		'url'        => 'https://example.test/thanks',
		'appearance' => 'notice',
	];
	$assert( is_wp_error( API::update_form_action( $form['id'], 1, [ 'settings' => $page_settings ], $form['version'] ) ), 'The API rejects appearance on redirect configuration' );
	$form = $ok( $native_save( $form, $page_settings ) )['form'];
	$assert( ! isset( $form['definition']['actions']['items'][1]['settings']['appearance'] ), 'Native mode switching discards message-only appearance' );
	$public = Loader::forms()->get_public( $form['id'] );
	$redirect = $dispatcher->after_submission( $entry, $public, [], $form['definition']['actions'] );
	$assert( 'redirect' === $redirect['type'] && $page_settings['url'] === $redirect['url'], 'Redirect behavior is preserved' );
	$before = $form;
	$form = $ok( $native_save( $form, $settings ) )['form'];
	$assert( is_wp_error( API::update_form_action( $form['id'], 1, [ 'settings' => $settings ], $before['version'] ) ), 'A stale version cannot overwrite appearance' );
	echo wp_json_encode( [
		'php'    => PHP_VERSION,
		'checks' => $checks,
	] );
} finally {
	foreach ( $forms as $id ) {
		$current = $ok( API::get_form( $id ) );
		$entries = $ok( API::query_entries( [ 'form_id' => $id ] ) );
		$current = $ok( API::update_form( $id, [ 'status' => 'trash' ], $current['version'] ) );
		$ok( Loader::forms()->delete_trashed( $id, $current['version'], $entries['total'] ) );
	}
}
