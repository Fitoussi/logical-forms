# External-style Reference field

This example lives outside the core Fields directory. It extends only Text
and inherited setting helpers, then registers through logical_forms_register_fields. Prefix
settings and their validation need no editor-specific JavaScript or Settings/UI
imports. See the [maintained Field API guide](../../docs/developers/fields.md).

The bootstrap uses Reference::register as a named WordPress action callback.

Core never loads this example automatically. To opt in during development, load
`bootstrap.php` from a local development plugin before `init`, or register Reference
on `logical_forms_register_fields` from that plugin. The gmw-dev site uses the
local `wp-content/mu-plugins/logical-forms-reference-dev.php` bridge to preserve its
existing Reference fields. That bridge is outside this plugin and its distribution.
A real extension should own its bootstrap/autoloader, plugin header and translation
domain. The entire examples directory is excluded from distribution.
