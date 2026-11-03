<?php
/**
 * Derived page ranges and form-owned pagination settings.
 *
 * @package LogicalForms\Forms
 */

namespace LogicalForms\Forms;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Keep page boundaries independent of field ownership, values and persistence.
 */
final class Pages {

	/**
	 * Declare shared controls for the builder and form settings page.
	 *
	 * @return array Control declarations keyed by pagination setting.
	 */
	public static function controls(): array {
		return [
			'first_page_title' => [
				'label'   => __( 'First page title', 'logical-forms' ),
				'default' => __( 'Page 1', 'logical-forms' ),
			],
			'progress'         => [
				'label'   => __( 'Progress indicator', 'logical-forms' ),
				'default' => 'steps',
				'options' => [
					'none'  => __( 'None', 'logical-forms' ),
					'bar'   => __( 'Bar', 'logical-forms' ),
					'steps' => __( 'Steps', 'logical-forms' ),
				],
			],
			'show_page_titles' => [
				'label'   => __( 'Show page titles', 'logical-forms' ),
				'default' => true,
			],
			'next_label'       => [
				'label'   => __( 'Default Next text', 'logical-forms' ),
				'default' => __( 'Next', 'logical-forms' ),
			],
			'previous_label'   => [
				'label'   => __( 'Default Previous text', 'logical-forms' ),
				'default' => __( 'Previous', 'logical-forms' ),
			],
			'button_alignment' => [
				'label'   => __( 'Navigation alignment', 'logical-forms' ),
				'default' => 'split',
				'options' => [
					'left'   => __( 'Left', 'logical-forms' ),
					'center' => __( 'Center', 'logical-forms' ),
					'right'  => __( 'Right', 'logical-forms' ),
					'split'  => __( 'Split', 'logical-forms' ),
				],
			],
		];
	}

	/**
	 * Prepare the optional pagination block without rewriting single-page forms.
	 *
	 * @param array $input Candidate settings.
	 *
	 * @return array|\WP_Error Prepared settings or keyed errors.
	 */
	public static function settings( array $input = [] ) {
		$controls = self::controls();
		$values   = [];
		$errors   = [];

		if ( array_diff_key( $input, $controls ) ) {
			return self::error( __( 'Unknown pagination settings.', 'logical-forms' ) );
		}

		foreach ( $controls as $key => $control ) {
			$value = array_key_exists( $key, $input ) ? $input[ $key ] : $control['default'];

			if ( is_bool( $control['default'] ) ) {
				$valid = is_bool( $value );
			} else {
				$valid = is_string( $value ) && 1 === preg_match( '//u', $value ) && strlen( $value ) <= 1024;

				if ( $valid && isset( $control['options'] ) ) {
					$valid = isset( $control['options'][ $value ] );
				}

				if ( $valid && ( 'next_label' === $key || 'previous_label' === $key ) ) {
					$valid = '' !== trim( sanitize_text_field( $value ) );
				}
			}

			if ( ! $valid ) {
				$errors[ 'pagination.' . $key ] = __( 'Enter a supported pagination setting.', 'logical-forms' );
			} else {
				$values[ $key ] = is_string( $value ) ? sanitize_text_field( $value ) : $value;
			}
		}

		return $errors ? new \WP_Error(
			'logical_forms_settings_invalid',
			__( 'Check pagination settings.', 'logical-forms' ),
			[
				'status'   => 400,
				'settings' => $errors,
			]
		) : $values;
	}

	/**
	 * Derive pages from main rows, retaining Section descendants and stable IDs.
	 *
	 * @param array $fields Configured field objects keyed by ID.
	 * @param array $layout Form layout.
	 * @param array $settings Prepared pagination settings.
	 *
	 * @return array Page records keyed by first-page zero or boundary field ID.
	 */
	public static function derive( array $fields, array $layout, array $settings = [] ): array {
		$settings = $settings ? $settings : self::settings();
		$pages    = [];
		$current  = 0;
		$pages[0] = [
			'id'                => 0,
			'number'            => 1,
			'title'             => $settings['first_page_title'],
			'rows'              => [],
			'field_ids'         => [],
			'next_label'        => $settings['next_label'],
			'previous_label'    => $settings['previous_label'],
			'css_class'         => '',
			'next_button_logic' => \LogicalForms\Conditions::defaults(),
		];

		foreach ( $layout['rows'] ?? [] as $row ) {
			foreach ( $row['fields'] as $id ) {
				$field = $fields[ $id ] ?? null;

				if ( $field && 'page_break' === $field->get_type() ) {
					// The boundary's Next button ends the preceding page.
					$pages[ $current ]['next_label']        = '' !== $field->get_setting( 'next_label' ) ? $field->get_setting( 'next_label' ) : $settings['next_label'];
					$pages[ $current ]['next_button_logic'] = $field->get_setting( 'next_button_logic', \LogicalForms\Conditions::defaults() );
					$current                                = $id;
					$pages[ $id ]                           = [
						'id'                => $id,
						'number'            => count( $pages ) + 1,
						'title'             => $field->get_setting( 'label' ),
						'rows'              => [],
						'field_ids'         => [],
						'next_label'        => $settings['next_label'],
						'previous_label'    => '' !== $field->get_setting( 'previous_label' ) ? $field->get_setting( 'previous_label' ) : $settings['previous_label'],
						'css_class'         => $field->get_setting( 'css_class', '' ),
						'next_button_logic' => \LogicalForms\Conditions::defaults(),
					];
				}

				$pages[ $current ]['field_ids'][] = $id;

				if ( isset( $layout['groups'][ $id ] ) ) {
					$pages[ $current ]['field_ids'] = array_merge( $pages[ $current ]['field_ids'], Layout::ids( $layout, $id ) );
				}
			}

			$pages[ $current ]['rows'][] = $row;
		}

		return $pages;
	}

	/**
	 * Map each field, including Section children, to its page boundary.
	 *
	 * @param array $fields Configured field objects.
	 * @param array $layout Saved or candidate layout.
	 *
	 * @return array Field-ID to page-ID map.
	 */
	public static function membership( array $fields, array $layout ): array {
		$result = [];

		foreach ( self::derive( $fields, $layout ) as $page ) {
			foreach ( $page['field_ids'] as $id ) {
				$result[ $id ] = $page['id'];
			}
		}

		return $result;
	}

	/**
	 * Check placement and earlier-page sources before saving a definition.
	 *
	 * @param array $fields Configured field objects.
	 * @param array $layout Form layout.
	 * @param array $settings Prepared pagination settings.
	 *
	 * @return true|\WP_Error Valid boundaries or actionable error.
	 */
	public static function validate( array $fields, array $layout, array $settings = [] ) {
		$pages      = self::derive( $fields, $layout, $settings );
		$membership = self::membership( $fields, $layout );
		$positions  = array_flip( array_keys( $pages ) );

		foreach ( $pages as $page ) {
			$group = $page['next_button_logic'];
			$valid = \LogicalForms\Conditions::validate_rules( $group, $fields );

			if ( is_wp_error( $valid ) ) {
				return $valid;
			}

			foreach ( $group['enabled'] ? $group['rules'] : [] as $rule ) {
				if ( isset( $membership[ $rule['field'] ] ) && $positions[ $membership[ $rule['field'] ] ] > $positions[ $page['id'] ] ) {
					return self::error( __( 'Next button conditions must use fields before this Page Break.', 'logical-forms' ) );
				}
			}
		}

		foreach ( $fields as $id => $field ) {
			if ( 'page_break' !== $field->get_type() ) {
				continue;
			}

			if ( null !== Layout::parent( $layout, $id ) ) {
				return self::error( __( 'Place Page Breaks between main rows, outside Sections.', 'logical-forms' ) );
			}

			$logic = $field->get_conditional_logic();

			foreach ( $logic['enabled'] ? $logic['rules'] : [] as $rule ) {
				if ( isset( $membership[ $rule['field'] ] ) && $positions[ $membership[ $rule['field'] ] ] >= $positions[ $id ] ) {
					return self::error( __( 'Page conditions must use fields on an earlier page.', 'logical-forms' ) );
				}
			}
		}

		if ( count( $pages ) > 1 ) {
			foreach ( $pages as $page ) {
				$content = array_filter(
					$page['field_ids'],
					static function ( $id ) use ( $fields ): bool {
						return 'page_break' !== $fields[ $id ]->get_type();
					}
				);

				if ( ! $content ) {
					return self::error( __( 'Keep content between Page Breaks; remove leading, trailing or adjacent breaks.', 'logical-forms' ) );
				}
			}
		}

		return true;
	}

	/**
	 * Return an ordinary configuration failure without entry side effects.
	 *
	 * @param string $message Safe user-facing message.
	 *
	 * @return \WP_Error Configuration error.
	 */
	private static function error( string $message ): \WP_Error {
		return new \WP_Error( 'logical_forms_pages_invalid', $message, [ 'status' => 400 ] );
	}
}
