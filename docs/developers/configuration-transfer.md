# Configuration transfer

Logical Forms → Tools has Import and Export tabs. This first milestone transfers
saved forms and complete site settings as JSON. [Entry CSV](entry-export.md) is a
separate exporter on the same Export tab.
Native upload, review, downloads and results work without JavaScript. All entry
points require `manage_options`; native commands also require the `lforms_tools`
nonce. The Tools adapter uses native PHP/admin-post, independently of frontend
AJAX or the builder's REST API.

Import and Export remain in the compact top header. Export has registered sidebar
children **Forms**, **Entries** and **Site settings**, showing one exporter at a
time. `lforms_tab=export` defaults to Forms; explicit child URLs use
`lforms_subtab=forms`, `entries` or `settings`. Entry filters and the Entries
shortcut retain `lforms_subtab=entries` through native GET reloads. Preparation
failures return to the relevant export child. The old in-content anchor links are
removed; these are ordinary Settings navigation routes, not a new JS tab system.

Tools uses the same pale canvas/white bordered working panel as Form Settings,
with the reserved sidebar alignment on Import. Product styling is scoped to
`body.logical-forms-tools-screen` in plugin-settings.scss. The November 4 review aligns
Tools with General's 24px panel padding, warm borders, 4px corners, 27px/650 page
titles and 38px native controls/buttons. Plugin Settings uses the same product
baseline. The shared Settings renderer, builder, frontend and Logical Profiles
remain unchanged; native import/export commands and payloads are unaffected.

The focused Tools content pass also shares General's section rows: a translated
heading on the left and one aligned controls/action column on the right, capped
at 640px and stacked below 1001px. Import groups Configuration file; form review
and form export group Forms; site settings export groups Site settings. Review
cards retain selectable source indexes, dependency/media notices and destination
Page mappings. The file limit and credential-replacement/download warnings remain
visible. The Export forms list has a Select all checkbox that selects or clears
the list in place with JavaScript. Individual checkboxes work without it.
Existing native forms stay separate with their original command, nonce, encoding,
actions and values.

Entry export uses Form / Filters / Columns sections in that same layout. Choose
form and Update filters retain ordinary GET navigation. Column selection and the
protected CSV POST override remain in their existing shared options form. See
[Entry CSV](entry-export.md).

## Objects and responsibilities

| Class | Responsibility |
| --- | --- |
| `Export` | Filename/content-type contract, JSON encoding default, bounded download and stream output. |
| `Export\Forms` | Read selected saved forms; describe Page/image references; retain JSON maps. |
| `Export\Settings` | Read Email/Captcha configuration, including actual saved keys. |
| `Import\Forms` | Inspect dependencies/resources, validate through current providers and create new copies through `Forms::create()`. |
| `Import\Settings` | Validate a complete snapshot, then use the feature-owned Email/Captcha writers. |
| `Admin\Tools` | Native commands, bounded file reading, form-only review, destination Page selectors and result receipts. |

Importers do not inherit from Export. The Entries CSV child uses private stream
generation and the shared download transport without inheriting JSON's size limit. Transfer
objects are created on demand; registering Tools adds no frontend database reads.

## Public PHP API

Call after field/action registration, normally after `init` priority 10. Arrays
are native data, not encoded JSON; all methods return an array or `WP_Error`.

```php
$bundle = \LogicalForms\API::export_forms( [ 47, 669 ] );
$review = \LogicalForms\API::inspect_form_import( $bundle );
$result = \LogicalForms\API::import_forms( $bundle, [
	'forms'    => [ 0 ],
	'mappings' => [
		0 => [ 'pages' => [ 12 => 45 ] ],
	],
] );

$settings = \LogicalForms\API::export_settings();
$result = \LogicalForms\API::import_settings( $settings );
```

Check each result with `is_wp_error()` before using it. `forms` selects zero-based
positions in the bundle; omitted means all. A nonempty selection validates before
any form write. Optional mappings use bundle position, then `pages` or `images`,
then source resource ID → native destination integer ID. The native UI offers Page
mapping; missing images are cleared with a warning so an image can be chosen later.

`inspect_form_import()` returns `forms` containing each `index`, `title`, field
`count`, prepared `candidate`, `errors`, `warnings` and unresolved `pages`. It does
not write records, download files, create entries or execute Actions.

`import_forms()` returns `created` and `failed`, keyed by bundle position. A created
item is the actual saved form; failed items are messages. Each form is an independent
creation. Invalid forms are skipped; if the writer rejects a valid candidate, later
selected forms are reported as unattempted. Earlier successful copies stay saved.
There is no automatic retry, overwrite mode or whole-bundle transaction.

## Form file and resource handling

The envelope has `format: logical-forms`, `format_version: 1`, `kind: forms`,
diagnostic `plugin_version`, `schema_version: 5` and an ordered `forms` array.
Each item contains `source_form_id` (diagnostic only), `title`, `status`, `definition`
and `resources` (`images`/`pages` maps with URL references; pages also have a title).

The destination assigns a new outer form ID/edit version. Field IDs, action IDs,
choice values/defaults, layout/group rows, conditions, pagination, prefill and
appearance remain intact. `next_field_id` is derived by the normal form writer.
Field/action/group maps remain JSON objects, including empty maps. Export uses
saved configuration; unsaved builder changes, entries, uploads, task runs, global
credentials and source database/edit metadata are excluded.

Imported integration actions start disabled, with an explicit review warning.
Their mappings and conditions remain available for review. Enable each integration
through its ordinary protected settings save to approve the destination site's
new form identity. Confirmation and Notification enabled states are preserved.
The exported file and source form are not changed by import review.

Existing local media and Page destinations resolve by matching URL, not numeric
ID alone. Explicit mappings must resolve to valid local images or published public
Pages. Foreign image IDs cannot accidentally select unrelated local media. No
remote download occurs. Unavailable images retain their choice labels/values and
require manual replacement; unresolved Page confirmations block that form until
mapped. Explicit URLs and recipients remain unchanged, with a review reminder.
Content HTML is preserved as configured; this milestone does not rewrite arbitrary
URLs embedded in HTML. CAPTCHA fields use destination keys, with setup feedback
when the destination is unconfigured.

Form exports include saved add-on values. Form import preserves supported JSON
values for unavailable add-on declarations on registered fields, per-form
settings, and actions that support retaining those settings, including
Confirmations and Notifications. Unused Appearance and Pagination settings
with valid keys and supported JSON values also round trip. Review and the final
save validate all currently declared settings, including dynamic choices and
action-specific requirements. Review names any unavailable field or action type
and blocks that form. Unsupported transfer and schema versions fail explicitly.

## Complete site settings copy

The settings envelope has `kind: settings` and the same format/version metadata,
plus `settings.email.mode`, `settings.captcha` (`provider`, `site_key`,
`secret_key`, `theme`) and `settings.messages` (the complete blank-or-custom
validation message map). It includes actual keys. Operational options, edit versions,
worker tickets, jobs, locks, receipts and development demos are excluded.

Upload applies this complete snapshot directly: no categories, diff or second
review screen. Blank source keys clear destination keys. The ordinary CAPTCHA
settings screen still retains a blank secret unless Remove is selected. Import
uses destination Email versioning; source versions cannot replace it. Official
Turnstile test keys retain their development-only restriction.

Registered site tabs appear directly under `settings[slug]`, beside the
built-in groups. Only fields explicitly declared portable are included, and
password fields are excluded from custom groups. The destination must
register each included tab.
Unknown tabs, undeclared values and missing permissions fail validation before
any writes. Private values and extension tabs omitted from the file stay at
their destination values, including options for inactive add-ons. Existing
files containing only the built-in settings remain supported. Regenerate
development site settings exports that used the old wrapper.

All values validate before writing. Email applies first, then CAPTCHA, Messages
and any included extension tabs. A later
write failure returns a safe `WP_Error` with `data.applied: [email]`; it does not
claim rollback. A Messages failure reports `applied: [email, captcha]`.
Success lists the three built-in categories followed by any imported tab slugs.
An extension write failure reports the categories already applied.
Import neither sends
mail/drains queues nor verifies a remote CAPTCHA. Result notices/receipts never
contain keys. Configuration downloads should be handled as files containing
credentials, as stated alongside Export settings.

## Hooks

| Hook | Arguments and timing |
| --- | --- |
| `logical_forms_form_export` filter | Portable item, saved form; before encoding. |
| `logical_forms_form_import_prepare` filter | Candidate title/status/definition, source item, mappings for that bundle position; before canonical validation and writing. |
| `logical_forms_form_imported` action | Saved new form, source item; once after successful creation. |
| `logical_forms_settings_export` filter | Complete native settings, before encoding. |
| `logical_forms_settings_import_prepare` filter | Complete native settings, before validation/writes. |
| `logical_forms_settings_imported` action | Complete applied native settings, after all category writers succeed. |

The existing `logical_forms_form_before_save` and normal form-created lifecycle
still run. Preparation failures do not create partial forms. After-import hook
exceptions cannot turn committed writes into failure/retry. Keep callbacks pure
where they prepare data; do not send notifications or mutate unrelated records
while inspecting a file. Extensions can remap their own resource metadata through
the preparation filter; no generic recursive rewrite guesses at provider keys.

## HTTP and verification

JSON files are limited to one MiB, or the lower WordPress upload limit, and depth
64. Uploads must be verified PHP uploads with a `.json` name. Review carries the
escaped original document back through a native form, rechecking capability,
nonce and the current providers before creation. JSON is decoded as data only.
Downloads set JSON content type, attachment filename, no-cache and nosniff headers.
Successful writes redirect with 303 to a five-minute user-bound result receipt;
refresh displays that receipt instead of resubmitting the import.

See `tests/README.md` for the focused suite and cleanup. Competitor formats, remote
media copying and replacing existing forms remain later work.
