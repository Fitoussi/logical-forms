# Help page

The permanent **Logical Forms → Help** page uses the existing Dashboard lifecycle
and `manage_options` capability. It is last in the native WordPress submenu.
Forms remains the product's default landing page. The Forms list's Getting
started link targets `logical-forms-help#logical-forms-help-getting-started`.

`Admin/HelpPage` owns the fixed local route, prepared resource metadata and PHP
renderer. Its loader returns the existing `presentation.render_heading = false`
contract because the product template supplies the one visible H1. Do not add
page-definition options or modify the reusable Dashboard for this screen.

The cream welcome section reuses the previous modal's presentation and example
form. **Create a form** links to `Forms/NewForm::url()`, while **Go to Forms** uses
`Forms/Screen::list_url()`. These are ordinary navigation links; neither creates
or submits anything. The former dialog template, modal bindings, `lf_welcome`
navigation parameter and first-visit option issuance are removed. There is no
compatibility route, option cleanup, redirect or saved onboarding state.

Setup guides cover Email and Turnstile. The Help Scout card is included only if
`Settings/SiteTabs::all()` contains `helpscout` and `SiteTabs::can_manage()` allows
the current user to access it. This inspects request-local declarations and
permissions, without reading credential values, checking a remote connection,
activating an add-on or adding another Help registry.

Curated guide links use the shared `Admin/HelpLinks` renderer: escaped labels and
URLs, HTTPS destinations, decorative external-link marks, `noopener noreferrer`
and a screen-reader announcement for the new tab. Local form navigation stays
in the same tab. The owner removed the redundant top section-menu row; the
introductory section retains its target for the Forms Getting started link.
The button arrow and example envelope use existing bundled CSS-mask icons,
avoiding external SVG sprite references. The support link uses the owner-confirmed
`https://logicalforms.io/support/`; the owner is preparing a dedicated page at
that address. Website publication and signed-out support acceptance remain
separate from this local implementation. The existing footer and license support
destination are retained.

The support panel includes concise reproduction guidance, a native disclosure
and the current Core version. It does not collect diagnostics, transmit a ticket,
expose saved settings or generate a system report.

`assets/scss/help.scss` and `_help-welcome.scss` own this page's styling under
`logical-forms-help-screen`. The ordinary build produces `build/css/help.css`
and `help.min.css`; only the Help loader enqueues that stylesheet. No new
JavaScript, storage, frontend styling, shared framework change or dependency is
required. The existing orange logo and deep teal product accent stay intact.

`tests/integration/help-page.php` checks the full navigation configuration,
permission refusal, native route reuse, conditional Help Scout availability,
escaping, valid anchors and protected external links without settings writes.
The existing isolated installation checks cover removal of flag issuance.

The workspace [implementation report](</Users/Fitoussi/Documents/ChatGPT/WPGEO Development/logical-forms-planning/help-page-20261126/REPORT.md>)
owns browser checks, retained-data fingerprints and the complete file inventory.

