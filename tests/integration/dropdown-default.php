<?php
/**
 * Verify dropdown defaults with native WordPress and no persistent fixture writes.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\Actions\Registry as ActionRegistry;
use LogicalForms\Conditions;
use LogicalForms\Fields\Registry;
use LogicalForms\Fields\Select;
use LogicalForms\Fields\Text;
use LogicalForms\Form;
use LogicalForms\Forms\Settings;
use LogicalForms\Frontend\Prefill;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit;
}

require_once dirname( __DIR__, 2 ) . '/vendor/autoload.php';

$registry = new Registry();
$checks   = [];
$fixtures = [];
$choices  = [
	[
		'label' => 'First & original',
		'value' => '0',
	],
	[
		'label' => 'Second',
		'value' => 'second',
	],
];
$assert   = static function ( bool $valid, string $message ) use ( &$checks ): void {
	if ( ! $valid ) {
		throw new RuntimeException( $message );
	}

	$checks[] = $message;
};
$ok       = static function ( $value ) {
	if ( is_wp_error( $value ) ) {
		throw new RuntimeException( $value->get_error_message() );
	}

	return $value;
};
$ok( $registry->register( new Select() ) );
$ok( $registry->register( new Text() ) );
$placeholders = [ '', 'Choose a product', '0' ];
$defaults     = [ [], [ 'second' ] ];
$enhancements = [ false, true ];

foreach ( $placeholders as $placeholder ) {
	foreach ( $defaults as $default ) {
		foreach ( $enhancements as $enhanced ) {
			$settings = [
				'choices'              => $choices,
				'placeholder'          => $placeholder,
				'defaults'             => $default,
				'enhanced'             => $enhanced,
				'show_clear_selection' => true,
			];
			$field    = $ok( $registry->create( 1, [
				'type'     => 'select',
				'settings' => $settings,
			] ) );
			$expected = $default[0] ?? ( '' === $placeholder ? '0' : '' );
			$html     = $ok( $field->render( '', [ 'initial' => true ] ) );
			$assert( $expected === $field->default_value(), 'Initial value matches placeholder/default policy' );
			$assert( ( '' !== $placeholder ) === str_contains( $html, '<option value=""' ), 'Only configured placeholders add an empty option' );
			$assert( str_contains( $html, 'value="' . $expected . '" selected' ), 'Native HTML selects the same resolved initial value, including zero' );
			$assert( str_contains( $html, 'First &amp; original' ), 'Choice labels retain native escaping' );
			$assert( 'second' === $ok( $field->process( 'second' ) )['value'], 'Real selected values pass unchanged' );
			$assert( '' === $ok( $field->process( '' ) )['value'], 'An optional empty submission does not acquire a default' );
			$assert( is_wp_error( $field->process( 'unknown' ) ), 'An unavailable submitted value remains invalid' );
			$key = ( '' === $placeholder ? 'none' : $placeholder ) . '-' . ( $default ? 'explicit' : 'first' ) . '-' . ( $enhanced ? 'enhanced' : 'native' );
			$fixtures[ $key ] = [
				'html'         => $html,
				'builder_html' => $ok( $field->render( '', [
					'initial' => true,
					'surface' => 'builder_preview',
				] ) ),
				'expected'     => $expected,
				'settings'     => $field->get_settings(),
			];
		}
	}
}

$required = $ok( $registry->create( 1, [
	'type'     => 'select',
	'settings' => [
		'choices'     => $choices,
		'placeholder' => '',
		'required'    => true,
	],
] ) );
$assert( is_wp_error( $required->process( '' ) ), 'Required validation never fills missing submitted values' );
$assert( '0' === $ok( $required->process( '0' ) )['value'], 'Required validation accepts the real first choice' );
$recovered = $ok( $required->render( 'second', [ 'initial' => false ] ) );
$assert( str_contains( $recovered, 'value="second" selected' ), 'Error redisplay preserves a submitted later choice' );
$recovered = $ok( $required->render( '', [ 'initial' => false ] ) );
$assert( ! str_contains( $recovered, ' selected' ), 'Error redisplay does not inject a configured initial selection' );

$logic = [
	'enabled'  => true,
	'action'   => 'show',
	'relation' => 'all',
	'rules'    => [
		[
			'field'    => 1,
			'input'    => '',
			'operator' => 'is',
			'value'    => '0',
		],
	],
];
$model = new Form( [
	'id'         => 987654,
	'version'    => 1,
	'title'      => 'Dropdown snapshot',
	'definition' => [
		'fields'   => [
			1 => $required->to_array(),
			2 => [
				'type'              => 'text',
				'conditional_logic' => $logic,
			],
			3 => [
				'type'              => 'select',
				'conditional_logic' => $logic,
				'settings'          => [
					'choices'     => $choices,
					'placeholder' => '',
					'enhanced'    => true,
				],
			],
		],
		'layout'   => [
			'rows'   => [],
			'groups' => [],
		],
		'settings' => Settings::defaults(),
	],
], $registry, new ActionRegistry() );
$values = $ok( Prefill::resolve( $model ) );
$fields = $ok( $model->get_fields() );
$state  = $ok( Conditions::resolve( $fields, $values, $model->to_public_array() ) );
$assert( '0' === $values[1], 'Initial prefill supplies the automatic first choice to server consumers' );
$assert( true === $state['visibility'][2], 'Server conditional logic sees the automatic first choice' );
$fixtures['conditions'] = Conditions::manifest( $fields );
$fixtures['condition_html'] = '';

foreach ( $fields as $id => $field ) {
	$fixtures['condition_html'] .= $ok( $field->render( $values[ $id ], [ 'initial_value_resolved' => true ] ) );
}

$taxonomy_settings = [
	'choice_source'   => 'taxonomy',
	'choice_taxonomy' => 'category',
	'placeholder'     => '',
];
$taxonomy = $ok( $registry->create( 1, [
	'type'     => 'select',
	'settings' => $taxonomy_settings,
] ) );
$terms = $taxonomy->get_choices();
$assert( ( $terms[0]['value'] ?? '' ) === $taxonomy->default_value(), 'Taxonomy dropdowns use the first currently available term' );
$taxonomy_settings['choice_excluded_terms'] = array_column( $terms, 'value' );
$taxonomy = $ok( $registry->create( 1, [
	'type'     => 'select',
	'settings' => $taxonomy_settings,
] ) );
$assert( [] === $taxonomy->get_choices() && '' === $taxonomy->default_value(), 'No available terms leaves an empty dropdown without inventing a choice' );
$assert( ! str_contains( $ok( $taxonomy->render( '', [ 'initial' => true ] ) ), '<option' ), 'An empty taxonomy does not create a blank placeholder' );

$directory = getenv( 'LFORMS_DROPDOWN_FIXTURE_ROOT' );

if ( ! $directory && defined( 'LFORMS_JS_FIXTURE_ROOT' ) ) {
	$directory = LFORMS_JS_FIXTURE_ROOT . '/.cache/dropdown-default';
	wp_mkdir_p( $directory );
}

if ( $directory && is_dir( $directory ) ) {
	file_put_contents( $directory . '/dropdown.json', wp_json_encode( $fixtures, JSON_PRETTY_PRINT ) );
}

echo count( $checks ) . " native dropdown checks passed.\n";
