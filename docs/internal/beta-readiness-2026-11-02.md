# Beta-readiness audit — November 2, 2026

November 8 follow-up defers duplicate lookups on public CAPTCHA forms until
final verification succeeds. Native and AJAX checks covered navigation,
failed verification, field feedback and concurrent verified submissions. See the
[duplicate feedback results](</Users/Fitoussi/Documents/ChatGPT/WPGEO Development/logical-forms-planning/beta-readiness-2026-11-02/REPORT.md#november-8-duplicate-feedback-after-captcha>).

November 8 follow-up limits Turnstile to five outbound calls per signed browser
attempt. Local tests covered transport retries, accepted replay and concurrent
requests for the last available slot. See the
[Turnstile attempt limit results](</Users/Fitoussi/Documents/ChatGPT/WPGEO Development/logical-forms-planning/beta-readiness-2026-11-02/REPORT.md#november-8-turnstile-call-limit>).

November 8 follow-up adds hourly address and form limits to automatic visitor
notifications. Local WordPress checks covered normal sends, skips, admin
delivery and concurrent submissions across forms. See the
[notification throttling results](</Users/Fitoussi/Documents/ChatGPT/WPGEO Development/logical-forms-planning/beta-readiness-2026-11-02/REPORT.md#november-8-visitor-notification-throttling>).

November 8 follow-up limits each upload source to 25 pending files and 64 MiB
by default. Local multipart tests verified independent sources, cross-form
enforcement and shared staging capacity under concurrent requests. See the
[source allowance results](</Users/Fitoussi/Documents/ChatGPT/WPGEO Development/logical-forms-planning/beta-readiness-2026-11-02/REPORT.md#november-8-per-source-staging-allowance>).

November 29 supersedes the earlier total-storage budget: the owner removed the
cumulative quota and historical-upload scan. Per-file limits, field file counts,
source/site temporary budgets, staging locks and cleanup remain. See the
[current removal and upload-protection acceptance](</Users/Fitoussi/Documents/ChatGPT/WPGEO Development/logical-forms-planning/upload-quota-removal-20261129/REPORT.md>).

November 8 follow-up simplifies upload navigation and the shared 256 KiB action
payload limit. The local WordPress upload and notification regressions passed.
See the [cleanup results](</Users/Fitoussi/Documents/ChatGPT/WPGEO Development/logical-forms-planning/beta-readiness-2026-11-02/REPORT.md#november-8-upload-and-notification-cleanup>)
for coverage, data preservation and the remaining scan findings.

November 4 demo-cleanup follow-up: A3 is addressed in source. Development routes,
callbacks/stores, prototype branches and demo assets are deleted; Forms is the
landing page with its production URL intact. Reference lives entirely in the
separate local logical-forms-reference plugin, preserving the two owner forms.
The MU bridge is removed. Two demo-only option records were removed directly,
without runtime conversion code. See the [cleanup report](</Users/Fitoussi/Documents/ChatGPT/WPGEO Development/logical-forms-planning/demo-cleanup-2026-11-04/REPORT.md>)
for tests and preservation. The audit ZIP below is historical; staging-abuse and
remaining release acceptance are still separate work.

The authorized Test Site 2 and source review covered checkpoint
`2a32d4319066d4992523baa3a9e42de14c5c40bb` at `0.1.0-dev`.

The authoritative [report](</Users/Fitoussi/Documents/ChatGPT/WPGEO Development/logical-forms-planning/beta-readiness-2026-11-02/REPORT.md>)
and its [credential-free evidence](</Users/Fitoussi/Documents/ChatGPT/WPGEO Development/logical-forms-planning/beta-readiness-2026-11-02/EVIDENCE.json>)
record findings, reproduction, scope and limitations. Runtime source was not changed.

Before public beta invitations, correct Rating's inherited Number validation
metadata, address anonymous discovery of staged uploads through WordPress Media
REST, and gate development demo navigation/update obsolete package descriptions.
Public-by-link upload storage and the predictable-ID repeated-form limitation
remain distinct owner-approved policies; neither was silently redesigned.

November 3 follow-up: upload discovery and new-file access are now corrected in
the implemented storage/download milestone. See developers/file-upload.md and its
linked implementation report for Test Site 2 acceptance and preservation. Existing
public file URLs remain intact; new files use protected storage and committed
bearer links. Rating warnings, demo cleanup and the staging-abuse follow-up remain
open. This updates A2's original audit status without changing the historical results.

November 4 follow-up: A1 is corrected in Rating's own validation metadata method.
The shared Field contract supplies messages; Rating no longer reads Number-only
settings. PHP 8.3/8.5 warning-as-error tests cover all 26 bundled types and the
enabled Reference extension, with custom messages and both rendering surfaces.
Scale validation and focused production-JS/native-no-JS controls pass. See the
[Rating report](</Users/Fitoussi/Documents/ChatGPT/WPGEO Development/logical-forms-planning/rating-validation-2026-11-04/REPORT.md>).
Demo/package cleanup and staging-abuse policy remain open; the original audit
results below are historical, not a claim that these corrections were in its ZIP.

Fresh package installation, all 26 providers, AJAX/reload/JS navigation with JS and
without JS, PHP submission checks, upload/repeater flows, worker guards,
cron-disabled immediate email, synchronous email and cron callback recovery were
exercised. Deactivation/reactivation preserved all four tables. All 17 local JS
suites and the 23/2/57 standalone PHP checks passed; the advertised PHPUnit entry
point currently runs no tests. Rating warnings and upload discovery remain open
despite the passing assertions. Full minimum-WP/browser/cache/load acceptance is
not claimed.

Performance follow-up: Forms list measured 24 queries for seven forms; aggregate
status/entry totals rather than querying entries per form. Prioritize concrete
defects and demo separation over a broad class/folder refactor.

All owned Test Site 2 fixtures, uploads, sessions and the temporary MU helper were
removed. Original posts/settings/plugin load order were preserved. The audited
package remains installed but inactive; no other plugin source or owner gmwdev
data was changed. No publication or push was performed during the review.
