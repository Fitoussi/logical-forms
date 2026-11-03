# Shared icons

Fields declare decorative icon CSS classes as type metadata:

```php
protected string $icon = 'logical-forms-icon-mail';
```

`get_icon()` exposes the string; derived `definition()['icon']` makes it available
to the builder palette. It is not a saved field setting and does not affect values,
validation or frontend input markup. The inherited fallback is the Text icon.

Extensions may supply multiple classes, including `dashicons dashicons-email` or
their own library classes. Enqueue that library's assets on the relevant screen.
Classes are escaped on output, without a closed icon-name list or raw HTML support.

`LogicalForms\UI\Icons::enqueue()` loads the icon stylesheet through WordPress,
with Dashicons as a dependency. Repeated calls reuse the same handle. The builder
calls it automatically. For other screens or frontend use, enqueue before the
page head through the appropriate WordPress enqueue hook. Then use:

```php
echo \LogicalForms\UI\Icons::render( 'logical-forms-icon-phone' );
```

The helper emits a decorative `span` with `logical-forms-icon`, the supplied
classes and `aria-hidden="true"`. An optional second class string supplies context
sizing. Icon-only buttons still need an accessible name on the button. An extension
can also use the same classes directly in its frontend template.

Built-in icons use SVG masks, inheriting the element's CSS color. Change width and
height on `.logical-forms-icon`; change color on it or its parent. Only built-in
icon classes receive mask styles, so they do not override Dashicons' font artwork
or an extension's pseudo-element. These masks are monochrome; use extension-owned
styles for multicolor artwork. Frontend input icons are available for future
controls, not inserted into existing inputs by this milestone.

## Artwork and build

Original product-owned artwork lives in one `assets/icons.svg` map, with one named
`symbol` per icon, a 24px viewBox and a shared 1.6px stroke. `npm run build` embeds
each symbol as an SVG data URL in `build/css/icons.css` and its minified counterpart.
Watch includes the SVG map. There is no runtime SVG parsing, PHP path map, icon
font generation, JavaScript fetch or individual SVG request. The generated CSS
is the one cacheable runtime asset for our artwork. Sites with a custom Content
Security Policy must permit `data:` images for these masks.

Current names (each prefixed with `logical-forms-icon-`):

- Fields: text, paragraph, select, radio, checkboxes, multiselect, reference, number.
- Contact/location: mail, phone, website, link, address, location, map, compass.
- Other inputs: calendar, clock, user, users, password, upload, file, image, star, payment, hidden.
- Controls: preview, undo, trash, duplicate, close, search, settings, save, check, plus, minus, edit, drag.

Add another named symbol in the SVG map and rebuild to extend this list. Adding artwork alone
does not add a field type or change any saved form.
