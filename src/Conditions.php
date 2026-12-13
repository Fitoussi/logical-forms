<?php
/**
 * Shared conditional groups and field dependency evaluation.
 *
 * @package LogicalForms
 */

namespace LogicalForms;

use LogicalForms\Fields\Decimal;
use LogicalForms\Forms\FieldIds;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Evaluate applicability without owning persistence, rendering or Actions.
 */
final class Conditions {

	/**
	 * Return a disabled group for a new configured field.
	 *
	 * @return array Native conditional configuration.
	 */
	public static function defaults(): array {
		return [
			'enabled'  => false,
			'action'   => 'show',
			'relation' => 'all',
			'rules'    => [],
		];
	}

	/**
	 * Declare typed operators once for PHP validation and browser export.
	 *
	 * @return array Operators keyed by stable name.
	 */
	public static function operators(): array {
		$all     = [ 'text', 'choice', 'multiple', 'number', 'compound', 'date', 'time' ];
		$scalar  = [ 'text', 'choice', 'multiple', 'number', 'date', 'time' ];
		$text    = [ 'text' ];
		$number  = [ 'number', 'date', 'time' ];
		$entries = [
			'is'               => [ __( 'is', 'logical-forms' ), $scalar ],
			'is_not'           => [ __( 'is not', 'logical-forms' ), $scalar ],
			'contains'         => [ __( 'contains', 'logical-forms' ), $text ],
			'not_contains'     => [ __( 'does not contain', 'logical-forms' ), $text ],
			'starts_with'      => [ __( 'starts with', 'logical-forms' ), $text ],
			'ends_with'        => [ __( 'ends with', 'logical-forms' ), $text ],
			'greater'          => [ __( 'greater than', 'logical-forms' ), $number ],
			'greater_or_equal' => [ __( 'greater or equal', 'logical-forms' ), $number ],
			'less'             => [ __( 'less than', 'logical-forms' ), $number ],
			'less_or_equal'    => [ __( 'less or equal', 'logical-forms' ), $number ],
			'is_empty'         => [ __( 'is empty', 'logical-forms' ), $all ],
			'is_not_empty'     => [ __( 'is not empty', 'logical-forms' ), $all ],
		];
		$result  = [];

		foreach ( $entries as $key => $entry ) {
			$result[ $key ] = [
				'label' => $entry[0],
				'types' => $entry[1],
				'value' => 'is_empty' !== $key && 'is_not_empty' !== $key,
			];
		}

		$result['greater']['date_label']          = __( 'after', 'logical-forms' );
		$result['greater']['time_label']          = __( 'after', 'logical-forms' );
		$result['less']['date_label']             = __( 'before', 'logical-forms' );
		$result['less']['time_label']             = __( 'before', 'logical-forms' );
		$result['greater_or_equal']['date_label'] = __( 'on or after', 'logical-forms' );
		$result['greater_or_equal']['time_label'] = __( 'at or after', 'logical-forms' );
		$result['less_or_equal']['date_label']    = __( 'on or before', 'logical-forms' );
		$result['less_or_equal']['time_label']    = __( 'at or before', 'logical-forms' );

		return apply_filters( 'logical_forms_condition_operators', $result );
	}

	/**
	 * Validate a native group independently of references in a complete form.
	 *
	 * @param mixed $group Candidate group.
	 *
	 * @return array|\WP_Error Canonical group or configuration error.
	 */
	public static function prepare( $group ) {
		$keys      = [ 'enabled', 'action', 'relation', 'rules' ];
		$actions   = [ 'show', 'hide' ];
		$relations = [ 'all', 'any' ];
		$rule_keys = [ 'field', 'input', 'operator', 'value' ];
		$operators = self::operators();

		if (
			! is_array( $group )
			|| array_diff( array_keys( $group ), $keys )
			|| count( $group ) !== 4
			|| ! is_bool( $group['enabled'] ?? null )
			|| ! in_array( $group['action'] ?? null, $actions, true )
			|| ! in_array( $group['relation'] ?? null, $relations, true )
			|| ! is_array( $group['rules'] ?? null )
			|| ! array_is_list( $group['rules'] )
			|| ( $group['enabled'] && ! $group['rules'] )
		) {
			return self::error( __( 'Complete the conditional logic settings.', 'logical-forms' ) );
		}

		foreach ( $group['rules'] as $rule ) {
			if (
				! is_array( $rule )
				|| count( $rule ) !== 4
				|| array_diff( array_keys( $rule ), $rule_keys )
				|| ! FieldIds::valid( $rule['field'] ?? null )
				|| ! is_string( $rule['input'] ?? null )
				|| ( '' !== $rule['input'] && ! Settings\Schema::valid_key( $rule['input'] ) )
				|| ! is_string( $rule['operator'] ?? null )
				|| ! isset( $operators[ $rule['operator'] ] )
				|| ! is_string( $rule['value'] ?? null )
				|| 1 !== preg_match( '//u', $rule['value'] )
			) {
				return self::error( __( 'Choose a field, comparison and value for each condition.', 'logical-forms' ) );
			}
		}

		return $group;
	}

	/**
	 * Validate typed operands and order active dependencies before their targets.
	 *
	 * Missing references are retained as nonmatching rules, not deletion blockers.
	 *
	 * @param array $fields Configured fields keyed by ID.
	 * @param array $layout Form-owned container membership.
	 *
	 * @return array|\WP_Error Dependency order or invalid configuration.
	 */
	public static function order( array $fields, array $layout = [] ) {
		$states    = [];
		$order     = [];
		$operators = self::operators();
		$page_ids  = Forms\Pages::membership( $fields, $layout );

		foreach ( $fields as $id => $field ) {
			$group = 'internal' === $field->get_visibility() ? self::defaults() : $field->get_conditional_logic();
			$valid = self::validate_rules( $group, $fields, $operators );

			if ( is_wp_error( $valid ) ) {
				return $valid;
			}

			$result = self::visit( $id, $fields, $states, $order, $layout, $page_ids );

			if ( is_wp_error( $result ) ) {
				return $result;
			}
		}

		return $order;
	}

	/**
	 * Validate typed operands without adding field applicability edges.
	 *
	 * @param array      $group Prepared conditional group.
	 * @param array      $fields Configured source fields.
	 * @param array|null $operators Existing operator catalogue, when already resolved.
	 *
	 * @return true|\WP_Error Whether known operands use a supported comparison.
	 */
	public static function validate_rules( array $group, array $fields, ?array $operators = null ) {
		$operators = $operators ?? self::operators();

		foreach ( $group['rules'] as $rule ) {
			$source = $fields[ $rule['field'] ] ?? null;
			$input  = $source && 'internal' !== $source->get_visibility() ? ( $source->get_condition_inputs()[ $rule['input'] ] ?? null ) : null;

			if ( ! $input ) {
				continue;
			}

			$operator = $operators[ $rule['operator'] ] ?? null;

			if ( ! $operator || ! in_array( $input['type'], $operator['types'], true ) ) {
				/* translators: %d: Source field ID. */
				return self::error( sprintf( __( 'Choose a supported comparison for field #%d.', 'logical-forms' ), $rule['field'] ) );
			}

			if ( 'number' === $input['type'] && $operator['value'] && ( null === Decimal::normalize( $rule['value'] ) || '' === Decimal::normalize( $rule['value'] ) ) ) {
				return self::error( __( 'Enter a valid decimal value for the numeric condition.', 'logical-forms' ) );
			}

			if ( $operator['value'] && ( 'date' === $input['type'] || 'time' === $input['type'] ) ) {
				$value = 'date' === $input['type'] ? Fields\Temporal::date( $rule['value'] ) : Fields\Temporal::time( $rule['value'] );

				if ( '' === $rule['value'] || $value !== $rule['value'] ) {
					return self::error( __( 'Use YYYY-MM-DD for a date condition or HH:MM for a time condition.', 'logical-forms' ) );
				}
			}
		}

		return true;
	}

	/**
	 * Remove protected source operands from public navigation configuration.
	 *
	 * @param array $group Prepared navigation group.
	 * @param array $fields Configured source fields.
	 * @param bool  $visible_only Exclude hidden nonnumeric sources in owner editing.
	 *
	 * @return array Public group; unavailable sources remain nonmatching rules.
	 */
	public static function public_group( array $group, array $fields, bool $visible_only = false ): array {
		foreach ( $group['rules'] as $index => $rule ) {
			$visibility = isset( $fields[ $rule['field'] ] ) ? $fields[ $rule['field'] ]->get_visibility() : 'visible';
			$number     = isset( $fields[ $rule['field'] ] ) && 'number' === $fields[ $rule['field'] ]->get_type();

			if ( 'internal' === $visibility || ( $visible_only && 'visible' !== $visibility && ! $number ) ) {
				$group['rules'][ $index ] = [
					'field'    => $rule['field'],
					'input'    => '',
					'operator' => 'is',
					'value'    => '',
				];
			}
		}

		return $group;
	}

	/**
	 * Visit one dependency without relying on visual field order.
	 *
	 * @param int   $id Field identity.
	 * @param array $fields Configured fields.
	 * @param array $states Visiting/completed identities.
	 * @param array $order Completed dependency order.
	 * @param array $layout Form-owned container membership.
	 * @param array $page_ids Derived page membership.
	 *
	 * @return true|\WP_Error Whether the graph remains acyclic.
	 */
	private static function visit( int $id, array $fields, array &$states, array &$order, array $layout, array $page_ids ) {
		if ( 2 === ( $states[ $id ] ?? 0 ) ) {
			return true;
		}

		if ( 1 === ( $states[ $id ] ?? 0 ) ) {
			/* translators: %d: Field ID at a circular dependency. */
			return self::error( sprintf( __( 'Conditional logic contains a circular dependency at field #%d.', 'logical-forms' ), $id ) );
		}

		$states[ $id ] = 1;
		$parent        = Forms\Layout::parent( $layout, $id );

		if ( null !== $parent && 'internal' !== $fields[ $id ]->get_visibility() ) {
			$result = self::visit( $parent, $fields, $states, $order, $layout, $page_ids );

			if ( is_wp_error( $result ) ) {
				return $result;
			}
		}

		$group = $fields[ $id ]->get_conditional_logic();
		$page  = $page_ids[ $id ] ?? 0;

		if ( $page && $page !== $id && 'internal' !== $fields[ $id ]->get_visibility() ) {
			$result = self::visit( $page, $fields, $states, $order, $layout, $page_ids );

			if ( is_wp_error( $result ) ) {
				return $result;
			}
		}

		if ( 'internal' !== $fields[ $id ]->get_visibility() && $group['enabled'] ) {
			foreach ( $group['rules'] as $rule ) {
				if ( ! isset( $fields[ $rule['field'] ] ) || 'internal' === $fields[ $rule['field'] ]->get_visibility() ) {
					continue;
				}

				$result = self::visit( $rule['field'], $fields, $states, $order, $layout, $page_ids );

				if ( is_wp_error( $result ) ) {
					return $result;
				}
			}
		}

		$states[ $id ] = 2;
		$order[]       = $id;
		return true;
	}

	/**
	 * Normalize visible candidates once, retaining errors for active validation.
	 *
	 * @param array $fields Configured fields.
	 * @param array $values Candidate values keyed by ID.
	 * @param array $form Public form context.
	 * @param bool  $normalize Normalize submitted candidates; false reuses accepted values only.
	 *
	 * @return array|\WP_Error Visibility and normalized active candidates.
	 */
	public static function resolve( array $fields, array $values, array $form = [], bool $normalize = true ) {
		$layout = $form['definition']['layout'] ?? [];
		$order  = self::order( $fields, $layout );

		if ( is_wp_error( $order ) ) {
			return $order;
		}

		$visibility = [];
		$normalized = [];
		$sources    = [];
		$page_ids   = Forms\Pages::membership( $fields, $layout );
		$pages      = Forms\Pages::derive( $fields, $layout );

		foreach ( $order as $id ) {
			$field  = $fields[ $id ];
			$parent = Forms\Layout::parent( $layout, $id );

			if ( null !== $parent && $fields[ $parent ] instanceof Fields\RepeaterField ) {
				continue;
			}

			$internal = 'internal' === $field->get_visibility();
			$group    = $field->get_conditional_logic();
			$matches  = ! $internal && $group['enabled'] ? self::matches( $group, $sources, $fields, $form ) : true;
			$visible  = $internal || ! $group['enabled'] || ( 'show' === $group['action'] ? $matches : ! $matches );
			$parent   = Forms\Layout::parent( $layout, $id );
			$page     = $page_ids[ $id ] ?? 0;
			$context  = [
				'field_id' => $id,
				'group_id' => $parent,
				'page_id'  => $page,
			];
			$visible  = $internal ? true : (bool) apply_filters( 'logical_forms_field_visibility', $visible, $field, $form, $context );
			$visible  = $visible && ( $internal || null === $parent || ( $visibility[ $parent ] ?? false ) );
			$visible  = $visible && ( $internal || ! $page || $page === $id || ( $visibility[ $page ] ?? false ) );

			if ( 'page_break' === $field->get_type() ) {
				$visible = (bool) apply_filters( 'logical_forms_page_visibility', $visible, $pages[ $id ], $form, $context );
			}

			$visibility[ $id ] = $visible;

			if ( ! $visible || $field->is_display_only() || $field->is_sensitive() || ( ! $normalize && ! array_key_exists( $id, $values ) ) ) {
				continue;
			}

			try {
				$value = $normalize ? $field->normalize_value( array_key_exists( $id, $values ) ? $values[ $id ] : $field->empty_value() ) : $values[ $id ];
			} catch ( \Throwable $failure ) {
				$value = new \WP_Error( 'logical_forms_field_interrupted', __( 'The field could not process this value.', 'logical-forms' ) );
			}

			$normalized[ $id ] = $value;

			if ( ! $internal && ! is_wp_error( $value ) && $field->accepts_value( $value ) ) {
				$sources[ $id ] = $value;
			}
		}

		$rows = [];

		foreach ( $fields as $parent => $field ) {
			if ( ! $field instanceof Fields\RepeaterField || ! is_array( $normalized[ $parent ] ?? null ) ) {
				continue;
			}

			$children  = array_intersect_key( $fields, array_flip( Forms\Layout::ids( $layout, $parent, false ) ) );
			$row_order = array_values( array_intersect( $order, array_keys( $children ) ) );

			foreach ( $normalized[ $parent ]['rows'] as $row ) {
				$rows[ $parent ][ $row['id'] ] = self::resolve_row( $children, $row_order, $row['fields'], $sources, $fields, $form, $parent, $row['id'], ! empty( $visibility[ $parent ] ) );
			}
		}

		return [
			'visibility'   => $visibility,
			'field_values' => $normalized,
			'rows'         => $rows,
		];
	}

	/**
	 * Evaluate one row using its siblings and applicable ordinary form sources.
	 *
	 * @param array  $children Configured providers belonging to this Repeater.
	 * @param array  $order Validated child dependency order, reused across rows.
	 * @param array  $values This row's candidates.
	 * @param array  $ordinary Applicable ordinary form sources.
	 * @param array  $fields All configured providers for typed comparisons.
	 * @param array  $form Form snapshot.
	 * @param int    $repeater_id Repeater identity.
	 * @param string $row_id Stable row identity.
	 * @param bool   $active Whether the parent is applicable.
	 *
	 * @return array Independent row visibility and normalized active candidates.
	 */
	private static function resolve_row( array $children, array $order, array $values, array $ordinary, array $fields, array $form, int $repeater_id, string $row_id, bool $active ): array {
		$sources    = $ordinary;
		$visibility = [];
		$normalized = [];

		foreach ( $order as $id ) {
			$field             = $children[ $id ];
			$group             = $field->get_conditional_logic();
			$context           = [
				'field_id'    => $id,
				'group_id'    => $repeater_id,
				'repeater_id' => $repeater_id,
				'row_id'      => $row_id,
				'row_path'    => $repeater_id . '/' . $row_id,
			];
			$matches           = self::matches( $group, $sources, $fields, $form, $context );
			$visible           = $active && ( ! $group['enabled'] || ( 'show' === $group['action'] ? $matches : ! $matches ) );
			$visible           = $active && (bool) apply_filters( 'logical_forms_field_visibility', $visible, $field, $form, $context );
			$visibility[ $id ] = $visible;

			if ( ! $visible || $field->is_display_only() || $field->is_sensitive() ) {
				continue;
			}

			try {
				$raw   = $values[ $id ] ?? $field->empty_value();
				$value = $field->normalize_value( $raw );
			} catch ( \Throwable $failure ) {
				$value = new \WP_Error( 'logical_forms_field_interrupted', __( 'The field could not process this value.', 'logical-forms' ) );
			}

			$normalized[ $id ] = $value;

			if ( ! is_wp_error( $value ) && $field->accepts_value( $value ) ) {
				$sources[ $id ] = $value;
			}
		}

		return [
			'visibility'   => $visibility,
			'field_values' => $normalized,
		];
	}

	/**
	 * Find conditional collections affected by a partial ordinary-field update.
	 *
	 * @param array $fields Configured providers.
	 * @param array $layout Saved layout.
	 * @param array $changes Explicitly patched root values.
	 *
	 * @return array Repeater identities whose row conditions need validation.
	 */
	public static function affected_repeaters( array $fields, array $layout, array $changes ): array {
		$affected = [];
		$pages    = Forms\Pages::membership( $fields, $layout );

		foreach ( $layout['groups'] ?? [] as $parent => $group ) {
			if ( ! $fields[ $parent ] instanceof Fields\RepeaterField ) {
				continue;
			}

			$pending = [];

			foreach ( Forms\Layout::ids( $layout, $parent, false ) as $id ) {
				if ( $fields[ $id ]->get_conditional_logic()['enabled'] ) {
					$pending[] = $id;
				}
			}

			$seen = [];

			while ( $pending ) {
				$id = array_pop( $pending );

				if ( isset( $seen[ $id ] ) || ! isset( $fields[ $id ] ) ) {
					continue;
				}

				$seen[ $id ] = true;

				if ( array_key_exists( $id, $changes ) ) {
					$affected[ $parent ] = true;
					break;
				}

				$container = Forms\Layout::parent( $layout, $id );

				if ( null !== $container ) {
					$pending[] = $container;
				}

				if ( ! empty( $pages[ $id ] ) && $pages[ $id ] !== $id ) {
					$pending[] = $pages[ $id ];
				}

				$logic = $fields[ $id ]->get_conditional_logic();

				foreach ( $logic['enabled'] ? $logic['rules'] : [] as $rule ) {
					$pending[] = $rule['field'];
				}
			}
		}

		return $affected;
	}

	/**
	 * Match an All/Any group; its caller owns the resulting effect.
	 *
	 * @param array $group Prepared conditional group.
	 * @param array $values Available source values only.
	 * @param array $fields Configured source fields.
	 * @param array $form Form context.
	 * @param array $context Optional row identity for source and match hooks.
	 *
	 * @return bool Whether the group matches.
	 */
	public static function matches( array $group, array $values, array $fields, array $form = [], array $context = [] ): bool {
		if ( ! $group['enabled'] ) {
			return true;
		}

		foreach ( $group['rules'] as $rule ) {
			$result = false;
			$source = $fields[ $rule['field'] ] ?? null;
			$input  = $source && 'internal' !== $source->get_visibility() ? ( $source->get_condition_inputs()[ $rule['input'] ] ?? null ) : null;

			if ( $input && array_key_exists( $rule['field'], $values ) ) {
				$value        = $source->get_condition_value( $values[ $rule['field'] ], $rule['input'] );
				$rule_context = array_replace( $context, [ 'input' => $input ] );
				$value        = apply_filters( 'logical_forms_condition_source_value', $value, $rule, $source, $form, $rule_context );
				$result       = self::compare( $value, $rule, $input );
				$result       = (bool) apply_filters( 'logical_forms_condition_match', $result, $rule, $value, $source, $form, $rule_context );
			}

			if ( 'any' === $group['relation'] && $result ) {
				return true;
			}

			if ( 'all' === $group['relation'] && ! $result ) {
				return false;
			}
		}

		return 'all' === $group['relation'] && [] !== $group['rules'];
	}

	/**
	 * Compare native values without HTML formatting, floats or SQL.
	 *
	 * @param mixed $value Available source value.
	 * @param array $rule Prepared rule.
	 * @param array $input Source metadata.
	 *
	 * @return bool Core match result, before extension filters.
	 */
	public static function compare( $value, array $rule, array $input ): bool {
		$operator = $rule['operator'];
		$target   = $rule['value'];
		$type     = $input['type'];
		$choices  = $input['choices'] ?? [];
		$values   = is_array( $value ) ? $value : [ $value ];
		$empty    = true;

		foreach ( $values as $part ) {
			if ( is_string( $part ) && '' !== trim( $part ) ) {
				$empty = false;
			}
		}

		if ( 'is_empty' === $operator || 'is_not_empty' === $operator ) {
			return 'is_empty' === $operator ? $empty : ! $empty;
		}

		if ( 'choice' === $type || 'multiple' === $type ) {
			if ( ! in_array( $target, array_column( $choices, 'value' ), true ) ) {
				return false;
			}

			$matches = in_array( $target, $values, true );
			return 'is' === $operator ? $matches : ( 'is_not' === $operator && ! $matches );
		}

		if ( 'number' === $type || 'date' === $type || 'time' === $type ) {
			if ( 'date' === $type ) {
				$left  = Fields\Temporal::date( $value );
				$right = Fields\Temporal::date( $target );
			} elseif ( 'time' === $type ) {
				$left  = Fields\Temporal::time( $value );
				$right = Fields\Temporal::time( $target );
			} else {
				$left  = Decimal::normalize( $value );
				$right = Decimal::normalize( $target );
			}

			if ( null === $left || '' === $left || null === $right || '' === $right ) {
				return false;
			}

			$comparison = 'number' === $type ? Decimal::compare( $left, $right ) : strcmp( $left, $right );

			if ( 'is' === $operator ) {
				return 0 === $comparison;
			} elseif ( 'is_not' === $operator ) {
				return 0 !== $comparison;
			} elseif ( 'greater' === $operator ) {
				return $comparison > 0;
			} elseif ( 'greater_or_equal' === $operator ) {
				return $comparison >= 0;
			} elseif ( 'less' === $operator ) {
				return $comparison < 0;
			} elseif ( 'less_or_equal' === $operator ) {
				return $comparison <= 0;
			}

			return false;
		}

		if ( 'text' !== $type || ! is_string( $value ) ) {
			return false;
		}

		$map   = self::case_fold_map();
		$left  = strtr( trim( $value ), $map );
		$right = strtr( trim( $target ), $map );

		if ( 'is' === $operator ) {
			return $left === $right;
		} elseif ( 'is_not' === $operator ) {
			return $left !== $right;
		} elseif ( 'contains' === $operator ) {
			return str_contains( $left, $right );
		} elseif ( 'not_contains' === $operator ) {
			return ! str_contains( $left, $right );
		} elseif ( 'starts_with' === $operator ) {
			return str_starts_with( $left, $right );
		} elseif ( 'ends_with' === $operator ) {
			return str_ends_with( $left, $right );
		}

		return false;
	}

	/**
	 * Use the same fixed Unicode case-fold map as the browser, without mbstring.
	 *
	 * @internal Shared by conditional logic and SQLite entry comparisons.
	 *
	 * @return string[] Case-fold replacements, without accent removal.
	 */
	public static function case_fold_map(): array {
		static $map = null;

		if ( null === $map ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Bundled local Unicode data, never a URL.
			$map = json_decode( file_get_contents( LFORMS_PATH . 'assets/data/condition-case-fold.json' ), true );
		}

		return $map;
	}

	/**
	 * Export compact runtime metadata without presentation choices or disabled rules.
	 *
	 * @param array $fields Configured fields.
	 * @param array $layout Form-owned container membership.
	 * @param bool  $visible_only Exclude hidden nonnumeric fields and operands in owner editing.
	 *
	 * @return array Public frontend metadata; omitted properties use runtime defaults.
	 */
	public static function manifest( array $fields, array $layout = [], bool $visible_only = false ): array {
		$result   = [];
		$page_ids = Forms\Pages::membership( $fields, $layout );

		foreach ( $fields as $id => $field ) {
			$visibility = $field->get_visibility();

			if ( 'internal' === $visibility || ( $visible_only && 'visible' !== $visibility && 'number' !== $field->get_type() ) ) {
				continue;
			}

			$parent   = Forms\Layout::parent( $layout, $id );
			$logic    = self::public_group( $field->get_conditional_logic(), $fields, $visible_only );
			$metadata = [ 'label' => $field->get_setting( 'label' ) ];

			if ( null !== $parent && $fields[ $parent ] instanceof Fields\RepeaterField ) {
				$metadata['repeater_id'] = $parent;
			}

			if ( $field instanceof Fields\RepeaterField ) {
				$metadata['repeater'] = true;
			}

			$page_id = ( $page_ids[ $id ] ?? 0 ) === $id ? 0 : ( $page_ids[ $id ] ?? 0 );
			$parent  = Forms\Layout::parent( $layout, $id );

			if ( $page_id ) {
				$metadata['page_id'] = $page_id;
			}

			if ( null !== $parent ) {
				$metadata['group_id'] = $parent;
			}

			if ( 'visible' !== $field->get_visibility() ) {
				$metadata['visibility'] = $field->get_visibility();
			}

			if ( $field->is_display_only() ) {
				$metadata['display_only'] = true;
			}

			if ( $logic['enabled'] ) {
				$metadata['logic'] = $logic;
			}

			$inputs = $field->get_condition_inputs();

			foreach ( $inputs as &$input ) {
				// Builder labels and choice artwork are not comparison data.
				unset( $input['label'] );

				if ( isset( $input['choices'] ) ) {
					$choices = [];

					foreach ( $input['choices'] as $choice ) {
						$choices[] = [ 'value' => $choice['value'] ];
					}

					unset( $input['choices'] );

					if ( $choices ) {
						$input['choices'] = $choices;
					}
				}
			}

			unset( $input );

			if ( $inputs ) {
				$metadata['inputs'] = (object) $inputs;
			}

			$result[ $id ] = $metadata;
		}

		return $result;
	}

	/**
	 * Return a configuration failure using existing transport conventions.
	 *
	 * @param string $message Safe diagnostic.
	 *
	 * @return \WP_Error Error with HTTP status.
	 */
	private static function error( string $message ): \WP_Error {
		return new \WP_Error( 'logical_forms_conditions_invalid', $message, [ 'status' => 400 ] );
	}
}
