=== Logical Forms – Contact Form Builder with Conditional Logic, File Uploads & Entry Management ===
Contributors: oddlylogical, ninjew
Tags: contact form, form builder, custom forms, form submissions, file upload
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPL-3.0-or-later
License URI: https://www.gnu.org/licenses/gpl-3.0.html

Build forms with conditional fields, file uploads, email notifications and entry management included. Extend your workflows with optional add-ons.

== Description ==

**Build your form, collect the answers, and keep the next step organized.**

Logical Forms is a drag-and-drop WordPress form builder for contact forms,
quote requests, feedback, applications, file submissions and other everyday
website forms. Start with a ready-made form or an empty canvas, arrange the
fields, choose what happens after submission, and embed the result on your site.

The free plugin includes **20+ field types**, from text, email and choice fields
to file uploads, ratings and layout sections, along with **field conditional
logic, email notifications and entry management**. You can review answers in WordPress,
search and filter entries, print a submission and export results to CSV without
buying an add-on or connecting an external account.

Watch the walkthrough: create and publish your first form.

https://www.youtube.com/watch?v=buoKNBnPZJo

[Explore Logical Forms](https://logicalforms.io/) |
[Try the examples](https://logicalforms.io/examples/) |
[Read the documentation](https://logicalforms.io/docs/)

= Build forms on a visual canvas =

Add fields from the palette, drag them into place and create multi-column
layouts. Configure labels, descriptions, required fields, choices and validation
messages alongside your form. Save a layout you can return to and adjust as
your needs change.

Choose a starter for a familiar task, such as a contact form or quote request,
or build your own form from scratch. Preview your saved form before embedding
it into a page. Follow the [first-form guide](https://logicalforms.io/docs/create-your-first-form/)
for a walkthrough.

= Useful fields included in Free =

The free plugin provides:

* Text and paragraph fields for short answers and longer messages.
* Name, email, phone, website and address fields for contact details.
* Dropdowns, radio buttons, checkboxes, multi-select and image choices.
* Number, number slider and rating fields for quantities and feedback.
* File uploads with allowed-type, file-size and file-count controls.
* Consent, hidden and password fields for forms that need them.
* Sections and content blocks to organize fields and explain the form.
* An optional Cloudflare Turnstile CAPTCHA field.

Password fields handle credentials rather than ordinary saved answers. Creating
WordPress accounts or updating profiles requires the separate User Registration
add-on.

= Show the right fields with conditional logic =

Use field rules to show or hide questions based on earlier answers. For example,
ask for project details only when a visitor selects a particular service, or
show an additional question when someone answers Yes.

**Conditional logic is included in Free.** Use rules for field visibility,
notifications, confirmations and actions supplied by installed integrations.

= Make the form fit your website =

Choose a starting appearance and adjust typography, spacing, control sizes,
colors and buttons. The Appearance screen includes a form preview so you can
see changes before saving them. Forms adapt to narrower screens, and your
saved styling applies to the embedded form.

= Send notifications and choose a confirmation =

Notify your team, send a receipt to the person who submitted the form, or
configure multiple email notifications. Use merge tags to include submitted
answers in recipients, subjects and messages, and select uploaded-file fields
when an email should include attachments.

After submission, display a message, open a published WordPress page or
redirect to a URL. Free includes multiple confirmations. The first enabled
alternative that matches is shown, with the default as a fallback. Notification
rules let you send an email only when the submitted answers match.

Email delivery uses WordPress's mail system. Logical Forms does not provide
an SMTP service; your site's mail configuration determines delivery.

= Keep submissions in WordPress =

Read submitted answers from the form's Entries screen. Search and filter
entries, track read status, mark spam, move entries to Trash, add internal
notes, and inspect available notification delivery information.

Print an entry or download a CSV with the columns and filters you need.
Viewing and exporting submissions are Free features. Editing saved answers
in the WordPress dashboard requires Pro; letting signed-in visitors edit their
own submissions requires the Front-end Editing add-on.

= Embed, reuse and manage your forms =

The Embed dialog can insert a form into an existing page, create a page draft,
or copy a shortcode for another shortcode-capable editor or page builder.
Import and export form configuration to reuse it between sites. Site settings
have a separate transfer tool. The Turnstile secret stays local to each site:
exports exclude it and imports preserve the destination's saved secret. Configure
the secret in CAPTCHA settings on a fresh site. Treat settings exports as private
configuration files.

Per-form privacy settings integrate with WordPress personal-data export and
erasure requests. Optional retention policies can move old entries to Trash
or delete them after a chosen age. Configure these policies for your own
requirements; entry cleanup does not automatically delete accounts, published
posts or copies already sent to external services.

= Optional add-ons for work beyond the form =

Free Core works on its own. These are separate, optional paid plugins:

* **[Logical Forms Pro](https://logicalforms.io/add-ons/pro/):** Date, Time and Rich Text fields; multi-page forms;
  repeatable groups; Review Answers; calculations;
  duplicate-value checks; form scheduling and submission caps; dashboard entry
  editing.
* **[Create Posts](https://logicalforms.io/add-ons/create-posts/):** Create WordPress content from mapped answers and keep
  linked posts updated when the source entry changes.
* **[Front-end Editing](https://logicalforms.io/add-ons/front-end-editing/):** Give signed-in visitors a list of their submissions
  and allow them to edit their own answers on your website.
* **[User Registration](https://logicalforms.io/add-ons/user-registration/):** Create WordPress accounts, configure verification or
  approval, and let users update mapped profile details.
* **[GEO my WP](https://logicalforms.io/add-ons/geo-my-wp/):** Save mapped post or user locations with GEO my WP. Requires
  GEO my WP and Create Posts for post workflows or User Registration for user
  workflows. Directory searches are configured in GEO my WP.
* **[Help Scout](https://logicalforms.io/add-ons/help-scout/):** Send mapped form submissions to a Help Scout inbox, including
  selected customer details and optional attachments. Requires a Help Scout
  account and configured app credentials.

The All Access Pass is the commercial package for the official add-on collection.

[See the official add-ons](https://logicalforms.io/add-ons/).

= For developers =

Logical Forms provides PHP APIs, WordPress actions and filters for fields,
forms, entries and submission workflows. Extensions use the shared add-on
lifecycle. Consult the development documentation included with the source
when extending the plugin.

Readable source and build instructions:
[Logical Forms on GitHub](https://github.com/Fitoussi/logical-forms).

= About Oddly Logical =

Logical Forms is made by **[Oddly Logical](https://oddlylogical.com/)**, the independent WordPress software
work of Eyal Fitoussi, creator of [GEO my WP](https://geomywp.com/). Product information, examples and
guides are available at [logicalforms.io](https://logicalforms.io/).

== Installation ==

1. In WordPress, open Plugins > Add New Plugin.
2. Search for Logical Forms, click Install Now, then Activate.
3. Open Logical Forms > Forms and choose Create your first form or Add form.
4. Choose a starter or a blank form, configure the fields and save the form.
5. Review Notifications and Confirmations, then use Embed to add the form to
   a page or copy its shortcode.

Alternatively, upload the Logical Forms ZIP through Plugins > Add New Plugin >
Upload Plugin, then install and activate it.

Free Core needs no paid license or external account. Configure Cloudflare keys
only if you choose to use Turnstile. Optional paid add-ons are managed from
Logical Forms > Add-ons; entering a license key does not activate an add-on.

See the [installation guide](https://logicalforms.io/docs/install-logical-forms/)
for setup instructions.

== Frequently Asked Questions ==

= Is Logical Forms free? =

Yes. Core includes the form builder, the Free fields listed above, field
conditional logic, uploads, basic email notifications, confirmations and
entry viewing/export. Optional paid add-ons provide the additional features
listed in the description.

= Do I need an account, license key or Connect plugin to use Free Core? =

No. Install and activate Logical Forms and create your first form. A license
is used for paid add-on services, not for ordinary Free forms or entry access.
The standalone Connect plugin is an optional installation route, not a
requirement for running Logical Forms.

= Are my form entries saved, or only emailed? =

Accepted submissions are saved in your WordPress database and can be viewed
from the form's Entries screen. Email notifications are a separate configured
action. You do not need a paid upgrade to read or export saved entries.
See the [CSV export guide](https://logicalforms.io/docs/export-entry-csv/).

= Are conditional fields and file uploads included in Free? =

Yes. Free can show or hide fields based on answers and accept uploads with
configured type, size and count limits. Free also includes conditional notifications and other action rules.
See the guides to [field conditions](https://logicalforms.io/docs/field-conditions/)
and [file uploads](https://logicalforms.io/docs/file-upload-field/).

= Can I build multi-page forms, repeatable groups or calculators? =

These require [Logical Forms Pro](https://logicalforms.io/add-ons/pro/).
Pro also supplies Date, Time, Rich Text and
Review Answers fields, scheduling, submission caps and dashboard entry editing.

= Can I create accounts, posts or a searchable directory? =

[User Registration](https://logicalforms.io/add-ons/user-registration/) supplies
account creation and profile updates. [Create Posts](https://logicalforms.io/add-ons/create-posts/)
supplies mapped WordPress content creation. The [GEO my WP add-on](https://logicalforms.io/add-ons/geo-my-wp/)
connects the relevant workflow to GEO my WP locations; the [GEO my WP plugin](https://geomywp.com/) supplies the
directory/search setup. These workflows are not included in Free Core alone.

= Do all add-ons require Logical Forms Pro? =

No. Each add-on requires Core and its own integration prerequisites. Pro is
needed only when your form uses a Pro feature, such as a Date field or
calculations. A Help Scout feed can use action conditions with Core and the
Help Scout add-on.

= How do I add a form to a page or page builder? =

Save the form and choose Embed. Select an existing editable page, create a
new page draft, or copy the shortcode. The shortcode works in WordPress's
Shortcode block and other shortcode-capable locations. Page builders must
support WordPress shortcodes.
See the [embedding guide](https://logicalforms.io/docs/embed-a-form/).

= Does submitting a Preview form send notifications? =

Yes. Submitting a saved form's Preview creates an ordinary entry and runs
its enabled actions. The inline Appearance preview is different: it is for
styling and does not accept submissions. Review recipients and integrations
before testing a saved form.
See the [form testing guide](https://logicalforms.io/docs/test-a-form/).

= Why is a notification missing from my inbox? =

Check that the notification is enabled and its recipients and sender are
configured correctly. Review its delivery information in the entry, then
check WordPress mail delivery and your mail provider. A successful WordPress
mail handoff does not guarantee inbox delivery. Configure an SMTP plugin or
mail service separately if your host needs one.
See [notification email troubleshooting](https://logicalforms.io/docs/troubleshoot-notification-email/).

= How does spam protection work? =

Add the CAPTCHA field and configure Cloudflare Turnstile keys to use optional
visitor verification. File and field validation still apply independently.
Turnstile requires a Cloudflare account; it is not required for ordinary
forms without that field.
See the [CAPTCHA setup guide](https://logicalforms.io/docs/captcha-settings/).

= Can visitors or staff edit submitted answers? =

Staff dashboard editing requires [Pro](https://logicalforms.io/add-ons/pro/).
The separate [Front-end Editing add-on](https://logicalforms.io/add-ons/front-end-editing/)
lets signed-in visitors find and edit their own submissions. Editing an entry
and sending a new submission are distinct operations.

= Where is my data stored, and can I configure deletion? =

Entries are stored in your site's WordPress database; uploads use your site's
storage. Email and enabled integrations send only the content you configure
for those actions to their destinations. Configure form privacy settings for
WordPress data requests and retention settings for automatic cleanup. These
tools do not establish legal compliance or recall data already sent elsewhere.

= Can I use Logical Forms on multisite? =

Yes. Forms and entries belong to their individual sites. Paid licenses can
be managed independently on subsites. WordPress updates replace shared plugin
files for the network. To discover paid add-on updates when Core is active only
on a subsite, visit that active site before updating through Network Admin.

= Where can I find help? =

Open Logical Forms > Help for getting-started and setup guides, or visit the
[documentation](https://logicalforms.io/docs/). The product's support destination
is [logicalforms.io/support](https://logicalforms.io/support/).

== Screenshots ==

1. Build a form visually: add fields from the palette and arrange them on the canvas.
2. Configure a field's label, instructions, required setting and choices beside the form.
3. Adjust appearance with typography, spacing, colors and button controls alongside a form preview.
4. A completed project inquiry form embedded on a desktop page.
5. The same inquiry form adapting to a narrow mobile screen.
6. Compose an email notification with submitted-answer merge tags.
7. Review and filter saved submissions in the Entries screen. Entry viewing and CSV export are included in Free.

== External services ==

= Optional Cloudflare Turnstile =

When enabled on a form, Turnstile contacts Cloudflare for spam protection.
Cloudflare receives browser/network information when its widget loads.
Protected submissions and administrator setup tests send verification tokens,
the configured secret key and verification metadata. Submitted form answers
are not included.

[Service](https://developers.cloudflare.com/turnstile/) |
[Privacy](https://www.cloudflare.com/privacypolicy/) |
[Turnstile privacy](https://www.cloudflare.com/turnstile-privacy-policy/) |
[Terms](https://www.cloudflare.com/terms/)

= Add-on discovery, licensing and installation =

The Add-ons screen displays the bundled catalog and locally registered add-ons
by default. Site administrators can turn on **Include the online add-on catalog**
to allow the site to request public add-on listings from geomywp.com and cache
the response. Turn the switch off to stop catalog requests and return to the
local list. The preference saves automatically. Catalog requests
contain no license key or form answers. The store receives the server IP address
and standard WordPress HTTP request headers, which may include the site URL.

License verification, paid updates and installation are separate store
operations. Licensed operations send your license key, site URL
and relevant plugin information. Hosted installation also sends
administrator/site identifiers, a return URL and temporary authorization data
through a store approval flow. These requests expose your server's network
address and do not include submitted form answers.

[Store](https://geomywp.com/) |
[Privacy](https://geomywp.com/privacy-policy/) |
[Terms](https://geomywp.com/terms-and-conditions/)

= Optional integrations and email =

Notifications use your site's WordPress mail system. Separately installed
add-ons may send information to configured services; consult their service
disclosures before enabling them.

== Changelog ==

= 1.0.0 =
* Initial release.
