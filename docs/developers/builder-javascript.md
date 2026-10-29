# JavaScript builder API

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

## Commands

| Method | Result |
| --- | --- |
| `getForm()` | Detached `{id, version, definition}`, with numeric layout references |
| `getField(id)` | Detached configuration or null |
| `addField(type, placement?, settings?)` | Promise resolving to numeric ID, false if cancelled/rejected placement, or rejecting on a request failure |
| `duplicateField(id)` | Promise with the same result shape; new ID, copied independent settings |
| `removeField(id)` | Promise resolving to boolean; simple local data-loss confirmation precedes draft removal; false on cancellation, rejection on request failure |
| `updateField(id, settings)` | Boolean; merges native setting values, then schedules rendering |
| `moveField(id, placement)` | Boolean; same placement model as dragging |
| `selectField(id)` | Opens the field's options |
| `refreshField(id)` | Promise resolving to true for a current successful response, false if obsolete/failed |
| `whenIdle()` | Flushes pending debounce timers and waits for the current request queue |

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

The real builder uses authenticated WordPress REST requests for field preparation
and PHP markup, and the existing PUT endpoint to save. JSON parsing, permission
checks and provider validation are server responsibilities. Creation/rendering
receives current unsaved settings/context. Reordering and removal stay local.

Save waits for queued requests. Failed creation leaves the draft unchanged; a
failed/obsolete render keeps the last successful markup. A reserved ID can be
abandoned without becoming a saved field. Browser hooks do not require an
admin-ajax request and are unaffected by that transport choice.


## Submit button component

The saved-form builder has a form-owned submit component at the end of its canvas.
The standalone drag experiment is unchanged. It appears when answer fields exist;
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
| `submit.selected` | `settings`, after opening Button options. The previous answer-field selection is cleared with `field.selected` carrying null. |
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
