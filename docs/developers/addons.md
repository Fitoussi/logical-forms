# Add-ons catalog and installation

Core merges remote discovery and installed add-ons at `logical-forms-addons`. Pro is optional;
other add-ons depend on Core, with their own declared integration prerequisites.
The GEO bridge additionally requires GEO my WP. Only the relevant integration is
available when Create Posts or User Registration is active.

## Catalog and self-registration — Core beta.40

The optional protected `AddOn::licensing()` declaration supplies `plugin`
(plugin_basename of the add-on's own main-file constant), stable `product_id`,
`package_id`, numeric EDD `item_id` and `license_group` (default
`logical-forms-all-access`). AddOn API 4 collects this before feature requirements
are checked. Collection makes no request and does not gate features or save a key.
The six coordinated companions require Core beta.40; install Core first.

Product identity is collected before init without evaluating `title()`. When
`licensing()` omits `name`, Core resolves the translated title at init priority 0,
before updater composition at 5 and feature initialization at 10. The original
identity declaration is reused; explicit names remain unchanged. Early registry
readers see the normalized plugin slug until the translated name is ready.

AddOns/Registry collects declarations; Inventory merges their technical identity
with the trusted public directory, known installed products and the bundled six
fallbacks. Native WordPress headers and activation state describe installed
software. Remote latest versions never replace installed versions. Conflicting
identities do not silently retarget an installed plugin. An incomplete public
entry can appear without an install/update action; missing values are not guessed.

StoreCatalog accepts new products in family `logical-forms`, including before a
Pass is saved. Account Service 0.1.24 adds public `update_item_id` and an
unambiguous `install_package_id`; no credentials or authorized URLs are public.
One directory request is shared/cached for five minutes, failures for 30 seconds.
The last valid snapshot survives outages; historical identities are retained
only for products still installed. Inactive PHP is never executed for discovery.

Cards, explicit native operations and updates use the same resolved inventory.
Installation keeps existing nonce/capability, fresh store authorization and
verified inactive-on-install behavior. The SDK receives each product's own ID
and the existing central Pass context; there are no per-add-on key copies.
Generic updater behavior belongs to SDK 0.1.6; Core retains its suite-specific
license source policy. The bundled catalog is an offline fallback, not a
prerequisite for new online products. See licensing.md for multisite scope.

## Local first-install integration — November 25

The current local source adapts the WPForms/EDD same-tab hosted upgrade pattern
to independently optional paid add-ons. This does not require Pro. It is not a
claim of WordPress.org reviewer acceptance, and no production deployment occurred.

- With no running official installation provider, Install starts the SDK's
  `Compatibility\WPGeo\HostedInstallation` protocol. The browser navigates to the
  pinned store by form POST in the same tab, carrying only request/browser proof.
  No account login, permanent Connect relationship, iframe or popup is introduced.
- The store shows the site, add-on/version and Approve/Cancel. Its return link is
  confined to that site's `wp-admin/admin.php` page and a nonsecret intent locator.
  After approval Account Service 0.1.21 returns the browser automatically, with
  a Return to Add-ons fallback link. A GET only prepares markup;
  JavaScript submits a fresh nonce-protected completion POST once. Without JS,
  Continue to approval and Complete installation remain ordinary form buttons.
- Cancellation returns directly to Add-ons with a neutral notice and no resume
  intent. The public `ollicense_installation_result=cancelled` hint is display-only,
  never install authority. Core suppresses resume even if an old locator is also
  present, and JavaScript removes both navigation fields from browser history.
  No approval, redemption, installation or local intent write occurs from that GET.
- Expired approvals keep a browser-authenticated, revalidated Return to Add-ons
  link while the store's bounded recovery record remains available. That link
  carries no installation intent. Approval authority still expires at five
  minutes; no automatic redirect, completion attempt or extension is introduced.
- The SDK rechecks administrator/session, HTTPS site, original saved key,
  current file-modification policy, product/package and exact basename. It claims
  the local intent atomically before redemption, compares the returned context
  and installs through the existing verified native writer. Failure never falls
  back to a direct key ticket or retries an uncertain write. Installation remains
  inactive; activation is the next explicit native action.
- Hosted installation permits HTTP for local clients using `.local`, `.test`,
  `.localhost`, `localhost`, `127.0.0.1` or `[::1]`. Public clients still require
  HTTPS on the request and WordPress Address. The SDK and service enforce this
  policy; Core does not add its own transport guard. Store requests, approval
  pages and package downloads retain their HTTPS requirements.
- Core beta.36 renders the fresh completion form only inside the requested
  add-on card. Its button shows Installing… during the one-shot AJAX completion;
  there is no separate progress button or paragraph above the license widget.
  Without JavaScript the card offers Complete installation. On failure, remove
  that intent/form and offer Reload Add-ons in the card; never retry it silently.
  Account Service 0.1.23 keeps automatic returns quiet, revealing neutral manual
  navigation help only if delayed, without flashing outcome confirmation content.
- All six official add-ons register a small request-local paid installation
  callback from their successful runtime initialization. Core rechecks native
  activation for the providing add-on on every command. An installed inactive
  add-on, saved license alone, or failed initialization supplies no provider.
  With a provider, subsequent installs use the existing fresh key-ticket route
  and AJAX page behavior. Deactivating the last provider restores hosted approval.
- A paid provider grants no license entitlement. Both paths still require the
  usable saved suite license and fresh store authorization for each package.

The SDK retains at most one nonautoloaded pending intent per administrator/site,
bound to the original browser session for five minutes. It stores a key fingerprint,
not the key. Expiry cleanup is registered for cron/user zero; exact-value deletion
cannot remove a newer intent. Completion consumption prevents duplicate execution.
Existing configuration transfer and installed add-on feature behavior are unchanged.

**Dependency boundary:** Core beta.35 retains SDK 0.1.5 through normal Composer
installation from a checksum-bound local review archive. The package works without
a source override or separate SDK plugin. Publication and conversion to its real
immutable remote reference remain separate. All six companion beta ZIPs contain
the paid-runtime integration; older active add-ons without it do not enable direct
installation automatically. Account Service 0.1.21 supplies the polished return
flow; its REST protocol remains compatible with SDK 0.1.5. No SDK/add-on rebuild
or new approval system is needed for this refinement.

## Card states and native actions

`AddOns\Inventory` resolves presentation, canonical plugin basenames and trusted
store package identities from registrations, directory and offline fallbacks. Missing add-ons
show Learn more when no key is saved. A saved key exposes Install, enabled only
for a valid license and native installation permission. Other saved-key states
retain a disabled Install button and one shared license note above the grid,
associated through `aria-describedby`; detailed status/recovery stays in the
license widget. When both actions appear, Learn more sits on the left and Install
on the right, including disabled Install states. The DOM/tab order follows that
same sequence; lone native actions remain right-aligned. Card-specific
permission/dependency/package requirements retain their existing messages.
Installed add-ons expose native
Activate/Deactivate regardless of license status, subject to WordPress permissions,
dependencies, complete packages and runtime requirements.

Only a missing add-on with a currently valid license can expose a held hosted
completion form and its automatic resume marker. A changed/removed key leaves the
held intent untouched and renders the normal disabled Install or Learn more state;
no completion POST is automatically started. Installation authorization remains
server-owned. Card preparation passes only a key-presence boolean to the template;
AJAX refreshes return credential-free HTML, never the key.
This presentation change does not alter saved license status, verification,
expiry, installed feature availability or any add-on runtime.

Install uses an explicit POST with an operation/add-on-specific WordPress nonce.
The handler verifies manage_options, and Installer independently checks
install_plugins, the resolved product and the saved license again. Browser-supplied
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
retained. Card artwork uses the teal accent only for the native active state; inactive and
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

`AddOns\Installer` delegates direct authorization and installation to the elected
SDK's `Compatibility\WPGeo\LicenseKeyInstaller`. It obtains a fresh license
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
