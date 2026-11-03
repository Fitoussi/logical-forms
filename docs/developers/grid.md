# Twelve-column form grid

The saved-form builder supports one to four fields per row, each spanning **3–12**
whole columns within twelve available columns. Row totals may be less than twelve:
`3 + 4 + 3`, a single five-column field, or `4 + 4` retain their unused space.
The browser-only drag experiment retains its original equal-column behavior.

## Data and validation

Field identity/configuration/field values stay unchanged. An explicit `spans` map belongs to
each layout row, keyed by that row's existing numeric field IDs:

```php
[
	'id' => 'contact_row',
	'fields' => [
		1,
		2,
		3,
	],
	'spans' => [
		1 => 3,
		2 => 4,
		3 => 3,
	],
]
```

The JSON map has stringified numeric object keys, as other field maps do. The PHP
representation uses integer keys. `Forms/Grid.php` validates complete maps with
exactly the row's field identities, native integer spans from three through twelve,
and a total of at most twelve. Unknown/missing references, extra map keys, strings,
floats, invalid minimums and overflow fail before writing. Provider-free saved
reads and REST builder-context reads also reject malformed explicit widths.

Create/update input may omit `spans` to request equal widths: 12, 6, 4 or 3 per
field. The writer stores the complete explicit map. Saved definitions missing
spans are rejected rather than adapted on reads. The two older local forms were
converted once with their appearance preserved. The form-owned `button_span`
default is zero (automatic natural width); explicit spans are integers 3–12.

Save complete layout changes through `API::update_form($id, ['definition' =>
$definition], $held_version)` or the existing authenticated form PUT. Existing
capability, nonce, validation, allocation receipts and optimistic version guards
remain authoritative. A grid resize does not create a field ID, field value or entry.
No additional resize REST endpoint or PHP mutation facade is introduced.

## Resize interaction

The right/trailing field edge is a focusable slider with an accessible field label,
current span and effective min/max. Dragging it snaps to whole columns. With an
immediate next field, it moves only their shared boundary: `4+4+4` becomes `5+3+4`
and stops; shrinking gives `3+5+4`. Neither field crosses its three-column minimum,
and subsequent fields are not cascaded or moved. The pair's total stays constant.
The final field instead resizes against trailing spare space, up to the row limit.

Arrow keys change one column; Home/End use the edge's effective minimum/maximum.
Pointer motion previews geometry without changing the saved/local document. Pointer
release commits one Undo step. Escape, pointer cancellation or loss of window focus
restores the original geometry without changing the document. Resizing locks field
creation/editing and Save while the gesture is active; pending render/create requests
must finish before a resize can begin. No AJAX is sent for pointer motion.

The submit component stays outside field rows and retains left/center/right alignment.
It uses the same 3–12 column sizing through its edge or keyboard; Delete/Backspace
on its focused edge restores natural width (`button_span: 0`). The right-aligned
button exposes its free left edge; a centered button grows symmetrically. Its dark,
light-outlined handle sits outside the button and remains visible while selected.
There is no separate width dropdown in either settings sidebar. General Settings
leaves button settings out of its partial patch, preserving this integer through
the usual held-version save.

## Insertion, movement and deletion

Clicking Add still creates a full-width field in a new bottom row. A new sidebar
field inserted beside an existing one starts at three columns. Insertion consumes
spare space first; if necessary it shrinks nearby fields down to three, starting
on the right of the insertion and then working left. This placement behavior is
separate from the strictly two-field resize gesture.

Movement retains a field's width when it fits. If a destination cannot accommodate
that width, it is capped to leave at least three columns per other field; neighbors
shrink only as needed. Same-row reordering keeps widths with field IDs. Duplication
always creates a new row immediately after the original and copies its width.
A child copy stays in its Section. Sections themselves require a complete
12-column main row and have no resize handle.
Removing a field erases its span reference and preserves all remaining widths,
leaving spare space rather than redistributing. Empty rows are removed. Existing
PHP field add/delete APIs follow the same new-field insertion/deletion rules.

## Rendering and extensions

The builder, saved Preview and public renderer share these widths. Public field
markup remains owned by the Field API. Each field wrapper is a direct item in one
`.logical-forms-fields` grid (the main grid or a Section child grid), with a closed `logical-forms-span-N` width class.
The first field in each saved row also receives `.logical-forms-row-start`, whose
stylesheet rule sets `grid-column-start: 1`. Normal grid flow preserves row breaks
and spare space without inline positions or spacer elements. Custom CSS can change
these rules normally. The builder retains its editing structure. Frontend fields stack full width below 640px;
an explicitly resized submit button fills the mobile form width, while automatic
width remains natural. The admin keeps its visible column layout for editing.

Existing PHP form save/read/render hooks and frontend permissions remain. New JS
commands and `field.before_resize` / `field.resized` events are documented in the
[builder JavaScript contract](builder-javascript.md#grid-resizing). Width changes
are layout changes, not `field.updated` setting changes. A canceled before event
vetoes the whole transition, including any neighbor adjustment. Submit resizing
uses the existing submit before/update/render lifecycle with `button_span` included.

Tests and preservation evidence are described in tests/README.md and the workspace
[grid report](</Users/Fitoussi/Documents/ChatGPT/WPGEO Development/logical-forms-planning/grid-2026-10-27/REPORT.md>).
