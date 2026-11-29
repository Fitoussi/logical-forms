# Core beta.41 local test candidate

Embed Licensing SDK 0.1.7 through normal Composer adoption of a SHA-bound local
review archive. Reusable network credentials live in the opted-in SDK. Core
retains its product/catalog/add-on registrations. No legacy migration, subsite
scan, network activation requirement or MU loader is added.

The owner retained normal subsite-driven discovery and shared network update
cache behavior. A plugin active only on a subsite can contribute an update there,
which Network Admin can install without loading Core on the main site. A fresh
independent network check still needs the product updater loaded on that request.

The workspace subsite-only-beta41-20261128 report owns separate-request tests,
exact-package acceptance, dependencies, hashes and the complete file inventory.
This is an unpublished local test candidate; no production, store product or
GitHub publication change is included.
