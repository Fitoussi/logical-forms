<?php
/**
 * Localized public condition data, compact metadata and disposable form fixtures.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Conditions;
use LogicalForms\Database\Installer;
use LogicalForms\Frontend\Renderer;
use LogicalForms\Loader;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'gmwdev.local' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	exit;
}

umask( 0077 );
$directory = LFORMS_PATH . '.cache/conditions-localized/';
wp_mkdir_p( $directory );
$path = $directory . 'fixture.json';
$mode = getenv( 'LFORMS_LOCALIZED_QA' );
$checks = [];
$ok = static function ( $value ) {
	if ( is_wp_error( $value ) ) {
		throw new RuntimeException( $value->get_error_message() );
	}

	return $value;
};
$assert = static function ( bool $valid, string $message ) use ( &$checks ): void {
	if ( ! $valid ) {
		throw new RuntimeException( $message );
	}

	$checks[] = $message;
};
$group = static function ( int $id, string $value ): array {
	return [
		'enabled'  => true,
		'action'   => 'show',
		'relation' => 'all',
		'rules'    => [
			[
				'field'    => $id,
				'input'    => '',
				'operator' => 'is',
				'value'    => $value,
			],
		],
	];
};

if ( 'setup' === $mode ) {
	if ( file_exists( $path ) ) {
		throw new RuntimeException( 'Localized fixtures already exist.' );
	}

	$fixture = [ 'forms' => [] ];
    $words = [
		'yes',
		'go',
		'plain',
	];

	foreach ( $words as $word ) {
		$form = $ok( API::create_form( [ 'title' => 'Localized conditions QA ' . wp_generate_uuid4() ] ) );
		$fixture['forms'][] = [
			'id'    => $form['id'],
			'title' => $form['title'],
		];
		file_put_contents( $path, wp_json_encode( $fixture ) );
		$source = $ok( API::add_field( $form['id'], [ 'type' => 'text' ], [], $form['version'] ) );
		$form = $source['form'];
		$target = [ 'type' => 'text' ];

		if ( 'plain' !== $word ) {
			$target['conditional_logic'] = $group( 1, $word );
		}

		$form = $ok( API::add_field( $form['id'], $target, [], $form['version'] ) )['form'];

		if ( 'yes' === $word ) {
			$form = $ok( API::add_field( $form['id'], [
				'type'     => 'text',
				'settings' => [
					'visibility' => 'internal',
					'default'    => 'private-default-marker',
				],
			], [], $form['version'] ) )['form'];
			$form = $ok( API::add_field( $form['id'], [
				'type'              => 'text',
				'conditional_logic' => $group( 3, 'private-operand-marker' ),
			], [], $form['version'] ) )['form'];
			$choices = [];

			for ( $index = 0; $index < 30; ++$index ) {
				$choices[] = [
					'label'    => 'Presentation label for image option ' . $index,
					'value'    => (string) $index,
					'image_id' => 0,
				];
			}

			$form = $ok( API::add_field( $form['id'], [
				'type'     => 'image_choices',
				'settings' => [ 'choices' => $choices ],
			], [], $form['version'] ) )['form'];
			$form = $ok( API::add_field( $form['id'], [
				'type'              => 'text',
				'conditional_logic' => $group( 1, '</script><script>window.unexpectedConditionScript=true;</script>' ),
			], [], $form['version'] ) )['form'];
		}

		$definition = $form['definition'];
		$definition['actions']['items'][2]['enabled'] = false;
		$ok( API::update_form( $form['id'], [ 'definition' => $definition ], $form['version'] ) );
	}

	$ids = array_column( $fixture['forms'], 'id' );
	$content = '[logical_forms id="' . $ids[0] . '"][logical_forms id="' . $ids[1] . '"][logical_forms id="' . $ids[0] . '"][logical_forms id="' . $ids[2] . '"]';
	$fixture['page'] = $ok( wp_insert_post( [
		'post_type'    => 'page',
		'post_status'  => 'publish',
		'post_title'   => 'Localized conditions QA fixture',
		'post_content' => $content,
	], true ) );
	$fixture['url'] = get_permalink( $fixture['page'] );
	file_put_contents( $path, wp_json_encode( $fixture ) );
	echo 'Created three owned forms and one multi-form test page.';
	return;
}

$fixture = json_decode( file_get_contents( $path ), true );

foreach ( $fixture['forms'] as $owned ) {
	$form = $ok( API::get_form( $owned['id'] ) );
	$assert( $form['title'] === $owned['title'] && str_starts_with( $form['title'], 'Localized conditions QA ' ), 'Fixture identity checked' );
}

if ( 'cleanup' === $mode ) {
	global $wpdb;

	foreach ( $fixture['forms'] as $owned ) {
		$entries = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE form_id=%d', Installer::entries_table(), $owned['id'] ) );

		foreach ( $entries as $id ) {
			$entry = $ok( API::get_entry( (int) $id ) );
			$ok( API::delete_entry( (int) $id, $entry['version'] ) );
		}

		$wpdb->delete( Installer::table(), [ 'id' => $owned['id'] ] );
	}

	if ( isset( $fixture['page'] ) ) {
		wp_delete_post( $fixture['page'], true );
	}

	unlink( $path );
	echo 'Removed owned localized-condition fixtures.';
	return;
}

$ids = array_column( $fixture['forms'], 'id' );
$render_ids = [ $ids[0], $ids[1], $ids[0], $ids[2] ];

foreach ( $render_ids as $id ) {
	$html = $ok( Loader::renderer()->render( $id ) );
	$assert( ! str_contains( $html, 'data-conditions=' ) && ! str_contains( $html, 'data-page-next-logic' ), 'Rendered markup has no conditional JSON attributes' );
}

$assert( false === wp_scripts()->get_data( 'logical-forms-frontend', 'data' ), 'Rendering collects configuration without repeated localization calls' );
Renderer::localize_conditions();
$script = wp_scripts()->get_data( 'logical-forms-frontend', 'data' );
preg_match( '/var logicalFormsConditions = (.*);/s', $script, $matches );
$config = json_decode( $matches[1], true );
$assert( is_array( $config ) && 2 === count( $config ) && isset( $config[ $ids[0] ], $config[ $ids[1] ] ), 'Distinct conditional forms coexist; a repeated form is deduplicated' );
$assert( ! isset( $config[ $ids[2] ] ), 'A form without enabled conditions adds no configuration' );
$assert( 1 === substr_count( $script, 'var logicalFormsConditions =' ), 'One localized assignment contains the collected map' );
$assert( ! str_contains( $script, '</script>' ), 'WordPress escapes script-closing text inside rule operands' );
$assert( ! str_contains( $script, 'private-default-marker' ) && ! str_contains( $script, 'private-operand-marker' ), 'Internal defaults and operands remain private' );
$fields = $config[ $ids[0] ]['fields'];
$default_keys = [
	'logic',
	'page_id',
	'group_id',
	'visibility',
	'display_only',
];
$assert( ! array_intersect_key( $fields[1], array_flip( $default_keys ) ), 'Disabled rules and ordinary defaults are omitted' );
$assert( [ 'value' => '0' ] === $fields[5]['inputs']['']['choices'][0], 'Choice comparison data retains zero values without labels or image IDs' );
$assert( ! isset( $fields[5]['inputs']['']['label'] ) && ! str_contains( $script, 'Presentation label for image option' ), 'Input display labels are omitted while field labels remain available to filters' );
$assert( [ 1 ] === $config[ $ids[0] ]['rows'][0], 'Row payload contains field identities only' );
$model = $ok( API::get_form_object( $ids[0] ) );
$legacy = [
	'fields' => [],
	'rows'   => $model->get_layout()['rows']
];

foreach ( $ok( $model->get_fields() ) as $id => $field ) {
	if ( 'internal' === $field->get_visibility() ) {
		continue;
	}

	$legacy['fields'][ $id ] = [
		'page_id'      => 0,
		'group_id'     => null,
		'label'        => $field->get_setting( 'label' ),
		'visibility'   => $field->get_visibility(),
		'display_only' => $field->is_display_only(),
		'logic'        => Conditions::public_group( $field->get_conditional_logic(), $ok( $model->get_fields() ) ),
		'inputs'       => $field->get_condition_inputs(),
	];
}

$sizes = [
	'previous_shape_bytes' => strlen( wp_json_encode( $legacy ) ),
	'compact_shape_bytes'  => strlen( wp_json_encode( $config[ $ids[0] ] ) ),
];
$assert( $sizes['compact_shape_bytes'] < $sizes['previous_shape_bytes'], 'Compact fixture configuration is smaller than the previous payload shape' );
file_put_contents( $directory . 'php.json', wp_json_encode( $checks, JSON_PRETTY_PRINT ) );
file_put_contents( $directory . 'sizes.json', wp_json_encode( $sizes, JSON_PRETTY_PRINT ) );
echo count( $checks ) . ' localization checks passed.';
