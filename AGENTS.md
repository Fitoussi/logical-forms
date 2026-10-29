# Logical Forms development guidance

Work in this gmw-dev plugin directory. The logical-forms.local site is competitor
research and holds an earlier experimental implementation; it is not the source
checkout for new development.

Read [README.md](README.md), [the continuation record](docs/internal/continuation.md)
and [coding guidance](docs/internal/coding-guidelines.md) before source edits.
The owner's [unreleased-development policy](</Users/Fitoussi/Documents/ChatGPT/WPGEO Development/logical-forms-planning/CODING-GUIDELINES.md#unreleased-development-and-temporary-data-conversions>)
supersedes historical compatibility/migration wording below. The owner authorized
removing obsolete development migrations/read adapters while preserving local
forms/entries, documentation/report updates and testing, leaving Profiles unchanged.
That cleanup is implemented: current stored documents are schema 3 with complete
settings/Actions/spans; the installer creates only current schema 4 tables and
retains normal locking, validation and edit-version guards. No old-format converter
or read adapter should be reintroduced for earlier unreleased milestones. See the
[cleanup report](</Users/Fitoussi/Documents/ChatGPT/WPGEO Development/logical-forms-planning/development-cleanup-2026-10-28/REPORT.md>).
The workspace [skeleton guide](</Users/Fitoussi/Documents/ChatGPT/WPGEO Development/PLUGIN-DEVELOPMENT-SKELETON.md>)
owns shared bootstrap/tooling conventions, and the workspace
[AGENTS.md](</Users/Fitoussi/Documents/ChatGPT/WPGEO Development/AGENTS.md>)
owns common PHP formatting.

Current authorization includes the isolated Settings folder and demonstration
pages on gmwdev.local. Implement the reviewed class API, reusable controls/theme/JS,
demo callbacks and isolated demo-value storage. Activate and test this local plugin
for review. Keep Logical Profiles unchanged, including its source and settings.
The owner also authorized the first Field API pass: field classes/registry/options,
a builder-owned options adapter, a small development panel, the external Reference
example and local tests. Keep shared Settings behavior unchanged for this pass;
the owner separately authorized applying shared PHP spacing and multiline-array
formatting throughout this plugin, including its Settings copy.
The owner also authorized the small SortableJS drag prototype: click-to-add,
sidebar creation and field arrangement into rows, with browser-only state and
local interaction tests. That original prototype authorization did not include form storage; the subsequent
working-builder authorization below now includes one forms table.
The owner subsequently requested full-window builder polish with a compact header,
adjoining sidebar/canvas, a cleaner Gravity-inspired appearance and no Move field
button. Scope that chrome/style change to the prototype; keep shared Settings and
Profiles unchanged. That was the browser-only milestone; the subsequent authorization below supersedes it.
The owner now authorized the first working builder milestone: one forms table,
public forms APIs, real save/reopen, and selected-field settings replacing Add fields
in the sidebar. Preserve the current design and Profiles. Keep short New row/Insert
in row drag labels; a blocked fifth field gets a muted preview/×, with no long popup.
Field trash/duplicate icons and one centered insertion line per gap are also
authorized. See docs/developers/forms.md for the implemented persistence contract.
The owner also authorized public get/add/update/delete field-instance methods,
using the existing form validation/version checks, docs and local tests. Keep
shared Settings, core provider classes and Logical Profiles unchanged.
The owner now authorized the frontend renderer, saved-version Preview, shortcode
and Paragraph field through the existing Field API. Public rendering is active-only;
private Preview retains capability/nonce checks. Keep Logical Profiles and shared
Settings unchanged. Rendering remains non-submitting until a separately authorized
submission/entry milestone. Entries and notifications remain later work.
The owner now authorized numeric field IDs, atomic server allocation, REST draft
field creation/rendering and documented JavaScript builder hooks, preserving saved
forms and keeping Logical Profiles unchanged. Database/document version 2 migrates
legacy field references. See docs/developers/forms.md and builder-javascript.md.
This adds no entries, submissions or notification handling.
The owner subsequently authorized entry tables and basic protected APIs, including
trash/restore and permanent deletion, plus field-deletion confirmation and cleanup
on saved form updates. Answer editing is next, not part of this pass. Frontend
submission handling, entry screens and notifications remain later milestones.
See docs/developers/entries.md. Preserve Logical Profiles and shared Settings.
The owner now authorized answer editing through the entry API, using current field
validation and held entry/form versions, with docs and tests. Preserve untouched
answers/index rows, original creation/request metadata, Logical Profiles and shared
Settings. No frontend submission handler, entry UI or notification work is included.
The owner now authorized the first native frontend submission milestone and reviewed
hooks, with docs and valid/error/retry testing. Public submissions verify their own
browser context and share internal answer preparation/atomic creation without
loosening protected management APIs. Preview remains non-submitting. Notifications,
feeds, entry screens and a REST/AJAX submission enhancement remain separate work.
Preserve Logical Profiles, existing owner forms/entries and shared Settings.

The owner now authorized recording the competitor table review, retaining three
runtime tables, and migrating their namespace from lforms_ to logical_forms_ with
preserved data, docs and testing. Database version 4 records this table-only
upgrade. Do not expand it into renaming options/constants/hooks/cookies or adding
future-feature tables. Preserve Logical Profiles and shared Settings.


Before each major milestone, workflow or API implementation, follow the focused
Gravity Forms/WPForms review requirement in the workspace
[Logical Forms coding guide](</Users/Fitoussi/Documents/ChatGPT/WPGEO Development/logical-forms-planning/CODING-GUIDELINES.md#focused-competitor-review-before-major-milestones>).
Cover UI flow, classes/APIs, settings, guards and useful PHP/JS extension points;
review the resulting proposal before major implementation. Entries administration
was reviewed in the linked proposal; the owner subsequently authorized its first implementation below.


The owner confirmed free entry viewing/basic management (read/unread, trash,
restore, permanent deletion), with submitted-answer editing reserved for Pro in
the dashboard and frontend. The comparison/proposal was reviewed; the first Entries administration milestone is now authorized below. The product plan
owns this edition boundary; this instruction does not remove the existing PHP
answer-update API or authorize Pro editing controllers yet.

Do not copy the earlier experimental backend into this plugin.

Keep runtime Composer at root and quality dependencies under tools/. Use the
configured ruleset and targeted checks. Preserve unrelated files and source
checkouts. No commit, push, remote repository, packaging or publication is included
in this Settings demonstration request.


The owner now authorized the first Entries admin milestone: list/detail, basic
management, hooks, docs and tests, following the reviewed Entries proposal. Use
existing entry APIs and unchanged shared Settings shell. Opening detail stays
read-only; management uses guarded native POST, held versions and explicit
permanent-delete confirmation. No free answer editor/controller, notifications,
notes, exports or additional table is included. Leave Logical Profiles unchanged.
See docs/developers/entries-admin.md for the implemented extension contract.


The owner also authorized cleaning the Forms page to match the supplied compact
reference, All/Active/Inactive/Trash views, row actions with a reserved future
Settings slot, and configurable top navigation while preserving sidebar menus.
For this follow-up only, Settings/ may receive the reviewed boolean root/per-page
show_navigation option and heading-action slot (module 0.3.0). Keep Profiles
unchanged. Basic form copy/trash/restore use existing protected APIs; permanent
form deletion and the real form-settings editor remain future work.

The owner now authorized the General Settings page using the reviewed brighter
mockup and only its current controls: title, description, status, title/description
visibility, submit/processing labels and form/button CSS classes. Implement real
versioned saves, frontend effects, settings APIs/hooks, docs and local acceptance.
Keep the lighter palette scoped to this product page for browser-console review;
do not change shared Settings/, other plugin pages or Logical Profiles. Confirmations,
Actions, additional settings sections and global theme adoption remain later work.

The owner also authorized the minimal General Settings header (product identity,
visible form name and existing form tabs/actions), the flat card-free content area,
and removal of the visible Form settings caption above the General sidebar item.
Keep these changes in the product-owned page template/styles. Retain accessible
navigation labels, the shared Settings folder and Logical Profiles unchanged.


The owner now authorized the submit button builder milestone first, before the
resizable grid. Show one form-owned button when fields exist, with selectable
sidebar options using the same native General Settings values. Support text,
processing text, left/center/right alignment and CSS classes,
with existing Undo/save/version checks, hooks, docs and tests. Keep it fixed at the
form end with no field ID/answer/duplicate/delete/drag behavior. The independent
12-column grid and partially filled rows remain a separate future milestone.
Leave Logical Profiles and shared Settings unchanged.

The owner explicitly deferred button width controls to the later grid/edge-resizing
milestone, retaining left/center/right alignment now. Keep this button at its
natural width for the current pass.


The owner now authorized the twelve-column grid after the live Gravity resize
review: shared boundaries trade width only between adjacent fields, min three
columns, while a final/single field can leave unused space. Preserve legacy equal
widths and saved owner data; add submit resizing with retained alignment, keyboard,
Undo/cancellation, shared frontend/Preview output, APIs/hooks, docs and tests.
The owner also requested a contrasting, offset submit resize handle visible when
selected. This supersedes the previous width deferral for this milestone. Keep the
button at form end and the browser-only experiment, shared Settings and Profiles
unchanged. No new table, release, commit or push is authorized.


The owner authorized removing duplicate submit controls from General Settings.
Keep their data and PHP APIs form-owned and unchanged; the native General adapter
patches only its own title/status/description/display/form-class fields. No hidden
button resubmission is needed. The owner also requested small field IDs beside
builder actions, then corrected visibility to hover/focus only, with no extra
vertical spacing. The submit component has no field ID. Leave Profiles unchanged.


The owner authorized the shared minimal form header with centered Build / Settings /
Entries across the saved builder, General Settings and contextual Entries list/detail.
Use the product-owned presentation helper and retain page-owned actions/controllers.
Contextual Entries is a flat surface without the redundant title/form picker/card;
keep global Entries, its picker, all management guards and domain APIs intact. Leave
Logical Profiles, shared Settings/ and the standalone drag prototype unchanged.


The owner now authorized the shared Actions API and reviewed first Confirmations
milestone. Implement the response-provider base/registry, one required numeric
default per form, protected versioned configuration APIs and separate native
Confirmations editor; General remains its sibling. Support plain/basic-HTML
messages, published local page or static HTTP(S) redirect, with safe fallback,
accepted-retry suppression, private configuration projection and confirmed repair/
reset when removing referenced fields. Schema 3 upgrades existing schema-2 forms
on actual successful guarded edits, without rewriting on reads. Keep three tables/
DB version 4, Logical Profiles and shared Settings/ unchanged. Task actions/workers,
email, integration editors and multiple/conditional confirmations remain later work.
See docs/developers/actions.md and the dated acceptance report.


The owner requested deletion warnings at the field Delete action, before draft
removal. Keep fields/other edits on cancellation, make removal/reset undoable, and
carry explicit per-field approvals into Save without ordinary repeat dialogs.
Read-only impact inspection must preserve permissions/held versions; stored answer
cleanup remains transactional on Save with a fallback for newly affected data.
Clear and Undo removals follow the same rule. Keep Profiles and shared Settings
unchanged. See the maintained builder/entries guides and follow-up report.


The owner authorized the simpler deletion warning, native Visual/Code confirmation
editor and searchable merge-tag picker. Latest deletion direction supersedes the
prior impact-check/reset flow: one short singular data-loss prompt at Delete, no
field list, count, where-used inspection or message reset. Accept is local; actual
entry/index cleanup remains on guarded Save. Use normal WordPress content filtering
for HTML and keep legacy text readable. Missing field tags render empty; preserve
remaining messages. Multiple confirmations/conditions remain deferred. Keep Logical
Profiles and shared Settings/ unchanged; update docs/report and test the result.

The owner authorized the lighter management design for Forms lists, Entries lists
and entry details only. Keep the actual native Entries WP_List_Table and custom
Forms table, with neutral canvas/white surfaces, quiet links, retained typography,
orange primary/selected states and the warm header. More filters may group the
existing native date/page-size controls. Preserve all guards, hooks and APIs.
Leave the builder, General/Confirmations styling, shared Settings/ and Logical
Profiles unchanged. See the maintained Entries administration guide/report.


The owner authorized the first Notifications milestone, including the background
runner and action-runs table, following the reviewed comparison/proposal. It is now
implemented: TaskAction/Email, multiple versioned configuration instances, separate
native Notifications page, atomic accepted-entry/task intents, bounded fenced
WP-Cron execution, safe entry status and guarded retry/resend/cancel commands.
New forms receive Admin notification #2; preserve the owner's existing local
configuration and never mail historical entries implicitly. Four current tables
install directly; retain schema/edit checks, with no permanent development upgrade
chain. Payloads are operationally retained at most seven days and terminal metadata
30 days. No automatic retry after provider execution begins. See the maintained
Notifications guide and report. Leave Logical Profiles, shared Settings framework
and builder unchanged. Conditions/multiple confirmations, attachments, SMTP and
Integrations editor remain separately scoped. Remove temporary mail stubs and
all recorded test work before completing acceptance.


The owner authorized separate optional query parameters for Page and Redirect URL,
with merge tags, docs/report and tests; multiple confirmations remain deferred.
Implement through the existing Confirmation provider and protected native adapter.
Preserve static destinations, encode explicit values once, retain fragments and
unrelated parameters; explicit duplicate names replace old URL values. No schema,
table or migration is needed. The owner also corrected message validation: do not
reject content for unknown/malformed merge tags. Core expands known tags and leaves
unknown placeholders literal; retain HTML, address/header and final URL validation.
Email bodies already support all_fields. Leave Profiles, builder and shared Settings
unchanged; never send test mail or alter the owner's live notification jobs.


The owner authorized immediate protected background worker requests, cron fallback
and a synchronous email sending option, with cron-disabled acceptance, docs/report
and preservation. The feature-owned site-wide preference appears on Notifications
lists and uses its own versioned option; do not rewrite form definitions or drain
old jobs on preference Save. Background dispatch uses server-selected IDs and a
short-lived single-use internal ticket, never public caller payloads/user nonces.
All execution modes share the existing claim/owner/marker/outcome guards; no automatic
synchronous fallback or uncertain retry. Keep Profiles, builder and shared Settings
unchanged. Remove all fixture sessions, test capture/cron overrides and test settings.


The owner authorized replacing only the background worker transport with REST.
The current endpoint is POST /logical-forms/v1/actions/worker with a JSON-only,
body-only secret; no old admin-ajax adapter remains. REST permission checks are
read-only and execution atomically consumes a revalidated ticket. Keep normal REST
access restrictions, existing single-use/site/expiry/claim guards, cron recovery,
synchronous Email mode and all execution hooks. No schema or compatibility migration
is needed. Keep Logical Profiles, builder and shared Settings unchanged.


The owner authorized the central REST bootstrap and separate worker controller.
Http/Routes owns the namespace, endpoint URL helper and one rest_api_init hook.
Core/Plugin composes FormsController and ActionWorkerController with existing
services; each controller retains its own permissions. BackgroundRequest keeps
dispatch/ticket verification and consumption; Runner keeps cron/execution and shares
that same coordinator with the HTTP adapter. Do not retain old internal method
adapters for this unreleased refactor. Keep endpoint behavior, guards, cron fallback,
synchronous Email, hooks and owner data; leave Logical Profiles/shared Settings and
builder UI unchanged. The builder endpoint URL uses the central helper only.


The owner authorized revising the formatter and applying the updated shared PHP
style across Logical Forms, including its copied Settings PHP and owned tests/tools,
with behavior unchanged. Group consecutive local declarations; compact ordinary
array-operation calls and readable conditions; extract multi-item array literals
from control/list expressions into named arrays; wrap only genuinely long checks.
Preserve expression order/grouping, template output, guards and owner data. Keep
Logical Profiles and every other plugin unchanged. The workspace AGENTS.md owns
this style; runtime retains the full WordPress ruleset, while CLI tools/tests use
the dedicated formatting-only ruleset for their different execution boundary.

The owner also authorized replacing all eight match expressions with strict
if/elseif/else branches and recording that preference in the shared coding
standards. Preserve selected-branch evaluation, subject values and fallback
behavior. Callback/arrow-function changes are outside this follow-up. Keep Logical
Profiles unchanged; see docs/internal/coding-guidelines.md and the coding-style
report for the comparison evidence.

The owner subsequently authorized replacing the 14 runtime arrow functions only.
Use the reviewed loops/named callbacks/explicit regular closures with behavior
unchanged. Preserve existing anonymous functions, tests, tooling and examples;
do not expand this into their refactor. Keep mail filter cleanup and transactional
submission planning intact, update the standards/report and test. Logical Profiles
remains unchanged.

The owner next authorized named methods for all remaining owned WordPress hook
callbacks and menu callbacks, including the loaded Reference field example.
Preserve each hook's priority/arguments and operation-local context. The copied
Settings framework may change only these adapters; keep its guards and lifecycle.
Leave other closures and tests unchanged. Update the standards/report and test
real hook execution, cleanup and context isolation; keep Logical Profiles intact.
