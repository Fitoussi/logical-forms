# Content and Hidden

Both providers use the configured Field API, numeric field IDs, existing form
layout and versioned field CRUD. They require no new table or migration.

| Provider | Saved type | Palette | Value |
| --- | --- | --- | --- |
| `Fields\Content` | `content` | Layout & Content | Display-only; no entry value |
| `Fields\Hidden` | `hidden` | Basic | Submitted string |

## Display-only contract

Field declares `protected bool $display_only = false` and exposes
`is_display_only()`. Content sets it true. The derived type definition includes
`display_only`; the flag is intrinsic provider metadata, not a saved setting that
an API caller can toggle. Existing types retain false by default. Extensions can
extend Content for another display-only provider, or declare the capability in
their Field subclass.

Display-only fields still have a numeric ID, settings, layout, builder controls,
rendering hooks and conditional target rules. Their condition-source inputs are
empty. Submission/Entry services skip their value normalization, Required checks,
validation and indexing. A browser candidate for their ID is ignored; an explicit
Entry API create/update value for that ID returns `logical_forms_display_only`.
They are excluded from entry detail/summary/search-field selectors, value merge
pickers and `{all_fields}`. Explicit field-value tags resolve to an empty string.
Their configuration is validated on form Save as usual.

`Field::process()`/`process_normalized()` reject direct display-only value calls.
`accepts_value()` is false, `format_value()` is empty and `get_query_values()` is
an empty list. Ordinary value type/kind metadata remains available on the base
class; display-only services do not manufacture a value from it. The Registry
requires a Label declaration, and checks Description/Required types when those
settings are declared; it no longer requires irrelevant input settings on every
provider.

## Content settings and output

General contains a builder-only Label and Content. Appearance contains wrapper
CSS classes. There is no public label, Description, Required, Default value,
Placeholder, autocomplete or visibility selector. The normal Conditional logic
modal controls when Content appears. It cannot be a conditional source.

The Content setting uses the shared PHP settings renderer and WordPress editor,
with Visual/Code tabs and the native Media Library button for users with upload
permission. PHP owns its frame/tabs; JavaScript initializes TinyMCE and Quicktags
separately to avoid generating nested wrappers. Each panel lifetime hydrates the
unsaved textarea, mounts once and removes the editor before discarding its nodes.
Initialization/serialization alone does not change the draft or consume Undo.
Visual/Code edits update locally without a REST render request. Save still
validates through PHP and optimistic form versions.

Content is limited to 65,536 bytes. It uses WordPress post-content HTML with
presentation restrictions: form controls, forms, frames, scripts, style elements,
objects and embeds are excluded. Event attributes/unsafe URLs are removed by
WordPress KSES. This applies to configuration saves and rendered output, including
shortcode output. Code means HTML, not PHP or unrestricted JavaScript.

Unknown brace tokens and shortcode text are retained literally, without save-time
merge-tag validation. General shortcodes do not execute by default. WordPress
`caption` is handled through the caption renderer without dispatching other
shortcodes. Dynamic field/user/page defaults and live value interpolation remain
future shared population work, not a second Hidden-only token engine.

Hooks:

- `logical_forms_content_allowed_html( $tags, $field, $context )`: adjust the
  presentation tag/attribute map. Context has `surface=settings` on save or the
  existing field rendering context. Core form/executable tags remain excluded.
- `logical_forms_content_shortcodes( $enabled, $field, $context )`: explicit
  frontend opt-in to general shortcode execution. Default false. The builder
  never executes arbitrary shortcodes, and frontend output still passes KSES.
- Existing `logical_forms_field_wrapper_attributes`,
  `logical_forms_field_markup`, `logical_forms_form_markup` and settings hooks
  remain available. Input-attribute hooks are useful for Hidden; Content does not
  create an input merely because generic rendering prepares attributes.

The content body uses the shared field wrapper and grid classes, without a
`logical-forms-control` input wrapper or submitted `name`. The empty builder
placeholder is not output on the public form. Local preview uses the provider's
allowed-HTML map and remains inert; PHP is authoritative for saved output.

## Hidden settings and values

General contains Label and Default value. Label identifies the field in the
builder, entries and merge pickers; it is not rendered as a public label. Hidden
extends Text for scalar shape, normalization, formatting and text projections.
Its public control is `<input type="hidden">` named
`logical_forms[fields][ID]`, with predictable form/field IDs. Its wrapper remains
hidden with no public grid footprint; the builder shows a disabled text preview
and a Hidden badge.

Defaults seed the initial control only. Submitted empty strings stay empty and
`"0"` survives. Failed submissions retain the posted candidate. Arrays/objects
are rejected. Direct Entry API behavior remains explicit-value based; creating
an entry does not silently apply frontend defaults. Hidden values are ordinary
browser inputs, not secrets or trusted authorization/payment data. Trusted server
integrations use the existing submission-values/validation hooks.

Hidden supports ordinary condition sources. Its target editor says Include /
Exclude this value: inactive values are cleared/pruned, while inclusion never
makes the control visible. This reuses the same Show/Hide storage vocabulary and
evaluation engine. Hidden has no separate visibility selector. An ordinary field
with Hidden visibility retains its original typed control; Internal visibility
remains the separate server-owned entry-only workflow.

Hidden strings are stored in entry `field_values` and indexed through the existing
text index. They are available in detail, selected columns, queries, merge tags,
notifications and versioned Entry API updates. Normal field deletion confirmation
and saved value/index cleanup apply.

## API example

```php
$result = \LogicalForms\API::add_field(
	$form_id,
	[
		'type'     => 'content',
		'settings' => [
			'label'   => 'Instructions',
			'content' => '<p>Please complete the required fields.</p>',
		],
	],
	[],
	$expected_form_version
);
```

Use `type=hidden` and settings `label`/`default` for Hidden. The result retains
the normal `field_id` and saved `form` shape. `get_field`, `update_field`,
`delete_field`, configured objects and REST allocation/rendering use their existing
signatures and permission/version boundaries. Do not submit Content HTML through
the Entry API: change its form field settings instead.
