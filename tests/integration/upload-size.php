<?php
/**
 * Verify native upload limits and display without changing saved forms or settings.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\Admin\Dashboard\UI\Controls;
use LogicalForms\Admin\Forms\Builder\FormBuilder;
use LogicalForms\Fields\FileUpload;
use LogicalForms\Fields\Registry;
use LogicalForms\Forms\Definition;
use LogicalForms\Forms\Templates;
use LogicalForms\Loader;
use LogicalForms\Messages;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit;
}

global $wp_locale;

$checks   = 0;
$fixtures = [];
$assert   = static function ( bool $valid, string $message ) use ( &$checks ): void {
	if ( ! $valid ) {
		throw new RuntimeException( $message );
	}

	++$checks;
};
$cases = [
	'wordpress-cap' => [
		'cap'        => 1500 * KB_IN_BYTES,
		'configured' => '5',
	],
	'field-cap'     => [
		'cap'        => 10 * MB_IN_BYTES,
		'configured' => '1.25',
	],
	'equal-limits'  => [
		'cap'        => 2 * MB_IN_BYTES,
		'configured' => '2',
	],
	'small-file'    => [
		'cap'        => 10 * MB_IN_BYTES,
		'configured' => '0.01',
	],
	'zero-cap'      => [
		'cap'        => 0,
		'configured' => '5',
	],
];
$original_format = $wp_locale->number_format;
$formats         = [
	'english' => [
		'decimal_point' => '.',
		'thousands_sep' => ',',
	],
	'comma'   => [
		'decimal_point' => ',',
		'thousands_sep' => '.',
	],
];

foreach ( $formats as $format_name => $format ) {
	$wp_locale->number_format = $format;

	foreach ( $cases as $key => $case ) {
		$cap    = static function () use ( $case ): int {
			return $case['cap'];
		};
		$labels = static function ( $value ): array {
			return [ 'upload_limits' => 'Maximum {size}.' ];
		};
		$units  = static function ( string $translation, string $text, string $context, string $domain ) use ( $format_name ): string {
			if ( 'comma' !== $format_name || 'unit symbol' !== $context || 'default' !== $domain ) {
				return $translation;
			}

			$symbols = [
				'B'  => 'o',
				'KB' => 'Kio',
				'MB' => 'Mio',
				'GB' => 'Gio',
			];

			return $symbols[ $text ] ?? $translation;
		};
		add_filter( 'upload_size_limit', $cap );
		add_filter( 'pre_option_' . Messages::OPTION, $labels );
		add_filter( 'gettext_with_context', $units, 10, 4 );

		try {
			// Register under each request's cap/locale, as native startup does.
			$registry = new Registry();
			$registry->register( new FileUpload() );
			$field = $registry->create( 1, [
				'type'     => 'file_upload',
				'settings' => [ 'max_size' => $case['configured'] ],
			] );
			$assert( ! is_wp_error( $field ), 'Native field settings remain valid' );
			$expected = min( (int) ( (float) $case['configured'] * MB_IN_BYTES ), $case['cap'] );
			$html     = $field->render( [] );
			$label    = size_format( $expected, 2 );
			$assert( $expected === $field->byte_limit(), 'The exact byte limit still uses the lower field/WordPress cap' );
			$assert( str_contains( $html, ' · ' . $label . '</div>' ), 'Effective limit uses precise native WordPress formatting' );
			$assert( str_contains( $html, 'data-max-bytes="' . $expected . '"' ), 'Browser enforcement retains the exact byte boundary' );
			$assert( 'Maximum ' . $label . '.' === $field->upload_message( 'upload_limits', '' ), 'Message tokens use the same precise limit' );
			$schema = $field->get_settings_fields();
			$assert( str_contains( $schema['max_size']['description'], size_format( $case['cap'], 2 ) ), 'Builder help explains the current WordPress cap' );
			$assert( $case['configured'] === $field->get_setting( 'max_size' ), 'Display never rewrites the configured setting' );
			$owner_html = $field->render_input( [], [
				'id'   => 'upload-size-owner',
				'name' => 'upload',
			], [ 'owner_entry_edit' => true ] );
			$assert( str_contains( $owner_html, ' · ' . $label . '</div>' ), 'Owner editing displays the same effective limit' );
			$ui = new Controls( [
				'prefix'   => 'logical-forms',
				'instance' => 'upload-size-test',
			] );
			ob_start();
			$field->render_builder_settings( $ui );
			$builder_settings = ob_get_clean();
			$assert( str_contains( $builder_settings, esc_html( $schema['max_size']['description'] ) ), 'WordPress cap help is visible in native builder settings' );
			$fixtures[ $format_name . '-' . $key ] = [
				'html'         => $html,
				'owner_html'   => $owner_html,
				'builder_html' => $field->render( [], [ 'surface' => 'builder_preview' ] ),
				'settings'     => $field->get_settings(),
				'cap'          => $case['cap'],
				'expected'     => $expected,
				'label'        => $label,
				'lower_label'  => size_format( min( 262144, $case['cap'] ), 2 ),
			];

			if ( 'wordpress-cap' === $key ) {
				$definition = ( new Definition( $registry, Loader::action_types() ) )->prepare( Templates::definition( [ 1 => $field->to_array() ] ) );
				$assert( ! is_wp_error( $definition ), 'The real builder accepts an in-memory upload definition' );
				$form = [
					'id'         => 987654,
					'title'      => 'Upload limit display QA',
					'status'     => 'draft',
					'version'    => 1,
					'definition' => $definition,
				];
				wp_register_script( 'logical-forms-form-builder', '', [], false, true );
				wp_scripts()->add_data( 'logical-forms-form-builder', 'before', [] );
				$builder = new FormBuilder( $registry, Loader::forms() );
				ob_start();
				$builder->render( [ 'data' => [ 'form' => $form ] ] );
				$fixtures[ $format_name . '-' . $key ]['editor_html']   = ob_get_clean();
				$fixtures[ $format_name . '-' . $key ]['editor_config'] = implode( "\n", wp_scripts()->get_data( 'logical-forms-form-builder', 'before' ) );
			}
		} finally {
			remove_filter( 'upload_size_limit', $cap );
			remove_filter( 'pre_option_' . Messages::OPTION, $labels );
			remove_filter( 'gettext_with_context', $units, 10 );
		}
	}
}

$wp_locale->number_format = $original_format;
$directory               = getenv( 'LFORMS_UPLOAD_SIZE_FIXTURE_ROOT' );

if ( ! $directory && defined( 'LFORMS_JS_FIXTURE_ROOT' ) ) {
	$directory = LFORMS_JS_FIXTURE_ROOT . '/.cache/upload-size';
	wp_mkdir_p( $directory );
}

if ( $directory && is_dir( $directory ) ) {
	file_put_contents( $directory . '/upload-size.json', wp_json_encode( $fixtures, JSON_PRETTY_PRINT ) );
}

echo $checks . " native upload-size checks passed.\n";
