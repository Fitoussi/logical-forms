<?php
/**
 * Compact validation transport and owned fixtures for browser/PHP acceptance.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Database\Installer;
use LogicalForms\Fields\Field;
use LogicalForms\Frontend\Renderer;
use LogicalForms\Loader;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'gmwdev.local' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	exit;
}

/**
 * Verify that transport compaction preserves provider-owned comparison metadata.
 */
class LogicalFormsValidationMetadataProbe extends \LogicalForms\Fields\Text {

	/**
	 * Test-only registered field type.
	 *
	 * @var string
	 */
	protected string $type = 'validation_metadata_probe';

	/**
	 * Retain nested false/empty values belonging to an extension.
	 *
	 * @return array Complete provider validation metadata.
	 */
	public function get_validation_options(): array {
		$options = parent::get_validation_options();
		$options['acme'] = [
			'enabled' => false,
			'caption' => '',
		];
		return $options;
	}

}

umask( 0077 );
$directory = LFORMS_PATH . '.cache/validation-metadata/';
wp_mkdir_p( $directory );
$path = $directory . 'fixture.json';
$mode = getenv( 'LFORMS_VALIDATION_QA' );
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
$snapshot = static function (): array {
	global $wpdb;
	$result = [];

	foreach ( Installer::tables() as $table ) {
		$hashes = [];

		foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i', $table ), ARRAY_A ) as $row ) {
			$hashes[] = hash( 'sha256', wp_json_encode( $row ) );
		}

		sort( $hashes );
		$result[ $table ] = $hashes;
	}

	return $result;
};

if ( 'setup' === $mode ) {
	if ( file_exists( $path ) ) {
		throw new RuntimeException( 'Owned validation fixtures already exist.' );
	}

	file_put_contents( $directory . 'before.json', wp_json_encode( $snapshot() ) );
	$fixture = [ 'forms' => [] ];
	$definitions = [
		[
			[ 'type' => 'text' ],
			[
				'type'     => 'text',
				'settings' => [
					'required'         => true,
					'min_length'       => '2',
					'max_length'       => '4',
					'required_message' => 'Please complete this question.',
					'invalid_message'  => 'Check "value" & retry.',
				],
			],
			[
				'type'     => 'text',
				'settings' => [ 'max_length' => '2' ],
			],
			[
				'type'     => 'text',
				'settings' => [
					'input_mask'      => '999-99',
					'min_length'      => '8',
					'max_length'      => '9',
					'invalid_message' => 'Check the mask.',
				],
			],
			[
				'type'     => 'checkboxes',
				'settings' => [
					'min_selections' => '2',
					'max_selections' => '2',
				],
			],
			[
				'type'     => 'date',
				'settings' => [
					'input_style'      => 'dropdowns',
					'required'         => true,
					'required_message' => 'Choose a date.',
					'invalid_message'  => 'Check the date.',
				],
			],
			[
				'type'     => 'time',
				'settings' => [
					'input_style'      => 'separate',
					'required'         => true,
					'interval'         => '15',
					'required_message' => 'Choose a time.',
					'invalid_message'  => 'Check the time.',
				],
			],
			[
				'type'     => 'email',
				'settings' => [ 'confirmation' => true ],
			],
			[
				'type'     => 'text',
				'settings' => [
					'visibility'       => 'internal',
					'default'          => 'private-validation-default',
					'required_message' => 'private-validation-message',
				],
			],
			[ 'type' => 'content' ],
		],
		[
			[
				'type'     => 'text',
				'settings' => [
					'required'         => true,
					'required_message' => 'Second form needs a value.',
				],
			],
		],
	];

	foreach ( $definitions as $fields ) {
		$form = $ok( API::create_form( [ 'title' => 'Validation metadata QA ' . wp_generate_uuid4() ] ) );
		$fixture['forms'][] = [
			'id'    => $form['id'],
			'title' => $form['title'],
		];
		file_put_contents( $path, wp_json_encode( $fixture ) );

		foreach ( $fields as $field ) {
			$form = $ok( API::add_field( $form['id'], $field, [], $form['version'] ) )['form'];
		}

		$definition = $form['definition'];
		$definition['actions']['items'][2]['enabled'] = false;
		$ok( API::update_form( $form['id'], [ 'definition' => $definition ], $form['version'] ) );
	}

	$ids = array_column( $fixture['forms'], 'id' );
	$content = '[logical_forms id="' . $ids[0] . '"][logical_forms id="' . $ids[1] . '"][logical_forms id="' . $ids[0] . '"]';
	$fixture['page'] = $ok( wp_insert_post( [
		'post_type'    => 'page',
		'post_status'  => 'publish',
		'post_title'   => 'Validation metadata QA fixture',
		'post_content' => $content,
	], true ) );
	$fixture['url'] = get_permalink( $fixture['page'] );
	file_put_contents( $path, wp_json_encode( $fixture ) );
	echo 'Created owned validation forms and repeated-form page.';
	return;
}

$fixture = json_decode( file_get_contents( $path ), true );

foreach ( $fixture['forms'] as $owned ) {
	$form = $ok( API::get_form( $owned['id'] ) );
	$assert( $form['title'] === $owned['title'] && str_starts_with( $form['title'], 'Validation metadata QA ' ), 'Fixture ownership verified' );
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

	wp_delete_post( $fixture['page'], true );
	unlink( $path );
	$before = json_decode( file_get_contents( $directory . 'before.json' ), true );
	$after = $snapshot();
	file_put_contents( $directory . 'preservation.json', wp_json_encode( [
		'unchanged' => $before === $after,
		'counts'    => array_map( 'count', $after )
	], JSON_PRETTY_PRINT ) );
	$assert( $before === $after, 'All existing form, entry, index and action rows are unchanged' );
	echo 'Owned fixtures removed; all owner table hashes unchanged.';
	return;
}

$ids = array_column( $fixture['forms'], 'id' );
$render_ids = [ $ids[0], $ids[1], $ids[0] ];

foreach ( $render_ids as $id ) {
	$html = $ok( Loader::renderer()->render( $id ) );
	$assert( str_contains( $html, 'data-validation=""' ) && ! str_contains( $html, 'data-validation="{' ), 'Public fields have markers, without validation JSON' );
}

Renderer::localize_validation();
$script = wp_scripts()->get_data( 'logical-forms-frontend', 'data' );
preg_match( '/var logicalFormsValidation = (.+);/', $script, $match );
$configuration = json_decode( $match[1], true );
$fields = $configuration['forms'][ $ids[0] ];
$assert( 1 === substr_count( $script, 'var logicalFormsValidation =' ) && 2 === count( $configuration['forms'] ), 'One localization map deduplicates repeated forms' );
$assert( $configuration['defaults'] === Field::validation_defaults(), 'Common translated defaults are localized once' );
$assert( ! str_contains( $script, 'private-validation' ) && ! isset( $fields[9], $fields[10] ), 'Internal metadata and display-only fields are excluded' );
$assert( [
	'type'          => 'text',
	'normalization' => 'text'
] === $fields[1], 'Optional unlimited Text exports only type and normalization' );
$assert( ! isset( $fields[1]['min_message'], $fields[1]['max_message'], $fields[1]['min_length'], $fields[1]['max_length'] ), 'Inactive limits and their zero-valued messages are omitted' );
$assert( '2' === $fields[2]['min_length'] && '4' === $fields[2]['max_length'] && 'Check "value" & retry.' === $fields[2]['invalid_message'], 'Active limits and exact custom messages remain available' );
$assert( ! isset( $fields[3]['min_length'] ) && '2' === $fields[3]['max_length'], 'A maximum-only field does not acquire a minimum' );
$assert( ! isset( $fields[4]['min_length'], $fields[4]['max_length'] ) && ! empty( $fields[4]['input_mask']['tokens'] ), 'A mask exports its active grammar without dormant length limits' );
$assert( '2' === $fields[5]['min_selections'] && '2' === $fields[5]['max_selections'], 'Multiple-choice bounds retain exact count constraints' );
$assert( 'Choose a date.' === $fields[6]['required_message'] && 'Check the time.' === $fields[7]['invalid_message'], 'Temporal validators retain custom message overrides' );
$model = $ok( API::get_form_object( $ids[0] ) );
$field = $ok( $model->get_field( 2 ) );
$raw = $field->get_validation_options();
$assert( isset( $raw['invalid_fallback'], $raw['format'] ) && $raw['required'], 'Configured Field metadata API still returns its complete contract' );
$builder = $field->render( '', [ 'surface' => 'builder_preview' ] );
$assert( str_contains( $builder, 'data-validation="{' ), 'Inert builder preview retains its local editable metadata' );
$ok( Loader::fields()->register( new LogicalFormsValidationMetadataProbe() ) );
$probe = $ok( Loader::fields()->create( 15, [ 'type' => 'validation_metadata_probe' ] ) );
$zero = $ok( Loader::fields()->create( 16, [
	'type'     => 'text',
	'settings' => [ 'max_length' => '0' ]
] ) );
$compactor = new ReflectionMethod( Renderer::class, 'validation_options' );
$compacted = $compactor->invoke( Loader::renderer(), [
	15 => $probe,
	16 => $zero
] );
$assert( $probe->get_validation_options()['acme'] === ( (array) $compacted[15] )['acme'], 'Unknown nested provider metadata survives without false/empty-value filtering' );
$assert( '0' === ( (array) $compacted[16] )['max_length'], 'Explicit zero remains an active bound' );
$cases = [
	[ 2, '', 'logical_forms_required' ],
	[ 2, 'a', 'logical_forms_min_length' ],
	[ 2, '😀😀😀😀', '' ],
	[ 3, '😀😀😀', 'logical_forms_max_length' ],
	[ 4, '001-02', '' ],
	[ 4, '001-0', 'logical_forms_input_mask' ],
	[ 5, [ 'first' ], 'logical_forms_min_selections' ],
	[ 5, [ 'first', 'second' ], '' ],
	[
		6,
		[
			'year'  => '2028',
			'month' => '2',
			'day'   => '29',
		],
		'',
	],
	[
		6,
		[
			'year'  => '2028',
			'month' => '2',
			'day'   => '30',
		],
		'logical_forms_date_invalid',
	],
	[
		7,
		[
			'hour'   => '12',
			'minute' => '15',
		],
		'',
	],
	[
		7,
		[
			'hour'   => '12',
			'minute' => '16',
		],
		'logical_forms_time_limits',
	],
];

foreach ( $cases as $case ) {
	$result = $ok( $model->get_field( $case[0] ) )->process( $case[1] );
	$code = is_wp_error( $result ) ? $result->get_error_code() : '';
	$assert( $code === $case[2], 'PHP validation retains result for field ' . $case[0] . ': ' . $case[2] );
}

$full = [];

foreach ( $ok( $model->get_fields() ) as $id => $field ) {
	if ( ! $field->is_display_only() && 'internal' !== $field->get_visibility() ) {
		$full[ $id ] = $field->get_validation_options();
	}
}

$sizes = [
	'previous_field_metadata_bytes' => strlen( wp_json_encode( $full ) ),
	'compact_field_metadata_bytes'  => strlen( wp_json_encode( $fields ) ),
	'shared_defaults_bytes'         => strlen( wp_json_encode( $configuration['defaults'] ) ),
];
file_put_contents( $directory . 'sizes.json', wp_json_encode( $sizes, JSON_PRETTY_PRINT ) );
file_put_contents( $directory . 'php.json', wp_json_encode( $checks, JSON_PRETTY_PRINT ) );
echo count( $checks ) . ' validation metadata/PHP checks passed.';
