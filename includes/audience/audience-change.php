<?php
/**
 * Post Audience: changing the audience of a post that exists, with
 * everything that hangs on it (docs/features/audience.md, "Changing").
 *
 * @package CommunityKit
 * @since 1.6.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Changes who can see a post.
 *
 * Writes the level and hide_sitewide of the post and its replies, forgets
 * the caches, cleans the copies (the author's latest update, unread notices
 * and mention counts of members who may no longer see it) and fires
 * communitykit_activity_audience_changed. Nothing else may write the level
 * of an existing post.
 *
 * @since 1.6.0
 *
 * @param int                  $activity_id Post. A reply is refused: it follows its post.
 * @param string               $level       New level.
 * @param array<string, mixed> $args {
 *     Optional.
 *
 *     @type int  $user_id Who changes it. Default the current user.
 *     @type bool $force   For moderators and code: skips whose post it is and the rules of communitykit_activity_audience_change_rules(). The caller checks the permission. Default false.
 * }
 * @return true|WP_Error The error's message is for the member; its data holds a `status` for REST.
 */
function communitykit_change_activity_audience( $activity_id, $level, $args = array() ) {
	$force   = ! empty( $args['force'] );
	$user_id = isset( $args['user_id'] ) ? (int) $args['user_id'] : (int) get_current_user_id();
	$checked = communitykit_activity_audience_check_change( $activity_id, $level, $user_id, $force );
	if ( is_wp_error( $checked ) ) {
		return $checked;
	}

	return communitykit_activity_audience_write( CommunityKit_Activity_Audience_Column::row( $activity_id ), $level );
}

/**
 * The audience a post has, or for a post that waits for a moderator the one
 * its author chose for later: what the author's own lists of choices show as
 * the present one. Who sees the post now is asked with
 * communitykit_get_activity_audience() and communitykit_user_can_see_activity().
 *
 * @since 1.7.0
 *
 * @param object $row Row of a post.
 * @return string Level.
 */
function communitykit_activity_audience_chosen( $row ) {
	return CommunityKit_Activity_Audience_Column::is_waiting( $row ) ? communitykit_waiting_audience( (int) $row->id ) : CommunityKit_Activity_Audience_Column::level( $row );
}

/**
 * Whether a change is allowed, without making it (the REST API asks before
 * BuddyPress saves the rest of the request).
 *
 * @since 1.6.0
 *
 * @param int   $activity_id Post.
 * @param mixed $level       New level.
 * @param int   $user_id     Who changes it.
 * @param bool  $force       See communitykit_change_activity_audience().
 * @return true|WP_Error
 */
function communitykit_activity_audience_check_change( $activity_id, $level, $user_id, $force = false ) {
	$row = communitykit_activity_audience_enforced() ? CommunityKit_Activity_Audience_Column::row( (int) $activity_id ) : null;
	if ( ! $row ) {
		return new WP_Error( 'communitykit_audience_missing', __( 'This post does not exist.', 'communitykit-for-buddypress' ), array( 'status' => 404 ) );
	}
	if ( 'activity_comment' === $row->type ) {
		return new WP_Error( 'communitykit_audience_reply', __( 'A reply can be seen by the people who can see its post.', 'communitykit-for-buddypress' ), array( 'status' => 400 ) );
	}
	if ( ! is_string( $level ) || ! in_array( $level, communitykit_visibility_levels( 'activity' ), true ) ) {
		return new WP_Error( 'communitykit_audience_unknown', __( 'This is not one of the choices.', 'communitykit-for-buddypress' ), array( 'status' => 400 ) );
	}
	if ( $force ) {
		return true;
	}

	if ( $user_id <= 0 || (int) $row->user_id !== $user_id ) {
		return new WP_Error( 'communitykit_audience_not_yours', __( 'Only the author can change who can see a post.', 'communitykit-for-buddypress' ), array( 'status' => 403 ) );
	}
	if ( communitykit_activity_audience_chosen( $row ) === $level ) {
		return true;
	}
	if ( ! communitykit_is_module_active( 'audience' ) ) {
		return new WP_Error( 'communitykit_audience_off', __( 'You cannot change who can see a post on this site.', 'communitykit-for-buddypress' ), array( 'status' => 403 ) );
	}
	$rules = communitykit_activity_audience_change_rules( (int) $row->id, $user_id );
	if ( ! isset( $rules[ $level ] ) ) {
		return new WP_Error( 'communitykit_audience_not_here', __( 'This choice does not exist for this post.', 'communitykit-for-buddypress' ), array( 'status' => 400 ) );
	}
	if ( ! $rules[ $level ]['allowed'] ) {
		return new WP_Error( 'communitykit_audience_replies', $rules[ $level ]['reason'], array( 'status' => 403 ) );
	}

	return true;
}

/**
 * Makes a change that was checked. A post that waits for a moderator goes on
 * waiting: the new level is kept for when it is approved, whoever makes the
 * change. Replies that wait keep waiting too. Running it again with the same level
 * repairs what is out of step (replies written while the plugin was off).
 *
 * @since 1.6.0
 * @access private
 *
 * @param object $row   Row of the post.
 * @param string $level New level.
 * @return true|WP_Error
 */
function communitykit_activity_audience_write( $row, $level ) {
	global $wpdb;

	if ( CommunityKit_Activity_Audience_Column::is_waiting( $row ) ) {
		communitykit_waiting_set_audience( (int) $row->id, $level );

		return true;
	}

	$id      = (int) $row->id;
	$old     = CommunityKit_Activity_Audience_Column::level( $row );
	$limited = 'public' !== $level;
	$table   = CommunityKit_Activity_Audience_Column::table();
	$failed  = new WP_Error( 'communitykit_audience_not_saved', __( 'Your change could not be saved. Please try again.', 'communitykit-for-buddypress' ), array( 'status' => 500 ) );

	if ( $limited ) {
		// Before the first write, so no request in between loads without the checks.
		communitykit_activity_audience_update_state( array( 'limited' => true ) );
	}

	// Replies that do not carry the level were written while the plugin was
	// off: note under what, before the next statement makes them all alike.
	if ( 'public' !== $old ) {
		foreach ( communitykit_activity_audience_replies( $row ) as $reply_id => $reply ) {
			if ( 'public' !== $reply['written'] && '' === (string) bp_activity_get_meta( $reply_id, COMMUNITYKIT_AUDIENCE_WRITTEN_META ) ) {
				bp_activity_update_meta( $reply_id, COMMUNITYKIT_AUDIENCE_WRITTEN_META, $reply['written'] );
			}
		}
	}

	// hide_sitewide: 1 on a limited post; back to what it was, or to what the
	// group is now, on one for everyone.
	$hidden = $limited ? 1 : (int) $row->hide_sitewide;
	if ( $limited && 'public' === $old && (int) $row->hide_sitewide ) {
		bp_activity_update_meta( $id, COMMUNITYKIT_AUDIENCE_HIDDEN_META, '1' );
	} elseif ( ! $limited && 'public' !== $old ) {
		$hidden = bp_activity_get_meta( $id, COMMUNITYKIT_AUDIENCE_HIDDEN_META ) || communitykit_activity_audience_in_closed_group( $row ) ? 1 : 0;
	}

	// Smaller: the replies first, so none is ever wider than its post; bigger: the post first.
	// phpcs:disable WordPress.DB.DirectDatabaseQuery -- BuddyPress has no function for its column or for many rows at once; the caches are cleared below.
	$post_sql    = $wpdb->prepare( 'UPDATE %i SET privacy = %s, hide_sitewide = %d WHERE id = %d', $table, $level, $hidden, $id );
	$replies_sql = $wpdb->prepare( "UPDATE %i SET privacy = %s, hide_sitewide = %d WHERE type = 'activity_comment' AND item_id = %d AND privacy <> %s", $table, $level, $hidden, $id, CommunityKit_Activity_Audience_Column::WAITING );
	foreach ( $limited ? array( $replies_sql, $post_sql ) : array( $post_sql, $replies_sql ) as $sql ) {
		if ( false === $wpdb->query( $sql ) ) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Prepared above.
			communitykit_activity_audience_forget( $id );
			return $failed;
		}
	}
	// phpcs:enable

	if ( ! $limited ) {
		bp_activity_delete_meta( $id, COMMUNITYKIT_AUDIENCE_HIDDEN_META );
	}

	communitykit_activity_audience_forget( $id );

	if ( $level !== $old ) {
		communitykit_audience_clean_copies( $id, $level );

		/**
		 * Fires when a new post gets an audience that is not everyone, and
		 * at every change of one. The level, the replies and the caches are
		 * done; a module drops here what it keeps about the post (a ranking,
		 * a site-wide pin, a cover picture).
		 *
		 * @since 1.6.0
		 *
		 * @param int    $activity_id Post.
		 * @param string $new         New level.
		 * @param string $old         Old level ('public' for a new post).
		 */
		do_action( 'communitykit_activity_audience_changed', $id, $level, $old );
	}

	return true;
}

/**
 * Whether a post is in a group that is not public now (or is gone).
 *
 * @since 1.6.0
 *
 * @param object $row Row or activity object.
 * @return bool
 */
function communitykit_activity_audience_in_closed_group( $row ) {
	if ( 'groups' !== $row->component ) {
		return false;
	}
	$group = bp_is_active( 'groups' ) ? groups_get_group( (int) $row->item_id ) : null;

	return ! $group || empty( $group->id ) || 'public' !== $group->status;
}

/**
 * Forgets every cached copy of a post, its replies and the lists they are
 * in. BuddyPress does this itself only when it writes.
 *
 * @since 1.6.0
 *
 * @param int $activity_id Post.
 */
function communitykit_activity_audience_forget( $activity_id ) {
	global $wpdb;

	$ids   = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM %i WHERE type = 'activity_comment' AND item_id = %d", CommunityKit_Activity_Audience_Column::table(), $activity_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The present replies, to clear their caches.
	$ids[] = $activity_id;
	foreach ( $ids as $id ) {
		wp_cache_delete( (int) $id, 'bp_activity' );
	}
	wp_cache_delete( $activity_id, 'bp_activity_comments' );
	wp_cache_delete( 'bp_activity_sitewide_front', 'bp' );
	bp_activity_reset_cache_incrementor();
}
