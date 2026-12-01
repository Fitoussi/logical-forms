# File Upload

Public uploads use privately issued attempt credentials without a guest cookie.
Successful staging also returns a signed `reference`, binding attachment ID,
form, field, attempt owner and expiry. JavaScript carries it in
`logical_forms[upload_proofs][attachment_id]`; native re-renders generate the same
proof only for owned pending files. Final submission/navigation and temporary
DELETE require it as well as the existing stored owner/expiry/claim checks.
DELETE sends `reference` beside the `logical_forms` envelope. A claimed file may
participate only in the original accepted retry; a copied proof cannot authorize
another attempt or delete a committed resource. Entry APIs and signed-in entry
editing retain their own native permissions and draft ownership.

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

The builder shows the current WordPress per-file upload cap below Maximum file
size. The effective limit is the lower of the configured MB value and
`wp_max_upload_size()`, including WordPress's applicable server, network and
filter limits. Raising the field setting does not raise that WordPress cap.
The setting remains stored as authored; there is no settings rewrite or migration.

Picker limits, `{size}` message tokens and file-row sizes use two decimal places
with WordPress's number separators and translated units. The local builder preview
uses the same cap and formatting when settings change or Undo restores them.
Both the browser and PHP continue to enforce exact bytes, independently of the
rounded label. Native multipart requests also remain subject to PHP's total
request limit, which can be reached by several individually valid files.

## Transport and ownership

JS enhances the real native file input with progress, removal and explicit Retry.
The file input and multipart form work without JS. A successfully staged file is
retained when another field fails PHP validation. Pending/failed JS uploads block
submission and page navigation. Each widget reads signed credentials from its own
actual form root; repeated forms do not share staged references.

Front-end Editing uses the same picker and upload script as public forms. The
owner can select or drop files and see progress in the same file rows. Its
authenticated REST route stages files for the current owner, entry and form
versions. The entry claims those files on **Save changes**.

In both forms, the drop area stays visible at the file limit. Once the last
file is ready, the uploader announces the limit, disables the picker and
ignores extra drops. Removing a file clears the status and enables the
picker. Native multipart forms validate the limit on submit.

Page navigation checks selection and removal counts against each field’s file
limit before querying upload metadata. Pending references must belong to the
current form, field and signed browser attempt. A native response also checks
ownership independently before showing a retained file’s name and size, including
on early request errors. An identical final-submit retry can reuse its own
claimed references to find the original receipt.

Each WordPress site has a staging budget of **1,000 files and 512 MiB**.
Each upload source can hold **25 staged files and 64 MiB** within the site's
staging budget. The limits apply across forms, fields and browser attempts to
REST uploads, native multipart submissions and the authenticated PHP API. A
site-scoped database lock covers the checks and the write, so competing
requests share the same remaining capacity. Staging uses WordPress attachment
storage and relies on transactional tables for rollback.

A source is the authenticated WordPress account when available. For anonymous
requests, it is the client IPv4 address or IPv6 /64 prefix from the server's
`REMOTE_ADDR`. Visitors sharing that address or prefix share an allowance.
Behind a proxy, configure the server to set `REMOTE_ADDR` from trusted proxy
information. Logical Forms ignores client forwarding headers. The pending
record stores a site-specific keyed hash of the source. Claiming the upload
clears that hash.

Claiming a staged file releases its temporary allocation. Files attached to saved
entries do not consume the staging allowance. Expired unclaimed files and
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
```

Logical Forms imposes no cumulative storage cap on retained entry uploads and
does not scan their metadata when admitting a new file. Long-term storage capacity
belongs to the site/host administrator. Per-file field/server limits, field file
counts and temporary source/site budgets remain enforced. Keep the source
allowances below the corresponding site staging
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

Logical Forms stores files with randomized filenames and keeps the original
filename for entry display and downloads. Files retain ordinary WordPress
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

Owned attachment records are excluded from anonymous
Media REST collections/individual records, attachment pages, attachment search
queries and embeds. Administrators retain authorized Media/entry API access;
ordinary Media Library attachments keep their WordPress URLs. Logical Forms
uses private attachment posts and only exposes download URLs for claimed files.

No attachment-by-email, remote fetching, cloud storage, chunking, range/resumable
transfer or historical file conversion is included.

### Host configuration and backups

By default, the first upload creates `logical-forms` inside the site's WordPress
uploads directory, typically `wp-content/uploads/logical-forms`. It uses the
site's configured uploads base and standard WordPress filesystem permissions.
On a web server that serves the directory, a known raw URL may grant direct file
access. Keep directory listing disabled.

For storage outside the web root, set an absolute durable path in `wp-config.php`:

```php
define( 'LFORMS_UPLOAD_PRIVATE_DIR', '/home/example/private/logical-forms' );
```

The directory must be outside document roots, WordPress, content and uploads. An
existing directory must already have owner-only permissions. The plugin sets
owner-only permissions on new private directories and files. Keep the directory
outside server aliases and OS temporary storage. An invalid configured path
causes uploads to fail. Changing the constant affects new files. Existing files
stay in their original directory and keep their download links.

Include every active or previously used storage directory in backups and site
transfers. The private path is host configuration. Plugin download links require
the active plugin. Use HTTPS and exclude
`logical_forms_file` requests from page/CDN caches. Media offload/alternate storage
extensions require a separate integration. POSIX private permissions were verified on the tested Mac/Unix host;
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
  is retired. Use the path-only `LFORMS_UPLOAD_PRIVATE_DIR` deployment constant
  for storage outside the web root.
- `logical_forms_upload_temporary_lifetime`: seconds, field, form (bounded).
- `logical_forms_upload_staged`: descriptor, field, form, context after commit.
- `logical_forms_upload_attached`: descriptor, entry, field, form after a new claim
  commits; not fired again on replay.
- `logical_forms_upload_deleted`: safe identity/name descriptor, reason and
  form/field/entry identity context.

Public DOM events `logicalforms:upload.started/progress/completed/failed/removed`
carry the actual form, field and safe file descriptor where available. Existing
field validation, submission and committed-entry hooks retain their roles.
