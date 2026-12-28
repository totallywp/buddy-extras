<?php
/**
 * Shared layer "notifications": see docs/foundation.md and
 * docs/foundation/notifications.md.
 *
 * One service through which every module tells a member that something
 * happened: modules register events, communitykit_notify() decides whether
 * and on which channels an event is delivered, and one deliverer writes the
 * BuddyPress notification and sends the email.
 *
 * Loaded from includes/core/load.php, before the settings page and the
 * modules, also without BuddyPress: every function checks for BuddyPress's
 * Notifications component itself.
 *
 * @package CommunityKit
 * @since 1.5.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once COMMUNITYKIT_DIR . 'includes/core/notifications/notifications.php';
require_once COMMUNITYKIT_DIR . 'includes/core/notifications/preferences.php';
require_once COMMUNITYKIT_DIR . 'includes/core/notifications/email.php';
