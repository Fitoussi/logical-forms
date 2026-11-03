# Section groups

Section extends the shared abstract `Fields\Group` class. A Group declares
`supports_children(): true` and `is_full_row(): true`; its derived definition
exports `supports_children` and `full_row` for the builder. Group is not a second
palette item. Field's existing `is_group()` still means semantic fieldset/legend
markup for Compound/choice fields, not layout ownership.

## Layout and values

Form document schema **5** retains the flat `definition.fields[ID]` catalog.
`layout.rows` contains main rows; `layout.groups[SECTION_ID].rows` contains
ordinary child rows. Each field appears exactly once, and row IDs are unique
across all collections. A Section appears alone in a main row with span 12.
Children retain the existing 3–12 column widths and up to four fields per row.
The first milestone permits one level of Sections, without nested containers.

```json
{
  "rows": [{"id":"r_section","fields":[10],"spans":{"10":12}}],
  "groups": {
    "10": {"rows":[{"id":"r_children","fields":[11,12],"spans":{"11":6,"12":6}}]}
  }
}
```

An empty Section has `{"rows":[]}`. Empty groups/fields maps encode as objects.
There is no duplicate parent property on each field and no new database table.
Children retain `logical_forms[fields][ID]`, predictable form/field HTML IDs,
flat entry values/index rows and normal merge tags. Section stores no value.
Ordinary Name/Address compound values remain independent of layout containment.

## PHP APIs and rendering

Existing `API::add_field()` placement accepts a numeric `group` on row targets:

```php
$placement = [
	'kind'   => 'row',
	'before' => null,
	'group'  => $section_id,
];
$result = \LogicalForms\API::move_field(
	$form_id,
	$field_id,
	$placement,
	$expected_version
);
```

Omit `group` (or pass null) for a main row. Beside-field targets infer their
collection from the target field; an explicitly conflicting group fails.
The existing add/move/update/delete APIs reuse form permission, provider
validation, ID allocation and optimistic version checks. Moving returns the
existing `field_id` plus saved `form` response shape.

Loaded Form objects provide `get_group_layout($id)`, `get_group_fields($id)`,
`get_field_parent($id)` and `get_field_order()`. Parent null means the main
layout; missing fields/groups return WP_Error. Field objects remain configured
independent instances. `Forms\Layout` owns traversal and placements, not SQL.

The renderer walks each collection and passes the rendered children into
`Group::render_group()`. The ordinary Field render pipeline runs once for the
whole Section and once per child. Existing wrapper/markup filters receive
`group_id` in child context. Children are direct items of their Section's
`.logical-forms-fields` grid, with ordinary span/row-start classes. Heading is
optional; a nonempty heading labels the child group. No repeat-row transport,
accordion, automatic dependency repair or alternate template engine is added.

## Builder

PHP supplies initial Section/child-container markup and field options. Local
JavaScript handles dragging, grid resize previews, options and Undo. REST is used
for ordinary server ID allocation, explicit markup refresh and Save.

Drag the Section handle to move the complete group. Drag a child into/out of,
or between, Sections; empty Sections show a drop area. Sections cannot nest,
share a row or resize. Children resize using the existing shared-edge behavior,
including the live pointer preview. Keyboard row moves stay in the current
collection. All duplicates now use a new row immediately after the original;
ordinary child copies retain their parent and width.

Section duplication reserves new IDs for the Section and every child in the
existing serialized request queue, clones child rows with fresh row IDs, remaps
core condition references within the copy, and explicitly renders each remapped
field. External references remain unchanged. Only a complete validated copy
enters the draft, as one Undo step. Failure/veto leaves no partial draft; unused
ID reservations may leave normal allocation gaps.

Extensions can remap their own copied relationships synchronously:

```js
wp.hooks.addFilter(
	'logical_forms.group_duplicate_field',
	'my-extension/group-copy',
	(field, originalFieldId, fieldIdMap, builder) => field
);
```

Existing per-field before/after events run for affected children and the Section.
Payloads include `groupId`; move positions also include parent/order information.
`group.before_remove` is cancelable, and `group.removed` is observational; both
carry `groupId`, `fieldIds` (including the Section) and `source`. Any before
veto cancels the complete operation. Duplicated events include `fieldIdMap`.

## Conditions and deletion

A public child's applicability is parent applicability AND its own rule result.
The shared PHP/JS dependency walk includes parent edges, rejecting a Section that
depends on a descendant, including indirect cycles. Internal values keep their
existing server-owned semantics and are not exported to the public manifest.
Direct Entry API writes retain their explicit current-field validation contract.

Deleting a Section deletes its children too. One short warning appears before
the draft changes, with no entry counts/dependency lists. Undo restores the whole
group. Entry values and index projections are erased only by successful Save.
`API::delete_field()` performs the same cascade; callers explicitly acknowledge
affected saved values through the existing `confirm_delete_fields` option.
To keep a child, move it out before deleting its Section.

## Local development conversion

The local schema-4 forms were converted once to schema 5, adding groups maps and
turning existing Sections into empty standalone containers. No following fields
were absorbed. Fields, Actions, settings and entry/index rows were retained.
Edit versions advanced to reject stale editor/submission snapshots. This was a
one-time local operation; there is no permanent legacy reader or migration chain.
