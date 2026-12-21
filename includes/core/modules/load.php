<?php
/**
 * Shared layer "modules": the module registry. See docs/foundation.md and
 * docs/foundation/modules.md.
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

// Also loaded by includes/functions.php, which reads a setting while it loads.
require_once BUDDY_EXTRAS_DIR . 'includes/core/modules/registry.php';
