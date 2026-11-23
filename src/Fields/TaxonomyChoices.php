<?php
/**
 * Resolve and present WordPress terms as ordinary field choices.
 *
 * @package LogicalForms\Fields
 */

namespace LogicalForms\Fields;

use LogicalForms\Admin\SettingControls;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Keep the taxonomy reference in the form and resolve its current choices on use.
 */
final class TaxonomyChoices {

	/**
	 * Identify field types that support a taxonomy source.
	 *
	 * @param string $type Field type.
	 *
	 * @return bool Whether the source applies.
	 */
	public static function supports( string $type ): bool {
		$types = [ 'select', 'radio', 'checkboxes', 'multiselect' ];

		return in_array( $type, $types, true );
	}

	/**
	 * Read an active taxonomy source from a configured field.
	 *
	 * @param string $type Field type.
	 * @param array  $settings Configured field settings.
	 *
	 * @return string Taxonomy name or an empty string.
	 */
	public static function source( string $type, array $settings ): string {
		return self::supports( $type ) && 'taxonomy' === ( $settings['choice_source'] ?? '' ) ? ( $settings['choice_taxonomy'] ?? '' ) : '';
	}

	/**
	 * Resolve a taxonomy exposed by its provider for use in a WordPress editor.
	 *
	 * @param string $name Taxonomy name.
	 *
	 * @return \WP_Taxonomy|null Available taxonomy.
	 */
	public static function taxonomy( string $name ): ?\WP_Taxonomy {
		$taxonomy = get_taxonomy( $name );

		return $taxonomy && $taxonomy->show_ui ? $taxonomy : null;
	}

	/**
	 * Read all existing terms, including those without posts.
	 *
	 * @param string $name Taxonomy name.
	 *
	 * @return array Stable value and display label pairs.
	 */
	public static function choices( string $name ): array {
		if ( ! self::taxonomy( $name ) ) {
			return [];
		}

		$terms   = get_terms(
			[
				'taxonomy'   => $name,
				'hide_empty' => false,
			]
		);
		$choices = [];

		if ( is_wp_error( $terms ) ) {
			return $choices;
		}

		foreach ( $terms as $term ) {
			$choices[] = [
				'value' => (string) $term->term_id,
				'label' => $term->name,
			];
		}

		return $choices;
	}

	/**
	 * Supply the builder's choice editor, preview and rule picker from one catalogue.
	 *
	 * @return array Taxonomy-keyed available choices.
	 */
	public static function catalog(): array {
		$catalog = [];

		foreach ( get_taxonomies( [ 'show_ui' => true ], 'names' ) as $name ) {
			$catalog[ $name ] = self::choices( $name );
		}

		return $catalog;
	}

	/**
	 * Register the taxonomy-specific builder controls.
	 *
	 * @return void
	 */
	public static function register_controls(): void {
		SettingControls::register( 'choice_taxonomy', [ self::class, 'render_taxonomy' ], [ self::class, 'submitted_taxonomy' ] );
		SettingControls::register( 'choice_term_exclusions', [ self::class, 'render_exclusions' ], [ self::class, 'submitted_exclusions' ] );
	}

	/**
	 * Render registered taxonomies and any saved reference whose provider is absent.
	 *
	 * @param array $args Labeled control arguments.
	 * @param array $option Setting declaration.
	 * @param array $context Shared controls.
	 *
	 * @return string Escaped select markup.
	 */
	public static function render_taxonomy( array $args, array $option, array $context ): string { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- Shared control signature.
		$args['options'] = [ '' => __( 'Choose a taxonomy', 'logical-forms' ) ];
		$taxonomies      = get_taxonomies( [ 'show_ui' => true ], 'objects' );
		$other           = __( 'Other taxonomies', 'logical-forms' );
		$ungrouped       = $taxonomies;

		foreach ( get_post_types( [], 'objects' ) as $type ) {
			$group = [];
			$label = $type->label;

			foreach ( array_intersect_key( $taxonomies, get_object_taxonomies( $type->name, 'objects' ) ) as $name => $taxonomy ) {
				$group[ $name ] = $taxonomy->labels->name;
				unset( $ungrouped[ $name ] );
			}

			if ( $group ) {
				if ( $other === $label || isset( $args['options'][ $label ] ) ) {
					$label .= ' (' . $type->name . ')';
				}

				$args['options'][ $label ] = $group;
			}
		}

		foreach ( $ungrouped as $name => $taxonomy ) {
			$args['options'][ $other ][ $name ] = $taxonomy->labels->name;
		}

		if ( '' !== $args['value'] && ! isset( $taxonomies[ $args['value'] ] ) ) {
			/* translators: %s: Saved WordPress taxonomy name. */
			$args['options'][ $args['value'] ] = sprintf( __( '%s (unavailable)', 'logical-forms' ), $args['value'] );
		}

		ob_start();
		$context['ui']->select( $args );
		return (string) ob_get_clean();
	}

	/**
	 * Preserve the native taxonomy value for field validation.
	 *
	 * @param mixed $value Submitted value.
	 *
	 * @return mixed Native candidate.
	 */
	public static function submitted_taxonomy( $value ) {
		return $value ?? '';
	}

	/**
	 * Render the exclusions list whose options follow the current builder draft.
	 *
	 * @param array $args Labeled control arguments.
	 * @param array $option Setting declaration.
	 * @param array $context Shared controls.
	 *
	 * @return string Escaped select markup.
	 */
	public static function render_exclusions( array $args, array $option, array $context ): string { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- Shared control signature.
		/* translators: %s: Term name. */
		$args['attributes']['data-setting-remove']     = __( 'Include %s in the choices', 'logical-forms' );
		$args['attributes']['data-setting-search']     = __( 'Search terms…', 'logical-forms' );
		$args['attributes']['data-setting-no-results'] = __( 'No matching terms.', 'logical-forms' );
		$args['attributes']['multiple']                = true;
		$args['options']                               = [];
		$args['name']                                 .= '[]';

		ob_start();
		$context['ui']->select( $args );
		return (string) ob_get_clean();
	}

	/**
	 * Preserve the native exclusion list for field validation.
	 *
	 * @param mixed $value Submitted values.
	 *
	 * @return mixed Native candidate.
	 */
	public static function submitted_exclusions( $value ) {
		return $value ?? [];
	}
}
