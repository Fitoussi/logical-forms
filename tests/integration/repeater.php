<?php
/**
 * Repeater ownership, canonical values, row-aware indexing and deletion tests.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Database\Installer;
use LogicalForms\Entries\FieldValues;

use function LogicalForms\Tests\javascript_fixture_path;

if ( ! defined( 'WP_CLI' ) || ( ! defined( 'LFORMS_JS_FIXTURE_ROOT' ) && 'gmwdev.local' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) ) {
	exit;
}

require_once dirname( __DIR__ ) . '/support/JavaScriptFixtures.php';

$checks = [];
$ok = static function ( $result ) {
	if ( is_wp_error( $result ) ) {
		throw new RuntimeException( $result->get_error_code() . ': ' . $result->get_error_message() . ' ' . wp_json_encode( $result->get_error_data() ) );
	}

	return $result;
};
$assert = static function ( $condition, $label ) use ( &$checks ) {
	if ( ! $condition ) {
		throw new RuntimeException( $label );
	}

	$checks[] = $label;
};
$form = $ok( API::create_form( [
	'title'  => 'Repeater QA',
	'status' => 'active'
] ) );
$form_id = $form['id'];
$original_cookie = $_COOKIE[ LogicalForms\Submissions\Browser::COOKIE ] ?? null;

try {
	// Real submission coverage must never send QA notifications.
	$definition = $form['definition'];

	foreach ( $definition['actions']['items'] as &$action ) {
		if ( 'notifications' === $action['area'] ) {
			$action['enabled'] = false;
		}
	}

	unset( $action );
	$form = $ok( API::update_form( $form_id, [ 'definition' => $definition ], $form['version'] ) );
	$ids = [];
	$types = [ 'repeater', 'text', 'number', 'name', 'checkboxes' ];

	foreach ( $types as $type ) {
		$result = $ok( API::add_field( $form_id, [ 'type' => $type ], [], $form['version'] ) );
		$form = $result['form'];
		$ids[ $type ] = $result['field_id'];
	}

	$parent = $ids['repeater'];
	$text = $ids['text'];
	$number = $ids['number'];
	$child_types = [ 'text', 'number', 'name', 'checkboxes' ];

	foreach ( $child_types as $type ) {
		$result = $ok( API::move_field( $form_id, $ids[ $type ], [
			'kind'   => 'row',
			'before' => null,
			'group'  => $parent
		], $form['version'] ) );
		$form = $result['form'];
	}

	$result = $ok( API::update_field( $form_id, $text, [ 'settings' => [ 'required' => true ] ], $form['version'] ) );
	$form = $result['form'];
	$row = static function ( $id, $label, $quantity ) use ( $ids ) {
		return [
			'id'     => $id,
			'fields' => [
				$ids['text']       => $label,
				$ids['number']     => $quantity,
				$ids['name']       => [
					'first' => 'Ada',
					'last'  => 'Lovelace'
				],
				$ids['checkboxes'] => [ 'first', 'third' ]
			]
		];
	};
	$values = [ $parent => [ 'rows' => [ $row( '1', 'Alpha', '10' ), $row( '3', 'Beta', '20' ) ] ] ];
	$prepared = $ok( FieldValues::prepare( LogicalForms\Loader::fields(), $values, $form, false, true ) );
	$browser = [];

	foreach ( $values[ $parent ]['rows'] as $item ) {
		$browser[ $item['id'] ] = [ '_row' => $item['id'] ] + $item['fields'];
	}

	$model = $ok( API::get_form_object( $form_id ) );
	$repeater = $model->get_field( $parent );
	$assert( $ok( $repeater->normalize_value( $browser ) ) === $values[ $parent ], 'Compact numeric browser names normalize to the canonical saved collection' );
	$reordered = [
		3 => $browser[3],
		1 => $browser[1]
	];
	$assert( array_column( $ok( $repeater->normalize_value( $reordered ) )['rows'], 'id' ) === [ '3', '1' ], 'Browser insertion order is preserved independently of numeric identity' );
	$assert( is_wp_error( $repeater->normalize_value( [ 1 => [ '_row' => '2' ] ] ) ), 'Mismatched empty-row markers are rejected' );
	$assert( is_wp_error( $repeater->normalize_value( [ 0 => [ '_row' => '0' ] ] ) ), 'Zero row identities are rejected' );
	$assert( $ok( $repeater->normalize_value( [ 9 => [ '_row' => '9' ] ] ) )['rows'][0]['fields'] === [], 'A numeric marker retains otherwise empty rows' );
	$preview = $repeater->render_input( [], [], [ 'surface' => 'builder_preview' ] );
	$assert( str_contains( $preview, 'disabled data-repeater-preview-add' ) && str_contains( $preview, 'disabled data-repeater-preview-remove' ), 'Builder sample controls are present and cannot create saved children' );
	$assert( array_keys( $prepared['field_values'] ) === [ $parent ], 'Only the parent collection is stored at the entry root' );
	$assert( $prepared['values'][ $text ][1]['row_path'] === $parent . '/3', 'Each child descriptor retains its row identity' );
	$entry = $ok( API::create_entry( $form_id, $values, $form['version'] ) );
	$assert( count( $entry['field_values'][ $parent ]['rows'] ) === 2, 'One entry stores both repeating rows' );
	$formatter = new LogicalForms\Admin\Entries\Display( LogicalForms\Loader::fields() );
	$detail_context = [
		'field_id' => $parent,
		'surface'  => 'detail',
	];
	$cards = $formatter->value( $entry['field_values'][ $parent ], $form['definition']['fields'][ $parent ], $entry, $form, $detail_context );
	$assert( str_contains( $cards, '<ol class="logical-forms-entry-repeater">' ), 'Passive display sanitizing retains the row-card styling hook' );
	$assert( substr_count( $cards, 'class="logical-forms-entry-repeater-values"' ) === 2, 'Entry details render one mini card per saved repetition' );
	$assert( str_contains( $cards, 'class="logical-forms-entry-repeater-label">Row 1<' ) && str_contains( $cards, 'class="logical-forms-entry-repeater-label">Row 2<' ), 'Repeater cards display sequential row labels' );
	$assert( str_contains( $cards, '<dt>Text</dt><dd>Alpha</dd>' ) && strpos( $cards, 'Alpha' ) < strpos( $cards, 'Beta' ), 'Each child label and value are separate and preserve row order' );
	$assert( str_contains( $cards, 'logical-forms-entry-input-values' ) && str_contains( $cards, 'Ada' ), 'Repeated compound children retain their ordinary detail formatter' );
	$summary = $formatter->value( $entry['field_values'][ $parent ], $form['definition']['fields'][ $parent ], $entry, $form, array_replace( $detail_context, [ 'surface' => 'list' ] ) );
	$assert( ! str_contains( $summary, 'logical-forms-entry-repeater' ) && str_contains( $summary, 'Text: Alpha' ), 'List summaries keep their existing compact formatting' );
	$unsafe = [
		'rows' => [
			[
				'id'     => '8',
				'fields' => [ 999 => '<script>unsafe</script>' ],
			],
		],
	];
	$fallback = $formatter->value( $unsafe, $form['definition']['fields'][ $parent ], $entry, $form, $detail_context );
	$assert( str_contains( $fallback, '<dt>#999</dt>' ) && str_contains( $fallback, '&lt;script&gt;' ) && ! str_contains( $fallback, '<script>' ), 'Unavailable children retain escaped values and a field-ID label' );
	$empty = $formatter->value( [ 'rows' => [] ], $form['definition']['fields'][ $parent ], $entry, $form, $detail_context );
	$assert( str_contains( $empty, 'Empty value' ) && ! str_contains( $empty, '<ol' ), 'Empty repeater details use the existing empty-value notice' );
	$clauses = [
		[
			'field' => $text,
			'value' => 'Alpha'
		],
		[
			'field' => $number,
			'value' => '20',
			'type'  => 'number'
		],
	];
	$query = [
		'form_id'     => $form_id,
		'field_query' => [
			'relation' => 'AND',
			'clauses'  => $clauses
		]
	];
	$assert( $ok( API::query_entries( $query ) )['total'] === 1, 'Ordinary queries may match separate rows' );
	$query['field_query']['row_scope'] = $parent;
	$assert( $ok( API::query_entries( $query ) )['total'] === 0, 'Same-row search does not combine different rows' );
	$query['field_query']['clauses'][1]['value'] = '10';
	$assert( $ok( API::query_entries( $query ) )['total'] === 1, 'Same-row text and numeric search matches the correct row' );
	$bad = $values;
	$bad[ $parent ]['rows'][1]['fields'][ $text ] = '';
	$error = FieldValues::prepare( LogicalForms\Loader::fields(), $bad, $form, false, true );
	$assert( is_wp_error( $error ) && isset( $error->get_error_data()['fields'][ $parent ]['rows']['3'][ $text ] ), 'Required errors identify the exact row and child' );
	$bad = $values;
	$bad[ $parent ]['rows'][1]['id'] = '1';
	$assert( is_wp_error( API::create_entry( $form_id, $bad, $form['version'] ) ), 'Duplicate row identities are rejected' );
	$assert( is_wp_error( API::create_entry( $form_id, [ $text => 'forged' ] + $values, $form['version'] ) ), 'Repeated children cannot be forged at the entry root' );
	$assert( is_wp_error( API::update_field( $form_id, $text, [ 'settings' => [ 'unique' => true ] ], $form['version'] ) ), 'Unsupported per-child uniqueness is rejected visibly' );
	$html = $ok( API::render_form( $form_id ) );
	file_put_contents( javascript_fixture_path( '.cache/repeater/initial.html' ), $html );
	$assert( str_contains( $html, 'data-repeater-template' ) && str_contains( $html, '[1][' . $text . ']' ), 'PHP renders initial rows and an inert add-row template' );
	$assert( str_contains( $html, '-' . $text . '-1' ), 'Child DOM IDs retain form and field identity plus the row' );
	$assert( substr_count( $html, 'data-repeater-add hidden' ) === 2 && substr_count( $html, 'data-repeater-remove hidden' ) === 2, 'PHP supplies both row actions on initial and template rows' );
	$_COOKIE[ LogicalForms\Submissions\Browser::COOKIE ] = bin2hex( random_bytes( 32 ) );
	$request = $ok( LogicalForms\Submissions\Browser::issue( $form ) );
	$request['complete'] = $request['token'];
	$request['website'] = '';
	$accepted = $ok( LogicalForms\Loader::submissions()->submit( $request, [ $parent => $reordered ] ) );
	global $wpdb;
	$submitted = $wpdb->get_var( $wpdb->prepare( 'SELECT field_values FROM %i WHERE form_id=%d AND origin=%s ORDER BY id DESC LIMIT 1', Installer::entries_table(), $form_id, 'submission' ) );
	$submitted = json_decode( $submitted, true );
	$assert( $accepted['accepted'] && array_column( $submitted[ $parent ]['rows'], 'id' ) === [ '3', '1' ], 'Submission fingerprinting leaves ordered browser row values intact' );
	$tag = LogicalForms\MergeTags\Resolver::value( 'field:' . $parent, $entry, $form );
	$assert( str_contains( $tag, 'Alpha' ) && str_contains( $tag, 'Beta' ), 'Whole-repeater merge tags format every saved row' );
	$values[ $parent ]['rows'] = [ $row( '3', 'Gamma', '30' ) ];
	$entry = $ok( API::update_entry( $entry['id'], [ 'field_values' => $values ], $entry['version'], $form['version'] ) );
	$assert( count( $entry['field_values'][ $parent ]['rows'] ) === 1, 'Entry updates replace and reindex the collection atomically' );
	$column = LogicalForms\MergeTags\Resolver::value( 'field:' . $text, $entry, $form );
	$assert( 'Gamma' === $column, 'Child merge tags format the ordered repeated column' );
	$formatter = new LogicalForms\Admin\Entries\Display( LogicalForms\Loader::fields() );
	$assert( ! $formatter->is_empty( $entry['field_values'][ $parent ], $form['definition']['fields'][ $parent ], $form, $parent ), 'Entry details recognize a populated repeater' );
	$display = $formatter->value( $entry['field_values'][ $parent ], $form['definition']['fields'][ $parent ], $entry, $form, [
		'field_id' => $parent,
		'surface'  => 'detail'
	] );
	$assert( str_contains( $display, 'Gamma' ), 'Entry details format configured child values rather than raw JSON' );
	$mail = new LogicalForms\Actions\Providers\Email( [ 'settings' => ( new LogicalForms\Actions\Providers\Email() )->defaults() ] );
	$payload = $ok( $mail->prepare( $entry, $form ) );
	$assert( 1 === substr_count( $payload['message'], 'Gamma' ), 'Notification all_fields includes the repeated collection once without sending mail' );
	$hook_rows = [];
	$filter = static function ( $result, $value, $field, $context_form, $context ) use ( &$hook_rows, $form_id ) {
		if ( $context_form['id'] === $form_id && isset( $context['row_path'] ) ) $hook_rows[] = $context['row_path'];
		return $result;
	};
	add_filter( 'logical_forms_field_validation', $filter, 10, 5 );

	try {
		$ok( FieldValues::prepare( LogicalForms\Loader::fields(), $values, $form, false, true ) );
	} finally {
		remove_filter( 'logical_forms_field_validation', $filter, 10 );
	}

	$assert( count( $hook_rows ) === 4 && count( array_unique( $hook_rows ) ) === 1, 'Normal child validation hooks receive the exact repeater row path' );
	$copy_ids = [];
	$tokens = [];
	$copy = $form['definition'];

	foreach ( $ids as $original ) {
		$request = new WP_REST_Request( 'POST', '/logical-forms/v1/forms/' . $form_id . '/builder/fields' );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( wp_json_encode( [
			'version' => $form['version'],
			'field'   => $copy['fields'][ $original ]
		] ) );
		$response = rest_do_request( $request );
		$data = $response->get_data();
		$assert( 201 === $response->get_status(), 'Authenticated builder allocates a copied ' . $copy['fields'][ $original ]['type'] );
		$copy_ids[ $original ] = $data['field_id'];
		$tokens[ $data['field_id'] ] = $data['token'];
		$copy['fields'][ $data['field_id'] ] = $data['field'];
	}

	$copy_parent = $copy_ids[ $parent ];
	$copy_rows = [];

	foreach ( $copy['layout']['groups'][ $parent ]['rows'] as $position => $row_layout ) {
		$copied_row = [
			'id'     => 'repeater_copy_' . $position,
			'fields' => [],
			'spans'  => []
		];

		foreach ( $row_layout['fields'] as $original ) {
			$copied_row['fields'][] = $copy_ids[ $original ];
			$copied_row['spans'][ $copy_ids[ $original ] ] = $row_layout['spans'][ $original ];
		}

		$copy_rows[] = $copied_row;
	}

	$copy['layout']['groups'][ $copy_parent ] = [ 'rows' => $copy_rows ];
	$copy['layout']['rows'][] = [
		'id'     => 'repeater_copy_parent',
		'fields' => [ $copy_parent ],
		'spans'  => [ $copy_parent => 12 ]
	];
	$held_version = $form['version'];
	$form = $ok( API::update_form( $form_id, [
		'definition'   => $copy,
		'field_tokens' => $tokens
	], $held_version ) );
	$assert( count( $ok( API::get_form_object( $form_id ) )->get_group_fields( $copy_parent ) ) === 4, 'A copied group saves with independent numeric child identities and retained grid' );
	$assert( is_wp_error( API::update_form( $form_id, [ 'definition' => $copy ], $held_version ) ), 'Copied group saves retain optimistic version checks' );
	$result = $ok( API::delete_field( $form_id, $copy_parent, $form['version'] ) );
	$form = $result['form'];
	$extra_types = [ 'email', 'phone', 'url', 'date', 'time', 'radio', 'multiselect', 'address', 'consent', 'slider', 'rating', 'hidden', 'paragraph', 'select', 'image_choices' ];

	foreach ( $extra_types as $type ) {
		$configuration = [ 'type' => $type ];

		if ( 'consent' === $type ) $configuration['settings'] = [ 'required' => false ];
		$result = $ok( API::add_field( $form_id, $configuration, [
			'kind'   => 'row',
			'before' => null,
			'group'  => $parent
		], $form['version'] ) );
		$form = $result['form'];
		$ids[ $type ] = $result['field_id'];
	}

	$values[ $parent ]['rows'][0]['fields'] += [
		$ids['email']       => 'qa@example.test',
		$ids['date']        => [
			'year'  => '2028',
			'month' => '2',
			'day'   => '29'
		],
		$ids['time']        => [
			'hour'   => '13',
			'minute' => '30'
		],
		$ids['multiselect'] => [ 'first', 'third' ],
		$ids['slider']      => '10'
	];
	$prepared = $ok( FieldValues::prepare( LogicalForms\Loader::fields(), $values, $form, false, true ) );
	$assert( $prepared['field_values'][ $parent ]['rows'][0]['fields'][ $ids['date'] ] === '2028-02-29', 'Repeated Date parts retain canonical scalar storage' );
	$assert( $prepared['field_values'][ $parent ]['rows'][0]['fields'][ $ids['time'] ] === '13:30', 'Repeated Time parts retain canonical scalar storage' );
	$assert( count( $prepared['values'][ $ids['multiselect'] ] ) === 2 && $prepared['values'][ $ids['multiselect'] ][1]['ordinal'] === 1, 'Selection ordinals remain separate from repeater row paths' );
	$assert( is_wp_error( API::add_field( $form_id, [ 'type' => 'file_upload' ], [
		'kind'   => 'row',
		'before' => null,
		'group'  => $parent
	], $form['version'] ) ), 'Unsupported File Upload children fail without changing the form' );
	$invalid_counts = [
		'initial_rows' => '3',
		'max_rows'     => '2'
	];
	$assert( is_wp_error( API::update_field( $form_id, $parent, [ 'settings' => $invalid_counts ], $form['version'] ) ), 'Contradictory row limits fail before saving' );
	$too_many = $values;
	$too_many[ $parent ]['rows'] = [];

	for ( $index = 1; $index <= 11; ++$index ) $too_many[ $parent ]['rows'][] = $row( (string) $index, 'Limit', '1' );
	$assert( is_wp_error( FieldValues::prepare( LogicalForms\Loader::fields(), $too_many, $form ) ), 'PHP enforces maximum rows independently of Add button state' );
	$assert( is_wp_error( FieldValues::prepare( LogicalForms\Loader::fields(), [ $parent => [ 'rows' => [] ] ], $form ) ), 'PHP enforces the minimum row count' );
	$definition = $form['definition'];
	$definition['fields'][ $text ]['conditional_logic'] = [
		'enabled'  => true,
		'action'   => 'show',
		'relation' => 'all',
		'rules'    => [
			[
				'field'    => $number,
				'input'    => '',
				'operator' => 'is',
				'value'    => '1'
			],
		],
	];
	$saved_definition = $form['definition'];
	$form = $ok( API::update_form( $form_id, [ 'definition' => $definition ], $form['version'] ) );
	$assert( $form['definition']['fields'][ $text ]['conditional_logic']['enabled'], 'Row-scoped child logic is accepted without changing field identities' );
	$form = $ok( API::update_form( $form_id, [ 'definition' => $saved_definition ], $form['version'] ) );
	$result = $ok( API::add_field( $form_id, [ 'type' => 'text' ], [], $form['version'] ) );
	$form = $result['form'];
	$source = $result['field_id'];
	$logic = [
		'enabled'  => true,
		'action'   => 'show',
		'relation' => 'all',
		'rules'    => [
			[
				'field'    => $source,
				'input'    => '',
				'operator' => 'is',
				'value'    => 'yes'
			],
		],
	];
	$result = $ok( API::update_field( $form_id, $parent, [ 'conditional_logic' => $logic ], $form['version'] ) );
	$form = $result['form'];
	$model = $ok( API::get_form_object( $form_id ) );
	$validation = [];

	foreach ( $model->get_fields() as $id => $configured ) {
		$validation[ $id ] = $configured->get_validation_options();
	}

	file_put_contents( javascript_fixture_path( '.cache/repeater/conditions.html' ), $ok( API::render_form( $form_id ) ) );
	file_put_contents( javascript_fixture_path( '.cache/repeater/conditions.json' ), wp_json_encode( [
		'form_id'    => $form_id,
		'source'     => $source,
		'fields'     => LogicalForms\Conditions::manifest( $model->get_fields(), $form['definition']['layout'] ),
		'validation' => $validation,
		'defaults'   => LogicalForms\Fields\Field::validation_defaults(),
	] ) );
	$hidden = $ok( LogicalForms\Conditions::resolve( $model->get_fields(), $values + [ $source => 'no' ], $form ) );
	$assert( ! $hidden['visibility'][ $parent ] && ! isset( $hidden['field_values'][ $parent ] ), 'Whole-repeater conditions omit the entire inactive collection' );
	$visible = $ok( LogicalForms\Conditions::resolve( $model->get_fields(), $values + [ $source => 'yes' ], $form ) );
	$assert( $visible['visibility'][ $parent ] && isset( $visible['field_values'][ $parent ] ), 'Whole-repeater conditions restore normal row processing' );
	$action_logic = $logic;
	unset( $action_logic['action'] );
	$action_logic['rules'][0]['field'] = $text;
	$assert( is_wp_error( API::add_form_action( $form_id, [
		'type'              => 'confirmation',
		'name'              => 'Invalid child source',
		'conditional_logic' => $action_logic
	], $form['version'] ) ), 'Actions cannot silently compare a repeated child as a scalar' );
	$logic['enabled'] = false;
	$result = $ok( API::update_field( $form_id, $parent, [ 'conditional_logic' => $logic ], $form['version'] ) );
	$form = $result['form'];
	$result = $ok( API::delete_field( $form_id, $source, $form['version'] ) );
	$form = $result['form'];
	$result = $ok( API::delete_field( $form_id, $text, $form['version'], [ 'confirm_delete_fields' => [ $text ] ] ) );
	$form = $result['form'];
	$entry = $ok( API::get_entry( $entry['id'] ) );
	$assert( ! isset( $entry['field_values'][ $parent ]['rows'][0]['fields'][ $text ] ) && isset( $entry['field_values'][ $parent ]['rows'][0]['fields'][ $number ] ), 'Deleting one child removes only that saved column and preserves sibling values' );
	unset( $ids['text'] );
	$result = $ok( API::delete_field( $form_id, $parent, $form['version'], [ 'confirm_delete_fields' => array_values( $ids ) ] ) );
	$assert( ! $result['form']['definition']['fields'], 'Deleting the group also deletes its configured children' );
	$entry = $ok( API::get_entry( $entry['id'] ) );
	$assert( ! $entry['field_values'], 'Cascade removes the saved collection and projections' );
	echo count( $checks ) . " Repeater checks passed.\n";
	file_put_contents( javascript_fixture_path( '.cache/repeater/php-checks.json' ), wp_json_encode( $checks, JSON_PRETTY_PRINT ) );
} finally {
	global $wpdb;

	if ( null === $original_cookie ) {
		unset( $_COOKIE[ LogicalForms\Submissions\Browser::COOKIE ] );
	} else {
		$_COOKIE[ LogicalForms\Submissions\Browser::COOKIE ] = $original_cookie;
	}

	foreach ( array_reverse( Installer::tables() ) as $table ) {
		if ( false === $wpdb->delete( $table, [ Installer::table() === $table ? 'id' : 'form_id' => $form_id ] ) ) {
			throw new RuntimeException( 'Cannot remove the Repeater fixture for form ' . $form_id );
		}
	}
}
