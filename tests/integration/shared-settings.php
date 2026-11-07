<?php
/**
 * Shared presentation settings, native defaults and extension group acceptance.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Loader;
use LogicalForms\Fields\Text;
use LogicalForms\Admin\Forms\Builder\Fields;
use LogicalForms\Admin\Entries\Display;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit;
}

/**
 * Exercise extension categories and groups through the normal Field contract.
 */
class LogicalFormsSharedSettingsProbe extends Text {

	/**
	 * Isolated CLI-only type.
	 *
	 * @var string
	 */
	protected string $type = 'settings_probe';

	/**
	 * Unknown categories must remain usable.
	 *
	 * @var string
	 */
	protected string $category = 'extension_tools';

	/**
	 * Add an ordinary extension setting in an unregistered UI group.
	 *
	 * @return array Native declarations.
	 */
	public function get_settings_fields(): array {
		$settings = parent::get_settings_fields();
		$settings['extension_note'] = $this->text_setting(
			[
				'label' => 'Extension note',
				'group' => 'extension_tools',
			]
		);
		return $settings;
	}
}

$path = LFORMS_PATH . '.cache/choices/fixtures.json';
$fixture = json_decode( file_get_contents( $path ), true );
$form = API::get_form( $fixture['form_id'] );

if ( is_wp_error( $form ) || $form['title'] !== $fixture['title'] || ! str_starts_with( $form['title'], 'Choices QA ' ) ) {
	throw new RuntimeException( 'Disposable fixture ownership mismatch.' );
}

$checks = [];
$assert = static function ( $valid, $message ) use ( &$checks ) {
	if ( ! $valid ) {
		throw new RuntimeException( $message );
	}

	$checks[] = $message;
};
$ok = static function ( $value ) {
	if ( is_wp_error( $value ) ) {
		throw new RuntimeException( $value->get_error_code() . ': ' . $value->get_error_message() );
	}

	return $value;
};
$registry = Loader::fields();
$definitions = $registry->definitions();
$assert( 'basic' === $definitions['text']['category'] && 'personal' === $definitions['email']['category'] && 'personal' === $definitions['address']['category'], 'Categories describe purpose without saved-instance or edition flags' );
$settings = [
	'label'        => 'Visitor name',
	'help'         => 'Visitor-facing description',
	'placeholder'  => 'Your name',
	'required'     => true,
	'default'      => 'Initial name',
	'autocomplete' => 'given-name',
	'css_class'    => 'wrapper-one field-accent',
	'hide_label'   => true,
	'admin_label'  => 'Internal contact name',
];
$result = $ok( API::update_field( $form['id'], 3, [ 'settings' => $settings ], $form['version'] ) );
$form = $result['form'];
$assert( $form['definition']['fields'][3]['settings']['admin_label'] === $settings['admin_label'], 'Shared options persist through the versioned Field API' );
$assert( is_wp_error( API::update_field( $form['id'], 3, [ 'settings' => $settings ], $form['version'] - 1 ) ), 'Stale versions cannot change shared options' );

$new_fields = [
	'paragraph'   => [
		'label'   => 'Message',
		'default' => "First line\nSecond line",
		'rows'    => 2,
	],
	'email'       => [
		'label'   => 'Email',
		'default' => 'initial@example.test',
	],
	'name'        => [ 'label' => 'Full name' ],
	'address'     => [ 'label' => 'Address' ],
	'multiselect' => [ 'label' => 'Topics' ],
];

foreach ( $new_fields as $type => $field_settings ) {
	$result = $ok( API::add_field( $form['id'], [
		'type'     => $type,
		'settings' => $field_settings,
	], [], $form['version'] ) );
	$form = $result['form'];
	$fixture[ 'shared_' . $type . '_id' ] = $result['field_id'];
}

$field = $ok( $registry->create( 3, $form['definition']['fields'][3] ) );
$assert( 'Internal contact name' === $field->get_admin_label(), 'Configured Field exposes an admin label independently of label' );
$display = new Display( $registry );
$assert( 'Internal contact name' === $display->label( $field->to_array() ) && 'Fallback' === $display->label( [], 'Fallback' ), 'Entry labels use an optional admin name and stable fallbacks' );
$html = $ok( $field->render( '', [
	'id_prefix' => 'shared-qa',
	'initial'   => true
] ) );
$assert( str_contains( $html, 'logical-forms-label-hidden' ) && str_contains( $html, 'wrapper-one field-accent' ), 'Frontend wrapper receives shared classes and label visibility state' );
$assert( str_contains( $html, 'for="shared-qa-3"' ) && str_contains( $html, 'Visitor name' ) && ! str_contains( $html, 'Internal contact name' ), 'Visually hidden label remains associated and admin text stays out of visitor markup' );
$assert( str_contains( $html, 'value="Initial name"' ) && str_contains( $html, 'autocomplete="given-name"' ), 'Initial text defaults and browser autocomplete render' );
$html = $ok( $field->render( 'Submitted name', [
	'id_prefix' => 'shared-qa',
	'initial'   => false
] ) );
$assert( str_contains( $html, 'value="Submitted name"' ) && ! str_contains( $html, 'value="Initial name"' ), 'Submitted values take precedence over display defaults' );
$assert( is_wp_error( $field->process( '', $form ) ), 'Required processing never substitutes a display default for missing input' );
$assert( is_wp_error( API::create_entry( $form['id'], [
	1 => 'support',
	2 => '0'
], $form['version'] ) ), 'Entry creation retains required validation when a default exists' );

$paragraph_id = $fixture['shared_paragraph_id'];
$paragraph = $ok( $registry->create( $paragraph_id, $form['definition']['fields'][ $paragraph_id ] ) );
$html = $ok( $paragraph->render( '', [
	'id_prefix' => 'shared-qa',
	'initial'   => true
] ) );
$assert( str_contains( $html, 'rows="2"' ) && str_contains( $html, "First line\nSecond line" ), 'Paragraph preserves multiline defaults and native row height' );
$bad = $form['definition']['fields'][ $paragraph_id ];
$bad['settings']['rows'] = 0;
$assert( is_wp_error( $registry->create( $paragraph_id, $bad ) ), 'Nonpositive row counts are rejected as settings errors' );
$bad['settings']['rows'] = '2';
$assert( is_wp_error( $registry->create( $paragraph_id, $bad ) ), 'Rows retain an integer configuration contract' );

$email_id = $fixture['shared_email_id'];
$email = $ok( $registry->create( $email_id, $form['definition']['fields'][ $email_id ] ) );
$html = $ok( $email->render( '', [
	'id_prefix' => 'shared-qa',
	'initial'   => true
] ) );
$assert( str_contains( $html, 'autocomplete="email"' ) && str_contains( $html, 'value="initial@example.test"' ), 'Email has an appropriate native autocomplete default' );
$assert( is_wp_error( $email->process( 'invalid email', $form ) ), 'Ordinary email submission validation remains active' );

$builder = new Fields( Loader::forms(), $registry );
$markup = $ok( $builder->markup( $form['id'], 3, $field->to_array(), $form ) );
$options = $markup['options'];
$assert( str_contains( $options, 'data-setting-group="general" open' ) && str_contains( $options, 'data-setting-group="appearance"' ) && str_contains( $options, 'data-setting-group="advanced"' ), 'Builder exposes ordered disclosure groups with General initially open' );
$appearance = strpos( $options, 'data-setting-group="appearance"' );
$assert( str_contains( substr( $options, 0, $appearance ), 'data-setting-key="required"' ), 'General contains Required' );
$assert( str_contains( substr( $options, $appearance, strpos( $options, 'data-setting-group="advanced"' ) - $appearance ), 'data-setting-key="placeholder"' ), 'Appearance contains Placeholder' );
$assert( str_contains( $options, '>Description<' ) && ! str_contains( $options, '>Help text<' ), 'Description wording is consistent' );
$assert( str_contains( $options, 'data-conditions-editor' ), 'Conditional logic remains a separate existing section' );

$ok( $registry->register( new LogicalFormsSharedSettingsProbe() ) );
$probe = $ok( $registry->create( 900, [
	'type'     => 'settings_probe',
	'settings' => [ 'extension_note' => 'Keep me' ]
] ) );
$markup = $ok( $builder->markup( $form['id'], 900, $probe->to_array(), $form ) );
$assert( 'extension_tools' === $probe->get_category() && str_contains( $markup['options'], 'data-setting-group="extension_tools"' ) && str_contains( $markup['options'], 'Keep me' ), 'Extension categories and unknown settings groups retain their controls and values' );

$compound_ids = [
	$fixture['shared_name_id'],
	$fixture['shared_address_id'],
];

foreach ( $compound_ids as $id ) {
	$instance = $ok( $registry->create( $id, $form['definition']['fields'][ $id ] ) );
	$html = $ok( $instance->render( $instance->empty_value(), [
		'id_prefix' => 'shared-qa',
		'initial'   => true
	] ) );
	$assert( str_contains( $html, 'autocomplete=' ), 'Compound fields retain provider-owned input autocomplete' );
}

ob_start();
\LogicalForms\Admin\MergeTags::render( $form, 'shared-editor' );
$tags = ob_get_clean();
$assert( str_contains( $tags, 'Internal contact name' ) && str_contains( $tags, '{field:3}' ), 'Admin merge-tag picker uses the internal label without changing tag identities' );
$reloaded = $ok( API::get_form( $form['id'] ) );
$assert( $reloaded['definition'] === $form['definition'], 'Settings and ordinary defaults round-trip without a document migration' );
file_put_contents( $path, wp_json_encode( $fixture ) );
file_put_contents( LFORMS_PATH . 'artifacts/shared-settings/integration.json', wp_json_encode( $checks, JSON_PRETTY_PRINT ) );
echo count( $checks ) . " shared-settings integration checks passed.\n";
