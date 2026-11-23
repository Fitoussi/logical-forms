# Login-required forms

General → Access also offers **Hide form for signed-in visitors** and a plain
**Signed-in message** (up to 1000 characters). `hide_signed_in` defaults to false;
`signed_in_message` defaults to “You’re already signed in.” Blank text uses that
default. Signed-in visitors are denied by the same public access service before
rendering, public configuration, validation, uploads or submission; management
and entry editing APIs retain their own permissions. Conflicting Require login
and Hide form for signed-in visitors settings are rejected on Save. No existing
records are rewritten; the User Registration starter opts in explicitly.

General → Access contains **Require login** and **Logged-out message**. This is
a form-wide WordPress authentication requirement: every logged-in role may use
the form. It does not grant entry-management capabilities or add field role rules.
The default is public (`require_login: false`); no existing records are rewritten.

```php
$form = \LogicalForms\API::get_form_settings( $form_id );
$saved = \LogicalForms\API::update_form_settings(
	$form_id,
	[
		'settings' => [
			'require_login' => true,
			'login_message' => 'Please sign in to send your request.',
		],
	],
	$form['version']
);
```

`require_login` is a native boolean. `login_message` is plain multiline text up to
1,000 Unicode characters, sanitized on save and escaped on display. A blank
message uses “Please log in to use this form.” The login link is added separately
using `wp_login_url()` and returns to the local containing page, preserving its
query string and removing an old submission receipt. It does not preserve an
unfinished form across login or introduce a custom login/account interface.

## Runtime boundary

`Forms::check_public_access( $form )` returns true or a
`logical_forms_login_required` `WP_Error` with HTTP status 403. The current
WordPress user determines access; submitted IDs or role strings never authorize
a visitor. `Forms::submission_configuration()` applies the check before exposing
public configuration, so `get_public()`/`get_public_object()` share it with public
rendering, navigation and browser upload targets. Direct final submission and
page validation enforce the same rule; browser upload staging rechecks its held
target before filesystem work. Existing version/transaction guards reject a
configuration changed during processing.

The renderer converts this access error into
`div.logical-forms.logical-forms-login-required`, with a message and login link.
No fields, initial prefills, attempt credentials or form-specific enhancement
configuration are rendered for that form. The response is marked non-cacheable.
The normal logged-in rendering pipeline and authorized administrator Preview
remain available. Existing protected Forms/Entries/upload APIs retain their
independent capability checks; they are not public submission endpoints.

AJAX and reload navigation check PHP before Next. JS navigation intentionally
does not contact the server while changing pages; final submission still checks
PHP. Native no-JS navigation uses PHP in all three modes. After logout/session
expiry, an old signed attempt or REST nonce cannot authorize submission or upload.
AJAX may report the existing WordPress nonce/session error; refresh displays the
login notice. Native requests redisplay the login notice immediately. No background
session polling is added, and an unfinished submission is not accepted or stored.

Login-required forms do not make already uploaded attachment URLs private. The
existing File Upload public-by-link policy is unchanged. Exclude personalized
form pages from full-page/CDN caching; PHP no-cache headers cannot repair a page
served by a cache before WordPress runs.

## Extension points

Existing `logical_forms_form_settings_validation`, versioned form APIs and
`logical_forms_form_settings_section_before/after` hooks apply; the General
section key is `access`. The presentation filter
`logical_forms_login_required_html( $html, $form_id, $destination )` can customize
the logged-out notice. It receives escaped built-in markup and a local return
destination. Extension output is trusted HTML and should be escaped appropriately.
Changing the notice does not bypass PHP access checks.

`logical_forms_public_access( $access, $form )` runs before the general access
rules and may return `WP_Error` to impose an integration requirement. It cannot
override the native Require login or Hide signed-in checks with a true result.
Update User uses the existing login-required error/renderer and editable General
message to require its authenticated audience independently of the general toggle.

Role restrictions, schedules, quotas and CAPTCHA remain separate milestones.
This feature adds no table, schema migration, entitlement gate or compatibility
adapter. See the maintained login-required acceptance report for test evidence.
