# Configured Field API

[Password](password.md) is a Free/core sensitive provider with request-only
credential transport. `is_sensitive()` and intrinsic `sensitive` metadata exclude
it from ordinary answer storage, exports, merge tags and entry editing.

[Repeater](repeater.md) uses the configured Group/child APIs with ordered row
values, row-aware rendering/validation context and explicit `supports_repeater()`
extension opt-in. It does not create another field definition for each public row.

[Text placement](text-placement.md) adds Appearance overrides for descriptions,
validation messages and applicable sub-labels, using form defaults and actual DOM
order in PHP, local builder previews and JS/AJAX feedback.

[Dynamic population](prefill.md) adds opt-in initial sources through ordinary field
settings and `supports_prefill()` / `normalize_prefill_value()`. Request/user lookup
stays in Frontend\Prefill; configured fields retain native normalization. Initial
population never runs submission validation or changes the entry API contract.

[File Upload](file-upload.md) adds owned WordPress attachment staging with a stable
string-list value. [Rich Text](rich-text.md) adds a sanitized HTML string with
readable-text validation/search. Both retain the configured Field API and shared
entry/submission version checks.

Primary field labels may be empty. `get_admin_label()` returns the optional admin
label, then configured label, then the type title and field ID. This fallback is
administrative presentation; it does not replace or persist the public label.
Entries use their caller-supplied fallback, and builder actions/condition sources
and merge-tag pickers retain readable identities. A non-blocking builder hint
recommends a descriptive label and Hide label for visually hidden naming. It does
not certify accessibility or block saving. Required still concerns the submitted
value, not the label setting. Existing sub-input/choice declarations are unchanged.

[Page Break](multi-page.md) is a display-only, full-row marker without children or
entry values. It configures the following page; deleting it preserves other fields.

[Input masks](input-masks.md) add optional formatted Text editing and matching
PHP/JS validation, with one saved pattern and no new value/storage type.

[Shared validation](validation.md) adds optional Required/invalid messages and
Text/Paragraph character limits through the configured Field lifecycle. PHP and
JS share normalized counts/messages; existing hooks, values and versions remain.

[Section groups](section-groups.md) add the Group base and full-row/child-layout
capabilities while keeping child Field objects and values independent.

[Section, Consent, Slider and Rating](section-consent-slider-rating.md) reuse the
configured lifecycle. Section is display-only; Consent captures acceptance and
the displayed wording in one structured entry value, retaining scalar acceptance
projections for search/conditions. Slider/Rating extend Number with native
range/radio presentation. `Field::render_description()` can specialize the default
escaped description while retaining its accessible ID and layout placement.

[Content and Hidden](content-hidden.md) add a display-only provider and a native
hidden string input. `is_display_only()` / derived `display_only` metadata controls
value participation independently of visibility. Display-only fields render and
accept conditional target rules, but never validate/store/index submitted values.
The Registry permits provider-specific settings without fake Description/Required
declarations. Existing input fields retain their common settings and behavior.

[Date and Time](date-time.md) extend Text with strict scalar parsing, bounds,
minute intervals, formatted output and picker hooks. Their condition metadata
includes type and display format; existing APIs/versions remain shared.
Raw `accepts_input()` is separate from normalized `accepts_value()`: Date/Time
can read named components while retaining string storage. All other providers
inherit their existing value shape as the default input shape.

[Visibility](visibility.md) is shared through common_settings(): Visible, Hidden
and Internal. get_visibility() reads the configured mode. Presentation and
submission-only Required handling use the existing Field lifecycle; Entry API
validation and historical values remain unchanged.

[Email confirmation](email.md) adds an optional browser-only repeat while keeping
one string value. Its toggle, label and placeholder live together in General.
`validate_confirmation()` is submission-only, independent of ordinary Field and
Entry API processing. Inputs share one desktop row and stack on narrow screens.

Field subclasses use concise names within `LogicalForms\Fields`: `Text`, `Email`,
`Number`, `Paragraph`, `Name`, `Address`, `Phone`, `Url` (Website / URL), `Date`, `Time`,
`Select` (Dropdown), `Radio`, `Checkboxes` and `MultiSelect`.
`Field` remains the common base, `Choice` the abstract choice-field base and
`Compound` the abstract named-input base for Name and Address.
Each class has its matching PSR-4 filename, for example `Fields/Text.php`.
Supporting classes `Registry`, `Choices`, `Values` and `Decimal` remain directly in Fields.
The standalone local `logical-forms-reference` plugin supplies
`Acme\Reference\Reference`. It owns its source, bootstrap, autoloader and tests;
Logical Forms contains no Reference implementation or loading bridge.
This unreleased naming cleanup has no old-class aliases. Stored type keys, numeric
IDs, settings and field values are unchanged. Consumers can use PHP import aliases
when needed to distinguish similarly named classes from different namespaces.

Each actual field is a configured object of its registered class. A Text field
with ID 5 and label First name is independent of another Text field with ID 6 and
label Last name. Both use `Text`; neither stores a submitted field value or owns
entry persistence. PHP 8.3 remains the minimum supported runtime.

## Registration and configuration

`Field` owns intrinsic properties (`$type`, `$title`, `$value_type`, `$value_kind`)
and configured properties (`$id`, `$label`, `$settings`). Properties are protected;
subclasses use them or `get_setting()`, and callers use getters. The configured
label lives in `$label` only. `get_settings()` derives its `label` item from that
property, so there is no second mutable copy.

`definition()` collects intrinsic properties, `get_title()` and
`get_settings_fields()`. It describes the type; it does not serialize a configured
field. Translated type titles come from `get_title()`, independently of a form's
configured label. `Registry::definitions()` caches the validated type catalog for
builder palette/settings declarations.

```php
// A named registration callback receives the shared registry.
public static function register( \LogicalForms\Fields\Registry $fields ): void {
	$fields->register( new \Acme\Reference\Reference() );
}
```

Register on `logical_forms_register_fields`, which runs during `init` after the
core types. Register for REST and frontend requests too, not only admin.
Registration checks the type declaration, defaults and provider settings validator.
The registered object is an unconfigured catalog object, never a shared live field.

```php
$fields = \LogicalForms\Loader::fields();
$field = $fields->create(
	5,
	[
		'type'     => 'email',
		'settings' => [
			'label'    => 'Work email',
			'required' => true,
		],
	]
);

if ( is_wp_error( $field ) ) {
	return $field;
}

$result = $field->process( ' person@example.test ' );
$html = $field->render( '', [ 'id_prefix' => 'contact-form-a' ] );
$stored_field = $field->to_array();
```

`create()` constructs a fresh instance of the registered class with
`__construct( $id, $field_array )`, then prepares settings once. Subclasses inherit
that constructor or preserve its signature and call the parent. Do not attach
request-specific settings or field values to the catalog object. Each factory result
owns its own configuration. Use the factory for validated processing/rendering;
direct construction merely binds values and does not perform preparation.

`to_array()` returns `type`, complete `settings` and `conditional_logic`.
The numeric ID remains the outer `definition.fields[ID]` map key. Form document
schema 4 replaces the unused empty visibility placeholder; see the
[condition contract](conditions.md) for Field source methods, Show/Hide, typed
rules and submission/API behavior. Entry `field_values` and public field-instance
CRUD signatures remain unchanged. Use [the Forms API](forms.md#field-instance-api) for
persistent add/update/delete operations rather than saving executable objects.

## Text and Dropdown

See [Image Choices](image-choices.md) for a dedicated `Choice`-derived image-card
provider with single/multiple modes and one stable selection-list contract.
Existing Radio/Checkboxes retain their original editors and value shapes.

See [Phone and Website / URL](phone-url.md) for native Text-derived contact
controls, format validation, HTTPS shorthand, string storage, digits-only Phone
search projections and provider filters. Both use the existing shared settings.

See [Number](number.md) for a Text-derived quantity field with exact decimal
settings/values and numeric queries. Its `value_type` remains `string`;
`value_kind` can be `text` or `number`. Numeric descriptors use the same four keys
and a canonical decimal string (or blank), validated at the shared boundary.

See [Address and Compound](address.md) for shared named-input methods, fixed
Address rows, country handling, validation and extension hooks.

[Text](../../src/Fields/Text.php) declares `$type = 'text'`, translates its
type title and extends the parent's settings with `$this->placeholder_setting()`.
Its normalization uses `sanitize_text_field()`. `render_input()` reads
`$this->get_setting( 'placeholder' )`, and the inherited renderer supplies the
label, control container, description, errors and associations.

[Select](../../src/Fields/Select.php) extends
[Choice](../../src/Fields/Choice.php), declares `$type = 'select'`, and
adds Placeholder and Enhanced control to the shared choices/defaults settings.
Choice owns common choice settings, default selection, membership validation,
label formatting and search projections. Select renders the select/options
using its own `get_setting( 'choices' )`. Radio, Checkboxes and Multi-select reuse
the same base and the [shared choices editor](choices.md).

[Reference](../../../logical-forms-reference/src/Reference.php) demonstrates
an external Text subclass. It declares its type property and translated title,
adds Prefix using the inherited declaration helper, and checks
`$this->get_setting( 'prefix' )` in `validate( $value, $form )`. Two configured
Reference objects can enforce different prefixes without passing field arrays to
every method. WordPress activates that external plugin independently; no core
bootstrap or saved-data conversion is involved.

## Settings and builder ownership

The shared editor groups declarations by their existing `group` metadata:
`general` (initially open), `appearance` and `advanced`. One group can be open at
a time, or all can be collapsed; local edits, Undo and field selection retain the
current group when available. A keyed validation error opens its group first.
Conditional logic remains a separate section. `logical_forms_field_settings_groups`
filters the ordered key/label map and receives the configured Field as its second
argument. Unknown extension groups receive a readable fallback label.

Extensions assign a setting's `group` key and insert that key anywhere in the
filtered ordered map. Custom groups use the same exclusive accordion behavior;
empty groups are omitted. No registration class or separate JS handler is needed.

Main and Email confirmation placeholders belong to Appearance. Date dropdown
placeholders use compact component rows there; Time sub-labels remain in General
and its component placeholders belong to Appearance. Name/Address's existing
per-input editors retain their controls together inside each input row.

Providers can override protected `get_builder_setting_rows()` to return named
collections shaped as `['label' => 'Placeholders', 'rows' => ['setting_key' => 'Hour']]`.
The normal setting declaration still owns its group, value, attributes and rules.
Rows reuse `render_builder_setting()` and the existing Settings UI; they do not
introduce a new control type or storage shape. Collection row labels are concise
native labels associated with their inputs, and errors retain their associations.

Use `'layout' => 'pair'` with two rows and a stable machine key for settings that
read together, such as lower and upper bounds. Both settings must be present in
the same section. The Builder places their labels below the inputs and stacks the
pair in a narrow sidebar. Matching tooltips appear once beside the group heading.
Date and Time use this layout for their bounds and keep the compact component
rows for placeholders and sub-labels. Repeater pairs the row button captions
separately from the row limits.

All fields inherit `css_class` and `hide_label` in Appearance, plus `admin_label`
in Advanced. Classes apply to the field wrapper. Hide label keeps the actual
label/legend and associations available to assistive technology. Admin labels
are optional internal names used by Entries headings, merge-tag pickers and the
builder's condition sources; `get_admin_label()` falls back to the visible label.
Visitor-facing labels and existing merge-tag identities do not change.

Text, Paragraph and Email add `default` and `autocomplete` in Advanced. Defaults
apply only on initial display, never as a replacement for absent submitted values.
Email's autocomplete default is `email`; other plain text controls leave it blank
for browser defaults. Email validates nonblank defaults when preparing settings.
Compound inputs retain their own specific tokens. Paragraph uses a multiline
default and adds positive integer `rows` in Appearance (default 5).

Field types declare their palette category through protected `$category` and
`get_category()`. Core Text/Paragraph/Number/choice fields use `basic`;
Email/Name/Address use `personal`. This is type metadata, independent of edition
and saved instances. `definition()` derives the category, and extensions may use
their own category. `logical_forms_builder_categories` filters the ordered
key/label map and receives the Registry; populated unknown categories get readable
fallback labels. Empty categories are omitted. No edition gates are introduced.

Field classes also declare protected integer `$priority` and expose it through
`get_priority()`. `Field` defaults to 100; subclasses inherit their parent's
priority unless they override it. Each built-in provider declares its own value.
Lower numbers appear first within the category, and equal priorities retain
registration order. The registry copies this intrinsic metadata into its catalog;
the builder sorts only the palette, leaving registration and saved form layouts
unchanged. Register providers with `register( new MyField() )`; there is no
registration priority argument. For example, declare `protected int $priority = 15;`
in a Text-derived field to place it between Text (10) and Paragraph (20).
Pro's locked palette descriptions use matching priorities, keeping positions
consistent while its actual providers are inactive. This field-level priority
is separate from the setting-control priorities described below.

The parent provides `text_setting()`, `textarea_setting()`, `checkbox_setting()`,
`select_setting()` and common label/help/required/placeholder helpers. Choice
adds `choices_setting()` and `choice_defaults_setting()`. These convenience
methods collect arrays; they do not store a second copy of configured values.
Any field can opt into browser autocomplete by adding
`$settings['autocomplete'] = $this->autocomplete_setting();` to its declarations.
The base renderer supplies the configured token in the input attributes.

An option declaration can supply an integer `priority` to order its control
within its builder `group`. Lower values appear first. The builder starts with
its usual display order and gives options without an explicit priority implicit
positions of 10, 20, 30 and so on within that group. Equal priorities keep that
starting order. A compact collection appears at the position of its first
member in the sorted group and keeps its own internal order.

In the Advanced group, Text declares Default value at 120 and Autocomplete at
130. Address declares Admin label at 50 and Visibility at 60. The declaration
priority controls display and is separate from the configured setting value.

### Add options to an existing field type

Attach a callback to `logical_forms_field_settings_declarations` before field
registration on `init`. The filter receives the declarations and the field
type key. Return the updated map and choose an add-on-specific key to avoid
collisions. Use the same declaration parameters as built-in options, including
`group` and `priority`.

To place several options in their own section, assign them the same `group` and
use `logical_forms_field_settings_groups` to supply its label and position.
The builder omits groups that have no options for the selected field.

```php
add_filter( 'logical_forms_field_settings_declarations', [ Geolocation::class, 'field_settings' ], 10, 2 );

// In Geolocation:
public static function field_settings( array $settings, string $type ): array {
	if ( 'text' !== $type ) {
		return $settings;
	}

	$settings['ext_geo_autocomplete'] = [
		'type'       => 'toggle',
		'value_type' => 'boolean',
		'label'      => __( 'Enable address autocomplete', 'my-geolocation-addon' ),
		'default'    => false,
		'group'      => 'advanced',
		'priority'   => 125,
	];

	return $settings;
}
```

The standard builder renders and saves the option with the rest of the field.
Read its value on a configured field using
`$field->get_setting( 'ext_geo_autocomplete', false )`. Field settings are
portable form configuration. Keep credentials in private site settings.

When a declaration is unavailable, its saved value stays in the field's
ordinary settings map. The configured field and builder controls use only
active declarations, so the rest of the form can render, submit and be edited.
Use `API::get_field()` to inspect the full stored field configuration.
An ordinary edit can omit an unavailable option, and the versioned writer
retains its value. Changing an unavailable option requires its declaration.
Form copies and transfers can carry unavailable options with valid setting
keys and bounded JSON values. Re-registering the declaration makes its saved
value available again and applies the active schema's validation.

### Connect fields in the same form

Declare the target field ID as an ordinary integer setting. The standalone
Geolocation example uses a custom select control and builder lifecycle events
to list eligible Geocoders from the current draft, including newly added fields.
It uses zero for an unconnected field.

Use `logical_forms_form_field_settings_errors` to validate references after
individual field settings pass validation. The filter receives the errors
array and the normalized field map keyed by field ID. Add an error under the
field that owns the setting, using `message` for the field-level message and
`settings[setting_key]` for the message beside the control. Check the target ID
against the same form's field map and confirm its type is eligible.

Whole-form duplication and JSON import preserve field IDs within the copied
form. The example keeps a deleted target visible as unavailable in the draft
and asks the editor to clear or replace it before saving. Import review also
checks the reference.

### Validation and rendering

The shared [settings contract](settings.md) owns native value shapes, custom rules,
JSON-safe extension metadata, attributes and custom controls. The field applies
declared defaults, runs `normalize_settings()`, validates the result against the
shared schema, and then runs `validate_settings()`. A field type must have a
nonblank title and declare the `label` setting. The configured visitor-facing
label may be empty. Saved visitor help uses `settings.help`. Declaration help
for administrators uses `description`.

`Field::render_builder_settings( $ui, $errors )` binds this object's ID/settings to
existing UI helpers. `submitted_settings( $input )` converts native editor
transport (including checkbox strings) using the same declarations.
`supports_builder_settings()` reports whether all required controls are available.
The builder still owns selection, state, Undo, REST requests and persistence.
`Admin/SettingControls` owns native/custom UI adapters and their attribute policy;
the copied `Admin/Dashboard/` framework remains independent and unchanged.

`render_builder_input( $value, $attributes, $context )` defaults to
`render_input()`. Override it on the field class when a builder needs distinct
inert presentation. Builder preview inputs remain disabled, with the existing
preview bindings. The same class owns both presentations.

## Value, display and storage flow

`process( $raw, $form = [], $context = [] )` returns the existing `field`, `value`
and `query_values` array or WP_Error. It performs normalization, declared shape,
required checks, provider validation, shared hooks and query-descriptor validation.
The caller supplies unslashed input. Hooks keep their existing array arguments:
`logical_forms_field_validation`, the form-specific variant and the
form/field-specific variant. The context supplied by entry orchestration still
contains `field_id` and `operation`; direct calls do not invent context.

`empty_value()` supplies `''` or `[]` for an absent control. `default_value()` is
only initial presentation. Neither changes submitted values implicitly. Entry
services coordinate versions, transactions and JSON/index writes after processing.
`Registry::accepts_value()` supports their native-shape preflight. Fields produce
values/projections; they do not write database rows or dispatch submission Actions.
Providers may declare `object` in addition to `string` and `string_list`. See
[structured values and Name](name.md) for named inputs, required validation,
input errors, storage/projections, merge tags and extension hooks.

`format_value( $value, $context = 'text' )` formats stored values using current
settings without treating old values as new submissions. `Registry::format()`
creates a configured object without settings/value revalidation for read/display
paths; unavailable types retain the existing raw escaped fallback. Consumers keep
their existing exception/error behavior. CSV quoting remains the exporter's job.

`get_export_columns()` supplies stable relative CSV keys/labels;
`get_export_value($value, $column = '')` formats plain saved content through the
existing CSV context. Compound, Consent and Repeater specialize those methods.
See [Entry CSV](entry-export.md) for component columns, value conventions and hooks.

Field errors use `div.logical-forms-field-error` in PHP and shared JS validation,
including Compound input feedback. Error IDs, input associations and alert roles
retain their existing contracts; the change does not alter validation timing.

`render( $value = '', $context = [] )` returns escaped markup or WP_Error. Context
supports `id_prefix`, `surface` (frontend/builder_preview), `form`, `error`,
`initial`, `preview` and optional `wrapper_attributes` (an HTML attribute array).
Renderer translates saved layout spans/row boundaries into wrapper CSS classes;
Field does not interpret grid geometry or change its saved settings. It retains
`logical_forms[fields][ID]`, the shared control wrapper, accessible associations,
width/row-start classes and `logical_forms_field_attributes`. Multiple choices
append `[]`. No inline grid styles or spacer elements are introduced.
The frontend/saved Preview wrapper and completed field markup may be customized
through the [rendering filters](frontend.md#rendering-extension-filters); they do
not run on builder editing markup. Standalone fields can receive other layout
classes through `wrapper_attributes` without a saved grid.
See [frontend markup](frontend.md#public-field-markup) and
[builder JS hooks](builder-javascript.md).

A configured [Form](forms.md#configured-form-objects) exposes these objects through
`get_field( $id )` / `get_fields()`. Its public renderer passes the predictable
`logical-forms-FORM_ID` prefix, so field IDs/labels/ARIA references derive from
saved form ID + field ID. Repeated copies render with the same saved identifiers;
their documented limitations are in the frontend guide. The Field API still accepts
an explicit render context for standalone or builder presentation.

## Class map

| Class | Responsibility after refactor |
| --- | --- |
| Field | Configured identity/settings, declaration helpers, common processing/rendering and builder settings methods |
| Registry | Type registration/catalog, fresh configured objects and display/native-shape adapters |
| Text / Email / Paragraph | Text-derived value and input behavior |
| Number / Decimal | Configured quantities and shared exact decimal parsing/comparison/step arithmetic |
| Name | Ordered named inputs, per-input settings/validation and native map formatting/projections |
| Choice / Select / Radio / Checkboxes / MultiSelect | Shared choice behavior and concrete inputs |
| Choices / Values | Pure choice lookup and native-value/list helpers |
| Settings/Schema | Shared Field/Action declarations, native validation and registered rules |
| Admin/SettingControls | Existing native widgets, custom adapter registration and attributes |
| Admin/Forms/Builder/ChoicePresets | Builder-only insertion presets |

Processor, FieldOptions, Formatting, FieldOptionsRenderer and Settings/Controls
were consolidated into these owners and removed. No runtime compatibility aliases
or data migration accompany this unreleased development refactor. The shared
Settings extensibility milestone remains in place. Structured values and Name
are implemented without a separate compound-field framework.

See [tests](../../tests/README.md) and the
[refactor acceptance report](</Users/Fitoussi/Documents/ChatGPT/WPGEO Development/logical-forms-planning/field-refactor-2026-10-29/REPORT.md>).

Field types may declare `$icon` CSS classes and expose them through `get_icon()`
and derived metadata. See [shared icons](icons.md) for built-in classes, Dashicons
and custom library examples. Icons remain outside saved field configuration.

## Per-form instance limits

Field types inherit `protected int $max_instances = 0`. Zero permits unlimited
configured fields of that type in one form; a positive integer sets the maximum
across all pages and Section descendants. CAPTCHA sets it to one. Extensions may
declare larger limits through the same property, for example:

```php
class Example extends \LogicalForms\Fields\Text {

	protected string $type = 'example';

	/**
	 * Maximum configured instances in one form.
	 *
	 * @var int
	 */
	protected int $max_instances = 2;
}
```

`get_max_instances()` exposes the intrinsic capability and `definition()` derives
its `max_instances` metadata. Registry rejects negative values and shares the
metadata with the builder. The capability is not an admin option, form setting
or persisted instance attribute. It counts configured fields, not selected choice
values, entries or any future repeated frontend rows.

`Registry::validate_instance_limits($fields)` checks prepared native field maps
and returns true or `logical_forms_field_limit` with status 400, the type and
maximum. Definition preparation, Field API additions, builder allocation and
CAPTCHA submission verification reuse it. Existing version, permission, field
creation hooks, local Undo and Save paths remain authoritative. The builder checks
both single additions and the complete proposed batch before copying a Section,
so a rejected operation allocates no partial copy.

The builder presents limit failures beside its palette/options and highlights the
existing field. CAPTCHA placement constraints are a separate product rule; see
[CAPTCHA](captcha.md) for automatic final-page placement.
