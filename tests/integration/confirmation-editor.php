<?php
/**
 * Rich messages, deleted merge tags and data-only field deletion acceptance.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Actions\Responses;
use LogicalForms\Actions\Registry;
use LogicalForms\Actions\Dispatcher;
use LogicalForms\Database\Installer;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'gmwdev.local' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	exit;
}

global $wpdb;
$scope               = 'field-deletion' === getenv( 'LFORMS_ACTION_QA_SCOPE' ) ? 'field-deletion' : 'confirmation-editor';
$fixture             = json_decode( file_get_contents( LFORMS_PATH . '.cache/' . ( 'field-deletion' === $scope ? 'deletion-fixtures.json' : 'editor-fixtures.json' ) ), true );
$checks              = [];
$assert              = static function ( $condition, $label ) use ( &$checks ): void {
	if ( ! $condition ) {
		throw new RuntimeException( $label );
	}

	$checks[] = $label;
};
$ok                  = static function ( $result ) {
	if ( is_wp_error( $result ) ) {
		throw new RuntimeException( $result->get_error_code() . ': ' . $result->get_error_message() );
	}

	return $result;
};
$form                = $ok( API::get_form( $fixture['forms'][0] ) );
$settings            = [
	'mode'    => 'message',
	'format'  => 'html',
	'message' => '<h2 style="text-align: center;">Thanks {field:1}</h2><p><a href="mailto:hello@example.test">Email us</a></p><ul><li>Next step</li></ul><img src="https://example.test/thanks.png" alt="Thank you" />',
];
$settings['message'] = wp_kses_post( $settings['message'] );
$form                = $ok(
	API::update_form_action(
		$form['id'],
		1,
		[
			'settings' => $settings,
		],
		$form['version']
	)
)['form'];
$assert( $form['definition']['actions']['items'][1]['settings'] === $settings, 'Normal post HTML retains headings, alignment, lists, links and images' );
$long            = $settings;
$long['message'] = '<p>' . str_repeat( 'Rich message. ', 500 ) . '</p>';
$form            = $ok(
	API::update_form_action(
		$form['id'],
		1,
		[
			'settings' => $long,
		],
		$form['version']
	)
)['form'];
$assert( strlen( $form['definition']['actions']['items'][1]['settings']['message'] ) > 4000, 'Rich messages are not limited to the old 4000-byte textarea' );
$oversize            = $long;
$oversize['message'] = str_repeat( 'x', Responses::MAX_MESSAGE_BYTES + 1 );
$assert(
	is_wp_error(
		API::update_form_action(
			$form['id'],
			1,
			[
				'settings' => $oversize,
			],
			$form['version']
		)
	),
	'The documented rich-content bound is enforced server-side'
);

$messages = [
	'<p onclick="alert(1)">Unsafe</p>',
	'<script>alert(1)</script><p>Unsafe</p>',
	'<p><a href="javascript:alert(1)">Unsafe</a></p>',
	'<iframe src="https://example.test"></iframe>',
];

foreach ( $messages as $message ) {
	$unsafe            = $settings;
	$unsafe['message'] = $message;
	$result            = API::update_form_action(
		$form['id'],
		1,
		[
			'settings' => $unsafe,
		],
		$form['version']
	);
	$filtered          = wp_kses_post( $message );

	if ( '' === trim( wp_strip_all_tags( $filtered ) ) ) {
		$assert( is_wp_error( $result ), 'Empty executable-only content is rejected without replacing the message' );
	} else {
		$form = $ok( $result )['form'];
		$assert( $form['definition']['actions']['items'][1]['settings']['message'] === $filtered, 'Normal WordPress filtering removes executable markup before storing rich content' );
	}
}

$image = Responses::validate(
	[
		'type'    => 'message',
		'format'  => 'html',
		'message' => '<img src="https://example.test/thanks.png" alt="Thank you" />',
	]
);
$assert( ! is_wp_error( $image ), 'An image-only confirmation remains valid normal content' );
$legacy = Responses::validate(
	[
		'type'    => 'message',
		'message' => "Legacy plain text\nSecond line",
	]
);
$assert( ! is_wp_error( $legacy ) && ! isset( $legacy['format'] ), 'Existing plain-text response and receipt contracts remain readable' );
$form   = $ok(
	API::update_form_action(
		$form['id'],
		1,
		[
			'settings' => $settings,
		],
		$form['version']
	)
)['form'];
$entry  = $ok(
	API::create_entry(
		$form['id'],
		[
			1 => 'Test visitor',
			2 => 'qa@example.test',
		],
		$form['version']
	)
);
$before = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id=%d', Installer::table(), $form['id'] ), ARRAY_A );
$request = new WP_REST_Request( 'POST', '/logical-forms/v1/forms/' . $form['id'] . '/builder/deletion-impact' );
$assert( rest_do_request( $request )->get_status() === 404, 'Delete no longer has an entry-count or dependency-inspection endpoint' );
$assert( $before === $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id=%d', Installer::table(), $form['id'] ), ARRAY_A ), 'Inspection changes no form data or version' );
$blocked = API::delete_field( $form['id'], 1, $form['version'] );
$assert( is_wp_error( $blocked ) && 'logical_forms_field_deletion_confirmation' === $blocked->get_error_code(), 'The only field-deletion conflict concerns actual saved value values' );
$saved = $ok(
	API::delete_field(
		$form['id'],
		1,
		$form['version'],
		[
			'confirm_delete_fields' => [
				1,
			],
		]
	)
)['form'];
$assert( $saved['definition']['actions'] === $form['definition']['actions'], 'Deleting a used field preserves the entire confirmation configuration' );
$assert( ! isset( API::get_entry( $entry['id'] )['field_values'][1] ), 'Approved field deletion still cleans stored values' );
$public              = \LogicalForms\Loader::forms()->get_public( $saved['id'] );
$entry['field_values'][1] = 'Stale value must not appear';
$response            = ( new Dispatcher( Registry::core() ) )->after_submission( $entry, $public, [], $saved['definition']['actions'] );
$assert( $response['message'] === str_replace( '{field:1}', '', $settings['message'] ), 'A deleted field tag renders empty without replacing the surrounding rich message' );
$unknown            = $settings;
$unknown['message'] = '<p>Welcome {field:99999}. Entry {entry_id}.</p>';
$saved              = $ok(
	API::update_form_action(
		$saved['id'],
		1,
		[
			'settings' => $unknown,
		],
		$saved['version']
	)
)['form'];
$assert( $saved['definition']['actions']['items'][1]['settings'] === $unknown, 'Unavailable numeric tags do not block unrelated configuration edits' );
$assert(
	is_wp_error(
		API::update_form(
			$saved['id'],
			[
				'title' => 'Obsolete reset command',
			],
			$saved['version'],
			[
				'reset_confirmations' => [
					1,
				],
			]
		)
	),
	'An obsolete reset acknowledgement cannot reset or overwrite the message'
);
$assert( API::get_form( $saved['id'] )['version'] === $saved['version'], 'Rejected obsolete commands change no version' );
$form = $ok( API::get_form( $fixture['forms'][0] ) );
// Leave the browser fixture intact by restoring the test-owned field with its existing allocation proof.
$document                                = $form['definition'];
$document['fields'][1]                   = [
	'type'     => 'text',
	'settings' => [
		'label'    => 'Name',
		'required' => true,
	],
];
$document['layout']['rows'][0]['fields'] = [
	1,
	2,
];
$document['layout']['rows'][0]['spans']  = [
	1 => 5,
	2 => 5,
];
$form                                    = $ok(
	API::update_form(
		$form['id'],
		[
			'definition'   => $document,
			'field_tokens' => [
				1 => \LogicalForms\Forms\FieldIds::token( $form['id'], 1 ),
			],
		],
		$form['version']
	)
);
$form                                    = $ok(
	API::update_form_action(
		$form['id'],
		1,
		[
			'settings' => [
				'mode'    => 'message',
				'format'  => 'text',
				'message' => "Legacy message {field:1}\nSecond line",
			],
		],
		$form['version']
	)
)['form'];
$ok(
	API::create_entry(
		$form['id'],
		[
			1 => 'Keep until Save',
			2 => 'qa@example.test',
		],
		$form['version']
	)
);
file_put_contents(
	LFORMS_PATH . 'artifacts/' . $scope . '/integration.json',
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
