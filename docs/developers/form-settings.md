# General form settings

The first product settings page is available from each Forms row's **Settings**
link and the saved builder's Settings link. Its URL is
`admin.php?page=logical-forms-forms&form_id=ID&view=settings`. It currently contains
General and the separate [Visual/Code Confirmations editor](actions.md), backed by the shared
Actions API. Notifications and Integrations remain later milestones.

The October 27 implementation now uses the reviewed minimal form-workspace header:
small Logical Forms identity linking back to Forms, current form name, ordinary
centered Build/Settings/Entries links, text Preview action and rounded orange Save button.
The larger product banner is hidden only on this page. The quiet sidebar starts
directly with General; its accessible navigation label remains. Content uses a
flat white surface with section headings and thin dividers, without an enclosing card.
The shared product-owned `Admin/FormHeader` template and
`assets/scss/form-header.scss` own the header also used by Build and contextual
Entries. General content styles remain in `assets/scss/form-settings.scss`. They intentionally
do not change the isolated Settings module, other admin screens or Logical Profiles.
The installed page is a working design-review surface, not a finalized global theme.

## Storage and defaults

The existing form record's `title`, `status` and `version` remain authoritative.
Form settings live in `definition.settings`, using native values. General edits
only description, title/description visibility and form CSS classes; submit settings
are edited in the builder and remain available through the same PHP APIs:

| Key | Default | Validation/behavior |
| --- | --- | --- |
| description | Empty string | Plain multiline text, up to 10,000 characters; escaped on output. |
| show_title | true | Boolean; a hidden visual title still names the form accessibly. |
| show_description | true | Boolean; empty descriptions emit no paragraph. |
| submit_label | Submit | Nonempty plain text, up to 255 characters. Existing saved labels are retained. |
| processing_label | Sending… | Nonempty plain text, up to 255 characters. Native POST enhancement only. |
| button_span | 0 | Native integer: zero for natural width or 3–12 columns. Edited by the builder edge; retained by General Settings. |
| button_alignment | left | Closed choice: left, center or right; physical alignment in builder, public form and saved Preview. |
| form_class | Empty string | WordPress-compatible HTML class tokens separated by whitespace, up to 1,024 characters. No arbitrary CSS. |
| button_class | Empty string | Same class contract, applied to the submit/preview button. |

`Forms/Settings.php` owns defaults and validation; administration reuses
`Admin/Settings/UI/Controls`. Defaults are applied to new form input and partial
settings commands before writing. Stored definitions contain all current settings;
reads do not fill missing legacy settings. Form schema 3 includes the Actions
collection; three tables and database version 4 remain unchanged.

Inactive forms stop public rendering/submission under the existing workflow.
Their entries remain stored and saved Preview remains available to administrators.
Trashed forms must be restored before General Settings can be edited.

## PHP API

Management methods require `manage_options` and ready storage, as other Forms APIs do.

```php
$settings = \LogicalForms\API::get_form_settings( 47 );
```

Returns `id`, `version`, `title`, `status` and resolved `settings`, or `WP_Error`.
The held version must accompany a write:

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

`Admin/FormSettings.php` owns load, POST parsing, assets and rendering. The shell
routes this subview without adding product business logic to reusable Settings/.
The native page patches only `description`, `show_title`, `show_description` and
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
answers or settings. Refreshing the resulting page does not repeat the write.

Validation/conflicts retain submitted controls **and their original held version**.
A stale editor cannot silently fetch a new version and overwrite current data.
The reload link discards the failed draft explicitly. Errors in Advanced open that
section. JavaScript adds unsaved/busy feedback and a native leave-page prompt;
the form and server validation remain functional without JavaScript.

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
cancellation, leaves request verification/answer validation on PHP and resets on
back/forward restoration. It does not convert submission transport to AJAX. Server
validation errors rerender a usable form; Preview is always non-submitting.

## Extension points

- `logical_forms_form_settings_validation($valid, $patch, $current_form)` is a filter
  called by the settings patch API. Return true or `WP_Error`. Other output or a
  thrown exception fails closed. It is a veto seam, not permission to skip native
  validation/version checks. The existing `logical_forms_form_before_save` and
  postcommit `logical_forms_form_updated` hooks remain authoritative for all writers.
- `logical_forms_form_settings_before($form, $ui)` and
  `logical_forms_form_settings_after($form, $ui)` are trusted page render actions.
- `logical_forms_form_settings_section_before($section, $form, $ui)` and
  `logical_forms_form_settings_section_after($section, $form, $ui)` wrap details,
  display and advanced. Output must be escaped by the extension. These
  render slots do not register additional persisted settings keys.

Bubbling JS events originate on `[data-general-settings]`:

- `logicalforms:settings.ready`
- `logicalforms:settings.change`, with native control name and dirty boolean
- `logicalforms:settings.save.before`, cancelable before native submission
- `logicalforms:settings.saved`, only on the verified receipt response, with version
- `logicalforms:settings.save.failed`, on a returned validation/conflict response

All include `formId`, `section: 'general'` and the form `element`. Observe them on
`document` before the page script executes to receive initial lifecycle events.
Saved payloads contain no nonce, answers or provider credentials. A JS cancellation
does not replace server authorization.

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
answer value or allocation request. The button cannot be dragged, duplicated or
deleted; it stays at the end of the form for this milestone.

Changes update the canvas immediately and participate in the existing dirty state,
Undo, guarded full-form PUT, server validation, retry and held-version conflict flow.
The builder retains invalid input with associated inline errors and reopens its
saved values. General Settings leaves those button values out of its partial patch.
Two open editors retain their original held versions, so saving one makes the other stale. They do not
silently synchronize or overwrite each other's unsaved drafts.

Alignment has an additive left default, preserving older forms. The builder owns
its editing control. Button width defaults to automatic;
the subsequent [grid milestone](grid.md) now adds edge resizing with button_span,
without a separate width dropdown. Public
forms and saved Preview apply the same closed alignment classes; Preview remains
non-submitting. Processing text is shown during native frontend submission, not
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
