# Notifications and durable task runs

[Password](password.md) credentials never enter notification payloads or merge
tags, including explicitly typed field tags. Its dedicated synchronous secret
handoff is separate from ordinary actions and their durable task storage.

[Internal fields](visibility.md) are omitted from automatic email {all_fields}
output. Hidden fields retain normal output, and explicit field/part tags may
deliberately include Internal values. Existing payload freezing and retries remain.

Implemented October 28, 2026. Notifications is a separate form settings page over
[shared Actions](actions.md), alongside General and Confirmations. Multiple basic
email notifications and entry-level recovery are Free. Value editing UI remains
Pro. [Shared action predicates](actions.md#conditional-actions-and-confirmation-priority)
now select each notification independently. An SMTP service, bulk resend
and a global run dashboard remain deferred.

The Notifications list uses compact bordered rows with the enable switch before
the name and Duplicate/Delete icons on the right. Disabled cards explicitly say
Disabled alongside their condition summary. Add notification is in the shared
header. Conditions use the same PHP-rendered
modal and typed field inputs as Confirmations and the builder, with All/Any but
no Show/Hide effect. Editing is local; native Save retains nonce/version guards.
No-JS Save preserves the configured predicate. Nonmatches create Skipped runs
without payloads, labelled “Conditions not met.” Retry cannot bypass a skipped
decision. Resend re-evaluates current configuration/values; Retry keeps a retained
original payload and does not re-evaluate predicates.

## Configuration and Email provider

The editor follows General's section layout: Details, Recipients, Sender and
Content. CC/BCC remain ordinary optional controls under Recipients, without an
Advanced disclosure. Filtered provider settings not in these known groups render
once in Additional settings using their existing declarations. Grouping is a
view concern, not a new provider API. Each recipient and sender input and the
Subject input has a merge tag picker. Reply-To appears below From email.
Message uses the Visual/Code editor. Native Save checks the form version and
retains invalid drafts for correction. The tag lists remain copyable without JS.
When the form has File Upload fields, Content also shows an Attachments picker.
Choose the fields independently for each notification. New notifications start
with no files selected.

Name/structured values use the existing frozen-payload flow. Whole-field tags
format the complete Name; `{field:ID.first}` and other declared inputs work in
subject/body, and `{all_fields}` includes one formatted Name row. Delivery uses
the frozen merge-tag output and rechecks ownership of any attachments. See
[structured values and Name](name.md).

New forms receive required Confirmation #1 and enabled Admin notification #2,
with Send to set to `{admin_email}`. The initial `next_id` is 3.
Actions have one monotonic numeric allocation sequence per form. Add, update,
disable, duplicate and delete use the existing protected Action API/form version.
Duplicate opens a disabled unsaved draft and allocates an ID only on Save. Removing
an action never reuses its ID. The required default Confirmation cannot be removed.

```php
use LogicalForms\API;

$created = API::add_form_action( $form_id, [
	'type' => 'email',
	'name' => 'Visitor receipt',
	'enabled' => true,
	'settings' => [
		'to' => '{field:' . $email_field_id . '}',
		'subject' => 'Your entry {entry_id}',
		'message' => '<p>Thank you.</p>{all_fields}',
	],
], $held_form_version );
```

Omitted new settings resolve through provider defaults. Settings updates are native
partial patches, validated through the same provider. A successful mutation returns
`action_id` and `form`; always retain the returned form version. All facade methods,
including configuration and run reads, require `manage_options` and ready storage.

Add-ons can declare notification settings through
`logical_forms_action_settings_fields` for the `email` type. The declared controls
and validation rules apply while the add-on is active. Existing notifications retain
saved values for unavailable controls through edits. Core validates the active
settings for delivery and rejects attempts to add or change an undeclared value.
The saved value becomes available to the add-on when it registers the control again.

| Setting | Values/default |
| --- | --- |
| `to` | Required address template or comma-separated list. Defaults to `{admin_email}`. |
| `cc`, `bcc` | Optional address templates or comma-separated lists. |
| `reply_to` | Optional single address template. Blank uses normal mailer behavior. |
| `from_name` | Optional plain-text template. |
| `from_email` | Optional single address template. Blank uses WordPress or SMTP defaults. |
| `subject` | `New submission: {form_title}`, maximum 255 bytes after expansion. |
| `message` | `{all_fields}`; Visual/Code HTML editor, maximum 64 KiB configured text. |
| `attachment_fields` | Optional list of File Upload field IDs as strings. Defaults to an empty list when upload fields are available. |

Preparation records the selected fields’ submitted attachment IDs in
`attachment_ids` when there are files. Both background and synchronous delivery
resolve those IDs against the owning entry and pass committed local files to
WordPress mail with their original filenames. A duplicate filename gets a
numeric suffix. A message can attach up to 50 files and 10 MB of raw file data.
Files that are missing, exceed the remaining limit or no longer belong to the
entry are skipped. Resend uses the current field selection and entry values.

Use a From email allowed by your mail service and put the visitor’s address in
Reply-To. A literal email or a merge tag from any field can provide an address.
Save validates literal addresses. Preparation expands tags against the accepted
entry and validates the resulting addresses. An entirely empty optional header
is omitted. An empty Send to, a malformed address or a header containing line
breaks fails the notification while the entry is accepted. At most 25 distinct
To/CC/BCC addresses share an envelope. Typed payloads are checked after all
planning filters and again immediately before execution.

Recipients, sender, subject and body use the [shared merge-tag registry](merge-tags.md)
and automatic field tags. Body also supports `{all_fields}`. Ordinary substitutions are escaped as text in HTML. The summary
uses current field labels and provider-formatted field values in a table. Dropdown/Radio
field values display current choice labels, including Checkboxes/Multi-select selections,
retaining an unavailable-value fallback;
the entry API still returns saved values. See [choices](choices.md). Missing field tags
render empty. WordPress paragraph formatting converts blank lines and single line
breaks in the resolved body. WordPress post-content filtering sanitizes the
resulting HTML. Prepared envelopes are bounded to 256 KiB. Sender name is bounded to 255
bytes; header values cannot contain line breaks. WordPress mail plugins can still
apply their normal transport filters. Any temporary From-name filter is removed
in `finally`.

Expanded email subjects fold line breaks and control characters into spaces and
stop at 255 bytes on a complete UTF-8 character. An empty expansion uses
`New submission`. Email body expansion stops when the content alone cannot fit
the payload budget. If the expanded message exceeds the serialized envelope
limit, the email body becomes a short notice with the entry ID. The complete
submission remains in the saved entry. An empty expanded body also gets a short
entry notice. These rules apply before planning filters. Filter output and
queued messages still have to pass the typed envelope, address, header, attachment
identity and size checks. The already-prepared body is not sanitized again or
compared byte-for-byte with current WordPress sanitizer output; harmless entity
normalization across WordPress upgrades must not invalidate a queued email.
Trusted PHP filters that replace the body own the safety of their replacement
HTML, including escaping any untrusted values they insert. These filters do not
accept browser-supplied envelopes. Retry executes the frozen body unchanged.

## Acceptance and background execution

A newly accepted **frontend** submission saves its entry, search index rows and all
notification/task intents in the same owned transaction. Failure to store an intent
rolls the transaction back. Eligibility/preparation failure instead records a safe
failed/skipped/blocked intent while keeping the valid entry. Planning is pure:
providers and planning filters must do no mail/network work. Confirmation remains
the independent visitor response, resolved after commit.

Only the winning accepted submission plans original intents. Browser retries,
receipt refresh, validation/spam rejection, Preview, protected entry creation/import
and field value editing do not automatically dispatch notifications. An importer may
explicitly request a protected current-data resend after creating an entry. Saving an Email configuration never
sends it.

`Actions/TaskAction` extends `Action` with `validate_payload()` and `execute()`.
Action type properties/derived definitions and configured-object settings are
documented in [Actions](actions.md#configured-objects-and-type-handlers).
Planner creates a fresh object per saved action, calls `validate( $form )` without
normalization, then `prepare( $entry, $form )`. Email reads its own settings and
freezes the same resolved envelope. Runner deliberately uses the unconfigured
type handler to execute that saved envelope; retry never reparses current settings.
Explicit resend still prepares a new run from current settings and values.
`Planner` freezes the prepared envelope; `RunStorage` stores private intents;
`Runner` claims and executes; `BackgroundRequest` starts bounded site-local work; `Runs` owns protected management. The public API is a
facade, not the class for extensions to inherit. See the opt-in
[external provider example](../../examples/task-action/AuditTask.php). Register it
on `logical_forms_register_actions` through the supplied Registry; it is never
automatically loaded by core. Integration providers can use the same task contract;
there is no generic Integrations editor in this milestone.

### Limits for visitor-addressed notifications

Automatic notifications with variable To, CC or BCC recipients share a limit
of **3 messages per destination address across the site** and **60 messages per
form** in each UTC clock hour. The planner checks the final envelope after
preparation filters and treats letter-case variants as the same address. It
counts recipients outside the fixed addresses in each header, including
recipients supplied by merge tags and filters. Literal addresses and the site
administrator selected with `{admin_email}` are fixed recipients.
The limits apply when a new notification is admitted, in both synchronous and
background modes. A queued message can be delivered in a later window.

When a limit is reached, the entry and confirmation proceed and the visitor
notification appears as **Skipped** with a reason and no queued email payload.
Separate notifications addressed only to fixed recipients send independently.
An administrator can explicitly resend a skipped notification from the entry.

Hosts can set positive integer limits in `wp-config.php`.

```php
define( 'LFORMS_NOTIFICATION_ADDRESS_HOURLY_LIMIT', 3 );
define( 'LFORMS_NOTIFICATION_FORM_HOURLY_LIMIT', 60 );
```

Reservations commit with the entry and its action runs. Concurrent submissions
share the same allowances. Counters use non-autoloaded WordPress options,
with keyed hashes for recipient addresses. The worker
removes expired counters in bounded batches. If the allowance cannot be checked,
the visitor run is skipped and the entry can still be saved.

### Sending mode and immediate background execution

**Logical Forms → Settings → Email** is the single **site-wide** sending editor;
each form's Notifications list links there. Background is the default; **During submission** is the synchronous
option for installations where loopback requests cannot run. This preference uses
its own non-autoloaded `lforms_email_delivery` option and held integer version.
It does not rewrite forms, allocate field/action IDs, or drain existing jobs when
saved. Native POST requires manage_options, the global `lforms_email_delivery` nonce, an exact command
and the held settings version; failed/stale drafts retain their original version.
It works without JavaScript. Success uses a user/version-bound receipt and redirects
back to the global Email tab. This UI relocation does not change the delivery service.

```php
use LogicalForms\Notifications\Delivery;

$current = Delivery::settings(); // Current native mode/version, no default write.
$result = Delivery::update( 'synchronous', $current['version'] ); // manage_options.
$effective = Delivery::mode(); // 'background' or 'synchronous', with the mode filter.
```

This is the feature-owned PHP preference service; no new REST management endpoint
or form schema is added. Invalid stored settings stay intact and execution defaults
to background. Invalid filter output cannot introduce an unsupported mode.

**Background:** after entry/intents commit, the composed runner collects only
just-committed queued IDs. At PHP shutdown it initiates a nonblocking site-local
POST immediately. The POST contains only an unpredictable 256-bit ticket; there are
no user cookies, recipients, field values, message content or caller-selected run IDs.
The server stores only the ticket's hash as an option name, with its owning blog,
five-minute expiry and bounded server-selected IDs. Options are non-autoloaded.

The internal REST route `POST /logical-forms/v1/actions/worker` requires that secret
in an exact JSON object: `{"ticket":"<server-issued secret>"}`. It is independent
of logged-in sessions and user nonces. The permission callback checks the credential
without changing storage: WordPress can call permission callbacks more than once.
The handler revalidates it, then a conditional database delete consumes the exact
stored credential once before work starts. Guessed, expired, wrong-site, replayed
or extra-argument requests fail with the same 403 code and no queue/message data.
Credentials in URL parameters or form-encoded bodies are rejected. WordPress rejects
malformed JSON with 400 and unsupported methods with its native route error (404).
OPTIONS discovery cannot execute work. Success is a native REST object containing
only `processed`, with `Cache-Control: no-store`.

The central [REST bootstrap](rest.md) registers `Http/ActionWorkerController`
beside `FormsController`. The worker controller owns JSON decoding, read-only
permission checks and REST responses; `Actions/BackgroundRequest` owns dispatch,
ticket verification and atomic consumption through the same runner.

The target comes from `Routes::url( ActionWorkerController::PATH )`, which uses
WordPress `rest_url()` and the shared namespace, supporting
pretty and plain permalinks. Only the native `rest_route` routing query parameter
is allowed; tickets never appear in URLs. No redirects or caller-selected destination
are accepted; local HTTPS verification follows WordPress's `https_local_ssl_verify`
policy. No admin-ajax worker endpoint or transport fallback remains.

Normal WordPress REST authentication/access restrictions still apply. A security
plugin blocking this route can prevent immediate processing; allow this internal
route through that policy or use cron/manual recovery or synchronous Email sending.
The worker never bypasses global REST authentication filters. A nonblocking request
cannot observe a later HTTP rejection, so overdue-queue detection remains relevant.

One request starts at most ten jobs within a ten-second loop budget; an individual
transport call may exceed that budget. A larger collection continues through a new
immediate request. Up to 100 IDs are coalesced per dispatch; excess bulk-programmatic
work remains durable for cron recovery. The normal form limit fits one collection.
No later browser request, JavaScript fetch or logged-in administrator is required.
A successful nonblocking dispatch is not proof of execution; durable run status
remains authoritative. Expired unused tickets are reaped on dispatch/maintenance.

**During submission:** after commit, newly accepted **Email** runs use the same
claims, owner checks, frozen payload, execution marker and result handling in the
initiating request, before the visitor confirmation is returned. No loopback or
cron is needed for those handoff attempts. Explicit Retry/Resend also respects this
mode and returns current run status. Other task provider types stay asynchronous.
Slow mail transport can delay the HTTP response; interrupted sending retains the
existing Unknown/recovery semantics. Work already claimed elsewhere is never sent
again merely to make a synchronous request finish. Entry API imports/edits still
never automatically dispatch notifications.

**Cron fallback:** the recurring one-minute tick and early scheduled wake remain.
They discover due work and call the same bounded runner. Disabling automatic
WP-Cron does not stop successful immediate requests or synchronous sends. If a
loopback fails, jobs remain queued. With `DISABLE_WP_CRON` and no external scheduler,
cron cannot rescue them: restore loopback processing, configure server cron, or
explicitly process pending work from entry details. A settings warning reports a
known dispatch error or overdue queued email. No automatic switch to synchronous
sending or automatic retry after execution begins is performed, avoiding duplicate
external effects. A server cron can invoke WordPress's normal scheduled callbacks.

Owner locks follow form → entry → run and release before mail I/O. Immediate,
synchronous, cron and protected manual processing share atomic claims/fenced
outcomes. A committed execution marker separates safe pre-execution recovery from
uncertain external effects. Opening entries or saving sending preferences sends
nothing. Deactivation clears only Logical Forms' two cron hooks; reactivation
resumes eligible work.

## Status and recovery API

| Status | Meaning/recovery |
| --- | --- |
| `queued` | Persisted, waiting for a worker. |
| `running` | Claimed; `execution_started_at` indicates effects may have begun. |
| `sent` | `wp_mail` returned true; accepted by the mail layer, not inbox delivery. |
| `failed` | Preparation failed, known handoff failure or recovery limit. Review settings; retry only with a usable frozen payload. |
| `blocked` | Provider/payload version unavailable; restore the compatible provider before retry. |
| `unknown` | Exception, stale execution or lost outcome after execution began. Mail may have been sent. Deliberate acknowledged Resend only. |
| `skipped`, `canceled`, `expired` | Conditions, a sending limit, an extension veto, cancellation or retention expiry. No automatic revival. |

There is **no automatic retry after provider execution begins**, including a false
`wp_mail` result: multi-recipient transports can partially send. Stale claims that
never entered execution can recover up to three times with 1/2/4-minute backoff.
A stale execution becomes Unknown. Fenced outcomes cannot overwrite newer state.
No database flag can promise exactly-once email delivery.

```php
$runs = API::query_action_runs( [
	'form_id' => $form_id,
	'entry_id' => $entry_id,
	'page' => 1,
	'per_page' => 20,
] );
$run = API::get_action_run( $run_id );
$retry = API::retry_action_run( $run_id, $held_run_version, [
	'request_key' => wp_generate_uuid4(),
	'acknowledge_possible_duplicate' => true,
] );
$cancel = API::cancel_action_run( $run_id, $held_run_version );
$resend = API::resend_entry_action(
	$entry_id, $action_id, $held_entry_version, $held_form_version,
	wp_generate_uuid4(), [
		'parent_run_id' => $prior_run_id,
		'acknowledge_possible_duplicate' => true,
	]
);
$processed = API::process_pending_actions();
```

Check `is_wp_error()` for every result. Query returns `items`, `total`, `page`,
`per_page`. The page size is bounded to 100. The optional `order_by` accepts
`id` (newest run IDs first, the default) or `updated_at` (most recent update
first, with higher run IDs first on ties). Only safe metadata is exposed: IDs, versions,
status, attempts/recoveries, timestamps, fixed diagnostics and `payload_available`.
Payload, addresses/BCC, message, claim token and command/trigger keys stay private.
Native entry detail shows the latest 20 runs with applicable recovery controls.

**Retry** requeues the same retained payload/run and does not rerun planning filters.
It immediately dispatches that run using the current sending mode.
**Resend** creates a new intent from current form configuration and current field values,
with both held versions. Provide `parent_run_id` when correlating a particular prior
attempt. Either operation needs a new opaque 16–128-character request key for each
intentional command. Repeated identical commands are deduplicated. An uncertain
prior outcome requires duplicate-risk acknowledgement; a currently executing run
blocks another resend. Cancel purges retained payload. A send already in progress
cannot be recalled: cancellation is recorded and its eventual outcome remains honest.

## Retention and lifecycle

The fourth current table is `{prefix}logical_forms_action_runs`; see
[database installation](database.md). No old-development migration/read adapter is
registered. Local table creation was a one-time development operation, with original
Forms/Entries/index rows retained byte-for-byte.

Sent/canceled/skipped/expired payloads are purged immediately. Other retained payloads
expire after seven days; queued/blocked work becomes Expired rather than sending
late. Safe terminal metadata expires after 30 days during maintenance, except
for custom event runs. Their metadata stays with the entry so a replay cannot
send again after maintenance. The same payload retention rules apply to all runs.

Saved field-value cleanup cancels pending work and purges retained envelopes for
affected entries in the same transaction. Entry spam/trash, disabled/deleted actions
and form trash also cancel/purge owned work. Permanent entry deletion erases owned
runs. Restore never resurrects canceled sends. Inactive forms may finish work
accepted while active. In-flight transports may already hold an envelope in memory;
cleanup cannot erase an email already handed to the mail service.

## Notification events

The **Event** setting defaults to **Form is submitted**. An add-on can offer
another trigger by registering its key and label on
`logical_forms_register_notification_events`. A notification saved with an
unavailable event keeps its selection while the add-on is inactive. Confirmations
and integration feeds continue to run on submission.

```php
use LogicalForms\Actions\Events;

function my_addon_register_notification_events(): void {
	Events::register( 'my_addon.review_completed', __( 'Review completed', 'my-addon' ) );
}

add_action( 'logical_forms_register_notification_events', 'my_addon_register_notification_events' );
```

Publish from trusted PHP after the operation succeeds and its result is saved.
Call outside an open database transaction and use the same occurrence ID every
time the same operation is retried.

```php
$result = Events::publish(
	'my_addon.review_completed',
	$form_id,
	$entry_id,
	(string) $review_id,
	[ 'review_number' => $review_number ]
);
```

Logical Forms uses the saved entry and the notification's conditions and
recipient limits. The call returns the number of runs recorded, zero on replay,
or a `WP_Error`. If publishing fails, retry with the same ID. An occurrence
with no enabled subscriber creates no run. The optional data is available as
`event_data` in notification filters and merge-tag resolver context alongside
the `event` key. An eligible failed notification can retry its prepared email
from the entry screen.

## PHP hooks

Sensitive account events can call `Events::register($event, $label, true)` to
declare synchronous owner delivery. These events remain selectable in Notifications,
but `Events::publish()` rejects queueing them. Their owner reuses Email's typed
settings/prepare/execute methods in the current request; clear verification or
password-setup URLs must never be persisted in ordinary action payloads. The
User Registration add-on records those handoffs in its account journal.

`logical_forms_action_editor_draft($item, $form)` filters a new, unsaved editor
draft only. Native validation, capability, nonce and held-version Save still apply.
The existing `logical_forms_action_settings_validation` context now also includes
the complete candidate collection as `actions`, for validation across multiple
notifications in the same atomic form save.

Each filter runs globally and then as `_{form_id}`; final core checks still apply.
Existing Action configuration hooks remain authoritative; no parallel Email CRUD
hook family is introduced. Before/prepare filters are trusted pure server-side
extension points, not browser data.

| Hook | Arguments after filtered value / observer arguments |
| --- | --- |
| `logical_forms_action_should_run` | bool/WP_Error, action, entry, private form, context; false creates Skipped. |
| `logical_forms_email_message` | typed message, action, entry, private form, context; revalidated. |
| `logical_forms_action_payload` | payload, action, entry, private form, context; revalidated. |
| `logical_forms_action_before_execute` | bool/WP_Error, safe run, context; veto only after lifecycle checks, before execution marker. |
| `logical_forms_action_retry_allowed` | bool/WP_Error, safe run, context; veto only after protected retry eligibility. |
| `logical_forms_action_run_created` | safe committed run, context. |
| `logical_forms_action_run_started` | safe claimed run, context; outside owner locks. |
| `logical_forms_action_run_finished` | safe persisted terminal run, context; includes expiration/cancellation. |

Current worker/recovery observer context is an empty array; run metadata supplies
reason/owner/version identity. Planner context is the verified submission context or
explicit resend context. Observer exceptions are contained after commit and cannot
replay transport. Planning/filter exceptions create a safe failed intent. Execution
gate exceptions fail before transport; execution exceptions produce Unknown. Never
log raw SMTP exceptions, body, recipients or credentials from these hooks.

## JavaScript hooks

Native POST remains authoritative with JavaScript disabled. Settings events bubble
with `area: notifications`, form/action IDs: `logicalforms:settings.ready`, `change`,
`save.before` (cancelable), `saved`, `save.failed`. Add/remove expose cancelable
`settings.action.before_add` / `before_remove` and verified `after_add` / `after_remove`.
New/duplicate draft creation is local navigation; the add lifecycle occurs on Save.

Entry commands expose cancelable `logicalforms:action.run.before` and verified
`action.run.succeeded` / `action.run.failed` receipts. Payload/addressing is never
sent to those events. Capability, nonce, owner and version guards remain mandatory
regardless of a UI veto. Forbidden requests return a guarded error; legitimate stale
commands return to the fixed owning-entry page with safe failure feedback.

See [test instructions](../../tests/README.md) for deterministic captured-mail tests.


### Sending/worker extension boundaries

| Hook | Arguments and behavior |
| --- | --- |
| `logical_forms_email_delivery_mode` | `$mode`; return background or synchronous. Invalid output retains the stored/default mode. Applies to newly dispatched core Email jobs. |
| `logical_forms_email_delivery_updated` | `$new, $previous`; after the independent setting commits. Observer exceptions do not turn a committed save into failure. |
| `logical_forms_action_background_request` | `$allowed, $run_ids`; before minting an internal ticket. Only strict true dispatches. A veto leaves durable work for cron/manual recovery; it never executes synchronously. No mail payload is exposed. |
| `logical_forms_action_background_failed` | `$safe_code`; diagnostic observer for credential storage, loopback or dispatch exceptions. No credential, raw transport error or mail data is passed. |

All existing should-run, payload, before-execute and run-created/started/finished
hooks retain their meaning in both modes. The product `logicalforms:settings.*`
DOM events use `area: email-delivery` on the native sending form: ready, change,
cancelable save.before, verified saved, and save.failed. Existing notification
configuration events keep `area: notifications`. Neither area changes the other's
held version or values.
