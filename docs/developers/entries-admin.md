# Entries administration

An optional field `admin_label` replaces the visible label in selected summary
column headings and entry detail headings. Blank internal labels fall back to the
current visible label. This does not change stored values, field IDs, visitor
labels, merge-tag syntax or the free view/basic-management boundary.

Structured Name values display compactly in lists and with current input labels
in entry detail. Provider empty-value semantics drive detail empty states. Saved
hidden parts remain readable; unavailable providers use escaped JSON fallback.
No answer editor is added. See [Name](name.md).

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
Field API formatting. No table, database version, field value-edit endpoint or
submission/notification action was added.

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
  without revalidating historical data. Absent and explicitly empty field values have
  distinct labels; an optional browser-only switch hides empty rows. Missing
  providers/formatter failures display an escaped raw value and explanation.
- Opening detail does **not** mark an entry read. Read/unread is an explicit action.
- Free includes read/unread, spam/inbox, trash, restore-to-inbox/restore-to-spam and
  confirmed permanent deletion. Value editing in dashboard/frontend is reserved
  for Pro. The existing trusted PHP field value-update API is unchanged; eventual
  distribution packaging and Pro controllers remain separate decisions.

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
Hide empty values is a PHP-rendered label beside the submitted-values panel title,
aligned at the far right without a Display options disclosure. CSS grid places the
existing control on that row; no JS-generated control or heading nesting is used.
Its local hide/show handler and default unchecked state are unchanged.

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
Detail uses the same form header with its existing read-only management panels.

The optional context flag still travels through existing navigation and command
returns, without defining a separate visual page. The shared Settings/ folder,
domain services, API and hooks remain
unchanged. This is a presentation adapter, not a combined page controller.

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
work without JavaScript; the script only supplies lifecycle events and hide-empty.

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
| `logical_forms_entry_display_value` | Filter `$html, $raw_value, $field, $entry, $form, $context`; shared list/detail formatting. Stored values are unchanged. |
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
- `logicalforms:entry.opened`: `{entryId}` on read-only detail rendering.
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

Notes, exports, stars, analytics, role/access-control UI and Pro editing remain
separate milestones. The initial list/detail milestone added no tables; the
Notifications follow-up below adds operational task runs.

## Entry-level Notifications status

Entry detail now shows the latest 20 safe task summaries with guarded native
Retry same email, Send using current settings, Cancel and bounded Process pending
actions (site). Opening detail stays read-only. Metadata/JS receipts contain no mail
bodies, addresses/BCC or claim credentials. Retry uses retained payload; resend
uses current settings/field values and held entry/form versions. Uncertain attempts
require duplicate-risk acknowledgement. Native POST/no-JS, capability, owner,
operation-bound nonce, versions and request-key deduplication remain authoritative.
The entry admin controller, `Admin\Entries\ActionRuns`, renders the panel and
handles its native POST requests through the action run API.
See [Notifications](notifications.md) for all methods, statuses and hooks.
