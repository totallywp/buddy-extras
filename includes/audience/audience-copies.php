<?php
/**
 * Post Audience: the copies of a post that no query rule reaches: the
 * "latest update" of its author, mentions, notices, emails, the personal
 * data export (docs/features/audience.md, "Copies").
 *
 * @package CommunityKit
 * @since 1.6.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/*
 * ---------------------------------------------------------------------------
 * The latest update: one text for all viewers, so it only ever holds a post
 * for everyone.
 * ---------------------------------------------------------------------------
 */

/**
 * Whether a stored latest update may be shown.
 *
 * @since 1.6.0
 *
 * @param mixed $update The user meta bp_latest_update (id, content), also serialized.
 * @return bool
 */
function communitykit_audience_latest_update_ok( $update ) {
	$update = maybe_unserialize( $update );
	if ( ! is_array( $update ) || empty( $update['id'] ) ) {
		return true;
	}

	return 'public' === communitykit_get_activity_audience( (int) $update['id'] );
}

/**
 * Makes a member's latest update their newest post for everyone (or none).
 *
 * @since 1.6.0
 *
 * @param int $user_id Member.
 */
function communitykit_audience_restore_latest_update( $user_id ) {
	global $wpdb;

	$newest = $wpdb->get_row( $wpdb->prepare( "SELECT id, content FROM %i WHERE user_id = %d AND component = 'activity' AND type = 'activity_update' AND privacy = 'public' AND hide_sitewide = 0 AND is_spam = 0 ORDER BY date_recorded DESC, id DESC LIMIT 1", CommunityKit_Activity_Audience_Column::table(), $user_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- One row, when a member posts or changes a limited post.
	if ( ! $newest ) {
		bp_delete_user_meta( $user_id, 'bp_latest_update' );
		return;
	}

	$content = stripslashes( (string) $newest->content );
	bp_update_user_meta(
		$user_id,
		'bp_latest_update',
		array(
			'id'      => (int) $newest->id,
			/** This filter is documented in bp-activity/bp-activity-functions.php (BuddyPress). */
			'content' => apply_filters( 'bp_activity_latest_update_content', $content, $content ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- BuddyPress's filter for this value.
		)
	);
}

/**
 * BuddyPress has just copied a new post into the latest update, whatever its
 * level: puts the newest one for everyone back.
 *
 * @since 1.6.0
 *
 * @param string $content     Text.
 * @param int    $user_id     Author.
 * @param int    $activity_id Post.
 */
function communitykit_audience_posted_update( $content, $user_id, $activity_id ) {
	unset( $content );
	if ( 'public' === communitykit_get_activity_audience( (int) $activity_id ) ) {
		return;
	}

	// BuddyPress writes it for the current member, who need not be the author.
	foreach ( array_unique( array_filter( array( (int) $user_id, (int) bp_loggedin_user_id() ) ) ) as $member ) {
		$update = bp_get_user_meta( $member, 'bp_latest_update', true );
		if ( is_array( $update ) && isset( $update['id'] ) && (int) $update['id'] === (int) $activity_id ) {
			communitykit_audience_restore_latest_update( $member );
		}
	}
}

/**
 * Safety net, profile headers: a latest update for fewer people does not show.
 *
 * @since 1.6.0
 *
 * @param string $html    Text with link.
 * @param int    $user_id Member.
 * @return string
 */
function communitykit_audience_profile_latest_update( $html, $user_id = 0 ) {
	$user_id = $user_id ? (int) $user_id : (int) bp_displayed_user_id();

	return communitykit_audience_latest_update_ok( bp_get_user_meta( $user_id, 'bp_latest_update', true ) ) ? $html : '';
}

/**
 * Safety net, the members loop. After Nouveau's own filter (10).
 *
 * @since 1.6.0
 *
 * @param string $text   Text with link.
 * @param mixed  $args   Arguments.
 * @param mixed  $update The stored latest update.
 * @return string
 */
function communitykit_audience_member_latest_update( $text, $args = array(), $update = null ) {
	global $members_template;

	unset( $args );
	if ( isset( $members_template->member->latest_update ) ) {
		$update = $members_template->member->latest_update;
	}

	return communitykit_audience_latest_update_ok( $update ) ? $text : '';
}

/**
 * Safety net, member lists (the directory and the Members block, which
 * prints the stored value itself): takes the value out of the list.
 *
 * @since 1.6.0
 *
 * @param mixed $result users, total.
 * @return mixed
 */
function communitykit_audience_users_latest_update( $result ) {
	if ( ! is_array( $result ) || empty( $result['users'] ) || ! is_array( $result['users'] ) ) {
		return $result;
	}

	$with = array();
	foreach ( $result['users'] as $user ) {
		$update = is_object( $user ) && ! empty( $user->latest_update ) ? maybe_unserialize( $user->latest_update ) : null;
		if ( is_array( $update ) && ! empty( $update['id'] ) ) {
			$with[ (int) $update['id'] ] = $user;
		}
	}
	communitykit_prime_activity_audiences( array_keys( $with ) );
	foreach ( $with as $activity_id => $user ) {
		if ( 'public' !== communitykit_get_activity_audience( $activity_id ) ) {
			$user->latest_update = '';
		}
	}

	return $result;
}

/**
 * Safety net, REST members.
 *
 * @since 1.6.0
 *
 * @param WP_REST_Response $response Response.
 * @param WP_REST_Request  $request  Request.
 * @param object           $user     Member.
 * @return WP_REST_Response
 */
function communitykit_audience_rest_latest_update( $response, $request, $user ) {
	unset( $request, $user );
	$data = $response->get_data();
	if ( ! empty( $data['latest_update']['id'] ) && 'public' !== communitykit_get_activity_audience( (int) $data['latest_update']['id'] ) ) {
		$data['latest_update'] = array(
			'id'       => 0,
			'raw'      => '',
			'rendered' => '',
		);
		$response->set_data( $data );
	}

	return $response;
}

/*
 * ---------------------------------------------------------------------------
 * Mentions, notices, emails. A mention gives no access, so who may not see
 * the post hears nothing of it.
 * ---------------------------------------------------------------------------
 */

/**
 * Takes members who may not see the post out of those BuddyPress is about to
 * tell: no email, no notice and no mention count. After BuddyPress found the
 * mentions (10) and the level is known (90). The @name in the text stays a
 * link to the member.
 *
 * @since 1.6.0
 *
 * @param BP_Activity_Activity $activity Activity about to be saved.
 */
function communitykit_audience_mentions( $activity ) {
	$bp      = buddypress();
	$pending = communitykit_audience_pending( $activity );
	if ( null === $pending || 'public' === $pending['level'] || empty( $bp->activity->mentioned_users ) || ! is_array( $bp->activity->mentioned_users ) ) {
		return;
	}

	$post = 'activity_comment' === $activity->type ? CommunityKit_Activity_Audience_Column::row( (int) $activity->item_id ) : $activity;
	foreach ( array_keys( $bp->activity->mentioned_users ) as $user_id ) {
		if ( ! $post || ! communitykit_activity_audience_allows( $pending['level'], $post, (int) $user_id ) ) {
			unset( $bp->activity->mentioned_users[ $user_id ] );
		}
	}
}

/**
 * The same, second line: for code that announces mentions itself.
 *
 * @since 1.6.0
 *
 * @param bool     $send      Whether to tell the member.
 * @param string[] $usernames Mentioned members.
 * @param int      $user_id   Member.
 * @param object   $activity  Activity.
 * @return bool
 */
function communitykit_audience_mention_notification( $send, $usernames = array(), $user_id = 0, $activity = null ) {
	unset( $usernames );

	return $send && is_object( $activity ) && ! empty( $activity->id ) ? communitykit_user_can_see_activity( $activity, (int) $user_id ) : $send;
}

/**
 * Whether a notification's item is an activity.
 *
 * @since 1.6.0
 *
 * @param string $component Component name.
 * @param string $action    Action name.
 * @return bool
 */
function communitykit_audience_about_activity( $component, $action ) {
	if ( 'activity' === $component ) {
		return true;
	}
	$event = communitykit_notification_event_by_action( $component, $action );

	return null !== $event && 'activity' === $event['item_type'];
}

/**
 * A notice about a post or reply its recipient may not see is deleted as
 * soon as it is saved (a reply to someone who lost access).
 *
 * @since 1.6.0
 *
 * @param object $notification BP_Notifications_Notification.
 */
function communitykit_audience_notification_after_save( $notification ) {
	if ( empty( $notification->id ) || ! communitykit_audience_about_activity( (string) $notification->component_name, (string) $notification->component_action ) ) {
		return;
	}

	$row = CommunityKit_Activity_Audience_Column::row( (int) $notification->item_id );
	if ( $row && ! communitykit_user_can_see_activity( $row, (int) $notification->user_id ) ) {
		BP_Notifications_Notification::delete( array( 'id' => (int) $notification->id ) );
	}
}

/**
 * The plugin's own notifications service: neither notice nor email.
 *
 * @since 1.6.0
 *
 * @param bool                 $allowed      Whether it is delivered.
 * @param string               $event        Event.
 * @param int                  $recipient_id Recipient.
 * @param array<string, mixed> $args         item_id and more.
 * @return bool
 */
function communitykit_audience_notification_allowed( $allowed, $event, $recipient_id, $args ) {
	$registered = communitykit_get_notification_event( $event );
	if ( ! $allowed || ! $registered || 'activity' !== $registered['item_type'] || empty( $args['item_id'] ) ) {
		return $allowed;
	}
	$row = CommunityKit_Activity_Audience_Column::row( (int) $args['item_id'] );

	return ! $row || communitykit_user_can_see_activity( $row, (int) $recipient_id );
}

/**
 * BuddyPress's emails about a post or reply (a mention; a reply to a post or
 * to a reply) hold the text: not sent to who may not see it.
 *
 * @since 1.6.0
 *
 * @param true|WP_Error $retval Whether the email can be sent.
 * @param BP_Email      $email  Email.
 * @return true|WP_Error
 */
function communitykit_audience_email_validate( $retval, $email ) {
	if ( is_wp_error( $retval ) ) {
		return $retval;
	}

	/**
	 * The activity token holds the post itself.
	 *
	 * @var array<string, mixed> $tokens
	 */
	$tokens = $email->get_tokens();
	$id     = isset( $tokens['activity']->id ) ? (int) $tokens['activity']->id : ( isset( $tokens['comment.id'] ) ? (int) $tokens['comment.id'] : 0 );
	$row    = CommunityKit_Activity_Audience_Column::row( $id );
	if ( ! $row || 'public' === communitykit_get_activity_audience( $id ) ) {
		return $retval;
	}

	foreach ( $email->get_to() as $recipient ) {
		$user = $recipient->get_user();
		if ( ! communitykit_user_can_see_activity( $row, $user ? (int) $user->ID : 0 ) ) {
			return new WP_Error( 'communitykit_audience_closed', 'The recipient may not see the post this email is about.' );
		}
	}

	return $retval;
}

/**
 * After the audience of a post changed: its author's latest update, the
 * unread notices and the mention counts of members who may not see it now.
 * Notices that were read, and emails, stay.
 *
 * @since 1.6.0
 * @access private
 *
 * @param int    $activity_id Post.
 * @param string $level       New level.
 */
function communitykit_audience_clean_copies( $activity_id, $level ) {
	global $wpdb;

	$row = CommunityKit_Activity_Audience_Column::row( $activity_id );
	if ( ! $row ) {
		return;
	}

	$update = bp_get_user_meta( (int) $row->user_id, 'bp_latest_update', true );
	$shown  = is_array( $update ) && isset( $update['id'] ) && (int) $update['id'] === $activity_id;
	if ( 'public' === $level ? 'activity_update' === $row->type && 'activity' === $row->component : $shown ) {
		communitykit_audience_restore_latest_update( (int) $row->user_id );
	}
	if ( 'public' === $level ) {
		return;
	}

	// phpcs:disable WordPress.DB.DirectDatabaseQuery -- The present state, at a change an author makes.
	$items = array( $activity_id => (string) $row->content );
	foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, content FROM %i WHERE type = 'activity_comment' AND item_id = %d", CommunityKit_Activity_Audience_Column::table(), $activity_id ) ) as $reply ) {
		$items[ (int) $reply->id ] = (string) $reply->content;
	}

	if ( bp_is_active( 'notifications' ) ) {
		foreach ( array_chunk( array_keys( $items ), 200 ) as $ids ) {
			$notices = $wpdb->get_results( $wpdb->prepare( 'SELECT id, user_id, component_name, component_action FROM %i WHERE is_new = 1 AND item_id IN (' . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')', array_merge( array( buddypress()->notifications->table_name ), $ids ) ) );
			foreach ( (array) $notices as $notice ) {
				if ( communitykit_audience_about_activity( $notice->component_name, $notice->component_action ) && ! communitykit_user_can_see_activity( $row, (int) $notice->user_id ) ) {
					BP_Notifications_Notification::delete( array( 'id' => (int) $notice->id ) );
				}
			}
		}
	}
	// phpcs:enable

	if ( bp_activity_do_mentions() ) {
		foreach ( $items as $item_id => $content ) {
			foreach ( array_keys( (array) bp_activity_find_mentions( $content ) ) as $user_id ) {
				$new = bp_get_user_meta( (int) $user_id, 'bp_new_mentions', true );
				if ( is_array( $new ) && in_array( $item_id, array_map( 'intval', $new ), true ) && ! communitykit_user_can_see_activity( $row, (int) $user_id ) ) {
					bp_activity_update_mention_count_for_user( (int) $user_id, $item_id, 'delete' );
				}
			}
		}
	}
}

/**
 * The personal data export says who can see each of a member's posts and
 * replies.
 *
 * @since 1.6.0
 *
 * @param array<int, array{name: string, value: mixed}> $data     Data of one item.
 * @param object                                        $activity Activity.
 * @return array<int, array{name: string, value: mixed}>
 */
function communitykit_audience_export( $data, $activity ) {
	// What waits for approval has no audience yet; Posting Rules says its state.
	if ( communitykit_activity_is_waiting( (int) $activity->id ) ) {
		return $data;
	}
	$words  = communitykit_activity_audience_words();
	$level  = communitykit_get_activity_audience( (int) $activity->id );
	$data[] = array(
		'name'  => __( 'Who can see it', 'communitykit-for-buddypress' ),
		'value' => isset( $words[ $level ] ) ? $words[ $level ]['name'] : $level,
	);

	return $data;
}
