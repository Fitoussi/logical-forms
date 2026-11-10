<?php
/**
 * Form-level dependency checks and application of calculated Number values.
 *
 * @package LogicalForms\Calculations
 */

namespace LogicalForms\Calculations;

use LogicalForms\Fields\Decimal;
use LogicalForms\Fields\Number;
use LogicalForms\Forms\Layout;
use LogicalForms\Forms\Pages;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Keep references tied to saved field IDs and the Number value pipeline.
 */
final class Fields {

	/**
	 * Identify a configured result in a saved field document.
	 *
	 * @param array $field Field definition.
	 *
	 * @return bool Whether the field is calculated.
	 */
	public static function enabled( array $field ): bool {
		return 'number' === ( $field['type'] ?? '' ) && true === ( $field['settings']['calculation_enabled'] ?? false );
	}

	/**
	 * Check one draft formula and the placement of its direct operands.
	 *
	 * @param int   $id Selected, calculation-enabled Number field.
	 * @param array $fields Draft field definitions.
	 * @param array $layout Draft layout.
	 *
	 * @return true|\WP_Error Validation outcome.
	 */
	public static function validate_formula( int $id, array $fields, array $layout ) {
		$formula = $fields[ $id ]['settings']['formula'] ?? null;
		$program = is_string( $formula ) ? Formula::compile( $formula ) : null;

		if ( null === $program ) {
			return self::error( $id, __( 'Enter a valid calculation formula.', 'logical-forms' ) );
		}

		$layout = Layout::prepare( $layout, $fields );

		if ( is_wp_error( $layout ) ) {
			return $layout;
		}

		$pages = [];
		$page  = 0;

		foreach ( Layout::ids( $layout, null, false ) as $root ) {
			$type = $fields[ $root ]['type'] ?? '';

			if ( 'page_break' === $type ) {
				++$page;
			}

			$pages[ $root ] = $page;

			if ( 'repeater' !== $type && isset( $layout['groups'][ $root ] ) ) {
				foreach ( Layout::ids( $layout, $root, false ) as $child ) {
					$pages[ $child ] = $page;
				}
			}
		}

		if ( ! isset( $pages[ $id ] ) || 'visible' !== ( $fields[ $id ]['settings']['visibility'] ?? 'visible' ) ) {
			return self::error( $id, __( 'A calculated Number must be visible and outside a Repeater.', 'logical-forms' ) );
		}

		foreach ( array_unique( array_filter( $program, 'is_int' ) ) as $source ) {
			if ( $source === $id ) {
				return self::error( $id, __( 'A calculation cannot refer to itself.', 'logical-forms' ) );
			}

			if (
				! isset( $pages[ $source ] )
				|| 'number' !== ( $fields[ $source ]['type'] ?? '' )
				|| 'visible' !== ( $fields[ $source ]['settings']['visibility'] ?? 'visible' )
				|| $pages[ $source ] > $pages[ $id ]
			) {
				return self::unavailable_source( $id, $source );
			}
		}

		return true;
	}

	/**
	 * Compile and order calculations for the current form.
	 *
	 * @param array $fields Saved field definitions.
	 *
	 * @return array|\WP_Error Ordered calculations or a keyed configuration error.
	 */
	public static function plan( array $fields ) {
		$calculations = [];

		foreach ( $fields as $id => $field ) {
			if ( ! self::enabled( $field ) ) {
				continue;
			}

			$settings = $field['settings'];
			$program  = Formula::compile( $settings['formula'] );

			if ( null === $program ) {
				return self::error( $id, __( 'Enter a valid calculation formula.', 'logical-forms' ) );
			}

			$calculations[ $id ] = [
				'program' => $program,
				'sources' => array_unique( array_filter( $program, 'is_int' ) ),
				'places'  => $settings['calculation_places'],
			];
		}

		$ordered  = [];
		$visiting = [];

		foreach ( array_keys( $calculations ) as $id ) {
			if ( ! self::visit( $id, $calculations, $visiting, $ordered ) ) {
				return self::error( $id, __( 'A calculation cannot refer to itself or form a circular dependency.', 'logical-forms' ) );
			}
		}

		return $ordered;
	}

	/**
	 * Resolve dependencies before their consumers.
	 *
	 * @param int   $id Result field ID.
	 * @param array $calculations All configured results.
	 * @param array $visiting Current recursion path.
	 * @param array $ordered Completed results.
	 *
	 * @return bool Whether the dependency is acyclic.
	 */
	private static function visit( int $id, array $calculations, array &$visiting, array &$ordered ): bool {
		if ( isset( $ordered[ $id ] ) ) {
			return true;
		}

		if ( isset( $visiting[ $id ] ) ) {
			return false;
		}

		$visiting[ $id ] = true;

		foreach ( $calculations[ $id ]['sources'] as $source ) {
			if ( isset( $calculations[ $source ] ) && ! self::visit( $source, $calculations, $visiting, $ordered ) ) {
				return false;
			}
		}

		unset( $visiting[ $id ] );
		$ordered[ $id ] = $calculations[ $id ];
		return true;
	}

	/**
	 * Validate whole-form references and public calculation scope before saving.
	 *
	 * @param array $definitions Canonical field configurations.
	 * @param array $fields Configured field objects.
	 * @param array $layout Saved layout.
	 *
	 * @return true|\WP_Error Validation outcome.
	 */
	public static function validate( array $definitions, array $fields, array $layout ) {
		$plan = self::plan( $definitions );

		if ( is_wp_error( $plan ) ) {
			return $plan;
		}

		if ( ! $plan ) {
			return true;
		}

		$pages      = Pages::derive( $fields, $layout );
		$positions  = array_flip( array_keys( $pages ) );
		$membership = Pages::membership( $fields, $layout );

		foreach ( $plan as $id => $calculation ) {
			if ( ! self::public_number( $id, $fields, $layout ) ) {
				return self::error( $id, __( 'A calculated Number must be visible and outside a Repeater.', 'logical-forms' ) );
			}

			foreach ( $calculation['sources'] as $source ) {
				if ( ! self::public_number( $source, $fields, $layout ) || $positions[ $membership[ $source ] ] > $positions[ $membership[ $id ] ] ) {
					return self::unavailable_source( $id, $source );
				}
			}
		}

		$groups = [];

		foreach ( $fields as $field ) {
			$groups[] = $field->get_conditional_logic();
		}

		foreach ( $pages as $page ) {
			$groups[] = $page['next_button_logic'];
		}

		foreach ( $groups as $group ) {
			foreach ( $group['enabled'] ? $group['rules'] : [] as $rule ) {
				if ( isset( $plan[ $rule['field'] ] ) ) {
					return self::error( $rule['field'], __( 'Remove this Number from field, page or Next button conditions before enabling calculation.', 'logical-forms' ) );
				}
			}
		}

		return true;
	}

	/**
	 * Check whether a Number can participate in a browser calculation.
	 *
	 * @param int   $id Field identity.
	 * @param array $fields Configured fields.
	 * @param array $layout Form layout.
	 *
	 * @return bool Whether the field is in scope.
	 */
	private static function public_number( int $id, array $fields, array $layout ): bool {
		$field  = $fields[ $id ] ?? null;
		$parent = Layout::parent( $layout, $id );

		return $field instanceof Number && 'number' === $field->get_type() && 'visible' === $field->get_visibility()
			&& ( null === $parent || 'repeater' !== $fields[ $parent ]->get_type() );
	}

	/**
	 * Identify which calculated values a partial entry patch affects.
	 *
	 * @param array $plan Ordered calculations.
	 * @param array $changes Explicitly patched values.
	 * @param array $existing Stored entry values.
	 *
	 * @return array Affected calculations in dependency order.
	 */
	public static function affected( array $plan, array $changes, array $existing ): array {
		$affected = [];

		foreach ( $plan as $id => $calculation ) {
			foreach ( $calculation['sources'] as $source ) {
				$changed = array_key_exists( $source, $changes ) && Decimal::normalize( $changes[ $source ] ) !== ( $existing[ $source ] ?? '' );

				if ( $changed || isset( $affected[ $source ] ) ) {
					$affected[ $id ] = $calculation;
					break;
				}
			}
		}

		return $affected;
	}

	/**
	 * Derive Number results from applicable, normalized values.
	 *
	 * @param array $plan Ordered calculations.
	 * @param array $resolved Existing visibility and normalized field values.
	 * @param array $fields Configured field objects.
	 * @param array $form Form context for Number validation.
	 *
	 * @return array Calculated values and field errors keyed by result ID.
	 */
	public static function evaluate( array $plan, array $resolved, array $fields, array $form ): array {
		$values  = $resolved['field_values'];
		$results = [];

		foreach ( $plan as $id => $calculation ) {
			$result = '';

			if ( $resolved['visibility'][ $id ] ?? false ) {
				foreach ( $calculation['sources'] as $source ) {
					$value = $values[ $source ] ?? '';

					if ( is_string( $value ) && '' !== $value && is_wp_error( $fields[ $source ]->validate( $value, $form ) ) ) {
						unset( $values[ $source ] );
					}
				}

				$result = Formula::evaluate( $calculation['program'], $values, $calculation['places'] );
			}

			$values[ $id ]  = $result;
			$results[ $id ] = $result;
		}

		return $results;
	}

	/**
	 * Explain why a direct operand cannot be used by this result.
	 *
	 * @param int $id Result field ID.
	 * @param int $source Referenced field ID.
	 *
	 * @return \WP_Error Keyed formula error.
	 */
	private static function unavailable_source( int $id, int $source ): \WP_Error {
		/* translators: %d: Source field ID. */
		return self::error( $id, sprintf( __( 'Field #%d is unavailable. Choose a visible Number outside a Repeater on this page or an earlier page.', 'logical-forms' ), $source ) );
	}

	/**
	 * Attach a form-level validation failure to its formula control.
	 *
	 * @param int    $id Result field identity.
	 * @param string $message Safe diagnostic.
	 *
	 * @return \WP_Error Existing builder error contract.
	 */
	private static function error( int $id, string $message ): \WP_Error {
		return new \WP_Error(
			'logical_forms_fields_invalid',
			__( 'Check the highlighted field options.', 'logical-forms' ),
			[
				'status' => 400,
				'fields' => [
					$id => [
						'message'  => $message,
						'settings' => [ 'formula' => $message ],
					],
				],
			]
		);
	}
}
