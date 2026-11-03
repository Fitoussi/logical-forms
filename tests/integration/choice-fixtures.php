<?php
/**
 * Isolated choice-field fixtures and exact owner-row preservation checks.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Actions\Configuration;
use LogicalForms\Database\Installer;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'gmwdev.local' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	exit;
}

global $wpdb;
$qa_path = LFORMS_PATH . '.cache/choices/fixtures.json';
$qa_mode = getenv( 'LFORMS_CHOICES_QA_MODE' );

/**
 * Stop on a fixture command error without operating on unrelated records.
 *
 * @param mixed $result API result.
 *
 * @return mixed Successful result.
 */
function lforms_choices_qa_ok( $result ) {
	if ( is_wp_error( $result ) ) {
		throw new RuntimeException( $result->get_error_code() . ': ' . $result->get_error_message() );
	}

	return $result;
}

if ( 'cleanup' === $qa_mode ) {
	$qa_fixture = json_decode( file_get_contents( $qa_path ), true );
	$qa_form = API::get_form( $qa_fixture['form_id'] );

	if ( is_wp_error( $qa_form ) && 'logical_forms_not_found' !== $qa_form->get_error_code() ) {
		lforms_choices_qa_ok( $qa_form );
	}

	if ( ! is_wp_error( $qa_form ) && $qa_form['title'] !== $qa_fixture['title'] ) {
		throw new RuntimeException( 'Fixture ownership mismatch; nothing removed.' );
	}

	if ( ! is_wp_error( $qa_form ) ) {
		foreach ( array_reverse( Installer::tables() ) as $qa_table ) {
			$wpdb->delete( $qa_table, [ Installer::table() === $qa_table ? 'id' : 'form_id' => $qa_form['id'] ] );
		}
	}

	wp_delete_post( $qa_fixture['page_id'], true );
	WP_Session_Tokens::get_instance( $qa_fixture['user'] )->destroy( $qa_fixture['token'] );
	$qa_preserved = 0;
	$qa_counters = [];

	foreach ( $qa_fixture['baseline'] as $qa_table => $qa_rows ) {
		foreach ( $qa_rows as $qa_row ) {
			$qa_current = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id=%d', $qa_table, $qa_row['id'] ), ARRAY_A );
			$qa_comparable = $qa_current;

			if ( Installer::table() === $qa_table && is_array( $qa_current ) && (int) $qa_current['next_field_id'] > (int) $qa_row['next_field_id'] ) {
				$qa_comparable['next_field_id'] = $qa_row['next_field_id'];
				$qa_counters[] = [
					'form_id' => $qa_row['id'],
					'before'  => $qa_row['next_field_id'],
					'after'   => $qa_current['next_field_id']
				];
			}

			if ( $qa_comparable !== $qa_row ) {
				throw new RuntimeException( 'Owner row changed: ' . $qa_table . ' #' . $qa_row['id'] );
			}

			++$qa_preserved;
		}
	}

	file_put_contents( LFORMS_PATH . 'artifacts/choices/preservation.json', wp_json_encode( [
		'preserved_rows'         => $qa_preserved,
		'concurrent_allocations' => $qa_counters
	], JSON_PRETTY_PRINT ) );
	unlink( $qa_path );
	echo 'Fixture removed; ' . $qa_preserved . ' original rows preserved; ' . count( $qa_counters ) . " concurrent allocation counters retained.\n";
	return;
}

if ( file_exists( $qa_path ) ) {
	throw new RuntimeException( 'Clean up the existing choice fixture first.' );
}

umask( 0077 );
$qa_baseline = [];

foreach ( Installer::tables() as $qa_table ) {
	$qa_baseline[ $qa_table ] = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY id', $qa_table ), ARRAY_A );
}

$qa_choices = [
	[
		'label' => 'Design & café',
		'value' => 'design'
	],
	[
		'label' => 'Customer support',
		'value' => 'support'
	],
	[
		'label' => 'Zero',
		'value' => '0'
	],
	[
		'label' => 'Unicode',
		'value' => 'Été & +#?=%'
	],
];
$qa_actions = Configuration::defaults();
$qa_actions['items'][2]['enabled'] = false;
$qa_title = 'Choices QA ' . wp_generate_uuid4();
$qa_form = lforms_choices_qa_ok(
	API::create_form(
		[
			'title'      => $qa_title,
			'status'     => 'active',
			'definition' => [
				'fields'  => [
					1 => [
						'type'     => 'select',
						'settings' => [
							'label'    => 'Service',
							'required' => true,
							'choices'  => $qa_choices,
							'defaults' => [ 'support' ]
						]
					],
					2 => [
						'type'     => 'radio',
						'settings' => [
							'label'    => 'Preference',
							'choices'  => $qa_choices,
							'defaults' => [ '0' ]
						]
					],
					3 => [
						'type'     => 'text',
						'settings' => [
							'label'    => 'Name',
							'required' => true
						]
					],
				],
				'layout'  => [
					'rows' => [
						[
							'id'     => 'qa_select',
							'fields' => [ 1 ]
						],
						[
							'id'     => 'qa_radio',
							'fields' => [ 2 ]
						],
						[
							'id'     => 'qa_name',
							'fields' => [ 3 ],
						],
					],
				],
				'actions' => $qa_actions,
			],
		]
	)
);
$qa_fixture = [
	'form_id'     => $qa_form['id'],
	'title'       => $qa_title,
	'baseline'    => $qa_baseline,
	'page_id'     => 0,
	'user'        => get_current_user_id(),
	'token'       => '',
	'cookies'     => [],
	'input_limit' => (int) ini_get( 'max_input_vars' ),
];
file_put_contents( $qa_path, wp_json_encode( $qa_fixture ) );
$qa_fixture['page_id'] = lforms_choices_qa_ok( wp_insert_post( [
	'post_title'   => $qa_title,
	'post_type'    => 'page',
	'post_status'  => 'publish',
	'post_content' => '[logical_forms id="' . $qa_form['id'] . '"][logical_forms id="' . $qa_form['id'] . '"]'
], true ) );
$qa_expiry = time() + 4 * HOUR_IN_SECONDS;
$qa_fixture['token'] = WP_Session_Tokens::get_instance( $qa_fixture['user'] )->create( $qa_expiry );
$qa_schemes = [ 'http', 'https' ];

foreach ( $qa_schemes as $qa_scheme ) {
	$qa_url = set_url_scheme( home_url( '/' ), $qa_scheme );
	$qa_fixture['cookies'][] = [
		'name'  => LOGGED_IN_COOKIE,
		'value' => wp_generate_auth_cookie( $qa_fixture['user'], $qa_expiry, 'logged_in', $qa_fixture['token'] ),
		'url'   => $qa_url
	];
	$qa_fixture['cookies'][] = [
		'name'  => 'https' === $qa_scheme ? SECURE_AUTH_COOKIE : AUTH_COOKIE,
		'value' => wp_generate_auth_cookie( $qa_fixture['user'], $qa_expiry, 'https' === $qa_scheme ? 'secure_auth' : 'auth', $qa_fixture['token'] ),
		'url'   => $qa_url
	];
}

$qa_fixture['public_url'] = get_permalink( $qa_fixture['page_id'] );
file_put_contents( $qa_path, wp_json_encode( $qa_fixture ) );
echo "Choice fixtures ready; notifications disabled.\n";
