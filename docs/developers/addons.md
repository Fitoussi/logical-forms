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
Success redirects back with 303. Installation leaves the plugin inactive; the next
explicit action is Activate. No JavaScript installation controller is needed.

`AddOns\Installer` delegates authorization and installation to the elected released
SDK 0.1.3 `Compatibility\WPGeo\LicenseKeyInstaller`. It obtains a fresh license
ticket and streams its package through the pinned store profile. The SDK checks
ticket identity/expiry, response headers, digest, archive tree, plugin identity and
version, and uses its destination lease and native Plugin_Upgrader. Existing folders
are never overwritten. Temporary downloads and owned leases are released on failure.
Core exposes bounded messages rather than remote payloads or credentials. A site
that needs filesystem credentials receives guidance to use WordPress ZIP upload.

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

The approved EDD suite product still needs to be created and its exact positive
ID configured as LFORMS_LICENSE_ITEM_ID. Missing/zero identity disables activation
and installation even if a cached option claims validity. Test ID 900001 exists
only in the isolated fixture, never in Core defaults or retained site configuration.

Catalog::package() uses the official add-on slug as stable store product identity
and `standard` as package identity. The store must explicitly map those identities
to approved deliverables and suite entitlement. They are not guessed numeric EDD
Download IDs. No real store mapping or account record is created by this work.

Acceptance uses mocked store transport with the real released SDK, native WordPress
installer and an existing official Help Scout ZIP. The mock is an isolated test MU
plugin, excluded from distributable Core. The
[implementation report](</Users/Fitoussi/Documents/ChatGPT/WPGEO Development/logical-forms-planning/addons-installation-20261124/REPORT.md>)
owns evidence, file inventory and limits. Real store acceptance, automatic updates,
Connect and per-add-on license assignment remain separate work.
