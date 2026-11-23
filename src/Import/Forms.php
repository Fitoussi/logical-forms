<?php
/**
 * Inspect portable form definitions and create independent saved copies.
 *
 * @package LogicalForms\Import
 */

namespace LogicalForms\Import;

use LogicalForms\Export;
use LogicalForms\Forms as FormService;
use LogicalForms\Forms\Definition;
use LogicalForms\Actions\Responses;
use LogicalForms\Actions\Registry as ActionRegistry;
use LogicalForms\Captcha\Settings as CaptchaSettings;
use LogicalForms\Fields\Registry as FieldRegistry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reuse registered providers and the normal writer without renumbering fields.
 */
final class Forms {

	/**
	 * Protected form service.
	 *
	 * @var FormService
	 */
	private FormService $forms;

	/**
	 * Current field providers.
	 *
	 * @var FieldRegistry
	 */
	private FieldRegistry $fields;

	/**
	 * Current action providers.
	 *
	 * @var ActionRegistry
	 */
	private ActionRegistry $actions;

	/**
	 * Receive the current form and provider services.
	 *
	 * @param FormService    $forms Protected form service.
	 * @param FieldRegistry  $fields Current field providers.
	 * @param ActionRegistry $actions Current action providers.
	 */
	public function __construct( FormService $forms, FieldRegistry $fields, ActionRegistry $actions ) {
		$this->forms   = $forms;
		$this->fields  = $fields;
		$this->actions = $actions;
	}

	/**
	 * Review every form without allocating IDs, downloading assets or saving data.
	 *
	 * @param array $bundle Decoded export envelope.
	 * @param array $mappings Explicit destination pages/images, keyed by bundle index.
	 *
	 * @return array|\WP_Error Per-form candidates, issues and unresolved pages.
	 */
	public function inspect( array $bundle, array $mappings = [] ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return new \WP_Error( 'logical_forms_forbidden', __( 'You cannot import forms.', 'logical-forms' ) );
		}

		if (
			'logical-forms' !== ( $bundle['format'] ?? null )
			|| Export::FORMAT_VERSION !== ( $bundle['format_version'] ?? null )
			|| 'forms' !== ( $bundle['kind'] ?? null )
			|| Definition::VERSION !== ( $bundle['schema_version'] ?? null )
			|| ! is_array( $bundle['forms'] ?? null )
			|| ! $bundle['forms']
			|| ! array_is_list( $bundle['forms'] )
		) {
			return new \WP_Error( 'logical_forms_import_format', __( 'Choose a supported Logical Forms form export file.', 'logical-forms' ) );
		}

		$review = [];

		foreach ( $bundle['forms'] as $index => $item ) {
			$errors    = [];
			$warnings  = [];
			$pages     = [];
			$candidate = null;
			$statuses  = [ 'active', 'inactive' ];

			if (
				! is_array( $item )
				|| ! is_string( $item['title'] ?? null )
				|| '' === trim( $item['title'] )
				|| preg_match_all( '/./us', $item['title'] ) > 255
				|| ! in_array( $item['status'] ?? null, $statuses, true )
				|| ! is_array( $item['resources'] ?? null )
				|| ! Definition::readable( $item['definition'] ?? null )
			) {
				$errors[] = __( 'This form has an invalid title, status or definition.', 'logical-forms' );
			} else {
				$definition = $item['definition'];

				foreach ( $definition['fields'] as $id => &$field ) {
					if ( ! $this->fields->get( $field['type'] ) ) {
						/* translators: 1: provider type, 2: field ID. */
						$errors[] = sprintf( __( 'Missing field provider %1$s for field #%2$d.', 'logical-forms' ), $field['type'], $id );
					}

					if ( 'image_choices' !== $field['type'] || ! is_array( $field['settings']['choices'] ?? null ) ) {
						continue;
					}

					foreach ( $field['settings']['choices'] as &$choice ) {
						if ( ! is_array( $choice ) || ! is_int( $choice['image_id'] ?? 0 ) || ( $choice['image_id'] ?? 0 ) < 0 ) {
							$errors[] = __( 'Invalid choice image reference.', 'logical-forms' );
							continue;
						}

						$image = $choice['image_id'] ?? 0;

						if ( ! $image ) {
							continue;
						}

						$mapped = $mappings[ $index ]['images'][ $image ] ?? null;
						$url    = $item['resources']['images'][ $image ]['url'] ?? '';
						$local  = is_string( $url ) && '' !== $url ? attachment_url_to_postid( $url ) : 0;
						$target = $mapped ?? $local;

						if ( is_int( $target ) && $target > 0 && wp_attachment_is_image( $target ) && ( null !== $mapped || wp_get_attachment_url( $target ) === $url ) ) {
							$choice['image_id'] = $target;
						} else {
							$choice['image_id'] = 0;
							/* translators: %d: field ID. */
							$warnings[] = sprintf( __( 'An image for field #%d is unavailable locally. Its label/value will import; choose a replacement image afterward.', 'logical-forms' ), $id );
						}
					}

					unset( $choice );
				}

				unset( $field );

				foreach ( $definition['actions']['items'] as $id => &$action ) {
					if ( 'integrations' === $action['area'] ) {
						$action['enabled'] = false;
					}

					if ( ! $this->actions->get( $action['type'] ) ) {
						/* translators: 1: provider type, 2: action ID. */
						$errors[] = sprintf( __( 'Missing action provider %1$s for action #%2$d.', 'logical-forms' ), $action['type'], $id );
					}

					if ( 'confirmation' !== $action['type'] || 'page' !== ( $action['settings']['mode'] ?? '' ) ) {
						continue;
					}

					$page = $action['settings']['page_id'] ?? 0;

					if ( ! is_int( $page ) || $page < 1 ) {
						$errors[] = __( 'Invalid confirmation Page reference.', 'logical-forms' );
						continue;
					}

					$mapped    = $mappings[ $index ]['pages'][ $page ] ?? null;
					$url       = $item['resources']['pages'][ $page ]['url'] ?? '';
					$target    = $mapped ?? ( is_string( $url ) && '' !== $url ? url_to_postid( $url ) : 0 );
					$permalink = Responses::page( $target );

					if ( $permalink && ( null !== $mapped || $permalink === $url ) ) {
						$action['settings']['page_id'] = $target;
					} else {
						$pages[ $page ] = is_string( $url ) ? $url : '';
						/* translators: %d: confirmation action ID. */
						$errors[] = sprintf( __( 'Choose a destination Page for confirmation #%d.', 'logical-forms' ), $id );
					}
				}

				unset( $action );

				if ( ! empty( $definition['actions']['order']['integrations'] ) ) {
					$warnings[] = __( 'Imported integration actions start disabled. Review and enable them before use.', 'logical-forms' );
				}

				try {
					$candidate = apply_filters(
						'logical_forms_form_import_prepare',
						[
							'title'      => $item['title'],
							'status'     => $item['status'],
							'definition' => $definition,
						],
						$item,
						$mappings[ $index ] ?? []
					);

					if (
						! is_array( $candidate )
						|| ! is_array( $candidate['definition'] ?? null )
						|| ! is_string( $candidate['title'] ?? null )
						|| '' === trim( $candidate['title'] )
						|| preg_match_all( '/./us', $candidate['title'] ) > 255
						|| ! in_array( $candidate['status'] ?? null, $statuses, true )
						|| count( $candidate ) !== 3
					) {
						$errors[] = __( 'An extension returned invalid import data.', 'logical-forms' );
					} elseif ( ! $errors ) {
						$validator = new Definition( $this->fields, $this->actions );
						$prepared  = $validator->prepare( $candidate['definition'], null, $candidate + [ 'id' => 0 ], true );

						if ( is_wp_error( $prepared ) ) {
							$errors[] = $prepared->get_error_message();
							$data     = $prepared->get_error_data();

							foreach ( is_array( $data ) && is_array( $data['fields'] ?? null ) ? $data['fields'] : [] as $key => $issue ) {
								if ( is_string( $issue ) ) {
									/* translators: 1: setting key, 2: validation issue. */
									$errors[] = sprintf( __( 'Setting %1$s: %2$s', 'logical-forms' ), $key, $issue );
								} elseif ( is_array( $issue ) && is_string( $issue['message'] ?? null ) ) {
									/* translators: 1: field ID, 2: validation issue. */
									$errors[] = sprintf( __( 'Field #%1$d: %2$s', 'logical-forms' ), $key, $issue['message'] );
								}
							}
						} else {
							$candidate['definition'] = $prepared;
						}
					}
				} catch ( \Throwable $error ) {
					$errors[] = __( 'An extension could not prepare this form. It was not imported.', 'logical-forms' );
				}

				if ( ! empty( $definition['actions']['order']['notifications'] ) || preg_match( '#https?://#i', wp_json_encode( $definition ) ) ) {
					$warnings[] = __( 'Explicit URLs are retained. Review links and notification recipients for the destination site.', 'logical-forms' );
				}

				foreach ( $definition['fields'] as $field ) {
					if ( 'captcha' === $field['type'] && is_wp_error( CaptchaSettings::provider() ) ) {
						$warnings[] = __( 'Configure CAPTCHA keys on the destination site before using this form.', 'logical-forms' );
					}
				}
			}

			$review[] = [
				'index'     => $index,
				'title'     => is_array( $item ) && is_string( $item['title'] ?? null ) ? $item['title'] : __( 'Invalid form', 'logical-forms' ),
				'count'     => is_array( $candidate['definition']['fields'] ?? null ) ? count( $candidate['definition']['fields'] ) : 0,
				'candidate' => $candidate,
				'errors'    => array_values( array_unique( $errors ) ),
				'warnings'  => array_values( array_unique( $warnings ) ),
				'pages'     => $pages,
			];
		}

		return [ 'forms' => $review ];
	}

	/**
	 * Create selected copies and report each actual outcome without retrying.
	 *
	 * @param array $bundle Original decoded envelope, revalidated on this request.
	 * @param array $options Optional selected bundle positions and resource mappings.
	 *
	 * @return array|\WP_Error Created forms and per-form failures, or envelope error.
	 */
	public function run( array $bundle, array $options = [] ) {
		$mappings = $options['mappings'] ?? [];

		if ( ! is_array( $mappings ) ) {
			return new \WP_Error( 'logical_forms_import_mapping', __( 'Invalid destination mappings.', 'logical-forms' ) );
		}

		$review = $this->inspect( $bundle, $mappings );

		if ( is_wp_error( $review ) ) {
			return $review;
		}

		$selected = $options['forms'] ?? array_keys( $review['forms'] );
		$created  = [];
		$failed   = [];

		if ( ! is_array( $selected ) || ! $selected || ! array_is_list( $selected ) ) {
			return new \WP_Error( 'logical_forms_import_selection', __( 'Select at least one form to import.', 'logical-forms' ) );
		}

		foreach ( $selected as $index ) {
			if ( ! is_int( $index ) || ! isset( $review['forms'][ $index ] ) ) {
				return new \WP_Error( 'logical_forms_import_selection', __( 'Invalid form selection.', 'logical-forms' ) );
			}
		}

		$stopped = false;

		foreach ( array_unique( $selected ) as $index ) {
			$item = $review['forms'][ $index ];

			if ( $stopped ) {
				$failed[ $index ] = [ __( 'Not attempted because an earlier form could not be saved.', 'logical-forms' ) ];
				continue;
			}

			if ( $item['errors'] ) {
				$failed[ $index ] = $item['errors'];
				continue;
			}

			$saved = $this->forms->create( $item['candidate'], true );

			if ( is_wp_error( $saved ) ) {
				$failed[ $index ] = [ $saved->get_error_message() ];
				$stopped          = true;
				continue;
			}

			$created[ $index ] = $saved;
			try {
				do_action( 'logical_forms_form_imported', $saved, $bundle['forms'][ $index ] );
			} catch ( \Throwable $error ) {
				// The copy is already saved. A notification hook must not turn success into a retry.
				// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Safe diagnostic without imported content.
				error_log( 'Logical Forms: an after-import callback failed; the form is already saved.' );
			}
		}

		return [
			'created' => $created,
			'failed'  => $failed,
		];
	}
}
