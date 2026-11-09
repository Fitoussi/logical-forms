# File Upload

The [November 3 report](</Users/Fitoussi/Documents/ChatGPT/WPGEO Development/logical-forms-planning/upload-access-design-2026-11-03/REPORT.md>)
records the storage/download design and its implementation acceptance. File Upload
children in Repeaters remain unsupported.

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

Page navigation checks selection and removal counts against each field’s file
limit before querying upload metadata. Pending references must belong to the
current form, field and signed browser attempt. A native response also checks
ownership independently before showing a retained file’s name and size, including
on early request errors. An identical final-submit retry can reuse its own
claimed references to find the original receipt.

Each WordPress site has a staging budget of **1,000 files and 512 MiB** and a
total budget of **2 GiB** for staged files and files attached to saved entries.
Each upload source can hold **25 staged files and 64 MiB** within the site's
staging budget. The limits apply across forms, fields and browser attempts to
REST uploads, native multipart submissions and the authenticated PHP API. A
site-scoped database lock covers the checks and the write, so competing
requests share the same remaining capacity. Staging requires the WordPress
posts and postmeta tables to use InnoDB.

A source is the authenticated WordPress account when available. For anonymous
requests, it is the client IPv4 address or IPv6 /64 prefix from the server's
`REMOTE_ADDR`. Visitors sharing that address or prefix share an allowance.
Behind a proxy, configure the server to set `REMOTE_ADDR` from trusted proxy
information. Logical Forms ignores client forwarding headers. The pending
record stores a site-specific keyed hash of the source. Claiming the upload
clears that hash.

Claiming a staged file releases its temporary allocation and leaves its bytes
counted in the total. Successful removal releases those bytes. Expired files and
files awaiting a deletion retry continue to count until cleanup removes them.
An identical upload retry at capacity reuses the original attachment. New uploads
that exceed a budget receive `logical_forms_upload_quota` (HTTP 429 for
REST). Native forms show the error beside the File Upload field.

Hosts can override the defaults with positive integers in `wp-config.php`.

```php
define( 'LFORMS_UPLOAD_STAGING_MAX_FILES', 1000 );
define( 'LFORMS_UPLOAD_STAGING_MAX_BYTES', 512 * 1024 * 1024 );
define( 'LFORMS_UPLOAD_SOURCE_MAX_FILES', 25 );
define( 'LFORMS_UPLOAD_SOURCE_MAX_BYTES', 64 * 1024 * 1024 );
define( 'LFORMS_UPLOAD_STORAGE_MAX_BYTES', 2 * 1024 * 1024 * 1024 );
```

The total covers bytes recorded in Logical Forms upload metadata, including
existing uploads. Lowering the limit below current usage blocks new files until
capacity is available. Existing files remain accessible under the normal
download rules. Keep the source allowances below the corresponding site staging
limits to leave capacity for other sources. A single file must fit the source
byte allowance as well as the configured field and server limits. Request
frequency is a separate control.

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

New files stay in a durable directory outside the web-served roots, with randomized
filenames and owner-only filesystem permissions. They retain ordinary WordPress
attachment IDs and private ownership metadata. Temporary descriptors have an empty
`url`; no temporary download/preview endpoint is provided. When the entry commits,
the descriptor exposes a stable opaque link such as
`/?logical_forms_file=123&key=<random-token>`.

`Frontend/Downloads` handles native GET/HEAD downloads before theme output. It
checks the fresh claim, retained entry reference, token, deletion state and real
file path before streaming. Downloads use attachment disposition, no-store,
nosniff and noindex headers and bounded reads. Anyone with a committed link may
download: **this is public-by-link access, not login/role/password protection**.
The URL can be prepared inside the entry transaction for notification payloads,
but another connection cannot download the uncommitted claim. No promotion move
or after-commit URL rewrite is needed.

Owned attachment records, including existing uploads, are excluded from anonymous
Media REST collections/individual records, attachment pages, attachment search
queries and embeds. Administrators retain authorized Media/entry API access;
unrelated media is unaffected. Old files are not moved and their existing static
URLs remain unchanged. Hiding an old attachment record does not revoke a known
static URL. New attachment posts use private status as an additional discovery
boundary; post status alone is not the physical-file protection.

No attachment-by-email, remote fetching, cloud storage, chunking, range/resumable
transfer or historical file conversion is included.

### Host configuration and backups

By default, uploads create a site-specific folder under `.logical-forms-files`
beside the actual HTTP document root. The plugin resolves canonical paths and
rejects the known public directories, their ancestors and symlink escapes. It
never assumes the parent of a WordPress subdirectory is private. If no safe
writable directory exists, uploading fails with an explicit configuration message;
there is no public fallback. Do not map this folder through another server alias.

Hosts can set an absolute durable path in `wp-config.php`:

```php
define( 'LFORMS_UPLOAD_PRIVATE_DIR', '/home/example/private/logical-forms' );
```

The directory must be outside document roots, WordPress, content and uploads. An
existing directory must already have owner-only permissions; the plugin only
changes permissions on a directory it creates. Do not use an OS temporary folder.
Each file retains its canonical root in private metadata so changing the constant
does not orphan previous files or make cron depend on an HTTP document root.

Include this folder in backups and site transfers. The path is host configuration,
not a portable setting in Tools → Export. New links require the active plugin;
deactivation retains bytes but cannot serve downloads. Use HTTPS and exclude
`logical_forms_file` requests from page/CDN caches. Media offload/alternate storage
extensions require a separate integration; they must not redirect protected bytes
to a public directory. POSIX permissions are verified on the tested Mac/Unix host;
other host permission models still need deployment acceptance.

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
- The former development `logical_forms_upload_directory` public URL-map filter
  is retired for new uploads. Use the path-only `LFORMS_UPLOAD_PRIVATE_DIR`
  deployment constant; a public directory map cannot bypass storage protection.
  This unreleased API adjustment adds no permanent compatibility adapter.
- `logical_forms_upload_temporary_lifetime`: seconds, field, form (bounded).
- `logical_forms_upload_staged`: descriptor, field, form, context after commit.
- `logical_forms_upload_attached`: descriptor, entry, field, form after a new claim
  commits; not fired again on replay.
- `logical_forms_upload_deleted`: safe identity/name descriptor, reason and
  form/field/entry identity context.

Public DOM events `logicalforms:upload.started/progress/completed/failed/removed`
carry the actual form, field and safe file descriptor where available. Existing
field validation, submission and committed-entry hooks retain their roles.
