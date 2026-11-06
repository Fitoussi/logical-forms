<?php
/**
 * Full-page presentation and notice policy for a registered settings screen.
 *
 * @package LogicalForms\Admin\Dashboard
 */

namespace LogicalForms\Admin\Dashboard;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Apply screen-wide behavior only from a registered page's load hook.
 */
final class Screen {

	/**
	 * Validated host identity.
	 *
	 * @var string
	 */
	private $prefix;

	/**
	 * Instance-specific page marker.
	 *
	 * @var string
	 */
	private $owner;

	/**
	 * Whether unrelated notice callbacks should be filtered.
	 *
	 * @var bool
	 */
	private $filtered;

	/**
	 * Host callbacks allowed to render in WordPress notice hooks.
	 *
	 * @var array
	 */
	private $notice_callbacks;

	/**
	 * Receive trusted configuration without changing WordPress on construction.
	 *
	 * @param string $prefix           Validated host prefix.
	 * @param array  $notice_callbacks Allowed host notice callbacks.
	 * @param string $instance         DOM and page canvas instance.
	 * @param bool   $filtered         Whether to filter notice callbacks.
	 */
	public function __construct( string $prefix, array $notice_callbacks, string $instance = 'main', bool $filtered = true ) {
		$this->owner            = $prefix . '-' . $instance;
		$this->filtered         = $filtered;
		$this->prefix           = $prefix;
		$this->notice_callbacks = $notice_callbacks;
	}

	/**
	 * Register layout and notice filtering for the current page request.
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter(
			'admin_body_class',
			[
				$this,
				'body_class',
			]
		);

		if ( ! $this->filtered ) {
			return;
		}

		$hooks = [
			'admin_notices',
			'all_admin_notices',
			'network_admin_notices',
			'user_admin_notices',
		];

		foreach ( $hooks as $hook ) {
			add_action(
				$hook,
				[
					$this,
					'filter_notices',
				],
				PHP_INT_MIN
			);
		}
	}

	/**
	 * Mark full-page screens without affecting standalone or embedded controls.
	 *
	 * @param string $classes Existing WordPress body classes.
	 *
	 * @return string Classes with the host screen marker.
	 */
	public function body_class( string $classes ): string {
		return $classes . ' ' . $this->prefix . '-settings-screen ' . $this->owner . '-settings-screen ';
	}

	/**
	 * Preserve explicit host notices before unrelated callbacks can execute.
	 *
	 * Inline validation and save feedback are rendered outside these hooks.
	 *
	 * @return void
	 */
	public function filter_notices(): void {
		global $wp_filter;

		$hook      = current_filter();
		$callbacks = $wp_filter[ $hook ] ?? null;

		if ( ! $callbacks instanceof \WP_Hook ) {
			return;
		}

		$allowed = array_merge(
			[ [ $this,  'filter_notices' ] ],
			$this->notice_callbacks
		);

		foreach ( $callbacks->callbacks as $priority => $entries ) {
			foreach ( $entries as $entry ) {
				if ( ! in_array( $entry['function'], $allowed, true ) ) {
					remove_action( $hook, $entry['function'], $priority );
				}
			}
		}
	}
}
