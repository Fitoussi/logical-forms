<?php
/**
 * Verify passive product registration and locale-safe display-name timing.
 *
 * @package LogicalForms\Tests
 */

if ( 'cli' !== PHP_SAPI ) {
	exit;
}

define( 'ABSPATH', __DIR__ . '/' );
define( 'LFORMS_VERSION', '0.1.0-beta.52' );
$GLOBALS['registration_actions'] = [];
$GLOBALS['registration_fired'] = [];
$GLOBALS['registration_calls'] = [];
$GLOBALS['registration_locale'] = 'en';
$checks = 0;

/**
 * Minimal native failure type for isolated registry tests.
 */
class WP_Error {}

/**
 * Identify native failures.
 */
function is_wp_error( $value ) {
	return $value instanceof WP_Error;
}

/**
 * Reject translation before WordPress has entered init.
 */
function __( $value, $domain = '' ) {
	if ( ! did_action( 'init' ) ) {
		throw new RuntimeException( 'Early translation: ' . $domain );
	}

	return $GLOBALS['registration_locale'] . ':' . $value;
}

/**
 * Preserve simple registry text in this fixture.
 */
function sanitize_text_field( $value ) {
	return strip_tags( $value );
}

/**
 * Preserve the supplied URL in this fixture.
 */
function esc_url_raw( $value, $protocols = [] ) {
	return $value;
}

/**
 * Normalize registry ordering.
 */
function absint( $value ) {
	return abs( (int) $value );
}

/**
 * Accept the known plugin paths used below.
 */
function validate_file( $value ) {
	return 0;
}

/**
 * Observe native lifecycle progress.
 */
function did_action( $hook ) {
	return $GLOBALS['registration_fired'][ $hook ] ?? 0;
}

/**
 * Retain callback identity and priority for lifecycle assertions.
 */
function add_action( $hook, $callback, $priority = 10, $accepted = 1 ) {
	if ( in_array( $callback, $GLOBALS['registration_actions'][ $hook ][ $priority ] ?? [], true ) ) {
		return;
	}

	$GLOBALS['registration_actions'][ $hook ][ $priority ][] = $callback;
}

/**
 * Simulate a normal front-end request without loading the SDK.
 *
 * @return bool
 */
function wp_doing_cron() {
	return false;
}

/**
 * Keep this registration test outside wp-admin.
 *
 * @return bool
 */
function is_admin() {
	return false;
}

/**
 * Dispatch registered callbacks in native priority order.
 */
function do_action( $hook, ...$args ) {
	$GLOBALS['registration_fired'][ $hook ] = did_action( $hook ) + 1;
	$callbacks = $GLOBALS['registration_actions'][ $hook ] ?? [];
	ksort( $callbacks );

	foreach ( $callbacks as $items ) {
		foreach ( $items as $callback ) {
			call_user_func_array( $callback, $args );
		}
	}
}

require dirname( __DIR__, 2 ) . '/src/Core/Plugin.php';
require dirname( __DIR__, 2 ) . '/src/AddOns/Product.php';
require dirname( __DIR__, 2 ) . '/src/AddOns/Registry.php';
require getenv( 'LF_ADDON_REGISTRATION_SOURCE' ) ?: dirname( __DIR__, 2 ) . '/src/AddOn.php';

/**
 * Count calls without requiring fields, storage or a remote store.
 */
class TranslatedRegistrationAddon extends \LogicalForms\AddOn {

	/**
	 * Stable fixture identity.
	 *
	 * @var string
	 */
	protected const SLUG = 'translated-addon';

	/**
	 * Identify the settings owner.
	 *
	 * @return string Owner slug.
	 */
	protected function slug(): string {
		return static::SLUG;
	}

	/**
	 * Resolve the title only when the current locale is ready.
	 *
	 * @return string Translated display name.
	 */
	protected function title(): string {
		$GLOBALS['registration_calls'][ static::SLUG ]['title'] = ( $GLOBALS['registration_calls'][ static::SLUG ]['title'] ?? 0 ) + 1;
		return __( static::SLUG, 'registration-fixture' );
	}

	/**
	 * Supply one stable declaration and record its evaluation count.
	 *
	 * @return array Product identity.
	 */
	protected function licensing(): array {
		$GLOBALS['registration_calls'][ static::SLUG ]['licensing'] = ( $GLOBALS['registration_calls'][ static::SLUG ]['licensing'] ?? 0 ) + 1;
		return [
			'plugin'     => static::SLUG . '/plugin.php',
			'product_id' => static::SLUG,
			'package_id' => 'standard',
			'item_id'    => 900001,
		];
	}

	/**
	 * Record the existing feature initialization point.
	 *
	 * @return void
	 */
	protected function register_hooks(): void {
		$GLOBALS['registration_calls'][ static::SLUG ]['features'] = true;
	}
}

/**
 * Preserve an extension-owned explicit display name without resolving its title.
 */
class ExplicitRegistrationAddon extends TranslatedRegistrationAddon {

	/**
	 * Stable fixture identity.
	 *
	 * @var string
	 */
	protected const SLUG = 'explicit-addon';

	/**
	 * Supply the original explicit name and a distinct product identity.
	 *
	 * @return array Product identity.
	 */
	protected function licensing(): array {
		$metadata = [
			'name'    => 'Owner-supplied name',
			'item_id' => 900002,
		];
		return array_replace( parent::licensing(), $metadata );
	}
}

/**
 * Keep unlicensed add-ons free of licensing callbacks.
 */
class UnlicensedRegistrationAddon extends TranslatedRegistrationAddon {

	/**
	 * Stable fixture identity.
	 *
	 * @var string
	 */
	protected const SLUG = 'unlicensed-addon';

	/**
	 * Omit product metadata.
	 *
	 * @return array Empty declaration.
	 */
	protected function licensing(): array {
		return [];
	}
}

/**
 * Assert meaningful lifecycle and identity behavior.
 */
function registration_check( $condition, $message ) {
	global $checks;

	if ( ! $condition ) {
		throw new RuntimeException( $message );
	}

	++$checks;
}

registration_check( true === \LogicalForms\AddOn::register( UnlicensedRegistrationAddon::class ), 'Unlicensed add-on still registers.' );
registration_check( [] === \LogicalForms\AddOns\Registry::all(), 'Unlicensed add-on adds no product.' );
registration_check( ! isset( $GLOBALS['registration_actions']['init'][5] ), 'Unlicensed add-ons leave the suite updater unscheduled.' );

$other_suite = [
	'plugin'        => 'other-suite/plugin.php',
	'product_id'    => 'other-suite',
	'item_id'       => 900003,
	'license_group' => 'other-suite',
];
$no_download = [
	'plugin'     => 'no-download/plugin.php',
	'product_id' => 'no-download',
	'item_id'    => 0,
];
registration_check( true === \LogicalForms\AddOns\Registry::register( $other_suite ), 'A separate license group can declare a product.' );
registration_check( true === \LogicalForms\AddOns\Registry::register( $no_download ), 'An add-on without a download ID can declare a product.' );
registration_check( ! isset( $GLOBALS['registration_actions']['init'][5] ), 'Other groups and missing download IDs cannot schedule suite updates.' );

registration_check( true === \LogicalForms\AddOn::register( TranslatedRegistrationAddon::class ), 'Compatible add-on registers before init without translating.' );
registration_check( true === \LogicalForms\AddOn::register( TranslatedRegistrationAddon::class ), 'Duplicate class registration remains idempotent.' );
registration_check( true === \LogicalForms\AddOn::register( ExplicitRegistrationAddon::class ), 'Explicit name registers without translating an unused title.' );
$updater = [ \LogicalForms\Core\Plugin::class, 'register_addon_updaters' ];
registration_check( [ $updater ] === $GLOBALS['registration_actions']['init'][5], 'Multiple products schedule one updater callback before feature initialization.' );
$early = \LogicalForms\AddOns\Registry::all();
registration_check( 'translated-addon' === $early['translated-addon']['name'], 'Product identity is available immediately with its normalized slug fallback.' );
registration_check( 'Owner-supplied name' === $early['explicit-addon']['name'], 'Explicit name is available immediately.' );
registration_check( 1 === count( $GLOBALS['registration_actions']['init'][0] ), 'Only the missing-name product schedules one priority-zero callback.' );
registration_check( 1 === $GLOBALS['registration_calls']['translated-addon']['licensing'], 'Licensing declaration runs once despite duplicate registration.' );
registration_check( ! isset( $GLOBALS['registration_calls']['translated-addon']['title'] ), 'No title callback is evaluated early.' );
registration_check( ! isset( $GLOBALS['registration_calls']['translated-addon']['features'] ), 'Features remain deferred.' );
$GLOBALS['registration_locale'] = 'fr';
do_action( 'init' );
registration_check( [ $updater ] === $GLOBALS['registration_actions']['init'][5], 'Translated registration retains the same updater callback.' );
$late = \LogicalForms\AddOns\Registry::all();
registration_check( 'fr:translated-addon' === $late['translated-addon']['name'], 'Title resolves with the locale selected at init.' );
$expected = $early['translated-addon'];
$expected['name'] = 'fr:translated-addon';
registration_check( $expected === $late['translated-addon'], 'Every product identity field remains unchanged.' );
registration_check( $early['explicit-addon'] === $late['explicit-addon'], 'Explicit name and metadata remain unchanged.' );
registration_check( 1 === $GLOBALS['registration_calls']['translated-addon']['licensing'], 'Late title resolution reuses the original identity rather than invoking its provider again.' );
registration_check( 1 === $GLOBALS['registration_calls']['translated-addon']['title'], 'Translated title is evaluated once.' );
registration_check( ! isset( $GLOBALS['registration_calls']['explicit-addon']['title'] ), 'Explicit name never invokes its unused title.' );
do_action( 'logical_forms_register_setting_controls' );
do_action( 'logical_forms_initialize_addons' );
registration_check( true === $GLOBALS['registration_calls']['translated-addon']['features'], 'Existing feature lifecycle still starts.' );
registration_check( true === $GLOBALS['registration_calls']['explicit-addon']['features'], 'Explicit-name add-on still initializes.' );
registration_check( true === $GLOBALS['registration_calls']['unlicensed-addon']['features'], 'Unlicensed add-on still initializes.' );
registration_check( is_wp_error( \LogicalForms\AddOn::register( 'MissingAddon' ) ), 'Invalid add-on arguments still fail.' );
echo $checks . " add-on registration checks passed.\n";
