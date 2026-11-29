=== Logical Forms ===
Tags: forms
Requires at least: 6.5
Requires PHP: 7.4
Stable tag: 0.1.0-beta.44
License: GPL-3.0-or-later
License URI: https://www.gnu.org/licenses/gpl-3.0.html

Build WordPress forms, collect entries, and set up confirmations and email notifications.

== Description ==

Logical Forms gives you a drag-and-drop builder for contact forms, registrations
and multi-page forms. Start with a template or a blank form, then embed it in a
WordPress page or copy its shortcode.

* Show or hide fields with conditional logic and collect repeated groups of values.
* Show a confirmation message, open a published page or redirect to a URL.
* Send email notifications to site staff or form visitors.
* Review, print and export entries, or transfer form configuration between sites.
* Add Cloudflare Turnstile to forms that need spam protection.

Created by Eyal Fitoussi.

== Installation ==

1. In WordPress, open Plugins > Add New Plugin > Upload Plugin.
2. Select the Logical Forms ZIP, install it, then activate Logical Forms.
3. Open Logical Forms > Forms and choose Create your first form or Add form.
   Save your form, then use Embed to add it to a page.

Test this prerelease build on a staging site before using it on a live site.
Submitting a form in Preview creates a regular entry and runs its configured
notifications.

== Changelog ==

= 0.1.0-beta.44 =
* Adopt published Licensing SDK 0.1.9 and include the upload performance audit correction.

= 0.1.0-beta.43 =
* Adopt Licensing SDK 0.1.9 with WordPress's native plugin-details layout on the active subsite.

= 0.1.0-beta.42 =
* Adopt Licensing SDK 0.1.8 with same-subsite changelogs and shared update-offer persistence for native Network Admin updates.
* Include the SDK's local HTTP hosted-installation client support.

= 0.1.0-beta.41 =
* Adopt shared Licensing SDK 0.1.7 with independent site licenses and optional network update credentials, without legacy discovery or migration.
* Retain native EDD caching and keep verification-page choices scoped to their settings editor.

= 0.1.0-beta.40 =
* Complete online/local add-on discovery and extension-owned licensing registration using shared SDK 0.1.6.

= 0.1.0-beta.39 =
* Keep licensed add-on update offers available after fresh main-site and network checks using the existing licensed subsite as their update-only source.
* Show available version details and changelog links on multisite plugin notices, and populate the native plugin-information modal correctly.
* Keep pass keys stored on their existing sites without another activation or SDK dependency change.

= 0.1.0-beta.38 =
* Enable WordPress updates for all six installed official add-ons using the saved All Access Pass key, including inactive add-ons and multisite update offers.
* Preserve prepared notification HTML across WordPress upgrades without a redundant sanitizer comparison.
* Match native admin checkbox and radio accents to the Logical Forms dashboard theme.

= 0.1.0-beta.37 =
* Add deep-teal admin/public defaults, permanent Help and contextual documentation links; include the verified SDK bulk-update correction.

= 0.1.0-beta.36 =
* Keep hosted return navigation quiet and installation progress inside its add-on card.

= 0.1.0-beta.35 =
* Show a quiet cancellation notice after returning from hosted installation approval, without resuming installation.
* Use action-specific Installing, Activating and Deactivating progress labels on Add-ons.

= 0.1.0-beta.34 =
* Add hosted approval for the first paid add-on installation and direct licensed installs while a supported paid add-on is active.
* Embed Licensing SDK 0.1.5 and keep Pro optional for the other add-ons.

= 0.1.0-beta.33 =
* Enable license-free Core beta update checks through the native WordPress updater.
* Keep Core beta updates independent of the paid add-on license.
* Manage licensing and add-ons on one page with signed-in AJAX installation, activation and deactivation.
* Refine license status previews, widget styling and active/inactive add-on icons.

= 0.1.0-beta.32 =
* Connect the single license widget to the approved All Access Pass and map all six official add-on products.
* Preview locked Pro features and missing add-ons in one reusable, accessible admin modal.
* Group unavailable add-on tabs under Additional add-ons, with contextual purchase, management and explicit activation actions.
* Install official add-ons with the saved suite license through guarded native WordPress actions; activate them separately after installation.
* Keep bundled Add-ons cards available offline, with optional public version hints and compact action footers.
* Use native WordPress sessions for signed-in forms and private, cache-safe POST attempts for guests without a Logical cookie.
* Return native confirmations directly, verify signed temporary-upload references, and preserve entered answers and attempt identity on failures.
* Provide an explicit Open form step without JavaScript and a separate exact-origin check for guest account operations.
* Default message confirmations to Plain, with optional whole-message Notice styling and a reusable class for individual sections.

= 0.1.0-beta.31 =
* Require explicit review and enablement of duplicated/imported integration actions.
* Add regression coverage for upload drops and retained single-file selections.

= 0.1.0-beta.30 =
* Refresh taxonomy choices, shared upload controls and owner list presentation.

= 0.1.0-beta.29 =
* Surface storage errors during activation.
* Reduce database queries during entry saves, uploads and notifications.
* Add entry update and Activity APIs for linked post synchronization.

= 0.1.0-beta.28 =
* Include the verified saved Preview origin in submission action context.

= 0.1.0-beta.27 =
* Use the shared File Upload drop area for front-end entry edits, with files applied on Save changes.

= 0.1.0-beta.26 =
* Add the owner entry API and shared renderer for the Front-end Editing add-on.
* Support authorized Repeater and File Upload changes through the same versioned entry save.

= 0.1.0-beta.21 =
* Choose the event that triggers a notification. Form submission remains the default.
* Let add-ons publish notification events and prevent repeat delivery when the same event is replayed.

= 0.1.0-beta.20 =
* Choose which File Upload fields to attach to each email notification.
* Move Reply-To below From email in notification settings.
* Retire the one-time database upgrade after beta.19.

= 0.1.0-beta.19 =
* Automatically add entry Activity storage when updating from database schema 7.

= 0.1.0-beta.18 =
* Share the form action editor across Confirmations, Notifications and compatible add-ons.
* Record entry activity, mark entries read when opened and hide empty fields by default.
* Improve notification resend controls and HTML submission summaries.

= 0.1.0-beta.17 =
* Store form uploads in the site's WordPress uploads directory by default.
* Keep randomized storage filenames, download links and optional private storage.

= 0.1.0-beta.16 =
* Show the Logical Forms logo in the form header on all sites.
* Match column label weights in the Forms and Entries table headers and footers.

= 0.1.0-beta.15 =
* Show a specific error when a notification or confirmation name is missing.
* Preserve paragraphs and line breaks in notification emails and HTML confirmations.
* Improve the all-fields summary table and omit unanswered fields.
* Add an admin footer with the Oddly Logical symbol and links that open in a new tab.

= 0.1.0-beta.14 =
* Keep red required markers in the Notification and Confirmation editors and validate missing values on save.

= 0.1.0-beta.13 =
* Show required settings in red and validate supported controls before saving.

= 0.1.0-beta.12 =
* Mark required fields in the Notification and Confirmation editors.

= 0.1.0-beta.11 =
* Preserve saved settings when their controls are unavailable, including settings from inactive add-ons.
* Preserve unused form settings when duplicating or exporting and re-importing forms, and continue validating current settings.

= 0.1.0-beta.10 =
* Simplify Send to and Reply-To with a single input and merge tag picker each.
* Add merge tag pickers to CC, BCC, From name and From email.
* Validate expanded addresses and apply notification limits to variable To, CC and BCC recipients.

= 0.1.0-beta.9 =
* Add conditional logic to the Submit button with shared field rules and server validation.
* Match default form button heights to text and select controls.

= 0.1.0-beta.8 =
* Start new conditions at Choose a field.
* Show sources that would create circular dependencies as disabled and explain why.

= 0.1.0-beta.7 =
* Identify the field or Section being edited in Conditional Logic.
* Exclude a Section's own fields from its condition picker and explain circular dependencies in the dialog.
* Improve Content link contrast in Preview and use the form row gap around Content fields.

= 0.1.0-beta.6 =
* Use the configured form row gap after Sections.
* Load form styles when the Oxygen Classic editor canvas opens.

= 0.1.0-beta.5 =
* Use the form's text color for Section headings.
* Move Dropdown Placeholder to General next to Choices and restore the prompt after a conditional reset.
* Fix the Conditional Logic rule editor on forms with File Upload fields.
* Align the Content editor's Visual and Code tabs with its toolbar.

= 0.1.0-beta.4 =
* Keep Choices rows aligned when Show values is off.
* Keep the Show and All selectors on one line in Conditional Logic when space allows.
* Add spacing between the Preview notice and the form fields.

= 0.1.0-beta.3 =
* List Oddly Logical as the plugin author and credit Eyal Fitoussi in the readme.

= 0.1.0-beta.2 =
* Add a first-visit welcome dialog with steps for creating, testing and embedding a form.
* Reopen the guide at any time from Getting started on the Forms list.

= 0.1.0-beta.1 =
* Support PHP 7.4 and newer with WordPress 6.5 and newer.
* Add the form builder, templates, embeds and multi-page submissions.
* Add entry management, CSV export, confirmations and email notifications.
