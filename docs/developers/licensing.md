# Embedded Licensing SDK foundation

Core requires `oddlylogical/licensing-sdk` **0.1.4** through runtime Composer.
The lock resolves published tag `v0.1.4` to immutable private-repository commit
`b801d94a413064a56dac88d999b743da50b9e6ba`, installed normally by Composer. This
supersedes the earlier local-archive candidate lock. EDD SL SDK **1.0.4** remains locked to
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

Core supplies one suite manager and the native SDK widget on **Add-ons**.
The subsequent [Add-ons milestone](addons.md) supplies bundled cards, optional public
version metadata and license-authorized installation. There is no paid updater for
Free or Connect integration.
Empty startup makes no license request and writes no license state. Existing
consumers continue owning their credentials, updaters and account workflows.
Neither Free nor existing forms/add-on functionality is gated by this widget.

## Add-ons widget and storage

`Admin\AddOnsPage` owns the request-local adapter. Dashboard registration
attaches the native SDK AJAX handler before admin-ajax dispatch. Add-ons alone
enqueues the elected SDK assets. Its native widget has no surrounding settings
Save form; Verify Key, Remove Key and Refresh license use the SDK's existing
manage_options check, AJAX nonce, state writer and remote operation semantics.
General is the first/default global tab, links to Add-ons and remains reserved
against extension replacement. License destinations use the Add-ons widget anchor.

`Licensing\LicenseUIHelper` binds `Licensing\LicenseManager`, changes the suite
copy, and returns empty strings from both Connect presentation methods. This also
suppresses account feedback injected by another product's Connect installation.
No license-lock selectors are configured. The SDK retains masking, status/details,
renewal/account links and refresh/removal behavior. Add-ons SCSS supplies scoped
borders, typography, controls, notices and details styling; markup and scripts
remain shared. SDK updates trigger a credential-free card refresh on the same page.

SDK license records live in the dedicated **lforms_license** option and the SDK's
associated notice/check metadata. They are not form definitions or SiteTabs settings,
and are excluded from the native settings export/import. No other product's key is
adopted. An empty widget render performs no activation or settings write.

## Approved store identities

`LicenseManager::ITEM_ID` binds the single widget to **Logical Forms All Access
Pass, EDD Download 372558**, with catalog identity `logical-forms-all-access`.
All three pass price variations use that same master product; EDD returns the
selected price ID, activation allowance and expiration. Free Core is Download
372559 and is never the paid license target. The six add-on Download IDs live
beside their stable slug identities in `AddOns\Catalog`; see [Add-ons](addons.md).
The widget labels known native price IDs 0/1/2 as 1 Site/3 Sites/20 Sites when
EDD omits the optional WPGeo price-name response. Explicit store labels win;
unknown prices and foreign cached identities are not guessed. These labels
never calculate or override EDD's activation allowance.

The trusted PHP **LFORMS_LICENSE_ITEM_ID** constant can override the default for
an isolated store fixture. An explicit zero still disables the widget and blocks
remote activation/check/deactivation and cached installation authorization. Neither
request parameters nor a saved key can override the configured product identity.
Normal installations need no constant or separate add-on key. Synthetic ID 900001
remains confined to historical isolated installer acceptance.

Activation, refresh, native checks and removal retain SDK 0.1.3's native handlers
in release 0.1.4 and EDD's
normal master-license operations. Only `lforms_license` stores the suite record;
there is no per-add-on credential fan-out, Connect connection, feature lock or
paid updater for Free. Empty startup sends no license request. The guarded WPGeo
endpoint profile and geomywp.com account URLs are unchanged. Product support uses
logicalforms.io/support/.

The owner subsequently published the products and completed real pass/installation
acceptance; see addons.md. Draft-stage reports describe their historical boundary,
not the current publication state.

## Following steps

### Free Core beta updater

`Licensing\CoreUpdater` is composed independently of the suite manager, after
SDK election and on admin, frontend and cron requests. It requires both the
exact-true `LFORMS_BETA_UPDATES` build constant and the main file's
`Update URI: false`. It registers only Free Core Download **372559** against
`https://geomywp.com/`, with the installed `LFORMS_VERSION`. `beta=false` selects
EDD's Current slot, even though that version contains `-beta`. No paid pass key,
account connection, license option, feature lock or add-on updater is involved.

Trusted PHP configuration can override `LFORMS_BETA_UPDATE_STORE_URL` and
`LFORMS_BETA_UPDATE_ITEM_ID` for isolated store acceptance. IDs are canonical
positive integers; missing/older SDK APIs and disabled/invalid configuration are
safe no-ops. A PHP-configured override cannot bypass the server's default-off
public-update policy. Registration itself performs no HTTP or storage write.

The first beta containing this wiring needs a manual installation on existing
test sites. For a local update-offer test, lower both the header and
`LFORMS_VERSION` in an isolated installed copy; the offered release must retain
the new updater. This is synthetic update testing, not a historical source tag.

For WordPress.org, set the build flag to false and remove `Update URI: false` in
the same higher-version transition build. Keep that build on the external store
for delayed testers. On the next request it registers no public updater, leaving
the normal directory updater responsible for Core. Removing the header alone
also prevents accidental external registration; neither path affects add-ons.
The SDK's [public contract](</Users/Fitoussi/Work/Development/Sites/Wordpress/gmw-dev/app/public/wp-content/plugins/oddly-logical-licensing/docs/public-updates.md>)
is maintained in SDK source (development docs are excluded from ZIPs).

The current implementation and complete file inventory are recorded in
[Core public updates](</Users/Fitoussi/Documents/ChatGPT/WPGEO Development/logical-forms-planning/core-public-updates-20261125/REPORT.md>).

The approved commercial direction is one suite key on Add-ons and
minimal Add-ons cards. Core invokes the SDK's opt-in installer introduced in 0.1.3,
`Compatibility\WPGeo\LicenseKeyInstaller` through its guarded Add-ons POST handler.
See [Add-ons](addons.md) for local identity, metadata, fresh authorization and
installation contracts. Automatic add-on updater wiring remains subsequent work.
Consume released dependencies through Composer; never copy
uncommitted SDK files into Core's vendor directory.

The [widget report](</Users/Fitoussi/Documents/ChatGPT/WPGEO Development/logical-forms-planning/license-widget-20261123/REPORT.md>)
owns widget acceptance and its complete file inventory. The subsequent
[installation report](</Users/Fitoussi/Documents/ChatGPT/WPGEO Development/logical-forms-planning/addons-installation-20261124/REPORT.md>)
owns current Add-ons acceptance. The
[0.1.3 adoption report](</Users/Fitoussi/Documents/ChatGPT/WPGEO Development/logical-forms-planning/core-sdk-013-20261123/REPORT.md>)
retains dependency/package evidence before the widget. The
[initial foundation report](</Users/Fitoussi/Documents/ChatGPT/WPGEO Development/logical-forms-planning/licensing-sdk-step1-20261123/REPORT.md>)
retains the original 0.1.2 checkpoint.
