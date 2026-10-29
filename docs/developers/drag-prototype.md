# SortableJS row-layout prototype

October 27, 2026. A local development experiment before the full form builder,
now using the owner-reviewed full-window editor direction.
Open [Drag prototype](http://gmwdev.local/wp-admin/admin.php?page=logical-forms-drag).
The [accepted builder interactions](</Users/Fitoussi/Documents/ChatGPT/WPGEO Development/logical-forms-planning/TECHNICAL-BLUEPRINT.md#builder-layout-and-save-behavior>)
own the product direction; this page tests their feasibility.

## Try it

- Click Text, Email or Reference to append a new single-field row at the bottom.
- Drag a sidebar button into the form. Drop left/right of a field to share a row,
  or above/below a row to create another row. The sidebar button stays available.
- Use a card's dotted handle to move an existing field. Rows rebalance equal
  widths; empty source rows disappear. The experiment limits a row to four fields.
- Escape, dropping outside, or cancelling a touch gesture preserves the document.
  Invalid full-row insertion also retains both the source and destination.
- The trash control removes a field; it appears on hover/focus/selection and stays
  available on touch screens. Undo restores up to 30 previous changes. Clear
  empties the canvas and can also be undone.
- Duplicate copies settings to a fresh field ID beside the original, or in a new
  row immediately below a full row. Editing a copy leaves its original unchanged.
- There is no Move field button or placement dialog. Focus a field and use Alt +
  arrow keys for unobtrusive keyboard movement: left/right reorder or cross to an
  adjacent row; up/down create a row above/below the neighboring row.
- Search fields filters the sidebar buttons. Close returns to the normal Logical
  Forms list and WordPress administration layout.
- Reload starts empty. Technical field IDs, counts and JSON are hidden from the
  visible interface. The transient definition remains inspectable through the
  hidden data-drag-document element for development checks.

There is no save endpoint, form table, option write, localStorage, submission,
entry processing or notification. The separate prototype still has no persistence service. Its shell now shares
the working builder and provider-generated field options described in [Forms API
and builder guide](forms.md); its cards remain previews rather than frontend forms. Registered providers supply their
names and resolved native defaults, including the external Reference prefix.
Creating or moving cards does not change the separate Field API demonstration.

## Full-window editor

The owner requested a minimal header, adjoining panes with no outer gaps, and a
cleaner form-like canvas, preferring Gravity Forms' restrained style over the
busier WPForms reference. The existing left-sidebar Focused editor direction is
retained. A compact branded header holds the form name, Undo, Clear and Close;
field search and icon tiles occupy the sidebar. Inputs use quiet outlines, with
field boundaries and handles appearing on hover/selection. Warm Precision colors
remain; no competing builder's brand assets or styles were copied.

DragPrototype::load() marks only this screen with lforms-builder-screen. The
prototype's scoped CSS hides WordPress chrome and the outer Settings heading/nav
on this page. Its fixed root fills the viewport; the canvas scrolls inside it,
while header/sidebar stay in place. Closing/navigating restores ordinary admin
layout. Settings/ itself is unchanged. Narrow screens put a compact palette above
the independently scrolling canvas. The initial four-column editing layout remains.

Normal status updates stay in the live region. Valid insertion targets retain
short New row/Insert in row labels. A full row shows a muted preview and × badge,
without a long visible warning. Adjacent field edges share one centered gap guide. There is still
no Save button or persistence command; the sidebar explains reload behavior.

## Implementation boundary

- [FormBuilder.php](../../src/Admin/Builder/FormBuilder.php), also reached through
  the DragPrototype compatibility name, supplies the admin shell/catalog/strings and enqueues only this page's assets. Framework's existing
  manage_options screen policy protects access. Shared Settings/ remains unchanged.
- [Pure placement model](../../assets/js/_drag-prototype-state.js) creates, moves
  and removes field instances, preserving IDs/defaults and row invariants. It has
  no DOM, database or Sortable dependency. An invalid operation allocates no IDs.
- [Browser adapter](../../assets/js/form-builder.js) owns transient state,
  rendering, insertion guides, Undo, keyboard shortcuts and the Sortable lifecycle.
  Each successful drop commits through the same pure model as keyboard movement.
- [Scoped styles](../../assets/scss/form-builder.scss) use the existing Warm
  Precision variables. Four-column rows remain visible in the narrow editing
  canvas; this is not a frontend responsive-layout implementation.

SortableJS 1.15.7 is pinned as a build dependency and bundled locally. The default
module includes autoscrolling. build.js writes its MIT notice to
build/licenses/sortablejs.txt. No CDN or extra WordPress plugin is involved.

Sortable handles activation, delay/touch thresholds, a fallback drag preview,
scrolling and cleanup. Its source Sortables use sort:false and put:false, allowing
our adapter to resolve above/below/left/right placement without serializing
transient DOM changes. Palette sources use pull:clone; the new field instance is
created only after a valid drop. The empty board is also registered as a Sortable
surface so drag-over/click cleanup behaves consistently before rows exist.
No vendor code or private Sortable API is modified/called.

The adapter uses fallback dragging for mouse and touch. Escape/window blur marks
the operation cancelled and ends the drag through its normal mouseup event path.
Touch cancellation is handled before the library's completion callback. A fresh
activation is distinguished from the click left over from a drag. Rendering waits
until Sortable has completed cleanup before destroying/recreating row instances.
The document remains browser-only, with editor state separate from form data.

## Verification and next review

```sh
npm run test:drag
npm run build

PLAYWRIGHT_MODULE=/absolute/path/to/playwright \
CHROME_EXECUTABLE=/absolute/path/to/Chrome \
node tests/browser/drag-prototype.cjs
```

Browser acceptance requires the private temporary administrator session described
in [test instructions](../../tests/README.md). Its tests perform real mouse
movements and Chromium-emulated touch events, plus keyboard and full-window layout checks.
The pure model tests exercise rejected operations, stable identities and defaults,
full-row reordering, row cleanup and previous-state preservation for Undo.

See the [dated acceptance report](</Users/Fitoussi/Documents/ChatGPT/WPGEO Development/logical-forms-planning/builder-polish-2026-10-27/REPORT.md>)
for results and source/site preservation. Physical iOS/Android devices, Safari and
Firefox have not been accepted by this prototype. Review the actual feel and drop
zones before committing to SortableJS for the full builder. Production form/API
persistence and full field options remain separately scoped subsequent work.
