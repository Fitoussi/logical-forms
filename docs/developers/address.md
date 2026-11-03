# Address and the Compound base

`Fields\Address` and `Fields\Name` extend `Fields\Compound`, which extends
`Field`. Each actual field remains one configured object with one numeric ID.
Its named inputs are configuration arrays, not separately stored field objects.

## Shared behavior

Compound supplies the `object` value type, input-settings normalization/checks,
`get_inputs()`, empty/default maps, enabled string-input normalization, required
part errors, length validation and whole/component query projections. Protected
`normalize_input()`, error methods and rendering helpers allow specialization.
It shares attributes, labels, markers, descriptions and error markup.

Subclasses declare `input_defaults()`, settings controls, input rendering,
type-specific validation and whole-value formatting. Name retains its previous
settings, errors, markup, input ordering/dragging and space-separated output.
Address owns country policy and fixed rows. Other JSON-valued fields may still
extend Field directly: Compound handles named string inputs, not arbitrary
nested types or repeaters. Persistence, permissions and orchestration stay outside.

## Settings and fixed layout

Type: `address`. Stable keys: `line1`, `line2`, `city`, `state`, `postal_code`,
`country`. All start enabled and optional. Each has `key`, `enabled`, `label`,
`placeholder`, `required`, `default`, `description`. At least one stays enabled.
The parent required marker is derived, without a second Required editor.

Address shares Name's expandable input settings but has no drag handles or
ordering commands. APIs also reject reordered inputs. Fixed rows are Line 1;
Line 2; City/State; Postal/Country. A lone enabled member fills its row. Empty
rows disappear and pairs stack on mobile. Classes are
`.logical-forms-address-inputs`, `-row`, `-input`; there are no inline layout styles.
The outer form grid sizes the complete field.

`allowed_countries` is a native string list; `[]` allows the effective catalog.
The builder uses the `address_countries` custom native multiple-select adapter.
It automatically enhances Allowed countries with bundled Tom Select, providing
local search and removable selected-country chips. No extra setting or request is
needed. PHP still renders the native catalog and array transport; an empty list
still means all countries. Selections/removals have individual Undo steps. The
adapter hydrates current values, mounts once and destroys its widget/listener
when the settings panel unmounts, so field switching and Undo retain draft values.
Native selection remains usable without JavaScript. This admin enhancement is
independent of the frontend Enhanced country control setting below.
Country's default is a selector directly in its input settings. A conflicting allowed list
and default fails Save instead of silently changing the default.

Address's render_inputs_setting() delegates to Compound's PHP settings renderer.
The shared Settings UI renders all six inputs and their five settings before JS
runs. Address specializes get_input_settings_fields() only to supply Country's
default selector from get_countries(). JS hydrates unsaved values and binds local
edits; it neither constructs settings markup nor changes the fixed order.
See [PHP presentation filters](settings.md#compound-input-settings).

`enhanced_country` enables the existing Tom Select adapter, off by default. Native
Country remains usable without JavaScript. Ordinary settings update locally with
no render request. REST remains creation/explicit refresh; Save is authoritative.

`Data\Countries::all()` reuses the existing licensed CLDR 48 catalog, containing
257 lowercase country/territory codes, including supplemental CLDR territories.
It is not strictly an ISO-only list. Attribution stays in
licenses/choice-presets.md. Insertion-only choice presets read this same data;
existing saved choices are not rewritten. No network country lookup is needed.

No country is inferred from IP, locale or language. State remains text. Hiding
Country blanks new values; it is not a fixed-country mode. Country schemes,
dependent regions, postal masks, address copying, maps, coordinates and geocoder
providers remain outside this milestone. Native browser address autofill is included.

## APIs, values and storage

```php
$inputs = \LogicalForms\Fields\Address::input_defaults();
$inputs[0]['required'] = true;
$inputs[5]['default'] = 'us';

$result = \LogicalForms\API::add_field(
	$form_id,
	[
		'type'     => 'address',
		'settings' => [
			'label'             => 'Mailing address',
			'inputs'            => $inputs,
			'allowed_countries' => [ 'us', 'ca' ],
		],
	],
	[],
	$expected_form_version
);
```

Check `WP_Error` normally; subsequent writes use the returned form's current
version. A configured Form's `get_field($id)` returns the Address object. It has
the existing Field methods plus `get_countries($context)` and
`get_country_choices($context)`.

The native value is a six-key string map. Missing known parts become blank.
Text uses WordPress sanitization and the shared 255-character limit, preserving
Unicode. Postal codes remain strings with leading zeros, spaces and letters.
Country normalizes uppercase submitted/default codes to lowercase; nonblank
codes must belong to the effective allowed list. Disabled inputs reject new
nonblank content. Required errors identify the specific inputs. Core does not
verify deliverability or impose a universal postal regex.

Defaults populate initial controls only, never omitted/empty submitted values or
entry updates. Names are `logical_forms[fields][ID][city]`; IDs are
`logical-forms-FORM_ID-ID-city`. Existing create/update APIs, permissions,
versions and retries apply. `create_entry()` does not run submission Actions;
frontend submissions use the existing submission pipeline. Entry updates preserve
omitted fields; a supplied map replaces the whole field, blanking missing parts.
There is no nested part-patch API, new table or database migration.

Maps live in `field_values`; existing index rows hold whole and nonblank part
projections. Use `field_query` with `component => 'city'`, `'postal_code'` or
`'country'`. Country projects its code; whole search uses canonical order/codes
independent of display translation. Historical values are read without today's
validation. Hidden saved parts remain readable. Whole output uses country names,
falling back to the saved code; per-part output retains the raw code. Whole
formatted addresses use line breaks. Entry detail labels use current settings.
Confirmed field deletion clears its map/projections; trash/restore retain values.

## Merge tags and hooks

`{field:12}` formats the whole Address. `{field:12.line1}`, `.line2`, `.city`,
`.state`, `.postal_code`, `.country` address parts; Country returns the code.
Enabled parts appear in the picker; known hidden parts work in manually written
tags. Email `{all_fields}` includes the formatted address. Template content is
not scanned for unknown tags on Save. Callers retain HTML/header/URL encoding.

- `logical_forms_address_countries($countries, $field, $context)` filters a
  code-to-label map. Context includes `field_id` and surface/form where available;
  `$field` is a configuration array. Return a map and register consistently across
  frontend, REST and admin. Allowed codes narrow it without rewriting old values.
- `logical_forms_address_format($text, $value, $field, $context)` filters whole
  Address plain text before escaping. `context.surface` identifies the formatting
  destination; return text, not trusted HTML.
- Shared field validation filters receive canonical maps after provider validation
  and may return `WP_Error` with `inputs[part]` errors.
- `logical_forms_field_input_attributes` applies per actual input, retaining core
  identity/value/required/disabled/ARIA protection. Existing field/form rendering,
  merge-tag, entry/submission and builder events retain their signatures.

PHP builder-settings context now includes `field_id` and `field`. Shared editor
source is assets/js/_compound-inputs.js. Name's adapter keeps its DOM hooks and
Sortable behavior; Address mounts without Sortable. The local Address preview
is assets/js/_address-preview.js. Production bundles remain generated/minified.
