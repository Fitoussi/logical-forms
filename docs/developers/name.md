# Structured values and Name

Implemented October 29, 2026. `Fields\Name` now extends `Compound`, which extends
`Field`. Shared helpers moved into that parent; Name's settings, messages, markup,
ordering and dragging remain unchanged. There is one
numeric field ID, with stable inputs `first`, `middle`, `last`; inputs do not
allocate additional IDs or database records.

## Settings and editor

Name declares `$value_type = 'object'`. Its `inputs` setting is an ordered list of
exactly three configurations, each containing `key`, `enabled`, `label`,
`required`, `placeholder`, `default` and `description`. First and Last start
enabled, Middle disabled; all optional. At least one input must stay enabled.
Labels are required. Text settings allow 255 characters, descriptions 1,000.

```php
$inputs = \LogicalForms\Fields\Name::input_defaults();
$inputs[0]['required'] = true;
$inputs[1]['enabled'] = true;

$result = \LogicalForms\API::add_field(
	$form_id,
	[
		'type' => 'name',
		'settings' => [
			'label' => 'Your name',
			'inputs' => $inputs,
		],
	],
	[],
	$expected_form_version
);
```

The builder uses existing custom-control registration (`name_inputs`) and one
hidden JSON-bound control. Compact rows have a shared settings icon and expand to
Label, Placeholder, Description, Default value and Required, in that order. All
five settings appear directly in the expanded input; there is no nested Advanced
section. Enablement remains visible. Name and Address share medium-height headers
and consistent heading/content spacing. Reordering adds no status message.
Dragging changes order without changing keys; handles also support Alt+Up/Down.
Existing history, duplication, REST rendering/save and builder hooks apply.
There are no layout presets or independent input CRUD APIs. The common parent
`required` setting is derived from enabled required inputs for shared markers;
it has no second editable checkbox.

Nested text settings use the same WordPress text normalization as ordinary field
settings: single-line values are trimmed/sanitized and descriptions preserve line
breaks. Ordinary whitespace while typing is not a settings error. Name's live
editor stays mounted during local preview updates, preserving the open input
section even when a checkbox click leaves focus outside the panel.
Input text, flags, defaults, descriptions, visibility and order update locally
without render requests. See [local previews and explicit refresh](builder-javascript.md#local-previews-and-explicit-server-refresh).

PHP renders every predefined input section and its five settings through the same
Settings UI as ordinary field options. Name's render_inputs_setting() delegates to
Compound::render_inputs_editor(); get_input_settings_fields() declares the native
controls. Explicit label associations, descriptions, checkbox and textarea markup
therefore follow the shared renderer. This does not create child Field objects.

The documented source adapter is assets/js/_name-inputs.js. mountNameInputs()
delegates to assets/js/_compound-inputs.js with ordering enabled and Name's existing
DOM hooks, returning its Sortable cleanup callback. hydrateRows() fills existing
PHP controls from the unsaved draft and moves existing rows into draft order.
commit() publishes the hidden JSON value; finishDrag() copies the DOM order back.
Keyboard reordering also moves the original nodes, preserving disclosure state
and PHP-filtered markup. JS no longer constructs these controls or sections.
DOM operations/events use WordPress jQuery through a local alias; the
setting-controls bundle declares that dependency.
The bound control still dispatches a native bubbling input CustomEvent with
detail.record, preserving builder listeners and Undo grouping.

For PHP presentation filters and their arguments, see
[compound input settings](settings.md#compound-input-settings). The nested native
controls use separate input_settings names; the original hidden JSON control
remains the sole settings transport. No entry/form document conversion is needed.

## Values and validation

```php
$field_values = [
	5 => [
		'first' => 'Ada',
		'middle' => '',
		'last' => 'Lovelace',
	],
];
```

Normalization accepts only known string parts, fills missing parts with empty
strings and applies `sanitize_text_field()`. Scalars, lists, unknown keys, nested
part values and nonempty disabled inputs fail. Each enabled required input is
checked independently, with a 255-character Unicode limit. Defaults are initial
display only, never substitutes for missing submitted values. `empty_value()`
returns the complete three-key blank map.

`get_inputs()` returns ordered metadata keyed by part, including disabled parts
for historical reading. `validate_required()` / `validate()` and existing
validation hooks may return `WP_Error` with
`inputs[part] = ['code' => ..., 'message' => ...]`. Entry preparation retains these
alongside the whole-field error. Render context `input_errors` supplies part
messages; summaries link to the first failed enabled input in current order.

Frontend markup is one fieldset/legend and shared control wrapper, then enabled
input containers with real labels. Names are `logical_forms[fields][5][first]`;
IDs are `logical-forms-FORM_ID-5-first`. Autocomplete, required, maxlength and
description/error associations are native. Inputs share width and stack on mobile;
there are no inline layout styles. Standalone Preview uses the same compound
names and IDs. Repeated embeds retain the existing shared-ID and feedback limitations.

## Storage, updates and search

Entry API signatures and version checks stay unchanged. Maps live inside the
existing `field_values` JSON column; no new table, schema marker or migration.
Omit an entire field in an update to retain it. A supplied Name map replaces that
whole field: missing parts become blank. `[]` clears an optional Name; required
inputs still fail. Hiding an input preserves historical saved values. Deleting
the whole field uses existing confirmation/Save cleanup for its map and index.

Name emits a full-name text projection (`component = ''`, canonical first/middle/
last order), plus nonempty named component rows with ordinal 0. Existing
`field_query` clauses can select `component => 'last'`. Search order stays stable
when presentation order changes. Whole-name display follows current input order.
Entry detail shows current part labels; lists show a compact full name. Missing
providers fall back to escaped readable JSON without revalidating old values.

Other providers may declare `object` and own their keys, normalization, validation,
formatting and projections. Native associative arrays can contain strings, finite
numbers, booleans, null, maps and ordered lists. Core rejects PHP objects,
resources, invalid UTF-8, containers over 1,000 children and nesting beyond 16
levels, before object serialization. Existing overall byte/projection bounds stay.
Use PHP arrays, not `stdClass`. An empty PHP array is ambiguous; object providers
can use `[]` as empty. Name normalizes it to its complete map. Arbitrary top-level
repeater lists remain later work.

Retry identity recursively sorts map keys while preserving nested list order and
duplicates. Existing top-level choice lists retain deduplicated set semantics.
Accepted retries still resolve before loading current providers. Storage decoding
does not call providers to read a saved map.

## Merge tags and hooks

`{field:5}` formats the full Name; `{field:5.first}`, `.middle`, `.last` address
declared parts. The picker shows enabled inputs with current labels. Known hidden
parts remain readable through their tag. Deleted field references produce empty
text; unknown tags/parts stay literal. Content is not scanned for tag validity on
Save. Confirmation, Page/Redirect query parameters and email subject/body share
plain-text resolution; each caller retains HTML escaping, header validation or
URL encoding. `{all_fields}` includes one formatted Name. Frozen mail payloads
and worker behavior are unchanged.

- `logical_forms_field_input_attributes($attributes, $input_key, $field, $form, $context)`
  extends each Name input, preserving core identity, value, required/disabled and
  ARIA associations, including builder preview.
- `logical_forms_merge_tags($groups, $form, $context)` extends picker groups.
  The legacy surface is `confirmation` or `email`. The `destination` key
  identifies the exact setting. See [merge-tag registration](merge-tags.md).
- `logical_forms_merge_tag_value($value, $tag, $entry, $form, $context)` extends
  one plain-text substitution. Nonstring returns retain the original. Surfaces
  are `confirmation`, `query_parameters`, `email_subject`, `email_body`.
- Existing registration, validation, entry/submission and public rendering hooks
  keep their signatures and current native array payloads.
