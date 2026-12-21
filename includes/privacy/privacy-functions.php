<?php
/**
 * Block and Mute: the member-facing API (who may block or mute whom, making
 * and undoing a block or a mute) and what a block undoes between the two
 * members. Loaded whenever BuddyPress is active; hooks nothing at load.
 *
 * The rows are member relations of type block and mute (Relations layer);
 * what they mean is answered by the gates of the Visibility layer
 * (includes/core/visibility/visibility-gates.php). Notes:
 * docs/features/privacy.md.
 *
 * @package Buddy_Extras
 * @since 1.5.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * While the module is off, the gates read no block or mute: the rows are
 * kept and apply again once it is on. Other sources plugged into the same
 * filter later (a suspension) are left alone.
 *
 * @since 1.5.0
 *
 * @param array<string, int[]> $relations blocks, blocked_by, mutes.
 * @return array<string, int[]>
 */
function buddy_extras_privacy_relations_off( $relations ) {
	if ( buddy_extras_is_module_active( 'privacy' ) ) {
		return $relations;
	}
	$relations['blocks']     = array();
	$relations['blocked_by'] = array();
	$relations['mutes']      = array();

	return $relations;
}

/**
 * Whether members are offered "Mute" (setting privacy_mute).
 *
 * @since 1.5.0
 *
 * @return bool
 */
function buddy_extras_privacy_mute_offered() {
	return (bool) buddy_extras_get_setting( 'privacy_mute' );
}

/**
 * Whether a member may block or mute another: both exist, they differ, and
 * neither is a moderator (moderators can be neither blocked nor muted, and
 * a moderator's own block would not be enforced, see the gates).
 *
 * @since 1.5.0
 *
 * @param int    $user_id   Who.
 * @param int    $target_id Whom.
 * @param string $type      block or mute.
 * @return bool
 */
function buddy_extras_privacy_can( $user_id, $target_id, $type = 'block' ) {
	$user_id   = (int) $user_id;
	$target_id = (int) $target_id;
	$can       = $user_id > 0 && $target_id > 0 && $user_id !== $target_id
		&& get_userdata( $user_id ) && get_userdata( $target_id )
		&& ! buddy_extras_visibility_is_moderator( $user_id ) && ! buddy_extras_visibility_is_moderator( $target_id )
		&& ( 'block' === $type || ( 'mute' === $type && buddy_extras_privacy_mute_offered() ) );

	/**
	 * Filters whether a member may block or mute another.
	 *
	 * @since 1.5.0
	 *
	 * @param bool   $can       Whether they may.
	 * @param int    $user_id   Who.
	 * @param int    $target_id Whom.
	 * @param string $type      block or mute.
	 */
	return (bool) apply_filters( 'buddy_extras_privacy_can', $can, $user_id, $target_id, $type );
}

/**
 * Whether $user_id blocks (or mutes) $target_id: their own row, one way.
 *
 * @since 1.5.0
 *
 * @param int    $user_id   Who.
 * @param int    $target_id Whom.
 * @param string $type      block or mute.
 * @return bool
 */
function buddy_extras_privacy_has( $user_id, $target_id, $type = 'block' ) {
	if ( ! function_exists( 'buddy_extras_member_relation_exists' ) || ! in_array( $type, array( 'block', 'mute' ), true ) ) {
		return false;
	}

	return buddy_extras_member_relation_exists( (int) $user_id, (int) $target_id, $type );
}

/**
 * Blocks or mutes a member. A block also ends what the two share (see
 * buddy_extras_privacy_after_block()).
 *
 * @since 1.5.0
 *
 * @param int    $user_id   Who.
 * @param int    $target_id Whom.
 * @param string $type      block or mute.
 * @return bool Whether the relation exists now.
 */
function buddy_extras_privacy_add( $user_id, $target_id, $type = 'block' ) {
	if ( ! buddy_extras_privacy_can( $user_id, $target_id, $type ) || ! function_exists( 'buddy_extras_member_relation_add' ) ) {
		return false;
	}

	$done = buddy_extras_member_relation_add( (int) $user_id, (int) $target_id, $type );
	if ( $done && 'block' === $type ) {
		buddy_extras_privacy_after_block( (int) $user_id, (int) $target_id );
	}

	return $done;
}

/**
 * Unblocks or unmutes a member. Restores nothing a block ended.
 *
 * @since 1.5.0
 *
 * @param int    $user_id   Who.
 * @param int    $target_id Whom.
 * @param string $type      block or mute.
 * @return bool Whether the relation is gone now.
 */
function buddy_extras_privacy_remove( $user_id, $target_id, $type = 'block' ) {
	if ( ! function_exists( 'buddy_extras_member_relation_remove' ) || ! in_array( $type, array( 'block', 'mute' ), true ) ) {
		return false;
	}

	return buddy_extras_member_relation_remove( (int) $user_id, (int) $target_id, $type );
}

/**
 * What a block ends between two members, both ways: their friendship (also
 * a pending request), follows (when a follow type is registered) and
 * pending group invitations from one to the other. Nothing either member
 * posted is deleted.
 *
 * @since 1.5.0
 *
 * @param int $user_id   Who blocked.
 * @param int $target_id Whom.
 */
function buddy_extras_privacy_after_block( $user_id, $target_id ) {
	if ( bp_is_active( 'friends' ) && BP_Friends_Friendship::get_friendship_id( $user_id, $target_id ) ) {
		friends_remove_friend( $user_id, $target_id );
	}

	if ( function_exists( 'buddy_extras_get_relation_type' ) && buddy_extras_get_relation_type( 'member', 'follow' ) ) {
		buddy_extras_member_relation_remove( $user_id, $target_id, 'follow' );
		buddy_extras_member_relation_remove( $target_id, $user_id, 'follow' );
	}

	if ( bp_is_active( 'groups' ) && function_exists( 'groups_get_invites' ) ) {
		foreach ( array( array( $user_id, $target_id ), array( $target_id, $user_id ) ) as $pair ) {
			$invites = groups_get_invites(
				array(
					'inviter_id'  => $pair[0],
					'user_id'     => $pair[1],
					'invite_sent' => 'all',
				)
			);
			foreach ( (array) $invites as $invite ) {
				groups_uninvite_user( $pair[1], (int) $invite->item_id, $pair[0] );
			}
		}
	}

	// Notifications either got from the other would keep showing their name.
	if ( bp_is_active( 'notifications' ) && function_exists( 'buddy_extras_privacy_notification_actor' ) ) {
		foreach ( array( array( $user_id, $target_id ), array( $target_id, $user_id ) ) as $pair ) {
			$notifications = BP_Notifications_Notification::get( array( 'user_id' => $pair[0] ) );
			foreach ( (array) $notifications as $notification ) {
				if ( buddy_extras_privacy_notification_actor( $notification ) === $pair[1] ) {
					BP_Notifications_Notification::delete( array( 'id' => (int) $notification->id ) );
				}
			}
		}
	}

	/**
	 * Fires after a block ended what two members shared.
	 *
	 * @since 1.5.0
	 *
	 * @param int $user_id   Who blocked.
	 * @param int $target_id Whom.
	 */
	do_action( 'buddy_extras_privacy_blocked', $user_id, $target_id );
}

/**
 * The members a member blocks or mutes, newest first.
 *
 * @since 1.5.0
 *
 * @param int    $user_id Member.
 * @param string $type    block or mute.
 * @return int[]
 */
function buddy_extras_privacy_list( $user_id, $type = 'block' ) {
	if ( ! function_exists( 'buddy_extras_member_relation_ids' ) ) {
		return array();
	}

	return array_values( array_filter( array_map( 'intval', buddy_extras_member_relation_ids( (int) $user_id, $type, 'to', array( 'per_page' => 0 ) ) ), 'get_userdata' ) );
}
