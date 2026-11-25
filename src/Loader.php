<?php
/**
 * Load the Logical Forms runtime.
 *
 * @package LogicalForms
 * @since 0.1.0
 */

namespace LogicalForms;

use LogicalForms\Actions\FormActions;
use LogicalForms\Actions\Registry as ActionRegistry;
use LogicalForms\Actions\Runner;
use LogicalForms\Actions\Runs;
use LogicalForms\Core\Plugin;
use LogicalForms\Frontend\Renderer;
use LogicalForms\MergeTags\Registry as MergeTagRegistry;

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
	 * Register the embedded SDK before its shared runtime and assets are selected.
	 *
	 * @return bool Whether the installed dependency registered successfully.
	 */
	public static function register_licensing_runtime(): bool {
		$root = LFORMS_PATH . 'vendor/oddlylogical/licensing-sdk';

		if ( ! is_readable( $root . '/bootstrap.php' ) || ! is_readable( $root . '/version.php' ) ) {
			return false;
		}

		require_once $root . '/bootstrap.php';

		return ollicense_register_runtime( $root, LFORMS_URL . 'vendor/oddlylogical/licensing-sdk/', require $root . '/version.php', 'embedded' );
	}

	/**
	 * Access the composed provider catalog without creating another registry.
	 *
	 * @return Fields\Registry|null Ready field providers.
	 */
	public static function fields(): ?Fields\Registry {
		return null === self::$plugin ? null : self::$plugin->fields();
	}

	/**
	 * Access the composed merge-tag catalog after registration.
	 *
	 * @return MergeTagRegistry|null Ready tag catalog.
	 */
	public static function merge_tags(): ?MergeTagRegistry {
		return null === self::$plugin ? null : self::$plugin->merge_tags();
	}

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
		return null === self::$plugin ? null : self::$plugin->forms();
	}

	/**
	 * Access shared action-instance management after provider registration.
	 *
	 * @return FormActions|null Ready service.
	 */
	public static function actions(): ?FormActions {
		return null === self::$plugin ? null : self::$plugin->actions();
	}

	/**
	 * Access the shared action type catalog without registering another copy.
	 *
	 * @return ActionRegistry|null Initialized provider registry.
	 */
	public static function action_types(): ?ActionRegistry {
		return null === self::$plugin ? null : self::$plugin->action_types();
	}

	/**
	 * Access the internally composed worker; this does not bypass command guards.
	 *
	 * @internal
	 *
	 * @return Runner|null Ready worker.
	 */
	public static function runner(): ?Runner {
		return null === self::$plugin ? null : self::$plugin->runner();
	}

	/**
	 * Access protected background run management.
	 *
	 * @return Runs|null Ready service.
	 */
	public static function runs(): ?Runs {
		return null === self::$plugin ? null : self::$plugin->runs();
	}

	/**
	 * Access the same entry writer used by the public PHP facade.
	 *
	 * @return Entries|null Ready service.
	 */
	public static function entries(): ?Entries {
		return null === self::$plugin ? null : self::$plugin->entries();
	}

	/**
	 * Access the browser-verified workflow; this is not an import API.
	 *
	 * @return Submissions|null Ready workflow.
	 */
	public static function submissions(): ?Submissions {
		return null === self::$plugin ? null : self::$plugin->submissions();
	}

	/**
	 * Access the shared form renderer after field registration.
	 *
	 * @return Renderer|null Initialized renderer.
	 */
	public static function renderer(): ?Renderer {
		return null === self::$plugin ? null : self::$plugin->renderer();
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
