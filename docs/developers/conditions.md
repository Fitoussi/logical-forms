# Conditional field logic

[Date and Time](date-time.md) add typed before/after comparisons using canonical
rule operands. Their public source metadata includes display format so live
values normalize before blur. Existing All/Any/dependency rules remain shared.

[Static visibility](visibility.md) is separate: Hidden fields remain condition
sources while applicable. Internal fields are not browser sources/targets; saved
rules remain, their source references are unavailable, and private metadata and
operands are omitted from the public manifest. Internal server values still
process. The applicability map is not the configured presentation mode.

The first milestone supports field Show/Hide with one All/Any group. Builder
cards remain visible with an indicator. Preview and frontend forms apply rules
locally; editing rules does not request PHP rendering. [Actions](actions.md#conditional-actions-and-confirmation-priority)
now reuse the typed matcher for confirmation selection and independent task
eligibility, with a predicate rather than a Show/Hide effect. Page and Next-button
conditions remain separate consumers; nested Boolean groups remain later work.

Section membership adds an implicit dependency on the container. A public child
is applicable only when both its Section and its own rule group are applicable.
Parent/descendant cycles, including indirect cycles, fail validation. Internal
values retain server-owned behavior and are omitted from the public manifest.
See [Section groups](section-groups.md).

New builder rules start at **Choose a field**. An otherwise eligible source
appears disabled with a reason when selecting it would create a cycle. This
includes a Section's own fields and indirect dependencies through another
rule, Section or page. The picker uses the same dependencies as draft
validation, and the server checks the saved configuration.

## Repeater row conditions

Repeater children support the same Show/Hide and All/Any editor. Sources can be
ordinary form fields or siblings in that same Repeater. A rule against a sibling
always reads the current row. An ordinary form source is shared by all rows;
changing it reevaluates every row. Condition chains and mixed row/form groups use
the existing typed matcher and dependency order. Self references, cycles and
references to another Repeater are rejected. Ordinary targets, pages, Next and
Submit buttons, and actions cannot implicitly select a repeated source row.
Calculated Numbers remain unavailable as condition sources.

New submissions omit inactive child values and their indexes, bypass required
and numeric validation for them, and ignore supplied inactive candidates. Entry
editing retains an inactive child's previously saved value under the same row ID,
ignores attempted replacements while it is inactive, and validates it normally if
reactivated. A new row has no saved inactive answers to restore. Removing a row
removes its values and projections. Active invalid fields still fail Save on the
exact row; failed saves leave the existing entry unchanged.

The same runtime serves new submissions, Preview, owner editing and the Pro
dashboard editor. Browser hiding clears drafts on new submissions and retains
them during entry editing; hidden controls are disabled and no longer required.
PHP independently resolves the same applicability for native requests and partial
entry updates, including an ordinary-field-only patch that activates a required
child. Calculated row results and outside sums use active values only.

`Conditions::resolve()` keeps its ordinary `visibility` and `field_values` maps
and additionally returns `rows[repeater_id][row_id]`, each with its own
`visibility` and normalized active `field_values`. These are evaluation metadata,
not stored entry properties. The public manifest marks child metadata with
`repeater_id`. It still omits Internal operands. Row identities are unchanged.

PHP source-value, match and visibility filters receive `repeater_id`, `row_id`
and `row_path` in their existing context argument when evaluating a row. Browser
source/match/visibility filters receive `repeaterId`, `rowId` and `rowPath`.
`logicalforms:field.visibility_changed` adds these identities for repeated targets,
and `logicalforms:conditions.evaluated` includes a `rows` visibility map alongside
ordinary field visibility. No collection quantifiers or cross-Repeater joins are
introduced.

## Stored configuration and API

Form document schema **5** stores `conditional_logic` beside each field's type
and settings. Database structure remains **5**, with the same four tables and
unchanged entry/index formats. Numeric field IDs remain the outer field-map keys.

```php
$logic = [
	'enabled'  => true,
	'action'   => 'show',
	'relation' => 'all',
	'rules'    => [
		[
			'field'    => 8,
			'input'    => '',
			'operator' => 'is',
			'value'    => 'business',
		],
	],
];
$saved = \LogicalForms\API::update_field(
	$form_id,
	$company_field_id,
	[ 'conditional_logic' => $logic ],
	$expected_version
);
```

The existing Field API, full form API and builder Save share configuration
validation and current permissions/versions. A condition patch replaces the
whole group. Sources use a numeric `field` ID and optional stable `input` name,
such as `first` or `country`. Choice operands are saved values, not labels or
choice positions. Decimal operands are strings. Empty operators use `value: ''`.

Disabled groups preserve their configured rules. Turning off a group in the
editor discards rows without a source. New fields have disabled Show/All with
no rules. Enabled groups require complete rows. Incompatible operators, malformed
values, self-dependencies and cycles fail Save. Missing fields, disabled inputs
and removed choices are retained/marked unavailable and never match a rule.
They do not add deletion dialogs or block unrelated saves. A nonmatching Hide
group leaves its target visible. Acyclic chains are evaluated in dependency order,
independently of field placement. Rules against inactive or invalid sources are
nonmatching, including negative/empty operators.

The unreleased local dataset was converted once from the empty `visible_when`
placeholder to this group, advancing document/edit versions while preserving all
other configuration and entries. There is no runtime old-key adapter or migration
chain. The unused old key is not an alternative API contract.

## Operators and source values

- Text/Paragraph/Email and text Name/Address inputs: `is`, `is_not`, `contains`,
  `not_contains`, `starts_with`, `ends_with`, `is_empty`, `is_not_empty`.
- Dropdown/Radio/Country: `is`, `is_not`, `is_empty`, `is_not_empty`.
- Checkboxes/Multi-select: the same operators; `is` means membership and `is_not`
  means absence of that specific choice. Other selected choices do not turn a
  negative rule into a match.
- Number: `is`, `is_not`, `greater`, `greater_or_equal`, `less`, `less_or_equal`,
  `is_empty`, `is_not_empty`. Compare exact decimal strings, including zero and
  the existing 35-integer/30-fractional-digit capacity. Blank/invalid values do
  not match ordinary numeric comparisons, including inequality.
- Whole Name/Address: emptiness only. Use a named enabled input for other rules.

Text uses fixed Unicode 15.1 default case folding without accent removal or
locale collation. Choice identities remain exact and case-sensitive. PHP and JS
share the bundled map, with its notice in `licenses/condition-case-fold.txt`.
The browser mirrors core plain-text/paragraph normalization; custom provider or
WordPress sanitization filters must supply corresponding browser source adapters.
Rules never query SQL indexes or compare rendered HTML/merge-tag output.

Configured Field methods:

- `get_conditional_logic()` returns the native group.
- `get_condition_inputs()` returns input-name-keyed metadata. Empty name means
  the whole field. Each input provides `label`, `type` and optional `choices`
  (`label`/`value` pairs) and `normalization` (`none`, `text`, `textarea`, `trim`, `url`).
- `get_condition_value($normalized_value, $input = '')` adapts a supplied value;
  it never fetches an entry or another field.

Custom fields override these methods where needed. Their ordinary Field
normalization/validation still owns saved values. Arbitrary JSON objects are not
automatically converted into comparison strings.

`$form->get_field_visibility($field_values)` returns an ID-keyed bool map or
WP_Error. `Conditions::resolve($fields, $values, $form)` additionally returns
normalized active candidates for internal submission preparation.
`Conditions::matches($group, $available_values, $configured_fields, $form)` returns
the group match; its consumer owns the effect. Supply only available sources.
These evaluation methods do not authorize reads, save values or dispatch Actions.

## Submission and entry API boundary

Submissions resolve visibility before field validation. Each active provider is
normalized once; the same candidate supplies rules and normal processing.
Conditionally inactive values skip required/provider validation and are excluded from accepted
entry JSON, query projections and downstream merge tags/notification values.
Known-ID, native-shape and payload guards still apply. PHP independently evaluates
the submitted values and never trusts a browser visibility flag.

The raw attempt fingerprint and accepted-replay path precede conditional pruning.
Current form versions, entry/index/task transactions and retry deduplication stay
unchanged. This milestone does not add Action condition planning or worker logic.

**Direct entry CRUD keeps its explicit-data contract:** create validates all
configured fields, including required fields that could be hidden in a browser.
Partial update validates supplied fields and retains untouched values. It does
not silently prune values or simulate a frontend submission. Changing form
conditions does not hide historical entry values or delete data. The existing
confirmed field-deletion cleanup remains separate.

## Frontend behavior

Only forms with enabled field/page, Next-button or Submit-button logic enqueue the condition
runtime. `data-conditions` is an empty activation marker, not a JSON payload.
Renderer collects public configuration by numeric form ID and localizes one
`window.logicalFormsConditions` map through `wp_localize_script()` immediately
before the shared footer scripts print. It is attached to the frontend handle so
page navigation can read it before the conditions bundle initializes.

`logicalFormsConditions[formId]` contains `fields`, `rows` and optional `pages`:

- `fields` retains public field identities, hook-context labels, input types,
  normalization/format metadata and enabled conditional groups. Default page/group
  membership, visible mode, false display-only flags and disabled groups are
  omitted. JS restores those defaults per actual form instance.
- Input captions and choice labels/artwork are not comparison data. Choices carry
  only their saved values; empty choice collections are omitted. Other provider
  input metadata remains available. Internal fields and their private operands
  remain excluded.
- `rows` contains field-ID lists only, without saved row IDs or grid spans.
- `pages`, when present, maps page IDs to enabled public Next-button groups.
  Page-exclusion groups remain on their Page Break field records.

Different forms have separate map entries, even when their field IDs overlap.
Repeated copies share one immutable configuration entry and clone their mutable
metadata; values, callbacks and visibility stay scoped to each actual root.
Private Actions, entries and saved values are never exported. Existing browser
APIs/hooks and PHP submission validation are unchanged. Initialization waits for
ordinary enhancements before hiding/clearing controls. No per-edit/evaluation
AJAX requests, inline grid styles or extra wrappers are added.

Hiding clears native/enhanced values, disables controls, removes their active
errors and handles focus. Showing restores original required/disabled states but
does not reapply defaults or old selections. Explicit row starts transfer to the
next displayed field in that row; saved widths remain unchanged. Without JS,
public fields with conditions render, while PHP enforces applicability. Static
Hidden controls stay hidden and Internal fields remain absent in either case.

## Builder editor

Select Submit on the builder canvas to edit its conditional logic in the shared
modal. The group is saved at `definition.settings.submit_button_logic`, with
the same `enabled`, `action`, `relation` and `rules` structure as field logic.
Sources can come from any page and from applicable Section children. Submit is
a terminal consumer, so its rules add no field visibility dependencies.

The renderer exposes the sanitized group as `manifest.submit`. The browser
evaluates it after field applicability, and hides the Submit button when the
group excludes it. Pagination separately controls when the final action row is
shown. Previous and Next retain their own rules.

PHP checks the group against applicable source values during complete browser
submission preparation. A failing group returns `logical_forms_submit_unavailable`
with status 422 before creating an entry or running configured actions. Page
validation and direct entry management retain their existing contracts. With
JavaScript disabled, Submit remains available and PHP checks its conditions on
POST. Accepted retries retain the normal replay behavior.

Conditional logic is a settings trigger beneath the ordinary field option groups,
with the shared settings icon and Disabled / Enabled · N rules summary. It opens
a native modal instead of an inline disclosure. Opening it is presentation-only;
Close, Done and Escape keep the current local draft. Save form persists changes;
Undo remains available after closing. Internal fields keep their existing hidden
editor behavior.

`Admin/ConditionsEditor` renders `templates/admin/conditions-editor.php`:
the trigger, dialog shell, enable checkbox, Show/Hide and All/Any controls, headings
and help text. `logical_forms_conditions_editor_html($html, $field_id, $group)`
filters the fixed escaped markup; retain the `data-condition-*` bindings. Initial
PHP output reflects the configured group; JS hydrates the latest unsaved group.

`assets/js/_conditions-editor.js` binds those PHP controls and generates repeatable
rule rows and their live source/operator/value options. Row updates leave fixed
controls and PHP presentation changes intact. Desktop rows align Field, Comparison
and Value in three columns with equal 40px controls; +/- actions occupy their own
compact column. Narrow layouts stack the source above comparison/value controls.
Operators that need no value keep an empty value column without a dummy input.
The body scrolls independently while header/Close and footer/Done remain available.

Editing is local, with no automatic REST rendering. Missing-source/choice warnings,
provider operators, native string operands, cancellation, enabling/disabling and
automatic disabling after removal of the final rule retain their existing flow.
Cleanup removes the mounted editor's handlers and closes its top-layer dialog
before field switching, Undo or another panel render replaces that editor.
The storage contract, PHP/browser evaluator and public frontend are unchanged.

## JavaScript APIs and hooks

Builder: `builder.setConditionalLogic(fieldId, group)` uses existing history,
cancellation and Save. `getField()`/`getForm()` snapshots include the group.
`conditions.before_change` is synchronously cancelable; `conditions.changed` is
observational, including Undo changes. Details include builder/form/field IDs,
previous/new group and source. Existing field lifecycle hooks also fire.

Frontend: `formElement.logicalFormsConditions` exposes:

- `refresh()` to recompute after a dynamic integration changes native values.
- `getVisibility()` for a detached map.
- `matches(group)` evaluates a condition group against the latest applicable
  normalized source values and the same source/match filters. It does not change
  field visibility. Pagination uses this for independent Next-button rules; see
  [multi-page forms](multi-page.md).
- `addFilter(name, callback)` returning an unsubscribe function. Supported names
  are `source_value`, `match`, `field_visibility`; callbacks run synchronously.

PHP filters and their argument order:

| PHP hook | Arguments |
| --- | --- |
| `logical_forms_condition_source_value` | value, rule, configured source Field, form array, context |
| `logical_forms_condition_match` | bool match, rule, source value, configured source Field, form array, context |
| `logical_forms_field_visibility` | bool visible, configured target Field, form array, context |
| `logical_forms_condition_operators` | operator catalog keyed by stable operator name |

The JS `source_value` callback receives value/rule/source metadata/context/form
element. `match` receives bool/rule/value/source metadata/context/form element.
`field_visibility` receives bool/target metadata/context/form element. PHP input
contexts carry source input metadata; visibility context carries `field_id`
(JS: `fieldId`). Core matched/unavailable-source behavior precedes match hooks.
Implement corresponding PHP and JS adapters for behavior that must agree.

Custom operator declarations provide `label`, supported input `types` and a bool
`value` indicating whether an operand control is needed. Builder exports the
declarations; paired match callbacks implement behavior. Undeclared operators
fail configuration validation. No executable expression is loaded from settings.

Bubbling, noncancelable frontend events on the actual root:
`logicalforms:conditions.ready`, `logicalforms:field.visibility_changed`,
`logicalforms:conditions.evaluated`, and `logicalforms:conditions.error`.
Details identify the form element/ID and initial/change reason; visibility changes
also identify field ID and bool state. Ready includes the facade; evaluated
includes a detached visibility map. These events do not grant permissions.
