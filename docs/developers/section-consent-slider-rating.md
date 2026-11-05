# Section, Consent, Number Slider and Rating

These Free providers reuse configured Field objects, numeric IDs, versioned APIs,
REST allocation/rendering and local builder settings. The original four-field batch added no table or library. Section now uses
the explicit container layout described in [Section groups](section-groups.md).

| Type | Class | Palette | Stored value |
| --- | --- | --- | --- |
| `section` | `Section extends Group` | Layout & Content | None (`display_only`) |
| `consent` | `Consent extends Field` | Basic | Structured acceptance and displayed wording |
| `slider` | `Slider extends Number` | Basic | Canonical decimal string |
| `rating` | `Rating extends Number` | Basic | Whole-number string, or optional `""` |

## Section

General has Heading (`label`) and Description (`help`). Appearance has CSS classes
and Show divider (`divider`, default true). Escaped `h3`/plain description/divider
use a full-width main row; builder text appears once. Section is now an explicit
container of independent fields, with an optional heading. Its conditions apply
to public children through explicit membership. It is not a repeater or accordion.
See [Section groups](section-groups.md) for layout, APIs and cascade deletion.

The existing display-only contract omits values, projections, entry detail, value
merge-tag pickers and email aggregates. Forged browser candidates are ignored;
explicit Entry API writes are rejected. Section cannot supply a conditional source.

## Consent

General has Label, Checkbox label (`agreement`), Description (`help`) and Required
(default true, optional agreements allowed). Appearance has CSS/accessible Hide label;
Advanced has Admin label. There is no prechecked default, custom saved token,
dynamic population or Hidden/Internal visibility control. Normal conditions apply.

Checkbox label HTML allows only `a[href,title,rel]`, `strong`, `em`, `br`.
Description uses the existing Visual/Code editor, additionally supporting paragraphs,
lists, blockquotes and h3/h4 headings, with a 64 KiB bound. PHP sanitizes settings
and output; the local preview uses the same policies. Shortcodes never run and
form/script/media markup is excluded. Nonempty Description renders in a subtle
bordered block below the checkbox by default; ordinary Appearance placement
overrides remain available. Existing saved placement choices are preserved.

The fixed description wrapper comes from PHP via `Field::render_description()`;
Consent specializes that protected method. Local builder edits update its content,
without REST, preserve the original description node and keep one WordPress editor.
The native checkbox submits **string `"1"`**. Missing/unchecked is **string `""`**;
Booleans, integers, arbitrary strings and the agreement label are rejected. Browser
submissions cannot supply a wording snapshot. Required uses JS/native browser and
PHP validation. A failed retry can redisplay submitted acceptance; that is not an
initial configured default.

PHP attaches the validated configuration when processing a native token. The
canonical entry value uses the existing field-values JSON, with no new table:

```json
{
  "accepted": true,
  "label": "Privacy consent",
  "checkbox_label": "I accept the privacy policy.",
  "description": "<p>How this information will be used.</p>"
}
```

An unchecked optional Consent records `accepted: false` and the displayed wording,
including when the browser omits the unchecked input. Conditionally inactive
Consent is omitted through the existing applicability rules. Repeater children
capture independent snapshots in their existing row values and keep row-aware
acceptance indexes.

Protected Entry APIs accept native tokens for new captures or canonical snapshots
for round trips/imports. Existing snapshots are not regenerated after a wording
change or an unrelated entry edit. Canonical snapshot imports are trusted API
writes, not proof of a visitor action. Previously stored local values must be
converted once if present; unknown historical wording uses null for all three text
properties, never today's text. No permanent scalar-storage adapter is provided.
The November 2 local audit found no saved Consent values requiring conversion.

Ordinary formatting/merge tags/emails return translated Accepted/Not accepted and
the saved checkbox wording, excluding the longer description. Explicit
`{field:ID.description}` resolves the stored description as plain text and appears
in the merge-tag picker. Entry details use `Consent::format_entry_value()` to show
the original title and formatted agreement block, including within Repeater cards.

Text queries and conditions still use `"1"`/`""` through provider projections;
wording is not a conditional source. JS reads native checkbox state within the
actual form root. Existing validation, entry-display and merge-tag filters retain
their flow; PHP validation filters now receive the structured canonical value.

This replaces the initial no-history policy. Generic held form-version checks
still reject stale submissions. The snapshot preserves displayed form wording;
it does not archive the contents of linked websites/PDFs, create a form-revision
subsystem or add a consent-withdrawal/audit-ledger workflow. The entry's existing
submission timestamp remains authoritative.

## Number Slider

Extends Number for exact decimal normalization, bounds, increments and numeric
indexing. Defaults: Minimum `"0"`, Maximum `"100"`, Step `"1"`, Default value `"0"`.
All four are required numeric strings; maximum exceeds minimum, step is positive,
and the initial position must be in range/on step. Bounds and step are General;
Default value is Advanced. No Placeholder, Autocomplete or misleading Required
switch: a native slider always has a position. A missing active submitted value
fails PHP validation rather than silently injecting its configured default.

Native range inputs use browser numbers. The configured range/default and step
must fit 15 total digit positions (largest integer part plus largest fractional
precision), with at most 6 decimal places. Ordinary Number supports larger exact
quantities. Storage/PHP validation still use strings and Decimal, never floats.

JS updates an associated output on keyboard/pointer input, reset and visibility.
Without JS the native range remains keyboard-operable/submitted; the JS-only
readout stays hidden to avoid showing stale text after adjustment. The accessible
native range exposes its current value. Conditional hiding disables/omits it and
resets its position to the initial value before reactivation. Zero/negatives work.

## Rating

General has Label, Description, Maximum rating (`scale`, strings `"2"`–`"10"`,
default `"5"`) and Required. Shared Appearance/Advanced remain available. No default
rating or half-stars. Native labeled radios and one fieldset legend provide
keyboard/no-JS selection; CSS decorates stars and focus. Rating has no separate
Clear selection button. With JS, clicking the selected star or activating it with
Space clears its value; activating an unselected star selects it. Native arrow-key
selection remains unchanged. Required still rejects an empty rating during normal
validation. Without JS, native radio selection works and an untouched optional
group can be submitted empty; repeat-activation clearing requires the enhancement.

With a fine hover-capable pointer, hovering a star colors that star and all lower
scores. This is CSS presentation only: the native checked value changes only on
selection, and leaving restores the committed score. Hover emits no input/change
events. Keyboard focus/arrow selection and reset retain native behavior; touch
activation selects or clears without a sticky hover preview. Inert disabled
builder controls do not use this hover preview. The separate Radio field has an
opt-in `show_clear_selection` setting and retains native re-click behavior.

After numeric normalization, PHP requires a whole value from 1 through the current
scale. Required is independent of scale. Stored numbers are not clamped/replaced
when the scale later changes; value updates validate current settings. Formatting
returns the stored number, independently of current scale. Surveys, aggregation,
NPS, reports, half-stars and an icon/color designer are later features.

Rating overrides `get_validation_options()` with the shared `Field` metadata.
It retains Required/custom messages without reading Number-only `min`, `max`,
`default` or `step` settings. Native radios supply the available browser values;
PHP still validates the configured whole-star scale. Number and Slider continue
using Number's range/step messages. No saved settings or value shape changes.

## APIs, hooks and ownership

```php
$result = \LogicalForms\API::add_field(
	$form_id,
	[
		'type'     => 'slider',
		'settings' => [
			'label'   => 'Estimated hours',
			'min'     => '0',
			'max'     => '20',
			'step'    => '0.5',
			'default' => '2',
		],
	],
	[],
	$expected_version
);
```

Use existing get/update/delete-field and create/update-entry signatures and
versions; see [Forms](forms.md), [Entries](entries.md). Slider/Rating use numeric
field queries (`type => 'number'`) and existing `value_number`/`numeric_value`
column/index. Consent uses text queries. No separate persistence service exists.

Existing registration/settings/UI filters, `logical_forms_field_validation` with
form/field variants, input/wrapper/markup and form-rendering filters apply. There
is no duplicate per-type event pipeline. Builder added/updated/duplicated/rendered/
unmount/Undo/save events remain shared. Frontend visibility uses the existing
`logicalforms:field.visibility_changed` event. PHP supplies fixed settings and
initial preview markup; JS only hydrates drafts and clones repeated Rating controls
for scale changes. See [Fields](fields.md), [settings](settings.md),
[conditions](conditions.md) and [builder JS](builder-javascript.md).
