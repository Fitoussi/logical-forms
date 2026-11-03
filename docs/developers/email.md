# Email confirmation

`Fields\Email extends Text` retains its native string value and normal email
syntax/Required validation. Optional confirmation catches accidental differences;
it does not verify ownership, send verification mail or check delivery.

## Settings and presentation

General settings place `confirmation` (boolean, default false) and
`confirmation_label` (default “Confirm email”) together. Appearance contains
`confirmation_placeholder` (default blank), alongside the primary Placeholder.
Both inputs share one field ID and grid
width. They appear side by side above 640px and stack on narrow screens. Shared
CSS aligns native labels/inputs without inline styles or extra form grid cells.
Hide label visually clips both labels, retaining accessible associations.

The builder keeps an inert hidden repeat scaffold when confirmation is off.
Standard edits update its toggle/label/placeholder locally; REST creation and
explicit refresh remain unchanged. Versioned Save validates settings. Primary
defaults never prefill the repeat; native reset restores a blank repeat.

## Submission transport and validation

The primary retains `logical_forms[fields][ID]`; the repeat uses
`logical_forms[confirmations][ID]`. Its ID appends `-confirmation` to the primary
input ID. Controls remain inside the actual submitted form.

The HTTP adapter passes a separate map to
`Loader::submissions()->submit( $controls, $field_values, $confirmations )`.
It is not part of field_values or signed metadata. The service checks/bounds this
transport and includes it in the raw retry fingerprint. Active-field preparation
validates the primary, then calls `Field::validate_confirmation( $value, $repeat )`.
The base returns true; Email compares both trimmed strings when enabled.

Comparison is case-sensitive using PHP trim whitespace, with the same JS policy.
Optional blank plus blank/missing repeat is valid; a nonblank value needs an
agreeing partner. Required/syntax rules still apply to the primary. Rejection
returns HTTP 422 and escaped redisplay without consuming the attempt. Identical
accepted retries create no duplicate entry/task; changed repeat bytes conflict.

`_email-confirmation.js` adds scoped inline errors, repeat focus and native custom
validity without requests. Corrections/reset clear owned feedback. Repeated form
copies stay independent. Conditional logic clears/disables both controls when
inactive and restores their original Required state when applicable. Only the primary
is a condition source. PHP skips inactive confirmation and prunes its primary.
Static Hidden visibility instead retains the primary's validation/storage while
omitting its repeat. Internal uses the server-value policy in [visibility.md](visibility.md).
No-JavaScript POSTs enforce the same PHP policy.

## Storage, APIs and extensions

Entries keep one normalized string under the numeric field ID, with the existing
single email text-index projection. Repeat data never enters entry JSON, indexes,
merge tags, notification payloads, receipts or a compound get_inputs part.
Only request-local redisplay and a one-way retry hash use the repeated input.

`API::create_entry()` / `API::update_entry()` still accept one email string with
current validation and version checks. Trusted imports/editing do not simulate
visitor confirmation. Existing Field/render/submission hooks keep their contracts.
Providers can override validate_confirmation for submission-only repeat behavior.
Form schema 4 and database schema 5 remain unchanged; no migration is needed.

`.logical-forms-email-confirmation` and `.logical-forms-email-confirmation-label`
are CSS hooks. Keep native data-email-primary/data-email-confirmation markers when
customizing markup to retain progressive validation.
