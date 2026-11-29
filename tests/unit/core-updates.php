<?php
/**
 * Exercise Core's public-update composition in isolated PHP processes.
 *
 * @package LogicalForms\Tests
 */

namespace OddlyLogical\Licensing {

	if ( 'missing-sdk' !== ( $argv[1] ?? '' ) ) {
		/**
		 * Capture only the adapter boundary; native transport has integration tests.
		 */
		final class PublicPluginUpdater {

			/**
			 * Calls made by the real Core adapter.
			 *
			 * @var array
			 */
			public static array $calls = [];

			/**
			 * Capture trusted configuration.
			 *
			 * @param string $store Store origin.
			 * @param array  $args Local registration.
			 * @return void
			 */
			public static function register( string $store, array $args ): void {
				self::$calls[] = [ $store, $args ];
			}
		}
	}
}

namespace {

	if ( 'cli' !== PHP_SAPI ) {
		exit;
	}

	$cases = [
		'default',
		'late-init',
		'frontend',
		'cron',
		'wp-cli',
		'flag-off',
		'flag-unset',
		'flag-string',
		'org-header',
		'foreign-header',
		'missing-sdk',
		'trusted-overrides',
		'bad-id',
		'bad-store-type',
	];

	if ( ! isset( $argv[1] ) ) {
		$descriptors = [ STDIN, STDOUT, STDERR ];

		foreach ( $cases as $case ) {
			$process = proc_open( [ PHP_BINARY, __FILE__, $case ], $descriptors, $pipes );

			if ( ! is_resource( $process ) || 0 !== proc_close( $process ) ) {
				exit( 1 );
			}
		}

		echo count( $cases ) . " Core public-update composition cases passed.\n";
		exit;
	}

	$case = $argv[1];

	if ( ! in_array( $case, $cases, true ) ) {
		throw new \RuntimeException( 'Unknown fixture.' );
	}

	define( 'ABSPATH', __DIR__ . '/' );
	define( 'LFORMS_PLUGIN_FILE', dirname( __DIR__, 2 ) . '/logical-forms.php' );
	define( 'LFORMS_VERSION', '0.1.0-beta.33' );

	if ( 'wp-cli' === $case ) {
		define( 'WP_CLI', true );
	}

	if ( 'flag-unset' !== $case ) {
		define( 'LFORMS_BETA_UPDATES', 'flag-string' === $case ? '1' : 'flag-off' !== $case );
	}

	if ( 'trusted-overrides' === $case ) {
		define( 'LFORMS_BETA_UPDATE_ITEM_ID', '1234' );
		define( 'LFORMS_BETA_UPDATE_STORE_URL', 'https://public-store.example.test/' );
	} elseif ( 'bad-id' === $case ) {
		define( 'LFORMS_BETA_UPDATE_ITEM_ID', '372559junk' );
	} elseif ( 'bad-store-type' === $case ) {
		define( 'LFORMS_BETA_UPDATE_STORE_URL', [] );
	}

	$GLOBALS['core_update_hooks'] = [];

	/**
	 * Supply the native request context for composition checks.
	 *
	 * @return bool Whether this is an administrator request.
	 */
	function is_admin(): bool {
		$background = [ 'frontend', 'cron', 'wp-cli' ];
		return ! in_array( $GLOBALS['case'], $background, true );
	}

	/**
	 * Distinguish scheduled work from an ordinary visitor request.
	 *
	 * @return bool Whether this is cron.
	 */
	function wp_doing_cron(): bool {
		return 'cron' === $GLOBALS['case'];
	}

	/**
	 * Capture named initialization hooks.
	 *
	 * @param string $hook Hook name.
	 * @param array  $callback Callback.
	 * @param int    $priority Priority.
	 * @return void
	 */
	function add_action( $hook, $callback, $priority ): void {
		$GLOBALS['core_update_hooks'][] = [ $hook, $callback, $priority ];
	}

	/**
	 * Exercise composition before or after init.
	 *
	 * @param string $hook Hook name.
	 * @return int
	 */
	function did_action( $hook ): int {
		return 'init' === $hook && 'late-init' === $GLOBALS['case'] ? 1 : 0;
	}

	/**
	 * Read the real header, or simulate a directory transition header.
	 *
	 * @param string $file Main plugin.
	 * @param array  $headers Requested headers.
	 * @return array
	 */
	function get_file_data( $file, $headers ): array {
		unset( $headers );

		if ( 'org-header' === $GLOBALS['case'] ) {
			return [ 'UpdateURI' => '' ];
		} elseif ( 'foreign-header' === $GLOBALS['case'] ) {
			return [ 'UpdateURI' => 'https://another.example.test/' ];
		}

		preg_match( '/Update URI:\s*(\S+)/', file_get_contents( $file ), $match );
		return [ 'UpdateURI' => $match[1] ?? '' ];
	}

	require dirname( __DIR__, 2 ) . '/src/Licensing/CoreUpdater.php';
	\LogicalForms\Licensing\CoreUpdater::register();
	\LogicalForms\Licensing\CoreUpdater::register();
	$hooks = $GLOBALS['core_update_hooks'];

	if ( 'frontend' === $case ) {
		if ( [] !== $hooks || [] !== \OddlyLogical\Licensing\PublicPluginUpdater::$calls ) {
			throw new \RuntimeException( 'Visitor requests must not compose update work.' );
		}

		echo 'PASS frontend' . "\n";
		return;
	}

	if ( 'late-init' !== $case ) {
		$expected = [ 'init', [ \LogicalForms\Licensing\CoreUpdater::class, 'register_updater' ], 5 ];

		if ( [ $expected ] !== $hooks ) {
			throw new \RuntimeException( 'Expected exactly one named hook before init.' );
		}

		call_user_func( $hooks[0][1] );
	} elseif ( [] !== $hooks ) {
		throw new \RuntimeException( 'Late composition should register immediately.' );
	}

	$enabled = [ 'default', 'late-init', 'trusted-overrides', 'cron', 'wp-cli' ];
	$calls = class_exists( \OddlyLogical\Licensing\PublicPluginUpdater::class ) ? \OddlyLogical\Licensing\PublicPluginUpdater::$calls : [];

	if ( in_array( $case, $enabled, true ) ) {
		$args = [
			'file'    => LFORMS_PLUGIN_FILE,
			'item_id' => 'trusted-overrides' === $case ? 1234 : 372559,
			'version' => LFORMS_VERSION,
			'beta'    => false,
		];
		$store = 'trusted-overrides' === $case ? 'https://public-store.example.test/' : 'https://geomywp.com/';

		if ( [ [ $store, $args ] ] !== $calls ) {
			throw new \RuntimeException( 'Public Core identity must exclude the paid pass and credentials.' );
		}
	} elseif ( [] !== $calls ) {
		throw new \RuntimeException( 'Disabled or invalid configuration registered an updater.' );
	}

	echo 'PASS ' . $case . "\n";
}
