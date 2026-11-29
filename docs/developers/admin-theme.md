# Logical Forms admin palette

Logical Forms administration uses the product-owned deep teal palette approved
on November 26, 2026. The orange product logo remains unchanged. This supersedes
the earlier orange control palette for this product's administration only.

## Ownership and scope

`assets/scss/_admin-theme.scss` owns the accent mixin. `dashboard-brand.scss`
applies it to the registered admin body and product wrapper through the existing
Dashboard asset enqueue. The body declaration also reaches dialogs and pickers
mounted outside that wrapper. No new asset registration or PHP behavior is needed.

| Role | Value |
| --- | --- |
| Primary action, selection, enabled switch, focus | `#176B67` |
| Action hover | `#10534F` |
| Accent link | `#176B67` |
| Soft accent surface | `#E8F3F1` |

The management palette intentionally keeps routine form/entry links charcoal.
Its selected-navigation token follows the admin accent rather than an independent
orange literal. Existing red danger and green success tokens remain independent.
Backgrounds, borders, typography, dimensions and neutral secondary actions retain
their current rules. Primary buttons use a visible teal keyboard-focus outline.

Native checkbox/radio controls inside `.logical-forms-app` also receive the admin
accent through a low-specificity `:where()` rule in `dashboard-brand.scss`. This
includes Entries' Columns disclosure and management selection controls. Keep the
WordPress admin theme variables on those inputs too: WordPress can paint checked
backgrounds/borders through its own CSS even when `accent-color` is correct. Keep
native appearance, focus, keyboard, disabled and checked behavior. More-specific
form/preview rules retain their own Appearance accent; controls outside this
product wrapper are unaffected.

`entry-print.scss` includes the same mixin for its authenticated standalone Print
control. The printed entry values and print-media rules are unchanged. The shared
Flatpickr stylesheet retains its public defaults; `dashboard-brand.scss` overrides
only a picker below the registered Logical Forms admin body.

## Contextual resource links

The owner approved a consistent persistent underline for contextual documentation
links on November 26. `dashboard-brand.scss` owns the shared treatment for
`.logical-forms-help-links a` and Notifications' `.logical-forms-action-footer a`
inside the product admin wrapper/body. Use the accent token for deep teal even
on management pages whose routine links use charcoal. Hover uses the darker
accent-hover token; underline offset is `0.15em`, and keyboard focus retains a
2px teal outline with 3px offset. The resource selector overrides form settings'
general link reset without applying underlines to navigation, buttons or row titles.
The old footer-only charcoal declaration is removed from `form-settings.scss`.

Core and extension help metadata share this treatment, including builder footers
and the calculation dialog. No add-on-specific stylesheet or markup change is
needed. Link labels, destinations, new-tab announcements and native internal
navigation remain unchanged. The [local styling report](</Users/Fitoussi/Documents/ChatGPT/WPGEO Development/logical-forms-planning/help-link-styling-20261126/REPORT.md>)
owns build, actual browser/focus/hover/mobile checks and complete file inventory.

## Boundaries

Do not change the reusable Dashboard/UI token defaults to theme this product.
Other products, SDK assets, vendor code and store-hosted approval pages have
separate ownership. Logos are image assets and are not recolored by these rules.

Public form colors and saved Appearance values remain independently owned by the
[Appearance defaults](appearance.md). The separately approved November 26 frontend
follow-up changes their default to teal; explicit Appearance colors still win.
The admin mixin does not supply public colors. The builder's editing controls
continue to use admin colors independently of public rendering.

Run `npm run build` after editing the mixin or its importing stylesheets. Check
normal/hover/focus colors, enabled switches, selected navigation, invalid-license
feedback, dialogs and responsive layouts. Compare frontend assets and logos to
their before-task fingerprints, and confirm a public preview loads no admin
branding stylesheet. The November 26 implementation report owns exact verification
evidence and generated-file inventory.
