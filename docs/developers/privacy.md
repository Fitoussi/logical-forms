# Personal data export and erasure

Core participates in WordPress **Tools → Export Personal Data** and **Tools →
Erase Personal Data**. WordPress owns request confirmation, administrator force
operations and archive packaging. Other participating plugins retain their own
rules. Logical's callbacks do not delete native accounts, profiles, posts, copied
media, GEO my WP locations or remote conversations.

## Setup and scope

**Form Settings → Privacy** provides:

- **Identify the person:** one non-repeated Email field, including fields inside
  ordinary groups, or the attributed submission user. Another contact/repeater
  email and the creating staff actor do not identify the subject.
- **Include entries in personal data exports:** off by default. **Exported fields**
  empty means all stored nonsecret fields; explicit selection limits output.
  Repeated children can be selected individually. Passwords are always excluded.
- **Personal data erasure:** defaults to **Retain entries for manual review**.
  **Permanently delete matching entries and owned files** removes the whole entry,
  independently of export field selection. Trash is not privacy erasure.

New registration/profile starters enable entry export using their registration
Email field/attributed owner respectively, while keeping manual erasure. Existing
forms are not rewritten. The editor explains conflicting Create User and entry
subject mappings; journals independently follow their proven registered account.

Exports use saved answers without defaults, recalculation, conditions or actions.
They include identity/date/status, selected values, structured values, repeater
row labels and original upload names/byte sizes. Unavailable providers retain a
safe saved-value fallback. Internal staff notes, arbitrary Activity/queue payloads,
tokens, credentials, server paths and bearer download URLs are excluded for manual
review. Files are not bundled. WordPress exports its standard account properties;
arbitrary current custom user meta is not automatically exported by Logical.

The eraser rechecks current subject/policy under existing form/entry locks and
expected versions. Running/unknown action outcomes and uncertain account writes
block deletion. Queued envelopes, indexes, notes, Activity and run records are
deleted with the entry. Ordinary entry edits retain their existing behavior.

Registration uses its own locks to cancel pending activation/profile-email change
and minimize proof data. It preserves accounts, profiles, origin/access/anti-replay
receipts and pending restrictions. Linkable receipts are reported as retained
personal data, not anonymous data. Already-minimized receipts are not counted as
new removals. Current account history requires current native email/account
identity and exact registration origin where applicable. Historical/proposed email
alone requires manual review and cannot expose another account's current history.
Journal discovery includes rows whose source form or entry has disappeared.

Create Posts and Help Scout remove local references inside the entry transaction,
then verify the result and report retained destination IDs. Native posts, media
copies, locations and remote conversations/attachments remain. Source-linked
My Posts/edit links may disappear after erasure. Help Scout requires transactional
reference storage; unsafe storage is retained, never silently converted. No remote
API call or deletion occurs. Missing known contributors produce coverage warnings
and block associated entry erasure; Core never loads inactive workflows.

## Physical files and minimal receipts

Before erasure, verified original entry files receive a site-keyed subject digest
in `_lforms_privacy_subject` attachment metadata, written in the entry transaction.
It contains no email or bearer secret. Failed physical deletion retains the
existing retry marker and this digest, so a new privacy request can find the file
after its entry is gone. The bounded file stream retries through `Uploads::remove()`
and its retained-reference checks. Successful native attachment deletion removes
the receipt. Auth-salt rotation requires manual review of unresolved receipts
created under the previous salt. Abandoned unclaimed staging retains its existing
bounded expiry/cleanup policy.

Logical does not recall an already executing transport or erase inboxes/backups.
[Automatic retention](retention.md) uses a separate unattended policy and stricter
pending-work guard. Selective anonymization, account/profile deletion,
content/location removal and public request forms remain separate.

## Requests and extensions

`Privacy\Requests::process($request_id, $page, $erase)` is the trusted admin/CLI
entry point. It requires a native request of the right type, `manage_options`,
the native operation capability and `delete_users` for erasure. Native callbacks
also verify the request-specific nonce and callback email. No public endpoint or
current-user impersonation is added.

Progress belongs to the native request's postmeta and binds site, operation and
email using a keyed digest. It stores numeric high-water IDs, cursors and the most
recent page context, never exported answers. A connection lock serializes each
request. Pages are sequential; the most recent page can be retried. Older pages
or a changed contributor list require a fresh request. Progress expires logically
after one day; deleting the native request removes its metadata. WordPress owns
archive retention. Sources process at most 25 candidates, recheck complete
normalized email equality and advance IDs past retained items; no shrinking-set
offset pagination is used.

`Privacy\Contributors::register($owner, $callbacks)` accepts named callable entries:

| Callback | Contract |
|---|---|
| `prepare($locked_entry)` | Validate/prepare owner cleanup in Core's transaction; return local context or `WP_Error`. Do not commit/rollback or perform external effects. |
| `finish($deleted_entry, $context)` | Verify post-commit cleanup; return safe retained-destination messages or `WP_Error`. A void deletion observer alone cannot certify erasure. |
| `release()` | Release exactly operation-owned locks, including failure paths. |
| `upper()` | Capture a numeric high-water mark or return `WP_Error` for an independent journal stream. |
| `scan($email, $cursor, $upper, $erase)` | Return `Requests::result()` shape with cursor, done, export items, removed/retained flags and safe messages; or `WP_Error`. Enforce `Requests::allowed()` before storage access. |
| `retention($locked_entry)` | Read and guard unfinished owner workflows without canceling or minimizing them. Return true or `WP_Error`; hold operation-owned locks until `release()`. |
| `maintain()` | Optional bounded, add-on-owned completed-detail maintenance invoked by the trusted Core retention scheduler. Return true when its current cycle is complete. |

Account/remote workflows remain add-on-owned. Extend the known unavailable-owner
manifest when new persisted integration data must block erasure while its owner
is inactive. Existing ordinary entry-deletion observers remain available.
`logical_forms_privacy_policy_notes($notes, $form)` supplies plain-text editor
explanations only; it grants no subject access.

The [implementation report](</Users/Fitoussi/Documents/ChatGPT/WPGEO Development/logical-forms-planning/PRIVACY-IMPLEMENTATION-2026-11-22.md>)
owns acceptance and the complete file inventory.
