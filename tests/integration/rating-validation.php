<?php
/**
 * Read-only provider metadata and whole-star validation regression in WordPress.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\Fields\Field;
use LogicalForms\Loader;

if ( ! defined( 'WP_CLI' ) || ! defined( 'LFORMS_PATH' ) ) {
	exit;
}

$registry = Loader::fields();
$checks = [];
$assert = static function ( bool $condition, string $message ) use ( &$checks ): void {
	if ( ! $condition ) {
		throw new RuntimeException( $message );
	}

	$checks[] = $message;
};
$ok = static function ( $result ) {
	if ( is_wp_error( $result ) ) {
		throw new RuntimeException( $result->get_error_message() );
	}

	return $result;
};
$directory = LFORMS_PATH . '.cache/rating-validation/';
$rating_html = '';
$rating_options = [];
$types = array_keys( $registry->definitions() );
$numeric_messages = [ 'number_min_message', 'number_max_message', 'number_step_message' ];
$surfaces = [
	'frontend',
	'builder_preview',
];

// Fail on warnings, including warnings caught and wrapped by provider boundaries.
set_error_handler( static function ( $severity, $message, $file, $line ): never {
	throw new ErrorException( $message, 0, $severity, $file, $line );
} );

try {
	foreach ( $registry->definitions() as $type => $definition ) {
		$settings = [];

		foreach ( $definition['settings'] as $key => $option ) {
			if ( 'required_message' === $key || 'invalid_message' === $key ) {
				$settings[ $key ] = 'QA ' . $key;
			}
		}

		$variants = [
			[],
			$settings,
		];

		foreach ( $variants as $overrides ) {
			$field = $ok( $registry->create( 1, [
				'type'     => $type,
				'settings' => $overrides
			] ) );
			$options = $field->get_validation_options();
			$assert( false !== wp_json_encode( $options ), $type . ': metadata encodes without warnings' );

			foreach ( $overrides as $key => $value ) {
				$assert( $value === $options[ $key ], $type . ': custom ' . $key . ' retained' );
			}

			foreach ( $surfaces as $surface ) {
				$html = $field->render( $field->default_value(), [
					'id_prefix' => 'rating-qa',
					'surface'   => $surface,
					'form'      => [ 'id' => 1 ]
				] );
				$assert( ! is_wp_error( $html ), $type . ': ' . $surface . ' rendering failed' );
				$assert( is_string( $html ), $type . ': ' . $surface . ' renders without warnings' );
			}
		}
	}

	for ( $scale = 2; $scale <= 10; ++$scale ) {
		$field = $ok( $registry->create( 1, [
			'type'     => 'rating',
			'settings' => [ 'scale' => (string) $scale ]
		] ) );
		$options = $field->get_validation_options();
		$assert( [] === array_intersect( $numeric_messages, array_keys( $options ) ), 'Rating ' . $scale . ': no Number-only messages' );
		$assert( ! is_wp_error( $field->process( '' ) ), 'Rating ' . $scale . ': optional blank accepted' );

		for ( $value = 1; $value <= $scale; ++$value ) {
			$result = $ok( $field->process( (string) $value ) );
			$assert( (string) $value === $result['value'], 'Rating ' . $scale . ': star ' . $value . ' stays canonical' );
		}

		$invalid_values = [
			'0',
			'-1',
			'1.5',
			(string) ( $scale + 1 ),
			'bad',
		];

		foreach ( $invalid_values as $value ) {
			$assert( is_wp_error( $field->process( $value ) ), 'Rating ' . $scale . ': rejects ' . $value );
		}
	}

	$field = $ok( $registry->create( 1, [
		'type'     => 'rating',
		'settings' => [
			'required'         => true,
			'required_message' => 'Choose a rating.',
			'invalid_message'  => 'Use the available stars.'
		]
	] ) );
	$assert( 'Choose a rating.' === $field->process( '' )->get_error_message(), 'PHP Required override survives without JavaScript' );
	$assert( 'Use the available stars.' === $field->process( '6' )->get_error_message(), 'PHP invalid override survives without JavaScript' );
	$rating_options = $field->get_validation_options();
	$rating_html = $ok( $field->render( '', [ 'id_prefix' => 'rating-qa' ] ) );
	$number = $ok( $registry->create( 2, [
		'type'     => 'number',
		'settings' => [
			'min'  => '2',
			'max'  => '10',
			'step' => '2'
		]
	] ) );
	$assert( 3 === count( array_intersect( $numeric_messages, array_keys( $number->get_validation_options() ) ) ), 'Number retains native bound and step feedback' );
	$slider = $ok( $registry->create( 3, [ 'type' => 'slider' ] ) );
	$assert( 3 === count( array_intersect( $numeric_messages, array_keys( $slider->get_validation_options() ) ) ), 'Slider retains native bound and step feedback' );
} finally {
	restore_error_handler();
}

wp_mkdir_p( $directory );
file_put_contents( $directory . 'fixture.json', wp_json_encode( [
	'html'     => $rating_html,
	'options'  => $rating_options,
	'defaults' => Field::validation_defaults()
] ) );
file_put_contents( $directory . 'php-results-' . PHP_VERSION . '.json', wp_json_encode( [
	'php'    => PHP_VERSION,
	'types'  => $types,
	'checks' => $checks
], JSON_PRETTY_PRINT ) );
echo count( $checks ) . ' checks passed across ' . count( $types ) . " field types; no database writes.\n";
