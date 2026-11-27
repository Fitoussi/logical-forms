# Merge tags

The shared picker has an **About merge tags** guide after its scrollable results.
It uses `Admin\HelpLinks` for the consistent underlined teal treatment and a
protected, announced new tab. It is an ordinary link without `data-merge-value`,
so the existing selection/insertion handler ignores it. Search, tag insertion,
Escape/close and the owning editor's unsaved draft retain their normal lifecycle.

The notification header and body, confirmation message and confirmation redirect
query-value pickers share the merge-tag registry. Whole-field tags such as
`{field:5}` and declared compound input tags such as `{field:5.first}` come from
the form definition. They use the field provider's display formatting and keep
their identities when labels change. Display-only fields are omitted, and the
picker lists enabled compound inputs.

| Group | Built-in tags |
| --- | --- |
| Form | `{form_title}`, `{form_id}` |
| Entry | `{entry_id}`, `{entry_date}` (saved submission time in the site's date/time format), `{entry_admin_url}` |
| Site | `{site_name}`, `{site_url}` (site home URL), `{admin_email}` |

`{entry_admin_url}` is available in the notification subject and body. It links to the
protected WordPress entry screen, which still requires normal entry permissions.
`{admin_email}` inserts the configured site administrator email address into a
supported template. New notifications use it in Send to.

`{all_fields}` works in notification bodies and confirmation messages. It renders
a full-width HTML table with each label on a warm neutral band above its value.
It renders label/value lines in a plain-text
confirmation. Both summaries omit unanswered, internal and display-only fields.
Zero values are included. Visitor confirmations also omit hidden fields, fields
set to Hidden and uploaded files. Repeater children are summarized under their
parent and visitor summaries apply the same exclusions inside rows.

Notification bodies and HTML confirmations use WordPress paragraph formatting
after tag expansion. A blank line starts a paragraph, a single line break
stays visible, and a standalone `{all_fields}` renders between paragraphs.

Action providers can enable `{all_fields}` on their own message surfaces with
`logical_forms_merge_tags_supports_summary`. The filter receives a boolean and
the destination string. Return true for the supported message surface.

## Register a custom tag

Attach a public callback to `logical_forms_register_merge_tags` before WordPress
`init`. The callback receives the request's
`\LogicalForms\MergeTags\Registry`. Core tags are already registered.

```php
public function register_merge_tags( \LogicalForms\MergeTags\Registry $tags ): void {
	$tags->register(
		'my_extension_reference',
		[
			'label'   => __( 'External reference', 'my-extension' ),
			'group'   => __( 'Integration', 'my-extension' ),
			'resolve' => [ $this, 'resolve_reference' ],
		]
	);
}
```

Register the ID without braces. Use a lowercase, prefixed name made of letters,
digits and underscores, starting with a letter, with a maximum of 64 characters.
Registration returns `true` or `WP_Error`. Duplicate names, reserved names and
invalid definitions are rejected.

- `resolve( $form, $entry, $context, $name )` runs when the token is used.
  Return a plain string. The destination handles HTML escaping or URL encoding.
  Returning an empty string inserts no text. A nonstring result retains the token.
- `available( $form, $context )` is optional. Return `true` for matching forms.
  It runs for the picker and the resolver, so it should be a quick read-only check.
- `surfaces` is optional. Omit it for all merge-tag-aware settings. Use a list
  only for tags with a particular destination requirement. Notification surfaces
  are `email_to`, `email_cc`, `email_bcc`, `email_reply_to`, `email_from_name`,
  `email_from_email`, `email_subject`, and `email_body`. Confirmation surfaces
  are `confirmation` and `query_parameters`.

Unknown and unsupported tokens remain literal. Templates keep their saved text
when an extension is inactive. Field defaults use the separate prefill API.

`logical_forms_merge_tags` customizes picker groups.
`logical_forms_merge_tag_value` adjusts an ordinary value after resolution.
Both filters receive the exact destination in `$context['surface']` using the
same values as the registry.
