# Selected-form header

`Admin/Forms/Header` owns the shared PHP identity, Build/Settings/Entries navigation,
form switcher and saved-preview link. Controllers still authorize/load their form
before rendering and supply their existing action callback. Header rendering does
not save, submit or manage forms, entries or Actions.

`render($form, $page, $actions, $section = 'general')` accepts the current settings
section explicitly. `switch_url()` builds the corresponding native destination:

- Build → another form's builder, retaining the editable name and a separate
  switcher chevron on the current builder.
- Settings → General, Appearance, Confirmations or Notifications on the other form.
  Action editors return to the destination list; no action/new-draft ID is carried.
- Entries list/detail → the destination form's clean contextual list. Entry ID,
  search, sort and pagination are not transferred between forms.

The switcher queries existing form metadata in pages of 100, without loading other
definitions. It lists active/inactive forms, excludes trash, and retains the current
authorized identity even when viewing an entry whose form is trashed. Titles and
URLs are escaped in PHP. The menu has a bounded scroll area and an All forms link
to the Forms list. This is editor navigation, not another settings control.

Fixed markup uses native `details`/`summary` and ordinary links, so it works without
JavaScript and adds no successful controls or nested forms to existing save forms.
`assets/js/form-header.js` uses jQuery only to close on outside click/focus or Escape;
Escape restores summary focus. It does not intercept links or bypass page-owned
beforeunload/dirty-state handling. Canceling navigation keeps the current draft.

`preview($id)` renders an outlined 38px eye link using the existing SVG icon map,
an accessible name and native tooltip. It opens the saved preview in a new tab with
`noopener`; it does not save a draft or alter the Appearance live iframe.

`assets/scss/form-header.scss` owns header primary actions (38px height, 4px corners),
preview sizing, 10px desktop action gaps, switcher typography/spacing and keyboard focus. Menu links are
charcoal; current form uses bold text/subtle background. Non-builder headers retain
their aligned content width; Build stays full width and retains its close X.
General, Appearance and both action editors use the same Save feedback. Global
All forms Entries retains its native chooser.

## Save feedback

`save_status($saved, $error)` and `save_button($disabled = false)` render the fixed
native markup. Page controllers provide their existing verified receipt/error;
an unavailable provider retains a disabled button. Clean pages have an empty live
status. Errors show Unsaved changes; verified success shows Changes saved.

The small `_settings-feedback.js` helper owns only presentation: dirty feedback,
decorative spinner, Saving label, busy/disabled state, a three-second verified
success message and pageshow restoration. General/Appearance, Confirmations and
Notifications keep their own validation, rich-editor synchronization, dirty
comparison, submit guards and lifecycle events. They call feedback only after
their existing guards accept the submit. A later native listener's cancellation
restores both the page flag and button. Feedback begins before native navigation
can suspend the old document. No new transport, autosave, event or save API exists.

The spinner respects reduced motion. Save remains enabled on clean pages and after
success/failure. New edits take precedence over temporary success. Action list Add
links and list-operation feedback stay unchanged. Without JS the same native POST,
receipt and error output remain usable; success stays visible without a timer.

No storage, schema, permission, save hook, frontend or Logical Profiles changes.
See `tests/browser/form-header.cjs` and `tests/integration/form-header.php` for
the focused checks, using the recorded Entries fixture setup/cleanup.
