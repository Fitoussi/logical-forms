<?php
/**
 * Local starter definitions for explicit new-form creation.
 *
 * @package LogicalForms\Forms
 */

namespace LogicalForms\Forms;

use LogicalForms\Actions\Configuration;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Supply ordinary native definitions without storing a template dependency.
 */
final class Templates {

	/**
	 * Describe bundled starters after field providers have registered.
	 *
	 * @return array Templates keyed by stable slug, with title, name, description and definition.
	 */
	public static function all(): array {
		$required    = [ 'required' => true ];
		$service     = [
			'choices' => [
				[
					'label' => __( 'Consultation', 'logical-forms' ),
					'value' => 'consultation',
				],
				[
					'label' => __( 'Project', 'logical-forms' ),
					'value' => 'project',
				],
				[
					'label' => __( 'Other', 'logical-forms' ),
					'value' => 'other',
				],
			],
		];
		$attendees   = [
			'required' => true,
			'min'      => '1',
			'step'     => '1',
			'default'  => '1',
		];
		$attending   = self::choices(
			[
				'yes' => __( 'Yes', 'logical-forms' ),
				'no'  => __( 'No', 'logical-forms' ),
			]
		);
		$resume      = [
			'required'      => true,
			'allowed_types' => [ 'pdf', 'doc', 'docx' ],
		];
		$uploads     = [
			'required' => true,
			'multiple' => true,
		];
		$guest_logic = [
			'enabled'  => true,
			'action'   => 'show',
			'relation' => 'all',
			'rules'    => [
				[
					'field'    => 3,
					'input'    => '',
					'operator' => 'is',
					'value'    => 'yes',
				],
			],
		];
		$templates   = [
			'blank'        => [
				'title'       => __( 'Blank form', 'logical-forms' ),
				'name'        => __( 'Untitled form', 'logical-forms' ),
				'description' => __( 'Start with an empty canvas and add your own fields.', 'logical-forms' ),
				'definition'  => self::definition( [] ),
			],
			'contact'      => [
				'category'    => 'business',
				'title'       => __( 'Contact', 'logical-forms' ),
				'name'        => __( 'Contact form', 'logical-forms' ),
				'description' => __( 'Let visitors get in touch with a question or message.', 'logical-forms' ),
				'definition'  => self::definition(
					[
						1 => self::field( 'name', __( 'Name', 'logical-forms' ), $required ),
						2 => self::field( 'email', __( 'Email', 'logical-forms' ), $required ),
						3 => self::field( 'paragraph', __( 'Message', 'logical-forms' ), $required ),
					],
					__( 'Send message', 'logical-forms' ),
					__( 'Thank you for getting in touch. We have received your message.', 'logical-forms' ),
					__( 'New contact message: {form_title}', 'logical-forms' )
				),
			],
			'quote'        => [
				'category'    => 'business',
				'title'       => __( 'Request a quote', 'logical-forms' ),
				'name'        => __( 'Request a quote', 'logical-forms' ),
				'description' => __( 'Collect contact information and a few project details.', 'logical-forms' ),
				'definition'  => self::definition(
					[
						1 => self::field( 'name', __( 'Name', 'logical-forms' ), $required ),
						2 => self::field( 'email', __( 'Email', 'logical-forms' ), $required ),
						3 => self::field( 'phone', __( 'Phone', 'logical-forms' ) ),
						4 => self::field( 'select', __( 'Service', 'logical-forms' ), $service ),
						5 => self::field( 'paragraph', __( 'Project details', 'logical-forms' ), $required ),
					],
					__( 'Request a quote', 'logical-forms' ),
					__( 'Thank you. We have received your quote request and will review your project details.', 'logical-forms' ),
					__( 'New quote request: {form_title}', 'logical-forms' )
				),
			],
			'estimate'     => [
				'category'    => 'business',
				'title'       => __( 'Instant estimate', 'logical-forms' ),
				'name'        => __( 'Instant estimate', 'logical-forms' ),
				'description' => __( 'Show an estimated total based on quantity. Edit the sample rate of 25 in the Estimated total formula.', 'logical-forms' ),
				'definition'  => self::definition(
					[
						1 => self::field( 'name', __( 'Name', 'logical-forms' ), $required ),
						2 => self::field( 'email', __( 'Email', 'logical-forms' ), $required ),
						3 => self::field(
							'number',
							__( 'Quantity', 'logical-forms' ),
							[
								'required' => true,
								'min'      => '1',
								'step'     => '1',
								'default'  => '1',
							]
						),
						4 => self::field(
							'number',
							__( 'Estimated total', 'logical-forms' ),
							[
								'calculation_enabled' => true,
								'formula'             => '{field:3} * 25',
							]
						),
					],
					__( 'Request estimate', 'logical-forms' ),
					__( 'Your estimated total is {field:4}. We have received your request.', 'logical-forms' ),
					__( 'New estimate request: {form_title}', 'logical-forms' )
				),
			],
			'feedback'     => [
				'category'    => 'feedback',
				'title'       => __( 'Feedback', 'logical-forms' ),
				'name'        => __( 'Feedback form', 'logical-forms' ),
				'description' => __( 'Ask for a rating and comments, with an optional email.', 'logical-forms' ),
				'definition'  => self::definition(
					[
						1 => self::field( 'rating', __( 'Rating', 'logical-forms' ), $required ),
						2 => self::field( 'paragraph', __( 'Comments', 'logical-forms' ) ),
						3 => self::field( 'email', __( 'Email', 'logical-forms' ) ),
					],
					__( 'Send feedback', 'logical-forms' ),
					__( 'Thank you for sharing your feedback.', 'logical-forms' ),
					__( 'New feedback: {form_title}', 'logical-forms' )
				),
			],
			'event'        => [
				'category'    => 'events',
				'title'       => __( 'Event registration', 'logical-forms' ),
				'name'        => __( 'Event registration', 'logical-forms' ),
				'description' => __( 'Gather attendee contact information and party size.', 'logical-forms' ),
				'definition'  => self::definition(
					[
						1 => self::field( 'name', __( 'Name', 'logical-forms' ), $required ),
						2 => self::field( 'email', __( 'Email', 'logical-forms' ), $required ),
						3 => self::field( 'number', __( 'Number of attendees', 'logical-forms' ), $attendees ),
						4 => self::field( 'paragraph', __( 'Notes', 'logical-forms' ) ),
					],
					__( 'Register', 'logical-forms' ),
					__( 'Thank you. We have received your event registration.', 'logical-forms' ),
					__( 'New event registration: {form_title}', 'logical-forms' )
				),
			],
			'newsletter'   => [
				'category'    => 'business',
				'title'       => __( 'Newsletter signup', 'logical-forms' ),
				'name'        => __( 'Newsletter signup', 'logical-forms' ),
				'description' => __( 'Collect newsletter signups for export. Automatic mailing-list subscription requires an integration.', 'logical-forms' ),
				'definition'  => self::definition(
					[
						1 => self::field( 'name', __( 'Name', 'logical-forms' ) ),
						2 => self::field( 'email', __( 'Email', 'logical-forms' ), $required ),
						3 => self::field( 'consent', __( 'Subscription consent', 'logical-forms' ), $required + [ 'agreement' => __( 'I would like to receive the newsletter by email.', 'logical-forms' ) ] ),
					],
					__( 'Sign up', 'logical-forms' ),
					__( 'Thank you. We have received your newsletter signup request.', 'logical-forms' ),
					__( 'New newsletter signup: {form_title}', 'logical-forms' )
				),
			],
			'support'      => [
				'category'    => 'business',
				'title'       => __( 'Support request', 'logical-forms' ),
				'name'        => __( 'Support request', 'logical-forms' ),
				'description' => __( 'Collect a question or issue with a category and optional supporting file.', 'logical-forms' ),
				'definition'  => self::definition(
					[
						1 => self::field( 'name', __( 'Name', 'logical-forms' ), $required ),
						2 => self::field( 'email', __( 'Email', 'logical-forms' ), $required ),
						3 => self::field( 'text', __( 'Subject', 'logical-forms' ), $required ),
						4 => self::field(
							'select',
							__( 'Request category', 'logical-forms' ),
							$required + self::choices(
								[
									'general'   => __( 'General question', 'logical-forms' ),
									'technical' => __( 'Technical issue', 'logical-forms' ),
									'account'   => __( 'Account or billing', 'logical-forms' ),
								]
							)
						),
						5 => self::field( 'paragraph', __( 'How can we help?', 'logical-forms' ), $required ),
						6 => self::field( 'file_upload', __( 'Supporting file', 'logical-forms' ) ),
					],
					__( 'Send request', 'logical-forms' ),
					__( 'Thank you. We have received your support request.', 'logical-forms' ),
					__( 'New support request: {form_title}', 'logical-forms' )
				),
			],
			'job'          => [
				'category'    => 'applications',
				'title'       => __( 'Job application', 'logical-forms' ),
				'name'        => __( 'Job application', 'logical-forms' ),
				'description' => __( 'Gather applicant details, experience and a resume.', 'logical-forms' ),
				'definition'  => self::definition(
					[
						1 => self::field( 'name', __( 'Name', 'logical-forms' ), $required ),
						2 => self::field( 'email', __( 'Email', 'logical-forms' ), $required ),
						3 => self::field( 'phone', __( 'Phone', 'logical-forms' ) ),
						4 => self::field( 'text', __( 'Position applied for', 'logical-forms' ), $required ),
						5 => self::field( 'paragraph', __( 'Relevant experience', 'logical-forms' ), $required ),
						6 => self::field( 'file_upload', __( 'Resume', 'logical-forms' ), $resume ),
						7 => self::field( 'url', __( 'Portfolio or website', 'logical-forms' ) ),
					],
					__( 'Submit application', 'logical-forms' ),
					__( 'Thank you. We have received your application and resume.', 'logical-forms' ),
					__( 'New job application: {form_title}', 'logical-forms' )
				),
			],
			'appointment'  => [
				'category'    => 'business',
				'title'       => __( 'Appointment request', 'logical-forms' ),
				'name'        => __( 'Appointment request', 'logical-forms' ),
				'description' => __( 'Collect a preferred date and time. Appointments are confirmed separately.', 'logical-forms' ),
				'definition'  => self::definition(
					[
						1 => self::field( 'name', __( 'Name', 'logical-forms' ), $required ),
						2 => self::field( 'email', __( 'Email', 'logical-forms' ), $required ),
						3 => self::field( 'phone', __( 'Phone', 'logical-forms' ) ),
						4 => self::field( 'text', __( 'Service requested', 'logical-forms' ), $required ),
						5 => self::field( 'date', __( 'Preferred date', 'logical-forms' ), $required ),
						6 => self::field( 'time', __( 'Preferred time', 'logical-forms' ) ),
						7 => self::field( 'paragraph', __( 'Notes', 'logical-forms' ) ),
					],
					__( 'Request appointment', 'logical-forms' ),
					__( 'Thank you. We have received your appointment request. Your appointment is not confirmed until we contact you.', 'logical-forms' ),
					__( 'New appointment request: {form_title}', 'logical-forms' )
				),
			],
			'rsvp'         => [
				'category'    => 'events',
				'title'       => __( 'RSVP', 'logical-forms' ),
				'name'        => __( 'RSVP', 'logical-forms' ),
				'description' => __( 'Ask whether guests will attend, with guest count and dietary preferences when attending.', 'logical-forms' ),
				'definition'  => self::definition(
					[
						1 => self::field( 'name', __( 'Name', 'logical-forms' ), $required ),
						2 => self::field( 'email', __( 'Email', 'logical-forms' ), $required ),
						3 => self::field( 'radio', __( 'Will you attend?', 'logical-forms' ), $required + $attending ),
						4 => self::field( 'number', __( 'Number attending, including you', 'logical-forms' ), $attendees ) + [ 'conditional_logic' => $guest_logic ],
						5 => self::field( 'paragraph', __( 'Dietary preferences', 'logical-forms' ) ) + [ 'conditional_logic' => $guest_logic ],
					],
					__( 'Send RSVP', 'logical-forms' ),
					__( 'Thank you. We have received your RSVP.', 'logical-forms' ),
					__( 'New RSVP: {form_title}', 'logical-forms' )
				),
			],
			'testimonial'  => [
				'category'    => 'feedback',
				'title'       => __( 'Testimonial', 'logical-forms' ),
				'name'        => __( 'Testimonial', 'logical-forms' ),
				'description' => __( 'Collect a customer testimonial and their permission to publish it.', 'logical-forms' ),
				'definition'  => self::definition(
					[
						1 => self::field( 'name', __( 'Name', 'logical-forms' ), $required ),
						2 => self::field( 'email', __( 'Email', 'logical-forms' ), $required ),
						3 => self::field( 'text', __( 'Company', 'logical-forms' ) ),
						4 => self::field( 'rating', __( 'Rating', 'logical-forms' ), $required ),
						5 => self::field( 'paragraph', __( 'Your testimonial', 'logical-forms' ), $required ),
						6 => self::field( 'consent', __( 'Permission to publish', 'logical-forms' ), $required + [ 'agreement' => __( 'You may publish my testimonial with my name and company.', 'logical-forms' ) ] ),
					],
					__( 'Send testimonial', 'logical-forms' ),
					__( 'Thank you for sharing your experience and allowing us to publish your testimonial.', 'logical-forms' ),
					__( 'New testimonial: {form_title}', 'logical-forms' )
				),
			],
			'files'        => [
				'category'    => 'business',
				'title'       => __( 'File submission', 'logical-forms' ),
				'name'        => __( 'File submission', 'logical-forms' ),
				'description' => __( 'Receive files with a title, contact details and accompanying notes.', 'logical-forms' ),
				'definition'  => self::definition(
					[
						1 => self::field( 'name', __( 'Name', 'logical-forms' ), $required ),
						2 => self::field( 'email', __( 'Email', 'logical-forms' ), $required ),
						3 => self::field( 'text', __( 'Submission title', 'logical-forms' ), $required ),
						4 => self::field( 'file_upload', __( 'Files', 'logical-forms' ), $uploads ),
						5 => self::field( 'paragraph', __( 'Notes', 'logical-forms' ) ),
					],
					__( 'Submit files', 'logical-forms' ),
					__( 'Thank you. We have received your files.', 'logical-forms' ),
					__( 'New file submission: {form_title}', 'logical-forms' )
				),
			],
			'volunteer'    => [
				'category'    => 'applications',
				'title'       => __( 'Volunteer application', 'logical-forms' ),
				'name'        => __( 'Volunteer application', 'logical-forms' ),
				'description' => __( 'Learn about prospective volunteers, their interests, availability and experience.', 'logical-forms' ),
				'definition'  => self::definition(
					[
						1 => self::field( 'name', __( 'Name', 'logical-forms' ), $required ),
						2 => self::field( 'email', __( 'Email', 'logical-forms' ), $required ),
						3 => self::field( 'phone', __( 'Phone', 'logical-forms' ) ),
						4 => self::field(
							'checkboxes',
							__( 'Areas of interest', 'logical-forms' ),
							$required + self::choices(
								[
									'events'   => __( 'Events', 'logical-forms' ),
									'outreach' => __( 'Community outreach', 'logical-forms' ),
									'office'   => __( 'Office support', 'logical-forms' ),
									'other'    => __( 'Other', 'logical-forms' ),
								]
							)
						),
						5 => self::field( 'paragraph', __( 'Availability', 'logical-forms' ), $required ),
						6 => self::field( 'paragraph', __( 'Relevant experience', 'logical-forms' ) ),
						7 => self::field( 'paragraph', __( 'Additional information', 'logical-forms' ) ),
					],
					__( 'Apply to volunteer', 'logical-forms' ),
					__( 'Thank you for offering your time. We have received your volunteer application.', 'logical-forms' ),
					__( 'New volunteer application: {form_title}', 'logical-forms' )
				),
			],
			'intake'       => [
				'category'    => 'business',
				'title'       => __( 'Client intake', 'logical-forms' ),
				'name'        => __( 'Client intake', 'logical-forms' ),
				'description' => __( 'Collect contact and company details, then requirements on a second page.', 'logical-forms' ),
				'definition'  => self::definition(
					[
						1  => self::field( 'name', __( 'Name', 'logical-forms' ), $required ),
						2  => self::field( 'email', __( 'Email', 'logical-forms' ), $required ),
						3  => self::field( 'phone', __( 'Phone', 'logical-forms' ) ),
						4  => self::field( 'text', __( 'Company', 'logical-forms' ) ),
						5  => self::field( 'url', __( 'Website', 'logical-forms' ) ),
						6  => self::field( 'address', __( 'Address', 'logical-forms' ) ),
						7  => self::field( 'page_break', __( 'Your requirements', 'logical-forms' ) ),
						8  => self::field(
							'checkboxes',
							__( 'Services needed', 'logical-forms' ),
							self::choices(
								[
									'consulting' => __( 'Consulting', 'logical-forms' ),
									'project'    => __( 'Project services', 'logical-forms' ),
									'ongoing'    => __( 'Ongoing support', 'logical-forms' ),
								]
							)
						),
						9  => self::field( 'paragraph', __( 'Background information', 'logical-forms' ), $required ),
						10 => self::field( 'paragraph', __( 'Goals and requirements', 'logical-forms' ), $required ),
					],
					__( 'Send information', 'logical-forms' ),
					__( 'Thank you. We have received your information and requirements.', 'logical-forms' ),
					__( 'New client intake: {form_title}', 'logical-forms' )
				),
			],
			'satisfaction' => [
				'category'    => 'feedback',
				'title'       => __( 'Customer satisfaction survey', 'logical-forms' ),
				'name'        => __( 'Customer satisfaction survey', 'logical-forms' ),
				'description' => __( 'Ask about product and service satisfaction, recommendations and improvements.', 'logical-forms' ),
				'definition'  => self::definition(
					[
						1 => self::field( 'rating', __( 'Overall experience', 'logical-forms' ), $required ),
						2 => self::field( 'rating', __( 'Product or service quality', 'logical-forms' ), $required ),
						3 => self::field( 'rating', __( 'Customer service', 'logical-forms' ) ),
						4 => self::field(
							'radio',
							__( 'Would you recommend us?', 'logical-forms' ),
							$required + self::choices(
								[
									'yes'   => __( 'Yes', 'logical-forms' ),
									'maybe' => __( 'Maybe', 'logical-forms' ),
									'no'    => __( 'No', 'logical-forms' ),
								]
							)
						),
						5 => self::field( 'paragraph', __( 'What could we improve?', 'logical-forms' ) ),
						6 => self::field( 'email', __( 'Email, if you would like a reply', 'logical-forms' ) ),
					],
					__( 'Send survey', 'logical-forms' ),
					__( 'Thank you for taking the time to complete our survey.', 'logical-forms' ),
					__( 'New customer satisfaction survey: {form_title}', 'logical-forms' )
				),
			],
		];

		$templates['intake']['definition']['settings']['pagination'] = [ 'first_page_title' => __( 'Contact details', 'logical-forms' ) ];

		/**
		 * Add or customize local starters; definitions use the ordinary form contract.
		 *
		 * @param array $templates Slug-keyed metadata and native definition arrays; category is optional.
		 */
		return apply_filters( 'logical_forms_form_templates', $templates );
	}

	/**
	 * Describe chooser categories independently from field palette categories.
	 *
	 * @return array Stable category keys and translated labels.
	 */
	public static function categories(): array {
		$categories = [
			'business'     => __( 'Contact & business', 'logical-forms' ),
			'applications' => __( 'Applications', 'logical-forms' ),
			'events'       => __( 'Events', 'logical-forms' ),
			'feedback'     => __( 'Feedback', 'logical-forms' ),
		];

		/**
		 * Customize category labels or register a category for an extension starter.
		 *
		 * @param array $categories Category slug to plain translated label.
		 */
		return apply_filters( 'logical_forms_form_template_categories', $categories );
	}

	/**
	 * Convert stable value-to-label choices into the native field setting.
	 *
	 * @param array $options Stable values and translated labels.
	 *
	 * @return array Native choices setting.
	 */
	private static function choices( array $options ): array {
		$choices = [];

		foreach ( $options as $value => $label ) {
			$choices[] = [
				'label' => $label,
				'value' => $value,
			];
		}

		return [ 'choices' => $choices ];
	}

	/**
	 * Declare a field using provider defaults for every omitted setting.
	 *
	 * @param string $type Registered field type.
	 * @param string $label Visible field label.
	 * @param array  $settings Additional settings.
	 *
	 * @return array Native field candidate.
	 */
	private static function field( string $type, string $label, array $settings = [] ): array {
		return [
			'type'     => $type,
			'settings' => [ 'label' => $label ] + $settings,
		];
	}

	/**
	 * Give each field its own row and tailor the ordinary native response settings.
	 *
	 * @param array  $fields Native fields keyed by local identity.
	 * @param string $submit Submit button label; empty retains normal defaults.
	 * @param string $message Confirmation message.
	 * @param string $subject Administrator notification subject.
	 *
	 * @return array Editable native definition.
	 */
	private static function definition( array $fields, string $submit = '', string $message = '', string $subject = '' ): array {
		$rows = [];

		foreach ( $fields as $id => $field ) {
			$rows[] = [
				'id'     => 'r_starter_' . $id,
				'fields' => [ $id ],
			];
		}

		$definition = [
			'fields' => $fields,
			'layout' => [ 'rows' => $rows ],
		];

		if ( '' !== $submit ) {
			$definition['settings']                     = [ 'submit_label' => $submit ];
			$actions                                    = Configuration::defaults();
			$actions['items'][1]['settings']['message'] = $message;
			$actions['items'][2]['settings']['subject'] = $subject;
			$definition['actions']                      = $actions;
		}

		return $definition;
	}
}
