<?php
/**
 * Exercise the registered form tab with a standalone plugin in local WordPress.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\Admin\Forms\Settings\FormSettings;
use LogicalForms\Admin\Forms\Workspace;
use LogicalForms\Admin\Dashboard\UI\Controls;
use LogicalForms\API;
use LogicalForms\Database\Installer;
use LogicalForms\Forms\Settings;
use LogicalForms\Forms\SettingsRegistry;
use LogicalForms\Settings\Schema;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'gmwdev.local' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	exit;
}

global $wpdb;
$phase   = $args[0] ?? '';
$id      = (int) ( $args[1] ?? 0 );
$slug    = 'lforms_geo_example';
$title   = 'QA extension settings ' . wp_generate_uuid4();
$checks  = 0;
$assert  = static function ( bool $passed, string $message ) use ( &$checks ): void {
	if ( ! $passed ) {
		throw new RuntimeException( $message );
	}

	++$checks;
};
$ok      = static function ( $result ) {
	if ( is_wp_error( $result ) ) {
		throw new RuntimeException( $result->get_error_code() . ': ' . $result->get_error_message() );
	}

	return $result;
};
$native_settings = static function (): array {
	$settings = [];

	foreach ( Settings::general()['sections'] as $section ) {
		foreach ( $section['fields'] as $key => $field ) {
			if ( empty( $field['form_record'] ) ) {
				$settings[ $key ] = (string) ( is_bool( $field['default'] ) ? (int) $field['default'] : $field['default'] );
			}
		}
	}

	return $settings;
};
$cleanup = static function ( int $target ) use ( $wpdb ): void {
	$form = API::get_form( $target );

	if ( ! is_wp_error( $form ) && str_starts_with( $form['title'], 'QA extension settings ' ) ) {
		$wpdb->delete( Installer::table(), [ 'id' => $target ] );
	}
};

try {
	if ( 'enabled' === $phase ) {
		$tab = SettingsRegistry::get( $slug );
		$assert( is_array( $tab ), 'The example plugin registered during WordPress init.' );
		$assert( 1 === did_action( 'logical_forms_register_addons' ), 'The add-on registration hook ran once.' );
		$assert( is_wp_error( SettingsRegistry::register( $slug, [ $slug => $tab ] ) ), 'Duplicate owners are rejected.' );
		$assert( is_wp_error( SettingsRegistry::register( 'pagination', [ $slug => $tab ] ) ), 'Core settings keys cannot be registered as custom group slugs.' );
		$assert( is_wp_error( SettingsRegistry::register( 'qa_core', [ 'appearance' => $tab ] ) ), 'Custom screens are reserved.' );
		$display = SettingsRegistry::get( 'general' )['sections']['display']['fields'];
		$assert( $slug === ( $display['enabled']['owner'] ?? null ) && ! isset( $display[ $slug . ':enabled' ] ) && ! isset( $display['enabled']['key'] ), 'The add-on contributes to General under the same settings owner as its own tab.' );
		$assert( 1 === did_filter( 'logical_forms_form_settings_declarations' ), 'The declarations filter ran once during registration.' );
		$restricted = [
			'general' => [
				'sections' => [
					'display' => [
						'fields' => [
							'enabled' => [
								'label'      => 'Restricted setting',
								'type'       => 'toggle',
								'value_type' => 'boolean',
								'default'    => false,
							],
						],
					],
				],
			],
		];
		$assert( is_wp_error( SettingsRegistry::register( 'qa_restricted', $restricted, 'do_not_allow' ) ), 'A second owner cannot reuse a contributed setting key.' );
		$fields = $restricted['general']['sections']['display']['fields'];
		$restricted['general']['sections']['display']['fields'] = [ 'qa_restricted_enabled' => $fields['enabled'] ];
		$ok( SettingsRegistry::register( 'qa_restricted', $restricted, 'do_not_allow' ) );
		$form = $ok(
			API::create_form(
				[
					'title'      => $title,
					'definition' => [
						'fields' => [
							1 => [
								'type'     => 'number',
								'settings' => [ 'label' => 'Other field' ],
							],
						],
						'layout' => [
							'rows' => [
								[
									'id'     => 'qa_number',
									'fields' => [ 1 ],
								],
							],
						],
					],
				]
			)
		);
		$id   = $form['id'];
		$form = $ok( API::get_form( $id ) );

		require_once ABSPATH . 'wp-admin/includes/admin.php';
		set_current_screen( 'logical-forms-forms' );
		$_GET = [
			'view'    => 'settings',
			'section' => $slug,
			'form_id' => (string) $id,
		];
		$_SERVER['REQUEST_METHOD'] = 'GET';
		$workspace = new Workspace();
		$view      = $ok( $workspace->load() );
		$assert( 'inherit' === $ok( SettingsRegistry::values( $slug, $form ) )['provider'], 'The registry supplies native defaults.' );

		ob_start();
		$workspace->render( $view, new Controls( [ 'prefix' => LFORMS_SLUG ] ) );
		$html = ob_get_clean();
		$assert( str_contains( $html, 'name="settings[lforms_geo_example][provider]"' ) && ! str_contains( $html, 'name="settings[lforms_geo_example][enabled]"' ), 'The dedicated tab renders only its declared controls.' );
		$assert( str_contains( $html, 'data-setting-control="radio"' ) && str_contains( $html, 'name="settings[lforms_geo_example][geo_example_map_layers][]"' ) && str_contains( $html, ' multiple' ), 'The dedicated tab renders the shared radio and multi-select controls.' );
		$assert( str_contains( $html, 'aria-current="page">Geolocation' ) && strpos( $html, '>Appearance</a>' ) < strpos( $html, '>Geolocation</a>' ) && strpos( $html, '>Geolocation</a>' ) < strpos( $html, '>Confirmations</a>' ), 'The requested sidebar position and current link are applied.' );
		$geocoder_setting = 'geo_example_form_geocoder';
		$assert( str_contains( $html, '>No geocoder</option>' ) && 0 === $ok( SettingsRegistry::values( $slug, $form ) )[ $geocoder_setting ], 'An empty Geocoder list renders the custom label with the existing neutral value.' );
		$render_default = static function ( array $view ) use ( $workspace, $geocoder_setting ): string {
			unset( $view['data']['sections']['map']['fields'][ $geocoder_setting ]['empty_option_label'] );
			ob_start();
			$workspace->render( $view, new Controls( [ 'prefix' => LFORMS_SLUG ] ) );
			return ob_get_clean();
		};
		$assert( str_contains( $render_default( $view ), '>No choices available</option>' ), 'An empty list still uses the translated fallback when no label is supplied.' );

		$editor = new FormSettings( $slug );
		$input  = [
			'form_id'  => (string) $id,
			'version'  => (string) $form['version'],
			'complete' => '1',
			'nonce'    => wp_create_nonce( 'lforms_' . $slug . ':' . $id ),
			'settings' => [
				$slug => [
					'provider'               => 'unsupported',
					$geocoder_setting        => '0',
					'geo_example_map_layers' => [ 'roads' ],
				],
			],
		];
		$assert( is_wp_error( $editor->process( $input, $id ) ), 'The writer rejects undeclared provider choices.' );
		$assert( $form === $ok( API::get_form( $id ) ), 'An invalid save leaves the record intact.' );
		$input['settings'][ $slug ]['provider'] = 'osm';
		$input['settings'][ $slug ]['geo_example_map_layers'] = [ 'unknown' ];
		$assert( is_wp_error( $editor->process( $input, $id ) ) && $form === $ok( API::get_form( $id ) ), 'The native writer rejects a forged multi-select option.' );
		$input['settings'][ $slug ]['geo_example_map_layers'] = [ 'roads' ];
		$input['settings'][ $slug ][ $geocoder_setting ] = '1';
		$result = $editor->process( $input, $id );
		$assert( is_wp_error( $result ) && isset( $result->get_error_data()['fields'][ $geocoder_setting ] ), 'A forged selection in the empty list receives a field error.' );
		$input['settings'][ $slug ][ $geocoder_setting ] = '0';
		$assert( is_wp_error( $editor->process( array_replace( $input, [ 'nonce' => wp_create_nonce( 'lforms_general:' . $id ) ] ), $id ) ), 'A different tab nonce cannot save.' );
		$assert( is_wp_error( $editor->process( array_replace( $input, [ 'form_id' => '0' ] ), $id ) ), 'A mismatched form ID cannot save.' );
		$saved  = $ok( $editor->process( $input, $id ) );
		$result = $editor->process( $input, $id );
		$assert( is_wp_error( $result ) && 'logical_forms_conflict' === $result->get_error_code(), 'A stale editor cannot overwrite the saved settings.' );
		$assert( 'osm' === $ok( SettingsRegistry::values( $slug, $saved ) )['provider'], 'Extensions can read validated effective values.' );
		$assert( 'osm' === $ok( $editor->load() )['data']['values'][ $slug ]['provider'], 'Reload reads the saved choice.' );
		$assert( [ 'roads' ] === $ok( $editor->load() )['data']['values'][ $slug ]['geo_example_map_layers'], 'Reload returns the saved multi-select list.' );

		$_GET['section'] = 'general';
		$view = $ok( $workspace->load() );
		ob_start();
		$workspace->render( $view, new Controls( [ 'prefix' => LFORMS_SLUG ] ) );
		$html = ob_get_clean();
		$assert( strpos( $html, '>Display</h2>' ) < strpos( $html, '>Enable geolocation</' ) && strpos( $html, '>Enable geolocation</' ) < strpos( $html, '>Layout</h2>' ), 'The toggle renders inside Display in declaration order.' );
		$assert( strpos( $html, '>Submission</h2>' ) < strpos( $html, '>Geolocation</h2>' ) && strpos( $html, '>Geolocation</h2>' ) < strpos( $html, '>CSS classes</h2>' ), 'The contributed section uses its declared priority.' );
		$assert( str_contains( $html, 'name="settings[lforms_geo_example][location_label]"' ) && ! str_contains( $html, 'name="settings[lforms_geo_example][provider]"' ), 'General renders both of its contributed settings only.' );
		$assert( ! str_contains( $html, 'Restricted setting' ), 'A contribution is hidden when its owner capability is unavailable.' );

		$native                = $native_settings();
		$native['description'] = 'General and extension values save together.';
		$general               = new FormSettings();
		$general_input         = [
			'form_id'  => (string) $id,
			'version'  => (string) $saved['version'],
			'complete' => '1',
			'nonce'    => wp_create_nonce( 'lforms_general:' . $id ),
			'title'    => $title,
			'status'   => 'active',
			'settings' => $native + [
				$slug => [
					'enabled'        => '1',
					'location_label' => str_repeat( 'a', 81 ),
				],
			],
		];
		$result = $general->process( $general_input, $id );
		$errors = is_wp_error( $result ) ? $result->get_error_data() : [];
		$assert( $slug === ( $errors['settings_owner'] ?? null ) && isset( $errors['fields']['location_label'] ), 'Invalid contributed text reports a keyed error for the correct owner.' );
		$assert( $saved === $ok( API::get_form( $id ) ), 'An invalid contribution leaves core and extension values intact.' );

		$general_input['settings'][ $slug ]['location_label'] = 'Pickup location';
		$general_input['settings']['qa_restricted']          = [ 'qa_restricted_enabled' => '1' ];
		$assert( is_wp_error( $general->process( $general_input, $id ) ), 'A forged contribution for an inaccessible owner cannot be saved.' );
		unset( $general_input['settings']['qa_restricted'] );
		$general_input['settings'][ $slug ]['provider']       = 'google';
		$assert( is_wp_error( $general->process( $general_input, $id ) ), 'General rejects injection of a setting from another tab.' );
		unset( $general_input['settings'][ $slug ]['provider'] );
		$saved  = $ok( $general->process( $general_input, $id ) );
		$values = $ok( SettingsRegistry::values( $slug, $saved ) );
		$assert( true === $values['enabled'] && 'Pickup location' === $values['location_label'] && 'osm' === $values['provider'], 'General saves typed values and preserves the dedicated tab choice.' );
		$assert( $native['description'] === $saved['definition']['settings']['description'], 'Native General data saves in the same versioned update.' );
		$assert( 'Pickup location' === $ok( $general->load() )['data']['values'][ $slug ]['location_label'], 'Reload reads the General contribution.' );

		$input['version']                        = (string) $saved['version'];
		$input['settings'][ $slug ]['provider'] = 'google';
		$saved = $ok( $editor->process( $input, $id ) );
		$values = $ok( SettingsRegistry::values( $slug, $saved ) );
		$assert( true === $values['enabled'] && 'Pickup location' === $values['location_label'] && 'google' === $values['provider'], 'Saving the dedicated tab preserves the owner’s General values.' );
		$public = $ok( API::get_form_object( $id ) )->to_public_array();
		$assert( ! isset( $public['definition']['settings'][ $slug ] ), 'The public form projection omits extension settings.' );

		$allocation = $ok( \LogicalForms\Loader::forms()->allocate_field_id( $id, $saved['version'] ) );
		$geocoder   = $allocation['field_id'];
		$definition = $saved['definition'];
		$definition['fields'][ $geocoder ] = [
			'type'     => 'geo_example_geocoder',
			'settings' => [ 'label' => 'Pickup Geocoder' ],
		];
		$definition['layout']['rows'][] = [
			'id'     => 'qa_geocoder',
			'fields' => [ $geocoder ],
		];
		$saved = $ok(
			API::update_form(
				$id,
				[
					'definition'   => $definition,
					'field_tokens' => [ $geocoder => $allocation['token'] ],
				],
				$saved['version']
			)
		);

		$_GET['section'] = $slug;
		$view = $ok( $workspace->load() );
		ob_start();
		$workspace->render( $view, new Controls( [ 'prefix' => LFORMS_SLUG ] ) );
		$html = ob_get_clean();
		$assert( str_contains( $html, '>Pickup Geocoder</option>' ) && ! str_contains( $html, '>Other field</option>' ), 'The select uses current form fields and lists only eligible Geocoders.' );
		$assert( str_contains( $html, '>No geocoder</option>' ), 'The custom label also appears when a Geocoder is available.' );
		$assert( str_contains( $render_default( $view ), '>None</option>' ), 'A populated list still uses None when no label is supplied.' );

		$values[ $geocoder_setting ] = 1;
		$result = API::update_form_settings( $id, [ 'settings' => [ $slug => $values ] ], $saved['version'] );
		$assert( is_wp_error( $result ) && isset( $result->get_error_data()['fields'][ $geocoder_setting ] ), 'The PHP writer rejects an existing but ineligible field ID.' );

		$input['version']                                 = (string) $saved['version'];
		$input['settings'][ $slug ][ $geocoder_setting ] = (string) $geocoder;
		$saved = $ok( $editor->process( $input, $id ) );
		$assert( $geocoder === $ok( SettingsRegistry::values( $slug, $saved ) )[ $geocoder_setting ], 'The native save persists the eligible Geocoder as a numeric field ID.' );

		$user = get_current_user_id();
		wp_set_current_user( 0 );

		try {
			$guest_form = $ok( API::get_form( $id ) );
			$guest_object = $ok( API::get_form_object( $id ) );
			$assert( $saved === $guest_form && $saved === $guest_object->to_array(), 'Guest PHP reads include the same core and custom settings as the saved admin record.' );
			$assert( $geocoder === $ok( SettingsRegistry::values( $slug, $guest_form ) )[ $geocoder_setting ], 'Frontend PHP can resolve the configured Geocoder ID from the saved settings.' );
			$assert( $saved['definition']['fields'][ $geocoder ] === $ok( API::get_field( $id, $geocoder ) ), 'Frontend PHP can read the configured Geocoder field.' );
			$screens = [
				new FormSettings(),
				new FormSettings( 'confirmations' ),
				new FormSettings( 'notifications' ),
			];

			foreach ( $screens as $screen ) {
				$result = $screen->load();
				$assert( is_wp_error( $result ) && 403 === $result->get_error_data()['status'], get_class( $screen ) . ' still guards its editor against anonymous access.' );
			}
		} finally {
			wp_set_current_user( $user );
		}

		$bundle   = $ok( API::export_forms( [ $id ] ) );
		$imported = $ok( API::import_forms( json_decode( wp_json_encode( $bundle ), true ) ) );
		$copy     = $imported['created'][0] ?? null;

		try {
			$assert( isset( $copy['id'] ) && $geocoder === $ok( SettingsRegistry::values( $slug, $copy ) )[ $geocoder_setting ], 'An active import resolves choices against the imported form fields.' );
		} finally {
			if ( isset( $copy['id'] ) ) {
				$cleanup( $copy['id'] );
			}
		}

		$definition = $saved['definition'];
		unset( $definition['fields'][ $geocoder ], $definition['layout']['rows'][1] );
		$saved = $ok( API::update_form( $id, [ 'definition' => $definition ], $saved['version'] ) );
		$assert( $geocoder === $saved['definition']['settings'][ $slug ][ $geocoder_setting ], 'Removing a Geocoder preserves the saved ID for review.' );
		$result = SettingsRegistry::values( $slug, $saved );
		$assert( is_wp_error( $result ) && isset( $result->get_error_data()['fields'][ $geocoder_setting ] ), 'The validated accessor reports a removed Geocoder as unavailable.' );

		$view = $ok( $workspace->load() );
		ob_start();
		$workspace->render( $view, new Controls( [ 'prefix' => LFORMS_SLUG ] ) );
		$html = ob_get_clean();
		$assert( str_contains( $html, '>Unavailable selection (' . $geocoder . ')</option>' ) && str_contains( $html, '>No geocoder</option>' ), 'The editor preserves the unavailable selection and offers the custom clear option.' );

		$input['version'] = (string) $saved['version'];
		$result = $editor->process( $input, $id );
		$assert( is_wp_error( $result ) && isset( $result->get_error_data()['fields'][ $geocoder_setting ] ), 'The native POST revalidates a submitted Geocoder even if its saved ID was unchanged.' );
		$assert( $saved === $ok( API::get_form( $id ) ), 'Rejecting the removed selection does not change the form.' );

		$saved = $ok( API::update_form_settings( $id, [ 'settings' => [ 'description' => 'Updated while Geocoder unavailable' ] ], $saved['version'] ) );
		$assert( $geocoder === $saved['definition']['settings'][ $slug ][ $geocoder_setting ], 'An unrelated General save leaves the unavailable selection intact.' );

		$input['version']                                 = (string) $saved['version'];
		$input['settings'][ $slug ][ $geocoder_setting ] = '0';
		$input['settings'][ $slug ]['geo_example_map_layers'] = '';
		$saved = $ok( $editor->process( $input, $id ) );
		$assert( 0 === $ok( SettingsRegistry::values( $slug, $saved ) )[ $geocoder_setting ], 'Clearing the removed selection works even when the choice list is empty.' );
		$assert( [] === $ok( SettingsRegistry::values( $slug, $saved ) )['geo_example_map_layers'], 'A native POST with only the empty marker clears every selected layer.' );
	} elseif ( 'setting_removed' === $phase ) {
		$tab    = SettingsRegistry::get( $slug );
		$form   = $ok( API::get_form( $id ) );
		$stored = $form['definition']['settings'][ $slug ];
		$assert( is_array( $tab ) && ! isset( $tab['sections']['map']['fields']['provider'] ), 'The active add-on omits the old setting declaration.' );
		$assert( 'google' === $stored['provider'], 'The old setting already has a saved value.' );
		$values = $ok( SettingsRegistry::values( $slug, $form ) );
		$assert( ! array_key_exists( 'provider', $values ) && [] === $values['geo_example_map_layers'], 'The validated reader exposes current settings with the old key still in storage.' );

		$editor = new FormSettings( $slug );
		$input  = [
			'form_id'  => (string) $id,
			'version'  => (string) $form['version'],
			'complete' => '1',
			'nonce'    => wp_create_nonce( 'lforms_' . $slug . ':' . $id ),
			'settings' => [
				$slug => [
					'geo_example_form_geocoder' => '0',
					'geo_example_map_layers'    => [ 'roads' ],
				],
			],
		];
		$saved  = $ok( $editor->process( $input, $id ) );
		$values = $ok( SettingsRegistry::values( $slug, $saved ) );
		$assert( [ 'roads' ] === $values['geo_example_map_layers'] && 'Pickup location' === $values['location_label'], 'Saving the remaining control preserves settings on the other tab.' );
		$assert( 'google' === $saved['definition']['settings'][ $slug ]['provider'], 'The native save preserves the exact unused value.' );
		$assert( is_wp_error( $editor->process( $input, $id ) ), 'A stale editor cannot overwrite the new values.' );
		$input['version']                           = (string) $saved['version'];
		$input['settings'][ $slug ]['provider'] = 'osm';
		$assert( is_wp_error( $editor->process( $input, $id ) ), 'The native form rejects an undeclared control.' );

		$rejected = [
			'provider' => 'osm',
			'qa_added' => 'new',
		];

		foreach ( $rejected as $key => $value ) {
			$patch  = [ $slug => array_replace( $values, [ $key => $value ] ) ];
			$result = API::update_form_settings( $id, [ 'settings' => $patch ], $saved['version'] );
			$assert( is_wp_error( $result ) && $slug === ( $result->get_error_data()['settings_owner'] ?? null ), 'An API save rejects added or changed undeclared keys with the owner error.' );
			$assert( $saved === $ok( API::get_form( $id ) ), 'Rejected edits leave the form and version intact.' );
		}

		$values['geo_example_map_layers'] = [ 'terrain' ];
		$definition                       = $saved['definition'];
		$definition['settings'][ $slug ]  = $values;
		$saved                            = $ok( API::update_form( $id, [ 'definition' => $definition ], $saved['version'] ) );
		$stored                           = $saved['definition']['settings'][ $slug ];
		$assert( [ 'terrain' ] === $stored['geo_example_map_layers'] && 'google' === $stored['provider'], 'A full definition save retains the unused key when the caller omits it.' );
		$assert( is_wp_error( Schema::values( [ 'qa_added' => 'new' ], [] ) ), 'The shared schema still rejects an undeclared setting.' );
	} elseif ( 'setting_redeclared' === $phase ) {
		$form   = $ok( API::get_form( $id ) );
		$values = $ok( SettingsRegistry::values( $slug, $form ) );
		$assert( 'google' === $values['provider'] && [ 'terrain' ] === $values['geo_example_map_layers'], 'Restoring the declaration recovers its old value alongside the new edit.' );
	} elseif ( 'disabled' === $phase ) {
		$assert( null === SettingsRegistry::get( $slug ), 'The inactive example tab is absent.' );
		$form       = $ok( API::get_form( $id ) );
		$assert( is_wp_error( SettingsRegistry::values( $slug, $form ) ), 'Inactive settings remain stored but cannot resolve as active configuration.' );
		$definition = $form['definition'];
		$values     = $definition['settings'][ $slug ];
		$obsolete   = $definition;
		unset( $obsolete['settings'][ $slug ] );
		$obsolete['settings']['extensions'] = [ $slug => $values ];
		$assert( ! \LogicalForms\Forms\Definition::readable( $obsolete ), 'The form reader rejects obsolete wrapped settings.' );
		unset( $definition['settings'][ $slug ] );
		$definition['settings']['show_title'] = ! $definition['settings']['show_title'];
		$form = $ok( API::update_form( $id, [ 'definition' => $definition ], $form['version'] ) );
		$assert( $values === $form['definition']['settings'][ $slug ], 'A full definition save without the namespace preserves inactive settings.' );
		$settings                = $native_settings();
		$settings['description'] = 'Ordinary settings edit';
		$general_input           = [
			'form_id'  => (string) $id,
			'version'  => (string) $form['version'],
			'complete' => '1',
			'nonce'    => wp_create_nonce( 'lforms_general:' . $id ),
			'title'    => $form['title'],
			'status'   => $form['status'],
			'settings' => $settings,
		];
		$form                    = $ok( ( new FormSettings() )->process( $general_input, $id ) );
		$assert( $values === $form['definition']['settings'][ $slug ] && 'Ordinary settings edit' === $form['definition']['settings']['description'], 'A native General Settings POST updates core settings and retains the inactive group.' );
		$result = API::update_form_settings( $id, [ 'settings' => [ $slug => [ 'provider' => 'osm' ] ] ], $form['version'] );
		$assert( is_wp_error( $result ) && $form === API::get_form( $id ), 'An inactive group cannot be overwritten by a settings command.' );
		$stored = json_decode( $wpdb->get_var( $wpdb->prepare( 'SELECT definition FROM %i WHERE id=%d', Installer::table(), $id ) ), true );
		$assert( $values === $stored['settings'][ $slug ] && ! isset( $stored['settings']['extensions'] ), 'The native save stores the group directly under settings.' );
		$bundle   = $ok( API::export_forms( [ $id ] ) );
		$imported = $ok( API::import_forms( json_decode( wp_json_encode( $bundle ), true ) ) );
		$copy     = $imported['created'][0] ?? null;

		try {
			$assert( is_array( $copy ) && $id !== $copy['id'], 'Import creates a separate saved form.' );
			$assert( $values === $copy['definition']['settings'][ $slug ], 'Transfer round-trips settings on a site without the extension.' );
		} finally {
			if ( isset( $copy['id'] ) ) {
				$cleanup( $copy['id'] );
			}
		}
	} elseif ( 'restored' === $phase ) {
		$form = $ok( API::get_form( $id ) );
		$values = $ok( SettingsRegistry::values( $slug, $form ) );
		$assert( null !== SettingsRegistry::get( $slug ) && 'google' === $values['provider'] && 'Pickup location' === $values['location_label'], 'Re-enabling the example restores access to the saved settings.' );
	} elseif ( 'cleanup' === $phase ) {
		$cleanup( $id );
	} else {
		throw new RuntimeException( 'Unknown test phase.' );
	}
} catch ( Throwable $failure ) {
	if ( 'enabled' === $phase && $id ) {
		$cleanup( $id );
	}

	WP_CLI::error( $failure->getMessage() );
}

if ( 'enabled' === $phase ) {
	WP_CLI::line( (string) $id );
}

WP_CLI::log( $phase . ': ' . $checks . ' checks passed.' );
