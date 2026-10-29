# Logical Forms coding guidance

The workspace [AGENTS.md](</Users/Fitoussi/Documents/ChatGPT/WPGEO Development/AGENTS.md>)
owns shared PHP formatting. The [skeleton guide](</Users/Fitoussi/Documents/ChatGPT/WPGEO Development/PLUGIN-DEVELOPMENT-SKELETON.md>)
owns the common file structure, bootstrap, tools and editor setup.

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

The maintained [Logical Forms extension guidance](</Users/Fitoussi/Documents/ChatGPT/WPGEO Development/logical-forms-planning/CODING-GUIDELINES.md>)
records the owner's preference for strong, documented APIs and familiar,
approachable WordPress code. Follow those guides rather than duplicating them here.

The skeleton uses Composer PSR-4 under src/, a Loader and Core/Plugin as its small
composition point. Register real components as each product step is reviewed.
Do not inherit Logical Profiles' business rules or the experimental forms runtime
simply because they exist in a reference directory.
