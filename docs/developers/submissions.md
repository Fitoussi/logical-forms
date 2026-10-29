# Frontend submissions and hooks

Implemented October 27, 2026 on gmwdev.local. An active form embedded through
`[logical_forms id="13"]` now accepts native HTML POSTs. JavaScript is not needed.
Preview remains a protected, non-submitting display of the saved definition.
The [Actions/Confirmations milestone](actions.md) adds saved plain/basic-HTML
messages and published-page/static-URL redirects. Entries administration is also
implemented. [Notifications](notifications.md) now plans durable task
intents atomically with accepted entries; mail happens after commit in the runner.
An integration editor and AJAX/REST submission adapter remain deferred.

## Request and save flow

1. Verify scalar transport controls, browser/WordPress-session binding, expiry,
   complete-input marker and bounded native answer shapes.
2. Look for an accepted attempt using the original raw-answer fingerprint.
   Identical retries return safe acceptance before current form validation or
   workflow hooks. Different answers under the accepted identity return 409.
3. Load the active form and check the version rendered to the visitor.
4. Filter input values, then run the shared Field API on every current field.
   Aggregate required/type/provider failures, including external providers.
5. Run additional business validation and spam classification. Spam is rejected
   without retaining an entry; the first detector is a server-checked honeypot.
6. Freeze canonical answers and query descriptors. Lock/recheck the owning form
   and atomically insert entry/index rows through the shared internal writer.
7. After commit, fire entry-created, global submission-accepted and form-specific
   submission-accepted actions. The shared Actions dispatcher resolves the required
   default from the accepted private configuration snapshot, then validates the
   provider and final confirmation-filter result.
8. Message responses use HTTP 303 to a short-lived, browser-bound receipt GET on
   the same page. Redirect responses use a direct 303 to a validated saved static
   destination plus explicitly configured, value-encoded query parameters. No receipt
   secrets or implicit answers are appended. See the [Actions guide](actions.md).

The HTTP adapter unslashes WordPress input exactly once. `answers[2]` is separate
from `lforms[...]` controls. Current values must be strings keyed by numeric field
ID. The raw fingerprint sorts field IDs and includes the form/version; it preserves
original value bytes. Native browsers encode textarea line breaks as CRLF. An
integration simulating a native retry must send the same raw payload, not merely
an equivalent normalized value. Validation errors do not consume an attempt.

The shared internal `Entries/Answers` and `Entries/Creation` classes are not a
second public API. Protected entry APIs still require `manage_options`; anonymous
submissions do not impersonate administrators or use permission-bypass flags.
The internal `Loader::submissions()->submit( $controls, $answers )` verifies the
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
| `logical_forms_submission_values` | `$values, $form, $context` | Unslashed input answer map, before normalization/validation. Return a supported answer array. |
| `logical_forms_submission_validation` | `$result, $values, $form, $context` | Additional rules after core fields pass; initial result is `true`. Return `true` or `WP_Error`. Values are canonical and read-only for this stage. |
| `logical_forms_submission_is_spam` | `$is_spam, $values, $form, $context` | Return a boolean before persistence. True rejects; the core filled-honeypot rejection cannot be disabled through this filter. |
| Existing `logical_forms_entry_created` | `$entry` | Committed new record, whether from the entry API or visitor workflow. Existing signature is unchanged; no new form-specific variant was added. |
| `logical_forms_submission_accepted` | `$entry, $form, $context` | Newly committed nonspam visitor submission only. Not edits, imports or accepted retries. |
| `logical_forms_confirmation` | `$confirmation, $entry, $form, $context` | Final message/redirect descriptor after the selected ResponseAction. Revalidated; cannot rewrite stored answers. |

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
	'type' => 'message',
	'message' => 'Thank you. Your submission has been received.',
]
```

Legacy two-member plain-message filters remain supported. The [Actions guide](actions.md)
documents explicit HTML format, permitted markup, placeholders and bounded redirect
descriptors. Plain text is escaped; HTML is KSES-filtered. Unsupported descriptors,
empty sanitized messages, unavailable providers/destinations or confirmation
exceptions fall back to generic success. Known accepted retries return generic
success without rerunning provider/confirmation/workflow filters or repeating a
configured redirect. Refreshing a live message receipt preserves its formatted
message without dispatching. Protected Entry API creation/answer edits never
implicitly invoke submission Actions.

Pre-save exceptions fail safely without writing. Post-commit action exceptions
are contained and log bounded operational detail without answers or exception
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

The host-only `lforms_browser` cookie is random, HttpOnly, SameSite=Lax, and Secure
on HTTPS. It is a session cookie, not a stored answer. Each form instance has its
own random attempt identity and a signature covering site, form ID/version,
attempt, two-hour expiry, browser cookie and authenticated WordPress session.
Signing in/out invalidates earlier credentials. A WordPress guest nonce alone
is not used as a visitor session or spam check.

Ordinary shortcode pages establish the cookie and no-cache headers at
`template_redirect`, before theme output. The renderer also marks forms with
`DONOTCACHEPAGE` and attempts to prepare context. **Exclude pages containing forms
from full-page/CDN caches**: PHP cannot fix HTML already served by a cache.
Dynamic PHP embeddings must prepare context before output, for example call
`LogicalForms\Submissions\Browser::start()` at `template_redirect` on the specific
host page. If a new cookie cannot be issued after headers, rendering returns a
controlled token error. This is an internal first-pass integration requirement,
not an automatic integration with every builder/cache system.

Invalid POSTs render entered values with destination escaping, a linked error
summary and `aria-invalid`/associated field messages. Normal validation/storage
errors retain valid attempt controls for a safe retry. Invalid/expired credentials
are replaced with fresh credentials in the response. A changed form returns 409;
current labels/settings are rendered with the surviving entered answers for review.
If a field was removed meanwhile, its unsupported value cannot be saved.
Feedback is targeted by form ID; repeated copies of the same form on a page share
the submitted feedback while retaining distinct DOM IDs.

Payload JSON is limited to 1 MiB before normalization; HTTP content above 2 MiB is
refused when parsed controls are available. The final signed hidden control detects
PHP input truncation. PHP/web-server limits can reject or discard bodies before
the plugin runs; discarded input cannot be recovered. The token is not a bot filter;
the honeypot and size limits are basic controls, not comprehensive rate limiting.

Receipts contain only a safe confirmation descriptor and form ID in a ten-minute
WordPress transient. URLs carry a random receipt secret; lookup is bound to the
same browser/WordPress session. Refreshing a receipt performs no entry write.
An expired/foreign receipt displays the ordinary form rather than exposing data.
No public entry retrieval endpoint is introduced. If temporary receipt storage
fails after commit, the current response displays success directly.

Retry guarantees last while the entry's request hashes remain and credentials
are valid. Trash retains hashes; permanent deletion ends that guarantee. Replays
never restore earlier answers over later edits. Form deactivation does not convert
an already accepted attempt into a new submission. No IP/agent/referrer is saved.

See [frontend rendering](frontend.md), [protected entries](entries.md),
[test instructions](../../tests/README.md) and the
[acceptance report](</Users/Fitoussi/Documents/ChatGPT/WPGEO Development/logical-forms-planning/submissions-2026-10-27/REPORT.md>).


The [database namespace guide](database.md) owns version-four rename/retry behavior.

## Background tasks after acceptance

The [Notifications milestone](notifications.md) now persists prepared task intents
inside the same entry/index transaction for the winning accepted frontend request.
Intent storage failure rolls back acceptance. Pure preparation/eligibility failures
record a failed/skipped/blocked intent without rejecting otherwise valid answers.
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
entry. Imports/answer edits and accepted retries still do not auto-send. See the
[Notifications guide](notifications.md) for disabled-cron behavior and hooks.
