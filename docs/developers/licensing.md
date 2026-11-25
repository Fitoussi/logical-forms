# Embedded Licensing SDK foundation

Core embeds `oddlylogical/licensing-sdk` **0.1.3**, locked to private repository
commit `4652d747a0cfa0fa38aba1333278a24e3e27fc49`, through its runtime Composer
dependencies. EDD SL SDK **1.0.4** remains locked to
`67188096ea33a00585d5adde06201d006071a92e`. Existing password-strength dependencies
are unchanged. Runtime dependencies ship in the plugin ZIP; build/quality tools
stay under `tools/` and are excluded. Source builds require authorized access to
the private SDK repository; installed sites do not need GitHub credentials.

Both Logical Forms and this SDK require **PHP 7.4+ / WordPress 6.5+**. The SDK is
independent of Connect, WPGeo Framework and GEO my WP. Those plugins are not
required for Core to load its embedded licensing runtime.

## Bootstrap and coexistence

Immediately after Core's Composer autoloader, `Loader::register_licensing_runtime()`
registers the installed SDK root, its public asset URL and its version. It loads
only the passive bootstrap. No SDK service is accessed before `plugins_loaded`.
Missing bootstrap/version files return `false` without blocking the forms runtime.

The SDK elects one compatible registered copy at `plugins_loaded` priority zero.
The newest version wins; standalone wins an equal-version tie. Classes and assets
come from that same elected copy. Composer must include only the passive SDK file,
without a Licensing namespace PSR-4 entry or optimized runtime classmap entries.
Do not bypass the election or replace another plugin's autoload callbacks. Rebuild
the host Composer metadata when changing the SDK pin. Late candidates do not
replace an already selected runtime.

Core supplies one suite manager and the native SDK widget in **Settings → General**.
The subsequent [Add-ons milestone](addons.md) supplies bundled cards, optional public
version metadata and license-authorized installation. There is no paid updater for
Free or Connect integration.
Empty startup makes no license request and writes no license state. Existing
consumers continue owning their credentials, updaters and account workflows.
Neither Free nor existing forms/add-on functionality is gated by this widget.

## General widget and storage

`Admin\Settings\GeneralTab` owns the request-local adapter. Dashboard registration
attaches the native SDK AJAX handler before admin-ajax dispatch. General alone
enqueues the elected SDK assets. Its native widget has no surrounding settings
Save form; Verify Key, Remove Key and Refresh license use the SDK's existing
manage_options check, AJAX nonce, state writer and remote operation semantics.
General is the first/default global tab and is reserved against extension replacement.

`Licensing\LicenseUIHelper` binds `Licensing\LicenseManager`, changes the suite
copy, and returns empty strings from both Connect presentation methods. This also
suppresses account feedback injected by another product's Connect installation.
No license-lock selectors are configured. The SDK retains masking, status/details,
renewal/account links and refresh/removal behavior. General's SCSS supplies only
product layout/control styling; the widget markup and scripts remain shared.

SDK license records live in the dedicated **lforms_license** option and the SDK's
associated notice/check metadata. They are not form definitions or SiteTabs settings,
and are excluded from the native settings export/import. No other product's key is
adopted. An empty widget render performs no activation or settings write.

## Store setup prerequisite

The owner confirmed that the Logical Forms suite product **has not been created**.
Do not guess a product ID, use another product's ID or send keys based on a title.
The widget is visible but disabled and explains that activation is not available yet.
The manager independently blocks activation/check/deactivation requests when the
product ID is missing, and a forged activation cannot save a key.

The trusted **LFORMS_LICENSE_ITEM_ID** constant is the current setup seam for the
approved positive EDD suite-product ID. Without it the identity is zero. Acceptance
defines synthetic ID 900001 before boot and intercepts every store request; that ID
is never configured in the plugin or retained site. The manager uses the SDK's
guarded WPGeo endpoint profile, keeps account/support URLs on geomywp.com and
disables paid updater/action-link registration for Free. No production product,
license activation or purchase was created by this implementation.

## Following steps

The approved commercial direction is one suite key in Settings → General and
minimal Add-ons cards. Core now invokes released SDK 0.1.3's opt-in
`Compatibility\WPGeo\LicenseKeyInstaller` through its guarded Add-ons POST handler.
See [Add-ons](addons.md) for local identity, metadata, fresh authorization and
installation contracts. Automatic add-on updater wiring and real store acceptance
remain subsequent work. Consume released dependencies through Composer; never copy
uncommitted SDK files into Core's vendor directory.

The [widget report](</Users/Fitoussi/Documents/ChatGPT/WPGEO Development/logical-forms-planning/license-widget-20261123/REPORT.md>)
owns widget acceptance and its complete file inventory. The subsequent
[installation report](</Users/Fitoussi/Documents/ChatGPT/WPGEO Development/logical-forms-planning/addons-installation-20261124/REPORT.md>)
owns current Add-ons acceptance. The
[0.1.3 adoption report](</Users/Fitoussi/Documents/ChatGPT/WPGEO Development/logical-forms-planning/core-sdk-013-20261123/REPORT.md>)
retains dependency/package evidence before the widget. The
[initial foundation report](</Users/Fitoussi/Documents/ChatGPT/WPGEO Development/logical-forms-planning/licensing-sdk-step1-20261123/REPORT.md>)
retains the original 0.1.2 checkpoint.
