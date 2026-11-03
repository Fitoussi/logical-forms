<?php
/**
 * Section membership, flat values, inherited conditions and cascade cleanup.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Conditions;
use LogicalForms\Database\Installer;
use LogicalForms\Forms\Layout;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'gmwdev.local' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	exit;
}

$checks = [];
$assert = static function ( $valid, $label ) use ( &$checks ) {
	if ( ! $valid ) {
		throw new RuntimeException( $label );
	}

	$checks[] = $label;
};
$ok = static function ( $result ) {
	if ( is_wp_error( $result ) ) {
		throw new RuntimeException( $result->get_error_code() . ': ' . $result->get_error_message() );
	}

	return $result;
};
$form = $ok( API::create_form( [
	'title'  => 'Section Group QA ' . wp_generate_uuid4(),
	'status' => 'active'
] ) );
$form_id = $form['id'];

try {
	$ids = [];
	$types = [
		'text',
		'section',
		'text',
		'email',
		'section',
		'text',
	];

	foreach ( $types as $type ) {
		$result = $ok( API::add_field( $form_id, [ 'type' => $type ], [], $form['version'] ) );
		$form = $result['form'];
		$ids[] = $result['field_id'];
	}

	$source = $ids[0];
	$section = $ids[1];
	$child = $ids[2];
	$email = $ids[3];
	$other = $ids[4];
	$outside = $ids[5];
	$model = $ok( API::get_form_object( $form_id ) );
	$assert( $model->get_field( $section )->is_full_row() && $model->get_field( $section )->supports_children(), 'Section declares shared group/full-row capabilities' );
	$assert( [] === $model->get_group_fields( $section ), 'New Section starts empty' );
	$assert( is_wp_error( API::move_field( $form_id, $section, [
		'kind'  => 'beside',
		'field' => $source,
		'side'  => 'right'
	], $form['version'] ) ), 'Section cannot share a row' );
	$assert( is_wp_error( API::move_field( $form_id, $section, [
		'kind'   => 'row',
		'before' => null,
		'group'  => $other
	], $form['version'] ) ), 'Nested groups are rejected' );

	$children = [
		$child,
		$email,
	];

	foreach ( $children as $id ) {
		$result = $ok( API::move_field( $form_id, $id, [
			'kind'   => 'row',
			'before' => null,
			'group'  => $section
		], $form['version'] ) );
		$form = $result['form'];
	}

	$result = $ok( API::move_field( $form_id, $email, [
		'kind'  => 'beside',
		'field' => $child,
		'side'  => 'right'
	], $form['version'] ) );
	$form = $result['form'];
	$model = $ok( API::get_form_object( $form_id ) );
	$assert( $section === $model->get_field_parent( $child ) && null === $model->get_field_parent( $source ), 'Parent lookup distinguishes root and child fields' );
	$assert( [ $child, $email ] === array_keys( $model->get_group_fields( $section ) ), 'Group fields retain order and configured objects' );
	$assert( $ids === $model->get_field_order(), 'Visual order expands children without changing their IDs' );
	$assert( count( $form['definition']['layout']['groups'][ $section ]['rows'] ) === 1, 'Children use the ordinary shared-row grid' );
	$before = $form['definition']['layout']['groups'][ $section ];
	$result = $ok( API::move_field( $form_id, $section, [
		'kind'   => 'row',
		'before' => null
	], $form['version'] ) );
	$form = $result['form'];
	$assert( $before === $form['definition']['layout']['groups'][ $section ], 'Moving a Section retains all child rows and widths' );
	$assert( is_wp_error( API::move_field( $form_id, $child, [], $form['version'] - 1 ) ), 'Move API rejects stale edit versions' );
	$result = $ok( API::update_field( $form_id, $section, [ 'settings' => [ 'label' => '' ] ], $form['version'] ) );
	$form = $result['form'];
	$assert( '' === $form['definition']['fields'][ $section ]['settings']['label'], 'Section heading may be blank' );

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
	$result = $ok( API::update_field( $form_id, $section, [ 'conditional_logic' => $logic ], $form['version'] ) );
	$form = $result['form'];
	$model = $ok( API::get_form_object( $form_id ) );
	$resolved = $ok( Conditions::resolve( $model->get_fields(), [
		$source => 'no',
		$child  => 'forged',
		$email  => 'invalid'
	], $form ) );
	$assert( ! $resolved['visibility'][ $child ] && ! isset( $resolved['field_values'][ $child ] ), 'Inactive Section suppresses public child processing' );
	$resolved = $ok( Conditions::resolve( $model->get_fields(), [
		$source => 'yes',
		$child  => 'value'
	], $form ) );
	$assert( $resolved['visibility'][ $child ], 'Active Section restores normal child applicability' );
	$cycle = $logic;
	$cycle['rules'][0]['field'] = $child;
	$assert( is_wp_error( API::update_field( $form_id, $section, [ 'conditional_logic' => $cycle ], $form['version'] ) ), 'Parent depending on its descendant is a cycle' );
	$result = $ok( API::update_field( $form_id, $outside, [ 'conditional_logic' => $cycle ], $form['version'] ) );
	$form = $result['form'];
	$cycle['rules'][0]['field'] = $outside;
	$assert( is_wp_error( API::update_field( $form_id, $section, [ 'conditional_logic' => $cycle ], $form['version'] ) ), 'Indirect parent/child conditional cycles are rejected' );
	$result = $ok( API::update_field( $form_id, $child, [
		'settings' => [
			'visibility' => 'internal',
			'default'    => 'staff'
		],
	], $form['version'] ) );
	$form = $result['form'];
	$model = $ok( API::get_form_object( $form_id ) );
	$resolved = $ok( Conditions::resolve( $model->get_fields(), [ $source => 'no' ], $form ) );
	$assert( $resolved['visibility'][ $child ], 'Internal values remain independent of public Section visibility' );
	$result = $ok( API::update_field( $form_id, $child, [ 'settings' => [ 'visibility' => 'visible' ] ], $form['version'] ) );
	$form = $result['form'];
	$html = $ok( API::render_form( $form_id ) );
	$assert( str_contains( $html, 'logical_forms[fields][' . $email . ']' ) && str_contains( $html, 'logical-forms-' . $form_id . '-' . $email ), 'Public children retain predictable IDs and flat names' );
	$assert( substr_count( $html, 'data-field-id="' . $email . '"' ) === 1 && ! str_contains( $html, 'style=' ), 'Child markup renders once with class-based widths' );
	$manifest = Conditions::manifest( $model->get_fields(), $form['definition']['layout'] );
	$assert( str_contains( $html, 'data-group-fields' ) && $manifest[ $email ]['group_id'] === $section, 'Public group wrapper and localized inherited condition manifest are rendered' );
	$rendered = [];
	$filter = static function ( $markup, $configuration, $value, $context_form, $context ) use ( &$rendered, $form_id ) {
		if ( $context_form['id'] === $form_id ) {
			$rendered[] = $context['field_id'];
		}

		return $markup;
	};
	add_filter( 'logical_forms_field_markup', $filter, 10, 5 );

	try {
		$ok( API::render_form( $form_id ) );
	} finally {
		remove_filter( 'logical_forms_field_markup', $filter, 10 );
	}

	sort( $rendered );
	$assert( $ids === $rendered, 'Each Section and independent child passes the normal markup filter exactly once' );
	$user_id = get_current_user_id();
	wp_set_current_user( 0 );
	$assert( is_wp_error( API::move_field( $form_id, $child, [], $form['version'] ) ), 'Move API enforces the existing form permissions' );
	wp_set_current_user( $user_id );
	$bad = $form['definition'];
	$bad['layout']['rows'][0]['fields'][] = $email;
	$assert( is_wp_error( API::update_form( $form_id, [ 'definition' => $bad ], $form['version'] ) ), 'Duplicate child references are rejected' );
	$bad = $form['definition'];
	$bad['layout']['groups'][ $section ]['rows'][0]['id'] = $bad['layout']['rows'][0]['id'];
	$assert( is_wp_error( API::update_form( $form_id, [ 'definition' => $bad ], $form['version'] ) ), 'Row identities are unique across all collections' );
	$entry = $ok( API::create_entry( $form_id, [
		$source  => 'yes',
		$child   => 'retained',
		$email   => 'qa@example.com',
		$outside => 'outside'
	], $form['version'] ) );
	$assert( 'qa@example.com' === $entry['field_values'][ $email ] && ! isset( $entry['field_values'][ $section ] ), 'Entries store independent child values without a Section value' );
	$assert( is_wp_error( API::delete_field( $form_id, $section, $form['version'] ) ), 'Cascade deletion retains explicit saved-data approval' );
	$result = $ok( API::delete_field( $form_id, $section, $form['version'], [ 'confirm_delete_fields' => [ $section, $child, $email ] ] ) );
	$form = $result['form'];
	$entry = $ok( API::get_entry( $entry['id'] ) );
	$assert( ! isset( $form['definition']['fields'][ $section ], $form['definition']['fields'][ $child ], $form['definition']['fields'][ $email ] ), 'Cascade removes the group and child configurations atomically' );
	$assert( ! isset( $entry['field_values'][ $child ], $entry['field_values'][ $email ] ) && 'outside' === $entry['field_values'][ $outside ], 'Cascade prunes only removed values from entries' );
	global $wpdb;
	$count = $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE form_id=%d AND field_id IN (%d,%d)', Installer::index_table(), $form_id, $child, $email ) );
	$assert( '0' === $count, 'Cascade also cleans searchable child projections' );
	echo count( $checks ) . " Section/Group checks passed.\n";
	file_put_contents( LFORMS_PATH . '.cache/section-group/php-checks.json', wp_json_encode( $checks, JSON_PRETTY_PRINT ) );
} finally {
	global $wpdb;

	foreach ( array_reverse( Installer::tables() ) as $table ) {
		$wpdb->delete( $table, [ Installer::table() === $table ? 'id' : 'form_id' => $form_id ] );
	}
}
