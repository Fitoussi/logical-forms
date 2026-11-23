# Automatic entry retention and completed account details

## Administrator settings

**Form Settings → Privacy → Entry retention** defaults to **Keep indefinitely**.
Optional **Move to Trash automatically** and **Permanently delete automatically**
use 1–36500 days from the original UTC submission date. The 90-day suggested input
does not enable cleanup. Existing and new accepted, spam, trashed, test and API
entries follow the explicit policy. Trashed forms are excluded from unattended
cleanup. Trash mode skips already-trashed entries and does not empty Trash.

**Preview retention** posts through the existing native nonce/capability/version
guards, validates proposed settings and returns a read-only age-rule count.
Nothing is saved; proposed controls remain visible and marked unsaved. Preview
and Save both work without JavaScript. The count is not a promise of deletion:
live versions, workflows and contributor availability are checked at execution.

An automatically trashed entry receives the private default-zero entry-column
receipt `retention_trashed=1` in the same transaction as its status change. A
manually restored entry is excluded from further automatic trashing, including
after Activity records are removed. An explicit permanent-delete policy can still
apply to it. Public entry projections omit this flag. Fresh storage declares it
directly; existing development databases receive only the additive column through
a scoped, verified operation outside the plugin. No permanent migration adapter
or data-rewriting read path is shipped.

User Registration separately adds **Logical Forms → Settings → User Registration**.
Its advanced **Completed account-workflow details** defaults to keeping details;
the optional minimize mode uses 1–36500 quiet days after the last recorded workflow
change. The 30-day suggestion does not enable it. Later completion/mail changes
can delay eligibility, never cause cleanup before completion. This site policy
covers both journals, including missing source forms/entries, and is deliberately
excluded from portable site-setting exports. This maintenance does not delete
journal rows; entry deletion retains its existing profile-journal cleanup behavior.

## Execution and safety

`Retention\Runner` registers `logical_forms_retention_daily` and bounded
`logical_forms_retention_wake` continuations. It first schedules the daily event
one day ahead. Save and Preview do not drain historical entries. WordPress cron
must actually run; an external cron runner may call WordPress normally. No
frequency control, public worker endpoint, actor impersonation or new queue exists.
Core deactivation clears only its two schedules. An inactive account add-on does
not run its maintenance; its persisted associated data blocks automatic deletion.

The trusted `tick()` adapter permits native cron or explicit administrator WP-CLI.
Each batch takes a site-specific connection lock, processes at most 25 entry
candidates and ten form definitions, and checks an eight-second soft budget
between candidates. Numeric progress records the daily form/entry high-water
boundaries and ID cursors, avoiding offsets over shrinking results. Retained
candidates advance the cursor; later daily cycles reconsider them. Policy changes
are checked under the shared form/entry locks; expected versions prevent stale
deletion. Failed progress recording or storage interrupts the batch honestly.

Before either Trash or deletion, defer unfinished or uncertain action outcomes,
pending account verification/approval/email changes, interrupted creation/update/
confirmation and unavailable known contributors. Token expiry alone does not
finish an account workflow. Registration's `retention` callback holds its native
workflow locks but does not cancel proofs or advance account state. Rejected or
canceled settled records can be considered while their native restrictions remain.

Permanent deletion reuses `Privacy\Entries::erase_checked()` and the existing
versioned entry writer. Entries/indexes/notes/Activity/action rows and checked
local integration references are removed. Native accounts, profiles, created
posts, independent media copies, locations and remote conversations remain.
Source-linked owner editing/My Posts associations disappear with the entry.

Verified original files receive `_lforms_retention_file=1` inside the deletion
transaction. If configured subject identity can be resolved safely, the existing
keyed privacy-subject receipt is also written. Failed physical deletion remains
discoverable after entry removal. A bounded file stream retries using the existing
upload ownership/reference checks; successful native attachment deletion removes
receipts. The ordinary upload cleanup worker may complete the same retry first.
An already-authorized pending file deletion can finish after its source policy is
disabled. Failures and retained references do not count as physical erasure.

## Completed detail field boundary

Only settled, sufficiently old records with no unresolved error code are eligible.
Registration permits `active`, `canceled`, `rejected`; profile updates permit
`updated`, `confirmed`, `cancelled`, `superseded`. Unknown states, busy locks,
missing/mismatched native registration origins and active receipts still bearing
native pending markers are deferred. The registration marker/role and all native
account properties are preserved.

Minimization clears these existing columns without changing `updated_at`:

| Journal | Cleared details |
| --- | --- |
| Both | `token_hash`, `token_expires`, `mail_sent_at`, `mail_error` |
| Registration | `verified_email`, `verified_at`, `reviewed_email`, `reviewed_at`, `reviewed_by`, `review_mail_sent_at`, `review_mail_error`, `auto_login` |
| Profile | `old_email`, `new_email` |

Form/entry/action/account IDs, registration origin, state, delegated `approver_id`,
activation mode, role, password mode and creation/update timestamps remain minimum
linkable operational receipts. These are retained personal data, not anonymous
records. Passwords/clear bearer URLs are never added. Existing privacy erasure
remains a different explicit operation that can cancel pending proofs.

The owner services re-read opt-in settings between records, lock their native
workflows and condition writes on the fresh state/timestamp. Already-minimized
records are kept without refreshing their clock or counting another removal.
Each journal page is bounded to 25 candidates with its own high-water cursor and
soft time budget. Full receipt removal, abandoned-account cancellation/deletion
and staff recovery remain subsequent work.

## Status and verification

Per-form `lforms_retention_form_ID` options contain last-run time and numeric
processed/deleted/trashed/deferred/failure counts. Core progress, file receipts and
safe interruption flags use `lforms_retention_*` options. The account owner keeps
numeric progress/status in `lforms_registration_retention` and a safe error flag.
No answers, emails, passwords, tokens or filesystem paths enter these receipts.
Entry progress is resumable, not a permanent event-by-event deletion audit. Form
deletion removes its status option; ordinary native lifecycle cleanup remains.

Use disposable tests only. The [acceptance report](</Users/Fitoussi/Documents/ChatGPT/WPGEO Development/logical-forms-planning/ENTRY-RETENTION-2026-11-22.md>)
owns tested runtimes, native HTTP cron evidence, teardown and every changed file.
