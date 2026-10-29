<?php
/**
 * Forms views/lifecycle and reusable navigation-option acceptance.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Loader;
use LogicalForms\Admin\FormsScreen;
use LogicalForms\Admin\Settings\Framework;
use LogicalForms\Admin\Settings\Navigation;
use LogicalForms\Database\Installer;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'gmwdev.local' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	exit;
}

$checks  = [];
$owned   = [];
$assert  = static function ( $condition, $label ) use ( &$checks ) {
	if ( ! $condition ) {
		throw new RuntimeException( $label );
	}

	$checks[] = $label;
};
$ok      = static function ( $result ) {
	if ( is_wp_error( $result ) ) {
		throw new RuntimeException( $result->get_error_code() . ': ' . $result->get_error_message() );
	}

	return $result;
};
$screen  = new FormsScreen( Loader::forms() );
$user    = get_current_user_id();
$fixture = json_decode( file_get_contents( LFORMS_PATH . '.cache/entries-admin-fixtures.json' ), true );
$active  = $ok( API::get_form( $fixture['forms'][0] ) );
$ok(
	API::update_form(
		$active['id'],
		[
			'status' => 'active',
		],
		$active['version']
	)
);
try {
	$status_2 = [
		'active',
		'inactive',
		'trash',
	];

	foreach ( $status_2 as $status ) {
		$form    = $ok(
			API::create_form(
				[
					'title'  => 'Forms page API QA ' . $status,
					'status' => $status,
				]
			)
		);
		$owned[] = $form['id'];
	}

	$expecteds = [
		'all'      => 2,
		'active'   => 1,
		'inactive' => 1,
		'trash'    => 1,
	];

	foreach ( $expecteds as $status => $expected ) {
		$result = $ok(
			API::query_forms(
				[
					'status' => $status,
					'search' => 'Forms page API QA',
				]
			)
		);
		$assert( $result['total'] === $expected, 'Status query/count: ' . $status );
	}

	$assert(
		API::query_forms(
			[
				'search' => 'Forms page API QA',
			]
		)['total'] === 2,
		'Existing default query still excludes trash'
	);
	$assert(
		is_wp_error(
			API::query_forms(
				[
					'status' => 'any',
				]
			)
		),
		'Unknown API status rejected'
	);

	$bads = [
		[
			'lf_view' => 'any',
		],
		[
			'lf_search' => [],
		],
		[
			'lf_page' => '-1',
		],
		[
			'lf_page' => [],
		],
	];

	foreach ( $bads as $bad ) {
		$assert( is_wp_error( FormsScreen::state( $bad ) ), 'Malformed list state rejected: ' . wp_json_encode( $bad ) ); }

	$source    = $ok( API::get_form( $fixture['forms'][0] ) );
	$state     = [
		'lf_view'   => 'all',
		'lf_search' => 'Entries QA',
		'lf_page'   => 1,
	];
	$post      = static fn( $command, $form ) => $state + [
		'action'   => 'lforms_manage_form',
		'command'  => $command,
		'form_id'  => $form['id'],
		'version'  => $form['version'],
		'_wpnonce' => wp_create_nonce( 'lforms_form_' . $command . '_' . $form['id'] . '_' . $form['version'] ),
	];
	$copy      = $ok( $screen->process( $post( 'duplicate', $source ) ) );
	$owned[]   = $copy['created_id'];
	$duplicate = $ok( API::get_form( $copy['created_id'] ) );
	$assert( 'inactive' === $duplicate['status'] && $duplicate['definition'] === $source['definition'], 'Duplicate copies fields/layout/settings into an inactive form' );
	$assert(
		API::query_entries(
			[
				'form_id' => $duplicate['id'],
			]
		)['total'] === 0,
		'Duplicate does not copy entries'
	);
	$assert( API::get_form( $source['id'] ) === $source, 'Duplicate preserves the source form' );
	$assert(
		is_wp_error(
			$screen->process(
				array_replace(
					$post( 'trash', $source ),
					[ '_wpnonce' => 'bad' ]
				)
			)
		),
		'Invalid action nonce refuses form management'
	);
	$assert(
		is_wp_error(
			$screen->process(
				$post( 'trash', $source ) + [
					'definition' => [],
				]
			)
		),
		'Lifecycle handler rejects extra definition/edit payloads'
	);
	$assert( is_wp_error( $screen->process( $post( 'delete', $source ) ) ), 'No unreviewed permanent form deletion command' );
	$entries_before = $ok(
		API::query_entries(
			[
				'form_id' => $source['id'],
				'include' => 'full',
				'status'  => 'all',
			]
		)
	);
	$ok( $screen->process( $post( 'trash', $source ) ) );
	$assert( API::get_form( $source['id'] )['status'] === 'trash', 'Trash uses the shared versioned Forms API' );
	$assert(
		API::query_entries(
			[
				'form_id' => $source['id'],
				'include' => 'full',
				'status'  => 'all',
			]
		) === $entries_before,
		'Trashing retains all entries and their versions'
	);
	$assert( is_wp_error( $screen->process( $post( 'trash', $source ) ) ), 'Stale source version refused without retry' );
	$trashed = $ok( API::get_form( $source['id'] ) );
	$ok( $screen->process( $post( 'restore', $trashed ) ) );
	$assert( API::get_form( $source['id'] )['status'] === 'inactive', 'Restore explicitly returns a form as inactive' );
	$restored = $ok( API::get_form( $source['id'] ) );
	$ok(
		API::update_form(
			$source['id'],
			[
				'status' => 'active',
			],
			$restored['version']
		)
	);
	wp_set_current_user( $fixture['users']['subscriber'] );
	$assert( is_wp_error( $screen->process( $post( 'trash', $source ) ) ), 'Subscriber cannot manage forms' );
	wp_set_current_user( $user );
	$config     = [
		'prefix'     => 'lfnavqa',
		'instance'   => 'main',
		'slug'       => 'lfnavqa',
		'title'      => 'Navigation QA',
		'capability' => 'manage_options',
		'assets'     => [
			'path'    => LFORMS_PATH . 'build/',
			'url'     => LFORMS_URL . 'build/',
			'version' => 'qa',
		],
		'pages'      => [
			'forms' => [
				'title'          => 'Forms',
				'menu_title'     => 'Forms',
				'render'         => static function () {
					echo '<p>Page content</p>';
				},
				'header_actions' => static function () {
					echo '<a href="#add">Add marker</a>';
				},
			],
		],
	];
	$navigation = $ok( Navigation::create( $config ) );
	$assert( true === $navigation->config['show_navigation'], 'Navigation visibility defaults to true for existing hosts' );

	foreach ( [ 'show_navigation' => 'no' ] as $key => $bad ) {
		$assert(
			is_wp_error(
				Navigation::create(
					$config + [
						$key => $bad,
					]
				)
			),
			'Root navigation option requires a boolean'
		); }

	$invalid_page                                      = $config;
	$invalid_page['pages']['forms']['show_navigation'] = 'false';
	$assert( is_wp_error( Navigation::create( $invalid_page ) ), 'Page override requires a boolean' );
	$invalid_page                                     = $config;
	$invalid_page['pages']['forms']['header_actions'] = 'missing_callable';
	$assert( is_wp_error( Navigation::create( $invalid_page ) ), 'Heading callback is validated before registration' );
	$prepare = new ReflectionMethod( Framework::class, 'prepare' );
	$render  = new ReflectionMethod( Framework::class, 'render' );
    $cases = [
		[
			true,
			null,
			true,
		],
		[
			false,
			null,
			false,
		],
		[
			false,
			true,
			true,
		],
		[
			true,
			false,
			false,
		],
	];

	foreach ( $cases as $case ) {
		$root_visible                  = $case[0];
		$page_visible                  = $case[1];
		$expected                      = $case[2];
		$definition                    = $config;
		$definition['show_navigation'] = $root_visible;

		if ( null !== $page_visible ) {
			$definition['pages']['forms']['show_navigation'] = $page_visible; }

		$host = new class( $definition ) extends Framework {
			public function __construct( private array $definition ) {}
			protected function configuration(): array {
				return $this->definition; }
		};
		$ok( $host->register() );
		$prepare->invoke( $host, 'forms', [], [], 'GET' );
		ob_start();
		$render->invoke( $host );
		$html = ob_get_clean();
		$assert(
			str_contains( $html, 'class="lfnavqa-navigation"' ) === $expected,
			'Shell honors root/page navigation combination: ' . wp_json_encode(
				[
					$root_visible,
					$page_visible,
				]
			)
		);
		$assert( str_contains( $html, 'Add marker' ) && str_contains( $html, 'Page content' ), 'Heading callback and content survive visibility change' );
		$menu = $ok( Navigation::create( $definition ) );
		$assert( $menu->config['pages']['forms']['menu_title'] === 'Forms', 'Top navigation visibility does not change sidebar declaration' );
	}

	$filter = static function ( $actions ) {
		unset( $actions['trash'] );
		$actions['crm'] = [
			'label' => '<CRM>',
			'url'   => 'javascript:bad()',
		];
		return $actions;
	};
	add_filter( 'logical_forms_form_row_actions', $filter );
	ob_start();
	FormsScreen::actions( $source, $state );
	$html = ob_get_clean();
	remove_filter( 'logical_forms_form_row_actions', $filter );
	$assert( str_contains( $html, '&lt;CRM&gt;' ) && ! str_contains( $html, 'javascript:' ) && ! str_contains( $html, 'value="trash"' ), 'Row-action filter can remove core controls and add escaped passive links' );
} finally {
	wp_set_current_user( $user );
	global $wpdb;

	foreach ( $owned as $form_id ) {
		$wpdb->delete(
			Installer::index_table(),
			[
				'form_id' => $form_id,
			]
		);
		$wpdb->delete(
			Installer::entries_table(),
			[
				'form_id' => $form_id,
			]
		);
		$wpdb->delete(
			Installer::table(),
			[
				'id' => $form_id,
			]
		); }
}
file_put_contents(
	LFORMS_PATH . 'artifacts/forms-page/integration.json',
	wp_json_encode(
		[
			'passed' => count( $checks ),
			'checks' => $checks,
		],
		JSON_PRETTY_PRINT
	)
);
echo wp_json_encode(
	[
		'passed' => count( $checks ),
	]
) . "\n";
