<?php
/**
 * Render declared native controls for a single nested setting.
 *
 * @package LogicalForms\Admin
 */

namespace LogicalForms\Admin;

use LogicalForms\Admin\Dashboard\UI\Controls;
use LogicalForms\Settings\Schema;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Keep nested field identities, output, and escaping in Core.
 */
final class SettingsGroup {

	/**
	 * Resolve and validate the whole group before printing any fields.
	 *
	 * @param Controls $ui Scoped settings renderer.
	 * @param array    $args Parent control identity and current value.
	 * @param callable $describe Provider's group description.
	 * @param array    $context Surface and provider context.
	 *
	 * @return true|\WP_Error Render result.
	 */
	public static function render( Controls $ui, array $args, callable $describe, array $context ) {
		try {
			$items = $describe( $args['value'], $context );
			$items = is_wp_error( $items ) ? $items : self::prepare( $items, $args );
		} catch ( \Throwable $failure ) {
			$items = self::error();
		}

		if ( is_wp_error( $items ) ) {
			return $items;
		}

		foreach ( $items as $item ) {
			$type = $item['type'];

			if ( 'field' === $type ) {
				SettingControls::render( $ui, $item['args'], $item['setting'], $context );
			} elseif ( 'hidden' === $type ) {
				echo '<input type="hidden" name="' . esc_attr( $item['name'] ) . '" value="' . esc_attr( $item['value'] ) . '">';
			} elseif ( 'submit' === $type ) {
				$url = add_query_arg( 'action', $item['action'], admin_url( 'admin-post.php' ) );
				echo '<p><button type="submit" class="button logical-forms-button" formmethod="post" formnovalidate formaction="' . esc_url( $url ) . '">' . esc_html( $item['label'] ) . '</button></p>';
			} elseif ( 'disclosure' === $type ) {
				echo '<details><summary>' . esc_html( $item['label'] ) . '</summary><p>' . esc_html( $item['text'] ) . '</p></details>';
			} else {
				echo '<p class="logical-forms-action-help"' . ( 'notice' === $type ? ' role="status"' : '' ) . '>' . esc_html( $item['text'] );

				if ( isset( $item['link'] ) ) {
					echo ' <a href="' . esc_url( $item['link']['url'] ) . '">' . esc_html( $item['link']['label'] ) . '</a>';
				}

				echo '</p>';
			}
		}

		return true;
	}

	/**
	 * Prepare safe ordered items with non-conflicting PHP input paths.
	 *
	 * @param mixed $items Group items from the provider.
	 * @param array $identity Parent name and ID owned by the settings surface.
	 *
	 * @return array|\WP_Error Prepared items.
	 */
	private static function prepare( $items, array $identity ) {
		$names = [];

		if ( ! is_array( $items ) || ! array_is_list( $items ) || ! Schema::json_value( $items ) ) {
			return self::error();
		}

		foreach ( $items as &$item ) {
			$type = is_array( $item ) ? ( $item['type'] ?? '' ) : '';

			if ( 'submit' === $type ) {
				if ( ! Schema::valid_key( $item['action'] ?? null ) || ! is_string( $item['label'] ?? null ) || '' === trim( $item['label'] ) ) {
					return self::error();
				}
			} elseif ( 'notice' === $type || 'help' === $type || 'disclosure' === $type ) {
				$link = $item['link'] ?? null;

				if (
					! is_string( $item['text'] ?? null )
					|| ( 'disclosure' === $type && ! is_string( $item['label'] ?? null ) )
					|| ( null !== $link && ( ! is_array( $link ) || ! is_string( $link['url'] ?? null ) || ! is_string( $link['label'] ?? null ) ) )
				) {
					return self::error();
				}
			} elseif ( 'field' === $type || 'hidden' === $type ) {
				$path = $item['path'] ?? [];

				if ( ! is_array( $path ) || ! array_is_list( $path ) || ! $path || array_filter( $path, [ Schema::class, 'valid_key' ] ) !== $path ) {
					return self::error();
				}

				$name = $identity['name'] . '[' . implode( '][', $path ) . ']';

				foreach ( $names as $used ) {
					if ( $used === $name || 0 === strpos( $used, $name . '[' ) || 0 === strpos( $name, $used . '[' ) ) {
						return self::error();
					}
				}

				$names[] = $name;

				if ( 'hidden' === $type ) {
					if ( ! is_string( $item['value'] ?? null ) ) {
						return self::error();
					}

					$item['name'] = $name;
				} else {
					$setting = self::field( $item, $name, $identity['id'] . '-' . implode( '-', $path ) );

					if ( is_wp_error( $setting ) ) {
						return $setting;
					}

					$item = $setting;
				}
			} else {
				return self::error();
			}
		}

		return $items;
	}

	/**
	 * Adapt a native field declaration to the standard control renderer.
	 *
	 * @param array  $item Provider field item.
	 * @param string $name Core-owned nested input name.
	 * @param string $id Core-owned field ID.
	 *
	 * @return array|\WP_Error Prepared field.
	 */
	private static function field( array $item, string $name, string $id ) {
		$setting  = $item['setting'] ?? null;
		$required = $item['required'] ?? false;
		$type     = is_array( $setting ) ? ( $setting['type'] ?? '' ) : '';

		if ( ! is_string( $type ) || ! SettingControls::native( $type ) || ! SettingControls::reusable( $type ) || ! is_bool( $required ) ) {
			return self::error();
		}

		$schema = Schema::declarations( [ 'field' => $setting ] );

		if ( is_wp_error( $schema ) ) {
			return self::error();
		}

		$setting = $schema['field'];

		return [
			'type'    => 'field',
			'setting' => $setting,
			'args'    => [
				'id'          => $id,
				'name'        => $name,
				'attributes'  => $required ? [ 'aria-required' => 'true' ] : [],
				'label'       => $setting['label'],
				'description' => $setting['description'],
				'value'       => $item['value'] ?? $setting['default'] ?? '',
			],
		];
	}

	/**
	 * Report a malformed group without exposing provider internals.
	 *
	 * @return \WP_Error Editor error.
	 */
	private static function error(): \WP_Error {
		return Schema::error( __( 'This settings group could not render. Saved values are retained.', 'logical-forms' ) );
	}
}
