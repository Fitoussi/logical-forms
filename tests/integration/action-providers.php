<?php
/**
 * External provider, retention, malformed storage and confirmed cleanup acceptance.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\Actions\Configuration;
use LogicalForms\Actions\Registry;
use LogicalForms\Actions\Responses;
use LogicalForms\Actions\Dispatcher;
use LogicalForms\Actions\Providers\Confirmation;
use LogicalForms\API;
use LogicalForms\Database\Installer;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'gmwdev.local' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	exit;
}

require_once WP_PLUGIN_DIR . '/logical-forms/tests/support/Fields.php';

global $wpdb;
$ledger   = LFORMS_PATH . '.cache/action-fixtures.json';
$fixture  = json_decode( file_get_contents( $ledger ), true );
$checks   = [];
$assert   = static function ( $value, $label ) use ( &$checks ): void {
	if ( ! $value ) {
		throw new RuntimeException( $label );
	}

	$checks[] = $label;
};
$ok       = static function ( $value ) {
	if ( is_wp_error( $value ) ) {
		throw new RuntimeException( $value->get_error_code() . ': ' . $value->get_error_message() );
	}

	return $value;
};
$record   = static function ( $form ) use ( &$fixture, $ledger, $ok ) {
	$form               = $ok( $form );
	$fixture['forms'][] = $form['id'];
	file_put_contents( $ledger, wp_json_encode( $fixture ) );
	return $form;
};
$registry = Registry::core();
$assert( is_wp_error( $registry->register( new Confirmation() ) ) && $registry->get( 'confirmation' ) instanceof Confirmation, 'Duplicate registration is rejected without removing the core provider' );
$bad = new class() extends Confirmation {

	/**
	 * Supply an intentionally invalid registration fixture.
	 *
	 * @return array Test metadata.
	 */
	public function definition(): array {
		$bad_values = [
			'type'      => 'qa_task',
			'area'      => 'integrations',
			'execution' => 'background',
		];

		return array_replace( parent::definition(), $bad_values );
	}
};
$assert( is_wp_error( $registry->register( $bad ) ) && null === $registry->get( 'qa_task' ), 'Unsupported task execution cannot masquerade as a response provider' );
$bad = new class() extends Confirmation {

	/**
	 * Supply an intentionally invalid registration fixture.
	 *
	 * @return array Test metadata.
	 */
	public function definition(): array {
		return array_replace(
			parent::definition(),
			[ 'type' => 'qa_bad_schema' ]
		);
	}

	/**
	 * Declare malformed metadata for a registration guard check.
	 *
	 * @param array $form Test form context.
	 *
	 * @return array Invalid test schema.
	 */
	public function settings_fields( array $form ): array {
		return [
			'unsafe' => [
				'label'      => [],
				'type'       => 'callback',
				'value_type' => 'object',
			],
		];
	}
};
$assert( is_wp_error( $registry->register( $bad ) ) && null === $registry->get( 'qa_bad_schema' ), 'Malformed provider control schemas are rejected at registration' );
require_once LFORMS_PATH . 'examples/response-action/ExampleResponse.php';
$provider = new \Acme\Forms\ExampleResponse();
$assert( true === $registry->register( $provider ), 'Opt-in external response provider registers through the shared contract' );
$fields = new \LogicalForms\Fields\Registry();
$fields->register( new \LogicalForms\Fields\Text() );
$forms                           = new \LogicalForms\Forms( new \LogicalForms\Forms\Definition( $fields, $registry ), $fields, $registry );
$actions                         = Configuration::defaults();
$actions['items'][1]['type']     = 'acme_receipt';
$actions['items'][1]['settings'] = $provider->defaults();
$form                            = $record(
	$forms->create(
		[
			'title'      => 'Actions QA External',
			'status'     => 'active',
			'definition' => [
				'fields'  => [],
				'layout'  => [
					'rows' => [],
				],
				'actions' => $actions,
			],
		]
	)
);
$service                         = new \LogicalForms\Actions\FormActions( $forms, $registry );
$form                            = $ok(
	$service->update(
		$form['id'],
		1,
		[
			'settings' => [
				'message' => 'External response works',
			],
		],
		$form['version']
	)
)['form'];
$assert( $form['definition']['actions']['items'][1]['settings']['message'] === 'External response works', 'Custom provider settings use the common versioned instance service' );
$entry    = $ok( API::create_entry( $form['id'], [], $form['version'] ) );
$public   = $forms->get_public( $form['id'] );
$context  = [
	'form_id'      => $form['id'],
	'form_version' => $form['version'],
	'origin'       => 'submission',
	'user_id'      => get_current_user_id(),
];
$response = ( new Dispatcher( $registry ) )->after_submission( $entry, $public, $context, $form['definition']['actions'] );
$assert( 'text' === $response['format'] && 'External response works' === $response['message'], 'External response returns its declared format through the same dispatcher' );
$assert( ( new Dispatcher( Registry::core() ) )->after_submission( $entry, $public, $context, $form['definition']['actions'] ) === Responses::fallback(), 'Missing external provider produces a safe generic response' );
$saved = $ok(
	API::update_form_settings(
		$form['id'],
		[
			'settings' => [
				'description' => 'Retain unavailable provider',
			],
		],
		$form['version']
	)
);
$assert( $saved['definition']['actions'] === $form['definition']['actions'], 'Unrelated General save preserves unavailable-provider configuration unchanged' );
$assert(
	is_wp_error(
		API::update_form_action(
			$form['id'],
			1,
			[
				'settings' => [
					'message' => 'Cannot edit absent provider',
				],
			],
			$saved['version']
		)
	),
	'Unavailable provider configuration cannot be edited through an unrelated catalog'
);
$raw       = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id=%d', Installer::table(), $form['id'] ), ARRAY_A );
$malformed = $saved['definition'];
$malformed['actions']['order']['confirmations'] = [
	[],
];
$wpdb->update(
	Installer::table(),
	[
		'definition' => wp_json_encode( $malformed ),
	],
	[
		'id' => $form['id'],
	]
);
$assert( is_wp_error( API::get_form( $form['id'] ) ), 'Malformed stored action identities return a controlled read error' );
$wpdb->update(
	Installer::table(),
	[
		'definition'     => $raw['definition'],
		'schema_version' => 99,
	],
	[
		'id' => $form['id'],
	]
);
$assert( is_wp_error( API::get_form( $form['id'] ) ) && $wpdb->get_var( $wpdb->prepare( 'SELECT definition FROM %i WHERE id=%d', Installer::table(), $form['id'] ) ) === $raw['definition'], 'Future formats are retained without recovery writes' );
$wpdb->update(
	Installer::table(),
	[
		'schema_version' => 3,
	],
	[
		'id' => $form['id'],
	]
);

$source   = $ok( API::get_form( $fixture['forms'][0] ) );
$form     = $record(
	API::create_form(
		[
			'title'      => 'Actions QA Field cleanup',
			'status'     => 'active',
			'definition' => $source['definition'],
		]
	)
);
$form     = $ok(
	API::update_form_action(
		$form['id'],
		1,
		[
			'settings' => [
				'mode'    => 'message',
				'format'  => 'text',
				'message' => 'Hello {field:1}',
			],
		],
		$form['version']
	)
)['form'];
$entry    = $ok(
	API::create_entry(
		$form['id'],
		[
			1 => 'Erase test value',
			2 => 'qa@example.test',
		],
		$form['version']
	)
);
$document = $form['definition'];
unset( $document['fields'][1] );
$document['layout']['rows'][0]['fields'] = [
	2,
];
$document['layout']['rows'][0]['spans']  = [
	2 => 5,
];
$saved                                   = $ok(
	API::update_form(
		$form['id'],
		[
			'definition' => $document,
		],
		$form['version'],
		[
			'confirm_delete_fields' => [
				1,
			],
		]
	)
);
$entry                                   = $ok( API::get_entry( $entry['id'] ) );
$assert( ! isset( $entry['field_values'][1] ) && $saved['definition']['actions'] === $form['definition']['actions'], 'Confirmed field erasure preserves the full confirmation configuration' );
$assert( 0 === (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE form_id=%d AND field_id=%d', Installer::index_table(), $form['id'], 1 ) ), 'Confirmed cleanup also removes the deleted field value index' );
$version        = $saved['version'];
$remove_actions = static function ( $candidate ) {
	unset( $candidate['definition']['actions'] );
	return $candidate;
};
add_filter( 'logical_forms_form_before_save', $remove_actions );
$assert(
	is_wp_error(
		API::update_form(
			$form['id'],
			[
				'title' => 'Must not erase actions',
			],
			$version
		)
	),
	'Post-filter validation also prevents silently omitted action configuration'
);
remove_filter( 'logical_forms_form_before_save', $remove_actions );
$assert( API::get_form( $form['id'] )['version'] === $version, 'A rejected extension mutation changes no form version' );
file_put_contents(
	LFORMS_PATH . 'artifacts/actions/providers.json',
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
