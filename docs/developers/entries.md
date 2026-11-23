# Entry tables and protected PHP API

[No duplicates](no-duplicates.md) now checks enabled scalar fields on creation,
changed answers and transitions to Accepted. It uses existing form-row locking,
indexes and test/live partitions, excluding the edited entry. Duplicate errors
are field-keyed `logical_forms_duplicate_value` (422); failed writes retain the
previous entry/status/version and create no action runs.

Display-only fields such as [Content](content-hidden.md) have no `field_values`
member or index rows. Explicit Entry API writes to their ID return
`logical_forms_display_only`; browser candidates are ignored. Hidden fields are
ordinary stored/indexed strings with normal management and deletion cleanup.

The native entry property and partial-update key are `field_values`, a numeric
field-ID map of submitted values. The entries table stores that JSON map in its
`field_values` column. `API::create_entry()` names its PHP argument `$field_values`.
Single values use `$value`/`$field_value`; preparation lives in `Entries\FieldValues`.

The former unreleased `answers` name was replaced on October 29. Local data received
one column rename with JSON bytes, IDs, versions and metadata preserved. No runtime
alias, duplicate column or permanent compatibility migration is provided. Frontend
controls continue to use `logical_forms[fields][ID]`, with `[]` for multiple values.

Dropdown/Radio field values remain strings; Checkboxes/Multi-select store native string lists.
Option edits do not rewrite
existing field values/index rows; removed values display with a raw fallback and explicit
field value writes must use current choices. See [choices](choices.md) for details.

Implemented October 27, 2026 in gmw-dev. This milestone adds entry storage and
management APIs, plus confirmed field-value cleanup when a form is saved.
Value editing now uses partial patches validated against the current form.
Native [frontend submissions](submissions.md) now reuse the internal validation/writer.
Entry screens and notifications now use this API; their maintained guides describe
the current behavior. [Entry CSV tools](entry-export.md) now reuse the protected
query API. Retention and public directories remain later work. No entry REST
routes or `submit_form()` facade are registered.

## Owner entry access

The standalone front-end editor uses `API::get_owned_submission( $id )` and
`API::query_owned_submissions( $form_id, $page )`. Both require a signed-in
account and only read its accepted, non-test public submissions. The owner read
returns a trusted PHP record. Select public values explicitly before rendering.

`API::update_owned_submission( $id, $input, $entry_version, $form_version, $policy )`
checks the current owner and expected versions under the shared write locks.
The trusted PHP policy accepts `( $input, $form, $entry )` and returns either
an authorized field patch or a `WP_Error`. The calling extension owns its
nonce, editing deadline, visible-field allowlist and response. Core validates
and persists the patch through the same entry writer as dashboard edits.

## Storage

Database version **5** uses the current site's `$wpdb->prefix` followed by:

- `logical_forms_entries`: entry ID, form ID and creation form version, independent entry
  edit version, payload/index format versions, accepted/spam/trash classification,
  read/test flags, origin, attributed user, creating actor, canonical field values JSON,
  optional request hashes and UTC timestamps.
- `logical_forms_entry_index`: entry/form/field IDs, component, ordinal, text/number kind,
  query text/hash and nullable exact numeric value. A provider may emit several rows
  or none. See [Number](number.md) for decimal capacity and numeric comparisons.

Forms use the complete current document schema 4. [Conditional logic](conditions.md)
applies to frontend submissions; direct entry CRUD still validates explicit values,
with full required checks on create and unchanged partial-update behavior. Form
condition changes do not filter historical entry reads. No historical field snapshot,
IP address, user-agent or referrer is collected. The installer uses InnoDB and
checks required columns/index names and unique constraints before advancing the
owned database version. It refuses to convert a preexisting non-InnoDB table.
See [Installer](../../src/Database/Installer.php) for the actual DDL.

Field values are authoritative; the index is derived and has no independent editing API.
Field values use canonical strings, flat string lists or native structured maps
according to their provider. [Name](name.md) is the first structured core field.
Numeric field IDs are scoped to a form. The outer field value map is a JSON object;
individual checkbox field values remain JSON lists, including `[]` for no selection.
Structured maps retain native nested leaves. Named components use existing index
rows. Updates replace a supplied whole field, without deep merging its parts.
The PHP API returns decoded native arrays and hides request hashes. `get_entry()`
returns values without invoking current field providers; current labels/settings
can be obtained separately through `get_form()`.

Label/settings edits never revalidate or rewrite old field values. The stored
`form_version` identifies the definition used at creation, not a retrievable
historical form revision. If an existing field's provider is unavailable, values
remain readable. A deliberately deleted field follows the cleanup policy below.

## Public methods

Use `LogicalForms\API` after field registration, normally at `init` priority 20
or later. Every method requires the current user's `manage_options` capability,
including reads. In-process PHP calls do not need a browser nonce. An HTTP adapter
would need its own authenticated transport; guessing an entry ID grants no access.

| Method | Result |
| --- | --- |
| `get_entry( int $id )` | Complete native entry or `WP_Error`. |
| `query_entries( array $args = [] )` | `items`, `total`, `page`, `per_page`, or `WP_Error`. |
| `create_entry( int $form_id, array $field_values, int $expected_form_version, array $options = [] )` | Created or identically replayed entry. |
| `update_entry( int $id, array $changes, int $expected_version, ?int $expected_form_version = null )` | Updated entry; native `is_read`, allowlisted `status`, and an optional partial `field_values` patch. Form version is required when field values are supplied. |
| `trash_entry( int $id, int $expected_version )` | Trashed entry, with field values and index retained. |
| `restore_entry( int $id, string $status, int $expected_version )` | Restore a trashed entry to explicit `accepted` or `spam`. |
| `delete_entry( int $id, int $expected_version )` | `true` after permanent entry/index erasure, or `WP_Error`. This method does not mean trash. |

Always check `is_wp_error()` before using a result. Entry versions advance on actual
metadata, canonical field value or query-projection changes, and on
saved-field cleanup that changes that entry's field values. No-op metadata updates
preserve version/timestamps. Restoring or reclassifying an entry does not replay
submission actions. Permanent deletion is available for accepted, spam or trashed
entries and requires the exact held entry version.

## Create and manage an entry

```php
use LogicalForms\API;

$form = API::get_form( 13 );

if ( is_wp_error( $form ) ) {
	return $form;
}

$entry = API::create_entry(
	$form['id'],
	[
		1 => 'Alex',
		2 => 'alex@example.test',
		3 => "Please contact me.\nAfternoons work best.",
	],
	$form['version'],
	[
		'request_key' => 'crm-import:batch-42:record-918',
	]
);

if ( is_wp_error( $entry ) ) {
	return $entry;
}

$entry = API::trash_entry( $entry['id'], $entry['version'] );

if ( is_wp_error( $entry ) ) {
	return $entry;
}

$entry = API::restore_entry( $entry['id'], 'accepted', $entry['version'] );
```

IDs in examples are illustrative; read the actual saved form's field IDs.
Creation accepts active or inactive forms; trashed/missing forms are unavailable.
It rejects a stale form version. It uses the existing configured Field API for native
normalization, required checks, provider validation and query descriptors.
Unknown field value IDs and incompatible native values are errors. Errors aggregate
under `data.fields[field_id]` with provider `code` and `message`.

An omitted optional string field value remains absent and produces no index rows, although
its provider still processes the missing empty value to enforce required/custom
rules. A supplied empty string remains present; `"0"` is nonempty. The caller
passes unslashed native strings/lists/maps; the API does not call `wp_unslash()` again.
Omitted optional Checkboxes/Multi-select store `[]`, with no index rows or default substitution.
One text index row per selected value supports ordinary contains-value searches.

Options are closed: native `is_test` (default false), native nonnegative `user_id`
(default 0), and optional nonempty `request_key` up to 200 bytes. Nonzero attribution
requires an existing account and permission to edit it. Core assigns `created_by`
from the current actor and `origin` as `api`; no visitor identity is inferred.
Requests/canonical JSON are bounded to 1 MiB; combined canonical/query-value bytes
to 2 MiB and total descriptors to 2,000. These are request/storage bounds, not a
new universal field value type or a UI field-count limit.

### Retries

Without a request key, every successful create deliberately produces a new entry.
With a key, the identity is scoped to the current site, form, API origin and
creating WordPress user. Only its hash is saved. The fingerprint includes the
original form version, raw strings and canonical selection lists in numeric-key order,
test state and attributed user. An identical retry returns the existing current
record without revalidation, duplicate rows or created hooks. Different data under
that identity returns `logical_forms_request_conflict`. List order and repeated
selections do not change a request identity; different selection sets do.

Retries continue to resolve a trashed entry and an entry whose field values were
later deleted; they never restore erased values. Permanent entry deletion removes
its request identity, ending that retry guarantee. A new unkeyed write cannot be
automatically distinguished from a retry. After a lost/uncertain response, retry
with the same key; never manufacture a new key for the same intended write.
Value edits preserve the original request fingerprint: replaying an original
create returns the currently edited record and never restores its original field values.

## Edit saved field values

Pass only the field IDs being changed under `changes['field_values']`. The third
argument is the entry version; the fourth is the current form version actually
read by the integration. Do not use the entry's creation `form_version` as the
expected current form version.

```php
use LogicalForms\API;

$entry = API::get_entry( 101 );

if ( is_wp_error( $entry ) ) {
	return $entry;
}

$form = API::get_form( $entry['form_id'] );

if ( is_wp_error( $form ) ) {
	return $form;
}

$entry = API::update_entry(
	$entry['id'],
	[
		'is_read' => true,
		'field_values' => [
			2 => 'updated@example.test',
			3 => "Updated message.\nPlease call in the afternoon.",
		],
	],
	$entry['version'],
	$form['version']
);
```

Current configured Field normalization, required checks, provider validation and
query descriptors apply to every explicitly supplied field, even if the proposed
value equals its old field value. Only supplied fields are processed. Untouched field values
and their index rows remain exactly as saved, even when later form edits add
required fields, change another field's rules or leave another provider unavailable.
An explicitly edited unavailable-provider field fails safely with a field error.
Current cross-field/conditional editing rules must be added with those features;
partial field value editing does not validate a whole resubmission.

This is a partial patch, not replacement of the full field values map. Omitted fields
stay untouched; `''` explicitly clears an optional field while keeping a present
empty field value/index projection. Clearing a required field fails. `null` is not a
delete operation. Unknown/deleted IDs, unsupported nested/associative values and incompatible native
types are rejected. A previously absent optional field value can be added by patching
its current field ID. Explicit `[]` clears an optional checkbox field value and its
index rows. Normalization happens on unslashed strings/lists/maps exactly as for
creation; do not pass slashed WordPress request values directly.

Both held versions are checked before processing and again under form-first/entry
locks before writing. A stale entry returns `logical_forms_entry_conflict`; a stale
form returns `logical_forms_form_conflict`. Active and inactive forms are accepted;
restore a trashed form before editing its entries' field values. An entry's own
accepted/spam/trash classification does not change unless explicitly included.
Metadata-only calls keep the original three-argument signature and do not require
an available form. Supplying a fourth version without `field_values` is an argument
error rather than an ignored concurrency condition. An empty field values patch still
requires both versions.

The transaction merges the canonical patch into the locked entry, replaces every
component/ordinal row only for fields whose projections changed, and commits any
accompanying metadata together. It never rebuilds untouched fields. A provider
can legitimately emit no rows; old rows for that edited field are then removed.
Descriptor order alone is not a change. An explicit same-value edit may refresh
changed current-provider projections and therefore advance the entry version.

If canonical field values, metadata and projections are all unchanged, the operation
returns the current record without changing version/timestamp/index IDs or firing
an update hook. Actual changes advance the entry version once and fire the normal
post-commit `logical_forms_entry_updated` hook once. Invalid fields, a stale version,
or a failed index/value write change nothing, including accompanying metadata.
Creation form version, attribution, origin, test state, creation time and original
request hashes are retained. No field value history or new database schema is introduced.

Payload/projection bounds apply after merging with the whole existing entry, so
several individually small patches cannot bypass the saved-entry limits. Value
edits do not send email, rerun submission actions or replay visitor spam checks.
They have no new request-key option: after a lost response, reload the entry and
compare its version/values before deciding to retry; an old held version conflicts.

Use `API::record_entry_activity( $entry_id, $form_id, $key, $title, $detail )` to
record an integration outcome after saving. Pass an event key prefixed with the
integration's name and reuse it when retrying the same outcome. Title and detail
are display text. The API checks the parent form and entry before appending the
event. Call it from trusted server-side lifecycle code after its own authorization.

## Query entries

```php
$result = API::query_entries(
	[
		'form_id' => 13,
		'field_query' => [
			'relation' => 'AND',
			'clauses' => [
				[
					'field' => 2,
					'compare' => '=',
					'value' => 'alex@example.test',
				],
			],
		],
		'include' => 'full',
		'page' => 1,
		'per_page' => 20,
	]
);
```

Defaults: accepted, non-test entries, summary records, newest `created_at` first,
page 1 and 20 per page. `status` accepts accepted/spam/trash or `all`; `is_test`
selects test or non-test records. Optional header filters are positive `form_id`,
nonnegative `user_id`, native `is_read`, inclusive `created_after` and exclusive
`created_before` in UTC `Y-m-d H:i:s` format. Sort by created_at/updated_at/id,
ASC or DESC, with ID as a deterministic tie-breaker. Page is 1–1,000,000 and page
size 1–100. Unknown arguments are rejected.

Entry detail navigation can pass a positive `include_read_entry` ID with
`is_read => false` to keep the current entry in the navigation results after
it is marked read. The other query filters still apply.

Optional native nonnegative integer `id_after` (exclusive) and `id_through`
(inclusive) constrain entry IDs. [CSV export](entry-export.md) combines them with
ascending ID order for bounded traversal; they do not change ordinary list defaults.

Field filters require one form ID and a flat AND/OR group of 1–50 clauses. A clause
specifies numeric `field`, optional `component` (default `''`), optional nonnegative
`ordinal` (omitted means any ordinal), `type` (default `text`), `compare` and string
`value` up to 64 KiB. Text compares are `=`, `starts_with`, `contains`.
`type => number` supports `=`, `!=`, `>`, `>=`, `<`, `<=` with a nonempty decimal
string and typed numeric projections; blanks/missing values never match. Use two
AND clauses for ranges. Input bounds do not restrict historical queries. See
[Number](number.md). A matching component/ordinal satisfies its clause;
EXISTS predicates prevent multiple matching rows from inflating entry counts.

Default matching explicitly uses `utf8mb4_unicode_ci`: case and accents are folded,
and equality ignores trailing spaces. It does not alter stored field values. Literal
LIKE `%`, `_` and backslashes are escaped. `case_sensitive => true` selects full
byte-sensitive matching, including accents/trailing equality spaces. Strict exact
matching uses the raw hash for candidates and still compares the complete value.
Insensitive matching does not use that hash to exclude differently cased matches.

Summary pages omit field values; `include => 'full'` fetches all page payloads in the
same query, without one read per entry. Counts and page reads are separate live
reads; concurrent changes can affect their agreement. Contains/insensitive scans
can be expensive on large forms; custom tables do not make arbitrary substring
search indexed. Numeric/date comparisons, field sorting and public search remain
later features.

## Confirmed deletion when saving a form

Delete shows one local confirmation before changing the builder:

> Delete this field? Its saved entry data will be permanently deleted when you save the form.

The warning is singular, with no field list, count or dependency inspection. Cancel
keeps the field and unrelated edits. Accept changes only the draft and records the
field's explicit erasure approval. Undo restores the field and clears its approval;
Clear has plural wording. New/empty fields use the same simple warning.

On Save, the protected writer compares persisted and proposed field IDs under a
form-row lock. Every affected field value must have explicit approval, including empty
values. Missing approvals return logical_forms_field_deletion_confirmation (409)
with structured metadata for trusted API callers, without committing changes.
The builder's ordinary save carries prior approvals without another question.
An exceptional fallback uses the same short wording, never counts or field lists.
Actual field value/index cleanup remains atomic; no dependency scan, message reset or
delete-time network request occurs. Removing fields preserves Actions configuration.

PHP integrations use the optional fourth argument on `update_form()` or
`delete_field()` to acknowledge the exact IDs:

```php
$result = API::delete_field(
	$form['id'],
	2,
	$form['version'],
	[
		'confirm_delete_fields' => [
			2,
		],
	]
);
```

An integration must make that destructive choice deliberately; do not silently
retry every confirmation error with acknowledgement. The REST form-save command
uses a top-level `confirm_delete_fields` array. A held form version and existing
REST capability/cookie-nonce requirements still apply. Stale versions cannot be
made current by approving deletion.

The committed save removes each deleted ID's canonical field values and every generated
component/ordinal row across accepted, test, spam and trashed entries for that
form. Other values/forms stay intact. Affected entry edit versions advance;
creation form versions and original request hashes remain unchanged. Entry records
that become empty remain. Missing providers alone do not trigger cleanup.
Administrative/retired visibility is future work, not part of this milestone.

## Atomicity, hooks and limits

The installer verifies the plugin's table engines during setup. Writers use
the installed schema and handle errors from their queries. Writers refuse
an active external transaction or a connection with autocommit disabled,
and own their begin/commit/rollback boundary.
Provider normalization/validation runs before locking; creation then locks/rechecks
the form version. Value edits also validate outside the transaction, then recheck
both form and entry versions under locks before replacing the affected projections.
Field saves lock the form before scanning affected entries; all entry mutations
lock the form before the entry. Failed index writes,
failed cleanup or form-save failures roll back the related changes together.
Cleanup scans canonical payloads in batches of 25 to bound memory, retaining one
transaction for the whole save. Large deletion workloads may hold locks for a
while; asynchronous deletion is not implemented or implied.

Post-commit WordPress hooks: `logical_forms_entry_created( $entry )`,
`logical_forms_entry_updated( $entry, $previous )`, and
`logical_forms_entry_deleted( $deleted_entry, $previous )`. Keyed retries and
metadata no-ops fire no new write hooks. Callback exceptions are contained and
logged without personal data, so a committed write is not reported as unsaved.
Bulk field cleanup is part of `logical_forms_form_updated( $saved, $previous )`;
it does not replay per-entry submission actions or issue per-entry update hooks.
Canceling early removal emits `logicalforms:field.remove_cancelled` with numeric
fieldIds, source and reason `field_deletion`.
The exceptional save-time fallback retains `logicalforms:form.save_cancelled`.

Stable failures include logical_forms_forbidden (403), entry_not_found (404),
entry_arguments (400), entry_validation (422), form_conflict/entry_conflict/
request_conflict (409), and entry_storage (503), all under the `logical_forms_`
prefix. Existing form APIs retain their `logical_forms_conflict` code. SQL and
request hashes are not exposed in these errors.

Hooks are ordinary extension callbacks, not a durable delivery queue. This API
creates storage records; it does not submit the form, run visitor spam checks,
send email or return visitor confirmations. The separate
[verified submission workflow](submissions.md) now handles public POSTs; durable
action records remain a later milestone. Generic custom-provider reindexing, minimum
MySQL/MariaDB matrix, multisite and production-scale deletion remain unaccepted.


The [database namespace guide](database.md) owns version-four rename/retry behavior.


## Entries administration

The free [Entries screen and hooks](entries-admin.md) now use these APIs for
list/detail display and basic management. It adds no field value-edit endpoint or
new table. The shared `logical_forms_entry_query_args` filter runs only after
service permission/readiness and before Query's final native validation; it accepts
only an array of the documented query options. Presentation hooks cannot grant
authorization. Pro field value editors remain separate work.

## Date and Time query modes

[Date and Time](date-time.md) use canonical strings in field_values and the text
index. Query types `date` and `time` accept canonical nonblank operands with
`=`, `!=`, `>`, `>=`, `<`, `<=`; they exclude blank/noncanonical projections before
fixed-width lexical comparison. Existing query permissions/versioned writes apply.

## Notification envelopes and deletion

[Notifications](notifications.md) adds a fourth current table for operational task
runs. Protected entry creation/import and field value editing do not automatically send
mail. Explicit current-data resend is a separate guarded API. Trash/spam cancel
pending runs and purge retained payloads; restore does not revive them. Permanent
entry deletion erases owned run records. Saved field-value cleanup cancels/purges
affected entries' retained envelopes in the same transaction, without extra UI
warnings. An already executing transport cannot be recalled.
