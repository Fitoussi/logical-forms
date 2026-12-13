<?php
/**
 * Verify cleanly renamed dispatch helpers against native WordPress hooks.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\Actions\Hooks;
use LogicalForms\Admin\Entries\Display;
use LogicalForms\Submissions;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'lf_clean_hooks_20261201' !== DB_NAME || '127.0.0.1' !== wp_parse_url( home_url(), PHP_URL_HOST ) || ! current_user_can( 'manage_options' ) ) {
	exit( 'Owned disposable hook-helper fixture only.' );
}

/**
 * Capture native dispatch without replacing WordPress functions.
 */
final class LogicalFormsHookHelperFixture {

	/**
	 * Ordered hook names and positional arguments.
	 *
	 * @var array
	 */
	public $calls = [];

	/**
	 * Global callback result or exception mode.
	 *
	 * @var string
	 */
	public $mode = 'value';

	/**
	 * Capture the global callback with all payloads kept in their original order.
	 *
	 * @param mixed ...$args WordPress callback arguments.
	 *
	 * @return mixed Global replacement value.
	 */
	public function global_hook( ...$args ) {
		$this->calls[] = [ current_filter(), $args ];

		if ( 'throw' === $this->mode ) {
			throw new RuntimeException( 'hook-helper-fixture' );
		}

		return 'error' === $this->mode ? new WP_Error( 'hook_helper_fixture' ) : 'global';
	}

	/**
	 * Capture the scoped callback and replace a filter value.
	 *
	 * @param mixed ...$args WordPress callback arguments.
	 *
	 * @return string Scoped replacement value.
	 */
	public function scoped_hook( ...$args ) {
		$this->calls[] = [ current_filter(), $args ];
		return 'scoped';
	}
}

$checks = [];
$assert = static function ( bool $passed, string $label ) use ( &$checks ): void {
	if ( ! $passed ) {
		throw new RuntimeException( $label );
	}

	$checks[] = $label;
};
$fixture = new LogicalFormsHookHelperFixture();
$submission = ( new ReflectionClass( Submissions::class ) )->newInstanceWithoutConstructor();
$targets = [
	[ Hooks::class, 'apply_filters', 'filter', true ],
	[ Display::class, 'apply_filters', 'filter', false ],
	[ $submission, 'apply_filters', 'filter', true ],
	[ Display::class, 'do_action', 'action', false ],
];
$context = [
	'field_values' => [ 12 => 'value' ],
	'context'      => [ 'surface' => 'fixture' ],
];
$form_ids = [ 37, 0 ];
$modes = [ 'value', 'error', 'throw' ];

foreach ( $targets as $target ) {
	$assert( ! method_exists( $target[0], $target[2] ), $target[2] . ": former helper name is absent" );
	$method = new ReflectionMethod( $target[0], $target[1] );
	$method->setAccessible( true );
	$is_action = 'do_action' === $target[1];
	$hook = $is_action ? 'logical_forms_entry_detail_before' : 'logical_forms_submission_values';

	foreach ( $form_ids as $form_id ) {
		foreach ( $modes as $mode ) {
			$fixture->calls = [];
			$fixture->mode = $mode;
			$scoped = $hook . '_' . $form_id;
			add_filter( $hook, [ $fixture, 'global_hook' ], 10, 10 );
			add_filter( $scoped, [ $fixture, 'scoped_hook' ], 10, 10 );
			$arguments = $is_action ? [ $hook, $form_id, $context, 'tail' ] : [ $hook, 'initial', $form_id, $context, 'tail' ];
			$label = $method->getDeclaringClass()->getName() . '::' . $target[1] . ':' . $form_id . ':' . $mode;
			$thrown = false;
			$result = null;

			try {
				$result = $method->invokeArgs( $method->isStatic() ? null : $submission, $arguments );
			} catch ( RuntimeException $failure ) {
				$thrown = 'hook-helper-fixture' === $failure->getMessage();
			} finally {
				remove_filter( $hook, [ $fixture, 'global_hook' ], 10 );
				remove_filter( $scoped, [ $fixture, 'scoped_hook' ], 10 );
			}

			$expected_scoped = 'throw' !== $mode && ( $form_id || $target[3] ) && ! ( 'error' === $mode && $target[3] );
			$expected_args = $is_action ? [ $context, 'tail' ] : [ 'initial', $context, 'tail' ];
			$assert( ( 'throw' === $mode ) === $thrown, $label . ': exception boundary preserved' );
			$assert( $expected_args === $fixture->calls[0][1], $label . ': positional array payload preserved' );
			$assert( ( $expected_scoped ? 2 : 1 ) === count( $fixture->calls ), $label . ': exactly-once dispatch and zero/error policy' );
			$assert( $hook === $fixture->calls[0][0] && ( ! $expected_scoped || $scoped === $fixture->calls[1][0] ), $label . ': hook order and tags' );

			if ( $expected_scoped ) {
				$scoped_args = $fixture->calls[1][1];
				$assert( $is_action ? $scoped_args === $expected_args : array_slice( $scoped_args, 1 ) === [ $context, 'tail' ], $label . ': scoped context order' );

				if ( ! $is_action ) {
					$assert( 'error' === $mode ? is_wp_error( $scoped_args[0] ) : 'global' === $scoped_args[0], $label . ': global result feeds scoped value' );
				}
			}

			if ( ! $thrown ) {
				$assert( $is_action ? null === $result : ( $expected_scoped ? 'scoped' === $result : ( 'error' === $mode ? is_wp_error( $result ) : 'global' === $result ) ), $label . ': return contract' );
			}
		}
	}
}

echo wp_json_encode( [
	'checks'                 => $checks,
	'passed'                 => count( $checks ),
	'native_wordpress_hooks' => true
] );
