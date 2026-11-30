# Choice fields and searchable selects

The dedicated [Image Choices](image-choices.md) provider now shares this editor,
membership validation, defaults, formatting and indexing. Its mode-independent
list contract and attachment metadata are documented separately; ordinary Radio
and Checkboxes do not gain image controls.

## WordPress taxonomy choices

Dropdown, Radio, Checkboxes and Multi-select support `choice_source` set to `taxonomy`.
Set `choice_taxonomy` to a WordPress taxonomy name and optionally set
`choice_excluded_terms` to a list of term ID strings. The builder groups
taxonomies by post type, showing shared taxonomies under each applicable type.
The builder previews the choice values used by the public form and its
conditional rules.
Terms are available even when no posts use them. New entries store the term
IDs as strings and the field resolves their current WordPress labels.

Manual choices and their defaults remain available by setting `choice_source`
to `manual`. Taxonomy-backed fields start without a static selection and
can still use the field's supported prefill sources. If a site's taxonomy
provider is unavailable, the field has no term options.

Create Posts feeds can select taxonomy-backed fields by matching their
taxonomy with the destination post type. Taxonomy choices also work on
forms without a Create Posts feed.

## Selection limits — October 31

Checkboxes and Multi-select expose `min_selections` and `max_selections` first in
Advanced. Both are blank/unlimited by default and use whole-number string
settings. Explicit zero is a real bound. Radio and Dropdown do not expose them.

Limits count distinct canonical saved values; `"0"` is a selection. Empty optional
values remain valid even with a minimum. Required controls emptiness separately.
For exactly two selections, set both bounds to `"2"`; enable Required if an empty
response must also be rejected. Blank defaults remain valid for Required fields.

Negative/fractional bounds, minimum above maximum, minimum above the available
manual choice count and Required with maximum zero are invalid settings. A nonempty
default must satisfy the limits and current-choice membership. A maximum above
the number of choices is harmless and allowed. Values are rejected, not truncated.

The existing Field/Entry APIs accept the settings normally, with version checks.
`Choice::validate()` checks membership before count limits; failures use
`logical_forms_min_selections` / `logical_forms_max_selections`. The field's custom
invalid message can replace their text while preserving the codes. Existing
field validation filters and submission hooks still run through their normal paths.
No new hook, table or stored value shape is introduced; saved values remain string
lists with one indexed selection per existing query projection.

Browser validation uses the native controls for both ordinary and Tom Select
Multi-select. Feedback is submit-first, then updates as the visitor corrects the
value. It does not disable extra choices or silently discard selections. PHP also
enforces the limits for no-JS submissions and entry value creation/editing. Existing
entries are not rewritten when settings change; only later writes are validated.

## Existing choice contract

October 28, 2026. Implemented types are `select` (Dropdown), `radio` (Radio buttons)
and `checkboxes`, plus `multiselect` (Multi-select), using the existing Field/Forms/Entries APIs. Other,
pricing, dynamic sources and conditions were outside that original milestone. No table,
schema marker, migration or option allocation counter was added.

## Settings and values

```json
{
  "type": "select",
  "settings": {
    "label": "Service",
    "required": true,
    "choices": [
      {"label": "Design", "value": "design"},
      {"label": "Customer support", "value": "support"}
    ],
    "defaults": ["support"],
    "placeholder": "Select an option"
  }
}
```

Radio, Checkboxes and Multi-select use the same settings except placeholder. Common help/visibility settings
retain their existing defaults. New fields start with First/Second/Third choices,
values `first`/`second`/`third`, and no default selection.

The field keeps its numeric ID. Choices have ordered label/value pairs, with no
additional IDs/keys. Values must be unique, nonempty UTF-8 strings without leading/
trailing whitespace or control bytes. Numeric strings including `"0"`, Unicode and
ordinary punctuation work. They are never slugified/case-folded on submission.
Labels are nonempty plain text; duplicate labels are permitted, duplicate values
are not. Defaults is a native list of current saved values: zero/one for Dropdown
and Radio, zero/many for Checkboxes and Multi-select. Single-selection field values
remain strings; multiple-selection field values are native string lists, with `[]`
for no selection.

Use existing `API::get_field()`, `add_field()`, `update_field()` and `delete_field()`.
Sending `settings.choices` replaces the whole ordered list; unspecified settings
remain unchanged. Update defaults in the same patch when removing/changing their
value. Full configuration validation and held form versions remain authoritative.

`Choice::choices_setting()` declares control/value type `choices`;
`Choice::choice_defaults_setting()` declares control `choice_defaults` and value type
`string_list`. Registry field value declarations support `string` and `string_list`,
both with text query descriptors. There is no separate choices CRUD API.

## Editor and presets

The saved builder shares one modal editor for all four providers. The sidebar
shows the choice count and Manage choices button; rows live only in the dialog.
The dialog keeps its heading/Close and Done controls visible while its body
scrolls. It edits the current local draft; Close, Done and Escape all retain those
draft changes, and Save form persists them. Undo remains available after closing.
Defaults, Clear defaults, Show values, drag and keyboard reordering (Alt+Up/Down
on the drag handle), add/remove, Bulk add and presets retain their existing behavior.
Presentation toggles do not dirty the form. With Show values enabled, label and
value inputs sit side by side beneath shared Label/Value headings. Each input
retains its own accessible name. Add predefined choices has a quiet accent treatment;
fixed action buttons reuse the shared icon CSS map.
Checkboxes and Multi-select use independent checkbox default selectors; Dropdown and Radio use
radio selectors. Clear defaults clears all selected defaults in either mode.
Each row has +/−: + inserts immediately below and focuses the new label, while −
removes that row. Add choice at the bottom appends. There are no visible Up/Down
buttons; keyboard reordering is provided on the drag handle.
The saved builder sidebar is 400px on desktop, retaining its narrower tablet and
stacked mobile layout.

Bulk add accepts one choice per line: `Label || value` supplies a separate saved
value, while a plain label (or empty value after `||`) uses that label as its value.
Both parts are trimmed; blank labels are skipped. The first `||` separates them;
any further `||` belongs to the value. Exact duplicate values use the existing
skip behavior. For example `Zero || 0` preserves the string `"0"`. Bulk insertion
remains one undoable local transition; PHP validates the complete settings on Save.

Radio and Checkboxes builder cards show the first five choices and `+N more choices`.
`Choice::BUILDER_PREVIEW_LIMIT` controls that canvas-only limit. Saved settings,
default membership, Dropdown/Multi-select options, frontend shortcode output and
the protected visitor-style Preview retain the complete lists.

New empty rows can derive values from label typing until explicitly edited.
Saved/reopened rows preserve values after label edits. Explicit value edits remain
allowed and never rewrite existing field values. Auto-follow is local to the new row's
editor session, not a persistent label/value binding.

Bulk entry accepts one label per line. Bulk/presets append; exact existing values
are skipped and defaults survive. Presets include Languages, Countries/territories,
US states + DC, Days and Months. Search matches labels/values; select shown and
deselect all control insertion. Existing values are disabled. An existing label
with a different value is flagged; deselect these conflicts before Add. Closing
without Add changes nothing. Inserted choices are independent editable rows, with
no runtime catalog link or automatic saved-form update.

Catalogs and interaction patterns were adapted from Profiles into Forms-owned
code. There is no runtime dependency or change to Profiles. See
[data attribution](../../licenses/choice-presets.md). There is no new fixed choice
count limit; existing form/document/request bounds apply without silent truncation.
The standalone browser-only drag prototype keeps its existing palette.

## Defaults, rendering and field value validation

`Field::default_value(array $field)` returns initial display state (base `''`).
Choice fields return their configured default. `Field::render()` uses it only
with explicit `initial: true` context. The frontend sets that on initial display
and saved Preview; the builder previews defaults. Error redisplay, entry reads,
field value patches and processing never substitute defaults for missing/empty values.

`Field::is_group()` defaults to false. Radio and Checkboxes override it for fieldset/legend,
unique per-option labels/IDs and help/error associations. Repeated shortcode
instances are independent. Radio, Dropdown and Multi-select have an opt-in General checkbox,
`show_clear_selection` (default `false`). When enabled for an optional field,
progressive Clear selection appears only while a choice is selected. Required
fields suppress it while retaining the preference. Native radios do not toggle
off on a repeated click. Dropdown/Multi-select support this preference with native
and Tom Select controls, including newly added repeater rows. Clearing emits the
normal change event and returns focus to the control; form reset restores defaults
and updates the clear button. Without JS the inactive clear control is hidden.
Dropdown's Placeholder setting sits next to Choices in General. When conditional
logic clears the selection, a configured placeholder becomes visible again.
An empty Placeholder setting omits that generated option entirely. On initial
render, an explicit default takes priority; otherwise the first currently
available choice is selected automatically, including taxonomy choices and the
string value `"0"`. This initial value also feeds prefill and conditional logic.
A configured placeholder keeps the unselected initial state unless an explicit
default is present. The built-in `Select an option` placeholder is unchanged.

Clearing an optional dropdown, or clearing it through conditional hiding, still
leaves it unselected rather than immediately applying its initial default again.
Form reset restores its initial selection. Missing submitted values do not gain
defaults: Required validation and choice membership remain authoritative. Error
redisplay retains submitted choices; with no placeholder, a native select with
no selected option naturally displays its first choice. Defaults are not written
into the saved form or into recovered entry values.
Checkbox controls use `logical_forms[fields][FIELD_ID][]`; group requiredness is checked on the
server as at least one selection, without requiring every individual checkbox.

`Field::empty_value()` defaults to `''`, with `[]` for Checkboxes/Multi-select. The shared
processor uses that value for missing controls; `default_value()` is used only
for explicitly initial rendering. Optional omitted multiple-selection fields store `[]` and no
index rows. An omitted partial-patch key preserves the existing field value; explicit
`[]` clears an optional multiple-selection field value. Required empty lists fail validation.

The provider rejects scalar, associative, nested and non-string selections. It
deduplicates exact strings and sorts them with `SORT_STRING`, preserving `"0"`,
Unicode and punctuation. Every selection must match a current choice. Canonical
set order is independent of display order. Original request JSON is bounded before
deduplication; existing 1 MiB JSON, 2 MiB text and 2,000-descriptor limits still apply.
Each list item counts toward text bytes. The final native POST marker continues
to reject input truncated by PHP's configured `max_input_vars` limit.

Normalization rejects incompatible shapes; requiredness and exact membership
validation apply to both visitor submissions and protected API field value writes.
Native input constraints do not replace server validation. Error redisplay retains
submitted choices, including empties, instead of applying defaults.

Entries and their existing text index store saved values. Search with ordinary
`field_query` clauses and saved values; `case_sensitive: true` uses exact matching.
Checkboxes and Multi-select emit one row per selected value with an empty component and a stable
zero-based ordinal, and none for `[]`. Equality means the set contains that value;
it does not compare the entire set. EXISTS-based filters return each entry once.
Set equality/all/none search operators remain deferred.
Changing/removing an option retains existing field values/index rows. Formatting uses
current labels, otherwise an escaped raw value plus an unavailable-choice marker.
New/explicit field value writes must use current choices; untouched partial-patch field values
remain unchanged. Whole-field deletion retains cleanup-on-form-Save behavior.

Entry output, Email individual/all-fields tags and Confirmation field tags use
provider formatting. `Registry::format()` uses the composed registry with a raw
fallback when providers are unavailable. Destinations own escaping; API field values
remain raw values. Query parameters expand human labels and URL-encode once.
An explicit raw-value merge modifier is deferred; unknown tags stay literal.
Prepared email payloads still freeze at acceptance, without worker reformatting.
Lists display current choice labels in configured order, with unavailable values
retained visibly. Plain text uses comma separation; entry HTML uses escaped labels
separated by line breaks. Retry fingerprints canonicalize list order/duplicates
before accepted-attempt lookup, without consulting mutable choices or rerunning
actions. A changed selection set under the same request identity still conflicts.

## Multi-select and Enhanced control

`MultiSelect extends Choice` declares `multiselect` with `string_list`
field values. It inherits the same defaults, normalization, validation, index projections
and formatting as Checkboxes. It renders a standard labeled `<select multiple
size="4" name="logical_forms[fields][FIELD_ID][]">`, without an artificial empty option.
Required means at least one selected option. Multiple defaults apply only initially;
missing submissions and explicit clears never receive those defaults again.

Dropdown and Multi-select expose native boolean `settings.enhanced`: **false by
default for Dropdown**, **true by default for Multi-select**. Use the ordinary
versioned field APIs/builder option to change it. Presentation does not change the
field value shape, choices, stored field values or index. Dropdown remains a scalar string.
The disabled builder preview stays native; frontend and saved Preview support the
enhancement. There is no second choices editor or separately saved widget state.

Enhanced selects use the locally bundled Tom Select 2.6.2 with label search, current
choice order, no free-text creation and removable chips for multiple selections.
Single Dropdown closes after selection; Multi-select stays open for more choices.
Optional enhanced Dropdown and all optional Multi-selects have a progressive Clear
selection button. Native controls remain authoritative for normal POST transport.
The enhancement is a separate script enqueued only when rendered markup contains
an opted-in select; repeated forms load it once. No CDN or new dependency is used.
Notices for Tom Select and bundled dependencies are in `build/licenses/choice-select.txt`.

With JavaScript unavailable or the enhancement asset blocked, the native control
remains visible and usable. When initialized, the native select is visually hidden
and removed from the accessibility tree; the replacement input retains the label,
help/error references and required state. Form reset and page restoration sync the
control with native values. PHP membership, shape, resource and version checks
remain authoritative for every field value write.

## PHP extension points

Existing registration, attribute, submission, entry and action hooks remain.
Validation and submission hooks receive the declared native field value: a string for
Dropdown/Radio or a canonical string list for Checkboxes/Multi-select. Shape and membership
checks run before extension validation; hooks cannot authorize forged choices.

| Hook | Contract |
| --- | --- |
| `logical_forms_field_validation` | `$result, $value, $field, $form, $context`; initial result true, after core required/provider checks pass. Return true or WP_Error; preserve earlier errors. Canonical values cannot be rewritten here. |
| `logical_forms_field_validation_FORMID` | Same arguments, after global success. |
| `logical_forms_field_validation_FORMID_FIELDID` | Same arguments when the caller supplies field ID and prior hooks pass. |
| `logical_forms_choice_attributes` | `$attributes, $choice, $field, $context`; before safe attribute output. Identity, selected/checked, disabled, required and error associations remain core-owned. Presentation cannot authorize values. |
| `logical_forms_choice_presets` | `$presets, $context`; editor-only map before projection. Groups have a label and saved-value-to-label choices map. Malformed groups are omitted; exceptions/non-arrays produce an empty catalog. Never changes saved forms. |

`Field::process()` has an optional third context array. Entry preparation
supplies `field_id` and operation `entry_create` or `entry_update`; the current form
is supplied separately. Standalone callers may omit context; only scoped hooks
with available identities run. Use named methods for owned WordPress callbacks.
Hooks never bypass permissions, versions, requiredness or allowed-value checks.
A future dynamic source must resolve consistently during render/validation/API
writes; these static preset/attribute hooks are not dynamic-choice authorizers.

## JavaScript extension points

`builder.setChoices(fieldId, choices, defaults = [])` returns boolean, changing
both settings in one local transition. Read detached settings with `getField()`;
`updateField()` can also update choices through the same event path.

`choices.before_change` is cancelable; `choices.changed` observes accepted draft
changes. They include builder/formId, fieldId, next `field`, `previous` configuration,
source and operation. Editor operations are add/remove/reorder/edit/defaults/bulk/
preset; generic replacements and Undo use replace (Undo is identified by source).
The usual field-update events fire once as well. Cancellation changes neither
state nor after-events. Bulk/preset insertion is one transition. Whole-field
creation/removal uses the existing field lifecycle instead.

Commands enforce draft shape, provider-specific default cardinality and membership.
Incomplete labels/values or empty lists can exist as unsaved edits; server Save
rejects invalid complete configuration. No choices are silently discarded.
The editor uses local standard previews, explicit REST refresh/Save, safe
stale-response handling and Undo.
Unmount cleans dialog/Sortable resources. No request allocates an individual option.

`Admin/Forms/Builder/ChoicesEditor` renders the fixed interface through
`templates/admin/choices-editor.php` on initial load and explicit REST refresh.
`logical_forms_choices_editor_html($html, $field_id, $option)` filters that escaped
fixed markup; retain the `data-choice-*` bindings. Setting attributes and native
default-selector attributes still use the existing safe attribute adapter.

The documented source is assets/js/_builder-choices.js. parseBulkChoices() reads
bulk label/value pairs, appendChoices() plans insertion and choiceShape() checks
native draft shape. mountChoices() binds the PHP interface and generates repeatable
choice/preset rows plus options from the form-scoped preset catalogue. It delegates
accepted state/history to the builder's change callback. commit() reads current
rows and restores accepted state on cancellation. Fixed PHP markup is retained
during row edits. WordPress jQuery handles routine DOM/events; native dialog and
Sortable APIs retain their lifecycle. Cleanup destroys Sortable, releases named
event namespaces and closes dialogs before the owning settings panel unmounts.
