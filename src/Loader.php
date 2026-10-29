<?php
/**
 * Load the Logical Forms runtime.
 *
 * @package LogicalForms
 * @since 0.1.0
 */

namespace LogicalForms;

use LogicalForms\Core\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Own the plugin runtime for the current request.
 *
 * @since 0.1.0
 */
final class Loader {

	/**
	 * Runtime assembled for this request.
	 *
	 * @var Plugin|null
	 */
	private static ?Plugin $plugin = null;

	/**
	 * Access the composed form service after field registration.
	 *
	 * @return Forms|null Initialized service, or null before readiness.
	 */
	public static function forms(): ?Forms {
		return self::$plugin?->forms();
	}

	/**
	 * Access shared action-instance management after provider registration.
	 *
	 * @return \LogicalForms\Actions\FormActions|null Ready service.
	 */
	public static function actions(): ?\LogicalForms\Actions\FormActions {
		return self::$plugin?->actions();
	}

	/**
	 * Access the internally composed worker; this does not bypass command guards.
	 *
	 * @internal
	 *
	 * @return \LogicalForms\Actions\Runner|null Ready worker.
	 */
	public static function runner(): ?\LogicalForms\Actions\Runner {
		return self::$plugin?->runner();
	}

	/**
	 * Access protected background run management.
	 *
	 * @return \LogicalForms\Actions\Runs|null Ready service.
	 */
	public static function runs(): ?\LogicalForms\Actions\Runs {
		return self::$plugin?->runs();
	}

	/**
	 * Access the same entry writer used by the public PHP facade.
	 *
	 * @return Entries|null Ready service.
	 */
	public static function entries(): ?Entries {
		return self::$plugin?->entries();
	}

	/**
	 * Access the browser-verified workflow; this is not an import API.
	 *
	 * @return Submissions|null Ready workflow.
	 */
	public static function submissions(): ?Submissions {
		return self::$plugin?->submissions();
	}

	/**
	 * Access the shared form renderer after field registration.
	 *
	 * @return \LogicalForms\Frontend\Renderer|null Initialized renderer.
	 */
	public static function renderer(): ?\LogicalForms\Frontend\Renderer {
		return self::$plugin?->renderer();
	}

	/**
	 * Assemble and register the runtime once.
	 *
	 * @return void
	 */
	public static function load(): void {
		if ( null !== self::$plugin ) {
			return;
		}

		self::$plugin = new Plugin();
		self::$plugin->register();
	}
}
