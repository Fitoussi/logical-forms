# Date and Time fields

`LogicalFormsPro\Fields\Date` and `LogicalFormsPro\Fields\Time` extend the core
Text field, use the Personal palette group and
keep one numeric field ID and one scalar string value each. Date stores
`YYYY-MM-DD`; Time stores 24-hour `HH:MM`. Neither represents a timezone, UTC
instant or timestamp. Existing Field, Form, Entry and submission APIs remain the
entry points. The shared parser and calendar and clock controls live in core.
The picker assets load when the rendered form uses them.

## Input styles and component transport

Date's `input_style` is `picker` (Calendar picker, default) or `dropdowns`.
Time's is `separate` (Hour and minute, default) or `picker` (Time picker).
Picker styles always initialize their picker when JavaScript is available and
allow typing. There is no Date/Time `enhanced` setting. Dropdowns follow the
selected Date format's order. Time shows hour/minute plus AM/PM only in 12-hour mode.

Component controls submit `logical_forms[fields][ID][year|month|day]` or
`logical_forms[fields][ID][hour|minute|period]`. `normalize_value()` combines these
raw maps into the existing canonical scalar before Required, limits, provider
validation and indexing. APIs can still pass canonical strings and may also pass
the same raw component maps; returned/stored values are always strings. Entirely
blank optional groups become `''`; partial/impossible values fail and redisplay
their native selections. No duplicate hidden canonical input is needed.

`Field::accepts_input()` and `Registry::accepts_input()` describe the raw transport;
`accepts_value()` still describes normalized storage. Ordinary fields use the same
shape for both. Name/Address retain structured storage and are unaffected.
Date/Time remain Text-derived and do not adopt Compound's stored-map contract.

Both styles use a fieldset/legend with predictable form/field IDs. Picker inputs
use the `-input` suffix and an accessible name; components use `-year`, `-month`,
`-day`, `-hour`, `-minute`, `-period` suffixes and fixed translated accessible names. Repeated forms
keep the existing root-scoped behavior.

Appearance has editable Date `day_placeholder`, `month_placeholder`, `year_placeholder`
settings in compact rows beneath one Placeholders heading. Rows follow the
selected format order, including local format changes. They supply the empty
first option or the year input placeholder, defaulting to Day, Month and Year.
Date uses no separate component captions. Time has `hour_placeholder`,
`minute_placeholder`, `period_placeholder`, defaulting to Hour/Minute/AM-PM, and
optional `hour_label`, `minute_label`, `period_label`, blank by default. Time
placeholders use compact Appearance rows, while sub-labels use compact General
rows under one Sub-labels heading. These
sub-labels appear below their controls as short hints, linked through
`aria-describedby`. Fixed translated `aria-label` names identify each component
independently of its prompt, current value or optional hint.

Prompts/captions accept plain text up to 255 characters and may be blank. The
builder shows them only for native parts, with period only for 12-hour Time;
picker style instead shows the existing single Placeholder. Hide label follows
Placeholder in the shared settings order and retains its existing caption-hiding
behavior. The unreleased local Date caption keys were converted once to prompt
keys; default Time captions became blank and custom captions were preserved.
No permanent old-key adapter is retained.
Date component order and Time's AM/PM presence are derived from format, not drag.

Without explicit limits, the Date year dropdown offers the site's current year
minus 100 through plus 20. A selected default or rejected year outside the list
is retained as an option. With explicit limits, the year range uses their years,
with a missing minimum or maximum falling back to 0001 or 9999, respectively.
Ranges spanning more than 200 years use a text input with a numeric keyboard for
the year. Day and month stay dropdowns. Both year controls use the same input
name and date validation. The canonical API supports years 0001–9999 subject to
explicit field bounds.

## Settings and validation

Date formats are `Y-m-d` (default), `m/d/Y` and `d/m/Y`. Time formats are `H:i`
(default) and `g:i A`. Minimum, maximum and default settings use canonical strings
regardless of display format. Bounds are inclusive. A format change affects
display and merge output, not stored entry values.

Time's `interval` defaults to `'30'`, with allowed whole minutes 1–1440. Its
builder control is a number input with min 1, max 1440 and step 1; the settings
contract retains a string. Steps start at minimum time when configured, otherwise
midnight. Minimum `09:15` and interval `30` allow `09:15`, `09:45`, `10:15`, etc.
An off-step input fails rather than being rounded. Overnight minimum/maximum
ranges are not supported; minimum must not exceed maximum.

PHP and JavaScript share equivalent strict parsing: real calendar dates in years
0001–9999, leap years, canonical ISO or the selected slash order, and canonical
time or the selected AM/PM display. Normalization pads components. Blank optional
values remain blank. Invalid days, ambiguous unconfigured formats, 24:00, seconds,
offsets, mixed characters and incompatible native shapes fail. Defaults/settings are
validated against the same bounds and interval. Current limits do not rewrite
historical entries when they are merely displayed.

General contains input style, format, optional Time sub-labels, bounds, interval
and Required. Appearance contains main/component placeholders and shared
presentation options; Advanced contains the default and shared options.
Standard edits and Undo update inert builder previews locally, without
per-edit REST rendering. Server validation still runs on Save/submission/API use.

## Picker and typed fallback

Picker styles use locally bundled Flatpickr 4.6.13 (MIT) to enhance
the existing named text input; no alternate or hidden value transport is added.
The bundle and stylesheet enqueue only when rendered HTML needs enhancement.
Repeated forms initialize within their own roots and WordPress deduplicates assets.
WordPress month/day names and start-of-week configure the Date calendar. Other
picker text retains the library's English fallback.

Typed picker inputs remain usable when enhancement is unavailable or JavaScript
is disabled. Native parts work without JavaScript too.
Malformed or off-step input stays visible through blur, picker initialization and
PHP error redisplay. Enter submits through the form after validation. Reset restores
the configured default; conditional inactivity clears the control, picker and
owned error state. Initial editing/blur never reveals validation errors. A submit
attempt reveals failed rules; subsequent corrections clear/update them. Syntax,
Required, minimum, maximum and interval have distinct messages in JS/PHP. Live
conditions still normalize silently while editing. Reactivation does not resurrect
a discarded value. Destroyed
pickers release owned listeners and can be initialized again.

The Time adapter steps minute spinners across hours using the configured anchor,
including intervals that do not divide an hour. It does not rely on Flatpickr's
minute-wrap behavior or round typed values.

[Visibility](visibility.md) applies unchanged: Hidden retains typed public controls,
defaults and PHP validation but no picker; Internal emits no public control or
configuration. Internal submission defaults are server-owned and visitor Required
is skipped; trusted Entry API validation is unchanged. Conditional inactivity is
separate and discards values as for other fields.

## Queries, conditions and output

Entry `field_values` retains canonical strings and the existing text projection.
Use query `type => 'date'` or `type => 'time'`, with canonical nonblank operands and
operators `=`, `!=`, `>`, `>=`, `<`, `<=`. These modes restrict matching projections
to the canonical shape, excluding blanks, and compare their fixed-width strings.
There is no database timestamp conversion or new numeric/date column. Existing
query permissions, form/field constraints and pagination still apply.

Conditional sources expose `type` and display `format`; the editor uses Before/
After/On or before/On or after for Date and corresponding At labels for Time.
Rule operands are canonical. Live controls normalize their current typed value
before comparison, including before blur. PHP and JS use the same ordering and
existing dependency/applicability flow.

Entry display and merge tags use the field's current format. Direct Entry API
creation/editing retains scalar values, Required/provider validation, version
checks and permissions. Raw submission retries preserve their existing identity
checks; accepting a differently formatted equivalent is not permission to reuse
an existing submission token with a changed request.

## Extension points

The provider filters run after native parsing and limits:

- `logical_forms_date_validation( $result, $value, $field, $form )`
- `logical_forms_time_validation( $result, $value, $field, $form )`

Picker options pass through:

- `logical_forms_datepicker_options( $options, $field, $form, $context )`
- `logical_forms_timepicker_options( $options, $field, $form, $context )`

Existing Field rendering, settings, values, form and submission hooks continue to
apply. Before initialization, DOM events `logicalforms:datepicker:before-init` and
`logicalforms:timepicker:before-init` expose `element`, `form`, `formId`, `fieldId`
and mutable `options` in `detail`. Corresponding `:ready` events also expose the
picker `instance`. Extension onChange/onValueUpdate/onDestroy callbacks remain
active alongside plugin behavior. Dispatch `logicalforms:temporal:initialize` on
a root/document to initialize newly rendered controls when the bundle is present;
already initialized controls are skipped.

Separate numeric Date inputs, complete-time dropdowns, duplicate-value prevention, relative
limits, booking availability and timezone-aware scheduling remain future work.
See the original comparison for Gravity/WPForms/Formidable context and the
October 30 implementation report for acceptance evidence. Flatpickr's upstream
[options](https://flatpickr.js.org/options/) and
[localization](https://flatpickr.js.org/localization/) document the underlying widget.
