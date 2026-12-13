<?php
/**
 * Verify the rendered palette and extension priorities without changing saved forms.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Admin\Forms\Builder\FormBuilder;
use LogicalForms\Fields\Text;
use LogicalForms\Loader;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || '127.0.0.1' !== wp_parse_url( home_url(), PHP_URL_HOST ) || ! current_user_can( 'manage_options' ) ) {
	exit;
}

$directory = getenv( 'LFORMS_PALETTE_QA' );

if ( ! $directory || ! is_dir( $directory ) ) {
	WP_CLI::error( 'Set LFORMS_PALETTE_QA to an owned output directory.' );
}

$ok = static function ( $result ) {
	if ( is_wp_error( $result ) ) {
		throw new RuntimeException( $result->get_error_message() );
	}

	return $result;
};
$checks = [];
$assert = static function ( bool $result, string $message ) use ( &$checks ): void {
	if ( ! $result ) {
		throw new RuntimeException( $message );
	}

	$checks[] = $message;
	WP_CLI::log( 'PASS ' . $message );
};
$forms = $ok( API::query_forms( [ 'per_page' => 1 ] ) );

if ( ! $forms['items'] ) {
	WP_CLI::error( 'Provide an existing disposable form on the isolated site.' );
}

$form = $ok( API::get_form( $forms['items'][0]['id'] ) );
$fields = Loader::fields();
$builder = new FormBuilder( $fields, Loader::forms() );
$render = static function () use ( $builder, $form ): array {
	ob_start();
	$builder->render( [ 'data' => [ 'form' => $form ] ] );
	$html = ob_get_clean();
	$document = new DOMDocument();
	$previous = libxml_use_internal_errors( true );
	$document->loadHTML( '<?xml encoding="UTF-8">' . $html );
	libxml_clear_errors();
	libxml_use_internal_errors( $previous );
	$xpath = new DOMXPath( $document );
	$groups = [];
	$locked = [];

	foreach ( $xpath->query( '//details[@data-field-category]' ) as $group ) {
		$category = $group->getAttribute( 'data-field-category' );
		$groups[ $category ] = [];

		foreach ( $xpath->query( './/button[@data-drag-type or @data-builder-pro-field]', $group ) as $button ) {
			$disabled = $button->hasAttribute( 'data-builder-pro-field' );
			$type = $button->getAttribute( $disabled ? 'data-builder-pro-field' : 'data-drag-type' );
			$groups[ $category ][] = $type;

			if ( $disabled ) {
				$locked[] = $type;
			}
		}
	}

	return compact( 'groups', 'locked' );
};
$expected = [
	'basic'    => [ 'text', 'paragraph', 'number', 'select', 'radio', 'checkboxes', 'multiselect', 'image_choices', 'slider', 'rating', 'consent', 'hidden', 'captcha' ],
	'personal' => [ 'name', 'email', 'phone', 'address', 'url', 'password', 'date', 'time' ],
	'layout'   => [ 'section', 'content', 'repeater', 'page_break', 'review_answers' ],
	'advanced' => [ 'rich_text', 'file_upload' ],
];
$before = array_keys( $fields->definitions() );
$palette = $render();

foreach ( $expected as $category => $types ) {
	$assert( $types === $palette['groups'][ $category ], 'The ' . $category . ' group follows the reviewed field order' );
}

$assert( array_keys( $expected ) === array_keys( $palette['groups'] ), 'Group order remains independent from field priority' );
$assert( $before === array_keys( $fields->definitions() ), 'Rendering does not reorder registered providers' );
$pro = null !== $fields->get( 'date' );
$pro_fields = [ 'date', 'time', 'rich_text', 'repeater', 'page_break', 'review_answers' ];
sort( $pro_fields );
sort( $palette['locked'] );
$assert( ( $pro ? [] : $pro_fields ) === $palette['locked'], 'Pro controls and locked placeholders occupy the same positions' );

$early = new class() extends Text {

	/**
	 * Position declared by the extension provider.
	 *
	 * @var int
	 */
	protected int $priority = 5;

	/**
	 * Independent in-memory extension type.
	 *
	 * @var string
	 */
	protected string $type = 'palette_early';
};
$equal_a = new class() extends Text {

	/**
	 * Position declared by the extension provider.
	 *
	 * @var int
	 */
	protected int $priority = 30;

	/**
	 * Independent in-memory extension type.
	 *
	 * @var string
	 */
	protected string $type = 'palette_equal_a';
};
$equal_b = new class() extends Text {

	/**
	 * Position declared by the extension provider.
	 *
	 * @var int
	 */
	protected int $priority = 30;

	/**
	 * Independent in-memory extension type.
	 *
	 * @var string
	 */
	protected string $type = 'palette_equal_b';
};
$default = new class() extends Text {

	/**
	 * Independent in-memory extension type.
	 *
	 * @var string
	 */
	protected string $type = 'palette_default';
};
$ok( $fields->register( $early ) );
$ok( $fields->register( $equal_a ) );
$ok( $fields->register( $equal_b ) );
$ok( $fields->register( $default ) );
$extended = $render()['groups']['basic'];
$number = array_search( 'number', $extended, true );
$assert( 'palette_early' === $extended[0], 'An extension can position a field before built-in controls' );
$assert( 'palette_equal_a' === $extended[ $number + 1 ] && 'palette_equal_b' === $extended[ $number + 2 ], 'Equal priorities retain registration order and field keys' );
$assert( 10 === $fields->definitions()['palette_default']['priority'] && 'palette_default' === $extended[2], 'An extension can inherit its parent priority without a registration argument' );
$assert( $early->get_priority() === $early->definition()['priority'] && 5 === $fields->definitions()['palette_early']['priority'], 'The field class, intrinsic declaration and registry agree on priority' );
$assert( $form === $ok( API::get_form( $form['id'] ) ), 'Palette metadata and rendering leave the saved form unchanged' );
$evidence = [
	'pro_active' => $pro,
	'form_id'    => $form['id'],
	'palette'    => $palette,
	'extended'   => $extended,
	'checks'     => $checks,
];
file_put_contents( $directory . '/' . ( $pro ? 'pro' : 'free' ) . '-checks.json', wp_json_encode( $evidence, JSON_PRETTY_PRINT ) );
WP_CLI::success( count( $checks ) . ' palette checks passed.' );
