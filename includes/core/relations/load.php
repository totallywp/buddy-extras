<?php
/**
 * Shared layer "relations": see docs/foundation.md.
 *
 * Loaded from includes/core/load.php, before the settings page and the
 * modules. Hook what needs BuddyPress on bp_include or later.
 *
 * @package CommunityKit
 * @since 1.5.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-communitykit-relations-schema.php';
require_once __DIR__ . '/class-communitykit-relations.php';
require_once __DIR__ . '/relations-functions.php';
require_once __DIR__ . '/relations-cleanup.php';
require_once __DIR__ . '/relations-likes.php';
require_once __DIR__ . '/class-communitykit-likes-backfill.php';
require_once __DIR__ . '/relations-personal-data.php';
