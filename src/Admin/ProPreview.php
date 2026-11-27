<?php
/**
 * Present contextual Pro previews without changing feature availability.
 *
 * @package LogicalForms\Admin
 */

namespace LogicalForms\Admin;

use LogicalForms\Forms\SettingsRegistry;
use LogicalForms\Licensing\LicenseManager;
use LogicalForms\UI\Icons;
use LogicalForms\AddOns\Catalog;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Supply Pro/add-on presentations to the reusable modal component.
 */
final class ProPreview {

	/**
	 * Keep purchase discovery on the Logical Forms website.
	 *
	 * @return string Public plan comparison.
	 */
	public static function url(): string {
		return 'https://logicalforms.io/pricing/';
	}

	/**
	 * Describe implemented Pro features independently of licensing and saved data.
	 *
	 * @return array Feature presentations keyed by existing controls.
	 */
	public static function features(): array {
		return [
			'date'              => [
				'label'    => __( 'Date fields', 'logical-forms' ),
				'headline' => __( 'Let visitors choose the right date.', 'logical-forms' ),
				'intro'    => __( 'Collect event dates, preferred appointments and other important days in a format that fits your form.', 'logical-forms' ),
				'benefits' => [
					__( 'Choose a date picker or separate date inputs', 'logical-forms' ),
					__( 'Set the date format and allowed range', 'logical-forms' ),
					__( 'Use submitted dates in entries and notifications', 'logical-forms' ),
				],
				'icon'     => 'calendar',
				'example'  => [ __( 'Event date', 'logical-forms' ), __( 'June 18, 2027', 'logical-forms' ) ],
			],
			'time'              => [
				'label'    => __( 'Time fields', 'logical-forms' ),
				'headline' => __( 'Make choosing a time feel simple.', 'logical-forms' ),
				'intro'    => __( 'Collect a preferred time with purpose-built controls instead of asking visitors to type it into a text field.', 'logical-forms' ),
				'benefits' => [
					__( 'Choose a time picker or separate time inputs', 'logical-forms' ),
					__( 'Use a 12-hour or 24-hour format', 'logical-forms' ),
					__( 'Set time limits and minute intervals', 'logical-forms' ),
				],
				'icon'     => 'clock',
				'example'  => [ __( 'Preferred time', 'logical-forms' ), '10:30 AM' ],
			],
			'rich_text'         => [
				'label'    => __( 'Rich Text fields', 'logical-forms' ),
				'headline' => __( 'Give longer answers room to take shape.', 'logical-forms' ),
				'intro'    => __( 'Let visitors format their answers when a plain paragraph is not enough.', 'logical-forms' ),
				'benefits' => [
					__( 'Collect formatted text with a visual editor', 'logical-forms' ),
					__( 'Support useful structure such as lists and emphasis', 'logical-forms' ),
					__( 'Keep submitted content filtered through WordPress', 'logical-forms' ),
				],
				'icon'     => 'paragraph',
				'example'  => [ __( 'Tell us about your project', 'logical-forms' ), __( 'A clearer brief, with room for the details.', 'logical-forms' ) ],
			],
			'page_break'        => [
				'label'    => __( 'Multi-page forms', 'logical-forms' ),
				'headline' => __( 'Turn a long form into manageable steps.', 'logical-forms' ),
				'intro'    => __( 'Group related questions into pages so visitors can focus on one part at a time.', 'logical-forms' ),
				'benefits' => [
					__( 'Split your form with Page Break fields', 'logical-forms' ),
					__( 'Customize Next and Previous navigation', 'logical-forms' ),
					__( 'Show progress as visitors move through the form', 'logical-forms' ),
				],
				'icon'     => 'file',
				'example'  => [ __( 'Step 2 of 3', 'logical-forms' ), __( 'Project details', 'logical-forms' ) ],
			],
			'review_answers'    => [
				'label'    => __( 'Review Answers', 'logical-forms' ),
				'headline' => __( 'Give visitors one last look before they submit.', 'logical-forms' ),
				'intro'    => __( 'Add a readable summary that helps people check their answers before sending your form.', 'logical-forms' ),
				'benefits' => [
					__( 'Show a summary of the current answers', 'logical-forms' ),
					__( 'Choose which fields appear in the review', 'logical-forms' ),
					__( 'Let visitors spot mistakes before the final submission', 'logical-forms' ),
				],
				'icon'     => 'check',
				'example'  => [ __( 'Review your answers', 'logical-forms' ), __( 'Everything ready to send?', 'logical-forms' ) ],
			],
			'repeater'          => [
				'label'    => __( 'Repeater fields', 'logical-forms' ),
				'headline' => __( 'Collect as many items as each visitor needs.', 'logical-forms' ),
				'intro'    => __( 'Let people add another attendee, expense or item without filling out a fixed set of empty fields.', 'logical-forms' ),
				'benefits' => [
					__( 'Group related fields into repeatable rows', 'logical-forms' ),
					__( 'Let visitors add and remove rows', 'logical-forms' ),
					__( 'Set minimum and maximum row counts', 'logical-forms' ),
				],
				'icon'     => 'repeat',
				'example'  => [ __( 'Attendee 2', 'logical-forms' ), __( '+ Add another attendee', 'logical-forms' ) ],
			],
			'calculation'       => [
				'label'    => __( 'Calculations', 'logical-forms' ),
				'headline' => __( 'Turn answers into useful totals.', 'logical-forms' ),
				'intro'    => __( 'Build quotes, estimates and other calculated results from the values visitors enter.', 'logical-forms' ),
				'benefits' => [
					__( 'Use field values in readable formulas', 'logical-forms' ),
					__( 'Update calculated results as answers change', 'logical-forms' ),
					__( 'Validate formulas and recalculate on submission', 'logical-forms' ),
				],
				'icon'     => 'number',
				'example'  => [ __( 'Estimated total', 'logical-forms' ), __( 'Quantity × Unit price', 'logical-forms' ) ],
			],
			'unique'            => [
				'label'    => __( 'No duplicates', 'logical-forms' ),
				'headline' => __( 'Keep repeated values out of your entries.', 'logical-forms' ),
				'intro'    => __( 'Require a unique value when another submission with the same email, reference or other supported value would cause extra work.', 'logical-forms' ),
				'benefits' => [
					__( 'Enable duplicate checks on supported fields', 'logical-forms' ),
					__( 'Check against existing entries in this form', 'logical-forms' ),
					__( 'Give visitors feedback before accepting a duplicate', 'logical-forms' ),
				],
				'icon'     => 'check',
				'example'  => [ __( 'Registration reference', 'logical-forms' ), __( 'A unique value for each submission', 'logical-forms' ) ],
			],
			'action_conditions' => [
				'label'    => __( 'Action conditions', 'logical-forms' ),
				'headline' => __( 'Send each submission down the right path.', 'logical-forms' ),
				'intro'    => __( 'Run a notification, confirmation or connected action only when the submitted answers match your rules.', 'logical-forms' ),
				'benefits' => [
					__( 'Build rules from the fields in your form', 'logical-forms' ),
					__( 'Match all or any of your conditions', 'logical-forms' ),
					__( 'Tailor follow-up to each kind of request', 'logical-forms' ),
				],
				'icon'     => 'settings',
				'example'  => [ __( 'If request type is Sales', 'logical-forms' ), __( 'Notify the sales team', 'logical-forms' ) ],
			],
			'entry_edit'        => [
				'label'    => __( 'Entry editing', 'logical-forms' ),
				'headline' => __( 'Correct an entry without starting over.', 'logical-forms' ),
				'intro'    => __( 'Update submitted answers from the WordPress dashboard when a visitor needs a correction.', 'logical-forms' ),
				'benefits' => [
					__( 'Edit supported field values in the entry screen', 'logical-forms' ),
					__( 'Validate corrections before saving', 'logical-forms' ),
					__( 'Keep the existing entry and its submission history', 'logical-forms' ),
				],
				'icon'     => 'edit',
				'example'  => [ __( 'Contact email', 'logical-forms' ), 'jamie@example.com' ],
			],
			'schedule'          => [
				'label'    => __( 'Form scheduling', 'logical-forms' ),
				'headline' => __( 'Open your form at the right moment.', 'logical-forms' ),
				'intro'    => __( 'Set an opening or closing time for applications, registrations and other time-sensitive forms.', 'logical-forms' ),
				'benefits' => [
					__( 'Schedule when submissions start and finish', 'logical-forms' ),
					__( 'Use your WordPress site timezone', 'logical-forms' ),
					__( 'Customize the messages before opening and after closing', 'logical-forms' ),
				],
				'icon'     => 'calendar',
				'example'  => [ __( 'Registration opens', 'logical-forms' ), __( 'June 1 at 9:00 AM', 'logical-forms' ) ],
			],
			'cap'               => [
				'label'    => __( 'Submission limits', 'logical-forms' ),
				'headline' => __( 'Close submissions when you reach your limit.', 'logical-forms' ),
				'intro'    => __( 'Set a total submission cap for forms with a limited number of places or requests.', 'logical-forms' ),
				'benefits' => [
					__( 'Choose the maximum accepted submissions', 'logical-forms' ),
					__( 'Include existing accepted submissions in the count', 'logical-forms' ),
					__( 'Show your own message when the limit is reached', 'logical-forms' ),
				],
				'icon'     => 'number',
				'example'  => [ __( 'Maximum submissions', 'logical-forms' ), '100' ],
			],
		];
	}

	/**
	 * Load the shared preview only on the owning admin surfaces.
	 *
	 * @return void
	 */
	public static function enqueue(): void {
		$features          = self::features() + self::extensions();
		$catalog           = Catalog::all();
		$activation_script = 'build/js/preview-activation.min.js';
		wp_enqueue_script( 'logical-forms-preview-activation', LFORMS_URL . $activation_script, [ 'logical-forms-modal' ], (string) filemtime( LFORMS_PATH . $activation_script ), true );
		wp_localize_script(
			'logical-forms-preview-activation',
			'logicalFormsPreviewActivation',
			[
				'save_first' => __( 'Save your changes before activating this add-on.', 'logical-forms' ),
				'busy'       => __( 'Activating…', 'logical-forms' ),
				'failed'     => __( 'The add-on could not be activated. Try again or review it in Add-ons.', 'logical-forms' ),
			]
		);

		foreach ( $features as $key => $feature ) {
			$addon   = $feature['addon'] ?? 'logical-forms-pro';
			$action  = self::action( $addon );
			$context = isset( $action['title'] );
			$content = '<ul class="logical-forms-pro-preview-benefits">';

			foreach ( $feature['benefits'] as $benefit ) {
				$content .= '<li>' . Icons::render( 'logical-forms-icon-check' ) . '<span>' . esc_html( $benefit ) . '</span></li>';
			}

			$content .= '</ul>';
			ob_start();
			require LFORMS_PATH . 'templates/admin/pro-preview.php';
			$visual = ob_get_clean();

			if ( $context ) {
				$feature['headline'] = $action['title'];
				$feature['intro']    = $action['note'];
				$content             = '';
				$visual              = '';
			}

			Modal::register(
				( 'logical-forms-pro' === $addon ? 'pro-' : 'addon-' ) . $key,
				[
					'header'  => $catalog[ $addon ]['name'],
					'label'   => $feature['label'],
					'badge'   => 'logical-forms-pro' === $addon ? __( 'Pro', 'logical-forms' ) : __( 'Add-on', 'logical-forms' ),
					'title'   => $feature['headline'],
					'intro'   => $feature['intro'],
					'content' => $content,
					'visual'  => $visual,
					'footer'  => $context ? '' : $action['note'],
					'action'  => $action + [ 'new_tab' => ! $context ],
				]
			);
		}
	}

	/**
	 * Offer existing owners activation or management rather than another purchase.
	 *
	 * @param string $slug Official add-on slug.
	 * @return array Navigation fallback, context and optional explicit activation controls.
	 */
	public static function action( string $slug = 'logical-forms-pro' ): array {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		$plugins = get_plugins();
		$catalog = Catalog::all();
		$name    = $catalog[ $slug ]['name'] ?? 'Logical Forms Pro';

		if ( isset( $plugins[ Catalog::plugin( $slug ) ] ) ) {
			/* translators: %s: Installed add-on name. */
			$title = sprintf( __( '%s is installed.', 'logical-forms' ), $name );

			if ( ! is_plugin_active( Catalog::plugin( $slug ) ) ) {
				/* translators: %s: Inactive add-on name. */
				$title = sprintf( __( '%s is installed but inactive.', 'logical-forms' ), $name );
				return [
					'url'   => AddOnsPage::url(),
					'label' => __( 'Activate add-on', 'logical-forms' ),
					'title' => $title,
					'note'  => __( 'Activate this add-on for the site, then continue on this page.', 'logical-forms' ),
					'post'  => [
						'url'    => admin_url( 'admin-ajax.php' ),
						'fields' => [
							'action'              => 'lforms_activate_preview',
							'lforms_addon'        => $slug,
							'lforms_addon_action' => 'activate',
							'lforms_addon_nonce'  => wp_create_nonce( 'lforms_addon:activate:' . $slug ),
						],
					],
				];
			}

			return [
				'url'   => AddOnsPage::url(),
				'label' => __( 'Manage add-ons', 'logical-forms' ),
				'title' => $title,
				/* translators: %s: Installed add-on name. */
				'note'  => sprintf( __( 'Review %s in Add-ons to activate it and use this feature.', 'logical-forms' ), $name ),
			];
		}

		$status = class_exists( 'OddlyLogical\\Licensing\\LicenseManagerBase' ) ? ( new LicenseManager() )->catalog_status() : 'unavailable';

		if ( 'valid' === $status ) {
			return [
				'url'   => AddOnsPage::url() . '#' . $slug,
				'label' => __( 'Install add-on', 'logical-forms' ),
				/* translators: %s: Missing add-on name. */
				'title' => sprintf( __( '%s is not installed.', 'logical-forms' ), $name ),
				'note'  => __( 'Your license is active. Open Add-ons to install this add-on.', 'logical-forms' ),
			];
		}

		if ( 'invalid' === $status || 'expired' === $status ) {
			return [
				'url'   => AddOnsPage::license_url(),
				'label' => __( 'Review license', 'logical-forms' ),
				'title' => 'expired' === $status ? __( 'Your Logical Forms license has expired.', 'logical-forms' ) : __( 'Your Logical Forms license needs attention.', 'logical-forms' ),
				'note'  => 'expired' === $status ? __( 'Review your license on the Add-ons page to renew it before installing this add-on.', 'logical-forms' ) : __( 'Your saved license key is not valid for add-on downloads. Review and verify it on the Add-ons page.', 'logical-forms' ),
			];
		}

		return [
			'url'   => 'logical-forms-pro' === $slug ? self::url() : ( $catalog[ $slug ]['url'] ?? self::url() ),
			/* translators: %s: Add-on name. */
			'label' => sprintf( __( 'Get %s', 'logical-forms' ), $name ),
			/* translators: %s: Add-on name. */
			'note'  => sprintf( __( 'Included with %s.', 'logical-forms' ), $name ),
		];
	}

	/**
	 * Keep unavailable settings discoverable without duplicating real providers.
	 *
	 * @return array Extensions without a registered settings tab.
	 */
	public static function promotional_extensions(): array {
		$missing = [];

		foreach ( self::extensions() as $key => $preview ) {
			if ( null === SettingsRegistry::get( $preview['tab'] ) ) {
				$missing[ $key ] = $preview;
			}
		}

		return $missing;
	}

	/**
	 * Describe the approved missing-extension previews and their native tab keys.
	 *
	 * @return array Presentations; these never register editable settings or actions.
	 */
	public static function extensions(): array {
		return [
			'create_posts'      => [
				'addon'    => 'logical-forms-create-posts',
				'tab'      => 'post_creation',
				'label'    => __( 'Create Posts', 'logical-forms' ),
				'headline' => __( 'Turn submissions into WordPress content.', 'logical-forms' ),
				'intro'    => __( 'Let visitors submit content through a form, with control over where it goes and how it is published.', 'logical-forms' ),
				'benefits' => [
					__( 'Create posts, pages and supported custom post types', 'logical-forms' ),
					__( 'Map answers to content, taxonomies and custom fields', 'logical-forms' ),
					__( 'Choose authors, publication status and post update behavior', 'logical-forms' ),
				],
				'icon'     => 'file-plus',
				'example'  => [ __( 'Submitted article', 'logical-forms' ), __( 'Create a draft for review', 'logical-forms' ) ],
			],
			'user_registration' => [
				'addon'    => 'logical-forms-user-registration',
				'tab'      => 'user_registration',
				'label'    => __( 'User Registration', 'logical-forms' ),
				'headline' => __( 'Create accounts and keep profiles up to date.', 'logical-forms' ),
				'intro'    => __( 'Build registration and profile forms around the details your WordPress site needs.', 'logical-forms' ),
				'benefits' => [
					__( 'Create User: register new WordPress accounts', 'logical-forms' ),
					__( 'Update User: let signed-in users update mapped profile details', 'logical-forms' ),
					__( 'Configure activation, verification messages and custom user meta', 'logical-forms' ),
				],
				'icon'     => 'user-plus',
				'example'  => [ __( 'Registration form', 'logical-forms' ), __( 'Create an account or update a profile', 'logical-forms' ) ],
			],
			'frontend_editing'  => [
				'addon'    => 'logical-forms-frontend-editing',
				'tab'      => 'entry_editing',
				'label'    => __( 'Front-end Editing', 'logical-forms' ),
				'headline' => __( 'Let people keep their submissions current.', 'logical-forms' ),
				'intro'    => __( 'Give signed-in visitors a way to find and update their own submissions on your website.', 'logical-forms' ),
				'benefits' => [
					__( 'Enable owner editing separately for each form', 'logical-forms' ),
					__( 'Choose editable fields and an optional deadline', 'logical-forms' ),
					__( 'Offer edit links and a My Submissions view', 'logical-forms' ),
				],
				'icon'     => 'edit',
				'example'  => [ __( 'My submission', 'logical-forms' ), __( 'Update your answers', 'logical-forms' ) ],
			],
			'helpscout'         => [
				'addon'    => 'logical-forms-help-scout',
				'tab'      => 'helpscout',
				'label'    => __( 'Help Scout', 'logical-forms' ),
				'headline' => __( 'Bring form requests into your support inbox.', 'logical-forms' ),
				'intro'    => __( 'Create Help Scout conversations with the submitted details your team needs to respond.', 'logical-forms' ),
				'benefits' => [
					__( 'Choose an inbox and map customer details', 'logical-forms' ),
					__( 'Build the subject and message from submitted answers', 'logical-forms' ),
					__( 'Include tags and a private note for your team', 'logical-forms' ),
				],
				'icon'     => 'help-scout',
				'example'  => [ __( 'New support request', 'logical-forms' ), __( 'Send to your Help Scout inbox', 'logical-forms' ) ],
			],
		];
	}
}
