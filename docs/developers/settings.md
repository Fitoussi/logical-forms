# Settings extensibility

## Load a standalone add-on

Generate a copy of the shared bootstrap for the add-on's PHP namespace and
translation domain from a Logical Forms source checkout:

```sh
php tools/build-addon-bootstrap.php /path/to/addon AddonNamespace logical-forms-example
```

Track the generated `bootstrap.php` beside the add-on's main plugin file and
include it in the ZIP. The main file includes `bootstrap.php` and calls
`Bootstrap::start( __FILE__, MyAddon::class )`. The helper loads Composer,
waits for Logical Forms, then calls
`AddOn::register( MyAddon::class )` before `init`. Its return value tells the
plugin file whether Composer loaded so it can register activation callbacks.

Front-end Editing, Help Scout and Pro regenerate their copies with
`composer build:bootstrap` from a checkout next to Logical Forms. Installed
add-ons use the generated copy. The bootstrap defaults to Add-On API version
2. Pass a higher minimum as the third argument when the add-on depends on a
newer API contract.

## Register an add-on

Create one `LogicalForms\AddOn` subclass per standalone add-on. Give it a stable
`slug()` for its settings and a `title()` for its notices. Register the class
name so core creates the instance, checks requirements and schedules settings
and assets. Use these overrides as needed:

- `minimum_core_version()` sets the minimum version when there is a published
  version boundary. Use `required_core_classes()` and
  `required_core_methods()` to declare the core APIs the add-on needs. Pass
  `[ ClassName::class, 'method_name' ]` for each required public method.
  Both static and instance methods are supported.
- `register_hooks()` runs during core's setup on WordPress `init`, after
  successful declaration registration and before the field, action, event and
  merge tag hooks. Run any work needed for the current `init` directly here.
- `setting_controls()` declares custom input renderers and submitted-value
  adapters. Core registers them before it reads the form settings schema.

- `site_settings()` returns a [site tab declaration](plugin-settings.md#site-settings-tabs-for-extensions).
- `form_settings()` returns [per-form declarations](form-settings.md#register-per-form-settings)
  keyed by tab slug. It can define a tab or add settings to General. Use a
  `choices_callback` on a control when its options depend on the current form.
- `scripts()` and `styles()` return asset declarations keyed by WordPress handle.
- `validate_form_settings()` can validate the complete native settings for
  a form and return `true` or a `WP_Error`. The default accepts values after
  schema validation.

Settings use the existing registries for permissions, validation and storage.
The per-form registration uses the default `manage_options` capability. Use
the direct registry for a custom per-form capability. Fields use their
[field registration API](fields.md).

Load the subclass once Logical Forms is available. The example below declares
site settings and a builder script.

```php
final class AcmeGeoAddOn extends \LogicalForms\AddOn {

	protected function slug(): string {
		return 'acme_geo';
	}

	protected function site_settings(): array {
		return [
			'title'  => __( 'Geolocation', 'acme-geo' ),
			'fields' => [
				'location_label' => [
					'label'      => __( 'Location label', 'acme-geo' ),
					'type'       => 'text',
					'value_type' => 'string',
					'default'    => '',
				],
			],
		];
	}

	protected function scripts(): array {
		return [
			'acme-builder' => [
				'src'     => plugins_url( 'builder.js', __FILE__ ),
				'deps'    => [ 'logical-forms-form-builder' ],
				'version' => '1.0.0',
				'enqueue' => [ $this, 'uses_builder' ],
			],
		];
	}

	public function uses_builder( array $context ): bool {
		return 'builder' === ( $context['screen'] ?? '' );
	}
}
```

The plugin bootstrap registers that class with one call:

```php
Bootstrap::start( __FILE__, AcmeGeoAddOn::class );
```

`AddOn::register( MyAddon::class )` validates requirements and queues one
instance before `init`. Core attaches custom controls in its control phase
and registers settings before starting the add-on's feature hooks. Failed
declarations report an error to plugin administrators and skip those hooks.
Starting with `AddOn::API_VERSION` 3, feature hooks attach before core builds
its field and action schemas. Use `logical_forms_register_fields` and
`logical_forms_register_actions` to register providers.
Use `logical_forms_register_form_settings` for screens that need a registered
provider, such as an integration's [action editor](actions.md).
Existing integrations can pass their own instance to `AddOn::register()`
to apply settings and assets immediately. Both calls return `true` or a
`WP_Error`. An asset-only add-on can omit both settings methods.

An optional `after_render` callback on a site settings declaration receives
the prepared view after the native Save settings form closes. Use it for a
separate command such as testing saved credentials. The command owns its
permission and nonce checks.

## Add-on assets

Each asset takes a `src` URL and an `enqueue` callback that receives the
current context and returns whether to enqueue that handle. Optional
`deps` and `version` use the WordPress defaults. Scripts default to
`in_footer => true` and styles to `media => 'all'`.

- On a public form or saved Preview, the callback receives `form` (the
  public form configuration), `form_id`, `surface` (`frontend` or
  `preview`) and a boolean `preview`.
- An owner editor render also provides `owner_entry_edit` and `has_steps`.
- In admin, it receives `surface => 'admin'`, `screen` (`forms`,
  `builder`, `form_settings`, `entries`, `new`, `settings` or
  `tools`), `form_id` (zero for a site-wide screen), `section` (the
  per-form settings section or an empty string), `action_editor` (true
  when a form action editor is open), `entry_surface` (the authorized
  Entries surface, or an empty string on other screens), and
  `tabs` (the resolved dashboard tab path).

### Direct asset hooks

Snippets can use the same hooks and call `wp_enqueue_script()` or
`wp_enqueue_style()` directly.

- `logical_forms_enqueue_form_assets( $form, $context, $fields )` runs after core
  queues the rendered form's assets, once per form ID and surface per request.
  Its context contains `surface` and `preview`. The third argument contains
  the configured field providers keyed by field ID. The saved Preview renders
  before the document head. Public embeds can render after the head, in
  which case WordPress prints late assets with the footer.
- `logical_forms_admin_enqueue_assets( $context )` runs after the authorized
  screen's load callback and the shared dashboard assets, before WordPress
  prints the admin head. Controls that queue scripts while rendering can still
  add those scripts later. The hook passes the admin context above.

Use WordPress dependencies to order files. For builder initialization and
markup updates, use the [builder events](builder-javascript.md).

## Tooltips and boolean switches

`description` stays visible below a setting control. Optional `tooltip` is plain
text behind the help icon beside its label; it defaults to an empty string.
Built-in field options use `tooltip` for their explanatory text to keep the builder
compact. These are explicit declarations, not a renderer conversion: extensions
may still use `description` for visible instructions, or supply both without
repeating the text. Other settings surfaces retain their existing declarations.
They describe the admin setting, independently of the visitor-facing field's own
description. Neither declaration property is a new saved field value.

```php
'search_enabled' => $this->toggle_setting( [
	'label'       => __( 'Enable search', 'acme' ),
	'tooltip'     => __( 'Visitors can search the available options.', 'acme' ),
	'description' => __( 'Save the form to apply changes.', 'acme' ),
	'default'     => false,
] ),
```

Fields have the protected `toggle_setting()` convenience. Field/Action declarations
can also use `type => 'toggle', value_type => 'boolean'` directly. Normal checkboxes
remain the default. Switches represent on/off features; Required and default
choice selections remain checkboxes. Showing dependent settings does not dictate
the control style. These settings still require Save; there is no autosave.

The switch is a native `input[type=checkbox]` with `role=switch`, a stable label,
and normal checked/unchecked transport. PHP/REST values remain strict booleans;
native POST adapters accept the existing 0/1 strings and missing=false behavior.
Browser read/write, validation, version checks, permissions, Undo and hooks use
their existing paths. No database conversion is required.

The shared `Admin\Dashboard\UI\Controls` also offers `$ui->toggle( $args )` directly.
It accepts the same `checked`, `unchecked_value`, `attributes`, description and
error arguments as `checkbox()`. All standard controls support `tooltip`. Custom
renderers receive it in `$args` and can call `$context['ui']->label( $args )` to
reuse the label/help markup before rendering their own input. Retain the supplied
ID/name/bindings, escaping and native semantics as with other custom controls.

PHP renders a native details/summary help disclosure: click/tap and Enter/Space
work without JavaScript. Shared Settings JS adds hover/focus reveal, persistent
hover across the text, click-to-pin, Escape and outside-click dismissal. Delegated
handlers cover newly inserted field panels and respect nested owner boundaries.
Only one help panel is open per owner; help interaction does not edit the draft.
These are disclosures rather than hover-only title attributes; no tooltip library
or additional runtime dependency is needed. Validation errors remain inline.

Field-option controls use an 18px bottom margin. This presentation change does not
alter visitor-facing field descriptions, validation feedback or saved settings.

Native `type => 'number'` reuses the shared input renderer and supports scalar
string/integer/number declarations. Use HTML min/max/step attributes for editor
affordances; provider validation remains authoritative. Time's interval uses this
control with min 1, max 1440 and step 1 while retaining a string setting.
See [Date and Time](date-time.md).

Declaration metadata `sanitize=false` opts one native string setting out of
`Schema::values()`'s optional plain-text sanitation. Native shape, size, rules
and provider validation still run. Phone/Website defaults use this to preserve
phone syntax and percent-encoded URL data. It is declaration metadata, not a
saved value or HTML attribute. Omitted/other values retain existing sanitation;
ordinary Text/Email behavior is unchanged.

This is the shared **settings** contract. Submitted entry values are a separate
contract, including [Name and native structured values](name.md). Repeaters and
geolocation processing remain later work.

`Settings\Schema` validates declarations and native setting values for Fields and
Actions. Fields use inherited declaration helpers and configured-object lifecycle
methods; see [the Field API](fields.md). `Admin\SettingControls` owns both native
widgets and named custom render/input adapters, binding them to existing UI helpers.
The reusable dashboard lives in `src/Admin/Dashboard/`, with SettingsUI controls
and templates under `UI/`. The product's `src/Settings/Schema.php` stays separate
because it validates settings for fields and actions outside the admin renderer.

Field group ordering and compact Date/Time component rows belong to the Field
builder adapter, not this shared control framework. The adapter still calls
`SettingControls::render()` for each row, retaining native names, attributes,
validation feedback and custom control adapters. See
[Settings and builder ownership](fields.md#settings-and-builder-ownership) for
the ordered group filter and the protected compact-row presentation hook.

Actions now use configured objects too. `Action::get_settings_fields( $form )`
composes provider declarations with the existing filter and shared schema checks;
`prepare_settings( $form )` canonicalizes settings on save, while `validate( $form )`
checks saved settings without normalization. Registry owns type lookup/construction,
not settings processing. See [the Action API](actions.md#configured-objects-and-type-handlers).

## Declarations

Each setting has a stable key, `type`, `value_type` and nonempty `label`. Common
optional properties are `description`, `attributes`, `group`, `rules`, `default`,
`options` and `max_bytes`. Description, attributes, group and rules default to an
empty description, empty attribute map, general group and empty rules map.
Field settings require defaults. Action declarations may omit a default for
mode-dependent values; their provider still decides which values are required.

Additional JSON-safe properties, including nested extension metadata, are retained.
They do not automatically become saved values, HTML attributes, executable code
or validation rules. Former `control`/`help` declaration properties have no alias
behavior; they are inert extra metadata. Saved visitor `settings.help` is unchanged.

```php
'location' => $this->text_setting( [
	'type'       => 'acme_location',
	'value_type' => 'object',
	'label'      => __( 'Default location', 'acme' ),
	'default'    => [ 'country' => 'US' ],
	'provider'   => [ 'name' => 'acme' ],
] ),
```

| value_type | Native PHP value |
| --- | --- |
| string | UTF-8 string |
| boolean | true/false |
| integer | Integer without string coercion |
| number | Integer or finite float |
| array | Ordered list of JSON-safe values |
| object | Associative PHP array; empty `[]` is accepted as an empty map |
| string_list | Ordered UTF-8 strings; duplicates preserved |
| choices | Existing label/value choice-row contract |

PHP objects/resources/closures, invalid UTF-8 and nonfinite numbers are rejected.
Limits are 16 levels of nesting, 1,000 items per container, 100 declarations and
1 MiB of encoded declaration data. Native values default to a 1 MiB limit;
`max_bytes` can reduce it. Actions retain their 4,000-byte default unless explicitly
configured, up to the existing 65,536-byte Action limit. Existing form limits
still apply. These are generic resource bounds, not provider business rules.

`options` specifies permitted scalar keys. Put unrelated extension metadata in
another property. `attributes` retains the existing filtered presentation policy:
adapters own IDs/names/values/bindings, and browser hints never replace server rules.

## Reusable controls

Field Options, Form Settings and site-wide Settings use the same declarations
for these controls. Use `type` to select the editor and `value_type` to declare
the native PHP and JSON value.

| Control types | Value contract |
| --- | --- |
| `text`, `number` | String, integer or number according to the declaration. |
| `textarea`, `editor`, `search` | String. The editor uses the WordPress Visual/Code editor. |
| `email`, `url`, `date` | String. Nonempty values must be a valid email, an HTTP(S) URL or a calendar date in `YYYY-MM-DD`. |
| `checkbox`, `toggle` | Boolean. |
| `select`, `radio` | One declared option as a string or integer. |
| `multiselect`, `checkboxes` | List of selected option values as strings. Clearing all selections saves `[]`. |

Use an `options` map keyed by value for the four choice controls. PHP checks
membership for every selection. Native settings forms and the builder handle
empty lists through their respective submission paths. Registered custom
controls can also be used on any of these screens. A custom renderer can
inspect the `surface` context, which is `builder`, `form-settings` or
`site-settings` for these three editors.

The builder keeps its dedicated `choices` and `choice_defaults` controls.
Site tabs have a dedicated `password` control for credentials. A saved
credential shows a masked placeholder and saved message while the input value
stays empty. The page receives only the saved status for password fields.
Saving a blank input keeps the credential. Enter a replacement or use the
explicit removal checkbox to change it.

## Provider lifecycle

Fields: declared defaults → `Field::normalize_settings( $settings )` → shared
native validation → `Field::validate_settings( $settings )`.
The normalizer returns an array; the validator returns exactly true or WP_Error.
Registration also validates field defaults and their provider acceptance. Error
data `fields => [ setting_key => message ]` identifies builder error locations.

Configured primary field labels are optional. The common label declaration keeps
its string/length rules without requiring a nonempty value. A PHP-rendered builder
hint offers accessibility guidance for visible input fields; JS updates its
visibility locally, and it never prevents Save. Content, Section, Page Break and
native Hidden fields do not receive this hint. Provider palette titles and choice
labels remain separate from the optional configured field label.

Actions retain `normalize_settings( $settings, $form )` and
`validate_settings( $settings, $form )`, with shared native validation and declared
defaults between them. Providers own required keys, cross-setting relationships
and content policy. The Email provider still enforces its own recipient/header/body
contract; adding a UI declaration does not change that provider's business rules.

Ordinary core field text/textarea settings retain WordPress text normalization.
Custom control values remain native for provider normalization/validation. Action
content keeps provider-owned HTML handling. Both paths reject undeclared settings
after normalization. Extra declaration metadata does not permit arbitrary POST keys.
Exceptions, invalid returns, missing providers and stale versions fail without
overwriting saved data. Executable callbacks never enter persisted JSON.

## Custom controls

Register before field, action or settings declarations with named WordPress callbacks:

```php
add_action( 'logical_forms_register_setting_controls', [ AcmeSettings::class, 'register' ] );

// Inside AcmeSettings::register(), using LogicalForms\Admin\SettingControls:
Controls::register(
	'acme_location',
	[ self::class, 'render_location' ],
	[ self::class, 'submitted_location' ]
);
```

Registration returns true or WP_Error. Duplicate names and core-control replacement
are rejected. Each registration supplies:

- `render_location( array $args, array $declaration, array $context ): string`:
  escaped HTML. Arguments include owned ID/name/attributes, native value,
  label/description/error. Context includes scoped `ui` helpers and `surface`
  (builder, form-settings, site-settings, confirmations or notifications).
  Preserve owned binding attributes.
- `submitted_location( $raw, array $declaration )`: convert unslashed HTTP input
  to a native value, or return WP_Error. A custom JSON textarea can decode its input
  here. PHP APIs and builder REST JSON already supply native values and do not use
  this string converter. Domain validation follows transport conversion.

Custom renderers are trusted PHP and must escape their output and associate
descriptions/errors accessibly. Core does not execute HTML/JS from metadata.
Visual/Code uses the shared editor, and the choices/defaults compound editor
remains builder-owned. A missing custom editor permits headless field API
validation while blocking native editor saves.

## Browser controls

Enqueue extension JS with dependency `logical-forms-setting-controls`, then:

```javascript
window.logicalFormsSettingControls.register('acme_location', {
 read(control) { return JSON.parse(control.value); },
 mount(control) { /* Initialize newly inserted markup. */ }
});
```

The PHP adapter receives `data-setting-control` and `data-value-type`. Keep one
`data-setting-key` bound input/root in the builder. Update the named native control
and emit bubbling input/change events. `read()` returns the native value for REST.
`mount()` runs once per node, including new panels after selection/redraw/Undo.
It may return a cleanup function (for example, to destroy Sortable). The shared
adapter calls that function on builder `options.unmount`; other return values
retain the existing behavior. `unmount(root)` also supports explicit cleanup.
An optional `write(control, value)` updates compound child controls from the native
draft when a panel is recreated; core already writes ordinary input values.
`logicalforms:settings:ready` exposes `detail.root`; existing builder
`options.unmount` can clean up external widgets.

Builder settings changes edit the local draft. Standard preview properties update
locally, without an automatic render request. Custom controls may update custom
markup through `field.rendered`; extensions can call `refreshField(id)` explicitly
when a particular setting needs PHP/server data. All settings still pass full PHP
validation on Save. See [builder previews](builder-javascript.md#local-previews-and-explicit-server-refresh).

Core fallback reads booleans, integers/numbers and JSON-shaped values according
to `data-value-type`. Invalid numeric/JSON text stays text for server rejection.
A throwing custom read falls back to the raw value, rather than silently keeping
the last valid value. Native Action forms still use the named input's POST value
and its PHP converter. A JS read adapter does not replace native HTTP transport.

## Compound input settings

Name and Address render predefined input sections in PHP through Compound and
the existing SettingControls/Settings UI adapters. JS only hydrates the current
unsaved values, handles enablement/disclosures and moves existing Name rows.
Filtered controls are retained during local edits and reordering. Field switching
or Undo remounts the cached PHP markup and fills it from the current draft; there
is no automatic REST request.

Two focused PHP presentation filters are available:

- `logical_forms_compound_input_settings( $settings, $field, $input, $context )`
  filters the per-input setting declarations before shared UI rendering. Modify
  existing labels, descriptions, control presentation or attributes. This is not
  a storage-schema extension; input settings retain their current validated keys.
- `logical_forms_compound_input_setting_html( $html, $field, $input, $key,
  $option, $context )` filters one rendered setting's complete markup. Trusted
  callbacks must escape any added output and retain the control identity and
  `data-name-input-setting`/`data-address-input-setting` binding.

`$field` is the configured Name/Address object; `$input` is its configured input
array with stable `key`; `$key` identifies Label/Placeholder/Required/Default/
Description. Context includes the current surface and shared UI object. Input
values are hydrated from the unsaved draft, so filters should modify presentation
rather than substitute saved values. Country's option catalog uses the existing
`logical_forms_address_countries` filter.

For example, a named filter callback can add a description and native attribute:

```php
function acme_name_input_settings( $settings, $field, $input ) {
	if ( 'name' === $field->get_type() && 'first' === $input['key'] ) {
		$settings['placeholder']['description'] = __( 'A hint shown inside the input.', 'acme' );
		$settings['placeholder']['attributes']['class'] = 'acme-name-placeholder';
	}

	return $settings;
}
add_filter( 'logical_forms_compound_input_settings', 'acme_name_input_settings', 10, 3 );
```

## Custom rules

Core rules remain required and max_length. Register reusable rules during
`logical_forms_register_setting_controls` with
`Schema::register_rule( $name, $declaration_validator, $value_validator )`:

- Declaration callback receives `$arguments, $declaration`.
- Value callback receives `$value, $arguments, $declaration`.
- Both return exactly true or WP_Error, without writes or external I/O.

`rules => [ 'acme_country' => 'US' ]` invokes that rule. Unknown rules, duplicate
or core-rule replacements, invalid returns and exceptions fail explicitly.
Provider-specific conditions can simply use the provider's normal validator;
there is no need to register every business check as a reusable rule. Defaults are
also validated, so rules may run when declarations are read.

Existing field/action registration and validation hooks retain their context and
guards. Capabilities, nonces, held versions and transactional saves are unchanged.
