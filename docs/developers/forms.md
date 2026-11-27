# Working form builder and Forms API

[Multi-page forms](multi-page.md) add derived `Form::get_pages()`, `get_page()` and
`get_field_page()` methods. Page Breaks use existing Field CRUD; pagination uses
the versioned form settings API and creates no new entry storage.

[Section groups](section-groups.md) add explicit child layout rows, whole-group
moves/copies and cascade deletion while retaining flat field/value identities.

October 27, 2026. Local development milestone on gmwdev.local; this API is not a
released compatibility promise yet. Start at [Forms](http://gmwdev.local/wp-admin/admin.php?page=logical-forms-forms).
Choose Add form to open the [New form chooser](new-form.md), or use Edit to reopen a saved form. Its editor URL is the same
Forms page with a numeric form_id query parameter. GET never creates a form.

The list's Getting started link opens the introductory section of the permanent
[Help page](help-page.md). There is no welcome dialog, automatic onboarding
redirect or first-visit flag. Forms remains the default landing page; Add form is
available on empty and populated lists and opens the existing chooser.

The Forms list uses the 1110px outer width of the combined Form Settings/sidebar
layout, with matching pale canvas and a compact branding-only header. Add form sits
beside the Forms H1 above the list. The compact shell is enabled
only for the list and New form screens, not saved-form builder/settings routes. Product
styles are scoped to `logical-forms-forms-list-screen` / `logical-forms-new-form-screen` in forms.scss; table/search/status
controls use 38px heights and 4px corners. Cream table headings/hover surfaces and
plain muted filter counts are scoped to this page; other admin screens retain
their existing styles. Hover does not add text underlines; the selected tab keeps
its border indicator.

The editor keeps the reviewed full-window design. Click a field to replace Add
fields with Field options; the tabs switch back without showing both at once.
Text, Email and the external Reference example use their existing Field API
settings. Label, help, required and placeholder update the canvas immediately.
Reference also supplies its own Prefix option through the same adapter. The
[frontend rendering milestone](frontend.md) adds Paragraph, saved-version Preview
and shortcode embedding through the existing Field API.

Clicking a palette button adds a bottom row. Dragging supports row creation and
up to four columns with the [resizable grid](grid.md). Each gap has one centered insertion guide, shared by
the neighboring field edges. Valid drops retain short New row/Insert in row labels.
A blocked fifth field uses a muted drag preview with an × badge, without a long
visible popup. Its source and destination remain unchanged.

Each field has duplicate and trash icons on hover/focus/selection, always available
on touch. Duplicate deeply copies configuration into a new field ID, in a new row
immediately after the original, retaining its width and Section membership. The copies are
independent. Trash removes the field and empty row. Undo retains up to 30 document
changes, including field options; it does not include form-name changes. Clear and
Undo preserve form-level settings. Enter/Space opens a focused field's options;
Alt + arrows retain the layout shortcuts. Save form writes all current changes.
Reload starts from the saved record; unsaved edits prompt before navigation.

## Storage

One owned table, wp_logical_forms_forms (using the current site's actual WordPress
prefix), stores form configuration. Database version 5 retains the two
[entry tables](entries.md) and Action runs. New/edited form documents use schema 4
with the [Actions collection](actions.md) and field [conditional logic](conditions.md).
Stored definitions must use the complete current
format; reads do not adapt or rewrite earlier development documents.

| Column | Purpose |
| --- | --- |
| id | Unsigned bigint primary identity |
| title | Form name, up to 255 Unicode characters |
| status | inactive, active or trash; new forms default to active |
| schema_version | Definition format version, currently 4; other stored formats are rejected |
| version | Optimistic edit version; changes increment it |
| next_field_id | Server-owned next numeric field ID; reservations do not change the edit version |
| definition | Canonical JSON: fields map, layout.rows, form settings and actions |
| created_by | Creator's WordPress user ID |
| created_at, updated_at | UTC timestamps |

The status_updated index supports status/date access. The metadata list uses
bounded pagination and literal title search; no separate title index or query
performance claim is made for large form catalogs. Field and row IDs remain stable
when moving or saving. Every field must appear exactly once in a nonempty row of
one to four fields; duplicate IDs, orphan references and invalid options fail the
whole save. [General Settings](form-settings.md) now provides description,
visibility, submit/processing labels and CSS classes through the shared validator
and versioned settings patch API. Active status enables [frontend rendering](frontend.md)
and the [native submission flow](submissions.md). The Forms screen includes Trash/Restore views.

[Installer](../../src/Database/Installer.php) uses dbDelta on activation or an
administrator's admin_init when the owned lforms_db_version option is not current.
It installs/verifies the current schema, records database version 4 and refuses
unsupported storage markers without conversion. It does
not alter other tables, roles or plugin options. Uninstall currently retains data.
Multisite/network activation and the minimum runtime matrix remain unverified.

## PHP API

Use [LogicalForms\API](../../src/API.php) after init field registration, normally
at init priority 20 or later. Server-side code can use `get_form()`,
`get_form_object()`, `get_field()` and `get_form_settings()` on logged-out
requests. They read the saved configuration, including custom settings, and
can read inactive forms. `get_form_settings()` returns a settings projection
with defaults applied.
Keep the complete configuration server-side and expose only the values the
page needs. `render_form()` applies the separate
[public rendering rules](frontend.md#public-php-rendering-api).

Form queries, writes, and the admin editor API require `manage_options`.
The REST routes also require WordPress REST authentication and that capability.
Configuration methods return native arrays or WP_Error; render_form returns HTML
or WP_Error. Create returns the complete saved record, not just its ID.
Always check is_wp_error before reading a returned record.

## Configured Form objects

`API::get_form_object( $id )` returns a configured `LogicalForms\Form` or
WP_Error using the same saved record as `get_form()`. `get_form()`,
management APIs, REST payloads and PHP hooks use native arrays.

```php
$form = \LogicalForms\API::get_form_object( 47 );

if ( is_wp_error( $form ) ) {
	return;
}

$settings = $form->get_settings();
$field = $form->get_field( 5 );

if ( ! is_wp_error( $field ) ) {
	$label = $field->get_setting( 'label' );
}
```

Form holds one authoritative loaded snapshot. `get_id()`, `get_title()`,
`get_status()` and `get_version()` expose its identity/metadata. `get_settings()`,
`get_setting( $key, $fallback = null )` and `get_layout()` expose configuration.
`to_array()` returns the exact snapshot, including loaded metadata and unavailable
provider configuration. Editing the returned array does not mutate the object.
Construction performs no queries, normalization, hooks, saves or action execution.
It is a read model; save through the existing versioned APIs and reload it.

`get_field( $id )` lazily creates a configured Field through the existing Registry,
including its existing settings preparation. `get_fields()` returns all fields
keyed by saved ID in field-map order; visual order remains in `get_layout()`.
`get_action( $id )` and `get_actions( $area = null )` resolve configured actions in
saved area order, including disabled configurations. Resolution does not prepare
task payloads, send mail or enqueue anything. Each Form caches its own derived
objects; another Form never shares those instances. Missing IDs/providers return
WP_Error; collection access returns the first failure rather than silently skipping
an item. Failed resolution leaves the original snapshot intact.

`Forms::get_object()` backs protected object access. Internally,
`Forms::get_public_object()` uses the active-only public loading path and retains
only the visitor projection of available fields. Such an object has no private action
collection or administrative columns: `get_status()` returns null, `get_actions()`
returns an empty array, and nothing fetches omitted data implicitly.
`to_public_array()` produces the bounded public identity, fields, layout and display
settings used by the renderer and existing field hooks. Protected Preview loads
through the administrator path but renders this same bounded context.

`get_html_id()` returns `logical-forms-form-FORM_ID` and
`get_field_html_id( $id )` returns `logical-forms-FORM_ID-FIELD_ID`.
These are predictable saved identities, not per-placement identifiers. See
[frontend identity and repeated embeds](frontend.md#predictable-identifiers-and-repeated-embeds).

Form owns configuration access; Forms owns permissions/SQL/versioned writes,
Definition owns save validation, Renderer owns HTML, and Submissions/Entries/Actions
retain their orchestration and persistence. No classes were moved or removed for
this milestone, and no schema migration or old-format adapter was introduced.

## Array API examples

```php
use LogicalForms\API;

$form = API::create_form( [
	'title'      => 'Contact us',
	'definition' => [
		'fields' => [
			1 => [
				'type'     => 'email',
				'settings' => [
					'label'    => 'Email address',
					'required' => true,
				],
			],
		],
		'layout' => [
			'rows' => [
				[
					'id'     => 'r_contact',
					'fields' => [
						1,
					],
				],
			],
		],
	],
] );

if ( ! is_wp_error( $form ) ) {
	$saved = API::update_form( $form['id'], [
		'title' => 'Contact the team',
	], $form['version'] );
}

$list = API::query_forms( [
	'page'     => 1,
	'per_page' => 20,
	'search'   => 'Contact',
] );

// With an existing numeric ID supplied by the caller:
$loaded = API::get_form( $form_id );
```

Update accepts title, status and/or a **complete** definition. A partial definition
is not a patch to nested fields. Existing definitions must retain the complete
`actions` collection; older open clients omitting it must reload. New forms may omit
it to receive the required generic default. Unspecified metadata stays unchanged. Query returns
items, total, page and per_page; items omit definitions. per_page is limited to
1–100. Native PHP booleans are required for checkbox settings. Unknown options and
metadata fail instead of being silently dropped. Shared Field API preparation
resolves defaults and validates every resulting setting before writing.

The filter logical_forms_form_before_save receives candidate title/status/definition
and the prior complete record (null on creation). Its result is revalidated.
Actions logical_forms_form_created and logical_forms_form_updated receive the saved
record and prior record. They run after the write; an exception in those actions
is logged generically without reporting a committed save as failed.

## Field-instance API

The same public `LogicalForms\API` facade now supports individual field instances:

```php
API::get_field( $form_id, $field_id );
API::add_field( $form_id, $field, $placement, $expected_version );
API::update_field( $form_id, $field_id, $changes, $expected_version );
API::delete_field( $form_id, $field_id, $expected_version );
```

`update_form()` and `delete_field()` accept an optional fourth `$options`
argument containing `confirm_delete_fields`, the native IDs explicitly approved for
field value erasure. Missing approval for an affected field value returns
`logical_forms_field_deletion_confirmation` (409), without committing changes.
The builder asks a simple local Delete question before removing the draft field,
then carries the approved IDs into Save. It displays no entry count or field list
and makes no deletion-inspection request. Actual field value/index cleanup still commits
with the form save. Deleting a field leaves confirmations intact. Merge tags for
deleted fields render empty.
See [entry cleanup](entries.md#confirmed-deletion-when-saving-a-form).

These are PHP convenience methods over the same Forms service, available after
field registration. Field mutations require `manage_options`. They
share the existing forms table and allocator. Builder REST creation/rendering is
separate from these immediately persisted PHP mutations.
[FieldInstances](../../src/Forms/FieldInstances.php) owns the small configuration/
layout edits; Forms still owns validation, hooks, canonical values and persistence.
Field types continue to be registered separately through the existing registry.

**Read result:** get_field returns the exact stored configuration (type, settings,
conditional_logic) or WP_Error. It does not invoke the provider, resolve new defaults or
write a record. Read the form when you also need its held version or layout. Numeric IDs
are scoped to that form. Native integers and canonical positive decimal strings
are accepted by PHP field methods; prefixed, padded or arbitrary keys are rejected.
A missing field is status 404; an invalid numeric identifier is status 400. An unavailable
provider's saved configuration remains readable.

**Write result:** add_field, update_field and delete_field each return an array
with field_id and form, or WP_Error. field_id identifies the affected instance;
form is the complete canonical saved record, including version. Use that returned
version for the next operation. After deletion the ID is absent from its form's
field map. As with update_form, pre-save extensions can transform a candidate;
the returned form is authoritative.

Add accepts the usual type/settings/conditional_logic configuration and generates a
fresh server-allocated numeric field ID. Do not pass an id/key inside the field configuration.
Provider defaults and custom validation are applied by the normal form pipeline.
Its required placement argument accepts:

| Placement | Behavior |
| --- | --- |
| `[]` | Append a new single-field bottom row |
| `['kind' => 'row', 'before' => null]` | Explicit bottom-row append |
| `['kind' => 'row', 'before' => $row_key]` | New single-field row before that row |
| `['kind' => 'beside', 'field' => $neighbor_id, 'side' => 'left']` | Insert immediately before that field in its row |
| `['kind' => 'beside', 'field' => $neighbor_id, 'side' => 'right']` | Insert immediately after that field in its row |

Placement declarations are closed: missing/extra keys, invalid sides and missing
targets fail. Inserting beside a four-field row returns logical_forms_row_full
(status 400), without silently creating a different row or leaving an orphan field.
New row keys are generated automatically; existing row and field identities stay
unchanged. The placement format matches the builder's pure row model.

Update merges supplied configuration properties and **only supplied setting keys**
into that instance. For example, changing label keeps help, required and placeholder.
An empty settings map keeps the existing options; it does not reset them. Supplied
option values replace that complete option value, without recursive array merging.
Native boolean false is preserved. Unknown settings/properties and invalid types
fail the existing field validation instead of being silently dropped. Changing a
provider type is subject to normal complete-field validation; this helper does not
migrate or discard former provider options automatically. The stable field ID and
layout are unchanged by update_field; layout edits still use update_form.

Delete removes both configuration and its row reference, cleans an empty row, and
preserves the remaining order and IDs. Removing the last field leaves valid empty
fields/rows while retaining form settings. A saved field whose provider is
unavailable keeps its configuration when the rest of the form is edited. The
builder shows it as read-only until its provider is active again. The saved
field can be removed explicitly when the remaining form validates. The frontend
uses a temporary view of the available fields for rendering and submission.
See [Unavailable field providers](frontend.md#unavailable-field-providers).

All three mutations first reject a stale held version, then delegate the complete
candidate definition to Forms::update. Its final conditional SQL write also checks
the version, covering changes that happen after the helper's first read. Failure
never partially updates layout/configuration. An allocated ID may be consumed even
if a later provider/hook/storage failure prevents saving; gaps are intentional. A no-op update retains the version
and timestamps. The existing before-save filter and after-update action apply.

Example of chained operations using each returned version:

```php
use LogicalForms\API;

$form = API::get_form( $form_id );

if ( is_wp_error( $form ) ) {
	return;
}

$added = API::add_field( $form_id, [
	'type'     => 'email',
	'settings' => [
		'label' => 'Contact email',
	],
], [], $form['version'] );

if ( is_wp_error( $added ) ) {
	return;
}

$field_id = $added['field_id'];
$field = API::get_field( $form_id, $field_id );
$updated = API::update_field( $form_id, $field_id, [
	'settings' => [
		'required' => true,
	],
], $added['form']['version'] );

if ( is_wp_error( $updated ) ) {
	return;
}

// When removal is intended, use the version returned by the previous write.
$deleted = API::delete_field( $form_id, $field_id, $updated['form']['version'] );

if ( is_wp_error( $deleted ) ) {
	// Handle validation, permission, conflict or storage failure here.
	return;
}
```

## Save and failure behavior

[Forms](../../src/Forms.php) is the shared service for PHP, REST and the editor.
A single conditional SQL statement updates metadata, JSON and version together,
only when the stored version still equals the caller's held version. No-op saves
do not increment the version. Validation/storage failures retain the prior record.
Conflicts return status 409; the editor retains its local draft and held version.
It never silently fetches and adopts a newer version to overwrite that record.
There is no merge/recovery/export UI yet; preserve useful edits before reloading.

The builder locks editing while Save is in flight. Failed requests preserve the
draft. If a request failed before reaching the server, retry can save normally.
If the server committed but the response was lost, a retry can instead conflict;
there is no claim of automatic reconciliation or idempotent create commands.

GET decodes and checks saved structure without running field providers. An absent
provider's configuration remains available for review; the sidebar explains its
absence and save fails rather than discarding it. Restore its provider or explicitly
remove that field. Unsupported/corrupt saved formats fail without replacing data.

The central [REST bootstrap](rest.md) owns namespace logical-forms/v1.
FormsController declares GET/POST /forms and GET/PUT /forms/{id}.
Cookie requests require WordPress REST authentication/nonces and capability checks.
PUT needs native integer version alongside the candidate changes. Successful POST
returns 201; reads/updates return 200. Errors use WordPress REST WP_Error handling.
JSON field maps encode as objects, including when empty.

## Boundaries and checks

Fields/ owns configured field behavior and shared processing. Field::render_builder_settings()
maps declared settings to generic controls. The real FormBuilder renders saved
instances initially and receives actual instance markup/options through REST.
The browser binds native setting values through stable option names. Settings/UI/Controls supplies presentation only; shared Settings/ has no form
storage, selected-field state or provider dependency and remains unchanged.

FormBuilder, form-builder.js and form-builder.scss own the saved-form editor.
Its root is `.logical-forms-form-builder[data-form-builder]`. The pure row model
`_builder-state.js` has no DOM, storage or Sortable dependency. Demo aliases,
standalone demo entries and browser-only allocation have been removed.

See [test instructions](../../tests/README.md) and the
[acceptance report](</Users/Fitoussi/Documents/ChatGPT/WPGEO Development/logical-forms-planning/working-builder-2026-10-27/REPORT.md>).
Frontend rendering, Preview, shortcode and Paragraph are described in the
[current frontend guide](frontend.md). [Entry tables and basic APIs](entries.md) now work. [Notifications/background tasks](notifications.md) are implemented. An integration
editor and autosave remain later work; conditional logic is implemented.
[General Settings](form-settings.md), native submissions and the first
[Actions/Confirmations milestone](actions.md) are implemented.
Logical Profiles is unchanged.


## Numeric identities and reservations

Field IDs are positive JavaScript-safe integers, unique within a form. They are
independent of type, label and layout position. There is one field identifier;
row identities remain opaque layout-only strings. JSON object property names are
necessarily strings (`"1"`), while saved layout references and API mutation results
are native integers. The browser's private model uses canonical decimal strings
for DOM/map lookup; its public `getForm()` returns numeric row references.

Numeric IDs and the allocation counter are native to the current schema. The
one-time conversion of earlier development keys is complete and its runtime
converter has been removed. The dated numeric-builder report remains historical
evidence; it does not define a supported old-format reader or migration path.

The server reserves IDs using an atomic counter increment. Reservations change
neither the saved definition nor its edit version/timestamps. Deleted, abandoned
and failed-render IDs are not automatically reused. Form saves still use optimistic
version checks; unique allocation does not make concurrent whole-form saves merge.

`create_form()` may specify initial numeric field IDs; its counter starts above
the largest supplied ID. Add later fields through `API::add_field()` or the builder
creation endpoint. A whole-definition update may edit/reorder/delete existing IDs,
but introducing an allocated draft ID requires its transport allocation proof in
`changes['field_tokens'][ $field_id ]`. The PHP add helper supplies that itself.
These signed receipts bind the existing form/field pair; they are not additional
IDs, are not stored in the definition and grant no access without normal capability
and held-version checks. They also allow intentional Undo restoration of a known
field. Salt rotation invalidates unsaved receipts, requiring a builder reload.
Do not put receipts in exports or extension settings.

## Builder field REST endpoints

Both endpoints require `manage_options` and normal REST authentication. Cookie
requests send `X-WP-Nonce`. These routes return markup; they do not save the draft.

- `POST /logical-forms/v1/forms/{id}/builder/fields`: body contains native positive
  `version`, `field` (`type`, optional native `settings`/`conditional_logic`), optional
  current draft `definition` and `title`. Returns 201 with `field_id`, prepared
  `field`, allocation `token`, PHP `preview` and `options` markup.
- `POST /logical-forms/v1/forms/{id}/builder/render`: same context plus numeric
  `field_id` and, for an unsaved instance, its allocation `token`. Returns the same
  envelope at 200 without allocating or saving. Uses the actual unsaved settings.

The render route is explicit (`builder.refreshField(id)`), for settings that need
PHP/server data. Standard builder setting edits update locally without requests.
Creation/duplication still use server allocation and initial PHP markup. Save
retains complete provider normalization/validation. See [builder previews](builder-javascript.md#local-previews-and-explicit-server-refresh).

Field schemas and provider normalization/validation remain authoritative. Stale
versions return 409; malformed commands, missing providers and render failures
return safe errors. The JSON body limit is 1 MiB. Unknown command keys are rejected.
Providers receive an explicit `builder_preview` surface and bounded current form
context. They must register outside `is_admin()`/`wp_doing_ajax()` guards so they
also exist during REST requests. Initial load renders actual saved instances;
the real builder no longer preloads one generic preview per registered type.

Creation and duplication request the server after a valid click/drop. Reordering,
removal and Undo remain local. Common settings update immediately and schedule a
local preview update. REST remains for field creation and explicit provider
refresh; obsolete responses are discarded by field state and revision. Creation requests are serialized within the editor, and Save waits
for pending work. Failures retain the draft and last successful markup. Server
markup changes do not execute embedded script tags. Use the
[asset hooks](settings.md#direct-asset-hooks) to enqueue extension assets on
the builder page, then initialize widgets through `field.rendered`/`options.rendered`.
The generic option schema supports standard controls and registered custom
controls through the shared settings contract.

See the [JavaScript builder API](builder-javascript.md) for supported commands,
per-instance hooks, cancellation and event timing.


The [database namespace guide](database.md) owns version-four rename/retry behavior.


## Forms administration and status views

The Forms page uses a compact heading/Add form, All/Active/Inactive/Trash views,
search and Form/Status/ID/Entries columns. The Add form GET opens a name form; only
its explicit nonce/capability-protected POST creates a saved form and opens the
builder. All means active plus inactive and excludes trash. `API::query_forms()`
now accepts `status`: `all` (default), `active`, `inactive`, or `trash`; native
validation still rejects unknown options. Existing default queries are unchanged.

Row actions include Edit, working per-form General Settings, Entries, protected
saved Preview, Duplicate and Trash. Active and inactive rows have a keyboard-
operable Status switch. In Trash, rows offer Restore as inactive, Entries and
Delete permanently. List counts link to accepted non-test entries. The deletion
confirmation counts every saved entry, including test, spam and trashed entries.
Entries shortcuts use `Screen::form_url()` (`context=form`) for the cleaner
selected-form list/detail workspace. Build, General and those Entries pages share
the centered product-owned header; the dashboard Entries view retains its picker.

Duplicate, status changes, Trash and Restore use native POST via `admin_post_lforms_manage_form`, require
manage_options and a command/form/version-bound nonce, and reject stale versions
and extra edit payloads. Duplicate creates an inactive copy of the saved
definition with a new form ID, its own field counter, and an empty entries list.
It uses the source at the held version to retain unchanged settings with
unavailable declarations. Current settings are validated before the copy is
inserted, including active add-on choices and built-in actions.
Copied integration actions start disabled, matching individual action duplication.
Their mappings and conditions are retained, but each integration must be reviewed
and enabled through its normal protected save before use. This gives site-bound
account/post authorizations a valid approval for the new form identity. Confirmation
and Notification enabled states are preserved; activating the copied form alone
does not enable its integrations.
Trash retains definitions, entries and their values. Restore explicitly uses
inactive; there is no inferred previous-status history. New/source data remain
subject to existing provider validation. Native management works without JS.

`Admin/Forms/ListTable` directly extends `WP_List_Table`, replacing the custom
table renderer. `Admin/Forms/Screen` queries and counts matching forms and
handles native writes. The table owns columns, selection, row actions and
the top and bottom toolbars.
Pagination always shows the matching item count. Current/total pages and First/
Previous/Next/Last links appear only when more than one page is needed (20 forms
per page). It uses the existing safe GET navigation state; no mutation
proofs are carried in those URLs. An emptied or out-of-range page clamps to the
last available page.

The separate `admin_post_lforms_bulk_forms` POST offers Activate, Deactivate and
Move to trash in the ordinary views. Trash offers Restore and Delete permanently. Selection is limited to the displayed page (20 forms). Its bulk
nonce and per-form command/ID/version proofs reuse the existing protected
single-form lifecycle writer. All submitted proofs/shapes are checked before
execution; each versioned operation then reports its own outcome. A stale form
is not retried or overwritten, successful siblings remain successful, and a
user-bound one-time notice lists failures. Empty selection returns a list notice.
Status actions skip forms already in the requested state and retain their saved
version. Moving to Trash and restoring retain entries.

Single and bulk permanent deletion open the same confirmation dialog over Trash.
The list requests server-verified confirmation details in the background and
keeps the current selection when cancelled. With JavaScript disabled, the same
confirmation appears as a standalone page.
The final `admin_post_lforms_delete_forms` POST requires a confirmation nonce and
a short-lived request owned by the administrator. The writer checks Trash status,
version and the displayed entry count again under the form lock. It removes
the form, entries, indexes and action history in one database transaction per
form. The same transaction queues the form's owned attachments for cleanup.
A bounded batch is removed immediately after commit, and scheduled upload
cleanup handles remaining files. Bulk results report failures by form.

Single-row command buttons reference separate external POST forms using the
native `form` attribute. They never nest forms or submit the bulk selection,
and remain usable without JavaScript. Runtime hooks retain their existing names,
arguments and persistence timing.

`logical_forms_form_row_actions` filters the action map with `$form` metadata and
validated `$state` (`lf_view`, `lf_search`, `lf_page`). Remove core keys to hide
controls; core command/proof definitions remain owned by the screen. Add passive
actions as `['label' => string, 'url' => string]`, optionally `new_tab => true`;
labels/URLs are escaped. Invalid/oversized maps fall back or skip malformed items.
Extension destinations own their guards; hiding a button grants/revokes no API
authorization. `logical_forms_forms_list_before/after` actions receive validated
list state for destination-safe integrations. Existing form-created/updated hooks
remain the authoritative persistence events.

The shared Settings folder is now revision 0.3.0, with boolean `show_navigation`
(default true, optionally overridden per page) and a `header_actions($view)` slot.
Logical Forms sets root show_navigation to false; WordPress sidebar menus and
local page tabs remain registered/visible. See [the module API](../../src/Admin/Dashboard/README.md).


## Resizable layout widths

The [grid contract](grid.md) extends each row with an optional field-ID-to-span map,
while preserving numeric identities and existing form versions/guards. The additive
spans remain supported in schema-three Actions documents as well as schema two.
Legacy rows still resolve equal widths. Explicit rows can leave spare columns.
Use the existing full-definition update for layout writes; field add/delete APIs
preserve explicit widths and keep their normal version/cleanup safeguards.


## Builder field deletion

Delete is a local draft operation with a simple singular data-loss confirmation,
not an AJAX inspection. No deletion-impact REST endpoint remains. Cancel retains
fields/other edits. Accept removes the draft instance and records explicit erasure
approval; only the existing protected form PUT performs transactional cleanup.
There are no usage counts, dependency scans or confirmation resets. Clear uses
plural wording and remains undoable. PHP entry/form guards are unchanged.

## Permanent form deletion

`logical_forms_form_deleted` fires after permanent deletion commits. It
receives an array containing the deleted form's `id`. Add-ons can use it to
remove their own records for that form. Moving a form to Trash does not fire
this hook.
