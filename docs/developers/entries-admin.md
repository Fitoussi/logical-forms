# Entries administration

An optional field `admin_label` replaces the visible label in selected summary
column headings and entry detail headings. Blank internal labels fall back to the
current visible label. This does not change stored values, field IDs, visitor
labels, merge-tag syntax or the free view/basic-management boundary.

Structured Name values display compactly in lists and with current input labels
in entry detail. Provider empty-value semantics drive detail empty states. Saved
hidden parts remain readable; unavailable providers use escaped JSON fallback.
See [Name](name.md).

Repeater entry details show one mini card per saved row, with separate child labels
and formatted values. Existing child detail formatters handle compound inputs and
choice labels; unavailable children retain a field-ID label and escaped fallback.
The display-value filter also receives each child's field ID, repeater ID, row ID
and row path. List summaries, notification text, merge tags and stored values keep
their existing formats. See [Repeater](repeater.md).

The free Entries screen is available at `admin.php?page=logical-forms-entries`.
The Forms list, saved builder and General Settings link to a selected-form workspace
with `form_id` and `context=form`. List and detail use
the existing protected [entry APIs](entries.md), current form configuration and
Field API formatting.

## Pages and edition boundary

The list uses the Forms page's centered 1110px outer layout, compact product
header, pale canvas, cream table heading/hover, plain view counts and 38px controls
with 4px corners. Selected-form lists/details use the [shared header switcher](form-header.md);
All forms keeps its form chooser beside the Entries title.
Changing the global chooser submits its native GET immediately when JavaScript is active;
Choose form lives in `noscript`, preventing a flash before JS loads. Without
JavaScript, the button remains usable. Switching
forms resets pagination and filters by submitting only the route and selected form.
The status-navigation row places Filters and Export entries at the far right.
Bulk actions stay left above/below the table. The count, First/Previous/Next/Last
links and top-only Columns control align right; a single page retains its count
without navigation controls. Selecting a form shows the shared form header on
either entry route; All forms retains the compact product header.

Filters owns Search field, Match and Value together, followed by inclusive dates
and page size. A selected choice field with Equals uses a dropdown displaying
labels but searching saved identities. It reuses configured whole-field
`get_condition_inputs()` metadata (`choice` / `multiple`), including compatible
extension providers. Checkboxes/Multi-select/Image Choices match any one selected
value. Contains, Starts with, text fields and Summary fields retain a text input.
**Custom value…** exposes manual entry for historical/removed values and other
literal searches. The string `0` is a real filter rather than an empty search.

Fixed controls and choice options are PHP-rendered. JavaScript clones inert PHP
option templates when field/match changes; it makes no request. Without JavaScript,
**Update controls** refreshes the available choices and reopens Filters. The manual
input remains available beside the choice selector in that mode; choose Custom
value to use it. Choice submissions normalize into the existing scalar `search`
state. Presentation-only `search_choice` / `choice_field` are omitted from links,
column preferences, export state and saved form/entry data. Prefixing selected
identities in transport distinguishes literal `custom` / `value:custom` values
from the Custom value command; the query receives the unchanged saved identity.

Filters and Columns are native disclosures with one open at a time and an active
filter count. Columns uses a bounded scrolling list with field IDs and the existing
per-user/per-form Save. Its controls use HTML `form` association with a separate
protected POST form outside the bulk form; moving them into the table toolbar
does not nest forms or submit column values with bulk operations. JavaScript also
adds outside-click/Escape closing and keyboard focus restoration. Native GET/POST
works without it. The export shortcut retains the selected form and validated
filters. List-only styling is scoped by `logical-forms-entries-list-screen`; entry detail
styling is unchanged.

- All forms shows entry/form/date/read metadata; field IDs are local to each form.
- A selected form shows up to three chosen summary fields. Columns are stored in
  per-user/per-form `lforms_entry_columns_{form_id}` user meta, without changing
  form definitions or their versions. The first three fields are the default.
- Inbox means accepted; Unread means accepted and unread. Spam/Trash are explicit
  stored classifications. Current honeypot failures still are not retained as spam.
- Search uses a selected field or an OR group over summary fields, supporting
  contains, starts-with and equality. All-form field value search is unavailable.
- From/Through are inclusive site-local dates, converted to UTC lower/exclusive
  next-day upper bounds. Entry dates display with the site's timezone/formats.
- Paging defaults to 20 and accepts 1–100. ID/submitted sorting uses supported
  API header sorts with deterministic ID tie-breaking. Filters survive detail
  links and management redirects. Previous/next follows the filtered result order,
  including adjacent pages; entries outside the current filtered results retain
  Back to entries but no misleading neighbor links.
- Detail shows current labels and saved field values, using `Field::format_value`
  without revalidating historical data. **Show empty fields** reveals absent
  and explicitly empty values with distinct labels. Missing
  providers/formatter failures display an escaped raw value and explanation.
- Opening a visible entry detail in a browser marks it read through the guarded
  POST action. The Unread list removes the entry while detail navigation can
  continue to the next unread entry. Mark unread remains available and leaves
  the entry unread after the action. Print preview is read-only. With JavaScript
  disabled, use Mark read.
- Free includes read/unread, spam/inbox, trash, restore-to-inbox/restore-to-spam and
  confirmed permanent deletion. Logical Forms Pro adds dashboard value editing
  through the existing protected PHP entry update API.

### Edit entry in Pro

Open a saved entry and choose **Edit entry** beside the **Entry details** card
title. The editor loads the current field controls with saved values and
includes available blank fields.
It submits changed values with the loaded entry and form versions. Successful
changes return to the same entry and record the editor in **Activity**. A stale
entry or form must be reopened before saving again.

In an editable Repeater, change saved row values, add a blank row after an
existing row, or remove a row. **Save changes** applies the collection as one
update. The editor preserves surviving row identities and order, enforces the
configured row limits, and retains the draft with errors beside the affected
child controls. A Repeater with a protected or unavailable child is read-only.

Name and Address show all parts in the editor, including inside Repeater rows.
Saved values are prefilled. Parts disabled in the builder are optional here
and can be added, edited, or cleared without changing the public form settings.

In a File Upload field, download an existing file or mark it for removal.
Use the picker beside a file to replace it, or the picker at the end to add
files when available. **Save changes** applies the final list to the entry.
Failed saves retain the original files and ask staff to select file changes
again. The normal field limits and protected upload storage apply.

Hidden fields appear as labeled text inputs with their saved values. Admins
can change or clear those values in Edit entry. Internal values remain
read-only.

Saved consent, unavailable fields and
calculated values are read-only here. Editing a calculation input recalculates
affected results through the core API. Saving changes leaves the original entry
and its submission actions in place. Frontend entry editing is a separate
milestone.

Field providers can override `render_edit_input( $value, $context )` to render
custom markup in Edit entry, including inside editable Repeater rows. The
default calls `render()` with the `entry_edit` surface. Return escaped field
markup or a `WP_Error`. Preserve the input name from the render context when
provided so Repeater values are submitted under the correct row. The method
customizes rendering for fields the editor already allows. File Upload uses
its dedicated controls and save flow.

Add-ons can render controls in the Actions card through
`logical_forms_entry_detail_actions`. For a separate screen inside the Entries
shell, link to an entry with an `entry_view` key and return a renderer from
`logical_forms_entry_detail_view`. Both hooks also have a form-ID variant.
The view filter runs after Entries access and entry ownership checks, before
admin output. Each view owns its POST nonce and any additional permission checks.

## Selected-form workspace and shared header

The product-owned `Admin/Forms/Header` and `templates/admin/form-header.php` provide
one minimal identity/header for Build, Settings and selected-form Entries (list and
detail). Build / Settings / Entries are centered independently of the left form
identity and right page actions. Header CSS is in `assets/scss/form-header.scss`;
small screens place navigation on a centered second row. Build retains its title
input and save/Undo/Clear controls; Settings retains native Save/dirty handling.
Product identity returns to Forms; only Build has the close X. Preview always
targets the saved form. Non-builder header contents are centered within the page's
working width, retaining the full-width background. Selected-form entry lists use
the same 1110px outer / 1046px inner width as Forms. Entry details now use that
same centered width, pale canvas, warm borders and white panels. Their separate
`logical-forms-entries-detail-screen` scope retains the field-value/meta-box extension
contracts and native protected management commands. Panel titles have no inherited
heading margins; the direct read/spam/trash links form a compact management row.
The Show empty fields checkbox starts unchecked. CSS hides empty field rows on
the detail page until the checkbox is checked, including without JavaScript.

The title row places native Previous/Next arrow links at the right, with translated
`Entry X of Y` text derived from the existing filtered query result. Unavailable
neighbors are non-interactive, named disabled spans. Cross-page links use the same
bounded query adapter and retain filters, form context, sort order and page size.
There is no additional position/count query or client-side navigation. If a direct
entry URL does not belong to the prepared result page, no misleading count or
neighbor is rendered. Back to entries retains the current list state. All entry
navigation works without JavaScript; presentation changes do not write entry data.

`Screen::form_url( $form_id )` returns the contextual Entries route. This optional
`context=form` is validated navigation state, not a query/permission option, and
requires a positive authorized form ID. Filters, status tabs, Reset, sorting,
paging, detail/neighbor links, column preferences and command redirects retain it.
Actual entry/form ownership and every existing POST/version/nonce guard still run.
It does not provide rights or change entry data on GET.

Header selection follows the successfully loaded form, not the optional context
flag. A URL with `form_id` alone and `form_url()` use the same controller, form
header, Entries title and table layout. The header switcher replaces the redundant
title-row chooser on selected-form lists. Form details reached from All
forms also show their owning form's header. The scoped list rule hides the generic
shell header even when it has the compact class, preventing two visible headers.
All forms, which has no selected form, keeps only the generic product header.
The table retains its repeated native footer headings and bottom controls.
Detail uses the same form header. The values card has an accessible heading and
places Show empty fields beside the first visible field label. Repeater rows show
their display order. The Entry details card combines metadata and the native
management actions, with Last updated shown when it differs from Submitted.

The optional context flag still travels through existing navigation and command
returns, without defining a separate visual page. The shared Settings/ folder,
domain services, API and hooks remain
unchanged. This is a presentation adapter, not a combined page controller.

## Print a single entry

Print entry in the Actions card opens a standalone preview through the
authorized Entries GET route. Back to entry restores the same navigation state.
The preview hides empty fields by default. Show empty values also works without
JavaScript. The Print button opens the browser's print and PDF options.

The preview uses the detail field order and formatters. It includes the entry
identity, submission and update dates, and saved field values. Uploads are
represented by their names and sizes. The entry display filter receives
`surface: print` for this view, including for values inside Repeater rows.

## Internal notes and a single-entry CSV

The Internal notes card shows plain-text staff notes in creation order with
their author and site-local time. Administrators can add notes or use the
Delete note button on a saved note. A note accepts up to 2,000 characters and
an entry can hold 100 notes.
An identical add retry with the same request key keeps one note. Permanent
entry or form deletion removes the associated notes.

Download CSV in the Actions card uses the existing exporter and its
default columns, scoped to the selected entry ID. Notes live only on the
protected detail screen. Print and CSV contain submitted data.

## What happens to entry data

- **Move to trash.** The entry leaves the Inbox and stays available in Trash.
  Its submitted values, notes, activity and uploaded files are retained for restoration.
  Trashing cancels pending notifications and clears their stored sending payloads.
  Restoring an entry does not restart those sends.
- **Delete permanently.** From Trash, confirm deletion to remove the entry,
  submitted values, notes, activity, search data, and notification records. Deleting a
  form permanently also deletes its entries and their associated records.
  Logical Forms cleans up its owned uploads when no remaining entry references
  them. [Upload cleanup](file-upload.md#host-configuration-and-backups) explains when file
  removal may be retried. Deletion cannot be undone from the plugin and leaves
  previously exported CSVs, printed copies, sent email, and backups in place.
- **Uninstall.** Removing the plugin leaves stored entries, notes, activity and uploaded
  files in place. If you want to remove entries through Logical Forms, permanently
  delete them before uninstalling.

## Lighter management presentation

Forms lists and all Entries list/detail contexts opt into the product-owned
`logical-forms-management-screen` body class after their normal load guards. The shared
`assets/scss/_management-theme.scss` partial is compiled only through Forms and
Entries stylesheets. It provides a neutral canvas, white working surfaces,
charcoal routine links, quiet borders and retained orange selection/primary actions.
The warm header and existing typography remain. The native Entries ListTable still
owns columns, sorting and bulk/pagination markup; the Forms table stays custom.

Date bounds and page size live inside a native More filters disclosure. Any active
date bound or nondefault page size opens it on the server. Its inputs retain their
original names, GET submission and validation; it works without JavaScript and
adds no query argument or preference store. Column selection and guarded management
remain independent. Both global/contextual tables omit repeated footer headings
while retaining bottom controls and responsive WordPress row expansion.

The builder, General/Confirmations pages, shared Settings/ module and Logical
Profiles keep their existing styles. See the
[acceptance report](</Users/Fitoussi/Documents/ChatGPT/WPGEO Development/logical-forms-planning/lighter-admin-2026-10-28/REPORT.md>).

## Request and write contract

`Admin/Entries/Screen` owns routing/guards/native POST commands;
`ListTable extends WP_List_Table` presents a prepared bounded page;
`Detail` registers normal/sidebar WordPress meta boxes; `Display` centralizes
formatting, passive HTML and global/form-specific hook dispatch. The reusable
`Admin/Dashboard/` folder is unchanged; only its product adapter registers the page.

All pages/API operations retain `manage_options`. There is no custom-role or
frontend ownership policy in this milestone. A Pro entitlement grants no rights.

Management goes through `admin-post.php?action=lforms_entries` using POST, then a
303 redirect. Every operation has an allowlisted command, actual entry ID/form
context, held entry version and command/entry/version-bound nonce. Bulk commands
add a screen nonce and accept at most 100 explicitly checked targets. The final
atomic write/version checks are still the existing domain APIs. No GET mutation,
SQL in templates, direct field value edits or silent fresh-version retry is added.
Unexpected POST keys (including field values/edit payloads) are rejected.

Bulk outcomes are independent per entry, not an all-or-nothing batch transaction.
The page reports success/failure counts and each failed ID/message. Visible failed
selections retain their original held version; reload deliberately before retrying
stale rows. Successful targets are not resubmitted. Permanent deletion additionally
requires a checked confirmation, including without JavaScript. Only trash entries
can be permanently erased from this UI.

Results are carried through a random five-minute, user-bound, single-use transient
receipt. Field values and credentials do not appear in the URL or JavaScript feedback.
A forged `receipt` query parameter cannot create verified success/failure events.
Receipt expiry/refresh removes feedback, not the committed operation. Native forms
work without JavaScript. The script supplies lifecycle events.

## PHP hooks

Known-form UI hooks also run as `{hook}_{form_id}`, global first. API-wide query
filter is global only. Context contains `screen`, `surface`, validated `list` state
and, for management validation, `operation`. It excludes raw requests and secrets.
Presentation hooks do not grant access or bypass validation/version checks.

| Hook | Arguments / result |
| --- | --- |
| `logical_forms_entry_query_args` | Filter `array $args`; after service authorization/readiness and before final native query validation. Invalid shapes/options fail. |
| `logical_forms_admin_entries_query_args` | Filter `$args, $context`; admin defaults before API query. Selected form and full/summary projection are restored afterward. |
| `logical_forms_entry_list_columns` | Filter `$columns, $form_or_null, $context`. Map IDs to `label` and optional callable `callback($entry,$form_or_null,$context): string`. New columns require a callback; max 25; native checkbox/ID remain. Header sorting is restricted to core supported sorts. |
| `logical_forms_entry_list_cell` | Filter `$html, $column_id, $entry, $form_or_null, $context` for ordinary data columns (ID/action/checkbox markup remains guarded core output). |
| `logical_forms_entry_row_actions` | Filter `$actions, $entry, $form_or_null, $context`. Remove core keys to hide links; add new keys as `['label' => string, 'url' => string]`. Core commands retain their nonce/version markup; added routes own their guards. No custom command dispatcher. |
| `logical_forms_entry_display_value` | Filter `$html, $raw_value, $field, $entry, $form, $context`; shared list, detail and print formatting. Stored values are unchanged. |
| `logical_forms_entry_detail_meta_boxes` | Filter `$boxes, $entry, $form, $context`; max 30 valid title/callback/context/priority declarations. Callback receives `$entry,$form,$context`; context `normal`/`side`, priority `high`/`core`/`default`/`low`. |
| `logical_forms_entry_admin_action_validation` | Filter `true_or_WP_Error, $operation, $entry, $context` after native checks; extra admin veto, not an API-wide authorization policy. Only literal true proceeds. |
| `logical_forms_entry_admin_load` | Action `$context` after authorized screen preparation, before output. |
| `logical_forms_entry_list_before` / `after` | Actions `$context`. |
| `logical_forms_entry_detail_before` / `after` | Actions `$entry,$form,$context`. |

Display return shapes are validated. Passive HTML permits a/href/title/rel,
p/br/span.class/strong/em/code/ul/ol/li and div.class/dl.class/dt/dd. Scripts, inline events, inputs, arbitrary
attributes and unsafe URL protocols are stripped. Invalid non-string display
results fall back to native formatting. Rich interactive integrations belong in
trusted meta-box callbacks with their own escaping/assets. List field values are concise
160-character text excerpts; detail retains complete formatted values.

```php
add_filter(
	'logical_forms_entry_detail_meta_boxes',
	function ( $boxes, $entry, $form, $context ) {
		$boxes['acme_crm'] = [
			'title' => __( 'CRM', 'acme' ),
			'context' => 'side',
			'priority' => 'default',
			'callback' => function ( $entry, $form, $context ) {
				echo '<p>' . esc_html( 'Entry #' . $entry['id'] ) . '</p>';
			},
		];

		return $boxes;
	},
	10,
	4
);
```

Existing `logical_forms_entry_created/updated/deleted` remain the authoritative
post-commit persistence events. Admin management does not replay submission
acceptance or notifications. No-op behavior still comes from the existing API.

## JavaScript hooks

Native bubbling `CustomEvent`s dispatch from `[data-entries-root]`. Listen on the
document before the footer script executes, or delegate from a plugin admin asset.

- `logicalforms:entries.ready`: `{entryId: number|null}`.
- `logicalforms:entry.opened`: `{entryId}` when the entry detail renders.
- `logicalforms:entry.action.before`: `{operation, ids}`, cancelable UI convenience.
- `logicalforms:entry.action.succeeded`: `{operation, ids}` from a verified receipt.
- `logicalforms:entry.action.failed`: `{operation, failures}`; each failure has ID,
  held version, safe error code/message. A mixed bulk outcome fires both events.

```js
document.addEventListener('logicalforms:entry.action.before', (event) => {
  // UI convenience only. Server permissions/nonces/version checks still apply.
  if (event.detail.operation === 'trash' && !window.confirm('Move to trash?')) {
    event.preventDefault();
  }
});
```

Stars, analytics, role/access-control UI and frontend entry editing remain
separate milestones. The initial list/detail milestone added no tables; the
Notifications follow-up below adds operational task runs.

## Entry-level Notifications status

The separate Notifications meta box groups the latest 20 safe task summaries by
notification. The latest run and Send or Resend share a row. Earlier attempts and
their recovery controls are available in a disclosure. Opening detail does not
send notifications. Metadata and JavaScript receipts omit mail bodies,
addresses and claim credentials. Retry uses the retained payload. Resend uses current settings and
field values with held entry and form versions. The Retry form shows duplicate
acknowledgement when the attempt began execution. A duplicate-risk Resend response
reveals it on the matching notification. Notification command receipts stay visible
even when an entry was marked unread. An enabled notification can be sent again
from an Inbox entry after a successful send. For a previously attempted notification
on a Spam or Trash entry, the disabled Resend button explains how to re-enable it.
Native POST, capability, owner, nonce,
version and request-key checks enforce these rules on the server.
The entry admin controller, `Admin\Entries\ActionRuns`, renders the panel and
handles its native POST requests through the action run API.
See [Notifications](notifications.md) for all methods, statuses and hooks.

Tools → Maintenance holds the site-wide Process pending actions command. It runs
one bounded batch through the same API with the Tools capability and nonce checks,
then redirects back with the processed count.

## Entry Activity

The Activity card below Internal notes shows the five newest events first.
**Show more** opens the next five older events. Each row uses the site's date
and time formats. The print view omits the card.

Logical Forms saves the creation event with a new entry. It records finished
action outcomes separately after the run commits. Both use the dedicated
`logical_forms_entry_activity` table with the current site's table prefix.
A failed action and a successful retry can both appear. History stays with the entry
through Trash and restoration, independently of the
[action run retention policy](notifications.md#retention-and-lifecycle).
Permanent entry or form deletion removes its activity. Entries created before
Activity was introduced may have no recorded events.

Users with `manage_options` can use **Delete event** to remove an individual
history row. The entry, internal notes, action run and external conversation
are independent of that deletion.

The `logical_forms_action_activity_event` filter runs when an outcome is
recorded and receives the event and the safe run record. The scoped
`logical_forms_action_activity_event_{form_id}` filter runs afterward. Return a
plain-text `title` or `detail` and an optional HTTP or HTTPS `url` for the detail.
Help Scout uses this filter to save a conversation link. Keep payloads,
credentials and recipient addresses out of activity events.
