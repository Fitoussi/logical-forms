# Actions API and Confirmations

## Contextual action group help

`logical_forms_action_settings_group_help_links` filters an initially empty list
of HTTPS `label`/`url` pairs. It receives three arguments: `$links`, the native
`$group` key and registered action `$type`. Register a named public callback with
priority 10 and three accepted arguments; append only for the action types and
groups owned by that integration, returning other declarations unchanged.
Create Posts, User Registration and GEO my WP demonstrate this contract.

The shared action template calls `Admin\HelpLinks::render_action_group()` only
inside an existing, visible, nonempty settings group. It renders the list before
that group's native controls. The existing safe renderer validates the complete
list, escapes labels/URLs and announces a protected new-tab link. A non-array or
invalid result renders nothing. No group is created or made visible by help.
The filter adds no saved keys, validation, API calls or task behavior. Screen-wide
guides belong in [form settings metadata](form-settings.md#contextual-help-metadata).

## Request-only submission actions — November 22, 2026

`Actions\RequestAction` extends TaskAction to reuse the configured feed/editor
contract, with explicit `execution: request` metadata. Its `validate_request()`
checks prepared ordinary answers without side effects; `applies()` can skip an
inappropriate actor, such as a signed-in visitor on a Create user feed. Core
selects at most one matching request action through the normal conditions and
execution-veto filters. An unresolved conflict fails before entry acceptance.

When selected, Planner atomically stores the accepted entry and held task intents
(`blocked`, `request_pending`, null payload). After commit, `submit()` receives the
request-only Secrets object and runs outside database locks. A positive returned
account ID is a trusted provider result, never posted user input. Planner locks
the unchanged form/entry snapshot, attributes a guest submission to that proven
account and prepares the remaining tasks with the new owner. Held intents resolve
through guarded updates before worker wakeup. A changed snapshot cannot release
them. No Core table/schema change or credential queue is needed.

Request providers' `prepare()` projects only `sent`, `failed` or `skipped` from
their durable integration result. Their generic payload validation/execution
reject worker use. Generic entry Resend cannot replay request-only account work;
the integration's own controls handle mail and lifecycle operations. Known request
failure still permits independent tasks. A provider returning
`logical_forms_action_dependency` during task preparation produces a blocked
`dependency_failed` run with no payload or fallback destination.

Normal entry API writes/edits do not invoke this submission stage. Ordinary
entry-created/accepted observers run after it and retain the original actor in
context while the entry carries its proven new owner. Existing response and
background-task flows are unchanged for forms without matching request actions.
The [User Registration implementation](</Users/Fitoussi/Work/Development/Sites/Wordpress/gmw-dev/app/public/wp-content/plugins/logical-forms-user-registration/docs/developers.md>)
is the first concrete consumer. Its journal owns account recovery and activation;
Core does not infer account identity from an email address.

## Existing response and background-task contract

Updated November 2, 2026 on gmwdev.local. This is a local development contract,
not a released compatibility promise. Actions are saved form configurations plus
registered provider behavior. WordPress actions/filters are extension hooks; they
are not saved Action instances. There is no additional Feed object or API.

Confirmations, Notifications and Integrations share one catalog and configuration
service. Core implements one required enabled default, multiple Confirmation alternatives and multiple Email
notifications. General, Confirmations and Notifications have separate pages.
[Notifications and task runs](notifications.md) owns the task execution, mail,
retention and recovery contract. Integration providers can register dedicated
tabs through the shared action settings editor.

## Conditional actions and confirmation priority

An Action may declare `conditional_logic` alongside `settings`:

```json
{"enabled":true,"relation":"all","rules":[{"field":5,"input":"","operator":"is","value":"vip"}]}
```

There is no Show/Hide member: eligibility never clears values. An absent predicate
means Always; existing saved actions are not rewritten. Configured objects expose
`get_conditional_logic()`, `validate_conditions($fields)` and
`matches_conditions($field_values, $fields, $form)`. Shared `Conditions` owns
typed operators, All/Any matching, compound input adapters and comparison filters.
Known operands are validated on configuration Save. A missing/deleted/Internal
source or disabled compound input never matches, including negative/is-empty rules;
Any can still match another available rule. References are retained for repair.

After successful full-form validation, Dispatcher evaluates enabled alternatives
in `order.confirmations`; the first match wins. Default is pinned last, enabled,
unconditional and protected from deletion. Without a match it runs; failed response
preparation tries the default, then generic acceptance. Existing
`logical_forms_confirmation_selected` global/form filters can select only an
eligible exact configuration from the accepted snapshot. Final response filters
and redirect/HTML validation still apply. Accepted-attempt replay stays generic
and does not reselect responses or plan tasks twice.

Each enabled notification/task independently evaluates the same accepted normalized
values before preparing a payload. Sources may be on any page; static Hidden is
available, Internal and conditionally excluded fields are unavailable. No new
normalization/default/prefill is performed to invent missing accepted values.
`logical_forms_action_should_run` starts with the computed match and retains its
existing extension override contract. A nonmatch creates a Skipped run with
`conditions_not_met` / “Conditions not met.” and no payload. Disabled tasks create
no run. Workers and Retry retain the decision and envelope; explicit Resend checks
current entry values, applicability, settings and predicates under existing locks
and versions. Entry editing alone does not send anything.

For authenticated saved-form Preview submissions the initial action context
includes `preview => true`. Core signs the surface with the browser attempt
across native and REST submissions. A provider may use that context to skip its
side effect while Preview continues accepting the entry.

The separate settings pages use compact bordered rows, native enable switches and
accessible Duplicate/Delete icons. Each card is named by its heading; Disabled
appears explicitly in inactive summaries. Add is in the shared header.
Add/Duplicate confirmation drafts start inactive and allocate IDs only on
Save. Move up/down buttons expose alternative priority with keyboard support;
default stays last. Editors reuse `Admin/ConditionsEditor`, PHP fixed controls and
the existing JS dynamic rule rows. Rules change locally until native Save. No-JS
Save preserves rules; editing them requires JS. The full field builder is not loaded.

Confirmation editors use Details and Response sections with General's panel,
heading and control styles. The redirect-query merge tag button sits beside its
input with JavaScript. The Page selector searches eligible pages by title with Tom
Select and uses the native dropdown when JavaScript is unavailable. Enabled
conditional logic shows a green dot alongside the rule count in Confirmations
and Notifications. Message/Page/Redirect controls, enabled/default protections,
conditional trigger, native no-JS fields, validation and Save behavior retain
their existing contracts. No action settings or storage keys changed.

`API::reorder_form_actions($form_id, $area, $ids, $expected_version)` accepts the
complete exact permutation in one area and returns the saved form. Malformed,
cross-area, duplicate, omitted and stale IDs are rejected. Postcommit
`logical_forms_action_order_updated($area, $order, $saved, $previous_order)` and its
`_FORM_ID` variant publish actual order changes, including add/delete.
The existing `logical_forms_conditions_editor_html` presentation filter applies
to the shared modal with an additional fourth target argument. Existing three-argument
callbacks retain their signature. `logicalforms:conditions.open` / `.close` carry
target, formId, actionId, area and element for action editors. Builder callers
receive their field/next target and fieldId. `logicalforms:action.conditions.before_change`
(cancelable) and `.change` carry that action context and the native `conditions`
predicate, bubbling from its action wrapper;
normal settings change/save/add/remove events continue through native forms and
verified receipts. No additional table, schema migration or REST route is required.

## Class responsibilities

Core registers its translated providers during `init`, after setting-control
registration and before `logical_forms_register_actions`. External providers still
register through that hook on frontend, admin and REST requests. The isolated
`Registry::core()` convenience factory remains available after init; the runtime
composition uses the same registry throughout and calls `register_core()` then.

| Class | Responsibility |
| --- | --- |
| `Actions/Action` | Configured identity/settings, type properties and derived metadata, shared settings operations and pure preparation. |
| `Actions/ResponseAction` | Supplies response policy; preparation returns a visitor-response descriptor. |
| `Actions/TaskAction` | Supplies task policy/payload version and frozen-payload validation/execution. |
| `Actions/Registry` | Registered type catalog plus fresh configured-instance factory. |
| `Actions/Configuration` | Structural reads, changed-instance validation, identity protection and postcommit configuration observers. |
| `Actions/FormActions` | Protected instance reads/patches over the existing versioned Forms writer. |
| `Actions/Dispatcher` | Explicitly resolve the required response after a newly accepted frontend submission. |
| `Actions/Responses` | Bound and validate final message/redirect descriptors and destinations. |
| `Actions/Providers/Confirmation` | Core message, published page or static URL response. |
| `Admin/Forms/Settings/Confirmations` | Native page and POST adapter for confirmation settings. |

The public `API` class is a facade. Providers extend `ResponseAction`, rather than
the facade, form record or admin page. Background providers extend `TaskAction`;
`Planner`, `RunStorage`, `Runner`, `BackgroundRequest` and protected `Runs` keep task planning, persistence,
execution and commands separate. See [Notifications](notifications.md).

## Configured objects and type handlers

Each actual saved action has its own object, following the configured Field model.
Type properties are protected `$type`, `$title`, `$area`, `$events` and `$execution`.
ResponseAction supplies `response`; TaskAction supplies `background` plus
`$payload_version` (default 1). `definition()` collects those properties and
`get_title()` into the existing native metadata array. Override `get_title()` for
translated titles; configured `$name` remains independent of the type title.

Task providers can opt in to manual retries of uncertain outcomes with
`$retry_uncertain`. The command always requires acknowledgement for an
uncertain run and requeues the retained payload on the same run. The default
also requires acknowledgement for a failed run that started execution.
Providers that distinguish an explicit rejection from an uncertain outcome
can override `retry_requires_acknowledgement()` for known failures. Entry cards
can use `can_retry()` to check the run metadata and
`Admin\Entries\ActionRuns::render_command()` for the protected Retry form.

The inherited constructor binds `$id`, `$name`, `$enabled`, `$event` and `$settings`
from a native configuration array. It performs no normalization, hooks, database
access or default filling. Getters include `get_id()`, `get_type()`, `get_title()`,
`get_name()`, `get_setting( $key, $fallback = null )` and `get_settings()`.
`to_array()` returns the native configured item without writing it.

Registry retains `register()`, `get()` and `all()`. `get()` returns the unconfigured
type handler; `create( $configuration )` instantiates that registered class afresh.
Use the inherited constructor, or preserve its optional configuration argument in
an override. A factory candidate may contain just type/settings or a complete
stored item. Factory construction checks native identity/shape, not the validity
of every setting. Validation belongs to the explicit operation below.

```php
$action = $registry->create( $item );

if ( is_wp_error( $action ) ) {
	return $action;
}

$settings = $action->prepare_settings( $form );

if ( is_wp_error( $settings ) ) {
	return $settings;
}

$canonical_item = $action->to_array();
```

`prepare_settings( $form )` normalizes a candidate, composes/validates declarations,
validates native values and provider rules, then publishes canonical settings on
that object only. Failed preparation retains its previous settings and original
error. `validate( $form )` checks already saved settings without normalization or
implicit default filling. The existing patch and complete-form save boundaries
remain separate; normalization/filter counts are preserved.

Providers declare controls with `settings_fields( $form )`. Consumers call
`get_settings_fields( $form )` for the filtered and validated declarations. This
method owns the existing settings-fields filter and Action resource bounds while
sharing Settings/Schema and custom controls/rules. It has no global schema cache:
Email recipient options are specific to the current form.

Preparation is now `prepare( $entry, $form )`, reading this instance's settings.
Confirmation preparation already returns its descriptor; there is no separate
`respond()` stage. Dispatcher validates before and after confirmation filters.
Task execution remains `execute( $payload, $context )` on the unconfigured type
handler after claim/lifecycle checks. It must use the saved payload, not current
settings. `Registry` no longer owns fields/prepare_settings/validate wrappers;
public FormActions/API reads and CRUD responses still use native arrays.

No new storage, migration, old-signature adapter or additional runtime class is
introduced. See [the acceptance report](</Users/Fitoussi/Documents/ChatGPT/WPGEO Development/logical-forms-planning/action-refactor-2026-10-29/REPORT.md>).

## Current versioned storage

`definition.actions` is part of form **document schema 5** (the collection itself
is unchanged by field conditions):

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
mutations use the held form version. Add confirmation alternatives through the
Confirmations tab.

New forms store this complete collection automatically. All stored forms must use
schema 5 with a structurally valid collection. There is no schema-2 read adapter,
lazy save upgrade or schema-1 numeric conversion. Corrupt/unsupported definitions
return errors without recovery writes. Owner data from earlier development formats
was converted once during the documented development cleanup.

A full-definition replacement on an existing form must retain `actions`, including
when a before-save filter transforms it. A client that omits it gets
a reload/conflict error, rather than erasing configuration or recreating defaults.
Partial General and Field APIs retain the collection. Current database structure
5 installs four tables, including action runs and numeric indexing, directly.
Form schema 5 includes field [conditions](conditions.md) and optional Action predicates.
Entry/index formats remain 1. No old-development
upgrade chain is added.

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
  enabled, event, settings and conditional_logic; the default must remain enabled and its event must
  remain submission.accepted. Supplied settings replace only those top-level keys.
  Switching the core mode clears the previous mode's union members, so supply all
  required members of the new mode. Unknown keys/native type failures are rejected.
- `add_form_action($form_id, $configuration, $expected_version)` and
  `delete_form_action($form_id, $action_id, $expected_version)` expose the shared CRUD
  signatures. Action creation resolves provider defaults and allocates the next ID;
  task deletion retains the counter and cancels/purges pending envelopes. The
  default cannot be deleted; rejected adds consume no ID. New confirmations insert
  before the required default. The UI opens new alternatives inactive; PHP callers
  can explicitly enable them.

All edits share the form version with Build and General Settings. A successful
change increments it once; canonical no-ops retain it. Stale versions return 409
without adopting a newer version or overwriting other edits. Trashed forms must
be restored. Provider/schema/filter errors retain saved configuration. The final
Forms conditional write still checks the held version after helper validation.
Saving configuration never dispatches a response, submits an entry or sends email.
There is no Actions configuration REST route or general anonymous dispatch API.
The protected internal worker route is declared by Http/ActionWorkerController
through the [central REST bootstrap](rest.md); it accepts only server-issued tickets.

## Integration settings editor

Register a task provider in the `integrations` area on
`logical_forms_register_actions`. On `logical_forms_register_form_settings`,
call `SettingsRegistry::register_action_screen( $slug, $type, $screen )` with
the provider's registered type. The declaration accepts a `title` and optional
`description`, `position`, `capability` and `header_actions`. The shared
editor supplies the per-form cards and switches, **Add new** and **Save
changes** in the header, the provider's settings controls, conditional logic,
and delete. **Duplicate** opens a disabled draft with the source action's
settings and conditions. **Save changes** opens the saved action's editor,
including after the first save of a new or duplicated action. Use the back
link to return to the list. The shared header shows progress during the save
and confirms a successful save after the redirect. All writes use the
existing capability checks and form version. The built-in
Notifications and Confirmations use the same list and save handler with
their provider-specific controls. Confirmation alternatives start disabled
and can move up or down. The required default stays enabled, unconditional
and last. A duplicate of the default opens as an ordinary disabled alternative.

Controls come from the provider's `settings_fields( $form )`. For a choice
list that depends on a remote service or the current form, set `selects` on
the screen declaration. Each entry is keyed by a provider setting and takes a
`choices` callable, a `placeholder` label and optional boolean `required` and
`searchable` flags. `searchable` is applied to the editor's select only; runtime
text declarations must not carry select-only presentation flags. The
callable receives the saved form and setting key and returns an array of
option values and labels, or `WP_Error`. Declare the empty value as `''` for a
string or `0` for an integer in the provider's settings. The shared editor
checks a changed selection against the current choices and can retain an
unchanged saved selection when choices are unavailable. The provider's
`validate_settings()` still runs on every save and should check the domain
rules. Choice callbacks run only in the editor.

Use each field's `group` to organize the editor. `details` places a control
with the action name. Declare other group keys and their translated headings in
the screen's `groups` map, in display order. Fields without a declared group
appear under **Settings**. The shared editor puts its enable switch beside
the title.

The screen's `merge_tags` map pairs a setting key with a merge-tag surface.
The shared editor adds a picker to mapped `text` and `editor` controls.
The provider resolves the saved template for that surface when preparing its
action payload.

An optional `before_render` callable can add content above the list and editor,
such as a setup notice. It receives the prepared screen data and `Controls`
instance. On a shared edit screen the callback runs inside the action form.
An optional `render` callable replaces the list and editor body. It receives
the prepared screen data and `Controls` instance. The data includes `form`,
`section`, `selection`, `list_url`, ordered `items`, the selected `item`,
and resolved `fields`. The shell supplies the title, notices and **Add new**
button. Custom templates supply their own Save control. To use the shared
save path from a custom template, post to the
current action editor URL and call
`ActionSettings::command_fields( $data, $item['id'] )` inside the form.
Submit `name`, `enabled` (0 or 1), `settings[key]` controls, the
`conditional_logic` JSON value and `command=save`. Place a hidden
`complete=1` after the settings inputs. Delete uses `command=delete` on the
editor route. A list switch posts `command=toggle` to `list_url` with the
same command fields and completion marker for that row. A screen that
handles its own writes can still use `SettingsRegistry::register_screen()`.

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

**Message appearance** is independent of the message format. `appearance: plain`
is the default when omitted and adds no surrounding background, border or box
padding. `appearance: notice` applies the notice box to the whole message. The
setting is available only for Message confirmations; Page/Redirect settings do
not include it. HTML and `{all_fields}` work with either appearance.

For a notice around only one section, keep Plain selected and use the documented
`logical-forms-confirmation-notice` class in the Code editor:

```html
<div class="logical-forms-confirmation-notice">
  <p>Thank you! We received your support request.</p>
</div>

{all_fields}
```

The selected section and whole-message Notice share one CSS rule. The class is
preserved by the existing WordPress post-content allowlist; scripts, event
attributes and unsafe URLs remain filtered. Plain does not strip HTML or remove
the recap's own formatting. No automatic content-length/HTML/tag detection or
rewriting of existing form settings is performed.

Existing plain-text configurations are not rewritten on read. The page converts
only its displayed draft to escaped HTML paragraphs/line breaks; saving explicitly
adopts HTML. API clients may retain plain text. Failed HTML input and held versions
remain available in Code mode, and the native textarea remains usable without JS.

Messages support the [shared merge-tag registry](merge-tags.md), `{field:N}` and
`{field:N.input}` for declared inputs such as `{field:5.first}`. See
[structured values and Name](name.md). IDs must
be positive canonical numeric IDs, but a missing/deleted field does not block saving
or reset the message. Its tag resolves to an empty value, even if an old entry still
contains a field value under that ID. Other text/HTML/tags remain intact. Current
canonical field values supply provider-formatted values; Dropdown/Radio use current
choice labels (including Checkboxes/Multi-select selections) with unavailable-value fallbacks, while entry storage/API retain raw
values. See [choices](choices.md). HTML substitutions are escaped before final KSES.
Unknown placeholders, ordinary braces and malformed field-tag spelling do not block
saving; they remain literal text for content/extension filters. Core expands only
its recognized tags. `{all_fields}` renders a visitor-appropriate submission recap
in confirmation messages. The picker uses the same registry as the resolver.
This content policy is separate from WordPress HTML sanitization and transport
validation; custom content cannot bypass those checks.

The `{…} Merge tags` button beside the editor opens a searchable nonmodal popover.
Groups include Form, Entry, Site and current Fields. Field labels include their numeric IDs.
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
itself remains static. Parameter **values** use the [shared merge-tag registry](merge-tags.md)
and automatic field tags from the accepted entry/form. Missing known fields yield
empty values. Unknown value placeholders stay literal, URL-encoded text. A brace in
ordinary message content is never treated as a configuration error.

`QueryParameters` splits ordered pairs without `parse_str()` key normalization.
It decodes static query text, expands raw known tags once, then RFC 3986-encodes each
name/value once. An field value containing `&`, `+`, `=`, `#`, Unicode or another tag cannot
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
Multiline field value values cannot be used in redirects. If resolved values exceed
these guards, the accepted submission keeps its entry and returns generic success.
Configuration validation never submits a form or sends email.

The query-parameter feature adds no new table, migration or endpoint. The native
adapter uses the existing nonce/capability/held-version API; failed and stale saves
retain their draft. Existing action normalization/validation/update, response filters
and settings JS ready/change/saved/failure hooks apply. Query-picker insertion emits
the existing settings change event. Response filters still run before mandatory final
validation; extension output never bypasses the destination guards.

Response providers return data, without printing, calling redirect functions or
doing external work:

```json
{"type":"message","format":"text","appearance":"plain","message":"Thank you."}
{"type":"message","format":"html","appearance":"notice","message":"<p>Thank you.</p>"}
{"type":"redirect","url":"https://example.test/thank-you/"}
```

Every message response must declare `format` as `text` or `html`. Its optional
`appearance` must be `plain` or `notice`; validation fills omitted appearance with
`plain`. The generic fallback is also Plain. Provider and
final-filter results pass through `Responses::validate()`. Invalid responses or
exceptions fall back to the generic plain-text message after the entry is accepted.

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
and field value-edit APIs do not invoke submission Actions implicitly.

Confirmations have no durable execution ledger. A process can stop after entry
commit but before response preparation. Notifications and integration tasks use
the durable runs described in [Notifications](notifications.md); neither path
promises exactly-once delivery.

## Extending a response provider

Declare type/title/area properties and implement these methods on `ResponseAction`:

- Inherit derived `definition()`. Current supported values are area confirmations,
  events `[submission.accepted]`, execution response.
- `settings_fields(array $form): array`: named settings with label, type and
  value_type; optional description, attributes and options map. `type` selects the
  UI widget; value_type remains the native data contract. The shared
  [settings contract](settings.md) supports native scalar/structured settings,
  custom controls, extension metadata and registered validation rules. String declarations may specify
  max_bytes up to 65,536 (default 4,000). Shared validation checks supplied
  keys/types/bounds; the provider validates required/conditional members.
  Description defaults to an empty string and attributes to an empty map. The
  common Action validates them after filters; the same presentation attributes and
  identity protections as [field settings](fields.md#setting-declarations) apply.
  They do not change provider validation or saved values. The shared action
  editor can include dedicated controls for a core provider.
- `defaults(): array`: complete initial native settings. Core collection creation
  uses its own default provider; an opt-in custom default must supply its defaults
  explicitly in the new form's collection.
- Optional `normalize_settings(array $settings, array $form): array`: canonicalize
  provider-owned content; base returns settings unchanged. Core filters HTML using
  WordPress post rules. Action::prepare_settings applies normalization and final
  schema/provider checks for both instance patches and complete form writes.
- `validate_settings(array $settings, array $form)`: true or WP_Error.
- `prepare(array $entry, array $form)`: bounded descriptor or WP_Error, reading
  configured settings, with no writes, external I/O or output.
- Optional `references(): array`: numeric field IDs used by this instance's
  configuration for optional provider introspection. Field deletion does not call it. The base implementation returns [].

See the opt-in [complete external provider](../../examples/response-action/ExampleResponse.php).
Core does not load it. A development integration can load its own provider class
and register it on `logical_forms_register_actions`:

```php
final class ReceiptRegistration {

	/**
	 * Register the integration's response type.
	 *
	 * @param \LogicalForms\Actions\Registry $registry Shared action catalog.
	 *
	 * @return void
	 */
	public static function register( $registry ): void {
		$result = $registry->register( new \Acme\Forms\ExampleResponse() );

		if ( is_wp_error( $result ) ) {
			// Handle the registration error without exposing secrets.
			return;
		}
	}

}

add_action( 'logical_forms_register_actions', [ ReceiptRegistration::class, 'register' ] );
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

The protected `Loader::actions()->type_fields($form_id, $type)` prepares declarations
for an unsaved action using the composed registry, current form context and existing
settings-fields filter. Existing `fields($form_id, $action_id)` reads that action's
provider declarations. Both require protected form access. Notifications uses this
shared path for both Add and Edit; it does not instantiate a separate catalog.

Core Visual/Code editors retain WordPress `wp_editor()`. Declared attributes apply
to the native Code textarea while preserving its ID/name and `wp-editor-area`
class; descriptions are escaped and associated with that textarea. TinyMCE retains
its own editor configuration rather than interpreting every native HTML attribute.
The `Admin/SettingEditor` adapter uses the WordPress HTML Tag Processor and installs
no persistent filters. There are no `control`/`help` metadata aliases or migrations.

## Hooks and page events

| Hook | Arguments / contract |
| --- | --- |
| `logical_forms_register_actions` | Registry; ordinary init after field registration. Register provider objects. |
| `logical_forms_action_settings_fields` | `$fields, $type, $form, $context` where context contains area. Result is schema-checked before use. |
| `logical_forms_action_settings_validation` and `_FORMID` | `$valid, $configuration, $form, $context`; true or WP_Error, with area/action_id context. Changed configurations only, after provider checks. A veto cannot bypass native checks. |
| `logical_forms_action_added`, `_updated`, `_deleted` and each `_FORMID` variant | `$configuration, $saved_form, $context`; after actual commit only, never execution. Added/updated/deleted describe committed configuration changes; the default remains protected. Exceptions are contained with a bounded diagnostic. |
| `logical_forms_confirmation_selected` and `_FORMID` | `$configuration, $entry, $public_form, $context`; initially the first matching alternative or default. A replacement must be an exact eligible configuration from that accepted snapshot. Invalid replacements try the default. |
| Existing `logical_forms_confirmation` and `_FORMID` | `$response, $entry, $public_form, $context`; post-provider final descriptor filter, then mandatory response validation. Message responses declare `format` as `text` or `html`. |
| `logical_forms_action_page_before`, `_after` | `$area, $form, $context` with action_id; trusted escaped output around the core editor, not new persistence controls. |

For global/scoped pairs the global hook runs first. Existing Forms before-save
and postcommit hooks still apply. Selection/provider/final-filter exceptions produce
the configured default or generic success. Hooks do not grant permission to skip versions, native validation
or transport verification. See submissions.md for accepted observer failure limits.

The native Confirmations page uses the shared minimal header, quiet sidebar and
flat content. It verifies capability, URL/submitted form and action identity, a
bound nonce, held version, complete native controls and completion sentinel.
Successful saves use a 303 and short-lived user/form/action/version-bound receipt.
Errors retain submitted input and its original held version. Submit the active
form from its standalone saved Preview to exercise the saved confirmation.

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

The protected writer still requires explicit field value-erasure IDs and performs
actual cleanup only on Save, under its existing form lock/version/transaction
checks. Approved local deletions carry those IDs so normal saves repeat no dialog.
PHP callers still deliberately supply confirm_delete_fields when necessary.

Deleting a field preserves the entire Actions collection and message. Numeric
field tags for absent fields render empty. No deletion-impact endpoint remains.
Custom providers retain their own validation responsibilities; there is no
automatic cross-feature dependency engine.

## Acceptance and limits

See [tests/README.md](../../tests/README.md) for disposable fixture setup and mandatory
cleanup, and the [acceptance report](</Users/Fitoussi/Documents/ChatGPT/WPGEO Development/logical-forms-planning/actions-2026-10-28/REPORT.md>)
for recorded checks. This milestone uses the current local WordPress/MySQL/PHP and
Chrome runtime; minimum-version, multisite and other-browser acceptance are not claimed.
Logical Profiles and the shared Settings folder remain unchanged.
