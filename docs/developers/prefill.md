# Dynamic value prefill

Advanced → **Dynamic population** offers Disabled (default), Parameter and Current
user on supported fields. These are initial display values, not trusted entry
assignments. Current configured defaults remain the fallback. The builder shows
static defaults; the protected frontend Preview evaluates initial sources for its
viewing user. Ordinary settings edits remain local JS and versioned Save.

## Parameters and embeds

Enable Parameter and enter a case-sensitive name such as `lf_topic`. Names start
with a letter and contain only letters, digits and underscores, up to 100
characters. This is an external binding, not a second field identity. Multiple
fields may deliberately use the same name; each normalizes its own value.

```text
https://example.com/contact/?lf_topic=support
```

Explicit embed values override matching URL values:

```php
$html = \LogicalForms\API::render_form(
	47,
	[
		'lf_topic'     => 'support',
		'lf_contact'   => [
			'first' => 'Ada',
			'last'  => 'Lovelace',
		],
		'lf_interests' => [
			'maps',
			'forms',
		],
	]
);
```

The second `$field_values` argument is a **parameter-name map for rendering**.
Entry APIs still accept a numeric **field-ID map**, and never fill omitted values
from URL/profile/default sources. Check for `WP_Error` before outputting the HTML.

Shortcodes accept a URL query-string `field_values` attribute:

```text
[logical_forms id="47" field_values="lf_topic=support"]
[logical_forms id="47" field_values="lf_interests%5B%5D=maps&lf_interests%5B%5D=forms"]
[logical_forms id="47" field_values="lf_contact%5Bfirst%5D=Ada&lf_contact%5Blast%5D=Lovelace"]
```

Encode bracket keys inside shortcode attributes: literal `]` conflicts with
WordPress shortcode parsing. `%5B` / `%5D` become `[` / `]` when the attribute is
parsed. Encode spaces, ampersands and other value characters using ordinary URL
encoding. The adapter handles HTML-encoded separators from editor content, then
parses the query string once. Typed PHP values are already unslashed and are not
URL-decoded. Fields normalize values through their own existing policies; for
example Text retains WordPress text sanitation.

## Sources, shapes and fallback

Current user offers email, first/last name, display name, username, ID and website
for scalar/choice providers. Name automatically maps enabled first/last inputs;
it retains the configured middle fallback. Address offers Parameter, with hooks
for custom profile integration. Arbitrary user/meta IDs and executable expressions
are not author-facing sources. A logged-out user uses the configured default;
a present blank property is a deliberate blank.

Native contracts:

- Text, Email, Phone, URL, Paragraph and Hidden accept strings; Rich Text sanitizes
  scalar HTML through its existing policy. No shortcodes/scripts execute.
- Number uses canonical decimal strings; Date uses `YYYY-MM-DD`; Time uses `HH:MM`,
  independent of display format or input style.
- Dropdown/Radio require exact saved values, not mutable labels.
- Checkboxes, Multi-select and Image Choices accept flat lists. A scalar becomes
  one selection; blank becomes no selections. Commas/pipes are not delimiters.
- Name accepts `first`, `middle`, `last`; Address accepts `line1`, `line2`, `city`,
  `state`, `postal_code`, `country`, using existing lowercase country codes.
  Nonempty partial maps merge over initial static defaults. A supplied blank part
  clears it; an empty map clears all parts. Unknown keys/nonempty disabled parts
  reject the candidate, as do unsupported countries and unknown choices.
- Single Image Choices accepts at most one initial choice. Slider/Rating require
  values representable by their actual native range/stars; malformed positions
  fall back instead of being silently clamped or disappearing.

Consent, File Upload and display-only fields do not offer prefill. Internal fields
ignore public population and keep their existing server-default behavior. Hidden
fields participate normally and remain untrusted browser inputs. Email's repeat
control starts blank; only the primary email is populated/stored.

`null` means no replacement; `"0"`, `""` and empty arrays are present values. An
invalid candidate falls back to the configured default, not a lower-priority URL
candidate. Native shapes/encoding/normalization and the existing 1 MB input ceiling
apply. An invalid source emits a diagnostic code without an initial error banner.

## Rendering and submission lifecycle

`Frontend\Prefill` resolves a request-local initial field-ID map before Renderer
and page eligibility evaluate it. Field objects own settings and normalization;
they do not read `$_GET`, query a user, persist data or run submission orchestration.
The existing `initial` context remains true; `initial_value_resolved` tells Field
rendering that its caller already supplied the initial value.

Rejected submission/Next/Previous feedback bypasses population entirely. Missing,
blank and malformed recovered values follow normal validation/redisplay; URL and
profile data cannot restore something the visitor cleared. Conditional exclusion
retains its existing clearing rules, with no re-population on later reveal.

Initial normalization skips Required, No duplicates, email matching and submission
validation hooks. Most business constraints run on Next/Submit. Slider/Rating and
single-choice cardinality additionally require a representable initial control.
AJAX/reload Next runs authoritative PHP checks; JS navigation runs local checks
until final native Submit. No-JS pagination always uses PHP. Final submission
validates all applicable fields/pages and retains existing signed/version/retry
and entry/Actions behavior.

Reset remains scoped to the actual root. Initial temporal defaults use the resolved
value. Number keeps its configured native step base while a local reset restores
the rendered prefill. Rejected native responses retain the existing configured
Number/temporal reset policy, without creating a durable original-prefill snapshot.
Other controls retain their ordinary native/enhancement reset behavior.

Repeated embeds can have different values. No personalized values enter the shared
localized maps keyed by form ID. Existing predictable ID/repeated-placement limits
remain documented in the frontend guide; prefill adds no placement identifier.

## Field extensions and hooks

Custom field types opt in by overriding `supports_prefill(): bool`. Use the
inherited `prefill_settings()` with a custom `get_settings_fields()` implementation
that does not use `common_settings()`. `normalize_prefill_value( $raw )` reuses
`normalize_value()` by default; override it for partial maps or exact membership.
Do not call `process()` merely to prepare a default. Existing custom types remain
unsupported until they opt in.

`get_prefill_sources()` and `get_prefill_user_properties()` describe controls and
active settings validation without request I/O. Additional sources can supply their
candidate through the PHP filter; no source registry is required. An object source
other than the built-in Name mapping uses the filter to provide its native map.

Initial filters run generic → form → field:

```text
logical_forms_prefill_value
logical_forms_prefill_value_{form_id}
logical_forms_prefill_value_{form_id}_{field_id}
```

Each receives `( $candidate, Field $field, array $form, array $context )`. `$form`
is the public configuration; context contains `source`, `parameter` and `preview`.
Return a native candidate or `null` for static fallback. Filters run only on enabled,
eligible initial population, before provider normalization. They do not run for
Internal fields or recovered browser responses.

`logical_forms_prefill_invalid` receives `( Field $field, array $form, string
$error_code, array $context )`. It exposes source metadata and the error code,
without the candidate or error content. No automatic value logging is introduced.

## Caching and tests

`logical_forms_initial_values( $values, Form $model, $preview )` runs after normal
field population on initial rendering only. Trusted account integrations may
overlay their mapped values here, including fields without a manual prefill source.
The owner must normalize candidates through the field provider and return a complete
field-ID map or `WP_Error`; never place credentials in that map. Recovered responses
and entry editing bypass this hook. User Registration's Update User consumer uses
it for the current account, with no separate value-loading renderer.

`logical_forms_browser_issued( $request, $form )` observes freshly signed native
controls. Consumers must not mutate them or transport secrets through ordinary
values. Verified request context includes `attempt_key`, the browser-bound attempt
hash. Update User retains only an expiring HMAC of account state under that key
for stale-write checks; it does not cache profile or password values.

Personalized HTML needs a per-visitor PHP render. Reuse the Browser no-cache startup
and exclude form pages from shared full-page caching. Programmatic embeds must
start Browser early enough to issue cookies/headers. A cache that bypasses PHP
cannot be corrected by a renderer flag. There is no AJAX hydration, persistent
prefill cache, new table or per-field network request.

Run `tests/integration/prefill.php` inside local WordPress. The owned setup/API/
mode/entries/cleanup helper is `tests/integration/prefill-fixtures.php`, controlled
by `LFORMS_PREFILL_QA`. `tests/browser/prefill.cjs` exercises real builder controls,
enhancements, current-user/repeated forms, and all three JS/no-JS workflows.
Its forms have notifications disabled before browser submission. Never run it
against owner forms, and always remove its recorded fixtures/session afterward.
