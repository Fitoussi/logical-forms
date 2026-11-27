# Reusable administration modals

`LogicalForms\Admin\Modal` owns one native dialog, registered content templates,
shared assets and keyboard/focus lifecycle. It has no Pro, licensing, installation,
save or submission behavior. `Admin\ProPreview` is its first consumer: it owns
contextual Pro/add-on copy and destination choices.

Register a presentation before the administration document head, in an already
authorized admin screen's asset callback:

```php
use LogicalForms\Admin\Modal;

Modal::register(
	'my-addon-introduction',
	[
		'header'  => __( 'My add-on', 'my-addon' ),
		'title'   => __( 'Make the next step easier.', 'my-addon' ),
		'intro'   => __( 'A short explanation of this feature.', 'my-addon' ),
		'content' => '<p>' . esc_html__( 'Your formatted content goes here.', 'my-addon' ) . '</p>',
		'visual'  => '<img src="' . esc_url( plugins_url( 'assets/example.svg', MY_ADDON_FILE ) ) . '" alt="">',
		'footer'  => __( 'Available in My add-on.', 'my-addon' ),
		'action'  => [
			'url'     => 'https://logicalforms.io/add-ons/',
			'label'   => __( 'Learn more', 'my-addon' ),
			'new_tab' => true,
		],
	]
);
```

`title` is required. `header`, `label`, `badge`, `intro`, `content`, `visual`,
`footer` and `action` are optional. Without a visual, content uses the full width;
without footer/action neither empty control is emitted. Plain text is escaped.
`content` and `visual` accept post-safe HTML through wp_kses_post(), including
SVG files in img elements or the shared CSS-mask icon helper. Inline SVG, scripts
and event attributes are not accepted. Images are inert until the template opens.
Action URLs are sanitized and escaped; an action without a usable label/URL is
omitted. Use public product information URLs or native destinations you own.

Keys use lowercase letters, numbers, underscores and hyphens, start with a letter
and have at most 64 characters. Namespace them for your consumer. Duplicate/invalid
registrations return false and cannot replace another presentation. Core's keys
are `pro-*` and `addon-*`.

Use a normal fallback link (or a type=button control when its host requires one):

```html
<a href="https://logicalforms.io/add-ons/"
	data-logical-forms-modal="my-addon-introduction"
	aria-haspopup="dialog" aria-controls="logical-forms-modal">Learn more</a>
```

The key connects the trigger to its presentation; a trigger ID is unnecessary.
Delegation supports controls inserted later, including builder option fragments.
Modified/canceled clicks retain their normal behavior. Unknown keys and browsers
without native dialog support leave fallback links alone. Nothing opens on load.

For an existing JavaScript handler, after the shared script loads:

```js
window.logicalFormsModal.open( 'my-addon-introduction', event.currentTarget );
window.logicalFormsModal.close();
```

open() returns false for an unknown key or an already open dialog. It accepts
registered keys rather than raw JavaScript HTML. The optional trigger receives
focus after closing; otherwise the previous active element does. The native
dialog supplies top-layer/inert background, keyboard focus handling and Escape.
Close button/backdrop dismissal, scroll lock and Ctrl/Cmd+S suppression are shared.
The intro association is present only when that presentation has an intro.
One active title/content instance is cloned at a time and removed on close.
The dialog is emitted once through admin_footer, outside all editor/save forms.
Current Core modal surfaces require manage_options; consumers retain their own
screen authorization and native write handlers.

## Explicit POST actions

An action may also supply `post => [ 'url' => $endpoint, 'fields' => $hidden_fields ]`.
The ordinary action `url` remains the navigation fallback; the modal renders a
separate POST form outside all editor/save forms. Hidden fields accept at most
sixteen bounded string values with simple identifier names and are attribute-
escaped. Invalid controls or unsafe URLs omit POST behavior. The consumer owns
nonce generation, permissions and the operation endpoint; Modal itself has no
installation/licensing command. Add a named consumer script to handle its own
explicit form submission. `logicalFormsModal.setBusy(true/false)` prevents close,
backdrop and Escape dismissal during an operation, with aria-busy feedback.

## Current feature previews and owner preference

Core enqueues previews only on the builder, form settings and entry detail screens.
Six locked palette fields, Calculation, No duplicates, action conditions, dashboard
entry editing, schedule and submission cap use feature-specific Pro previews.
Free field conditional logic stays editable and is not a Pro feature.

Unavailable Create Posts, User Registration, Front-end Editing and Help Scout add
preview links to Form Settings. Entry Editing is the Front-end Editing setting;
dashboard Edit entry belongs to Pro. Create User and Update User are explained
together in the User Registration preview. Native integration action tabs are
grouped under Integrations without changing their routes, providers or guards.
Previews do not register fake settings or action types.

Unavailable links share one **Additional add-ons** group without individual
badges. This includes Entry Editing, since it is not an integration. Purchase
previews use the existing readable muted text and subdued icons; management links
use normal text and icons. Hover/focus restores emphasis. Screen-reader action
context and ordinary fallback links remain available; links are not aria-disabled.
Registered Entry Editing returns to the main settings list; actual integration
tabs stay under Integrations. Empty groups are omitted.

These four sidebar previews use the following presentation states:

| State | Click / normal link fallback |
| --- | --- |
| Missing, without a nonempty saved suite key | Feature upsell / public product information |
| Missing, with a valid cached suite license | Short not-installed message with Install add-on / the corresponding card on Add-ons |
| Missing, with an invalid, unverified or expired saved license | Explicit license problem with Review license / Add-ons license section |
| Installed but inactive | Explicit Activate add-on button / native Add-ons page fallback |
| Real settings provider registered | Native settings tab, without a duplicate preview |

Missing add-ons use LicenseManager::catalog_status(), the same cached suite check
as the Add-ons page, including exact product identity and expiry. A nonempty key
alone is not a valid license. Empty, whitespace-only and malformed keys retain
purchase discovery; invalid/unverified/error records and expired licenses get
explicit same-tab license review. Installed add-ons are handled first and retain
activation/management independently of licensing. These local presentation checks
make no store request and grant no entitlement. Download eligibility, installation
and deactivation retain their Add-ons/SDK handlers; license verification remains
in the native Add-ons widget. Contextual
activation reuses its native permission/dependency/nonce command, with only
activation accepted at authenticated wp_ajax_lforms_activate_preview. It disables
the native fatal-error redirect for AJAX and returns JSON; the normal Add-ons
page retains its existing redirect behavior. No return URL is accepted. The
client blocks dirty/saving/busy editors before a write, keeps the modal busy,
shows plain-text errors in place, and reloads the exact current URL on success
so newly active providers register. Activation is site-wide, independent of
license status. Opening a preview makes no request or setup operation. Native
management links stay in the same browser tab, including without JavaScript.
This supersedes the previous suppression of installed/saved-key preview tabs.

The owner subsequently approved the same modal-destination rule for all twelve
Pro feature previews. Missing Pro without a saved key keeps the contextual
feature upsell and purchase action. Installed inactive Pro offers Activate add-on;
missing Pro with a valid cached suite license offers Install add-on, linking to
its card on Add-ons. This navigation starts no installation; the user clicks
Install on that card. Card anchors retain space below the admin toolbar. An unusable
saved license offers Review license with an explicit explanation instead.
The existing Pro field/option markers, positions, availability and markup remain
unchanged. Active Pro retains real fields and editors; an entered key never
registers or unlocks a provider. This supersedes the earlier deferral of Pro
owner-aware preview actions, without changing feature access or license guards.
Headers identify the actual product (Logical Forms Pro, Create Posts, Help Scout,
etc.) in both purchase and management states, without the generic Feature preview
tag, at the owner-selected 13px size. Inactive titles explicitly say the product
is installed but inactive.

## Help Scout symbol

At the owner's request, Core keeps a byte-identical preview/card copy of the
Help Scout add-on's assets/icons/helpscout.svg under assets/images/helpscout.svg.
It is the HelpScout-Mark-OnLight-OneColor.svg from the official brand bundle,
whose original attribution is in the add-on's assets/icons/README.md. Help Scout
owns the name/mark. Core and the active add-on use the same currentColor mask;
the shared card and placeholder use logical-forms-help-scout-icon. This allows
the correct icon before the add-on is installed. The add-on's asset is unchanged.

The [implementation/audit report](</Users/Fitoussi/Documents/ChatGPT/WPGEO Development/logical-forms-planning/pro-upsells-20261124/REPORT.md>)
owns acceptance, opportunities, scope and complete task-relative file inventory.
The [tab-flow follow-up](</Users/Fitoussi/Documents/ChatGPT/WPGEO Development/logical-forms-planning/addon-tab-flow-20261124/REPORT.md>)
owns the revised states, preservation checks and test-site-3 installation receipt.
The [activation follow-up](</Users/Fitoussi/Documents/ChatGPT/WPGEO Development/logical-forms-planning/preview-activation-20261124/REPORT.md>)
owns explicit activation, same-page/dirty-state acceptance and the latest review copy.
