# Shared field validation

## Site-wide Messages

**Logical Forms → Settings → Messages** provides 28 plain-text overrides in four
sidebar categories: General (Required, formats and masks), Limits, Date and Time,
and File Upload. Each category saves only its own controls, preserving the others.

The November 4 presentation pass gives each declared message group a left-hand
section heading and a consistent controls column on the right, matching General
form settings and Captcha. Page titles remain visible. Save aligns with inputs,
including while Unsaved changes is displayed. Small screens stack the section
heading above its inputs. The native form, category keys, placeholders, token
hints, error associations, guards and message values are unchanged. Limits groups
Characters / Selections / Numbers; Date and Time groups Date / Time. File Upload
omits its redundant visible section caption while retaining an accessible heading
and the same control/Save alignment.
Blank uses the
provider's existing translated fallback. The field's explicit Required/invalid
message wins, followed by a matching site message. The generic invalid message
is a fallback for format families, not a replacement for bound-specific messages.

`Messages::get( $key, $fallback, $tokens )` resolves text without changing rules,
error codes, values or validation timing. `Messages::settings_fields()` describes
the controls and supported contextual tokens: `{min}`, `{max}`, `{step}`,
`{base}`, `{format}`, and upload `{types}` / `{size}`. Only supplied tokens
are substituted literally; percent signs and unknown braces remain ordinary text.
No HTML, shortcodes, PHP or form merge tags execute. Templates are limited to
1,000 characters.

Providers resolve specific messages where their actual constraints are known.
Text/Choice/Number browser metadata, temporal messages, repeated Email and upload
selection/staging use the same PHP-resolved strings. Native numeric range/step
feedback now chooses the matching contextual message. Explicit field overrides
still win in JS. Unknown errors returned by extension validation hooks retain their
own feedback; permissions, sessions and transport failures are not rewritten.

The non-autoloaded `lforms_validation_messages` option stores only nonblank
overrides. Reads do not write defaults. The existing Settings Framework owns
native nonce/permission/redirect handling; `Messages::save()` checks manage_options
and a held digest with a compare-and-swap write. A failed edit retains entered
values. `logical_forms_messages_updated( $new, $old )` fires after commit.
Messages participate in complete site-settings export/import through their owner.
No form/entry migration, new table or frontend validation framework is introduced.

Run `tests/integration/global-messages.php`, then its `-edges.php` companion and
`tests/browser/global-messages.cjs`. See tests/README.md for the owned fixture
cleanup procedure.

Checkboxes/Multi-select also support optional minimum/maximum selection counts.
See [the choices contract](choices.md#selection-limits--october-31) for settings,
default validation and count/error semantics. The shared browser validator reads
the native selection set, including when Tom Select enhances it. It keeps the same
submit-first/corrective behavior and skips controls disabled by conditions. PHP
membership and count checks remain authoritative on every value-write surface.

[No duplicates](no-duplicates.md) is a separate database-backed rule, checked in
PHP during the existing atomic entry write after ordinary validation. It does
not add live JS availability checks, replace Required, or change character limits.

Configured fields expose optional visitor messages through `common_settings()`:

| Setting | Builder group | Meaning |
| --- | --- | --- |
| `required_message` | Advanced | Overrides a Required failure. Blank uses the site message or provider default. |
| `invalid_message` | Advanced | Overrides invalid value, format or bounds feedback. Blank uses the matching site message or provider default. |
| `min_length` | First in Advanced, Text/Paragraph | Minimum normalized character count. Blank means no minimum. |
| `max_length` | Second in Advanced, Text/Paragraph | Maximum normalized character count. Blank means no maximum. |

For Text, [Input mask](input-masks.md) precedes these bounds. An enabled mask
hides and supersedes both character limits in PHP and JS, preserving their saved
values for when None is selected. Required remains independent.

Messages are plain text, up to 1,000 characters. They do not run HTML, shortcodes
or merge tags. Content/Section are display-only and do not expose these options;
Hidden keeps its existing minimal settings. Name/Address use the field-level
message for their existing named-input errors, retaining the input keys.

Text and Paragraph share their limit implementation in Text. Formatted Text
subclasses (Email, Phone, URL, Number, Date, Time and Hidden) opt out with the
protected `$character_limits = false` property. Limits do not change their
existing format, bounds, interval or native structured-value contracts.

## Character counting

Limits apply **after existing field normalization**, with Unicode code points
counted identically by PHP `mb_strlen()` and JavaScript `Array.from()`. An emoji
such as 😀 counts as one; a combining sequence can contain multiple code points.
Interior spaces count. Existing normalization still trims/cleans values; a
browser CRLF pair counts as one newline. This is not a word or grapheme limit.

Blank optional values remain valid even with a minimum. Required is independent.
Explicit zero is a real bound; blank is unlimited. Negative/fractional bounds,
minimum greater than maximum, and a nonempty default outside the bounds are
rejected when saving settings. Blank defaults may coexist with Required/minimum.
Values are rejected rather than truncated. There are no native `maxlength` or
`minlength` attributes, whose UTF-16 counts can differ from PHP for emoji.

Name and Address apply a fixed 255-code-point limit to each normalized text
component. The browser checks each enabled text input independently and focuses
the first overlong input when the user tries to continue or submit. PHP applies
the same bound when JavaScript is unavailable. Address Country remains a choice.

## Processing and API behavior

The existing Field lifecycle remains the owner:

1. Normalize the submitted value and keep the existing shape checks.
2. Run Required and provider validation.
3. Apply an optional custom message to provider validation errors.
4. Continue through the existing validation hooks and entry pipeline.

`get_validation_message( $kind, $fallback )` resolves Required/invalid text.
`validation_error( $error, $kind )` changes presentation while retaining error
codes and error data, including named-input details. Operational interrupted-field
errors and errors returned by extension validation hooks keep their own messages.
`get_validation_options()` supplies the complete browser metadata; subclasses may
extend it when adding matching client constraints. Its existing complete array
contract remains available. `Field::validation_defaults()` supplies common
translated defaults for transport. No new validation registry or database table
is introduced.

`API::update_field()` / complete form saves validate the new settings and retain
optimistic form versions. Entry creation and answer editing validate against the
current configured fields, preserving entry/form version checks. The new length
errors are `logical_forms_min_length` and `logical_forms_max_length`; Required
retains `logical_forms_required`. Entry values and indexes keep their existing
types. Limits added later do not rewrite or truncate existing entries.

Frontend conditions still omit inactive values and Internal fields still use the
existing server-owned default path. Explicit Entry API writes keep their existing
validation policy rather than simulating browser conditions or email repeats.

## Browser timing and extension boundaries

`data-validation` is an empty activation marker on frontend field wrappers.
Renderer collects compact metadata once per form ID and localizes a single
`window.logicalFormsValidation` map before the shared footer frontend script:

```js
logicalFormsValidation = {
	defaults: { /* Common translated messages and ordinary defaults. */ },
	forms: {
		620: {
			1: { type: 'text', normalization: 'text' },
			2: { type: 'text', required: true, max_length: '20', /* Active feedback. */ },
		},
	},
};
```

Values equal to common defaults are omitted, along with unused length/selection
bounds and their messages. Explicit zero remains an active bound. Masks omit
dormant character limits. Active bound-specific messages remain PHP-formatted to
preserve exact translated feedback; shared Required/invalid defaults appear once.
Custom overrides and unknown provider metadata are retained without blanket
empty/false filtering. Internal fields and display-only fields add no validation
record, and saved/submitted values are not included.

`_validation-config.js` merges defaults and overrides into a detached object for
each actual field instance. `_validation.js` and the existing Date/Time validator
use that reader. Different forms may reuse field IDs, and repeated copies share
only configuration, never live validation state or mutable nested provider data.
The existing native constraints and provider-specific control attributes remain;
this transport change does not replace them with a new validation policy.

The shared validator uses the existing normalized-text helpers and native constraints for ordinary
controls, including Required, character limits and supported syntax checks. It
adds accessible inline feedback and focuses the first invalid control on Submit.
Once revealed, feedback updates/clears as the visitor corrects the value. Initial
typing does not reveal new shared errors. Known server errors can be corrected
without leaving stale feedback; extension-owned errors remain server-owned.

Date/Time keep their existing submit-first component validator and use the same
custom message settings. Email confirmation keeps its immediate mismatch check
and uses the custom invalid message when configured. Only the primary email is
stored. Condition changes and form reset clear the validator's own state without
clearing unrelated widget errors. Work stays scoped to the actual form element.

PHP remains authoritative for JS-disabled submissions, API calls, extension hooks
and browser/server syntax differences. Client checks cannot reproduce arbitrary
PHP filters or application rules. CSS-hidden controls that cannot be focused
continue through the server path. This is shared feedback, not a replacement for
server validation or a new eager validation mode.

The frontend bundle now explicitly depends on WordPress jQuery. Builder settings
remain PHP-owned controls with local draft edits/Undo and no per-keystroke REST
validation. The inert **builder preview** retains its field-level JSON metadata
for local draft updates; it is not an active public form. Save validates the
settings in PHP. Saved frontend Preview uses the same localized transport as the
public renderer. `data-validation-error-code` is emitted only for an actual error.

The existing `logical_forms_field_validation`, form-specific validation and field
rendering filters remain the extension points. Their names, ordering and argument
contracts are unchanged; no new hook is required for the shared options.

## Verification

Run `tests/integration/shared-validation.php` with WordPress and Logical Forms
loaded, then `node tests/js/shared-validation.cjs`. The PHP test writes disposable
parity vectors under `.cache/shared-validation/` and does not modify saved forms.
The JS test checks the same limits plus email, phone and URL syntax examples.
HTTP submission/API persistence/browser acceptance is recorded in the workspace
shared-validation report; its temporary form, entries and page are removed.

The compact transport follow-up adds `tests/integration/validation-metadata.php`
and `tests/browser/validation-metadata.cjs`. The integration script's
`LFORMS_VALIDATION_QA=setup` and `cleanup` modes manage owned local fixtures and
compare all existing form/entry/index/action rows after cleanup. See the
[acceptance report](</Users/Fitoussi/Documents/ChatGPT/WPGEO Development/logical-forms-planning/validation-metadata-2026-11-01/REPORT.md>).
