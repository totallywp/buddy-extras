<?php
/**
 * Following: the data and the public API.
 *
 * A follow is a `follow` member relation (includes/core/relations/):
 * user_id = the follower, target_id = the member followed. One-way, no
 * approval, independent of friendships.
 *
 * Loaded whenever BuddyPress is active (the relation type, the gate, the
 * block side effect and the stored totals must hold while the module is
 * off too, and other modules may read follows); the write functions refuse
 * while the module is not active.
 *
 * Stored totals: user meta `communitykit_following_count` and
 * `communitykit_followers_count`, like BuddyPress's `total_friend_count`,
 * so a profile's counts cost no query (BuddyPress loads the displayed
 * member's meta anyway). They are a cache: missing, they are counted again;
 * bulk deletes (a deleted member, a personal data erasure) delete them for
 * everyone, one query, and they are counted again when next shown.
 *
 * @package CommunityKit
 * @since 1.5.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The relation type.
 */
const COMMUNITYKIT_FOLLOWING_TYPE = 'follow';

/**
 * User meta: how many members the member follows (a cache, see above).
 */
const COMMUNITYKIT_FOLLOWING_COUNT_META = 'communitykit_following_count';

/**
 * User meta: how many members follow the member (a cache, see above).
 */
const COMMUNITYKIT_FOLLOWERS_COUNT_META = 'communitykit_followers_count';

/**
 * Registers the relation type and the hooks that apply whether or not the
 * module is on. Called on bp_include.
 *
 * @since 1.5.0
 */
function communitykit_following_load_always() {
	static $done = false;
	if ( $done ) {
		return;
	}
	$done = true;

	if ( function_exists( 'communitykit_register_relation_type' ) && ! communitykit_get_relation_type( 'member', COMMUNITYKIT_FOLLOWING_TYPE ) ) {
		communitykit_register_relation_type( 'member', COMMUNITYKIT_FOLLOWING_TYPE, array( 'label' => 'communitykit_following_relation_label' ) );
	}

	add_filter( 'communitykit_member_relation_allowed', 'communitykit_following_relation_allowed', 10, 5 );
	add_action( 'communitykit_member_relation_added', 'communitykit_following_relation_added', 10, 3 );
	add_action( 'communitykit_member_relation_removed', 'communitykit_following_relation_removed', 10, 3 );
	add_action( 'communitykit_relations_deleted', 'communitykit_following_relations_deleted', 10, 2 );

	communitykit_following_register_notification();
}

/**
 * The relation type's name in the personal data export.
 *
 * @since 1.5.0
 *
 * @return string
 */
function communitykit_following_relation_label() {
	return __( 'Members you follow', 'communitykit-for-buddypress' );
}

/**
 * Whether the module is active.
 *
 * @since 1.5.0
 *
 * @return bool
 */
function communitykit_following_active() {
	return function_exists( 'communitykit_is_module_active' ) && communitykit_is_module_active( 'following' ) && function_exists( 'communitykit_member_relation_add' );
}

/**
 * Whether a member may follow another: both exist, they differ, and the
 * gate (communitykit_can_interact(), context `follow`: no block either
 * way) allows it.
 *
 * @since 1.5.0
 *
 * @param int $follower_id Member who would follow.
 * @param int $followed_id Member to follow.
 * @return bool
 */
function communitykit_following_can_follow( $follower_id, $followed_id ) {
	$follower_id = (int) $follower_id;
	$followed_id = (int) $followed_id;

	if ( $follower_id <= 0 || $followed_id <= 0 || $follower_id === $followed_id ) {
		return false;
	}
	if ( ! get_userdata( $follower_id ) || ! get_userdata( $followed_id ) ) {
		return false;
	}
	if ( function_exists( 'bp_is_user_spammer' ) && ( bp_is_user_spammer( $followed_id ) || bp_is_user_spammer( $follower_id ) ) ) {
		return false;
	}
	if ( function_exists( 'communitykit_can_interact' ) && ! communitykit_can_interact( $follower_id, $followed_id, 'follow' ) ) {
		return false;
	}

	/**
	 * Filters whether a member may follow another.
	 *
	 * @since 1.5.0
	 *
	 * @param bool $can         Whether they may.
	 * @param int  $follower_id Follower.
	 * @param int  $followed_id Member to follow.
	 */
	return (bool) apply_filters( 'communitykit_following_can_follow', true, $follower_id, $followed_id );
}

/**
 * Whether one member follows another.
 *
 * @since 1.5.0
 *
 * @param int $follower_id Follower.
 * @param int $followed_id Member followed.
 * @return bool
 */
function communitykit_following_is_following( $follower_id, $followed_id ) {
	if ( ! function_exists( 'communitykit_member_relation_exists' ) || (int) $follower_id <= 0 || (int) $followed_id <= 0 ) {
		return false;
	}

	return communitykit_member_relation_exists( (int) $follower_id, (int) $followed_id, COMMUNITYKIT_FOLLOWING_TYPE );
}

/**
 * Follows a member. Refused (false) while the module is off, for oneself,
 * for a member who does not exist and across a block. Following someone
 * already followed is true and changes nothing (no second notification).
 *
 * Checks no capability or nonce: the caller does.
 *
 * @since 1.5.0
 *
 * @param int $follower_id Follower.
 * @param int $followed_id Member to follow.
 * @return bool Whether the follower follows the member afterwards.
 */
function communitykit_following_follow( $follower_id, $followed_id ) {
	if ( ! communitykit_following_active() || ! communitykit_following_can_follow( $follower_id, $followed_id ) ) {
		return false;
	}

	return communitykit_member_relation_add( (int) $follower_id, (int) $followed_id, COMMUNITYKIT_FOLLOWING_TYPE );
}

/**
 * Stops following a member. Works across a block (a block removes follows
 * anyway).
 *
 * @since 1.5.0
 *
 * @param int $follower_id Follower.
 * @param int $followed_id Member followed.
 * @return bool Whether the follower no longer follows the member afterwards
 *              (false only when refused: the module is off).
 */
function communitykit_following_unfollow( $follower_id, $followed_id ) {
	if ( ! communitykit_following_active() ) {
		return false;
	}

	return communitykit_member_relation_remove( (int) $follower_id, (int) $followed_id, COMMUNITYKIT_FOLLOWING_TYPE );
}

/**
 * Members a viewer must not see in people lists: blocks either way (not
 * mutes), as the visibility layer's people lists do. Nobody for moderators
 * and logged-out visitors (the layer answers that).
 *
 * @since 1.5.0
 *
 * @param int|null $viewer_id Viewer; null for the current member.
 * @return int[]
 */
function communitykit_following_hidden_ids( $viewer_id = null ) {
	$viewer_id = null === $viewer_id ? get_current_user_id() : (int) $viewer_id;
	if ( $viewer_id <= 0 || ! function_exists( 'communitykit_hidden_member_ids' ) ) {
		return array();
	}

	return array_map( 'intval', (array) communitykit_hidden_member_ids( $viewer_id, array( 'mutes' => false ) ) );
}

/**
 * The members a member follows, newest follow first, without those the
 * viewer may not see.
 *
 * @since 1.5.0
 *
 * @param int   $user_id Member.
 * @param array $args    `viewer_id` (default the current member; false for
 *                       nobody hidden), `per_page` (0 = all, default),
 *                       `page`.
 * @return int[]
 */
function communitykit_following_get_following( $user_id, $args = array() ) {
	return communitykit_following_list( $user_id, 'to', $args );
}

/**
 * The members who follow a member, newest first, without those the viewer
 * may not see.
 *
 * @since 1.5.0
 *
 * @param int   $user_id Member.
 * @param array $args    See communitykit_following_get_following().
 * @return int[]
 */
function communitykit_following_get_followers( $user_id, $args = array() ) {
	return communitykit_following_list( $user_id, 'from', $args );
}

/**
 * A list of either direction.
 *
 * @since 1.5.0
 * @access private
 *
 * @param int    $user_id   Member.
 * @param string $direction 'to' (whom they follow) or 'from' (their followers).
 * @param array  $args      See communitykit_following_get_following().
 * @return int[]
 */
function communitykit_following_list( $user_id, $direction, $args ) {
	$args = wp_parse_args(
		$args,
		array(
			'viewer_id' => null,
			'per_page'  => 0,
			'page'      => 1,
		)
	);

	if ( (int) $user_id <= 0 || ! function_exists( 'communitykit_member_relation_ids' ) ) {
		return array();
	}

	$hidden   = false === $args['viewer_id'] ? array() : communitykit_following_hidden_ids( $args['viewer_id'] );
	$per_page = max( 0, (int) $args['per_page'] );
	$page     = max( 1, (int) $args['page'] );

	if ( ! $hidden ) {
		return array_map(
			'intval',
			communitykit_member_relation_ids(
				(int) $user_id,
				COMMUNITYKIT_FOLLOWING_TYPE,
				$direction,
				array(
					'per_page' => $per_page,
					'page'     => $page,
				)
			)
		);
	}

	$ids = array_values( array_diff( array_map( 'intval', communitykit_member_relation_ids( (int) $user_id, COMMUNITYKIT_FOLLOWING_TYPE, $direction, array( 'per_page' => 0 ) ) ), $hidden ) );

	return $per_page > 0 ? array_slice( $ids, ( $page - 1 ) * $per_page, $per_page ) : $ids;
}

/**
 * How many members a member follows (`following`) or how many follow them
 * (`followers`), as a viewer sees it: the stored total less the members
 * hidden from the viewer. Costs no query while the total is stored and
 * nobody is hidden from the viewer (the usual case).
 *
 * @since 1.5.0
 *
 * @param int      $user_id   Member.
 * @param string   $which     'followers' or 'following'.
 * @param int|false|null $viewer_id Viewer (null: the current member; false: the plain total).
 * @return int
 */
function communitykit_following_count( $user_id, $which = 'followers', $viewer_id = null ) {
	$user_id = (int) $user_id;
	if ( $user_id <= 0 ) {
		return 0;
	}

	$total = communitykit_following_stored_count( $user_id, $which );
	if ( 0 === $total || false === $viewer_id ) {
		return $total;
	}

	$hidden = communitykit_following_hidden_ids( $viewer_id );
	foreach ( $hidden as $hidden_id ) {
		$exists = 'followers' === $which
			? communitykit_following_is_following( $hidden_id, $user_id )
			: communitykit_following_is_following( $user_id, $hidden_id );
		if ( $exists ) {
			--$total;
		}
	}

	return max( 0, $total );
}

/**
 * The stored total (user meta), counted and stored when missing.
 *
 * @since 1.5.0
 *
 * @param int    $user_id Member.
 * @param string $which   'followers' or 'following'.
 * @return int
 */
function communitykit_following_stored_count( $user_id, $which ) {
	$key    = 'following' === $which ? COMMUNITYKIT_FOLLOWING_COUNT_META : COMMUNITYKIT_FOLLOWERS_COUNT_META;
	$stored = get_user_meta( (int) $user_id, $key, true );

	if ( '' !== $stored && is_numeric( $stored ) ) {
		return max( 0, (int) $stored );
	}

	return communitykit_following_recount( $user_id, $which );
}

/**
 * Counts a member's total again and stores it.
 *
 * @since 1.5.0
 *
 * @param int    $user_id Member.
 * @param string $which   'followers' or 'following'.
 * @return int
 */
function communitykit_following_recount( $user_id, $which ) {
	if ( ! function_exists( 'communitykit_member_relation_count' ) || ! get_userdata( (int) $user_id ) ) {
		return 0;
	}

	$key   = 'following' === $which ? COMMUNITYKIT_FOLLOWING_COUNT_META : COMMUNITYKIT_FOLLOWERS_COUNT_META;
	$count = (int) communitykit_member_relation_count( (int) $user_id, COMMUNITYKIT_FOLLOWING_TYPE, 'following' === $which ? 'to' : 'from' );
	update_user_meta( (int) $user_id, $key, $count );

	return $count;
}

/**
 * Refuses a new follow the gate does not allow (also when another module
 * writes the relation directly).
 *
 * @since 1.5.0
 *
 * @param bool   $allowed   Allowed so far.
 * @param int    $user_id   Follower.
 * @param int    $target_id Member followed.
 * @param string $type      Relation type.
 * @param string $action    'add' or 'remove'.
 * @return bool
 */
function communitykit_following_relation_allowed( $allowed, $user_id, $target_id, $type, $action ) {
	if ( ! $allowed || COMMUNITYKIT_FOLLOWING_TYPE !== $type || 'add' !== $action ) {
		return $allowed;
	}

	return communitykit_following_can_follow( $user_id, $target_id );
}

/**
 * After a new relation: a follow updates both totals and notifies the
 * member followed; a block ends the follows between the two members, both
 * ways.
 *
 * @since 1.5.0
 *
 * @param int    $user_id   Who.
 * @param int    $target_id Whom.
 * @param string $type      Relation type.
 */
function communitykit_following_relation_added( $user_id, $target_id, $type ) {
	$user_id   = (int) $user_id;
	$target_id = (int) $target_id;

	if ( COMMUNITYKIT_FOLLOWING_TYPE === $type ) {
		communitykit_following_recount( $user_id, 'following' );
		communitykit_following_recount( $target_id, 'followers' );
		communitykit_following_notify( $user_id, $target_id );
		return;
	}

	if ( 'block' === $type && function_exists( 'communitykit_member_relation_remove' ) ) {
		// Straight through the relations API: this holds while the module is off too.
		communitykit_member_relation_remove( $user_id, $target_id, COMMUNITYKIT_FOLLOWING_TYPE );
		communitykit_member_relation_remove( $target_id, $user_id, COMMUNITYKIT_FOLLOWING_TYPE );
	}
}

/**
 * After a follow ends: both totals, and the notification goes.
 *
 * @since 1.5.0
 *
 * @param int    $user_id   Follower.
 * @param int    $target_id Member followed.
 * @param string $type      Relation type.
 */
function communitykit_following_relation_removed( $user_id, $target_id, $type ) {
	if ( COMMUNITYKIT_FOLLOWING_TYPE !== $type ) {
		return;
	}

	communitykit_following_recount( (int) $user_id, 'following' );
	communitykit_following_recount( (int) $target_id, 'followers' );
	communitykit_following_unnotify( (int) $user_id, (int) $target_id );
}

/**
 * After a bulk delete of a member's relations (the member was deleted, or
 * their personal data erased): the totals of the members they followed or
 * were followed by are stale, and who they were is gone, so every stored
 * total goes (one query) and is counted again when next shown. Their
 * notifications as a follower go too.
 *
 * @since 1.5.0
 *
 * @param string $what 'user_id' or 'object_id'.
 * @param int[]  $ids  Member ids for 'user_id'.
 */
function communitykit_following_relations_deleted( $what, $ids = array() ) {
	if ( 'user_id' !== $what ) {
		return;
	}

	delete_metadata( 'user', 0, COMMUNITYKIT_FOLLOWING_COUNT_META, '', true );
	delete_metadata( 'user', 0, COMMUNITYKIT_FOLLOWERS_COUNT_META, '', true );

	if ( function_exists( 'communitykit_notification_delete' ) ) {
		foreach ( (array) $ids as $id ) {
			communitykit_notification_delete( 'follow', array( 'actor_id' => (int) $id ) );
		}
	}
}
