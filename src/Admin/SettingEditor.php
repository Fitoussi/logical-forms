<?php
/**
 * Native WordPress editor adapter for action-setting presentation metadata.
 *
 * @package LogicalForms\Admin
 */

namespace LogicalForms\Admin;

use LogicalForms\Settings\Schema;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Apply declared attributes to the Code textarea without changing editor identity.
 */
final class SettingEditor {

	/**
	 * Render the native Visual/Code editor with escaped textarea metadata.
	 *
	 * @param string $content Current message content.
	 * @param string $id Adapter-owned editor identity.
	 * @param array  $settings Native wp_editor settings.
	 * @param array  $field Action setting declaration.
	 *
	 * @return void
	 */
	public static function render( string $content, string $id, array $settings, array $field ): void {
		ob_start();

		try {
			wp_editor( $content, $id, $settings );
			$html = ob_get_contents();
		} finally {
			ob_end_clean();
		}

		$tags               = new \WP_HTML_Tag_Processor( $html );
		$attributes         = \LogicalForms\Admin\SettingControls::attributes( $field['attributes'] ?? [], $field['owned_attributes'] ?? [] );
		$description        = $field['description'] ?? '';
		$boolean_attributes = [
			'disabled',
			'readonly',
			'required',
			'multiple',
		];

		while ( $tags->next_tag( 'TEXTAREA' ) ) {
			if ( $id !== $tags->get_attribute( 'id' ) ) {
				continue;
			}

			foreach ( $attributes as $name => $value ) {
				if ( 'class' === $name ) {
					$value = trim( (string) $tags->get_attribute( 'class' ) . ' ' . (string) $value );
				} elseif ( in_array( $name, $boolean_attributes, true ) ) {
					$value = true === $value;
				} elseif ( is_bool( $value ) ) {
					$value = $value ? 'true' : 'false';
				}

				$tags->set_attribute( $name, $value );
			}

			if ( '' !== $description ) {
				$tags->set_attribute( 'aria-describedby', trim( (string) $tags->get_attribute( 'aria-describedby' ) . ' ' . $id . '-description' ) );
			}

			break;
		}

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Native editor output; Tag Processor escapes declared attribute values.
		echo $tags->get_updated_html();

		if ( '' !== $description ) {
			echo '<p class="description" id="' . esc_attr( $id . '-description' ) . '">' . esc_html( $description ) . '</p>';
		}
	}
}
