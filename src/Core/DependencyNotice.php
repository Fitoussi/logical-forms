<?php
/**
 * Admin notice for missing runtime dependencies.
 *
 * @package LogicalForms\Core
 */

namespace LogicalForms\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Keep the missing-autoloader notice callable without Composer.
 *
 * @internal
 */
final class DependencyNotice {

	/**
	 * Explain missing dependencies only to users who can activate plugins.
	 *
	 * @return void
	 */
	public static function dependency_notice(): void {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}

		echo '<div class="notice notice-error"><p>';
		esc_html_e(
			'Logical Forms could not load its dependencies. Run composer install in the plugin directory or reinstall a complete package.',
			'logical-forms'
		);
		echo '</p></div>';
	}
}
