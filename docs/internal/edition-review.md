# Free / Pro review ledger

Started October 31, 2026. This is the maintained list for revisiting **implemented**
features before release. The owner confirmed that development is unreleased and
can continue in core before a Pro package exists. This does **not** decide an
edition, authorize removing a feature, or add license checks to runtime code.

The consolidated [release matrix](</Users/Fitoussi/Documents/ChatGPT/WPGEO Development/logical-forms-planning/RELEASE-MATRIX-2026-11-01.md>)
owns current release priorities and provisional packaging; this ledger tracks
implemented candidates and confirmed boundaries. The older
[catalog and field-options comparison](</Users/Fitoussi/Documents/ChatGPT/WPGEO Development/logical-forms-planning/field-catalog-2026-10-30/REPORT.md>)
remains dated research. Free/Pro recommendations are not decisions unless explicitly
confirmed. Do not convert competitor paid positioning into an owner decision.
Gravity is paid throughout; that alone is not evidence to gate a feature.

The owner is considering a public beta including all completed features, even
possible Pro features. The matrix records proposed disclosure, feedback and
transition requirements. Beta availability would not establish final Free
entitlement. No release, licensing change, expiry or newsletter send is approved.

## Confirmed boundary

- Free: entry viewing and basic management (read/unread, spam, trash, restore,
  permanent deletion).
- Pro: changing submitted answers through dashboard and frontend editing UI.
  Those editing interfaces are future work. The protected answer-update PHP API
  is already implemented and remains a core API; it is not itself gated as Pro.

See the [field packaging table](</Users/Fitoussi/Documents/ChatGPT/WPGEO Development/logical-forms-planning/RELEASE-MATRIX-2026-11-01.md#current-field-inventory-and-proposed-packaging>)
for confirmed field placements. The ledger below describes the implementation
and the remaining decisions.

## Implemented candidates for review

| Feature / field | Current development location | Release status and reason to review |
| --- | --- | --- |
| **No duplicates** | Locked field option in Free, database checks in Pro | Confirmed Pro. Existing rules are retained when inactive. |
| **Calculations** | Locked Number option in Free, formula runtime in Pro | Confirmed Pro. Free retains saved formulas and historical totals and omits the calculated output from new submissions. |
| **Repeater** | Core Group/Field, row-aware entry values/index and frontend lifecycle | One-level milestone implemented. See the field packaging table for release placement. Nested and advanced per-row behavior remain future work. |
| Input masks and presets, including SSN | Text + shared mask helper/JS | Candidate for edition review; earlier catalog suggested Free. No owner decision to move it. A shared rule on an existing field needs a capability seam, not moving the whole Text provider. |
| Rating | Separate Number-derived provider | Candidate; earlier recommendation was simple input Free, advanced survey/reporting Pro. Decide based on product scope, not merely its market label. |
| Number Slider | Separate Number-derived provider | Candidate; earlier recommendation was Free. Competitor free/paid positioning differs, so do not assume it must be Pro. |
| Date and Time | Providers and Appointment request starter in Pro. Shared temporal helpers and picker assets in Free. | First extraction implemented with the existing `date` and `time` keys and canonical storage. |
| Internal field visibility | Shared Field/entry behavior | Candidate; the older catalog proposed a paid administrative workflow, but the current setting is implemented ungated. Core must continue to understand and safely omit stored Internal fields regardless of UI packaging. |
| Image Choices | Dedicated Choice-derived provider and shared editor media controls | Implemented in core for development. Free/Pro placement remains undecided; provider registration and image-specific presentation are the future packaging boundary. |
| Page Break / multi-page workflow | Pro registers the display-only provider. Free owns shared pagination, navigation and validation. | Client intake uses one page in Free and two with Pro. Existing page boundaries and field values keep their IDs and settings. |
| File Upload | Dedicated provider, owned WordPress attachments, REST/native staging and lifecycle service | See the field packaging table for release placement. Cloud storage remains future work. |
| Rich Text | Provider and visitor Classic editor script in Pro. Shared text formatting and admin editors in Free. | The `rich_text` key and sanitized HTML storage are unchanged. |

These are a review shortlist, not a proposal to gate every advanced-looking
setting. Name, Address, choices, enhanced selections, Content, Hidden, Section,
Consent, Phone/URL, validation messages and field conditional logic are implemented
in core. Their existing proposed Free positioning is not changed by this ledger.
Nested repeaters, payments, signatures, relationship fields and advanced
Views/search remain roadmap work, not completed Pro fields.

## Developing in core before extraction

Yes, this is practical. Keep stable type IDs, settings keys, value formats, search
projections and public APIs independent of packaging. Use the existing Field,
Actions and Settings UI contracts. An independently registered provider such as
Rating is simpler to move than a cross-cutting rule such as uniqueness.

When Pro work is authorized:

1. Move the providers into Pro using core's public APIs and hooks. Keep shared
   controls, storage, transactions and rendering contracts in core.
2. Extract shared capabilities deliberately where necessary; do not add licensing
   branches to generic value normalization or restrict equivalent extension fields.
3. Test with Pro active, absent and deactivated. Preserve saved configuration and
   values, and handle unavailable types/settings safely without silent conversion.
4. Recheck asset loading, API behavior, uniqueness/state guarantees, and upgrade/
   downgrade behavior against actual completed features.

This should be manageable, but it is not guaranteed to be a file move: shared
validation, state transitions and helpers may need a focused extraction. No
speculative Pro framework, permanent development compatibility layer, database
migration or release gate is added now.
