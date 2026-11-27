# General form settings

## Contextual help metadata

`SettingsRegistry::register_screen()` / `register_action_screen()` and normal
tabs passed to `SettingsRegistry::register()` accept optional `help_links`.
Declare a list of arrays containing only translated `label` and absolute HTTPS
`url` strings. Omission defaults to an empty list. Invalid shapes, empty labels
and non-HTTPS destinations reject the registration through the existing schema
error path; no remote availability request is made.

```php
'help_links' => [
	[
		'label' => __( 'Set up post creation', 'logical-forms-create-posts' ),
		'url'   => 'https://logicalforms.io/docs/create-posts-addon/#setup',
	],
],
```

The shared heading renders links below its escaped plain-text description using
`Admin\HelpLinks`. Labels and URLs are escaped independently. External help opens
in a new tab with `noopener noreferrer` and a screen-reader announcement, retaining
the local draft. Links are presentation metadata: they do not become controls,
saved settings, field definitions or portable exports. Existing capabilities,
native Save/Test handlers and local navigation remain authoritative.

For specific action groups, use the documented
[group-help filter](actions.md#contextual-action-group-help). Field providers can
reuse their existing `render_builder_settings_footer(Controls $ui)` extension
point and call `HelpLinks::render()` there; this does not add a field setting or
change public form output. Core's CAPTCHA and File Upload providers do so.

## Existing settings workspace

General → Layout now provides [field text placement](text-placement.md) defaults
for descriptions, validation messages and applicable sub-labels. Per-field
Appearance overrides share the existing versioned settings APIs.

The first product settings page is available from each Forms row's **Settings**
link and the saved builder's Settings link. Its URL is
`admin.php?page=logical-forms-forms&form_id=ID&view=settings`. It currently contains
General, [Appearance](appearance.md), [Confirmations](actions.md) and [Notifications](notifications.md)
pages, backed by the shared Actions API. An integration can register its own
tab using the shared action settings editor.

Settings sidebar icons are presentation metadata owned by each registration.
Both `SettingsRegistry::register_action_screen()` / `register_screen()` and a new
tab declared through `SettingsRegistry::register()` accept an optional `icon`
CSS class string, such as `logical-forms-icon-user-plus`. Core escapes the classes,
renders a decorative icon beside the retained text label and owns its 20px sizing,
muted/selected color and spacing. Omitted icons use `logical-forms-icon-settings`;
extension classes remain supported. Core's built-in destinations own their icons.
The shared set includes `user-plus`, `user-update` and `file-plus` variants.

A native `select` declaration may opt into `searchable => true`. The shared
setting-control adapter mounts Tom Select without changing the field type, value,
native name or save route. It retains explicit empty options as selectable choices;
without JavaScript the native select remains usable. Other selects are unchanged.

Confirmations now has an ordered alternatives list and protected default fallback;
Notifications evaluates each enabled action independently. Both use bordered
horizontal rows with switches and icon commands, with Add in the shared header.
Their rule editors share the existing field condition modal and native Save, not
the full builder. See [conditional actions](actions.md#conditional-actions-and-confirmation-priority).

The November 4 action-page review keeps General's section layout: Confirmations
uses Details / Response; Notifications uses Details / Recipients / Sender /
Content, with CC and BCC visible under Recipients. Additional filtered provider
settings remain visible in Additional settings. Subject and redirect-query merge
tag buttons sit beside their labels with JS; native no-JS controls and copyable
tags retain normal document flow. Disabled cards say Disabled in their summary.
Existing provider validation, conditions, priority, hooks and native Save guards
are unchanged. The shared header alone shows receipt-verified save feedback.

The October 27 implementation now uses the reviewed minimal form-workspace header:
small Logical Forms identity linking back to Forms, current form name, ordinary
centered Build/Settings/Entries links, an outlined eye preview and compact teal Save button.
The larger product banner is hidden only on this page. The quiet sidebar starts
directly with General; its accessible navigation label remains. The November 2
design trial uses a pale warm-gray canvas and one white working panel with a thin
neutral border, 4px corners and no shadow. Section headings and thin dividers remain
inside it; the separate sidebar has no desktop vertical border. This applies only
to form General, Appearance, Confirmations and Notifications screens.
The shared product-owned `Admin/Forms/Header` template and
`assets/scss/form-header.scss` own the header also used by Build and contextual
Entries. General content styles remain in `assets/scss/form-settings.scss`. They intentionally
do not change the isolated Settings module, other admin screens or Logical Profiles.
The installed page is a working design-review surface, not a finalized global theme.

The November 4 [shared header](form-header.md) pass standardizes header primary
actions at 38px/4px across these pages and Build, with one saved-preview eye link.
The current form name opens a native form switcher, preserving the settings section.
Builder keeps its editable title beside a switcher chevron. Native links retain
existing unsaved-change prompts; action editors switch to the other form's list,
never a similarly numbered action. Header menus use charcoal links and a quiet
current-form background. No settings content or save lifecycle changes accompany
this shared presentation update.

The November 4 content consistency pass extends General's reviewed presentation
to Appearance, Confirmations and Notifications, retaining the sidebar and 1110px
outer / 1046px inner layout. Warm borders, white panels, 4px corners, 38px native
inputs/single selects, 500-weight labels and tighter section spacing match the
Forms/Entries management pages. General's title remains 27px/650 with its existing
line height. All four pages use `templates/admin/form-settings-heading.php` for
the escaped title/description and optional trusted title-action callback. The
action editors still own their existing enabled toggle, including its accessible
label, successful-control name and default-confirmation disabled state.

`assets/scss/form-settings.scss` owns this small shared content shell under
`logical-forms-form-settings-screen`; no parent page class or generic Settings framework
change is involved. Each page keeps its content template, native form, controller,
hooks and save lifecycle. Appearance retains its two-column controls/iframe layout
on wide screens, with their tops aligned; the iframe's frontend styling is isolated.
Appearance now uses a 300px settings column and compact native expandable groups
to leave more width for its preview. See [Appearance](appearance.md) for the
disclosure, validation and no-JS behavior.
Action cards, rich editors, merge tags and conditions keep their separate behavior.
The builder, other administration pages, frontend and Logical Profiles are outside
this presentation scope.

Form CSS classes is always visible under a normal CSS classes section; there is
no Advanced disclosure. The existing `advanced` section hook identifier stays
unchanged for extensions even though its title and presentation changed.

Non-builder headers retain the full-width warm background while their identity,
navigation and actions share the content's centered working width. Form Settings
uses a 1110px outer layout with 32px horizontal gutters, giving the header a
1046px inner width. The header's identity divider aligns with the sidebar column boundary
on desktop. The main column has no separate 760px cap; ordinary selects use the
same available width as text inputs. Global Settings
uses its 1100px content token. Entries lists/details now share the 1110px outer
layout and aligned header. Responsive gutters and the stacked mobile navigation
remain. Only Build renders the close X; the brand remains the return-to-Forms link.
These are product-owned styles, with no change to the builder's full-width header
or the shared Settings renderer.

Confirmations and Notifications list pages place their Add link in the header's
action area, using sentence case and a decorative plus: “+ Add confirmation” and
“+ Add notification”. Editors retain Save changes in that slot and the enabled
toggle beside their content title. Moving the links does not change their URLs,
permissions, native no-JS navigation or persistence behavior.

## Storage and defaults

The existing form record's `title`, `status` and `version` remain authoritative.
Form settings live in `definition.settings`, using native values. General edits
description, title/description visibility, honeypot protection, submission method and form CSS classes; submit-button settings
are edited in the builder and remain available through the same PHP APIs:

| Key | Default | Validation/behavior |
| --- | --- | --- |
| description | Empty string | Plain multiline text, up to 10,000 characters; escaped on output. |
| show_title | true | Boolean; a hidden visual title still names the form accessibly. |
| show_description | true | Boolean; empty descriptions emit no paragraph. |
| honeypot | true | Native boolean; General → Spam protection. Controls both hidden-trap output and server enforcement. Signed browser credentials stay required when disabled. |
| require_login | false | General → Access; requires an authenticated WordPress user for public rendering, navigation, browser uploads and final submission. Any logged-in role may use it. |
| login_message | Please log in to use this form. | Plain multiline text, at most 1,000 characters. Blank uses the default. A WordPress login link returns to the containing page. |
| submission_method | ajax | General → Submission: `ajax` (AJAX), `reload` (Page reload), or `js` (JS navigation). JS navigation validates/changes pages locally, then submits through native POST; the other modes validate each Next through PHP. No-JS uses native POST in every mode. Existing local records are not rewritten merely to apply the default. |
| submit_label | Submit | Nonempty plain text, up to 255 characters. Existing saved labels are retained. |
| processing_label | Sending… | Nonempty plain text, up to 255 characters. Pending submission feedback. |
| button_span | 0 | Native integer. Auto (0) fits the label. Full width (12) fills the form. |
| button_alignment | left | Closed choice: left, center or right; physical alignment in builder, public form and saved Preview. |
| form_class | Empty string | WordPress-compatible HTML class tokens separated by whitespace, up to 1,024 characters. No arbitrary CSS. |
| button_class | Empty string | Same class contract, applied to the submit/preview button. |

`Forms/Settings.php` owns defaults and validation; administration reuses
`Admin/Dashboard/UI/Controls`. Defaults are applied to new form input and partial
settings commands before writing. Saved optional presentation settings use current
defaults when read/rendered; adding a new option does not invalidate an existing
definition or rewrite its stored row. Obsolete document formats still have no
runtime compatibility adapter. Form schema 4 includes the Actions
collection and field conditional groups; the action-runs table is the fourth
table (current database version 5).
The three preexisting local development forms were updated once to store
`honeypot: true`, retaining their edit versions and entry values. There is no
runtime migration, old-key adapter or missing-setting repair path.

Inactive forms stop public rendering/submission under the existing workflow.
Their entries remain stored and saved Preview remains available to administrators.
Trashed forms must be restored before General Settings can be edited.
See [login-required forms](login-required.md) for the shared public access boundary,
session expiry, no-cache behavior, API permissions and notice filter.

## PHP API

Server-side PHP can read resolved form settings on logged-out requests.
`get_form_settings()` uses the same saved configuration as `get_form()` and
applies the shared defaults. Both require ready storage.

```php
$settings = \LogicalForms\API::get_form_settings( 47 );
```

Returns `id`, `version`, `title`, `status` and resolved `settings`, or `WP_Error`.
Writes require `manage_options` and the held version:

```php
$saved = \LogicalForms\API::update_form_settings(
	47,
	[
		'title' => 'Contact us',
		'settings' => [
			'description' => 'How can we help?',
			'submit_label' => 'Send message',
			'show_title' => false,
		],
	],
	$settings['version']
);
```

Returns the **complete saved form** or `WP_Error`. Patches allow title, active/inactive
status and partial native settings. Unknown keys, invalid types and stale versions
fail without writing. Unspecified settings, fields, layout and allocation counters
are retained. All changes pass through the existing validated/versioned form writer;
canonical no-ops retain their version. Existing builder/full-definition writes use
the same settings validator and retain these settings.

PHP callers pass actual booleans. Only the native administration adapter converts
explicit `0`/`1` checkbox strings. These APIs do not create entries, send email,
dispatch Actions or replay submission hooks. General Settings does not add a REST
route or autosave.

## Native administration and guards

[Pagination](multi-page.md) is edited only through the fixed first-page builder
header. Its form-owned storage and settings API remain available. General,
Confirmations and Notifications have no duplicate Pagination page or menu item;
the native pagination-specific POST handler is removed. General saves preserve
the optional `pagination` block through the same partial-merge writer.

`Admin/Forms/Settings/FormSettings.php` owns load, POST parsing, assets and rendering.
`Admin/Forms/Workspace.php` selects the Forms list, builder or settings screen and
uses the selected screen for both load and render. The Dashboard supplies the
shared controls and presentation shell.
The native page patches only `description`, `show_title`, `show_description`, `honeypot`, `submission_method` and
`form_class`, plus root title/status. Button values are neither displayed nor
resubmitted as hidden inputs. Unsupported page keys (including button settings)
are rejected; the underlying settings API continues accepting all documented keys.
A General save preserves builder values and the complete Actions collection
through the existing partial-merge writer.
Older open General pages must reload after this UI change.

The POST verifies capability, URL/submitted form identity, the form-specific
`lforms_general:ID` nonce, the held version, complete native control set and final
completion sentinel. A successful save redirects with HTTP 303. A short-lived,
user/form/version-bound receipt supplies verified saved feedback; it contains no
field values or settings. Refreshing the resulting page does not repeat the write.

Validation/conflicts retain submitted controls **and their original held version**.
A stale editor cannot silently fetch a new version and overwrite current data.
The reload link discards the failed draft explicitly. CSS class errors appear
beside the always-visible control. General has no persistent clean-state message;
edits show an Unsaved changes badge, and returning to the original values clears
it. Native Save shows a decorative spinner and Saving label, disables only while
submitting, then displays receipt-verified Changes saved for three seconds before
clearing it. Errors retain Unsaved changes and the held version. The existing
cancelable events, leave-page prompt and pageshow reset remain. Appearance and the
Confirmation/Notification editors now share this same header feedback through the
small [presentation helper](form-header.md#save-feedback), while retaining their
own validation, rich-editor synchronization and native save handlers. No-JS uses the same protected POST and
receipt; its success message remains visible without a JavaScript timer.

Preview opens the last saved form in a separate protected tab. Unsaved settings
are not transmitted to Preview. Only currently implemented navigation is shown;
the implemented Confirmations page is a sibling of General. Notifications and
Integrations placeholders are not shipped as dead links.

## Frontend behavior

The public projection allowlists only native presentation settings; unrelated/private
configuration is not exposed to field providers. Public and saved Preview share the
renderer. Description text is escaped; class tokens are validated and attribute-escaped.
Hiding the visual form title retains a visually hidden heading and `aria-labelledby`.

`assets/js/frontend.js` progressively changes button text during a native submit,
marks the form busy and prevents repeated clicks. It respects another listener's
cancellation, leaves request verification/value validation on PHP and resets on
back/forward restoration. It does not convert submission transport to AJAX. Server
validation errors rerender a usable form. Standalone Preview submits the saved
active form using the configured method.

## Extension points

### Register per-form Settings

To register site and form settings together, use the [Add-On API](settings.md#register-an-add-on).

Attach a named callback to `logical_forms_register_form_settings` before
WordPress `init`. Inside the callback, call
`\LogicalForms\Forms\SettingsRegistry::register( $owner, $tabs, $capability )`.
Use a stable prefixed owner and unique, prefixed setting keys across the form
settings registry. Keys use lowercase letters, digits and underscores, starting
with a letter. Registration returns `true` or `WP_Error`.

A field rendered with the shared Settings UI controls can declare
`show_when_checked` with the key of a toggle in the same section and owner.
This changes visibility only. Values still submit and receive server validation,
and controls with validation errors stay visible so the owner can correct them.

Use `SettingsRegistry::register_screen( $slug, $screen )` on the same hook
when a tab edits a collection or needs its own commands. Pass a `title` and
a `render` callable, with optional `description`, `position`,
`header_actions` and `capability` (default `manage_options`). The renderer receives the saved
form and shared Settings UI controls inside the regular Form Settings shell.
It owns its forms, command permissions, nonces and save requests. Use the
protected Actions API for integration actions. Screen tabs do not accept
declarative field sections.

The optional `header_actions` callable receives the saved form array and
renders controls after Preview and Embed. For a primary link, use the
`logical-forms-general-save` class and escape the URL and label. The callback
decides which controls to render in the list and editor. Registering an action
provider does not automatically add a button.

For an integration action, use the [shared action settings editor](actions.md#integration-settings-editor).
Register its tab explicitly to get the list, header button and editor. Use
`register_screen()` for a screen that needs to own its commands and markup.

To contribute controls through a filter, return tab declarations keyed by
owner from `logical_forms_form_settings_declarations`. Core calls the filter
once during `init` after direct registration. Its optional second argument
contains the core and directly registered tabs for reference. An existing
owner's contribution uses that owner's capability. A filter-only owner uses
`manage_options`. Each owner's contribution is validated as a unit.

```php
function acme_form_settings( array $declarations ): array {
	$declarations['acme_forms']['general']['sections']['display']['fields']['acme_show_reference'] = [
		'label'      => __( 'Show reference', 'acme' ),
		'type'       => 'toggle',
		'value_type' => 'boolean',
		'default'    => false,
		'priority'   => 30,
	];

	return $declarations;
}

add_filter( 'logical_forms_form_settings_declarations', 'acme_form_settings' );
```

- A new tab declares a translated `title`, optional `description` and
  `position`, and a keyed `sections` map. Core tabs use positions 10, 20,
  30 and 40. Other tabs default to 50.
- A new section declares a translated `title`, optional integer `priority`,
  and a keyed `fields` map. General accepts new sections and fields in its
  existing sections (`details`, `display`, `layout`, `access`, `spam`,
  `submission` and `css`). For an existing tab supply only `sections`. For
  an existing section supply only `fields`.
- Fields use the [shared settings controls](settings.md#reusable-controls),
  including registered custom controls. Declare the label, control type, native
  value type, and a valid default. Section and field priorities default to 50.
  Lower values appear first. Ties keep declaration order.

The standalone Geolocation example adds a control and a section to General
through the filter and registers its dedicated tab through `register()`.
The shared tab template renders the fields with SettingsUI and
saves through the versioned form writer with a tab-specific nonce. General uses
the same renderer. Appearance uses a dedicated editor.
Confirmations and Notifications use the shared action settings editor with
their response and email controls.
The owner capability defaults to `manage_options` and gates access to
the owner's controls, newly registered tabs, and writes. The Forms management
capability still governs access to complete definitions and exports.

The stored path is `definition.settings[slug][key]`. Use a stable, prefixed
group slug. Core form setting keys are reserved. Moving a control between
sections or tabs preserves its value when the slug and key stay the same.
`SettingsRegistry::register()` accepts an optional fourth argument for
validating the complete native group. Return `true` or a `WP_Error`.
Use error data `[ 'fields' => [ $key => $message ] ]` to highlight the relevant
controls in the native settings editor.
`SettingsRegistry::values( $slug, $form )` reads effective values through the active
schema and fills defaults for a form without saved values. It returns a
`WP_Error` if the provider is unavailable or the stored data fails the current
schema. To write from PHP, pass
`[ 'settings' => [ $slug => $values ] ]` to
`API::update_form_settings()` with the held version. Supply the complete
values for the group you are editing. Omitted groups survive both settings
patches and full definition saves. A group without an active registration
cannot be changed on an existing form. Reads, writes and form transfers
require the flat settings structure.

### Public form availability

`logical_forms_check_availability` receives the current decision and the full
saved form. Registered providers can return a `WP_Error` with code
`logical_forms_form_closed`, a visitor-safe message and HTTP status 409 to
close the form. The same decision runs on public reads and under the form lock
before a new browser entry is inserted. A callback should only read state.
Existing successfully accepted requests can replay their receipt, and protected
entry management uses its own access path.

Pro registers the `lforms_availability` settings group. Opening and closing
times are UTC strings in `YYYY-MM-DDTHH:MM:SSZ` format, with an empty string
for an optional boundary. The native editor converts them to and from the
WordPress site timezone. The cap is a positive whole number stored as a
decimal string. Each toggle hides its dependent controls while off and keeps
their values in the settings form. Core preserves the group and displays only
the locked toggles when Pro is inactive. Public availability then follows the
core access rules.

These settings are portable configuration. They travel with protected form
exports and stay recoverable while the add-on is absent. Import validates
registered schemas and retains bounded JSON data for unavailable providers.
Use the validated accessor before consuming imported data. Keep provider
credentials in the extension's site configuration. The visitor form projection
omits extension settings.

- `logical_forms_form_settings_validation($valid, $patch, $current_form)` is a filter
  called by the settings patch API. Return true or `WP_Error`. Other output or a
  thrown exception fails closed. It is a veto seam, not permission to skip native
  validation/version checks. The existing `logical_forms_form_before_save` and
  postcommit `logical_forms_form_updated` hooks remain authoritative for all writers.
- `logical_forms_form_settings_before($form, $ui)` and
  `logical_forms_form_settings_after($form, $ui)` are trusted page render actions.
- `logical_forms_form_settings_section_before($section, $form, $ui)` and
  `logical_forms_form_settings_section_after($section, $form, $ui)` wrap
  rendered General sections. Escape output from these actions. Use the registry
  to add persisted settings.

Bubbling JS events originate on `[data-general-settings]`:

- `logicalforms:settings.ready`
- `logicalforms:settings.change`, with native control name and dirty boolean
- `logicalforms:settings.save.before`, cancelable before native submission
- `logicalforms:settings.saved`, only on the verified receipt response, with version
- `logicalforms:settings.save.failed`, on a returned validation/conflict response

All include `formId`, `section` (the current tab slug) and the form `element`. Observe them on
`document` before the page script executes to receive initial lifecycle events.
Saved payloads contain no nonce, field values or provider credentials. A JS cancellation
does not replace server authorization.

### Dynamic select choices

For an optional per-form `select`, declare a `choices_callback` in place of
`options`. Use `value_type` of `integer` with a default of `0`, or `string`
with a default of `''`. Logical Forms adds that neutral choice. The provider
returns a map of values to string labels and may return an empty array. Keep
the callback read-only. Logical Forms can call it during rendering, validation
and reads of effective settings.

Use the optional `empty_option_label` to give the neutral choice a custom
nonempty text label, with or without available choices. When omitted, Logical
Forms displays **None** if choices are available or **No choices available**
if the list is empty.

```php
'geo_example_form_geocoder' => [
	'type'               => 'select',
	'value_type'         => 'integer',
	'label'              => __( 'Connected geocoder', 'logical-forms-geolocation-example' ),
	'default'            => 0,
	'empty_option_label' => __( 'No geocoder', 'logical-forms-geolocation-example' ),
	'choices_callback'   => [ self::class, 'geocoder_choices' ],
],
```

The callback receives a form array. Use `$form['definition']['fields']`
to decide which fields qualify. On a definition write, the callback receives
the candidate's normalized fields and layout, including when importing a new
form whose ID is still `0`. The Geolocation example returns Geocoder field IDs
and their labels.

Logical Forms verifies membership in PHP when the control is submitted and
when new or changed values pass through the form writer. An empty list can
be saved with the neutral value. If a field is removed, its stored ID is
retained and the editor marks it unavailable.
To save that control again, clear it or select an available value. Unrelated
form edits preserve the stored ID. The validated `SettingsRegistry::values()`
accessor returns a keyed `WP_Error` while the selection is unavailable.

## Acceptance

The disposable `tests/integration/form-settings.php` harness covers defaults,
partial merges, preservation, stale versions, invalid native data, class tokens,
current rendering, Preview, native request guards, permission checks, extension
vetoes and rejection of incomplete stored settings. It leaves one recorded browser fixture under the ignored
`.cache/form-settings-fixture.json`; cleanup mode removes only that fixture's
form/entries/index rows and its page. Existing form/frontend/submission regression
harnesses also exercise the changed shared paths. See tests/README.md.


## Builder submit component

The working builder displays one selectable submit button after its field rows,
only while at least one field exists. Field rows and the button container fill the
available canvas width with matching inner alignment; the sidebar remains separate. Click it or focus it and press Enter/Space
to replace Add fields with Button options. The sidebar edits `submit_label`,
`processing_label`, `button_alignment` and `button_class` in the
same `definition.settings` used here. There is no second button object, field ID,
field value value or allocation request. The button cannot be dragged, duplicated or
deleted; it stays at the end of the form for this milestone.

Changes update the canvas immediately and participate in the existing dirty state,
Undo, guarded full-form PUT, server validation, retry and held-version conflict flow.
The builder retains invalid input with associated inline errors and reopens its
saved values. General Settings leaves those button values out of its partial patch.
Two open editors retain their original held versions, so saving one makes the other stale. They do not
silently synchronize or overwrite each other's unsaved drafts.

The builder defaults to left alignment and Auto width. Submit options also
offer Full width. Public forms and saved Preview use the same settings.
On multipage forms, Full width puts Submit on its own line when Previous is
visible. Processing text is
shown during native frontend and active Preview submission, not
while editing the builder. Custom button CSS classes apply to the frontend/Preview;
the admin canvas keeps its product-owned preview styling.

Builder controls use the unchanged shared Controls API. The existing Forms settings
validator owns the alignment enum allowlist. No new endpoint, table, schema version,
submit-button field provider, image-button option or conditional behavior is
introduced. The subsequent grid milestone adds only layout spans and edge sizing. See [builder JavaScript](builder-javascript.md#submit-button-component)
for component-specific hooks, which do not impersonate field lifecycle events.

## Separate action pages

General, Confirmations and [Notifications](notifications.md) are sibling sections
in the quiet settings sidebar. General does not own Email data or send mail.
Notifications uses the shared versioned Actions API and the existing controls;
its task/queue logic stays outside the page and shared Settings framework.
