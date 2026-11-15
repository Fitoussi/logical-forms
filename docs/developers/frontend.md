# Frontend renderer, Preview and Paragraph

[Field text placement](text-placement.md) shares form defaults and field overrides
across PHP, local previews and JS/AJAX errors while preserving associations and
the mounted-control contract.

[Dynamic prefill](prefill.md) resolves initial URL/embed/current-user values through
the configured Field API before conditions and initial page eligibility. Recovered
browser values, including intentional blanks, bypass population. The optional
second `API::render_form()` argument is a parameter-name map; entry APIs retain
their field-ID value maps. No personalized values enter shared localized metadata.

[Multi-page navigation](multi-page.md) retains every page's real markup, validates
the current page on Next and all eligible fields on final Submit. Navigation hiding
does not clear or disable values; conditional page exclusion remains independent.

[Shared validation](validation.md) documents Text/Paragraph character limits,
custom Required/invalid feedback and submit-first browser timing. PHP remains
authoritative, including no-JS POSTs. Email repeats keep immediate feedback;
Date/Time keep their component validator. The frontend bundle declares jQuery.

[Section groups](section-groups.md) render child rows through the normal Field
pipeline, retaining flat input names, IDs and values with inherited conditions.

[Content and Hidden](content-hidden.md) reuse field/grid/markup hooks. Content
renders restricted presentation HTML without an input name or public label;
Hidden renders a native hidden input without visible label/control presentation.
Neither changes predictable form/field IDs. Content supports conditional display
without becoming a value source. Hidden remains a normal string source/value.

[Date and Time](date-time.md) offer automatically enhanced picker inputs or native
components: Date dropdowns and Time hour/minute inputs, with AM/PM in 12-hour mode.
Raw component maps normalize to the same canonical scalar storage. PHP validates
both JavaScript and no-JavaScript submissions. Initial editing stays quiet; submit
attempts reveal errors that clear as corrected. Picker/reset behavior stays scoped
to the actual form root. Hidden controls receive no picker; Internal renders none.

[Static visibility](visibility.md) hides Hidden wrappers with native attributes
while retaining successful typed controls. Internal fields render no public
markup/configured defaults, even for an administrator. Build cards stay editable;
saved Preview follows public presentation.

[Email confirmation](email.md) optionally renders a repeated address, side by side
on desktop and stacked on narrow screens. Scoped JS and PHP enforce matching;
only the primary belongs to the field-value map and stored entry.

[Phone and Website](phone-url.md) render native tel/url controls with their
autocomplete defaults. The per-form URL change handler supplies immediate HTTPS
feedback; the existing novalidate/PHP flow accepts shorthand without JavaScript.
US Phone adds local as-you-type formatting with country-prefix/extension support;
international input is unchanged. No hidden Phone transport, external phone
library or destination lookup is used. PHP/no-JS validation remains authoritative.

Shared field presentation settings add wrapper `css_class`, accessible
`hide_label`, static initial defaults, native autocomplete and Paragraph `rows`.
Hide label adds `logical-forms-label-hidden`; CSS visually clips the direct
label/legend without removing it or adding `aria-hidden`. The optional internal
admin label is not rendered as visitor text. Defaults are used only for initial
display; submitted blanks/missing controls still follow ordinary validation.
Paragraph rows remain a native attribute so themes/custom CSS can size textareas.

[Conditional field logic](conditions.md) runs on the actual form or saved Preview
root. Conditionally inactive controls are cleared/disabled; row starts transfer
while widths stay unchanged. Without JS, static Hidden/Internal modes still
apply; conditionally configured public fields render, with PHP applying current
conditions. Enhanced controls initialize before initial hiding. Compact public
field/source metadata and enabled Next-button groups are localized once in
`logicalFormsConditions`, keyed by form ID; `data-conditions` is only an activation
marker. An owner editor identifies its own metadata with `data-condition-key`.
Repeated roots clone their state. Private Actions remain server-side.

[Shared validation](validation.md) likewise uses an empty `data-validation` marker
and one localized `logicalFormsValidation` map with common defaults and per-form,
per-field overrides. Native constraints and provider-specific input attributes
remain in markup; unused bounds and repeated default messages are omitted.

The renderer also supports [Name and structured values](name.md): a semantic
fieldset with enabled, ordered named inputs, per-input descriptions/validation,
predictable IDs and native `logical_forms[fields][ID][part]` transport. Existing
layout classes, saved Preview and public rendering filters apply unchanged.

## Render an authorized owner edit

Front-end Editing calls `Renderer::render_entry_edit( $model, $edit )` after
authorizing the owner and preparing an approved draft. It supplies the public
form snapshot, resolved visibility, editable field IDs, and a read-only field
renderer. The same renderer builds the pages, progress, Sections and field
controls. The extension supplies the form action, Cancel link and hidden
request controls and handles navigation and saving. Navigation requests carry
the draft to the next render. The entry update API authorizes the final save.
The `owner_entry_edit` rendering context is available to markup and asset hooks.

October 27, 2026. Saved-form rendering and the first native submission milestone
on gmwdev.local. See the [submission flow and hooks](submissions.md).
The [local shortcode demo](http://gmwdev.local/logical-forms-frontend-demo/) embeds
[Contact us — frontend demo](http://gmwdev.local/wp-admin/admin.php?page=logical-forms-forms&form_id=13).
The preexisting review form #7 was not a test target; its latest saved edits were retained.

## Use a saved form

Place this shortcode in a WordPress page, post or shortcode-capable location:

```text
[logical_forms id="13"]
```

Shortcodes render **active** saved forms for visitors. Inactive, trashed, missing
or invalid forms do not expose their fields; the shortcode returns a generic
unavailable notice. Invalid/missing shortcode ID syntax returns no markup.
Unknown shortcode attributes are ignored through WordPress shortcode_atts.

On the native public POST path, the
`logical_forms_handle_native_submission` filter lets an extension decline
core processing for a request it handles itself. The default is `true`.
The extension owns authorization, validation and output for requests it takes.
Saved Preview and REST submissions use their own handlers.

New forms default to active. Existing forms retain their saved status; inactive
forms, duplicates and restored forms are not activated by this default change.
To activate an existing form through the current administrative API:

```php
use LogicalForms\API;

$form = API::get_form( $form_id );

if ( is_wp_error( $form ) ) {
	return;
}

$active = API::update_form( $form_id, [
	'status' => 'active',
], $form['version'] );

if ( is_wp_error( $active ) ) {
	return;
}
```

This uses the existing capability and held-version checks. There is no automatic
activation on Save and no new status/settings UI in this milestone. Deactivation
through the same API immediately prevents subsequent public render requests;
third-party page caches can still hold earlier HTML and must be invalidated by
that cache's normal workflow. No cache integration is claimed here.

The builder's Preview link opens the **last saved version** in a separate tab.
Its accessible label and title identify that behavior; the preview header says
Saved version. Save changes before previewing them. The standalone Preview
requires `manage_options` and a form-bound nonce, sends no-cache/noindex
headers and excludes trash. Active forms that can accept submissions use their
saved submission method. Inactive forms and the Appearance iframe are read-only.
A copied URL still requires an authorized WordPress session.

## Public PHP rendering API

```php
use LogicalForms\API;

$html = API::render_form( $form_id );

if ( is_wp_error( $html ) ) {
	// Choose the appropriate unavailable state for this rendering location.
	return;
}

echo $html; // Shared renderer escapes data; registered providers own their HTML.
```

Call after field registration, normally init priority 20 or later. This method
returns HTML or WP_Error and enqueues the frontend stylesheet. It does not echo,
create a form or directly process field values. The separately registered verified
HTTP submission handler saves accepted entries; no mail is sent. It uses an active-only
public read boundary, so administrative capability is not required to render an
active form. Management get/query/create/update and field-instance methods retain
their existing manage_options requirement; management REST routes remain private.
There is no public JSON definition or REST submission endpoint in this pass.

`Forms::get_public_object()` provides a [configured Form](forms.md#configured-form-objects)
for public rendering. It filters active
status in SQL before decoding, checks the stored definition format and projects
only id, version, title, fields, layout and the allowlisted native presentation
settings described in [General Settings](form-settings.md).
Administrative metadata and unrelated form settings are excluded. Private preview
first uses the protected Forms::get_object() path, then passes the same bounded context
to the common markup renderer. Field extensions receive that context through the
existing logical_forms_field_attributes filter, rendering filters below and their
render methods. The public settings include the native honeypot boolean.

### Unavailable field providers

Public embeds and Saved Preview omit fields whose types are unregistered for
the current request, including required fields. Navigation, upload staging,
validation and submission use the same available fields and layout. An
unavailable Page Break joins its adjoining pages. A rule that references an
unavailable field follows the normal missing-source behavior and does not match.

Saved Preview explains the omission. The saved definition and existing entries
are retained, and reactivating the provider restores the fields.

## Rendering and styles

Renderer owns translating `layout.rows[].spans` and saved row boundaries into
`logical-forms-span-N` / `logical-forms-row-start` classes. It passes those classes
to Field through `context['wrapper_attributes']`; no grid-specific Field setting
or render argument is involved. Storage, builder resizing and form loading stay
unchanged. No additional wrappers, inline layout styles or spacers are needed.

[Frontend/Renderer](../../src/Frontend/Renderer.php) composes saved rows in their
explicit order and calls the existing Field::render for each field. No second
field switch or provider registry determines frontend HTML. A missing/invalid
provider fails the whole render rather than quietly dropping a required field.
The PHP API returns its error; the public shortcode presents a generic notice.
Unreadable/future saved formats are retained, never replaced with defaults.

Frontend IDs derive from saved form and field IDs, as documented below.
Labels and descriptions keep the shared Field API associations, and ordinary
controls remain usable by keyboard. Standalone Preview and the shortcode
share field markup and submission behavior for active forms. Their surrounding
page/theme typography can differ. These checks are not a formal accessibility audit.

Frontend styles live in assets/scss/frontend.scss and build/css/frontend.min.css,
separate from Settings/UI and admin styling. The logical-forms component inherits
surrounding typography/color, gives controls predictable spacing/focus states, and
uses saved twelve-column spans and explicit row/column positions. At viewport
widths up to 640px, fields stack in saved order in one column. Styles do not target other plugins' controls or ordinary theme
wrappers. The stylesheet is enqueued once per request; ordinary shortcode posts
are detected early, while dynamic/PHP render calls also enqueue it. Hosts must run
the normal WordPress head/footer style lifecycle. Arbitrary late insertion after
those hooks and cached/theme-specific render systems are not separately accepted.

The [form asset hook](settings.md#direct-asset-hooks) runs after the renderer
queues assets for the public form or saved Preview. Use it to load scripts and
styles based on which fields the form uses.

Dropdown and Multi-select may enable the provider-owned Enhanced control setting.
It uses locally bundled Tom Select search and retains the native select for POST
transport and no-JavaScript fallback. The separate enhancement script is loaded
only when an opted-in select is rendered, once for repeated instances. It defaults
on for Multi-select and off for Dropdown. Single Dropdown closes after selection;
Multi-select stays open. See the [choices contract](choices.md#multi-select-and-enhanced-control).

The private Preview document has its own scoped header/canvas styles and clears
that document's theme sidebar pseudo-elements/admin-toolbar margin. Those resets
do not run on ordinary shortcode pages. It calls the normal WordPress head/footer
hooks and works without JavaScript, as does shortcode rendering.

## Rendering extension filters

These trusted PHP filters customize public output and saved Preview. They do not
run on `builder_preview`, whose editing bindings remain owned by the builder.
They do not filter confirmation messages; Actions owns those response descriptors.

| Filter | Arguments | Result |
| --- | --- | --- |
| `logical_forms_field_wrapper_attributes` | `$attributes, $field, $form, $context` | Wrapper HTML attribute array before serialization. |
| `logical_forms_field_markup` | `$html, $field, $value, $form, $context` | Completed field HTML or `WP_Error`. |
| `logical_forms_form_markup` | `$html, $form, $context` | Completed form/Preview region HTML or `WP_Error`, before enhancement detection and asset enqueue. |

`$field` is the existing native field array, not a configured object; its numeric
ID is in `$context['field_id']` when rendered by Renderer (the configured object ID
is also represented by the wrapper's `data-field-id`). Renderer context
includes `field_id`, `id_prefix`, `surface: frontend`, `initial`, `preview`, `read_only`,
`error`, public `form` and `wrapper_attributes`. `preview` identifies the private
rendering surface. Use `read_only` to suppress features that need a working form.
The form-level context is `[ 'preview' => bool ]`.
`$form` is the public projection: ID/version/title, fields/layout and native form
settings, without private Actions/Email configuration or administrative metadata.
Standalone Field renders may have an empty form/context.

Wrapper attributes use the Field attribute serializer: scalar safe attributes and
`data-*`/`aria-*` values are escaped; inline styles and event handlers are ignored.
Core field/type classes, wrapper ID and `data-field-id` are retained after the
wrapper filter. Layout classes may be changed by an extension. Final markup
filters deliberately allow replacement HTML: extension authors own escaping,
control names, labels/ARIA associations, hidden verification controls and usability
of their replacement. Exceptions or invalid result shapes return `WP_Error`.

```php
/**
 * Add contact form layout metadata without changing saved field settings.
 *
 * @param array $attributes Wrapper attributes.
 * @param array $field      Native field configuration.
 * @param array $form       Public form configuration.
 * @param array $context    Render context.
 *
 * @return array Wrapper attributes.
 */
function acme_form_columns( $attributes, $field, $form, $context ) {
	if ( 47 === ( $form['id'] ?? null ) ) {
		$attributes['class'] .= ' acme-column';
		$attributes['data-layout'] = 'contact';
	}

	return $attributes;
}

add_filter( 'logical_forms_field_wrapper_attributes', 'acme_form_columns', 10, 4 );
```

This provides markup extension points without a template override loader or
persisting render-time classes into field settings.

## Paragraph provider and builder connection

[Paragraph](../../src/Fields/Paragraph.php) extends Text and declares
its identity/default label, multiline normalization and textarea markup. It uses
the same Label, Help text, Required and Placeholder declarations. Strings keep
internal line breaks; incompatible shapes fail. Required checking, empty/zero
semantics, historical formatting and text query-value descriptors use the existing
Field API. The submission service reuses those same methods.

Core registers Text, Email and Paragraph before the external registration hook.
The external Reference field belongs entirely to the separately activated local
`logical-forms-reference` plugin and renders through the same public lifecycle.
The former MU bridge and bundled implementation are removed. Adding Paragraph introduces no new setting control, Settings
module dependency or field storage format.

Builder input previews now use inert templates generated by Field::render on
the builder_preview surface. The browser clones the registered provider's native
markup, applies unique IDs and disabled control state, and binds ordinary label,
help and placeholder options. Paragraph no longer needs a type-specific JavaScript
rendering branch. The existing option templates, row model, duplicate/trash and
save/version behavior continue to apply. Specialized dynamic preview behavior for
future complex fields remains outside this first string-field contract.

## Current submission boundary

Public forms now have a signed native POST path, accessible server validation,
atomic entry/index storage and retry handling. Saved [Actions/Confirmations](actions.md)
now supply plain/basic-HTML messages and published-page/static-URL redirects.
Standalone Preview creates ordinary entries and runs the saved workflow for active
forms. The [submission guide](submissions.md) owns the
implemented request, hook, retry, browser-cookie and no-cache contracts.
[Notifications](notifications.md), entry administration and REST/AJAX submission
are implemented. General settings offer AJAX, Page reload and JS navigation.

## Verification

See [test instructions](../../tests/README.md) and the
[dated acceptance report](</Users/Fitoussi/Documents/ChatGPT/WPGEO Development/logical-forms-planning/frontend-2026-10-27/REPORT.md>).
Local Chromium desktop/mobile emulation, HTTP checks and the real installed
WordPress runtime were used. Minimum WP/PHP versions, multisite, physical devices,
Firefox/Safari, arbitrary themes/caches and production packaging remain unverified.


Input names use numeric field IDs, such as `logical_forms[fields][2]`; multiple
choices append `[]`. Generated DOM IDs use the saved form ID + field ID.
The HTTP adapter maps those values to the entry
API's `field_values` map. Signed submission metadata now shares the same
`logical_forms` root; [navigation and final submission](multi-page.md) use one
three-mode navigation setting and shared final PHP validation. JS navigation is
local until final native submission; AJAX/reload also validate each Next on PHP.
Only the namespaced field transport is supported. Current rendering reads complete schema-3
forms; obsolete development documents are not adapted or rewritten on reads.

### Public field markup

One `.logical-forms-fields` grid contains direct `.logical-forms-field` items.
Frontend output has no row or cell wrapper per field. Saved rows still define the
layout: `.logical-forms-span-N` gives each field a stylesheet-defined column span,
and `.logical-forms-row-start` starts the first field of each saved row at column 1.
Normal CSS Grid placement preserves partial rows and intentional row breaks.
There are no inline grid styles, row-number/column-position variables or spacer
elements. Mobile styles stack all fields in document order.

Ordinary custom CSS can override width or row boundaries without `!important`:

```css
.logical-forms [data-field-id="7"] {
	grid-column: span 12;
}

.logical-forms [data-field-id="8"] {
	grid-column-start: auto;
}
```

Each field wrapper has a predictable DOM ID, `data-field-id="ID"` and a
`.logical-forms-field-TYPE` class. Each wrapper contains a label/legend, one direct
`.logical-forms-control` input-area container, help and optional error. Label and
help/error remain siblings of the control container. Radio/Checkboxes use
`fieldset` and `legend`; complex or enhanced controls may add meaningful internal
structure. Core select/choice containers reuse the shared control element rather
than adding an equivalent second wrapper. Width/row-start classes remain on the
outer field wrapper, with no inline grid styles.

Public styling hooks are `.logical-forms-label`, `.logical-forms-label-text`,
`.logical-forms-required`, `.logical-forms-field-description` and `.logical-forms-field-error`.
Field descriptions use a `<div>` with a form/field-specific `-description` ID;
native controls and enhanced replacements reference it through `aria-describedby`
when populated. The saved visitor help-text setting remains named `help`.
For example, `.logical-forms-field-paragraph textarea` targets Paragraph controls,
and `.logical-forms-field[data-field-id="7"]` targets field 7 inside the chosen form.
Do not depend on builder-only `data-preview-*` bindings; those remain only on the
builder preview surface. Empty descriptions keep their stable div/ID and are hidden by
CSS; `aria-describedby` includes each description only when populated. Labels, legends and
help/error associations use those same saved identities when forms repeat on a page.

## Appearance presets

[Form Appearance](appearance.md) uses the existing frontend stylesheet with
Clean/Soft root classes and form-specific CSS-variable overrides. The site font
family remains inherited. Inputs, labels, spacing, enhanced selects and task
buttons share a bounded baseline; grid widths and textarea rows stay independent.
No field style attributes or styling JavaScript are added to public forms.

## Predictable identifiers and repeated embeds

For saved form 47 and field 5:

- Form element: `logical-forms-form-47`.
- Input or grouped-field element: `logical-forms-47-5`.
- Ordinary field wrapper: `logical-forms-47-5-field`.
- Description/error: `logical-forms-47-5-description` / `logical-forms-47-5-error`.
- Form heading/description: `logical-forms-47-title` / `logical-forms-47-description`.

Choice inputs retain their existing per-option suffixes. Labels, error-summary
links and ARIA references use these predictable IDs. Saved Preview uses the same
convention. Builder editing IDs and standalone Field
rendering contexts remain independent of this saved-form contract.

Different saved forms have distinct IDs even when they contain the same field IDs.
Repeated copies of the same saved form are **allowed** and use the same DOM IDs.
No placement key, counter or duplicate-form block is added. Native POST submits
only the clicked form's successful controls; the unchanged namespaced field map,
hidden form ID and signed attempt are verified before entry creation. Initial
renders still issue independent random submission attempts, unrelated to DOM IDs.

Duplicate DOM IDs are not valid unique document identities. Label targeting,
document-wide selectors, enhanced widgets and future conditional/geolocation
integrations can therefore conflict between repeated copies. Existing validation
values/errors and message confirmations remain keyed by saved form ID and may
appear in all copies. This milestone does not promise independently routed feedback
or advanced integrations for repeated copies. Prefer one copy per saved form when
those features need reliable document-wide targeting.
