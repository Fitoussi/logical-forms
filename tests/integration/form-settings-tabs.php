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
use LogicalForms\Forms\SettingsTabs;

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
$cleanup = static function ( int $target ) use ( $wpdb ): void {
	$form = API::get_form( $target );

	if ( ! is_wp_error( $form ) && str_starts_with( $form['title'], 'QA extension settings ' ) ) {
		$wpdb->delete( Installer::table(), [ 'id' => $target ] );
	}
};

try {
	if ( 'enabled' === $phase ) {
		$tab = SettingsTabs::get( $slug );
		$assert( is_array( $tab ), 'The example plugin registered during WordPress init.' );
		$assert( is_wp_error( SettingsTabs::register( $slug, $tab ) ), 'Duplicate identities are rejected.' );
		$assert( is_wp_error( SettingsTabs::register( 'general', $tab ) ), 'Core identities are reserved.' );
		$form = $ok( API::create_form( [ 'title' => $title ] ) );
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
		$assert( 'inherit' === $view['data']['values']['provider'] && false === $view['data']['values']['enabled'], 'The routed editor shows native defaults.' );

		ob_start();
		$workspace->render( $view, new Controls( [ 'prefix' => 'lforms' ] ) );
		$html = ob_get_clean();
		$assert( str_contains( $html, 'name="settings[provider]"' ) && str_contains( $html, 'name="settings[enabled]"' ), 'Native form controls render.' );
		$assert( str_contains( $html, 'aria-current="page">Geolocation' ) && strpos( $html, '>Appearance</a>' ) < strpos( $html, '>Geolocation</a>' ) && strpos( $html, '>Geolocation</a>' ) < strpos( $html, '>Confirmations</a>' ), 'The requested sidebar position and current link are applied.' );

		$editor = new FormSettings( $slug );
		$input  = [
			'form_id'  => (string) $id,
			'version'  => (string) $form['version'],
			'complete' => '1',
			'nonce'    => wp_create_nonce( 'lforms_' . $slug . ':' . $id ),
			'settings' => [
				'enabled'  => '1',
				'provider' => 'unsupported',
			],
		];
		$assert( is_wp_error( $editor->process( $input, $id ) ), 'The writer rejects undeclared provider choices.' );
		$assert( $form === $ok( API::get_form( $id ) ), 'An invalid save leaves the record intact.' );
		$input['settings']['provider'] = 'osm';
		$assert( is_wp_error( $editor->process( array_replace( $input, [ 'nonce' => wp_create_nonce( 'lforms_general:' . $id ) ] ), $id ) ), 'A different tab nonce cannot save.' );
		$assert( is_wp_error( $editor->process( array_replace( $input, [ 'form_id' => '0' ] ), $id ) ), 'A mismatched form ID cannot save.' );
		$saved  = $ok( $editor->process( $input, $id ) );
		$result = $editor->process( $input, $id );
		$assert( is_wp_error( $result ) && 'logical_forms_conflict' === $result->get_error_code(), 'A stale editor cannot overwrite the saved settings.' );
		$assert( true === $saved['definition']['settings']['extensions'][ $slug ]['enabled'], 'The checkbox is stored as a boolean.' );
		$assert( 'osm' === $ok( SettingsTabs::values( $slug, $saved ) )['provider'], 'Extensions can read validated effective values.' );
		$assert( 'osm' === $ok( $editor->load() )['data']['values']['provider'], 'Reload reads the saved choice.' );
		$public = $ok( API::get_form_object( $id ) )->to_public_array();
		$assert( ! isset( $public['definition']['settings']['extensions'] ), 'The public form projection omits extension settings.' );
	} elseif ( 'disabled' === $phase ) {
		$assert( null === SettingsTabs::get( $slug ), 'The registry is empty for the inactive example.' );
		$form       = $ok( API::get_form( $id ) );
		$assert( is_wp_error( SettingsTabs::values( $slug, $form ) ), 'Inactive settings remain stored but cannot resolve as active configuration.' );
		$definition = $form['definition'];
		$values     = $definition['settings']['extensions'][ $slug ];
		unset( $definition['settings']['extensions'] );
		$definition['settings']['show_title'] = ! $definition['settings']['show_title'];
		$form = $ok( API::update_form( $id, [ 'definition' => $definition ], $form['version'] ) );
		$assert( $values === $form['definition']['settings']['extensions'][ $slug ], 'A full definition save without the namespace preserves inactive settings.' );
		$form = $ok( API::update_form_settings( $id, [ 'settings' => [ 'description' => 'Ordinary settings edit' ] ], $form['version'] ) );
		$assert( $values === $form['definition']['settings']['extensions'][ $slug ], 'General Settings preserves the inactive namespace.' );
		$bundle   = $ok( API::export_forms( [ $id ] ) );
		$imported = $ok( API::import_forms( json_decode( wp_json_encode( $bundle ), true ) ) );
		$copy     = $imported['created'][0] ?? null;

		try {
			$assert( is_array( $copy ) && $id !== $copy['id'], 'Import creates a separate saved form.' );
			$assert( $values === $copy['definition']['settings']['extensions'][ $slug ], 'Transfer round-trips settings on a site without the extension.' );
		} finally {
			if ( isset( $copy['id'] ) ) {
				$cleanup( $copy['id'] );
			}
		}
	} elseif ( 'restored' === $phase ) {
		$form = $ok( API::get_form( $id ) );
		$assert( null !== SettingsTabs::get( $slug ) && 'osm' === $form['definition']['settings']['extensions'][ $slug ]['provider'], 'Re-enabling the example restores access to the saved settings.' );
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
