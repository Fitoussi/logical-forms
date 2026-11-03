# Phone and Website / URL

`Fields\Phone extends Text` (`phone`) and `Fields\Url extends Text` (`url`) use
the Personal palette and configured Field lifecycle. Both store strings under
their numeric field ID and reuse shared settings, conditional logic, merge tags,
Field/Entry APIs and existing tables. No migration or schema version changed.

## Settings and normalization

Phone adds General `format`: `international` (default, unformatted) or `us`.
It renders a native tel input with autocomplete tel. Flexible mode accepts a
leading plus, digits, common spaces/parentheses/dashes/dots and optional x/ext/ext.
extensions. It checks phone-like syntax, not assignment/reachability or every
country's numbering plan; even a short digit string can be accepted. US expects
ten base digits, optionally prefixed with 1; an explicit plus requires full +1.
Extension digits do not count toward the national digit total. This is a format
check, not proof of a subscriber's territory. Vanity letters are not supported.
The trimmed presentation, leading zeros, country prefix and extension are kept.

Website renders a native url input with autocomplete url. It trims surrounding
whitespace and adds HTTPS to shorthand, including bare host:port and protocol-
relative hosts. Existing HTTP/HTTPS schemes stay intact. Malformed/unsupported
content remains a validation candidate, never a successful blank value.
Path/query/fragment text and percent escapes are preserved. Hosts must be ASCII/
punycode; valid localhost, IP hosts and ports are allowed. UTF-8 URL tails are
percent-encoded only for PHP's syntax check, without changing their saved text.
Unicode host conversion, remote fetching, DNS checks and previews are not included.

Both inherit Label, Description, Placeholder, Required, Hide label, wrapper CSS
classes, Admin label and static Default value. Defaults apply initially and never
replace missing submitted controls. Invalid nonblank defaults fail a versioned
Save; the default error opens Advanced. Standard edits stay local. The default
declarations use `sanitize=false` to retain percent escapes and reject malformed
phone defaults before they can be repaired by a generic text sanitizer. Existing
Text/Email sanitation is unchanged; see [the settings contract](settings.md).

## US formatting while typing

Selecting US enables progressive browser formatting, such as `2025550123` becoming
`(202) 555-0123`. The field remains one native `tel` input, identified by
`data-phone-format="us"`. No hidden transport, fixed maxlength, new setting,
dependency or server request is involved. International/unformatted fields remain
untouched.

The formatter retains an explicit `+1` or `1` prefix and x/ext/ext. extensions,
including leading extension zeros. Eleven unseparated digits beginning with 1
are interpreted as prefix plus national number; ten digits beginning with 1 are
retained as national digits. It inserts parentheses/spaces/hyphens progressively
and permits partial extension markers while editing. Ordinary incompatible
single-character typing is blocked; extension markers remain allowed after a
complete national number. Editing, selections, native Undo/Redo and composition
retain their normal browser roles.

Bulk insertion/paste/autofill candidates are never truncated or repaired into a
different number. Malformed content and incompatible country prefixes remain
visible for PHP validation. The existing US server checks still reject invalid
data regardless of JavaScript. Browser submissions store their formatted string;
no-JS and direct API submissions retain their accepted literal string. Existing
entries and saved defaults are not rewritten. Exact text conditions/searches use
that string presentation; use the digits component for formatting-neutral search.

`_phone.js` contains the pure formatter and scoped frontend adapter. It formats
input during capture before existing conditional listeners read it, and restores
presentation after native reset/history restoration. Existing per-form selectors
and real element references support repeated forms without global ID lookups.
Disabled/read-only inputs are not enhanced. The inert builder preview reuses the
formatter locally, preserving the literal draft default and undoable format
setting. PHP markup and no-JS display retain their original literal values.

To update a US input programmatically, set its value and dispatch a bubbling
native input event, as for existing live conditional logic. PHP validation remains
authoritative; the browser mask is a convenience rather than a security boundary.

## Browser behavior and conditions

Public forms retain novalidate/PHP-authoritative validation, allowing shorthand
with JavaScript disabled. `frontend.js` gives per-form change feedback on
`data-url-input` controls using `_url.js`. Native reset restores defaults; no
hidden Phone transport or new vendor library is used. If native constraint
blocking is introduced later, URL normalization must precede that check.

URL condition-source metadata uses normalization `url`. The shared browser model
uses PHP's scheme policy before comparison, so shorthand matches a canonical
URL rule before blur. Exact operands use stored URLs; contains/starts/ends
operands remain partial. Phone uses trim and ordinary text operators. Repeated
forms read their own controls. PHP remains authoritative for hidden-value pruning.

## Storage, search and output

Phone emits a normal text descriptor plus a second text descriptor with
`component=digits`. It contains only base-number digits, preserving zero/country
digits and excluding the extension. It does not infer omitted country codes.

```php
$result = \LogicalForms\API::query_entries(
	[
		'form_id'     => $form_id,
		'field_query' => [
			'clauses' => [
				[
					'field'     => $phone_id,
					'component' => 'digits',
					'compare'   => '=',
					'value'     => '8085550123',
				],
			],
		],
	]
);
```

Website's text index contains its normalized URL. Existing operators/matching
modes apply. Use stored URLs for equality and do not prefix a partial search
term. No automatic Phone-aware search UI or numeric Phone storage was added.

`{field:ID}` returns readable Phone or normalized Website text. Notification and
query-parameter callers own encoding/escaping. Website HTML formatting links a
valid HTTP/HTTPS value; text/email/CSV contexts remain text. Malformed historical
values display escaped text. Phone has no inferred dial target. No HTML is stored.

## APIs and hooks

Use existing `API::add_field()`/`update_field()` with type phone/url and the held
version. Form access and `Field::process()` work normally. Entry create/update
retain capabilities, versions, partial updates, index replacement and lifecycle
semantics. Raw retry identity is not broadened for different raw URL spellings.
Direct entry CRUD does not send notifications; public submissions retain actions.
Historical reads never revalidate saved values.

| Provider filter | Arguments |
| --- | --- |
| `logical_forms_phone_validation` | true/WP_Error result, normalized value, configured Phone, form array |
| `logical_forms_url_validation` | true/WP_Error result, normalized value, configured Url, form array |

Return true or WP_Error. These filters can replace submitted-value provider
policy; shared required/shape checks and storage bounds retain their owners.
Default settings use protected `validate_number()`/`validate_url()` methods,
which subclasses can extend. Shared validation hooks add checks after provider
success. A custom Phone policy with no ordinary phone parts gets its normal
text projection without a fabricated digits value.

Existing registration, attribute/markup/merge/condition hooks and builder events
keep their contracts. Changed normalization needs a paired browser source adapter.
Enhanced country selection, IDNA conversion, masks, Views/Search and edition gates
remain separate follow-ups.
