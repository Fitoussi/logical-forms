# File Upload

The configured `Fields\FileUpload` provider uses type `file_upload`. Both single
and multiple modes store a list of attachment ID **strings**, for example
`[ '123', '124' ]`, in the existing entry field-values document. Empty is `[]`.
WordPress attachment metadata owns the original name, MIME, bytes, form, field,
staging owner and entry claim. No new Logical Forms table is required.

General settings are Required, multiple (default false), allowed_types (default
jpg/jpeg/png/webp/pdf), max_size in MB (default 5, also bounded by the server),
and max_files (default 5 when multiple is enabled). Appearance adds instructions.
Shared visibility, CSS, labels and validation messages remain available.
There are no arbitrary default URLs, masks or No duplicates setting.

## Transport and ownership

JS enhances the real native file input with progress, removal and explicit Retry.
The file input and multipart form work without JS. A successfully staged file is
retained when another field fails PHP validation. Pending/failed JS uploads block
submission and page navigation. Each widget reads signed credentials from its own
actual form root; repeated forms do not share staged references.

The transparent drop area uses the shared upload SVG and a Select file(s) chooser.
The real native input remains keyboard focusable under the enhanced chooser;
without JS its native selection feedback stays visible. File rows are siblings
below the drop area, with an individual border, original filename, size and
full-width progress. Completed files retain a 100% bar. Enhanced removal uses an
X with a filename-specific accessible label; the no-JS retained-file removal
checkbox remains available for the next POST. Upload instructions and limits
remain associated with the native input. Builder previews reuse this presentation
and update single/multiple chooser text locally.

POST `logical-forms/v1/forms/{form}/fields/{field}/uploads` accepts one multipart
`file` plus signed browser controls under `logical_forms`. DELETE the same route
with `/{attachment_id}` removes only that attempt's unclaimed file. Core checks
current active form/version, target type, browser cookie, extension/MIME/size and
pending count. Uploading alone creates neither entry nor notification.

For authenticated developer REST callers, send `origin=api` and `version`,
with normal WordPress REST authentication. PHP APIs:

- `API::upload_file( $form_id, $field_id, $php_http_file, $version )` stages an
  actual HTTP-uploaded PHP file record. It rejects arbitrary local paths/URLs.
- `API::get_entry_files( $entry_id, $field_id )` returns descriptors through the
  existing authorized entry API.
- `API::delete_temporary_upload( $id, $form_id, $field_id, $version )` removes the
  current API actor's unclaimed file.

Pass staged ID strings to the ordinary create/update entry API. Claims share the
entry's form lock and transaction. Stale versions, wrong owner/form/field and
another entry's attachments fail without partial acceptance. Existing references
belonging to that same entry can be retained during answer edits.

## Lifecycle and display

Files use ordinary public-by-link WordPress URLs under a logical-forms directory,
with randomized filenames. **This is not private storage.** No attachment-by-email,
remote fetching, cloud storage, chunking or resumable transfer is included.

Trash/restore retains files. Permanent entry deletion, removed/replaced upload
values and confirmed saved-field/group deletion reconcile owned attachments.
Unsaved builder removal does not delete a resource. Deletion checks current entry
references under the form lock before removing the physical file. Failed physical
deletion leaves a retry marker. Abandoned files expire after 24 hours; hourly cron
and a bounded opportunistic batch on subsequent upload requests perform cleanup.
With no cron and no further upload traffic, expiry waits for the next cleanup run.

Details format safe filename links and byte sizes; plain tags/CSV use URLs.
Existing index rows contain filenames, MIME and count, never file contents.
Uploads can be conditional targets; attachment-ID lists are not exposed as
conditional rule sources in this milestone.

## Hooks

- `logical_forms_upload_permission`: true/WP_Error, field, form, context.
- `logical_forms_upload_validation`: true/WP_Error, safe file summary, field, form,
  context. Adds restrictions after core checks.
- `logical_forms_upload_directory`: WordPress directory map, field, form, context;
  scoped to the current upload operation.
- `logical_forms_upload_temporary_lifetime`: seconds, field, form (bounded).
- `logical_forms_upload_staged`: descriptor, field, form, context after commit.
- `logical_forms_upload_attached`: descriptor, entry, field, form after a new claim
  commits; not fired again on replay.
- `logical_forms_upload_deleted`: safe identity/name descriptor, reason and
  form/field/entry identity context.

Public DOM events `logicalforms:upload.started/progress/completed/failed/removed`
carry the actual form, field and safe file descriptor where available. Existing
field validation, submission and committed-entry hooks retain their roles.
