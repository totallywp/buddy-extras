<?php
/**
 * Shared layer "stored data": see docs/foundation/stored-data.md.
 *
 * What the modules of CommunityKit Pro stored about members stays on the site
 * when Pro is not there. Exporting and erasing a member's personal data, and
 * what goes with a deleted post or account, must be right then too. So this
 * plugin does it, with and without Pro, and Pro does not: there is one export
 * and one eraser for each thing, and nothing can be handled twice.
 *
 * | File | What |
 * | --- | --- |
 * | reports.php | Reports members sent (table communitykit_reports) |
 * | posts.php | What is kept with a post: that it waits or was refused, the post it shares, its poll and votes, its GIF, its hashtags |
 * | points.php | The points members earned (table communitykit_points, since 3.1.0) |
 * | paid-groups.php | Who has access to a paid group (table communitykit_paid_members) |
 *
 * Warnings, suspensions and the moderation log are the safety layer's
 * (includes/core/safety/personal-data.php); votes are removed with the other
 * relations (includes/core/relations/). A post itself is BuddyPress's.
 *
 * Nothing here makes anything new, and nothing of it is shown to members.
 *
 * @package CommunityKit
 * @since 3.0.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Loads the layer whenever BuddyPress is active, before the modules.
 *
 * @since 3.0.0
 * @access private
 */
function communitykit_stored_data_load() {
	require_once COMMUNITYKIT_DIR . 'includes/core/stored-data/reports.php';
	require_once COMMUNITYKIT_DIR . 'includes/core/stored-data/posts.php';
	require_once COMMUNITYKIT_DIR . 'includes/core/stored-data/points.php';
	require_once COMMUNITYKIT_DIR . 'includes/core/stored-data/paid-groups.php';
}
add_action( 'bp_include', 'communitykit_stored_data_load', 6 );

/**
 * Deletes notifications of a Pro module, also while nothing has registered
 * their event (communitykit_notification_delete() needs that).
 *
 * @since 3.0.0
 * @access private
 *
 * @param string             $action Component action, the event's id.
 * @param array<string, int> $where  Any of user_id, item_id, secondary_item_id. At least one.
 */
function communitykit_stored_notifications_delete( $action, array $where ) {
	if ( $where && communitykit_notifications_available() ) {
		BP_Notifications_Notification::delete(
			array_merge(
				array(
					'component_name'   => COMMUNITYKIT_NOTIFICATION_COMPONENT,
					'component_action' => $action,
				),
				$where
			)
		);
	}
}
