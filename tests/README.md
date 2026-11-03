# Logical Forms tests

## Global Messages

On gmwdev.local, run the following sequentially:

```bash
bash tools/wp-local --user=1 eval-file tests/integration/global-messages.php
bash tools/wp-local --user=1 eval-file tests/integration/global-messages-edges.php
bash tools/wp-local --user=1 eval-file tests/integration/message-groups.php
node tests/browser/message-groups.cjs
node tests/browser/global-messages.cjs
LF_MESSAGES_QA=cleanup bash tools/wp-local --user=1 eval-file tests/integration/global-messages.php
```

The private .cache/global-messages fixture records the original Messages option,
owned form/page/session and row/option fingerprints. Do not print its cookies.
The tests install temporary site messages; cleanup verifies the exact test map
before restoring its original snapshot, and removes only tracked records. Any
concurrent settings change stops restoration. PHP checks cover message precedence,
specific formats/bounds, import/export and extension errors. Browser checks cover
JS/native/no-JS feedback, native Settings Save/nonce failures and desktop/mobile
working-panel presentation. No mail is sent.

## Entry CSV

Run on gmwdev.local only, after fingerprinting owner records/settings and Profiles.
The suite records disposable form IDs and its isolated session in the private
`.cache/entry-csv/fixture.json`; never overwrite or print that ledger.

```bash
bash tools/wp-local --user=1 eval-file tests/integration/entry-csv.php
bash tools/wp-local --user=1 eval-file tests/integration/entry-csv-edges.php
node tests/browser/entry-csv.cjs
node tests/browser/tools-surface.cjs
LF_CSV_QA=cleanup bash tools/wp-local --user=1 eval-file tests/integration/entry-csv.php
```

PHP checks cover native field formatting, canonical/structured values, formula
neutralization, filters, permissions, errors, multi-batch traversal during concurrent
insertion/deletion, a stream over five MiB, DST dates and status/test separation.
Browser checks cover native controls, real no-JS download, carried Entries filters,
CSV/JSON attachment headers, nonce/access rejection and desktop/mobile layout.
The Tools surface checks cover all three Export children and Import on desktop
and mobile, the white panel/pale canvas, native sidebar navigation without JS and
unchanged plugin Settings styling.
No owner records/settings or real mail are changed. Cleanup verifies fixture titles
before removing only tracked forms/entries/indexes/session. Finish by comparing
owner fingerprints. Credential-free check lists/screenshots remain in `.cache`.

## Configuration transfer

The focused suite uses tracked disposable forms/pages and a private session in
`.cache/transfer/fixture.json`. Do not overwrite an existing ledger. Run in order:

```bash
bash tools/wp-local --skip-plugins --skip-themes --user=1 eval 'require WP_PLUGIN_DIR . "/logical-forms/logical-forms.php"; require LFORMS_PATH . "tests/integration/configuration-transfer.php";'
bash tools/wp-local --skip-plugins --skip-themes --user=1 eval 'require WP_PLUGIN_DIR . "/logical-forms/logical-forms.php"; require LFORMS_PATH . "tests/integration/configuration-transfer-edges.php";'
node tests/browser/configuration-transfer.cjs
bash tools/wp-local --skip-plugins --skip-themes --user=1 eval 'require WP_PLUGIN_DIR . "/logical-forms/logical-forms.php"; require LFORMS_PATH . "tests/integration/configuration-transfer-final.php";'
LF_TRANSFER_QA=cleanup bash tools/wp-local --skip-plugins --skip-themes --user=1 eval 'require WP_PLUGIN_DIR . "/logical-forms/logical-forms.php"; require LFORMS_PATH . "tests/integration/configuration-transfer.php";'
```

PHP tests cover definition/resource/settings round trips, absent providers,
malformed/oversized input, capability checks, current validation/filters, independent
partial outcomes, destination versions, complete credentials and blank replacement.
Temporary settings are restored only if they still match this test's last write;
concurrent edits stop restoration. The final script tests a rejected CAPTCHA write
after a successful Email write. No remote verification or mail is sent.

The isolated browser tests native uploads/downloads, form review/results and direct
settings import without JS, download headers, wrong nonces and mobile layout. It
submits imported copies once with JS and once without JS in AJAX/reload/JS modes.
Notifications on submission fixtures stay disabled. Run this browser script once
before the final count checks. Cleanup removes only ledger-owned records/session
and the temporary settings download (which contains real saved keys). Evidence
check lists and screenshots remain private under `.cache/transfer/`.

Relevant existing regressions: Section/Group, Repeater and isolated
`tests/unit/captcha-production.php` (run with PHP directly, not inside WP-CLI).

## Dropdown and Multi-select clear selection

Run `node tests/js/choice-clear.cjs` for local builder-preview transitions.
Run `bash tools/wp-local --skip-plugins --skip-themes --user=1 eval 'require
WP_PLUGIN_DIR . "/logical-forms/logical-forms.php"; require LFORMS_PATH .
"tests/integration/choice-clear.php";'` for the default-off setting, native and
enhanced output, Required suppression and unchanged scalar/list value contracts.
These checks do not write forms or entries. The existing Radio/Rating fixture
suite covers the other users of the shared frontend clear handler.

## Conditional Actions and multiple confirmations

On gmwdev.local, capture owner data/options and Profiles file hashes first. Run
`bash tools/wp-local --skip-plugins --skip-themes --user=1 eval 'require
WP_PLUGIN_DIR . "/logical-forms/logical-forms.php"; require LFORMS_PATH .
"tests/integration/conditional-actions.php";'` for 37 PHP checks and disposable
fixtures. Then run the same command requiring `conditional-actions-edges.php`
(13 checks), and `node tests/browser/conditional-actions.cjs` (29 checks).
Run sequentially; the browser changes only its tracked fixture's navigation mode.
The private ledger contains a temporary session and must never be printed.

The fixture installs a mail guard for subjects beginning `LF Conditional QA ` only.
No real customer mail or existing action jobs are changed. Finish by rerunning the
first command with `LF_CONDITIONAL_MODE=cleanup`, then compare owner data/options
and Profiles hashes. Cleanup removes only tracked records, page, exact session and
the owned mail guard. Screenshots and credential-free results are in
`artifacts/conditional-actions/`. See [Actions](../docs/developers/actions.md).

## Turnstile CAPTCHA

On gmwdev.local only, capture owner-record/file fingerprints before starting.
Use `LFORMS_CAPTCHA_QA=setup bash tools/wp-local --skip-plugins --skip-themes --user=1
eval 'require WP_PLUGIN_DIR . "/logical-forms/logical-forms.php"; require LFORMS_PATH .
"tests/integration/captcha-fixtures.php";'` to create owned forms/pages and install
official development-only dummy credentials temporarily. A private fixture ledger
records the prior CAPTCHA option and exact temporary admin session.

Run sequentially: the same command requiring `tests/integration/captcha.php`
(41 PHP checks), `php tests/unit/captcha-production.php` (2 isolated production
guards), then `node tests/browser/captcha.cjs` (30 browser checks). **Do not run PHP
and browser fixtures concurrently:** PHP exercises provider settings temporarily.
Browser tests use real official dummy widgets, all three submission modes,
expiry/retry, lost-response receipt recovery, no-JS/blocked-script rejection,
asset isolation, protected setup testing and builder guards. The explicit
rejection response and lost-response transport are simulated in the browser;
real PHP provider rejection/context failures are covered separately.

Finish with the fixture command in `cleanup` mode and compare the original
forms/entries/index/runs, CAPTCHA option and Logical Profiles file hashes.
This deletes only ledger-owned fixtures and restores the previous option; it does
not install keys or CAPTCHA fields in owner forms. Screenshots are under
`artifacts/captcha/`. See [the CAPTCHA contract](../docs/developers/captcha.md).

## Builder-only pagination editor

Use the navigation fixture helper below with fresh `baseline`, `setup` and `auth`
modes. Do not run another navigation fixture setup concurrently. Run
`node tests/browser/pagination-editor.cjs`, then
`bash tools/wp-local --user=1 eval-file tests/integration/pagination-editor.php`.
These verify builder controls/Undo/Save/reopen, all three Settings sidebars, removed
native pagination writes, General-save preservation and unchanged settings APIs.
Finish with navigation helper `cleanup` and `preserve` modes. Evidence is in
`.cache/pagination-editor/`; its session is destroyed by the shared fixture cleanup.

## Server-backed navigation and final submission

On the named local site, capture original-row fingerprints with
`LFORMS_NAV_QA=baseline bash tools/wp-local --user=1 eval-file tests/integration/navigation.php`.
Use modes `setup`, `single`, then `auth` to create only disposable fixtures and
a temporary test session. Copy `tests/fixtures/navigation-hooks.php` to
`wp-content/mu-plugins/logical-forms-navigation-qa.php` temporarily to exercise
PHP-only current-page and cross-page validation failures on those fixture titles.
The fixture disables notification actions; local Mailpit remains the test-mail sink.

Run `node tests/browser/navigation.cjs` and `node tests/browser/navigation-extra.cjs`.
These cover AJAX/reload/JS navigation with JS, all three settings without JS, required and PHP-only
errors, cross-page review targets, upload/value/Rich Text recovery, retries,
single/repeated forms, network failure and authenticated REST binding. Follow
with mode `checks` for saved-value, duplicate, page/gate, argument/version and
no-entry-on-Next assertions. Local-mode coverage verifies no navigation REST
request, native final submission and deferred PHP uniqueness rejection. Evidence
stays in private `.cache/navigation/`.

Remove the temporary MU hook, run mode `cleanup`, then `preserve` to compare
original form/entry/index/action row fingerprints. Keep credentials and private
fixture ledgers out of Git and published reports. The older multi-page harness
below records the original local-navigation milestone; its no-network assertions
are superseded by this transport matrix.

## Multi-page forms

On the named local site, run `LFORMS_PAGES_QA=setup bash tools/wp-local --user=1 eval-file tests/integration/multi-page.php`,
then the same eval-file without the mode for API/PHP validation, hooks and retry
checks. Run `node tests/browser/multi-page.cjs` for navigation, validation,
JS/no-JS final submissions, builder Save/Undo, progress, hooks and repeated forms.
Run the eval-file with `LFORMS_PAGES_QA=delete-break` after browser checks, then
`LFORMS_PAGES_QA=cleanup`. These verify deletion preservation and remove only the
owned fixtures. Evidence is under `.cache/multi-page/`.

## No duplicates

Use only the named local development site. Run `tests/integration/no-duplicates.php`
with `LFORMS_UNIQUE_QA_MODE=setup`, then `check`, through `tools/wp-local` with the
plugin explicitly required and user 1. Setup records owned form/page identities in
`.cache/no-duplicates/fixture.json`; check reruns clear only that fixture's entries.
Then run `tests/integration/no-duplicates-edge.php` through the same wrapper,
`node tests/concurrency/no-duplicates.cjs` and `python3 tests/http/no-duplicates.py`.
The latter two need the running local site/database. Edge tests record their extra
form identities in the same ledger. Notifications are disabled on visitor fixtures.

Acceptance covers matching, statuses, version conflicts, replay, unchanged-value
edits, old duplicates, masks, applicability/Internal defaults and rejected-write
side effects. Four separate PHP processes exercise the real form lock; native
HTTP checks execute no JavaScript. Browser QA checks the frontend with JS, local
settings/Undo and optional message visibility on the disposable form.

Finish with `LFORMS_UNIQUE_QA_MODE=cleanup` using the same PHP fixture. It verifies
owned titles, removes only its entries/forms/page, and marks the ledger cleaned.
Compare pre-existing owned-table rows and sibling-plugin fingerprints separately.
The actual executable suites above provide evidence; the empty PHPUnit skeleton
currently discovers no `*Test.php` cases.

## Settings help and switches

Run `tests/integration/settings-help.php` through the isolated wp-local wrapper.
It renders real shared controls and verifies escaped help, native associations,
checkbox/switch semantics, declaration validation and Field bindings without
database writes. To also produce the private markup fixture for the JS check:

```sh
mkdir -p .cache/settings-help
LFORMS_HELP_FIXTURE=1 bash tools/wp-local --skip-plugins --skip-themes --user=1 eval 'require WP_PLUGIN_DIR . "/logical-forms/logical-forms.php"; require LFORMS_PATH . "tests/integration/settings-help.php";'
node tests/js/settings-help.cjs
```

The JS check uses the existing local jsdom test tooling, PHP markup, shared reader
and real help source. Verify actual browser native keyboard activation, switch
preview/Undo, field remount, help dismissal and narrow-width styling as well.
Persistence checks must use disposable inactive forms with notifications disabled;
never use an owner form for test writes. No frontend submission behavior changes.

## Section/Group containers

Run `node tests/js/section-groups.cjs`, `node tests/js/grid.cjs` and
`node tests/js/drag-prototype.cjs` for the pure layout/model checks. Run the
isolated WordPress check through the local wrapper:

```sh
bash tools/wp-local --skip-plugins --skip-themes --user=1 eval 'require WP_PLUGIN_DIR . "/logical-forms/logical-forms.php"; require LFORMS_PATH . "tests/integration/section-groups.php";'
```

The integration fixture cleans only its own form/entry in `finally`. Check native
drag/resize, whole-group duplication, local Undo and Save/reopen in the browser.
Include JS/no-JS required errors, inactive-child omission and retry deduplication.
See [Section groups](../docs/developers/section-groups.md) for the contract.

## Section, Consent, Number Slider and Rating

Use the existing isolated choice fixture workflow below, with notifications
disabled. Run `tests/integration/basic-field-batch.php` through wp-local, then
`tests/browser/basic-field-batch.cjs`, then `tests/browser/basic-field-lifecycle.cjs`,
then `tests/integration/basic-field-storage.php`. Storage acceptance deletes the
fixture Rating and proves confirmed value/index cleanup; run it last. Finish with
the existing fixture cleanup and owner-row preservation check. Never restore owner
rows or reset allocation counters to satisfy a comparison.

Reports/screenshots are ignored under artifacts/basic-field-batch. The focused
checks cover provider settings/values, versioned APIs, numeric searches, hooks,
local UI/Undo, REST allocation/duplicates, actual JS/no-JS POSTs, keyboard controls,
repeated forms, acceptance/readout state and entry deletion cleanup. See
docs/developers/section-consent-slider-rating.md for the feature contract.

## Content and Hidden

Start fresh `choice-fixtures.php`, then `content-hidden.php`. Run
`browser/content-hidden.cjs` for Visual/Code, inert local previews, editor cleanup,
versioned Save, repeated forms and real JS/no-JS POSTs, including PHP validation
error redisplay and corrected retry. Run `content-hidden-storage.php` for actual
stored/indexed values, entry detail, merge picker, notification payload and confirmed
Hidden cleanup. `browser/content-editor-lifecycle.cjs` independently exercises
global Undo, media, REST allocation/duplication and discarding draft fields.
Use the standard Playwright/Chrome environment below. Notifications stay disabled.
Remove the ledgered fixtures/session/receipts through the existing cleanup flow
and audit original rows plus Logical Profiles. Evidence: `artifacts/content-hidden`.

## PHP Conditional interface and modal editor

Use the existing disposable condition fixture workflow below. After
`conditions.php`, run `conditions-modal.php` for the fixed PHP controls, initial
state, presentation filter and unchanged settings. `conditions-modal.cjs` covers
the new trigger/status, retained fixed nodes, local typed edits and cancellation,
equal-height desktop columns, value-free operators, +/- behavior, Undo, 24-rule
scrolling, mobile stacking, Escape/focus, remount cleanup and Choices coexistence.
It leaves every edit unsaved and checks reload against the original configuration.

The existing `conditions.cjs` and `conditions-inputs.cjs` now explicitly open the
modal for rule editing and close it before page-level Save/Undo. Their evaluation,
versioned saves, repeated-form behavior, typed/compound sources, native POSTs,
validation/retries and JS/no-JS assertions remain the regression coverage.
Use the standard fixture cleanup and owner/Profile preservation audit.

## PHP Choices interface and modal editor

Use a fresh disposable choice fixture for each original regression group below;
the Checkbox suite adds required fields that the Multi-select entry fixtures do
not supply. Run `choices-modal.php` and `choices-modal.cjs` against an owned choice
fixture; neither operates on the owner's forms.

- `node tests/js/choices.cjs`: bulk `Label || value`, plain/empty fallbacks, zero,
  Unicode, first-separator semantics and exact-value duplicate/default behavior.
- `tests/integration/choices-modal.php`: fixed PHP shells, HTML filter context,
  five-option Radio/Checkbox canvas previews and full unchanged frontend/defaults.
- `tests/browser/choices-modal.cjs`: 180+ options, scrolling header/footer, nested
  presets, Escape/focus, local zero default/Undo, mobile, REST refresh and guarded
  Save/reload, complete public and protected frontend Preview, native control marks.
- Existing `choices.cjs`, `checkboxes.cjs` and `multiselect.cjs` now explicitly open
  Manage choices for row edits; close it before page-level controls such as Undo.

Keep the normal fixture cleanup and owner/Profile preservation audits. Current
acceptance: `logical-forms-planning/choices-modal-2026-10-30/REPORT.md` in the workspace.

## Searchable Allowed countries

Create fresh choice fixtures, run integration/name.php, integration/address.php
and integration/compound-settings.php, then browser/allowed-countries.cjs and
browser/address.cjs. The focused suite tests actual search/chip removal, Undo,
unmount/remount, no REST renders, changed/empty Save and reload, no-JS native
fallback and requested builder spacing. Compare country restrictions as sets;
Tom Select retains selection order rather than the native list's catalog order.
Evidence lives under artifacts/allowed-countries. Remove owned fixtures afterward
and verify original data and Logical Profiles hashes.

## PHP-rendered Name/Address settings

Run integration/compound-settings.php before browser/compound-settings.cjs. The
PHP suite exports rendered controls with declaration/output filter probes; the
browser suite checks native markup before JS, unsaved hydration, stable nodes,
keyboard/disclosure behavior and preservation of those PHP modifications.
Evidence is under artifacts/compound-settings.

For full regression acceptance, create fresh choice-fixtures.php fixtures, run
integration/name.php and integration/address.php, then browser/name.cjs,
browser/address.cjs and browser/name-editor.cjs. These cover actual dragging,
Undo, duplication, Save/reload, country controls, local preview/no-request editing
and native JS/no-JS frontend submissions. Remove the owned fixture afterward and
compare original owner/Profiles data and source hashes.

## Revised Date/Time style acceptance

`tests/integration/temporal-prompts.php` runs without fixtures and checks the
current Date prompt/Time optional-caption declarations, escaping, accessible
names, description links, empty captions, picker behavior and scalar normalization.
The temporal style browser harness uses Date `day_placeholder` and Time
`.logical-forms-temporal-sub-label` for the revised presentation contract.

Fresh choice-fixtures.php → integration/temporal-styles.php →
browser/temporal-styles.cjs → integration/temporal-styles-storage.php. Run
tests/js/temporal-styles.cjs after the PHP vector export. Evidence is under
artifacts/temporal-styles. This suite covers editable captions, local style/order/
clock changes, Undo/Save/reload, submit-time feedback, repeated roots, actual
valid/partial/off-step JS/no-JS POSTs, scalar API/index/search/output and versions.
Remove owned fixtures afterward. The earlier scalar/picker suites below remain
regressions with hidden plain-fallback controls replacing the removed toggle.

## Date and Time acceptance

Start fresh integration/choice-fixtures.php, then integration/date-time.php,
browser/date-time.cjs, integration/date-time-storage.php and
browser/date-time-edges.cjs in that order. Run tests/js/date-time.cjs after the
integration exports. Use the local WP-CLI and Playwright/Chrome setup below.
Do not expand an existing fixture twice; Notifications are disabled. Coverage
includes canonical parser parity, leap years, bounds/defaults/minute anchors,
native numeric settings, local editing/Undo/Save, real calendar/time/keyboard use,
invalid raw redisplay, JS/no-JS POSTs, API editing/version/permissions, visibility,
repeated roots, conditions, formatted merges and typed queries excluding blanks.
Edge tests exercise extension callbacks, destroy/reinitialize and missing-bundle
fallback. Remove owned receipts/rows/page/session and compare original data.
Evidence lives under artifacts/date-time; no production-scale query claim is made.

## Field visibility acceptance

Use fresh choice-fixtures.php fixtures, then integration/field-visibility.php,
browser/field-visibility.cjs and integration/field-visibility-storage.php, in order.
Use the local WP-CLI and Playwright/Chrome setup below; do not expand an existing
fixture twice. Notifications are disabled. Tests cover local mode/badge/Undo,
Save/Preview, repeated roots, desktop/mobile, real JS/no-JS valid and invalid POSTs,
Hidden string/list/map defaults and condition sources, private Internal metadata,
forged values, trusted defaults/hooks, provider/Required validation distinctions,
Entry API versions/permissions, historical values and email output. Remove owned
receipts/rows/page/session and verify original records afterward. Evidence lives
under artifacts/field-visibility.

## Email confirmation acceptance

Start fresh choice-fixtures.php fixtures, then run integration/email-confirmation.php,
browser/email-confirmation.cjs and integration/email-confirmation-storage.php.
Use the same local WP-CLI and Playwright/Chrome setup below. Do not repeat fixture
expansion on an expanded form. Checks cover metadata, local General controls,
desktop/mobile layout, matching/missing/invalid values, hidden/repeated forms,
reset/errors, real JS/no-JS POSTs, retries, single-value/index/notification output
and Entry API versions. Fixture notifications are disabled; no mail is sent.
Remove fixture-owned receipts, rows, page and session afterward; verify owner data.
`node tests/js/email-confirmation.cjs` checks comparison separately.
Evidence is under artifacts/email-confirmation.

## US Phone formatting acceptance

`node tests/js/us-phone.cjs` checks pure formatting/idempotence without WordPress.
`tests/browser/us-phone-input.cjs` uses isolated Chrome markup for composition,
native Undo/Redo, bulk input and disabled/read-only controls, without database
writes. Use the same Playwright/Chrome environment documented below.

For end-to-end acceptance, set up fresh choice fixtures, run phone-url.php,
phone-url.cjs and phone-url-edges.php in that order. Then run
tests/browser/us-phone.cjs and tests/integration/us-phone.php. These use only the
owned disposable form: local default/format preview and Undo, Save, repeated forms,
cursor/selection/separator editing, prefixes/extensions, conditional events,
invalid POST redisplay, Enter and no-JS submissions, and actual stored/index data.
Do not repeat the setup integration on an expanded fixture. Clean fixture-owned
receipts, entries, form/page/session and ledger afterward. Evidence is under
artifacts/us-phone; prior contact regressions remain under artifacts/phone-url.

## Phone and Website acceptance

Use a fresh choice-fixtures.php setup (notifications disabled), run
tests/integration/phone-url.php, node tests/js/phone-url.cjs, then
tests/browser/phone-url.cjs with the Playwright/Chrome environment below. The
integration adds owned Phone/URL/conditional fields and records IDs in the ledger;
do not rerun it on an expanded fixture. Run phone-url-edges.php after the browser
suite: it verifies actual stored POST values, forged inactive-value pruning,
permissions and lifecycle cleanup, then permanently deletes the fixture API entry.
Evidence is under artifacts/phone-url. Remove fixture-owned receipt transients
and the fixture before starting independent conditional/Number/settings regressions.

## Shared field settings acceptance

Use a fresh `choice-fixtures.php` setup (notifications disabled), then run
`tests/integration/shared-settings.php` and `tests/browser/shared-settings.cjs`.
The integration suite writes its added field IDs to the fixture ledger; do not
repeat it on an expanded fixture. The browser suite covers disclosure state,
local settings, Undo, Save/reload, accessible labels, defaults and a native POST.
`tests/browser/palette-categories.cjs` independently tests real palette clicks and
pointer dragging from the category grids; its draft is deliberately not saved.
Both use the Playwright/Chrome environment documented below. Evidence is under
`artifacts/shared-settings/`. Clean fixture-owned receipts and the fixture before
running the existing conditional/Number suites on their own fresh fixtures.

## Conditional logic acceptance

Set up a fresh `choice-fixtures.php` with `LFORMS_CHOICES_QA_MODE=setup` and the
local PHP 8.3 WordPress loader. Notifications are disabled on that owned form.
Run `tests/integration/conditions.php`, then `conditions-extensions.php`.
Run `node tests/js/conditions.cjs` for the PHP-generated comparison vectors.
Run `tests/browser/conditions.cjs` with the Playwright/Chrome environment below.
Then run `tests/integration/conditions-inputs.php` and
`tests/browser/conditions-inputs.cjs` for enhanced/compound controls, row starts,
Country sources, Undo and simple Delete. These mutate only the disposable fixture.
Do not rerun the initial integration suite on the already expanded fixture.
Run `tests/integration/conditions-deletion.php` last, before cleanup, because it
removes a source from that disposable form to test persisted missing references.

Coverage includes configuration/type/version validation, acyclic dependencies,
missing sources, hidden required/forged values, exact Number/Unicode parity,
normalization timing, custom operators, direct CRUD preservation, actual POSTs,
accepted retries, repeated forms, no-JS/mobile and zero per-edit REST rendering.
Evidence is under ignored `artifacts/conditions/`. Finish with the choice helper's
cleanup, remove only fixture-owned receipt transients, and compare owner data plus
Logical Profiles. Use a fresh fixture for independent Number regressions.

## Number acceptance

Use the disposable `choice-fixtures.php` setup/cleanup described below (mail is
disabled). Run `tests/integration/number.php`, then `tests/browser/number.cjs`
with the documented Playwright/Chrome environment. Run
`tests/integration/number-extensions.php` afterward for mixed Name/Address/Number
updates, hooks, permissions and numeric component providers. Optional
`tests/integration/number-search-plan.php` writes 2,000 entries only to that fixture
and records a real query plan. The normal fixture cleanup removes them all.
Do not overlap preservation cycles or run these against owner forms.

The independent installer suite tests fresh schema 5 on disposable tables,
including exact nullable numeric storage. See [Number](../docs/developers/number.md)
and the October 30 Number implementation report for assertions and evidence.

## Compound and Address acceptance

Use a fresh choice-fixtures.php setup (notifications disabled), then run
tests/integration/name.php and tests/integration/address.php. The Address suite
records address_id/address_entry_id in the fixture ledger. Run browser/address.cjs
for fixed rows, local settings, country enhancement/native fallback, Save,
duplication, validation and native submission. Existing name.cjs, name-editor.cjs
and local-preview.cjs cover shared editor/preview regressions. To run Name's
submission suite independently, make the fixture Address inputs optional first;
do not change owner forms. The fixture's country defaults/restrictions remain.

After browser checks, address-edges.php tests hooks, disabled values, confirmed
field-value cleanup and permanent deletion, and removes the fixture Address field.
Do not rerun the Address browser test after that deletion without a fresh fixture.
Run structured-values.php for unrelated JSON-provider compatibility. Finish with
choice-fixtures.php cleanup and compare the owner rows/options against the baseline.
Artifacts are in artifacts/address-field/ and the existing Name/local-preview folders.

## JavaScript source readability acceptance

The October 29 remaining-source pass uses the fixture groups below sequentially:
choice + Name (local-preview/name-editor), grid (including General Settings),
confirmation-editor, Notifications with its fixture-only mail capture, Entries
admin, and choice + Multi-select. Do not overlap preservation-ledger cycles.
Use the web PHP limit, not the CLI default, for truncation tests.

The grid harness now includes the current honeypot page setting and expects the
already-approved 400px sidebar. These repair stale test assumptions, not runtime
behavior. Read-only field/shared-settings smoke checks never Save demo options.
Evidence and source/data-preservation records are in artifacts/rest-js-readability/.
Production bundles are rebuilt with minification enabled.

## Local builder previews

Set up a fresh isolated choice fixture with choice-fixtures.php setup mode, then
run tests/integration/name.php through the PHP 8.3 WordPress loader below. Run
node tests/browser/local-preview.cjs with the documented Playwright/Chrome
environment. It covers all core controls, Name inputs, custom Text-derived
fields, zero automatic render requests, inert markup, hooks, Undo, explicit
refreshes, provider attributes, stale responses, nonce guards, failed Save and
corrected Save/reload. Evidence: artifacts/local-preview/browser.json.

Run the choices, Checkboxes and Multi-select regression suites on fresh fixtures
using their setup instructions. For the Checkboxes truncation test, set
PHP_MAX_INPUT_VARS to the web PHP runtime limit (4000 on this gmw-dev site);
the CLI fixture's ini_get value may differ. Clean each fixture with the choice
helper before starting another suite. Do not reuse a saved expanded form with
tests expecting the original three-field fixture.

## Structured values and Name

Name editor follow-up: `tests/integration/name-settings.php` checks nested text
normalization and retained type/required/length validation. With the Name fixture
below, `tests/browser/name-editor.cjs` checks checkbox blur/open-panel preservation,
ordinary whitespace, zero automatic render requests for Name and Text, no implicit
Save, and normalized Save/reload. Run it on a fresh Name fixture; it edits only
that owned form. Evidence: `artifacts/name-field/settings-integration.json` and
`editor-browser.json`; the original failing reproduction is `editor-before.json`.

Set up the existing `choice-fixtures.php` with `LFORMS_CHOICES_QA_MODE=setup`
(notifications disabled), then run `tests/integration/name.php` using the PHP 8.3
WordPress loader. It adds one Name field to the owned fixture and records its ID.
Run `node tests/browser/name.cjs`, then `name-display.cjs`, with the Playwright and
Chrome environment below. These exercise drag/keyboard order, settings, Undo,
duplication, Save/reopen, merge picker, native repeated-form submissions, errors,
retries, mobile, read-only entry details and saved Preview. Remove only that
fixture using the choice helper's cleanup mode.

`tests/integration/structured-values.php` independently creates/removes its owned
form. It checks extension maps and native JSON leaves, recursive retry identity,
ordered nested lists, limits, hiding/clearing/deleting parts, rendering/validation
hooks, entry detail and a captured WordPress mail handoff. No mail is sent.
Evidence is under ignored `artifacts/name-field/`.

## Bootstrap and rendering cleanup

On gmw-dev, Reference is opted in by the local MU bridge; plugin core never loads
examples automatically. The bridge also registers it for the late manual plugin
require used by `--skip-plugins` test runs.

Set up `choice-fixtures.php` with `LFORMS_CHOICES_QA_MODE=setup`; its default Email
is disabled. Run `rendering-cleanup.php` through the PHP 8.3 WordPress loader, then
`node tests/browser/rendering-cleanup.cjs` with the Playwright environment below.
Integration covers native bool validation, public/Preview hooks, generic layout
attributes, non-mutating render paths, disabled/enabled trap semantics, signatures,
spam filters, versions and retries. Browser covers native General Settings save/
reload and actual no-JavaScript submissions of repeated forms. Evidence is under
ignored `artifacts/rendering-cleanup/`. Clean only the ledgered choice fixture.

For regression, use a fresh choice fixture: Multi-select integration, then frontend
markup integration in a separate PHP request, then the frontend markup browser
suite and choice cleanup. Worker fixture/REST/browser suites below verify deferred
controller construction still preserves guards, immediate execution, cron-disabled
requests and synchronous sending. Keep their selective mail capture until cleanup.

## Form objects and predictable HTML identities

Using the local PHP 8.3 WordPress loader, run the existing
`tests/integration/choice-fixtures.php` setup first (notifications disabled), then
`tests/integration/form-objects.php`. This checks native snapshot round trips,
public/private boundaries, lazy/local fields/actions, missing providers, permissions,
unchanged records and predictable IDs on frontend and Preview.

Run `tests/integration/form-object-fixtures.php` with
`LFORMS_FORM_OBJECT_QA_MODE=setup` to add a second owned form to the same page.
Run `node tests/browser/form-objects.cjs` with PLAYWRIGHT_MODULE and
CHROME_EXECUTABLE as below. JavaScript is disabled: a real browser fills different
values in three forms and submits the second repeated copy, then the different
form. The suite checks actual POST controls/attempts and acknowledges shared
same-form feedback. Run the helper's `verify` mode to inspect the two saved entries.
Evidence is in ignored `artifacts/form-object/`.

Finish with the helper's `cleanup` mode, then the choice helper's cleanup mode.
The second form must be removed before the choice preservation comparison.
For the flat-grid/enhanced-control regression use a fresh choice fixture, then
Multi-select integration, frontend-markup integration and frontend-markup browser.
Do not assert globally unique IDs across repeated copies of the same saved form;
assert predictable label/ARIA associations inside each copy and separation between
different saved forms. Compare owner rows and Logical Profiles after cleanup.

## Configured Action refactor

Run `tests/integration/action-objects.php` through the local WordPress bootstrap.
It performs no database writes or mail and covers independent instances/native
round trips, derived metadata, normalization versus validation, settings errors,
form-dependent declarations, hook arguments and frozen type-handler execution.
Its evidence lives in ignored `artifacts/action-refactor/objects.json`.

Reuse the Notifications/provider/browser fixtures, immediate-worker REST/browser
fixtures, Actions/provider fixtures and query-parameter fixtures below. Keep mail
capture active while owned tasks exist. Run Multi-select on a fresh choice fixture:
the Checkboxes suite adds required fields that its independent fixture does not
populate. Shared settings-extension acceptance uses the updated configured Task
example. Clean every ledgered fixture/session/MU hook afterward; compare owner
records and Logical Profiles before/after. No development converter is involved.

## Field-value naming contract

`tests/integration/value-naming.php` covers the current `field_values` API/SQL
property, named PHP arguments, JSON map, read/full/summary behavior, versioned
patches and create replay. It also checks that the old development key/class/column
has no runtime alias. Its disposable form and entries are removed in finally.

```sh
bash tools/wp-local --skip-plugins --skip-themes --user=1 eval 'require WP_PLUGIN_DIR . "/logical-forms/logical-forms.php"; require LFORMS_PATH . "tests/integration/value-naming.php";'
```

Current tests use FieldValues and the new map/column. Historical fixture/artifact
filenames containing entry-answers identify the older milestone only; they do not
provide an alternate runtime contract or database converter.

## Flat frontend markup follow-up

Create the disposable choice fixtures with `LFORMS_CHOICES_QA_MODE=setup`, then run
`tests/integration/multiselect.php` followed by `tests/browser/multiselect.cjs`.
Run `tests/integration/frontend-markup.php` on that same fixture, followed by
`tests/browser/frontend-markup.cjs` using the Playwright/Chrome environment below.
The markup integration adds only fixture-owned Checkboxes/Paragraph fields and
explicit partial rows. It is repeatable on that fixture. Browser checks cover flat
DOM, 3+4+3 and single narrow rows, mobile stacking, semantic groups, repeated IDs,
class-only spans/row breaks, 3+5+3 layouts and normal custom CSS overrides,
native/enhanced controls, malformed HTTP containers, validation/replay/conflicts,
private Preview and the Field API panel's new input name without settings saves.
Results and screenshots are under ignored `artifacts/frontend-markup/`.
Clean up only the ledgered fixture and its receipt transients afterward; retain
concurrent owner edits. The field-value POST name changed; API `field_values` did not.

## Settings extensibility

Create disposable choice fixtures with LFORMS_CHOICES_QA_MODE=setup and
`tests/integration/choice-fixtures.php`. Temporarily copy
`tests/fixtures/settings-extension.php` to
`wp-content/mu-plugins/logical-forms-settings-extension-qa.php`, then run
`tests/integration/settings-extension.php` and `tests/browser/settings-extension.cjs`.
The hook registers separate Field/Task providers, a control and a rule, and replaces
only the ledgered form's Email subject control. Its browser adapter lives at
`tests/fixtures/settings-extension.js`. No task executes; notifications stay disabled.
Remove the mu-plugin and ledgered records/pages/session afterward, then verify
owner data and Profiles hashes. Evidence goes to `artifacts/settings-extension/`.

## General checks

The settings-schema follow-up reuses the choice fixture. After the frontend markup
checks, temporarily copy `tests/fixtures/settings-schema-hooks.php` to
`wp-content/mu-plugins/logical-forms-settings-schema-qa.php`, then run
`tests/integration/settings-schema.php` and `tests/browser/settings-schema.cjs`.
Hooks apply action metadata only to the ledgered test form and register a separate
test provider; they do not replace core providers. Test notifications stay disabled.
Remove the copied mu-plugin and all ledgered fixtures/receipts afterward. The suite
verifies metadata names, scalar attribute shapes, escaping/owned identity, native
and compound editors, server rules, protected reads, actual Visual/Code saves and
non-leakage of admin attributes to visitor controls. Evidence goes to ignored
`artifacts/settings-schema/`. Never leave this test hook installed.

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
processes test field values without storing entries. It covers generic bindings, HTTP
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
validation, explicit empty versus absent field values, normalized no-ops, partial merges,
untouched row IDs, metadata mixed with field values, preserved creation/request metadata,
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
comparisons. Existing Forms, field, entry, field value, frontend, submission and numeric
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
field value-erasure approval, unchanged Actions, missing numeric field tags and obsolete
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
cleanup/setup; the integration suite deliberately removes a field value field. Supply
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
sending settings (now at plugin Settings → Email) and synchronous frontend success/failure. No SMTP/network email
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
## Configured Field refactor acceptance

`tests/integration/configured-fields.php` directly exercises the configured-object
API without database writes: independent objects/IDs, derived metadata, settings
copies, preparation reuse, builder-only input overrides, repeated DOM prefixes,
array hook payloads, stored exports and read-only old-value formatting.

```sh
bash tools/wp-local --skip-plugins --skip-themes --user=1 eval 'require WP_PLUGIN_DIR . "/logical-forms/logical-forms.php"; require LFORMS_PATH . "tests/integration/configured-fields.php";'
```

`tests/support/Fields.php` contains test-only candidate/declaration conveniences
for existing regression fixtures. Runtime consumers call Registry::create and
configured Field methods directly; no old Processor/FieldOptions runtime adapter
is retained. Run choice, Multi-select and schema/extension fixture groups separately
with fresh ledgers, and clean each group before switching. Their deliberately
required fields/custom providers are not interchangeable fixture state.

Input-mask acceptance: run `tests/integration/input-mask.php` in WordPress, then
`node tests/js/input-mask.cjs`. This exports native markup/parity vectors under
`.cache/input-mask/` without changing forms. The owned fixture setup/API/cleanup
modes in `tests/integration/input-mask-storage.php` use `LFORMS_MASK_QA_MODE`;
setup refuses to overwrite an existing ledger. Run `python3 tests/http/input-mask.py`
only against that local disposable fixture. It executes native no-JS submissions;
notifications are disabled. Cleanup removes only the owned fixture and compares
the existing `.cache/input-mask/data-before.json` preservation snapshot.

Icon acceptance: run `tests/integration/icons.php` inside WordPress, plus
`tests/integration/configured-fields.php`. `tests/browser/icons.cjs` uses the
existing disposable choice fixtures (setup/cleanup modes in choice-fixtures.php)
and records a builder screenshot and full icon gallery under artifacts/icons/.

## Field instance limits and automatic CAPTCHA placement

The PHP acceptance creates and removes only its own forms. It covers a custom
two-instance provider, zero/unlimited behavior, negative declarations, page/Section
counts, complete saves and rejection before builder/API ID allocation:

```sh
bash tools/wp-local --skip-plugins --skip-themes --user=1 eval 'require WP_PLUGIN_DIR . "/logical-forms/logical-forms.php"; require LFORMS_PATH . "tests/integration/field-limits.php";'
node tests/js/drag-prototype.cjs
```

The browser fixture changes no CAPTCHA credentials, creates no entries and sends
no email. Keep preservation cycles separate and always clean the exact session:

```sh
LFORMS_LIMITS_QA=setup bash tools/wp-local --skip-plugins --skip-themes --user=1 eval 'require WP_PLUGIN_DIR . "/logical-forms/logical-forms.php"; require LFORMS_PATH . "tests/integration/field-limit-fixtures.php";'
node tests/browser/field-limits.cjs
LFORMS_LIMITS_QA=cleanup bash tools/wp-local --skip-plugins --skip-themes --user=1 eval 'require WP_PLUGIN_DIR . "/logical-forms/logical-forms.php"; require LFORMS_PATH . "tests/integration/field-limit-fixtures.php";'
```

Browser acceptance uses ordinary click/drag, public builder methods, hooks, Undo
and Save. It checks visible desktop/mobile feedback, final-page/full-row placement,
rejected single/Section duplication without allocation and inert builder previews.
Evidence is under `artifacts/field-limits/`.

## Repeater

The local PHP test creates/removes only its own form and entries. It verifies
canonical row storage, row-aware search, exact row errors, all supported child
families, hook context, builder REST allocation, copied-group save/version guards,
conditions, action-source restrictions and child/group deletion. It exports native
markup and metadata into ignored `.cache/repeater/` for the JS integration test.

```sh
mkdir -p .cache/repeater
bash tools/wp-local --skip-plugins --skip-themes --user=1 eval 'require WP_PLUGIN_DIR . "/logical-forms/logical-forms.php"; require LFORMS_PATH . "tests/integration/repeater.php";'
node tests/js/repeater.cjs
node tests/js/section-groups.cjs
node tests/js/drag-prototype.cjs
```

The JS test uses jsdom and esbuild with PHP-authored markup: it verifies row IDs,
native names/defaults, focus, bounds, cancelable removal, condition clearing/recovery,
new Date/Time enhancement and removed-control cleanup. See the
[Repeater contract](../docs/developers/repeater.md) and its linked acceptance report
for real-browser AJAX/reload/JS and native no-JS results and recorded limitations.

## Consent wording history

## Appearance

The focused harness validates native appearance settings and creates two disposable
forms, a three-embed page and a private short-lived browser session. Notifications
are disabled. Browser checks save only these forms and exercise JS/no-JS public
submissions, which create only disposable entries. Setup refuses an existing ledger.
Always run cleanup, including after a browser failure. Cookies/evidence stay under
ignored `.cache/appearance/`.

```sh
bash tools/wp-local --skip-plugins --skip-themes --user=1 eval 'require WP_PLUGIN_DIR . "/logical-forms/logical-forms.php"; require LFORMS_PATH . "tests/integration/appearance.php";'
node tests/browser/appearance.cjs
LF_APPEARANCE_QA=cleanup bash tools/wp-local --skip-plugins --skip-themes --user=1 eval 'require WP_PLUGIN_DIR . "/logical-forms/logical-forms.php"; require LFORMS_PATH . "tests/integration/appearance.php";'
```

Checks cover presets, sizing, enhanced selects, form isolation, late CSS output,
live preview without REST, reset, narrow screens, native saves, stale versions
and typed validation. Browser execution uses local `puppeteer-core` and Chrome.

`tests/integration/consent.php` creates/removes its own disposable form and checks
the structured value, required/optional acceptance, safe agreement output, native
tokens versus protected API snapshots, preserved historical wording, repeater
projections, entry details, conditions, search and email preparation without sending.
It writes evidence into ignored `.cache/consent/`.

```sh
mkdir -p .cache/consent
bash tools/wp-local --skip-plugins --skip-themes --user=1 eval 'require WP_PLUGIN_DIR . "/logical-forms/logical-forms.php"; require LFORMS_PATH . "tests/integration/consent.php";'
```

The separate browser fixture creates two local forms/pages with notifications
disabled and its own short-lived login session. Setup refuses an existing ledger.
The editor phase saves only that fixture; storage verification checks the original
wording retained in its earlier submissions. Always run cleanup, even after a
failed browser check, before starting another cycle. Never use owner forms here.

```sh
bash tools/wp-local --skip-plugins --skip-themes --user=1 eval 'require WP_PLUGIN_DIR . "/logical-forms/logical-forms.php"; require LFORMS_PATH . "tests/integration/consent-browser.php";'
node tests/browser/consent.cjs
LF_CONSENT_MODE=check bash tools/wp-local --skip-plugins --skip-themes --user=1 eval 'require WP_PLUGIN_DIR . "/logical-forms/logical-forms.php"; require LFORMS_PATH . "tests/integration/consent-browser.php";'
LF_CONSENT_MODE=cleanup bash tools/wp-local --skip-plugins --skip-themes --user=1 eval 'require WP_PLUGIN_DIR . "/logical-forms/logical-forms.php"; require LFORMS_PATH . "tests/integration/consent-browser.php";'
```

Browser checks cover AJAX/reload with JS enabled/disabled, PHP validation before
Next, Previous retaining acceptance, final submission, a single Visual/Code
editor, local edits without REST, sanitization and explicit Save/reload. The check
mode reads entry snapshots, independent of later fixture wording changes. Private
cookies remain in the ignored ledger and cleanup removes that exact session.
`LF_CONSENT_EDITOR_ONLY=1` reruns only the editor portion against an existing fixture.
