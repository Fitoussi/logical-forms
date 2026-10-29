# Actions API and Confirmations

Implemented October 28, 2026 on gmwdev.local. This is a local development contract,
not a released compatibility promise. Actions are saved form configurations plus
registered provider behavior. WordPress actions/filters are extension hooks; they
are not saved Action instances. There is no additional Feed object or API.

Confirmations, Notifications and Integrations share one catalog and configuration
service. Core implements one required enabled Confirmation and multiple Email
notifications. General, Confirmations and Notifications have separate pages.
[Notifications and task runs](notifications.md) owns the task execution, mail,
retention and recovery contract. Multiple/conditional confirmations and an
Integrations editor remain deferred.

## Class responsibilities

| Class | Responsibility |
| --- | --- |
| `Actions/Action` | Provider metadata, settings schema/defaults, normalization, validation and pure preparation. |
| `Actions/ResponseAction` | Adds `respond()` returning a visitor-response descriptor. |
| `Actions/Registry` | One registered provider catalog shared by configuration, controls and dispatch. |
| `Actions/Configuration` | Structural reads, changed-instance validation, identity protection and postcommit configuration observers. |
| `Actions/FormActions` | Protected instance reads/patches over the existing versioned Forms writer. |
| `Actions/Dispatcher` | Explicitly resolve the required response after a newly accepted frontend submission. |
| `Actions/Responses` | Bound and validate final message/redirect descriptors and destinations. |
| `Actions/Providers/Confirmation` | Core message, published page or static URL response. |
| `Admin/Confirmations` | Native page routing/POST adapter; no separate persistence engine. |

The public `API` class is a facade. Providers extend `ResponseAction`, rather than
the facade, form record or admin page. Background providers extend `TaskAction`;
`Planner`, `RunStorage`, `Runner`, `BackgroundRequest` and protected `Runs` keep task planning, persistence,
execution and commands separate. See [Notifications](notifications.md).

## Current versioned storage

`definition.actions` is part of form **document schema 3**:

```json
{
  "next_id": 2,
  "items": {
    "1": {
      "id": 1,
      "type": "confirmation",
      "area": "confirmations",
      "name": "Default confirmation",
      "enabled": true,
      "event": "submission.accepted",
      "settings": {
        "mode": "message",
        "format": "text",
        "message": "Thank you. Your submission has been received."
      }
    }
  },
  "default_confirmation_id": 1,
  "order": {
    "confirmations": [1],
    "notifications": [],
    "integrations": []
  }
}
```

Numeric action IDs are scoped to the form and independent of numeric field IDs.
JSON object keys are strings; instance IDs, order references and counters are native
integers. The example above isolates the Confirmation portion. New forms also receive
enabled Admin notification ID 2, `next_id: 3`, and notification order `[2]`.
Existing local forms keep their saved collection. Callers cannot change an existing
instance identity/type/area or the required default. Shared Action creation
allocates numeric task IDs on the server; deletion retains the counter. All
mutations use the held form version. Additional Confirmations remain unavailable.

New forms store this complete collection automatically. All stored forms must use
schema 3 with a structurally valid collection. There is no schema-2 read adapter,
lazy save upgrade or schema-1 numeric conversion. Corrupt/unsupported definitions
return errors without recovery writes. Owner data from earlier development formats
was converted once during the documented development cleanup.

A full-definition replacement on an existing form must retain `actions`, including
when a before-save filter transforms it. A client that omits it gets
a reload/conflict error, rather than erasing configuration or recreating defaults.
Partial General and Field APIs retain the collection. Current database structure
4 now installs four tables, including action runs, directly. Form schema 3 and
entry/index formats 1 remain unchanged. No old-development upgrade chain is added.

Structural reads do not require the provider. Unchanged unavailable-provider
settings survive unrelated edits. Editing unavailable settings is refused; unchanged task instances may be disabled
or deleted. Visitor response dispatch falls back to generic success. Restore the provider to manage them.
Public rendering/submission hooks receive the existing allowlisted form projection,
without action configuration, counters or provider credentials. The dispatcher
receives its private configuration from the same accepted form snapshot separately.

## Protected configuration API

Use after init registration, normally at priority 20 or later. All methods require
`manage_options` and ready storage, including reads; they return arrays or `WP_Error`.

```php
use LogicalForms\API;

$collection = API::get_form_actions( $form_id, [
	'area' => 'confirmations',
] );

if ( is_wp_error( $collection ) ) {
	return;
}

$action_id = $collection['default_confirmation_id'];
$action = API::get_form_action( $form_id, $action_id );
$saved = API::update_form_action( $form_id, $action_id, [
	'settings' => [
		'mode' => 'message',
		'format' => 'text',
		'message' => 'Thank you, {field:1}. Your entry is {entry_id}.',
	],
], $collection['version'] );

if ( is_wp_error( $saved ) ) {
	return;
}

$next_version = $saved['form']['version'];
```

The field placeholder above requires a current field #1. Read results:

- `get_form_actions($form_id, $args = [])` returns `form_id`, `version`, filtered
  `items`/`order` and `default_confirmation_id`. Only `area` and `type` filters are
  accepted. Area is confirmations, notifications or integrations; empty future
  areas do not imply an implemented editor or executor.
- `get_form_action($form_id, $action_id)` returns the exact instance configuration.
- `update_form_action($form_id, $action_id, $patch, $expected_version)` returns
  `action_id` and the complete canonical saved `form`. Patchable members are name,
  enabled, event and settings; the default must remain enabled and its event must
  remain submission.accepted. Supplied settings replace only those top-level keys.
  Switching the core mode clears the previous mode's union members, so supply all
  required members of the new mode. Unknown keys/native type failures are rejected.
- `add_form_action($form_id, $configuration, $expected_version)` and
  `delete_form_action($form_id, $action_id, $expected_version)` expose the shared CRUD
  signatures. Task creation resolves provider defaults and allocates the next ID;
  task deletion retains the counter and cancels/purges pending envelopes. The
  default cannot be deleted; rejected adds consume no ID. Multiple confirmations
  remain deferred.

All edits share the form version with Build and General Settings. A successful
change increments it once; canonical no-ops retain it. Stale versions return 409
without adopting a newer version or overwriting other edits. Trashed forms must
be restored. Provider/schema/filter errors retain saved configuration. The final
Forms conditional write still checks the held version after helper validation.
Saving configuration never dispatches a response, submits an entry or sends email.
There is no Actions configuration REST route or general anonymous dispatch API.
The protected internal worker route is declared by Http/ActionWorkerController
through the [central REST bootstrap](rest.md); it accepts only server-issued tickets.

## Confirmation settings and responses

The core settings are a closed union:

| Mode | Complete native settings |
| --- | --- |
| Message | `mode: message`, `format: html`, nonempty WordPress post HTML up to 65,536 UTF-8 bytes. Existing `format: text` remains supported through the PHP API, with its 4,000-byte bound. |
| Page | `mode: page`, positive integer `page_id` for a published, publicly viewable, unpassworded WordPress page; optional `query_parameters` string. |
| Redirect | `mode: redirect`, absolute static `url` up to 2,048 bytes using HTTP or HTTPS; optional `query_parameters` string. |

The native page has one WordPress editor with **Visual / Code** tabs and Add Media,
without a Plain text/HTML selector. New page saves use HTML. Headings, lists,
alignment, links, tables and images follow the normal WordPress post-content HTML
allowlist and protocol/CSS filtering. Unsupported executable markup is filtered
before storing changed HTML and again at final response/rendering. Oversized or
empty filtered messages fail without overwriting saved configuration. Image-only
messages are valid. The provider's declared editor control carries max_bytes so
validation and the UI use the same message contract.

Existing plain-text configurations are not rewritten on read. The page converts
only its displayed draft to escaped HTML paragraphs/line breaks; saving explicitly
adopts HTML. API clients may retain plain text. Failed HTML input and held versions
remain available in Code mode, and the native textarea remains usable without JS.

Supported message tags are `{form_title}`, `{entry_id}` and `{field:N}`. IDs must
be positive canonical numeric IDs, but a missing/deleted field does not block saving
or reset the message. Its tag resolves to an empty value, even if an old entry still
contains an answer under that ID. Other text/HTML/tags remain intact. Current
canonical answers supply values; HTML substitutions are escaped before final KSES.
Unknown placeholders, ordinary braces and malformed field-tag spelling do not block
saving; they remain literal text for content/extension filters. Core expands only
its recognized tags. `{all_fields}` is implemented in notification bodies, not in
confirmation messages. The picker lists the tags core supports in that context.
This content policy is separate from WordPress HTML sanitization and transport
validation; custom content cannot bypass those checks.

The `{…} Merge tags` button beside the editor opens a searchable nonmodal popover.
Groups are Form, Entry and current Fields; field labels include their numeric IDs.
Search accepts labels, IDs or tag text. Pointer/keyboard selection inserts at the
saved Visual or Code cursor. Arrow keys navigate, Escape closes and restores focus,
and clicking/tabbing away dismisses it. The product-owned `Admin/MergeTags`, template
and `_merge-tags.js` are reusable presentation, not a second tag parser or store.
Without JS a copyable tag list is available. Deleted fields disappear from the
picker while saved message tags remain untouched.

Published-page destinations are checked again on submission and use their current
permalink. Static redirects reject relative/protocol-relative URLs, credentials,
control characters/header injection and placeholders. Core appends only explicitly configured query parameters, never receipt credentials
or implicit tracking data, and makes no outbound HTTP request. Invalid destinations
after acceptance produce generic success.

### Separate query parameters for Page and Redirect URL

Both destination modes show **Query parameters (optional)** with their own merge-tag
picker and a no-JavaScript copyable tag list. For example:

```php
$result = \LogicalForms\API::update_form_action(
	$form_id,
	1,
	[
		'settings' => [
			'mode'             => 'page',
			'page_id'          => 123,
			'query_parameters' => 'source=contact&reference={entry_id}&name={field:5}',
		],
	],
	$held_form_version
);
```

Use `mode: redirect` and `url` instead of `page_id` for a static URL. The destination
itself remains static; only parameter **values** expand `{form_title}`, `{entry_id}`
and `{field:N}` from the accepted canonical entry/form. Missing known fields yield
empty values. Unknown value placeholders stay literal, URL-encoded text. A brace in
ordinary message content is never treated as a configuration error.

`QueryParameters` splits ordered pairs without `parse_str()` key normalization.
It decodes static query text, expands raw known tags once, then RFC 3986-encodes each
name/value once. An answer containing `&`, `+`, `=`, `#`, Unicode or another tag cannot
add a parameter, change the destination or cause recursive expansion. In static
query text, `+` means space; write `%2B` for a literal plus. Encoded literal braces
remain literal rather than becoming hidden tags.

Unrelated existing URL parameters retain their exact bytes. Each explicitly supplied
name replaces every old occurrence of that decoded name; repeated **new** names,
bracket notation and dotted names retain order/spelling. A fragment remains last.
An optional leading `?` is accepted. Omitted/empty templates preserve the exact
original destination and canonical storage omits an empty `query_parameters` property.
Switching to Message hides/disables the query controls and saves only message settings.

Templates are bounded to 2,048 UTF-8 bytes and 50 pairs; nonempty static parameter
names are bounded to 128 bytes, with no braces or control characters. Native types,
UTF-8 and control characters are checked. The assembled URL must still pass the
existing 2,048-byte HTTP(S), no-credentials, no-header-injection response guard.
Multiline answer values cannot be used in redirects. If resolved values exceed
these guards, the accepted submission keeps its entry and returns generic success.
Configuration validation never submits a form or sends email.

No new table, migration, endpoint or second confirmation is added. The native
adapter uses the existing nonce/capability/held-version API; failed and stale saves
retain their draft. Existing action normalization/validation/update, response filters
and settings JS ready/change/saved/failure hooks apply. Query-picker insertion emits
the existing settings change event. Response filters still run before mandatory final
validation; extension output never bypasses the destination guards.

Response providers return data, without printing, calling redirect functions or
doing external work:

```json
{"type":"message","message":"Thank you."}
{"type":"message","format":"html","message":"<p>Thank you.</p>"}
{"type":"redirect","url":"https://example.test/thank-you/"}
```

Text format is implicit when a plain response descriptor omits format. All provider and
final-filter results pass `Responses::validate()`; unsupported/invalid responses
or exceptions fall back to the existing generic message, never to a failed entry.

## Submission timing, receipts and retries

The [existing verification, field validation, spam check and atomic entry writer](submissions.md)
remain authoritative. On a **newly committed frontend submission**, entry-created
and submission-accepted observers run first. Then the dispatcher selects the
required response, calls provider prepare/respond and validates the final result.
It uses the accepted form snapshot even if a postcommit observer edits the form.

Native message POSTs use the existing 303 browser/session-bound receipt flow.
Refreshing the receipt does not write or dispatch. Redirect responses instead send
a direct HTTP 303 to the validated destination. Accepted identical retries return
generic success before workflow/confirmation filters; they do not repeat configured
personalization or redirect selection. Changed payloads under an accepted attempt
return 409. Validation/spam failures dispatch nothing. Protected `create_entry()`
and answer-edit APIs do not invoke submission Actions implicitly.

There is no durable execution ledger or exactly-once delivery guarantee. A process
can stop after entry commit but before response preparation. Future notifications
and integrations need their separately reviewed task/intents/retry design.

## Extending a response provider

Implement these methods on `ResponseAction`:

- `definition(): array`: type, label, area, events and execution. Current supported
  values are area confirmations, events `[submission.accepted]`, execution response.
- `settings_fields(array $form): array`: named settings with label, control and
  value_type; optional options map. Current scalar types are string/integer/boolean;
  controls are text/textarea/editor/select/checkbox. String declarations may specify
  max_bytes up to 65,536 (default 4,000). Shared validation checks supplied
  keys/types/bounds; the provider validates required/conditional members.
- `defaults(): array`: complete initial native settings. Core collection creation
  uses its own default provider; an opt-in custom default must supply its defaults
  explicitly in the new form's collection.
- Optional `normalize_settings(array $settings, array $form): array`: canonicalize
  provider-owned content; base returns settings unchanged. Core filters HTML using
  WordPress post rules. Registry::prepare_settings applies normalization and final
  schema/provider checks for both instance patches and complete form writes.
- `validate_settings(array $settings, array $form)`: true or WP_Error.
- `prepare(array $settings, array $entry, array $form)`: bounded array or WP_Error,
  with no writes, external I/O or output.
- `respond(array $payload, array $context)`: a final descriptor or WP_Error.
- Optional `references(array $settings): array`: numeric field IDs used by the
  configuration for optional provider introspection. Field deletion does not call it. The base implementation returns [].

See the opt-in [complete external provider](../../examples/response-action/ExampleResponse.php).
Core does not load it. A development integration can load its own provider class
and register it on `logical_forms_register_actions`:

```php
add_action( 'logical_forms_register_actions', function ( $registry ) {
	$result = $registry->register( new \Acme\Forms\ExampleResponse() );

	if ( is_wp_error( $result ) ) {
		// Handle the integration's registration error without exposing secrets.
		return;
	}
} );
```

Register on ordinary init, not only admin/AJAX requests, so public submissions use
the same catalog. Registration rejects duplicate/invalid/unsupported types and
malformed control schemas. It checks declarations with an empty field context;
providers must handle that context safely. A new form can explicitly supply a
one-item collection using a registered custom response as its required default,
with ID 1/next_id 2 and the same routing metadata. Existing instance types cannot
be swapped. The core Confirmations page retains custom configuration but disables
its editor; that provider's own editor or the protected Actions API owns editing.
Providers are trusted PHP extensions and do not own access-control bypasses.

## Hooks and page events

| Hook | Arguments / contract |
| --- | --- |
| `logical_forms_register_actions` | Registry; ordinary init after field registration. Register provider objects. |
| `logical_forms_action_settings_fields` | `$fields, $type, $form, $context` where context contains area. Result is schema-checked before use. |
| `logical_forms_action_settings_validation` and `_FORMID` | `$valid, $configuration, $form, $context`; true or WP_Error, with area/action_id context. Changed configurations only, after provider checks. A veto cannot bypass native checks. |
| `logical_forms_action_added`, `_updated`, `_deleted` and each `_FORMID` variant | `$configuration, $saved_form, $context`; after actual commit only, never execution. Added/updated/deleted describe committed configuration changes; the default remains protected. Exceptions are contained with a bounded diagnostic. |
| `logical_forms_confirmation_selected` and `_FORMID` | `$configuration, $entry, $public_form, $context`; the first milestone accepts only the same eligible required default. It is not yet a multiple/conditional selection engine. |
| Existing `logical_forms_confirmation` and `_FORMID` | `$response, $entry, $public_form, $context`; post-provider final descriptor filter, then mandatory response validation. The old plain-message shape remains supported. |
| `logical_forms_action_page_before`, `_after` | `$area, $form, $context` with action_id; trusted escaped output around the core editor, not new persistence controls. |

For global/scoped pairs the global hook runs first. Existing Forms before-save
and postcommit hooks still apply. Selection/provider/final-filter exceptions produce
generic success. Hooks do not grant permission to skip versions, native validation
or transport verification. See submissions.md for accepted observer failure limits.

The native Confirmations page uses the shared minimal header, quiet sidebar and
flat content. It verifies capability, URL/submitted form and action identity, a
bound nonce, held version, complete native controls and completion sentinel.
Successful saves use a 303 and short-lived user/form/action/version-bound receipt.
Errors retain submitted input and its original held version. Preview is the last
saved, non-submitting form; editing a confirmation does not execute it.

JavaScript synchronizes the Visual/Code editor, shows active-mode controls, inserts selected merge tags,
tracks dirty state and guards navigation. Without JS all known controls remain
available; the server parses only the selected mode and still validates it. Events
bubble from `[data-confirmation-settings]`: `logicalforms:settings.ready`, `.change`,
`.save.before` (cancelable), `.saved` (verified receipt only), `.save.failed`.
Payloads include formId, actionId, area confirmations and element; no credentials.

## Field deletion

The builder asks one local question before removing a field:

> Delete this field? Its saved entry data will be permanently deleted when you save the form.

There is no field list, entry count, network inspection, usage scan or reset offer.
Cancel keeps the field and other draft edits; accepting removes only the draft
instance. The same simple warning applies to empty or new fields. Clear has plural
wording. Undo restores fields normally and clears their transient approvals.

The protected writer still requires explicit answer-erasure IDs and performs
actual cleanup only on Save, under its existing form lock/version/transaction
checks. Approved local deletions carry those IDs so normal saves repeat no dialog.
PHP callers still deliberately supply confirm_delete_fields when necessary.

Deleting a field preserves the entire Actions collection and message. Numeric
field tags for absent fields render empty. The obsolete nonempty reset_confirmations
option is rejected with a reload error; it cannot reset content. No deletion-impact
endpoint remains. Custom providers retain their own validation responsibilities;
there is no automatic cross-feature dependency engine.

## Acceptance and limits

See [tests/README.md](../../tests/README.md) for disposable fixture setup and mandatory
cleanup, and the [acceptance report](</Users/Fitoussi/Documents/ChatGPT/WPGEO Development/logical-forms-planning/actions-2026-10-28/REPORT.md>)
for recorded checks. This milestone uses the current local WordPress/MySQL/PHP and
Chrome runtime; minimum-version, multisite and other-browser acceptance are not claimed.
Logical Profiles and the shared Settings folder remain unchanged.
