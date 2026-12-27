<?php
/**
 * Safety: publishing what waits for a moderator.
 *
 * Making posts wait, and refusing them, is Posting Rules, a module of CommunityKit
 *  Pro. Approving is here, so that what members wrote never stays
 * hidden for want of Pro: Pro's queue approves one post at a time with
 * communitykit_approve_activity(), and Settings > CommunityKit > Tools has
 * "Publish all", which approves every post and reply that waits
 * (communitykit_publish_waiting()) while nothing holds new ones.
 *
 * Approving keeps the function names and hooks it had in Pro.
 *
 * @package CommunityKit
 * @since 4.0.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Activity meta of a post that was approved: when it was written (GMT, as
 * BuddyPress stores dates). Its date is the moment it was approved.
 */
const COMMUNITYKIT_WRITTEN_META = 'communitykit_written';

/**
 * The admin-post action of "Publish all".
 */
const COMMUNITYKIT_PUBLISH_WAITING_ACTION = 'communitykit_publish_waiting';

add_action( 'admin_post_communitykit_publish_waiting', 'communitykit_publish_waiting_form' );

/*
 * ---------------------------------------------------------------------------
 * Approving one
 * ---------------------------------------------------------------------------
 */

/**
 * Whether somebody may decide about what waits: a moderator, or code that
 * acts for nobody (0, while nobody is logged in: WP-CLI, cron).
 *
 * @since 1.7.0 In CommunityKit Pro.
 * @access private
 *
 * @param int $by Moderator, 0 for nobody.
 * @return true|WP_Error
 */
function communitykit_approval_may_decide( $by ) {
	if ( communitykit_member_is_moderator( $by ) || ( 0 === $by && 0 === get_current_user_id() && ( ( defined( 'WP_CLI' ) && WP_CLI ) || wp_doing_cron() ) ) ) {
		return true;
	}

	return new WP_Error( 'communitykit_act_cap', __( 'Sorry, you are not allowed to moderate.', 'communitykit-for-buddypress' ), array( 'status' => 403 ) );
}

/**
 * The answer to a second decision about the same post.
 *
 * @since 1.7.0 In CommunityKit Pro.
 * @access private
 *
 * @return WP_Error
 */
function communitykit_approval_decided() {
	return new WP_Error( 'communitykit_approval_decided', __( 'Somebody else already decided about this post.', 'communitykit-for-buddypress' ), array( 'status' => 409 ) );
}

/**
 * Approves a post or reply that waits: it appears for the people its author
 * chose, a post with the present moment as its date. Only then are the
 * members it mentions, the one who is answered and the members tagged in its
 * photos told, each once and as from the author.
 *
 * One conditional UPDATE decides: of two moderators (or two clicks) the
 * second changes no row and gets an error. BuddyPress's save() and its
 * "posted" actions do not run again.
 *
 * @since 1.7.0 In CommunityKit Pro.
 * @since 4.0.0 In CommunityKit, for "Publish all" on Tools.
 *
 * @param int      $activity_id Post or reply.
 * @param int|null $by          Moderator; null = the current user (0 from WP-CLI and cron).
 * @return true|WP_Error `communitykit_approval_decided` when it does not wait (any more).
 */
function communitykit_approve_activity( $activity_id, $by = null ) {
	global $wpdb;

	$id  = (int) $activity_id;
	$by  = null === $by ? get_current_user_id() : (int) $by;
	$may = communitykit_approval_may_decide( $by );
	if ( is_wp_error( $may ) ) {
		return $may;
	}

	wp_cache_delete( $id, 'bp_activity' );
	$row = CommunityKit_Activity_Audience_Column::row( $id );
	if ( ! $row ) {
		return new WP_Error( 'communitykit_approval_gone', __( 'This post does not exist any more.', 'communitykit-for-buddypress' ), array( 'status' => 404 ) );
	}
	if ( ! CommunityKit_Activity_Audience_Column::is_waiting( $row ) ) {
		return communitykit_approval_decided();
	}

	$details  = communitykit_waiting_details( $id );
	$is_reply = 'activity_comment' === $row->type;
	$written  = (string) $row->date_recorded;
	if ( $is_reply ) {
		// As its post is now, whatever it was when the reply was written.
		wp_cache_delete( (int) $row->item_id, 'bp_activity' );
		$post = CommunityKit_Activity_Audience_Column::row( (int) $row->item_id );
		if ( ! $post ) {
			return new WP_Error( 'communitykit_approval_gone', __( 'The post this reply belongs to does not exist any more.', 'communitykit-for-buddypress' ), array( 'status' => 404 ) );
		}
		if ( CommunityKit_Activity_Audience_Column::is_waiting( $post ) ) {
			return new WP_Error( 'communitykit_approval_post_waits', __( 'The post this reply belongs to is waiting for approval itself.', 'communitykit-for-buddypress' ), array( 'status' => 409 ) );
		}
		$level  = CommunityKit_Activity_Audience_Column::level( $post );
		$hidden = (int) $post->hide_sitewide;
		$date   = $written;
	} else {
		$level  = $details['audience'];
		$hidden = 'public' !== $level || $details['hidden'] || bp_activity_get_meta( $id, COMMUNITYKIT_AUDIENCE_HIDDEN_META ) || communitykit_activity_audience_in_closed_group( $row ) ? 1 : 0;
		// Hidden only because of a group that has become public meanwhile.
		if ( 'public' === $level && 'groups' === $row->component && ! communitykit_activity_audience_in_closed_group( $row ) ) {
			$hidden = 0;
		}
		$date = bp_core_current_time();
		// Kept for the limits on fast posting, before the date changes.
		bp_activity_update_meta( $id, COMMUNITYKIT_WRITTEN_META, $written );
	}

	$done = $wpdb->query( $wpdb->prepare( 'UPDATE %i SET privacy = %s, hide_sitewide = %d, date_recorded = %s WHERE id = %d AND privacy = %s AND is_spam = 0 AND NOT EXISTS ( SELECT 1 FROM %i bcx_ref WHERE bcx_ref.activity_id = %d AND bcx_ref.meta_key = %s )', CommunityKit_Activity_Audience_Column::table(), $level, $hidden, $date, $id, CommunityKit_Activity_Audience_Column::WAITING, CommunityKit_Activity_Audience_Column::table() . '_meta', $id, COMMUNITYKIT_REFUSED_META ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Only one of two decisions may change the row; the caches are cleared next.
	if ( ! $done ) {
		wp_cache_delete( $id, 'bp_activity' );

		return false === $done ? new WP_Error( 'communitykit_approval_not_saved', __( 'Your change could not be saved. Please try again.', 'communitykit-for-buddypress' ), array( 'status' => 500 ) ) : communitykit_approval_decided();
	}

	if ( 'public' === $level ) {
		bp_activity_delete_meta( $id, COMMUNITYKIT_AUDIENCE_HIDDEN_META );
	} elseif ( $is_reply && 'public' !== $details['audience'] ) {
		bp_activity_update_meta( $id, COMMUNITYKIT_AUDIENCE_WRITTEN_META, $details['audience'] );
	}
	bp_activity_delete_meta( $id, COMMUNITYKIT_WAITING_META );
	communitykit_activity_audience_forget( $is_reply ? (int) $row->item_id : $id );

	communitykit_moderation_log(
		'post_approved',
		array(
			'actor_id'    => $by,
			'user_id'     => (int) $row->user_id,
			'object_type' => $is_reply ? 'activity_comment' : 'activity',
			'object_id'   => $id,
		)
	);

	if ( ! $is_reply ) {
		communitykit_approval_release_post( $id, $details, $level );
	}
	communitykit_approval_release_mentions( $id );
	if ( $is_reply ) {
		communitykit_approval_release_reply( $id );
	}

	/**
	 * Fires after a post or reply was approved: it is visible, and everybody
	 * BuddyPress tells about it was told. Its author was not.
	 *
	 * @since 1.7.0 In CommunityKit Pro.
	 *
	 * @param int $activity_id Post or reply.
	 * @param int $by          Moderator, 0 for code that acts for nobody.
	 */
	do_action( 'communitykit_post_approved', $id, $by );

	return true;
}

/**
 * What a post does when it appears, besides telling members of mentions: its
 * poll, its author's latest update, its group, the tags in its photos, and
 * the modules that keep something about posts.
 *
 * @since 1.7.0 In CommunityKit Pro.
 * @access private
 *
 * @param int                  $id      Post.
 * @param array<string, mixed> $details What was kept while it waited.
 * @param string               $level   Its audience now.
 */
function communitykit_approval_release_post( $id, $details, $level ) {
	$row = CommunityKit_Activity_Audience_Column::row( $id );
	if ( ! $row ) {
		return;
	}

	if ( $details['poll'] && $details['written'] > 0 && function_exists( 'communitykit_polls_get' ) && function_exists( 'communitykit_polls_save' ) ) {
		$poll = communitykit_polls_get( $id );
		if ( $poll && $poll['closes'] > 0 ) {
			$poll['closes'] += max( 0, time() - $details['written'] );
			communitykit_polls_save( $id, $poll );
		}
	}

	if ( 'activity' === $row->component && 'activity_update' === $row->type && 'public' === $level ) {
		communitykit_audience_restore_latest_update( (int) $row->user_id );
	}
	if ( 'groups' === $row->component && bp_is_active( 'groups' ) ) {
		groups_update_groupmeta( (int) $row->item_id, 'last_activity', bp_core_current_time() );
	}

	/** This action is documented in includes/audience/audience-change.php */
	do_action( 'communitykit_activity_audience_changed', $id, $level, 'onlyme' );
}

/**
 * Tells the members a post or reply mentions, as BuddyPress does after
 * saving a new one: a notice, an email and the count, for those who may see
 * it. From its present text: what an edit took out is told to nobody.
 *
 * @since 1.7.0 In CommunityKit Pro.
 * @access private
 *
 * @param int $id Post or reply.
 */
function communitykit_approval_release_mentions( $id ) {
	$activity = new BP_Activity_Activity( $id );
	$found    = bp_activity_do_mentions() && ! empty( $activity->id ) ? bp_activity_find_mentions( stripslashes( (string) $activity->content ) ) : array();
	if ( ! $found || ! is_array( $found ) ) {
		return;
	}

	// BuddyPress keeps mention notices off after any save of an existing
	// item in the request (a blog comment copied for the reply before this one).
	$off = remove_filter( 'bp_activity_at_name_do_notifications', '__return_false' );
	foreach ( array_keys( $found ) as $member_id ) {
		if ( ! communitykit_user_can_see_activity( $id, (int) $member_id ) ) {
			continue;
		}
		/** This filter is documented in bp-activity/bp-activity-functions.php */
		if ( apply_filters( 'bp_activity_at_name_do_notifications', true, $found, (int) $member_id, $activity ) ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- BuddyPress's own filter, asked as BuddyPress asks it.
			bp_activity_at_message_notification( $id, (int) $member_id );
		}
		bp_activity_update_mention_count_for_user( (int) $member_id, $id );
	}
	if ( $off ) {
		add_filter( 'bp_activity_at_name_do_notifications', '__return_false' );
	}
}

/**
 * The two things BuddyPress does with a new reply, which were left out while
 * it waited (communitykit_approval_hush_reply()): telling who is answered,
 * and the copy among the comments of a blog post. Each only when BuddyPress
 * still does it itself on this site.
 *
 * @since 1.7.0 In CommunityKit Pro.
 * @access private
 *
 * @param int $id Reply.
 */
function communitykit_approval_release_reply( $id ) {
	$reply = new BP_Activity_Activity( $id );
	if ( empty( $reply->id ) ) {
		return;
	}
	$params = array(
		'id'                => false,
		'content'           => (string) $reply->content,
		'user_id'           => (int) $reply->user_id,
		'activity_id'       => (int) $reply->item_id,
		'parent_id'         => (int) $reply->secondary_item_id,
		'primary_link'      => (string) $reply->primary_link,
		'skip_notification' => false,
		'error_type'        => 'bool',
	);

	if ( has_action( 'bp_activity_comment_posted', 'bp_activity_new_comment_notification_helper' ) ) {
		bp_activity_new_comment_notification_helper( $id, $params );
	}
	// Last: it saves the reply once more, which turns mention notices off for
	// the rest of the request.
	if ( has_action( 'bp_activity_comment_posted', 'bp_blogs_sync_add_from_activity_comment' ) ) {
		$was_off = has_filter( 'bp_activity_at_name_do_notifications', '__return_false' );
		bp_blogs_sync_add_from_activity_comment( $id, $params, new BP_Activity_Activity( (int) $reply->item_id ) );
		if ( false === $was_off ) {
			remove_filter( 'bp_activity_at_name_do_notifications', '__return_false' );
		}
		wp_cache_delete( (int) $reply->item_id, 'bp_activity_comments' );
	}
}

/*
 * ---------------------------------------------------------------------------
 * Publish all
 * ---------------------------------------------------------------------------
 */

/**
 * The ids of what waits and was not refused, the oldest first: a post comes
 * before the replies to it. Refused posts stay for their authors.
 *
 * @since 4.0.0
 * @access private
 *
 * @param int $limit Most ids.
 * @return int[]
 */
function communitykit_publish_waiting_ids( $limit ) {
	global $wpdb;

	if ( ! function_exists( 'bp_is_active' ) || ! bp_is_active( 'activity' ) || ! communitykit_activity_audience_enforced() ) {
		return array();
	}

	$sql = $wpdb->prepare(
		'SELECT a.id FROM %i a WHERE a.privacy = %s AND a.is_spam = 0 AND NOT EXISTS ( SELECT 1 FROM %i m WHERE m.activity_id = a.id AND m.meta_key = %s ) ORDER BY a.id ASC LIMIT %d',
		CommunityKit_Activity_Audience_Column::table(),
		CommunityKit_Activity_Audience_Column::WAITING,
		CommunityKit_Activity_Audience_Column::table() . '_meta',
		COMMUNITYKIT_REFUSED_META,
		max( 1, (int) $limit )
	);

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- The rows of now, by the key on the column; nothing may answer from a cache while posts are published. $sql was prepared above.
	return array_map( 'intval', (array) $wpdb->get_col( $sql ) );
}

/**
 * Approves every post and reply that waits, the oldest first, each as a
 * moderator approves it: it appears for the people its author chose, and
 * the members it mentions are told. Stops after a few seconds, so that a
 * server that cuts PHP off never starts over; what is left is published by
 * the next run.
 *
 * @since 4.0.0
 *
 * @param int|null $by      Who publishes: an administrator; null = the current user, 0 = WP-CLI or cron.
 * @param int      $seconds Longest run.
 * @return array{published: int, failed: int, left: int}|WP_Error
 */
function communitykit_publish_waiting( $by = null, $seconds = 10 ) {
	$by  = null === $by ? get_current_user_id() : (int) $by;
	$may = communitykit_approval_may_decide( $by );
	if ( is_wp_error( $may ) ) {
		return $may;
	}

	$start  = microtime( true );
	$result = array(
		'published' => 0,
		'failed'    => 0,
		'left'      => 0,
	);
	$failed = array();
	do {
		$ids = array_diff( communitykit_publish_waiting_ids( 50 + count( $failed ) ), $failed );
		foreach ( $ids as $id ) {
			if ( microtime( true ) - $start > $seconds ) {
				break 2;
			}
			if ( true === communitykit_approve_activity( $id, $by ) ) {
				++$result['published'];
			} else {
				$failed[] = $id;
			}
		}
	} while ( $ids );

	$result['failed'] = count( $failed );
	$result['left']   = max( 0, count( communitykit_publish_waiting_ids( 1000 ) ) - $result['failed'] );

	return $result;
}

/**
 * Whether "Publish all" is offered: something waits, and nothing holds new
 * posts (with approval on, moderators decide in their queue).
 *
 * @since 4.0.0
 *
 * @return bool
 */
function communitykit_publish_waiting_offered() {
	return ! communitykit_approval_enabled() && communitykit_publish_waiting_ids( 1 );
}

/**
 * "Publish all" on Tools (admin-post): an administrator approves what waits.
 *
 * @since 4.0.0
 * @access private
 */
function communitykit_publish_waiting_form() {
	if ( ! current_user_can( 'manage_options' ) || ! communitykit_member_is_administrator( get_current_user_id() ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'communitykit-for-buddypress' ), 403 );
	}
	check_admin_referer( COMMUNITYKIT_PUBLISH_WAITING_ACTION );

	$result = communitykit_publish_waiting();
	$args   = is_wp_error( $result ) ? array( 'communitykit_published' => 'error' ) : array(
		'communitykit_published' => $result['published'],
		'communitykit_left'      => $result['left'],
		'communitykit_failed'    => $result['failed'],
	);

	wp_safe_redirect( add_query_arg( $args, CommunityKit_Settings::url( 'tools' ) ) . '#communitykit-waiting' );
	exit;
}
