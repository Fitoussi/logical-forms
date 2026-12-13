<?php
/**
 * Shared form settings editor for form-owned actions.
 *
 * @package LogicalForms\Admin\Forms\Settings
 */

namespace LogicalForms\Admin\Forms\Settings;

use LogicalForms\API;
use LogicalForms\Actions\Action;
use LogicalForms\Actions\Events;
use LogicalForms\Admin\Dashboard\UI\Controls;
use LogicalForms\Admin\SettingControls;
use LogicalForms\Entries\Storage;
use LogicalForms\Loader;
use LogicalForms\Settings\Schema;
use Throwable;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Prepare and save form-owned action settings through the Actions API.
 */
final class ActionSettings {

	/**
	 * Shared controls for action editor commands.
	 *
	 * @var string[]
	 */
	private const COMMAND_KEYS = [
		'_wpnonce',
		'action_id',
		'version',
		'command',
		'name',
		'enabled',
		'settings',
		'complete',
		'conditional_logic',
	];

	/**
	 * Form ID for the shared editor's header Save button.
	 */
	public const FORM_ID = 'logical-forms-action-editor';

	/**
	 * Choices resolved during this request, including provider errors.
	 *
	 * @var array
	 */
	private array $choices = [];

	/**
	 * Build a list or editor URL.
	 *
	 * @param int        $form_id Owning form.
	 * @param string     $section Registered tab.
	 * @param int|string $selection Action ID, new, or zero for the list.
	 *
	 * @return string Admin URL.
	 */
	public static function url( int $form_id, string $section, $selection = 0 ): string {
		$url = FormSettings::url( $form_id, $section );
		return $selection ? add_query_arg( self::selection_key( $section ), $selection, $url ) : $url;
	}

	/**
	 * Identify the action selector used by the settings screen.
	 *
	 * @param string $section Selected settings screen.
	 *
	 * @return string Query parameter name.
	 */
	private static function selection_key( string $section ): string {
		if ( 'confirmations' === $section ) {
			return 'confirmation';
		}

		return 'notifications' === $section ? 'notification' : 'integration';
	}

	/**
	 * Load the action list or editor and handle authorized commands before output.
	 *
	 * @param array $data Authorized form and screen from FormSettings.
	 *
	 * @return array Prepared screen data.
	 */
	public function load( array $data ): array {
		$key        = self::selection_key( $data['section'] );
		$query_keys = [
			$key,
			'duplicate',
			$key . '_receipt',
		];
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Select an editor view. Commands verify a bound nonce.
		$query      = wp_unslash( array_intersect_key( $_GET, array_flip( $query_keys ) ) );
		$selection  = is_string( $query[ $key ] ?? null ) ? $query[ $key ] : '';
		$duplicate  = $query['duplicate'] ?? null;
		$data       = $this->prepare( $data, $selection, '1' === $duplicate );
		$form       = $data['form'];
		$settings   = $data['item']['settings'] ?? [];
		$built_in   = $data['default_id'] || 'notifications' === $data['area'];
		$notice_key = 'lforms_action_settings_' . hash( 'sha256', get_current_user_id() . ':' . $form['id'] . ':' . $data['section'] );

		if ( 'POST' === sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? '' ) ) && ! $data['error'] ) {
			$keys   = self::COMMAND_KEYS;
			$keys[] = 'event';

			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- process() verifies the form, tab and action nonce before any write.
			$unexpected_keys = ( $built_in || '' === $data['selection'] ) && array_diff( array_keys( $_POST ), $keys );
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- process() verifies the exact command proof and conditional event allowlist.
			$post   = wp_unslash( array_intersect_key( $_POST, array_flip( $keys ) ) );
			$result = $unexpected_keys
				? Storage::error( 'logical_forms_action_request', __( 'Invalid action request. Reload the page and try again.', 'logical-forms' ), 403 )
				: $this->process( $post, $data );

			if ( ! is_wp_error( $result ) ) {
				$url       = $data['list_url'];
				$operation = $post['command'];

				if ( 'save' === $operation ) {
					$operation = $data['item']['id'] ? 'update' : 'add';
					$url       = self::url( $form['id'], $data['section'], $result['action_id'] );
					$url       = self::receipt_url( $url, $result, $data, $operation );
				} elseif ( $built_in ) {
					$url = self::receipt_url( $url, $result, $data, $operation );
				} else {
					set_transient( $notice_key, $result['notice'], MINUTE_IN_SECONDS );
				}

				wp_safe_redirect( $url, 303 );
				exit;
			}

			$data['error'] = $result;
		} elseif ( ! $data['error'] ) {
			$receipt_key     = $key . '_receipt';
			$data['receipt'] = self::receipt( $query[ $receipt_key ] ?? null, $data );

			if ( ! $built_in && '' === $selection ) {
				$notice = get_transient( $notice_key );

				if ( is_string( $notice ) ) {
					delete_transient( $notice_key );
					$data['notices']['success'][] = $notice;
				}
			}
		}

		foreach ( array_intersect_key( $data['tab']['selects'], $data['fields'] ) as $key => $select ) {
			$options = $this->choices( $key, $select, $form );
			$saved   = $settings[ $key ] ?? $data['fields'][ $key ]['default'];

			if ( is_wp_error( $options ) ) {
				$message = $options->get_error_message();

				if ( ! $data['error'] || $data['error']->get_error_message() !== $message ) {
					$data['notices']['warning'][] = $message;
				}

				$options = [];
			}

			if ( ( is_int( $saved ) || is_string( $saved ) ) && $saved !== $data['fields'][ $key ]['default'] && ! array_key_exists( $saved, $options ) ) {
				/* translators: %s: saved option identifier. */
				$options[ $saved ] = sprintf( __( 'Saved choice (%s) is unavailable', 'logical-forms' ), $saved );
			}

			$data['fields'][ $key ]['options'] = [ '' => $select['placeholder'] ] + $options;
		}

		return $data;
	}

	/**
	 * Prepare an action list or editor from an already loaded form.
	 *
	 * @param array  $data Authorized form and screen.
	 * @param string $selection Action ID, new, or empty for the list.
	 * @param bool   $duplicate Open a copy as a new draft.
	 *
	 * @return array Prepared screen data.
	 */
	public function prepare( array $data, string $selection, bool $duplicate = false ): array {
		$form     = $data['form'];
		$type     = $data['tab']['action_type'];
		$provider = Loader::action_types()->get( $type );
		$area     = $provider->definition()['area'];
		$actions  = $form['definition']['actions'];
		$data    += [
			'area'         => $area,
			'default_id'   => 'confirmations' === $area ? $actions['default_confirmation_id'] : 0,
			'list_url'     => self::url( $form['id'], $data['section'] ),
			'selection'    => $selection,
			'items'        => [],
			'item'         => null,
			'fields'       => [],
			'defaults'     => $provider->defaults(),
			'notices'      => [],
			'error'        => null,
			'held_version' => $form['version'],
			'receipt'      => [],
		];

		foreach ( $actions['order'][ $area ] as $id ) {
			$item = $actions['items'][ $id ];

			if ( $data['default_id'] || $type === $item['type'] ) {
				$data['items'][ $id ] = $item;
			}
		}

		if ( 'new' === $selection ) {
			$data['item'] = [
				'id'                => 0,
				'type'              => $type,
				'area'              => $area,
				'name'              => $provider->get_title(),
				'enabled'           => ! $data['default_id'],
				'event'             => Events::SUBMISSION,
				'settings'          => $data['defaults'],
				'conditional_logic' => Action::condition_defaults(),
			];
			$data['item'] = apply_filters( 'logical_forms_action_editor_draft', $data['item'], $form );
		} elseif ( '' !== $selection ) {
			$data['item'] = $data['items'][ $selection ] ?? null;

			if ( ! $data['item'] || $type !== $data['item']['type'] ) {
				$data['item']  = null;
				$data['error'] = Schema::error( __( 'Action not found for this form.', 'logical-forms' ) );
				return $data;
			}

			if ( $duplicate ) {
				$data['item']['id']      = 0;
				$data['item']['enabled'] = false;
				$data['item']['name']   .= ' ' . __( '(copy)', 'logical-forms' );
				$data['selection']       = 'new';
			}
		}

		if ( $data['item'] ) {
			$fields = $this->editor_fields( $provider, $form, $data['tab']['selects'] );

			if ( is_wp_error( $fields ) ) {
				$data['error'] = $fields;
				$data['item']  = null;
				return $data;
			}

			$data['fields'] = $fields;
		}

		return $data;
	}

	/**
	 * Prepare controls independently of the action's stored values and runtime schema.
	 *
	 * @param Action $provider Registered provider.
	 * @param array  $form Owning form.
	 * @param array  $selects Admin-only choice declarations.
	 *
	 * @return array|WP_Error Settings controls or declaration error.
	 */
	private function editor_fields( Action $provider, array $form, array $selects ) {
		try {
			$fields = $provider->get_settings_fields( $form );
		} catch ( Throwable $error ) {
			return Schema::error( __( 'The provider could not prepare its controls. Its configuration was retained.', 'logical-forms' ) );
		}

		if ( is_wp_error( $fields ) ) {
			return $fields;
		}

		foreach ( $fields as $key => &$field ) {
			if ( isset( $selects[ $key ] ) ) {
				if ( ! ( ( 'string' === $field['value_type'] && '' === ( $field['default'] ?? null ) ) || ( 'integer' === $field['value_type'] && 0 === ( $field['default'] ?? null ) ) ) ) {
					return Schema::error( __( 'A dynamic action select needs an empty string or zero default.', 'logical-forms' ) );
				}

				$field['type'] = 'select';

				if ( isset( $selects[ $key ]['searchable'] ) ) {
					$field['searchable'] = $selects[ $key ]['searchable'];
				}
			}

			if ( ! SettingControls::supports( $field['type'] ) ) {
				return Schema::error( __( 'An action settings control is unavailable.', 'logical-forms' ) );
			}
		}

		return $fields;
	}

	/**
	 * Resolve a choice list once for validation and rendering in this request.
	 *
	 * @param string $key Action setting key.
	 * @param array  $select Select declaration.
	 * @param array  $form Owning form.
	 *
	 * @return array|WP_Error Choices or provider error.
	 */
	private function choices( string $key, array $select, array $form ) {
		if ( isset( $this->choices[ $key ] ) ) {
			return $this->choices[ $key ];
		}

		try {
			$options = call_user_func( $select['choices'], $form, $key );
		} catch ( Throwable $error ) {
			$options = null;
		}

		if ( ! is_wp_error( $options ) && ( ! is_array( $options ) || array_filter( $options, 'is_string' ) !== $options ) ) {
			$options = Schema::error( __( 'The choices for this setting could not be loaded.', 'logical-forms' ) );
		}

		$this->choices[ $key ] = $options;
		return $options;
	}

	/**
	 * Authorize the command against the loaded route and form version.
	 *
	 * @param array $post Unslashed request data.
	 * @param array $data Screen data updated with validated draft values on save.
	 *
	 * @return array|WP_Error Mutation receipt or rejection.
	 */
	public function process( array $post, array &$data ) {
		$built_in     = $data['default_id'] || 'notifications' === $data['area'];
		$list         = '' === $data['selection'];
		$form         = $data['form'];
		$id           = filter_var( $post['action_id'] ?? null, FILTER_VALIDATE_INT, [ 'options' => [ 'min_range' => 0 ] ] );
		$version      = filter_var( $post['version'] ?? null, FILTER_VALIDATE_INT, [ 'options' => [ 'min_range' => 1 ] ] );
		$command      = $post['command'] ?? '';
		$nonce        = $post['_wpnonce'] ?? '';
		$allowed_keys = self::COMMAND_KEYS;

		if ( 'notifications' === $data['area'] && 'save' === $command ) {
			$allowed_keys[] = 'event';
		}

		if (
			! current_user_can( $data['tab']['capability'] )
			|| false === $id
			|| false === $version
			|| ! is_string( $command )
			|| '1' !== ( $post['complete'] ?? null )
			|| ! is_string( $nonce )
			|| ! wp_verify_nonce( sanitize_text_field( $nonce ), self::nonce_action( $data, $id, $command ) )
			|| ( ( $built_in || $list ) && array_diff( array_keys( $post ), $allowed_keys ) )
		) {
			return Storage::error( 'logical_forms_action_request', __( 'Invalid action request. Reload the page and try again.', 'logical-forms' ), 403 );
		}

		if ( 'save' === $command && $data['item'] && $id === $data['item']['id'] ) {
			$data['held_version'] = $version;
			$result               = $this->save( $post, $data, $version );
			return is_wp_error( $result ) ? $result : $result + [ 'notice' => __( 'Action saved.', 'logical-forms' ) ];
		}

		if ( $form['version'] !== $version ) {
			return self::stale();
		}

		$list_item   = $list ? ( $data['items'][ $id ] ?? null ) : null;
		$delete_item = $list || $built_in ? $list_item : $data['item'];

		if ( $list_item && $data['default_id'] && ( 'up' === $command || 'down' === $command ) ) {
			return $this->move_confirmation( $data, $id, 'up' === $command ? -1 : 1, $version );
		}

		if ( $list_item && $id === $data['default_id'] ) {
			return Schema::error( __( 'The default confirmation is always enabled and cannot be deleted.', 'logical-forms' ) );
		}

		if ( 'toggle' === $command && $list_item ) {
			$enabled = ! $list_item['enabled'];
			$result  = API::update_form_action( $form['id'], $id, [ 'enabled' => $enabled ], $version );
			$notice  = $enabled ? __( 'Action enabled.', 'logical-forms' ) : __( 'Action disabled.', 'logical-forms' );
			return is_wp_error( $result ) ? $result : $result + [ 'notice' => $notice ];
		}

		if ( 'delete' === $command && $delete_item && $id && $id === $delete_item['id'] ) {
			$result = API::delete_form_action( $form['id'], $id, $version );
			return is_wp_error( $result ) ? $result : $result + [ 'notice' => __( 'Action deleted.', 'logical-forms' ) ];
		}

		return Schema::error( __( 'Invalid action command for this screen.', 'logical-forms' ) );
	}

	/**
	 * Move an alternative by one position within the saved confirmation order.
	 *
	 * @param array $data Prepared confirmation list.
	 * @param int   $id Alternative to move.
	 * @param int   $step Direction, -1 or 1.
	 * @param int   $version Held form version.
	 *
	 * @return array|WP_Error Mutation receipt or rejection.
	 */
	private function move_confirmation( array $data, int $id, int $step, int $version ) {
		$order       = array_keys( $data['items'] );
		$position    = array_search( $id, $order, true );
		$destination = $position + $step;

		if ( $id === $data['default_id'] || $destination < 0 || $destination >= count( $order ) - 1 ) {
			return Schema::error( __( 'Keep the default confirmation last.', 'logical-forms' ) );
		}

		$order[ $position ]    = $order[ $destination ];
		$order[ $destination ] = $id;
		$result                = API::reorder_form_actions( $data['form']['id'], 'confirmations', $order, $version );
		return is_wp_error( $result ) ? $result : [
			'form'      => $result,
			'action_id' => $id,
		];
	}

	/**
	 * Convert editor input and pass the patch to the provider's normal save path.
	 *
	 * @param array $post Unslashed request data.
	 * @param array $data Authorized action editor and draft.
	 * @param int   $version Held form version.
	 *
	 * @return array|WP_Error Saved action or validation failure.
	 */
	private function save( array $post, array &$data, int $version ) {
		$form       = $data['form'];
		$item       = $data['item'];
		$input      = $post['settings'] ?? [];
		$conditions = is_string( $post['conditional_logic'] ?? null ) ? json_decode( $post['conditional_logic'], true ) : null;
		$name       = is_string( $post['name'] ?? null ) ? sanitize_text_field( $post['name'] ) : '';
		$enabled    = $post['enabled'] ?? '0';
		$allowed    = [
			'0',
			'1',
		];

		if ( $item['id'] === $data['default_id'] && $data['default_id'] && ! array_key_exists( 'conditional_logic', $post ) ) {
			$conditions = Action::condition_defaults();
		}

		if ( ! is_array( $input ) || ! is_array( $conditions ) || ! in_array( $enabled, $allowed, true ) ) {
			return Schema::error( __( 'Invalid action settings or conditional rules.', 'logical-forms' ) );
		}

		if ( 'notifications' === $data['area'] && array_diff_key( $data['defaults'], $input ) ) {
			return Schema::error( __( 'Complete the notification settings before saving.', 'logical-forms' ) );
		}

		if ( $data['default_id'] ) {
			$input = Confirmations::submitted_settings( $input );

			if ( is_wp_error( $input ) ) {
				return $input;
			}
		}

		$conditions = Action::prepare_conditions( $conditions );

		if ( is_wp_error( $conditions ) ) {
			return $conditions;
		}

		$selects = array_intersect_key( $data['tab']['selects'], $data['fields'] );

		foreach ( array_keys( $selects ) as $key ) {
			if ( '' === ( $input[ $key ] ?? null ) ) {
				$input[ $key ] = (string) $data['fields'][ $key ]['default'];
			}
		}

		$settings = SettingControls::submitted( $input, $data['fields'] );

		if ( is_wp_error( $settings ) ) {
			return $settings;
		}

		$patch = [
			'name'              => $name,
			'enabled'           => '1' === $enabled,
			'conditional_logic' => $conditions,
			'settings'          => $settings,
		];

		if ( 'notifications' === $data['area'] ) {
			$patch['event'] = $post['event'] ?? $item['event'];

			if ( ! Events::valid_key( $patch['event'] ) ) {
				return Schema::error( __( 'Choose an available notification event.', 'logical-forms' ) );
			}
		}

		$data['item']             = array_replace( $item, $patch );
		$data['item']['settings'] = $item['settings'];

		foreach ( $settings as $key => $value ) {
			if ( ! is_wp_error( Schema::value( $value, $data['fields'][ $key ] ) ) ) {
				$data['item']['settings'][ $key ] = $value;
			}
		}

		if ( $form['version'] !== $version ) {
			return self::stale();
		}

		if ( '' === $name ) {
			return Schema::error( $data['tab']['name_error'] ?? __( 'Enter a name for this action.', 'logical-forms' ) );
		}

		foreach ( $selects as $key => $select ) {
			$field = $data['fields'][ $key ];
			$value = array_key_exists( $key, $settings ) ? $settings[ $key ] : ( $item['settings'][ $key ] ?? $field['default'] );
			$error = $this->validate_choice( $key, $value, $field, $select, $item, $form );

			if ( is_wp_error( $error ) ) {
				return $error;
			}
		}

		if ( $item['id'] ) {
			return API::update_form_action( $form['id'], $item['id'], $patch, $version );
		}

		return API::add_form_action( $form['id'], $patch + [ 'type' => $data['tab']['action_type'] ], $version );
	}

	/**
	 * Report a held version that is older than the current form.
	 *
	 * @return WP_Error Version conflict.
	 */
	private static function stale(): WP_Error {
		return Storage::error( 'logical_forms_conflict', __( 'This form changed since you opened it. Reload the saved settings before saving.', 'logical-forms' ), 409 );
	}

	/**
	 * Verify a new selection against the current choices, retaining a saved one.
	 *
	 * @param string $key Setting key.
	 * @param mixed  $value Proposed native value.
	 * @param array  $field Control declaration.
	 * @param array  $select Dynamic choice declaration.
	 * @param array  $item Saved action or new defaults.
	 * @param array  $form Owning form.
	 *
	 * @return true|WP_Error Choice validation.
	 */
	private function validate_choice( string $key, $value, array $field, array $select, array $item, array $form ) {
		if ( $value === $field['default'] && empty( $select['required'] ) ) {
			return true;
		}

		if ( $item['id'] && $value !== $field['default'] && ( $item['settings'][ $key ] ?? null ) === $value ) {
			return true;
		}

		if ( $value !== $field['default'] && ! is_wp_error( Schema::value( $value, $field ) ) ) {
			$options = $this->choices( $key, $select, $form );

			if ( is_wp_error( $options ) || array_key_exists( $value, $options ) ) {
				return is_wp_error( $options ) ? $options : true;
			}
		}

		/* translators: %s: setting label. */
		return Schema::error( sprintf( __( 'Choose an available option for %s.', 'logical-forms' ), $field['label'] ) );
	}

	/**
	 * Attach proof of a successful write to the native redirect.
	 *
	 * @param string $url Destination after the write.
	 * @param array  $result Action API mutation receipt.
	 * @param array  $data Prepared action settings screen.
	 * @param string $operation Action lifecycle operation.
	 *
	 * @return string Redirect destination.
	 */
	private static function receipt_url( string $url, array $result, array $data, string $operation ): string {
		$token = bin2hex( random_bytes( 16 ) );
		set_transient(
			'lforms_action_receipt_' . hash( 'sha256', $token ),
			[
				'user'      => get_current_user_id(),
				'operation' => $operation,
				'actionId'  => $result['action_id'],
				'formId'    => $result['form']['id'],
				'version'   => $result['form']['version'],
				'area'      => $data['area'],
				'section'   => $data['section'],
			],
			MINUTE_IN_SECONDS
		);

		return add_query_arg( self::selection_key( $data['section'] ) . '_receipt', $token, $url );
	}

	/**
	 * Verify a lifecycle receipt for the current admin, form version and screen.
	 *
	 * @param mixed $token Request token.
	 * @param array $data Prepared action settings screen.
	 *
	 * @return array Public event metadata.
	 */
	private static function receipt( $token, array $data ): array {
		if ( ! is_string( $token ) || ! preg_match( '/^[a-f0-9]{32}$/D', $token ) ) {
			return [];
		}

		$receipt = get_transient( 'lforms_action_receipt_' . hash( 'sha256', $token ) );
		$form    = $data['form'];

		if (
			! $receipt
			|| get_current_user_id() !== $receipt['user']
			|| $form['id'] !== $receipt['formId']
			|| $form['version'] !== $receipt['version']
			|| ( $receipt['section'] ?? '' ) !== $data['section']
		) {
			return [];
		}

		$saved_action = 'add' === $receipt['operation'] || 'update' === $receipt['operation'];
		$editor_id    = $data['item']['id'] ?? 0;

		if ( ( $saved_action ? $receipt['actionId'] : 0 ) !== $editor_id ) {
			return [];
		}

		unset( $receipt['user'], $receipt['section'] );
		return $receipt;
	}

	/**
	 * Bind an editor nonce to a form, screen, and action.
	 *
	 * @param array  $data Prepared screen data.
	 * @param int    $id Action identity, or zero for Add new.
	 * @param string $command Editor command.
	 *
	 * @return string Nonce action.
	 */
	private static function nonce_action( array $data, int $id, string $command ): string {
		$action = 'lforms_action_settings:' . $data['form']['id'] . ':' . $data['section'] . ':' . $id;
		return '' === $data['selection'] || $data['default_id'] || 'notifications' === $data['area'] ? $action . ':' . $command : $action;
	}

	/**
	 * Print the shared POST fields in a default or custom template.
	 *
	 * @param array  $data Prepared screen data.
	 * @param int    $id Action identity, or zero for Add new.
	 * @param string $command Editor command.
	 *
	 * @return void
	 */
	public static function command_fields( array $data, int $id, string $command = 'save' ): void {
		wp_nonce_field( self::nonce_action( $data, $id, $command ), '_wpnonce', false );
		?>
		<input type="hidden" name="action_id" value="<?php echo esc_attr( $id ); ?>">
		<input type="hidden" name="version" value="<?php echo esc_attr( $data['held_version'] ); ?>">
		<?php
	}

	/**
	 * Render the default action list or editor inside the Form Settings shell.
	 *
	 * @param array    $data Prepared screen data.
	 * @param Controls $ui Settings UI controls.
	 *
	 * @return void
	 */
	public static function render( array $data, Controls $ui ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- Used by the included template.
		require LFORMS_PATH . 'templates/admin/action-settings.php';
	}
}
