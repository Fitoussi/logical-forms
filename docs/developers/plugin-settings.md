# Plugin-wide Settings

## Contextual setup links

Site tabs may declare optional `help_links` presentation metadata as a list of
`label` and absolute HTTPS `url` pairs. Core's `Admin\HelpLinks` validates the
shape locally and renders escaped, translated labels in a quiet wrapping link
row below the plain-text introduction. External links use a new tab with
`noopener noreferrer`, a decorative arrow and a screen-reader new-tab indication.
The product-owned dashboard stylesheet supplies persistent underlines, teal
normal/darker hover colors and visible keyboard focus, consistently with form
settings and add-on help. See [resource-link styling](admin-theme.md#contextual-resource-links).

```php
'help_links' => [
	[
		'label' => __( 'How to connect Help Scout', 'logical-forms-help-scout' ),
		'url'   => 'https://logicalforms.io/docs/help-scout-addon/#connection',
	],
],
```

The declaration is separate from `fields` and `portable`: it is not a saved
setting, credential, form definition or exported value. Descriptions remain
escaped plain text. Existing tabs default to no help row. Invalid link metadata
is rejected during tab registration; rendering itself emits nothing for an empty
or invalid list. No remote checks run while constructing the page.

The first adoption covers global Help Scout connection settings and Core's
Captcha setup, which directly uses the same renderer for the guide and existing
Get Turnstile keys destination. The subsequent authorized rollout adds
[form-screen/tab metadata](form-settings.md#contextual-help-metadata),
[action-group guidance](actions.md#contextual-action-group-help) and selected
builder footers while preserving their native settings/save schemas.
These help links are independent of the same-tab connection consent workflow.

The local implementation, unpublished guide section replacements, exact files
and verification are in the workspace
[setup-help report](</Users/Fitoussi/Documents/ChatGPT/WPGEO Development/logical-forms-planning/contextual-help-setup-20261126/REPORT.md>).

Configuration copying lives separately under **Logical Forms → Tools**, using the
same compact shell. See [configuration transfer](configuration-transfer.md) for
the complete settings snapshot and native import/export workflow. The feature
owners still validate and save their own settings; Tools adds no settings options.
Tools now opts into the Form Settings-style pale canvas/white working panel under
its own `logical-forms-tools-screen` class. Export uses existing child navigation for
Forms, Entries and Site settings.

Open **Logical Forms → Settings**. The primary sidebar contains **General**,
**Captcha**, **Email**, **Messages** and registered extension pages. General owns
the [suite license widget](licensing.md). Captcha owns the existing credentials and saved-configuration test;
Email owns the site-wide Background / During submission preference. Messages owns
site-wide validation text; see [validation](validation.md#site-wide-messages).
There are no
empty placeholder tabs. Individual forms retain their General, Confirmations and
Notifications editors; Notifications links to the single global Email editor.

`Admin\Dashboard` registers `Admin\Settings\Page` through the shared dashboard
framework. The page assembles navigation and adapts registered extension tabs to
the shared controls. Its built-in tab controllers live beside it as `CaptchaTab`,
`GeneralTab`, `EmailTab` and `MessagesTab`. Feature services own validation and persistence
in `Captcha\Settings`, `Notifications\Delivery` and `Messages`. Extensions
register through `Settings\SiteTabs`. The default tab is `general`, and its URL is
`admin.php?page=logical-forms-settings&lforms_tab=general`; omitting the tab opens
General. Captcha uses `lforms_tab=captcha`, Email uses `lforms_tab=email`, and Messages uses `lforms_tab=messages`.
The dashboard sidebar has one Settings destination.
Messages registers four child routes: General (`general`, the default), Limits
(`limits`), Date and Time (`date-time`) and File Upload (`file-upload`).
The existing `lforms_subtab` parameter and horizontal secondary tabs render only the selected
category. Each native Save submits its own controls; the adapter validates that
exact section, merges it into the current complete map and uses the held global
digest. Other categories are preserved and stale edits still fail visibly.
The former standalone Spam protection submenu is removed.

`Admin\Settings\Page::enqueue()` scopes the product-owned stylesheet and body class.
Captcha and Email process their native forms through their tab controllers.
Messages uses the dashboard's load/render/save lifecycle with native PHP
controls, a route-bound nonce, manage_options, held digest and post-save redirect.
All three use the Form Settings-style pale canvas and white bordered panel.
Styling lives in `assets/scss/plugin-settings.scss`, compiled to
`build/css/plugin-settings.min.css`.

Settings and Tools both select `navigation.sections = sidebar` and
`navigation.children = horizontal` in the existing shell. The compact header
keeps the logo and actions; the generic page H1 stays visually hidden. Primary
categories sit beside the white working panel. Secondary tabs sit outside and
above that panel, aligned to its edges; the sidebar starts at the panel's top.
CSS Grid measures the secondary row, including wrapped labels, without a fixed
sidebar offset. The sidebar uses 190px on desktop and 135px at the medium
breakpoint. Below 783px primary links wrap above the secondary tabs and panel.
Other product pages retain their existing presentation. No route, command or
native form lifecycle changes accompany this layout.
The content uses the same 1110px outer width and 1046px inner header alignment as
the Forms/Form Settings surface. Product CSS owns the panel, not Settings Framework.
Product settings fields use a 640px maximum width and shrink with the panel on
small screens. Save settings aligns with their left edge. Messages category
headings are visible again following the November 4 owner review. Captcha, Email
and each Messages category use a consistent 27px/650 title with 13px descriptive
text and matching spacing. The outer compact shell still hides its generic
Settings H1; each content page supplies its own visible title.
The real Settings header retains its full-width background; its inner content is
centered using the same content-width/gutter tokens as the settings body. This
product CSS does not change the shared renderer or Logical Profiles.

The November 4 consistency review matches General's 24px panel padding, warm
border, 4px corners, 500-weight labels, 18px field spacing and 38px native controls
and buttons, including native date controls. Small screens retain 20px panel
padding. The 640px field cap, left-aligned Save, Messages category navigation
and existing navigation remain. Tools shares this product stylesheet and baseline;
no settings declaration, controller, credential, persistence or framework changes
accompany the CSS adjustment.

Captcha now has General-style Configuration / Verification section rows under
its own `logical-forms-captcha-settings` scope. Section labels sit left of one aligned,
640px-capped controls column; Save and the flexible widget share that column.
Labels stack above controls at narrower widths. The generic Settings renderer
and native CAPTCHA operations are unchanged. See [CAPTCHA](captcha.md).

Messages now uses the same section rows across General, Limits, Date and Time,
and File Upload. Existing declared groups supply accessible headings on the left;
their native inputs occupy one aligned column capped at 640px on the right.
General retains Required / Formats / Input masks sections. Limits uses Characters /
Selections / Numbers; Date and Time uses Date / Time. File Upload keeps its section
heading available to assistive technology without repeating it visually. Shared product CSS supplies the
same label widths, spacing and responsive stacking as Captcha. The Framework's
existing Save area is aligned with the controls using product CSS; Save stays
anchored when its unsaved status appears. All 28 field declarations, native names,
values, examples, token hints, error associations and category-only save guards
remain unchanged. Only the display group labels changed in the Messages declarations;
message keys, sidebar category IDs and values did not change.

Email uses the same section layout under its `logical-forms-email-settings` scope: a
Delivery heading on the left and the existing Sending mode form on the right.
Its native Save sits below the control in the same capped column. Notices stay
above the section; unavailable settings retain their error without a form.
The shared product stylesheet handles responsive stacking without a new controller.

Email continues using `lforms_email_delivery`, its held integer version and
`Notifications\Delivery`. Native POST requires `manage_options`, the
`lforms_email_delivery` nonce, exact command and current version; successful saves
use a user/version-bound receipt and a 303 redirect to Email. Failed drafts retain
their original version. `assets/js/email-delivery.js` preserves the existing
`logicalforms:settings.*` events and cancellation behavior on this surface.
Save never drains pending work. Worker guards, cron fallback, synchronous sending
and email content remain unchanged. No new test-email feature is included here.

CAPTCHA still uses the non-autoloaded `logical_forms_captcha` option. Native POST
saving requires `manage_options` and the existing CAPTCHA nonce. Blank secret
inputs retain a saved secret; explicit removal is unchanged. The configuration
test still uses the protected REST route and saved credentials. See the
[CAPTCHA contract](captcha.md) for verification, provider and submission hooks.
No form records, entry data, schema or credential migration is involved.

The obsolete development gallery and all demo routes/stores were removed on
November 4. No redirect, compatibility class or stored-data conversion remains.

## Reading site settings from PHP

Call `\LogicalForms\API::get_site_settings( $slug )` to read one settings group
from server-side PHP, including on logged-out requests. Use `captcha` for the
provider configuration, `email` for the saved sending mode, `messages` for the
validation message preferences, or the slug of a registered site tab.

For registered tabs, call the getter after
`logical_forms_register_site_settings_tabs` has run. The getter returns setting
values or a `WP_Error`, including for an unregistered slug. Keep the full
configuration on the server because some groups contain credentials. Saving and
settings transfer still require their existing permissions.

## Site Settings tabs for extensions

To register site and form settings together, use the [Add-On API](settings.md#register-an-add-on).

Use the `logical_forms_register_site_settings_tabs` action to call
`LogicalForms\Settings\SiteTabs::register( $slug, $tab )`. Register from a named
callback in the extension bootstrap. The action runs during initialization,
before the dashboard registers its menu and before Tools reads the tab definitions.
The [standalone Geolocation example](</Users/Fitoussi/Work/Development/Sites/Wordpress/gmw-dev/app/public/wp-content/plugins/logical-forms-geolocation-example/logical-forms-geolocation-example.php>)
shows a complete site tab declaration using the Add-On API.

| Declaration | Contract |
| --- | --- |
| Slug | Unique, prefixed identifier of up to 40 characters. Start with a lowercase letter and use lowercase letters, digits, underscores or hyphens. General, Captcha, Email and Messages are reserved. |
| `title`, `description` | Translated tab title and optional introduction. |
| `position` | Integer, default 50. Captcha, Email and Messages use 10, 20 and 30. Equal positions follow registration order, with built-ins first. |
| `icon` | Optional CSS class string for the primary sidebar's decorative icon. Defaults to `logical-forms-icon-settings`; an empty string omits artwork. Core provides shared icon classes. Extensions own custom icon assets and must enqueue them on global Settings as well as any form settings surface that uses them. Non-string values are rejected. Secondary tabs stay text-only. |
| `capability` | An optional additional WordPress capability. Site Settings already requires `manage_options`. |
| `fields` | Typed declarations with defaults. Use the [shared settings controls](settings.md#reusable-controls), registered custom controls, or the site-specific password control. A password is a string with an empty default. |
| `portable` | List of declared keys eligible for site settings import and export. Defaults to an empty list. Password fields are excluded. |

The dashboard provides the tab, PHP editor, native POST, route-bound nonce and
held-version validation. `SiteTabs::values( $slug )` returns effective settings
or a `WP_Error` to trusted PHP, including credentials. Keep credentials on the
server. Password inputs always render empty. Leaving the input blank keeps the
saved value, and selecting Remove clears it. Values are stored in a non-autoloaded
per-site WordPress option for each tab. Removing an extension leaves its option
available if the extension is installed again.

The shell escapes icon classes and wraps the artwork in `aria-hidden="true"`;
the visible translated title remains the link's accessible label. Icon metadata
is a registration concern, never a saved option or transferred setting. The
generic Dashboard navigation node also accepts an optional string `icon`, rendered
only for primary sidebar sections. Help Scout registers its existing brand icon;
User Registration registers `logical-forms-icon-user-plus`.

Site settings transfer places allowlisted values under `settings[slug]`.
The destination must register the tab and the importing user must have its
capability. A tab omitted from a transfer keeps its saved option. See the
[configuration transfer contract](configuration-transfer.md#complete-site-settings-copy).
