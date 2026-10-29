<?php
/**
 * Compatibility name for the earlier layout experiment.
 *
 * @package LogicalForms\Admin\Builder
 */

namespace LogicalForms\Admin\Builder;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class_alias( FormBuilder::class, __NAMESPACE__ . '\\DragPrototype' );
