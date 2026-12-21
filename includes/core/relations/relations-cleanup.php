<?php
/**
 * Relations: rows never outlive the member or the activity item they are
 * about.
 *
 * - A deleted member: every row they made, in both tables, and every member
 *   relation pointing at them (someone following them). On multisite only
 *   when the member is deleted from the network, not when removed from one
 *   site: the tables are network-wide.
 * - Deleted activity items and comments: their content rows
 *   (bp_activity_deleted_activities lists the comments BuddyPress deleted
 *   with an item, and a deleted comment's replies).
 *
 * Deleting a site touches nothing (the tables belong to the network).
 *
 * @package Buddy_Extras
 * @since 1.5.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'deleted_user', 'buddy_extras_relations_user_deleted', 10, 1 );
add_action( 'bp_activity_deleted_activities', 'buddy_extras_relations_activities_deleted' );

/**
 * Removes a deleted member's rows.
 *
 * @since 1.5.0
 *
 * @param int $user_id User id.
 */
function buddy_extras_relations_user_deleted( $user_id ) {
	global $wpdb;

	$user_id = (int) $user_id;
	if ( $user_id <= 0 || ! Buddy_Extras_Relations_Schema::ready() ) {
		return;
	}

	// On multisite, wp_delete_user() only removes the member from one site and
	// fires this too: their account, and their relations, stay.
	if ( is_multisite() ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Must see the users table, not a cached user.
		if ( $wpdb->get_var( $wpdb->prepare( 'SELECT ID FROM %i WHERE ID = %d', $wpdb->users, $user_id ) ) ) {
			return;
		}
	}

	Buddy_Extras_Relations::delete_member_rows( $user_id );
}

/**
 * Removes the content rows of deleted activity items and comments.
 *
 * @since 1.5.0
 *
 * @param int[] $activity_ids Deleted activity ids (items and comments).
 */
function buddy_extras_relations_activities_deleted( $activity_ids ) {
	if ( ! Buddy_Extras_Relations_Schema::ready() ) {
		return;
	}

	Buddy_Extras_Relations::delete_object_rows( array( 'activity', 'activity_comment' ), (array) $activity_ids );
}
