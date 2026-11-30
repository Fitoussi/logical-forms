# New form chooser

Forms → **+ Add form** and the **New form** WordPress submenu open the same
`admin.php?page=logical-forms-new` screen. It uses the compact Forms header,
1110px outer width, warm canvas, white panel and 38px/4px controls.

Blank form has its own creation action. Fifteen bundled starters provide editable native
fields, each on its own row:

| Starter | Fields |
| --- | --- |
| Contact | Required Name, Email and Message |
| Request a quote | Required Name, Email and Project details; optional Phone and Service dropdown |
| Instant estimate (Pro) | Required Name, Email and positive whole Quantity (default 1); calculated Estimated total |
| Feedback | Required Rating; optional Comments and Email |
| Event registration | Required Name, Email and Number of attendees (minimum/default 1); optional Notes |
| Newsletter signup | Required Email and subscription consent; optional Name |
| Support request | Required Name, Email, Subject, category and message; optional supporting file |
| Job application | Required Name, Email, position, experience and PDF/DOC/DOCX resume; optional Phone and portfolio URL |
| Appointment request | Required Name, Email, service and preferred date; optional Phone, Time and Notes |
| RSVP | Required Name, Email and attendance choice; attendee count and dietary preferences appear when attending |
| Testimonial | Required Name, Email, Rating, testimonial and publishing consent; optional Company |
| File submission | Required Name, Email, title and multiple-file upload; optional Notes |
| Volunteer application | Required Name, Email, interest choices and availability; optional Phone, experience and additional information |
| Client intake | Contact and company details, service choices, required background and goals. Pro places the requirements on a second page. |
| Customer satisfaction survey | Required overall/quality ratings and recommendation choice; optional service rating, comments and reply Email |

All nonblank starters include tailored submit text, confirmation message and admin
notification subject using the existing native settings/actions. Newsletter signup
collects entries for export; automatic mailing-list subscription requires an
integration. Appointment request does not check availability or confirm a booking.
Uploads retain normal provider limits and storage; the resume restricts types to
PDF/DOC/DOCX. Site owners can edit every choice, requirement and message.

Instant estimate multiplies Quantity by a sample rate of 25 and repeats the
estimated total in its confirmation. Change the rate in **Estimated total →
Calculation** before using the starter for your own pricing.

Local search and categories (All, Contact & business, Applications, Events,
Feedback) filter the PHP-rendered cards without network requests. Blank always
remains visible. Filtering preserves the edited name and does not select a starter.
Enter in search does not create a form. Without JavaScript, every card remains
available and the search/category controls stay hidden.

Form name is optional. Empty names use Untitled form or the starter's suggested
name through the existing PHP fallback. Each card has a direct **Use starter**
button; Blank has **Create blank form**. Buttons appear on hover or keyboard focus
on desktop and remain visible on touch/coarse-pointer devices, including hybrids.
Their reserved action row prevents card movement when a button appears.
Only these explicit actions save a record, then redirect to the existing builder.
GET, card browsing and Cancel do not create records. The native POST verifies
administrator permission and `lforms_create_form` nonce, resolves the selected
server-owned definition and uses `Forms::create()` for canonical validation.
Failures retain the name with escaped feedback. Posted definitions
are ignored. Creation includes the ordinary default confirmation and admin
notification, without running either action or sending mail.

`Admin\Forms\NewForm` owns screen loading/rendering and native creation;
`Forms\Templates` supplies the catalog. Fixed controls/cards render in PHP;
`new-form.js` filters existing cards and displays progress on the submitted card.
It preserves that card's starter in a hidden successful control before disabling
the buttons, and restores individual labels and controls on history return. There is
no remote library request or new storage schema. Saved forms retain no starter
identifier or dependency and use ordinary Field, layout, settings and Action APIs.
The former inline Forms creation panel and its admin-post callback are removed.

## Extension catalog

Use `logical_forms_form_templates` to add, remove, reorder or customize starters.
Each stable slug maps to `title`, `name`, `description` and `definition`, with an
optional `category` slug (defaults to `business` in the chooser). Titles
and descriptions are plain translated text. Definitions follow the existing
[Forms contract](forms.md), including registered providers and native layout rows;
all normal field and form validation still applies on creation.

```php
add_filter( 'logical_forms_form_templates', 'example_form_templates' );

/**
 * Add an editable local starter with a registered Text field.
 *
 * @param array $templates Available local starters.
 *
 * @return array Extended catalog.
 */
function example_form_templates( array $templates ): array {
	$templates['enquiry'] = [
		'category'    => 'business',
		'title'       => __( 'Enquiry', 'example' ),
		'name'        => __( 'Enquiry form', 'example' ),
		'description' => __( 'A simple enquiry starting point.', 'example' ),
		'definition'  => [
			'fields' => [
				1 => [
					'type'     => 'text',
					'settings' => [ 'label' => __( 'Subject', 'example' ) ],
				],
			],
			'layout' => [
				'rows' => [
					[
						'id'     => 'r_enquiry',
						'fields' => [ 1 ],
					],
				],
			],
		],
	];
	return $templates;
}
```

Keep filter callbacks side-effect-free: the catalog is read when browsing and
submitting. Extensions own the validity of their catalog metadata; the form
service validates the chosen native definition before any record is written.
Use `logical_forms_form_template_categories` to change category labels/order or
add a slug-to-translated-label pair for an extension's starters. Category metadata
is chooser UI only, independent of the builder field palette and saved form data.
