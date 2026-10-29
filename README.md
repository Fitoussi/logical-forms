# Logical Forms

Local development preview in gmw-dev, October 27, 2026. The plugin is active on
gmwdev.local and demonstrates the isolated Oddly Logical Settings folder.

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
- [Frontend demo](http://gmwdev.local/logical-forms-frontend-demo/):
  active form rendered with `[logical_forms id="13"]`. The builder Preview link
  also renders saved inactive forms for administrators. [Frontend guide](docs/developers/frontend.md).
- [Settings demo](http://gmwdev.local/wp-admin/admin.php?page=logical-forms-settings):
  General, nested Emails tabs and a control gallery with real demo-value saves.
- [Isolation demo](http://gmwdev.local/wp-admin/admin.php?page=logical-forms-isolation):
  two independently prefixed panels on the same page.
- [REST bootstrap and controller map](docs/developers/rest.md): one namespace and
  lifecycle callback, with separate Forms and internal Action Worker controllers.
- [Shared folder and API](src/Admin/Settings/README.md), with
  [controls](src/Admin/Settings/UI/Controls.php) and component templates under Settings/UI/.
- [Field API preview](http://gmwdev.local/wp-admin/admin.php?page=logical-forms-fields):
  generated Text/Email/Reference options, saved instance settings and request-only
  value testing. [Field API guide](docs/developers/fields.md).
- [Drag prototype](http://gmwdev.local/wp-admin/admin.php?page=logical-forms-drag):
  full-window editor with a compact header, field search and adjoining panes.
  Click or drag fields and arrange up to four per row. Browser-only state resets
  on reload. [Implementation notes](docs/developers/drag-prototype.md).
- [Host subclass](src/Admin/PluginSettings.php) and [demo store](src/Admin/DemoStore.php).
- [Entries](http://gmwdev.local/wp-admin/admin.php?page=logical-forms-entries):
  white list/detail surfaces, read-only answers, search/filtering, per-user columns
  and basic management. Secondary date/page-size controls are under More filters.
  [Administration and hooks](docs/developers/entries-admin.md). Answer editing UI is Pro.
- [Entry tables and PHP API](docs/developers/entries.md): validated entry creation,
  retrieval/filtering, partial answer edits with current validation and entry/form
  version checks, read/status updates, trash/restore and permanent deletion.
  Saved field removals confirm and erase affected entry values/index rows.

The Settings demo pages save demonstration values only. Working saved forms use
separate General, Confirmations and Notifications pages. Native
[frontend submissions and hooks](docs/developers/submissions.md) atomically save
validated entries, search indexes and durable task intents; confirmation is the
independent visitor response. Email uses WordPress/SMTP transport through immediate
background requests with cron recovery, or the site-wide During submission option.
Both retain honest handoff/unknown statuses and explicit protected recovery.
Logical Profiles and the builder remain unchanged by Notifications.

Database structure 4 directly installs four `logical_forms_` tables, including
`logical_forms_action_runs`. Form schema 3 and entry/index formats 1 remain current.
The [installation guide](docs/developers/database.md) explains current-schema
validation and one-time local preservation. No obsolete development converter or
read adapter is retained.

Start with [the continuation record](docs/internal/continuation.md) and the
[shared skeleton guide](</Users/Fitoussi/Documents/ChatGPT/WPGEO Development/PLUGIN-DEVELOPMENT-SKELETON.md>).
The earlier logical-forms.local experiment remains separate.

## Development

Current baseline: WordPress 6.5+, PHP 8.3+, namespace LogicalForms, constants
LFORMS_, prefix lforms and text domain logical-forms. Public release requirements
remain open.

```sh
composer install
composer --working-dir=tools install
npm ci
composer lint
composer phpcs
composer phpcompat
npm run build
```

Open logical-forms.code-workspace for named checks and asset build-on-save.
npm run watch includes the shared Settings sources. Root vendor/ owns runtime
autoloading; tools/vendor/ and node_modules/ contain development dependencies.
Tom Select is bundled into the Settings script, with dependency notices under
build/licenses/. No Composer runtime library was added for the demo.

[Test instructions](tests/README.md) cover WordPress integration and browser checks.
PHPUnit is configured but currently has no application cases; its empty run is
not the demonstration's acceptance evidence.

PHP formatting follows the shared workspace guide: nonempty arrays are multiline
with trailing commas; complete if/foreach blocks have separating blank lines.
The configured PHPCS rules enforce this for runtime PHP.


PHP style and development checks follow the maintained
[formatter guide](docs/internal/formatting.md). Use composer phpcbf to apply,
composer phpcs to check and composer format-tests for formatter regressions.
