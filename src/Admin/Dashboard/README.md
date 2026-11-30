# Dashboard framework

Revision **0.4.0-dev.21**. Logical Forms holds the source baseline.
Appearance follows the canonical
[admin design reference](</Users/Fitoussi/Documents/ChatGPT/WPGEO Development/ODDLY-LOGICAL-ADMIN-DESIGN-REFERENCE.md>).

This folder owns the page shell, menu/tab lifecycle, controls, templates, theme,
JavaScript and asset builder. Product definitions, translated strings, defaults,
validators, storage and independent commands live outside it. See the executable
[product host](../Dashboard.php). Framework lifecycle fixtures live under
`tests/`; they are neither runtime screens nor runtime storage services.
The workspace [API proposal](</Users/Fitoussi/Documents/ChatGPT/WPGEO Development/ODDLY-LOGICAL-SETTINGS-API-PROPOSAL.md>)
records the design and callback examples; this README describes the implementation.

## Folder responsibilities

```text
Dashboard/
  Framework.php              Page lifecycle and callbacks
  Configuration.php          Validation of presentation and route declarations
  Navigation.php             Menus and tabs
  Page.php                   Optional object-based page definition
  Screen.php                 Full-page layout and notice policy
  UI/
    Assets.php               Control assets, labels and theme options
    Controls.php             Native controls, panels, grids and feedback
    assets/                  Control styles and JavaScript
    templates/               Control types and shared label/help/error partials
  templates/page.php         Complete settings-page shell
  templates/footer.php       Optional dashboard credit and links
  assets/                    Page shell theme and shared asset build
```

Settings UI renders controls and loads their assets on any WordPress admin
page. Its PHP classes and templates live under `UI/`. The Dashboard uses
these controls and enqueues its shell stylesheet separately. Keep the full
Dashboard folder as the source-copy and build unit for current integrations.

Revision 0.4.0 adds optional plain-text `tooltip` alongside visible `description`
for native controls. PHP help disclosures work with click/tap and Enter/Space
without JS; shared JS adds hover/focus, pinning and Escape/outside dismissal within
each owner. `help_for` is the host-translated `Help for %s` accessible label.
Tooltips are supplementary; keep required instructions and errors visible.

`Controls::toggle( $args )` shares checkbox arguments/transport and uses native
checkbox checked state with switch semantics. It is an explicit presentation
choice for on/off features, not automatic saving. `Controls::label( $args )`
lets custom renderers reuse the same label/help partial. See the product
[settings contract](../../../docs/developers/settings.md) for Field/Action usage.

Revision 0.2.0 moves the public class to Dashboard\UI\Controls. Direct consumers
must update their imports. Framework::ui() still provides the same control methods
and argument shapes. The page shell and asset build paths stay in place.

## Host class

Extend Dashboard\Framework outside this folder. Implement protected
configuration(): array, then call public final register() before admin_menu.
It returns true or WP_Error and is idempotent after successful registration.
The host reports errors. No work runs merely from including a class.

| Configuration | Meaning |
| --- | --- |
| prefix, instance | Immutable request identity and DOM instance; instance defaults to main |
| ui_prefix | Optional CSS and asset prefix; defaults to prefix |
| slug, title, description | WordPress route base, product title and optional supporting text |
| capability | Required root gate; page/tab gates can add restrictions |
| default_page | Known page ID; otherwise first permitted page |
| show_navigation | Boolean, default true; render the product page navigation across the top. WordPress sidebar registration and local page tabs are independent. |
| menu | title, optional parent slug, icon and position; null parent creates a top-level menu |
| assets | Trusted absolute build path, URL and host version |
| strings | Host-translated labels for pages and controls |
| notice_callbacks | Allowed host notice callables; defaults to none on these full-page screens |
| pages | Associative map of stable page IDs in display order |

Prefix/instance use lowercase ASCII letters, digits, underscore or hyphen, begin
with a letter and have at most 40 characters each. They must identify the host
uniquely. A PHP namespace remains a separate requirement.

Pages accept title, menu_title, description, capability, width (standard or wide),
optional slug (an explicit WordPress menu key),
optional boolean show_navigation override, optional header_actions and section_actions callbacks,
and either content callbacks or tabs. menu_title opts a page into the WordPress
submenu. Without an override the default page uses the root slug; others use
{slug}-{id}. An explicit default-page slug also becomes the WordPress root-menu
destination, keeping the landing-page choice independent of product URLs. Header page
navigation includes accessible pages in configuration order when enabled. Hiding
it does not remove or reroute WordPress menu entries. Local/nested tabs still render.

`header_actions` renders controls in the compact header or beside the page heading.
`section_actions` renders controls beside horizontal section tabs below the header.
Both callbacks receive the prepared view after a successful load and discard partial
output if the callback throws. Callbacks print destination-escaped controls outside
the automatic settings form. Independent writes still need their own guarded handlers.

Tabs accept title, description, capability and either content callbacks or
children. Pages can declare default_tab; parents can declare default_child.
Two tab levels are supported. Containers have no content/save callbacks.
Omitted routes use permitted defaults; explicitly unknown or forbidden routes
return an error. Only configured callables can execute.

Public final url($page, $tabs = [], $query = []) returns a permitted registered
URL or WP_Error. Extra query arguments cannot overwrite routing keys.
Protected final ui() supplies this instance's Controls object.

## Navigation visibility and heading actions

```php
protected function configuration(): array {
	return [
		// Other required identities, menu and assets omitted here.
		'show_navigation' => false,
		'pages' => [
			'forms' => [
				'title' => 'Forms',
				'menu_title' => 'Forms',
				'header_actions' => [
					$this,
					'render_add_form',
				],
				'render' => [
					$this,
					'render_forms',
				],
			],
			'settings' => [
				'title' => 'Settings',
				'menu_title' => 'Settings',
				'show_navigation' => true,
				'render' => [
					$this,
					'render_settings',
				],
			],
		],
	];
}
```

Root/page flags must be actual booleans. The page override takes precedence.
Existing hosts that omit the option continue to show navigation. Logical Forms
opts out globally; its WordPress sidebar pages remain available. Revision 0.3.0
adds this option and heading-action slot without changing storage or controls.

## Callback contract

| Callback | Arguments | Return |
| --- | --- | --- |
| load | registered route: page and tabs | values/version/data array, or WP_Error |
| render | prepared view | Prints escaped product content |
| save | untrusted unslashed settings array, registered context | true, or WP_Error |
| after_render | prepared view | Prints escaped content after the automatic form closes |

load defaults missing values/data to arrays and version to an empty string.
The view also contains route, errors, error and readiness state. Load failure
prevents ordinary rendering and save dispatch. Callbacks can be public methods,
functions or closures. Render callbacks own output escaping; Controls escape
their own markup. Callback exceptions show generic feedback without partial content.

A node with save must have load/render. It gets one automatic form, Save button,
route-bound nonce, held version and dirty feedback. Its renderer prints controls
without another enclosing form. Read-only nodes get no form.

Only POST with {prefix}_{instance}_action=save dispatches this command.
The lifecycle checks root/ancestor/destination capabilities and the route-bound
nonce before save. Input comes only from settings[...]; values still need product
validation. Context includes page, tabs, prefix, instance and the **posted** version.
It never trusts posted actor IDs. Product write APIs must enforce authority and
compare the held version against their authoritative data.

Return true only after persistence succeeds. The framework redirects to the same
registered destination. WP_Error retains submitted values/version. Optional error
data fields supplies keyed messages; values can supply a host-prepared redisplay
projection. Password controls always render blank. Hosts must redact other secrets.

Independent commands belong in separate forms via after_render, with their own
capability/nonce/handler. They can run before output in load. Product CAPTCHA
configuration testing is an example of an independent protected command.

## Full-page screen policy

Only an actual registered page's load hook enables Screen. Its prefixed body class
removes the WordPress content gutter/wrapper margins and fills at least the space
below the admin bar. The cream body/content canvas continues through the footer.
Content keeps its standard/wide maxima and internal gutters. Embedded roots do not
stretch to viewport height or change their host's notices/background.

Like the existing Profiles Notices class, Screen suppresses unrelated callbacks
on admin_notices, all_admin_notices, network_admin_notices and user_admin_notices
before those callbacks render. This affects the current page request only.
Inline validation/save feedback is outside these hooks and remains visible.
Pass trusted callables in notice_callbacks to preserve required host notices,
for example [ [ Installer::class, 'render_notice' ] ]. Registration rejects invalid
callables. The original callback form/instance must match the registered callback.
Other WordPress pages retain their normal notices.

## Controls

All methods use immutable context; no static/global current prefix exists.

| Method | Purpose |
| --- | --- |
| id(string $key): string | Deterministic {prefix}-{instance}-{key} ID |
| input(array $args): void | text, email, URL, search, password, number or date |
| select(array $args): void | Native single/multiple select, optgroups, optional searchable enhancement |
| choice_group(array $args): void | Labelled radio or checkbox group with a value-to-label options map |
| checkbox(array $args): void | Checked state and optional unchecked fallback |
| textarea(array $args): void | Multiline text |
| grid_start()/grid_end() | Responsive panel grid |
| panel_start(array $args)/panel_end() | title, description and half/full width |
| notice(string $message, string $type = 'info') | Escaped status feedback |
| enqueue(array $assets): bool | This context's styles/script; false if built files are unavailable |
| scope_start(bool $embedded = false)/scope_end() | Independent root; optionally nested without page margins/header |

Arguments retain the original Profiles shape: explicit id/name/label,
value/options, attributes, description/description_links, error, label_hidden,
checked/unchecked_value and searchable where applicable. Native submission names
remain host-owned. Use unique keys per instance and distinct instances for repeated
forms. Help/error/label relationships and bounded native/data/aria attributes are
preserved. Incompatible posted display shapes do not become attribute strings.

A checkbox or toggle with explicit `'name' => null` renders a local control for
JavaScript interactions. It keeps its ID and label and contributes no entry to
the native form payload, including when an unchecked value is configured.

Standalone example:

```php
use LogicalForms\Admin\Dashboard\UI\Controls;

$ui = new Controls(
	[
		'prefix'   => 'myplugin',
		'instance' => 'editor',
		'strings'  => $translated_labels,
	]
);
```

Enqueue before the admin head, then open/close scope around the content.
Standalone Controls loads the UI stylesheet and script. The Dashboard loads
its page stylesheet separately, with the UI stylesheet as a dependency.
Control styles are scoped to `{prefix}-settings-ui` and use built-in defaults
when the host supplies no CSS variables. Set variables such as
`--{prefix}-admin-input-border`, `--{prefix}-admin-control-radius` or
`--{prefix}-admin-control-height` on a host wrapper to customize the controls.
Add data-settings-form to opt a form into dirty tracking. data-settings-dirty
marks its hidden status; the closest owner receives settings:dirty with
{form, dirty}. data-settings-disable-when-dirty opts a separate action into
disabling. Native reset synchronizes enhanced selects.

## Assets, copying and updates

All source assets and the builder stay in this folder. The host build.js calls:

```js
await require('./src/Admin/Dashboard/assets/build.cjs').build({
  root: __dirname,
  output: path.join(__dirname, 'build'),
});
```

Install locked host development dependencies: esbuild, Sass and Tom Select 2.6.2.
Outputs include `css/settings.css` for the Dashboard and `css/settings-ui.css`
for the controls, along with minified copies, `js/settings.min.js` and its map,
`images/settings-symbol.svg` and `licenses/settings.txt`. Include compiled assets and
notices in eventual runtime packages; omit raw assets/tools/tests/maps. Host watch
and editor build-on-save patterns must include this folder's sources.

Compiled CSS contains a reserved olsettingsprefix token. Assets replaces it with
the validated prefix when attaching inline styles to WordPress. The same CSS build
works across prefixes without editing Sass per plugin. Only local roots/component
classes receive the component theme. Registered Framework pages additionally mark
body with {prefix}-settings-screen: this removes WordPress wrapper gaps and colors
the full canvas. Standalone/embedded Controls do not add that class or alter the
host canvas. Repeated instances of one prefix share its theme; distinct prefixes
can override local custom properties independently. Inline CSS is a deliberate first-version tradeoff and
duplicates styles for independent prefixes.

Host Sass can pass its UI prefix to the compact `text-control`, `select-arrow`,
`divider`, and `secondary-action` mixins to emit host-prefixed custom properties
directly. The shared build uses the reserved token by default.

The external bundled script uses {prefix}-{instance}-settings handles. Its script
tag carries the owner; roots carry identity and translated JSON labels. It mounts
only matching roots once and filters DOM operations by closest owner, keeping
nested instances separate. Tom Select is bundle-local; there is no product global.
Native controls/save work without JavaScript. Dirty instances request the browser's
single native beforeunload prompt.

For another plugin, copy the entire folder to `src/Admin/Dashboard/` and
mechanically replace the leading PHP namespace and package segment
`LogicalForms` with that host's segment. Keep the product adapter in the parent
`Admin/` directory, alongside the reusable module.
Integrate the builder and regenerate the host Composer autoloader. Integration
tests prove two copies with different namespaces load in the same request.

For compatible updates, replace the folder, repeat only namespace adaptation,
rebuild assets, refresh autoloading and run host regressions. UI\Assets::VERSION
identifies module changes; PHP asset versions also include built file modification
times. Breaking contracts require documented adapter changes. Adoption by other
plugins remains separately scoped.

Screen, UI\Assets and Navigation are internal. The extension surface is Framework, UI\Controls
and the contract above. Shared PHP passed a PHPCompatibilityWP 7.4+ scan; runtime
acceptance used PHP 8.5.3. Logical Forms still declares PHP 8.3. WordPress 6.5 is the
declared baseline and was checked statically; a minimum-version runtime matrix
remains future work.

## Dashboard presentation

- `header_style` accepts `normal` (default), `compact` or `none` at the root or
  page level. Compact mode places page actions in the header. Normal and
  headerless pages place them with the page heading. Use `show_heading` to
  control heading visibility independently.
- `navigation.sections` accepts `horizontal`, `header` or `sidebar`.
- `header_navigation` optionally lists registered page IDs to show inside the
  product header, using the normal capability-aware URL/current-page renderer.
  It defaults to an empty list and is absent on headerless form workspaces.
  Logical Forms supplies Forms, Settings and Add-ons on its general screens.
  `navigation.children` accepts `horizontal` or `sidebar`. A header tab row
  falls back to horizontal content tabs when the header is absent.
- `branding` accepts a `logo_url` and a `show_maker` flag for the normal header.
  A bounded `theme` map sets instance-scoped color tokens. Product CSS owns
  screen widths and visual treatments specific to Logical Forms.
- `show_footer` defaults to `false` and accepts a boolean at the root and page
  levels. Declare footer content at the root in `footer`. Its optional
  `credit` accepts `label`, `url`, and an optional decorative `logo_url`.
  Its optional `version` string appears as plain installed-version text beside
  the credit. Logical Forms supplies its runtime version constant. Footer
  positioning and scrolling remain unchanged.
  Its optional `links` list accepts `label` and `url` for each link, in display
  order. A link can also supply `icon_class` for a decorative icon styled by
  the host and `aria_label` to supplement the visible label with context.
  Set `footer.new_tab` to `true` to open the credit and all footer links
  in a new tab. It defaults to `false`. The shell renders the footer below the
  page content when enabled and at least one item is supplied. On full-page
  screens it fills the available height on short pages, with the footer at the
  bottom. On longer pages the footer scrolls after the content. Its links use
  the page content gutters.
- Keep the page's `slug` or use `routing.page_slugs` for explicit WordPress
  slugs. Both declarations must agree when used together. Root or page
  `routing` may set `tab_key` and `subtab_key`.

A successful loader may return a `presentation` map alongside its view data.
It can override `header_style`, `show_footer`, `navigation` and `width` for the resolved
screen. Set `render_heading` to false when the screen supplies its own heading.
The framework retains the declared shell if loading fails. Presentation never
changes the selected route, its callbacks, or its permissions.

## Host integration

The `pages` map accepts the existing arrays, `Page` objects or an array
containing a `page` object and declaration overrides. A page object's
`register()` runs once per framework instance after successful definition
validation. The framework supports `after_register()` and `after_menus()`
for host lifecycle work. With `registration => 'host'`, the host mounts the
validated page using `prepare_page()` and `render_page()` in its own WordPress
screen lifecycle. The host still owns capabilities, storage and business
operations. Default notice policy is `filtered` for framework menus and
`preserve` for host-managed screens.

If a registration callback throws, the instance retains its registration error.
Further calls return that error without repeating callback side effects or
exposing the partially initialized controller for routing.

SettingsUI also exposes groups, field grids, callback controls and native
disclosures. A `visible_when` declaration is presentation only. The host
still validates and decides what to persist. Rich descriptions and tooltips
require an explicit allowed HTML map. The plain `tooltip()` helper remains
available to callers that render their own labeled groups.

Logical Forms uses this module internally. Extensions continue to register
through Logical Forms' own hooks and APIs.
