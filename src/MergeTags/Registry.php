<?php
/**
 * Register plain-value merge tags for the picker and resolver.
 *
 * @package LogicalForms\MergeTags
 */

namespace LogicalForms\MergeTags;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Request-local catalog shared by all supported template settings.
 */
final class Registry {

	/**
	 * Validated definitions keyed by tag name.
	 *
	 * @var array
	 */
	private array $definitions = [];

	/**
	 * Add a tag without replacing a core or extension definition.
	 *
	 * @param string $name Tag name without braces.
	 * @param array  $definition Label, group, resolver and optional availability.
	 * @return true|\WP_Error Registration outcome.
	 */
	public function register( string $name, array $definition ) {
		$label     = $definition['label'] ?? '';
		$group     = $definition['group'] ?? '';
		$resolve   = $definition['resolve'] ?? null;
		$available = $definition['available'] ?? null;
		$surfaces  = $definition['surfaces'] ?? [];

		if ( ! preg_match( '/^[a-z][a-z0-9_]{0,63}$/D', $name ) || 'all_fields' === $name || isset( $this->definitions[ $name ] ) ) {
			return new \WP_Error( 'logical_forms_merge_tag_name', __( 'The merge tag name is invalid or already in use.', 'logical-forms' ) );
		}

		if (
			! is_string( $label )
			|| '' === trim( $label )
			|| ! is_string( $group )
			|| '' === trim( $group )
			|| ! is_callable( $resolve )
			|| ( null !== $available && ! is_callable( $available ) )
			|| ! is_array( $surfaces )
		) {
			return new \WP_Error( 'logical_forms_merge_tag_definition', __( 'The merge tag definition is invalid.', 'logical-forms' ) );
		}

		foreach ( $surfaces as $surface ) {
			if ( ! is_string( $surface ) || ! preg_match( '/^[a-z][a-z0-9_]{0,63}$/D', $surface ) ) {
				return new \WP_Error( 'logical_forms_merge_tag_definition', __( 'The merge tag definition is invalid.', 'logical-forms' ) );
			}
		}

		$this->definitions[ $name ] = [
			'label'     => $label,
			'group'     => $group,
			'resolve'   => $resolve,
			'available' => $available,
			'surfaces'  => $surfaces,
		];
		return true;
	}

	/**
	 * Return registered names and their presentation metadata.
	 *
	 * @param array $form Current form.
	 * @param array $context Template destination.
	 * @return array Picker groups.
	 */
	public function groups( array $form, array $context ): array {
		$groups = [];

		foreach ( $this->definitions as $name => $definition ) {
			if ( $this->supports( $definition, $form, $context ) ) {
				$groups[ $definition['group'] ][] = [
					'label' => $definition['label'],
					'value' => '{' . $name . '}',
				];
			}
		}

		return $groups;
	}

	/**
	 * Resolve a registered value only when it is supported at the destination.
	 *
	 * @param string $name Tag name.
	 * @param array  $form Current form.
	 * @param array  $entry Saved entry.
	 * @param array  $context Template destination.
	 * @return string|null Resolved text, or null to retain the literal token.
	 */
	public function value( string $name, array $form, array $entry, array $context ): ?string {
		$definition = $this->definitions[ $name ] ?? null;

		if ( ! $definition || ! $this->supports( $definition, $form, $context ) ) {
			return null;
		}

		$value = $definition['resolve']( $form, $entry, $context, $name );
		return is_string( $value ) ? $value : null;
	}

	/**
	 * Apply the same optional restrictions for insertion and replacement.
	 *
	 * @param array $definition Validated tag definition.
	 * @param array $form Current form.
	 * @param array $context Template destination.
	 * @return bool Whether the tag applies.
	 */
	private function supports( array $definition, array $form, array $context ): bool {
		if ( $definition['surfaces'] && ! in_array( $context['surface'] ?? '', $definition['surfaces'], true ) ) {
			return false;
		}

		return null === $definition['available'] || true === $definition['available']( $form, $context );
	}
}
