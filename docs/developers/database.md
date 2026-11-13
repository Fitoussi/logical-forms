# Current database installation

Structured field values, including [Name](name.md), live as native maps inside
the existing field-values JSON. [Repeater](repeater.md) stores ordered rows under
its parent value and adds a row path to the existing leaf-value search index.

Entry JSON is stored in `logical_forms_entries.field_values`; it retains the same
numeric field-ID map of native values. The former development column `answers`
was renamed once on the local site. The current installer declares `field_values`
directly. No legacy converter or additional value column is retained. Form
documents, entry/index versions, request hashes and search-index rows are unchanged.

Logical Forms is unreleased. Database structure version **8** installs the current
schema directly; form documents use schema **5**, and entry/index formats remain
**1**. These current markers are integrity checks, not a chain of supported old
development releases. The current schema includes durable task runs, internal
entry notes and entry activity.

The conditional milestone converted three local form documents once from the
empty `visible_when` placeholder to disabled `conditional_logic` groups. Each
document/edit version advanced; fields/settings/actions and all entry/index data
were preserved. No table change or runtime compatibility adapter was added.

| Table | Purpose |
| --- | --- |
| `{prefix}logical_forms_forms` | Form headers, complete definition JSON, edit versions and field-ID counters. |
| `{prefix}logical_forms_entries` | Entry headers, canonical field values, edit versions and accepted-request hashes. |
| `{prefix}logical_forms_entry_index` | Derived searchable values, including component, ordinal and repeater row-path identities. |
| `{prefix}logical_forms_action_runs` | Private prepared task payloads, unique intents, fenced claims and safe outcome metadata. |
| `{prefix}logical_forms_entry_notes` | Staff-authored internal notes with creation time and a unique request key per entry. |
| `{prefix}logical_forms_entry_activity` | Entry creation and action outcomes. A unique event key per entry deduplicates writes and a timeline index supports newest-first paging. |

[Number](number.md) adds nullable `value_number DECIMAL(65,30)` and the
`numeric_value (form_id,field_id,component(32),value_number,entry_id)` index to the
existing entry-index table. Text rows retain NULL numeric values; Number retains
canonical text/hash too. Blank is NULL numerically, never zero. Installation
verifies precision/nullability. One-time local additive DDL preserved existing
rows; no runtime schema-4 converter remains. Document/value format markers stay.

Repeater adds `row_path varchar(128) NOT NULL DEFAULT ''`. The unique projection
key is `(entry_id,field_id,component,ordinal,row_path)`; ordinary rows retain an
empty path. A one-time local additive conversion preserved existing rows and
advanced only `lforms_db_version` to 6. No runtime development conversion remains.

The local version 7 update added the notes table and verified that the rows in
all four existing tables matched their baseline. Version 8 gives Activity its
own table. Permanent entry and form deletion remove notes and activity in the
same database transaction.

`{prefix}` is the current site's actual `$wpdb->prefix`. Use `Installer::table()`,
`entries_table()`, `index_table()`, `notes_table()` and internal
`Entries\Activity::table()` and `Actions\RunStorage::table()`, or
preferably the protected form/entry/action APIs. Run indexes cover unique
(entry, action, trigger) intents, due work, owners, leases and retention.
The current option remains `lforms_db_version`; its name is not an old-format adapter.

## Installer contract

Activation and administrator `admin_init` invoke `Installer::maybe_install()`.
When the stored marker is current, the normal request returns without schema work.
Trusted maintenance may explicitly call `Installer::install()`; this requires
`manage_options` and returns true or WP_Error.

Installation accepts an uninstalled site or the current storage marker. Unsupported
markers are refused without automatic conversion. It creates/verifies only the
current table names, columns, indexes and InnoDB engine. Repeating an installation
preserves existing rows and allocation counters. A completed current installation
with a missing table is reported rather than replaced with empty storage.
Unexpected existing columns/engines are refused before dbDelta can adopt them.

`InstallationLock` serializes DDL for the database/site prefix. It refuses ambient
transactions and disabled autocommit so installation cannot implicitly commit a
caller's transaction. Locks are released in finally, and the completion option is
recorded only after schema/index/engine verification. There is no zero-downtime
schema-change guarantee, and install errors must be handled rather than ignored.

No runtime table rename, string-field-ID conversion, schema-2 Actions read adapter,
or old-document upgrade chain remains. Current saved definitions contain complete
settings, an Actions collection and explicit row spans. Unsupported or incomplete
stored definitions return a bounded error without repair writes. New-form and
partial-command defaults remain supported; equal-width row input is canonicalized
on save. Unavailable custom providers are retained structurally rather than erased.

## Local development preservation

October 28 cleanup converted only local forms #7 and #13 from schema 2 to schema 3,
adding their previously resolved defaults and explicit equal-width maps. Each form's
edit version advanced once to reject stale editors. Field IDs/settings, layout
appearance, creator/timestamps and field-ID counters were retained. Form #47 was
already current and was not converted. Entry and index rows remain byte-identical.

The one-time conversion and private backup are development artifacts, excluded
from distribution and never registered in plugin bootstrap. The earlier rename
report remains historical evidence, not a supported runtime upgrade path.
See the [development policy](</Users/Fitoussi/Documents/ChatGPT/WPGEO Development/logical-forms-planning/CODING-GUIDELINES.md#unreleased-development-and-temporary-data-conversions>)
and [cleanup report](</Users/Fitoussi/Documents/ChatGPT/WPGEO Development/logical-forms-planning/development-cleanup-2026-10-28/REPORT.md>).

The Notifications milestone created its new current table once on this local site,
without rewriting existing forms, entries or indexes. New forms receive default
Email notification #2; existing local collections remain exactly as saved. See
[Notifications](notifications.md) for operational envelope retention.

Future production upgrade paths will be scoped when released versions exist.
Do not reset shared-site data or counters to simplify a development change.
Logical Profiles, WordPress roles and sibling plugin storage remain untouched.

See [test instructions](../../tests/README.md), [Forms](forms.md),
[Actions](actions.md) and [Entries](entries.md).
