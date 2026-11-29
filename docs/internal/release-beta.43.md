# Core beta.43 — local multisite native details candidate

Embed SDK 0.1.9 normally through Composer using an immutable SHA-bound local
source archive. WordPress renders the normal details iframe on the active subsite;
EDD supplies metadata and native cache. No store changelog text is edited.

The final Core ZIP passes 224 checks across 28 separate WordPress 6.5 requests on
PHP 7.4/8.3 with no source-election override. Browser verification covers styled
Thickbox, metadata sidebar, Update Now button and Description/Changelog navigation.
Native Network Admin AJAX upgrades succeed while Core/SDK are unloaded there.
The shared update cache and independent site-license policy remain unchanged.

See workspace native-details-beta43-20261129/REPORT.md for exact package identity,
files and limits. Local candidate only: no owner-retained install, live changes,
store product edits, commit, push, tag or GitHub release.
