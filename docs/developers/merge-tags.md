# Merge tags

The notification subject/body, confirmation message and confirmation redirect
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

`{entry_admin_url}` is available in notification templates. It links to the
protected WordPress entry screen, which still requires normal entry permissions.
`{admin_email}` inserts the configured site administrator email address into a
supported template. Notification recipients retain their separate typed controls.

`{all_fields}` works in notification bodies and confirmation messages. It renders
a table in HTML and label/value lines in a plain-text confirmation. Both summaries
omit internal and display-only fields. Visitor confirmations also omit hidden
fields, fields set to Hidden and uploaded files. Repeater children are summarized
under their parent and visitor summaries apply the same exclusions inside rows.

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
  only for tags with a particular destination requirement. Current values are
  `email_subject`, `email_body`, `confirmation`, and `query_parameters`.

Unknown and unsupported tokens remain literal. Templates keep their saved text
when an extension is inactive. Field defaults use the separate prefill API.

The existing filters still work. `logical_forms_merge_tags` can customize picker
groups and receives the exact setting in `$context['destination']`, alongside
the original picker `surface` values. `logical_forms_merge_tag_value` can adjust
an ordinary resolved value and receives the exact destination in
`$context['surface']`. It runs after normal resolution.
