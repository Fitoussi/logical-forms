# Embedded Licensing SDK foundation

Current Core source requires published `oddlylogical/licensing-sdk` **0.1.13**
through normal runtime Composer VCS resolution at
`2a72ae08354f8684fe8584b9dd95ee842e4020f4`. Source and dist references agree;
the temporary local package repository is removed. Installed sites use embedded
runtime files and require no GitHub access. Source builds need authorized access
to the private SDK repository. Previous review/test ZIPs remain immutable.
The workspace artifacts/logical-forms-submission-release-20261130 report owns
exact source/package verification and release receipts. EDD and other locked
packages, store mappings and live sites are unchanged. Ready Gravity/Search
packages intentionally retain SDK 0.1.12.
EDD SL SDK **1.0.4** remains locked to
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
Global Settings uses its first available tab; the retired General destination is
not restored. License destinations use the Add-ons widget anchor.

`Licensing\LicenseUIHelper` binds `Licensing\LicenseManager`, changes the suite
copy, returns empty strings from both Connect presentation methods and explicitly
sets the SDK's connected_account option to false. This also suppresses account
feedback and post-action reconciliation when another product loads Connect.
No license-lock selectors are configured. The SDK retains masking, status/details,
renewal/account links and refresh/removal behavior. The active status is compact;
Plan, Activations and Expires use the SDK's unboxed semantic summary with a thin
top divider. A content-sized center track keeps Activations centered between equal
flexible outer tracks, allowing longer plan names; mobile stacks all three with
start alignment. Expired and disabled guidance stays persistent. Add-ons SCSS supplies scoped
borders, typography, controls, notices and summary styling; markup and scripts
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
372559 and is never the paid license target. Each loaded add-on declares its own
Download ID and stable product identity; `AddOns\Catalog` retains the six original
offline fallbacks. See [Add-ons](addons.md) for online discovery and merge rules.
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

## Paid add-on updates

Core calls `LicenseManager::register_addon_updaters()` at init priority 5,
after SDK runtime election, only for administrative requests with `manage_options`
or `update_plugins`, cron or WP-CLI. The `manage_options` path preserves licensed
subsite discovery for administrators without network-wide update permission.
Unauthenticated administrative AJAX and ordinary subscriber requests do not compose
paid updaters or refresh the catalog. Cron and WP-CLI need no browser user. Ordinary
front-end requests do not compose license/update operations or refresh discovery.
Passive SDK/add-on declarations do not check keys or contact the store.
The master manager keeps `enable_updater=false` for
Free Core. Each installed official companion instead gets one existing SDK
updater through SDK `PluginUpdater::register()`, with its own Download ID, canonical plugin path and installed header
version, plus the same saved suite key. Inactive companions are included without
loading their runtime. Missing companions and explicit foreign suite records send
no add-on update requests. Server authorization still determines whether a
download package is supplied for an expired or otherwise unusable key.

There is no per-add-on credential storage, extra activation, feature lock or
custom transport. `beta=false` intentionally uses the native EDD Current slot
containing the beta releases. Core refreshes the shared bounded public directory
when registering licensed updates; individual updater registration does not
activate a license. The SDK handles WordPress checks, details and packages.
WordPress's own Enable auto-updates choice controls unattended installation.

Catalog reads use a nonblocking MySQL advisory lock scoped to the database,
WordPress base prefix, current network and trusted store origin. The cache is read
under that lock so concurrent misses cannot start overlapping HTTP refreshes or
reuse an earlier negative options-cache lookup. A busy or unavailable lock returns
the last valid catalog, or the existing unavailable result if none exists, without
waiting or contacting the store. Success/failure transient lifetimes remain five
minutes/30 seconds. `finally` releases the connection-owned lock on success,
failure or exception; connection shutdown also releases it. No new persistent lock
record, license write or network activation requirement is introduced.

The November 28 local implementation replaces beta.39's recurring source search
with `lforms_network_update_license`, a persistent network update credential.
Every subsite keeps its own `lforms_license` and native widget. Explicit
activation/Refresh of a valid suite key selects the network key and its original
activated URL. A recognized expired key can seed an empty/expired selection but
cannot replace a valid, unexpired selection. Invalid keys and transport failures
preserve the selected credential. Background verification never promotes another
site's key; it can update the matching selection's state. Expiration leaves
native version checks enabled; the store controls download authorization.

Core enables the SDK's optional `network_license_option` with the existing
`lforms_network_update_license` name. SDK LicenseManagerBase/NetworkUpdateLicense
own lifecycle wiring, record/priority policy and get_update_license_context().
Core retains product configuration, its catalog and add-on registration. EDD
transport, cache, metadata, notices and popup handling remain native. The SDK
checks newly submitted expired keys read-only for product ownership before
selection, because EDD Activate checks expiration before product ownership.

Network/main-site update jobs use the network record even when the main site has
a different local key. Subsite jobs use their own key. The record contains key,
URL, product/store identity, status/expiration and source ID; the ID is reference
metadata, not a live lookup dependency. Customer/payment details are not copied,
and credentials remain out of public responses and logs. Matching explicit
remove/deactivate clears the network record; removing a different site's key
does not. Deleting the source site alone retains credentials, subject to store
authorization. There is no checkbox or separate Network Admin setting.

There is no old-source migration, main-site key adoption or empty checkpoint.
Logical Forms is unreleased development; earlier betas are not compatibility
contracts. Existing test installations use **Refresh** in a licensed subsite's
Add-ons license box to populate the network record. Empty reads perform no
discovery, HTTP or storage writes; removal deletes the matching record and reads
do not recreate it. Core must still load on the network/main-site request; this change
does not install a must-use loader or change activation choices. Network activation
is optional. When Core runs only on a subsite, an update check there can populate
WordPress's shared network cache; Network Admin can display/install that offer
without Core loaded on the main site. An independent fresh check still needs the
updater code loaded on that request. The owner explicitly retained this normal
flow rather than adding an always-loaded component.

Core beta.41's local test ZIP now embeds SDK 0.1.7 through a SHA-bound Composer
review dist. Separate-request PHP 7.4/8.3 tests cover subsite discovery, persisted
cache, native Network Admin row/upgrade with Core and SDK unloaded there, and
the fresh-network-check boundary. The workspace subsite-only-beta41-20261128
report owns exact package/provenance and all files. Published beta.40, live sites
and store products are unchanged; GitHub publication remains separate.

Core's former AddOnUpdater subclass is removed. Core collects product parameters
and requests the SDK's license context; SDK forwards these to EDD's native
updater through its callback owner. EDD retains metadata, notifications and popup
behavior. The owner's later clarification excludes custom overrides or a new
popup endpoint. The reproduced subsite details limitation is documented separately;
it does not expand this registration change into an update UI implementation.

The current catalog-registration-sdk-20261127 workspace report records SDK 0.1.6,
Core beta.40, six self-registering companions and Account Service 0.1.24 candidate
acceptance and exact package hashes. The reports below are historical releases.

The [implementation/package report](</Users/Fitoussi/Documents/ChatGPT/WPGEO Development/logical-forms-planning/addon-updates-20261127/REPORT.md>)
owns native single-site/multisite upgrades, background opt-in, PHP boundaries,
actual saved-pass store delivery and the complete file inventory.
The [beta.39 correction report](</Users/Fitoussi/Documents/ChatGPT/WPGEO Development/logical-forms-planning/addon-update-ui-audit-20261127/REPORT.md>)
supersedes beta.38's network limitation and adds fresh context, notice and native
changelog-panel acceptance using the exact corrected ZIP.

## Free Core distribution

### Initial release and release-candidate packages

The canonical 1.0.0 build uses WordPress.org updates: it omits the Update URI
header and defines LFORMS_BETA_UPDATES as false. The separately generated
1.0.0-rc.1 package retains Update URI: false and enables that build flag, so
pre-approval installations continue receiving license-free GEO my WP updates.
Both use logical-forms/logical-forms.php; paid add-on update policy is unchanged.

After 1.0.0 is approved and published in the directory, offer the exact same
1.0.0 ZIP through GEO my WP. The installed RC updater downloads that higher
version; the next request uses directory updates. Keep that transition download
available for late RC users. Do not switch the store package before directory
publication or claim that a directory listing alone changes an installed RC.
Site-level automatic-installation preferences remain authoritative.

### Free Core beta updater

`Licensing\CoreUpdater` is composed independently of the suite manager, after
SDK election on admin, cron and WP-CLI requests. It requires both the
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
installation contracts. Paid updater wiring is described above.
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
