<?php
/**
 * Explicit per-form personal data policy.
 *
 * @package LogicalForms\Privacy
 */

namespace LogicalForms\Privacy;

use LogicalForms\Admin\SettingControls;
use LogicalForms\Forms\Layout;
use LogicalForms\Forms\SettingsRegistry;
use LogicalForms\Loader;
use LogicalForms\Retention\Policy;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reuse the native settings writer and searchable field controls.
 */
final class Settings {

	/**
	 * Register the policy without changing saved forms.
	 *
	 * @return void
	 */
	public static function register(): void {
		Policy::register();
		SettingControls::register( 'lforms_privacy_fields', [ self::class, 'render_fields' ], [ self::class, 'submit_fields' ] );
		$fields = [
			'subject'       => [
				'type'       => 'select',
				'value_type' => 'string',
				'label'      => __( 'Identify the person', 'logical-forms' ),
				'default'    => 'email',
				'options'    => [
					'email' => __( 'Selected email field', 'logical-forms' ),
					'user'  => __( 'Attributed submission user', 'logical-forms' ),
				],
			],
			'email_field'   => [
				'type'             => 'select',
				'value_type'       => 'integer',
				'label'            => __( 'Subject email field', 'logical-forms' ),
				'description'      => __( 'Choose the person whose data this entry describes. Other contact or repeated-row email addresses do not identify the subject. Account registration journals use their own proven account relationship.', 'logical-forms' ),
				'default'          => 0,
				'choices_callback' => [ self::class, 'email_choices' ],
				'searchable'       => true,
			],
			'export'        => [
				'type'       => 'toggle',
				'value_type' => 'boolean',
				'label'      => __( 'Include entries in personal data exports', 'logical-forms' ),
				'default'    => false,
			],
			'export_fields' => [
				'type'        => 'lforms_privacy_fields',
				'value_type'  => 'string_list',
				'label'       => __( 'Exported fields', 'logical-forms' ),
				'description' => __( 'Leave empty to include all stored nonsecret fields. Exclude fields describing other people. Internal staff notes are excluded; uploads include metadata without download links.', 'logical-forms' ),
				'default'     => [],
			],
			'erasure'       => [
				'type'        => 'select',
				'value_type'  => 'string',
				'label'       => __( 'Personal data erasure', 'logical-forms' ),
				'description' => __( 'Permanent erasure removes the whole entry, notes, Activity, action records and owned entry files. Accounts, profiles, posts, copied media, locations, sent email and remote content remain for separate review. Minimum account restrictions and anti-replay records may remain. Front-end entry links will stop working.', 'logical-forms' ),
				'default'     => 'retain',
				'options'     => [
					'retain' => __( 'Retain entries for manual review', 'logical-forms' ),
					'delete' => __( 'Permanently delete matching entries and owned files', 'logical-forms' ),
				],
			],
		];
		SettingsRegistry::register(
			'privacy',
			[
				'privacy' => [
					'title'       => __( 'Privacy', 'logical-forms' ),
					'icon'        => 'logical-forms-icon-hidden',
					'position'    => 45,
					'description' => __( 'Configure personal data requests and automatic entry retention. Accounts, posts and remote content have separate lifecycles.', 'logical-forms' ),
					'sections'    => [
						'personal_data' => [
							'title'  => __( 'Personal data', 'logical-forms' ),
							'fields' => $fields,
						],
						'retention'     => [
							'title'  => __( 'Entry retention', 'logical-forms' ),
							'fields' => Policy::fields(),
						],
					],
				],
			],
			'manage_options',
			[ self::class, 'validate' ]
		);
	}

	/**
	 * Read validated native policy.
	 *
	 * @param array $form Saved form.
	 * @return array Policy or empty array.
	 */
	public static function values( array $form ): array {
		$values = SettingsRegistry::values( 'privacy', $form );
		return is_wp_error( $values ) ? [] : $values;
	}

	/**
	 * Require an identifier when participation is enabled.
	 *
	 * @param array $values Native values.
	 * @return true|\WP_Error Validation result.
	 */
	public static function validate( array $values ) {
		$retention = Policy::validate( $values );

		if ( is_wp_error( $retention ) ) {
			return $retention;
		}

		if ( ( $values['export'] || 'delete' === $values['erasure'] ) && 'email' === $values['subject'] && $values['email_field'] < 1 ) {
			return new \WP_Error( 'logical_forms_privacy_identifier', __( 'Choose the subject email field before enabling personal data export or deletion.', 'logical-forms' ) );
		}

		foreach ( $values['export_fields'] as $id ) {
			if ( ! preg_match( '/^[1-9][0-9]*$/D', $id ) ) {
				return new \WP_Error( 'logical_forms_privacy_fields', __( 'Choose valid export fields.', 'logical-forms' ) );
			}
		}

		return true;
	}

	/**
	 * List only non-repeated email subjects.
	 *
	 * @param array $form Saved form.
	 * @return array Subject choices.
	 */
	public static function email_choices( array $form ): array {
		$options = [];

		foreach ( $form['definition']['fields'] as $id => $field ) {
			if ( 'email' === $field['type'] && ! self::repeated( $form, (int) $id ) ) {
				$options[ $id ] = ( $field['settings']['label'] ?? 'Email' ) . ' (#' . $id . ')';
			}
		}

		return $options;
	}

	/**
	 * Detect a repeater child's layout placement without evaluating answers.
	 *
	 * @param array $form Saved form.
	 * @param int   $id Field identity.
	 * @return bool Whether the field is repeated.
	 */
	public static function repeated( array $form, int $id ): bool {
		foreach ( $form['definition']['layout']['groups'] ?? [] as $parent => $group ) {
			if ( 'repeater' === ( $form['definition']['fields'][ $parent ]['type'] ?? '' ) && in_array( $id, Layout::ids( $form['definition']['layout'], (int) $parent, false ), true ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Render the shared searchable multiselect.
	 *
	 * @param array $args Control arguments.
	 * @param array $option Declaration.
	 * @param array $context Native context.
	 * @return string Control markup.
	 */
	public static function render_fields( array $args, array $option, array $context ): string { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- Shared control signature.
		/**
		 * Explain conflicting entry/account subject mappings on the native editor.
		 *
		 * @param array $notes Plain-text policy notes.
		 * @param array $form Current form.
		 */
		$notes = apply_filters( 'logical_forms_privacy_policy_notes', [], $context['form'] );

		foreach ( (array) $notes as $note ) {
			if ( is_string( $note ) ) {
				$args['description'] .= ' ' . wp_strip_all_tags( $note );
			}
		}

		$options = [];

		foreach ( $context['form']['definition']['fields'] as $id => $definition ) {
			$provider = Loader::fields()->get( $definition['type'] );

			if ( 'password' !== $definition['type'] && ( ! $provider || ( ! $provider->is_sensitive() && ! $provider->is_display_only() ) ) ) {
				$options[ $id ] = ( $definition['settings']['label'] ?? $definition['type'] ) . ' (#' . $id . ')';
			}
		}

		$args['empty_name']             = $args['name'];
		$args['name']                  .= '[]';
		$args['options']                = $options;
		$args['searchable']             = true;
		$args['attributes']['multiple'] = true;
		ob_start();
		$context['ui']->select( $args );
		return ob_get_clean();
	}

	/**
	 * Read a bounded native field list.
	 *
	 * @param mixed $raw Submitted value.
	 * @return array|\WP_Error Field IDs.
	 */
	public static function submit_fields( $raw ) {
		if ( null === $raw || '' === $raw ) {
			return [];
		}

		return is_array( $raw ) && count( $raw ) <= 1000 ? $raw : new \WP_Error( 'logical_forms_privacy_fields', __( 'Choose export fields from the list.', 'logical-forms' ) );
	}
}
