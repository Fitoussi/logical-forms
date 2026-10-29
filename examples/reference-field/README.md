# External-style Reference field

This example lives outside the core Fields directory. It extends only TextField
and FieldOptions, then registers through logical_forms_register_fields. Prefix
settings and their validation need no editor-specific JavaScript or Settings/UI
imports. See the [maintained Field API guide](../../docs/developers/fields.md).

The bootstrap uses ReferenceField::register as a named WordPress action callback.

Core conditionally loads bootstrap.php for this local development panel. It is not
a separate installed plugin. A real extension should own its bootstrap/autoloader,
plugin header and translation domain. This directory is excluded from distribution.
