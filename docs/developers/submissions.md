# Frontend submissions and hooks

[Static visibility](visibility.md) keeps Hidden values subject to ordinary typed
validation. Visitor Internal values are replaced with server defaults before
logical_forms_submission_values; Internal skips visitor-only Required/repeat
checks but retains provider validation. Protected Entry CRUD is unchanged.

[Email confirmation](email.md) uses separate browser-only
`logical_forms[confirmations][ID]` transport. submit() accepts that map as an
optional third argument; active Email fields check it after primary validation.
It enters raw attempt identity, never canonical values, indexes, Actions or receipts.
Direct Entry CRUD continues taking one email string.

Field [conditional logic](conditions.md) now resolves applicability before value
validation. Conditionally inactive required fields are skipped; their values are excluded from
accepted entries, projections and downstream Action/merge-tag values. Active
candidates normalize once. Raw fingerprints, accepted replay timing and versioned
atomic creation remain unchanged. Direct entry CRUD retains its explicit-data
contract and does not implicitly apply frontend visibility.

Implemented October 27, 2026 on gmwdev.local. An active form embedded through
`[logical_forms id="13"]` now accepts native HTML POSTs. JavaScript is not needed.
Standalone Preview submits the last saved active form through the same pipeline.
The [Actions/Confirmations milestone](actions.md) adds saved plain/basic-HTML
messages and published-page/static-URL redirects. Entries administration is also
implemented. [Notifications](notifications.md) now plans durable task
intents atomically with accepted entries; mail happens after commit in the runner.
An integration editor remains deferred. The shared AJAX/reload adapter serves
navigation and final Submit. Optional JS navigation changes pages locally and uses
the native adapter only at final Submit; PHP-only validation is deferred until then.
See [multi-page transport](multi-page.md#browser-request-envelope).

## Saved Preview submissions

The administrator-only Preview page checks the WordPress session and a nonce
for the saved form. Native POSTs to that page must target the same form. Active
Preview uses the ordinary signed form controls, AJAX and upload endpoints.
Its credentials bind to the native WordPress session; confirmations return in
the accepted response without a private receipt GET.

A successful Preview submission creates an ordinary entry. Saved action rules,
notifications and confirmation messages or redirects apply as they do on the
public form. The Preview explains these effects before Submit. The saved
submission method controls navigation, and native submission works without
JavaScript. Inactive forms and the Appearance iframe remain read-only.

## Request and save flow

1. Verify privately issued scalar attempt controls, native-session binding when signed in, expiry,
   complete-input marker and bounded native field value shapes.
2. Look for an accepted attempt using the original field value fingerprint. Checkbox
   lists are deduplicated and bytewise sorted independently of current choices;
   reordering the same set is a retry, while changing it is a conflict. Bound the
   original request before reducing repeated selections. Structured map keys are
   recursively ordered for identity; nested lists retain order and duplicates.
   Identical retries return safe acceptance before current form validation or
   workflow hooks. Different field values under the accepted identity return 409.
3. Load the active form and check the version rendered to the visitor.
4. Filter input values, then run the shared Field API on every current field.
   Aggregate required/type/provider failures, including external providers.
5. Run additional business validation and spam classification. Spam is rejected
   without retaining an entry; the core honeypot is enforced only when the form's
   native `settings.honeypot` is true (the default).
6. Freeze canonical field values and query descriptors. Lock/recheck the owning form
   and atomically insert entry/index rows through the shared internal writer.
7. After commit, fire entry-created, global submission-accepted and form-specific
   submission-accepted actions. The shared Actions dispatcher resolves the required
   default from the accepted private configuration snapshot, then validates the
   provider and final confirmation-filter result.
8. Message responses render directly in the accepted POST response. Redirect
   responses use a direct 303 to a validated saved static
   destination plus explicitly configured, value-encoded query parameters. No receipt
   secrets or implicit field values are appended. See the [Actions guide](actions.md).

The HTTP adapter unslashes WordPress input exactly once. Visitor values use
`logical_forms[fields][2]` (or `logical_forms[fields][2][]` for multiple choices),
alongside signed metadata under the same `logical_forms[...]` root. Malformed outer/fields containers fail
before acceptance. The adapter passes the inner numeric-ID map to the
submission service and entry API as `field_values`. Only the namespaced field
transport is supported. Values match the current provider's string
or string-list declaration, or a native map for an `object` provider. Name validates
its inputs and returns part errors through this flow. See [Name](name.md).
Arbitrary top-level repeater lists remain future work.
The raw fingerprint sorts field IDs and includes the form/version; it preserves
original value bytes. Native browsers encode textarea line breaks as CRLF. An
integration simulating a native retry must send the same raw payload, not merely
an equivalent normalized value. Validation errors do not consume an attempt.

The shared internal `Entries/FieldValues` and `Entries/Creation` classes are not a
second public API. Protected entry APIs still require `manage_options`; anonymous
submissions do not impersonate administrators or use permission-bypass flags.
The internal `Loader::submissions()->submit( $controls, $field_values )` verifies the
browser context itself. Use `API::create_entry()` for trusted imports, not browser
submission credentials. API-created entries keep origin `api`; browser entries
use `submission`, with actor/user attribution taken from WordPress's current user.
No database schema change was needed; installed database version is now 4 after the [table rename](database.md).

## PHP hooks

Each new filter/action has a global name and a form-specific variant, for example
`logical_forms_submission_values_13`. Global runs first, scoped second. An error
returned by the global filter prevents the scoped filter from running. Callbacks
on the same WordPress filter should preserve an earlier `WP_Error`.

| Hook | Arguments | Return / timing |
| --- | --- | --- |
| `logical_forms_submission_values` | `$values, $form, $context` | Unslashed input field value map, before normalization/validation. Return a supported field value array. |
| `logical_forms_submission_validation` | `$result, $values, $form, $context` | Additional rules after core fields pass; initial result is `true`. Return `true` or `WP_Error`. Values are canonical and read-only for this stage. |
| `logical_forms_submission_is_spam` | `$is_spam, $values, $form, $context` | Return a boolean before persistence. True rejects; the core filled-honeypot rejection cannot be disabled through this filter. |
| Existing `logical_forms_entry_created` | `$entry` | Committed new record, whether from the entry API or visitor workflow. Existing signature is unchanged; no new form-specific variant was added. |
| `logical_forms_submission_accepted` | `$entry, $form, $context` | Newly committed nonspam visitor submission only. Not edits, imports or accepted retries. |
| `logical_forms_confirmation` | `$confirmation, $entry, $form, $context` | Final message/redirect descriptor after the selected ResponseAction. Revalidated; cannot rewrite stored field values. |

`$form` contains the public `id`, `version`, `title`, field definitions, layout and
presentation settings, rather than private administrative metadata or Actions
configuration. The dispatcher receives the private Actions snapshot separately. `$context`
contains only `form_id`, `form_version`, `origin` and server-verified `user_id`.
It contains no cookie, token, attempt hash, referrer or arbitrary request globals.

```php
add_filter(
	'logical_forms_submission_validation_13',
	function ( $result, $values, $form, $context ) {

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		if ( 'restricted@example.com' === ( $values[2] ?? '' ) ) {
			return new WP_Error(
				'email_not_allowed',
				'Please use a different email address.',
				[
					'field_id' => 2,
				]
			);
		}

		return $result;
	},
	10,
	4
);
```

Set error data `field_id` to attach the message to a current field and its summary
link. Omit it for a form-wide error. Multiple WP_Error codes/messages are supported.
The service wraps these errors with status 422 and safe `fields`/`messages` data.
Core field failures are returned before this hook, so business validation cannot
turn a failed required or Email check into a valid submission.

The initial confirmation is:

```php
[
	'type'    => 'message',
	'format'  => 'text',
	'message' => 'Thank you. Your submission has been received.',
]
```

Message providers and filters declare `format` as `text` or `html`. Plain text
is escaped and HTML is filtered with KSES. The [Actions guide](actions.md) covers
permitted markup, placeholders and bounded redirect descriptors. Unsupported descriptors,
empty sanitized messages, unavailable providers/destinations or confirmation
exceptions fall back to generic success. Known accepted retries return generic
success without rerunning provider/confirmation/workflow filters or repeating a
configured redirect. Refreshing a native POST returns generic accepted-retry
feedback without dispatching or revealing the previous rich answer output. Protected Entry API creation/value edits never
implicitly invoke submission Actions.

Pre-save exceptions fail safely without writing. Post-commit action exceptions
are contained and log bounded operational detail without field values or exception
contents. A throwing callback interrupts later callbacks on that same WordPress
hook; separate global/scoped acceptance dispatches remain isolated.

These hooks are not durable delivery jobs. A process may stop after commit before
callbacks run. Simultaneous attempts can both execute preparation/validation before
one wins the form lock; only the winning insert publishes creation/acceptance.
No exactly-once external delivery guarantee is made. Notifications/webhooks need
persisted action intents, outcomes and an explicit retry policy in their own pass.
No new shared field-validation override or frontend JS event API was added here;
the future JS submission adapter should expose its own lifecycle separately from
existing builder hooks.

## Browser context, feedback and caching

Signed-in forms bind to the authenticated WordPress user ID and native session
token. No form creates or requires `lforms_browser`; its retired constant remains
only as a diagnostic identifier for negative tests.
A user ID without a native session token cannot issue public browser credentials;
trusted imports continue to use the protected entry API. WordPress authentication
and REST nonce checks remain in place; the signed form token is still required.

Guest GET markup contains form identity/version and empty attempt controls.
Before the first upload, navigation or submission, JavaScript requests private
controls from `POST /logical-forms/v1/forms/{id}/attempts`, sending only the rendered
version. The no-store response contains an independent random attempt and a
signature covering site, form ID/version, attempt, two-hour expiry and actor realm.
The credential is a private attempt capability, not a persistent visitor identity.
One shared initialization promise per mounted form prevents concurrent uploads
from receiving different attempts. After initialization, failed or uncertain writes
retain the same controls; no automatic credential renewal or write replay occurs.

JavaScript-disabled visitors use an explicit **Open form** POST before entering
answers. That response renders fresh private controls without saving values,
creating an entry or sending account commands. Subsequent native validation,
navigation, uploads and accepted retries retain that attempt. Initial private
guest issuance is never allowed on a web GET. Cached HTML therefore cannot share
an attempt between visitors, including visitors without JavaScript.

Initial repeated embeds retain separate attempts even though their DOM IDs now use
the same saved form/field identities. Feedback still routes by saved form ID; see
[repeated embed limitations](frontend.md#predictable-identifiers-and-repeated-embeds).
Signing in/out or changing the native session invalidates earlier credentials.
Already open signed-in forms from before the context change require a refresh;
no stored-data migration or legacy-token fallback is used. A WordPress guest nonce alone
is not used as a visitor session or spam check.

Guest GET form markup may be shared by a page cache. Private POST responses,
authenticated markup, validation feedback and confirmations remain no-cache.
Changed form versions still require current markup; initialization never silently
substitutes a new version for stale controls. No persistent-data conversion or
legacy token-verification fallback is provided for already open old forms.

A valid incoming native login cookie cannot become a guest actor merely because
WordPress REST resets the current user after a missing REST nonce. Such requests
must use the native session and a valid nonce after refreshing the page.

Guest account actions have a separate exact-origin check, not a shared guest nonce.
Core's `Submissions\Origin` compares actual Origin, or HTTP Referer when Origin is
absent, against the configured site's scheme/host/effective port. Foreign,
conflicting, opaque, malformed or missing evidence fails before account effects.
Posted referers, caller context flags, Host and forwarding headers are not authority.
This check neither authenticates a visitor nor replaces upload ownership or spam
controls. User Registration retains its journal, approved feed, email proof and
one-time native sign-in guards.

AJAX permission errors `logical_forms_submission_token` and
`rest_cookie_invalid_nonce` show the shared, localized `sessionFailed` guidance:
refresh the page because the form could not be verified or has expired.
The adapter inserts plain text, focuses the alert and restores the
controls without replacing answers or automatically retrying. Unknown failures
retain the generic transport message; arbitrary REST error HTML is not rendered.
Native token failures use the same message. This improves recovery feedback;
it does not renew credentials, correct site URLs or bypass a rejected session.

Invalid POSTs render entered values with destination escaping, a linked error
summary and `aria-invalid`/associated field messages. Normal validation/storage
errors retain valid attempt controls for a safe retry. A native re-render replaces
invalid/expired credentials; an AJAX permission rejection requires a page refresh.
A changed form returns 409;
current labels/settings are rendered with the surviving entered field values for review.
If a field was removed meanwhile, its unsupported value cannot be saved.
Feedback is targeted by form ID; repeated copies of the same form on a page share
the submitted feedback while retaining distinct DOM IDs.

Payload JSON is limited to 1 MiB before normalization; HTTP content above 2 MiB is
refused when parsed controls are available. The final signed hidden control detects
PHP input truncation. PHP/web-server limits can reject or discard bodies before
the plugin runs; discarded input cannot be recovered. The token is not a bot filter;
the optional honeypot and size limits are basic controls, not comprehensive rate limiting.

General Settings → Spam protection controls `definition.settings.honeypot`.
When enabled, public output includes `logical_forms[website]`, the request must supply
that string control, and a nonempty value rejects submission before persistence.
The spam filter cannot bypass that enabled-trap result. When disabled, output
omits the trap and its absence or supplied value is ignored. External spam filters
still run. Cookie-bound signatures, held versions, truncation markers, validation
and retry protections are independent and remain required in both modes.

Receipts contain only a safe confirmation descriptor and form ID in a ten-minute
WordPress transient. URLs carry a random receipt secret; lookup is bound to the
same browser/WordPress session. Refreshing a receipt performs no entry write.
An expired/foreign receipt displays the ordinary form rather than exposing data.
No public entry retrieval endpoint is introduced. If temporary receipt storage
fails after commit, the current response displays success directly.

Retry guarantees last while the entry's request hashes remain and credentials
are valid. Trash retains hashes; permanent deletion ends that guarantee. Replays
never restore earlier field values over later edits. Form deactivation does not convert
an already accepted attempt into a new submission. No IP/agent/referrer is saved.

See [frontend rendering](frontend.md), [protected entries](entries.md),
[test instructions](../../tests/README.md) and the
[acceptance report](</Users/Fitoussi/Documents/ChatGPT/WPGEO Development/logical-forms-planning/submissions-2026-10-27/REPORT.md>).


The [database namespace guide](database.md) owns version-four rename/retry behavior.

## Background tasks after acceptance

The [Notifications milestone](notifications.md) now persists prepared task intents
inside the same entry/index transaction for the winning accepted frontend request.
Intent storage failure rolls back acceptance. Pure preparation/eligibility failures
record a failed/skipped/blocked intent without rejecting otherwise valid field values.
No mail/network work occurs inside that transaction or submission observers.
After commit, safe observers run and WP-Cron is requested. Accepted retries, API
imports/edits, Preview and invalid/spam requests create no automatic task intents.
Confirmation remains independent; see Notifications for worker/recovery hooks.


### Email execution timing

After entry/task-intent commit, Background mode immediately launches a protected
server-to-server worker request at shutdown, with cron as recovery. The site-wide
During submission option instead attempts newly committed Email jobs in the same
request before returning the visitor confirmation. Both share the same frozen
payload and claim/owner/outcome guards; mail failure never rolls back an accepted
entry. Imports/value edits and accepted retries still do not auto-send. See the
[Notifications guide](notifications.md) for disabled-cron behavior and hooks.
