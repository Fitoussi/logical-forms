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
Other product pages choose their own shell presentation.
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
its own `lforms-captcha-settings` scope. Section labels sit left of one aligned,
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

Email uses the same section layout under its `lforms-email-settings` scope: a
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

Future global categories can be registered as tabs in this host's page map, with
their own load/render/save callbacks. Keep validation, storage and permissions in
the owning product service; the shared Settings folder remains presentation only.
