<?php
/**
 * Stored data: what the modules of CommunityKit Pro keep with a post or reply.
 *
 * | Module | Stored as |
 * | --- | --- |
 * | Posting Rules | activity meta `communitykit_waiting`, `communitykit_refused` (includes/core/safety/waiting.php) |
 * | Sharing | an activity of type `communitykit_share` whose `item_id` is the shared post; on that post the meta `communitykit_share_count` |
 * | Polls | activity meta `communitykit_poll`; votes are content relations of the type `vote` |
 * | GIF Picker | activity meta `communitykit_gif` |
 * | Hashtags | rows in `{bp prefix}communitykit_hashtags` (schema number in the option `communitykit_hashtags_schema`) |
 *
 * BuddyPress exports a member's posts, replies and shares with their text, so
 * this adds lines to its items instead of listing them again. It erases no
 * post: what is erased here is a moderator's message about one, and shares.
 *
 * @package CommunityKit
 * @since 3.0.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// After Post Audience's "Who can see it" (10).
add_filter( 'bp_activity_personal_data_export_item_data', 'communitykit_stored_posts_export', 20, 2 );
add_filter( 'communitykit_relations_export_item', 'communitykit_stored_posts_export_vote', 10, 2 );
add_filter( 'wp_privacy_personal_data_erasers', 'communitykit_stored_posts_erasers' );
add_action( 'bp_activity_after_save', 'communitykit_stored_posts_saved' );
add_action( 'bp_activity_after_delete', 'communitykit_stored_posts_deleted' );
add_action( 'bp_activity_deleted_activities', 'communitykit_stored_posts_ids_deleted' );

/*
 * ---------------------------------------------------------------------------
 * Export
 * ---------------------------------------------------------------------------
 */

/**
 * Adds what is kept with a post to BuddyPress's export of it: that it waits
 * or was not approved and why (never who decided), the post it shares, the
 * options of its poll and its GIF.
 *
 * @since 3.0.0
 *
 * @param array<int, array{name: string, value: mixed}> $data     Data of one item.
 * @param object                                        $activity Activity.
 * @return array<int, array{name: string, value: mixed}>
 */
function communitykit_stored_posts_export( $data, $activity ) {
	$id    = (int) $activity->id;
	$lines = array();

	$state = communitykit_approval_state( $id );
	if ( '' !== $state ) {
		$lines[ __( 'State', 'communitykit-for-buddypress' ) ] = 'refused' === $state ? __( 'Not approved', 'communitykit-for-buddypress' ) : __( 'Waiting for approval', 'communitykit-for-buddypress' );
	}
	$refused = communitykit_refused_details( $id );
	if ( '' !== $state && $refused ) {
		$lines[ __( 'Reason', 'communitykit-for-buddypress' ) ] = communitykit_safety_reason_label( $refused['reason'] );
		if ( '' !== $refused['message'] ) {
			$lines[ __( 'Message', 'communitykit-for-buddypress' ) ] = $refused['message'];
		}
	}

	if ( 'communitykit_share' === $activity->type ) {
		$shared = new BP_Activity_Activity( (int) $activity->item_id );

		$lines[ __( 'Shared post', 'communitykit-for-buddypress' ) ] = ! empty( $shared->id ) ? (string) bp_activity_get_permalink( (int) $shared->id ) : __( 'deleted', 'communitykit-for-buddypress' );
	}

	$options = communitykit_stored_posts_poll_options( $id );
	if ( $options ) {
		$lines[ __( 'Poll', 'communitykit-for-buddypress' ) ] = implode( ', ', $options );
	}

	$gif = bp_activity_get_meta( $id, 'communitykit_gif', true );
	if ( is_array( $gif ) && ! empty( $gif['url'] ) ) {
		$lines[ __( 'GIF', 'communitykit-for-buddypress' ) ] = (string) $gif['url'];
	}

	foreach ( $lines as $name => $value ) {
		$data[] = array(
			'name'  => $name,
			'value' => $value,
		);
	}

	return $data;
}

/**
 * The options of a post's poll.
 *
 * @since 3.0.0
 * @access private
 *
 * @param int $activity_id Post.
 * @return array<string, string> Option id => its words; empty without a poll.
 */
function communitykit_stored_posts_poll_options( $activity_id ) {
	$poll    = bp_is_active( 'activity' ) ? bp_activity_get_meta( $activity_id, 'communitykit_poll', true ) : null;
	$options = array();
	foreach ( is_array( $poll ) && is_array( $poll['options'] ?? null ) ? $poll['options'] : array() as $option ) {
		if ( is_array( $option ) && isset( $option['id'], $option['label'] ) ) {
			$options[ (string) $option['id'] ] = (string) $option['label'];
		}
	}

	return $options;
}

/**
 * Words for a poll vote in the export of a member's relations: the name of
 * the group, and what was chosen instead of the option's id.
 *
 * @since 3.0.0
 *
 * @param array<string, mixed> $item Item of the export.
 * @param object               $row  Row of the relations table.
 * @return array<string, mixed>
 */
function communitykit_stored_posts_export_vote( $item, $row ) {
	if ( 'vote' !== $row->type || 'activity' !== $row->object_type ) {
		return $item;
	}

	$options             = communitykit_stored_posts_poll_options( (int) $row->object_id );
	$item['group_label'] = __( 'Poll votes', 'communitykit-for-buddypress' );
	foreach ( $item['data'] as $i => $line ) {
		if ( (string) $row->value === $line['value'] && isset( $options[ $row->value ] ) ) {
			$item['data'][ $i ]['value'] = $options[ $row->value ];
		}
	}

	return $item;
}

/*
 * ---------------------------------------------------------------------------
 * Erasure
 * ---------------------------------------------------------------------------
 */

/**
 * Adds the two erasers, under the names they had as Pro's. Votes go with the
 * member's other relations.
 *
 * @since 3.0.0
 *
 * @param array $erasers Erasers.
 * @return array
 */
function communitykit_stored_posts_erasers( $erasers ) {
	$erasers['communitykit-approval'] = array(
		'eraser_friendly_name' => __( 'CommunityKit Posts Not Approved', 'communitykit-for-buddypress' ),
		'callback'             => 'communitykit_stored_posts_erase_refusals',
	);
	$erasers['communitykit-sharing']  = array(
		'eraser_friendly_name' => __( 'CommunityKit Shares', 'communitykit-for-buddypress' ),
		'callback'             => 'communitykit_stored_posts_erase_shares',
	);

	return $erasers;
}

/**
 * Takes the moderators' words out of a member's refused posts. The post, the
 * reason and the date stay, and it goes on being refused.
 *
 * @since 3.0.0
 *
 * @param string $email Email address.
 * @param int    $page  Page, from 1; 100 posts each.
 * @return array
 */
function communitykit_stored_posts_erase_refusals( $email, $page = 1 ) {
	global $wpdb;

	$user    = get_user_by( 'email', $email );
	$ids     = array();
	$removed = false;
	if ( $user && bp_is_active( 'activity' ) ) {
		$table = buddypress()->activity->table_name;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Personal data tools.
		$ids = array_map( 'intval', $wpdb->get_col( $wpdb->prepare( 'SELECT a.id FROM %i a INNER JOIN %i m ON m.activity_id = a.id WHERE a.user_id = %d AND m.meta_key = %s ORDER BY a.id ASC LIMIT %d, 100', $table, $table . '_meta', $user->ID, COMMUNITYKIT_REFUSED_META, ( max( 1, (int) $page ) - 1 ) * 100 ) ) );
	}

	foreach ( $ids as $id ) {
		$refused = communitykit_refused_details( $id );
		if ( $refused && '' !== $refused['message'] ) {
			$refused['message'] = '';
			bp_activity_update_meta( $id, COMMUNITYKIT_REFUSED_META, $refused );
			$removed = true;
		}
	}

	return array(
		'items_removed'  => $removed,
		'items_retained' => false,
		'messages'       => array(),
		'done'           => count( $ids ) < 100,
	);
}

/**
 * Deletes a member's shares: their own text and what they shared. The shared
 * posts stay.
 *
 * @since 3.0.0
 *
 * @param string $email Email address.
 * @param int    $page  Page (not used: each request starts again from what is left).
 * @return array
 */
function communitykit_stored_posts_erase_shares( $email, $page = 1 ) {
	global $wpdb;

	unset( $page );
	$user    = get_user_by( 'email', $email );
	$ids     = array();
	$removed = 0;
	if ( $user && bp_is_active( 'activity' ) ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Personal data tools.
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM %i WHERE type = 'communitykit_share' AND user_id = %d ORDER BY id ASC LIMIT 100", buddypress()->activity->table_name, $user->ID ) );
	}
	foreach ( $ids as $id ) {
		$removed += bp_activity_delete( array( 'id' => (int) $id ) ) ? 1 : 0;
	}

	return array(
		'items_removed'  => $removed > 0,
		'items_retained' => $removed < count( $ids ),
		'messages'       => array(),
		// Not again for what cannot be deleted.
		'done'           => count( $ids ) < 100 || 0 === $removed,
	);
}

/*
 * ---------------------------------------------------------------------------
 * Posts that are saved or deleted, one or all of an account
 * ---------------------------------------------------------------------------
 */

/**
 * Counts the shares of a post again, when one of them is saved (new, or
 * marked as spam).
 *
 * @since 3.0.0
 *
 * @param object|null $activity Saved activity.
 */
function communitykit_stored_posts_saved( $activity ) {
	if ( is_object( $activity ) && 'communitykit_share' === $activity->type ) {
		communitykit_stored_posts_count_shares( (int) $activity->item_id );
	}
}

/**
 * Deleted activities: counts the shares of the posts they shared again, and
 * takes back "posts wait for approval" when nothing waits any more.
 *
 * A share of a deleted post stays: its text is its member's.
 *
 * @since 3.0.0
 *
 * @param object[]|mixed $activities Rows that were deleted.
 */
function communitykit_stored_posts_deleted( $activities ) {
	$shared  = array();
	$waiting = false;
	foreach ( (array) $activities as $activity ) {
		if ( ! is_object( $activity ) ) {
			continue;
		}
		if ( 'communitykit_share' === $activity->type ) {
			$shared[] = (int) $activity->item_id;
		}
		$waiting = $waiting || CommunityKit_Activity_Audience_Column::is_waiting( $activity );
	}

	foreach ( array_unique( $shared ) as $id ) {
		communitykit_stored_posts_count_shares( $id );
	}
	if ( $waiting && 0 === communitykit_pro_waiting_posts() ) {
		communitykit_stored_notifications_delete( 'posts_waiting', array( 'item_id' => 0 ) );
	}
}

/**
 * Deleted activities: their hashtags go, and the notifications about them
 * that nothing registered while Pro is not there (with it the notifications
 * service does this).
 *
 * @since 3.0.0
 *
 * @param int[] $activity_ids Activity ids.
 */
function communitykit_stored_posts_ids_deleted( $activity_ids ) {
	global $wpdb;

	$activity_ids = array_unique( array_filter( array_map( 'intval', (array) $activity_ids ) ) );
	if ( (int) get_option( 'communitykit_hashtags_schema', 0 ) >= 1 ) {
		foreach ( array_chunk( $activity_ids, 500 ) as $some ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Pro's table, which has no API without Pro.
			$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE activity_id IN (' . implode( ',', array_fill( 0, count( $some ), '%d' ) ) . ')', array_merge( array( bp_core_get_table_prefix() . 'communitykit_hashtags' ), $some ) ) );
		}
	}

	foreach ( array( 'share', 'post_approved', 'post_refused' ) as $event ) {
		if ( null !== communitykit_get_notification_event( $event ) ) {
			continue;
		}
		foreach ( $activity_ids as $id ) {
			communitykit_stored_notifications_delete( $event, array( 'item_id' => $id ) );
		}
	}
}

/**
 * Stores how many shares a post has, without spam. Nothing for a post that is
 * gone: BuddyPress deleted its meta with it.
 *
 * @since 3.0.0
 * @access private
 *
 * @param int $activity_id The shared post.
 */
function communitykit_stored_posts_count_shares( $activity_id ) {
	global $wpdb;

	$table = buddypress()->activity->table_name;
	// phpcs:disable WordPress.DB.DirectDatabaseQuery -- A count kept in meta; read when it changes.
	if ( $activity_id <= 0 || ! $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE id = %d', $table, $activity_id ) ) ) {
		return;
	}
	$count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE type = 'communitykit_share' AND item_id = %d AND is_spam = 0", $table, $activity_id ) );
	// phpcs:enable
	if ( $count > 0 ) {
		bp_activity_update_meta( $activity_id, 'communitykit_share_count', $count );
	} else {
		bp_activity_delete_meta( $activity_id, 'communitykit_share_count' );
	}
}
