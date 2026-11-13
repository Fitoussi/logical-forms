<?php
/**
 * Read-only action presentation and extension-control preservation checks.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Admin\Dashboard\UI\Controls;
use LogicalForms\Admin\Forms\Settings\ActionSettings;
use LogicalForms\Admin\Forms\Settings\FormSettings;
use LogicalForms\Admin\Forms\Settings\Notifications;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'gmwdev.local' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	exit;
}

$fixture = json_decode( file_get_contents( LFORMS_PATH . '.cache/entries-admin-fixtures.json' ), true );
$form    = API::get_form( $fixture['forms'][0] );
$checks  = 0;
$assert  = static function ( bool $condition, string $label ) use ( &$checks ): void {
	if ( ! $condition ) {
		throw new RuntimeException( $label );
	}

	++$checks;
	echo 'PASS ' . $label . "\n";
};
$extend  = static function ( array $fields, string $type ): array {
	if ( 'email' === $type ) {
		$fields['qa_extra'] = [
			'type'       => 'text',
			'value_type' => 'string',
			'label'      => 'QA extension setting',
			'default'    => 'fixture',
		];
	}

	return $fields;
};
$before  = 0;
$after   = 0;
$on_page = static function ( string $area ) use ( &$before ): void {
	if ( 'notifications' === $area ) {
		++$before;
	}
};
$on_end  = static function ( string $area ) use ( &$after ): void {
	if ( 'notifications' === $area ) {
		++$after;
	}
};
$id      = $form['definition']['actions']['order']['notifications'][0];
$screen  = [
	'form'    => $form,
	'section' => 'notifications',
	'tab'     => Notifications::screen(),
];
$editor  = new ActionSettings();
$ui      = new Controls(
	[
		'prefix'   => LFORMS_SLUG,
		'instance' => 'action-layout-test',
	]
);

add_filter( 'logical_forms_action_settings_fields', $extend, 10, 2 );
add_action( 'logical_forms_action_page_before', $on_page );
add_action( 'logical_forms_action_page_after', $on_end );
ob_start();

try {
	$data = $editor->prepare( $screen, (string) $id );
	( new FormSettings( 'notifications' ) )->render( [ 'data' => $data ], $ui );
	$html = ob_get_contents();
} finally {
	ob_end_clean();
	remove_filter( 'logical_forms_action_settings_fields', $extend, 10 );
	remove_action( 'logical_forms_action_page_before', $on_page );
	remove_action( 'logical_forms_action_page_after', $on_end );
}

$names   = [];
$tags    = new WP_HTML_Tag_Processor( $html );
$inputs  = [
	'INPUT',
	'SELECT',
	'TEXTAREA',
];

while ( $tags->next_tag() ) {
	if ( in_array( $tags->get_tag(), $inputs, true ) && $tags->get_attribute( 'name' ) ) {
		$name           = $tags->get_attribute( 'name' );
		$names[ $name ] = ( $names[ $name ] ?? 0 ) + 1;
	}
}

$assert( isset( $names['settings[qa_extra]'] ) && 1 === $names['settings[qa_extra]'], 'Filtered extension setting renders exactly once' );
$assert( str_contains( $html, 'Additional settings' ) && str_contains( $html, 'value="fixture"' ), 'Unmapped setting remains visible with its declared default' );
$assert( 1 === $before && 1 === $after, 'Page hooks retain their once-per-render timing' );

foreach ( array_keys( ( new \LogicalForms\Actions\Providers\Email() )->defaults() ) as $key ) {
	$assert( isset( $names[ 'settings[' . $key . ']' ] ) && 1 === $names[ 'settings[' . $key . ']' ], 'Existing provider control retains its native name once: ' . $key );
}

$assert( 1 === $names['complete'] && 1 === $names['_wpnonce'] && 1 === $names['conditional_logic'], 'Complete, nonce and conditions remain single native controls' );
$assert( ! str_contains( $html, '<details class="logical-forms-general-advanced"' ), 'No inferred Advanced wrapper surrounds filtered controls' );
$assert( ! has_filter( 'logical_forms_action_settings_fields', $extend ), 'Temporary extension filter is removed' );

// Test hostile display text and inactive state on a local copy, without saving it.
$form['definition']['actions']['items'][ $id ]['name']    = '<script>card</script>';
$form['definition']['actions']['items'][ $id ]['enabled'] = false;
ob_start();
$screen['form'] = $form;
ActionSettings::render( $editor->prepare( $screen, '' ), $ui );
$html = ob_get_clean();
$assert( str_contains( $html, '&lt;script&gt;' ) && ! str_contains( $html, '<script>card' ), 'Card name and native command labels remain escaped' );
$assert( str_contains( $html, 'Disabled ·' ) && str_contains( $html, 'aria-checked="false"' ), 'Inactive summary agrees with the native switch state' );

echo $checks . " read-only action presentation checks passed.\n";
