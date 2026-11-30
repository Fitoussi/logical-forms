# Initial release and GEO my WP release candidate

November 30 dropdown follow-up is available as one separate owner-test ZIP in the
[dropdown report](</Users/Fitoussi/Documents/ChatGPT/WPGEO Development/logical-forms-planning/dropdown-default-20261130/REPORT.md>).
A blank placeholder now omits the generated option and selects the first real
choice initially unless an explicit default is configured. The previously sealed
release variants below have not been regenerated. The owner deferred both final
packages until actual WordPress.org submission preparation.

Canonical source is the 1.0.0 WordPress.org build. It removes Update URI: false
and defaults LFORMS_BETA_UPDATES to false. The staged 1.0.0-rc.1 build retains
that header, enables the flag and has matching prerelease/ZIP-install/update
disclosure copy. No second runtime codebase is maintained; only bootstrap and
readme differ between installable artifacts.

Both include the latest approved Core work, SDK 0.1.11, translation timing fix,
explicit domains on the two upload REST messages and a generated translation POT.
The owner-tested refresh includes direct starter-card buttons shown on hover or
keyboard focus, always visible on touch devices, without radio selection.
Exclude hidden .gitkeep placeholders from both packages. Directory listing assets
are separate from the installable plugin, with seven captions matching numbered
screenshots, the approved real-builder banners and the existing product symbol.

Keep the RC on GEO my WP until 1.0.0 is approved and actually published in the
directory. Then offer the identical tested stable ZIP through the existing Core
store feed; an installed RC can download it before switching future checks to
WordPress.org. Retain that transition download for late RC users. Paid add-on
licensing, installation and update channels remain unchanged.

The [refreshed workspace report](</Users/Fitoussi/Documents/ChatGPT/WPGEO Development/logical-forms-planning/release-refresh-20261129/REPORT.md>)
owns exact manifests/checksums, checks, warning dispositions and source/dependency
provenance. The November 30 source checkpoint adopts published SDK v0.1.11 at
246fc383aa21bb1d022dff328b5fa51a077e72aa through normal Composer VCS resolution;
the local package repository is removed. The workspace core-sdk-source-push-20261130
report owns the lock/installed metadata and source commits/pushes. Existing ZIPs
retain their original bytes/provenance until final packaging is authorized.
Keep SDK visibility/source-link policy as the owner selected. Prior ZIPs, live
sites, store mappings and directory state are unchanged by package preparation.
