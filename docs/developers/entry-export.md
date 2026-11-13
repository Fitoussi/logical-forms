# Entry CSV exports

Logical Forms → Tools → Export → Entries (left sidebar) exports one saved form at a time.
Choose columns and Inbox/Unread/Spam/Trash, From/Through, field-search and test-entry
filters. Update filters refreshes the matching count. Download CSV includes every
match, independently of the Entries table's current page. Select all and Deselect
all update the columns in place with JavaScript and use a native GET without it.
The download works either way. A form-specific Entries shortcut carries its
filters and the explicit summary-search field identities into Tools.

The Tools presentation uses General-style Form / Filters / Columns section rows,
with shared titles, spacing and controls. Matching counts sit with Filters; column
checkboxes use a compact grid. Controls and action buttons align in one capped
column and stack below 1001px. The form chooser and filter update use native GET,
and Download CSV uses a protected POST with the selected column IDs.

Only users with `manage_options` can read/export entries. The native POST also
verifies the `lforms_tools` nonce. Export never marks entries read, revalidates
their values, sends notifications or changes stored data. There is no new REST
route, database table, migration, cron task or persistent export job.

## PHP API

Call after ordinary provider registration. Check results with `is_wp_error()`.

```php
$columns = \LogicalForms\API::get_entry_export_columns( 669 );
$stream = fopen( 'php://temp', 'w+b' );

try {
	$result = \LogicalForms\API::export_entries(
		669,
		[
			'columns' => [ 'entry.id', 'entry.created_at', 'field.5.first', 'field.20' ],
			'query'   => [ 'status' => 'accepted' ],
		],
		$stream
	);

	if ( ! is_wp_error( $result ) ) {
		rewind( $stream );
		// Read or copy the complete CSV here.
	}
} finally {
	fclose( $stream );
}
```

The API returns `rows`/`columns` counts or `WP_Error`. It does not close the caller's
stream, emit HTTP headers or exit. Discard partial stream content on error. Omitted
`columns` selects Entry ID, Submitted and the form's value-bearing fields; an
explicit empty/unknown/duplicate selection is rejected. Descriptor keys identify
columns independently of their display labels. Metadata uses `entry.KEY`, ordinary
fields `field.ID`, components `field.ID.KEY`.

`query` accepts the protected [Entries query](entries.md) filters. Form scope,
ascending ID order, page size and full-entry projection belong to the exporter;
table pagination is deliberately ignored. Entry timestamps in CSV use site-local
`Y-m-d H:i:s` with a timezone-qualified heading. Date-filter controls represent
inclusive local calendar days, including DST, converted to UTC query bounds.

## Field formatting

Configured Fields own two methods:

- `get_export_columns(): array`: stable relative keys mapped to labels; `''` is
  the ordinary single-column key. Display-only fields return no columns.
- `get_export_value($value, string $column = ''): string`: plain saved content.
  The base uses `format_value($value, 'csv')` or `format_input_value()`.

Compound fields expose all declared components, including currently disabled
inputs. Section children remain independent columns. Repeater has one multiline
cell with numbered saved rows and child label/value lines; its children do not
also appear as unrelated top-level columns. Row order and empty rows are retained.

Choice fields export saved values, one per line for multiple selections. Date and
Time stay canonical `YYYY-MM-DD`/`HH:MM`, independently of display settings. Numeric
fields keep canonical numeric strings. Rich Text becomes readable plain text.
Uploads produce saved URLs or explicit unavailable-file IDs, never server paths.
Consent exposes acceptance plus recorded field label, checkbox wording and
agreement text from its saved snapshot. Unknown historical wording stays explicit.

Headers use current administrative labels and field IDs; component headers also
include stable input keys. Empty historical values do not acquire current defaults.
Deleted fields/data cannot be recovered. Missing providers block column preparation
with a field-specific error. Extensions with structured values should implement
these methods rather than rely on a generic array-to-string conversion.

## Hooks

| Filter | Arguments |
| --- | --- |
| `logical_forms_entry_export_columns` | Descriptor map, saved form |
| `logical_forms_entry_export_value` | Plain string, descriptor, entry, saved form |
| `logical_forms_entry_export_row` | Ordered string cells, entry, selected descriptors, saved form |

Columns may be added, renamed or reordered. Descriptors use `label`, `default`
and either `meta` or `field`/`input`; a custom descriptor can omit both and supply
its cell through the value filter. Row filters must retain the selected keys/order.
Malformed results and callback exceptions return a controlled error. CSV quoting
and spreadsheet-prefix protection happen after these filters, including headings.

## File generation and limits

`Export\Entries` extends the existing Export parent. It reads batches of at most
100 full entries, captures the highest matching ID at the start and traverses with
`id_after`/`id_through` rather than OFFSET. Later submissions are excluded; deleting
an earlier record does not shift subsequent batches. Form configuration stays fixed
for this request. Concurrent edits/status changes to records not yet exported can still affect
the result: this is not a transactionally frozen snapshot.

The native adapter generates privately in `php://temp` with a two-MiB memory
threshold and automatic disk spill, then sends the attachment only after success.
`finally` closes the temporary stream. No public file URL or export file remains.
CSV is not subject to the configuration JSON's one-MiB size limit, but a single
request is still subject to the host's execution time, memory and temporary-disk
limits. Resumable exports/progress remain a separate future milestone.

CSV uses UTF-8 BOM, comma delimiters, CRLF records, quoted embedded newlines and
PHP's writer with an explicit empty escape parameter. HTML entities are decoded
before protecting formula-like `=`, `+`, `-`, `@` and leading whitespace/control
prefixes with an apostrophe. Canonical negative Number/Slider/Rating values retain
numeric form. Protection changes only downloaded presentation. Spreadsheets may
still coerce leading zeros or phone numbers; import those columns as text rather
than using executable formulas to force cell types.

This milestone has no entry import, XLSX, saved export configurations, selected-row
bulk export, scheduled delivery or separate repeater-child dataset.
