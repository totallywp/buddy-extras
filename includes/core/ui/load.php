<?php
/**
 * Shared layer "ui": the buttons under an activity entry and the tools of the
 * post form, registered once and printed with the markup of the template
 * pack in use (Legacy, Nouveau) or left to Buddy Classic where it prints its
 * own. See docs/foundation.md, "5. Interface layer", and docs/foundation/ui.md.
 *
 * Loaded from includes/core/load.php, before the settings page and the
 * modules. Nothing here needs BuddyPress until a button or tool is printed;
 * the hooks are added by the first registration, so a site without any
 * action or tool gets none of them (Nouveau decides from has_action() whether
 * its post form gets an options area).
 *
 * @package Buddy_Extras
 * @since 1.5.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/ui-functions.php';
require_once __DIR__ . '/entry-actions.php';
require_once __DIR__ . '/composer-tools.php';

add_action( 'wp_enqueue_scripts', 'buddy_extras_ui_register_assets', 1 );
add_action( 'wp_enqueue_scripts', 'buddy_extras_ui_enqueue_assets', 20 );
