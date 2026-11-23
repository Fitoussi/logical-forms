# Repeater

`LogicalFormsPro\Fields\Repeater` extends Free's abstract `RepeaterField`
base. One configured parent owns
an ordered collection of submitted rows; its children remain ordinary configured
Field objects with stable numeric IDs. It creates **one entry**, not child forms
or child entries. Section retains its independent, flat child values.

## Builder and limits

Logical Forms Pro ships and registers the concrete Repeater field. Free retains the saved
configuration, row display, search indexes and CSV export. With Pro inactive,
the public form accepts submissions without the Repeater or its children.
The Builder retains the unavailable field and its layout.

Use **Disable field** to stop collecting new rows for a specific Repeater.
The setting can be saved in Free and stays in effect when Pro returns.
Re-enable the field with Pro active to resume collecting rows under the same ID.
Historical rows remain available in Entries and CSV throughout.

Add Repeater, then move supported fields into its child grid. The container always
occupies its own full row. Moving, copying and deleting it use the existing group
commands, cancellation hooks and Undo snapshots. Deleting it also deletes its
configured children and their saved values after the normal warning/Save approval.
Move a child outside first to keep its configuration.

General provides Initial rows, Minimum rows, Maximum rows, Add row text and Remove
row text. Counts are 1–100, defaulting to 1 / 1 / 10. Initial must be between the
minimum and maximum. An empty row is retained and validated; it is not silently
discarded. A row with no required children can contain blank values. Public Remove
removes that draft row only; it does not delete definitions or previous entries.
There is no public row reorder or persistent row-record API in this milestone.

Each public row has Add and Remove controls. Add inserts immediately after that
row; every Add respects the maximum and every Remove respects the minimum.
Retained rows keep their numeric identities and values. All rows share one quiet
outer border with separators. The builder shows disabled sample row controls,
using the configured button text and local preview/Undo updates; those controls
never add or delete configured child fields.

The first milestone supports one level. Group nesting remains prohibited, including
a Repeater inside a Section or another Repeater. CAPTCHA, Page Break, File Upload,
Rich Text and display-only children are deferred. Supported children are Text,
Paragraph, Email, Phone, Website, Number, Slider, Rating, Date, Time, Hidden,
Consent, Dropdown, Radio, Checkboxes, Multi-select, Image Choices, Name and Address.
Extensions explicitly opt in with `supports_repeater(): bool`; the default is false.

Whole-Repeater conditional logic and child Show/Hide groups are supported. A
child can use ordinary form fields or siblings in its own row. The same saved
group runs independently in each row, including rows added during editing. The
Builder offers only eligible sources and retains cycle prevention. Repeated
children cannot be sources for a different Repeater, ordinary field/page/button/
action conditions, or automatic Email recipient/Reply-To fields. No implicit
first-row, any-row or all-rows selection is made.

Public dynamic prefill, No duplicates, Email confirmation and Internal visibility
remain unavailable on children. These combinations fail visibly on configuration
writes. Calculated Numbers remain unavailable as condition sources. Row calculations
can themselves be conditional and only applicable numeric values contribute to
outside totals. See [conditions](conditions.md#repeater-row-conditions).
Ordinary child validation, defaults, masks and supported selection enhancements
continue to use their existing providers. Actions still run once per submission.

## Canonical values and identity

For form 47, Repeater 10 and child Text 11:

```php
$entry['field_values'][10] = [
	'rows' => [
		[
			'id'     => '1',
			'fields' => [ 11 => 'Alice' ],
		],
		[
			'id'     => '3',
			'fields' => [ 11 => 'Bob' ],
		],
	],
];
```

The ordered list preserves row order and duplicate values. `'1'`, `'3'`, etc. are
local row identities, not entry IDs or authorization tokens. Removing another row
does not renumber retained rows. POST uses compact numeric row/child keys; PHP
normalizes that transport into this ordered canonical list. The entry API retains
the explicit `rows` / `id` / `fields` shape. Each row also submits a hidden
`logical_forms[fields][10][1][_row]` identity marker so an
otherwise empty row is retained. Unknown child IDs, duplicate/invalid row IDs and
repeated child values forged at the entry root are rejected.

```html
<input id="logical-forms-47-11-1"
       name="logical_forms[fields][10][1][11]">
```

Compound inputs append their ordinary component keys; multiple choices append
`[]`. PHP supplies row context before a child renders, including its label and
description/error associations. PHP also renders an inert `<template>` for new
rows. JS clones it and substitutes identity attributes, not arbitrary user text.
All live page controls remain mounted during navigation.

Use `API::get_form_object( $form_id )`, `Form::get_field( $repeater_id )` and
`Form::get_group_fields( $repeater_id )` for configured objects. The existing
`API::create_entry()` / `update_entry()` accept the canonical parent value;
patch the parent collection rather than writing a repeated child at the root.
Moving a definition into/out of a Repeater does not migrate historical values.
Historical values remain available through the protected entry API.

## Validation and navigation

PHP validates row counts and calls each child provider with its normal value
shape. A failure includes `fields[parent_id].rows[row_id][child_id]`, preserving
the child's code/message and optional compound-input errors. The parent remains
the page/error-summary target; individual rendered rows receive child feedback.
Existing request/version/permission/transaction and accepted-retry guards apply.

AJAX and page-reload Next run PHP validation before proceeding. JS navigation
retains local checks followed by final full PHP validation. Native no-JS Next and
Submit work in all three modes and preserve initial/recovered rows. Adding and
removing rows require JavaScript; the initial row count remains usable without it.
New Date/Time, rating, mask and enhanced choice controls initialize in their own
subtree; removed rows release owned widget listeners and instances.

## Search, display and merge tags

Canonical values stay in entry JSON. The existing entry index gains `row_path`
alongside field ID, compound component and selection ordinal. For the example,
Text 11's projections have paths `10/1` and `10/3`. Selection ordinal still means
choice position; it is not repurposed as a row number. Ordinary fields use `''`.

Existing field queries match any occurrence. Add `row_scope` to require clauses
to match **one row of that Repeater**, rather than combining different rows:

```php
$result = API::query_entries(
	[
		'form_id'     => 47,
		'field_query' => [
			'row_scope' => 10,
			'relation'  => 'AND',
			'clauses'   => [
				[
					'field' => 11,
					'value' => 'Alice',
				],
				[
					'field' => 12,
					'type'  => 'number',
					'value' => '20',
				],
			],
		],
	]
);
```

Queries return entries, not row records. Numeric, temporal, choice and compound
projections retain their existing semantics. Parent updates atomically rebuild
child projections. Deleting a child removes that column from saved rows while
retaining siblings; deleting the group removes its collection and projections.

`{field:10}` formats the rows; `{field:11}` formats that child's ordered repeated
column, and compound child tags retain their input suffix. Notifications' existing
`{all_fields}` includes the parent once, with its rows, rather than duplicating
empty top-level children. Entry details and list summaries use child formatters.
Entry details present each saved repetition in a mini card, with its child labels
and values on separate lines and subtle separators between children. Child detail
formatters and the shared display filter remain active with row context. Compact
list summaries and mail/merge-tag formatting are unchanged.

## Extension boundaries

Normal child render/processing/validation contexts include:

```php
[
	'field_id'    => 11,
	'repeater_id' => 10,
	'row_id'      => '1',
	'row_path'    => '10/1',
]
```

The renderer also supplies `input_name`; providers should honor the standard
Field attributes/context instead of reconstructing a top-level name. Existing
`logical_forms_field_validation` and rendering filters remain the PHP boundaries.
Each browser event originates from the actual form and bubbles:

- `logicalforms:repeater.row_added`: initialize extension controls in `detail.row`.
- `logicalforms:repeater.row_removing`: cancelable before widget teardown/removal.
- `logicalforms:repeater.row_removed`: cleanup/observation after removal.

`detail` contains `form`, numeric `repeaterId`, `rowId`, `rowPath` and the row DOM
element. Resolve connected fields within that row; a numeric child ID alone does
not identify one rendered repetition. Nested ancestry and per-row actions remain
later contracts, not implied support.

## Development storage change

Database version 6 installs the current index directly. The local development
index was converted once by adding `row_path` with an empty default and extending
its unique key. Existing entry JSON and index values were retained. There is no
permanent version-5 converter, new table or Logical Profiles change. Form schema
5 and entry/index logical format 1 remain unchanged. See [database](database.md)
and [acceptance report](</Users/Fitoussi/Documents/ChatGPT/WPGEO Development/logical-forms-planning/repeater-2026-11-02/REPORT.md>).

The November 2 row-interface follow-up converted the one existing development
Repeater collection's `r2` / `r3` identities and matching index paths to `2` / `3`
once, retaining values/order and advancing its edit version. No runtime legacy
adapter or database structure change was added.
