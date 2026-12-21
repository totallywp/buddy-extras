<?php
/**
 * The shared layers every module builds on (docs/foundation.md): the module
 * registry, notifications, visibility, relations, the template-pack
 * interface layer, safety (warnings, suspensions, the moderation log) and what
 * Buddy Extras Pro stored.
 *
 * @package Buddy_Extras
 * @since 1.5.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once BUDDY_EXTRAS_DIR . 'includes/core/modules/load.php';
require_once BUDDY_EXTRAS_DIR . 'includes/core/relations/load.php';
require_once BUDDY_EXTRAS_DIR . 'includes/core/visibility/load.php';
require_once BUDDY_EXTRAS_DIR . 'includes/core/notifications/load.php';
require_once BUDDY_EXTRAS_DIR . 'includes/core/ui/load.php';
require_once BUDDY_EXTRAS_DIR . 'includes/core/safety/load.php';
require_once BUDDY_EXTRAS_DIR . 'includes/core/stored-data/load.php';
