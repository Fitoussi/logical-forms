# First Field API pass

October 26, 2026. This is the current development contract, implemented in gmw-dev.
The [Field API preview](http://gmwdev.local/wp-admin/admin.php?page=logical-forms-fields)
exercises Text, Email and two instances of an external-style Reference field.
The [working builder and Forms API](forms.md) now reuse this contract for saved
form definitions and selected-field options. Entries storage, conditional rules
and submission actions remain later steps. This contract is not yet a released API.

For reading, adding, updating or deleting an instance within a saved form, use the
[public field-instance methods](forms.md#field-instance-api). Field classes and
the registry below define provider types; they do not own instance persistence.

## Responsibilities

- [Field](../../src/Fields/Field.php): provider behavior and escaped frontend input.
- [FieldOptions](../../src/Fields/FieldOptions.php): JSON-safe option declarations,
  native defaults and server-side setting rules. No admin UI dependency.
- [Registry](../../src/Fields/Registry.php): one provider per type, validated catalog
  and registration errors. Duplicate types fail rather than replace an extension.
- [Processor](../../src/Fields/Processor.php): prepare settings; normalize, require,
  validate and map one value; render the label/input/help/error relationships.
- [FieldOptionsRenderer](../../src/Admin/Builder/FieldOptionsRenderer.php): the
  builder-owned adapter to generic Settings/UI controls. It owns option names,
  field bindings, checkbox HTTP conversion and option error locations.
- [FieldDemo](../../src/Admin/Builder/FieldDemo.php) and
  [FieldDemoStore](../../src/Admin/Builder/FieldDemoStore.php): temporary development
  page and its single non-autoloaded `lforms_field_api_demo` option. They are not
  the production Forms API or form repository.

The shared Settings module has no knowledge of fields. Its PHP copy was formatted
for the owner's block-spacing and multiline-array preferences; its behavior and
public interface remain revision 0.2.0. Fields never call its UI helpers directly.

## Email and external field

[TextField](../../src/Fields/TextField.php) declares Label, Help text, Required and
Placeholder together. [EmailField](../../src/Fields/EmailField.php) extends it,
changes the identity/default label/native input type, trims answers and validates
using WordPress `is_email()`. Text and Email remain extendable classes.

[ReferenceField](../../examples/reference-field/ReferenceField.php) adds a Prefix
text option using `FieldOptions::text()` and checks the instance's prefix in
`validate()`. Its label, help, default and required/max-length rules are declared
beside the field behavior. It has no custom editor JavaScript, Settings/UI import
or persistence code. Case reference and Invoice reference use that same provider
with different settings.

[The bootstrap example](../../examples/reference-field/bootstrap.php) registers on
`logical_forms_register_fields`. Core registers Text, Email and Paragraph first, then fires
that action once during `init` at priority 10. Hook extensions before that action:

```php
use LogicalForms\Fields\Registry;

add_action(
	'logical_forms_register_fields',
	static function ( Registry $fields ): void {
		require_once __DIR__ . '/ReferenceField.php';
		$result = $fields->register( new \Acme\Reference\ReferenceField() );

		if ( is_wp_error( $result ) ) {
			// Handle this extension's registration diagnostic.
		}
	}
);
```

For this local development build Core conditionally loads the example bootstrap
from `examples/`, outside `src/Fields/`. It is an external-style source example,
not a separately installed extension. The examples directory is excluded from a
future distribution. A real extension owns its bootstrap, autoloading and text
domain; the bundled example uses logical-forms for local translated demo strings.

## Paragraph and frontend rendering

[ParagraphField](../../src/Fields/ParagraphField.php) extends TextField with
multiline normalization and escaped textarea markup. It inherits the same option
schema and string lifecycle. The [frontend guide](frontend.md) describes the shared
renderer, native builder-preview templates, shortcode and private saved Preview.

## Settings to builder connection

1. `definition()` returns type identity, the string/text value contract and a
   settings map. The registry checks the entire declaration and its defaults.
2. The builder adapter receives that declaration and a stable field-instance key.
   It draws ordinary text, textarea, checkbox or select options using Settings/UI.
3. Names such as `settings[contact_email][label]` identify the instance and option.
   IDs stay scoped to the UI owner. Data attributes provide generic JS binding.
4. The demo's generic script collects values into the selected instance's draft,
   with native booleans for checkboxes. Label, help, required and placeholder update
   its preview. Prefix appears in draft state without a custom JavaScript switch.
5. Save converts the declared checkbox transport strings `0`/`1` once, calls
   `Processor::prepare()` and persists resolved settings only after server validation.
   All other shapes, unknown options and invalid setting values are rejected.
6. Value testing processes the saved field. Requiredness and Prefix validation run
   on the server regardless of the browser. Unsaved options disable testing in JS;
   without JS, save before testing. Test answers are request-only and never entries.

The separate save/test forms have capability checks, instance/action-bound nonces
and held versions. Saves compare-and-swap the demo option. A stale editor retains
its draft and stale version; it cannot overwrite a winning save. Saving one instance
preserves the other instances.

## Use the lifecycle without the editor

Receive the initialized registry through the registration action, or explicitly
construct one and register the required providers. No hidden global lookup is
needed for this pass. For example, inside a callback receiving `$fields`:

```php
$processor = new \LogicalForms\Fields\Processor( $fields );
$field     = $processor->prepare(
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

$result = $processor->process( $field, ' person@example.test ' );

if ( is_wp_error( $result ) ) {
	return $result;
}

// $result['value'] is person@example.test.
// $result['query_values'] contains pure text descriptors, with no database writes.
```

`prepare()` returns the type, complete settings and empty `visible_when` list.
Nonempty conditional rules are deliberately rejected until the full form lifecycle
exists. The first value contract supports strings with text query descriptors;
number/date/list/composite values will need explicit contracts in a later pass.
Defaults are resolved into each saved instance so future default changes do not
silently reinterpret its saved settings. Keys use lowercase letters, digits and
underscores, starting with a letter, with a maximum of 64 characters.

`process()` returns `field`, normalized `value` and `query_values`, or `WP_Error`.
It checks declared shapes, requiredness, provider validation and descriptor shape
and uniqueness. The caller supplies unslashed input and the missing empty string.
Text uses WordPress single-line sanitization and preserves `0` as nonempty. Email
retains malformed syntax through normalization so validation can reject it.

`render( $id, $field, $value, $context )` returns escaped markup or `WP_Error`.
Context supports `id_prefix`, `surface` (frontend or builder_preview), `form` and
`error`. Builder preview inputs are disabled. Provider markup stays independent
of admin CSS; the development panel styles it only inside its own admin surface.
`logical_forms_field_attributes` receives attributes, prepared field, form and
context. Core restores names, IDs, requiredness and accessibility relationships;
the native renderer allows bounded standard/data/ARIA attributes.

`format_value()` supports plain text/email/CSV values and escaped HTML. The future
CSV exporter still owns cell quoting/formula safety. `get_query_values()` returns
component, ordinal, kind and value descriptors. These are ordinary PHP arrays;
this pass neither creates index tables nor writes entries/index rows.

Unavailable providers preserve stored configuration and block editing. Unavailable
custom option editors preserve values and block saving that instance while server
processing remains usable. Only the four ordinary option editors are implemented;
a public custom editor registration mechanism remains later work.

## Checks and limits

See [test instructions](../../tests/README.md) and the
[dated acceptance report](</Users/Fitoussi/Documents/ChatGPT/WPGEO Development/logical-forms-planning/field-api-first-pass-2026-10-26/REPORT.md>).
The runtime tested is WordPress 7.2-alpha / PHP 8.5 on gmwdev.local; the declared
WP 6.5/PHP 8.3 runtime matrix, multisite and a production package are not accepted
by this pass. Entry, notification and directory behavior remain later work.
The implemented builder extension surface is documented in the JS guide below.


## Numeric saved field instances and REST rendering

Saved forms now identify instances with numeric IDs. The generic Processor still
accepts named demonstration keys when used independently; this does not add an
alias to saved forms. Field type names, setting names and component names remain
machine strings. See [Forms storage/API](forms.md#numeric-identities-and-reservations).

The same PHP provider renders initial saved instances and REST requests using
current unsaved settings. Use `context['surface'] === 'builder_preview'` for inert
builder presentation and `context['form']` for the supplied draft context. Register
providers for REST as well as administration; `is_admin()` is not REST detection.
Use [builder JS hooks](builder-javascript.md) for widget initialization/cleanup.
No field-specific JavaScript renderer is required for ordinary PHP-rendered markup.
