# Field visibility

Every current value-bearing field shares Advanced → Visibility. The saved
`settings.visibility` is `visible` (default), `hidden` or `internal`.
Configured fields expose `get_visibility()`. Missing settings use Visible through
normal settings preparation; there is no migration, new table or schema change.

| Mode | Public form | Visitor values | Entry management |
| --- | --- | --- | --- |
| Visible | Normal typed controls | Normal validation | Existing view/API behavior |
| Hidden | Same controls inside a native hidden wrapper | Normal typed values, defaults and validation | Same |
| Internal | No wrapper, controls, defaults or source metadata | Replaced with server defaults before trusted hooks | Same permissions and validation as other stored fields |

Internal is entry-only, including when an administrator visits the public form.
It does not introduce a role selector or frontend staff editor. Hidden is only
presentation: visitors can inspect/change its public values. Explicit merge tags
can deliberately publish Internal values; this setting is not output encryption.

## Builder and API

Build keeps every card visible. Hidden/Internal cards receive a muted badge.
The setting, badge and rule-editor state update locally, with normal Undo and
versioned Save. Saved Preview follows public presentation, even for an admin.
Extensions using the common settings helpers inherit the control and renderer.

```php
$result = \LogicalForms\API::update_field(
	$form_id,
	$field_id,
	[ 'settings' => [ 'visibility' => 'internal' ] ],
	$expected_form_version
);
```

Changing mode retains field identity, settings and historical entry values.
Entry view/search and the existing Entry API remain available under their usual
permissions. Entry create/update still validate supplied fields normally,
including Required and form/entry versions; visibility is not an API write grant.
Answer-editing UI remains Pro.

## Visitor submission values

Submissions replaces visitor candidates for every Internal field with its
configured `default_value()`, then calls the existing
`logical_forms_submission_values` filter. Trusted extensions may supply a workflow
status or other native value there. Ordinary raw-input limits, attempt identity
and accepted retry behavior remain unchanged. Malformed requests still fail the
existing transport checks; a valid transport cannot overwrite Internal values.

Shared value preparation passes `context['submission'] = true` into Field
processing. Only Internal fields skip `validate_required()` in that context,
including Compound input requirements. Shape, normalization, provider validation,
projections and validation hooks still run. Invalid nonempty server values fail.
Interactive Email confirmation runs only for Visible fields; a Hidden Email
retains its primary string validation without an inaccessible repeated input.

Hidden Required remains a data requirement: use a valid default or dynamic
value. Failures for non-visible fields produce general submission feedback without
an unusable focus link. JS condition initialization preserves that general message.
No-JavaScript submissions use the same server rules.

## Conditional applicability and markup

Static presentation is separate from conditional applicability. Hidden fields
can supply condition values while applicable. When their conditions deactivate
them, the existing clear/disable/discard policy still applies.

Internal fields are neither browser rule sources nor targets. Existing saved
rules are retained if the mode changes; references to Internal sources become
unavailable and never match. Their labels/defaults/source metadata and private
comparison operands are omitted from the browser manifest. Internal target rules
are inactive; changing back restores the retained configuration.

The condition applicability map may report Internal as true so server values
are processed; use `get_visibility()` for the configured presentation mode.
`logical_forms_field_visibility` continues to govern conditional applicability
for non-Internal fields, not public permission to edit Internal values.

Hidden wrappers use `hidden` and `aria-hidden="true"`; native input names and
string/list/map shapes stay unchanged. Conditional JS preserves static hiding.
Row starts follow the displayed fields without changing saved rows or spans.

## Outputs and extensions

Email `{all_fields}` omits Internal fields; Hidden fields remain included.
Explicit `{field:ID}`/part tags retain their normal resolution. Notifications
still freeze their prepared payload and follow the existing worker/retry flow.

No new hook family is needed: use the existing submission-values, Field
validation/rendering, conditional-source/match and merge-tag hooks. Wrapper/markup
filters remain intentional PHP customization points; their trusted output owns
any presentation changes they make. Entry read permission remains authoritative.
