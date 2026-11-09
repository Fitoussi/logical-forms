# CAPTCHA: Turnstile first milestone

Configure **Logical Forms → Settings → Captcha**, save a Cloudflare Turnstile site
key and secret, then use **Test configuration**. Add the shared **CAPTCHA** field
to each form that needs verification. Existing forms are not modified.

The [plugin Settings page](plugin-settings.md) owns this global configuration;
the form editor still owns each form's settings and CAPTCHA field placement.

Use a Managed Turnstile widget and configure its allowed hostname in Cloudflare.
The field has a label, description, theme override and flexible/normal/compact
size. Plugin settings own the default theme. Secrets are stored in the
non-autoloaded `logical_forms_captcha` WordPress option, not encrypted storage.
They are never returned in public form definitions, widget configuration or the
admin password input. An empty password retains the existing secret; the explicit
Remove saved secret setting removes it. Global saves require manage_options and
the page nonce. The setup test uses saved credentials, manage_options and a REST
nonce at POST `logical-forms/v1/captcha/test`.

The November 4 Settings layout groups Configuration and Verification into the
same two-column section pattern as General form settings: 140px section labels,
a 20px gap and one aligned controls column capped at 640px. The first setting
label aligns with its section heading; inputs, Save and verification content
share the same left edge and available width. At the medium breakpoint the label
column narrows to 115px; at 1000px and below headings stack above their controls.
The existing compact header, reserved sidebar alignment and page width remain.
The visible Captcha title is restored with General's 27px/650 typography and
matching description spacing. Verification stays outside the native credentials
form, including its widget/token/status/test bindings. Missing credentials still
show setup feedback with complete section markup. This is product-owned PHP/CSS
presentation only; native save controls, nonces, values and provider options remain.

## Field and layout contract

- `Fields\Captcha` is a configured, display-only, full-row field; it has no entry
  value, default, prefill, Hidden/Internal visibility or conditional-logic editor.
- One challenge per form. It belongs on the final page and neither that page nor
  a containing Section may have enabled conditions. An unconditional Section is
  supported.
- CAPTCHA declares the shared `max_instances = 1` type capability. Ordinary
  fields default to `0` (unlimited). The same limit covers builder creation,
  duplication/group copying, field APIs and complete form validation; it is not
  saved as an administrator option or instance setting.
- Adding or dragging a new CAPTCHA from any builder page puts it in a full-width
  main row at the end of the final page, with visible sidebar feedback explaining
  that placement. A Section target is redirected to that same main boundary.
  Existing CAPTCHA moves remain subject to the final-page/unconditional rules.
  Limit failures show a visible sidebar alert and highlight the existing field.
- Complete form saves and Field APIs validate these constraints. Builder creation,
  duplication, group duplication, moves and resizing enforce the same intent
  locally; server validation remains authoritative. A failed field API operation
  can leave an allocated ID gap under the existing allocator contract.
  Instance-limit failures are checked before allocation and leave no ID gap.
- Builder/private previews are inert. The actual challenge runs on public forms,
  not while editing the form.
- Provider scripts load only for protected public forms and the setup test.
  Widgets use actual DOM mount elements and root-scoped token state, not global
  field-ID lookups.

## Submission flow

```text
signed browser/actor/version checks → accepted-attempt replay lookup
→ current public form/access → field validation + submission hooks + honeypot
→ CAPTCHA verification over HTTPS
→ existing locked transaction/version/duplicate check → entry + action runs
→ accepted hooks and confirmation
```

POST carries a separate browser-only map:

```text
logical_forms[fields][1] = ordinary value
logical_forms[verification][2] = Turnstile response token
```

`Submissions::submit($request, $field_values, $confirmations = [], $verification = [])`
accepts that fourth map. Normal transports call `Submissions::request()`, whose
Navigation adapter passes it only to final Submit. CAPTCHA does not run on Next
or Previous, and tokens do not enter retained feedback, value fingerprints,
receipts, entry values, indexes, notifications or action settings/runs.
Protected entry creation/update APIs remain independent of visitor challenges.

On a form with CAPTCHA, Next still runs ordinary field validation. The first
No duplicates lookup happens during the locked save after verification succeeds.
A verified duplicate returns the usual field error and takes the visitor back
to the page containing that field.

`Submissions\Captcha` resolves the configured field and delegates to the selected
`Captcha\Provider`. Turnstile uses the fixed HTTPS Siteverify endpoint, an
8-second timeout, no redirects, and a stable provider idempotency UUID for the
same attempt/value fingerprint/token. It requires success plus the expected
hostname and `logical_forms_FORMID` action. HTTP happens outside database locks.
Provider outage/configuration failures produce safe field feedback with HTTP 503;
invalid/missing/spent verification produces HTTP 422. No failure creates an entry.

Turnstile allows up to **five outbound verification calls per signed browser
attempt**. The allowance follows the attempt through its two-hour lifetime
across submission transports. Changing a field value or submitting a new
Turnstile token uses the same allowance. Missing or oversized tokens and errors
rejected before the provider call spend no slot. A call that reaches the
provider request step spends a slot even if the transport times out.

Exhaustion returns field feedback and HTTP 429 through REST. Reopening the form
page issues a fresh attempt. The protected configuration test uses its separate
admin path. The counter stores only a hash of the attempt, its expiration and
the number of calls. New attempts and worker maintenance clean up expired
counters in bounded batches after a short grace period.

Already accepted attempts recover through the existing receipt before another
provider call. The browser retains readiness after an uncertain transport and
allows PHP to recover that receipt even if local readiness has expired. Changed
payloads still conflict. An explicit rejected response resets the widget for a
fresh verification; an accepted AJAX response removes it.

All three modes—AJAX, page reload and JS navigation—verify on final PHP Submit.
The final page mounts the widget when visible. Expiry, timeout and provider errors
clear readiness; a locally expired token stops a new final request and resets
the widget. A blocked loader gives visible feedback and permits a later retry.

**Turnstile needs JavaScript.** A protected form explicitly says so without JS
and PHP rejects missing verification. Ordinary forms retain their no-JS behavior.
File staging still happens before final verification; this milestone does not
protect the upload endpoint against abuse or make uploaded URLs private.

## Extension surface

- `Captcha\Provider::public_options(array $options): array`: browser-safe options.
- `Captcha\Provider::verify(string $token, array $context)`: true or WP_Error.
  Context contains the expected action and server-owned operation identity.
  Public submission context also supplies the verified attempt hash and expiry
  as `attempt_key` and `attempt_expires`.
- `logical_forms_captcha_providers`: server-side provider map, initially Turnstile.
  Additional providers also need their own reviewed widget/settings integration;
  this milestone does not claim a universal client-side provider framework.
- `logical_forms_captcha_hostnames`: server-owned allowed hostname list,
  defaulting to home_url's hostname. Use for legitimate alternate public domains.
- `logical_forms_captcha_verified($form_id, $field_id, $passed, $error_code)`:
  observational outcome, not a verification bypass. No secret/token argument.
- Native bubbling events on the widget:
  `logicalforms:captcha.mounted/completed/expired/reset/error`. Their target is
  the widget container; no response token is included in event detail. Use
  addEventListener for these dotted native event names.

There is no token, key or raw provider payload logging added by this milestone.
Third-party WordPress HTTP debugging hooks remain outside that claim.

## Development testing

Official Cloudflare test keys are accepted only when WP_ENVIRONMENT_TYPE is
local or development. They are rejected in production at configuration and
verification boundaries. No test credentials ship as enabled defaults.

Cloudflare's current dummy endpoint returned success with hostname example.com
and no action during live acceptance, while its documented example uses
localhost/test. For the exact official dummy token with recognized official test
credentials in an allowed development environment, successful verification
therefore does not enforce real widget hostname/action context. Real credentials
always retain those checks; deterministic tests exercise mismatches separately.

See [Cloudflare testing](https://developers.cloudflare.com/turnstile/troubleshooting/testing/),
[server verification](https://developers.cloudflare.com/turnstile/get-started/server-side-validation/)
and [widget options](https://developers.cloudflare.com/turnstile/get-started/client-side-rendering/widget-configurations/).
Live acceptance used official dummy credentials, not a customer production
widget or an automated attempt to solve an interactive challenge.

Tests and commands are in [the test guide](../../tests/README.md). No new database
table, schema bump, migration, OAuth flow, Google/hCaptcha support,
Akismet integration or Logical Profiles change is included.
