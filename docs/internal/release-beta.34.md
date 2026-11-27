# Core beta.34 local package candidate

November 25, 2026. Prepared with SDK 0.1.5, Account Service 0.1.20 and six
coordinated paid beta add-ons. Publication and deployment remain separate work.

First paid installation uses a same-tab form POST to the pinned store's hosted
Approve/Cancel page. Return to Add-ons prepares a fresh guarded completion POST;
JavaScript submits once, with an explicit no-JS fallback. Installation leaves
the new add-on inactive. Once any official paid provider is active, subsequent
licensed installs use the existing direct AJAX path. Pro remains optional;
deactivating the last provider restores hosted approval. No permanent Connect
relationship, cached blanket approval or failure fallback is introduced.

The generated Composer lock uses the SHA-bound local SDK review archive; all
other full dependency records are unchanged. This is a local review lock, not
the final remote release pin. Fresh package runtime dependencies are installed
normally, with no manual vendor copying. Existing public Core updating remains
enabled under its unchanged beta opt-in and WordPress.org handoff rules.

Acceptance covers both PHP 7.4/8.3 native hosted/direct phases, actual extracted
runtime provenance, all six packaged provider activation/deactivation states,
Core's six standalone suites, source/bundled Add-ons JavaScript, standards,
compatibility and build. The store's native EDD/All Access approval checks pass
on both PHP versions. No retained Test Site 3 install or production change occurs.

[Coordinated report and rollout boundaries](</Users/Fitoussi/Documents/ChatGPT/WPGEO Development/logical-forms-planning/hosted-packages-20261125/REPORT.md>).
