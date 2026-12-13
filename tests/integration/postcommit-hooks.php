<?php
/**
 * Verify explicit postcommit lifecycle methods against native WordPress hooks.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Actions\Configuration;
use LogicalForms\Actions\Hooks;
use LogicalForms\Actions\RunStorage;
use LogicalForms\Database\Installer;
use LogicalForms\Entries\Activity;
use LogicalForms\Entries\Storage;
use LogicalForms\Forms;
use LogicalForms\Uploads;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'lf_notify_clarity_20261201' !== DB_NAME || '127.0.0.1' !== wp_parse_url( home_url(), PHP_URL_HOST ) || ! current_user_can( 'manage_options' ) ) {
	exit( 'Owned disposable postcommit fixture only.' );
}

/**
 * Capture event contracts and failures without replacing WordPress functions.
 */
final class LogicalFormsPostcommitFixture {

	/**
	 * Successful assertions.
	 *
	 * @var array
	 */
	private static array $checks = [];

	/**
	 * Current native callback trace.
	 *
	 * @var array
	 */
	private static array $calls = [];

	/**
	 * Stable synthetic traces for comparison with the original implementation.
	 *
	 * @var array
	 */
	private static array $traces = [];

	/**
	 * Exact hooks whose observer should fail.
	 *
	 * @var array
	 */
	private static array $throw_hooks = [];

	/**
	 * Activity insertion fault switch.
	 *
	 * @var bool
	 */
	private static bool $fail_activity = false;

	/**
	 * Activity count captured before the finished observer runs.
	 *
	 * @var int|null
	 */
	private static ?int $activity_count = null;

	/**
	 * Capture a hook and optionally simulate a failing external observer.
	 *
	 * @param mixed ...$args Original positional event payload.
	 *
	 * @return void
	 */
	public static function observe( ...$args ): void {
		$hook = current_filter();
		self::$calls[] = [ $hook, $args ];

		if ( in_array( $hook, self::$throw_hooks, true ) ) {
			throw new RuntimeException( 'fixture-private-payload-must-not-be-logged' );
		}
	}

	/**
	 * Inject a failure into the owned activity insert only.
	 *
	 * @param string $query SQL about to execute.
	 *
	 * @return string Unchanged SQL when not faulting.
	 */
	public static function query( string $query ): string {
		if ( self::$fail_activity && false !== strpos( $query, 'INSERT INTO `' . Activity::table() . '`' ) ) {
			throw new RuntimeException( 'fixture-activity-insert-failure' );
		}

		return $query;
	}

	/**
	 * Capture durable activity before run-finished observers return.
	 *
	 * @param array $run Safe finished run.
	 *
	 * @return void
	 */
	public static function activity_before_hook( array $run ): void {
		global $wpdb;
		self::$activity_count = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE entry_id=%d AND event_key=%s', Activity::table(), $run['entry_id'], substr( hash( 'sha256', 'run:' . $run['id'] . ':' . $run['version'] ), 0, 30 ) ) );
	}

	/**
	 * Record an assertion without exposing fixture content on failure.
	 *
	 * @param bool   $passed Expected outcome.
	 * @param string $label Safe assertion label.
	 *
	 * @return void
	 */
	private static function check( bool $passed, string $label ): void {
		if ( ! $passed ) {
			throw new RuntimeException( $label );
		}

		self::$checks[] = $label;
	}

	/**
	 * Resolve a native result or stop this disposable fixture.
	 *
	 * @param mixed $result API result.
	 *
	 * @return mixed Successful result.
	 */
	private static function ok( $result ) {
		if ( is_wp_error( $result ) ) {
			throw new RuntimeException( $result->get_error_code() . ': ' . $result->get_error_message() );
		}

		return $result;
	}

	/**
	 * Determine whether this request is the immutable pre-change control.
	 *
	 * @return bool Whether the old source is active.
	 */
	private static function baseline(): bool {
		return defined( 'LFORMS_NOTIFY_BASELINE' ) && LFORMS_NOTIFY_BASELINE;
	}

	/**
	 * Invoke a run lifecycle in the current implementation or baseline control.
	 *
	 * @param string $event Known lifecycle event.
	 * @param array  $run Internal run.
	 * @param array  $context Safe context.
	 *
	 * @return void
	 */
	private static function run_event( string $event, array $run, array $context = [] ): void {
		if ( self::baseline() ) {
			Hooks::notify( $event, $run, $context );
		} else {
			call_user_func( [ Hooks::class, 'run_' . $event ], $run, $context );
		}
	}

	/**
	 * Invoke a private or public helper without constructing unrelated services.
	 *
	 * @param string $class Owning class.
	 * @param string $name Current method name.
	 * @param array  $args Positional arguments.
	 *
	 * @return void
	 */
	private static function invoke( string $class, string $name, array $args ): void {
		$method = new ReflectionMethod( $class, self::baseline() ? 'notify' : $name );
		$method->setAccessible( true );
		$instance = $method->isStatic() ? null : ( new ReflectionClass( $class ) )->newInstanceWithoutConstructor();
		$method->invokeArgs( $instance, $args );
	}

	/**
	 * Verify exact callback arguments, independent containment and safe logging.
	 *
	 * @param string   $label Safe case name.
	 * @param array    $expected Ordered hook/argument pairs.
	 * @param callable $operation Native dispatch operation.
	 * @param array    $throw_hooks Failing observers.
	 * @param string   $diagnostic Expected bounded diagnostic text.
	 * @param int      $log_count Expected logged failures.
	 *
	 * @return void
	 */
	private static function trace( string $label, array $expected, callable $operation, array $throw_hooks = [], string $diagnostic = '', int $log_count = 0 ): void {
		$hooks = array_column( $expected, 0 );
		$path = ABSPATH . 'notify-fixture-errors.log';
		file_put_contents( $path, '' );
		self::$calls = [];
		self::$throw_hooks = $throw_hooks;

		foreach ( $hooks as $hook ) {
			add_action( $hook, [ self::class, 'observe' ], 10, 10 );
		}

		try {
			$operation();
		} finally {
			foreach ( $hooks as $hook ) {
				remove_action( $hook, [ self::class, 'observe' ], 10 );
			}

			self::$throw_hooks = [];
		}

		$log = file_get_contents( $path );
		self::check( $expected === self::$calls, $label . ': exact names, argument order and independently contained dispatches' );
		self::check( '' === $diagnostic ? '' === $log : $log_count === substr_count( $log, $diagnostic ), $label . ': original diagnostic policy' );
		self::check( false === strpos( $log, 'fixture-private-payload' ), $label . ': no exception payload in diagnostics' );
		self::$traces[ $label ] = self::$calls;
	}

	/**
	 * Verify each run event, including zero form IDs and throwing global/scoped hooks.
	 *
	 * @return void
	 */
	private static function runs(): void {
		$events = [ 'created', 'started', 'finished' ];
		$form_ids = [ 37, 0 ];
		$failures = [ 'none', 'global', 'scoped' ];
		$context = [ 'surface' => 'postcommit-fixture' ];
		$private_keys = [ 'payload', 'claim_token', 'last_command_key' ];

		foreach ( $events as $event ) {
			foreach ( $form_ids as $form_id ) {
				$run = [
					'id'                 => 91,
					'form_id'            => $form_id,
					'entry_id'           => 92,
					'status'             => 'queued',
					'payload'            => [ 'private' => 'never-publish' ],
					'payload_expires_at' => '2099-01-01 00:00:00',
					'claim_token'        => 'private-claim',
					'last_command_key'   => 'private-command',
				];
				$record = RunStorage::public_record( $run );
				$global = 'logical_forms_action_run_' . $event;
				$scoped = $global . '_' . $form_id;
				$expected = [ [ $global, [ $record, $context ] ], [ $scoped, [ $record, $context ] ] ];
				self::check( [] === array_intersect_key( $record, array_flip( $private_keys ) ), $event . ': only safe run projection reaches observers' );

				foreach ( $failures as $failure ) {
					$throw = 'none' === $failure ? [] : [ 'global' === $failure ? $global : $scoped ];
					self::trace( $event . ':' . $form_id . ':' . $failure, $expected, static function () use ( $event, $run, $context ): void {
						self::run_event( $event, $run, $context );
					}, $throw );
				}
			}
		}
	}

	/**
	 * Verify explicit configuration events, no-op behavior and logging distinctions.
	 *
	 * @return void
	 */
	private static function configuration(): void {
		$before = [
			'id'         => 37,
			'definition' => [
				'actions' => [
					'items' => [
						10 => [
							'area'  => 'notifications',
							'value' => 'deleted'
						],
						11 => [
							'area'  => 'notifications',
							'value' => 'old'
						],
						12 => [
							'area'  => 'notifications',
							'value' => 'same'
						]
					],
					'order' => [ 'notifications' => [ 10, 11, 12 ] ],
				],
			],
		];
		$after = $before;
		unset( $after['definition']['actions']['items'][10] );
		$after['definition']['actions']['items'][11]['value'] = 'new';
		$after['definition']['actions']['items'][13] = [
			'area'  => 'notifications',
			'value' => 'added'
		];
		$after['definition']['actions']['order']['notifications'] = [ 11, 12, 13 ];
		$expected = [];
		$order_args = [ 'notifications', [ 11, 12, 13 ], $after, [ 10, 11, 12 ] ];
		$expected[] = [ 'logical_forms_action_order_updated', $order_args ];
		$expected[] = [ 'logical_forms_action_order_updated_37', $order_args ];
		$events = [
			10 => 'deleted',
			11 => 'updated',
			13 => 'added'
		];

		foreach ( $events as $id => $event ) {
			$item = $after['definition']['actions']['items'][ $id ] ?? $before['definition']['actions']['items'][ $id ];
			$args = [
				$item,
				$after,
				[
					'area'      => 'notifications',
					'action_id' => $id,
				],
			];
			$expected[] = [ 'logical_forms_action_' . $event, $args ];
			$expected[] = [ 'logical_forms_action_' . $event . '_37', $args ];
		}

		$failures = [ 'none', 'global', 'scoped' ];

		foreach ( $failures as $failure ) {
			$throw = [];

			foreach ( $expected as $pair ) {
				if ( 'none' !== $failure && ( 'scoped' === $failure ) === ( '_37' === substr( $pair[0], -3 ) ) ) {
					$throw[] = $pair[0];
				}
			}

			self::trace( 'configuration:' . $failure, $expected, static function () use ( $after, $before ): void {
				self::invoke( Configuration::class, 'after_form_save', [ $after, $before ] );
			}, $throw, 'none' === $failure ? '' : 'Logical Forms: an action configuration observer failed after commit.', 'none' === $failure ? 0 : 3 );
		}

		$hooks = array_column( $expected, 0 );

		foreach ( $hooks as $hook ) {
			add_action( $hook, [ self::class, 'observe' ], 10, 10 );
		}

		try {
			self::trace( 'configuration:unchanged', [], static function () use ( $after ): void {
				self::invoke( Configuration::class, 'after_form_save', [ $after, $after ] );
			} );
		} finally {
			foreach ( $hooks as $hook ) {
				remove_action( $hook, [ self::class, 'observe' ], 10 );
			}
		}
	}

	/**
	 * Verify upload and entry dispatch payloads and their distinct failure policies.
	 *
	 * @return void
	 */
	private static function dispatchers(): void {
		$descriptor = [
			'id'   => 17,
			'name' => 'fixture.txt'
		];
		$field = [ 'id' => 2 ];
		$form = [ 'id' => 37 ];
		$entry = [
			'id'           => 19,
			'form_id'      => 37,
			'field_values' => [],
		];
		$context = [ 'field_id' => 2 ];
		$uploads = [
			'logical_forms_upload_staged'   => [ $descriptor, $field, $form, $context ],
			'logical_forms_upload_attached' => [ $descriptor, $entry, $field, $form ],
			'logical_forms_upload_deleted'  => [ $descriptor, 'expired', $context ],
		];
		$failure_modes = [ false, true ];

		foreach ( $uploads as $hook => $args ) {
			foreach ( $failure_modes as $fail ) {
				self::trace( $hook . ':' . (int) $fail, [ [ $hook, $args ] ], static function () use ( $hook, $args ): void {
					self::invoke( Uploads::class, 'do_action', array_merge( [ $hook ], $args ) );
				}, $fail ? [ $hook ] : [] );
			}
		}

		$entries = [ 'logical_forms_entry_created', 'logical_forms_entry_updated', 'logical_forms_entry_deleted', 'logical_forms_form_deleted' ];

		foreach ( $entries as $hook ) {
			$record = 'logical_forms_form_deleted' === $hook ? $form : $entry;
			$previous = 'logical_forms_entry_updated' === $hook || 'logical_forms_entry_deleted' === $hook ? $entry : null;
			$arguments = null === $previous ? [ $hook, $record ] : [ $hook, $record, $previous ];

			foreach ( $failure_modes as $fail ) {
				self::trace( $hook . ':' . (int) $fail, [ [ $hook, [ $record, $previous ] ] ], static function () use ( $arguments ): void {
					self::invoke( Storage::class, 'do_action', $arguments );
				}, $fail ? [ $hook ] : [], $fail ? 'Logical Forms: an entry callback failed after commit.' : '', $fail ? 1 : 0 );
			}
		}

		// The form lifecycle must publish configuration events before the form hook.
		$form = [
			'id'         => 37,
			'definition' => [
				'fields'  => [],
				'actions' => [
					'items' => [],
					'order' => [],
				],
			],
		];
		$form_hooks = [ 'logical_forms_form_created', 'logical_forms_form_updated' ];

		foreach ( $form_hooks as $hook ) {
			$previous = 'logical_forms_form_updated' === $hook ? $form : null;

			foreach ( $failure_modes as $fail ) {
				self::trace( $hook . ':' . (int) $fail, [ [ $hook, [ $form, $previous ] ] ], static function () use ( $hook, $form, $previous ): void {
					self::invoke( Forms::class, 'after_save', [ $hook, $form, $previous ] );
				}, $fail ? [ $hook ] : [], $fail ? 'Logical Forms: an after-save callback failed; the form is already saved.' : '', $fail ? 1 : 0 );
			}
		}
	}

	/**
	 * Verify durable native writes and finished-activity ordering and containment.
	 *
	 * @return void
	 */
	private static function persistence(): void {
		global $wpdb;
		$form = self::ok( API::create_form( [ 'title' => 'Postcommit lifecycle fixture' ] ) );
		$form = self::ok( API::add_field( $form['id'], [ 'type' => 'text' ], [], $form['version'] ) )['form'];
		$entry = self::ok( API::create_entry( $form['id'], [ 1 => 'saved value' ], $form['version'] ) );
		$action = $form['definition']['actions']['items'][2];
		$run = self::ok( RunStorage::insert( $action, $entry, $form, null, 'sent', '', [
			'reason' => 'submit',
			'key'    => hash( 'sha256', wp_generate_uuid4() )
		], 1 ) );
		$global = 'logical_forms_action_run_finished';
		$scoped = $global . '_' . $form['id'];

		// Leave the count unset if the observer never runs.
		self::$activity_count = null;
		add_action( $global, [ self::class, 'activity_before_hook' ], 9 );

		try {
			self::run_event( 'finished', $run );
		} finally {
			remove_action( $global, [ self::class, 'activity_before_hook' ], 9 );
		}

		self::check( 1 === self::$activity_count, 'Finished activity is durable before the global observer' );

		$run = self::ok( RunStorage::insert( $action, $entry, $form, null, 'sent', '', [
			'reason' => 'submit',
			'key'    => hash( 'sha256', wp_generate_uuid4() )
		], 1 ) );
		self::$fail_activity = true;
		self::$calls = [];
		add_filter( 'query', [ self::class, 'query' ] );
		add_action( $global, [ self::class, 'observe' ], 10, 2 );
		add_action( $scoped, [ self::class, 'observe' ], 10, 2 );

		try {
			self::run_event( 'finished', $run );
		} finally {
			self::$fail_activity = false;
			remove_filter( 'query', [ self::class, 'query' ] );
			remove_action( $global, [ self::class, 'observe' ], 10 );
			remove_action( $scoped, [ self::class, 'observe' ], 10 );
		}

		self::check( [ $global, $scoped ] === array_column( self::$calls, 0 ), 'Activity write failure still permits both lifecycle observers' );
		self::check( 'sent' === self::ok( RunStorage::get( $run['id'] ) )['status'], 'Activity failure cannot change the committed run outcome' );
		self::check( 'saved value' === self::ok( API::get_entry( $entry['id'] ) )['field_values'][1], 'Activity failure cannot change the committed entry' );

		// Throw after a real form save and verify it remains accepted and durable.
		self::$throw_hooks = [ 'logical_forms_form_updated' ];
		add_action( 'logical_forms_form_updated', [ self::class, 'observe' ], 10, 2 );

		try {
			$form = self::ok( API::update_form( $form['id'], [ 'title' => 'Committed despite observer' ], $form['version'] ) );
		} finally {
			self::$throw_hooks = [];
			remove_action( 'logical_forms_form_updated', [ self::class, 'observe' ], 10 );
		}

		self::check( 'Committed despite observer' === self::ok( API::get_form( $form['id'] ) )['title'], 'Throwing after-save observer cannot report a committed form save as failed' );

		// Real cancellation flush must precede configuration and form observers.
		$pending = self::ok( RunStorage::insert( $action, $entry, $form, [ 'fixture' => 'private' ], 'queued', '', [
			'reason' => 'submit',
			'key'    => hash( 'sha256', wp_generate_uuid4() )
		], 1 ) );
		$hooks = [ 'logical_forms_action_run_finished', 'logical_forms_action_run_finished_' . $form['id'], 'logical_forms_action_updated', 'logical_forms_action_updated_' . $form['id'], 'logical_forms_form_updated' ];
		self::$calls = [];

		foreach ( $hooks as $hook ) {
			add_action( $hook, [ self::class, 'observe' ], 10, 10 );
		}

		try {
			$changed = self::ok( API::update_form_action( $form['id'], 2, [ 'enabled' => false ], $form['version'] ) );
		} finally {
			foreach ( $hooks as $hook ) {
				remove_action( $hook, [ self::class, 'observe' ], 10 );
			}
		}

		self::check( $hooks === array_column( self::$calls, 0 ), 'Cancellation flush precedes configuration changes and the form-updated hook' );
		self::check( 'canceled' === self::ok( RunStorage::get( $pending['id'] ) )['status'], 'Cancellation is committed before lifecycle observers' );
		self::check( false === $changed['form']['definition']['actions']['items'][2]['enabled'], 'Action disable stays committed after observers' );
	}

	/**
	 * Execute all cases within the disposable database and restore diagnostics.
	 *
	 * @return void
	 */
	public static function execute(): void {
		$log = ABSPATH . 'notify-fixture-errors.log';
		$previous_log = ini_set( 'error_log', $log );
		$classes = [ Forms::class, Storage::class, Uploads::class, Hooks::class, Configuration::class ];

		try {
			foreach ( $classes as $class ) {
				self::check( self::baseline() === method_exists( $class, 'notify' ), $class . ': old helper availability matches the selected implementation' );
			}

			self::runs();
			self::configuration();
			self::dispatchers();
			self::persistence();
		} finally {
			ini_set( 'error_log', $previous_log );

			if ( file_exists( $log ) ) {
				unlink( $log );
			}
		}

		echo wp_json_encode( [
			'passed'                 => count( self::$checks ),
			'checks'                 => self::$checks,
			'synthetic_trace_sha256' => hash( 'sha256', wp_json_encode( self::$traces ) ),
			'baseline'               => self::baseline(),
			'native_wordpress_hooks' => true
		] );
	}
}

LogicalFormsPostcommitFixture::execute();
