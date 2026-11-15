<?php
/**
 * Native starter creation, extension contract and authorization acceptance.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\Admin\Forms\NewForm;
use LogicalForms\API;
use LogicalForms\Forms\Templates;
use LogicalForms\Loader;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$path      = LFORMS_PATH . '.cache/entries-admin-fixtures.json';
$fixture   = json_decode( file_get_contents( $path ), true );
$screen    = new NewForm( Loader::forms() );
$templates = Templates::all();
$has_pages = null !== Loader::fields()->get( 'page_break' );
$checks    = 0;
$assert    = static function ( bool $condition, string $label ) use ( &$checks ): void {
	if ( ! $condition ) {
		throw new RuntimeException( $label );
	}

	++$checks;
	echo 'PASS ' . $label . "\n";
};
$input = [
	'lforms_create_nonce' => wp_create_nonce( 'lforms_create_form' ),
	'template'            => 'blank',
	'title'               => '',
];
$expected = [
	'blank'        => 0,
	'contact'      => 3,
	'quote'        => 5,
	'feedback'     => 3,
	'event'        => 4,
	'newsletter'   => 3,
	'support'      => 6,
	'job'          => 7,
	'rsvp'         => 5,
	'testimonial'  => 6,
	'files'        => 5,
	'volunteer'    => 7,
	'intake'       => $has_pages ? 10 : 9,
	'satisfaction' => 6,
];
$created = [];

if ( isset( $templates['estimate'] ) ) {
	$expected['estimate'] = 4;
}

if ( isset( $templates['appointment'] ) ) {
	$expected['appointment'] = 7;
}

foreach ( $expected as $slug => $count ) {
	$input['template'] = $slug;
	$form              = $screen->create( $input, $templates );

	if ( is_wp_error( $form ) ) {
		throw new RuntimeException( $slug . ': ' . $form->get_error_message() );
	}

	$fixture['forms'][] = $form['id'];
	file_put_contents( $path, wp_json_encode( $fixture ) );
	$saved = API::get_form( $form['id'] );
	$created[ $slug ] = $saved;
	$assert( $templates[ $slug ]['name'] === $saved['title'], $slug . ': empty name uses the starter name' );
	$assert( $count === count( $saved['definition']['fields'] ) && $count === count( $saved['definition']['layout']['rows'] ), $slug . ': native fields have independent layout rows' );
	$highest_id = max( array_keys( $saved['definition']['fields'] ) ?: [ 0 ] );
	$assert( 1 === $saved['version'] && $highest_id + 1 === $saved['next_field_id'] && 'active' === $saved['status'], $slug . ': canonical identity and Active defaults' );
	$assert( 2 === count( $saved['definition']['actions']['items'] ) && ! isset( $saved['definition']['template'] ), $slug . ': ordinary actions without a saved template dependency' );
	$object = API::get_form_object( $form['id'] );
	$assert( ! is_wp_error( $object ), $slug . ': saved form loads through the configured Form API' );
	// Read-only preview avoids issuing browser cookies after CLI progress output.
	$html = Loader::renderer()->preview( $form['id'], true );

	if ( is_wp_error( $html ) ) {
		throw new RuntimeException( $slug . ': ' . $html->get_error_code() . ': ' . $html->get_error_message() );
	}

	$assert( is_string( $html ) && str_contains( $html, 'logical-forms' ), $slug . ': saved definition renders through read-only frontend preview' );

	if ( 'blank' !== $slug ) {
		$assert( $saved['definition']['settings']['submit_label'] === $templates[ $slug ]['definition']['settings']['submit_label'], $slug . ': tailored submit label survives canonical storage' );
		$assert( $saved['definition']['actions']['items'][1]['settings']['message'] === $templates[ $slug ]['definition']['actions']['items'][1]['settings']['message'], $slug . ': tailored confirmation survives canonical storage' );
		$assert( $saved['definition']['actions']['items'][2]['settings']['subject'] === $templates[ $slug ]['definition']['actions']['items'][2]['settings']['subject'], $slug . ': tailored notification subject survives canonical storage' );
		$assert( isset( Templates::categories()[ $templates[ $slug ]['category'] ] ), $slug . ': chooser category is declared' );
	}

	if ( 'quote' === $slug ) {
		$assert( 3 === count( $saved['definition']['fields'][4]['settings']['choices'] ), 'Quote retains its native Service choices' );
	}

	if ( 'estimate' === $slug ) {
		$result = $object->get_field( 4 );
		$assert( $result->is_calculated() && '{field:3} * 25' === $result->get_setting( 'formula' ) && str_contains( $html, 'data-calculation=' ), 'Instant estimate includes a live calculated Number with the editable sample rate' );
		$quantity = $object->get_field( 3 );
		$assert( '1' === $quantity->default_value() && is_wp_error( $quantity->process( '0' ) ) && is_wp_error( $quantity->process( '1.5' ) ), 'Instant estimate starts at one and requires a positive whole quantity' );
		$definition = $saved['definition'];
		$definition['actions']['items'][2]['enabled'] = false;
		$assert( ! is_wp_error( API::update_form( $saved['id'], [ 'definition' => $definition ], $saved['version'] ) ), 'Disable notification sending on the disposable estimate before Preview submission' );
	}

	if ( 'event' === $slug ) {
		$assert( '1' === $saved['definition']['fields'][3]['settings']['min'] && '1' === $saved['definition']['fields'][3]['settings']['default'], 'Attendees retain numeric minimum and default' );
	}
}

$rsvp = API::get_form_object( $created['rsvp']['id'] );
$yes = $rsvp->get_field_visibility( [ 3 => 'yes' ] );
$no = $rsvp->get_field_visibility( [ 3 => 'no' ] );
$assert( true === $yes[4] && true === $yes[5] && false === $no[4] && false === $no[5], 'RSVP PHP visibility follows the actual attending choice' );
$assert( is_wp_error( $rsvp->get_field( 4 )->process( '0' ) ) && ! is_wp_error( $rsvp->get_field( 4 )->process( '2' ) ), 'RSVP attendance uses normal positive whole-number validation' );
$intake = API::get_form_object( $created['intake']['id'] );
$pages = $intake->get_pages();
$assert( ( $has_pages ? [ 0, 7 ] : [ 0 ] ) === array_keys( $pages ), 'Client intake uses a second page only when Page Break is registered' );
$assert( ( $has_pages ? 7 : 0 ) === $intake->get_field_page( 8 ), 'Client intake retains the Services needed field ID in both editions' );

if ( isset( $created['appointment'] ) ) {
	$appointment = API::get_form_object( $created['appointment']['id'] );
	$assert( ! is_wp_error( $appointment->get_field( 5 )->process( '2027-01-15' ) ) && is_wp_error( $appointment->get_field( 5 )->process( 'not a date' ) ), 'Appointment uses normal canonical Date validation' );
}

$job = API::get_form_object( $created['job']['id'] );
$assert( [ 'pdf', 'doc', 'docx' ] === $job->get_field( 6 )->get_setting( 'allowed_types' ) && is_wp_error( $job->get_field( 6 )->process( [] ) ), 'Application resume uses native PDF/document types and required validation' );
$newsletter = API::get_form_object( $created['newsletter']['id'] );
$testimonial = API::get_form_object( $created['testimonial']['id'] );
$assert( is_wp_error( $newsletter->get_field( 3 )->process( '' ) ) && is_wp_error( $testimonial->get_field( 6 )->process( '' ) ), 'Signup and publishing consent are required and never pre-checked' );
$assert( 2 === count( $created['newsletter']['definition']['actions']['items'] ) && str_contains( $templates['newsletter']['description'], 'requires an integration' ), 'Newsletter retains entry/email workflow and explains mailing-list integration' );

$starter_ids = [];

foreach ( $created as $slug => $form ) {
	$starter_ids[ $slug ] = $form['id'];
}

$fixture['starters'] = $starter_ids;
file_put_contents( $path, wp_json_encode( $fixture ) );

$before_requests = Loader::forms()->query()['total'];
$invalid = $input;
$invalid['lforms_create_nonce'] = 'invalid';
$assert( is_wp_error( $screen->create( $invalid, $templates ) ), 'Invalid nonce rejects creation' );
$invalid = $input;
$invalid['template'] = 'unknown';
$assert( is_wp_error( $screen->create( $invalid, $templates ) ), 'Unknown starter rejects creation' );
$invalid['template'] = [ 'blank' ];
$assert( is_wp_error( $screen->create( $invalid, $templates ) ), 'Malformed starter rejects creation' );
$invalid = $input;
$invalid['title'] = [];
$assert( is_wp_error( $screen->create( $invalid, $templates ) ), 'Malformed name rejects creation' );
$invalid['title'] = str_repeat( 'x', 256 );
$assert( is_wp_error( $screen->create( $invalid, $templates ) ), 'Canonical form service rejects an excessive name' );
$user = get_current_user_id();
wp_set_current_user( $fixture['users']['subscriber'] );
$input['lforms_create_nonce'] = wp_create_nonce( 'lforms_create_form' );
$assert( is_wp_error( $screen->create( $input, $templates ) ), 'Valid subscriber nonce cannot bypass administrator permission' );
wp_set_current_user( $user );
$input['lforms_create_nonce'] = wp_create_nonce( 'lforms_create_form' );
$invalid_templates = $templates;
$invalid_templates['event']['definition']['fields'][1]['type'] = 'unregistered_qa_type';
$input['template'] = 'event';
$assert( is_wp_error( $screen->create( $input, $invalid_templates ) ), 'Starter definitions pass through registered field provider validation' );
$assert( $before_requests === Loader::forms()->query()['total'], 'Rejected requests and invalid provider definitions create no records' );
$extend = static function ( array $catalog ): array {
	$catalog['external'] = $catalog['contact'];
	$catalog['external']['name'] = 'External starter';
	return $catalog;
};
add_filter( 'logical_forms_form_templates', $extend );
$extended = Templates::all();
remove_filter( 'logical_forms_form_templates', $extend );
$input['template'] = 'external';
$input['title'] = '<b>Custom name</b>';
$input['definition'] = [ 'fields' => [] ];
$form = $screen->create( $input, $extended );

if ( is_wp_error( $form ) ) {
	throw new RuntimeException( $form->get_error_message() );
}

$fixture['forms'][] = $form['id'];
file_put_contents( $path, wp_json_encode( $fixture ) );
$assert( 'Custom name' === $form['title'] && 3 === count( $form['definition']['fields'] ), 'Filtered starter uses sanitized custom name and ignores client definitions' );
$assert( $templates === Templates::all(), 'Removing the test filter restores the original catalog for this edition' );
$data = [
	'templates' => $templates,
	'title'     => '<script>draft</script>',
	'selected'  => 'quote',
	'error'     => new WP_Error( 'qa', '<failed>' ),
];
ob_start();
$screen->render( [ 'data' => $data ] );
$html = ob_get_clean();
$assert( ! str_contains( $html, '<script>draft' ) && str_contains( $html, '&lt;failed&gt;' ), 'Failed drafts and feedback are escaped' );
$assert( str_contains( $html, 'value="quote"' ) && str_contains( $html, 'checked=' ) && str_contains( $html, 'method="post"' ), 'PHP renders the retained selection and native POST form' );
$assert( ! has_action( 'admin_post_lforms_create_form' ), 'Old inline creation callback is removed' );
echo $checks . " New form PHP checks passed.\n";
