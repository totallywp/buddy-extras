<?php
/**
 * Safety: warnings.
 *
 * Warning a member is Buddy Extras Pro's (buddy_extras_warn_member()); what
 * a warning does once it exists is here, so that it works without Pro too.
 *
 * A warning stays open until its member presses "I understand". The user
 * meta `buddy_extras_warning_open` holds the id of the oldest open one, so a
 * page knows without a query that there is something to show; members answer
 * them one by one, oldest first.
 *
 * @package Buddy_Extras
 * @since 1.7.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * User meta with the id of the oldest open warning.
 */
const BUDDY_EXTRAS_WARNING_META = 'buddy_extras_warning_open';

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
function buddy_extras_acknowledge_warning( $user_id ) {
	$user_id = (int) $user_id;
	$id      = (int) get_user_meta( $user_id, BUDDY_EXTRAS_WARNING_META, true );
	$seen    = $id > 0 && Buddy_Extras_Member_Actions::see( $id );
	buddy_extras_sync_open_warning( $user_id );

	return $seen ? true : new WP_Error( 'buddy_extras_no_warning', __( 'There is no warning to answer.', 'buddy-extras' ) );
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
function buddy_extras_sync_open_warning( $user_id ) {
	$id = Buddy_Extras_Member_Actions::oldest_open_warning( $user_id );
	if ( $id > 0 ) {
		update_user_meta( $user_id, BUDDY_EXTRAS_WARNING_META, $id );
	} else {
		delete_user_meta( $user_id, BUDDY_EXTRAS_WARNING_META );
	}
}
