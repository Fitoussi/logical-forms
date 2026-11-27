# Embedding a saved form

Select **Embed** beside the Preview icon in the form's Build, Settings or Entries
header.

The dialog includes an **Embedding guide** link through Core's shared `HelpLinks`
renderer. It opens the existing public guide in a protected, announced new tab,
retaining dialog inputs and the underlying form draft. It remains available with
the shortcode controls; it does not create/select a page or submit an Embed action.

- **Select an existing page** searches pages your WordPress account can edit.
  Choose a page and select **Insert form**. WordPress opens the page editor
  with the form at the end of the content. Move it where you want, then save
  or update the page in WordPress.
- **Create a new page** opens an unpublished draft with the form already in it.
  Enter a title to create the draft, then review and publish through WordPress.
- **Copy shortcode** provides `[logical_forms id="42"]` for a Shortcode block,
  a classic page or another shortcode-capable location.

The chooser uses the saved form. Save pending form changes before continuing to
a page editor. You can copy the saved form's shortcode while working on edits.

## Editor handoff

The existing-page action checks WordPress page permissions and issues a nonce
scoped to the form and page. The Block Editor appends a native `core/shortcode`
block to the page entity's current editor content. The Classic Editor receives
the plain shortcode in its main content editor. A handoff for the same form
leaves an existing shortcode in place. WordPress handles subsequent autosaves
and page updates. The new-page action uses the native page creation capability
and saves the initial content to a draft.

Use **Copy shortcode** with third-party page builders or editors that restrict
the Shortcode block.
