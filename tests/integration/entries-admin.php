<?php
/**
 * Entry administration guards, display contracts and mixed-version management.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Fields\Checkboxes;
use LogicalForms\Fields\MultiSelect;
use LogicalForms\Fields\Registry;
use LogicalForms\Fields\Text;
use LogicalForms\Admin\Entries\Screen;
use LogicalForms\Admin\Entries\Display;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'gmwdev.local' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	exit; }

$fixture  = json_decode( file_get_contents( LFORMS_PATH . '.cache/entries-admin-fixtures.json' ), true );
$checks   = [];
$assert   = static function ( $condition, $label ) use ( &$checks ) {
	if ( ! $condition ) {
		throw new RuntimeException( $label );
	}

	$checks[] = $label;
};
$ok       = static function ( $result ) {
	if ( is_wp_error( $result ) ) {
		throw new RuntimeException( $result->get_error_code() );
	}

	return $result;
};
$registry = new Registry();
$registry->register( new Text() );
$registry->register( new Checkboxes() );
$registry->register( new MultiSelect() );
$display     = new Display( $registry );
$screen      = new Screen( $display );
$user        = get_current_user_id();
$form        = $ok( API::get_form( $fixture['forms'][1] ) );
$state       = $ok(
	Screen::state(
		[
			'form_id' => $form['id'],
		]
	)
);
$entry       = $ok(
	API::create_entry(
		$form['id'],
		[
			1 => 'API QA',
			2 => 'qa@example.test',
		],
		$form['version']
	)
);
$owned       = [
	$entry['id'],
];
$old_columns = get_user_meta( $user, 'lforms_entry_columns_' . $form['id'], true );
$command     = static fn( $operation, $row ) => $operation . ':' . $row['id'] . ':' . $row['version'] . ':' . wp_create_nonce( 'lforms_entry_' . $operation . '_' . $row['id'] . '_' . $row['version'] );
$post        = static fn( $single ) => [
	'action'     => 'lforms_entries',
	'single'     => $single,
	'list_state' => wp_json_encode( $state ),
];
try {
	$invalids = [
		[
			'form_id' => '-1',
		],
		[
			'paged' => [],
		],
		[
			'per_page' => 101,
		],
		[
			'after' => '2026-02-30',
		],
		[
			'before' => '2026-01-01',
			'after'  => '2026-02-01',
		],
		[
			'view' => 'other',
		],
		[
			'search' => 'x',
		],
		[
			'orderby' => 'field_values',
		],
	];

	foreach ( $invalids as $invalid ) {
		$assert( is_wp_error( Screen::state( $invalid ) ), 'Malformed filter refused: ' . wp_json_encode( $invalid ) );
	}

	$args = $ok(
		Screen::query_args(
			$state + [
				'x' => 1,
			],
			$form
		)
	);
	$assert( $args['form_id'] === $form['id'] && $args['include'] === 'full', 'Form list uses one full-payload query' );
	$assert( false === $entry['is_read'] && API::get_entry( $entry['id'] )['version'] === $entry['version'], 'Read API has no read-state side effect' );
	$assert( is_wp_error( $screen->process( $post( 'edit:1:1:bad' ) ) ), 'Malformed/edit operation refused' );
	$assert(
		is_wp_error(
			$screen->process(
				$post( $command( 'read', $entry ) ) + [
					'field_values' => [
						1 => 'Changed',
					],
				]
			)
		),
		'Free handler rejects value payloads'
	);
	$assert( is_wp_error( $screen->perform( 'read', $entry['id'], $entry['version'], 'invalid', $state ) ), 'Invalid target nonce refused' );
	$foreign = array_replace(
		$state,
		[ 'form_id' => $fixture['forms'][0] ]
	);
	$assert( is_wp_error( $screen->perform( 'read', $entry['id'], $entry['version'], wp_create_nonce( 'lforms_entry_read_' . $entry['id'] . '_' . $entry['version'] ), $foreign ) ), 'Actual entry owner checked against selected form' );
	$veto   = static fn() => new WP_Error( 'qa_veto', 'QA veto' );
	add_filter( 'logical_forms_entry_admin_action_validation', $veto );
	$result = $ok( $screen->process( $post( $command( 'read', $entry ) ) ) );
	$assert( 'qa_veto' === $result['failures'][0]['code'], 'Admin validation hook can veto an otherwise valid command' );
	remove_filter( 'logical_forms_entry_admin_action_validation', $veto );
	$calls  = [];
	$global = static function ( $allow ) use ( &$calls ) {
		$calls[] = 'global';
		return $allow;
	};
	$scoped = static function ( $allow ) use ( &$calls ) {
		$calls[] = 'scoped';
		return $allow;
	};
	add_filter( 'logical_forms_entry_admin_action_validation', $global );
	add_filter( 'logical_forms_entry_admin_action_validation_' . $form['id'], $scoped );
	$result = $ok( $screen->process( $post( $command( 'read', $entry ) ) ) );
	remove_filter( 'logical_forms_entry_admin_action_validation', $global );
	remove_filter( 'logical_forms_entry_admin_action_validation_' . $form['id'], $scoped );
	$assert(
		$calls === [
			'global',
			'scoped',
		] && $result['succeeded'] === [
			$entry['id'],
		],
		'Hooks run globally then per-form after guards'
	);
	$fresh = $ok( API::get_entry( $entry['id'] ) );
	$assert( $fresh['is_read'] && $fresh['field_values'] === $entry['field_values'], 'Read action preserves all values' );
	$stale = $ok( $screen->process( $post( $command( 'trash', $entry ) ) ) );
	$assert( $stale['failures'][0]['code'] === 'logical_forms_entry_conflict' && API::get_entry( $entry['id'] )['status'] === 'accepted', 'Stale management has no automatic version retry' );
	$other   = $ok(
		API::create_entry(
			$form['id'],
			[
				1 => 'Second API QA',
				2 => 'second@example.test',
			],
			$form['version']
		)
	);
	$owned[] = $other['id'];
	$bulk    = [
		'action'     => 'lforms_entries',
		'list_state' => wp_json_encode( $state ),
		'command'    => 'trash',
		'_wpnonce'   => wp_create_nonce( 'lforms_entries_bulk' ),
		'selected'   => [],
		'proof'      => [],
	];
    $rows = [
		$entry,
		$other,
	];

	foreach ( $rows as $row ) {
		$bulk['selected'][]                   = $row['id'] . ':' . $row['version'];
		$bulk['proof'][ $row['id'] ]['trash'] = wp_create_nonce( 'lforms_entry_trash_' . $row['id'] . '_' . $row['version'] ); }

	$result = $ok( $screen->process( $bulk ) );
	$assert(
		count( $result['failures'] ) === 1 && $result['succeeded'] === [
			$other['id'],
		],
		'Bulk action reports independent success and stale failure'
	);
	$assert( $result['failures'][0]['version'] === $entry['version'], 'Failed bulk target retains original held version' );
	$other = $ok( API::get_entry( $other['id'] ) );
	$assert( is_wp_error( $screen->process( $post( $command( 'delete', $other ) ) ) ), 'Permanent deletion requires explicit confirmation' );
	$result = $ok( $screen->process( $post( $command( 'restore_spam', $other ) ) ) );
	$other  = $ok( API::get_entry( $other['id'] ) );
	$assert( 'spam' === $other['status'], 'Restore has explicit spam target' );
	$ok( $screen->process( $post( $command( 'inbox', $other ) ) ) );
	$other = $ok( API::get_entry( $other['id'] ) );
	$assert( 'accepted' === $other['status'], 'Spam can be moved explicitly to inbox' );
	$result = $ok(
		$screen->process(
			$post( $command( 'delete', $other ) ) + [
				'confirm_delete' => 'yes',
			]
		)
	);
	$assert( count( $result['failures'] ) === 1, 'Non-trashed permanent deletion refused' );
	$ok( $screen->process( $post( $command( 'trash', $other ) ) ) );
	$other  = $ok( API::get_entry( $other['id'] ) );
	$result = $ok(
		$screen->process(
			$post( $command( 'delete', $other ) ) + [
				'confirm_delete' => 'yes',
				'detail'         => $other['id'],
			]
		)
	);
	$assert( $result['detail'] === 0 && is_wp_error( API::get_entry( $other['id'] ) ), 'Confirmed permanent deletion removes entry and returns to list' );
	wp_set_current_user( $fixture['users']['subscriber'] );
	$assert( is_wp_error( $screen->load() ), 'Subscriber cannot load Entries' );
	$assert( is_wp_error( $screen->process( $post( $command( 'read', $fresh ) ) ) ), 'Subscriber cannot manage entries with a fresh nonce' );
	wp_set_current_user( $user );
	$bad_query = static fn() => [
		'raw_sql' => '1=1',
	];
	add_filter( 'logical_forms_entry_query_args', $bad_query );
	$assert( is_wp_error( API::query_entries() ), 'Shared query filter still receives final query validation' );
	remove_filter( 'logical_forms_entry_query_args', $bad_query );
	$invalid_query = static fn() => 'invalid';
	add_filter( 'logical_forms_admin_entries_query_args', $invalid_query );
	$assert( is_wp_error( Screen::query_args( $state, $form ) ), 'Admin query filter invalid shape refused' );
	remove_filter( 'logical_forms_admin_entries_query_args', $invalid_query );
	$safe = Display::html( '<script>bad()</script><a href="javascript:bad()" onclick="bad()">link</a><strong>yes</strong><input>' );
	$assert( ! str_contains( $safe, '<script' ) && ! str_contains( $safe, 'onclick' ) && ! str_contains( $safe, 'javascript:' ) && ! str_contains( $safe, '<input' ) && str_contains( $safe, '<strong>yes</strong>' ), 'Display HTML strips scripts, event handlers, unsafe protocols and inputs' );
	$field = [
		'type'     => 'text',
		'settings' => [
			'label'    => 'Current label',
			'required' => true,
		],
	];
	$html  = $display->value( '<script>x</script>', $field, $fresh, $form, Screen::context( $state, 'detail' ) );
	$assert( str_contains( $html, '&lt;script&gt;' ), 'Saved text is safely escaped through current provider formatting' );
	$field['type'] = 'missing';
	$assert( str_contains( $display->value( 'saved value', $field, $fresh, $form, [] ), 'saved value' ), 'Missing provider preserves display through escaped fallback' );
	$choice_types = [
		'checkboxes',
		'multiselect',
	];
	$selections   = [ 'third', '<removed>', 'first' ];
	$detail       = Screen::context( $state, 'detail' );
	$list         = Screen::context( $state, 'list' );
	$print        = Screen::context( $state, 'print' );

	foreach ( $choice_types as $type ) {
		$field = $ok( $registry->create( 1, [ 'type' => $type ] ) )->to_array();
		$html  = $display->value( $selections, $field, $fresh, $form, $detail );
		$assert( '<ul class="logical-forms-entry-choice-values"><li>First choice</li><li>Third choice</li><li>&lt;removed&gt; (unavailable choice)</li></ul>' === $html, 'Detail lists ' . $type . ' in configured order and escapes unavailable values' );
		$assert( $html === $display->value( $selections, $field, $fresh, $form, $print ), 'Print keeps the entry detail bullets for ' . $type );
		$assert( 'First choice<br>Third choice<br>&lt;removed&gt; (unavailable choice)' === $display->value( $selections, $field, $fresh, $form, $list ), 'List formatting for ' . $type . ' stays compact' );
	}

	$date_values = [
		'after'  => '2026-10-26',
		'before' => '2026-10-26',
	];
    $date = array_replace( $state, $date_values );
	$args = $ok( Screen::query_args( $date, $form ) );
	$assert( strtotime( $args['created_before'] ) > strtotime( $args['created_after'] ), 'Inclusive site-local Through date becomes exclusive next-day UTC bound' );
	$scope_values = [
		'form_id' => 999,
		'include' => 'summary',
	];
    $scope = static fn( $args ) => array_replace( $args, $scope_values );
	add_filter( 'logical_forms_admin_entries_query_args', $scope );
	$args  = $ok( Screen::query_args( $state, $form ) );
	remove_filter( 'logical_forms_admin_entries_query_args', $scope );
	$assert( $args['form_id'] === $form['id'] && $args['include'] === 'full', 'Admin query extensions cannot alter fixed form/projection context' );
	$columns = [
		'action'     => 'lforms_entries',
		'command'    => 'columns',
		'list_state' => wp_json_encode( $state ),
		'_wpnonce'   => wp_create_nonce( 'lforms_entry_columns_' . $form['id'] ),
		'columns'    => [
			'2',
		],
	];
	$ok( $screen->process( $columns ) );
	$assert(
		Screen::columns( $form ) === [
			2,
		] && API::get_form( $form['id'] )['version'] === $form['version'],
		'Per-user column preference changes no form version'
	);
	$columns['columns'] = [
		'999',
	];
	$assert( is_wp_error( $screen->process( $columns ) ), 'Unknown preference field refused' );
	unset( $columns['columns'] );
	$ok( $screen->process( $columns ) );
	$assert( Screen::columns( $form ) === [], 'Zero summary fields is an explicit supported preference' );
	delete_user_meta( $user, 'lforms_entry_columns_' . $form['id'] );

	// Render actual extension surfaces with the WordPress list/meta-box functions.
	require_once ABSPATH . 'wp-admin/includes/class-wp-screen.php';
	require_once ABSPATH . 'wp-admin/includes/screen.php';
	require_once ABSPATH . 'wp-admin/includes/template.php';
	$old_get       = $_GET;
	$_GET          = [
		'form_id' => (string) $form['id'],
	];
	$load_contexts = [];
	$loaded        = static function ( $context ) use ( &$load_contexts ) {
		$load_contexts[] = $context;
	};
	add_action( 'logical_forms_entry_admin_load', $loaded );
	$view = $ok( $screen->load() );
	remove_action( 'logical_forms_entry_admin_load', $loaded );
	$assert( $load_contexts[0]['surface'] === 'list' && ! isset( $load_contexts[0]['nonce'] ), 'Load action receives bounded authorized context' );
	$column_hook = static function ( $columns ) {
		$columns['qa_crm']     = [
			'label'    => 'CRM QA',
			'callback' => static fn() => '<strong>CRM marker</strong><script>bad()</script>',
		];
		$columns['qa_invalid'] = [
			'label'    => 'Invalid',
			'callback' => 'missing_callable',
		];
		return $columns;
	};
	$cell_hook   = static fn( $html ) => $html . '<input onfocus="bad()">';
	$action_hook = static function ( $actions ) {
		unset( $actions['trash'] );
		$actions['crm'] = [
			'label' => 'CRM action',
			'url'   => 'https://example.test/crm',
		];
		return $actions;
	};
	add_filter( 'logical_forms_entry_list_columns', $column_hook );
	add_filter( 'logical_forms_entry_list_cell', $cell_hook );
	add_filter( 'logical_forms_entry_row_actions', $action_hook );
	set_current_screen( 'logical-forms-entries' );
	ob_start();
	$screen->render( $view );
	$html = ob_get_clean();
	remove_filter( 'logical_forms_entry_list_columns', $column_hook );
	remove_filter( 'logical_forms_entry_list_cell', $cell_hook );
	remove_filter( 'logical_forms_entry_row_actions', $action_hook );
	$assert( str_contains( $html, 'CRM marker' ) && ! str_contains( $html, 'qa_invalid' ), 'Valid custom columns render and malformed callbacks are skipped' );
	$assert( ! str_contains( $html, '<script>bad()' ) && ! str_contains( $html, 'onfocus=' ), 'Cell and callback HTML receive final passive sanitization' );
	$assert( str_contains( $html, 'CRM action' ) && ! str_contains( $html, 'class="trash"' ), 'Row action hook adds escaped links and can remove a core control' );
	$meta_hook = static function ( $boxes ) {
		$boxes['qa_crm']     = [
			'title'    => 'CRM detail QA',
			'context'  => 'side',
			'priority' => 'low',
			'callback' => static function ( $entry ) {
				echo '<p>CRM entry ' . esc_html( (string) $entry['id'] ) . '</p>';
			},
		];
		$boxes['qa_invalid'] = [
			'title'    => 'Invalid box',
			'context'  => 'side',
			'priority' => 'low',
			'callback' => 'missing_callable',
		];
		return $boxes;
	};
	add_filter( 'logical_forms_entry_detail_meta_boxes', $meta_hook );
	$_GET['entry_id'] = (string) $fresh['id'];
	$view             = $ok( $screen->load() );
	$before_read      = $ok( API::get_entry( $fresh['id'] ) );
	ob_start();
	$screen->render( $view );
	$html = ob_get_clean();
	remove_filter( 'logical_forms_entry_detail_meta_boxes', $meta_hook );
	$assert( str_contains( $html, 'CRM detail QA' ) && ! str_contains( $html, 'Invalid box' ), 'Detail registry renders valid extension box and skips invalid callbacks' );
	$assert( API::get_entry( $fresh['id'] ) === $before_read, 'Detail rendering preserves the entire saved entry record' );
	$updated_form = $ok(
		API::update_form(
			$form['id'],
			[
				'status' => 'trash',
			],
			$form['version']
		)
	);
	$view         = $ok( $screen->load() );
	$assert( $view['data']['form']['status'] === 'trash', 'Entries remain accessible with a retained trashed form definition' );
	$ok(
		API::update_form(
			$form['id'],
			[
				'status' => 'inactive',
			],
			$updated_form['version']
		)
	);
	$_GET = $old_get;

} finally {
	wp_set_current_user( $user );

	foreach ( $owned as $entry_id ) {
		$row = API::get_entry( $entry_id );

		if ( ! is_wp_error( $row ) ) {
			$row = $ok( API::trash_entry( $entry_id, $row['version'] ) );
			$ok( API::delete_entry( $entry_id, $row['version'] ) ); }
	}

	if ( is_array( $old_columns ) ) {
		update_user_meta( $user, 'lforms_entry_columns_' . $form['id'], $old_columns );
	} else {
		delete_user_meta( $user, 'lforms_entry_columns_' . $form['id'] ); }
}
file_put_contents(
	LFORMS_PATH . 'artifacts/entries-admin/integration.json',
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
