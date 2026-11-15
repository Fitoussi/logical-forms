# No duplicates

Logical Forms Pro runs the uniqueness checks. The Free builder shows a locked
option and retains any saved configuration. New submissions can repeat values
while Pro is inactive.

This is implemented in the development core. **Its release edition is undecided;
it may move to Pro before release.** See the maintained
[edition review](../internal/edition-review.md). There are no edition gates now.

## Settings and scope

Supported scalar fields expose `unique` (boolean, default `false`) beside Required
in General, with optional `duplicate_message` in Advanced when enabled. The latter
is ordinary plain text, limited to 1,000 characters; blank uses “This value has
already been used. Enter a different value.” It is independent of Required and
invalid-value messages. Local changes and Undo use the normal builder controls;
there are no availability requests while typing or on blur.

The first providers are Text, Paragraph, Email, Phone, Website/URL, Number, Date,
Time, Hidden, Dropdown and Radio. Compound fields, multiple selections, display-
only fields, Consent, Slider and Rating do not inherit the feature automatically.

The scope is **one form + one field + one value**, across accepted entries in the
same live/test partition. This is not uniqueness within a single submitted form,
a combination of several fields, a per-user restriction or booking availability.
Blank normalized strings are ignored; `"0"` is a value. Current provider
normalization happens first (for example, Text already collapses whitespace).

| Provider | Equality after normalization |
| --- | --- |
| Text, Paragraph, Email, Hidden | Existing `utf8mb4_unicode_ci` equality, folding case, accents and trailing spaces. Interior whitespace/punctuation retained by normalization remains significant. |
| Masked Text | Same text equality on the formatted value, including literals. |
| Number | Canonical decimal equality. `01`, `1.0` and `1` conflict. |
| Date / Time | Canonical `YYYY-MM-DD` / `HH:MM`; presentation style does not change equality. |
| Dropdown / Radio | Byte-exact saved choice value; labels do not participate. |
| URL | Byte-exact normalized string. Paths, queries and fragments remain significant; no host-only normalization is added. |
| Phone | Ignore presentation punctuation. Only US format folds optional `1`/`+1`; international country digits are not guessed. Extensions remain significant, including their supplied digits. |

## Writes, states and retries

PHP owns the check for browser JS/no-JS submissions and protected Entry API
creation/answer updates. Format/Required validation runs first. The authoritative
lookup then runs **inside the existing transaction and owning form-row lock**,
after idempotent replay/version checks and before entry, index or action-run writes.
Current locking reads see an earlier competing writer's committed entry.

No new table, uniqueness reservation, migration or background action is involved.
Numeric/exact lookups use existing projections; Phone narrows by its digits
projection and verifies the original value with the provider. Fields without an
enabled, nonempty, changed candidate perform no duplicate lookup.

- Accepted entries reserve values; Spam/Trash do not. Permanent deletion releases
  a value. Restoring/promoting to Accepted rechecks every enabled unique value.
  A conflicting transition leaves the existing status/version unchanged.
- Value edits exclude their current entry and check only changed unique values.
  Metadata-only and unchanged-value edits do not reject historical duplicates.
- Enabling the rule does not rewrite existing entries, reject the form save or
  repair old duplicates. Subsequent new/replacement values are checked against them.
- Conditionally inactive public fields are omitted. Internal fields use their
  existing trusted server/default behavior; trusted API values are also checked.
- A successful identical keyed retry returns its original success/entry. A fresh
  attempt using a reserved value fails; it does not create entries, index rows,
  action runs or notifications.

Errors use `logical_forms_duplicate_value`, status 422, with the normal `fields`
map keyed by numeric field ID. They disclose no competing entry identity or value.
Hidden/Internal failures use a general submission summary because visitors cannot
repair a field that is not displayed. Existing permissions, signed browser
credentials and form/entry optimistic versions remain required.

Public forms with CAPTCHA defer duplicate lookups and feedback until final
Submit passes verification. Their first lookup runs under the existing save
lock. Next still validates the current page's ordinary fields. Forms without
CAPTCHA keep the early duplicate checks on server-validated Next and Submit.

## Field and extension ownership

`Field::supports_unique_values()` defaults to false. A scalar extension can opt in,
include the inherited `unique_settings()` declarations when it replaces the normal
common settings, and use/override `get_duplicate_comparison( string $value )`.
The comparison array has `kind`, `component` and `values`:

- `text`: original canonical scalar with the documented text collation.
- `exact`: original scalar with indexed hash plus full binary equality.
- `number`: original canonical decimal against the numeric projection.
- `projected`: one or more candidate strings for a named text projection; final
  equality uses `duplicate_values_match( $value, $candidate )` on the original value.

These are provider methods, not user-facing matching modes. Providers own pure
comparison semantics; `Entries\Duplicates` owns database lookup. The configured
objects prepared by `Entries\FieldValues` remain request-local and are never
serialized into forms, entries or action payloads.

The filter runs once per checked nonblank value on each lookup. It runs
inside the transaction for the authoritative check and also runs during
the early public checks on forms without CAPTCHA:

```php
apply_filters(
	'logical_forms_field_is_duplicate',
	$duplicate,
	$field,
	$value,
	$form,
	$entry_id,
	$is_test
);
```

Return a boolean. `$entry_id` is zero for creation or the excluded edited/restored
entry. Avoid slow external work or nested writes because the authoritative check
holds the form lock. Returning false deliberately permits a value the normal
policy rejected.
Existing Field validation and entry lifecycle hooks retain their roles; accepted
submission/action hooks do not run after a duplicate rejection.
