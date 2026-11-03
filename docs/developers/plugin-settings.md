# Plugin-wide Settings

Configuration copying lives separately under **Logical Forms → Tools**, using the
same compact shell. See [configuration transfer](configuration-transfer.md) for
the complete settings snapshot and native import/export workflow. The feature
owners still validate and save their own settings; Tools adds no settings options.
Tools now opts into the Form Settings-style pale canvas/white working panel under
its own `lforms-tools-screen` class. Export uses existing child navigation for
Forms, Entries and Site settings.

Open **Logical Forms → Settings**. The compact header contains **Captcha** and
**Email**, and **Messages**. Captcha owns the existing credentials and saved-configuration test;
Email owns the site-wide Background / During submission preference. Messages owns
site-wide validation text; see [validation](validation.md#site-wide-messages).
There are no
empty placeholder tabs. Individual forms retain their General, Confirmations and
Notifications editors; Notifications links to the single global Email editor.

`Admin\PluginSettings` registers the real `settings` page with a default `captcha`
tab through the existing Settings Framework. Its URL is
`admin.php?page=logical-forms-settings&lforms_tab=captcha`; omitting the tab opens
Captcha. Email uses `lforms_tab=email`; Messages uses `lforms_tab=messages`.
The dashboard sidebar has one Settings destination.
Messages registers four child routes: General (`general`, the default), Limits
(`limits`), Date and Time (`date-time`) and File Upload (`file-upload`).
The existing `lforms_subtab` parameter and sidebar render only the selected
category. Each native Save submits its own controls; the adapter validates that
exact section, merges it into the current complete map and uses the held global
digest. Other categories are preserved and stale edits still fail visibly.
The former standalone Spam protection submenu is removed.

`prepare_plugin_settings()` scopes this page's product-owned stylesheet/body class.
`load_plugin_settings()` delegates to `Admin\CaptchaSettings::load()`;
`load_email_settings()` delegates to the existing `Admin\EmailDelivery` adapter.
Messages uses Framework's existing load/render/save lifecycle with native PHP
controls, a route-bound nonce, manage_options, held digest and post-save redirect.
All three use the Form Settings-style pale canvas and white bordered panel.
Styling lives in `assets/scss/plugin-settings.scss`, compiled to
`build/css/plugin-settings.min.css`.

The reusable Settings shell has an optional per-page boolean `compact_header`,
default false. It moves primary tabs into the shorter header, keeps the page H1
visually hidden, and places existing registered child tabs in a left submenu.
Product CSS reserves the same 170px sidebar with no grid gap for every category on
desktop (135px at the medium breakpoint), even without children. Below 783px the reserved space disappears and real
submenus become horizontal. No extra submenu data or empty navigation is created.
The demo screens and other pages retain their original shell.
The content uses the same 1110px outer width and 1046px inner header alignment as
the Forms/Form Settings surface. Product CSS owns the panel, not Settings Framework.
Product settings fields use a 640px maximum width and shrink with the panel on
small screens. Save settings aligns with their left edge. Messages category
headings are visually hidden; sidebar tabs identify the category and the
introductory description remains visible.
The real Settings header retains its full-width background; its inner content is
centered using the same content-width/gutter tokens as the settings body. This
product CSS does not change the shared renderer or Logical Profiles.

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

The development gallery is separately named **Settings demo**, at
`admin.php?page=logical-forms-settings-demo`. Its General/Emails/Controls tabs and
DemoStore buckets remain independent of real settings. Overview links to that
demo route. No permanent redirect or development compatibility layer was added.

Future global categories can be registered as tabs in this host's page map, with
their own load/render/save callbacks. Keep validation, storage and permissions in
the owning product service; the shared Settings folder remains presentation only.
