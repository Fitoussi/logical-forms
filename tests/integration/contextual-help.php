<?php
/**
 * Verify setup links without writes, remote calls or settings-form submissions.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\Admin\HelpLinks;
use LogicalForms\Admin\Dashboard\UI\Controls;
use LogicalForms\Admin\Settings\CaptchaTab;
use LogicalForms\Settings\SiteTabs;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'WP_CLI' ) || ! current_user_can( 'manage_options' ) ) {
	exit;
}

$checks = 0;
$assert = static function ( bool $passed, string $message ) use ( &$checks ): void {
	if ( ! $passed ) {
		throw new RuntimeException( $message );
	}

	++$checks;
};
$links = [
	[
		'label' => 'Setup <script> & details',
		'url'   => 'https://example.com/docs/#setup',
	],
];
$invalid = [
	null,
	'not-links',
	[ 'url' => 'https://example.com/' ],
	[
		[
			'label' => '',
			'url'   => 'https://example.com/',
		],
	],
	[
		[
			'label' => 'Bad',
			'url'   => 'javascript:alert(1)',
		],
	],
	[
		[
			'label' => 'Relative',
			'url'   => '/docs/',
		],
	],
	[
		[
			'label' => 'HTTP',
			'url'   => 'http://example.com/',
		],
	],
	[
		[
			'label' => 'No host',
			'url'   => 'https:/docs/',
		],
	],
	[
		[
			'label'   => 'Extra',
			'url'     => 'https://example.com/',
			'onclick' => 'bad',
		],
	],
];
$assert( HelpLinks::valid( [] ) && HelpLinks::valid( $links ), 'Empty and valid optional metadata are accepted.' );

foreach ( $invalid as $value ) {
	$assert( ! HelpLinks::valid( $value ), 'Malformed or unsafe metadata is rejected.' );
}

ob_start();
HelpLinks::render( $links );
$html = ob_get_clean();
$assert( false === strpos( $html, '<script>' ) && false !== strpos( $html, '&lt;script&gt;' ), 'Link labels are escaped.' );
$assert( false !== strpos( $html, 'target="_blank" rel="noopener noreferrer"' ) && false !== strpos( $html, 'screen-reader-text' ), 'External links preserve drafts and announce the new tab.' );
ob_start();
HelpLinks::render( [] );
HelpLinks::render( [
	[
		'label' => 'Unsafe',
		'url'   => 'javascript:alert(1)',
	],
] );
$assert( '' === ob_get_clean(), 'Absent and invalid links emit no markup.' );

$slug = 'lforms_contextual_help_qa';
$tab = [
	'title'       => 'Contextual help QA',
	'description' => '<em>Plain introduction</em>',
	'help_links'  => $links,
	'fields'      => [
		'sample' => [
			'label'      => 'Sample',
			'type'       => 'text',
			'value_type' => 'string',
			'default'    => 'Demo',
		],
	],
	'portable'    => [ 'sample' ],
];
$assert( ! isset( SiteTabs::all()[ $slug ] ), 'The request-only test tab is not already registered.' );

try {
	$assert( true === SiteTabs::register( $slug, $tab ), 'A site tab accepts help metadata independently of settings fields.' );
	$export = SiteTabs::export();
	$assert( ! is_wp_error( $export ) && [ 'sample' => 'Demo' ] === $export[ $slug ], 'Only declared portable values are exported, never link metadata.' );
	$assert( is_wp_error( SiteTabs::register( $slug . '_bad', array_replace( $tab, [ 'help_links' => 'bad' ] ) ) ), 'Invalid help metadata fails tab registration.' );
	$without = $tab;
	unset( $without['help_links'] );
	$assert( true === SiteTabs::register( $slug . '_plain', $without ) && [] === SiteTabs::all()[ $slug . '_plain' ]['help_links'], 'Existing tabs without help retain their default presentation.' );

	$ui = new Controls( [ 'prefix' => 'logical-forms' ] );
	$view = [ 'values' => [] ];
	$tab = SiteTabs::all()[ $slug ];
	ob_start();
	require LFORMS_PATH . 'templates/admin/site-settings-tab.php';
	$html = ob_get_clean();
	$assert( false !== strpos( $html, '&lt;em&gt;Plain introduction&lt;/em&gt;' ) && false === strpos( $html, '<em>' ), 'Introductions remain plain escaped text.' );
	$assert( false !== strpos( $html, 'logical-forms-help-links' ) && false === strpos( $html, 'name="help_links' ), 'Site settings renders help without adding saved fields.' );

	ob_start();
	CaptchaTab::render( [ 'data' => [] ], $ui );
	$html = ob_get_clean();
	$assert( false !== strpos( $html, 'https://logicalforms.io/docs/captcha-settings/#keys' ) && false !== strpos( $html, 'https://dash.cloudflare.com/?to=/:account/turnstile' ), 'CAPTCHA includes its guide and unchanged provider destination.' );
	$assert( false !== strpos( $html, '_captcha_nonce' ) && false !== strpos( $html, 'captcha_settings[site_key]' ), 'Native CAPTCHA form identity and controls remain present.' );

	if ( class_exists( 'LogicalFormsHelpScout\\Admin\\ConnectionSettings' ) ) {
		$connection = \LogicalFormsHelpScout\Admin\ConnectionSettings::tab();
		$assert( HelpLinks::valid( $connection['help_links'] ) && 'https://logicalforms.io/docs/help-scout-addon/#connection' === $connection['help_links'][0]['url'], 'Help Scout declares its connection guide.' );
		$assert( [ 'app_id', 'app_secret' ] === array_keys( $connection['fields'] ) && ! isset( $connection['portable'] ), 'Help Scout credential and transfer declarations stay unchanged.' );
	}
} finally {
	SiteTabs::unregister( $slug );
	SiteTabs::unregister( $slug . '_plain' );
}

echo $checks . " contextual-help checks passed without settings writes.\n";
