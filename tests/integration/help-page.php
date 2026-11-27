<?php
/**
 * Verify Help routing, availability, escaping and read-only page behavior.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\Admin\Dashboard;
use LogicalForms\Admin\Dashboard\Navigation;
use LogicalForms\Admin\Forms\NewForm;
use LogicalForms\Admin\Forms\Screen as FormsScreen;
use LogicalForms\Admin\HelpLinks;
use LogicalForms\Admin\HelpPage;
use LogicalForms\Settings\SiteTabs;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || ! current_user_can( 'manage_options' ) ) {
	exit;
}

$checks = 0;
$assert = static function ( bool $condition, string $message ) use ( &$checks ): void {
	if ( ! $condition ) {
		throw new RuntimeException( $message );
	}

	++$checks;
};
$user = get_current_user_id();
$page = new HelpPage();
$tabs = SiteTabs::all();
$registered = false;
$host = new Dashboard();
$method = new ReflectionMethod( $host, 'configuration' );
$method->setAccessible( true );
$configuration = $method->invoke( $host );
$navigation = Navigation::create( $configuration );
$assert( ! is_wp_error( $navigation ), 'The full dashboard configuration remains valid.' );
$assert( 'forms' === $configuration['default_page'] && 'help' === array_key_last( $configuration['pages'] ), 'Forms stays default and Help is the last submenu.' );
$resolved = $navigation->resolve( 'help', [] );
$assert( ! is_wp_error( $resolved ) && ! isset( $resolved['node']['save'] ), 'Help resolves without a save controller.' );
$assert( 'manage_options' === $configuration['capability'], 'Help retains the product capability boundary.' );
$assert( admin_url( 'admin.php?page=logical-forms-help' ) === HelpPage::url(), 'Help uses a fixed local route.' );

try {
	wp_set_current_user( 0 );
	$denied = $page->load();
	$assert( is_wp_error( $denied ) && 403 === $denied->get_error_data()['status'], 'Direct anonymous loading is refused.' );
	wp_set_current_user( $user );
	$view = $page->load();
	$assert( is_array( $view ) && 3 === count( $view['data']['steps'] ), 'The guide has three native onboarding steps.' );

	foreach ( $view['data']['steps'] as $step ) {
		$assert( HelpLinks::valid( [ $step['guide'] ] ), 'Each onboarding guide uses validated HTTPS metadata.' );
	}

	$assert( HelpLinks::valid( $view['data']['resources'] ), 'All selected documentation destinations use valid metadata.' );
	$assert( ( isset( $tabs['helpscout'] ) ? 3 : 2 ) === count( $view['data']['guides'] ), 'Help Scout setup is offered only when its settings exist.' );

	if ( ! isset( $tabs['helpscout'] ) ) {
		$tab = [
			'title'  => 'Help Scout QA',
			'fields' => [
				'qa_field' => [
					'type'       => 'text',
					'value_type' => 'string',
					'label'      => 'QA',
					'default'    => '',
				],
			],
		];
		$result = SiteTabs::register( 'helpscout', $tab );
		$registered = true === $result;
		$assert( $registered && 3 === count( $page->load()['data']['guides'] ), 'A registered Help Scout tab exposes its guide without reading saved values.' );
	}

	ob_start();
	$page->render( $view );
	$html = ob_get_clean();
	$document = new DOMDocument();
	@$document->loadHTML( '<?xml encoding="utf-8" ?>' . $html );
	$xpath = new DOMXPath( $document );
	$assert( 1 === $xpath->query( '//h1' )->length && 0 === $xpath->query( '//form|//dialog|//input|//script' )->length, 'Help has one page heading and no form, dialog or executable controls.' );
	$assert( 1 === $xpath->query( '//a[@href="' . NewForm::url() . '"]' )->length && 1 === $xpath->query( '//a[@href="' . FormsScreen::list_url() . '"]' )->length, 'Local actions reuse the native chooser and Forms list.' );

	$assert( 1 === $xpath->query( '//*[@id="logical-forms-help-getting-started"]' )->length, 'The Forms Getting started link retains its unique target.' );
	$assert( 0 === $xpath->query( '//nav' )->length, 'Help does not add a redundant section menu.' );
	$assert( 1 === $xpath->query( '//a[contains(@class,"button-primary")]/span[contains(@class,"logical-forms-icon-arrow-up")]' )->length && 0 === $xpath->query( '//use' )->length, 'The primary action uses the bundled shared arrow instead of an external SVG reference.' );

	foreach ( $xpath->query( '//a[starts-with(@href,"https://logicalforms.io/")]' ) as $anchor ) {
		$assert( '_blank' === $anchor->getAttribute( 'target' ) && 'noopener noreferrer' === $anchor->getAttribute( 'rel' ) && false !== strpos( $anchor->textContent, '(opens in a new tab)' ), 'External links announce a protected new tab.' );
	}

	$assert( 1 === $xpath->query( '//a[@href="https://logicalforms.io/support/"]' )->length, 'Support uses the owner-confirmed canonical page.' );
	$view['data']['steps'][0]['title'] = '<script>unsafe</script>';
	ob_start();
	$page->render( $view );
	$escaped = ob_get_clean();
	$assert( false === strpos( $escaped, '<script>' ) && false !== strpos( $escaped, '&lt;script&gt;' ), 'Guide titles remain escaped.' );
} finally {
	wp_set_current_user( $user );
	remove_filter( 'admin_body_class', [ $page, 'body_class' ] );

	if ( $registered ) {
		SiteTabs::unregister( 'helpscout' );
	}
}

echo $checks . " Help page checks passed.\n";
