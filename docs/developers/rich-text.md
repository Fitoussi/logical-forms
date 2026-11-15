# Rich Text

Logical Forms Pro registers `LogicalFormsPro\Fields\RichText` under the
`rich_text` field key. It extends
Paragraph's configured settings/length lifecycle and stores **one sanitized HTML
string** in the existing entry document. Content remains administrator-authored,
display-only, and available in Free. Free also provides the admin message editors.

General contains Label, Description and Required. Appearance contains Basic/Full
toolbar, Rows, Show Code tab (default off), CSS and Hide label. Advanced contains
the PHP-rendered default-content editor, character limits, current visibility,
admin label and validation messages. No masks or No duplicates option is exposed.

## Rendering and browser behavior

The native `logical_forms[fields][ID]` textarea is the submitted value. WordPress's
Classic editor API progressively enhances it; media buttons are disabled. The
separate block-editor bundle is not a dependency. Assets load only for rendered
Rich Text forms. Pro loads the visitor editor through the form assets hook.
Editor options are localized once in a form/field map, without
visitor values.

The actual form owns its editor state. Visual/Code edits synchronize before
conditions, page validation and Submit. Navigation retains values; conditional
exclusion follows existing clearing/disabled behavior. Reset restores the saved
default. With predictable form+field IDs, only the first repeated instance gets
TinyMCE; the repeated copy retains an independent, usable textarea. No-JS or failed
enhancement also retains the textarea. No second saved field/value is created.

The builder renders a passive formatted preview. Default editor changes, normal
settings, Undo and Save use the existing local builder flow. Initialized TinyMCE
instances are never placed inside draggable field cards.

## Safety, validation and output

Supported markup includes paragraphs, breaks, emphasis, lists, headings,
blockquotes, code and safe links. Scripts/style contents, forms/controls, media,
iframes, embeds and other active elements are excluded. Neither shortcodes,
`the_content` nor oEmbed runs. Unknown literal tokens remain text.

PHP sanitizes browser/API/default content through the same provider policy.
The HTML document has a separate 128 KiB resource limit. Required and min/max
characters use decoded readable Unicode text. Formatting-only or NBSP-only
content is empty. Block boundaries and Unicode whitespace collapse to one space,
then surrounding spaces are trimmed; emoji count as code points. JS uses the same
projection and submit-first validation timing. PHP owns final acceptance.

Entry APIs accept/update the scalar HTML string using current validation and
version checks. Search projections and plain formatting use readable text,
never HTML source. Conditions also compare readable text. HTML entry details and
HTML notification `{all_fields}` deliberately preserve sanitized formatting.
Ordinary `{field:ID}` remains plain text, including in subjects, confirmations and
query parameters; its escaping contract has not changed.

## Extensions

- `logical_forms_rich_text_allowed_html`: passive KSES policy, configured field,
  context. Active elements, event attributes, identity attributes and inline
  styles remain outside this provider's supported contract.
- `logical_forms_rich_text_editor_settings`: WordPress initialization settings,
  field, context. The adapter retains the native control identity and disables
  media buttons.
- Public `logicalforms:editor.ready/changed/destroyed` events carry the actual
  form, field, textarea and editor. Ordinary native input/change relationships and
  shared Field/submission/entry hooks remain available.

No new database table, stored-value migration, shortcode execution or front-end
media uploader is added by this provider.
