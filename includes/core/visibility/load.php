<?php
/**
 * Shared layer "visibility": see docs/foundation.md.
 *
 * Loaded from includes/core/load.php, before the settings page and the
 * modules. Hook what needs BuddyPress on bp_include or later.
 *
 * @package Buddy_Extras
 * @since 1.5.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once BUDDY_EXTRAS_DIR . 'includes/core/visibility/visibility-levels.php';
require_once BUDDY_EXTRAS_DIR . 'includes/core/visibility/visibility-gates.php';
require_once BUDDY_EXTRAS_DIR . 'includes/core/visibility/interface-buddy-extras-activity-audience-storage.php';
require_once BUDDY_EXTRAS_DIR . 'includes/core/visibility/class-buddy-extras-activity-audience-default.php';
require_once BUDDY_EXTRAS_DIR . 'includes/core/visibility/class-buddy-extras-activity-audience-column.php';
require_once BUDDY_EXTRAS_DIR . 'includes/core/visibility/visibility-audience.php';
