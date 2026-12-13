# Choice preset data

Language and country/territory labels are derived from Unicode CLDR 48.0.0:

The country catalog is now shared through src/Data/Countries.php by Address and
the insertion-only choice presets. Values and attribution are unchanged.

- https://github.com/unicode-org/cldr-json/tree/48.0.0/cldr-json/cldr-localenames-full/main/en
- https://github.com/unicode-org/cldr/tree/release-48/common/validity

Copyright © 2015–2024 Unicode, Inc. Distributed under Unicode License V3; see
[the complete license](UNICODE-LICENSE.txt).

The bundled catalogue includes 257 regular alphabetic country/territory codes,
excluding macroregions, unknown and deprecated codes. Languages includes 185 regular
two-letter codes and selected three-letter additions (where CLDR supplies them):
Filipino, Hawaiian, Cebuano, Cantonese and Mandarin. It is a starter list, not every
language or locale. Preset codes remain lowercase, independently of Forms' broader
custom saved-value contract. The catalog was adapted from Logical Profiles without
introducing a dependency or changing that plugin.
Labels are translation-ready PHP strings; calendar labels use WordPress locale data.
No runtime request, dependency or automatic saved-field update is introduced.

The standalone US preset contains the 50 states and Washington, DC, with `us_`
prefixed lowercase postal codes. The factual names/abbreviations are referenced to
[USPS Appendix B](https://pe.usps.com/text/pub28/pub28apb.htm). Territories and
armed-forces postal regions are not included in this state-only list.
