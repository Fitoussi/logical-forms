# JavaScript builder API

## Initial configuration and PHP templates

The editor root has a small `data-builder-config` key. Its data is attached to
the enqueued `lforms-form-builder` script with `wp_add_inline_script( …, 'before' )`
under `window.logicalFormsBuilderConfig[key]`. This is structured configuration,
not only translated strings; `wp_localize_script()` is not needed for this shape.
JSON escapes script/HTML boundaries. Each editor receives its own key.

Field configuration lives once in `form.definition.fields`. Initial `rendered`
metadata contains only allocation tokens and declared condition inputs. PHP-owned
preview/settings markup lives in inert `data-builder-field-preview` and
`data-builder-field-options` templates keyed by field ID. JavaScript reads the
templates into its existing render cache. Nested Choices/Conditions templates,
custom PHP rendering filters and editor markup retain their existing behavior.
Only the form's id, title, status, version and definition are exposed to the
builder; creation/update metadata is not needed there.

The former `data-drag-config` attribute is removed. Extensions should use the
documented builder object/events for interaction instead of scraping initial data
or template markup. REST creation/explicit refresh responses still contain the
existing markup contract; local settings, hooks, Undo and guarded Save are unchanged.

Selection-limit settings also update local preview metadata; changing a bound
does not schedule a request. PHP remains authoritative when saving settings.

## Save feedback and local editing

Save remains available for clean and edited forms. Pending field requests and
active resizing still block Save; a Save request disables the button, sets
`aria-busy`, and shows a spinner plus Saving… until completion. Clean saves use
the same protected/versioned route and may return the same version. Successful
saves show Changes saved for three seconds, then no baseline status. New edits
immediately replace that feedback with an Unsaved changes badge. Failures retain
the draft/error and allow retry; the existing before-save veto remains intact.

Name's sortable input editor uses a hidden insertion placeholder like Choices:
the moving row remains visible while its destination gap shows no second copy.
Choices value inputs are hidden explicitly when the panel lacks `has-values`,
so generic option-input styles cannot force them into a label-only row.

[Shared validation options](validation.md) use ordinary PHP settings controls.
Limit/message edits update the local draft and cached preview metadata, preserving
Undo and Save. No per-edit REST validation or character truncation is introduced.

Canvas rebuilds preserve the canvas scroller's horizontal/vertical offsets so
editing a lower field's Label/Description does not jump the preview to the top.
Normal browser clamping applies if an operation actually shortens the form.
Appearance renders main/component placeholders first, followed by Hide label
where available, then the remaining appearance controls. Schema keys are unchanged.

[Section groups](section-groups.md) document child placement, atomic group
operations, duplicate-reference filters and group removal events. Field copies
start new rows in their current parent. Live grid previews include child rows.

Compound canvas previews use a named CSS inline-size container on each card.
At content widths of 400px or less, Name, Address rows, Date/Time parts and Email
confirmation stack vertically. Wider cards retain their existing layout. This
reflows automatically during resizing and inside Sections; it does not change
saved layouts or public form styles. Conditional badges occupy a separate line
below the label, with room reserved for the card action buttons.

[Content](content-hidden.md) mounts the existing PHP WordPress editor frame with
the settings-control lifecycle. Visual/Code edits and inert previews stay local;
editor initialization alone does not dirty the form. Panel cleanup removes the
editor, Undo remounts it from draft settings, and Save retains PHP validation.
Content's `display_only` type metadata excludes it from condition-source selectors.
Hidden creation/duplication uses ordinary REST allocation, with a readable disabled
builder preview and intrinsic Hidden badge.

Date/Time format, bounds, defaults, interval and enhancement settings follow the
local preview path. `_temporal.js` shares pure parsing/formatting with frontend
conditions and feedback. Build cards remain inert; saved Preview initializes
pickers. No standard setting edit requests server rendering. See [Date and Time](date-time.md).

Field settings use an exclusive General/Appearance/Advanced accordion, including
custom groups from the PHP ordered map. General initially opens; all groups may
be collapsed. Selection and Undo preserve the open key, with a General fallback
when an extension group is unavailable. Keyed errors take precedence and reveal
the first affected group. Nested Name/Address disclosures remain independent.

Date/Time component controls are fixed PHP Settings UI rows. Local JS only updates
their values, visibility and Date order: AM/PM is limited to 12-hour Time, and
picker styles hide the component collections. No per-edit REST request is added.

Email confirmation keeps its toggle and label in General and its placeholder in Appearance. The PHP
scaffold stays available while off so local changes can show/hide it without REST.
Primary defaults never fill the repeat. See [Email confirmation](email.md).

Phone and Website use the existing local settings path. URL defaults preview
with the same HTTPS shorthand policy as PHP through `_url.js`; no per-edit
server render is scheduled. Phone defaults use the shared US formatter when US
is selected; switching formats and Undo retain the literal draft value. No server
render or active widget is needed on inert cards. See [contact fields](phone-url.md).

Field [conditional logic](conditions.md) uses `setConditionalLogic(fieldId, group)`
with cancelable `conditions.before_change` and observational `conditions.changed`.
Rules are local drafts with Undo/Redo and versioned Save, never automatic REST
render requests. All Build cards stay visible with a quiet condition indicator.
Preview runs the saved rules. Missing sources are marked without another Delete
dialog. Field snapshots include `conditional_logic`.

Page Breaks additionally expose an independent rule modal for the Next button
immediately before that break. Changes use local history/Undo and versioned Save,
emitting `next_button_logic.updated` with boundary `fieldId`, preceding `pageId`
and `group`. Page snapshots derive `next_button_logic` from their closing boundary;
enabled rules permit sources before that boundary. Moving fields cannot introduce
a dependency on its following page. Pagination has no separate first-page rule. Page skipping
continues to use ordinary `conditional_logic`. See [multi-page forms](multi-page.md).

Number settings also preview locally: label/description/required/placeholder,
default and min/max/step. Values stay strings, and cleared bounds remove their
attributes. Unchanged settings preserve PHP provider attributes. REST creation,
explicit refresh and guarded Save remain authoritative. See [Number](number.md).

Name and Address share the documented `_compound-inputs.js` settings editor.
Name keeps its existing DOM hooks and Sortable ordering; Address has fixed rows
and no input drag handles. Address's `_address-preview.js` updates input settings,
country defaults/restrictions and enhancement flags locally. Its PHP controls are
`address_inputs` and `address_countries`; they use the existing native settings
adapter contract. See [Address and Compound](address.md).

Owned development source is formatted and documented, including form-builder.js,
the pure placement/grid models and setting adapters. Production bundles remain
minified. Native custom-event payloads/cancellation, the serialized request queue,
draft history and pointer/capture handling retain their existing contracts.

Dropdown/Radio/Checkboxes/Multi-select/Image Choices use `setChoices(fieldId, choices, defaults = [])` and cancelable
`choices.before_change` / observational `choices.changed` events. See
[choices](choices.md#javascript-extension-points) for payloads, presets, defaults
and draft versus server validation.

Image Choices rows carry optional integer `image_id`. Media edits use operation
`image` through those same hooks/history; transient thumbnail URLs are not saved.
Single mode accepts at most one default. See [Image Choices](image-choices.md).

October 27, 2026. Local development contract, paired with the [Forms API](forms.md).
The editor exposes a per-root facade at `root.logicalFormsBuilder`; callers do not
need SortableJS objects, private state or DOM scraping to edit the form.

```js
function extendBuilder(builder) {
  const unsubscribe = builder.on('field.added', ({fieldId, field, source}) => {
    console.log('Added field', fieldId, field.type, source);
  });

  // Returning false from a synchronous before-hook cancels the operation.
  builder.on('field.before_remove', ({fieldId}) => {
    if (fieldId === 3) return false;
  });

  // Call unsubscribe() when this extension no longer needs its listener.
}

const root = document.querySelector('[data-drag-prototype]');
if (root?.logicalFormsBuilder) extendBuilder(root.logicalFormsBuilder);
else document.addEventListener('logicalforms:builder.ready', event => {
  extendBuilder(event.detail.builder);
}, {once: true});
```

A native equivalent is `root.addEventListener('logicalforms:field.added', handler)`.
Events bubble to `document`. `builder.on(name, callback)` passes `(detail, event)`
and returns an unsubscribe function. Before-events are cancelable; return false
or call `event.preventDefault()` synchronously. Async callbacks cannot veto an
operation after it has proceeded. Event data is a detached snapshot rather than
a live state mutation interface; use the supported commands for changes.

## Local previews and explicit server refresh

Advanced Visibility changes use the same local settings path. Cards always stay
editable; Hidden/Internal modes add a quiet badge, and Internal hides the browser
rule editor without deleting its saved configuration. Saved Preview follows the
public mode. Setting groups use uniform 20px inter-setting spacing; Conditional
logic shares the ordinary section-header spacing directly below Advanced.

Shared settings use General, Appearance and Advanced disclosures. Their state is
kept in the current builder session across edits, selection and Undo; a fresh
page starts General open. Server errors open the affected group. Wrapper classes,
hidden label, defaults, autocomplete and Paragraph rows all update locally using
the existing preview scaffold. Loading newly declared defaults does not dirty a
saved form. Save uses the existing versioned whole-document validation.

The palette has collapsible Basic/Personal categories and a Sortable source per
category grid. Category disclosure preferences use sessionStorage when available.
Search temporarily opens matching categories, hides empty ones and restores the
chosen disclosure state when cleared. Category and option group identities are
independent of field IDs and never saved into the form document.

Standard settings update the draft and inert builder preview immediately in local
JavaScript. Labels, descriptions, Required, placeholders, choices/defaults,
enhanced-select metadata and Name input labels/visibility/order/defaults/descriptions
send no automatic REST render request. Typing pauses do not trigger a request.
Name input/Advanced sections remain mounted during ordinary edits. Submit-button
settings and the form title also stay local until Save.

Creation and duplication still reserve a server ID and obtain initial PHP preview/
options markup. The small `_builder-preview.js` updater starts from that markup;
it changes standard draft properties, uses DOM text APIs and retains unrelated
PHP output. Controls remain disabled, unnamed and outside the tab order. This
builder-only preview is separate from authoritative frontend rendering.

The documented source updater uses a local window.jQuery alias for DOM work;
the builder loads after the existing jQuery-dependent settings-controls bundle.
Native DOM cloning and control properties retain the PHP scaffold's structure
and browser state. The baseline comparison remains local to each preview update.

Call `refreshField(id)` explicitly when a custom setting needs server data or PHP
rendering. It posts the current unsaved context to protected `builder/render`,
retains permission/version/allocation guards, and ignores responses for older
drafts. A current successful response becomes the new preview baseline. PHP-filtered
attributes remain until their corresponding setting is edited locally. Failures
retain the draft and current local preview. `whenIdle()` waits for queued creation,
removal and explicit refresh work; it neither schedules nor flushes render timers.

Extensions may update custom preview markup on `field.rendered` or request PHP
only for a relevant custom-setting change:

```js
builder.on('field.updated', ({fieldId, field, previous}) => {
  if (field.type === 'acme_map' && field.settings.source !== previous.settings.source) {
    builder.refreshField(fieldId);
  }
});
```

Explicit rendering does not emit `field.updated` again. Avoid unconditional refresh
calls from rendering hooks. Save retains full PHP normalization/validation and the
versioned PUT; local previews do not save forms or create Action worker jobs.

## Commands

| Method | Result |
| --- | --- |
| `getForm()` | Detached `{id, version, definition}`, with numeric layout references |
| `getField(id)` | Detached configuration or null |
| `addField(type, placement?, settings?)` | Promise resolving to numeric ID, false if cancelled/rejected placement, or rejecting on a request failure |
| `duplicateField(id)` | Promise with the same result shape; new ID, copied independent settings |
| `removeField(id)` | Promise resolving to boolean; simple local data-loss confirmation precedes draft removal; false on cancellation, rejection on request failure |
| `updateField(id, settings)` | Boolean; merges native settings and updates the local preview; no automatic request |
| `moveField(id, placement)` | Boolean; same placement model as dragging |
| `selectField(id)` | Opens the field's options |
| `refreshField(id)` | Explicit REST render; Promise resolving to true for a current response, false if obsolete/failed |
| `whenIdle()` | Waits for the current request queue; local edits add no request |

Placements are `{kind:'row', before:null}` (default append), a row ID for `before`,
or `{kind:'beside', field:3, side:'left'}`. Public field IDs are numeric. Form and
row IDs keep their separate roles. Commands do not save the form. PHP Field API mutations and the form PUT endpoint, by contrast, explicitly persist
their result.

Only synchronous commands return booleans; creation and removal must be awaited. Commands
are unavailable while Save freezes the editor. When introducing multiple fields,
await each request or use `Promise.all` and let the facade serialize creation.
`whenIdle()` waits for the work queued at that call, not arbitrary future user edits.

## Lifecycle events

All events include `builder` and `formId`. Field lifecycle events include numeric
`fieldId`, a configuration snapshot and a `source` where relevant. Sources include
`click`, `drag`, `duplicate`, `settings`, `api`, `remove`, `undo`, `clear` and `user`
for retained keyboard operations.

| Event | Timing and additional data |
| --- | --- |
| `builder.ready` | Facade installed, initial canvas/options mounted |
| `field.before_create` | Before a new-field REST request; type/source and optional sourceFieldId. Cancellation avoids allocation. |
| `field.before_add`, `field.before_remove`, `field.before_update`, `field.before_move` | Before a proposed state transition; canceling any affected field cancels the whole transition |
| `field.added`, `field.removed`, `field.updated`, `field.moved` | After the state is applied and the canvas is attached; previous configuration available where applicable |
| `field.duplicated` | Explicit duplication completed; sourceFieldId also supplied. Duplication also fires field.added. |
| `field.selected` | Selection changed; fieldId/field can be null |
| `field.unmount` | Before replacing an existing field element; includes element for cleanup |
| `field.rendered` | After inserting a field element; includes element for widget initialization |
| `options.unmount`, `options.rendered` | Before removing/after attaching sidebar controls; includes element |
| `form.before_save` | Cancelable, before sending the complete draft; includes definition |
| `form.saving`, `form.saved`, `form.save_failed` | Save request lifecycle; success includes new version/definition, failure includes a safe message |
| `field.remove_cancelled` | A Delete/Clear/Undo removal warning was canceled before the draft changed. Includes numeric `fieldIds`, `source` and reason `field_deletion`. |
| `form.save_cancelled` | The administrator canceled saved-field data deletion (`reason: field_deletion`). The draft remains open and dirty. |
| `request.failed`, `render.failed` | Safe error message; render.failed also includes the affected fieldId |

Adding through click, drag or the facade converges on the same transition logic.
A before-add cancellation occurs after the server has reserved/rendered the ID;
the ID remains consumed. Use before-create when no reservation should happen.
Rendered hooks can run repeatedly as the canvas refreshes: clean up widgets at
unmount and initialize the new element. Do not interpret rendered as field added.
Custom script tags inside returned markup do not execute automatically.

Undo/Clear produce the corresponding field changes with a source identifying the
operation. Restoring a removed field retains its existing ID and allocation receipt.
A layout change can move the positions of several fields; each affected field can
receive field.moved. Events describe successful draft changes, not database writes.
Opening/reopening a form renders its fields but does not emit field.added for them.
After-events are observational and cannot cancel a completed change. Do not mutate
editor state recursively from a render/before callback; schedule follow-up changes
outside that callback if needed. Widget listeners should use the supplied element.

## Requests and failure behavior

The real builder uses authenticated WordPress REST requests for field creation
and explicit PHP refresh, and the existing PUT endpoint to save. Standard setting
edits render locally. JSON parsing, permission
checks and provider validation are server responsibilities. Creation/rendering
receives current unsaved settings/context. Reordering and removal stay local.

Save waits for queued requests. Failed creation leaves the draft unchanged; a
failed/obsolete explicit render keeps the current local preview. A reserved ID can be
abandoned without becoming a saved field. Browser hooks do not require an
admin-ajax request and are unaffected by that transport choice.


## Submit button component

The saved-form builder has a form-owned submit component at the end of its canvas.
The standalone drag experiment is unchanged. It appears when field value fields exist;
removing the last field hides it without erasing its settings. It has no field ID
and does not emit field added/updated/removed events for its own changes.

- `builder.selectSubmit()` opens Button options, returning false when no component
  exists, otherwise true. Keyboard activation of the canvas button does the same.
- `builder.getSubmitSettings()` returns a detached snapshot of `submit_label`,
  `processing_label`, `button_alignment`, `button_class` and (since grid sizing)
  `button_span`.
- `getForm().definition.settings` contains those same native values. Persist through
  normal Save; the PHP settings API can also patch them with a held form version.

Component events bubble under the existing `logicalforms:` prefix and include
`builder` and `formId`:

| Event | Additional data and timing |
| --- | --- |
| `submit.selected` | `settings`, after opening Button options. The previous field value-field selection is cleared with `field.selected` carrying null. |
| `submit.before_update` | Cancelable; detached `previous`, `settings` and `source`, before a draft transition (including Undo). |
| `submit.updated` | Same snapshots/source after the transition and canvas attachment. |
| `submit.unmount` | `element`, before replacing an existing button container. |
| `submit.rendered` | `settings`, `element`, after attaching its replacement; may repeat during unrelated field edits. |

`options.rendered` for this sidebar includes `component: 'submit'`, `settings` and
`element`, with no fieldId. `options.unmount` still precedes removing controls.
Existing extensions should treat fieldId as optional for component options.
Selection/render hooks are observations, not saved changes. Returning false from
`submit.before_update` cancels the entire proposed transition. As with field hooks,
avoid recursively changing the builder from before/render callbacks. Form Save
hooks remain the persistence boundary for both fields and button settings.

## Grid resizing

See the [grid contract](grid.md) for the optional row `spans` map and placement
rules. `getForm()` includes explicit spans for saved rows. New row input may omit spans
to request equal widths; the writer stores a complete map.
The saved builder resolves implicit equal widths without writing them on read.

- `builder.resizeField(fieldId, columns)` proposes a draft layout change. Native
  integer columns are clamped to the edge's current 3-column minimum/effective
  maximum. It adjusts only the immediate next neighbor, or spare space for a final
  field. Returns true on an accepted change, false on no-op, veto, missing field,
  invalid type, busy editor or the browser-only prototype.
- `builder.resizeSubmit(columns)` accepts native integers 3–12, or zero to restore
  natural width. Returns the same boolean change result. It keeps the submit
  component form-owned and fixed at the form end.
- Both commands participate in Undo and normal explicit Save. They do not create
  field IDs, refresh providers or send requests.

`field.before_resize` is cancelable and includes `fieldId`, `field`, `previous`,
`previousSpan`, `span`, `source`, plus the usual builder/formId. Both affected
neighbors receive before events; vetoing either cancels the whole transition.
`field.resized` carries the same data after successful state application and canvas
attachment. Sources include resize (pointer), keyboard, api, undo, click, drag,
duplicate or remove as appropriate. Ordinary insertion/removal can resize neighbors
and emits the same events for those fields. Width changes do not emit field.updated;
that event still describes field configuration changes.

Submit settings snapshots now include `button_span`. Existing submit.before_update
and submit.updated cover resizing, and options rendering remains component: submit
without a fieldId. Rendering may repeat during preview/selection; render hooks are
not persistence events. During an active pointer resize, getForm() remains the
pre-gesture document until release. `whenIdle()` drains render/create requests; it
does not wait for a future pointer release. The existing form save hooks and held
version are still the persistence boundary for the entire layout.


The working canvas shows a small numeric field ID beside duplicate/trash while
the field is hovered or has keyboard focus. This is display-only and uses the
existing ID; it adds no alias or persistence key. Submit remains unnumbered.

Field IDs use 12px muted text. The working builder row bottom margin is 6px;
field padding and grid values are unchanged by this spacing adjustment.


## Warning before draft removal

Delete, Clear and Undo removals use one local native confirmation before changing
state/history. A single field gets singular wording; Clear uses plural wording.
There are no field lists, entry counts, dependency checks or deletion-inspection
requests. New and empty fields use the same simple warning. Cancel or a before-hook
veto leaves fields and other edits intact.

Approvals are recorded only after the draft operation succeeds and are cleared when
a field is restored. Save forwards approvals for currently removed fields to the
existing guarded writer; actual cleanup remains transactional at Save. Confirmation
settings are untouched. Missing/deleted numeric tags render empty. Successful Save
clears transient approvals and advances the version normally.
