<?php
/**
 * Run with bash tools/wp-local --user=<administrator> eval-file tests/integration/settings.php.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\Tests\SettingsStore;
use LogicalForms\Admin\Dashboard\UI\Controls;
use LogicalForms\Admin\Dashboard\Framework;
use LogicalForms\Admin\Dashboard\Navigation;
use LogicalForms\Admin\Dashboard\Page;

if ( ! defined( 'ABSPATH' ) || ! defined( 'WP_CLI' ) || ! WP_CLI || 'gmwdev.local' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	exit;
}

require_once LFORMS_PATH . 'tests/support/SettingsStore.php';

/**
 * Exercise real Framework callbacks while keeping the option store test-owned.
 */
final class LogicalFormsSettingsFixture extends Framework {

	/**
	 * Mutable test configuration.
	 *
	 * @var array
	 */
	public array $definition;

	/**
	 * Recorded accepted callback contexts.
	 *
	 * @var array
	 */
	public array $contexts = [];

	/**
	 * Loader invocation count.
	 *
	 * @var int
	 */
	public int $loads = 0;

	/**
	 * Controlled loader failure.
	 *
	 * @var bool
	 */
	public bool $fail_load = false;

	/**
	 * Shell options returned by the fixture loader.
	 *
	 * @var array
	 */
	public array $presentation = [];

	/**
	 * Controlled invalid save result.
	 *
	 * @var bool
	 */
	public bool $fail_save = false;

	/**
	 * Test-owned store.
	 *
	 * @var SettingsStore
	 */
	private SettingsStore $store;

	/**
	 * Configure known editable, nested, readonly and forbidden destinations.
	 *
	 * @param SettingsStore $store Test-owned storage.
	 */
	public function __construct( SettingsStore $store ) {
		$this->store       = $store;
		$editable          = [
			'title'  => 'General',
			'load'   => [
				$this,
				'load_values',
			],
			'render' => [
				$this,
				'render_values',
			],
			'save'   => [
				$this,
				'save_values',
			],
		];
		$additional_values = [
			'title'      => 'Locked',
			'capability' => 'do_not_allow',
		];

		$this->definition = [
			'prefix'     => 'fixture',
			'slug'       => 'lf-settings-fixture',
			'title'      => 'Fixture <script>literal</script>',
			'capability' => 'manage_options',
			'assets'     => [
				'path'    => LFORMS_PATH . 'build/',
				'url'     => LFORMS_URL . 'build/',
				'version' => 'test',
			],
			'pages'      => [
				'overview' => [
					'title'  => 'Overview',
					'render' => [
						$this,
						'render_values',
					],
				],
				'settings' => [
					'title' => 'Settings',
					'tabs'  => [
						'general' => $editable,
						'emails'  => [
							'title'    => 'Emails',
							'children' => [
								'sender' => array_replace(
									$editable,
									[ 'title' => 'Sender' ]
								),
							],
						],
						'locked'  => array_replace( $editable, $additional_values ),
					],
				],
			],
		];
	}

	/**
	 * Return the test definition.
	 *
	 * @return array Configuration.
	 */
	protected function configuration(): array {
		return $this->definition;
	}

	/**
	 * Load a snapshot through the real fixture store.
	 *
	 * @param array $route Registered route.
	 *
	 * @return array|WP_Error Snapshot.
	 */
	public function load_values( array $route ) {
		++$this->loads;
		$loaded = $this->fail_load ? new WP_Error( 'controlled_load_failure', 'Controlled failure.' ) : $this->store->load( implode( '_', $route['tabs'] ) );
		return is_wp_error( $loaded ) ? $loaded : $loaded + [ 'presentation' => $this->presentation ];
	}

	/**
	 * Save through the real host validator and CAS command.
	 *
	 * @param array $input   Untrusted input.
	 * @param array $context Prepared command context.
	 *
	 * @return true|false|WP_Error Controlled result.
	 */
	public function save_values( array $input, array $context ) {
		$this->contexts[] = $context;
		return $this->fail_save ? false : $this->store->save( implode( '_', $context['tabs'] ), $input, $context['version'] );
	}

	/**
	 * Render a prepared value through the actual controls.
	 *
	 * @param array $view Prepared view.
	 *
	 * @return void
	 */
	public function render_values( array $view ): void {
		$ui = $this->ui();
		$ui->input(
			[
				'id'    => $ui->id( 'name' ),
				'name'  => 'settings[name]',
				'label' => 'Name <script>literal</script>',
				'value' => $view['values']['name'] ?? '',
				'error' => $view['errors']['name'] ?? '',
			]
		);
	}
}

$checks            = [];
$check             = static function ( $valid, $label ) use ( &$checks ) {
	if ( ! $valid ) {
		throw new RuntimeException( $label );
	}

	$checks[] = $label;
};
$ok                = static function ( $result ) {
	if ( is_wp_error( $result ) ) {
		throw new RuntimeException( $result->get_error_code() . ': ' . $result->get_error_message() );
	}

	return $result;
};
$is_error          = static function ( $result, $code ) {
	return is_wp_error( $result ) && $code === $result->get_error_code();
};
$parse             = static function ( $html ) {
	$dom      = new DOMDocument();
	$previous = libxml_use_internal_errors( true );
	$dom->loadHTML( '<!doctype html><html><body>' . $html . '</body></html>' );
	libxml_clear_errors();
	libxml_use_internal_errors( $previous );
	return new DOMXPath( $dom );
};
$option            = 'lforms_settings_fixture_test_' . str_replace( '-', '', wp_generate_uuid4() );
$store             = new SettingsStore( $option );
$fixture           = new LogicalFormsSettingsFixture( $store );
$prepare           = new ReflectionMethod( Framework::class, 'prepare' );
$view_property     = new ReflectionProperty( Framework::class, 'view' );
$redirect_property = new ReflectionProperty( Framework::class, 'redirect' );
$render_method     = new ReflectionMethod( Framework::class, 'render' );
$run               = static function ( $page, $query = [], $post = [], $method = 'GET' ) use ( $fixture, $prepare, $view_property ) {
	$prepare->invoke( $fixture, $page, $query, $post, $method );
	return $view_property->getValue( $fixture );
};
$input             = [
	'name'          => 'Example 李',
	'contact_email' => 'example@example.test',
	'website'       => 'https://example.test/fixture',
	'priority'      => 'standard',
	'enabled'       => '1',
];
$actor             = get_current_user_id();
$before_profiles   = hash( 'sha256', serialize( get_option( 'lprofiles_settings' ) ) );
$failure           = null;
$copy              = get_temp_dir() . 'lforms-settings-copy-' . wp_generate_uuid4();

try {
	$check( current_user_can( 'manage_options' ), 'Existing administrator supplies the required capability' );
	$check( true === $fixture->register() && true === $fixture->register(), 'Valid configuration registers idempotently' );
	$check( false === get_option( $option, false ), 'Registration does not create fixture storage' );
	$view = $run( 'settings' );
	$check(
		[
			'general',
		] === $view['route']['tabs'] && $view['ready'],
		'Missing tab selects the first permitted content'
	);
	$check( false === get_option( $option, false ), 'Loading defaults does not create an option' );
	$held = $view['version'];
	$url  = $ok(
		$fixture->url(
			'settings',
			[
				'emails',
				'sender',
			]
		)
	);
	$check( str_contains( $url, 'fixture_tab=emails' ) && str_contains( $url, 'fixture_subtab=sender' ), 'Nested URLs use prefixed route parameters' );
	$check(
		$is_error(
			$fixture->url(
				'settings',
				[],
				[
					'page' => 'unregistered',
				]
			),
			'settings_definition'
		),
		'Additional URL arguments cannot replace route keys'
	);
	$view = $run(
		'settings',
		[
			'fixture_tab' => 'emails',
		]
	);
	$check(
		[
			'emails',
			'sender',
		] === $view['route']['tabs'],
		'Parent tab resolves its registered child'
	);

	$queries = [
		[
			'fixture_tab' => 'unknown',
		],
		[
			'fixture_tab' => [
				'general',
			],
		],
		[
			'fixture_subtab' => 'sender',
		],
		[
			'fixture_tab'    => 'general',
			'fixture_subtab' => 'extra',
		],
	];

	foreach ( $queries as $query ) {
		$check( $is_error( $run( 'settings', $query )['error'], 'settings_not_found' ), 'Malformed or unknown explicit tab is rejected' );
	}

	$before_loads = $fixture->loads;
	$check(
		$is_error(
			$run(
				'settings',
				[
					'fixture_tab' => 'locked',
				]
			)['error'],
			'settings_forbidden'
		) && $before_loads === $fixture->loads,
		'Forbidden tab never calls its loader'
	);
	$check( $is_error( $run( 'unknown' )['error'], 'settings_not_found' ), 'Unknown page does not select a callback' );
	$explicit_slug = $fixture->definition;
	$explicit_slug['pages']['settings']['slug'] = 'fixture-product-settings';
	$navigation = $ok( Navigation::create( $explicit_slug ) );
	$check( 'fixture-product-settings' === $navigation->slug( 'settings' ), 'The initial page can retain an explicit product menu slug' );
	$explicit_slug['pages']['settings']['slug'] = 'invalid/slug';
	$check( $is_error( Navigation::create( $explicit_slug ), 'settings_definition' ), 'Invalid explicit page slugs are rejected' );

	$bads = [
		[
			'prefix' => '<invalid>',
		],
		[
			'default_page' => 'unknown',
		],
		[
			'pages' => [
				'bad' => [
					'title'  => 'Bad',
					'render' => 'not_a_callable',
				],
			],
		],
		[
			'pages' => [
				'bad' => [
					'title'  => 'Bad',
					'render' => static function () {},
					'save'   => static function () {},
				],
			],
		],
		[
			'pages' => [
				'bad' => [
					'title'  => 'Bad',
					'render' => static function () {},
					'tabs'   => [
						'child' => [
							'title'  => 'Child',
							'render' => static function () {},
						],
					],
				],
			],
		],
	];

	foreach ( $bads as $bad ) {
		$check( $is_error( Navigation::create( array_replace( $fixture->definition, $bad ) ), 'settings_definition' ), 'Invalid definition is rejected before menu registration' );
	}

	$command                   = [
		'fixture_main_action'  => 'save',
		'fixture_main_nonce'   => wp_create_nonce( 'fixture_main_save:settings:general' ),
		'fixture_main_version' => $held,
		'settings'             => $input,
		'user_id'              => 99999,
	];
	$bad                       = $command;
	$bad['fixture_main_nonce'] = 'invalid';
	$view                      = $run( 'settings', [], $bad, 'POST' );
	$check( $is_error( $view['error'], 'settings_nonce' ) && ! $fixture->contexts && false === get_option( $option, false ), 'Bad nonce blocks saving and preserves storage' );
	$check( $view['version'] === $held && $view['values'] === $input, 'Rejected attempt retains values and its held version' );
	$view = $run(
		'settings',
		[
			'fixture_tab'    => 'emails',
			'fixture_subtab' => 'sender',
		],
		$command,
		'POST'
	);
	$check( $is_error( $view['error'], 'settings_nonce' ) && ! $fixture->contexts, 'Nonce cannot be replayed into another registered tab' );
	$run( 'settings', [], $command, 'GET' );
	$check( ! $fixture->contexts, 'GET never dispatches a posted save command' );
	$preview = [
		'separate_preview' => '1',
		'settings'         => $input,
	];
	$run( 'settings', [], $preview, 'POST' );
	$check( ! $fixture->contexts, 'Independent POST is not treated as a settings save' );
	$view = $run( 'settings', [], $command, 'POST' );
	$check( ! $view['error'] && str_contains( $redirect_property->getValue( $fixture ), 'fixture_saved=1' ), 'Valid save prepares a registered success redirect' );
	$check( 'Example 李' === $ok( $store->load( 'general' ) )['values']['name'], 'Canonical Unicode values persist through the host store' );
	$check( ! isset( $fixture->contexts[0]['user_id'] ) && 'general' === $fixture->contexts[0]['tabs'][0], 'Save context comes from the registered route, not posted identity' );
	$view = $run( 'settings', [], $command, 'POST' );
	$check( $is_error( $view['error'], 'fixture_conflict' ) && ! $redirect_property->getValue( $fixture ) && $view['version'] === $held, 'Stale form cannot overwrite or silently adopt a new digest' );

	$snapshot = $ok( $store->load( 'general' ) );
	$sender   = $ok( $store->load( 'emails_sender' ) );
	$ok(
		$store->save(
			'emails_sender',
			[
				'sender_name'  => 'Other group',
				'sender_email' => 'other@example.test',
			],
			$sender['version']
		)
	);
	$input['name'] = 'Another general value';
	$ok( $store->save( 'general', $input, $snapshot['version'] ) );
	$check( 'Other group' === $ok( $store->load( 'emails_sender' ) )['values']['sender_name'], 'Saving one group preserves another independently changed group' );

	$command['fixture_main_version']      = $ok( $store->load( 'general' ) )['version'];
	$command['settings']['contact_email'] = 'invalid';
	$view                                 = $run( 'settings', [], $command, 'POST' );
	$check( $is_error( $view['error'], 'fixture_validation' ) && isset( $view['errors']['contact_email'] ), 'Host validation returns associated field errors' );
	$check( 'example@example.test' === $ok( $store->load( 'general' ) )['values']['contact_email'], 'Validation failure does not overwrite saved values' );
	$fixture->fail_save  = true;
	$command['settings'] = $input;
	$view                = $run( 'settings', [], $command, 'POST' );
	$check( $is_error( $view['error'], 'settings_save_failed' ) && ! $redirect_property->getValue( $fixture ), 'Invalid callback result never produces a success redirect' );
	$fixture->fail_save = false;
	$fixture->fail_load = true;
	$before_contexts    = count( $fixture->contexts );
	$view               = $run( 'settings', [], $command, 'POST' );
	$check( ! $view['ready'] && count( $fixture->contexts ) === $before_contexts, 'Loader failure suppresses content and saving' );
	$fixture->fail_load = false;

	global $wpdb;
	$before_value    = $ok( $store->load( 'general' ) );
	$fault           = static function ( $sql ) use ( $option ) {
		return str_starts_with( $sql, 'UPDATE ' ) && str_contains( $sql, $option ) ? 'LF_CONTROLLED_INVALID_SQL' : $sql;
	};
	$previous_errors = $wpdb->suppress_errors( true );
	add_filter( 'query', $fault );
	$input['name'] = 'Must not persist';
	$failed        = $store->save( 'general', $input, $before_value['version'] );
	remove_filter( 'query', $fault );
	$wpdb->suppress_errors( $previous_errors );
	$check( is_wp_error( $failed ) && $before_value === $ok( $store->load( 'general' ) ), 'Failed database write preserves the previous fixture snapshot' );

	$ui = new Controls(
		[
			'prefix'   => 'fixture',
			'instance' => 'controls',
		]
	);
    $types = [
		'text',
		'email',
		'url',
		'search',
		'password',
		'number',
		'date',
		'select',
		'checkbox',
		'textarea',
	];
    $allowed_types = [
		'select',
		'checkbox',
		'textarea',
	];

	foreach ( $types as $type ) {
		$args = [
			'id'          => $ui->id( 'field' ),
			'name'        => 'example[nested][value]',
			'label'       => 'Label <script>literal</script>',
			'value'       => '"<&',
			'type'        => $type,
			'description' => 'Help <b>literal</b>',
			'error'       => 'Error <img src=x>',
			'attributes'  => [
				'onchange'         => 'alert(1)',
				'style'            => 'color:red',
				'aria-describedby' => 'existing',
			],
			'options'     => [
				'a' => 'A',
				'b' => 'B',
			],
		];
		ob_start();
		$method = in_array( $type, $allowed_types, true ) ? $type : 'input';
		$ui->$method( $args );
		$html  = ob_get_clean();
		$xpath = $parse( $html );
		$node  = $xpath->query( '//*[@id="fixture-controls-field"]' )->item( 0 );
		$check( $node && 'example[nested][value]' === $node->getAttribute( 'name' ) && 0 === $xpath->query( '//script|//img' )->length, 'Escaped native control: ' . $type );
		$check( 'existing fixture-controls-field-help fixture-controls-field-error' === $node->getAttribute( 'aria-describedby' ) && ! $node->hasAttribute( 'onchange' ) && ! $node->hasAttribute( 'style' ), 'Associated help/errors and bounded attributes: ' . $type );

		if ( 'password' === $type ) {
			$check( '' === $node->getAttribute( 'value' ), 'Password controls always render blank' );
		}
	}

	ob_start();
	$ui->input(
		[
			'id'         => $ui->id( 'malformed' ),
			'name'       => 'x',
			'label'      => 'X',
			'value'      => [
				'nested',
			],
			'attributes' => 'wrong shape',
		]
	);
	$xpath = $parse( ob_get_clean() );
	$check( '' === $xpath->query( '//input' )->item( 0 )->getAttribute( 'value' ), 'Malformed display arrays cannot become scalar attributes' );
	$ui->enqueue( $fixture->definition['assets'] );
	$styles = wp_styles()->registered['fixture-settings-ui']->extra['after'][0];
	$check( str_contains( $styles, '.fixture-settings-field' ) && ! str_contains( $styles, 'olsettingsprefix' ) && ! str_contains( $styles, 'lprofiles' ), 'Asset styles bind only this host prefix' );
	$check( ! str_contains( $styles, '#wpcontent' ) && empty( wp_styles()->registered['fixture-controls-settings']->extra['after'] ), 'Standalone Controls loads only the control stylesheet' );

	$run( 'overview' );
	ob_start();
	$render_method->invoke( $fixture );
	$readonly_html = ob_get_clean();
	$check( 0 === $parse( $readonly_html )->query( '//form[@data-settings-form]' )->length, 'Readonly content receives no automatic settings form' );
	$run( 'settings' );
	ob_start();
	$render_method->invoke( $fixture );
	$editable_html = ob_get_clean();
	$check( 1 === $parse( $editable_html )->query( '//form[@data-settings-form]' )->length && ! str_contains( $editable_html, '<script>literal</script>' ), 'Editable content receives one escaped shared shell and form' );
	$check( 0 === $parse( $editable_html )->query( '//footer' )->length, 'The dashboard footer is disabled by default' );

	$compact = new LogicalFormsSettingsFixture( $store );
	$compact->definition['show_footer']                       = true;
	$compact->definition['pages']['overview']['show_footer'] = false;
	$compact->definition['footer']                            = [
		'new_tab' => true,
		'credit'  => [
			'label'    => 'Made by Fixture <Studio>',
			'url'      => 'https://example.test/',
			'logo_url' => 'https://example.test/symbol.svg',
		],
		'links'   => [
			[
				'label' => 'Docs',
				'url'   => 'https://example.test/docs/',
			],
		],
	];
	$compact->definition['pages']['settings']['header_style'] = 'compact';
	$compact->definition['pages']['settings']['show_heading'] = false;
	$compact->definition['pages']['settings']['navigation']   = [
		'sections' => 'header',
		'children' => 'sidebar',
	];
	$ok( $compact->register() );
	$prepare->invoke( $compact, 'settings', [], [], 'GET' );
	ob_start();
	$render_method->invoke( $compact );
	$compact_html = $parse( ob_get_clean() );
	$check( 1 === $compact_html->query( '//header/nav[contains(@class,"fixture-tabs")]' )->length, 'Compact pages put main tabs inside the header' );
	$check( 0 === $compact_html->query( '//nav[contains(@class,"fixture-settings-sidebar")]' )->length, 'Compact pages do not invent an empty submenu' );
	$check( 1 === $compact_html->query( '//h1[@class="screen-reader-text"]' )->length, 'Compact pages retain a visually hidden accessible page title' );
	$check( 1 === $compact_html->query( '//main/following-sibling::footer[@class="fixture-dashboard-footer"]' )->length, 'An enabled footer follows the page content' );
	$check( 'Made by Fixture <Studio>' === trim( $compact_html->evaluate( 'string(//footer/div/a/span)' ) ), 'Footer credit labels render as escaped text' );
	$check( 1 === $compact_html->query( '//footer/div/a/img[@alt=""]' )->length && 1 === $compact_html->query( '//footer/div/ul/li/a[@href="https://example.test/docs/"]' )->length, 'Footer renders a decorative logo and the configured link' );
	$check( 2 === $compact_html->query( '//footer//a[@target="_blank"][@rel="noopener"]' )->length, 'The footer can open the credit and navigation in new tabs' );
	$prepare->invoke( $compact, 'overview', [], [], 'GET' );
	ob_start();
	$render_method->invoke( $compact );
	$check( 0 === $parse( ob_get_clean() )->query( '//footer' )->length, 'A page can disable the dashboard-wide footer' );
	$compact->presentation = [ 'show_footer' => false ];
	$prepare->invoke( $compact, 'settings', [], [], 'GET' );
	ob_start();
	$render_method->invoke( $compact );
	$check( 0 === $parse( ob_get_clean() )->query( '//footer' )->length, 'A resolved screen can disable the dashboard-wide footer' );
	$compact->presentation = [];
	$prepare->invoke( $compact, 'settings', [ 'fixture_tab' => 'emails' ], [], 'GET' );
	ob_start();
	$render_method->invoke( $compact );
	$compact_html = $parse( ob_get_clean() );
	$check( 1 === $compact_html->query( '//main//nav[contains(@class,"fixture-settings-sidebar")]/a[@aria-current="page"]' )->length, 'Registered child tabs become the selected left submenu' );
	$check( 1 === $compact_html->query( '//div[contains(@class,"fixture-settings-content")]//form[@data-settings-form]' )->length, 'Nested compact content retains the existing guarded native form' );
	$invalid_compact = $compact->definition;
	$invalid_compact['pages']['settings']['header_style'] = 'yes';
	$check( is_wp_error( Navigation::create( $invalid_compact ) ), 'Reject unsupported header styles' );
	$invalid_footer = $compact->definition;
	$invalid_footer['footer']['links'][0]['url'] = 'javascript:alert(1)';
	$check( is_wp_error( Navigation::create( $invalid_footer ) ), 'Reject unsafe footer link URLs' );
	$invalid_footer                     = $compact->definition;
	$invalid_footer['footer']['new_tab'] = 'true';
	$check( is_wp_error( Navigation::create( $invalid_footer ) ), 'Reject a non-boolean footer tab setting' );
	remove_action( 'admin_menu', [ $compact, 'register_menus' ] );

	$headerless = new LogicalFormsSettingsFixture( $store );
	$headerless->definition = $compact->definition;
	$headerless->definition['pages']['settings']['header_style'] = 'none';
	$ok( $headerless->register() );
	$prepare->invoke( $headerless, 'settings', [ 'fixture_tab' => 'emails' ], [], 'GET' );
	ob_start();
	$render_method->invoke( $headerless );
	$headerless_html = $parse( ob_get_clean() );
	$check( 0 === $headerless_html->query( '//header' )->length, 'Headerless pages omit the framework header markup' );
	$check( 1 === $headerless_html->query( '//main/nav[contains(@class,"fixture-tabs")]' )->length, 'Header tabs remain available in content without a header' );
	$check( 1 === $headerless_html->query( '//main//nav[contains(@class,"fixture-settings-sidebar")]' )->length, 'Child navigation placement is independent of the header' );
	remove_action( 'admin_menu', [ $headerless, 'register_menus' ] );

	$runtime_presentation = [
		'header_style'   => 'none',
		'render_heading' => false,
		'width'          => 'wide',
	];
	$runtime = new LogicalFormsSettingsFixture( $store );
	$runtime->definition['pages']['overview']['load'] = static function () use ( &$runtime_presentation ): array {
		return [ 'presentation' => $runtime_presentation ];
	};
	$ok( $runtime->register() );
	$prepare->invoke( $runtime, 'overview', [], [], 'GET' );
	ob_start();
	$runtime->render_page();
	$runtime_html = $parse( ob_get_clean() );
	$check( 0 === $runtime_html->query( '//header | //h1' )->length, 'A loaded screen can own both the header and the heading' );
	$check( 1 === $runtime_html->query( '//main[contains(@class,"fixture-content--wide")]' )->length, 'The resolved screen can set its content width' );
	$runtime_presentation['render'] = 'untrusted_callback';
	$prepare->invoke( $runtime, 'overview', [], [], 'GET' );
	$runtime_view = $view_property->getValue( $runtime );
	$check( ! $runtime_view['ready'] && $is_error( $runtime_view['error'], 'settings_load_failed' ), 'Loader presentation cannot replace route callbacks' );
	ob_start();
	$runtime->render_page();
	$fallback_html = $parse( ob_get_clean() );
	$check( 1 === $fallback_html->query( '//header' )->length && 1 === $fallback_html->query( '//h1' )->length, 'A load failure keeps the default shell' );
	remove_action( 'admin_menu', [ $runtime, 'register_menus' ] );

	$object_page = new class() extends Page {

		/**
		 * Count registration calls for this page.
		 *
		 * @var int
		 */
		public int $registrations = 0;

		/**
		 * Simulate a failure after a registration side effect.
		 *
		 * @var bool
		 */
		public bool $fail_registration = false;

		/**
		 * Return the title of the disposable page.
		 *
		 * @return string Test page title.
		 */
		public function title(): string {
			return 'Object page';
		}

		/**
		 * Record the lifecycle callback.
		 *
		 * @return void
		 */
		public function register(): void {
			++$this->registrations;

			if ( $this->fail_registration ) {
				throw new RuntimeException( 'Controlled registration failure.' );
			}
		}

		/**
		 * Output an identifiable fixture.
		 *
		 * @param array $view Prepared settings view.
		 *
		 * @return void
		 */
		public function render( array $view ): void {
			echo '<p id="settings-object-fixture">Object content</p>';
		}
	};
	$host = new LogicalFormsSettingsFixture( $store );
	$host->definition['registration']         = 'host';
	$host->definition['theme']                = [ 'input_border' => '#125599' ];
	$host->definition['pages']['object']       = $object_page;
	$host->definition['pages']['object_alias'] = [ 'page' => $object_page ];
	$ok( $host->register() );
	$ok( $host->register() );
	$check( 1 === $object_page->registrations && false === has_action( 'admin_menu', [ $host, 'register_menus' ] ), 'Host registration initializes a shared Page object once without taking over menus' );
	$ok( $host->prepare_page( 'object' ) );
	$ok( $host->prepare_page( 'object' ) );
	$dashboard_styles = wp_styles()->registered['fixture-main-settings-shell'];
	$control_styles   = wp_styles()->registered['fixture-main-settings'];
	$check( [ 'fixture-main-settings' ] === $dashboard_styles->deps && [ 'fixture-settings-ui' ] === $control_styles->deps && str_contains( $dashboard_styles->extra['after'][0], '#wpcontent' ), 'Dashboard styles load separately after the controls' );
	$check( str_contains( $control_styles->extra['after'][0], '.fixture-app[data-settings-owner="fixture-main"]{--fixture-admin-input-border:#125599;}' ), 'Control theme overrides are scoped to the control owner' );
	$check( str_contains( $dashboard_styles->extra['after'][0], 'body.fixture-main-settings-screen{--fixture-admin-input-border:#125599;}' ), 'Dashboard theme overrides are scoped to the screen body' );
	$check( $is_error( $host->prepare_page( 'object_alias' ), 'settings_already_prepared' ), 'Host mounting allows one prepared route per controller' );
	ob_start();
	$host->render_page();
	$check( 1 === $parse( ob_get_clean() )->query( '//p[@id="settings-object-fixture"]' )->length, 'The mounted route renders the registered Page object' );

	$object_page->fail_registration = true;
	$broken = new LogicalFormsSettingsFixture( $store );
	$broken->definition['pages']['object'] = $object_page;
	$registration_error = $broken->register();
	$check( $is_error( $registration_error, 'settings_definition' ) && $registration_error === $broken->register(), 'Repeated registration returns the original callback failure' );
	$check( 2 === $object_page->registrations && false === has_action( 'admin_menu', [ $broken, 'register_menus' ] ), 'Failed registration never repeats side effects or attaches the menu hook' );
	$check( $is_error( $broken->url( 'object' ), 'settings_not_ready' ) && $is_error( $broken->prepare_page( 'object' ), 'settings_not_ready' ), 'A failed controller cannot serve routes from partial registration' );

	$source   = LFORMS_PATH . 'src/Admin/Dashboard';
	$iterator = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $source, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::SELF_FIRST );
	wp_mkdir_p( $copy );

	foreach ( $iterator as $file ) {
		$relative = substr( $file->getPathname(), strlen( $source ) + 1 );
		$target   = $copy . '/' . $relative;

		if ( $file->isDir() ) {
			wp_mkdir_p( $target );
		} else {
			$data = file_get_contents( $file->getPathname() );
			file_put_contents( $target, 'php' === $file->getExtension() ? str_replace( 'LogicalForms\\Admin\\Dashboard', 'LogicalFormsSettingsCopy', $data ) : $data );
		}
	}

	$class_2 = [
		'Configuration',
		'Page',
		'UI/Assets',
		'UI/Visibility',
		'UI/Controls',
		'Navigation',
		'Screen',
		'Framework',
	];

	foreach ( $class_2 as $class ) {
		require $copy . '/' . $class . '.php';
	}

	$other = new \LogicalFormsSettingsCopy\UI\Controls(
		[
			'prefix'   => 'second',
			'instance' => 'copy',
		]
	);
	ob_start();
	$other->input(
		[
			'id'    => $other->id( 'field' ),
			'name'  => 'x',
			'label' => 'Other',
		]
	);
	$html = ob_get_clean();
	$check( str_contains( $html, 'second-settings-field' ) && ! str_contains( $html, 'fixture-settings-field' ), 'An unchanged copied module accepts an independent prefix' );
	$check( class_exists( \LogicalFormsSettingsCopy\Framework::class ) && $ui->id( 'field' ) === 'fixture-controls-field', 'Two PHP namespaces coexist without changing the original instance' );

	wp_set_current_user( 0 );
	$loads = $fixture->loads;
	$check( $is_error( $run( 'settings' )['error'], 'settings_forbidden' ) && $loads === $fixture->loads, 'Anonymous routing cannot load private values' );
	$check( $is_error( $store->save( 'general', $input, '' ), 'fixture_forbidden' ), 'Host write API independently checks capability' );
	wp_set_current_user( $actor );
	$check( $before_profiles === hash( 'sha256', serialize( get_option( 'lprofiles_settings' ) ) ), 'Profiles settings remain unchanged by all integration cases' );
} catch ( Throwable $error ) {
	$failure = $error->getMessage();
} finally {
	wp_set_current_user( $actor );

	if ( isset( $fault ) ) {
		remove_filter( 'query', $fault );
	}

	if ( isset( $previous_errors ) ) {
		$wpdb->suppress_errors( $previous_errors );
	}

	delete_option( $option );

	if ( is_dir( $copy ) ) {
		$iterator = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $copy, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::CHILD_FIRST );

		foreach ( $iterator as $file ) {
			$file->isDir() ? rmdir( $file->getPathname() ) : unlink( $file->getPathname() );
		}

		rmdir( $copy );
	}
}

echo wp_json_encode(
	[
		'passed'               => count( $checks ),
		'checks'               => $checks,
		'failure'              => $failure,
		'owned_option_removed' => false === get_option( $option, false ),
	],
	JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE
);

if ( $failure ) {
	WP_CLI::error( $failure );
}
