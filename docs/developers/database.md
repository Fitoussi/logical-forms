# Current database installation

Logical Forms is unreleased. Database structure version **4** installs the current
schema directly; form documents use schema **3**, and entry/index formats remain
**1**. These current markers are integrity checks, not a chain of supported old
development releases. The Notifications milestone adds durable task runs as the fourth current table;
there is no permanent upgrade path for previous unreleased table sets.

| Table | Purpose |
| --- | --- |
| `{prefix}logical_forms_forms` | Form headers, complete definition JSON, edit versions and field-ID counters. |
| `{prefix}logical_forms_entries` | Entry headers, canonical answers, edit versions and accepted-request hashes. |
| `{prefix}logical_forms_entry_index` | Derived searchable values, including component/ordinal identities. |
| `{prefix}logical_forms_action_runs` | Private prepared task payloads, unique intents, fenced claims and safe outcome metadata. |

`{prefix}` is the current site's actual `$wpdb->prefix`. Use `Installer::table()`,
`entries_table()`, `index_table()` and internal `Actions\RunStorage::table()`, or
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
