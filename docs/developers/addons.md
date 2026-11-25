# Add-ons catalog and installation

Core owns the six official cards at `logical-forms-addons`. Pro is optional;
other add-ons depend on Core, with their own declared integration prerequisites.
The GEO bridge additionally requires GEO my WP. Only the relevant integration is
available when Create Posts or User Registration is active.

## Card states and native actions

`AddOns\Catalog` owns names, descriptions, icons, Logical Forms learning URLs,
canonical plugin basenames and trusted store package identities. Missing add-ons
show Learn more without a configured valid suite license. A valid saved suite key
and native installation permission expose Install. Installed add-ons expose native
Activate/Deactivate regardless of license status, subject to WordPress permissions,
dependencies, complete packages and runtime requirements.

Install uses an explicit POST with an operation/add-on-specific WordPress nonce.
The handler verifies manage_options, and Installer independently checks
install_plugins, the bundled allowlist and the saved license again. Browser-supplied
keys, product/package IDs, URLs and return destinations are never adopted.
Signed-in AJAX enhances these forms through `lforms_manage_addon`, reusing the
same operation/add-on nonce and native lifecycle checks. It returns fresh card
HTML and leaves the widget untouched. Install leaves the plugin inactive; the
next explicit action is Activate. The native POST/303 fallback remains. Failed
writes are never automatically retried.

## License widget and presentation refresh

`Admin\AddOnsPage` owns the native SDK widget at `#logical-forms-license` and
registers its guarded AJAX during dashboard composition. Settings → General
retains an Open Add-ons link. Saved state and SDK Verify/Remove/Refresh handlers
are unchanged. After the SDK's `license:updated` event, `lforms_refresh_addons`
checks its own nonce and manage_options, then returns only card HTML. No key is
posted or returned in either card request. Actions serialize while pending,
preserve initially disabled controls and announce bounded inline feedback.

The Add-ons stylesheet scopes widget borders, controls, typography, notices and
details to Logical Forms. Narrow screens wrap the input/actions; details scroll
locally. Docs and Support use Logical Forms URLs; the maker credit links to Oddly
Logical. SDK files and other plugins' widgets retain their own presentation.
Widget titles use 14px. The license input's normal/valid border uses the same
neutral border token as the page's cards, with existing focus and error styling
retained. Card artwork is orange only for the native active state; inactive and
missing add-ons use muted artwork. PHP-rendered AJAX fragments carry
the same data-state attribute, so action responses update icon styling naturally.
Names, descriptions and action buttons retain their normal contrast and behavior.

## Reuse boundary

The feature is contained in AddOnsPage, Catalog/Installer/StoreCatalog, license
adapters, templates and its JS/SCSS. Another plugin can adapt that module without
copying the dashboard, but still needs its namespace, actions/nonces, routes,
inventory/dependencies, suite/store identities, icons and theme. It is not yet a
configuration-only shared package. The dashboard already accepts page callbacks
and per-product footer links. No shared-package extraction is part of this change.

`AddOns\Installer` delegates authorization and installation to the elected released
SDK 0.1.3 `Compatibility\WPGeo\LicenseKeyInstaller`. It obtains a fresh license
ticket and streams its package through the pinned store profile. The SDK checks
ticket identity/expiry, response headers, digest, archive tree, plugin identity and
version, and uses its destination lease and native Plugin_Upgrader. Existing folders
are never overwritten. Temporary downloads and owned leases are released on failure.
Core exposes bounded messages rather than remote payloads or credentials. A site
that needs filesystem credentials receives guidance to use WordPress ZIP upload.
Ticket, package-delivery and package-verification failures have distinct bounded
messages. Page-owned notices retain WordPress's `inline` class so `common.js`
does not move them outside the centered Add-ons content.

## Optional public version metadata

Only a configured valid suite triggers `AddOns\StoreCatalog::read()`. It reads
`/wp-json/wpgeo-account/v1/products` from the SDK's trusted origin, with no key,
redirects disabled, a five-second timeout and a 128 KiB JSON limit. Schema version
1 must contain a list of at most 200 products. Known entries must match their exact
bundled product ID and main file, with bounded safe versions and no duplicates.
Unknown products are ignored. Remote copy, artwork, marketing/download URLs and
commands are never adopted.

Public responses are cached for five minutes; failures for 30 seconds. Cached
data is validated again. Failed metadata leaves all local cards and independently
authorized installation available, with one page-level notice. Metadata is never
entitlement. Installed versions remain local; a newer public version is an
informational hint only. This milestone does not wire automatic add-on updates.

## Store configuration and acceptance boundary

The master pass is EDD Download **372558**, configured by default in
`Licensing\LicenseManager`. Free Core **372559** has no paid license. The bundled
numeric `item_id` mappings, verified against the native draft store configuration,
are Pro **372552**, Create Posts **372553**, Front-end Editing **372554**, User
Registration **372555**, GEO my WP **372556** and Help Scout **372557**.

`Catalog::package()` retains the official add-on slug as stable store `product_id`
and `standard` as `package_id`. Numeric Download IDs are store references, not a
replacement for the SDK ticket protocol. The store maps native price ID 0 to
`standard`; pass plans 0/1/2 remain master license plans, not add-on package IDs.
All six deliverables belong to Logical Forms category 762 and family 761. The
pass covers category 762; Free Core and the pass itself are outside that category.

An explicit zero LFORMS_LICENSE_ITEM_ID still disables activation and installation
even if cached state claims validity. Historical test ID 900001 remains confined
to its isolated fixture. No posted numeric ID, package identity or key is trusted.

The owner subsequently published the eight products and purchased/activated a
test pass on Test Site 3. All seven canonical beta file URLs explicitly use HTTPS;
CLI-generated `content_url()` values must request the HTTPS scheme because their
default can differ from the HTTPS web request. The pass has no ZIP.

Acceptance uses mocked store transport with the real released SDK, native WordPress
installer and an existing official Help Scout ZIP. The mock is an isolated test MU
plugin, excluded from distributable Core. The
[implementation report](</Users/Fitoussi/Documents/ChatGPT/WPGEO Development/logical-forms-planning/addons-installation-20261124/REPORT.md>)
owns the original mocked evidence, file inventory and limits. The subsequent
[production-backed acceptance report](</Users/Fitoussi/Documents/ChatGPT/WPGEO Development/logical-forms-planning/install-acceptance-20261124/REPORT.md>)
records a successful native Pro installation with the real pass on Test Site 3,
left inactive. Automatic updates, dynamic catalog expansion, Connect and per-add-on
license assignment remain separate work.
