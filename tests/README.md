# Logical Forms tests

Run composer lint, composer phpcs, composer phpcompat and npm run build for
syntax, configured runtime standards, compatibility and generated assets.
PHPUnit is configured under phpunit.xml.dist but has no application cases yet.

## Settings integration

```sh
bash tools/wp-local --user=1 eval-file tests/integration/settings.php
```

This harness requires WP-CLI, this local gmwdev site, an existing administrator
and the active plugin. This example uses existing local administrator ID 1; choose
the intended authorized account on another local setup. To skip unrelated plugins,
use --skip-plugins --skip-themes --user=1 with an eval command that first requires
logical-forms.php and then this harness after WordPress has bootstrapped. It
exercises the real framework lifecycle and demo store using a unique test-owned option removed in finally. It restores the
request's current user and removes its temporary namespace-copy fixture. The copied
fixture follows the Settings/UI/Controls namespace and component template paths.
It does not create an account or modify Logical Profiles settings.

## Browser acceptance

```sh
PLAYWRIGHT_MODULE=/absolute/path/to/playwright \
CHROME_EXECUTABLE=/absolute/path/to/Chrome \
node tests/browser/settings.cjs

PLAYWRIGHT_MODULE=/absolute/path/to/playwright \
CHROME_EXECUTABLE=/absolute/path/to/Chrome \
node tests/browser/settings-extra.cjs
```

Supply a private .cache/browser-session.json with a cookies array for an
existing authorized local administrator. Never include it in Git or artifacts.
The owner-authorized run used a dedicated one-hour WordPress session and destroyed
only that session afterward. Regenerate a local session before another run.
tools/wp-local points to this machine's Local PHP/socket, not a portable CI runtime.

The main browser harness saves synthetic values in lforms_settings_demo for
review; run it only on the authorized local site. It tests HTTP saves, stale forms,
validation/nonces, nested tabs, independent preview forms, control values,
no-JavaScript saves and prefix isolation. The extra harness covers keyboard
selection/removal, focus, narrow controls and the native dirty-navigation prompt.
Search checks wait for visible filtered results before pressing Enter.

Results/screenshots go to ignored artifacts/settings-demo/. The maintained
[review report](</Users/Fitoussi/Documents/ChatGPT/WPGEO Development/logical-forms-planning/settings-demo-2026-10-26/REPORT.md>)
records the completed run and its limits.

## Field API integration and browser checks

```sh
bash tools/wp-local --skip-plugins --skip-themes --user=1 eval 'require WP_PLUGIN_DIR . "/logical-forms/logical-forms.php"; require WP_PLUGIN_DIR . "/logical-forms/tests/integration/fields.php";'

PLAYWRIGHT_MODULE=/absolute/path/to/playwright \
CHROME_EXECUTABLE=/absolute/path/to/Chrome \
node tests/browser/fields.cjs
```

The integration harness uses a unique test-owned option removed in finally. It
checks registration, strict native settings, invalid extensions, core lifecycle,
external fields, escaping/accessibility, generated options, stale saves, missing
providers and permissions. The browser harness uses the same private session
file described above, saves synthetic values only in lforms_field_api_demo and
processes test answers without storing entries. It covers generic bindings, HTTP
nonce/shape validation, two instances, stale editors, native no-JS saves, mobile
layout and read-only checks of the existing Settings/Isolation pages.

Field results and screenshots go to ignored artifacts/fields-first-pass/. The
[Field API guide](../docs/developers/fields.md) describes current scope and limits.
The owner spacing sniff under tools/Standards/ supplements WordPress PHPCS; the
same formatting was applied to owned test/tool PHP. Dependencies are excluded.

## Drag prototype

```sh
npm run test:drag

PLAYWRIGHT_MODULE=/absolute/path/to/playwright \
CHROME_EXECUTABLE=/absolute/path/to/Chrome \
node tests/browser/drag-prototype.cjs
```

The model checks run without WordPress. Browser checks use the same private
session-file mechanism described above and mutate only the page's in-memory
layout. They cover click-to-add, real sidebar/existing-field mouse drags,
three/four-column rows, full-row rejection, stable IDs, empty-row cleanup,
Escape/outside/touch cancellation, immediate clicks after dragging, keyboard
shortcuts, Undo/Clear, reload, internal-canvas autoscroll, emulated touch and narrow
layouts. Full-window checks verify adjoining panes, hidden WordPress chrome,
removed Move controls, palette search and Close restoring the admin layout.
The harness also reads the existing Field API and Settings demo screens without
saving their values. Model output goes to artifacts/drag-prototype/state.json; current browser output
and screenshots go to artifacts/builder-polish/.


## Working builder

```sh
bash tools/wp-local --skip-plugins --skip-themes --user=1 eval 'require WP_PLUGIN_DIR . "/logical-forms/logical-forms.php"; require WP_PLUGIN_DIR . "/logical-forms/tests/integration/forms.php";'

PLAYWRIGHT_MODULE=/absolute/path/to/playwright \
CHROME_EXECUTABLE=/absolute/path/to/Chrome \
node tests/browser/form-builder.cjs
```

The forms harness requires the authorized own table to be installed. It creates
unique test-owned forms and deletes only those collected IDs in finally. It covers
schema idempotence, validation/atomicity, PHP/REST capability checks, saved formats,
missing providers, optimistic concurrency, failed SQL and extension hooks. It does
not drop tables or restore the whole database. Test-only SQL mutations target a
collected fixture ID. The integration harness verifies cookie nonces separately
through the browser suite, not in-process REST dispatch.

The browser harness creates a clearly synthetic review form and leaves it saved
for inspection. Record ID/URL are in artifacts/working-builder/fixture.json. Remove
only known superseded test IDs after review; never clear the forms table. It checks
creation, generic options, external Prefix binding, duplicate/trash/Undo, real drag
guides, max-four feedback, save/reload/reopen, associated validation errors, failed
requests, stale editors, HTTP nonces, narrow layout and dirty navigation. WordPress
core's unrelated ViewTransition opt-in-aborted diagnostic is excluded from builder
page-error counts. Current evidence is under artifacts/working-builder/.

The separate browser-only prototype suite still resets on reload and now uses the shared builder
shell/options with persistence disabled. Its 49 checks supplement the working
builder suite. The model's 34 checks include independent duplication and full-row
placement. Physical touch devices, Firefox/Safari, minimum WP/PHP versions and
multisite have not been accepted by these local Chromium tests.


## Field-instance PHP API

```sh
bash tools/wp-local --skip-plugins --skip-themes --user=1 eval 'require WP_PLUGIN_DIR . "/logical-forms/logical-forms.php"; require WP_PLUGIN_DIR . "/logical-forms/tests/integration/field-instances.php";'
```

Requires the existing authorized local forms table and running gmwdev.local database.
The harness creates unique form fixtures and removes only collected IDs in finally.
It exercises all four public methods, provider defaults/custom settings, exact and
form-scoped IDs, row/beside placements, four-column limits, partial settings patches,
layout cleanup, missing providers, capability failures, stale versions and an
actual race between read and conditional write. It also covers failed SQL,
pre-save filters, post-update hooks, associated setting errors and empty JSON maps.
Results and cleanup status go to artifacts/field-instances/integration.json.
There are no new field REST endpoints or frontend/UI changes in this pass.


Offline helper checks can run while WordPress/MySQL is stopped:

```sh
php tests/unit/field-instances.php
```

This standalone process uses the real FieldInstances helper, FieldOptions key
validation and WordPress WP_Error class, with a recording Forms substitute and
minimal translation/identity/error-notification functions. It checks exact lookup,
placements, capacity, settings merges, deletion, write delegation and propagated
failures. It does not replace integration coverage of capability, provider
validation, canonical storage, hooks or SQL/concurrency. It requires the installed
WordPress source at this plugin's normal wp-content/plugins location. Do not load
this standalone fixture into a live WordPress request. Output is unit.json in the
same ignored artifact folder. It is separate from the still-empty PHPUnit suite.


## Frontend renderer and Paragraph

```sh
bash tools/wp-local --skip-plugins --skip-themes --user=1 eval 'require WP_PLUGIN_DIR . "/logical-forms/logical-forms.php"; require WP_PLUGIN_DIR . "/logical-forms/tests/integration/frontend.php";'

PLAYWRIGHT_MODULE=/absolute/path/to/playwright \
CHROME_EXECUTABLE=/absolute/path/to/Chrome \
node tests/browser/frontend.cjs
```

The integration harness creates test-owned form IDs and removes only those in
finally. It covers Paragraph normalization/rendering, native string contracts,
active-only public reads, retained management permissions, complete-render errors,
provider hooks, bounded context, escaping, layout, unique IDs and no accidental
submission processing. It leaves existing forms/options/schema unchanged.

Browser acceptance uses the private temporary session described above and an
artifacts/frontend/fixtures.json specifying active/private form IDs, page/double
page URLs and editor URL. These must be disposable fixtures: the browser harness
edits the private form, adds/duplicates Paragraph and saves/reopens it. It does
not edit the public demo or other existing forms. Prepare fresh private fixture
layout from the matching public form before repeating the suite. Repeated-page
and private-form fixtures are removed after acceptance; the named local demo can
remain for review. Never reset other saved forms or site data for a rerun.

The browser suite checks real shortcode pages and popup Preview, saved vs unsaved
options, nonce/method/capability boundaries, assets, multiple instances, native
input behavior, Enter without POST, mobile layout and no-JavaScript rendering.
A pointer hit-test guards against the current theme's fixed sidebar covering the
standalone preview. The follow-up checks exercise actual Paragraph dragging into
four columns and mobile stacking. Results/screenshots live under artifacts/frontend/.
See the [report](</Users/Fitoussi/Documents/ChatGPT/WPGEO Development/logical-forms-planning/frontend-2026-10-27/REPORT.md>)
for runtime, counts, HTTPS outcome and preservation limits.


## Numeric identities and builder extension API

```sh
bash tools/wp-local --skip-plugins --skip-themes --user=1 eval 'require WP_PLUGIN_DIR . "/logical-forms/logical-forms.php"; require WP_PLUGIN_DIR . "/logical-forms/tests/integration/numeric-builder.php";'

PLAYWRIGHT_MODULE=/absolute/path/to/playwright \
CHROME_EXECUTABLE=/absolute/path/to/Chrome \
node tests/browser/numeric-builder.cjs
```

The integration harness verifies current-schema installation, native IDs,
allocation without saving, deleted-ID behavior, form-bound allocation proofs,
provider-driven draft rendering, version checks and permissions. It removes its
fixtures except one recorded in `artifacts/numeric-builder/fixture.json` for the
browser/concurrent allocator checks. Before the browser suite, reserve eight IDs
on that disposable form in separate processes to establish its concurrency-test
precondition. The dated report records the successful independent allocations.

The browser suite changes only that fixture and checks REST requests, native IDs,
hooks/cancellation, duplicate/move/Undo, snapshot isolation, failed requests,
save/reopen, HTTP nonces and narrow layout. It leaves that fixture for inspection;
remove only its known ID after acceptance. Do not reset existing owner forms.
A fresh integration fixture plus eight allocations is required for a repeat run.

Existing form/field/frontend integration fixtures use numeric IDs and current
schema-3 definitions. The working-builder browser suite awaits pending creation/rendering
before reading state. The pure placement model remains compatible with opaque row
identities; the separate browser-only prototype uses local numeric field IDs.

Current source contracts are [Forms](../docs/developers/forms.md) and
[builder JavaScript](../docs/developers/builder-javascript.md). Local acceptance
results, preservation evidence and screenshots are in the
[numeric builder report](</Users/Fitoussi/Documents/ChatGPT/WPGEO Development/logical-forms-planning/numeric-builder-2026-10-27/REPORT.md>).

## Entry storage and saved-field deletion

```sh
bash tools/wp-local --skip-plugins --skip-themes --user=1 eval 'require WP_PLUGIN_DIR . "/logical-forms/logical-forms.php"; require WP_PLUGIN_DIR . "/logical-forms/tests/integration/entries.php";'
```

Requires the current installed storage version (now four). This harness removes only its collected
fixture form/entry/index rows in finally. It exercises native data/required/provider
validation, retries, querying, case/accent/space semantics, literal LIKE input,
metadata/trash/restore/erasure, saved-field confirmation, batched cleanup, zero-index
providers, rollback injection, ambient transaction refusal, form races and API
permissions. It compares all preexisting saved forms before/after the run.

For independent processes and browser acceptance, first run
`tests/integration/entries-fixtures.php` through the same authorized local WP-CLI
loader with `LFORMS_QA_MODE=setup`. It records its disposable IDs under the ignored
`.cache/entries-fixtures.json` and refuses to overwrite an existing fixture set.
Run `node tests/concurrency/entries.cjs` with local socket access. Eight identical
writers must return one ID; competing payloads under one key have one winner;
an entry racing confirmed field cleanup must conflict.

The browser suite is `tests/browser/entries.cjs`, using PLAYWRIGHT_MODULE and
CHROME_EXECUTABLE as above. It requires a private task-owned
`.cache/entries-browser-session.json` for the existing authorized administrator.
It reads fixture rows through child WP-CLI processes, so that process also needs
local socket access. It tests actual Cancel/Confirm dialogs, affected-field/count
messages, unsaved removal/Undo, nonce rejection, clean reopen, unaffected entries,
no-value removals, stale editors and narrow layout. It changes only the browser
fixture. No entry management screen is introduced by these tests.

Afterward run the fixture loader with `LFORMS_QA_MODE=cleanup` to remove only its
recorded forms and related rows; destroy only the test-owned WordPress session
and remove its private cookie file. Fixtures left by a failed run must be cleaned
through their ledger before setup is repeated. Results/screenshots live in
`artifacts/entries/`. Minimum-version/MariaDB/multisite and production-scale deletion
are not covered by these local MySQL/Chromium checks.

## Answer editing through the entry API

```sh
bash tools/wp-local --skip-plugins --skip-themes --user=1 eval 'require WP_PLUGIN_DIR . "/logical-forms/logical-forms.php"; require WP_PLUGIN_DIR . "/logical-forms/tests/integration/entry-answers.php";'
```

The harness uses disposable local form/entry/index rows, collects their IDs, cleans
up in finally, and compares preexisting forms. It checks current field/provider
validation, explicit empty versus absent answers, normalized no-ops, partial merges,
untouched row IDs, metadata mixed with answers, preserved creation/request metadata,
current required/prefix rules, missing providers, component/ordinal replacement,
zero projections, projection-only refreshes, whole-entry limits, permissions,
post-commit hooks, rollback failures and both held versions before/after processing.

For real process races, run tests/integration/entry-answer-fixtures.php through
that same loader with `LFORMS_ANSWER_QA_MODE=setup`, then run
`node tests/concurrency/entry-answers.cjs` with local database-socket access.
The worker harness uses the ignored `.cache/entry-answer-fixtures.json` ledger
and task-owned signal files, with bounded waits. It verifies two editors against
one entry version, edits racing a changed form, field cleanup or permanent entry
erasure, and field cleanup following an already locked edit. Setup refuses to
replace a live fixture ledger. After testing, run the fixture loader with
`LFORMS_ANSWER_QA_MODE=cleanup`; never delete unrelated forms/entries or reset IDs.

Results live in `artifacts/entry-answers/`. This API-only change adds no browser UI,
REST entry endpoint or frontend submit handler; its acceptance uses the actual PHP
API, MySQL persistence and independent WordPress processes.


## Native frontend submissions

Run `tests/integration/submissions.php` through the authorized local WP-CLI loader
used above. It owns and removes disposable forms/entries, testing guest/logged-in
verification, expiry, Field API parity, input/business/spam/confirmation hooks,
retries, version races, rollback and protected API separation.

Run `tests/integration/submission-fixtures.php` through that loader with
`LFORMS_SUBMISSION_QA_MODE=setup`, then `node tests/browser/submissions.cjs` with
PLAYWRIGHT_MODULE/CHROME_EXECUTABLE as above and local database socket access.
The private `.cache/submission-fixtures.json` ledger owns two forms and one shortcode
page. The browser suite covers native invalid/valid POSTs, receipt refresh/replay,
CRLF-identical retries, changed payload conflicts, foreign browser credentials,
escaping, honeypot, truncation and no-JavaScript/mobile behavior. It needs no admin
session and changes no existing form/page. Run it once per fresh fixture set.

`node tests/concurrency/submissions.cjs` spawns independent WordPress processes to
verify one insert/acceptance across eight simultaneous matching attempts and changed
payload rejection. Results/screenshots are under artifacts/submissions/.
Finally use `LFORMS_SUBMISSION_QA_MODE=cleanup` with the fixture loader; this removes
only its recorded forms/page/entries and receipts targeting those forms. Do not
reset site data or delete unrelated receipts. Failed runs retain their ledger for
this explicit cleanup before setup is repeated.


## Current-schema installation and development cleanup

Run `tests/integration/installation.php` through the authorized local WP-CLI loader.
It uses disposable prefixed tables and a test-only version option, removed in
finally. It checks fresh/current installation, complete schema defaults, repeated
installation without row changes, permissions, ambient transactions, advisory-lock
contention, unsupported markers, missing installed tables, foreign columns and
non-InnoDB refusal. It never renames real tables or converts old documents.
Results are under artifacts/development-cleanup/. The former table-namespace
migration harness was retired with the runtime converter.

Form/settings/Actions suites now assert rejection and preservation of unsupported
or incomplete stored documents. New row shorthand still supplies equal-width input
convenience, then saves explicit maps. The current guides own behavior; old dated
acceptance reports describe historical development and are not rerunnable contracts.

## Entries administration

`tests/integration/entries-admin-fixtures.php` creates a private ignored ledger
with disposable forms, entries and administrator/subscriber sessions. It refuses
to overwrite an existing ledger. Invoke through tools/wp-local as above with
`LFORMS_ENTRIES_QA_MODE=setup`, then `cookies` to generate both HTTP/HTTPS test
authentication cookies. Credentials are written only to the mode-0600 local ledger;
do not print/share it. No owner account credentials are changed.

Run `tests/integration/entries-admin.php` through the same local loader. Its extra
entry fixtures are removed in finally. It covers filter parsing, permissions,
nonces, held versions, mixed bulk results, deletion confirmation, columns, passive
HTML and real list/detail extension callbacks. Run
`node tests/browser/entries-admin.cjs` with PLAYWRIGHT_MODULE and CHROME_EXECUTABLE
as above. Browser tests cover UI/filtering/paging, scoped ownership, management,
verified JS outcomes/cancellation, no free editing controls, mobile and no-JS.

Run the fixture PHP with `LFORMS_ENTRIES_QA_MODE=cleanup` afterward, even after
a failed test. It removes only collected forms/entries/users, verifies all
preexisting rows against its baseline and then deletes the session ledger.
Results and screenshots are ignored under artifacts/entries-admin/. Reruns of the
destructive browser suite require a fresh setup; do not reset owner forms.


## Forms page and navigation visibility

Use the disposable entries-admin fixture helper above (setup, then cookies).
Run `tests/integration/forms-page.php` through the local WP-CLI loader; it adds
and cleans only collected API fixtures and sets the shared QA Contact form active
for browser testing. It covers status query defaults/filters, guards/conflicts,
copy/trash/restore and entry preservation, plus root/page navigation visibility,
heading callback validation and action filtering.

Run `node tests/browser/forms-page.cjs` with the same Playwright/Chrome environment.
It checks the compact layout, counts/views, sidebar retention, disabled future
Settings slot, row actions, explicit creation, builder header isolation and mobile/
no-JS management. Created/duplicated form IDs are appended to the private fixture
ledger immediately, so cleanup can remove them even after a later assertion fails.
The destructive suite requires fresh fixtures per run. Finish with the helper's
cleanup mode; evidence is under artifacts/forms-page/.

## General form settings

Run tests/integration/form-settings.php through the local WP-CLI loader used above.
It creates its own form, entry and shortcode page, writes the ignored
.cache/form-settings-fixture.json ledger and records checks under artifacts/form-settings/.
Do not rerun setup over an existing ledger. Use that disposable form for browser
save/reopen, field error, stale-editor, Preview, frontend and mobile checks.
Invoke the same script with LFORMS_GENERAL_QA_MODE=cleanup afterward; it removes
only recorded fixture data. Do not save owner forms while running acceptance.

The maintained guide is docs/developers/form-settings.md. Run existing forms,
frontend and submissions integration regressions for shared-path coverage, plus
runtime PHPCS, syntax/compatibility checks and npm run build. The Forms-page browser assertion now expects a working per-form Settings link.


## Builder submit component

Run `tests/integration/submit-button.php` through tools/wp-local with the same
isolated plugin loader above. It records a disposable empty form and temporary
administrator session in `.cache/submit-button-fixture.json` (mode 0600), refusing
to overwrite an existing ledger. It covers alignment enum/defaults, atomic validation,
held versions, escaped public output, saved Preview and absence of field allocation.

Run `tests/browser/submit-button.cjs` with PLAYWRIGHT_MODULE and CHROME_EXECUTABLE.
Use a fresh fixture for each run. It checks conditional visibility, keyboard/sidebar
selection, live text/layout, Undo, component hooks/cancellation, no field requests,
save/reopen, General Settings parity, stale editors, inline errors, retry, field
selection recovery, saved Preview and narrow layout. It changes only its fixture;
it exports no owner screenshots. Evidence goes under artifacts/submit-button/.

Finally run the integration script with `LFORMS_BUTTON_QA_MODE=cleanup`. Ownership
checks guard the exact fixture deletion; it destroys only its own temporary session
and compares all preexisting form/entry/index rows byte-for-byte. Do not reset site
state to resolve a preservation mismatch. Existing Forms, General Settings, frontend
and submissions integration suites supply shared-path regression coverage.


## Twelve-column grid

Run `node tests/js/grid.cjs` for pure geometry/placement checks alongside test:drag.
The separate prototype model is unchanged. Run `tests/integration/grid.php` through
the standard local WP-CLI loader. It creates a disposable form/session and private
`.cache/grid-fixture.json`, refusing to overwrite an existing ledger. It checks
canonical stored maps, equal-width input defaults, explicit maps, malformed widths, submit spans, native
settings preservation, held versions and PHP field add/delete parity.

Then run `tests/browser/grid.cjs` with the standard PLAYWRIGHT_MODULE and
CHROME_EXECUTABLE. It changes only that fixture and covers actual edge drags, clamp
behavior, keyboard, Undo, Escape, hooks/veto, partial rows, submit sizing/reset,
save/reopen, General Settings, stale editors, retries, duplicate/move/delete, Preview
and mobile stacking. Use fresh fixtures for full reruns. Evidence is under
artifacts/grid/. General Settings fixtures submit only page-owned controls, matching native browser
POSTs; builder-owned button settings are preserved by the partial API patch.

Finally invoke the PHP grid script with `LFORMS_GRID_QA_MODE=cleanup`. It checks
fixture ownership, removes only that form's rows and temporary session, and compares
all preexisting form/entry/index rows byte-for-byte. A mismatch preserves current
site state for investigation; never restore other people's changes. Use Forms,
field-instance, General Settings, frontend and submission regressions for changed
shared paths, plus syntax/standards/compatibility and asset-build checks.

## Shared form workspace header and contextual Entries

Use `tests/integration/entries-admin-fixtures.php` with setup and cookies modes
as described above. `tests/browser/form-workspace.cjs` uses its disposable forms
and test-user sessions. It verifies shared centered navigation, contextual versus
global routing, retained filters/paging/detail/management, real Settings/builder
saves, neutral header colors, responsive widths through 390px and no-JS management.
It writes only fixture forms/entries, and screenshots only their contextual pages.
Run with PLAYWRIGHT_MODULE and CHROME_EXECUTABLE as above; evidence is under
`artifacts/form-workspace/`. Then run the fixture helper's cleanup mode. The existing
destructive Entries browser suite requires fresh fixtures if rerun; this workspace
suite can run afterward against the surviving fixture rows.


## Shared Actions and first Confirmations milestone

Use a fresh disposable fixture for the full sequence. The integration tests mutate
unsupported-format state and the browser cleanup test deletes a field; do not rerun
setup over an existing ledger or reuse a changed fixture for storage-format assertions.
Run each script through the local loader (the wrapper currently pins this site's
PHP/socket; verify its paths if Local changes):

```sh
bash tools/wp-local --skip-plugins --skip-themes --user=1 eval \
  'require WP_PLUGIN_DIR . "/logical-forms/logical-forms.php"; require WP_PLUGIN_DIR . "/logical-forms/tests/integration/action-fixtures.php";'
```

Then run `tests/integration/actions.php`, followed by
`tests/integration/action-providers.php` through that same loader. The first covers
shared CRUD constraints, native settings, unsupported-document rejection/current schema-three
saves, private projection, data-deletion guards, hooks/fallbacks and actual
accepted/invalid/spam/retry submissions. The second covers opt-in external
ResponseAction registration/validation/dispatch, unavailable-provider retention,
malformed/future storage and atomic field-answer/index cleanup. Extra fixture
forms are appended to the ledger as they are created.

Run `node tests/browser/actions.cjs` with PLAYWRIGHT_MODULE and CHROME_EXECUTABLE
set as for the other browser suites. It uses the recorded temporary session,
creates separate guest contexts, and checks native configuration saves/conflicts,
native Visual/Code content, cursor-aware merge-tag insertion, rich message
normalization, stale input retention, immediate simple deletion warnings,
published-page and external redirect headers, same-page destinations, retries,
mobile and no-JS behavior.
The external redirect assertion stops at the Location header and sends no outbound
request to the destination. This browser suite removes field 1 and is destructive
to its own fixture. The older `action-cleanup.cjs` checks the simple warning and
unchanged Actions collection; run it separately on fresh fixtures, rather than
after the editor browser suite.

The ignored `.cache/action-fixtures.json` (0600) records exact forms/pages and a
separate temporary administrator session. It contains credentials; never commit,
print or publish it. Evidence/screenshots are under `artifacts/actions/` and use
synthetic fixture data. Only the intended target page and form are mutated.

Always finish by running the fixture helper with cleanup mode, including after a
failed assertion:

```sh
bash tools/wp-local --skip-plugins --skip-themes --user=1 eval \
  'require WP_PLUGIN_DIR . "/logical-forms/logical-forms.php"; putenv("LFORMS_ACTION_QA_MODE=cleanup"); require WP_PLUGIN_DIR . "/logical-forms/tests/integration/action-fixtures.php";'
```

It deletes only ledgered forms/entries/index rows/pages, destroys only its own
session, compares all preexisting rows across the three owned tables and removes
the private ledger. A mismatch preserves live owner edits for review; never restore
a snapshot or reset counters to make a test pass. Run General/grid harnesses and
their own cleanup sequentially, with no overlapping DB mutations during preservation
comparisons. Existing Forms, field, entry, answer, frontend, submission and numeric
builder suites cover shared paths; pure drag/grid/field-model checks and targeted
PHPCS/PHPCompatibilityWP/syntax/asset build complete this milestone's local checks.
See [the implemented contract](../docs/developers/actions.md).


## Warning before field removal

Use the Actions fixture helper with `LFORMS_ACTION_QA_SCOPE=field-deletion`. This
selects `.cache/deletion-fixtures.json` and `artifacts/field-deletion/`, preserving
the Actions milestone's own fixture/evidence paths. Setup remains the default mode.
Run `tests/integration/field-deletion-impact.php` through the same local WP-CLI
loader, then `node tests/browser/field-deletion.cjs` with the normal Playwright/Chrome
environment. Use fresh fixtures for every full destructive run.

The integration entry point delegates to the current confirmation-editor harness:
safe rich HTML, byte bounds, legacy text, removed inspection route, explicit
answer-erasure approval, unchanged Actions, missing numeric field tags and obsolete
reset-command rejection. The builder suite checks simple warning/cancel behavior,
retained unrelated edits, delayed Save cleanup, Undo/Clear, asynchronous facade
removal, veto hooks and stale Save. Delete performs no entry-count or usage request.

Finish with the same helper using both `LFORMS_ACTION_QA_SCOPE=field-deletion` and
`LFORMS_ACTION_QA_MODE=cleanup`. It removes only its recorded fixtures/session and
compares owner rows. Do not restore concurrent owner edits on a mismatch. The
exceptional unapproved-data Save fallback remains protected.


## Confirmation editor and merge tags

Use `LFORMS_ACTION_QA_SCOPE=confirmation-editor` when loading the Actions fixture
helper. This selects the private `.cache/editor-fixtures.json` ledger and
`artifacts/confirmation-editor/`. Then run `tests/integration/confirmation-editor.php`
through the same WP-CLI loader, followed by `node tests/browser/confirmation-editor.cjs`
with the standard Playwright/Chrome environment. The integration harness prepares
legacy text for the browser's initial rendering assertion, so always use fresh
fixtures for a full run. The browser covers native Visual/Code save/reopen, clean
initial state, safe HTML, searchable keyboard/pointer merge-tag insertion at each
editor cursor, errors, no-JS editing and narrow screens. It also tests immediate
local field deletion, absence of inspection requests, preservation of confirmation
settings, missing-field rendering, Page and static URL redirects (including a
same-page target), unsafe URLs and accepted retries.

Clean up with the fixture helper using both
`LFORMS_ACTION_QA_SCOPE=confirmation-editor` and `LFORMS_ACTION_QA_MODE=cleanup`.
No real visitor submissions or owner form settings are changed by these tests.


## Lighter Forms and Entries presentation

Use the existing Entries admin fixture helper and its setup/cookies modes above.
Run `tests/browser/lighter-admin.cjs` with the standard Playwright/Chrome variables.
It checks the scoped neutral palette, warm header, stronger titles, keyboard row
actions/focus, native More filters (including active/default/no-JS cases), native
Entries markup and detail panels, desktop/mobile widths through 320px, and the
absence of management assets/classes from Build, General and Confirmations.
It writes screenshots and a result to artifacts/lighter-admin/.

The existing Forms and Entries browser management suites remain the behavior
regressions. Use fresh fixtures between their destructive full runs; follow each
suite's existing setup, ownership ledger and cleanup instructions. The lighter
presentation suite can run after Forms against the remaining synthetic rows.
Do not run fixture mutations or preservation comparisons concurrently. Finally
clean up the Entries admin fixture ledger, preserving any concurrent owner edits.

## Notifications and background tasks

Use only the authorized local development site. Before fixtures, copy the opt-in
`tests/fixtures/notification-mail-capture.php` to a **temporary** MU plugin file,
for example `wp-content/mu-plugins/logical-forms-notification-qa.php`. It captures
only mail bearing `X-Logical-Forms-Run` whose run belongs to the recorded fixture,
records IDs (no addresses/content), and defers immediate requests for those IDs.
While the ledger exists it temporarily disables automatic WP-Cron; explicit runner
tests still work and owner mail is not intercepted. Keep this capture active until
every test-owned pending run is removed.
Never activate a production mail queue merely to run these tests.

```sh
bash tools/wp-local --skip-plugins --skip-themes --user=1 eval \
  'require WP_PLUGIN_DIR . "/logical-forms/logical-forms.php"; require LFORMS_PATH . "tests/integration/notification-fixtures.php"; require LFORMS_PATH . "tests/integration/notifications.php"; require LFORMS_PATH . "tests/integration/notification-providers.php";'
```

`notification-fixtures.php` records owner rows, form/page IDs and a dedicated admin
session in private `.cache/notification-fixtures.json`. It refuses to replace a live
ledger. The two integration suites cover typed recipients/content, configuration
versions, atomic entry/intents, retries/resends, failure/unknown outcomes, filters,
external providers, lifecycle erasure, retention and native command guards.
Finish each fixture cycle, even after failure:

```sh
LFORMS_NOTIFICATION_QA_MODE=cleanup bash tools/wp-local --skip-plugins --skip-themes --user=1 eval \
  'require WP_PLUGIN_DIR . "/logical-forms/logical-forms.php"; require LFORMS_PATH . "tests/integration/notification-fixtures.php";'
```

Run `tests/browser/notifications.cjs` against a **fresh** fixture after integration
cleanup/setup; the integration suite deliberately removes an answer field. Supply
`PLAYWRIGHT_MODULE` and `CHROME_EXECUTABLE` as above. Browser acceptance exercises
Visual/Code/merge tags, list/add/duplicate/delete/disable, stale/native/no-JS saves,
queued/processed/canceled statuses, deduplicated POST, verified JS events and mobile.
Clean that fixture before another suite mutates storage: preservation snapshots
must not overlap unrelated fixture changes. Existing Actions fixture cleanup now
also removes owned action runs.

For actual concurrent workers, use `notification-race.php` with environment mode
`LFORMS_NOTIFICATION_RACE=prepare`, then launch **two independent WP-CLI processes**
with mode `worker` against that same recorded run, then mode `check`. Require the
plugin before the test file in each process. Run prepare/check as administrator;
worker execution itself uses the internal trusted runner, not a public command.
Check verifies one handoff/attempt, unique real cron registrations and deactivation
cleanup. The capture boundary remains active. The check temporarily permits only
its synchronous cron-registration assertions and immediately clears those hooks.

Evidence lives under ignored `artifacts/notifications/`. The installed-schema
regression now expects four current tables. After all fixtures and sessions are
removed and the owner comparison passes, remove the temporary MU capture file and
call internal `Actions\Runner::schedule()` to restore the ordinary minute fallback.
Do not leave mail stubs or fixture payloads installed. There is no permanent
backward-compatibility conversion in this milestone.


## Confirmation query parameters and permissive message content

`query-parameter-fixtures.php` creates one owned form, two pages and a dedicated
admin session. Its Email action is disabled **before form creation**. This suite
needs no global mail capture and must not drain or change the owner's notification
queue. Run each command with `--skip-plugins --skip-themes --user=1`, requiring
`logical-forms.php` first, as in the earlier examples:

```sh
bash tools/wp-local --skip-plugins --skip-themes --user=1 eval 'require WP_PLUGIN_DIR . "/logical-forms/logical-forms.php"; require LFORMS_PATH . "tests/integration/query-parameter-fixtures.php";'
bash tools/wp-local --skip-plugins --skip-themes --user=1 eval 'require WP_PLUGIN_DIR . "/logical-forms/logical-forms.php"; require LFORMS_PATH . "tests/integration/query-parameters.php";'
```

Then run `tests/browser/query-parameters.cjs` with `PLAYWRIGHT_MODULE` and
`CHROME_EXECUTABLE` as above. Coverage includes native/API page/URL query saving,
encoding, duplicate names/fragments, actual anonymous 303 responses, validation
errors/retries, version/nonce/capability guards, independent message/query pickers,
no-JS/mobile, and notification/confirmation saves containing literal unknown tags
and the existing email all_fields tag. Email preparation is inspected without
executing the mail provider. Final artifacts live under `artifacts/query-parameters`.

Cleanup only the recorded fixture/session:

```sh
LFORMS_QUERY_QA_MODE=cleanup bash tools/wp-local --skip-plugins --skip-themes --user=1 eval 'require WP_PLUGIN_DIR . "/logical-forms/logical-forms.php"; require LFORMS_PATH . "tests/integration/query-parameter-fixtures.php";'
```

For older Actions/confirmation-editor regression fixtures, explicitly disable their
Email action #2 through `API::update_form_action()` immediately after setup and
before any accepted submission; those suites predate Notifications. Never leave an
enabled test email to be picked up by the normal background runner. Do not overlap
fixture creation/cleanup when comparing owner-data preservation snapshots.


## Immediate worker and synchronous email

The owner authorized the site-local worker request plus cron recovery and a
site-wide synchronous option. `tests/integration/immediate-worker-fixtures.php`
sets up a disposable form/page and admin session, and installs
`tests/fixtures/immediate-worker-mu.php` under a temporary MU filename. That capture
returns success/failure only for its recorded form's mail; other mail is untouched.
It explicitly sets `DISABLE_WP_CRON=true` during acceptance and expires its test
activation after two hours as a guard. Do not overlap fixture preservation cycles.

```sh
LFORMS_WORKER_QA_MODE=setup LFORMS_WORKER_QA=1 bash tools/wp-local --skip-plugins --skip-themes --user=1 eval 'require WP_PLUGIN_DIR . "/logical-forms/logical-forms.php"; require LFORMS_PATH . "tests/integration/immediate-worker-fixtures.php";'
LFORMS_WORKER_QA=1 bash tools/wp-local --skip-plugins --skip-themes --user=1 eval 'require WP_PLUGIN_DIR . "/logical-forms/logical-forms.php"; require LFORMS_PATH . "tests/integration/immediate-worker.php";'
```

Then run `tests/browser/immediate-worker.cjs` with the Playwright/Chrome environment
used above. It sends a real frontend POST **without following its redirect** and
polls stored state only through WP-CLI, so no later browser activity can trigger
cron. It verifies a real REST loopback handoff outside admin/AJAX context with cron
disabled, chained batches over
ten jobs, invalid/expired/wrong-site/replayed credentials, concurrent processing,
loopback failure plus externally invoked cron recovery, native/stale/no-JS/mobile
sending settings and synchronous frontend success/failure. No SMTP/network email
is sent: only the internal worker HTTP request runs normally. REST acceptance also
covers JSON-only bodies, malformed input, URL-parameter rejection, read-only repeated
permission checks, handler-time revalidation, native OPTIONS discovery, plain
permalinks, absence of the old admin-ajax handler, global REST restrictions and
administrator sessions that cannot bypass ticket authorization. The worker URL is
generated by the server and written to the private fixture ledger.

The raw private dispatch log contains ephemeral credentials for replay tests; never
publish it. Export only redacted traces (drop `ticket`) to ignored local artifacts.
All production worker diagnostics expose fixed codes, with no credentials/payloads.

```sh
LFORMS_WORKER_QA_MODE=cleanup LFORMS_WORKER_QA=1 bash tools/wp-local --skip-plugins --skip-themes --user=1 eval 'require WP_PLUGIN_DIR . "/logical-forms/logical-forms.php"; require LFORMS_PATH . "tests/integration/immediate-worker-fixtures.php";'
```

Cleanup removes only recorded data/pages/session/tickets/MU capture and restores
the original sending preference if its value still equals the last test write.
A concurrent owner setting is retained. The capture recognizes the dedicated
native auth-cookie token as well as WP-CLI test context when tracking setting writes.
Inspect `artifacts/immediate-worker/setting-cleanup.json` and confirm automatic cron
is restored. Never leave the capture, test preference or fixtures active.


## Central REST bootstrap

Use the immediate-worker fixtures/capture above for this composition regression.
Run tests/integration/rest-bootstrap.php before immediate-worker.php; it validates
single-bootstrap composition and the existing five route paths, separate permission
boundaries, form create/read/update and draft field creation/rendering. It records
its extra created form in the same private fixture ledger for normal cleanup.
Run tests/browser/rest-bootstrap.cjs with the same Playwright/Chrome environment
before fixture cleanup. That browser check uses the recorded form only for real
cookie-nonce authorization, Add field, Save/reload and stale-version rejection.
The worker browser suite still proves actual cron-disabled REST delivery, races,
replay rejection, plain routing, global access policy, cron and synchronous mode.

Evidence is in artifacts/rest-bootstrap/ and artifacts/immediate-worker/. Keep
preservation cycles sequential, capture only fixture-owned mail, and run the normal
immediate-worker fixture cleanup afterward. No owner form is edited by these tests.


## Revised PHP formatter

The [formatting guide](../docs/internal/formatting.md) owns commands and scope.
composer phpcbf now applies the shared style to runtime PHP and owned CLI tests/tools;
composer phpcs checks full WordPress runtime rules plus the CLI formatting job.
composer format-tests runs tests/unit/formatting.php against the real formatter.
The CLI job is formatting-only so existing synthetic test queries/diagnostics and
comparison assertions keep their meaning; the runtime ruleset is not weakened.

The suite checks the owner's inline short conditions and compact in_array/array_diff
calls, grouped declarations, named-array diagnostics, callback scope, parser grouping,
observable output and repeated-pass stability. Extraction diagnostics require review
rather than unsafe automatic movement of expressions. The dated adoption report
links the private extraction manifest and whole-plugin syntax-tree comparison.
