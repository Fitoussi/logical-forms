# Logical Forms continuation

Updated October 28, 2026, Pacific Honolulu.

The owner confirmed retaining PHP 8.3 as the minimum and authorized committing
and pushing the accumulated strict-branch, runtime-arrow and named-hook changes.
No PHP compatibility downgrade, release packaging or deployment is included.

Latest hook follow-up: the remaining 13 owned WordPress hook/menu closures use
named methods, including the loaded Reference field registration example. Mail
sender and script-owner contexts are per-object; Settings load routes come from
its registered screen-hook map. The missing-dependency notice uses an explicitly
required dependency-free Bootstrap class. Other closures and tests are unchanged.
See the [coding-style report](</Users/Fitoussi/Documents/ChatGPT/WPGEO Development/logical-forms-planning/coding-style-2026-10-28/REPORT.md#named-wordpress-hooks-follow-up>).

Latest runtime-arrow follow-up: all 14 runtime arrow functions are replaced by
key-preserving loops, named callbacks or regular closures with explicit captures.
Preexisting anonymous functions and tests/tools/examples remain unchanged. Mail
filter removal and transactional action-intent planning retain their lifetimes.
See the runtime-arrow follow-up in the [coding-style report](</Users/Fitoussi/Documents/ChatGPT/WPGEO Development/logical-forms-planning/coding-style-2026-10-28/REPORT.md#runtime-arrow-functions-follow-up>).

Latest style follow-up: all eight match expressions in seven owned runtime/template
files now use strict if/elseif/else branches. The workspace coding standard records
this preference. Differential checks compare the actual old/new branch code and
notification-row output without database or mail access; see the strict-branches
follow-up in the [coding-style report](</Users/Fitoussi/Documents/ChatGPT/WPGEO Development/logical-forms-planning/coding-style-2026-10-28/REPORT.md#strict-branches-follow-up>).
Callbacks and arrow functions remain unchanged.

Current coding-style checkpoint: the owner authorized plugin-wide PHP adoption
of named arrays in control/list expressions, grouped consecutive declarations,
compact array calls and readable inline conditions. Only genuinely long compound
checks wrap with leading operators. Runtime keeps full WordPress rules; CLI tests
and tools share a formatting-only job through composer phpcs/phpcbf. Literal
extraction is deliberate/non-fixable to preserve evaluation scope. See the
[formatter guide](formatting.md) and [adoption report](</Users/Fitoussi/Documents/ChatGPT/WPGEO Development/logical-forms-planning/coding-style-2026-10-28/REPORT.md>).
Acceptance: 529 assertions passed; 140 original syntax trees match after verified
extraction normalization, and the repeat pass changes zero of 148 PHP files. Full
runtime standards, CLI formatting and compatibility are clean; syntax passes. All
owner records and Profiles files/data are preserved; fixtures/overrides removed.

Current organization checkpoint: Http/Routes is the single REST bootstrap and
namespace/URL owner. Core/Plugin composes FormsController and the separate
ActionWorkerController. The worker HTTP adapter uses the same Runner-owned
BackgroundRequest for read-only verification and atomic execution; cron and
synchronous behavior are unchanged. Only the builder's URL-helper expression
changed; its UI/assets remain intact. See the maintained [REST map](../developers/rest.md)
and [central REST acceptance report](</Users/Fitoussi/Documents/ChatGPT/WPGEO Development/logical-forms-planning/rest-bootstrap-2026-10-28/REPORT.md>).
Acceptance: 55 integration and 59 browser checks pass, including actual builder
Save/reload and cron-disabled REST handoff. Standards/compatibility, 141 PHP syntax
checks and optimized autoload pass. Fixtures/overrides removed; all owner rows,
Profiles and shared Settings preserved.

Current transport checkpoint: the internal worker now uses POST
/logical-forms/v1/actions/worker, with a JSON body containing only the single-use
server-issued ticket. rest_url supports pretty/plain permalinks. Permission checks
are read-only; the handler revalidates and atomically consumes the credential before
using its stored IDs. Normal global REST access restrictions remain effective.
The old admin-ajax registrations are removed; no legacy adapter, schema change or
new table was added. Cron recovery, synchronous Email and the shared runner's guards
remain. See the [REST worker acceptance report](</Users/Fitoussi/Documents/ChatGPT/WPGEO Development/logical-forms-planning/rest-worker-2026-10-28/REPORT.md>)
and maintained Notifications contract for current behavior and verification.
Acceptance passed 33 integration and 48 browser assertions, including real REST
execution with automatic cron disabled, quiet-site processing, ticket/job races,
plain routing, global REST restrictions and synchronous/cron recovery. Standards,
compatibility and all 138 PHP syntax checks pass. Fixtures/overrides were removed;
all owner records and Profiles/shared Settings/builder files are unchanged.

Prior worker checkpoint: Background now starts a protected site-local worker
request immediately at shutdown, with the existing early/recurring cron recovery.
Tickets are random, short-lived, site-bound and atomically single-use; only server-
selected run IDs are stored. Larger batches continue without another visitor.
The Notifications list exposes site-wide Background / During submission sending,
through an independently versioned option. Synchronous Email attempts run after
commit with the same claims/guards before returning confirmation. Other task types
remain asynchronous. No form rewrite, table/schema change or automatic duplicate-
risk fallback is introduced. See the maintained Notifications guide and the
[immediate-worker acceptance report](</Users/Fitoussi/Documents/ChatGPT/WPGEO Development/logical-forms-planning/immediate-worker-2026-10-28/REPORT.md>). Acceptance passed 101 integration and 73 browser checks, including actual
loopbacks without page activity while cron was disabled. Runtime/test standards,
compatibility, 138 PHP syntax checks and build/autoload passed. Fixtures, sessions,
credentials, temporary settings and capture/cron overrides were removed. All three
owner forms, eight entries, 31 index rows and two action runs are byte-identical;
Profiles/shared Settings/builder remain unchanged.

Current follow-up: Page and Redirect URL now share an optional query-parameters
control/picker through the existing Confirmation provider. Explicit values expand
accepted canonical form/entry/field tags and are URL-encoded once. Unrelated URL
parameters/fragments survive; explicit same-name keys replace old values. Empty
query templates are omitted. Native/API permission/held-version and final URL
guards remain. No schema, migration or multiple-confirmation work is included.

The owner's content correction removes merge-tag save whitelists from Confirmation
messages and Email bodies/subjects. Unknown tags remain literal; known missing
field tags render empty. Email all_fields remains supported. HTML filtering and
transport validation are separate and retained. See the maintained Actions and
Notifications guides and the [query-parameters acceptance report](</Users/Fitoussi/Documents/ChatGPT/WPGEO Development/logical-forms-planning/query-parameters-2026-10-28/REPORT.md>).
Acceptance: 114 integration and 67 browser assertions; runtime/new-test standards,
PHP compatibility/lint and build/autoload pass. Fixtures/sessions were removed.
All owner forms/entries/index rows and Profiles/shared Settings/builder sources
were preserved; the owner's own new notification run remains intact.

Current checkpoint: the first [Notifications milestone](../developers/notifications.md)
is implemented with multiple versioned Email actions, a separate native settings
page, Visual/Code messages/merge tags, a durable action-runs table, bounded WP-Cron
runner and entry-level retry/resend/cancel/status controls. Original acceptance
atomically commits entry/index/task intents; no email occurs in submission hooks
or owner transactions. API create/import/edit and Preview do not auto-send.
Uncertain outcomes never auto-retry. Frozen payload retry differs from explicit
current-data resend; all manual commands retain guards and request deduplication.

Current storage is four directly installed tables, database marker 4, document
schema 3 and entry/index formats 1. Local owner forms/entries remain unchanged;
new forms receive enabled Admin notification #2. No old-development migration or
read adapter was reintroduced. See [the report](</Users/Fitoussi/Documents/ChatGPT/WPGEO Development/logical-forms-planning/notifications-2026-10-28/REPORT.md>)
and [database guide](../developers/database.md). Logical Profiles/shared Settings
and the builder remain unchanged. Multiple confirmations/conditions, integrations
UI, attachments and SMTP transport are deferred. Earlier checkpoint descriptions
below are historical and superseded by current maintained guides.

Forms lists, global/contextual Entries and entry details now use the scoped lighter
management presentation: neutral canvas, white table/detail surfaces, quieter links
and compact rows. The native Entries table/custom Forms table and all commands
remain. Existing date/page-size inputs are grouped in a native More filters
disclosure. Builder, General/Confirmations, shared Settings and Profiles stay as
they were. See the [acceptance report](</Users/Fitoussi/Documents/ChatGPT/WPGEO Development/logical-forms-planning/lighter-admin-2026-10-28/REPORT.md>).

## Current source and authorization

Authoritative development directory:

`/Users/Fitoussi/Work/Development/Sites/Wordpress/gmw-dev/app/public/wp-content/plugins/logical-forms`

The bare skeleton is complete. The owner subsequently authorized the isolated
Settings folder and demo pages on gmwdev.local, including activation/testing.
**Leave Logical Profiles unchanged until the owner reviews and tests this result.**
The owner also authorized the first Field API pass and then shared PHP block/array
formatting across this plugin. The owner subsequently authorized form storage/API, a working builder with
save/reopen and selected-field options. Submissions, notifications and actual
product settings remain later work. Do not import the earlier backend wholesale.

The plugin is active locally. Its repository is on codex/logical-forms-skeleton,
with no commits or remotes. No release, package, push or publication was requested.

## Implemented Settings milestone

- src/Admin/Settings/ owns Framework, UI/Controls, internal Navigation/Assets/Screen,
  the page shell and UI component templates, JS/SCSS, symbol and the asset builder. Follow its
  [README/API](../../src/Admin/Settings/README.md) for copying/updating.
- src/Admin/PluginSettings.php extends Framework with identity, menu/pages,
  nested Emails tabs, translated strings and content/load/save callbacks.
- src/Admin/DemoStore.php owns validation, the dedicated lforms_settings_demo
  option and optimistic concurrency. Shared UI code contains no product store.
- Overview is read-only. Settings demo includes General, Emails/Sender,
  Emails/Notifications and Controls. The independent sender preview sends no mail.
- Isolation demo mounts alpha-demo and beta-demo inside the lforms-main shell.
  Unique IDs, scoped theme/dropdowns/dirty state and native reset work separately.
- Core/Plugin registers the host only in admin. No installer or tables were added.
  Loading/activation alone does not create demo storage. Browser tests saved
  clearly synthetic review values in the dedicated option.
- Tom Select 2.6.2 is bundled locally. All source assets remain in Settings/;
  build.js delegates to its builder. Watch/editor patterns cover those sources.

URLs:

- [Overview](http://gmwdev.local/wp-admin/admin.php?page=logical-forms)
- [Settings demo](http://gmwdev.local/wp-admin/admin.php?page=logical-forms-settings)
- [Isolation demo](http://gmwdev.local/wp-admin/admin.php?page=logical-forms-isolation)

The module uses immutable prefix/instance configuration. Compiled CSS uses one
reserved token bound to the validated prefix during WordPress enqueue. The script
mounts its matching roots via its own script-tag owner, without a product global.
Host PHP namespaces are adapted mechanically when copying the folder.
Assets::VERSION was 0.2.0 in this historical pass; the Forms-page follow-up below advances it to 0.3.0.

## Verification

The [review report](</Users/Fitoussi/Documents/ChatGPT/WPGEO Development/logical-forms-planning/settings-demo-2026-10-26/REPORT.md>)
owns the detailed results and preservation evidence.

- 64 WordPress integration checks passed; test-owned option and namespace fixture
  removed. Includes routing, authorization/nonces, held versions, failed saves,
  escaping, renderer states and two independent PHP namespace copies.
- 42 main browser checks plus 8 final keyboard/mobile checks passed, with no
  Settings JavaScript errors in the main run. Includes real HTTP writes, stale
  forms, independent preview, no-JavaScript saving and two prefixed instances.
- PHP syntax passed on 27 owned files; configured PHPCS passed on 25 runtime files.
  Runtime PHP compatibility and a narrow shared-folder PHP 7.4+ scan passed.
  Asset build and strict Composer validation passed.
- Runtime acceptance: WordPress 7.2-alpha-63323 / PHP 8.5.3 on gmwdev.local.
  Syntax/standards tools used PHP 8.3.30. Declared baseline remains WP 6.5/PHP 8.3;
  the minimum-version runtime matrix has not been tested.
- 375 Profiles source/tooling files match the pre-work manifest. Its saved settings
  and WordPress role definitions match their baseline hashes. The only added active
  plugin is Logical Forms. No forms tables were created.
- Temporary browser authentication used a separate session for the existing local
  administrator. Only that temporary session/cookie file is removed after testing.
  No password, role or other user session is changed.

This is a review prototype, not acceptance of another plugin's migration. PHPUnit
has no application cases; the actual integration/browser harnesses are under tests/.
The source-copy workflow remains manual and the prefixed styles are inline.
No minimum-version, multisite or production packaging acceptance is claimed.

## Screen layout follow-up

The owner requested edge-to-edge/full-height presentation and the same notice
suppression used by Logical Profiles. Revision 0.1.1 adds internal Screen.php,
loaded only on registered Framework pages, plus a validated notice_callbacks
allowlist. It marks a prefixed body class for canvas/wrapper styles; standalone
and embedded controls do not change their host page. Unrelated notice callbacks
are suppressed locally; inline validation and allowed host callbacks remain.

Follow-up checks passed: the existing 64 integration assertions, 8 isolated screen
policy checks and 21 browser checks at 1440/768/390px, including no-JavaScript layout,
independent embedded panels, inline errors and unaffected Dashboard notices.
PHPCS passes on 25 runtime files, and the 19 shared PHP files pass a PHP 7.4+
compatibility scan. See the review report's follow-up evidence. Profiles is unchanged.

## UI folder separation

The owner authorized moving Controls and its 13 component templates to Settings/UI/.
The public class is now LogicalForms\Admin\Settings\UI\Controls. Framework,
the host subclass and integration fixtures use that import. UI\Controls imports
parent Settings\Assets for shared labels/enqueueing. Settings/templates/page.php
still owns the complete page shell; the shared assets/builder stay under Settings/.
Composer autoloading was regenerated. Keep Settings/ as the complete update unit.

Retesting passed: 64 integration assertions, 42 main browser checks, 8 keyboard/
mobile checks, 21 layout/notice browser checks and 8 isolated screen-policy checks.
All 375 Profiles source/tooling files match a fresh pre-refactor manifest. Syntax,
standards, compatibility and build checks pass. The browser harness also establishes
its multiselect and dirty-sender preconditions when rerun with saved demo values.

This is module revision 0.2.0 because direct Controls imports change. Its public
methods and field arguments, Framework::ui(), rendering and save behavior remain
the same. See the review report for the rerun demo checks and Profiles comparison.

## Earlier work retained separately

- Research-site experimental plugin:
  /Users/Fitoussi/Work/Development/Sites/Wordpress/logical-forms/app/public/wp-content/plugins/logical-forms
- Earlier working copy:
  /Users/Fitoussi/Documents/ChatGPT/WPGEO Development/logical-forms-planning/foundation-work

The old research-site activation/four tables and its 62-check result belong to
that experiment, not this implementation. That site and backend were not changed
by this milestone. The original bare-skeleton checks remain in the workspace
[skeleton verification record](</Users/Fitoussi/Documents/ChatGPT/WPGEO Development/logical-forms-planning/skeleton-verification-2026-10-26.json>).

## Review status

Review the current working builder and forms contract with the owner.
Frontend rendering/submission processing follows in a separately chosen step. The Settings module
remains the Forms reference copy; adapting Profiles and its saved settings/workflows
requires a separately authorized step.

## First Field API pass

The [current Field API guide](../developers/fields.md) owns the implemented
contract and examples. Fields/ contains Field, FieldOptions, Registry, Processor,
TextField and extendable EmailField. Admin/Builder owns the FieldOptionsRenderer
adapter and a temporary FieldDemo/FieldDemoStore. The development panel appears
as Field API preview, with Text, Email and two independently configured Reference
instances. Only lforms_field_api_demo stores their options; test answers are never
saved as entries. Loading alone creates no option.

The external-style example is outside core under examples/reference-field. Core
conditionally loads its bootstrap in this development build; a future distribution
excludes examples. The main registry action fires after the two core types at init
priority 10. The first canonical contract is string/text. Ordinary text, textarea,
checkbox and select option editors work; specialized editor registration and the
full form/conditional/storage lifecycle remain subsequent steps.

The owner requested blank lines around complete if/foreach blocks and multiline
nonempty arrays with trailing commas. Both rules now live in workspace AGENTS.md;
PHPCS adds the local owner-spacing sniff. Runtime, tests and tool PHP were formatted.
Shared Settings PHP changes are formatting only; its revision/API remain 0.2.0.
Logical Profiles and both older prototype copies remain outside this work.

The [Field acceptance report](</Users/Fitoussi/Documents/ChatGPT/WPGEO Development/logical-forms-planning/field-api-first-pass-2026-10-26/REPORT.md>)
records the final check results and preservation evidence. Review this small panel
and the real extension code before choosing the next builder/storage step.

## SortableJS interaction prototype — October 27

The owner approved the form-definition direction and requested both clicking a
sidebar field button to append a bottom row and dragging it into any valid position.
They then authorized a small SortableJS prototype before the full builder.

[Drag prototype](http://gmwdev.local/wp-admin/admin.php?page=logical-forms-drag)
adds a separate protected page. It uses the existing registry for Text, Email and
external Reference names/defaults; its cards and layout exist only in browser
memory and reset on reload. There is no form save/API, table or option write.
Four equal-width fields per row is the experiment's initial limit. It supports
sidebar click/drag, existing-field handles, row creation/cleanup, insertion guides,
invalid/cancelled drops, a keyboard placement dialog, removal, Undo and Clear.

[Implementation notes](../developers/drag-prototype.md) own the adapter/model
boundary and repeatable checks. SortableJS 1.15.7 is pinned and bundled, with its
MIT notice generated outside the unchanged shared Settings module. The pure model
is independent of Sortable and the DOM. Sortable supplies fallback dragging and
scrolling; the adapter supplies semantic row placement and commits only valid drops.

The [dated acceptance report](</Users/Fitoussi/Documents/ChatGPT/WPGEO Development/logical-forms-planning/drag-prototype-2026-10-27/REPORT.md>)
records final checks and preservation. Review drop-zone behavior with the owner
before adopting the library in a full builder. Keep actual forms storage and full
field-option editing in their separately discussed next step. Profiles is unchanged.

## Full-window builder polish — October 27

The owner liked the drag behavior, rejected the visible Move field button and
requested a full-page, less technical editor: minimal related header controls,
adjoining sidebar/canvas and a clean Gravity Forms-inspired look. The provided
Gravity/WPForms screenshots and installed builder CSS informed the layout; the
previous Focused editor's left sidebar and Oddly Logical colors remain.

The same prototype URL now fills the viewport. DragPrototype adds a body class
only on this screen; its own assets hide WordPress chrome and the surrounding
Settings header/nav here. The header holds the product/form identity, Undo, Clear
and Close. Sidebar search and icon tiles sit directly beside a white canvas with
quiet input previews and hover/selected field boundaries. The canvas scrolls
independently. Close returns to the ordinary overview/admin layout.

The Move button/dialog, visible IDs/counts/JSON and permanent technical status
panel were removed. Hidden JSON remains for development checks. Rejected placement
gets a brief visible message. Keyboard movement uses Alt + arrow shortcuts on a
focused field. This does not add persistence or the full field-options editor.
The pure placement model, shared Settings folder, core Fields and Profiles are
unchanged. The [current implementation guide](../developers/drag-prototype.md)
and [polish acceptance report](</Users/Fitoussi/Documents/ChatGPT/WPGEO Development/logical-forms-planning/builder-polish-2026-10-27/REPORT.md>)
own the new behavior and checks; the first interaction report remains historical.


## First working builder — October 27

The owner authorized one forms table, shared PHP APIs, actual save/reopen and a
selected-field options sidebar replacing Add fields. Drag follow-ups also include
trash/duplicate icons, a centered guide shared by both sides of each gap, retained
short valid-placement labels and a muted/× fifth-field rejection without a long
popup. These changes are implemented in the existing design.

The current [Forms/builder guide](../developers/forms.md) owns API examples,
storage/schema, authorization/version behavior and limits. FormsScreen creates a
saved empty form through a native POST; its editor is the Forms route with form_id.
Forms is the shared service behind API, FormsController and the editor. Installer
adds only the owned lforms_forms table and non-autoloaded lforms_db_version option.
Field definitions/settings/layout are validated before one version-conditional
write. Missing providers and unreadable/future formats are retained, not reset.

The real and browser-only editors share FormBuilder and form-builder.js/scss.
DragPrototype/old asset names delegate to that implementation without persistence
in prototype mode. The current Text/Email/Reference providers and shared Settings/
are unchanged. Templates come from the existing FieldOptionsRenderer/Controls
adapter; browser binding, selection, history and save transport live in the builder.

Verification and preservation evidence are in the
[working-builder report](</Users/Fitoussi/Documents/ChatGPT/WPGEO Development/logical-forms-planning/working-builder-2026-10-27/REPORT.md>).
Logical Profiles, both older experimental checkouts and shared Settings remain
outside this change. There are still no entries, submission endpoints, notifications,
embedding, frontend forms or form-settings editor in this milestone.


## Field-instance PHP API — October 27

The owner authorized get/add/update/delete field-instance methods with the existing
form validation/version checks, docs and tests, keeping Profiles unchanged.
API now exposes get_field/add_field/update_field/delete_field. The small
Forms/FieldInstances service reads and edits the form definition/layout, then
calls the existing Forms::update; it creates no separate store/registry or REST
route. The builder and Forms write service remain unchanged.

The [field-instance contract](../developers/forms.md#field-instance-api) owns exact
arguments, placements, partial-settings behavior, result envelopes and error codes.
Read returns the stored field configuration. Each mutation returns field_key and
the complete saved form with its held/new version. Add generates identities;
delete cleans empty rows; a fifth side insertion fails without fallback. Whole-form
validation, capability, hooks, no-op versions and final atomic writes still apply.

The integration harness is tests/integration/field-instances.php; it uses unique
fixture records and removes only collected IDs in finally. Evidence and the
current test outcome live under artifacts/field-instances/ and the
[dated report](</Users/Fitoussi/Documents/ChatGPT/WPGEO Development/logical-forms-planning/field-instances-2026-10-27/REPORT.md>).


Field-instance acceptance is complete. The owner started gmwdev.local after the
initial stopped-site obstacle. All 64 new live field-instance assertions and 52
existing form-storage/PHP/REST regression assertions passed. The 23 isolated helper
checks, syntax on 53 owned files, PHPCS/owner standards on 45 runtime files and
configured PHP compatibility checks also passed.

Both new harness fixtures were removed, as was the form-regression fixture. The
one preexisting form is byte-for-byte unchanged at the returned SQL row level.
Profiles settings, roles, active plugins, Settings/Field demo values and table
names match the pre-test live baseline; database version remains 1. All 376 Profiles
files, 26 shared Settings files and six Field provider files match the source
manifest. No schema, provider, builder, REST route or other plugin change was
needed. The owner-started local site remains running.

The dated report and artifacts/field-instances/ contain the completed outcomes
and preservation evidence. Runtime acceptance used WordPress 7.2-alpha-63323 /
Local PHP 8.5.3; minimum versions, multisite and production packaging remain
unverified. Continue to the separately discussed frontend renderer/Preview/shortcode
milestone only when authorized.


## Frontend renderer, Preview, shortcode and Paragraph — October 27

The owner authorized this rendering milestone. The [frontend guide](../developers/frontend.md)
owns the implemented usage/API contract and current non-submitting boundary.
Frontend/Renderer composes registered providers through Processor::render;
Frontend/Controller adapts the logical_forms shortcode and a private, form-bound,
nonced saved-version Preview route. API::render_form provides active-only public
HTML output. Forms::get_public projects rendering context while management APIs
retain manage_options. Core/Loader compose and expose the same renderer.

ParagraphField extends TextField with multiline normalization and native textarea
markup. Builder input previews now come from the existing provider renderer's
builder_preview surface, alongside the existing option templates. No Paragraph-
specific JavaScript switch, new option renderer, field store or schema is needed.
Frontend CSS is separate from Settings/ and uses scoped responsive row/control
styles. Standalone Preview clears theme sidebar pseudo-elements and toolbar margin
only in its own document; ordinary embeds retain their theme context.

The component has usable native controls and a disabled submit button with an
availability message. It has no native form/action, submission endpoint, entry
writes or notifications. The active local review form #13 and shortcode demo page
are new, clearly named fixtures. Preexisting form #7 was not a test target; it
received concurrent saved edits (version 7 to 9), which were retained. The private
browser form and repeated-shortcode page are disposable and removed after testing.

The [frontend report](</Users/Fitoussi/Documents/ChatGPT/WPGEO Development/logical-forms-planning/frontend-2026-10-27/REPORT.md>)
and artifacts/frontend/ own final check counts, screenshots and preservation.
Logical Profiles and shared Settings remain unchanged. Frontend submission/entry
processing follows only under a separately authorized milestone.


## Numeric field IDs and server-rendered builder fields

The owner authorized one numeric field ID per form, server-owned allocation,
WordPress REST field creation/rendering and JavaScript builder lifecycle hooks.
Database and document version 2 now convert the existing key-based definitions
and row references together, preserving field settings, row IDs/order and metadata.
Each migrated form's edit version advances to reject stale old builders.

`Forms::allocate_field_id()` reserves from a separate atomic form counter without
saving the draft or advancing its edit version. FieldInstances uses that same
allocator; public mutation envelopes now return `field_id`. Allocation receipts
are transport proofs, not extra identifiers or stored field keys. Builder Fields
renders actual instance configuration through the existing Processor/providers,
both initially and through the two authenticated builder REST endpoints.

The JS editor keeps local layout/history, requests new/duplicate instances from
REST and refreshes PHP-dependent markup for current unsaved settings. Its per-root
`logicalFormsBuilder` facade exposes commands, detached reads and lifecycle events.
See [Forms](../developers/forms.md) and [JS contract](../developers/builder-javascript.md).
The separate unsaved drag prototype retains local allocation/templates.

The [acceptance report](</Users/Fitoussi/Documents/ChatGPT/WPGEO Development/logical-forms-planning/numeric-builder-2026-10-27/REPORT.md>)
records final checks and the retained owner-form mapping. Source/DB snapshots in
artifacts/numeric-builder and .cache/numeric-before are local rollback evidence,
not permission to reset a shared site. Logical Profiles and shared Settings remain
outside this change. Entries/submissions/notifications remain later work.

## Entry storage and basic APIs — October 27

Database version 3 now adds lforms_entries and lforms_entry_index beside the
existing forms table (form document schema stays 2). The composed Entries service
and public facade provide create/get/query/update metadata, trash, explicit-target
restore and permanent deletion. All require manage_options. Creation validates
through the existing Field Processor, stores canonical strings and query descriptors
atomically, and supports actor/form-scoped keyed retries. Default text matching
uses utf8mb4_unicode_ci; an explicit case_sensitive option compares full bytes.

Saved form/field removals now return a structured confirmation conflict when entry
values are affected. The builder preserves its draft on Cancel; Confirm retries
with exact removed IDs. All write paths share form-first locks and atomically
remove affected answers/index rows, incrementing changed entry versions. Unrelated
answers/forms remain intact; empty entries remain. Missing providers alone do not
trigger deletion. External transactions are refused without committing their work.

The [entry guide](../developers/entries.md) owns signatures, examples, limits,
matching behavior, lifecycle hooks and failure semantics. Answer editing, frontend
submission handling, entry UI, CSV tooling and notifications remain later work.
Logical Profiles and shared Settings remain unchanged. No release/publication or
Git commit was requested. See tests/README.md for the new integration, concurrent
worker and browser harnesses; dated acceptance is linked from the planning index.

## Entry answer editing — October 27

The owner authorized answer editing through the existing API, using current field
validation and version checks. `update_entry()` now accepts a partial answers map
and a fourth expected current-form-version argument; metadata-only calls retain
the original three-argument contract. The shared answer preparer uses the existing
Field Processor for both creation and editing, processing only explicitly supplied
fields for a patch. Unknown/deleted IDs and invalid native values fail safely.

The writer validates before locking, then rechecks current form and entry versions
under the existing form-first lock order. It merges answers, compares provider
projections by component/ordinal identity and value, and changes only affected
index rows. Mixed metadata/answer changes commit together; no-op patches preserve
versions, timestamps, row IDs and hooks. Original creation form version, attribution
and retry identity remain unchanged. There is no answer-history table or migration;
database version remains 3. Entry classifications can be edited independently;
answers require an active/inactive current form definition.

The current [entry guide](../developers/entries.md#edit-saved-answers) owns signatures,
examples, failure behavior and patch semantics. Integration and independent-process
race tests are under tests/integration/entry-answers.php and tests/concurrency/entry-answers.cjs.
All fixtures are task-owned and cleaned up; Logical Profiles and shared Settings
remain outside this work. Frontend submission handling, entry UI and notifications
are still later work. No commit, package or publication was requested.


## Native submission milestone — October 27

The owner approved the reviewed submission flow/hooks and valid/error/retry tests.
Submissions owns browser verification, early accepted-attempt resolution, input /
business-validation / spam filters, frozen preparation, post-commit acceptance and
message confirmations. Frontend/Controller processes native POSTs once, supplies
request-local feedback and uses 303 receipt GETs. Renderer emits enabled public
forms; private Preview stays non-submitting. No REST submission adapter or frontend
JS lifecycle was added. See the [submission guide](../developers/submissions.md).

Entries/Answers and Entries/Creation share existing entry preparation and atomic
creation with the protected API; capabilities and existing entry hooks remain.
Forms::get_public now includes saved version alongside its bounded public context.
No database upgrade is introduced. Notifications/feeds need durable action execution
in a separately chosen step. Shared Settings and Profiles are outside this change.

The [acceptance report](</Users/Fitoussi/Documents/ChatGPT/WPGEO Development/logical-forms-planning/submissions-2026-10-27/REPORT.md>)
records integration, HTTP/browser, concurrency, regression and preservation evidence.


## Next table namespace review

At the submission handoff, the owner requested reviewing a longer database table
prefix. Recommended target is `$wpdb->prefix . 'logical_forms_'` followed by forms,
entries and entry_index. This pass keeps lforms_ tables; no rename or new schema
version was applied. Treat the migration as the next small step, preserving all
identities/data and handling collisions or interrupted upgrades. Do not silently
expand a table rename into renaming options/constants/hooks/cookies.


## Three-table decision and namespace migration — October 27

The owner approved recording the [competitor table review](</Users/Fitoussi/Documents/ChatGPT/WPGEO Development/logical-forms-planning/DATABASE-TABLE-REVIEW-2026-10-27.md>),
keeping three tables now and renaming them to logical_forms_. The preceding
"Next table namespace review" section is historical; this step is now implemented.
Database version 4 records the rename. Definitions, IDs, versions, counters, entries,
index rows and retry identities are retained. The lforms_db_version option and
other PHP/REST/browser namespaces stay unchanged. No future-feature table is added.

Installer now serializes upgrades using a database/site advisory lock and delegates
preflight/one-statement rename to Database/TableMigration. Collisions, missing
versioned tables and incompatible storage fail without replacement/merge. Completed
renames can resume after version-write failure. The [database guide](../developers/database.md)
and [acceptance report](</Users/Fitoussi/Documents/ChatGPT/WPGEO Development/logical-forms-planning/table-namespace-2026-10-27/REPORT.md>)
own current behavior/evidence. Logical Profiles and shared Settings stay outside
this work. No release, commit, package or publication was requested.


## Milestone comparison workflow — October 27

The owner requires focused Gravity Forms/WPForms observation before each major
milestone, flow or API, covering classes, APIs, settings, guards and extension
hooks/filters. The workspace [coding guide](</Users/Fitoussi/Documents/ChatGPT/WPGEO Development/logical-forms-planning/CODING-GUIDELINES.md#focused-competitor-review-before-major-milestones>)
owns this requirement. Entries administration remains the next comparison and
proposal to review. No Entries page implementation is authorized by this question.
Basic admin viewing/editing is distinct from frontend visitors editing their own
submissions. Logical Forms' final free/paid split remains provisional.


## Entries review and edition decision — October 27

The owner confirmed free local viewing and basic read/status/deletion management;
changing submitted answers is Pro-only in dashboard and frontend. The
[product plan](</Users/Fitoussi/Documents/ChatGPT/WPGEO Development/logical-forms-planning/PRODUCT-PLAN.md#confirmed-entry-edition-boundary--october-27-2026>)
owns the decision. Current work is a Gravity/WPForms comparison and Entries
proposal for review, not permission to implement screens or Pro editing. Existing
trusted PHP answer-update methods stay in place during this planning pass.


The [Entries comparison/proposal](</Users/Fitoussi/Documents/ChatGPT/WPGEO Development/logical-forms-planning/ENTRIES-ADMIN-COMPARISON-AND-PROPOSAL.md>)
now records source/version evidence, layout, APIs, guards, proposed PHP/JS hooks and
first-pass acceptance. It remains review material; no Entries runtime code was
implemented. Basic management is free; answer-editing UI/controllers are Pro.


## Entries administration — October 27

The owner reviewed the Gravity/WPForms proposal and authorized list/detail, basic
management and hooks, with answer editing reserved for Pro. This supersedes the
planning-only boundary above. Admin/Entries/{Screen,ListTable,Detail,Display} use
the current protected APIs, shared field formatting and unchanged Settings shell.
The host adds Entries navigation and per-form links from the list/builder.
There is no new table/version, entry REST endpoint or answer editor.

List supports all-form metadata, selected-form summaries, per-user columns,
status/read views, field-index search, site-local date bounds and paging. Detail
uses current labels/saved answers, explicit read actions and extensible meta boxes.
Native POST commands retain held versions/target nonces; mixed bulk failures are
reported without fresh-version retries. Erasure requires confirmation and trash.
Verified user-bound receipt feedback drives JS outcomes; no-JS forms remain usable.
The shared API query filter validates its final output; existing postcommit hooks
remain authoritative and no submission event is replayed by management.

[The developer guide](../developers/entries-admin.md) owns exact signatures,
allowlists and boundaries. Local acceptance/preservation evidence is in
artifacts/entries-admin/ and the workspace dated entries-admin report. Profiles,
shared Settings and existing owner data remain outside this change. Pro editing,
notifications/actions, exports, role controls and notes remain reviewed next steps.


## Forms page cleanup and configurable top navigation — October 27

The owner authorized the compact Forms table/header from the supplied reference,
All/Active/Inactive/Trash views and an optional top page menu while retaining the
WordPress sidebar. Settings is reserved in row actions for the future form-settings
page and visibly unavailable now. Working Edit/Entries/Preview/Duplicate/Trash and
Restore-as-inactive use existing APIs, target/version nonces and native POSTs.
Duplicate creates an inactive definition copy without entries. Trash retains data;
permanent form deletion is not included. Forms queries add a validated status
argument; the default still excludes trash.

Settings revision 0.3.0 adds root/per-page boolean show_navigation (default true)
and a trusted header_actions callback slot. Logical Forms opts out of top navigation;
sidebar menus/local tabs remain. Fullscreen builder CSS hides the new shared
heading wrapper. Logical Profiles has no source or settings changes. See the
[Forms guide](../developers/forms.md#forms-administration-and-status-views),
[module guide](../../src/Admin/Settings/README.md) and workspace forms-page report.


## Form settings, confirmations and Actions review — October 27

The owner requested the next Gravity/WPForms settings/confirmation/feed review
and proposed structure/APIs before implementation. The workspace
[comparison/proposal](</Users/Fitoussi/Documents/ChatGPT/WPGEO Development/logical-forms-planning/FORM-SETTINGS-CONFIRMATIONS-AND-ACTIONS-PROPOSAL.md>)
owns this review. It distinguishes Gravity's separate notification/feed storage
and WPForms' notification/provider systems, recommends one Logical Forms Actions
engine with Email as its first provider, and keeps confirmations as a separate
visitor-response service. General/Confirmations is the proposed first step.

All new APIs/schema/page structures are proposed, not implemented or authorized
by the research request. Current settings accept only submit_label. A durable
action-run table, payload retention and multiple free Email actions are explicit
recommendations needing review; the existing three-table and Pro answer-edit
decisions have not changed. No runtime/source/schema or saved form/entry/settings
was changed by preparing the report. Profiles remains unchanged.

## Working General Settings — October 27

The owner approved implementing only General Settings from the latest brighter
mockup for real browser/console review. It now lives at the existing Forms route
with form_id and view=settings; Forms rows and the saved builder link to it.
FormSettings owns guarded native POST/303 redirect, held versions, retained failed
input, bound feedback receipts and shared Controls rendering. General-only styles
keep the warm header while using a white canvas, very light panel, quiet sidebar,
ordinary Edit/Settings/Entries tabs, Preview text link and rounded Save button.
No global palette or shared Settings module change was made.

Forms/Settings owns native defaults/validation. API::get_form_settings returns
identity/version/resolved values; update_form_settings patches through the existing
form writer without replacing fields/layout. Defaults are additive on reads; the
next full successful save canonicalizes older forms. Document version 2/database
version 4 and three tables remain. Public settings are explicitly allowlisted.
The renderer applies description/visibility/classes to public and saved Preview;
hidden visual titles retain accessible names. A small frontend script supplies
processing text/busy feedback around native POSTs. Preview stays saved-only and
non-submitting. Confirmations/Actions remain unimplemented.

The [developer guide](../developers/form-settings.md) owns the exact schema,
API signatures, guards and PHP/JS hooks. The new integration suite passed 28 checks;
existing Forms 52, frontend 42 and submissions 54 checks also passed. Browser checks
used only a disposable fixture and verified save/reopen, inline class errors,
Advanced, retained stale edits, actual frontend settings, invalid submissions and
successful native acceptance. Runtime standards/syntax/compatibility and asset
build passed. Preservation evidence is under artifacts/form-settings/.

Final preservation compared all three preexisting form rows and the entry/index
tables byte-for-byte after fixture cleanup: unchanged. All 396 inventoried Logical
Profiles files and every shared Settings source file also match the baseline.
The IAB viewport override did not change this background tab's desktop viewport,
so do not claim a narrow-width browser pass from this run. Responsive CSS is present;
the owner can continue design review on the installed General Settings page.

## General Settings header and flat content follow-up — October 27

The owner authorized the compact builder-like header and removing the content card,
then explicitly requested removing the small Form settings caption over the sidebar.
The page-owned template now supplies a small logo/product link back to Forms and
the current form name beside Edit/Settings/Entries; saved feedback, Preview and
the rounded Save action remain on the right. Scoped CSS hides the old large shared
banner only on General Settings. The content wrapper has no background/border/radius
or card padding; headings and dividers organize the unchanged controls. General
remains the first visible sidebar item, with its accessible navigation label intact.

Asset build, targeted runtime template PHPCS/syntax, visual inspection and native
save/reopen on a disposable form passed. No persistence/API/JS or shared Settings
source was changed. Logical Profiles remains unchanged. Task-owned evidence is
under artifacts/general-settings-polish/.


## Selectable builder submit component — October 27

The owner authorized the submit component before grid work, then deferred button
width to the future grid/edge-resizing interaction while explicitly keeping
left/center/right alignment. The builder now shows one form-owned button when
fields exist. Selecting it opens Button options for submit/processing text,
alignment and CSS classes, sharing definition.settings with General Settings.
It has no numeric field identity/answer, allocation, duplicate, deletion or drag.
It stays at form end. Clearing the last field hides it while retaining settings;
Undo restores it. Each alignment selection is separately undoable.

The owner then requested stretching the actual builder canvas content: saved-form
rows no longer have a centered 1,100px cap; rows/button share the full available
width and matching inner alignment. The standalone experiment retains its cap.
Product CSS/template changes do not alter shared Settings or Profiles.

The existing full-definition REST save supplies validation, nonces/capability,
held versions and retry behavior. Inline button errors preserve failed input;
General and builder editors conflict instead of silently refreshing held versions.
Native settings add only button_alignment (left default, closed left/center/right).
Older forms resolve the default without writes. Public/saved Preview apply the
same alignment; processing text remains a frontend submission behavior. No table,
schema version, new endpoint or field provider is added. Preview stays disabled.

Component JS hooks and selectSubmit/getSubmitSettings are documented in
[the builder contract](../developers/builder-javascript.md#submit-button-component).
The [settings guide](../developers/form-settings.md#builder-submit-component) owns
storage/behavior. The [dated report](</Users/Fitoussi/Documents/ChatGPT/WPGEO Development/logical-forms-planning/submit-button-2026-10-27/REPORT.md>)
records reference review, scope and test evidence under artifacts/submit-button/.

Final acceptance: 10 new integration checks plus 176 shared-path regressions,
32 browser checks, 3 canvas geometry checks and 34 placement-model checks passed.
Runtime PHPCS/syntax/PHP compatibility and builds passed. Disposable forms/session
were cleaned. The three preexisting form rows, empty entry/index tables, all 397
inventoried Profiles files and shared Settings source match their baselines.
No commit, push, release or grid implementation is included.


## Twelve-column grid and sidebar polish — October 27

The owner approved the live-tested Gravity shared-boundary behavior and the grid,
then requested a contrasting offset submit resize edge and a white/wider sidebar
with horizontal field buttons. The saved builder now uses 12 columns, min 3 per
field, max 4 fields per row; rows can leave spare space. Legacy rows omit spans and
retain equal widths without read-time writes. Optional row.spans maps numeric field
IDs to native integers, validated on writes and provider-free reads. No table or
schema-version migration is added.

Shared edges change only their adjacent pair; final/single fields resize against
spare space. Pointer release is one Undo step; Escape, pointer cancel/lost capture
and blur revert previews. Arrows/Home/End provide accessible keyboard sizing.
Provider refresh is deferred during a gesture. Existing REST/version/nonce and
allocation guards remain the save boundary. Move/duplicate/remove preserve widths
and clean references, with PHP add/delete parity for insertion/deletion.

Submit stays at form end, with button_span 0 (natural) or 3–12 and retained alignment.
Its dark/light-outlined edge stays visible when selected; right alignment uses the
free left edge and center sizing follows the pointer symmetrically. General Settings
retains the span via a hidden numeric control; duplicate button controls were only
discussed for removal and remain until separately authorized. Preview stays disabled;
frontend fields stack on mobile and explicitly sized submit buttons fill mobile width.

The working sidebar is white/380px desktop, 320px intermediate and stacked mobile,
with two-column horizontal palette buttons and revised search/options spacing.
Product-only styles preserve shared Settings and the standalone experiment's shell.
See [grid data/behavior](../developers/grid.md), [JS hooks](../developers/builder-javascript.md#grid-resizing)
and the [dated acceptance report](</Users/Fitoussi/Documents/ChatGPT/WPGEO Development/logical-forms-planning/grid-2026-10-27/REPORT.md>).

Acceptance: 266 integration checks (26 grid + existing 52 Forms, 64 field-instance,
28 General, 42 frontend, 54 submissions), 46 browser checks, 17 grid model, 34 legacy
placement and 23 isolated field-instance checks passed. Runtime PHPCS/syntax/PHP
compatibility, JS syntax and builds passed. Synthetic-fixture screenshots were
reviewed. Physical touch, Safari/Firefox, RTL and multisite remain unaccepted.

Fixtures #179/#187 and temporary sessions are cleaned. Live review changed owner
form #47; its current edits were preserved. Final audit isolates that changed ID,
with no existing rows added/removed, #7/#13 unchanged, and entry/index tables unchanged.
The first before snapshot was superseded during fresh fixture setup, with its
mismatch receipt retained; final-run before/after audits are archived per fixture.
All 397 inventoried Profiles files and shared Settings source match their initial
hashes. No commit, push, release or remote publication is included.


## General submit cleanup and field ID polish — October 27

The owner approved removing duplicate submit controls from General Settings. The
page now edits only title/status, description, visibility and form CSS classes.
Submit text/processing/alignment/CSS/width stay form-owned and editable in the
builder through unchanged APIs. General patches only its four owned settings;
button values are neither visible controls nor hidden resubmissions. Unsupported
page keys are rejected, including button keys. Older open General pages must reload.
The Submit section and Button CSS classes control are removed; existing guards,
held versions, error retention and API validation remain.

The owner also requested field IDs on the canvas, then corrected them to show
only on hover or keyboard focus, matching the field actions. IDs are small muted
12px text beside duplicate/trash; Submit remains unnumbered. Extra ID spacing was
removed; working-builder row bottom margin is reduced from 12px to 6px, with field
padding unchanged. The suggested larger drag grip remains only a design suggestion.

General integration passed 30 checks (including button preservation and forged
page-key rejection), and focused browser checks passed 13 plus 3 hover/focus checks.
Runtime standards/syntax/compatibility and builds passed. Tests touched only the
ledgered General fixture; final data/source preservation is recorded in the
workspace grid report follow-up and artifacts/general-submit-cleanup/.

## Shared form header and contextual Entries — October 28

The owner authorized one minimal header across Build, General Settings and a
form's Entries list/detail, with centered Build / Settings / Entries and the form
name retained. `Admin/FormHeader` plus its template/SCSS own only presentation;
page-owned action callbacks retain existing save/dirty/entry management behavior.
The browser-only drag prototype retains its independent shell.

`Entries/Screen::form_url()` adds validated `context=form` with the selected form
ID. Workspace filters, views, Reset, sorting, paging, detail/neighbor navigation,
column preferences and management redirects retain that state. The contextual view
has no form picker, redundant visible page title or enclosing card. Table styling
is lighter with dividers; bottom bulk/paging remain without repeated footer headings.
Contextual detail retains its current entry identity, answers and management.
Global Entries and its form picker retain their original presentation, including
legacy form_id-only links. Forms row/count and shared-header shortcuts use the new
contextual route. No rights, answer-edit, schema, API or business lifecycle change
is included. Shared Settings/ and Logical Profiles remain unchanged.

See [Entries workspace contract](../developers/entries-admin.md#selected-form-workspace-and-shared-header)
and the [workspace report](</Users/Fitoussi/Documents/ChatGPT/WPGEO Development/logical-forms-planning/form-workspace-2026-10-28/REPORT.md>)
for the verification and preservation record.


## Actions and first Confirmations acceptance — October 28, 2026

The owner approved the reviewed shared Actions framework and first response-only
milestone. The maintained [Actions guide](../developers/actions.md) owns methods,
provider contract, hooks, native page behavior and limits; the
[report](</Users/Fitoussi/Documents/ChatGPT/WPGEO Development/logical-forms-planning/actions-2026-10-28/REPORT.md>)
owns acceptance evidence. Action/ResponseAction/Registry/Configuration/FormActions/
Dispatcher/Responses and core Confirmation share one composition point. The API
facade delegates configuration operations; providers own behavior. No task runner,
email/integration editor, conditional selection or fourth table is implemented.

Form schema 3 adds definition.actions. Schema 2 resolves the generic default
without writes; the next actual guarded form update upgrades it atomically.
Complete replacements must retain actions, including after before-save filters.
The same form version covers builder, General and Actions writes. Database 4 and
entry/index formats remain unchanged. The public form projection excludes Actions.

Confirmations uses General's minimal header/quiet sidebar/flat surface and shared
Controls through the actual provider catalog. Native guarded saves, failed-input/
held-version retention, verified receipt feedback, no-JS operation and JS lifecycle
events are implemented. Core edits one default directly. Custom/missing provider
configuration remains readable and preserved; its own provider/API manages it.

Submission dispatch occurs explicitly only after a new accepted frontend entry,
using the accepted configuration snapshot. Invalid/error/missing responses fall
back to generic success. Accepted retries do not redispatch. Entry API imports
and answer edits do not trigger Actions. Message receipts retain existing binding;
redirects use direct validated 303 destinations without appended answers/secrets.

The builder prompts before resetting a removed-field-dependent confirmation, then
independently asks for existing answer-value erasure if necessary. Both acknowledgements
are required before the single final save; cancellation retains the draft.
The external response example is opt-in, never loaded by core.

Local acceptance covers API/schema migration/guards/extension failures, actual
message/HTML/page/URL submissions and retries, mobile/no-JS and both cleanup prompts.
Fixture cleanup and preservation results are recorded in the report. Logical
Profiles and shared Settings/ remain unchanged. Wider contextual Entries remain
as approved; the canceled Settings-width cap was not applied.


## Early field-deletion warnings — October 28, 2026

The owner corrected warning timing: display affected-entry and dependent-confirmation
warnings on Delete, before removing the field, rather than after unrelated later
edits at Save. Protected read-only builder/deletion-impact now inspects native
field IDs/current draft at the held form version. Cancel/failure keeps fields and
other edits. Clear and Undo removals share the path. Approved confirmation reset
and removal are one undoable draft operation. JS removeField now returns a Promise.

Save carries prior per-field approvals; actual entry/index cleanup remains under
the existing form lock/transaction/version check. Empty fields receive no implicit
answer-erasure approval. Every actual erased answer must be acknowledged, including
answers arriving after inspection; an uncovered value causes rollback/confirmation.
The save-time fallback remains for new impacts/extension changes. No schema/table,
shared Settings or Logical Profiles changes. See
[the report](</Users/Fitoussi/Documents/ChatGPT/WPGEO Development/logical-forms-planning/field-deletion-2026-10-28/REPORT.md>)
and the updated builder/Forms/entry/Actions guides for current timing and contracts.


## Simple Delete and Visual/Code confirmation editor — October 28

The owner's latest correction supersedes the earlier reference-reset and impact-
inspection designs: Delete asks only a short singular data-loss question. No list,
entry count, usage scan or reset offer. Removed the deletion-impact endpoint and
reader. Accept is local/undoable; Save carries explicit approvals and commits
cleanup under existing guards. Obsolete reset commands fail with a reload error.

The confirmation message uses native wp_editor Visual/Code and Add Media, with a
searchable accessible merge-tag popover beside it. New UI saves HTML filtered by
WordPress post rules; legacy text remains readable and is converted only in the
displayed draft until Save. HTML is bounded at 64 KiB; text keeps its 4,000-byte
API limit. Optional Action::normalize_settings and Registry::prepare_settings share
canonicalization before final validation. Missing numeric field tags render empty
without changing saved messages. Multiple confirmations remain deferred.

See [the report](</Users/Fitoussi/Documents/ChatGPT/WPGEO Development/logical-forms-planning/confirmation-editor-2026-10-28/REPORT.md>)
and maintained Actions/Forms/Entries/builder guides. Leave Profiles/shared Settings
unchanged. Historical reports above describe earlier behavior, not current scope.
