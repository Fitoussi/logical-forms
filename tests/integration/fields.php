<?php
/**
 * Real WordPress Field API checks with a test-owned option removed in finally.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\Fields\Email;
use LogicalForms\Tests\SettingDeclarations;
use LogicalForms\Tests\FieldOperations;
use LogicalForms\Fields\Registry;
use LogicalForms\Fields\Text;
use LogicalForms\Admin\Builder\FieldDemoStore;
use LogicalForms\Tests\BuilderControls;
use LogicalForms\Admin\Settings\UI\Controls;

if ( ! defined( 'ABSPATH' ) || ! defined( 'WP_CLI' ) || ! WP_CLI || 'gmwdev.local' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	exit;
}

require_once WP_PLUGIN_DIR . '/logical-forms/tests/support/Fields.php';

/**
 * Deliberately broken extensions exercise controlled public failures.
 */
final class LogicalFormsFieldFixture extends Text {

	/**
	 * One failure mode per instance.
	 *
	 * @var string
	 */
	public string $mode = '';

	/**
	 * Bind the mode carried by this test type.
	 *
	 * @param int|string $id Field key.
	 * @param array      $field Candidate settings.
	 */
	public function __construct( int|string $id = 0, array $field = [] ) {
		parent::__construct( $id, $field );
		$this->mode = isset( $field['type'] ) ? substr( $field['type'], strlen( 'fixture_' ) ) : '';
	}


	/**
	 * Give each fixture an independent type and optionally unsupported control.
	 *
	 * @return array Field declaration.
	 */
	public function definition(): array {
		$definition         = parent::definition();
		$definition['type'] = 'fixture_' . $this->mode;

		if ( 'control' === $this->mode ) {
			$definition['settings']['extra'] = SettingDeclarations::make( 'text', [
				[
					'label' => 'Extra',
					'type'  => 'custom_editor',
				],
			] );
		}

		if ( 'schema' === $this->mode ) {
			$definition['settings']['extra'] = SettingDeclarations::make( 'text', [
				[
					'label'   => 'Extra',
					'default' => false,
				],
			] );
		}

		return $definition;
	}

	/**
	 * Optionally return an invalid normalized shape or throw.
	 *
	 * @param mixed $raw Candidate value.
	 * @param array $field Instance configuration.
	 *
	 * @return mixed Test outcome.
	 */
	public function normalize_value( $raw ) {
		if ( 'throw' === $this->mode ) {
			throw new RuntimeException( 'Private implementation details.' );
		}

		return 'shape' === $this->mode ? [] : parent::normalize_value( $raw );
	}

	/**
	 * Optionally return an invalid validation outcome.
	 *
	 * @param mixed $value Normalized value.
	 * @param array $field Instance configuration.
	 * @param array $form Form context.
	 *
	 * @return mixed Test outcome.
	 */
	public function validate( $value, array $form ) {
		return 'result' === $this->mode ? false : true;
	}

	/**
	 * Optionally return duplicate descriptors.
	 *
	 * @param mixed $value Normalized value.
	 * @param array $field Instance configuration.
	 *
	 * @return array Test descriptors.
	 */
	public function get_query_values( $value ) {
		$rows = parent::get_query_values( $value );
		return 'mapping' === $this->mode ? array_merge( $rows, $rows ) : $rows;
	}
}

$checks          = [];
$assert          = static function ( $condition, string $label ) use ( &$checks ): void {
	if ( ! $condition ) {
		throw new RuntimeException( $label );
	}

	$checks[] = $label;
};
$error           = static function ( $result, string $code ): bool {
	return is_wp_error( $result ) && $code === $result->get_error_code();
};
$option          = 'lforms_fields_fixture_' . wp_generate_password( 12, false );
$user            = get_current_user_id();
$roles_before    = hash( 'sha256', serialize( get_option( $GLOBALS['wpdb']->prefix . 'user_roles' ) ) );
$profiles_before = hash( 'sha256', serialize( get_option( 'lprofiles_settings' ) ) );
$tables_before   = $GLOBALS['wpdb']->get_col( 'SHOW TABLES' );
$registry        = new Registry();

try {
	$assert( true === $registry->register( new Text() ), 'Text registers' );
	$assert( true === $registry->register( new Email() ), 'Email registers' );
	do_action( 'logical_forms_register_fields', $registry );
	$assert( null !== $registry->get( 'acme_reference' ), 'External registration hook supplies Reference' );
	$assert( ! ( new ReflectionClass( Email::class ) )->isFinal(), 'Email remains extendable' );
	$assert( is_wp_error( $registry->register( new Text() ) ) && 1 === count( $registry->errors() ), 'Duplicate registration is rejected and recorded' );
	$copy = $registry->definitions();
	$copy['email']['settings']['label']['default'] = 'Changed copy';
	$assert( 'Email' === $registry->definitions()['email']['settings']['label']['default'], 'Catalog reads cannot mutate registered declarations' );
	$processor = new FieldOperations( $registry );
	$renderer  = new BuilderControls();
	$store     = new FieldDemoStore( $registry, $option );
	$email     = $processor->prepare(
		[
			'type' => 'email',
		]
	);
	$assert( false === $email['settings']['required'] && 'Email' === $email['settings']['label'] && \LogicalForms\Conditions::defaults() === $email['conditional_logic'], 'Preparation resolves native defaults' );
	$assert(
		$error(
			$processor->prepare(
				[
					'type' => 'absent',
				]
			),
			'logical_forms_missing_provider'
		),
		'Missing provider fails explicitly'
	);
	$assert(
		is_wp_error(
			$processor->prepare(
				[
					'type'     => 'email',
					'settings' => [
						'unknown' => 'x',
					],
				]
			)
		),
		'Unknown options are rejected'
	);
	$assert(
		is_wp_error(
			$processor->prepare(
				[
					'type'     => 'email',
					'settings' => [
						'required' => '1',
					],
				]
			)
		),
		'Core settings require native booleans'
	);
	$assert(
		! is_wp_error(
			$processor->prepare(
				[
					'type'     => 'email',
					'settings' => [
						'label' => '   ',
					],
				]
			)
		),
		'Empty field labels remain permitted by the current optional-label contract'
	);
	$assert(
		is_wp_error(
			$processor->prepare(
				[
					'type'         => 'email',
					'visible_when' => null,
				]
			)
		),
		'Unsupported conditional shape is rejected'
	);
	$assert(
		is_wp_error(
			$processor->prepare(
				[
					'type'     => 'email',
					'settings' => [
						'label' => str_repeat( 'Ω', 256 ),
					],
				]
			)
		),
		'Setting length limits count Unicode characters'
	);
	$schema = $registry->definitions()['email']['settings'];
	$assert(
		true === $renderer->submitted(
			[
				'required' => '1',
			],
			$schema
		)['required'],
		'Admin checkbox transport converts one to true'
	);
	$assert( false === $renderer->submitted( [], $schema )['required'], 'Missing admin checkbox converts to false' );
	$assert(
		is_wp_error(
			$renderer->submitted(
				[
					'required' => 'yes',
				],
				$schema
			)
		),
		'Invalid checkbox transport is rejected'
	);
	$assert(
		is_wp_error(
			$renderer->submitted(
				[
					'required' => [],
				],
				$schema
			)
		),
		'Array checkbox transport is rejected'
	);
	$assert(
		is_wp_error(
			$renderer->submitted(
				[
					'other' => 'x',
				],
				$schema
			)
		),
		'Transport rejects unknown option keys'
	);
	$assert( 'person@example.test' === $processor->process( $email, ' person@example.test ' )['value'], 'Email trims before validating' );
	$assert( $error( $processor->process( $email, 'bad-address' ), 'logical_forms_email_invalid' ), 'Invalid email syntax fails server validation' );
	$assert( '' === $processor->process( $email, '' )['value'], 'Empty optional Email is accepted' );
	$email['settings']['required'] = true;
	$assert( $error( $processor->process( $email, '' ), 'logical_forms_required' ), 'Required check runs before Email validation' );

	$bads = [
		[],
		null,
		12,
		true,
	];

	foreach ( $bads as $bad ) {
		$assert( $error( $processor->process( $email, $bad ), 'logical_forms_email_shape' ), 'Email rejects incompatible shape ' . gettype( $bad ) );
	}

	$text = $processor->prepare(
		[
			'type'     => 'text',
			'settings' => [
				'required' => true,
			],
		]
	);
	$assert( '0' === $processor->process( $text, '0' )['value'], 'Text zero is nonempty' );
	$assert( 'Hello Ω' === $processor->process( $text, '<b>Hello Ω</b>' )['value'], 'Text uses WordPress normalization' );
	$case    = $store->load( 'reference' );
	$invoice = $store->load( 'invoice' );
	$assert( false === get_option( $option ), 'Reading seeded fields does not create storage' );
	$assert( 'CASE-42' === $processor->process( $case['field'], 'CASE-42' )['value'], 'Reference accepts its configured prefix' );
	$assert( is_wp_error( $processor->process( $case['field'], 'INV-42' ) ), 'Reference rejects another instance prefix' );
	$assert( 'INV-42' === $processor->process( $invoice['field'], 'INV-42' )['value'], 'Same provider respects independent invoice settings' );
	$assert(
		is_wp_error(
			$processor->prepare(
				[
					'type'     => 'acme_reference',
					'settings' => [
						'prefix' => '',
					],
				]
			)
		),
		'Custom option rules run without admin UI'
	);
	$assert( 1 === count( $processor->process( $case['field'], 'CASE-42' )['query_values'] ), 'Value mapping returns pure query descriptors' );
	$assert( '&lt;b&gt;old&lt;/b&gt;' === $registry->format( '<b>old</b>', [ 'type' => 'email' ], 'html' ), 'Historical HTML formatting escapes stored content' );

	$modes = [
		'schema',
		'control',
		'shape',
		'throw',
		'result',
		'mapping',
	];

	foreach ( $modes as $mode ) {
		$fixture       = new LogicalFormsFieldFixture();
		$fixture->mode = $mode;
		$registered    = $registry->register( $fixture );

		if ( 'schema' === $mode ) {
			$assert( is_wp_error( $registered ), 'Invalid option defaults block registration' );
		} elseif ( 'control' === $mode ) {
			$definition = $registry->definitions()['fixture_control'];
			$assert( true === $registered && ! $renderer->supports( $definition['settings'] ), 'Custom control metadata does not require a core UI dependency' );
			$assert( is_wp_error( $renderer->submitted( [], $definition['settings'] ) ), 'Missing editor blocks edits without resetting settings' );
			$assert(
				'value' === $processor->process(
					[
						'type' => 'fixture_control',
					],
					'value'
				)['value'],
				'Custom control metadata still supports server processing'
			);
		} else {
			$result = $processor->process(
				[
					'type' => 'fixture_' . $mode,
				],
				'value'
			);
			$assert( is_wp_error( $result ) && ! str_contains( $result->get_error_message(), 'Private implementation' ), 'Broken provider fails safely: ' . $mode );
		}
	}

	$email['settings']['help'] = 'Helpful text';
	$html                      = $processor->render(
		'email',
		$email,
		'"><script>alert(1)</script>',
		[
			'id_prefix' => 'test',
			'error'     => 'Invalid <b>value</b>',
		]
	);
	$assert( str_contains( $html, 'type="email"' ) && str_contains( $html, 'name="logical_forms[fields][email]"' ), 'Field owns native frontend input markup' );
	$assert( str_contains( $html, 'for="test-email"' ) && str_contains( $html, '<div class="logical-forms-field-description"' ) && str_contains( $html, 'aria-describedby="test-email-description test-email-error"' ), 'Label, description div and error associations are generated' );
	$assert( str_contains( $html, 'aria-invalid="true"' ) && ! str_contains( $html, '<script>' ) && str_contains( $html, '&lt;b&gt;value&lt;/b&gt;' ), 'Failed values and errors are escaped' );
	$filter = static function ( $attributes ) {
		$filter_values = [
			'id'           => 'bad',
			'name'         => 'bad',
			'onclick'      => 'alert(1)',
			'data-example' => 'safe',
		];

		return array_merge( $attributes, $filter_values );
	};
	add_filter( 'logical_forms_field_attributes', $filter );
	$html = $processor->render(
		'email',
		$email,
		'',
		[
			'id_prefix' => 'test',
			'surface'   => 'builder_preview',
		]
	);
	remove_filter( 'logical_forms_field_attributes', $filter );
	$assert( str_contains( $html, 'id="test-email"' ) && str_contains( $html, 'disabled="disabled"' ) && str_contains( $html, 'data-example="safe"' ) && ! str_contains( $html, 'onclick' ), 'Attribute extension preserves core identity and safe preview behavior' );
	$ui = new Controls(
		[
			'prefix'   => 'fixture',
			'instance' => 'fields',
		]
	);
	ob_start();
	$renderer->render(
		$ui,
		'email',
		$schema,
		$email['settings'],
		[
			'label' => 'Label error',
		]
	);
	$markup = ob_get_clean();
	$assert( count( $schema ) === substr_count( $markup, 'data-setting-key=' ) && str_contains( $markup, 'name="settings[email][required]"' ), 'Builder adapter generates the current Email schema controls with bound names' );
	$assert( str_contains( $markup, 'Label error' ) && str_contains( $markup, 'fixture-fields-email-label' ), 'Generated options retain UI labels and errors' );
	$settings           = $case['field']['settings'];
	$settings['prefix'] = 'TICKET-';
	$assert( true === $store->save( 'reference', $settings, $case['version'] ), 'Demo saves a validated custom setting' );
	$stored = get_option( $option );
	$assert( is_string( $stored ) && 'TICKET-' === json_decode( $stored, true )['reference']['settings']['prefix'], 'Demo stores resolved native settings as JSON' );
	$autoload = $GLOBALS['wpdb']->get_var( $GLOBALS['wpdb']->prepare( 'SELECT autoload FROM %i WHERE option_name=%s', $GLOBALS['wpdb']->options, $option ) );
	$assert( ! in_array( $autoload, wp_autoload_values_to_autoload(), true ), 'Demo option is not autoloaded' );
	$assert( $error( $store->save( 'reference', $case['field']['settings'], $case['version'] ), 'logical_forms_demo_conflict' ), 'Stale held version cannot overwrite a save' );
	$assert( true === $store->save( 'invoice', $invoice['field']['settings'], $invoice['version'] ), 'Unchanged other-instance version can save independently' );
	$assert( 'TICKET-' === $store->load( 'reference' )['field']['settings']['prefix'], 'Saving invoice preserves Reference changes' );
	$current            = $store->load( 'reference' );
	$settings['prefix'] = '';
	$assert( is_wp_error( $store->save( 'reference', $settings, $current['version'] ) ), 'Invalid settings never reach persistence' );
	$assert( 'TICKET-' === $store->load( 'reference' )['field']['settings']['prefix'], 'Invalid save preserves previous data' );

	$fault              = static function ( $sql ) use ( $option ) {
		return str_starts_with( $sql, 'UPDATE ' ) && str_contains( $sql, $option ) ? 'LF_CONTROLLED_FIELD_WRITE_FAILURE' : $sql;
	};
	$previous_errors    = $GLOBALS['wpdb']->suppress_errors( true );
	$settings           = $current['field']['settings'];
	$settings['prefix'] = 'MUST-NOT-PERSIST-';
	add_filter( 'query', $fault );

	try {
		$failed = $store->save( 'reference', $settings, $current['version'] );
	} finally {
		remove_filter( 'query', $fault );
		$GLOBALS['wpdb']->suppress_errors( $previous_errors );
	}

	$assert( is_wp_error( $failed ) && $current === $store->load( 'reference' ), 'Failed database write preserves the previous field snapshot' );
	$without_extension = new Registry();
	$without_extension->register( new Text() );
	$missing_store = new FieldDemoStore( $without_extension, $option );
	$unavailable   = $missing_store->load( 'reference' );
	$assert( $error( $unavailable['provider_error'], 'logical_forms_missing_provider' ) && 'TICKET-' === $unavailable['field']['settings']['prefix'], 'Missing provider retains saved configuration for review' );
	$assert( is_wp_error( $missing_store->save( 'reference', [], $unavailable['version'] ) ), 'Missing provider prevents overwriting saved configuration' );
	wp_set_current_user( 0 );
	$assert( $error( $store->load( 'reference' ), 'logical_forms_demo_forbidden' ) && $error( $store->save( 'reference', [], '' ), 'logical_forms_demo_forbidden' ), 'Demo store requires administrator capability' );
	wp_set_current_user( $user );
	$assert( $roles_before === hash( 'sha256', serialize( get_option( $GLOBALS['wpdb']->prefix . 'user_roles' ) ) ) && $profiles_before === hash( 'sha256', serialize( get_option( 'lprofiles_settings' ) ) ), 'Roles and Profiles settings are unchanged' );
	$assert( $tables_before === $GLOBALS['wpdb']->get_col( 'SHOW TABLES' ), 'No production tables were created' );

	$choices = [
		'kind' => SettingDeclarations::make( 'select', [
			[
				'label'   => 'Kind',
				'default' => 'one',
				'options' => [
					'one' => 'One',
					'two' => 'Two',
				],
			],
		] ),
	];
	$assert( true === SettingDeclarations::schema( $choices ), 'Select option declarations validate stable choices and defaults' );
	$assert(
		is_wp_error(
			SettingDeclarations::values(
				[
					'kind' => 'other',
				],
				$choices
			)
		),
		'Select options reject undeclared values on the server'
	);
	update_option(
		$option,
		wp_json_encode(
			[
				'reference' => null,
			]
		),
		false
	);
	$assert( is_wp_error( $store->load( 'reference' ) ), 'Malformed stored instances are retained rather than replaced with defaults' );
	WP_CLI::line(
		wp_json_encode(
			[
				'passed' => count( $checks ),
				'checks' => $checks,
			],
			JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
		)
	);
} finally {
	wp_set_current_user( $user );
	delete_option( $option );
}
