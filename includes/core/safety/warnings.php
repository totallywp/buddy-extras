<?php
/**
 * Safety: warnings.
 *
 * Warning a member is CommunityKit Pro's (communitykit_warn_member()); what
 * a warning does once it exists is here, so that it works without Pro too.
 *
 * A warning stays open until its member presses "I understand". The user
 * meta `communitykit_warning_open` holds the id of the oldest open one, so a
 * page knows without a query that there is something to show; members answer
 * them one by one, oldest first.
 *
 * @package CommunityKit
 * @since 1.7.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * User meta with the id of the oldest open warning.
 */
const COMMUNITYKIT_WARNING_META = 'communitykit_warning_open';

/**
 * "I understand": answers a member's oldest open warning; the next one, if
 * there is one, is then the open one. The caller checks that it is the
 * member themselves, and that the warning they saw (its id in the form) is
 * still the one in the user meta: a second press would answer the next
 * warning unread.
 *
 * @since 1.7.0
 *
 * @param int $user_id Member.
 * @return true|WP_Error
 */
function communitykit_acknowledge_warning( $user_id ) {
	$user_id = (int) $user_id;
	$id      = (int) get_user_meta( $user_id, COMMUNITYKIT_WARNING_META, true );
	$seen    = $id > 0 && CommunityKit_Member_Actions::see( $id );
	communitykit_sync_open_warning( $user_id );

	return $seen ? true : new WP_Error( 'communitykit_no_warning', __( 'There is no warning to answer.', 'communitykit-for-buddypress' ) );
}

/**
 * Makes the user meta say what the table says: the oldest open warning, or
 * none.
 *
 * @since 1.7.0
 * @access private
 *
 * @param int $user_id Member.
 */
function communitykit_sync_open_warning( $user_id ) {
	$id = CommunityKit_Member_Actions::oldest_open_warning( $user_id );
	if ( $id > 0 ) {
		update_user_meta( $user_id, COMMUNITYKIT_WARNING_META, $id );
	} else {
		delete_user_meta( $user_id, COMMUNITYKIT_WARNING_META );
	}
}
