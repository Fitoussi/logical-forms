<?php
/**
 * Self-contained page definition for the shared administration framework.
 *
 * @package LogicalForms\Admin\Dashboard
 */

namespace LogicalForms\Admin\Dashboard;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Describe one page without owning dashboard registration or persistence.
 */
abstract class Page {

	/**
	 * Supply the page's visible title.
	 *
	 * @return string Page title.
	 */
	abstract public function title(): string;

	/**
	 * Supply optional tabs, including their content callbacks or children.
	 *
	 * @return array Tab definitions in display order.
	 */
	public function tabs(): array {
		return [];
	}

	/**
	 * Register this page's handlers before they are needed.
	 *
	 * @return void
	 */
	public function register(): void {
	}

	/**
	 * Render content when this page has no tabs.
	 *
	 * @param array $view Prepared framework view.
	 *
	 * @return void
	 */
	public function render( array $view ): void {
	}

	/**
	 * Supply optional page metadata using the existing configuration keys.
	 *
	 * @return array Description, capability, navigation and other page options.
	 */
	protected function options(): array {
		return [];
	}

	/**
	 * Express this page through the existing validated array contract.
	 *
	 * @return array Page definition; existing validation still applies.
	 */
	final public function definition(): array {
		$definition          = $this->options();
		$definition['title'] = $this->title();
		$tabs                = $this->tabs();

		if ( $tabs ) {
			$definition['tabs'] = $tabs;
		} else {
			$definition['render'] = [ $this, 'render' ];
		}

		return $definition;
	}
}
