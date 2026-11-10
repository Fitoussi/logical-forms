# Logical Forms coding guidance

The workspace [AGENTS.md](</Users/Fitoussi/Documents/ChatGPT/WPGEO Development/AGENTS.md>)
owns shared PHP formatting. The [skeleton guide](</Users/Fitoussi/Documents/ChatGPT/WPGEO Development/PLUGIN-DEVELOPMENT-SKELETON.md>)
owns the common file structure, bootstrap, tools and editor setup.

The owner confirmed PHP 8.3 remains the minimum supported runtime. Keep the plugin
header, Composer platform/requirement and compatibility checks aligned with 8.3.
The readability changes below do not authorize lowering PHP support to 7.4.

Use PHP imports for cross-namespace plugin classes in signatures, PHPDoc and
method calls. Prefer individual class imports. Import a namespace such as
`Fields` when several related types read more clearly together. Use descriptive
aliases such as `ActionRegistry` when short names are ambiguous. Use relative
names for classes in the current namespace and its child namespaces, and keep
global types such as `\WP_Error` and `\Throwable` explicit. Match PHPDoc to the
code and apply the convention as each file is reviewed.

Use `logical-forms-*` for product-owned HTML classes and IDs, CSS custom
properties, and WordPress script and style handles across public forms, Preview
and admin. Use `logical_forms_*` for WordPress extension actions and filters.
Browser events use `logicalforms:*`, and JavaScript APIs use `logicalForms*`.
Keep existing request and storage keys intact. The Dashboard uses
`ui_prefix` for rendered names and asset handles, and `prefix` for internal
routing, save metadata and nonce actions.

Use value terminology for submitted content: $value/$field_value for one field and
$field_values for the numeric field-ID map. An entry exposes field_values;
configured fields remain in definition.fields, and settings describe configuration.
Do not rename definitions, query descriptors or dialog responses into field values.
See the Entries guide for current API and database naming.

JavaScript readability/documentation and practical jQuery usage follow the canonical
[JavaScript source standard](</Users/Fitoussi/Documents/ChatGPT/WPGEO Development/logical-forms-planning/CODING-GUIDELINES.md#readable-javascript-source>).
Adopt it one source file at a time; generated bundles stay minified.
The owner subsequently authorized completing the remaining development sources
in one pass, retaining per-file review and grouped behavior checks. This includes
the plugin's Settings JS copy and build scripts; it does not include vendor code,
generated production code or Logical Profiles.

The owner's blank-line spacing around complete if/foreach blocks is recorded in
the workspace guide and applies to all owned PHP in this plugin, including its
shared Settings copy. Keep else/elseif and enclosing braces together.
The workspace guide also owns inline/multiline array layout and the owner's
custom extraction rule for multi-item arrays in conditions, loops and array checks.
It supersedes the former all-nonempty-arrays-multiline rule. Retain short [] syntax.
The owner authorized plugin-wide adoption, compact short conditions/array calls,
grouped consecutive declarations and wrapped long compound checks. The formatter
enforces layout automatically; literal extraction requires deliberate scope review.
See the maintained [formatter guide](formatting.md) for commands and evidence.

The workspace rule also requires strict if/elseif/else branches instead of match
expressions, preserving selected-branch execution and defaults. The eight existing
expressions were replaced in the October 28 follow-up; callback/arrow-function
changes are outside that pass.

The subsequent owner-approved runtime pass removes arrow functions in favor of
local loops, named callbacks and regular closures with explicit by-value captures.
Preserve array keys/order, error short-circuiting and transactional callback timing.
Existing regular anonymous functions and tests/tools/examples remain unchanged;
this is not a blanket ban on closures. The workspace guide owns the shared rule.

The owner then authorized named methods for the remaining owned WordPress hooks
and admin-menu callbacks. Preserve priorities/accepted arguments and per-call or
per-instance context, including nested mail and multiple Settings copies. Keep
non-hook closures and tests unchanged. The shared workspace guide owns this rule;
the coding-style report records the live WordPress acceptance and scope.

The maintained [Logical Forms extension guidance](</Users/Fitoussi/Documents/ChatGPT/WPGEO Development/logical-forms-planning/CODING-GUIDELINES.md>)
records the owner's preference for strong, documented APIs and familiar,
approachable WordPress code. Follow those guides rather than duplicating them here.

The skeleton uses Composer PSR-4 under src/, a Loader and Core/Plugin as its small
composition point. Register real components as each product step is reviewed.
Do not inherit Logical Profiles' business rules or the experimental forms runtime
simply because they exist in a reference directory.
