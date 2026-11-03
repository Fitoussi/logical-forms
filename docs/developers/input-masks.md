# Text input masks

Text exposes **Input mask** first in Advanced: None, US ZIP code, US ZIP + 4,
SSN, Product code and Custom. Only Custom shows the pattern textbox. Presets
write the same `input_mask` string; the selector is not a second saved setting.
None saves an empty string. PHP owns the fixed interface, and edits/Undo stay
local until the ordinary versioned Save.

A mask owns the accepted length. Minimum/Maximum characters are hidden and
inactive while a mask is configured, in PHP and JS. Their saved values remain
intact and resume when the mask is removed. Dormant bounds do not prevent saving
a masked field; removing its mask revalidates the retained bounds/default.
Required and custom Required/invalid messages remain independent.

## Patterns

| Syntax | Meaning |
| --- | --- |
| `9` | ASCII digit |
| `a` | ASCII letter, either case |
| `*` | ASCII letter or digit |
| Other characters | Exact literals |
| Backslash | Escape the next character, including a token or bracket |
| `[…]` | One optional trailing group, absent or complete |

`99999[-9999]` accepts `01234` and `01234-5678`, not `01234-56`.
`aa-9999` accepts `aB-0012`. A nonempty pattern needs an editable required
position; nested/empty/multiple optional groups and dangling escapes are invalid.
Regex, alternatives, repetitions, aliases and case conversion are not supported.
A mask checks format, not real-world validity; SSN is a formatting preset.

## Field lifecycle and storage

`Text::supports_input_mask()` explicitly opts in Text; its formatted subclasses
and Paragraph do not inherit masks. An extension with a compatible text control
may override this method. `Fields\Support\InputMask` supplies presets and compiles
literal/token positions. PHP and `_input-mask.js` check the same positions,
including whole optional endings rather than the vendor's `isComplete` result.

The normal configured Field lifecycle validates settings/defaults, normalizes
values and applies Required/provider validation and existing hooks. Errors use
`logical_forms_input_mask`; custom invalid text retains that code. Save, field
APIs and Entry create/update retain existing permission and version checks.

Store one formatted scalar string and ordinary text index. Leading zeros, case
and punctuation remain significant to searches, conditions and merge tags. No
raw hidden duplicate, structured value or database change is introduced. Changing
the mask never rewrites historical entries. Internal fields keep server defaults;
inactive conditional fields keep the existing omission/clear behavior.

## Browser and no-JS behavior

The conditional `input-mask.min.js` bundle owns pinned IMask 7.6.1, with its MIT
notice in `build/licenses/imask.txt`. It is enqueued only for rendered masked
inputs, deduplicated by WordPress and loaded before conditional logic.
Each native control retains its name, ID, placeholder and accessible format hint.
Numeric-only editable positions request a numeric keyboard.

Typing inserts literals and uses the vendor's caret/selection handling. Valid raw
or formatted paste/autofill is formatted. A bulk edit that would lose, change or
truncate supplied characters stays raw for correction and rejection; incomplete
content is not silently cleared on blur. Initial shared feedback is quiet until
Submit, then updates as values are corrected. Vendor notifications are deferred
until its edit transaction finishes; invalid edits continue bubbling to conditions.

Without JS, or through the Entry API, callers supply the formatted string shown
in the example. PHP does not guess/reformat it. Invalid input is redisplayed.
Client behavior cannot reproduce arbitrary PHP extension validators.

The inert builder updates its format hint locally. Saved Preview is interactive.
`initializeMasks(root)` initializes a scoped rendered subtree. Dispatch bubbling
`logicalforms:input-mask:initialize` on a new subtree to mount controls, and
`logicalforms:input-mask:destroy` on an input before discarding it. Initialization
is idempotent; reset and condition clearing synchronize widget state.

## Extensions

`logical_forms_input_masks( $presets, $field )` filters the shortcut map. Each item
has `label` and `pattern`, using the supported grammar. Presets extend the UI,
not the parser. Existing field validation, attributes, markup and builder hooks
remain available. No new mask registry or settings schema is needed.

## Verification

Run `tests/integration/input-mask.php` in WordPress, then
`node tests/js/input-mask.cjs`. The PHP fixture exports parity vectors and markup
under `.cache/input-mask/`; no saved forms are changed by that pair.
`input-mask-storage.php` and `tests/http/input-mask.py` cover owned disposable
fixtures, API versions, actual JS-disabled POSTs and cleanup. See the acceptance
report for browser coverage and the automation-session Save limitation.
