# Shared feed meta mappings

`Admin\MetaMappings::render($args, $form, $fields, $keys, $options)` owns the
searchable key selector, Enter new/Cancel, field/custom-value modes, merge-tag
picker and repeatable row controls. Create Posts and User Registration both
delegate to it; neither add-on needs the other installed. It enqueues Core's
setting controls, action merge-tag picker and scoped mapping stylesheet.

Providers supply native setting identity/current rows, compatible field-reference
labels, writable key **names only**, a merge-tag surface and optional key/row
limits. Catalogs and destination policy remain provider-owned. Existing key
options are rendered in PHP, without focus-triggered requests. Saved keys stay
visible before being written to any object. Widgets do not invent new keys.

`MetaMappings::submitted($raw, $limit)` validates the native HTTP shape and returns
`field`, `value`, `key` triples. The hidden empty-list sentinel is accepted; an
active row must submit exactly one field or custom value. Unknown keys, dual modes,
non-string values and excessive rows fail. Providers still validate destination
keys, field compatibility, duplicates, template limits and their own permissions.
This helper does not write metadata or approve feeds.

Create Posts keeps its existing triple storage. User Registration preserves its
existing `{key, field}` mappings and adds `{key, value}` for templates. No saved
definition rewrite or account migration is required. Mapped fields retain native
arrays; custom templates resolve through Core's plain-value resolver at execution.
Sensitive fields remain excluded from picker choices and resolve empty.

Core's `_meta-mappings.js` mounts PHP-owned templates once and uses the existing
settings-select and merge-tag lifecycles. Mode switches retain both drafts in the
current editor while only the active input is submitted. Cancel restores focus
without a dropdown covering the mode link. Removed rows unmount pickers and destroy
select widgets; live input/picker identities stay unique. Provider row limits and
responsive layout remain shared behavior. No JavaScript save controller is added.
