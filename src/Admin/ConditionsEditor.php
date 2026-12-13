<?php
/**
 * Shared field and action conditional editor shell and browser labels.
 *
 * @package LogicalForms\Admin
 */

namespace LogicalForms\Admin;

use LogicalForms\Actions\Action;
use LogicalForms\Conditions;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Keep fixed rule controls in PHP, independent of runtime evaluation.
 */
final class ConditionsEditor {

	/**
	 * Render the fixed trigger and dialog without a second persistence transport.
	 *
	 * @param int    $field_id Configured field identity.
	 * @param array  $group Current conditional group; JavaScript hydrates draft changes.
	 * @param bool   $hidden_value Whether conditions govern an intrinsically hidden value.
	 * @param bool   $page Whether conditions govern the following page.
	 * @param string $target Field, navigation button or action presentation.
	 *
	 * @return void
	 */
	public static function render( int $field_id, array $group, bool $hidden_value = false, bool $page = false, string $target = 'field' ): void {
		$strings           = self::strings();
		$predicate_targets = [ 'confirmation', 'notification', 'integration' ];
		$predicate         = in_array( $target, $predicate_targets, true );

		if ( $predicate ) {
			$strings['disabled'] = __( 'Always', 'logical-forms' );
			$when                = [
				'confirmation' => __( 'Use this confirmation when', 'logical-forms' ),
				'notification' => __( 'Run this notification when', 'logical-forms' ),
				'integration'  => __( 'Run this integration when', 'logical-forms' ),
			];
			$strings['when']     = $when[ $target ];
			$strings['intro']    = __( 'Match submitted field values after the complete form has passed validation.', 'logical-forms' );
			$strings['help']     = __( 'These rules select an action; they do not hide fields or clear values. Internal fields cannot be sources.', 'logical-forms' );
		}

		if ( $hidden_value ) {
			$strings['show']  = __( 'Include', 'logical-forms' );
			$strings['hide']  = __( 'Exclude', 'logical-forms' );
			$strings['when']  = __( 'this value when', 'logical-forms' );
			$strings['intro'] = __( 'Choose when this hidden value is included in the submission.', 'logical-forms' );
		}

		if ( $page ) {
			$strings['title'] = __( 'Page conditional logic', 'logical-forms' );
			$strings['when']  = __( 'the following page when', 'logical-forms' );
			$strings['intro'] = __( 'Choose when the following page is included. Use fields on earlier pages as conditions.', 'logical-forms' );
		}

		if ( 'next' === $target ) {
			$strings['title'] = __( 'Next button conditional logic', 'logical-forms' );
			$strings['when']  = __( 'the Next button when', 'logical-forms' );
			$strings['intro'] = __( 'Control the Next button immediately before this Page Break. Use fields before the break, including those on the page that ends here.', 'logical-forms' );
			$strings['help']  = __( 'These rules only control Next. They do not skip pages, clear values or replace submission validation. Previous remains available.', 'logical-forms' );
		}

		if ( 'submit' === $target ) {
			$strings['when']  = __( 'the Submit button when', 'logical-forms' );
			$strings['intro'] = __( 'Choose when visitors can submit this form based on field values.', 'logical-forms' );
			$strings['help']  = __( 'These rules control Submit without clearing field values. Submission is allowed only while the button’s conditions are met.', 'logical-forms' );
		}

		$count   = count( $group['rules'] );
		$summary = $group['enabled'] ? $strings['enabled'] . ' · ' . sprintf( 1 === $count ? $strings['ruleOne'] : $strings['ruleMany'], number_format_i18n( $count ) ) : $strings['disabled'];
		ob_start();
		try {
			require LFORMS_PATH . 'templates/admin/conditions-editor.php';
			$html = ob_get_contents();
		} finally {
			ob_end_clean();
		}

		/**
		 * Filter fixed conditional controls before their local JavaScript hydration.
		 *
		 * @param string $html Escaped trigger/dialog markup. Retain data-condition hooks.
		 * @param int    $field_id Configured field identity.
		 * @param array  $group Current conditional settings.
		 * @param string $target Field, next, submit, confirmation or notification target.
		 */
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped template and trusted presentation filter.
		echo apply_filters( 'logical_forms_conditions_editor_html', $html, $field_id, $group, $target );
	}

	/**
	 * Bind the shared dialog to an action's native settings POST.
	 *
	 * @param array $form Saved form and source fields.
	 * @param array $item Configured action or new draft.
	 *
	 * @return void
	 */
	public static function render_action( array $form, array $item ): void {
		$sources = [];
		$group   = $item['conditional_logic'] ?? Action::condition_defaults();

		foreach ( Action::condition_fields( $form ) as $id => $field ) {
			$inputs = $field->get_condition_inputs();

			if ( 'internal' !== $field->get_visibility() && ! $field->is_display_only() && $inputs ) {
				$sources[ $id ] = [
					'label'  => $field->get_admin_label(),
					'inputs' => $inputs,
				];
			}
		}

		wp_enqueue_script( 'logical-forms-action-conditions', LFORMS_URL . 'build/js/action-conditions.min.js', [ 'jquery' ], LFORMS_VERSION, true );
		wp_localize_script(
			'logical-forms-action-conditions',
			'logicalFormsActionConditions',
			[
				'sources'   => $sources,
				'operators' => Conditions::operators(),
				'strings'   => self::strings(),
			]
		);
		echo '<div class="logical-forms-action-conditions" data-action-conditions data-action-area="' . esc_attr( $item['area'] ) . '"><input type="hidden" name="conditional_logic" value="' . esc_attr( wp_json_encode( $group ) ) . '">';
		$targets = [
			'confirmations' => 'confirmation',
			'notifications' => 'notification',
			'integrations'  => 'integration',
		];
		self::render( $item['id'], $group, false, false, $targets[ $item['area'] ] );
		echo '<noscript><p>' . esc_html__( 'Existing conditions are retained. Enable JavaScript to edit rules.', 'logical-forms' ) . '</p></noscript></div>';
	}

	/**
	 * Render a Next-button group using one bound JSON value and the shared modal.
	 *
	 * @param array $args Owned identity, attributes and native group value.
	 * @param array $option Setting declaration.
	 * @param array $context Owning builder or pagination context.
	 *
	 * @return string Escaped setting markup.
	 */
	public static function render_next_setting( array $args, array $option, array $context ): string { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- Shared custom-control signature.
		$tag = new \WP_HTML_Tag_Processor( '<input>' );
		$tag->next_tag();
		$identity   = [
			'type'  => 'hidden',
			'id'    => $args['id'],
			'name'  => $args['name'],
			'value' => wp_json_encode( $args['value'] ),
		];
		$attributes = array_replace( $args['attributes'] ?? [], $identity );

		foreach ( $attributes as $name => $value ) {
			$tag->set_attribute( $name, $value );
		}

		ob_start();
		try {
			self::render( (int) ( $context['field_id'] ?? 0 ), $args['value'], false, false, 'next' );
			return $tag->get_updated_html() . ob_get_contents();
		} finally {
			ob_end_clean();
		}
	}

	/**
	 * Decode native settings POST transport; the existing rule validator owns shape.
	 *
	 * @param mixed $raw Posted group or JSON text.
	 * @param array $option Setting declaration.
	 *
	 * @return mixed Native group candidate.
	 */
	public static function submitted_next( $raw, array $option ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- Shared custom-control signature.
		return is_string( $raw ) ? json_decode( $raw, true ) : $raw;
	}

	/**
	 * Export translated labels alongside the existing builder configuration.
	 *
	 * @return array UI strings.
	 */
	public static function strings(): array {
		return [
			'always'     => __( 'Always', 'logical-forms' ),
			'title'      => __( 'Conditional logic', 'logical-forms' ),
			/* translators: %s: field or Section label. */
			'titleFor'   => __( 'Conditional logic for %s', 'logical-forms' ),
			'intro'      => __( 'Choose when this field appears based on other field values.', 'logical-forms' ),
			'enabled'    => __( 'Enabled', 'logical-forms' ),
			'disabled'   => __( 'Disabled', 'logical-forms' ),
			/* translators: %s: number of conditional rules. */
			'ruleOne'    => __( '%s rule', 'logical-forms' ),
			/* translators: %s: number of conditional rules. */
			'ruleMany'   => __( '%s rules', 'logical-forms' ),
			'close'      => __( 'Close', 'logical-forms' ),
			'done'       => __( 'Done', 'logical-forms' ),
			'source'     => __( 'Field', 'logical-forms' ),
			'enable'     => __( 'Enable conditional logic', 'logical-forms' ),
			'indicator'  => __( 'Conditional logic', 'logical-forms' ),
			'show'       => __( 'Show', 'logical-forms' ),
			'hide'       => __( 'Hide', 'logical-forms' ),
			'when'       => __( 'this field when', 'logical-forms' ),
			'all'        => __( 'All', 'logical-forms' ),
			'any'        => __( 'Any', 'logical-forms' ),
			'match'      => __( 'of these rules match:', 'logical-forms' ),
			'field'      => __( 'Choose a field', 'logical-forms' ),
			'missing'    => __( 'Unavailable source or choice. This rule will not match.', 'logical-forms' ),
			'add'        => __( 'Add condition', 'logical-forms' ),
			'remove'     => __( 'Remove condition', 'logical-forms' ),
			'value'      => __( 'Comparison value', 'logical-forms' ),
			'comparison' => __( 'Comparison', 'logical-forms' ),
			'childHint'  => __( 'Fields inside this section can’t control when it appears.', 'logical-forms' ),
			'childNote'  => __( 'inside this section', 'logical-forms' ),
			'cycleNote'  => __( 'already depends on this field', 'logical-forms' ),
			'circular'   => __( 'This rule would create a circular dependency. Choose a field whose visibility doesn’t depend on this one.', 'logical-forms' ),
			'help'       => __( 'Values made inactive by these conditions are cleared. Hidden visibility keeps values available; Internal fields cannot be sources.', 'logical-forms' ),
		];
	}
}
