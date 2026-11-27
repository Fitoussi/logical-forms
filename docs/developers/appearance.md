# Form Appearance

## Current default accent — November 26, 2026

Core's public controls now default to deep teal `#176B67`, matching the approved
admin action color while keeping the orange logo. `_frontend-defaults.scss`
owns the public accent used by Clean/Soft, base form styles, frontend owner-list
actions and field-preview defaults. Validation errors remain red.

Explicit Appearance accents and button colors keep their saved values, including
orange. Blank overrides use the current preset directly. There is no old-palette
detection, migration, legacy switch or saved-default rewrite.

The Flatpickr popup is mounted outside the form, so `temporal-picker.js` copies
the owning form's computed accent to its popup after initialization and whenever
it opens. This keeps independent/repeated embeds and local Appearance preview
changes aligned without changing date values, parsing or provider callbacks.
User Registration's separate account confirmation button also defaults to teal;
it can inherit the same public accent variable when present.

The [frontend palette acceptance report](</Users/Fitoussi/Documents/ChatGPT/WPGEO Development/logical-forms-planning/frontend-teal-20261126/REPORT.md>)
owns the Core/extension inventory, verification and unchanged-production boundary.

## Presets and controls

**Form → Settings → Appearance** provides Clean and Soft presets and optional
form-wide overrides. Clean is the default. Soft uses a tinted input surface,
lighter borders and rounder corners. Both inherit the site's font family, with
a controlled 16px base size, 14px medium-weight field labels and 13px regular
component labels. Above-input labels use an effective 8px bottom margin.
Standard inputs and single selects are 40px high at the default font size;
larger fonts grow the controls as needed. Parent-row spacing is 36px, with
compound components using 8px vertical/12px horizontal gaps, capped by the
parent gap settings. Compact/Standard/Comfortable minimum heights are
36/40/46px. Clean has 3px corners; Soft retains its rounder 8px preset.
The builder keeps its existing product-owned presentation.

The settings page shares General's panel, heading, description and native control
styles through the [Form Settings content shell](form-settings.md). Its controls
and live preview remain page-owned. The shared admin styles do not enter the
preview document or change the frontend presets described here.

The November 4 layout trial keeps the shared page/header width and typography.
On wide screens, a 300px controls column leaves the remaining space for a sticky
preview, with a 20px gap. The preview frame uses 12px padding and its isolated
document uses 16px; its explanation is shorter. Below the existing 1400px
breakpoint, controls and preview stack as before.

Preset is always visible. Typography & controls, Spacing & width, Colors and
Buttons use native details/summary groups; Typography opens initially and the
others start collapsed. Users can open more than one group, including without
JS. Disclosure state is not saved and does not mark the form dirty. PHP opens
groups containing rejected settings; native browser validation reveals an
invalid collapsed control before focusing it. Inputs stay mounted and retain
their ordinary names, values, constraints and native Save behavior. Reset and
live preview continue to include controls in closed groups. No preview expand
mode or new settings/storage were added.

Neutral outlines share the Border color override: native/enhanced inputs,
checkboxes/radios, image cards, repeater frames/separators, upload areas/files and
the slider handle. Focus, selected choices and errors retain their semantic colors.
Slider handles use `grab`, then `grabbing` while active; disabled handles retain
the default cursor. These rules target the WebKit and Firefox thumb pseudo-elements,
leaving the track cursor and native pointer/keyboard behavior unchanged.
Native checkbox/radio inputs keep keyboard behavior; custom outlines include
forced-color fallbacks. Enhanced multi-selects use borderless chips/search and
one outer focus ring. Clear selection is a compact, flush-aligned text action.

Default task buttons use 13px text, 7px vertical/16px horizontal padding and a
36px minimum height. Repeater Add/Remove share the main button settings. The
Appearance iframe is 800px high and displays disabled sample repeater buttons;
it never adds real rows or submits the preview.

Enabled task buttons retain the pointer cursor and darken slightly on mouse
hover in both presets, including custom button colors. Disabled buttons retain
their existing appearance and cursor. Keyboard focus keeps its visible outline;
reduced-motion preferences disable the short hover transition.

The page provides base font size, Compact/Standard/Comfortable control sizing,
corners, input border width, row/column spacing, optional form maximum width and
alignment, accent/text/label/description/input/border colors, and button colors
and padding. Textarea height still uses its existing rows setting; field widths
and submit-button span/alignment still belong to the builder grid.

Blank overrides inherit the selected preset. Changing presets retains explicit
overrides. **Reset overrides to preset** clears the controls locally; Save is
required to apply the reset. Colors accept six-digit hex values or blank; the
native color picker updates the adjacent text control. All settings can also be
edited and saved without JavaScript. Choose readable contrast for custom colors.

## Storage and API

`definition.settings.appearance` contains native values. `Forms/Appearance.php`
owns their declarations, bounds, defaults and translation to CSS variables.
`Forms/Settings.php` uses that validator for native admin, settings API and full
builder writes. No new table, document version or migration is needed. Reading
an existing form resolves Clean without rewriting its stored record.

```php
$current = \LogicalForms\API::get_form_settings( $form_id );
$appearance = $current['settings']['appearance'];
$appearance['preset'] = 'soft';
$appearance['font_size'] = 16;
$appearance['accent'] = '#247454';

$saved = \LogicalForms\API::update_form_settings(
	$form_id,
	[ 'settings' => [ 'appearance' => $appearance ] ],
	$current['version']
);
```

Pass actual integers, not numeric strings, to the PHP API. To patch individual
overrides, start with the resolved appearance group as above; a newly supplied
appearance group resolves omitted members to defaults. Unspecified outer form
settings, fields, actions and layout remain unchanged. Existing permissions,
held-version conflicts and form-settings validation/save hooks remain in force.

| Key | Accepted values |
| --- | --- |
| preset | `clean`, `soft` |
| font_size | Blank or integer 12–24 px |
| control_size | Blank, `compact`, `standard`, `comfortable` |
| radius / border_width | Blank or integer 0–24 / 0–4 px |
| row_gap / column_gap | Blank or integer 0–64 px |
| max_width | Blank or integer 240–2000 px |
| alignment | Blank, `left`, `center`, `right` |
| accent / text / label / muted | Blank or six-digit hex color |
| input_background / border | Blank or six-digit hex color |
| button_background / button_text | Blank or six-digit hex color |
| button_padding_x / button_padding_y | Blank or integer 8–48 / 4–24 px |

## One stylesheet and scoped overrides

Development source `_appearance.scss` is imported into the existing
`build/css/frontend.min.css`. There is no stylesheet per preset and no extra
frontend JavaScript for styling. Public forms and protected saved previews receive:

```html
<form class="logical-forms logical-forms-form-47 logical-forms-theme-soft">
```

Preset classes declare shared CSS variables. Explicit saved overrides produce a
scoped CSS rule, for example:

```css
.logical-forms.logical-forms-form-47 {
	--logical-forms-font-size: 16px;
	--logical-forms-accent: #247454;
}
```

The renderer attaches this through `wp_add_inline_style` before the shared sheet
prints, or returns a safe style block when a shortcode renders after `wp_head`.
Identical rules are emitted once per request, including repeated form embeds.
Fields receive no new `style` attributes. Different forms keep independent
overrides; repeated copies of one saved form intentionally share its appearance.

Most keys map directly to `--logical-forms-{hyphenated-key}`. Control size maps to
`input-padding-x`, `input-padding-y` and `input-height`. Alignment maps to
`margin-start` / `margin-end`. The usual field wrapper classes and rendering
filters remain available for extension styles. Theme rules with higher specificity
or `!important` can still override these defaults; arbitrary theme CSS is not reset.

## Editor preview

The page reuses the protected saved preview in a read-only iframe. Local JS changes
the preset class and one preview stylesheet; it sends no REST request per edit.
Saved CSS is removed inside this isolated preview before local overrides are
applied, so Reset really previews the preset. Save uses the existing native
FormSettings lifecycle, nonce, exact control set, version and receipt handling.

The preview uses its own document's inherited font family. Check an embedded form
on the real theme to assess its inherited typeface. Confirmation messages and
third-party CAPTCHA/rich-text editor chrome keep their existing presentation.
Per-field design controls, custom fonts and a full theme designer remain deferred.

See `tests/integration/appearance.php`, `tests/browser/appearance.cjs` and
the test README for disposable acceptance fixtures.
