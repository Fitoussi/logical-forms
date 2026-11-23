# Password fields and request-only secrets

Password is a Free/core field in the Personal group. It collects a credential
for an explicit integration consumer; adding the field alone does not create an
account, authenticate a browser or change an existing account password.

## Settings and presentation

The field provides Required, optional confirmation, an optional visibility
button and **Minimum password strength**: Disabled, Weak, Medium or Strong
(default). The live meter uses WordPress's `password-strength-meter` script.
PHP independently enforces the selected threshold with `bjeavons/zxcvbn-php`,
installed as a runtime Composer dependency. Score thresholds are 1, 3 and 4;
Disabled skips strength scoring but retains Required and confirmation checks.

**Password purpose** defaults to **New password**. **Current password** uses
`autocomplete="current-password"`, skips strength/confirmation and verifies a
supplied value against the signed-in account. It never populates stored credentials.
An optional empty Current password remains empty; its request-action consumer can
require presence specifically for sensitive changes. Both purposes share the
same request-only transport and storage exclusions below.

Both estimators inspect the first 100 Unicode characters to bound scoring cost.
The actual credential is preserved exactly, including whitespace and punctuation;
it is never truncated, trimmed or text-sanitized. Inputs must be valid UTF-8,
contain no NUL and be at most 4096 bytes. The browser and PHP use the same scoring
family and tested reference vectors, not a guarantee of identical scores for
every possible password across different estimator versions.

The existing eye/crossed-eye product icons toggle both password inputs together,
with changing accessible labels and pressed state. Confirmation uses Email's
two-column pattern above 640px and stacks on smaller screens. New inputs start
blank with `autocomplete="new-password"`. Validation failures clear both password
inputs while retaining ordinary answers.

## Transport and persistence boundary

Password inherits directly from Field and declares `is_sensitive() === true`.
Registry owns the intrinsic `sensitive` metadata. It is not an editable setting.

Controls submit through `logical_forms[secrets][FIELD_ID][value]` and optional
`[confirmation]`, separate from ordinary `fields`. Submissions validates this
envelope through `Submissions\Secrets`; ordinary FieldValues processing never
accepts or saves it. A forged Password ID in an ordinary answer map is rejected
before generic answer hooks and removed from renderer feedback.

Password has no default/dynamic population, unique index, repeater placement,
export columns, merge-tag output, summary output or condition-source inputs.
It may be a conditional-visibility target driven by ordinary fields. An inactive
Password is neither required nor handed to a consumer. Both entry editors omit
the field: editing an entry is not a password-change operation. Direct entry API
creation/update skips missing Password values and rejects explicit Password
answers. Password values do not enter entries, search indexes, generic action
payloads, receipt confirmations or generic field-value hooks.

Successful AJAX page navigation retains current controls in the browser. For
successful native Next/Previous requests, the renderer uses WordPress's HTML Tag
Processor to carry only the current request's password inputs into the final
response, after ordinary markup filters. The private container is immediately
cleared. Failed navigation never carries these values; REST responses omit the
container. No transient, session or saved-entry password cache is used.

## Explicit synchronous handoff

`logical_forms_submission_secrets` receives four arguments:

1. `Submissions\Secrets` — call `take($field_id)` once to consume a credential.
2. The newly accepted entry, containing no password answers.
3. The public form configuration.
4. The verified nonsecret submission context.

This hook runs after a new accepted entry is saved and before ordinary
entry-created notification and action dispatch. Accepted-request replay does not
invoke it again. Unused credentials are cleared in `finally`; JSON/debug output
is redacted and PHP serialization throws. A consumer must use the credential
synchronously and must not log, queue, email or persist it as readable text.
Account consumers must use native WordPress account/password APIs for hashing.

Request actions can additionally implement `validate_secrets($secrets, $values,
$form, $context)` before acceptance. `has_value($field_id)` checks presence without
revealing or consuming bytes. This dedicated method does not expose secrets to
ordinary validation hooks or saved entry contexts.

The subsequently implemented [RequestAction stage](actions.md#request-only-submission-actions--november-22-2026)
runs first, allowing User Registration to consume its mapped Password once before
dependent task preparation. The explicit secret hook receives only unused values.

The field itself remains a secret-input foundation. The separate User Registration
add-on owns native accounts, pending access and password-setup mail; Core's request
stage owns accepted-request ordering. Automatic login is not implemented.

See [test commands](../../tests/README.md#password-privacy-and-browser-behavior)
and the [implementation and acceptance record](</Users/Fitoussi/Documents/ChatGPT/WPGEO Development/logical-forms-planning/PASSWORD-FIELD-2026-11-21.md>).
