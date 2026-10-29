# Frontend renderer, Preview and Paragraph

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

Existing forms still default to inactive. To deliberately activate one through
the current administrative API:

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
Saved version. Save changes before previewing them. Preview supports active and
inactive forms, requires manage_options and a form-bound nonce, rejects POST,
and sends no-cache/noindex headers. It excludes trash. A copied URL is not public
access: authentication/capability remain required even with a valid nonce.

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
create a form or directly process answers. The separately registered verified
HTTP submission handler saves accepted entries; no mail is sent. It uses an active-only
public read boundary, so administrative capability is not required to render an
active form. Management get/query/create/update and field-instance methods retain
their existing manage_options requirement; management REST routes remain private.
There is no public JSON definition or REST submission endpoint in this pass.

`Forms::get_public()` is the internal rendering read path. It filters active
status in SQL before decoding, checks the stored definition format and projects
only id, version, title, fields, layout and the allowlisted native presentation
settings described in [General Settings](form-settings.md).
Administrative metadata and unrelated form settings are excluded. Private preview
first uses the protected Forms::get() path, then passes the same bounded context
to the common markup renderer. Field extensions receive that context through the
existing logical_forms_field_attributes filter and their render methods.

## Rendering and styles

[Frontend/Renderer](../../src/Frontend/Renderer.php) composes saved rows in their
explicit order and calls the existing Processor::render for each field. No second
field switch or provider registry determines frontend HTML. A missing/invalid
provider fails the whole render rather than quietly dropping a required field.
The PHP API returns its error; the public shortcode presents a generic notice.
Unreadable/future saved formats are retained, never replaced with defaults.

Each render generates unique title/input/help IDs, including multiple copies of
the same form on one page. Labels and descriptions keep the shared Field API
associations, and ordinary controls remain usable by keyboard. Preview and shortcode
share field markup; public forms submit while Preview stays disabled. Their surrounding
page/theme typography can differ. These checks are not a formal accessibility audit.

Frontend styles live in assets/scss/frontend.scss and build/css/frontend.min.css,
separate from Settings/UI and admin styling. The logical-forms component inherits
surrounding typography/color, gives controls predictable spacing/focus states, and
uses equal saved columns (one to four). At viewport widths up to 640px, rows stack
to one column. Styles do not target other plugins' controls or ordinary theme
wrappers. The stylesheet is enqueued once per request; ordinary shortcode posts
are detected early, while dynamic/PHP render calls also enqueue it. Hosts must run
the normal WordPress head/footer style lifecycle. Arbitrary late insertion after
those hooks and cached/theme-specific render systems are not separately accepted.

The private Preview document has its own scoped header/canvas styles and clears
that document's theme sidebar pseudo-elements/admin-toolbar margin. Those resets
do not run on ordinary shortcode pages. It calls the normal WordPress head/footer
hooks and works without JavaScript, as does shortcode rendering.

## Paragraph provider and builder connection

[ParagraphField](../../src/Fields/ParagraphField.php) extends TextField and declares
its identity/default label, multiline normalization and textarea markup. It uses
the same Label, Help text, Required and Placeholder declarations. Strings keep
internal line breaks; incompatible shapes fail. Required checking, empty/zero
semantics, historical formatting and text query-value descriptors use the existing
Field API. The submission service reuses those same methods.

Core registers Text, Email and Paragraph before the external registration hook.
The external Reference example remains registered separately and renders through
the same processor. Adding Paragraph introduces no new setting control, Settings
module dependency or field storage format.

Builder input previews now use inert templates generated by Processor::render on
the builder_preview surface. The browser clones the registered provider's native
markup, applies unique IDs and disabled control state, and binds ordinary label,
help and placeholder options. Paragraph no longer needs a type-specific JavaScript
rendering branch. The existing option templates, row model, duplicate/trash and
save/version behavior continue to apply. Specialized dynamic preview behavior for
future complex fields remains outside this first string-field contract.

## Current submission boundary

Public forms now have a signed native POST path, accessible server validation,
atomic entry/index storage and retry handling. Saved [Actions/Confirmations](actions.md)
now supply plain/basic-HTML messages and published-page/static-URL redirects. Preview
remains a non-submitting region. The [submission guide](submissions.md) owns the
implemented request, hook, retry, browser-cookie and no-cache contracts.
Notifications, REST/AJAX submission enhancement and entry screens remain later work.

## Verification

See [test instructions](../../tests/README.md) and the
[dated acceptance report](</Users/Fitoussi/Documents/ChatGPT/WPGEO Development/logical-forms-planning/frontend-2026-10-27/REPORT.md>).
Local Chromium desktop/mobile emulation, HTTP checks and the real installed
WordPress runtime were used. Minimum WP/PHP versions, multisite, physical devices,
Firefox/Safari, arbitrary themes/caches and production packaging remain unverified.


Input names use numeric field IDs, such as `answers[2]`, and generated DOM IDs
include the numeric field reference. Current rendering reads complete schema-3
forms; obsolete development documents are not adapted or rewritten on reads.
