# Number field and numeric queries

`LogicalForms\Fields\Number extends Text` uses type `number`, native value type
`string`, and projection kind `number`. The configured field owns settings and
validation; existing services own permissions, versions, writes and submissions.

## Settings and values

Number inherits label, description (stored `help`), placeholder and Required.
Additional settings are strings: `default`, `min`, `max` initially `''`, and
`step` initially `'any'`. Bounds are inclusive. Step is `any` or a positive decimal,
not a number of displayed decimal places. The step base is min when set,
otherwise default when set, otherwise zero. Min `0.2` with step `1` allows `0.2`,
`1.2`, `2.2`. Conflicting bounds/defaults and nonpositive steps fail validation.

Signed ordinary decimals are canonical strings: trimmed `0012.500` becomes `12.5`,
`.5` becomes `0.5`, `1.` becomes `1`, and negative zero becomes `0`. Zero is
nonempty. Blank stays blank unless required. Defaults apply only to fresh display,
never to missing or deliberately blank submitted values. Separators, currency,
exponents, mixed characters and nonstring API values are rejected, not stripped.
Use Text for identifiers needing leading zeroes.

Capacity is 35 integer and 30 fractional digits after normalization, matching
`DECIMAL(65,30)`. Excess precision fails without rounding. Internal `Fields\Decimal`
shares parsing, comparison and step divisibility using integer strings, without
BCMath or float conversion. Browser spinner arithmetic is not guaranteed exact
across this full capacity; enter precise large values directly.

## APIs and storage

Use existing `API::add_field()` / `update_field()` with `type => 'number'` and string
settings. `create_entry()` / `update_entry()` accept decimal strings under
`field_values[ID]`, sharing the submission validator and current version checks.
API creation still does not fire submission actions. Accepted retries keep raw
input identity: `"1"` and `"1.0"` are not interchangeable under an already used key.
Constraint edits never rewrite/revalidate old entries; reads use current labels
and saved values independently of new input bounds.

Entry JSON retains the canonical string. One derived row has empty component,
ordinal zero, kind `number`, canonical text/hash and exact numeric value. Blank
has NULL numeric value, not zero. Text rows also have NULL numeric values.
Existing transactional partial updates, trash/restore, permanent deletion and
confirmed saved-field cleanup apply to numeric rows too.

Schema 5 adds `value_number DECIMAL(65,30) DEFAULT NULL` and
`numeric_value (form_id,field_id,component(32),value_number,entry_id)` to the existing
entry-index table. No fifth table or permanent development migration was added.
One-time local additive DDL retained existing payloads and rows.

## Numeric searches

Existing `field_query` defaults to text matching, including Number's canonical
text. Select numeric semantics explicitly:

```php
$entries = \LogicalForms\API::query_entries(
	[
		'form_id'     => $form_id,
		'field_query' => [
			'clauses' => [
				[
					'field'   => $field_id,
					'type'    => 'number',
					'compare' => '>=',
					'value'   => '10.5',
				],
			],
		],
	]
);
```

Numeric operators are `=`, `!=`, `>`, `>=`, `<`, `<=`; two AND clauses express a
range. Existing OR groups, pagination and form/field/component/ordinal scopes
remain. Operands are nonempty decimal strings within capacity, independent of
current input min/max. Blanks/missing values do not match, including `!=`.
SQL casts only the bound string operand, leaving the indexed column uncast.
Extensions can emit canonical `kind => 'number'` named-component descriptors using
the same four keys; the shared boundary validates syntax/capacity. Digit-looking
Text is not automatically numeric. `case_sensitive` remains a text concern.

Admin answer search remains text-based. Numeric operator UI, sorting, aggregates,
currency, localized masks, calculations and sliders remain separate milestones.

## Rendering, builder and hooks

Native `type=number`, min/max/step, existing wrappers/layout, predictable IDs and
`logical_forms[fields][ID]` remain. `data-number-default` retains the configured
reset default. Progressive JS restores the original value attribute/step base on
error redisplay while retaining the submitted current value. Without JS the server
still authoritatively checks the configured step.

Standard settings update locally without parseFloat or per-edit REST. Cleared
bounds remove attributes; unchanged settings preserve PHP provider attributes.
REST creation/duplication, explicit refresh and versioned Save stay authoritative.
Builder controls remain disabled and unnamed.

Reuse registration, shared validation (including form/field variants), attributes,
markup and builder hooks. `{field:ID}` and Email `{all_fields}` include canonical
numbers. No Number-only hook family or formatting engine is added.

## Calculations

On the Number field that should show the result, open **Calculation** above
**Conditional Logic** and turn on **Enable calculation**. For a quote, add
Quantity and Unit price as ordinary Number fields, then add a calculated Number
named Subtotal. Use **Insert field** to search by label or ID, and use the
operator buttons to build `{field:1} * {field:2}` with your form's field IDs.
Both insert at the caret. Renaming a source leaves its reference intact.

**Validate formula** checks the current expression with PHP. It verifies syntax,
self-references and whether each directly referenced field is eligible in the
current layout, including newly added Number fields. **Save form** checks the
whole draft and detects dependency cycles before persisting changes. The live
form evaluates the formula using the applicable field values. **Done** closes
the dialog and keeps its changes in the builder.

- Formulas accept decimal constants, field references, `+`, `-`, `*`, `/`,
  parentheses and unary minus. A formula can use another calculated Number.
- Append `%` to a number, field reference or parenthesized expression to divide
  it by 100. For example, `{field:1} * 15%` gives 15% of field 1, and
  `{field:1} * (1 + 15%)` increases it by 15%. The suffix takes effect before
  binary arithmetic. The **%** button inserts it at the caret.
- Sources and results can be Visible or Hidden Number fields. Hidden controls
  keep calculating without being displayed to visitors; Hidden is a presentation
  setting, not secret storage. Internal Numbers cannot be sources or results.
  Sources must be on the same or an earlier page. Same-page visual order is
  flexible. Save and import reject missing sources, self-references and cycles.
  Inside a Repeater, references read the same row or an ordinary form Number.
  Outside a Repeater, a repeated Number reference sums all applicable rows,
  including Hidden calculated columns. Direct cross-Repeater row references
  are rejected.
- **Round to** rounds the result to 0–30 decimal places, with 2 by default.
  Ties round away from zero. Multiplication and division truncate intermediate
  values at 31 fractional places. Number capacity still limits the integer part
  to 35 digits. The stored and displayed value uses canonical decimal formatting.
- The displayed result is read-only and updates as inputs change. Default,
  dynamic population and step are inactive while calculation is enabled.
  Minimum, maximum and Required still apply to the calculated result.
- A blank, conditionally inactive or invalid ordinary source leaves the result blank.
  Zero is a valid source value. Division by zero or arithmetic overflow
  produces a validation error for the calculated field.
- A calculated Number can be shown or hidden by an ordinary condition. It
  cannot drive field, page or Next-button conditions. Use its saved value
  in confirmation and notification merge tags or action conditions.

PHP derives the result from applicable source values for page validation,
Preview, native and AJAX submissions. The browser's result is display-only.
Sending a result under that field ID cannot override the server calculation.
The verified result is a normal Number in the entry, numeric index, CSV and
`{field:ID}` merge tag.
The form renderer compiles each enabled formula once per render and passes the
same compiled instructions used for the initial PHP result to its Number input.
The owner editor retains Hidden Number operands as unnamed, read-only controls
and keeps their saved input values authoritative. Owners cannot edit those inputs
by adding forged request values. Hidden calculated children do not prevent an
otherwise supported Repeater from being edited. Both entry editors recompute
affected results through the shared entry update API, including native owner
requests without JavaScript. Conditional applicability still controls whether a
Hidden result or source contributes; changing Visibility to Hidden alone does
not deactivate a calculation.

To configure a result through the Field API, set these Number options:

```php
$settings = [
	'calculation_enabled' => true,
	'formula'             => '{field:1} * {field:2}',
	'calculation_places' => 2,
];
```

PHP entry creation also calculates the result. A versioned entry patch that
changes an operand recalculates the affected fields. An unrelated patch or
saving a new formula leaves historical results as recorded.
