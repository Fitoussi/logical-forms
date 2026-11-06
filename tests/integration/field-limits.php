<?php
/**
 * Type instance limits through registration, form saves and builder allocation.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Loader;
use LogicalForms\Fields\Text;
use LogicalForms\Forms\Definition;
use LogicalForms\Database\Installer;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'gmwdev.local' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	exit;
}

/**
 * Prove that limits greater than one use the same ordinary extension property.
 */
class LogicalFormsLimitedTextQa extends Text {

	/**
	 * Disposable type.
	 *
	 * @var string
	 */
	protected string $type = 'limited_text_qa';

	/**
	 * Two configured fields across the complete form.
	 *
	 * @var int
	 */
	protected int $max_instances = 2;
}

/**
 * Negative limits are provider registration errors.
 */
class LogicalFormsInvalidLimitQa extends Text {

	/**
	 * Disposable invalid type.
	 *
	 * @var string
	 */
	protected string $type = 'invalid_limit_qa';

	/**
	 * Invalid developer configuration.
	 *
	 * @var int
	 */
	protected int $max_instances = -1;
}

$registry = Loader::fields();
$checks = [];
$ids = [];
$ok = static function ( $result ) {
	if ( is_wp_error( $result ) ) {
		throw new RuntimeException( $result->get_error_code() . ': ' . $result->get_error_message() );
	}

	return $result;
};
$check = static function ( $valid, string $message ) use ( &$checks ): void {
	if ( ! $valid ) {
		throw new RuntimeException( $message );
	}

	$checks[] = $message;
};
$limited = [ 'type' => 'limited_text_qa' ];
$title = 'Field limits integration ' . wp_generate_uuid4();

try {
	$ok( $registry->register( new LogicalFormsLimitedTextQa() ) );
	$check( is_wp_error( $registry->register( new LogicalFormsInvalidLimitQa() ) ), 'Negative limits fail registration' );
	$definitions = $registry->definitions();
	$check( 0 === $definitions['text']['max_instances'] && 1 === $definitions['captcha']['max_instances'] && 2 === $definitions['limited_text_qa']['max_instances'], 'Intrinsic limits derive from provider properties' );
	$check( true === $registry->validate_instance_limits( array_fill( 0, 20, [ 'type' => 'text' ] ) ), 'Zero permits unlimited configured instances' );
	$check( true === $registry->validate_instance_limits( [ $limited, $limited ] ), 'Exactly two configured instances are allowed' );
	$error = $registry->validate_instance_limits( [ $limited, $limited, $limited ] );
	$check( is_wp_error( $error ) && 'logical_forms_field_limit' === $error->get_error_code() && 2 === $error->get_error_data()['max_instances'], 'A shared typed error describes a limit greater than one' );

	$form = $ok( API::create_form( [ 'title' => $title ] ) );
	$ids[] = $form['id'];
	$form = $ok( API::add_field( $form['id'], $limited, [], $form['version'] ) )['form'];
	$section = $ok( API::add_field( $form['id'], [ 'type' => 'section' ], [], $form['version'] ) );
	$form = $section['form'];
	$placement = [
		'kind'   => 'row',
		'group'  => $section['field_id'],
		'before' => null,
	];
	$result = $ok( API::add_field( $form['id'], $limited, $placement, $form['version'] ) );
	$form = $result['form'];
	$break_placement = [
		'kind'   => 'row',
		'before' => $form['definition']['layout']['rows'][1]['id'],
	];
	$form = $ok( API::add_field( $form['id'], [ 'type' => 'page_break' ], $break_placement, $form['version'] ) )['form'];
	$check( 2 === count( array_filter( $form['definition']['fields'], static function ( $field ) { return 'limited_text_qa' === $field['type']; } ) ), 'Limits span pages and Section descendants' );
	$error = API::add_field( $form['id'], $limited, [], $form['version'] );
	$check( is_wp_error( $error ) && 'logical_forms_field_limit' === $error->get_error_code(), 'Field API rejects a third configured instance' );
	$check( $form === API::get_form( $form['id'] ), 'Rejected API addition preserves the definition, version and allocator' );

	$builder = new LogicalForms\Admin\Forms\Builder\Fields( Loader::forms(), $registry );
	$command = [
		'version'    => $form['version'],
		'definition' => $form['definition'],
		'field'      => $limited,
	];
	$error = $builder->request( $form['id'], $command, true );
	$check( is_wp_error( $error ) && 'logical_forms_field_limit' === $error->get_error_code() && $form === API::get_form( $form['id'] ), 'Builder creation rejects limits before allocating IDs' );
	$draft = $form['definition'];
	$new_id = $form['next_field_id'];
	$draft['fields'][ $new_id ] = $form['definition']['fields'][1];
	$draft['layout']['rows'][] = [
		'id'     => 'r_limit_extra',
		'fields' => [ $new_id ],
		'spans'  => [ $new_id => 12 ],
	];
	$error = ( new Definition( $registry ) )->prepare( $draft, $form['definition'], $form );
	$check( is_wp_error( $error ) && 'logical_forms_field_limit' === $error->get_error_code(), 'Complete definition validation uses the same limit' );
	$error = API::update_form( $form['id'], [ 'definition' => $draft ], $form['version'] );
	$check( is_wp_error( $error ) && $form === API::get_form( $form['id'] ), 'Complete form saves cannot bypass the type limit' );
	$form = $ok( API::delete_field( $form['id'], $result['field_id'], $form['version'] ) )['form'];
	$form = $ok( API::add_field( $form['id'], $limited, [], $form['version'] ) )['form'];
	$check( 2 === count( array_filter( $form['definition']['fields'], static function ( $field ) { return 'limited_text_qa' === $field['type']; } ) ), 'Removing an instance permits a replacement' );

	$form = $ok( API::create_form( [ 'title' => $title . ' captcha' ] ) );
	$ids[] = $form['id'];
	$form = $ok( API::add_field( $form['id'], [ 'type' => 'captcha' ], [], $form['version'] ) )['form'];
	$error = API::add_field( $form['id'], [ 'type' => 'captcha' ], [], $form['version'] );
	$check( is_wp_error( $error ) && 'logical_forms_field_limit' === $error->get_error_code() && $form === API::get_form( $form['id'] ), 'CAPTCHA uses the shared one-instance guard without allocator changes' );
	$check( ! array_key_exists( 'max_instances', $form['definition']['fields'][1] ) && ! array_key_exists( 'max_instances', $form['definition']['fields'][1]['settings'] ), 'Capability metadata is not persisted as a form or admin setting' );
} finally {
	global $wpdb;

	foreach ( $ids as $id ) {
		$wpdb->delete( Installer::table(), [ 'id' => $id ] );
	}
}

wp_mkdir_p( LFORMS_PATH . 'artifacts/field-limits' );
file_put_contents( LFORMS_PATH . 'artifacts/field-limits/integration.json', wp_json_encode( [
	'passed' => count( $checks ),
	'checks' => $checks
], JSON_PRETTY_PRINT ) );
WP_CLI::success( count( $checks ) . ' field-limit checks passed; disposable forms removed.' );
