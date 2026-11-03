# Image Choices

`image_choices` is a dedicated Basic palette field implemented by
`LogicalForms\Fields\ImageChoices`, extending `Choice`. Radio and Checkboxes keep
their existing types, editors and value contracts. No image-mode switch is added
to those fields. Edition placement is undecided; development registration is ungated.

## Settings and values

```php
$result = \LogicalForms\API::add_field(
	$form_id,
	[
		'type'     => 'image_choices',
		'settings' => [
			'selection_mode' => 'single',
			'choices'        => [
				[
					'label'    => 'Bicycle',
					'value'    => 'bicycle',
					'image_id' => $attachment_id,
				],
				[
					'label'    => 'Car',
					'value'    => 'car',
					'image_id' => 0,
				],
			],
			'defaults'       => [ 'bicycle' ],
			'show_labels'    => true,
			'image_size'     => 'medium',
		],
	],
	[],
	$form_version
);
```

Settings also include the shared label/description, Required, visibility, wrapper
classes, hidden main label, admin label and validation messages. `selection_mode`
is `single` by default or `multiple`. Multiple mode reveals the existing optional
`min_selections` / `max_selections` controls in Advanced. Single mode enforces at
most one selected value and ignores retained multiple-mode bounds. Returning to
multiple mode restores those settings.

Single mode also exposes `show_clear_selection`, a General checkbox defaulting to
false, matching Radio. When enabled for an optional field, Clear selection appears
only while a card is selected. Required fields suppress the control. Multiple mode
hides the setting/button and retains the preference for a later switch back to
single mode. Clearing keeps the same empty-list value and ordinary change events;
no value shape or validation rule changes.

`image_size` selects responsive card sizing (`small`, `medium`, `large`), not a new
physical upload size. Images use WordPress's `medium` attachment output with
responsive attributes and contain-fit square presentation. No original media is
cropped or modified by this field.

The native value type is **always `string_list`**, including single mode:

```json
{"1": ["bicycle"], "2": ["bicycle", "car"]}
```

Those are example entry `field_values` for two numeric field IDs. Native controls
submit `logical_forms[fields][ID][]`. Single mode uses radios; multiple mode uses
checkboxes. An empty value is `[]`. The Field/Entry APIs require the list shape,
including for single mode; a scalar is rejected. Mode changes do not change the
stored shape or rewrite existing entries. Later writes validate against current
settings. Switching the builder to single mode retains the first default; Undo
restores the prior defaults and mode. Direct configuration APIs reject multiple
defaults in single mode instead of silently repairing them.

## Choice media and rendering

The shared choice declaration accepts optional `image_id`, a nonnegative integer
attachment reference (zero/omitted means no image). Labels and saved values remain
required, and saved values remain unique/exact. There is no second choice ID,
image HTML, URL setting, frontend upload or entry-level image snapshot.

Manage choices uses the existing modal, defaults, ordering, bulk insertion,
presets and local history. Image rows add Media Library choose/replace/remove
controls. WordPress owns media permissions, selection, upload and request guards.
The image editor uses compact rows: label, optional saved value, a clickable
thumbnail/placeholder, remove-image icon and the existing insert/remove actions.
Thumbnail buttons expose choose/replace names to assistive technology and retain
keyboard focus when the Media Library closes. On narrow screens, optional saved
values wrap below labels. Ordinary choice editors and frontend cards are unchanged.
Only opening/using the Media Library needs its ordinary media requests; changing
settings, previews and Undo does not automatically call the builder REST renderer.
REST remains responsible for field creation and explicit refreshes.

Settings validate the reference type and reject existing non-image posts. A
deleted/missing attachment falls back to a text card. Missing images remain
editable; no broken image is emitted. Show choice labels defaults on. Turning it
off visually hides captions only on cards with an actual image; accessible labels
remain present and missing-image cards keep visible text. Images are decorative
alongside their choice's accessible label. Native checked/focus states and keyboard
interaction remain available.

If a file becomes unreachable after PHP rendering, the frontend error handler
removes the failed image and reveals its caption. Without JavaScript, missing
attachment records still receive the server-rendered text fallback; a later
network/file failure relies on the browser's image behavior and accessible label.

Builder previews keep the shared five-choice cap; visitor forms retain all
choices. WordPress-provided thumbnail URLs are transient editor hints, never
serialized into choice settings or entries. Preview edits preserve the surrounding
PHP scaffolds, filters and extra attributes.

## Validation, entries and hooks

Shared `Choice` processing handles exact membership, canonical distinct selections,
Required, multiple bounds, current label formatting and one text-index descriptor
per selected value. PHP is authoritative for submissions and entry API writes.
JS applies the same effective selection bounds with submit-first feedback.
Unknown values and extra single-mode selections are rejected, not truncated.
No-JS native submissions use the same names and PHP validation.

Entries, text/HTML notifications and ordinary merge tags show current choice labels.
Searches and conditions use saved identities through existing multiple-choice
metadata. Images stay presentation configuration. Automatic image output in email,
image-specific merge modifiers, dynamic image sources and image cropping are not
part of this milestone. No new table, schema bump or migration is needed.

Existing field registration, attributes/rendering, validation and Choices editor
PHP filters remain supported. `logical_forms_image_choice_attributes` filters the
array sent to `wp_get_attachment_image()`, receiving attributes, the current
choice, configured `ImageChoices` object and render context. Return an attributes
array; WordPress escapes the resulting image attributes.

The existing `setChoices()` builder API and `choices.before_change` /
`choices.changed` events carry optional `image_id`. Media edits use operation
`image`; cancellation restores accepted rows. Extensions can inspect the current
field type/mode. Ordinary Radio/Checkboxes editors receive no media controls.

When an extension supplies an attachment ID not already present in the current
editor or selected through the Media Library, use the existing explicit
`refreshField()` operation to obtain PHP-resolved image markup. A standard settings
change does not fetch arbitrary new attachment IDs automatically.
