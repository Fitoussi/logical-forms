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
