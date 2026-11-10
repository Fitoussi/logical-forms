<?php
/**
 * Initial population contracts, provider shapes and hooks without database writes.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\Form;
use LogicalForms\Fields\Field;
use LogicalForms\Frontend\Prefill;
use LogicalForms\Loader;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit;
}

/**
 * Prove that a custom type must opt into the inherited population contract.
 */
class LogicalFormsPrefillCustom extends \LogicalForms\Fields\Text {

	/**
	 * Test-only type key.
	 *
	 * @var string
	 */
	protected string $type = 'prefill_custom';

}

/**
 * Extend only the capability, retaining shared settings and native normalization.
 */
class LogicalFormsPrefillEnabled extends LogicalFormsPrefillCustom {

	/**
	 * Test-only type key.
	 *
	 * @var string
	 */
	protected string $type = 'prefill_enabled';

	/**
	 * Enable initial population through the base field lifecycle.
	 *
	 * @return bool Always true for this test provider.
	 */
	public function supports_prefill(): bool {
		return true;
	}

}

$checks = [];
$assert = static function ( bool $valid, string $message ) use ( &$checks ): void {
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
$create = static function ( string $type, array $settings = [] ) use ( $ok ): Field {
	return $ok( Loader::fields()->create( 1, [
		'type'     => $type,
		'settings' => $settings,
	] ) );
};
$model = static function ( array $settings = [], string $type = 'text' ): Form {
	return new Form( [
		'id'         => 987654,
		'version'    => 1,
		'title'      => 'Prefill snapshot',
		'definition' => [
			'fields'   => [
				1 => [
					'type'     => $type,
					'settings' => $settings,
				],
			],
			'layout'   => [
				'rows'   => [],
				'groups' => [],
			],
			'settings' => \LogicalForms\Forms\Settings::defaults(),
		],
	], Loader::fields(), new \LogicalForms\Actions\Registry() );
};
$binding = [
	'prefill_source'    => 'parameter',
	'prefill_parameter' => 'lf_test',
	'default'           => 'fallback',
];
$original_get = $_GET;
$original_user = $GLOBALS['current_user'];

try {
	$_GET['lf_test'] = wp_slash( 'URL value' );
	$assert( 'URL value' === $ok( Prefill::resolve( $model( $binding ) ) )[1], 'URL values populate only an explicit named binding' );
	$assert( 'Embed value' === $ok( Prefill::resolve( $model( $binding ), [ 'lf_test' => 'Embed value' ] ) )[1], 'Embed values override URL values' );
	$assert( '0' === $ok( Prefill::resolve( $model( $binding ), [ 'lf_test' => '0' ] ) )[1], 'Zero is present, not a missing value' );
	$assert( '' === $ok( Prefill::resolve( $model( $binding ), [ 'lf_test' => '' ] ) )[1], 'Explicit blank suppresses URL and fallback' );
	$assert( 'fallback' === $ok( Prefill::resolve( $model( $binding ), [ 'lf_test' => null ] ) )[1], 'Explicit null means no replacement, without falling through to URL' );
	$assert( 'fallback' === $ok( Prefill::resolve( $model( $binding ), [ 'lf_test' => [ 'bad' ] ] ) )[1], 'Malformed embed uses the default, not the lower priority URL' );
	$_GET['lf_test'] = wp_slash( "O'Reilly & + %20" );
	$assert( "O'Reilly & + %20" === $ok( Prefill::resolve( $model( $binding, 'email' ) ) )[1], 'URL transport is unslashed once and not decoded a second time' );
	$assert( "C:\\literal" === $ok( Prefill::resolve( $model( $binding ), [ 'lf_test' => "C:\\literal" ] ) )[1], 'Typed PHP values are not unslashed' );
	$disabled = array_replace( $binding, [ 'prefill_source' => 'none' ] );
	$assert( 'fallback' === $ok( Prefill::resolve( $model( $disabled ) ) )[1], 'Disabled binding retains static defaults' );
	$internal = array_replace( $binding, [ 'visibility' => 'internal' ] );
	$assert( 'fallback' === $ok( Prefill::resolve( $model( $internal ) ) )[1], 'Internal fields never consume public population sources' );

	$invalid_settings = [
		[ 'prefill_source' => 'unknown' ],
		[ 'prefill_source' => 'parameter' ],
		[
			'prefill_source'    => 'parameter',
			'prefill_parameter' => 'bad.name',
		],
		[
			'prefill_source'        => 'current_user',
			'prefill_user_property' => 'user_pass',
		],
	];

	foreach ( $invalid_settings as $settings ) {
		$assert( is_wp_error( Loader::fields()->create( 1, [
			'type'     => 'text',
			'settings' => $settings,
		] ) ), 'Invalid source, active binding and arbitrary user property are rejected' );
	}

	$scalar_types = [ 'text', 'paragraph', 'email', 'phone', 'url', 'hidden', 'number', 'slider', 'rating', 'date', 'time', 'rich_text' ];

	foreach ( $scalar_types as $type ) {
		$field = $create( $type );
		$assert( $field->supports_prefill() && isset( $field->get_settings_fields()['prefill_source'] ), $type . ' declares ordinary population settings' );
	}

	$excluded = [ 'content', 'section', 'page_break', 'consent', 'file_upload' ];

	foreach ( $excluded as $type ) {
		$field = $create( $type );
		$assert( ! $field->supports_prefill() && ! isset( $field->get_settings_fields()['prefill_source'] ), $type . ' does not offer population' );
	}

	$assert( 'Test' === $create( 'text' )->normalize_prefill_value( '<b>Test</b>' ), 'Text uses provider sanitation' );
	$assert( 'not-an-email' === $create( 'email' )->normalize_prefill_value( ' not-an-email ' ), 'Initial email normalization does not run submit-time syntax validation' );
	$assert( '0' === $create( 'number' )->normalize_prefill_value( '0.00' ), 'Number uses canonical exact decimals' );
	$assert( is_wp_error( $create( 'number' )->normalize_prefill_value( '4x' ) ), 'Malformed numeric values are not repaired' );
	$assert( '2028-02-29' === $create( 'date', [ 'format' => 'm/d/Y' ] )->normalize_prefill_value( '2028-02-29' ), 'Date prefill is canonical despite display format' );
	$assert( '13:30' === $create( 'time', [ 'format' => 'g:i A' ] )->normalize_prefill_value( '13:30' ), 'Time prefill is canonical despite 12-hour display' );
	$assert( is_wp_error( $create( 'date' )->normalize_prefill_value( '2027-02-29' ) ) && is_wp_error( $create( 'time' )->normalize_prefill_value( '25:00' ) ), 'Impossible temporal values fall back' );
	$assert( is_wp_error( $create( 'date' )->normalize_prefill_value( '10/30/2026' ) ), 'Locale-specific prefill strings are not guessed' );
	$assert( is_wp_error( $create( 'slider' )->normalize_prefill_value( '1000' ) ) && is_wp_error( $create( 'rating' )->normalize_prefill_value( '6' ) ), 'Native slider/radio values cannot silently clamp or disappear' );
	$assert( '200' === $create( 'number', [ 'max' => '100' ] )->normalize_prefill_value( '200' ), 'Ordinary numeric bounds remain Next/Submit validation' );
	$assert( ! str_contains( $create( 'rich_text' )->normalize_prefill_value( '<p>Hello</p><script>alert(1)</script>' ), '<script' ), 'Rich Text population follows its HTML policy' );
	$assert( is_wp_error( $create( 'text', [ 'required' => true ] )->process( '' ) ) && '' === $create( 'text', [ 'required' => true ] )->normalize_prefill_value( '' ), 'Initial normalization does not invoke Required' );

	$choice_types = [ 'select', 'radio', 'checkboxes', 'multiselect', 'image_choices' ];

	foreach ( $choice_types as $type ) {
		$field = $create( $type );
		$assert( $field->supports_prefill(), $type . ' supports initial selection' );
		$result = $field->normalize_prefill_value( 'second' );
		$expected = 'select' === $type || 'radio' === $type ? 'second' : [ 'second' ];
		$assert( $result === $expected, $type . ' uses exact saved values and its native shape' );
		$assert( is_wp_error( $field->normalize_prefill_value( 'Second choice' ) ), $type . ' does not guess a mutable label' );
	}

	$assert( [] === $create( 'checkboxes' )->normalize_prefill_value( [] ), 'Empty choice list clears all configured defaults' );
	$assert( is_wp_error( $create( 'checkboxes' )->normalize_prefill_value( [ 'first', 'unknown' ] ) ), 'Mixed known/unknown choices reject the whole candidate' );
	$assert( is_wp_error( $create( 'image_choices' )->normalize_prefill_value( [ 'first', 'second' ] ) ), 'Single Image Choices retains one native selection' );
	$assert( [ 'first', 'second' ] === $create( 'image_choices', [ 'selection_mode' => 'multiple' ] )->normalize_prefill_value( [ 'second', 'first' ] ), 'Multiple Image Choices retains canonical selection order' );

	$inputs = \LogicalForms\Fields\Name::input_defaults();
	$inputs[0]['default'] = 'Static first';
	$inputs[1]['enabled'] = true;
	$inputs[1]['default'] = 'Static middle';
	$inputs[2]['default'] = 'Static last';
	$name = $create( 'name', [ 'inputs' => $inputs ] );
	$assert( [
		'first'  => 'Ada',
		'middle' => 'Static middle',
		'last'   => 'Static last'
	] === $name->normalize_prefill_value( [ 'first' => 'Ada' ] ), 'Partial Name population merges only initial missing parts over defaults' );
	$assert( '' === $name->normalize_prefill_value( [ 'last' => '' ] )['last'], 'Explicit blank Name part stays blank' );
	$assert( $name->empty_value() === $name->normalize_prefill_value( [] ), 'Explicit empty Name map clears every part' );
	$assert( is_wp_error( $name->normalize_prefill_value( [ 'unrecognized' => 'x' ] ) ), 'Unknown compound keys reject the candidate' );
	$assert( is_wp_error( $create( 'name' )->normalize_prefill_value( [ 'middle' => 'disabled' ] ) ), 'Disabled compound inputs cannot receive content' );
	$assert( 'us' === $create( 'address' )->normalize_prefill_value( [
		'city'    => 'Honolulu',
		'country' => 'US'
	] )['country'], 'Address uses its existing country-code normalization' );
	$assert( is_wp_error( $create( 'address', [ 'allowed_countries' => [ 'us' ] ] )->normalize_prefill_value( [ 'country' => 'gb' ] ) ), 'Address population respects allowed countries' );

	$user = new WP_User();
	$user->ID = 999999;
	$user->data = (object) [
		'ID'           => 999999,
		'user_email'   => 'ada@example.test',
		'first_name'   => 'Ada',
		'last_name'    => 'Lovelace',
		'display_name' => 'Ada Lovelace',
		'user_login'   => 'ada',
		'user_url'     => '',
	];
	$GLOBALS['current_user'] = $user;
	$user_settings = [ 'prefill_source' => 'current_user' ];
	$assert( 'ada@example.test' === $ok( Prefill::resolve( $model( $user_settings, 'email' ) ) )[1], 'Current user reads only the visitor profile' );
	$assert( '999999' === $ok( Prefill::resolve( $model( $user_settings + [ 'prefill_user_property' => 'ID' ] ) ) )[1], 'Current user ID is a native scalar value, not an authorization binding' );
	$assert( '' === $ok( Prefill::resolve( $model( $user_settings + [
		'prefill_user_property' => 'user_url',
		'default'               => 'fallback'
	] ) ) )[1], 'A present blank user property clears the fallback' );
	$populated = $ok( Prefill::resolve( $model( $user_settings + [ 'inputs' => $inputs ], 'name' ) ) )[1];
	$assert( 'Ada' === $populated['first'] && 'Lovelace' === $populated['last'] && 'Static middle' === $populated['middle'], 'Current user Name mapping preserves the middle fallback' );
	$GLOBALS['current_user'] = new WP_User();
	$assert( 'fallback' === $ok( Prefill::resolve( $model( $user_settings + [ 'default' => 'fallback' ] ) ) )[1], 'Logged-out current-user population keeps its fallback' );

	$ok( Loader::fields()->register( new LogicalFormsPrefillCustom() ) );
	$ok( Loader::fields()->register( new LogicalFormsPrefillEnabled() ) );
	$assert( ! $create( 'prefill_custom' )->supports_prefill(), 'Existing custom types do not silently acquire population support' );
	$assert( 'Custom value' === $ok( Prefill::resolve( $model( $binding, 'prefill_enabled' ), [ 'lf_test' => 'Custom value' ] ) )[1], 'Custom providers opt in through Field with no registry refactor' );

	$events = [];
	$filter = static function ( $value, $field, $form, $context ) use ( &$events ) {
		$events[] = current_filter();
		return $value . ' filtered';
	};
	$diagnostic = static function ( $field, $form, $code, $context ) use ( &$events ): void {
		$events[] = $code;
	};
	$hooks = [ 'logical_forms_prefill_value', 'logical_forms_prefill_value_987654', 'logical_forms_prefill_value_987654_1' ];

	foreach ( $hooks as $hook ) {
		add_filter( $hook, $filter, 10, 4 );
	}

	try {
		$assert( 'base filtered filtered filtered' === $ok( Prefill::resolve( $model( $binding ), [ 'lf_test' => 'base' ], true ) )[1], 'Generic, form and field hooks execute in order before normalization' );
		$assert( $events === $hooks, 'Each initial-value hook runs exactly once per field' );
	} finally {
		foreach ( $hooks as $hook ) {
			remove_filter( $hook, $filter, 10 );
		}
	}

	add_action( 'logical_forms_prefill_invalid', $diagnostic, 10, 4 );

	try {
		$ok( Prefill::resolve( $model( $binding ), [ 'lf_test' => [ 'invalid' ] ] ) );
		$assert( 'logical_forms_prefill_shape' === end( $events ), 'Invalid candidates emit only a diagnostic code and retain fallback' );
	} finally {
		remove_action( 'logical_forms_prefill_invalid', $diagnostic, 10 );
	}

	$field = $create( 'text', $binding );
	$html = $ok( $field->render( 'resolved', [
		'initial'                => true,
		'initial_value_resolved' => true
	] ) );
	$assert( str_contains( $html, 'value="resolved"' ), 'Field render honors an explicitly resolved initial value' );
	$assert( str_contains( $ok( $field->render( 'ignored', [ 'initial' => true ] ) ), 'value="fallback"' ), 'Direct legacy initial rendering still uses static defaults' );
	$assert( str_contains( $ok( $field->render( '' ) ), 'value=""' ), 'Recovered blank is not replaced by defaults' );
	ob_start();
	$field->render_builder_settings( new \LogicalForms\Admin\Dashboard\UI\Controls( [
		'prefix'   => LFORMS_SLUG,
		'instance' => 'prefill-test',
	] ) );
	$html = ob_get_clean();
	$assert( str_contains( $html, 'data-prefill-setting="prefill_parameter"' ) && str_contains( $html, 'data-setting-group="advanced"' ), 'Fixed population controls are PHP SettingsUI output in Advanced' );
} finally {
	$_GET = $original_get;
	$GLOBALS['current_user'] = $original_user;
}

wp_mkdir_p( LFORMS_PATH . 'artifacts/prefill' );
file_put_contents( LFORMS_PATH . 'artifacts/prefill/php.json', wp_json_encode( $checks, JSON_PRETTY_PRINT ) );
echo count( $checks ) . " prefill PHP checks passed.\n";
