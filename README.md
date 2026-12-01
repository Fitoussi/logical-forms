# Logical Forms

Logical Forms 1.0.0 embeds published Licensing SDK 0.1.13 through normal Composer
VCS resolution. The Add-ons license summary uses a thin divider with
Activations centered between flexible outer columns, giving long plan names more
room. Connect remains disabled. The workspace
artifacts/logical-forms-submission-release-20261130/REPORT.md owns the source,
submission ZIP, verification and matching GitHub publication. Existing test/release
ZIPs and ready Gravity packages are unchanged. WordPress.org submission and
production uploads are separate actions.

Core beta.44 adopts published Licensing SDK 0.1.9 through its permanent GitHub
source reference and includes the owner-approved upload quota/scan removal. The
coordinated User Registration beta.7 adds editor-only choices and authorized
journal setup; all five original audit findings now have source fixes. The
November 29 night task authorizes scoped commit/push and fresh ZIPs, with live
sites, store mappings and excluded repositories unchanged. See
docs/internal/release-beta.44.md and the workspace night-release-20261129 report.

[Help](docs/developers/help-page.md) provides permanent getting-started steps,
setup guides, documentation and support under Logical Forms → Help. Forms stays
the default page and the existing New form chooser still owns form creation.

[Suite licensing](docs/developers/licensing.md) uses the shared SDK widget on
Add-ons, with Logical Forms wording and no Connect dependency or prompts.
The configured master pass owns manual license activation; existing forms and
installed add-ons remain available without an active license.

[Privacy](docs/developers/privacy.md) adds per-form subject identification,
selected-field personal data export and opt-in permanent entry erasure through
WordPress Tools. Existing forms retain their default policy; accounts, native
content and remote copies remain separately managed.

[Automatic retention](docs/developers/retention.md) adds per-form indefinite,
Trash or permanent-delete policies with a read-only preview, bounded daily cleanup,
pending-work protection and checked file retries. Existing forms keep their data.

[Embed a form](docs/developers/embed.md) from the shared Build, Settings or
Entries header. Open an existing page for review, create a page draft or copy
the shortcode.

[Entry CSV export](docs/developers/entry-export.md) adds filtered, selected-column
downloads under Tools, including no-JS controls and readable structured values.

[Configuration transfer](docs/developers/configuration-transfer.md) adds
**Logical Forms → Tools → Import / Export**. Forms download as JSON and import as
new copies. Settings transfer copies the complete Email/Captcha/Messages configuration,
including saved keys; blank source keys clear destination keys. Entries are not
part of these configuration files.

[Form Appearance](docs/developers/appearance.md) provides Clean and Soft presets,
form-wide sizing, spacing, colors and buttons, with a local read-only preview.
One frontend stylesheet and scoped CSS variables keep separate forms independent.

[Repeater](docs/developers/repeater.md) adds one-level repeating groups with the
existing builder/grid, row-aware validation and search, same-entry storage and
extension lifecycle hooks. Nested groups and advanced per-row behavior remain later.

[CAPTCHA](docs/developers/captcha.md) supports Cloudflare Turnstile with global
manual keys, protected setup testing and one full-row challenge on a form's
unconditional final page. PHP verifies final submissions in all three navigation
modes; protected forms explicitly require JavaScript. Tokens are not entry values.

[Text placement](docs/developers/text-placement.md) adds form defaults and field
Appearance overrides for descriptions, validation messages and sub-labels, shared
by PHP rendering, local builder previews and JS/AJAX errors.

[Dynamic value prefill](docs/developers/prefill.md) supports opt-in URL parameters,
PHP/shortcode embed values and current-user defaults. Submitted values and cleared
inputs are preserved across navigation and validation errors. Field, entry and
submission APIs keep their existing identities, native shapes and version checks.

[File Upload](docs/developers/file-upload.md) supports owned REST staging,
single/multiple selection, progress/retries and native multipart submissions.
Files use ordinary public-by-link URLs; entry claims and cleanup follow the
existing transactional lifecycle. Pro's [Rich Text](docs/developers/rich-text.md)
provides a WordPress editor with a native fallback and one sanitized HTML value.

[Multi-page forms](docs/developers/multi-page.md) use Pro's full-row Page Breaks,
AJAX navigation by default, optional page reload or local JavaScript navigation,
eligible-step progress and cross-page error feedback. Server modes validate in
PHP before Next; every mode validates the final submission in PHP. All real
controls stay loaded; deleting a break preserves fields and values.
The fixed first-page builder header is the single pagination editor.

[No duplicates](docs/developers/no-duplicates.md) checks accepted entries by form,
field and provider-defined scalar equality inside the existing write transaction.
It covers submissions, protected API writes and accepted-state restores, with
idempotent retries and no typing-time availability requests. Its release edition
is undecided; the maintained [Free/Pro review ledger](docs/internal/edition-review.md)
tracks implemented candidates without adding edition gates during development.

[Section, Consent, Number Slider and Rating](docs/developers/section-consent-slider-rating.md)
provide simple presentation, agreement and numeric inputs using the existing Field
API, local builder and versioned entry flow. Consent starts unchecked; Section
stores no entry data; Slider and Rating share numeric indexing.

[Content and Hidden](docs/developers/content-hidden.md) provide Visual/Code authored
content with restricted HTML and a native hidden string field. Content is display-
only and never creates entry values; Hidden uses ordinary entry storage, indexing
and merge tags. Both use the existing builder, APIs and conditional logic.

[Date and Time](docs/developers/date-time.md) provide Calendar picker/Dropdowns and
Hour and minute/Time picker styles, editable component captions,
fixed bounds, defaults and minute intervals, with strict JS/PHP validation.
Canonical strings support typed entry queries and conditions without timestamps.
Visible/Hidden/Internal behavior and local builder editing remain shared.

[Field visibility](docs/developers/visibility.md) adds Visible, Hidden and
Internal under Advanced. Hidden controls retain their public values and typed
validation; Internal values come from server defaults/hooks and remain available
through protected entry management. Mode changes stay local until Save.

[Email confirmation](docs/developers/email.md) optionally adds a repeated address
with local previews and JS/PHP matching. Inputs share one desktop row and stack
on mobile. Entries, APIs and notifications retain one email.

[Phone and Website / URL](docs/developers/phone-url.md) use native contact inputs
and shared settings. Phone retains readable strings and offers digits-only text
search; US fields format while typing without dropping prefixes/extensions.
Website normalizes shorthand to HTTPS, including no-JS submissions.
Country-picker enhancement and Unicode host conversion remain future work.

The builder palette groups fields into Basic, Personal and Layout & Content. Field options
use General, Appearance and Advanced sections, with Conditional logic separate.
Shared options include wrapper CSS classes, accessible hidden labels and internal
admin labels; text fields support initial defaults/autocomplete and Paragraph has
native row sizing. Standard edits stay local until versioned Save. See the
[Field contract](docs/developers/fields.md#settings-and-builder-ownership).

[Conditional field logic](docs/developers/conditions.md) provides Show/Hide,
All/Any rules, compound input sources, exact Number comparisons and matching
frontend/server applicability. The local rule editor keeps Build cards visible;
Preview runs the rules. Conditionally inactive values are discarded; direct entry
CRUD retains its explicit-data behavior. Actions conditions remain later work.

[Number](docs/developers/number.md) supports defaults, optional min/max and exact
decimal steps. Strings remain lossless; schema 5 adds numeric indexing and PHP
range queries to the existing entry index. Standard settings remain local JS.
No new table, numeric query UI or calculations are included.

[Address and Compound](docs/developers/address.md) are available. Address has six
configurable inputs in fixed rows, country restrictions/defaults and optional
search enhancement. Name shares the Compound helpers while retaining its
existing rendering, ordering and drag behavior. No schema migration is needed.

Standard builder field settings update immediately with local JavaScript.
REST remains responsible for creation/duplication, explicit server refreshes and
validated, versioned Save. See the [builder JavaScript contract](docs/developers/builder-javascript.md#local-previews-and-explicit-server-refresh).

[Name and structured values](docs/developers/name.md) are available: draggable
First/Middle/Last inputs, independent input settings, native map storage, named
search projections and merge tags. Existing entry APIs, guards and four tables
remain in place. No local data conversion is needed.

Bootstrap keeps translated provider/admin setup at init and REST adapters at
rest_api_init. Reference now belongs entirely to the standalone local
`logical-forms-reference` plugin; core has no loader for it. General
Settings includes per-form honeypot protection. Renderer owns layout classes;
Field accepts generic wrapper attributes, with documented frontend/Preview
[rendering filters](docs/developers/frontend.md#rendering-extension-filters).

The [Form object](docs/developers/forms.md#configured-form-objects) exposes a saved
snapshot, its settings, configured fields and actions through protected object
access. Existing array APIs remain available. Frontend and saved Preview IDs use
the saved form ID + field ID. Repeated embeds still render; their feedback is
shared by form ID and advanced duplicate-ID integrations are not isolated.

The [Action API](docs/developers/actions.md) uses independent configured objects,
properties and derived definitions, following the Field API. Configuration saves,
visitor responses, durable task execution and storage retain separate owners.

Logical Forms is in active development in gmw-dev. Its administration screens are
Forms, Entries, Settings and Tools; Forms is the default destination.

- [Forms](http://gmwdev.local/wp-admin/admin.php?page=logical-forms-forms):
  Lighter management styling, All/Active/Inactive/Trash views, entry counts, Add New and guarded row actions;
  edit fields/options and layout, save and reopen. Select the form-owned submit
  button to edit its text, processing text, alignment and CSS classes. The
  [12-column grid](docs/developers/grid.md) supports edge resizing, partial rows
  and submit-button resizing. Each form now has working
  [General Settings](docs/developers/form-settings.md), with the brighter reviewed
  layout and real title/status/display/form-CSS controls. Submit controls live
  in the builder. The separate [Confirmations editor](docs/developers/actions.md)
  has a Visual/Code message editor and searchable merge-tag picker, plus published
  page/static redirect destinations with a separate optional query-parameters field
  and its own merge-tag picker through the
  shared, extendable Actions API. [Notifications](docs/developers/notifications.md)
  provides multiple Email actions, Visual/Code messages and a background queue
  with per-entry status and protected retry/resend/cancel controls. Its site-wide
  sending option uses protected immediate REST worker requests with cron recovery by default,
  or attempts email during submission without requiring cron. Message content
  accepts literal/custom placeholders; supported tags expand without a save-time
  whitelist.
  [Forms API and builder guide](docs/developers/forms.md), with numeric field IDs,
  server-rendered REST field creation and the [JavaScript builder API](docs/developers/builder-javascript.md).
  [Image Choices](docs/developers/image-choices.md) is a dedicated image-card field
  with Media Library choices, single/multiple modes and stable list values.
  It shares validation and the choices modal without adding image controls to Radio/Checkboxes.
  [Dropdown, Radio, Checkboxes and Multi-select fields](docs/developers/choices.md) share a choices
  editor, bulk insertion and searchable predefined choices. Checkboxes supports
  multiple defaults and native list field values, as does Multi-select; Dropdown/Radio
  retain single field values. Enhanced control adds bundled Tom Select search, enabled
  by default for Multi-select and optional for Dropdown, with a native fallback.
  Labels and saved values remain separate.
- [Frontend rendering](docs/developers/frontend.md): embed a saved active form
  using `[logical_forms id="FORM_ID"]`. Administrator Preview also supports saved
  inactive forms. Public controls use `logical_forms[fields][ID]`; entry APIs use
  `field_values`. Each field has one `.logical-forms-control` input-area container.
- [Settings](https://gmwdev.local/wp-admin/admin.php?page=logical-forms-settings):
  plugin-wide configuration with compact header tabs. **Captcha** owns the
  existing Turnstile keys, default theme and protected setup test; **Email** owns
  the site-wide sending mode. A left submenu appears only for registered subsections.
  [Settings page guide](docs/developers/plugin-settings.md).
- [REST bootstrap and controller map](docs/developers/rest.md): one namespace and
  lifecycle callback, with separate Forms and internal Action Worker controllers.
- [Shared folder and API](src/Admin/Dashboard/README.md), with
  [controls](src/Admin/Dashboard/UI/Controls.php) and component templates under Dashboard/UI/.
- [Field API](docs/developers/fields.md) and the saved
  [builder](docs/developers/builder-javascript.md) provide real field settings and previews.
- [Product host](src/Admin/Dashboard.php) registers production screens only.
- [Tools](docs/developers/configuration-transfer.md): form and site-settings transfer,
  plus [entry CSV export](docs/developers/entry-export.md).
- [Entries](http://gmwdev.local/wp-admin/admin.php?page=logical-forms-entries):
  white list/detail surfaces, read-only field_values, search/filtering, per-user columns
  and basic management. Secondary date/page-size controls are under More filters.
  [Administration and hooks](docs/developers/entries-admin.md). Answer editing UI is Pro.
- [Entry tables and PHP API](docs/developers/entries.md): validated entry creation,
  retrieval/filtering, partial field value edits with current validation and entry/form
  version checks, read/status updates, trash/restore and permanent deletion.
  Saved field removals confirm and erase affected entry values/index rows.

Saved forms use General, Appearance, Confirmations and Notifications pages. Native
[frontend submissions and hooks](docs/developers/submissions.md) atomically save
validated entries, search indexes and durable task intents; confirmation is the
independent visitor response. Email uses WordPress/SMTP transport through immediate
background requests with cron recovery, or the site-wide During submission option.
Both retain honest handoff/unknown statuses and explicit protected recovery.
Logical Profiles and the builder remain unchanged by Notifications.

Database structure 6 directly installs four `logical_forms_` tables, including
`logical_forms_action_runs`. Form schema 5 and entry/index formats 1 remain current.
The [installation guide](docs/developers/database.md) explains current-schema
validation and one-time local preservation. No obsolete development converter or
read adapter is retained.

Start with [the continuation record](docs/internal/continuation.md) and the
[shared skeleton guide](</Users/Fitoussi/Documents/ChatGPT/WPGEO Development/PLUGIN-DEVELOPMENT-SKELETON.md>).
The earlier logical-forms.local experiment remains separate.

Shared [Field/Action settings extensibility](docs/developers/settings.md) provides
custom control adapters, extension metadata, native structured settings and registered
rules, with provider normalization/validation. Entry field value shapes are unchanged.

The [Field API](docs/developers/fields.md) uses configured objects: each actual
field owns its ID/settings, while definition() derives type metadata from properties
and setting declarations. The parent owns processing, rendering and builder options;
Registry remains the catalog/factory. Native form documents and entry data are unchanged.

## Development

The runtime requires WordPress 6.5+ and PHP 7.4+. Development tools use PHP 8.3+.
The plugin uses the LogicalForms namespace, LFORMS_ constants, the lforms prefix
and the logical-forms text domain.

```sh
composer install
composer --working-dir=tools install
npm ci
composer lint
composer phpcs
composer phpcompat
composer test
npm run build
```

Open logical-forms.code-workspace for named checks and asset build-on-save.
npm run watch includes the shared Settings sources. Root vendor/ owns runtime
autoloading; tools/vendor/ and node_modules/ contain development dependencies.
Tom Select is bundled into the Settings script, with dependency notices under
build/licenses/. Composer runtime dependencies remain separate from tools/.

[Test instructions](tests/README.md) cover the standalone PHP suites run by
`composer test`, `npm run test:js` with fresh WordPress fixtures, and the
individual integration and browser checks.

For an installable ZIP, stage the built plugin using `.distignore` and remove
empty directories from the staged copy. Archive the staged `logical-forms/`
directory.

The canonical 1.0.0 distribution has no `Update URI` header and defaults
`LFORMS_BETA_UPDATES` to false, leaving Core updates to WordPress.org. The
pre-approval 1.0.0-rc.1 distribution changes its header/runtime version, adds
`Update URI: false`, enables that flag and uses matching release-candidate readme
metadata, ZIP installation steps and external-update disclosure. Other runtime
files are identical. Exclude `.gitkeep` placeholders at every depth; keep the
generated `languages/logical-forms.pot`. Directory banners, icons and numbered
screenshots belong to the separate WordPress.org SVN assets directory.

PHP formatting follows the shared workspace guide and the detailed repository
array-layout rules; complete if/foreach blocks have separating blank lines.
The configured PHPCS rules enforce this for runtime PHP.


PHP style and development checks follow the maintained
[formatter guide](docs/internal/formatting.md). Use composer phpcbf to apply,
composer phpcs to check and composer format-tests for formatter regressions.

Shared SVG artwork and extension icon classes are documented in
[the icon guide](docs/developers/icons.md).
