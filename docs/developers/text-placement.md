# Field text placement

Form Settings → General → Layout provides defaults for field descriptions,
validation messages and applicable sub-labels. Values are `above` or `below`, with
`above` as the shared default. These are recommendations, not an accessibility
certification or a restriction on selecting Below. Main labels remain above.

Field → Appearance exposes `description_position`, `validation_position` and,
where supported, `sub_label_position`. Each accepts `inherit`, `above` or `below`.
The first two default to `inherit`. Name and Address sub-labels also inherit.
Time intentionally defaults its optional captions to `below`; selecting Inherit
on that field uses the form default. Date dropdowns retain first-option prompts
without adding visible captions or an irrelevant sub-label placement control.
Time's picker hides the inapplicable setting while retaining its stored choice.
Hidden and display-only providers do not expose these placement controls.

## Versioned settings APIs

The keys use the existing flat form/field settings structures:

```php
$result = \LogicalForms\API::update_form_settings(
	47,
	[
		'settings' => [
			'description_position' => 'above',
			'validation_position'  => 'above',
			'sub_label_position'   => 'above',
		],
	],
	$expected_version
);
```

`API::update_field()` accepts the same keys in its existing settings patch, with
`inherit` additionally available. Unsupported values and stale versions fail
without writes. No stored field value, entry, table or definition version changes
for placement. Missing optional settings resolve through normal shared defaults;
reading a form performs no migration or rewrite.

## Rendering and extensions

`Field::get_text_position( $kind, $context )` resolves `description`, `validation`
or `sub_label` using the configured field and `context.form.definition.settings`.
Standalone renders without a form use the shared Above fallback. A provider can
override `supports_sub_labels()` and reuse `placement_settings()` in a custom
settings declaration. Compound's `input_content()` arranges its native component
label, control and messages; custom component renderers can use the same resolved
positions. Time retains its existing scalar storage and native part identifiers.

The PHP markup changes actual source order, not CSS visual order. With both sides
above, the sequence is main label/legend → description → error → control. Below
messages follow the control; description precedes error when on the same side.
Name/Address apply the same description/error positions to component messages;
sub-label placement controls their actual associated labels. Time moves its
optional captions while retaining accessible names and caption associations.

Public field wrappers expose resolved classes:

```text
logical-forms-description-above / logical-forms-description-below
logical-forms-validation-above / logical-forms-validation-below
logical-forms-sub-label-above / logical-forms-sub-label-below
```

These classes are layout markers only. No additional JSON configuration or inline
grid styles are needed. Existing IDs, `for`, `aria-describedby`, `aria-invalid`,
error summaries, rendering filters and form-scoped lifecycle events are preserved.
The shared `_field-layout.js` places newly created JS/AJAX error nodes using the
same wrapper classes. Required/custom validation, temporal checks and repeated
email feedback retain their existing timing and messages. Email confirmation uses
separate grid rows for above/below messages, retaining two-column controls.
When Email or Password has a confirmation control, newly placed feedback shares
one `logical-forms-field-errors` container. Existing direct server feedback moves
into that container without changing its node, ID, alert role or input references.
Messages stack with a 6px gap inside the selected grid row; an empty container is
hidden. Individual validators still own creation, updates and removal. Ordinary
fields and PHP's single-message, no-JavaScript rendering retain their markup.

Builder previews move existing PHP nodes and their component labels locally after
ordinary settings updates. They use the draft form's defaults and participate in
existing Undo/Save without a REST refresh. Changing placement never changes
conditional applicability, clears values or unmounts page controls.

## Acceptance

`tests/integration/text-placement.php` checks provider settings, invalid values,
inheritance, explicit overrides, actual PHP DOM order, compound messages and
associations, Time defaults and Date/display-only exclusions. The owned fixtures
and two browser scripts under `tests/browser/text-placement*.cjs` verify both
positions through AJAX/reload/JS and no-JS submissions, server/live errors,
General Settings save, builder Save/Undo, local updates and conditional logic.
Fixture notifications are disabled; cleanup removes only recorded records and
the dedicated session. Evidence is under `artifacts/text-placement/`.

`node tests/js/field-error-layout.cjs` covers paired feedback lifecycle, retained
server nodes and associations, repeated placement, clearing/reuse and ordinary
field preservation in both positions. The November 23
[overlap fix report](</Users/Fitoussi/Documents/ChatGPT/WPGEO Development/logical-forms-planning/validation-error-layout-20261123/REPORT.md>)
records desktop/mobile browser checks with the real email validators and stacked
password feedback. No public deployment accompanies that source fix.
