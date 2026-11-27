<?php
/**
 * Verify shared modal registration and native Free/add-on boundaries.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\AddOns\Catalog;
use LogicalForms\Admin\Modal;
use LogicalForms\Admin\AddOnsPage;
use LogicalForms\Admin\ProPreview;
use LogicalForms\Admin\Forms\Builder\Fields;
use LogicalForms\Admin\Forms\Settings\FormSettings;
use LogicalForms\Forms\SettingsRegistry;
use LogicalForms\Loader;
use LogicalForms\Licensing\LicenseManager;

if ( ! defined( 'WP_CLI' ) || '/private/tmp/lforms-pro-upsells-20261124/' !== ABSPATH || ! current_user_can( 'manage_options' ) ) {
	exit;
}

$directory = getenv( 'LFORMS_MODAL_QA' );

if ( ! $directory || ! is_dir( $directory ) ) {
	WP_CLI::error( 'Provide the owned fixture output directory.' );
}

$checks = [];
$assert = static function ( bool $passed, string $label ) use ( &$checks ): void {
	if ( ! $passed ) {
		throw new RuntimeException( $label );
	}

	$checks[] = $label;
};
$ok = static function ( $value ) {
	if ( is_wp_error( $value ) ) {
		throw new RuntimeException( $value->get_error_message() );
	}

	return $value;
};
$path = $directory . '/fixture.json';
$mode = $args[0] ?? 'free';

if ( 'key' === $mode ) {
	update_option( 'lforms_license', [
		'key'    => 'qa-key-for-preview-management-only',
		'status' => 'invalid',
	], false );
}

if ( ! file_exists( $path ) ) {
	$form = $ok( API::create_form( [ 'title' => 'Modal acceptance form' ] ) );
	$definition = $form['definition'];
	$definition['actions']['items'][2]['enabled'] = false;
	$form = $ok( API::update_form( $form['id'], [ 'definition' => $definition ], $form['version'] ) );
	$text = $ok( API::add_field( $form['id'], [ 'type' => 'text' ], [], $form['version'] ) );
	$number = $ok( API::add_field( $form['id'], [ 'type' => 'number' ], [], $text['form']['version'] ) );
	$entry = $ok( API::create_entry( $form['id'], [ $text['field_id'] => 'Original answer' ], $number['form']['version'] ) );
	$fixture = [
		'form'   => $form['id'],
		'text'   => $text['field_id'],
		'number' => $number['field_id'],
		'entry'  => $entry['id'],
	];
	file_put_contents( $path, wp_json_encode( $fixture, JSON_PRETTY_PRINT ) );
} else {
	$fixture = json_decode( file_get_contents( $path ), true );
}

$form = $ok( API::get_form( $fixture['form'] ) );
$before = wp_json_encode( [ $form, API::get_entry( $fixture['entry'] ) ] );
ob_start();
FormSettings::sidebar( $form['id'], 'general' );
$sidebar = ob_get_clean();
$builder = new Fields( Loader::forms(), Loader::fields() );
$text = $ok( $builder->markup( $form['id'], $fixture['text'], $form['definition']['fields'][ $fixture['text'] ], $form ) );
$number = $ok( $builder->markup( $form['id'], $fixture['number'], $form['definition']['fields'][ $fixture['number'] ], $form ) );

foreach ( ProPreview::extensions() as $key => $feature ) {
	$registered = null !== SettingsRegistry::get( $feature['tab'] );
	$assert( ( 'active' === $mode || ( 'mixed' === $mode && 'create_posts' === $key ) ) === $registered, $key . ': real provider registration matches fixture activation' );
	$assert( ( $registered ? 0 : 1 ) === substr_count( $sidebar, 'data-logical-forms-modal="addon-' . $key . '"' ), $key . ': exactly one preview or native settings tab' );
}

$assert( false === strpos( $sidebar, 'logical-forms-addon-preview-badge' ), 'Sidebar previews have no repeated add-on badges' );
$assert( ( 'active' !== $mode ) === ( false !== strpos( $sidebar, '>Additional add-ons</p>' ) ), 'Unavailable settings share one Additional add-ons group; the group disappears when all providers are active' );
$assert( ( 'active' === $mode || 'mixed' === $mode ) === ( false !== strpos( $sidebar, '>Integrations</p>' ) ), 'Integrations heading contains real registered integrations only' );
$assert( false === strpos( $sidebar, 'aria-disabled=' ), 'Preview links remain operable with keyboard and no JavaScript' );

if ( 'active' === $mode ) {

	$assert( false === strpos( $text['options'], 'data-logical-forms-modal="pro-unique"' ), 'Active Pro retains the real uniqueness editor' );
	$assert( false === strpos( $number['options'], 'data-logical-forms-modal="pro-calculation"' ), 'Active Pro retains the real calculation editor' );
	$assert( apply_filters( 'logical_forms_entry_editor_available', false ), 'Active Pro retains dashboard entry editing' );
} else {
	$assert( false !== strpos( $text['options'], 'data-logical-forms-modal="pro-unique"' ), 'Free uniqueness preview is interactive without an editable setting' );
	$assert( false !== strpos( $number['options'], 'data-logical-forms-modal="pro-calculation"' ), 'Free calculation preview uses the shared modal' );
	$assert( false !== strpos( $text['options'], 'data-condition-manage' ), 'Field conditional logic remains available in Free' );
}

$original_license = get_option( 'lforms_license', false );
$original_features = ProPreview::features();
$pro_installed = isset( get_plugins()[ Catalog::plugin( 'logical-forms-pro' ) ] );
$statuses = [ 'valid', 'expired', 'invalid', 'inactive', 'error', 'empty', 'whitespace', 'malformed', 'past_expiry', 'malformed_expiry', 'wrong_product', 'lifetime', 'unverified' ];
$license_url = AddOnsPage::license_url();
$valid_statuses = [ 'valid', 'lifetime' ];
$cached_valid_statuses = [ 'valid', 'past_expiry', 'malformed_expiry', 'wrong_product', 'lifetime' ];
$normalize_preview_url = static function ( string $html ): string {
	$destinations = [];

	foreach ( Catalog::all() as $slug => $definition ) {
		$destinations[] = esc_url( AddOnsPage::url() . '#' . $slug );
	}

	$destinations[] = esc_url( AddOnsPage::license_url() );
	$destinations[] = esc_url( AddOnsPage::url() );
	return str_replace( $destinations, esc_url( ProPreview::url() ), $html );
};

foreach ( $statuses as $status ) {
	$license = [
		'key'     => 'empty' === $status ? '' : ( 'whitespace' === $status ? '  ' : 'qa-saved-key-for-presentation-only' ),
		'status'  => in_array( $status, $cached_valid_statuses, true ) ? 'valid' : $status,
		'item_id' => 'wrong_product' === $status ? 900002 : LicenseManager::ITEM_ID,
		'expires' => 'lifetime' === $status ? 'lifetime' : ( 'past_expiry' === $status ? '2000-01-01' : '2099-01-01' ),
	];

	if ( 'malformed' === $status ) {
		$license['key'] = [ 'unexpected' ];
	}

	if ( 'malformed_expiry' === $status ) {
		$license['expires'] = [ 'unexpected' ];
	}

	update_option( 'lforms_license', $license, false );
	ob_start();
	FormSettings::sidebar( $form['id'], 'general' );
	$owner_sidebar = ob_get_clean();
	$assert( substr_count( $sidebar, 'data-logical-forms-modal="addon-' ) === substr_count( $owner_sidebar, 'data-logical-forms-modal="addon-' ), $status . ': saved key never hides unavailable tabs or adds duplicate active tabs' );

	foreach ( ProPreview::extensions() as $key => $feature ) {
		$installed = isset( get_plugins()[ Catalog::plugin( $feature['addon'] ) ] );
		$has_key = is_string( $license['key'] ) && '' !== trim( $license['key'] );
		$valid = in_array( $status, $valid_statuses, true );
		$review = ! $installed && $has_key && ! $valid;
		$action = ProPreview::action( $feature['addon'] );
		$manage = $installed || $valid;
		$expected_url = AddOnsPage::url() . ( $installed ? '' : '#' . $feature['addon'] );
		$assert( $manage === ( $expected_url === $action['url'] ), $status . '/' . $key . ': installed management or valid-license card navigation uses the expected destination' );
		$assert( $review === ( $license_url === $action['url'] ), $status . '/' . $key . ': unusable saved licenses route to license review' );
		$assert( ! $review || ( 'Review license' === $action['label'] && isset( $action['title'] ) && ! isset( $action['post'] ) ), $status . '/' . $key . ': license review is explicit navigation without activation' );
		$inactive = $installed && ! is_plugin_active( Catalog::plugin( $feature['addon'] ) );
		$expected_label = $inactive ? 'Activate add-on' : ( $installed ? 'Manage add-ons' : 'Install add-on' );
		$assert( ! $manage || ( $expected_label === $action['label'] && isset( $action['title'] ) ), $status . '/' . $key . ': setup has a clear state-specific label and status title' );
		$assert( $inactive === isset( $action['post'] ), $status . '/' . $key . ': only an installed inactive add-on receives an explicit activation form' );

		if ( $installed && ! is_plugin_active( Catalog::plugin( $feature['addon'] ) ) ) {
			$assert( false !== strpos( $action['title'], 'is installed but inactive.' ), $status . '/' . $key . ': inactive title explicitly confirms installation' );
		}

		$assert( false === strpos( $action['url'], 'nonce=' ) && false === strpos( $action['url'], 'action=' ), $status . '/' . $key . ': preview action is navigation only' );

		if ( null === SettingsRegistry::get( $feature['tab'] ) ) {
			$state = $manage || $review ? 'manage' : 'upsell';
			$pattern = '/<a class="logical-forms-addon-preview--' . $state . '" href="' . preg_quote( esc_url( $action['url'] ), '/' ) . '" data-logical-forms-modal="addon-' . $key . '"/';
			$assert( 1 === preg_match( $pattern, $owner_sidebar ), $status . '/' . $key . ': preview styling and no-JS fallback match the modal action' );
		}
	}

	$assert( $original_features === ProPreview::features(), $status . ': Pro feature descriptions and benefits are unchanged' );
	$pro_action = ProPreview::action();
	$has_key = is_string( $license['key'] ) && '' !== trim( $license['key'] );
	$valid = in_array( $status, $valid_statuses, true );
	$review = ! $pro_installed && $has_key && ! $valid;
	$expected_url = AddOnsPage::url() . ( $pro_installed ? '' : '#logical-forms-pro' );
	$assert( ( $pro_installed || $valid ) === ( $expected_url === $pro_action['url'] ), $status . ': Pro fields/options use installed management or the missing Pro card destination' );
	$assert( $review === ( $license_url === $pro_action['url'] ), $status . ': unusable saved license cannot masquerade as valid Pro installation access' );

	if ( $pro_installed && ! is_plugin_active( Catalog::plugin( 'logical-forms-pro' ) ) ) {
		$assert( 'Logical Forms Pro is installed but inactive.' === $pro_action['title'], $status . ': Pro status title explicitly confirms installation' );
	}

	$current_text = $ok( $builder->markup( $form['id'], $fixture['text'], $form['definition']['fields'][ $fixture['text'] ], $form ) );
	$current_number = $ok( $builder->markup( $form['id'], $fixture['number'], $form['definition']['fields'][ $fixture['number'] ], $form ) );
	$assert( $normalize_preview_url( $text['options'] ) === $normalize_preview_url( $current_text['options'] ) && $normalize_preview_url( $number['options'] ) === $normalize_preview_url( $current_number['options'] ), $status . ': field option markup is unchanged apart from its preview destination' );

	if ( 'active' !== $mode ) {
		$assert( false !== strpos( $current_text['options'], 'href="' . esc_url( $pro_action['url'] ) . '"' ) && false !== strpos( $current_number['options'], 'href="' . esc_url( $pro_action['url'] ) . '"' ), $status . ': locked Pro option fallback links use the same destination as their modal' );
	}
}

if ( false === $original_license ) {
	delete_option( 'lforms_license' );
} else {
	update_option( 'lforms_license', $original_license, false );
}

ProPreview::enqueue();
$assert( Modal::register( 'qa-example', [
	'title'   => '<Unsafe title>',
	'content' => '<p>Allowed <strong>formatting</strong></p><script>alert(1)</script><img src="https://example.invalid/a.svg" onerror="alert(2)">',
	'visual'  => '<svg onload="alert(3)"><path d="M0 0"></path></svg>',
	'action'  => [
		'url'   => 'javascript:alert(4)',
		'label' => 'Unsafe action'
	],
] ), 'Another caller can register its own content independently of Pro' );
$assert( ! Modal::register( 'qa-example', [ 'title' => 'Duplicate' ] ), 'Duplicate modal keys cannot replace another caller' );
$assert( ! Modal::register( '../invalid', [ 'title' => 'Invalid' ] ), 'Invalid presentation keys fail closed' );
$assert( ! Modal::register( 'no-title', [] ), 'A presentation needs an accessible title' );
$assert( Modal::register( 'qa-post', [
	'title'  => 'Explicit POST',
	'action' => [
		'url'   => AddOnsPage::url(),
		'label' => 'Explicit action',
		'post'  => [
			'url'    => admin_url( 'admin-ajax.php' ),
			'fields' => [ 'payload' => '"><script>alert(5)</script>' ],
		],
	],
] ), 'Reusable callers can provide an explicit escaped POST action' );
$assert( Modal::register( 'qa-invalid-post', [
	'title'  => 'Invalid POST controls',
	'action' => [
		'url'   => AddOnsPage::url(),
		'label' => 'Fallback action',
		'post'  => [
			'url'    => admin_url( 'admin-ajax.php' ),
			'fields' => [ 'invalid name' => 'not-rendered' ],
		],
	],
] ), 'Invalid POST field names retain the ordinary navigation fallback' );
ob_start();
Modal::render();
$html = ob_get_clean();

foreach ( ProPreview::features() + ProPreview::extensions() as $key => $feature ) {
	$addon = $feature['addon'] ?? 'logical-forms-pro';
	$prefix = 'logical-forms-pro' === $addon ? 'pro-' : 'addon-';
	$pattern = '/<template data-logical-forms-modal-content="' . $prefix . $key . '">(.*?)<\/template>/s';
	preg_match( $pattern, $html, $matches );
	$presentation = $matches[1] ?? '';
	$action = ProPreview::action( $addon );
	$manage = isset( $action['title'] );
	$assert( false !== strpos( $presentation, '<header class="logical-forms-modal-header">' . esc_html( Catalog::all()[ $addon ]['name'] ) . '</header>' ), $key . ': modal header identifies the product without a generic preview tag' );
	$assert( '' !== $presentation && false !== strpos( $presentation, esc_html( $action['label'] ) ), $key . ': actual modal uses the expected setup or upsell action' );
	$assert( isset( $action['post'] ) === ( false !== strpos( $presentation, 'class="logical-forms-modal-post"' ) ), $key . ': actual activation form is present only for installed inactive products' );
	$assert( ! $manage || ( false === strpos( $presentation, 'logical-forms-modal-visual' ) && false === strpos( $presentation, 'logical-forms-pro-preview-benefits' ) && false === strpos( $presentation, 'target="_blank"' ) ), $key . ': management modal stays concise and navigates in the same tab' );
}

$assert( 1 === substr_count( $html, '<dialog ' ), 'All callers share one native dialog' );
$assert( 19 === substr_count( $html, '<template ' ), 'Sixteen feature previews and three independent callers use inert templates' );
$assert( false !== strpos( $html, 'name="payload" value="&quot;&gt;&lt;script&gt;alert(5)&lt;/script&gt;"' ), 'POST values are escaped as attributes, not executable content' );
$assert( false === strpos( $html, 'name="invalid name"' ), 'Invalid POST names cannot become hidden controls' );
$assert( false !== strpos( $html, '&lt;Unsafe title&gt;' ), 'Plain title content is escaped' );
$assert( false === strpos( $html, '<script>' ) && false === strpos( $html, 'onerror=' ) && false === strpos( $html, 'onload=' ) && false === strpos( $html, 'javascript:' ), 'Caller content cannot inject script, event handlers or unsafe action URLs' );
$assert( false !== strpos( $html, '<strong>formatting</strong>' ) && false !== strpos( $html, 'https://example.invalid/a.svg' ), 'Safe formatted content and SVG image assets survive sanitization' );
ob_start();
Modal::render();
$assert( '' === ob_get_clean(), 'Repeated render does not duplicate dialog IDs' );
$assert( $before === wp_json_encode( [ API::get_form( $fixture['form'] ), API::get_entry( $fixture['entry'] ) ] ), 'Preview registration and rendering preserve saved form and entry data' );
file_put_contents( $directory . '/markup.html', $html );
file_put_contents( $directory . '/checks-' . $mode . '-' . PHP_MAJOR_VERSION . PHP_MINOR_VERSION . '.json', wp_json_encode( $checks, JSON_PRETTY_PRINT ) );
file_put_contents( $directory . '/saved-records.json', $before );
WP_CLI::success( count( $checks ) . ' modal integration assertions passed.' );
