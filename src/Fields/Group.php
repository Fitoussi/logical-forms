<?php
/**
 * Shared presentation for independently configured child fields.
 *
 * @package LogicalForms\Fields
 */

namespace LogicalForms\Fields;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Describe containment without loading fields, entries or another form.
 */
abstract class Group extends Field {

	/**
	 * Containers occupy a complete row in the parent grid.
	 *
	 * @var bool
	 */
	protected bool $full_row = true;

	/**
	 * Declare independent child-layout support.
	 *
	 * @return bool Always true for containers.
	 */
	public function supports_children(): bool {
		return true;
	}

	/**
	 * Render already prepared children through the ordinary field filter boundary.
	 *
	 * @param string $children_html Trusted output from the form renderer.
	 * @param array  $context Existing public field render context.
	 *
	 * @return string|\WP_Error Complete group markup.
	 */
	public function render_group( string $children_html, array $context = [] ) {
		$context['children_html'] = $children_html;
		return $this->render( '', $context );
	}
}
