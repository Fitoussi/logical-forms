<?php
/**
 * Verify presentation-only help metadata and native Core/add-on destinations.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\Admin\Dashboard\UI\Controls;
use LogicalForms\Admin\Forms\Settings\AvailabilitySettings;
use LogicalForms\Admin\Forms\Settings\Confirmations;
use LogicalForms\Admin\Forms\Settings\Notifications;
use LogicalForms\Admin\HelpLinks;
use LogicalForms\Admin\Settings\CaptchaTab;
use LogicalForms\Admin\Settings\EmailTab;
use LogicalForms\Fields\Captcha;
use LogicalForms\Fields\FileUpload;
use LogicalForms\Forms\SettingsRegistry;
use LogicalForms\Loader;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || ! current_user_can( 'manage_options' ) || 'gmwdev.local' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	exit;
}

$checks = 0;
$assert = static function ( bool $condition, string $message ) use ( &$checks ): void {
	if ( ! $condition ) {
		throw new RuntimeException( $message );
	}

	++$checks;
};
$ok = static function ( $value ) {
	if ( is_wp_error( $value ) ) {
		throw new RuntimeException( $value->get_error_message() );
	}

	return $value;
};
$ui = new Controls( [
	'prefix'   => LFORMS_SLUG,
	'instance' => 'help-rollout-qa',
] );
$links = [
	[
		'label' => 'Read <guide> & details',
		'url'   => 'https://example.com/contextual-help-qa/',
	],
];
$screen = [
	'title'       => 'Help QA',
	'description' => 'Plain <strong>description</strong>',
	'help_links'  => $links,
	'render'      => [ AvailabilitySettings::class, 'render_placeholder' ],
];
$assert( true === SettingsRegistry::register_screen( 'help_rollout_qa', $screen ), 'A native independent screen accepts optional structured help.' );
$assert( $links === SettingsRegistry::get( 'help_rollout_qa' )['help_links'], 'Registered screen metadata remains presentation-only.' );
$bad = $screen;
$bad['help_links'][0]['url'] = 'javascript:alert(1)';
$assert( is_wp_error( SettingsRegistry::register_screen( 'help_rollout_bad', $bad ) ) && null === SettingsRegistry::get( 'help_rollout_bad' ), 'An unsafe screen declaration is rejected atomically.' );
unset( $screen['help_links'] );
$assert( true === SettingsRegistry::register_screen( 'help_rollout_absent', $screen ) && [] === SettingsRegistry::get( 'help_rollout_absent' )['help_links'], 'Existing screens work without link declarations.' );
$tab = [
	'title'      => 'Help QA tab',
	'help_links' => $links,
	'sections'   => [
		'qa' => [
			'title'  => 'QA',
			'fields' => [
				'help_probe' => [
					'type'       => 'text',
					'value_type' => 'string',
					'label'      => 'QA value',
					'default'    => 'unchanged',
					'max_bytes'  => 100,
				],
			],
		],
	],
];
$tabs = [ 'help_rollout_tab' => $tab ];
$assert( true === SettingsRegistry::register( 'lforms_help_rollout', $tabs ), 'A normal settings tab accepts optional help metadata.' );
$bad_tabs = [ 'help_rollout_invalid_tab' => array_replace( $tab, [ 'help_links' => 'bad' ] ) ];
$assert( is_wp_error( SettingsRegistry::register( 'lforms_help_invalid', $bad_tabs ) ), 'Malformed normal-tab help metadata is rejected.' );
$forms = Loader::forms();
$query = $ok( $forms->query( [ 'per_page' => 1 ] ) );
$form = $ok( $forms->get( (int) $query['items'][0]['id'] ) );
$before = wp_json_encode( $form );
$values = $ok( SettingsRegistry::values( 'lforms_help_rollout', $form ) );
$assert( [ 'help_probe' => 'unchanged' ] === $values, 'Presentation metadata is not part of native setting values.' );
$export = $ok( ( new LogicalForms\Export\Forms( $forms ) )->data( [ (int) $form['id'] ] ) );
$assert( false === strpos( wp_json_encode( $export ), 'contextual-help-qa' ), 'Help metadata never enters the form export.' );
$heading = [
	'title'       => 'Help QA',
	'description' => 'Plain <strong>description</strong>',
	'help_links'  => $links,
];
ob_start();
require LFORMS_PATH . 'templates/admin/form-settings-heading.php';
$html = ob_get_clean();
$assert( false !== strpos( $html, '&lt;strong&gt;description&lt;/strong&gt;' ) && false === strpos( $html, '<strong>description</strong>' ), 'Heading descriptions remain escaped plain text.' );
$assert( false !== strpos( $html, '&lt;guide&gt;' ) && false !== strpos( $html, 'target="_blank" rel="noopener noreferrer"' ) && false !== strpos( $html, '(opens in a new tab)' ), 'Guide labels are escaped and protected new tabs are announced.' );

$core_screens = [ Confirmations::screen(), Notifications::screen(), AvailabilitySettings::tab() ];

foreach ( $core_screens as $declaration ) {
	$assert( HelpLinks::valid( $declaration['help_links'] ) && 1 === count( $declaration['help_links'] ), 'Core screen metadata contains one valid guide.' );
}

$email_view = [
	'data' => [
		'error'    => null,
		'saved'    => false,
		'delayed'  => true,
		'settings' => [
			'mode'    => 'background',
			'version' => 1,
		],
	],
];
ob_start();
EmailTab::render( $email_view, $ui );
$email_html = ob_get_clean();
$assert( false !== strpos( $email_html, 'email-sending-settings/' ) && false !== strpos( $email_html, 'troubleshoot-notification-email/#queue' ), 'Delayed sending has setup and queue troubleshooting guides.' );
$assert( false !== strpos( $email_html, 'name="nonce"' ) && false !== strpos( $email_html, 'name="mode"' ), 'The native email controls and nonce remain present.' );
ob_start();
CaptchaTab::render( [ 'data' => [] ], $ui );
$captcha_html = ob_get_clean();
$assert( false !== strpos( $captcha_html, 'troubleshoot-captcha/' ) && false !== strpos( $captcha_html, 'name="_captcha_nonce"' ), 'CAPTCHA troubleshooting preserves the existing credential form.' );

$builder_fields = [ new Captcha(), new FileUpload() ];

foreach ( $builder_fields as $field ) {
	$definition = $field->definition();
	ob_start();
	$field->render_builder_settings_footer( $ui );
	$footer = ob_get_clean();
	$assert( false !== strpos( $footer, 'target="_blank"' ) && false === strpos( $footer, 'name=' ), 'Field help has no settings input or submission control.' );
	$assert( $definition === $field->definition() && false === strpos( wp_json_encode( $definition ), 'logicalforms.io/docs/' ), 'Field help does not alter definitions or visitor settings.' );
}

$callbacks = [
	[ 'LogicalFormsCreatePosts\\FeedSettings', 'help_links' ],
	[ 'LogicalFormsUserRegistration\\FeedSettings', 'help_links' ],
	[ 'LogicalFormsGeoMyWP\\Settings', 'help_links' ],
];
$probes = [
	[ 'sync', 'create_post', '#updates' ],
	[ 'access', 'register_user', '#modes' ],
	[ 'access', 'update_user', '#credentials' ],
	[ 'messages', 'register_user', '#recipients' ],
	[ 'verification', 'update_user', '#page' ],
	[ 'geo_my_wp', 'create_post', '#post-directory' ],
	[ 'geo_my_wp', 'register_user', '#user-directory' ],
];
$installed = [];

try {
	foreach ( $callbacks as $callback ) {
		if ( is_callable( $callback ) && false === has_filter( 'logical_forms_action_settings_group_help_links', $callback ) ) {
			add_filter( 'logical_forms_action_settings_group_help_links', $callback, 10, 3 );
			$installed[] = $callback;
		}
	}

	foreach ( $probes as $probe ) {
		$group_links = apply_filters( 'logical_forms_action_settings_group_help_links', [], $probe[0], $probe[1] );
		$assert( HelpLinks::valid( $group_links ) && false !== strpos( wp_json_encode( $group_links ), $probe[2] ), 'The relevant add-on group resolves to its specific guide.' );
		ob_start();
		HelpLinks::render_action_group( $probe[0], $probe[1] );
		$assert( false !== strpos( ob_get_clean(), 'target="_blank" rel="noopener noreferrer"' ), 'Add-on group help uses the shared renderer.' );
	}

	$assert( [] === apply_filters( 'logical_forms_action_settings_group_help_links', [], 'unrelated', 'email' ), 'Unrelated action groups acquire no add-on links.' );
} finally {
	foreach ( $installed as $callback ) {
		remove_filter( 'logical_forms_action_settings_group_help_links', $callback, 10 );
	}
}

$assert( $before === wp_json_encode( $ok( $forms->get( (int) $form['id'] ) ) ), 'The retained form record is unchanged after rendering and exporting help.' );

// Register real add-on presentation declarations only in this CLI request.
$action_registry = Loader::action_types();
$action_addons = [
	'LogicalFormsCreatePosts\\CreatePostsAddon',
	'LogicalFormsUserRegistration\\RegistrationAddon',
	'LogicalFormsHelpScout\\HelpScoutAddon',
];

foreach ( $action_addons as $addon_class ) {
	$addon_class::register_action( $action_registry );
	$addon_class::register_screen();
}

$expected_tabs = [ 'post_creation', 'user_registration', 'update_profile', 'helpscout' ];

foreach ( $expected_tabs as $tab_slug ) {
	$registered_tab = SettingsRegistry::get( $tab_slug );
	$assert( is_array( $registered_tab ) && HelpLinks::valid( $registered_tab['help_links'] ) && 1 === count( $registered_tab['help_links'] ), 'A real add-on action screen retains its registered guide.' );
}

$owner_addon = new LogicalFormsFrontendEditing\FrontEndEditingAddon();
$owner_addon->register_setting_controls();
$owner_tabs = LogicalFormsFrontendEditing\Admin\Settings::tabs();
$assert( true === SettingsRegistry::register( LogicalFormsFrontendEditing\Admin\Settings::OWNER, $owner_tabs ), 'The real owner-editing tab accepts its guide without changing the fields.' );
$assert( HelpLinks::valid( SettingsRegistry::get( 'entry_editing' )['help_links'] ), 'The owner-editing overview has valid guide metadata.' );
echo $checks . " contextual help rollout checks passed.\n";
