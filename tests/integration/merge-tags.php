<?php
/**
 * Exercise merge-tag registration and destinations without saving or sending.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\Actions\Providers\Confirmation;
use LogicalForms\Actions\Providers\Email;
use LogicalForms\Actions\Responses;
use LogicalForms\Admin\MergeTags as Picker;
use LogicalForms\Frontend\Renderer;
use LogicalForms\Loader;
use LogicalForms\MergeTags\Resolver;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit;
}

$checks = 0;
$assert = static function ( bool $condition, string $label ) use ( &$checks ): void {
	if ( ! $condition ) {
		throw new RuntimeException( $label );
	}

	++$checks;
};
$form = [
	'id'         => 123,
	'title'      => 'Tags & more',
	'definition' => [
		'layout' => [],
		'fields' => [
			1 => [
				'type'     => 'text',
				'settings' => [ 'label' => 'Public text' ],
			],
			2 => [
				'type'     => 'hidden',
				'settings' => [ 'label' => 'Hidden field' ],
			],
			3 => [
				'type'     => 'text',
				'settings' => [
					'label'      => 'Internal note',
					'visibility' => 'internal',
				],
			],
			4 => [
				'type'     => 'acme_reference',
				'settings' => [
					'label'  => 'Reference',
					'prefix' => 'QA-',
				],
			],
			5 => [
				'type'     => 'file_upload',
				'settings' => [ 'label' => 'Upload' ],
			],
			6 => [
				'type'     => 'text',
				'settings' => [
					'label'      => 'Hidden text',
					'visibility' => 'hidden',
				],
			],
			7 => [
				'type'     => 'content',
				'settings' => [ 'label' => 'Display-only heading' ],
			],
			8 => [
				'type'     => 'name',
				'settings' => [ 'label' => 'Name' ],
			],
		],
	],
];
$entry = [
	'id'           => 456,
	'created_at'   => '2026-01-02 12:34:56',
	'field_values' => [
		1 => 'Visible <script>value</script> & {entry_id}',
		2 => 'Hidden metadata',
		3 => 'Internal metadata',
		4 => 'QA-123',
		6 => 'Concealed text',
		8 => [
			'first' => 'Ada',
			'last'  => 'Lovelace',
		],
	],
];
$registry = Loader::merge_tags();
$assert( null !== $registry && 1 === did_action( 'logical_forms_register_merge_tags' ), 'Runtime composes and dispatches the registry once' );
$calls = 0;
$custom = [
	'label'   => 'Custom tag',
	'group'   => 'QA',
	'resolve' => static function () use ( &$calls ): string {
		++$calls;
		return '<tag> & #';
	},
];
$assert( true === $registry->register( 'qa_shared', $custom ), 'Register ordinary tag without destinations' );
$assert( is_wp_error( $registry->register( 'qa_shared', $custom ) ), 'Reject duplicate extension names' );
$assert( is_wp_error( $registry->register( 'form_id', $custom ) ), 'Reject duplicate core names' );
$assert( is_wp_error( $registry->register( 'all_fields', $custom ) ), 'Reserve summary name' );
$assert( is_wp_error( $registry->register( 'field:1', $custom ) ), 'Reserve automatic field syntax' );
$assert( is_wp_error( $registry->register( 'qa_invalid', [ 'label' => 'Invalid' ] ) ), 'Reject invalid definitions' );
$custom['surfaces'] = [ 'confirmation' ];
$assert( true === $registry->register( 'qa_confirmation', $custom ), 'Register optional destination restriction' );

$picker_context = [];
$picker_filter  = static function ( array $groups, array $form, array $context ) use ( &$picker_context ): array {
	$picker_context = $context;
	return $groups;
};
$surfaces       = [
	'email_subject',
	'email_body',
	'confirmation',
	'query_parameters',
];

add_filter( 'logical_forms_merge_tags', $picker_filter, 10, 3 );

foreach ( $surfaces as $surface ) {
	ob_start();
	Picker::render( $form, 'qa-editor', $surface );
	$picker = ob_get_clean();
	$assert( [ 'surface' => $surface ] === $picker_context, 'Picker filter receives the exact surface for ' . $surface );
	$assert( str_contains( $picker, 'data-merge-value="{qa_shared}"' ) && str_contains( $picker, '<noscript>' ), 'Shared tag appears in picker and no-JS fallback for ' . $surface );
	$assert( str_contains( $picker, 'data-merge-value="{qa_confirmation}"' ) === ( 'confirmation' === $surface ), 'Picker applies optional restrictions for ' . $surface );
	$assert( str_contains( $picker, 'data-merge-value="{all_fields}"' ) === Resolver::supports_summary( $surface ), 'Summary matches output context for ' . $surface );
	$assert( str_contains( $picker, 'data-merge-value="{entry_admin_url}"' ) === str_starts_with( $surface, 'email_' ), 'Admin entry link appears in notification pickers only' );
	$assert( str_contains( $picker, 'data-merge-value="{acme_reference_prefix}"' ), 'Standalone Reference tag appears for matching forms' );
	$assert( ! str_contains( $picker, 'data-merge-value="{field:7}"' ), 'Display-only field excluded from picker' );
	$assert( str_contains( $picker, 'data-merge-value="{field:8.first}"' ) && ! str_contains( $picker, 'data-merge-value="{field:8.middle}"' ), 'Picker generates tags for enabled compound inputs' );
}

remove_filter( 'logical_forms_merge_tags', $picker_filter, 10 );
$assert( 0 === $calls, 'Pickers never invoke resolvers' );
$value_filter = static function ( string $value, string $name ): string {
	return 'qa_shared' === $name ? 'Filtered value' : $value;
};
add_filter( 'logical_forms_merge_tag_value', $value_filter, 10, 2 );
$assert( 'Filtered value' === Resolver::replace( '{qa_shared}', $entry, $form, 'confirmation', false ), 'Existing value filter can adjust a registered tag' );
remove_filter( 'logical_forms_merge_tag_value', $value_filter, 10 );

$tags = '{form_title}|{form_id}|{entry_id}|{entry_date}|{site_name}|{site_url}|{admin_email}';
$expected = implode(
	'|',
	[
		$form['title'],
		'123',
		'456',
		get_date_from_gmt( $entry['created_at'], get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ),
		wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
		home_url(),
		get_option( 'admin_email' ),
	]
);
$assert( $expected === Resolver::replace( $tags, $entry, $form, 'email_subject', false ), 'Existing and new ordinary core values expand in plain text' );
$assert( esc_html( $expected ) === Resolver::replace( $tags, $entry, $form, 'confirmation', true ), 'Core values also expand and escape in HTML confirmations' );
$assert( 'QA-' === Resolver::value( 'acme_reference_prefix', $entry, $form, [ 'surface' => 'confirmation' ] ), 'External tag resolves its configured prefix' );
$without_reference = $form;
unset( $without_reference['definition']['fields'][4] );
$assert( '{acme_reference_prefix}' === Resolver::value( 'acme_reference_prefix', $entry, $without_reference, [ 'surface' => 'confirmation' ] ), 'Form availability applies to manually typed tags' );
$assert( '{qa_confirmation}' === Resolver::replace( '{qa_confirmation}', $entry, $form, 'email_body', true ), 'Unsupported typed tags remain literal' );
$assert( '{retired_extension_tag}' === Resolver::replace( '{retired_extension_tag}', $entry, $form, 'confirmation', false ), 'Unavailable extensions leave the saved template readable' );
$assert( '||' === Resolver::replace( '{entry_id}|{entry_date}|{field:999}', [], $form, 'confirmation', false ), 'Missing entries and deleted fields resolve safely' );
$assert( 'Ada Lovelace|Ada' === Resolver::replace( '{field:8}|{field:8.first}', $entry, $form, 'confirmation', false ), 'Whole and named compound values keep their formatting' );

$mail_settings = ( new Email() )->defaults();
$mail_settings['subject'] = 'Entry {entry_id} {qa_shared} {all_fields}';
$mail_settings['message'] = '{entry_admin_url} {qa_shared} {all_fields}';
$mail = ( new Email( [ 'settings' => $mail_settings ] ) )->prepare( $entry, $form );
$assert( is_array( $mail ) && 'Entry 456 <tag> & # {all_fields}' === $mail['subject'], 'Email prepares plain subject without expanding a summary' );
$assert( str_contains( $mail['message'], 'entry_id=456' ) && str_contains( $mail['message'], '&lt;tag&gt; &amp; #' ), 'Email body includes a protected admin entry URL and escaped custom values' );
$assert( str_contains( $mail['message'], 'Hidden metadata' ) && ! str_contains( $mail['message'], 'Internal metadata' ), 'Email summary keeps its existing hidden/internal policy' );
$message_settings = [
	'mode'    => 'message',
	'format'  => 'html',
	'message' => '<div title="{all_fields}">{qa_confirmation}{all_fields}</div>',
];
$message = ( new Confirmation( [ 'settings' => $message_settings ] ) )->prepare( $entry, $form )['message'];
$assert( 1 === substr_count( $message, '<table ' ) && str_contains( $message, 'title="{all_fields}"' ), 'HTML summary expands only in content' );
$assert( str_contains( $message, '&lt;tag&gt;' ) && str_contains( $message, '&lt;script&gt;value&lt;/script&gt; &amp; {entry_id}' ), 'Confirmation escapes values and substitutes once' );
$assert( ! str_contains( $message, 'Hidden metadata' ) && ! str_contains( $message, 'Internal metadata' ) && ! str_contains( $message, 'Concealed text' ) && ! str_contains( $message, 'Display-only heading' ) && ! str_contains( $message, 'Upload' ), 'Visitor recap excludes hidden, internal, display-only and uploaded fields' );
$text = Resolver::replace( '{all_fields}', $entry, $form, 'confirmation', false );
$assert( str_contains( $text, 'Reference: QA-123' ) && ! str_contains( $text, '<table' ), 'Plain confirmation uses a readable text summary' );

$summary_form = $form;
$summary_form['definition']['fields'][9] = [
	'type'     => 'number',
	'settings' => [ 'label' => 'Quantity' ],
];
$summary_form['definition']['fields'][10] = [
	'type'     => 'text',
	'settings' => [ 'label' => 'Unanswered question' ],
];
$summary_entry                     = $entry;
$summary_entry['field_values'][9]  = '0';
$summary_entry['field_values'][10] = '';
$renderer                          = new Renderer( Loader::forms() );
$summary_tags                      = [
	'{all_fields}',
	'<p>{all_fields}</p>',
];

foreach ( $summary_tags as $summary_tag ) {
	$template                    = "Hello {field:8.first},\n\nDetails below.\nKeep this line.\n\n{$summary_tag}\n\n" .
		'<ul><li><strong>Next</strong> <a href="https://example.test/">steps</a></li></ul>';
	$mail_settings['message']    = $template;
	$message_settings['message'] = $template;
	$mail                        = ( new Email( [ 'settings' => $mail_settings ] ) )->prepare( $summary_entry, $summary_form );
	$confirmation                = ( new Confirmation( [ 'settings' => $message_settings ] ) )->prepare( $summary_entry, $summary_form );
	$assert( is_array( $mail ), 'Formatted email passes the final HTML payload guard' );
	$renderer->response( $summary_form['id'], [ 'confirmation' => $confirmation ] );
	$bodies = [
		$mail['message'],
		$renderer->render( $summary_form['id'] ),
	];

	foreach ( $bodies as $body ) {
		$assert( str_contains( $body, "<p>Hello Ada,</p>\n<p>Details below.<br />\nKeep this line.</p>" ), 'Message retains editor paragraphs and single line breaks' );
		$assert( 1 === substr_count( $body, '<table ' ) && ! preg_match( '/<p[^>]*>\s*<table/i', $body ), 'A summary expands to a standalone table' );
		$assert( str_contains( $body, 'scope="rowgroup"' ) && str_contains( $body, 'background-color:#f7f5f0' ) && str_contains( $body, 'text-align:left' ), 'Summary keeps its field-group semantics and inline heading bands after sanitization' );
		$assert( 1 === preg_match( '/<tbody>\s*<tr>\s*<th[^>]*>Quantity<\/th>\s*<\/tr>\s*<tr>\s*<td[^>]*>0<\/td>\s*<\/tr>\s*<\/tbody>/', $body ), 'Each field label is stacked above its value' );
		$assert( str_contains( $body, '>Quantity</th>' ) && str_contains( $body, '>0</td>' ) && ! str_contains( $body, 'Unanswered question' ) && ! str_contains( $body, '>Upload</th>' ), 'Summary keeps zero and omits blank and missing values' );
		$assert( str_contains( $body, '<ul>' ) && str_contains( $body, '<li><strong>Next</strong> <a href="https://example.test/">steps</a></li>' ), 'Explicit list, emphasis and link markup survive formatting' );
	}
}

$summary_text = Resolver::replace( '{all_fields}', $summary_entry, $summary_form, 'confirmation', false );
$assert( str_contains( $summary_text, 'Quantity: 0' ) && ! str_contains( $summary_text, 'Unanswered question' ), 'Plain-text summaries omit blanks and retain zero' );
$assert( '' === Resolver::replace( '{all_fields}', [ 'field_values' => [] ], $summary_form, 'email_body', true ), 'A summary with no answers produces no table' );

$limit = str_repeat( 'x', Responses::MAX_MESSAGE_BYTES );
$renderer->response(
	$summary_form['id'],
	[
		'confirmation' => [
			'type'    => 'message',
			'format'  => 'html',
			'message' => $limit,
		],
	]
);
$assert( str_contains( $renderer->render( $summary_form['id'] ), '<p>' . $limit . '</p>' ), 'Confirmation paragraph markup is added after the response size check' );

$repeated_form = $form;
$repeated_form['definition']['fields'][9] = [
	'type'     => 'repeater',
	'settings' => [ 'label' => 'Items' ],
];
$repeated_form['definition']['layout']['groups'][9] = [
	'rows' => [
		[
			'fields' => [
				1,
				6,
			],
		],
	],
];
$repeated_entry = $entry;
$repeated_entry['field_values'][9] = [
	'rows' => [
		[
			'fields' => [
				1 => 'First row value',
				6 => 'Private row value',
			],
		],
	],
];
$public_rows = Resolver::replace( '{all_fields}', $repeated_entry, $repeated_form, 'confirmation', false );
$email_rows  = Resolver::replace( '{all_fields}', $repeated_entry, $repeated_form, 'email_body', true );
$assert( str_contains( $public_rows, 'First row value' ) && ! str_contains( $public_rows, 'Private row value' ), 'Confirmation applies visibility within Repeater rows' );
$assert( str_contains( $email_rows, 'Private row value' ) && 1 === substr_count( $email_rows, 'First row value' ), 'Notification summary retains row values and shows each child once' );

$redirect_settings = [
	'mode'             => 'redirect',
	'url'              => 'https://example.test/thanks#end',
	'query_parameters' => 'value={qa_shared}&summary={all_fields}',
];
$redirect = ( new Confirmation( [ 'settings' => $redirect_settings ] ) )->prepare( $entry, $form );
$assert( 'https://example.test/thanks?value=%3Ctag%3E%20%26%20%23&summary=%7Ball_fields%7D#end' === $redirect['url'], 'Redirect values encode once and leave unsupported summaries literal' );
WP_CLI::success( "$checks merge-tag checks passed." );
