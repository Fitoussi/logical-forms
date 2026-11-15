# Multi-page forms

With Logical Forms Pro active, add **Page Break** from Layout & Content between
main rows. Each break configures the page following it. It occupies its own
full-width row and cannot enter a Section.
Sections retain independent child fields. Deleting a break merges adjacent pages
and preserves every following field and saved value. A Page Break at the end
can create a final page with just its title and the Previous and Submit buttons.
The first page and pages between consecutive breaks still need content.

Deactivating Pro retains saved Page Breaks and Review Answers fields and their
settings. Available fields render and submit together in Free.

Add **Review Answers** from Layout & Content as a full-width main row. It creates
a page at its position unless it already opens a page. Multiple reviews can cover
answers since the previous review or all preceding answers. **Exclude fields**
applies to each review separately and leaves submitted values intact.
**Show unanswered fields** is on by default and marks visible, unanswered
fields in that review as **Left blank**. Answers are grouped by their original
step. **Edit** opens that step, and **Return to review** checks the edited and
intervening steps before returning to the same review. If a newly shown field
needs attention, the form opens its step first.

The fixed first-page builder header is the single editor for form-owned pagination
controls: first-page title, None/Bar/Steps
progress, page-title visibility, default Next/Previous text and navigation alignment.
Individual breaks override their following page's title, Previous text and CSS
classes. Their Next text and rules apply to the button **before** the break.
Final Submit retains its existing configuration. Single-page forms keep ordinary
rendering; the pagination settings block is optional when unused.

First and following page titles are optional. A blank title produces no visible
page heading; the heading remains available to assistive technology as “Page 1”,
“Page 2”, and so on. Steps progress displays a number when its title is blank.

## APIs and storage

```php
$form = \LogicalForms\API::get_form_object( $form_id );
if ( ! is_wp_error( $form ) ) {
	$pages = $form->get_pages();
	$first = $form->get_page( 0 );
	$page_id = $form->get_field_page( 41 );
}
```

The implicit first page has derived ID `0`. Subsequent pages use the Page Break
or Review Answers field ID that created the boundary. A page with a review also
has a `review_id`. The review field key is `review_answers`. Its settings are
`review_scope` (`since_previous` or `all_previous`), `show_unanswered_fields`
(boolean, default `true`), and `excluded_fields` (a list of field IDs as strings).
Display numbers change with order. Records contain `id`, `number`,
`title`, `rows`, `field_ids` (including Section descendants), `next_label`,
`previous_label`, `css_class` and `next_button_logic`. Unknown lookups return `WP_Error`.
`Forms\Pages` derives this configuration without another repository or Page object.

Use existing versioned Field CRUD/move APIs for breaks. Insert before an existing
row with `['kind' => 'row', 'before' => $row_id]`. Use
`API::update_form_settings( $id, ['settings' => ['pagination' => $settings]], $version )`
for pagination. The optional `definition.settings.pagination` block contains
`first_page_title`, `progress` (`none`, `bar`, `steps`), `show_page_titles`,
`next_label`, `previous_label` and `button_alignment` (`left`, `center`, `right`,
`split`). There is no separate first-page Next condition in this block. PHP expects
native booleans. Builder Save retains the existing authenticated REST permissions,
nonce, identity and held-version checks. There is no duplicate Settings → Pagination
page or native pagination POST command. General Settings saves preserve this block.

There is no new table, page entry or stored navigation cursor. Input names, IDs,
canonical values and indexes remain unchanged. Breaks are display-only and create
no entry/index values. Entry APIs do not require callers to simulate page visits.

## Navigation and validation

All pages' real controls render once in the same form. Page wrappers use predictable
`logical-forms-FORM_ID-page-PAGE_ID` IDs. Ordinary navigation does not clone,
replace or detach controls. State/lookups are scoped to the actual form element;
repeated copies retain the existing caveat about duplicate predictable DOM IDs.

- General → Submission selects AJAX (default), Page reload or JS navigation.
  AJAX uses REST for Next and final Submit; Page reload uses native POST for both.
  JS navigation keeps Next/Previous local, then uses native POST at final Submit.
  Visiting a review uses the existing PHP navigation request in all modes so
  the current summary can use the server's field formatters and calculations.
  Without JavaScript all three selections use PHP-backed native POST pagination.
- Next runs current-page shared, email-confirmation, upload and temporal JS checks,
  then, in AJAX/Page reload modes, PHP Field/provider validation, email confirmation
  and No duplicates for that page. Future pages' required values are not validated
  yet. JS navigation performs local checks only: No duplicates and PHP-only provider
  rules are deferred to final Submit. Page-validation PHP hooks do not fire during
  local page changes. Previous retains values without ordinary validation;
  AJAX and JS-navigation Previous are local.
- Final Submit validates all applicable fields, reveals the earliest invalid page
  and focuses its control. PHP errors after POST reopen the applicable error page.
- Final PHP validation always checks all applicable fields again, under the
  existing final-write uniqueness/concurrency guards. A previous successful Next
  is not a saved approval. Only final acceptance creates an entry or runs Actions.
- PHP feedback groups errors by page, opens the first eligible error page and
  marks affected progress steps. Error targets reveal/focus the control locally
  with JS; without JS they POST a review-page request with all entered values.
  Correcting one page retains outstanding errors on other pages.
- Navigation only changes a wrapper's `hidden` state. Offscreen controls retain
  enabled state and values for cross-page integrations.
- Page conditions use earlier-page sources. Conditional exclusion separately
  clears/disables public descendants, and PHP recomputes applicability. Internal
  values retain their existing protected contract.
- Ineligible or empty public pages are skipped; progress counts eligible steps,
  and Submit moves to the last eligible page. If all pages lack visible content,
  the first remains a submission surface.
- Without JS, the same pages and Next/Previous controls work through native POST.
  Every real field remains mounted in the returned form, including offscreen
  controls; PHP restores entered values, email confirmations and staged uploads.

`Submissions/Navigation` is the shared coordinator used by `Frontend/Controller`
(native POST) and `Http/SubmissionsController` (REST). It delegates page checks to
`Submissions::validate_page()` and final acceptance to the existing `submit()`.
`Entries/FieldValues` scopes validation while keeping the whole form's condition
context available. No separate page table, draft entry or completed-page flag is
created. Refresh does not durably save unfinished input. Save and Continue Later,
URL history and ordinary clickable progress shortcuts remain deferred.

The host/browser-bound attempt keeps only outstanding **error feedback** in a
transient until the signed request expires (two hours). It contains field IDs,
messages and the form ID, never submitted values or credentials. This is not an
approval cache; each server-backed Next and every final Submit validates again. Final acceptance
deletes this feedback. Native final message confirmations retain their existing
POST/Redirect/GET receipt; redirects retain their configured destination.

### Browser request envelope

Both server transports use one `logical_forms` body. JS navigation uses this same
native envelope at final Submit. Signed metadata is flat alongside
the browser-only page operation and the existing nested field containers:

```text
logical_forms[form_id] = 620
logical_forms[version] = 12
logical_forms[attempt] = <browser-bound attempt>
logical_forms[expires] = <expiry>
logical_forms[token] = <signature>
logical_forms[website] = <honeypot, when enabled>
logical_forms[page] = 2
logical_forms[intent] = next | previous | submit
logical_forms[fields][5] = Ada
logical_forms[confirmations][6] = ada@example.com
logical_forms[uploads][9][] = 123
logical_forms[remove_uploads][9][] = 124
logical_forms[complete] = <signature>
```

`page` is the 1-based source display number, separate from stable Page Break IDs.
`review_page` is used by server-rendered error-target buttons instead of `intent`;
PHP permits only an eligible page with outstanding errors for this attempt.
The JavaScript page API can include `target_page` on a Previous request to return
directly to an earlier eligible page; forward targets are rejected.
Browser credentials remain required. The old `lforms[...]` HTTP envelope is
removed; this unreleased plugin has no permanent compatibility adapter.

REST `POST /logical-forms/v1/forms/{id}/submissions` accepts multipart/FormData or
the equivalent JSON envelope. The URL's form ID must match signed body metadata.
Cookie-authenticated visitors also send the localized WordPress REST nonce.
Responses include `accepted`, `navigated`, `page`, `eligible_pages`, `errors`,
`error_html` and a safe `message`; accepted responses include a confirmation and
PHP-rendered confirmation HTML. No entry IDs or submitted values are returned.
An HTTP 200 navigation response can retain outstanding errors on another page.
Validation uses 422, stale/conflicting attempts 409, bad operation arguments 400,
and invalid browser credentials 403. A failed/uncertain AJAX request restores the
controls and keeps the same values/attempt; it does not automatically resubmit
through another transport.

### Page-validation hooks

- `logical_forms_page_values( $values, $form, $context )` and its `_FORM_ID`
  variation receive complete values before scoped validation.
- `logical_forms_page_validation( $result, $page_values, $form, $context )` and
  its `_FORM_ID` variation run after successful current-page field/unique checks.
  Return `true` or `WP_Error`; use `field_id` on each error code's data to assign
  it to a field, as with final submission validation.
- Existing `logical_forms_field_validation` hooks run for the scoped applicable
  fields, with `operation: page_validate`, `scope: page`, `page`, `page_id` and
  `field_ids` in context. Final submission-value/validation/acceptance hooks stay
  final-only. Put a rule needed at both stages in Field validation or register it
  explicitly for both page and final validation.
- `logicalforms:submission.beforeRequest` is cancelable; `submission.response`
  and `submission.error` report transport outcomes on the actual form element.
  Details include `intent` and `form`; response includes safe server feedback.

## Next button conditional logic

Page conditions and Next button conditions have separate settings triggers. Page
conditions exclude a page; Next conditions only show or hide its Next button.
They do not exclude pages, clear values, disable controls or replace validation.
Previous remains available and the last eligible page retains Submit.

Configure every Next rule on the Page Break **after** that button. The first
Page Break controls page 1's Next, the second controls page 2's Next, and so on.
The fixed builder header contains shared pagination controls only. The rule editor
offers public fields before the break, including
the page ending there; enabled rules cannot reference fields after the break. Existing
typed operators, Show/Hide and All/Any matching are shared with field conditions.
Missing, deleted or Internal sources do not match, and Internal operands are not
exported into public page configuration.

Enabled Next groups are localized once in
`window.logicalFormsConditions[formId].pages[pageId]`, alongside compact field
condition metadata. Page wrappers no longer carry a `data-page-next-logic` JSON
attribute. Each actual form root clones its groups; repeated copies keep independent
navigation, values and hook state. See [conditional configuration](conditions.md#frontend-behavior).

Patch the closing boundary field's `settings.next_button_logic` through
`API::update_field()`, using its current form version and a native associative
array. Derived page records expose that closing boundary's group as
`next_button_logic`. The last page has no closing break and no Next rule:

```php
$group = [
	'enabled'  => true,
	'action'   => 'show',
	'relation' => 'all',
	'rules'    => [
		[
			'field'    => 12,
			'input'    => '',
			'operator' => 'is',
			'value'    => 'yes',
		],
	],
];
```

Rules default to disabled. PHP enforces them when handling Next. Without JS the
button stays available to submit freshly entered gate values for that check;
JavaScript also hides the button immediately when its rule does not match.
This is navigation behavior, not a server authorization or final acceptance rule.
Direct Entry API calls and no-JS final submission
still use ordinary PHP applicability/Required/type validation without requiring a
history of page visits. No new table, stored cursor or migration is needed.

## Hooks

PHP filters:

- `logical_forms_page_attributes( $attributes, $page, $form, $context )`
- `logical_forms_page_html( $html, $page, $form, $context )`
- `logical_forms_pagination_html( $html, $pages, $form, $context )`; context includes
  pagination `settings`.
- `logical_forms_page_visibility( $eligible, $page, $form, $context )`; server
  policies need a paired JS condition filter for immediate UI correspondence.

Field-render context includes derived `page_id`. Existing field, condition,
builder, settings, submission and Action hooks remain in use.

`formElement.logicalFormsPages` exposes `getPages()`, `getCurrentPage()`,
`getEligiblePages()`, `getFieldPage( id )`, `next()`, `previous()`, `goTo( pageId )`,
`revealField( fieldId )`, `canAdvance( pageId )` and `refresh()`. `canAdvance` defaults
to the current page and reports its Next-rule permission, independent of whether
another eligible page exists. `next()` and forward `goTo()` enforce those rules.
Forward `goTo` also validates intervening pages;
backward movement does not. `revealField` explicitly reveals an error/integration
target; final acceptance always validates independently.
`next()` returns a Promise for server-backed requests; await it before reading the
result. `goTo()` is asynchronous. A reload navigation unloads the current script
context rather than resolving an entire series of forward page requests.

Bubbling native events on the actual root are `logicalforms:pages.ready`,
`logicalforms:page.beforeChange` (cancelable), `logicalforms:page.changed` (after a
layout frame), `logicalforms:pages.evaluated` and `logicalforms:page.validationFailed`.
`logicalforms:page.next_visibility_changed` identifies a page and the resulting
Next-button `visible` boolean, including initial evaluation.
Payloads include `element`, `formId`, `pageId`, `pageElement`, eligible `position`
and `total`; changes include `previousPageId` and `reason`. Error/conditional
relocation cannot be vetoed into an invalid state. Widgets can resize on
`page.changed` while retaining their original cross-page relationships.

The internal `logicalforms:validate` event coordinates validators using `scope`
and a mutable `invalid` control list. New builder events include
`pagination.updated` and `next_button_logic.updated` (boundary `fieldId`, preceding
`pageId` and detached `group`);
`options.rendered` identifies `component: 'pagination'`.

Acceptance: `tests/integration/multi-page.php` (owned setup/checks/delete/cleanup)
and `tests/browser/multi-page.cjs`. Next-specific coverage is in
`tests/integration/next-button.php` and `tests/browser/next-button.cjs`. See the maintained
[report](</Users/Fitoussi/Documents/ChatGPT/WPGEO Development/logical-forms-planning/multi-page-2026-10-31/REPORT.md>).
Focused single-editor acceptance is in `tests/browser/pagination-editor.cjs` and
`tests/integration/pagination-editor.php`, using the disposable navigation fixtures.
