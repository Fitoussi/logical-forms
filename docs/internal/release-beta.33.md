# Logical Forms beta.33 release

November 25, 2026. The owner authorized SDK 0.1.4/Core beta.33 commit, push and
GitHub publication, finalizing the remote SDK pin and reports. Production remains
unchanged. No real key, store mapping, public policy or Test Site 3 state is changed.

Core requires SDK 0.1.4 at published commit
b801d94a413064a56dac88d999b743da50b9e6ba. EDD 1.0.4, zxcvbn 1.4.2 and mbstring
polyfill 1.43.3 retain their full lock records. The passive SDK bootstrap/election
contract is unchanged. The final package is built from this exact tagged source,
with fresh runtime-only dependencies and without the old local-archive lock.

The release includes independent Free Core public updates and the reviewed
Add-ons/license widget consolidation, native AJAX controls, scoped styling and
status-aware feature previews. The beta flag plus Update URI:false gate the public
updater. Current-slot beta versions and the WordPress.org transition are documented
in ../developers/licensing.md. Existing beta sites need a first manual installation.

Acceptance includes all six standalone suites, 38 JavaScript tests, native Core
manual/background upgrades, actual form/entry/settings retention, both PHP 7.4/8.3,
clean/combined EDD stores and 20 independent SDK/consumer composition boots. The
earlier full acceptance belongs to workspace core-public-updates-20261125; final
runtime equivalence, remote Composer pin, native final-package smoke, Git refs,
checksums and download-back receipts belong to sdk-core-release-20261125.

The private prerelease attaches versioned/unversioned installable Core ZIPs and
SHA256SUMS.txt. Source archives are not installable distributions. Separate
production rollout and Free Core public policy enablement are still pending.
